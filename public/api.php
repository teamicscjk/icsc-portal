<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$db = get_db();

function get_settings_map(PDO $db): array {
    $rows = $db->query('SELECT key, value FROM settings')->fetchAll();
    $map = [];
    foreach ($rows as $r) {
        $map[$r['key']] = $r['value'];
    }
    return $map;
}

function ensure_client_actions_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS client_action_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            project_id INTEGER NULL REFERENCES projects(id) ON DELETE SET NULL,
            entity TEXT NOT NULL DEFAULT 'ICSC',
            title TEXT NOT NULL,
            details TEXT NOT NULL DEFAULT '',
            waiting_on TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'open',
            client_note TEXT NOT NULL DEFAULT '',
            created_by TEXT NOT NULL DEFAULT '',
            resolved_by TEXT NOT NULL DEFAULT '',
            resolved_at TEXT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");
}

function ensure_invoice_generations_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS invoice_generations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fb_invoice_id TEXT NOT NULL,
            invoice_number TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'draft',
            create_date TEXT NOT NULL DEFAULT '',
            due_date TEXT NOT NULL DEFAULT '',
            total_hours REAL NOT NULL DEFAULT 0,
            total_amount REAL NOT NULL DEFAULT 0,
            time_log_ids_json TEXT NOT NULL DEFAULT '[]',
            project_codes_json TEXT NOT NULL DEFAULT '[]',
            audit_warnings_json TEXT NOT NULL DEFAULT '[]',
            notes TEXT NOT NULL DEFAULT '',
            created_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");
}

function compute_billing_audit(PDO $db, array $projects, array $invoices): array {
    $allTimeLogs = [];
    try {
        $allTimeLogs = $db->query("SELECT id, project_id, hours, note, billed, freshbooks_time_entry_id, logged_at FROM time_logs ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $allTimeLogs = [];
    }

    $invoicedByCode = [];
    $draftsByCode = [];
    $lineSigInvoices = [];
    $invoicesByFbId = [];
    foreach ($invoices as $inv) {
        $fbIdKey = trim((string)($inv['fb_invoice_id'] ?? ''));
        if ($fbIdKey !== '') {
            $invoicesByFbId[$fbIdKey] = $inv;
        }
        $invStatus = strtolower((string)($inv['status'] ?? 'draft'));
        if (!empty($inv['written_off'])) {
            continue;
        }
        $invNum = (string)($inv['invoice_number'] ?: $inv['fb_invoice_id']);
        $lines = json_decode((string)($inv['lines_json'] ?? '[]'), true);
        if (!is_array($lines)) {
            continue;
        }
        $isDraft = ($invStatus === 'draft');
        foreach ($lines as $ln) {
            $name = trim((string)($ln['name'] ?? ''));
            $desc = trim((string)($ln['description'] ?? ''));
            $qty = (float)($ln['qty'] ?? 1);
            $total = (float)($ln['total'] ?? 0);
            $blob = trim($name . ' ' . $desc);

            if (!$isDraft && $total > 0 && $blob !== '') {
                $sig = strtolower(preg_replace('/\s+/', ' ', $blob)) . '|' . number_format($qty, 2, '.', '') . '|' . number_format($total, 2, '.', '');
                $lineSigInvoices[$sig]['label'] = $name !== '' ? $name : mb_substr($desc, 0, 80);
                $lineSigInvoices[$sig]['total'] = $total;
                $lineSigInvoices[$sig]['invoices'][$invNum] = true;
            }

            if (preg_match_all('/\b((?:PRJ|TSK)-\d+)\b/i', $blob, $mCodes)) {
                $uniqueCodes = array_unique(array_map('strtoupper', $mCodes[1]));
                foreach ($uniqueCodes as $cKey) {
                    if ($isDraft) {
                        if (!isset($draftsByCode[$cKey])) {
                            $draftsByCode[$cKey] = ['qty' => 0.0, 'amount' => 0.0, 'invoices' => []];
                        }
                        $draftsByCode[$cKey]['qty'] += $qty;
                        $draftsByCode[$cKey]['amount'] += $total;
                        $draftsByCode[$cKey]['invoices'][$invNum] = true;
                    } else {
                        if (!isset($invoicedByCode[$cKey])) {
                            $invoicedByCode[$cKey] = ['qty' => 0.0, 'amount' => 0.0, 'invoices' => []];
                        }
                        $invoicedByCode[$cKey]['qty'] += $qty;
                        $invoicedByCode[$cKey]['amount'] += $total;
                        $invoicedByCode[$cKey]['invoices'][$invNum] = true;
                    }
                }
            }
        }
    }

    $auditFlags = [];
    foreach ($lineSigInvoices as $sigInfo) {
        $invListNums = array_keys($sigInfo['invoices'] ?? []);
        if (count($invListNums) > 1) {
            $auditFlags[] = [
                'severity' => 'high',
                'type'     => 'Duplicate Invoice Line',
                'code'     => '',
                'message'  => sprintf(
                    'Identical line item "%s" ($%s) appears on multiple invoices: %s.',
                    $sigInfo['label'],
                    number_format((float)$sigInfo['total'], 2),
                    implode(', ', array_map(fn($n) => '#' . $n, $invListNums))
                ),
            ];
        }
    }

    $fbTeCounts = [];
    $projById = [];
    $timeLogById = [];
    foreach ($projects as $p) {
        $projById[(int)$p['id']] = $p;
    }
    foreach ($allTimeLogs as $tl) {
        $timeLogById[(int)$tl['id']] = $tl;
        $fbTe = trim((string)($tl['freshbooks_time_entry_id'] ?? ''));
        if ($fbTe !== '') {
            $fbTeCounts[$fbTe] = ($fbTeCounts[$fbTe] ?? 0) + 1;
        }
    }
    foreach ($fbTeCounts as $fbTe => $cnt) {
        if ($cnt > 1) {
            $auditFlags[] = [
                'severity' => 'high',
                'type'     => 'Duplicate Sync ID',
                'code'     => '',
                'message'  => "FreshBooks time entry #{$fbTe} appears {$cnt} times in local time_logs.",
            ];
        }
    }

    $dupGroups = [];
    foreach ($allTimeLogs as $tl) {
        $pid = (int)$tl['project_id'];
        $dateKey = substr((string)($tl['logged_at'] ?? ''), 0, 10);
        $hrsKey = number_format((float)$tl['hours'], 2, '.', '');
        $dupGroups["{$pid}|{$dateKey}|{$hrsKey}"][] = $tl;
    }
    foreach ($dupGroups as $items) {
        if (count($items) < 2) {
            continue;
        }
        $pid = (int)$items[0]['project_id'];
        $pCode = $projById[$pid]['code'] ?? "ID {$pid}";
        $notes = array_map(fn($x) => strtolower(trim(preg_replace('/\s+/', ' ', (string)($x['note'] ?? '')))), $items);
        $hasSameNote = count(array_unique($notes)) < count($notes);
        $hasMixedSync = count(array_filter($items, fn($x) => trim((string)($x['freshbooks_time_entry_id'] ?? '')) === '')) > 0
            && count(array_filter($items, fn($x) => trim((string)($x['freshbooks_time_entry_id'] ?? '')) !== '')) > 0;
        if ($hasSameNote || $hasMixedSync) {
            $auditFlags[] = [
                'severity' => 'medium',
                'type'     => 'Possible Duplicate Time',
                'code'     => $pCode,
                'message'  => sprintf(
                    '%s has %d entries on %s for %sh%s.',
                    $pCode,
                    count($items),
                    substr((string)$items[0]['logged_at'], 0, 10),
                    number_format((float)$items[0]['hours'], 2),
                    $hasSameNote ? ' with matching notes' : ' (mixed synced/unsynced)'
                ),
            ];
        }
    }

    $reconciliation = [];
    foreach ($projects as $p) {
        $cKey = strtoupper((string)$p['code']);
        $invInfo = $invoicedByCode[$cKey] ?? ['qty' => 0.0, 'amount' => 0.0, 'invoices' => []];
        $draftInfo = $draftsByCode[$cKey] ?? ['qty' => 0.0, 'amount' => 0.0, 'invoices' => []];
        $invQty = round((float)$invInfo['qty'], 2);
        $invAmt = round((float)$invInfo['amount'], 2);
        $invNums = array_keys($invInfo['invoices']);
        $draftQty = round((float)$draftInfo['qty'], 2);
        $draftAmt = round((float)$draftInfo['amount'], 2);
        $draftNums = array_keys($draftInfo['invoices']);

        if ($p['logged_hours'] <= 0 && $invQty <= 0 && $invAmt <= 0 && $draftQty <= 0 && $draftAmt <= 0) {
            continue;
        }

        $rowStatus = 'ok';
        if ($p['status'] === 'billed' && $p['unbilled_hours'] > 0) {
            $rowStatus = 'warning';
            $auditFlags[] = [
                'severity' => 'medium',
                'type'     => 'Unbilled Time on Billed Project',
                'code'     => $p['code'],
                'message'  => "{$p['code']} is marked Billed, but {$p['unbilled_hours']}h is still unbilled in time_logs.",
            ];
        } elseif ($invQty > $p['logged_hours'] + 0.01) {
            $rowStatus = 'warning';
            $auditFlags[] = [
                'severity' => 'high',
                'type'     => 'Invoiced Exceeds Logged',
                'code'     => $p['code'],
                'message'  => "{$p['code']} has {$invQty}h invoiced on FreshBooks (" . implode(', ', array_map(fn($n) => '#' . $n, $invNums)) . ") vs {$p['logged_hours']}h logged.",
            ];
        } elseif ($invQty > $p['billed_hours'] + 0.01 && $p['unbilled_hours'] > 0) {
            $rowStatus = 'warning';
            $auditFlags[] = [
                'severity' => 'high',
                'type'     => 'Potential Double-Bill Risk',
                'code'     => $p['code'],
                'message'  => "{$p['code']} has {$invQty}h invoiced (" . implode(', ', array_map(fn($n) => '#' . $n, $invNums)) . ") while {$p['unbilled_hours']}h is still marked unbilled in time_logs.",
            ];
        } elseif ($p['unbilled_hours'] > 0 && $p['billed_hours'] > 0) {
            $rowStatus = 'partial';
        }

        $reconciliation[] = [
            'code'            => $p['code'],
            'title'           => $p['title'],
            'status'          => $p['status'],
            'logged_hours'    => $p['logged_hours'],
            'billed_hours'    => $p['billed_hours'],
            'unbilled_hours'  => $p['unbilled_hours'],
            'invoiced_qty'    => $invQty,
            'invoiced_amount' => $invAmt,
            'invoice_numbers' => $invNums,
            'draft_qty'       => $draftQty,
            'draft_amount'    => $draftAmt,
            'draft_invoices'  => $draftNums,
            'audit_status'    => $rowStatus,
        ];
    }

    $generatedInvoices = [];
    try {
        ensure_invoice_generations_table($db);
        $genRows = $db->query("SELECT * FROM invoice_generations ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($genRows as $gr) {
            $fbInvId = trim((string)($gr['fb_invoice_id'] ?? ''));
            $invNum = (string)($gr['invoice_number'] ?: $fbInvId);
            $tlIds = json_decode((string)($gr['time_log_ids_json'] ?? '[]'), true);
            if (!is_array($tlIds)) $tlIds = [];
            $pCodes = json_decode((string)($gr['project_codes_json'] ?? '[]'), true);
            if (!is_array($pCodes)) $pCodes = [];
            $warnings = json_decode((string)($gr['audit_warnings_json'] ?? '[]'), true);
            if (!is_array($warnings)) $warnings = [];

            $issues = [];
            $liveInv = $invoicesByFbId[$fbInvId] ?? null;
            $liveStatus = $liveInv ? strtolower((string)($liveInv['status'] ?? $gr['status'])) : strtolower((string)$gr['status']);
            if (!$liveInv) {
                $issues[] = 'Missing from synced FreshBooks invoices';
                $auditFlags[] = [
                    'severity' => 'high',
                    'type'     => 'Generated Invoice Missing',
                    'code'     => implode(', ', $pCodes),
                    'message'  => "Portal-generated invoice #{$invNum} (FB ID {$fbInvId}) is missing from synced FreshBooks invoices.",
                ];
            } else {
                $liveAmt = (float)($liveInv['amount'] ?? 0);
                $genAmt = (float)($gr['total_amount'] ?? 0);
                $liveLines = json_decode((string)($liveInv['lines_json'] ?? '[]'), true);
                $liveQtySum = 0.0;
                if (is_array($liveLines) && count($liveLines) > 0) {
                    foreach ($liveLines as $ll) {
                        $liveQtySum += (float)($ll['qty'] ?? 0);
                    }
                }
                $amtDiff = abs($liveAmt - $genAmt) > 0.05;
                $qtyDiff = (is_array($liveLines) && count($liveLines) > 0 && abs($liveQtySum - (float)($gr['total_hours'] ?? 0)) > 0.05);
                if ($amtDiff || $qtyDiff) {
                    $issues[] = sprintf('Synced FB invoice ($%s / %sh) differs from generated ($%s / %sh)', number_format($liveAmt, 2), round($liveQtySum, 2), number_format($genAmt, 2), round((float)$gr['total_hours'], 2));
                    $auditFlags[] = [
                        'severity' => 'medium',
                        'type'     => 'Generated Invoice Mismatch',
                        'code'     => implode(', ', $pCodes),
                        'message'  => "Portal-generated invoice #{$invNum} differs from synced FreshBooks invoice (FB: $" . number_format($liveAmt, 2) . " vs Generated: $" . number_format($genAmt, 2) . ").",
                    ];
                }
            }

            $stillUnbilledIds = [];
            foreach ($tlIds as $tlId) {
                $tlIdInt = (int)$tlId;
                if (isset($timeLogById[$tlIdInt]) && (int)$timeLogById[$tlIdInt]['billed'] === 0) {
                    $stillUnbilledIds[] = $tlIdInt;
                }
            }
            if (count($stillUnbilledIds) > 0) {
                $issues[] = count($stillUnbilledIds) . ' linked time log(s) still marked unbilled';
                $auditFlags[] = [
                    'severity' => 'high',
                    'type'     => 'Generated Time Still Unbilled',
                    'code'     => implode(', ', $pCodes),
                    'message'  => "Portal-generated invoice #{$invNum} has " . count($stillUnbilledIds) . " linked time_log(s) still marked unbilled.",
                ];
            }

            $generatedInvoices[] = [
                'id'             => (int)$gr['id'],
                'fb_invoice_id'  => $fbInvId,
                'invoice_number' => $invNum,
                'status'         => $liveStatus,
                'create_date'    => (string)$gr['create_date'],
                'due_date'       => (string)$gr['due_date'],
                'total_hours'    => round((float)$gr['total_hours'], 2),
                'total_amount'   => round((float)$gr['total_amount'], 2),
                'time_log_ids'   => array_map('intval', $tlIds),
                'project_codes'  => $pCodes,
                'audit_warnings' => $warnings,
                'notes'          => (string)($gr['notes'] ?? ''),
                'created_by'     => (string)($gr['created_by'] ?? ''),
                'created_at'     => (string)($gr['created_at'] ?? ''),
                'audit_status'   => count($issues) > 0 ? 'warning' : 'ok',
                'audit_issues'   => $issues,
            ];
        }
    } catch (Throwable $e) {
        $generatedInvoices = [];
    }

    return [
        'checked_at'         => gmdate('Y-m-d H:i:s'),
        'flag_count'         => count($auditFlags),
        'flags'              => $auditFlags,
        'reconciliation'     => $reconciliation,
        'generated_invoices' => $generatedInvoices,
    ];
}

function is_email_notifications_enabled(PDO $db): bool {
    try {
        $stmt = $db->prepare("SELECT value FROM settings WHERE key = 'email_notifications_enabled' LIMIT 1");
        $stmt->execute();
        $val = $stmt->fetchColumn();
        if ($val === false || $val === null) {
            return true;
        }
        return trim((string)$val) !== '0';
    } catch (Throwable $e) {
        return true;
    }
}

function get_active_users_by_roles(PDO $db, array $roles, string $excludeEmail = ''): array {
    if (empty($roles)) {
        return [];
    }
    $exclude = strtolower(trim($excludeEmail));
    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $db->prepare("SELECT email FROM users WHERE active = 1 AND role IN ({$placeholders})");
    $stmt->execute(array_values($roles));
    $emails = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
        $addr = strtolower(trim((string)$raw));
        if ($addr !== '' && $addr !== $exclude && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
            $emails[$addr] = $addr;
        }
    }
    return array_values($emails);
}

