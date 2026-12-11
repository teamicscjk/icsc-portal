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

function resolve_project_client_recipients(PDO $db, string $requestedBy, string $excludeEmail = ''): array {
    $exclude = strtolower(trim($excludeEmail));
    $req = trim($requestedBy);
    if ($req !== '') {
        $candidates = [$req];
        if (preg_match('/<([^>]+)>/', $req, $m)) {
            $candidates[] = trim($m[1]);
        }
        foreach ($candidates as $cand) {
            $stmt = $db->prepare("SELECT email, role FROM users WHERE active = 1 AND (LOWER(email) = LOWER(:q) OR LOWER(name) = LOWER(:q)) LIMIT 1");
            $stmt->execute([':q' => $cand]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $addr = strtolower(trim((string)$row['email']));
                if ($addr !== '' && $addr !== $exclude && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    return [$addr];
                }
            }
        }
    }
    return get_active_users_by_roles($db, ['client'], $exclude);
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

function build_portal_email_bodies(string $heading, array $rows, ?string $anchor = null): array {
    $portalUrl = get_portal_url();
    $linkUrl = $portalUrl !== '' ? ($portalUrl . ($anchor ? '/#' . ltrim($anchor, '#') : '')) : '';

    $textLines = [$heading, str_repeat('=', strlen($heading)), ''];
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
    $ctaHtml = $linkUrl !== ''
        ? '<p style="margin-top:20px;"><a href="' . htmlspecialchars($linkUrl) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:600;font-size:13px;">Open Portal</a></p>'
        : '';
    $html = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:600px;margin:0 auto;padding:20px;background:#f8fafc;color:#0f172a;">'
        . '<div style="background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">'
        . '<div style="font-size:11px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#4f46e5;margin-bottom:6px;">ICSC / Three Lanterns Portal</div>'
        . '<h2 style="margin:0 0 16px 0;font-size:18px;color:#0f172a;">' . htmlspecialchars($heading) . '</h2>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px;">' . $htmlRows . '</table>'
        . $ctaHtml
        . '</div></div>';

    return ['text' => implode("\n", $textLines), 'html' => $html];
}

function send_portal_notification(PDO $db, array $recipients, string $subject, string $heading, array $rows, ?string $anchor = null): array {
    try {
        $toList = array_values(array_unique(array_filter(array_map(fn($e) => strtolower(trim((string)$e)), $recipients))));
        if (empty($toList)) {
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => 'No recipients'];
        }
        if (!is_email_notifications_enabled($db)) {
            notify_log('SKIPPED', implode(', ', $toList), $subject, 'email_notifications_enabled=0');
            return ['ok' => false, 'sent' => false, 'skipped' => true, 'error' => 'Email notifications disabled'];
        }
        $bodies = build_portal_email_bodies($heading, $rows, $anchor);
        return send_smtp_mail($toList, $subject, $bodies['text'], $bodies['html']);
    } catch (Throwable $e) {
        notify_log('FAILED', implode(', ', $recipients), $subject, $e->getMessage());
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
            $invoices = $db->query("SELECT id, fb_invoice_id, invoice_number, status, create_date, due_date, amount, outstanding, payment_url, lines_json, notes, updated_at FROM invoices ORDER BY CASE status WHEN 'overdue' THEN 1 WHEN 'sent' THEN 2 WHEN 'partial' THEN 3 WHEN 'draft' THEN 4 ELSE 5 END, create_date DESC, id DESC")->fetchAll();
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

        $billingAudit = null;
        if ($user['role'] === 'admin') {
            $allTimeLogs = [];
            try {
                $allTimeLogs = $db->query("SELECT id, project_id, hours, note, billed, freshbooks_time_entry_id, logged_at FROM time_logs ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $allTimeLogs = [];
            }

            $invoicedByCode = [];
            $lineSigInvoices = [];
            foreach ($invoices as $inv) {
                $invStatus = strtolower((string)($inv['status'] ?? 'draft'));
                if ($invStatus === 'draft') {
                    continue;
                }
                $invNum = (string)($inv['invoice_number'] ?: $inv['fb_invoice_id']);
                $lines = json_decode((string)($inv['lines_json'] ?? '[]'), true);
                if (!is_array($lines)) {
                    continue;
                }
                foreach ($lines as $ln) {
                    $name = trim((string)($ln['name'] ?? ''));
                    $desc = trim((string)($ln['description'] ?? ''));
                    $qty = (float)($ln['qty'] ?? 1);
                    $total = (float)($ln['total'] ?? 0);
                    $blob = trim($name . ' ' . $desc);

                    if ($total > 0 && $blob !== '') {
                        $sig = strtolower(preg_replace('/\s+/', ' ', $blob)) . '|' . number_format($qty, 2, '.', '') . '|' . number_format($total, 2, '.', '');
                        $lineSigInvoices[$sig]['label'] = $name !== '' ? $name : mb_substr($desc, 0, 80);
                        $lineSigInvoices[$sig]['total'] = $total;
                        $lineSigInvoices[$sig]['invoices'][$invNum] = true;
                    }

                    if (preg_match_all('/\b((?:PRJ|TSK)-\d+)\b/i', $blob, $mCodes)) {
                        $uniqueCodes = array_unique(array_map('strtoupper', $mCodes[1]));
                        foreach ($uniqueCodes as $cKey) {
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

            $logsByPid = [];
            $fbTeCounts = [];
            $projById = [];
            foreach ($projects as $p) {
                $projById[(int)$p['id']] = $p;
            }
            foreach ($allTimeLogs as $tl) {
                $pid = (int)$tl['project_id'];
                $logsByPid[$pid][] = $tl;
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
            foreach ($dupGroups as $grpKey => $items) {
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
                $invQty = round((float)$invInfo['qty'], 2);
                $invAmt = round((float)$invInfo['amount'], 2);
                $invNums = array_keys($invInfo['invoices']);

                if ($p['logged_hours'] <= 0 && $invQty <= 0 && $invAmt <= 0) {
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
                    'audit_status'    => $rowStatus,
                ];
            }

            $billingAudit = [
                'checked_at'     => gmdate('Y-m-d H:i:s'),
                'flag_count'     => count($auditFlags),
                'flags'          => $auditFlags,
                'reconciliation' => $reconciliation,
            ];
        }

        echo json_encode([
            'user'         => $user,
            'settings'     => [
                'wip_cap_usd'                 => $hideBilling ? null : (float)($settings['wip_cap_usd'] ?? 2000),
                'default_rate_usd'            => $hideBilling ? null : (float)($settings['default_rate_usd'] ?? 90),
                'active_score_threshold'      => (int)($settings['active_score_threshold'] ?? 15),
                'overdue_lock'                => $hideBilling ? false : (($settings['overdue_lock'] ?? '0') === '1'),
                'billing_notify_email'        => $hideBilling ? '' : ($settings['billing_notify_email'] ?? 'billing@team-icsc.com'),
                'email_notifications_enabled' => ($settings['email_notifications_enabled'] ?? '1') !== '0',
                'last_fb_sync'                => $settings['last_fb_sync'] ?? '',
            ],
            'unbilled_wip'       => $hideBilling ? null : round($unbilledWip, 2),
            'unbilled_wip_hours' => $hideBilling ? null : round($unbilledWipHours, 2),
            'projects'       => $projects,
            'invoices'       => $invoices,
            'unbilled_logs'  => $unbilledLogs,
            'client_actions' => $clientActions,
            'users'          => $users,
            'access_logs'    => $accessLogs,
            'billing_audit'  => $billingAudit,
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
        if ($status === 'pending_approval') {
            $clients = resolve_project_client_recipients($db, (string)($user['name'] ?? ''), (string)($user['email'] ?? ''));
            $rows = [
                'Project'      => "{$code} — {$title}",
                'Type'         => ucfirst($requestType),
                'Entity'       => $entity,
                'Submitted By' => (string)$user['name'],
                'Status'       => 'Pending Client Approval',
                'Summary'      => $goal,
            ];
            send_portal_notification(
                $db,
                $clients,
                "[Portal] Approval Needed: {$code} — {$title}",
                'Client Approval Needed',
                $rows,
                $anchor
            );
        } else {
            $admins = get_active_users_by_roles($db, ['admin'], (string)($user['email'] ?? ''));
            $rows = [
                'Item'         => "{$code} — {$title}",
                'Type'         => ucfirst($requestType),
                'Entity'       => $entity,
                'Submitted By' => (string)$user['name'],
                'Status'       => format_portal_status_label($status),
                'Summary'      => $goal,
            ];
            send_portal_notification(
                $db,
                $admins,
                "[Portal] New " . ($isTaskOrBreakfix ? 'Task' : 'Project') . ": {$code} — {$title}",
                'New Portal Request Submitted',
                $rows,
                $anchor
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
            $clients = resolve_project_client_recipients($db, (string)($proj['requested_by'] ?? ''), (string)($user['email'] ?? ''));
            $rows = [
                'Project'   => $proj['code'] . ' — ' . $proj['title'],
                'Entity'    => (string)($proj['entity'] ?? 'ICSC'),
                'ROI Score' => "{$total} / 21 pts (Threshold: {$threshold} pts)",
                'Routed To' => format_portal_status_label($status),
            ];
            if ($deposit === 'required') {
                $rows['Deposit'] = '50% upfront deposit required to unlock Active Queue';
            }
            send_portal_notification(
                $db,
                $clients,
                "[Portal] {$proj['code']} Scored {$total}/21 — " . format_portal_status_label($status),
                'Project ROI Score & Routing',
                $rows,
                'queue'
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
                    $admins = get_active_users_by_roles($db, ['admin'], (string)($user['email'] ?? ''));
                    send_portal_notification(
                        $db,
                        $admins,
                        "[Portal] Deposit Approved: {$origProj['code']} — {$origProj['title']}",
                        '50% Deposit Approved (Active)',
                        [
                            'Project'     => $origProj['code'] . ' — ' . $origProj['title'],
                            'Entity'      => (string)($origProj['entity'] ?? 'ICSC'),
                            'Approved By' => (string)$user['name'],
                            'New Status'  => 'Active (Deposit Paid)',
                        ],
                        in_array($origProj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue'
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
            $clients = resolve_project_client_recipients($db, (string)($origProj['requested_by'] ?? ''), (string)($user['email'] ?? ''));
            $statusLabel = format_portal_status_label($status);
            if ($deposit === 'paid' && $origProj['deposit_status'] !== 'paid') {
                $statusLabel .= ' (Deposit Paid)';
            }
            send_portal_notification(
                $db,
                $clients,
                "[Portal] {$origProj['code']} Status Updated: {$statusLabel}",
                'Project Status Updated',
                [
                    'Project'         => $origProj['code'] . ' — ' . $origProj['title'],
                    'Entity'          => (string)($origProj['entity'] ?? 'ICSC'),
                    'Previous Status' => format_portal_status_label((string)$origProj['status']),
                    'New Status'      => $statusLabel,
                ],
                in_array($origProj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue'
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

        $admins = get_active_users_by_roles($db, ['admin'], (string)($user['email'] ?? ''));
        $rows = [
            'Project'     => $proj['code'] . ' — ' . $proj['title'],
            'Entity'      => (string)($proj['entity'] ?? 'ICSC'),
            'Approved By' => (string)$user['name'],
            'Routed To'   => format_portal_status_label($newStatus),
        ];
        if ($newDeposit === 'required') {
            $rows['Deposit'] = '50% deposit required';
        }
        send_portal_notification(
            $db,
            $admins,
            "[Portal] Approved: {$proj['code']} — {$proj['title']}",
            'Project Approved by Client',
            $rows,
            in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue'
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
            $clients = resolve_project_client_recipients($db, $reqBy, (string)($user['email'] ?? ''));
            $anchor = in_array($requestType, ['breakfix', 'task'], true) ? 'tasks' : 'queue';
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
                send_portal_notification(
                    $db,
                    $clients,
                    "[Portal] Approval Needed: {$orig['code']} — {$title}",
                    'Client Approval Needed',
                    $rows,
                    $anchor
                );
            } else {
                $rows = [
                    'Project'         => $orig['code'] . ' — ' . $title,
                    'Entity'          => $entity,
                    'Previous Status' => format_portal_status_label((string)$orig['status']),
                    'New Status'      => format_portal_status_label($status),
                ];
                if ($note !== '') {
                    $rows['Note'] = $note;
                }
                send_portal_notification(
                    $db,
                    $clients,
                    "[Portal] {$orig['code']} Status Changed: " . format_portal_status_label($status),
                    'Project Status Updated',
                    $rows,
                    $anchor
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

        $clients = resolve_project_client_recipients($db, (string)($proj['requested_by'] ?? ''), (string)($user['email'] ?? ''));
        $rows = [
            'Project'    => $proj['code'] . ' — ' . $proj['title'],
            'Entity'     => (string)($proj['entity'] ?? 'ICSC'),
            'New Status' => format_portal_status_label($newStatus),
        ];
        if ($newDeposit === 'required') {
            $rows['Deposit'] = '50% deposit required to unlock Active Queue';
        }
        send_portal_notification(
            $db,
            $clients,
            "[Portal] {$proj['code']} Status Updated: " . format_portal_status_label($newStatus),
            'Project Restored to Billable Queue',
            $rows,
            in_array($proj['request_type'] ?? 'project', ['breakfix', 'task'], true) ? 'tasks' : 'queue'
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

        $clients = get_active_users_by_roles($db, ['client'], (string)($user['email'] ?? ''));
        $rows = [
            'Action Needed' => $title,
            'Entity'        => $entity,
            'Posted By'     => (string)$user['name'],
        ];
        if ($waitingOn !== '') {
            $rows['Waiting On'] = $waitingOn;
        }
        if ($projectId) {
            $pStmt = $db->prepare('SELECT code, title FROM projects WHERE id = :pid');
            $pStmt->execute([':pid' => $projectId]);
            if ($pRow = $pStmt->fetch(PDO::FETCH_ASSOC)) {
                $rows['Linked Project'] = $pRow['code'] . ' — ' . $pRow['title'];
            }
        }
        if ($details !== '') {
            $rows['Details'] = $details;
        }
        send_portal_notification(
            $db,
            $clients,
            '[Portal] Action Needed: ' . $title,
            'New Item Waiting on Client',
            $rows,
            'client-actions'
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
                $admins = get_active_users_by_roles($db, ['admin'], (string)($user['email'] ?? ''));
                $rows = [
                    'Action Item' => (string)$caItem['title'],
                    'Entity'      => (string)($caItem['entity'] ?? 'ICSC'),
                    'Resolved By' => (string)$user['name'],
                ];
                if (!empty($caItem['project_code'])) {
                    $rows['Linked Project'] = $caItem['project_code'] . ' — ' . ($caItem['project_title'] ?? '');
                }
                if ($clientNote !== '') {
                    $rows['Client Note'] = $clientNote;
                }
                send_portal_notification(
                    $db,
                    $admins,
                    '[Portal] Client Action Resolved: ' . (string)$caItem['title'],
                    'Client Action Item Resolved',
                    $rows,
                    'client-actions'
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

    if ($action === 'send_test_email' && $method === 'POST') {
        $user = require_auth(['admin']);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $to = strtolower(trim((string)($data['to'] ?? ($user['email'] ?? ''))));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Valid recipient email address required']);
            exit;
        }
        $rows = [
            'Sent By'       => (string)($user['name'] ?? '') . ' (' . (string)($user['email'] ?? '') . ')',
            'Timestamp'     => gmdate('Y-m-d H:i:s') . ' UTC',
            'Notifications' => is_email_notifications_enabled($db) ? 'Enabled' : 'Disabled (test email sent directly)',
        ];
        $bodies = build_portal_email_bodies('Portal SMTP Test Email', $rows, 'admin');
        $res = send_smtp_mail($to, '[Portal] SMTP Test Email — ICSC / Three Lanterns', $bodies['text'], $bodies['html']);
        echo json_encode([
            'ok'      => (bool)$res['sent'],
            'to'      => $to,
            'skipped' => (bool)($res['skipped'] ?? false),
            'error'   => (string)($res['error'] ?? ''),
        ]);
        exit;
    }

    http_response_code(404);
    echo json_encode(['error' => 'Unknown endpoint']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