function resolve_exact_requester_email(PDO $db, string $requestedBy, string $excludeEmail = ''): ?string {
    $exclude = strtolower(trim($excludeEmail));
    $req = trim($requestedBy);
    if ($req === '') {
        return null;
    }
    $candidates = [$req];
    if (preg_match('/<([^>]+)>/', $req, $m)) {
        $candidates[] = trim($m[1]);
    }
    foreach ($candidates as $cand) {
        $stmt = $db->prepare("SELECT email FROM users WHERE active = 1 AND (LOWER(email) = LOWER(:q) OR LOWER(name) = LOWER(:q)) LIMIT 1");
        $stmt->execute([':q' => $cand]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $addr = strtolower(trim((string)$row['email']));
            if ($addr !== '' && $addr !== $exclude && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                return $addr;
            }
        }
    }
    return null;
}

function get_default_email_templates(): array {
    return [
        'client_action_created' => [
            'template_key'      => 'client_action_created',
            'label'             => 'Waiting on Client — New Item',
            'description'       => 'Sent when a new blocker or action item is posted in Waiting on Client.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] Action Needed: {{title}}',
            'heading_template'  => 'New Item Waiting on Client',
            'body_template'     => 'A new action item has been posted by {{actor}} for {{entity}} and requires client attention.',
            'notify_requester'  => 0,
            'notify_clients'    => 1,
            'notify_admins'     => 0,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'title, entity, actor, waiting_on, project, details',
        ],
        'client_action_resolved' => [
            'template_key'      => 'client_action_resolved',
            'label'             => 'Waiting on Client — Resolved',
            'description'       => 'Sent when a Waiting on Client item is marked done/resolved.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] Client Action Resolved: {{title}}',
            'heading_template'  => 'Client Action Item Resolved',
            'body_template'     => '{{actor}} marked this client action item as resolved.',
            'notify_requester'  => 0,
            'notify_clients'    => 0,
            'notify_admins'     => 1,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'title, entity, actor, project, note',
        ],
        'approval_needed' => [
            'template_key'      => 'approval_needed',
            'label'             => 'Client Approval Needed',
            'description'       => 'Sent when a project or task is created or moved to Pending Client Approval.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] Approval Needed: {{code}} — {{title}}',
            'heading_template'  => 'Client Approval Needed',
            'body_template'     => '{{code}} ({{title}}) is ready for client review and approval before work begins.',
            'notify_requester'  => 1,
            'notify_clients'    => 1,
            'notify_admins'     => 0,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'code, title, type, entity, actor, status, summary, note',
        ],
        'project_approved' => [
            'template_key'      => 'project_approved',
            'label'             => 'Project Approved',
            'description'       => 'Sent when a pending project or task is approved and routed to the queue.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] Approved: {{code}} — {{title}}',
            'heading_template'  => 'Project Approved by Client',
            'body_template'     => '{{actor}} approved {{code}} ({{title}}), and it has been routed to {{status}}.',
            'notify_requester'  => 0,
            'notify_clients'    => 0,
            'notify_admins'     => 1,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'code, title, entity, actor, status, deposit',
        ],
        'project_submitted' => [
            'template_key'      => 'project_submitted',
            'label'             => 'New Project / Task Submitted',
            'description'       => 'Sent when a new project, task, or break/fix request is submitted.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] New {{type}}: {{code}} — {{title}}',
            'heading_template'  => 'New Portal Request Submitted',
            'body_template'     => '{{actor}} submitted a new {{type}} request ({{code}}) for {{entity}}.',
            'notify_requester'  => 0,
            'notify_clients'    => 0,
            'notify_admins'     => 1,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'code, title, type, entity, actor, status, summary',
        ],
        'project_scored' => [
            'template_key'      => 'project_scored',
            'label'             => 'Project ROI Scored & Routed',
            'description'       => 'Sent when a project is scored on the 21-point ROI matrix.',
            'enabled'           => 1,
            'subject_template'  => '[Portal] {{code}} Scored {{score}}/21 — {{status}}',
            'heading_template'  => 'Project ROI Score & Routing',
            'body_template'     => '{{code}} ({{title}}) was scored {{score}} / 21 pts and routed to {{status}}.',
            'notify_requester'  => 1,
            'notify_clients'    => 1,
            'notify_admins'     => 0,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'code, title, entity, actor, score, threshold, status, deposit',
        ],
        'status_changed' => [
            'template_key'      => 'status_changed',
            'label'             => 'Project Status Changed',
            'description'       => 'Sent when a project or task status changes (Active, Completed, Billed, Deposit Paid, etc.).',
            'enabled'           => 1,
            'subject_template'  => '[Portal] {{code}} Status Updated: {{status}}',
            'heading_template'  => 'Project Status Updated',
            'body_template'     => '{{code}} ({{title}}) moved from {{previous_status}} to {{status}}.',
            'notify_requester'  => 1,
            'notify_clients'    => 1,
            'notify_admins'     => 1,
            'notify_operations' => 0,
            'notify_billing'    => 0,
            'available_vars'    => 'code, title, entity, actor, previous_status, status, deposit, note',
        ],
    ];
}

function ensure_email_templates_table(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS email_templates (
            template_key TEXT PRIMARY KEY,
            label TEXT NOT NULL,
            description TEXT NOT NULL DEFAULT '',
            enabled INTEGER NOT NULL DEFAULT 1,
            subject_template TEXT NOT NULL,
            heading_template TEXT NOT NULL,
            body_template TEXT NOT NULL,
            notify_requester INTEGER NOT NULL DEFAULT 0,
            notify_clients INTEGER NOT NULL DEFAULT 0,
            notify_admins INTEGER NOT NULL DEFAULT 0,
            notify_operations INTEGER NOT NULL DEFAULT 0,
            notify_billing INTEGER NOT NULL DEFAULT 0,
            available_vars TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");
    $ins = $db->prepare('
        INSERT OR IGNORE INTO email_templates (
            template_key, label, description, enabled, subject_template, heading_template, body_template,
            notify_requester, notify_clients, notify_admins, notify_operations, notify_billing, available_vars
        ) VALUES (
            :key, :label, :desc, :enabled, :subj, :head, :body,
            :nreq, :ncli, :nadm, :nops, :nbil, :vars
        )
    ');
    foreach (get_default_email_templates() as $tpl) {
        $ins->execute([
            ':key'     => $tpl['template_key'],
            ':label'   => $tpl['label'],
            ':desc'    => $tpl['description'],
            ':enabled' => $tpl['enabled'],
            ':subj'    => $tpl['subject_template'],
            ':head'    => $tpl['heading_template'],
            ':body'    => $tpl['body_template'],
            ':nreq'    => $tpl['notify_requester'],
            ':ncli'    => $tpl['notify_clients'],
            ':nadm'    => $tpl['notify_admins'],
            ':nops'    => $tpl['notify_operations'],
            ':nbil'    => $tpl['notify_billing'],
            ':vars'    => $tpl['available_vars'],
        ]);
    }
}

function get_email_templates(PDO $db): array {
    ensure_email_templates_table($db);
    $rows = $db->query('SELECT * FROM email_templates ORDER BY rowid ASC')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['enabled'] = (int)$r['enabled'];
        $r['notify_requester'] = (int)$r['notify_requester'];
        $r['notify_clients'] = (int)$r['notify_clients'];
        $r['notify_admins'] = (int)$r['notify_admins'];
        $r['notify_operations'] = (int)$r['notify_operations'];
        $r['notify_billing'] = (int)$r['notify_billing'];
    }
    unset($r);
    return $rows;
}

function render_template_string(string $tpl, array $vars): string {
    return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($m) use ($vars) {
        $k = strtolower($m[1]);
        return array_key_exists($k, $vars) ? (string)$vars[$k] : '';
    }, $tpl);
}

function resolve_template_recipients(PDO $db, array $tpl, string $requestedBy, string $excludeEmail): array {
    $recipients = [];
    if (!empty($tpl['notify_requester']) && $requestedBy !== '') {
        $reqEmail = resolve_exact_requester_email($db, $requestedBy, $excludeEmail);
        if ($reqEmail !== null) {
            $recipients[$reqEmail] = $reqEmail;
        }
    }
    $roles = [];
    if (!empty($tpl['notify_clients'])) $roles[] = 'client';
    if (!empty($tpl['notify_admins'])) $roles[] = 'admin';
    if (!empty($tpl['notify_operations'])) $roles[] = 'operations';
    if (!empty($tpl['notify_billing'])) $roles[] = 'billing';
    if (!empty($roles)) {
        foreach (get_active_users_by_roles($db, $roles, $excludeEmail) as $addr) {
            $recipients[$addr] = $addr;
        }
    }
    return array_values($recipients);
}

function format_portal_status_label(string $status): string {
    return match ($status) {
        'intake'           => 'Intake',
        'pending_approval' => 'Pending Client Approval',
        'active'           => 'Active',
        'backlog'          => 'Backlog',
        'waiting_deposit'  => 'Waiting Deposit',
        'completed'        => 'Completed',
        'billed'           => 'Billed',
        'non_billable'     => 'Non-Billable',
        default            => ucwords(str_replace('_', ' ', $status)),
    };
}

function build_portal_email_bodies(string $heading, array $rows, ?string $anchor = null, string $introText = ''): array {
    $portalUrl = get_portal_url();
    $linkUrl = $portalUrl !== '' ? ($portalUrl . ($anchor ? '/#' . ltrim($anchor, '#') : '')) : '';

    $textLines = [$heading, str_repeat('=', strlen($heading)), ''];
    if (trim($introText) !== '') {
        $textLines[] = trim($introText);
        $textLines[] = '';
    }
    foreach ($rows as $label => $val) {
        $textLines[] = "{$label}: {$val}";
    }
    if ($linkUrl !== '') {
        $textLines[] = '';
        $textLines[] = "Open Portal: {$linkUrl}";
    }

    $htmlRows = '';
    foreach ($rows as $label => $val) {
        $htmlRows .= '<tr>'
            . '<td style="padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:600;color:#475569;width:150px;vertical-align:top;">' . htmlspecialchars((string)$label) . '</td>'
            . '<td style="padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#0f172a;white-space:pre-line;">' . htmlspecialchars((string)$val) . '</td>'
            . '</tr>';
    }
    $introHtml = trim($introText) !== ''
        ? '<p style="margin:0 0 16px 0;font-size:14px;line-height:1.5;color:#334155;white-space:pre-line;">' . htmlspecialchars(trim($introText)) . '</p>'
        : '';
    $ctaHtml = $linkUrl !== ''
        ? '<p style="margin-top:20px;"><a href="' . htmlspecialchars($linkUrl) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:600;font-size:13px;">Open Portal</a></p>'
        : '';
    $html = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:600px;margin:0 auto;padding:20px;background:#f8fafc;color:#0f172a;">'
        . '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">'
        . '<div style="font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#4f46e5;margin-bottom:6px;">ICSC / Three Lanterns Portal</div>'
        . '<h2 style="margin:0 0 12px 0;font-size:18px;color:#0f172a;">' . htmlspecialchars($heading) . '</h2>'
        . $introHtml
        . '<table style="width:100%;border-collapse:collapse;font-size:13px;">' . $htmlRows . '</table>'
        . $ctaHtml
        . '</div></div>';

    return ['text' => implode("\n", $textLines), 'html' => $html];
}

function send_template_notification(PDO $db, string $templateKey, array $vars, array $rows, ?string $anchor = null, string $requestedBy = '', string $excludeEmail = ''): array {
    try {
        ensure_email_templates_table($db);
        $stmt = $db->prepare('SELECT * FROM email_templates WHERE template_key = :k LIMIT 1');
        $stmt->execute([':k' => $templateKey]);
        $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$tpl) {
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => "Unknown template: {$templateKey}"];
        }

        $subject = trim(render_template_string((string)$tpl['subject_template'], $vars));
        $heading = trim(render_template_string((string)$tpl['heading_template'], $vars));
        $intro = trim(render_template_string((string)$tpl['body_template'], $vars));

        $recipients = resolve_template_recipients($db, $tpl, $requestedBy, $excludeEmail);
        if (empty($recipients)) {
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => 'No recipients enabled/matched'];
        }
        if (!is_email_notifications_enabled($db)) {
            notify_log('SKIPPED', implode(', ', $recipients), $subject, 'email_notifications_enabled=0');
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => 'Email notifications disabled'];
        }
        if (empty($tpl['enabled'])) {
            notify_log('SKIPPED', implode(', ', $recipients), $subject, "template_disabled={$templateKey}");
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => "Template disabled: {$templateKey}"];
        }

        $bodies = build_portal_email_bodies($heading, $rows, $anchor, $intro);
        return send_smtp_mail($recipients, $subject, $bodies['text'], $bodies['html']);
    } catch (Throwable $e) {
        notify_log('FAILED', '', $templateKey, $e->getMessage());
        return ['ok' => false, 'sent' => false, 'skipped' => false, 'error' => $e->getMessage()];
    }
}

try {
    if ($action === 'dashboard' && $method === 'GET') {
        $user = require_auth();
        record_user_access($db, $user, 'visit');
        $settings = get_settings_map($db);

        $projects = $db->query("
            SELECT p.*,
                   inv.id AS fb_invoice_local_id,
                   inv.invoice_number AS fb_invoice_number,
                   inv.status AS fb_invoice_status,
                   COALESCE((SELECT SUM(hours) FROM time_logs t WHERE t.project_id = p.id), 0) AS logged_hours,
                   COALESCE((SELECT SUM(hours) FROM time_logs t WHERE t.project_id = p.id AND t.billed = 0), 0) AS unbilled_hours
            FROM projects p
            LEFT JOIN invoices inv ON inv.fb_invoice_id = p.freshbooks_invoice_id
            ORDER BY
                CASE p.status
                    WHEN 'intake' THEN 1
                    WHEN 'active' THEN 2
                    WHEN 'waiting_deposit' THEN 3
                    WHEN 'backlog' THEN 4
                    WHEN 'completed' THEN 5
                    WHEN 'billed' THEN 6
                    ELSE 7
                END,
                CASE COALESCE(p.request_type, 'project')
                    WHEN 'breakfix' THEN 0
                    WHEN 'task' THEN 1
                    ELSE 2
                END,
                COALESCE(p.total_score, 0) DESC,
                p.id DESC
        ")->fetchAll();

        $unbilledWip = 0.0;
        $unbilledWipHours = 0.0;
        foreach ($projects as &$p) {
            $p['id'] = (int)$p['id'];
            $p['fb_invoice_local_id'] = $p['fb_invoice_local_id'] !== null ? (int)$p['fb_invoice_local_id'] : null;
            $p['total_score'] = $p['total_score'] !== null ? (int)$p['total_score'] : null;
            $p['est_hours'] = (float)$p['est_hours'];
            $p['hourly_rate'] = (float)$p['hourly_rate'];
            $rt = $p['request_type'] ?? 'project';
            $p['request_type'] = in_array($rt, ['breakfix', 'task'], true) ? $rt : 'project';
            $rawLogged = (float)$p['logged_hours'];
            $rawUnbilled = (float)$p['unbilled_hours'];
            $p['logged_hours'] = round($rawLogged, 2);
            $p['unbilled_hours'] = round($rawUnbilled, 2);
            $p['billed_hours'] = round(max(0.0, $rawLogged - $rawUnbilled), 2);
            $isBillableOpen = !in_array($p['status'], ['billed', 'non_billable'], true);
            $p['unbilled_wip'] = $isBillableOpen ? round($rawUnbilled * $p['hourly_rate'], 2) : 0.0;
            $unbilledWip += $p['unbilled_wip'];
            if ($isBillableOpen) {
                $unbilledWipHours += $rawUnbilled;
            }
        }
        unset($p);

        $users = [];
        $accessLogs = [];
        if ($user['role'] === 'admin') {
            $users = $db->query('SELECT id, email, name, role, active, last_login_at, created_at FROM users ORDER BY id ASC')->fetchAll();
            try {
                ensure_access_logs_table($db);
                $accessLogs = $db->query('SELECT id, user_id, email, name, role, event_type, ip_address, location, user_agent, created_at FROM access_logs ORDER BY id DESC LIMIT 100')->fetchAll();
            } catch (Throwable $e) {
                $accessLogs = [];
            }
        }

        $invoices = [];
        try {
            $cols = $db->query("PRAGMA table_info(invoices)")->fetchAll(PDO::FETCH_ASSOC);
            $hasWo = false;
            foreach ($cols as $col) {
                if (($col['name'] ?? '') === 'written_off') {
                    $hasWo = true;
                    break;
                }
            }
            if (!$hasWo) {
                $db->exec("ALTER TABLE invoices ADD COLUMN written_off INTEGER NOT NULL DEFAULT 0");
            }
            $invoices = $db->query("SELECT id, fb_invoice_id, invoice_number, status, create_date, due_date, amount, outstanding, payment_url, lines_json, notes, COALESCE(written_off, 0) AS written_off, updated_at FROM invoices ORDER BY COALESCE(written_off, 0) ASC, CASE status WHEN 'overdue' THEN 1 WHEN 'sent' THEN 2 WHEN 'partial' THEN 3 WHEN 'draft' THEN 4 ELSE 5 END, create_date DESC, id DESC")->fetchAll();
            foreach ($invoices as &$invRow) {
                $invRow['written_off'] = (int)($invRow['written_off'] ?? 0);
            }
            unset($invRow);
        } catch (Throwable $e) {
            $invoices = [];
        }

        $unbilledLogs = [];
        try {
            $unbilledLogs = $db->query("
                SELECT t.id, t.project_id, t.hours, t.note, t.logged_at,
                       p.code, p.title, p.entity, COALESCE(p.request_type, 'project') AS request_type, p.status, p.hourly_rate
                FROM time_logs t
                JOIN projects p ON p.id = t.project_id
                WHERE t.billed = 0
                  AND p.status NOT IN ('billed', 'non_billable')
                ORDER BY t.logged_at DESC, t.id DESC
            ")->fetchAll();
            foreach ($unbilledLogs as &$ul) {
                $ul['id'] = (int)$ul['id'];
                $ul['project_id'] = (int)$ul['project_id'];
                $ul['hours'] = (float)$ul['hours'];
                $ul['hourly_rate'] = (float)$ul['hourly_rate'];
                $ul['amount'] = round($ul['hours'] * $ul['hourly_rate'], 2);
            }
            unset($ul);
        } catch (Throwable $e) {
            $unbilledLogs = [];
        }

        $clientActions = [];
        try {
            ensure_client_actions_table($db);
            $clientActions = $db->query("
                SELECT c.*, p.code AS project_code, p.title AS project_title
                FROM client_action_items c
                LEFT JOIN projects p ON p.id = c.project_id
                ORDER BY CASE WHEN c.status = 'open' THEN 0 ELSE 1 END, c.id DESC
            ")->fetchAll();
            foreach ($clientActions as &$ca) {
                $ca['id'] = (int)$ca['id'];
                $ca['project_id'] = $ca['project_id'] !== null ? (int)$ca['project_id'] : null;
            }
            unset($ca);
        } catch (Throwable $e) {
            $clientActions = [];
        }

        $hideBilling = ($user['role'] === 'operations');
        if ($hideBilling) {
            $invoices = [];
            $unbilledLogs = [];
            foreach ($projects as &$p) {
                $p['hourly_rate'] = null;
                $p['unbilled_wip'] = null;
                $p['fb_invoice_local_id'] = null;
                $p['fb_invoice_number'] = null;
                $p['fb_invoice_status'] = null;
                $p['freshbooks_invoice_id'] = null;
                $p['deposit_status'] = 'na';
            }
            unset($p);
        }

        $billingAudit = $user['role'] === 'admin' ? compute_billing_audit($db, $projects, $invoices) : null;

        $cashFlow = null;
        if (!$hideBilling) {
            $openInvUsd = 0.0;
            $openInvCount = 0;
            foreach ($invoices as $inv) {
                if (!empty($inv['written_off'])) {
                    continue;
                }
                $invSt = strtolower((string)($inv['status'] ?? ''));
                $out = (float)($inv['outstanding'] ?? 0);
                if ($invSt !== 'paid' && $out > 0) {
                    $openInvUsd += $out;
                    $openInvCount++;
                }
            }

            $activeRemUsd = 0.0;
            $activeRemHrs = 0.0;
            $activeCfCount = 0;
            $intakePendUsd = 0.0;
            $intakePendHrs = 0.0;
            $intakePendCount = 0;
            $backlogDepUsd = 0.0;
            $backlogDepHrs = 0.0;
            $backlogDepCount = 0;
            $depositUnlockUsd = 0.0;
            $cfItems = [];

            foreach ($projects as $p) {
                $st = (string)($p['status'] ?? '');
                if (in_array($st, ['billed', 'non_billable'], true)) {
                    continue;
                }
                $estHrs = (float)($p['est_hours'] ?? 0);
                $logHrs = (float)($p['logged_hours'] ?? 0);
                $unbHrs = (float)($p['unbilled_hours'] ?? 0);
                $rate = (float)($p['hourly_rate'] ?? 0);
                $unbUsd = (float)($p['unbilled_wip'] ?? 0);
                $remHrs = round(max(0.0, $estHrs - $logHrs), 2);
                $remUsd = round($remHrs * $rate, 2);
                $projTotal = round($unbUsd + $remUsd, 2);

                $isInProcess = in_array($st, ['active', 'completed'], true);
                $stage = $isInProcess ? 'in_process' : 'pipeline';

                if ($isInProcess) {
                    $activeRemUsd += $remUsd;
                    $activeRemHrs += $remHrs;
                    $activeCfCount++;
                } elseif (in_array($st, ['intake', 'pending_approval'], true)) {
                    $intakePendUsd += $remUsd;
                    $intakePendHrs += $remHrs;
                    $intakePendCount++;
                } else {
                    $backlogDepUsd += $remUsd;
                    $backlogDepHrs += $remHrs;
                    $backlogDepCount++;
                    if (($p['deposit_status'] ?? '') === 'required' && $estHrs > 0) {
                        $depositUnlockUsd += round(($estHrs * $rate) * 0.5, 2);
                    }
                }

                if ($projTotal > 0 || $estHrs > 0 || $unbUsd > 0) {
                    $cfItems[] = [
                        'id'                => (int)$p['id'],
                        'code'              => (string)$p['code'],
                        'title'             => (string)$p['title'],
                        'request_type'      => (string)($p['request_type'] ?? 'project'),
                        'entity'            => (string)($p['entity'] ?? 'ICSC'),
                        'status'            => $st,
                        'deposit_status'    => (string)($p['deposit_status'] ?? 'na'),
                        'stage'             => $stage,
                        'est_hours'         => $estHrs,
                        'logged_hours'      => $logHrs,
                        'unbilled_hours'    => $unbHrs,
                        'remaining_hours'   => $remHrs,
                        'hourly_rate'       => $rate,
                        'unbilled_wip'      => $unbUsd,
                        'remaining_est_usd' => $remUsd,
                        'projected_total'   => $projTotal,
                    ];
                }
            }

            usort($cfItems, function ($a, $b) {
                if ($a['stage'] !== $b['stage']) {
                    return $a['stage'] === 'in_process' ? -1 : 1;
                }
                return $b['projected_total'] <=> $a['projected_total'];
            });

            $openInvUsd = round($openInvUsd, 2);
            $unbWipRound = round($unbilledWip, 2);
            $activeRemUsd = round($activeRemUsd, 2);
            $intakePendUsd = round($intakePendUsd, 2);
            $backlogDepUsd = round($backlogDepUsd, 2);
            $inProcessProjectsUsd = round($unbWipRound + $activeRemUsd, 2);
            $nearTermTotal = round($openInvUsd + $inProcessProjectsUsd, 2);
            $pipelineTotal = round($intakePendUsd + $backlogDepUsd, 2);

            $cashFlow = [
                'open_invoices_usd'        => $openInvUsd,
                'open_invoices_count'      => $openInvCount,
                'unbilled_wip_usd'         => $unbWipRound,
                'unbilled_wip_hours'       => round($unbilledWipHours, 2),
                'active_remaining_usd'     => $activeRemUsd,
                'active_remaining_hours'   => round($activeRemHrs, 2),
                'active_count'             => $activeCfCount,
                'in_process_projects_usd'  => $inProcessProjectsUsd,
                'intake_pending_usd'       => $intakePendUsd,
                'intake_pending_hours'     => round($intakePendHrs, 2),
                'intake_pending_count'     => $intakePendCount,
                'backlog_deposit_usd'      => $backlogDepUsd,
                'backlog_deposit_hours'    => round($backlogDepHrs, 2),
                'backlog_deposit_count'    => $backlogDepCount,
                'deposit_unlock_usd'       => round($depositUnlockUsd, 2),
                'near_term_total_usd'      => $nearTermTotal,
                'pipeline_total_usd'       => $pipelineTotal,
                'total_projected_usd'      => round($nearTermTotal + $pipelineTotal, 2),
                'items'                    => $cfItems,
            ];
        }

        $smtpUser = trim((string)($ENV['SMTP_USER'] ?? ($ENV['GMAIL_IMAP_USER'] ?? '')));
        $smtpPass = (string)($ENV['SMTP_PASSWORD'] ?? ($ENV['GMAIL_IMAP_APP_PASSWORD'] ?? ''));
        $smtpFrom = trim((string)($ENV['SMTP_FROM_EMAIL'] ?? $smtpUser));
        $smtpConfigured = ($smtpUser !== '' && $smtpPass !== '' && !str_starts_with($smtpPass, 'your_') && filter_var($smtpFrom, FILTER_VALIDATE_EMAIL));

        echo json_encode([
            'user'         => $user,
            'settings'     => [
                'wip_cap_usd'                 => $hideBilling ? null : (float)($settings['wip_cap_usd'] ?? 2000),
                'default_rate_usd'            => $hideBilling ? null : (float)($settings['default_rate_usd'] ?? 90),
                'active_score_threshold'      => (int)($settings['active_score_threshold'] ?? 15),
                'overdue_lock'                => $hideBilling ? false : (($settings['overdue_lock'] ?? '0') === '1'),
                'billing_notify_email'        => $hideBilling ? '' : ($settings['billing_notify_email'] ?? 'billing@team-icsc.com'),
                'email_notifications_enabled' => ($settings['email_notifications_enabled'] ?? '1') !== '0',
                'smtp_configured'             => $user['role'] === 'admin' ? $smtpConfigured : false,
                'last_fb_sync'                => $settings['last_fb_sync'] ?? '',
            ],
            'unbilled_wip'       => $hideBilling ? null : round($unbilledWip, 2),
            'unbilled_wip_hours' => $hideBilling ? null : round($unbilledWipHours, 2),
            'cash_flow'      => $cashFlow,
            'projects'       => $projects,
            'invoices'       => $invoices,
            'unbilled_logs'  => $unbilledLogs,
            'client_actions' => $clientActions,
            'users'           => $users,
            'access_logs'     => $accessLogs,
            'billing_audit'   => $billingAudit,
            'email_templates' => $user['role'] === 'admin' ? get_email_templates($db) : [],
        ]);
        exit;
    }

    if ($action === 'create_project' && $method === 'POST') {
        $user = require_auth(['admin', 'operations', 'client']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $title = trim($data['title'] ?? '');
        $rawType = $data['request_type'] ?? 'project';
        $requestType = in_array($rawType, ['breakfix', 'task'], true) ? $rawType : 'project';
        $isTaskOrBreakfix = ($requestType !== 'project');
        $entity = trim($data['entity'] ?? 'ICSC');
        $goal = trim($data['problem_goal'] ?? '');
        $scope = trim($data['scope_details'] ?? '');
        $estHours = max(0, (float)($data['est_hours'] ?? 0));

        if ($title === '' || $goal === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Title and description are required']);
            exit;
        }

        $settings = get_settings_map($db);
        $rate = (float)($settings['default_rate_usd'] ?? 90.00);
        $threshold = (int)($settings['active_score_threshold'] ?? 15);

        $prefix = $isTaskOrBreakfix ? 'TSK' : 'PRJ';
        $seqStmt = $db->prepare("SELECT COALESCE(MAX(CAST(SUBSTR(code, 5) AS INTEGER)), 0) + 1 FROM projects WHERE code LIKE :pfx");
        $seqStmt->execute([':pfx' => $prefix . '-%']);
        $nextNum = (int)$seqStmt->fetchColumn();
        $code = sprintf('%s-%03d', $prefix, $nextNum);

        $rev = (!$isTaskOrBreakfix && isset($data['score_revenue']) && $data['score_revenue'] !== '') ? max(1, min(3, (int)$data['score_revenue'])) : null;
        $spd = (!$isTaskOrBreakfix && isset($data['score_speed'])   && $data['score_speed'] !== '')   ? max(1, min(3, (int)$data['score_speed']))   : null;
        $sav = (!$isTaskOrBreakfix && isset($data['score_savings']) && $data['score_savings'] !== '') ? max(1, min(3, (int)$data['score_savings'])) : null;
        $cx  = (!$isTaskOrBreakfix && isset($data['score_cx'])      && $data['score_cx'] !== '')      ? max(1, min(3, (int)$data['score_cx']))      : null;
        $upt = (!$isTaskOrBreakfix && isset($data['score_uptime'])  && $data['score_uptime'] !== '')  ? max(1, min(3, (int)$data['score_uptime']))  : null;

        $status = 'intake';
        $deposit = 'na';
        $reqApproval = !empty($data['require_client_approval']);
        if ($reqApproval) {
            $status = 'pending_approval';
        } elseif ($isTaskOrBreakfix) {
            $status = 'active';
            $deposit = 'na';
        } elseif (in_array($user['role'], ['admin', 'operations'], true) && $rev !== null && $spd !== null && $sav !== null && $cx !== null && $upt !== null) {
            $total = ($rev * 2) + ($spd * 2) + $sav + $cx + $upt;
            if ($total >= $threshold) {
                $status = 'active';
            } else {
                $status = 'backlog';
                $deposit = 'required';
            }
        }

        $stmt = $db->prepare('
            INSERT INTO projects (code, title, request_type, entity, requested_by, problem_goal, scope_details, status, score_revenue, score_speed, score_savings, score_cx, score_uptime, est_hours, hourly_rate, deposit_status)
            VALUES (:code, :title, :rtype, :entity, :req, :goal, :scope, :status, :rev, :spd, :sav, :cx, :upt, :hours, :rate, :dep)
        ');
        $stmt->execute([
            ':code'   => $code,
            ':title'  => $title,
            ':rtype'  => $requestType,
            ':entity' => $entity,
            ':req'    => $user['name'],
            ':goal'   => $goal,
            ':scope'  => $scope,
            ':status' => $status,
            ':rev'    => $rev,
            ':spd'    => $spd,
            ':sav'    => $sav,
            ':cx'     => $cx,
            ':upt'    => $upt,
            ':hours'  => $estHours,
            ':rate'   => $rate,
            ':dep'    => $deposit,
        ]);

        if ($status !== 'non_billable') {
            $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
            @exec($bgCmd);
        }

        $anchor = $isTaskOrBreakfix ? 'tasks' : 'queue';
        $typeLabel = $requestType === 'breakfix' ? 'Break / Fix' : ucfirst($requestType);
        $statusLabel = format_portal_status_label($status);
        if ($status === 'pending_approval') {
            $rows = [
                'Project'      => "{$code} — {$title}",
                'Type'         => $typeLabel,
                'Entity'       => $entity,
                'Submitted By' => (string)$user['name'],
                'Status'       => 'Pending Client Approval',
                'Summary'      => $goal,
            ];
            send_template_notification(
                $db,
                'approval_needed',
                [
                    'code'    => $code,
                    'title'   => $title,
                    'type'    => $typeLabel,
                    'entity'  => $entity,
                    'actor'   => (string)$user['name'],
                    'status'  => 'Pending Client Approval',
                    'summary' => $goal,
                    'note'    => '',
                ],
                $rows,
                $anchor,
                (string)($user['name'] ?? ''),
                (string)($user['email'] ?? '')
            );
        } else {
            $rows = [
                'Item'         => "{$code} — {$title}",
                'Type'         => $typeLabel,
                'Entity'       => $entity,
                'Submitted By' => (string)$user['name'],
                'Status'       => $statusLabel,
                'Summary'      => $goal,
            ];
            send_template_notification(
                $db,
                'project_submitted',
                [
                    'code'    => $code,
                    'title'   => $title,
                    'type'    => $typeLabel,
                    'entity'  => $entity,
                    'actor'   => (string)$user['name'],
                    'status'  => $statusLabel,
                    'summary' => $goal,
                ],
                $rows,
                $anchor,
                (string)($user['name'] ?? ''),
                (string)($user['email'] ?? '')
            );
        }

        echo json_encode(['ok' => true, 'code' => $code]);
        exit;
    }

    if ($action === 'score_project' && $method === 'POST') {
        $user = require_auth(['admin', 'operations']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);

        $pStmt = $db->prepare('SELECT * FROM projects WHERE id = :id');
        $pStmt->execute([':id' => $id]);
        $proj = $pStmt->fetch(PDO::FETCH_ASSOC);

        $rev = max(1, min(3, (int)($data['score_revenue'] ?? 1)));
        $spd = max(1, min(3, (int)($data['score_speed'] ?? 1)));
        $sav = max(1, min(3, (int)($data['score_savings'] ?? 1)));
        $cx  = max(1, min(3, (int)($data['score_cx'] ?? 1)));
        $upt = max(1, min(3, (int)($data['score_uptime'] ?? 1)));
        $scope = trim($data['scope_details'] ?? '');
        $estHours = max(0, (float)($data['est_hours'] ?? 0));

        $settings = get_settings_map($db);
        $defaultRate = (float)($settings['default_rate_usd'] ?? 90.00);
        $rawRate = $data['hourly_rate'] ?? '';
        $hourlyRate = ($rawRate !== '' && is_numeric($rawRate)) ? max(0, (float)$rawRate) : $defaultRate;

        $threshold = (int)($settings['active_score_threshold'] ?? 15);
        $total = ($rev * 2) + ($spd * 2) + $sav + $cx + $upt;

        $status = $data['status'] ?? ($total >= $threshold ? 'active' : 'backlog');
        $deposit = $data['deposit_status'] ?? ($total >= $threshold ? 'na' : 'required');

        $stmt = $db->prepare('
            UPDATE projects
            SET score_revenue = :rev, score_speed = :spd, score_savings = :sav, score_cx = :cx, score_uptime = :upt,
                scope_details = :scope, est_hours = :hours, hourly_rate = :rate, status = :status, deposit_status = :dep, updated_at = datetime("now")
            WHERE id = :id
        ');
        $stmt->execute([
            ':rev'    => $rev,
            ':spd'    => $spd,
            ':sav'    => $sav,
            ':cx'     => $cx,
            ':upt'    => $upt,
            ':scope'  => $scope,
            ':hours'  => $estHours,
            ':rate'   => $hourlyRate,
            ':status' => $status,
            ':dep'    => $deposit,
            ':id'     => $id,
        ]);

        if ($proj) {
            $statusLabel = format_portal_status_label($status);
            $depositLabel = $deposit === 'required' ? '50% upfront deposit required to unlock Active Queue' : 'Not Required';
            $rows = [
                'Project'   => $proj['code'] . ' — ' . $proj['title'],
                'Entity'    => (string)($proj['entity'] ?? 'ICSC'),
                'ROI Score' => "{$total} / 21 pts (Threshold: {$threshold} pts)",
                'Routed To' => $statusLabel,
            ];
            if ($deposit === 'required') {
                $rows['Deposit'] = $depositLabel;
            }
            send_template_notification(
                $db,
                'project_scored',
                [
                    'code'      => (string)$proj['code'],
                    'title'     => (string)$proj['title'],
                    'entity'    => (string)($proj['entity'] ?? 'ICSC'),
                    'actor'     => (string)$user['name'],
                    'score'     => (string)$total,
                    'threshold' => (string)$threshold,
                    'status'    => $statusLabel,
                    'deposit'   => $depositLabel,
                ],
                $rows,
                'queue',
                (string)($proj['requested_by'] ?? ''),
                (string)($user['email'] ?? '')
            );
        }

        echo json_encode(['ok' => true, 'total_score' => $total, 'status' => $status]);
        exit;
    }

    if ($action === 'log_time' && $method === 'POST') {
        require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $projectId = (int)($data['project_id'] ?? 0);
        $hours = (float)($data['hours'] ?? 0);
        $note = trim($data['note'] ?? 'Sprint engineering work');
        $rawLoggedAt = trim((string)($data['logged_at'] ?? ''));
        $loggedAt = null;
        if ($rawLoggedAt !== '') {
            $ts = strtotime($rawLoggedAt . (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $rawLoggedAt) ? '' : ' UTC'));
            if ($ts !== false) {
                $loggedAt = gmdate('Y-m-d H:i:s', $ts);
            }
        }

        if ($projectId <= 0 || $hours <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid project and positive hours required']);
            exit;
        }

        if ($loggedAt !== null) {
            $stmt = $db->prepare('INSERT INTO time_logs (project_id, hours, note, billed, logged_at) VALUES (:pid, :hrs, :note, 0, :logged_at)');
            $stmt->execute([':pid' => $projectId, ':hrs' => $hours, ':note' => $note, ':logged_at' => $loggedAt]);
        } else {
            $stmt = $db->prepare('INSERT INTO time_logs (project_id, hours, note, billed) VALUES (:pid, :hrs, :note, 0)');
            $stmt->execute([':pid' => $projectId, ':hrs' => $hours, ':note' => $note]);
        }

        $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
        @exec($bgCmd);

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'update_project_status' && $method === 'POST') {
        $user = require_auth(['admin', 'client', 'billing']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);

        $pStmt = $db->prepare('SELECT * FROM projects WHERE id = :id');
        $pStmt->execute([':id' => $id]);
        $origProj = $pStmt->fetch(PDO::FETCH_ASSOC);

        if ($user['role'] !== 'admin') {
            if (($data['deposit_status'] ?? '') === 'paid') {
                $stmt = $db->prepare('UPDATE projects SET deposit_status = "paid", status = "active", updated_at = datetime("now") WHERE id = :id');
                $stmt->execute([':id' => $id]);

                if ($origProj) {
                    send_template_notification(
                        $db,
                        'status_changed',
                        [
                            'code'            => (string)$origProj['code'],
                            'title'           => (string)$origProj['title'],
                            'entity'          => (string)($origProj['entity'] ?? 'ICSC'),
                            'actor'           => (string)$user['name'],
                            'previous_status' => format_portal_status_label((string)$origProj['status']),
                            'status'          => 'Active (Deposit Paid)',
                            'deposit'         => 'Paid',
                            'note'            => '50% upfront deposit approved',
                        ],
                        [
                            'Project'     => $origProj['code'] . ' — ' . $origProj['title'],
                            'Entity'      => (string)($origProj['entity'] ?? 'ICSC'),
                            'Approved By' => (string)$user['name'],
                            'New Status'  => 'Active (Deposit Paid)',
                        ],
                        in_array($origProj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue',
                        (string)($origProj['requested_by'] ?? ''),
                        (string)($user['email'] ?? '')
                    );
                }

                echo json_encode(['ok' => true]);
                exit;
            }
            http_response_code(403);
            echo json_encode(['error' => 'Only admin can change project workflow status']);
            exit;
        }

        $status = $data['status'] ?? 'active';
        $deposit = $data['deposit_status'] ?? 'na';
        $stmt = $db->prepare('UPDATE projects SET status = :status, deposit_status = :dep, updated_at = datetime("now") WHERE id = :id');
        $stmt->execute([':status' => $status, ':dep' => $deposit, ':id' => $id]);

        if ($status === 'billed') {
            $db->prepare('UPDATE time_logs SET billed = 1 WHERE project_id = :id')->execute([':id' => $id]);
        }

        if (in_array($status, ['billed', 'non_billable', 'active', 'completed'], true)) {
            $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
            @exec($bgCmd);
        }

        if ($origProj && ($status !== $origProj['status'] || $deposit !== $origProj['deposit_status'])) {
            $statusLabel = format_portal_status_label($status);
            if ($deposit === 'paid' && $origProj['deposit_status'] !== 'paid') {
                $statusLabel .= ' (Deposit Paid)';
            }
            $prevLabel = format_portal_status_label((string)$origProj['status']);
            send_template_notification(
                $db,
                'status_changed',
                [
                    'code'            => (string)$origProj['code'],
                    'title'           => (string)$origProj['title'],
                    'entity'          => (string)($origProj['entity'] ?? 'ICSC'),
                    'actor'           => (string)$user['name'],
                    'previous_status' => $prevLabel,
                    'status'          => $statusLabel,
                    'deposit'         => $deposit === 'required' ? '50% deposit required' : ($deposit === 'paid' ? 'Paid' : 'Not Required'),
                    'note'            => '',
                ],
                [
                    'Project'         => $origProj['code'] . ' — ' . $origProj['title'],
                    'Entity'          => (string)($origProj['entity'] ?? 'ICSC'),
                    'Previous Status' => $prevLabel,
                    'New Status'      => $statusLabel,
                ],
                in_array($origProj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue',
                (string)($origProj['requested_by'] ?? ''),
                (string)($user['email'] ?? '')
            );
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'sync_freshbooks' && $method === 'POST') {
        require_auth(['admin', 'client', 'billing']);
        $settings = get_settings_map($db);
        $lastSync = $settings['last_fb_sync'] ?? '';
        if ($lastSync !== '') {
            $elapsed = time() - strtotime($lastSync . ' UTC');
            if ($elapsed >= 0 && $elapsed < 30) {
                echo json_encode(['ok' => true, 'throttled' => true, 'wait' => 30 - $elapsed]);
                exit;
            }
        }
        $cmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        if ($code !== 0) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'FreshBooks sync failed: ' . implode(' ', $output)]);
            exit;
        }
        echo json_encode(['ok' => true, 'output' => implode(' ', $output)]);
        exit;
    }

    if ($action === 'approve_project' && $method === 'POST') {
        $user = require_auth(['admin', 'operations', 'client']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);

        $stmt = $db->prepare('SELECT * FROM projects WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $proj = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$proj) {
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            exit;
        }

        if (in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true)) {
            $newStatus = 'active';
            $newDeposit = 'na';
        } else {
            $settings = get_settings_map($db);
            $threshold = (int)($settings['active_score_threshold'] ?? 15);
            $rev = (int)($proj['score_revenue'] ?? 1);
            $spd = (int)($proj['score_speed'] ?? 1);
            $sav = (int)($proj['score_savings'] ?? 1);
            $cx  = (int)($proj['score_cx'] ?? 1);
            $upt = (int)($proj['score_uptime'] ?? 1);
            $total = ($rev * 2) + ($spd * 2) + $sav + $cx + $upt;

            $newStatus = ($total >= $threshold) ? 'active' : 'backlog';
            $newDeposit = ($total >= $threshold) ? 'na' : 'required';
        }

        $upd = $db->prepare('UPDATE projects SET status = :status, deposit_status = :dep, updated_at = datetime("now") WHERE id = :id');
        $upd->execute([':status' => $newStatus, ':dep' => $newDeposit, ':id' => $id]);

        $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
        @exec($bgCmd);

        $statusLabel = format_portal_status_label($newStatus);
        $depositLabel = $newDeposit === 'required' ? '50% deposit required' : 'Not Required';
        $rows = [
            'Project'     => $proj['code'] . ' — ' . $proj['title'],
            'Entity'      => (string)($proj['entity'] ?? 'ICSC'),
            'Approved By' => (string)$user['name'],
            'Routed To'   => $statusLabel,
        ];
        if ($newDeposit === 'required') {
            $rows['Deposit'] = $depositLabel;
        }
        send_template_notification(
            $db,
            'project_approved',
            [
                'code'    => (string)$proj['code'],
                'title'   => (string)$proj['title'],
                'entity'  => (string)($proj['entity'] ?? 'ICSC'),
                'actor'   => (string)$user['name'],
                'status'  => $statusLabel,
                'deposit' => $depositLabel,
            ],
            $rows,
            in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue',
            (string)($proj['requested_by'] ?? ''),
            (string)($user['email'] ?? '')
        );

        echo json_encode(['ok' => true, 'status' => $newStatus, 'deposit_status' => $newDeposit]);
        exit;
    }

    if ($action === 'project_logs' && $method === 'GET') {
        require_auth(['admin', 'operations', 'client', 'billing']);
        $projectId = (int)($_GET['project_id'] ?? 0);
        $db->exec("CREATE TABLE IF NOT EXISTS project_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE, user_name TEXT NOT NULL, summary TEXT NOT NULL, note TEXT DEFAULT '', created_at TEXT NOT NULL DEFAULT (datetime('now')))");
        $stmt = $db->prepare('SELECT id, user_name, summary, note, created_at FROM project_logs WHERE project_id = :pid ORDER BY id DESC');
        $stmt->execute([':pid' => $projectId]);
        echo json_encode(['ok' => true, 'logs' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    if ($action === 'edit_project' && $method === 'POST') {
        $user = require_auth(['admin', 'operations']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);

        $stmt = $db->prepare('SELECT * FROM projects WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $orig = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$orig) {
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            exit;
        }

        $title = trim($data['title'] ?? $orig['title']);
        $rawType = $data['request_type'] ?? ($orig['request_type'] ?? 'project');
        $requestType = in_array($rawType, ['breakfix', 'task'], true) ? $rawType : 'project';
        $allowedStatuses = $user['role'] === 'operations'
            ? ['intake', 'pending_approval', 'active', 'backlog', 'waiting_deposit']
            : ['intake', 'pending_approval', 'active', 'backlog', 'waiting_deposit', 'completed', 'billed', 'non_billable'];
        $rawStatus = $data['status'] ?? $orig['status'];
        $status = ($user['role'] === 'operations' && in_array($orig['status'], ['completed', 'billed', 'non_billable'], true))
            ? $orig['status']
            : (in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : $orig['status']);
        $entity = trim($data['entity'] ?? $orig['entity']);
        $reqBy = trim($data['requested_by'] ?? $orig['requested_by']);
        $goal = trim($data['problem_goal'] ?? $orig['problem_goal']);
        $scope = trim($data['scope_details'] ?? ($orig['scope_details'] ?? ''));
        $estHours = max(0, (float)($data['est_hours'] ?? $orig['est_hours']));
        $hourlyRate = $user['role'] === 'operations'
            ? (float)$orig['hourly_rate']
            : max(0, (float)($data['hourly_rate'] ?? $orig['hourly_rate']));
        $note = trim($data['edit_note'] ?? '');

        if ($title === '' || $goal === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Title and Problem / Goal are required']);
            exit;
        }

        $changes = [];
        $origRawType = $orig['request_type'] ?? 'project';
        $origType = in_array($origRawType, ['breakfix', 'task'], true) ? $origRawType : 'project';
        if ($requestType !== $origType) $changes[] = "Type: {$origType} → {$requestType}";
        if ($status !== $orig['status']) $changes[] = "Status: {$orig['status']} → {$status}";
        if ($title !== $orig['title']) $changes[] = "Title: \"{$orig['title']}\" → \"{$title}\"";
        if ($entity !== $orig['entity']) $changes[] = "Entity: {$orig['entity']} → {$entity}";
        if ($reqBy !== $orig['requested_by']) $changes[] = "Requested By: {$orig['requested_by']} → {$reqBy}";
        if (abs($estHours - (float)$orig['est_hours']) > 0.001) $changes[] = "Est Hours: {$orig['est_hours']}h → {$estHours}h";
        if (abs($hourlyRate - (float)$orig['hourly_rate']) > 0.001) $changes[] = "Rate: \${$orig['hourly_rate']} → \${$hourlyRate}";
        if ($goal !== $orig['problem_goal']) $changes[] = "Updated Problem / Goal";
        if ($scope !== trim($orig['scope_details'] ?? '')) $changes[] = "Updated Scope & Deliverables";

        $depositStatus = $orig['deposit_status'] ?? 'na';
        if ($depositStatus === 'required' && in_array($status, ['intake', 'pending_approval'], true)) {
            $depositStatus = 'na';
        } elseif ($depositStatus === 'required' && $status === 'active') {
            $settings = get_settings_map($db);
            $threshold = (int)($settings['active_score_threshold'] ?? 15);
            if ($orig['total_score'] !== null && (int)$orig['total_score'] >= $threshold) {
                $depositStatus = 'na';
            }
        }

        $upd = $db->prepare('
            UPDATE projects
            SET title = :title, request_type = :rtype, status = :status, deposit_status = :dep, entity = :entity, requested_by = :req, problem_goal = :goal,
                scope_details = :scope, est_hours = :hours, hourly_rate = :rate, updated_at = datetime("now")
            WHERE id = :id
        ');
        $upd->execute([
            ':title'  => $title,
            ':rtype'  => $requestType,
            ':status' => $status,
            ':dep'    => $depositStatus,
            ':entity' => $entity,
            ':req'    => $reqBy,
            ':goal'   => $goal,
            ':scope'  => $scope,
            ':hours'  => $estHours,
            ':rate'   => $hourlyRate,
            ':id'     => $id,
        ]);

        if ($status === 'billed' && $orig['status'] !== 'billed') {
            $db->prepare('UPDATE time_logs SET billed = 1 WHERE project_id = :id')->execute([':id' => $id]);
        }

        $db->exec("CREATE TABLE IF NOT EXISTS project_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE, user_name TEXT NOT NULL, summary TEXT NOT NULL, note TEXT DEFAULT '', created_at TEXT NOT NULL DEFAULT (datetime('now')))");
        if (!empty($changes) || $note !== '') {
            $summary = !empty($changes) ? implode('; ', $changes) : 'Project details reviewed';
            $logStmt = $db->prepare('INSERT INTO project_logs (project_id, user_name, summary, note) VALUES (:pid, :uname, :summary, :note)');
            $logStmt->execute([
                ':pid'     => $id,
                ':uname'   => $user['name'],
                ':summary' => $summary,
                ':note'    => $note,
            ]);
        }

        if ($status !== 'non_billable' || !empty($orig['fb_project_id'])) {
            $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
            @exec($bgCmd);
        }

        if ($status !== $orig['status']) {
            $anchor = in_array($requestType, ['breakfix', 'task'], true) ? 'tasks' : 'queue';
            $statusLabel = format_portal_status_label($status);
            $prevLabel = format_portal_status_label((string)$orig['status']);
            if ($status === 'pending_approval') {
                $rows = [
                    'Project'      => $orig['code'] . ' — ' . $title,
                    'Entity'       => $entity,
                    'Requested By' => $reqBy,
                    'Status'       => 'Pending Client Approval',
                    'Est. Hours'   => $estHours . 'h',
                ];
                if ($note !== '') {
                    $rows['Note'] = $note;
                }
                send_template_notification(
                    $db,
                    'approval_needed',
                    [
                        'code'    => (string)$orig['code'],
                        'title'   => $title,
                        'type'    => ucfirst($requestType),
                        'entity'  => $entity,
                        'actor'   => (string)$user['name'],
                        'status'  => 'Pending Client Approval',
                        'summary' => $goal,
                        'note'    => $note,
                    ],
                    $rows,
                    $anchor,
                    $reqBy,
                    (string)($user['email'] ?? '')
                );
            } else {
                $rows = [
                    'Project'         => $orig['code'] . ' — ' . $title,
                    'Entity'          => $entity,
                    'Previous Status' => $prevLabel,
                    'New Status'      => $statusLabel,
                ];
                if ($note !== '') {
                    $rows['Note'] = $note;
                }
                send_template_notification(
                    $db,
                    'status_changed',
                    [
                        'code'            => (string)$orig['code'],
                        'title'           => $title,
                        'entity'          => $entity,
                        'actor'           => (string)$user['name'],
                        'previous_status' => $prevLabel,
                        'status'          => $statusLabel,
                        'deposit'         => $depositStatus === 'required' ? '50% deposit required' : ($depositStatus === 'paid' ? 'Paid' : 'Not Required'),
                        'note'            => $note,
                    ],
                    $rows,
                    $anchor,
                    $reqBy,
                    (string)($user['email'] ?? '')
                );
            }
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'revert_billable' && $method === 'POST') {
        $user = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);

        $stmt = $db->prepare('SELECT * FROM projects WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $proj = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$proj) {
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            exit;
        }

        if (in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true)) {
            $newStatus = 'active';
            $newDeposit = 'na';
        } else {
            $settings = get_settings_map($db);
            $threshold = (int)($settings['active_score_threshold'] ?? 15);
            $rev = (int)($proj['score_revenue'] ?? 1);
            $spd = (int)($proj['score_speed'] ?? 1);
            $sav = (int)($proj['score_savings'] ?? 1);
            $cx  = (int)($proj['score_cx'] ?? 1);
            $upt = (int)($proj['score_uptime'] ?? 1);
            $total = ($rev * 2) + ($spd * 2) + $sav + $cx + $upt;

            $newStatus = ($total >= $threshold) ? 'active' : 'backlog';
            $newDeposit = ($total >= $threshold) ? 'na' : 'required';
        }

        $upd = $db->prepare('UPDATE projects SET status = :status, deposit_status = :dep, updated_at = datetime("now") WHERE id = :id');
        $upd->execute([':status' => $newStatus, ':dep' => $newDeposit, ':id' => $id]);

        $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
        @exec($bgCmd);

        $statusLabel = format_portal_status_label($newStatus);
        $depositLabel = $newDeposit === 'required' ? '50% deposit required to unlock Active Queue' : 'Not Required';
        $rows = [
            'Project'    => $proj['code'] . ' — ' . $proj['title'],
            'Entity'     => (string)($proj['entity'] ?? 'ICSC'),
            'New Status' => $statusLabel,
        ];
        if ($newDeposit === 'required') {
            $rows['Deposit'] = $depositLabel;
        }
        send_template_notification(
            $db,
            'status_changed',
            [
                'code'            => (string)$proj['code'],
                'title'           => (string)$proj['title'],
                'entity'          => (string)($proj['entity'] ?? 'ICSC'),
                'actor'           => (string)$user['name'],
                'previous_status' => format_portal_status_label((string)($proj['status'] ?? 'non_billable')),
                'status'          => $statusLabel,
                'deposit'         => $depositLabel,
                'note'            => 'Restored to billable queue',
            ],
            $rows,
            in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue',
            (string)($proj['requested_by'] ?? ''),
            (string)($user['email'] ?? '')
        );

        echo json_encode(['ok' => true, 'status' => $newStatus, 'deposit_status' => $newDeposit]);
        exit;
    }

    if ($action === 'update_settings' && $method === 'POST') {
        require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $upd = $db->prepare('INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value');

        if (isset($data['wip_cap_usd'])) {
            $upd->execute([':k' => 'wip_cap_usd', ':v' => number_format((float)$data['wip_cap_usd'], 2, '.', '')]);
        }
        if (isset($data['default_rate_usd'])) {
            $upd->execute([':k' => 'default_rate_usd', ':v' => number_format(max(0, (float)$data['default_rate_usd']), 2, '.', '')]);
        }
        if (isset($data['overdue_lock'])) {
            $isLocked = !empty($data['overdue_lock']);
            $upd->execute([':k' => 'overdue_lock', ':v' => $isLocked ? '1' : '0']);
            $upd->execute([':k' => 'overdue_lock_override', ':v' => $isLocked ? '' : 'off']);
        }
        if (isset($data['billing_notify_email'])) {
            $upd->execute([':k' => 'billing_notify_email', ':v' => trim($data['billing_notify_email'])]);
        }
        if (array_key_exists('email_notifications_enabled', $data)) {
            $upd->execute([':k' => 'email_notifications_enabled', ':v' => !empty($data['email_notifications_enabled']) ? '1' : '0']);
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'save_user' && $method === 'POST') {
        require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $email = strtolower(trim($data['email'] ?? ''));
        $name = trim($data['name'] ?? '');
        $role = in_array($data['role'] ?? '', ['admin', 'client', 'billing', 'operations'], true) ? $data['role'] : 'client';
        $active = !empty($data['active']) ? 1 : 0;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid email address required']);
            exit;
        }
        if ($name === '') {
            $name = explode('@', $email)[0];
        }

        $stmt = $db->prepare('
            INSERT INTO users (email, name, role, active)
            VALUES (:email, :name, :role, :active)
            ON CONFLICT(email) DO UPDATE SET
                name = excluded.name,
                role = excluded.role,
                active = excluded.active
        ');
        $stmt->execute([
            ':email'  => $email,
            ':name'   => $name,
            ':role'   => $role,
            ':active' => $active,
        ]);

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'create_client_action' && $method === 'POST') {
        $user = require_auth(['admin', 'operations']);
        ensure_client_actions_table($db);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $title = trim($data['title'] ?? '');
        $details = trim($data['details'] ?? '');
        $entity = trim($data['entity'] ?? 'ICSC');
        $waitingOn = trim($data['waiting_on'] ?? '');
        $projectId = !empty($data['project_id']) ? (int)$data['project_id'] : null;

        if ($title === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Action title is required']);
            exit;
        }

        $stmt = $db->prepare('
            INSERT INTO client_action_items (project_id, entity, title, details, waiting_on, status, created_by)
            VALUES (:pid, :entity, :title, :details, :waiting, "open", :cby)
        ');
        $stmt->execute([
            ':pid'     => $projectId,
            ':entity'  => $entity,
            ':title'   => $title,
            ':details' => $details,
            ':waiting' => $waitingOn,
            ':cby'     => $user['name'],
        ]);
        $newId = (int)$db->lastInsertId();

        $rows = [
            'Action Needed' => $title,
            'Entity'        => $entity,
            'Posted By'     => (string)$user['name'],
        ];
        if ($waitingOn !== '') {
            $rows['Waiting On'] = $waitingOn;
        }
        $projDisplay = 'General';
        if ($projectId) {
            $pStmt = $db->prepare('SELECT code, title FROM projects WHERE id = :pid');
            $pStmt->execute([':pid' => $projectId]);
            if ($pRow = $pStmt->fetch(PDO::FETCH_ASSOC)) {
                $projDisplay = $pRow['code'] . ' — ' . $pRow['title'];
                $rows['Linked Project'] = $projDisplay;
            }
        }
        if ($details !== '') {
            $rows['Details'] = $details;
        }
        send_template_notification(
            $db,
            'client_action_created',
            [
                'title'      => $title,
                'entity'     => $entity,
                'actor'      => (string)$user['name'],
                'waiting_on' => $waitingOn !== '' ? $waitingOn : 'Client',
                'project'    => $projDisplay,
                'details'    => $details,
            ],
            $rows,
            'client-actions',
            '',
            (string)($user['email'] ?? '')
        );

        echo json_encode(['ok' => true, 'id' => $newId]);
        exit;
    }

    if ($action === 'update_client_action' && $method === 'POST') {
        require_auth(['admin', 'operations']);
        ensure_client_actions_table($db);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        $title = trim($data['title'] ?? '');
        $details = trim($data['details'] ?? '');
        $entity = trim($data['entity'] ?? 'ICSC');
        $waitingOn = trim($data['waiting_on'] ?? '');
        $projectId = !empty($data['project_id']) ? (int)$data['project_id'] : null;
        $status = ($data['status'] ?? 'open') === 'resolved' ? 'resolved' : 'open';

        if ($id <= 0 || $title === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Valid ID and title are required']);
            exit;
        }

        $stmt = $db->prepare('
            UPDATE client_action_items
            SET project_id = :pid, entity = :entity, title = :title, details = :details, waiting_on = :waiting,
                status = :status, updated_at = datetime("now")
            WHERE id = :id
        ');
        $stmt->execute([
            ':pid'     => $projectId,
            ':entity'  => $entity,
            ':title'   => $title,
            ':details' => $details,
            ':waiting' => $waitingOn,
            ':status'  => $status,
            ':id'      => $id,
        ]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'resolve_client_action' && $method === 'POST') {
        $user = require_auth(['admin', 'operations', 'client', 'billing']);
        ensure_client_actions_table($db);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        $status = ($data['status'] ?? 'resolved') === 'open' ? 'open' : 'resolved';
        $clientNote = trim($data['client_note'] ?? '');

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Valid ID required']);
            exit;
        }

        $caStmt = $db->prepare('SELECT c.*, p.code AS project_code, p.title AS project_title FROM client_action_items c LEFT JOIN projects p ON p.id = c.project_id WHERE c.id = :id');
        $caStmt->execute([':id' => $id]);
        $caItem = $caStmt->fetch(PDO::FETCH_ASSOC);

        if ($status === 'resolved') {
            $stmt = $db->prepare('
                UPDATE client_action_items
                SET status = "resolved",
                    client_note = CASE WHEN :note != "" THEN :note ELSE client_note END,
                    resolved_by = :rby,
                    resolved_at = datetime("now"),
                    updated_at = datetime("now")
                WHERE id = :id
            ');
            $stmt->execute([':note' => $clientNote, ':rby' => $user['name'], ':id' => $id]);

            if ($caItem) {
                $noteDisplay = $clientNote !== '' ? $clientNote : '—';
                $projDisplay = !empty($caItem['project_code'])
                    ? ($caItem['project_code'] . ' — ' . ($caItem['project_title'] ?? ''))
                    : 'General';
                $rows = [
                    'Action Item'    => (string)$caItem['title'],
                    'Entity'         => (string)($caItem['entity'] ?? 'ICSC'),
                    'Linked Project' => $projDisplay,
                    'Resolved By'    => (string)$user['name'],
                ];
                if ($clientNote !== '') {
                    $rows['Client Note'] = $clientNote;
                }
                send_template_notification(
                    $db,
                    'client_action_resolved',
                    [
                        'title'   => (string)$caItem['title'],
                        'entity'  => (string)($caItem['entity'] ?? 'ICSC'),
                        'actor'   => (string)$user['name'],
                        'project' => $projDisplay,
                        'note'    => $noteDisplay,
                    ],
                    $rows,
                    'client-actions',
                    '',
                    (string)($user['email'] ?? '')
                );
            }
        } else {
            $stmt = $db->prepare('
                UPDATE client_action_items
                SET status = "open",
                    client_note = CASE WHEN :note != "" THEN :note ELSE client_note END,
                    resolved_by = "",
                    resolved_at = NULL,
                    updated_at = datetime("now")
                WHERE id = :id
            ');
            $stmt->execute([':note' => $clientNote, ':id' => $id]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'delete_client_action' && $method === 'POST') {
        require_auth(['admin', 'operations']);
        ensure_client_actions_table($db);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        $db->prepare('DELETE FROM client_action_items WHERE id = :id')->execute([':id' => $id]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'save_email_template' && $method === 'POST') {
        require_auth(['admin']);
        ensure_email_templates_table($db);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $key = trim((string)($data['template_key'] ?? ''));
        $defaults = get_default_email_templates();
        if ($key === '' || !isset($defaults[$key])) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email template key']);
            exit;
        }

        if (!empty($data['reset'])) {
            $def = $defaults[$key];
            $upd = $db->prepare('
                UPDATE email_templates
                SET enabled = :enabled,
                    subject_template = :subj,
                    heading_template = :head,
                    body_template = :body,
                    notify_requester = :nreq,
                    notify_clients = :ncli,
                    notify_admins = :nadm,
                    notify_operations = :nops,
                    notify_billing = :nbil,
                    updated_at = datetime("now")
                WHERE template_key = :key
            ');
            $upd->execute([
                ':enabled' => $def['enabled'],
                ':subj'    => $def['subject_template'],
                ':head'    => $def['heading_template'],
                ':body'    => $def['body_template'],
                ':nreq'    => $def['notify_requester'],
                ':ncli'    => $def['notify_clients'],
                ':nadm'    => $def['notify_admins'],
                ':nops'    => $def['notify_operations'],
                ':nbil'    => $def['notify_billing'],
                ':key'     => $key,
            ]);
        } else {
            $subj = trim((string)($data['subject_template'] ?? ''));
            $head = trim((string)($data['heading_template'] ?? ''));
            $body = trim((string)($data['body_template'] ?? ''));
            if ($subj === '' || $head === '') {
                http_response_code(400);
                echo json_encode(['error' => 'Subject and heading templates are required']);
                exit;
            }
            $upd = $db->prepare('
                UPDATE email_templates
                SET enabled = :enabled,
                    subject_template = :subj,
                    heading_template = :head,
                    body_template = :body,
                    notify_requester = :nreq,
                    notify_clients = :ncli,
                    notify_admins = :nadm,
                    notify_operations = :nops,
                    notify_billing = :nbil,
                    updated_at = datetime("now")
                WHERE template_key = :key
            ');
            $upd->execute([
                ':enabled' => !empty($data['enabled']) ? 1 : 0,
                ':subj'    => $subj,
                ':head'    => $head,
                ':body'    => $body,
                ':nreq'    => !empty($data['notify_requester']) ? 1 : 0,
                ':ncli'    => !empty($data['notify_clients']) ? 1 : 0,
                ':nadm'    => !empty($data['notify_admins']) ? 1 : 0,
                ':nops'    => !empty($data['notify_operations']) ? 1 : 0,
                ':nbil'    => !empty($data['notify_billing']) ? 1 : 0,
                ':key'     => $key,
            ]);
        }

        echo json_encode(['ok' => true, 'email_templates' => get_email_templates($db)]);
        exit;
    }

    if ($action === 'send_test_email' && $method === 'POST') {
        $user = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $to = strtolower(trim((string)($data['to'] ?? ($user['email'] ?? ''))));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Valid recipient email address required']);
            exit;
        }
        $tplKey = trim((string)($data['template_key'] ?? ''));
        if ($tplKey !== '') {
            ensure_email_templates_table($db);
            $stmt = $db->prepare('SELECT * FROM email_templates WHERE template_key = :k LIMIT 1');
            $stmt->execute([':k' => $tplKey]);
            $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$tpl) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Email template not found']);
                exit;
            }
            $sampleVars = [
                'code'            => 'PRJ-042',
                'title'           => 'Sample Portal Notification',
                'type'            => 'Project',
                'entity'          => 'ICSC',
                'actor'           => (string)($user['name'] ?? 'Admin'),
                'previous_status' => 'Intake',
                'status'          => 'Active',
                'score'           => '18',
                'threshold'       => '15',
                'deposit'         => 'Not Required',
                'waiting_on'      => 'Client',
                'project'         => 'PRJ-042 — Sample Portal Notification',
                'details'         => 'Sample details text for template preview.',
                'summary'         => 'Sample project summary for template preview.',
                'note'            => 'Sample note from test send.',
            ];
            $subject = '[TEST] ' . render_template_string((string)$tpl['subject_template'], $sampleVars);
            $heading = render_template_string((string)$tpl['heading_template'], $sampleVars);
            $intro = render_template_string((string)$tpl['body_template'], $sampleVars);
            $rows = [
                'Template' => (string)$tpl['label'] . " ({$tplKey})",
                'Project'  => 'PRJ-042 — Sample Portal Notification',
                'Entity'   => 'ICSC',
                'Status'   => 'Active',
                'Sent By'  => (string)($user['name'] ?? '') . ' (' . (string)($user['email'] ?? '') . ')',
            ];
            $bodies = build_portal_email_bodies($heading, $rows, 'admin', $intro);
            $res = send_smtp_mail($to, $subject, $bodies['text'], $bodies['html']);
        } else {
            $rows = [
                'Sent By'       => (string)($user['name'] ?? '') . ' (' . (string)($user['email'] ?? '') . ')',
                'Timestamp'     => gmdate('Y-m-d H:i:s') . ' UTC',
                'Notifications' => is_email_notifications_enabled($db) ? 'Enabled' : 'Disabled (test email sent directly)',
            ];
            $bodies = build_portal_email_bodies('Portal SMTP Test Email', $rows, 'admin');
            $res = send_smtp_mail($to, '[Portal] SMTP Test Email — ICSC / Three Lanterns', $bodies['text'], $bodies['html']);
        }
        echo json_encode([
            'ok'      => (bool)$res['sent'],
            'to'      => $to,
            'skipped' => (bool)($res['skipped'] ?? false),
            'error'   => (string)($res['error'] ?? ''),
        ]);
        exit;
    }

    if ($action === 'toggle_invoice_writeoff' && $method === 'POST') {
        require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        $wo = !empty($data['written_off']) ? 1 : 0;

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Valid invoice ID required']);
            exit;
        }

        $cols = $db->query("PRAGMA table_info(invoices)")->fetchAll(PDO::FETCH_ASSOC);
        $hasWo = false;
        foreach ($cols as $col) {
            if (($col['name'] ?? '') === 'written_off') {
                $hasWo = true;
                break;
            }
        }
        if (!$hasWo) {
            $db->exec("ALTER TABLE invoices ADD COLUMN written_off INTEGER NOT NULL DEFAULT 0");
        }

        $stmt = $db->prepare('UPDATE invoices SET written_off = :wo WHERE id = :id');
        $stmt->execute([':wo' => $wo, ':id' => $id]);

        $ovOverride = (string)($db->query("SELECT value FROM settings WHERE key = 'overdue_lock_override'")->fetchColumn() ?: '');
        $hasOverdue = (int)$db->query("SELECT COUNT(*) FROM invoices WHERE status = 'overdue' AND COALESCE(written_off, 0) = 0")->fetchColumn() > 0;
        if (!$hasOverdue) {
            $db->exec("DELETE FROM settings WHERE key = 'overdue_lock_override'");
            $db->exec("INSERT INTO settings (key, value) VALUES ('overdue_lock', '0') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        } elseif ($ovOverride !== 'off') {
            $db->exec("INSERT INTO settings (key, value) VALUES ('overdue_lock', '1') ON CONFLICT(key) DO UPDATE SET value = excluded.value");
        }

        echo json_encode(['ok' => true, 'written_off' => $wo]);
        exit;
    }

    if ($action === 'generate_invoice' && $method === 'POST') {
        $adminUser = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $rawIds = $data['time_log_ids'] ?? [];
        $timeLogIds = array_values(array_unique(array_filter(array_map('intval', is_array($rawIds) ? $rawIds : []), fn($v) => $v > 0)));
        $createDate = trim((string)($data['create_date'] ?? '')) ?: date('Y-m-d');
        $dueDate = trim((string)($data['due_date'] ?? '')) ?: date('Y-m-d', strtotime('+30 days'));
        $notes = trim((string)($data['notes'] ?? ''));
        $lineMode = (($data['line_mode'] ?? 'grouped') === 'itemized') ? 'itemized' : 'grouped';
        $ackWarnings = !empty($data['acknowledge_audit_warnings']);

        if (count($timeLogIds) === 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Select at least one unbilled time entry.']);
            exit;
        }

        $placeholders = implode(',', array_fill(0, count($timeLogIds), '?'));
        $stmt = $db->prepare("
            SELECT t.id, t.project_id, t.hours, t.note, t.billed, t.freshbooks_time_entry_id, t.logged_at,
                   p.code, p.title, p.entity, p.status AS project_status, p.hourly_rate, p.freshbooks_invoice_id
            FROM time_logs t
            JOIN projects p ON p.id = t.project_id
            WHERE t.id IN ({$placeholders})
            ORDER BY p.code ASC, t.logged_at ASC, t.id ASC
        ");
        $stmt->execute($timeLogIds);
        $selectedLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($selectedLogs) !== count($timeLogIds)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'One or more selected time entries were not found.']);
            exit;
        }

        $selectedCodes = [];
        foreach ($selectedLogs as $sl) {
            if ((int)$sl['billed'] !== 0) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => "Time entry #{$sl['id']} ({$sl['code']}) is already marked billed."]);
                exit;
            }
            if (in_array((string)$sl['project_status'], ['billed', 'non_billable'], true)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => "Project {$sl['code']} is {$sl['project_status']} and cannot be invoiced."]);
                exit;
            }
            $selectedCodes[strtoupper((string)$sl['code'])] = true;
        }

        $projRows = $db->query("SELECT id, code, title, status, hourly_rate FROM projects")->fetchAll(PDO::FETCH_ASSOC);
        $tlAgg = [];
        foreach ($db->query("SELECT project_id, hours, billed FROM time_logs")->fetchAll(PDO::FETCH_ASSOC) as $tlr) {
            $pid = (int)$tlr['project_id'];
            if (!isset($tlAgg[$pid])) $tlAgg[$pid] = ['logged' => 0.0, 'billed' => 0.0, 'unbilled' => 0.0];
            $h = (float)$tlr['hours'];
            $tlAgg[$pid]['logged'] += $h;
            if ((int)$tlr['billed'] === 1) $tlAgg[$pid]['billed'] += $h;
            else $tlAgg[$pid]['unbilled'] += $h;
        }
        foreach ($projRows as &$pr) {
            $pid = (int)$pr['id'];
            $pr['logged_hours'] = round($tlAgg[$pid]['logged'] ?? 0.0, 2);
            $pr['billed_hours'] = round($tlAgg[$pid]['billed'] ?? 0.0, 2);
            $pr['unbilled_hours'] = round($tlAgg[$pid]['unbilled'] ?? 0.0, 2);
        }
        unset($pr);
        $invRows = [];
        try {
            $invRows = $db->query("SELECT id, fb_invoice_id, invoice_number, status, create_date, due_date, amount, outstanding, lines_json, COALESCE(written_off, 0) AS written_off FROM invoices")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $invRows = [];
        }

        $auditResult = compute_billing_audit($db, $projRows, $invRows);
        $preFlags = [];
        foreach ($auditResult['flags'] ?? [] as $fl) {
            $flCode = strtoupper(trim((string)($fl['code'] ?? '')));
            if ($flCode !== '' && isset($selectedCodes[$flCode])) {
                $preFlags[] = $fl;
            }
        }
        foreach ($auditResult['reconciliation'] ?? [] as $rec) {
            $rc = strtoupper((string)($rec['code'] ?? ''));
            if (isset($selectedCodes[$rc]) && (float)($rec['draft_qty'] ?? 0) > 0) {
                $draftList = $rec['draft_invoices'] ?? [];
                $preFlags[] = [
                    'severity' => 'medium',
                    'type'     => 'Existing FreshBooks Draft',
                    'code'     => $rec['code'],
                    'message'  => "{$rec['code']} already has {$rec['draft_qty']}h on an unsent FreshBooks draft invoice: " . implode(', ', array_map(fn($n) => '#' . $n, $draftList)) . '.',
                ];
            }
        }
        ensure_invoice_generations_table($db);
        $priorGens = $db->query("SELECT invoice_number, fb_invoice_id, time_log_ids_json FROM invoice_generations")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($priorGens as $pg) {
            $pgIds = json_decode((string)($pg['time_log_ids_json'] ?? '[]'), true);
            if (!is_array($pgIds)) continue;
            $overlap = array_intersect($timeLogIds, array_map('intval', $pgIds));
            if (count($overlap) > 0) {
                $invLbl = $pg['invoice_number'] ?: $pg['fb_invoice_id'];
                $preFlags[] = [
                    'severity' => 'high',
                    'type'     => 'Already Generated',
                    'code'     => '',
                    'message'  => 'Time entry ID(s) ' . implode(', ', $overlap) . " were already included in portal-generated invoice #{$invLbl}.",
                ];
            }
        }

        if (count($preFlags) > 0 && !$ackWarnings) {
            echo json_encode(['ok' => false, 'audit_warning' => true, 'flags' => $preFlags]);
            exit;
        }

        $grouped = [];
        $fbTeIds = [];
        $totalHours = 0.0;
        $totalAmount = 0.0;
        $itemizedLines = [];
        $tzUtc = new DateTimeZone('UTC');
        $tzLocal = new DateTimeZone('America/New_York');

        foreach ($selectedLogs as $sl) {
            $pid = (int)$sl['project_id'];
            if (!isset($grouped[$pid])) {
                $grouped[$pid] = [
                    'project_id' => $pid,
                    'code'       => (string)$sl['code'],
                    'title'      => (string)$sl['title'],
                    'rate'       => round((float)$sl['hourly_rate'], 2),
                    'hours'      => 0.0,
                    'notes'      => [],
                ];
            }
            $h = (float)$sl['hours'];
            $rate = round((float)$sl['hourly_rate'], 2);
            $grouped[$pid]['hours'] += $h;
            $totalHours += $h;
            $totalAmount += round($h * $rate, 2);

            $dateLabel = '';
            $rawLogged = trim((string)($sl['logged_at'] ?? ''));
            if ($rawLogged !== '') {
                try {
                    $dt = new DateTimeImmutable(str_replace(' ', 'T', $rawLogged), $tzUtc);
                    $dateLabel = $dt->setTimezone($tzLocal)->format('M j, Y g:i A');
                } catch (Throwable $e) {
                    $dateLabel = $rawLogged;
                }
            }

            $secsTotal = (int)round($h * 3600);
            $durH = intdiv($secsTotal, 3600);
            $durM = intdiv($secsTotal % 3600, 60);
            $durS = $secsTotal % 60;
            $durParts = [];
            if ($durH > 0) $durParts[] = "{$durH}h";
            if ($durM > 0) $durParts[] = "{$durM}m";
            if ($durS > 0) $durParts[] = "{$durS}s";
            $durLabel = count($durParts) > 0 ? implode(' ', $durParts) : '0m';

            $nText = trim((string)($sl['note'] ?? ''));
            $prefix = $dateLabel !== '' ? "{$dateLabel} ({$durLabel})" : "({$durLabel})";
            $datedNote = $nText !== '' ? "{$prefix}: {$nText}" : $prefix;

            if ($datedNote !== '' && !in_array($datedNote, $grouped[$pid]['notes'], true)) {
                $grouped[$pid]['notes'][] = $datedNote;
            }

            $itemizedLines[] = [
                'name'        => $sl['code'] . ' — ' . $sl['title'],
                'description' => $datedNote !== '' ? $datedNote : 'Time entry',
                'qty'         => round($h, 2),
                'rate'        => $rate,
            ];

            $fbTe = trim((string)($sl['freshbooks_time_entry_id'] ?? ''));
            if ($fbTe !== '') {
                $fbTeIds[] = $fbTe;
            }
        }

        $specLines = [];
        if ($lineMode === 'itemized') {
            $specLines = $itemizedLines;
        } else {
            foreach ($grouped as $g) {
                $desc = implode(' | ', $g['notes']);
                if (mb_strlen($desc) > 1000) {
                    $desc = mb_substr($desc, 0, 997) . '...';
                }
                $specLines[] = [
                    'name'        => $g['code'] . ' — ' . $g['title'],
                    'description' => $desc,
                    'qty'         => round($g['hours'], 2),
                    'rate'        => $g['rate'],
                ];
            }
        }

        $specPayload = [
            'create_date'       => $createDate,
            'due_date'          => $dueDate,
            'notes'             => $notes,
            'lines'             => $specLines,
            'fb_time_entry_ids' => array_values(array_unique($fbTeIds)),
        ];

        $specFile = sys_get_temp_dir() . '/fb_inv_' . uniqid('', true) . '.json';
        file_put_contents($specFile, json_encode($specPayload));
        $scriptPath = dirname(__DIR__) . '/scripts/freshbooks_sync.py';
        $cmd = '/usr/bin/python3.12 ' . escapeshellarg($scriptPath) . ' --create-invoice ' . escapeshellarg($specFile) . ' 2>&1';
        $outLines = [];
        $exitCode = 0;
        try {
            exec($cmd, $outLines, $exitCode);
        } finally {
            if (file_exists($specFile)) @unlink($specFile);
        }

        $pyRes = null;
        for ($i = count($outLines) - 1; $i >= 0; $i--) {
            $lineTrim = trim($outLines[$i]);
            if (str_starts_with($lineTrim, '{')) {
                $decoded = json_decode($lineTrim, true);
                if (is_array($decoded)) {
                    $pyRes = $decoded;
                    break;
                }
            }
        }

        if ($exitCode !== 0 || !$pyRes || empty($pyRes['ok'])) {
            $errMsg = $pyRes['error'] ?? (implode("\n", $outLines) ?: 'FreshBooks invoice creation failed.');
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => $errMsg]);
            exit;
        }

        $fbInvoiceId = (string)$pyRes['fb_invoice_id'];
        $invoiceNumber = (string)($pyRes['invoice_number'] ?: $fbInvoiceId);
        $invStatus = (string)($pyRes['status'] ?: 'draft');
        $invAmount = round((float)($pyRes['amount'] ?? $totalAmount), 2);

        $db->beginTransaction();
        try {
            $updTl = $db->prepare("UPDATE time_logs SET billed = 1 WHERE id IN ({$placeholders})");
            $updTl->execute($timeLogIds);

            $updProj = $db->prepare("UPDATE projects SET freshbooks_invoice_id = COALESCE(NULLIF(freshbooks_invoice_id, ''), ?), updated_at = datetime('now') WHERE id = ?");
            $insLog = $db->prepare("INSERT INTO project_logs (project_id, user_name, summary, note) VALUES (?, ?, ?, ?)");
            foreach ($grouped as $pid => $g) {
                $updProj->execute([$fbInvoiceId, $pid]);
                $hrsFmt = rtrim(rtrim(number_format($g['hours'], 2, '.', ''), '0'), '.');
                $insLog->execute([
                    $pid,
                    $adminUser['name'] ?? $adminUser['email'] ?? 'Admin',
                    "Generated FreshBooks {$invStatus} invoice #{$invoiceNumber}",
                    "{$hrsFmt}h billed on invoice #{$invoiceNumber}",
                ]);
            }

            $insGen = $db->prepare("
                INSERT INTO invoice_generations (fb_invoice_id, invoice_number, status, create_date, due_date, total_hours, total_amount, time_log_ids_json, project_codes_json, audit_warnings_json, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insGen->execute([
                $fbInvoiceId,
                $invoiceNumber,
                $invStatus,
                $createDate,
                $dueDate,
                round($totalHours, 2),
                $invAmount,
                json_encode($timeLogIds),
                json_encode(array_keys($selectedCodes)),
                json_encode($preFlags),
                $notes,
                $adminUser['email'] ?? $adminUser['name'] ?? 'admin',
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        echo json_encode([
            'ok'             => true,
            'fb_invoice_id'  => $fbInvoiceId,
            'invoice_number' => $invoiceNumber,
            'status'         => $invStatus,
            'amount'         => $invAmount,
            'total_hours'    => round($totalHours, 2),
            'billed_count'   => count($timeLogIds),
        ]);
        exit;
    }

    if ($action === 'quick_log' && $method === 'POST') {
        $adminUser = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mode = (($data['mode'] ?? 'new_task') === 'existing') ? 'existing' : 'new_task';
        $minutes = (float)($data['minutes'] ?? 0);
        $hours = $minutes > 0 ? round($minutes / 60.0, 4) : round((float)($data['hours'] ?? 0), 4);
        $note = trim((string)($data['note'] ?? ''));

        $rawLoggedAt = trim((string)($data['logged_at'] ?? ''));
        $loggedAt = null;
        if ($rawLoggedAt !== '') {
            $ts = strtotime($rawLoggedAt . (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $rawLoggedAt) ? '' : ' UTC'));
            if ($ts !== false) {
                $loggedAt = gmdate('Y-m-d H:i:s', $ts);
            }
        }

        if ($hours <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Duration must be greater than 0.']);
            exit;
        }

        $db->beginTransaction();
        try {
            $projectId = 0;
            $code = '';

            if ($mode === 'existing') {
                $projectId = (int)($data['project_id'] ?? 0);
                if ($projectId <= 0) {
                    throw new RuntimeException('Select an existing project or task.');
                }
                $pStmt = $db->prepare('SELECT id, code, title, status FROM projects WHERE id = ? LIMIT 1');
                $pStmt->execute([$projectId]);
                $proj = $pStmt->fetch(PDO::FETCH_ASSOC);
                if (!$proj) {
                    throw new RuntimeException('Selected project/task not found.');
                }
                if ((string)$proj['status'] === 'non_billable') {
                    throw new RuntimeException("Project {$proj['code']} is marked non-billable.");
                }
                $code = (string)$proj['code'];
                if ($note === '') {
                    $note = 'Ad-hoc support work';
                }
            } else {
                $title = trim((string)($data['title'] ?? ''));
                if ($title === '') {
                    throw new RuntimeException('Task title is required.');
                }
                $entity = trim((string)($data['entity'] ?? 'ICSC')) ?: 'ICSC';
                $status = (($data['status'] ?? 'active') === 'completed') ? 'completed' : 'active';
                $settings = get_settings_map($db);
                $rate = (float)($settings['default_rate_usd'] ?? 90.00);

                $seqStmt = $db->prepare("SELECT COALESCE(MAX(CAST(SUBSTR(code, 5) AS INTEGER)), 0) + 1 FROM projects WHERE code LIKE 'TSK-%'");
                $seqStmt->execute();
                $nextNum = (int)$seqStmt->fetchColumn();
                $code = sprintf('TSK-%03d', $nextNum);

                $goal = $note !== '' ? $note : $title;
                $insProj = $db->prepare("
                    INSERT INTO projects (code, title, request_type, entity, requested_by, problem_goal, scope_details, status, est_hours, hourly_rate, deposit_status)
                    VALUES (:code, :title, 'breakfix', :entity, :req, :goal, '', :status, :hours, :rate, 'na')
                ");
                $insProj->execute([
                    ':code'   => $code,
                    ':title'  => $title,
                    ':entity' => $entity,
                    ':req'    => $adminUser['name'] ?? $adminUser['email'] ?? 'Jonathan Kosakowski',
                    ':goal'   => $goal,
                    ':status' => $status,
                    ':hours'  => $hours,
                    ':rate'   => $rate,
                ]);
                $projectId = (int)$db->lastInsertId();
                if ($note === '') {
                    $note = $title;
                }
            }

            if ($loggedAt !== null) {
                $insTl = $db->prepare('INSERT INTO time_logs (project_id, hours, note, billed, logged_at) VALUES (:pid, :hrs, :note, 0, :logged_at)');
                $insTl->execute([':pid' => $projectId, ':hrs' => $hours, ':note' => $note, ':logged_at' => $loggedAt]);
            } else {
                $insTl = $db->prepare('INSERT INTO time_logs (project_id, hours, note, billed) VALUES (:pid, :hrs, :note, 0)');
                $insTl->execute([':pid' => $projectId, ':hrs' => $hours, ':note' => $note]);
            }

            $secsTotal = (int)round($hours * 3600);
            $dH = intdiv($secsTotal, 3600);
            $dM = intdiv($secsTotal % 3600, 60);
            $dS = $secsTotal % 60;
            $dParts = [];
            if ($dH > 0) $dParts[] = "{$dH}h";
            if ($dM > 0) $dParts[] = "{$dM}m";
            if ($dS > 0) $dParts[] = "{$dS}s";
            $durFmt = count($dParts) > 0 ? implode(' ', $dParts) : '0m';

            $insLog = $db->prepare('INSERT INTO project_logs (project_id, user_name, summary, note) VALUES (?, ?, ?, ?)');
            $insLog->execute([
                $projectId,
                $adminUser['name'] ?? $adminUser['email'] ?? 'Admin',
                $mode === 'new_task' ? "Quick-logged {$durFmt} on new {$code}" : "Quick-logged {$durFmt} on {$code}",
                $note,
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            exit;
        }

        $bgCmd = '/usr/bin/python3.12 ' . escapeshellarg(__DIR__ . '/../scripts/freshbooks_sync.py') . ' >> ' . escapeshellarg(__DIR__ . '/../data/sync.log') . ' 2>&1 &';
        @exec($bgCmd);

        echo json_encode([
            'ok'         => true,
            'project_id' => $projectId,
            'code'       => $code,
            'hours'      => $hours,
        ]);
        exit;
    }

    if ($action === 'send_invoice' && $method === 'POST') {
        $adminUser = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $id = (int)($data['id'] ?? 0);
        $mode = (($data['mode'] ?? 'send_email') === 'mark_sent_only') ? 'mark_sent_only' : 'send_email';
        $to = trim((string)($data['to'] ?? ''));
        $subject = trim((string)($data['subject'] ?? ''));
        $message = trim((string)($data['message'] ?? ''));
        $attachPdf = !isset($data['attach_pdf']) || !empty($data['attach_pdf']);

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Valid invoice ID is required.']);
            exit;
        }

        $invStmt = $db->prepare('SELECT * FROM invoices WHERE id = :id LIMIT 1');
        $invStmt->execute([':id' => $id]);
        $inv = $invStmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Invoice not found.']);
            exit;
        }
        if (!empty($inv['written_off'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Written-off invoices cannot be sent.']);
            exit;
        }

        if ($mode === 'send_email') {
            $validRcpts = [];
            foreach (explode(',', $to) as $addr) {
                $cleanAddr = strtolower(trim($addr));
                if ($cleanAddr !== '' && filter_var($cleanAddr, FILTER_VALIDATE_EMAIL)) {
                    $validRcpts[] = $cleanAddr;
                }
            }
            if (empty($validRcpts)) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Please enter at least one valid recipient email address.']);
                exit;
            }
            if ($subject === '') {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Email subject is required.']);
                exit;
            }
        }

        $fbInvoiceId = trim((string)($inv['fb_invoice_id'] ?? ''));
        if ($fbInvoiceId === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invoice is missing a FreshBooks ID.']);
            exit;
        }

        $shouldDownloadPdf = ($mode === 'send_email' && $attachPdf);
        $pdfPath = $shouldDownloadPdf ? (sys_get_temp_dir() . '/fb_inv_pdf_' . uniqid('', true) . '.pdf') : '';
        $specFile = sys_get_temp_dir() . '/fb_send_' . uniqid('', true) . '.json';
        file_put_contents($specFile, json_encode([
            'fb_invoice_id' => $fbInvoiceId,
            'download_pdf'  => $shouldDownloadPdf,
            'pdf_path'      => $pdfPath,
        ]));

        $scriptPath = dirname(__DIR__) . '/scripts/freshbooks_sync.py';
        $cmd = '/usr/bin/python3.12 ' . escapeshellarg($scriptPath) . ' --mark-send-invoice ' . escapeshellarg($specFile) . ' 2>&1';
        $outLines = [];
        $exitCode = 0;

        try {
            exec($cmd, $outLines, $exitCode);
            if (file_exists($specFile)) {
                @unlink($specFile);
            }

            $pyRes = null;
            for ($i = count($outLines) - 1; $i >= 0; $i--) {
                $lineTrim = trim($outLines[$i]);
                if (str_starts_with($lineTrim, '{')) {
                    $decoded = json_decode($lineTrim, true);
                    if (is_array($decoded)) {
                        $pyRes = $decoded;
                        break;
                    }
                }
            }

            if ($exitCode !== 0 || !$pyRes || empty($pyRes['ok'])) {
                $errMsg = $pyRes['error'] ?? (implode("\n", $outLines) ?: 'FreshBooks mark-as-sent failed.');
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => $errMsg]);
                exit;
            }

            $invNum = (string)($pyRes['invoice_number'] ?: ($inv['invoice_number'] ?: $fbInvoiceId));
            $status = (string)($pyRes['status'] ?: 'sent');
            $paymentUrl = (string)($pyRes['payment_url'] ?: ($inv['payment_url'] ?? ''));

            if ($mode === 'mark_sent_only') {
                echo json_encode([
                    'ok'             => true,
                    'marked_sent'    => true,
                    'email_sent'     => false,
                    'email_skipped'  => false,
                    'payment_url'    => $paymentUrl,
                    'invoice_number' => $invNum,
                    'status'         => $status,
                ]);
                exit;
            }

            $attachments = [];
            if ($shouldDownloadPdf && $pdfPath !== '' && file_exists($pdfPath) && filesize($pdfPath) > 0) {
                $pdfBytes = file_get_contents($pdfPath);
                if ($pdfBytes !== false && $pdfBytes !== '') {
                    $safeInvNum = preg_replace('/[^a-zA-Z0-9._-]/', '_', $invNum) ?: $fbInvoiceId;
                    $attachments[] = [
                        'filename' => "Invoice_{$safeInvNum}.pdf",
                        'mime'     => 'application/pdf',
                        'content'  => $pdfBytes,
                    ];
                }
            }

            $textBody = $message;
            if ($paymentUrl !== '') {
                $textBody .= ($textBody !== '' ? "\n\n" : '') . "View & Pay Invoice Online:\n{$paymentUrl}";
            }

            $msgHtml = nl2br(htmlspecialchars($message !== '' ? $message : "Kosakowski Design Services sent you an invoice ({$invNum})."));
            $payBtnHtml = $paymentUrl !== ''
                ? '<p style="margin-top:20px;"><a href="' . htmlspecialchars($paymentUrl) . '" style="display:inline-block;background:#16a34a;color:#ffffff;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;">View &amp; Pay Invoice Online</a></p>'
                    . '<p style="margin-top:10px;font-size:12px;color:#64748b;word-break:break-all;">Direct link: <a href="' . htmlspecialchars($paymentUrl) . '" style="color:#4f46e5;">' . htmlspecialchars($paymentUrl) . '</a></p>'
                : '';

            $htmlBody = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:600px;margin:0 auto;padding:20px;background:#f8fafc;color:#0f172a;">'
                . '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">'
                . '<div style="font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#4f46e5;margin-bottom:6px;">Kosakowski Design Services</div>'
                . '<h2 style="margin:0 0 14px 0;font-size:18px;color:#0f172a;">Invoice ' . htmlspecialchars($invNum) . '</h2>'
                . '<div style="font-size:14px;line-height:1.6;color:#334155;">' . $msgHtml . '</div>'
                . $payBtnHtml
                . '</div></div>';

            $mailRes = send_smtp_mail($to, $subject, $textBody, $htmlBody, $attachments);

            echo json_encode([
                'ok'             => true,
                'marked_sent'    => true,
                'email_sent'     => (bool)$mailRes['sent'],
                'email_skipped'  => (bool)($mailRes['skipped'] ?? false),
                'email_error'    => (string)($mailRes['error'] ?? ''),
                'payment_url'    => $paymentUrl,
                'invoice_number' => $invNum,
                'status'         => $status,
                'pdf_attached'   => !empty($attachments),
                'pdf_error'      => (string)($pyRes['pdf_error'] ?? ''),
            ]);
            exit;
        } finally {
            if ($specFile !== '' && file_exists($specFile)) {
                @unlink($specFile);
            }
            if ($pdfPath !== '' && file_exists($pdfPath)) {
                @unlink($pdfPath);
            }
        }
    }

    http_response_code(404);
    echo json_encode(['error' => 'Unknown endpoint']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
