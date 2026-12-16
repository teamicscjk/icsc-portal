#!/usr/bin/python3.12
from __future__ import annotations
"""
Cron-scheduled FreshBooks API v2 sync & automatic OAuth token rotation for roi-portal.
- Uses exclusive file locking (flock) + atomic temp-file writes (os.replace) for single-use
  OAuth refresh token rotation so concurrent cron/web runs never collide or corrupt .env.
- Syncs FreshBooks invoices for overdue balances and toggles `overdue_lock`.
- Creates FreshBooks projects for billable portal projects, pushes unbilled local `time_logs`,
  and pulls/reconciles FreshBooks time entries so unbilled time is cleanly surfaced in the portal.
"""
import fcntl
import json
import os
import re
import sqlite3
import stat
import sys
import urllib.error
import urllib.request
from contextlib import contextmanager
from datetime import datetime, timezone
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent
ENV_PATH = BASE_DIR / ".env"
DB_PATH = BASE_DIR / "data" / "portal.sqlite"
SYNC_LOCK_PATH = BASE_DIR / "data" / "freshbooks_sync.lock"
ENV_LOCK_PATH = BASE_DIR / "data" / ".env.lock"


@contextmanager
def file_lock(lock_path: Path):
    lock_path.parent.mkdir(parents=True, exist_ok=True)
    with open(lock_path, "a+", encoding="utf-8") as fp:
        fcntl.flock(fp.fileno(), fcntl.LOCK_EX)
        try:
            yield
        finally:
            fcntl.flock(fp.fileno(), fcntl.LOCK_UN)


def load_env(path: Path) -> dict:
    env = {}
    if not path.exists():
        return env
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def update_env_values(path: Path, updates: dict[str, str]) -> None:
    if not path.exists():
        return
    mode = stat.S_IMODE(path.stat().st_mode)
    lines = path.read_text(encoding="utf-8").splitlines()
    new_lines = []
    seen = set()
    for line in lines:
        m = re.match(r"^([A-Z0-9_]+)\s*=", line.strip())
        if m and m.group(1) in updates:
            key = m.group(1)
            new_lines.append(f"{key}={updates[key]}")
            seen.add(key)
        else:
            new_lines.append(line)
    for k, v in updates.items():
        if k not in seen:
            new_lines.append(f"{k}={v}")

    content = "\n".join(new_lines) + "\n"
    tmp_path = path.parent / f".{path.name}.tmp.{os.getpid()}"
    try:
        with open(tmp_path, "w", encoding="utf-8") as tmp_fp:
            tmp_fp.write(content)
            tmp_fp.flush()
            os.fsync(tmp_fp.fileno())
        os.chmod(tmp_path, mode)
        os.replace(tmp_path, path)
    except Exception:
        if tmp_path.exists():
            tmp_path.unlink(missing_ok=True)
        raise


def refresh_fb_token(env: dict) -> str:
    with file_lock(ENV_LOCK_PATH):
        # Double-check .env in case another process rotated the single-use refresh token
        latest_env = load_env(ENV_PATH)
        used_refresh = env.get("FRESHBOOKS_REFRESH_TOKEN", "")
        latest_refresh = latest_env.get("FRESHBOOKS_REFRESH_TOKEN", "")
        latest_access = latest_env.get("FRESHBOOKS_ACCESS_TOKEN", "")
        if latest_refresh and latest_refresh != used_refresh and latest_access:
            env.update(latest_env)
            return latest_access

        refresh_token = latest_refresh or used_refresh
        client_id = latest_env.get("FRESHBOOKS_OAUTH_CLIENT_ID") or env.get("FRESHBOOKS_OAUTH_CLIENT_ID", "")
        client_secret = latest_env.get("FRESHBOOKS_OAUTH_CLIENT_SECRET") or env.get("FRESHBOOKS_OAUTH_CLIENT_SECRET", "")
        if not (refresh_token and client_id and client_secret):
            raise RuntimeError("Missing FreshBooks OAuth refresh credentials in .env")

        payload = json.dumps({
            "grant_type": "refresh_token",
            "client_id": client_id,
            "client_secret": client_secret,
            "refresh_token": refresh_token,
        }).encode("utf-8")

        req = urllib.request.Request(
            "https://api.freshbooks.com/auth/oauth/token",
            data=payload,
            headers={"Content-Type": "application/json"},
            method="POST",
        )
        with urllib.request.urlopen(req, timeout=20) as resp:
            data = json.loads(resp.read().decode("utf-8"))

        new_access = data.get("access_token")
        if not new_access:
            raise RuntimeError(f"FreshBooks token refresh response missing access_token: {data}")
        new_refresh = data.get("refresh_token") or refresh_token

        env["FRESHBOOKS_ACCESS_TOKEN"] = new_access
        env["FRESHBOOKS_REFRESH_TOKEN"] = new_refresh
        update_env_values(ENV_PATH, {
            "FRESHBOOKS_ACCESS_TOKEN": new_access,
            "FRESHBOOKS_REFRESH_TOKEN": new_refresh,
        })
        print(f"[{datetime.now().isoformat()}] Rotated FreshBooks OAuth access & refresh tokens atomically.")
        return new_access


def fb_request(url: str, env: dict, method: str = "GET", payload: dict | None = None) -> dict:
    token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
        "User-Agent": "ICSC-ROI-Portal/1.0",
    }
    data = json.dumps(payload).encode("utf-8") if payload is not None else None
    req = urllib.request.Request(url, data=data, headers=headers, method=method)
    try:
        with urllib.request.urlopen(req, timeout=20) as resp:
            return json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        if exc.code == 401:
            new_token = refresh_fb_token(env)
            headers["Authorization"] = f"Bearer {new_token}"
            retry_req = urllib.request.Request(url, data=data, headers=headers, method=method)
            with urllib.request.urlopen(retry_req, timeout=20) as resp:
                return json.loads(resp.read().decode("utf-8"))
        raise


def fb_request_bytes(url: str, env: dict, accept: str = "application/pdf") -> bytes:
    token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
    headers = {
        "Authorization": f"Bearer {token}",
        "Accept": accept,
        "User-Agent": "ICSC-ROI-Portal/1.0",
    }
    req = urllib.request.Request(url, headers=headers, method="GET")
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            return resp.read()
    except urllib.error.HTTPError as exc:
        if exc.code == 401:
            new_token = refresh_fb_token(env)
            headers["Authorization"] = f"Bearer {new_token}"
            retry_req = urllib.request.Request(url, headers=headers, method="GET")
            with urllib.request.urlopen(retry_req, timeout=30) as resp:
                return resp.read()
        raise


def sync_invoices(cur: sqlite3.Cursor, env: dict, account_id: str, client_id: str) -> dict[str, tuple[str, str]]:
    invoiced_by_code: dict[str, tuple[str, str]] = {}
    base_inv_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices?search[customerid]={client_id}&search[vis_state]=0&include[]=lines&per_page=100"
    try:
        invoices = []
        page = 1
        while True:
            inv_data = fb_request(f"{base_inv_url}&page={page}", env)
            result = inv_data.get("response", {}).get("result", {})
            batch = result.get("invoices", [])
            invoices.extend(batch)
            total_pages = int(result.get("pages") or 1)
            if page >= total_pages or not batch:
                break
            page += 1

        cols = {row[1] for row in cur.execute("PRAGMA table_info(invoices)").fetchall()}
        if "written_off" not in cols:
            cur.execute("ALTER TABLE invoices ADD COLUMN written_off INTEGER NOT NULL DEFAULT 0")

        active_invoices = [inv for inv in invoices if int(inv.get("vis_state") or 0) == 0]
        active_fb_ids: list[str] = []
        for inv in active_invoices:
            fb_id = str(inv.get("id", ""))
            if not fb_id:
                continue
            active_fb_ids.append(fb_id)
            inv_num = str(inv.get("invoice_number") or fb_id)
            status = str(inv.get("v3_status") or inv.get("display_status") or "draft")
            create_date = str(inv.get("create_date") or "")
            due_date = str(inv.get("due_date") or "")
            amount = float((inv.get("amount") or {}).get("amount") or 0.0)
            outstanding = float((inv.get("outstanding") or {}).get("amount") or 0.0)
            notes = str(inv.get("notes") or "")
            raw_lines = inv.get("lines") or []
            clean_lines = [
                {
                    "name": str(ln.get("name") or ""),
                    "description": str(ln.get("description") or ""),
                    "qty": float(ln.get("qty") or 1),
                    "rate": float((ln.get("unit_cost") or {}).get("amount") or 0.0),
                    "total": float((ln.get("amount") or {}).get("amount") or 0.0),
                }
                for ln in raw_lines
            ]
            for ln in clean_lines:
                blob = f"{ln['name']} {ln['description']}"
                for m in re.finditer(r"\b((?:PRJ|TSK)-\d+)\b", blob, re.I):
                    code_key = m.group(1).upper()
                    if code_key not in invoiced_by_code:
                        invoiced_by_code[code_key] = (fb_id, status)
            lines_json = json.dumps(clean_lines)
            pay_url = str(inv.get("direct_links", {}).get("share_link") or "")
            if not pay_url and status in ("sent", "overdue", "partial", "viewed"):
                try:
                    sl_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices/{fb_id}/share_link?share_method=share_link"
                    sl_res = fb_request(sl_url, env)
                    pay_url = str(sl_res.get("response", {}).get("result", {}).get("share_link", {}).get("share_link") or "")
                except Exception:
                    pass
            cur.execute("""
                INSERT INTO invoices (fb_invoice_id, invoice_number, status, create_date, due_date, amount, outstanding, payment_url, lines_json, notes, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(fb_invoice_id) DO UPDATE SET
                    invoice_number = excluded.invoice_number,
                    status = excluded.status,
                    create_date = excluded.create_date,
                    due_date = excluded.due_date,
                    amount = excluded.amount,
                    outstanding = excluded.outstanding,
                    payment_url = CASE WHEN excluded.payment_url != '' THEN excluded.payment_url ELSE invoices.payment_url END,
                    lines_json = excluded.lines_json,
                    notes = excluded.notes,
                    updated_at = CURRENT_TIMESTAMP
            """, (fb_id, inv_num, status, create_date, due_date, amount, outstanding, pay_url, lines_json, notes))

        # Prune deleted/archived FreshBooks invoices from local cache
        if active_fb_ids:
            placeholders = ",".join("?" for _ in active_fb_ids)
            cur.execute(
                f"UPDATE projects SET freshbooks_invoice_id = NULL WHERE freshbooks_invoice_id IS NOT NULL AND freshbooks_invoice_id != '' AND freshbooks_invoice_id NOT IN ({placeholders})",
                active_fb_ids,
            )
            deleted = cur.execute(
                f"DELETE FROM invoices WHERE fb_invoice_id NOT IN ({placeholders})",
                active_fb_ids,
            ).rowcount
        else:
            cur.execute("UPDATE projects SET freshbooks_invoice_id = NULL WHERE freshbooks_invoice_id IS NOT NULL")
            deleted = cur.execute("DELETE FROM invoices").rowcount

        has_overdue = bool(
            cur.execute("SELECT 1 FROM invoices WHERE status = 'overdue' AND COALESCE(written_off, 0) = 0 LIMIT 1").fetchone()
        )
        ov_row = cur.execute("SELECT value FROM settings WHERE key = 'overdue_lock_override'").fetchone()
        ov_override = str(ov_row[0] if ov_row else "")
        if not has_overdue:
            cur.execute("DELETE FROM settings WHERE key = 'overdue_lock_override'")
            cur.execute(
                "INSERT INTO settings (key, value) VALUES ('overdue_lock', '0') ON CONFLICT(key) DO UPDATE SET value = excluded.value"
            )
        elif ov_override != "off":
            cur.execute(
                "INSERT INTO settings (key, value) VALUES ('overdue_lock', '1') ON CONFLICT(key) DO UPDATE SET value = excluded.value"
            )
        cur.execute(
            "INSERT INTO settings (key, value) VALUES ('last_fb_sync', datetime('now')) ON CONFLICT(key) DO UPDATE SET value = datetime('now')"
        )
        print(f"[{datetime.now().isoformat()}] Synced {len(active_fb_ids)} invoices (pruned {deleted}); overdue_lock={int(has_overdue)}")
    except urllib.error.HTTPError as exc:
        print(f"[{datetime.now().isoformat()}] Invoice check failed ({exc.code}): {exc.read().decode()}")
    except Exception as exc:
        print(f"[{datetime.now().isoformat()}] Invoice check failed: {exc}")
    return invoiced_by_code


def sanitize_fb_text(text: str) -> str:
    cleaned = re.sub(r"<script\b[^>]*>.*?</script>", "[script snippet in portal]", text or "", flags=re.I | re.S)
    cleaned = re.sub(r"<[^>]+>", "", cleaned)
    return re.sub(r"\n{3,}", "\n\n", cleaned).strip()


def build_fb_project_payload(p: sqlite3.Row, client_id: str) -> dict:
    desc_parts = [sanitize_fb_text(p["problem_goal"] or "")]
    if p["scope_details"] and p["scope_details"].strip():
        scope_clean = sanitize_fb_text(p["scope_details"])
        if scope_clean:
            desc_parts.append("Scope & Deliverables:\n" + scope_clean)
    proj_obj: dict = {
        "title": sanitize_fb_text(f"{p['code']} — {p['title']}")[:255],
        "client_id": int(client_id),
        "project_type": "hourly_rate",
        "billing_method": "project_rate",
        "rate": f"{float(p['hourly_rate'] or 90):.2f}",
        "description": "\n\n".join(part for part in desc_parts if part),
    }
    if float(p["est_hours"] or 0) > 0:
        proj_obj["budget"] = int(round(float(p["est_hours"]) * 3600))
    return {"project": proj_obj}


def sync_projects_and_time(
    conn: sqlite3.Connection,
    cur: sqlite3.Cursor,
    env: dict,
    business_id: str,
    client_id: str,
    invoiced_by_code: dict[str, tuple[str, str]] | None = None,
) -> None:
    # 1. Create FreshBooks projects for any billable portal projects missing fb_project_id
    unlinked_projects = cur.execute("""
        SELECT id, code, title, problem_goal, scope_details, est_hours, hourly_rate
        FROM projects
        WHERE (fb_project_id IS NULL OR fb_project_id = '')
          AND status != 'non_billable'
    """).fetchall()

    proj_url = f"https://api.freshbooks.com/projects/business/{business_id}/projects"
    for p in unlinked_projects:
        fb_proj_body = build_fb_project_payload(p, client_id)
        try:
            p_res = fb_request(proj_url, env, method="POST", payload=fb_proj_body)
            fb_pid = str((p_res.get("project") or p_res.get("response", {}).get("result", {}).get("project") or {}).get("id", ""))
            if fb_pid:
                cur.execute("UPDATE projects SET fb_project_id = ? WHERE id = ?", (fb_pid, p["id"]))
                conn.commit()
                print(f"[{datetime.now().isoformat()}] Created FB Project #{fb_pid} for {p['code']}")
        except urllib.error.HTTPError as exc:
            print(f"[{datetime.now().isoformat()}] Failed creating FB Project for {p['code']} ({exc.code}): {exc.read().decode()}")
        except Exception as exc:
            print(f"[{datetime.now().isoformat()}] Failed creating FB Project for {p['code']}: {exc}")

    # 1b. Sync title, description, rate, budget, and archive state for linked FreshBooks projects
    linked_projects = cur.execute("""
        SELECT id, code, title, problem_goal, scope_details, est_hours, hourly_rate, fb_project_id, status
        FROM projects
        WHERE fb_project_id IS NOT NULL AND fb_project_id != ''
    """).fetchall()
    if linked_projects:
        fb_projects_by_id: dict[str, dict] = {}
        try:
            page = 1
            while True:
                list_res = fb_request(f"{proj_url}?per_page=100&page={page}", env)
                fb_list = list_res.get("projects") or list_res.get("response", {}).get("result", {}).get("projects") or []
                for fp in fb_list:
                    if fp.get("id") is not None:
                        fb_projects_by_id[str(fp["id"])] = fp
                meta = list_res.get("meta") or {}
                if page >= int(meta.get("pages") or 1) or not fb_list:
                    break
                page += 1
        except Exception as exc:
            print(f"[{datetime.now().isoformat()}] Skipping FB project update check: {exc}")

        for p in linked_projects:
            fb_pid = str(p["fb_project_id"])
            remote = fb_projects_by_id.get(fb_pid)
            if not remote:
                continue
            desired_body = build_fb_project_payload(p, client_id)
            desired = desired_body["project"]
            desired_complete = p["status"] in ("billed", "non_billable")
            desired["complete"] = desired_complete
            remote_title = str(remote.get("title") or "")
            remote_desc = str(remote.get("description") or "")
            remote_rate = round(float(remote.get("rate") or 0), 2)
            desired_rate = round(float(desired["rate"]), 2)
            remote_budget = remote.get("budget")
            desired_budget = desired.get("budget")
            remote_complete = bool(remote.get("complete"))
            budget_differs = (desired_budget is not None and int(remote_budget or 0) != int(desired_budget))

            if (
                remote_title != desired["title"]
                or remote_desc != desired["description"]
                or abs(remote_rate - desired_rate) > 0.001
                or budget_differs
                or remote_complete != desired_complete
            ):
                try:
                    fb_request(f"{proj_url}/{fb_pid}", env, method="PUT", payload=desired_body)
                    action_lbl = "Archived" if (desired_complete and not remote_complete) else ("Unarchived" if (not desired_complete and remote_complete) else "Updated")
                    print(f"[{datetime.now().isoformat()}] {action_lbl} FB Project #{fb_pid} for {p['code']}")
                except urllib.error.HTTPError as exc:
                    print(f"[{datetime.now().isoformat()}] Failed updating FB Project #{fb_pid} ({exc.code}): {exc.read().decode()}")
                except Exception as exc:
                    print(f"[{datetime.now().isoformat()}] Failed updating FB Project #{fb_pid}: {exc}")

    # 2. Push unbilled local time_logs linked to their FreshBooks project_id
    rows = cur.execute("""
        SELECT t.id, t.hours, t.note, t.logged_at, p.code, p.title, p.fb_project_id
        FROM time_logs t
        JOIN projects p ON p.id = t.project_id
        WHERE t.freshbooks_time_entry_id IS NULL AND t.billed = 0
    """).fetchall()

    te_url = f"https://api.freshbooks.com/timetracking/business/{business_id}/time_entries"
    for r in rows:
        duration_sec = int(round(float(r["hours"]) * 3600))
        raw_logged = str(r["logged_at"] or "").strip()
        try:
            dt_obj = datetime.fromisoformat(raw_logged.replace(" ", "T"))
            if dt_obj.tzinfo is None:
                dt_obj = dt_obj.replace(tzinfo=timezone.utc)
            started_at = dt_obj.astimezone(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
        except Exception:
            started_at = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")

        te_obj = {
            "is_logged": True,
            "duration": duration_sec,
            "note": sanitize_fb_text(f"[{r['code']}] {r['title']} — {r['note'] or ''}"),
            "started_at": started_at,
            "client_id": int(client_id),
            "billable": True,
        }
        if r["fb_project_id"]:
            te_obj["project_id"] = int(r["fb_project_id"])
        payload = {"time_entry": te_obj}

        try:
            res = fb_request(te_url, env, method="POST", payload=payload)
            entry_id = str((res.get("time_entry") or res.get("response", {}).get("result", {}).get("time_entry") or {}).get("id", ""))
            if entry_id:
                cur.execute("UPDATE time_logs SET freshbooks_time_entry_id = ? WHERE id = ?", (entry_id, r["id"]))
                print(f"[{datetime.now().isoformat()}] Synced time_log #{r['id']} -> FB entry {entry_id}")
        except urllib.error.HTTPError as exc:
            print(f"[{datetime.now().isoformat()}] Failed syncing time_log #{r['id']} ({exc.code}): {exc.read().decode()}")
        except Exception as exc:
            print(f"[{datetime.now().isoformat()}] Failed syncing time_log #{r['id']}: {exc}")

    # 3. Pull & reconcile FreshBooks time entries so unbilled & billed time stays accurate in portal
    proj_rows = cur.execute("SELECT id, code, fb_project_id, status, freshbooks_invoice_id FROM projects").fetchall()
    by_fb_pid = {str(p["fb_project_id"]): p["id"] for p in proj_rows if p["fb_project_id"]}
    by_local_pid_to_fb = {p["id"]: str(p["fb_project_id"]) for p in proj_rows if p["fb_project_id"]}
    by_code = {str(p["code"]).upper(): p["id"] for p in proj_rows if p["code"]}
    te_invoice_by_pid: dict[int, str] = {}

    try:
        page = 1
        reconciled = 0
        imported = 0
        while True:
            pull_url = f"{te_url}?client_id={client_id}&per_page=100&page={page}"
            res = fb_request(pull_url, env)
            entries = res.get("time_entries") or res.get("response", {}).get("result", {}).get("time_entries") or []
            for te in entries:
                te_id = str(te.get("id") or "")
                if not te_id:
                    continue
                is_billed = 1 if te.get("billed") else 0
                duration_hrs = round(float(te.get("duration") or 0) / 3600.0, 4)
                note = str(te.get("note") or "").strip()
                te_inv_id = str(te.get("invoice_id") or "").strip()

                fb_pid = str(te.get("project_id") or "")
                matched_pid = by_fb_pid.get(fb_pid)
                if not matched_pid and note:
                    m_code = re.search(r"\[((?:PRJ|TSK)-\d+)\]", note, re.I)
                    if m_code:
                        matched_pid = by_code.get(m_code.group(1).upper())

                if is_billed and te_inv_id and matched_pid and matched_pid not in te_invoice_by_pid:
                    te_invoice_by_pid[matched_pid] = te_inv_id

                existing = cur.execute(
                    "SELECT id, project_id, billed, hours FROM time_logs WHERE freshbooks_time_entry_id = ? LIMIT 1",
                    (te_id,),
                ).fetchone()
                if existing:
                    expected_fb_pid = by_local_pid_to_fb.get(existing["project_id"], "")
                    if expected_fb_pid and not is_billed and fb_pid != expected_fb_pid:
                        update_te = {
                            "is_logged": bool(te.get("is_logged", True)),
                            "duration": int(te.get("duration") or 0),
                            "started_at": str(te.get("started_at") or ""),
                            "client_id": int(te.get("client_id") or client_id),
                            "project_id": int(expected_fb_pid),
                            "billable": bool(te.get("billable", True)),
                        }
                        try:
                            fb_request(f"{te_url}/{te_id}", env, method="PUT", payload={"time_entry": update_te})
                            print(f"[{datetime.now().isoformat()}] Linked FB time entry {te_id} -> FB Project #{expected_fb_pid}")
                        except urllib.error.HTTPError as exc:
                            print(f"[{datetime.now().isoformat()}] Failed linking FB time entry {te_id} ({exc.code}): {exc.read().decode()}")
                        except Exception as exc:
                            print(f"[{datetime.now().isoformat()}] Failed linking FB time entry {te_id}: {exc}")

                    if int(existing["billed"]) != is_billed or (duration_hrs > 0 and abs(float(existing["hours"]) - duration_hrs) > 0.0001):
                        cur.execute(
                            "UPDATE time_logs SET billed = ?, hours = CASE WHEN ? > 0 THEN ? ELSE hours END WHERE id = ?",
                            (is_billed, duration_hrs, duration_hrs, existing["id"]),
                        )
                        reconciled += 1
                elif te.get("billable", True) and duration_hrs > 0 and matched_pid:
                    started = str(te.get("started_at") or "").replace("T", " ").replace("Z", "")
                    cur.execute(
                        """
                        INSERT INTO time_logs (project_id, hours, note, billed, freshbooks_time_entry_id, logged_at)
                        VALUES (?, ?, ?, ?, ?, COALESCE(NULLIF(?, ''), datetime('now')))
                        """,
                        (matched_pid, duration_hrs, note or "Synced from FreshBooks", is_billed, te_id, started),
                    )
                    imported += 1

            meta = res.get("meta") or {}
            total_pages = int(meta.get("pages") or 1)
            if page >= total_pages or not entries:
                break
            page += 1

        if reconciled or imported:
            print(f"[{datetime.now().isoformat()}] Reconciled {reconciled} and imported {imported} FreshBooks time entries.")
    except urllib.error.HTTPError as exc:
        print(f"[{datetime.now().isoformat()}] Time entry pull failed ({exc.code}): {exc.read().decode()}")
    except Exception as exc:
        print(f"[{datetime.now().isoformat()}] Time entry pull failed: {exc}")

    # 4. Auto-mark projects/tasks as billed & link FreshBooks invoice ID when invoiced in FreshBooks
    inv_map = invoiced_by_code or {}
    auto_billed = 0
    for p in proj_rows:
        pid = p["id"]
        code_key = str(p["code"] or "").upper()
        inv_id_from_lines, inv_status_from_lines = inv_map.get(code_key, ("", ""))
        matched_inv_id = te_invoice_by_pid.get(pid) or inv_id_from_lines
        counts = cur.execute(
            "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN billed = 0 THEN 1 ELSE 0 END), 0) AS unbilled FROM time_logs WHERE project_id = ?",
            (pid,),
        ).fetchone()
        all_time_billed = (counts["total"] > 0 and counts["unbilled"] == 0)
        invoiced_via_lines = bool(inv_id_from_lines and inv_status_from_lines != "draft")

        if p["status"] == "completed" and (all_time_billed or invoiced_via_lines):
            cur.execute(
                "UPDATE projects SET status = 'billed', freshbooks_invoice_id = COALESCE(NULLIF(?, ''), freshbooks_invoice_id), updated_at = datetime('now') WHERE id = ?",
                (matched_inv_id, pid),
            )
            auto_billed += 1
            if p["fb_project_id"]:
                try:
                    fb_request(f"{proj_url}/{p['fb_project_id']}", env, method="PUT", payload={"project": {"complete": True}})
                    print(f"[{datetime.now().isoformat()}] Archived FB Project #{p['fb_project_id']} for {p['code']}")
                except Exception as exc:
                    print(f"[{datetime.now().isoformat()}] Failed archiving FB Project #{p['fb_project_id']}: {exc}")
        elif p["status"] in ("completed", "billed") and not p["freshbooks_invoice_id"] and matched_inv_id:
            cur.execute(
                "UPDATE projects SET freshbooks_invoice_id = ?, updated_at = datetime('now') WHERE id = ?",
                (matched_inv_id, pid),
            )
    if auto_billed:
        print(f"[{datetime.now().isoformat()}] Auto-marked {auto_billed} project(s)/task(s) as billed from FreshBooks.")


def create_invoice_from_spec(spec_path: str) -> None:
    with file_lock(SYNC_LOCK_PATH):
        try:
            env = load_env(ENV_PATH)
            token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
            account_id = env.get("FRESHBOOKS_ACCOUNT_ID", "")
            business_id = env.get("FRESHBOOKS_BUSINESS_ID", "")
            default_client_id = env.get("FRESHBOOKS_CLIENT_ID_ICSC", "")

            if not token or token.startswith("your_") or not account_id:
                raise RuntimeError("FreshBooks credentials are not configured.")

            spec = json.loads(Path(spec_path).read_text(encoding="utf-8"))
            client_id = str(spec.get("customerid") or default_client_id or "").strip()
            if not client_id:
                raise RuntimeError("FreshBooks customerid is required.")

            fb_lines = []
            for ln in spec.get("lines") or []:
                qty = round(float(ln.get("qty") or 0), 2)
                rate = round(float(ln.get("rate") or 0), 2)
                fb_lines.append({
                    "name": sanitize_fb_text(str(ln.get("name") or "")),
                    "description": sanitize_fb_text(str(ln.get("description") or "")),
                    "qty": qty,
                    "unit_cost": {
                        "amount": f"{rate:.2f}",
                        "code": "USD",
                    },
                })

            if not fb_lines:
                raise RuntimeError("At least one invoice line item is required.")

            inv_payload = {
                "invoice": {
                    "customerid": int(client_id),
                    "create_date": str(spec.get("create_date") or ""),
                    "due_offset_days": max(0, (datetime.strptime(str(spec.get("due_date") or spec.get("create_date") or ""), "%Y-%m-%d").date() - datetime.strptime(str(spec.get("create_date") or ""), "%Y-%m-%d").date()).days) if spec.get("create_date") and spec.get("due_date") else 30,
                    "notes": sanitize_fb_text(str(spec.get("notes") or "")),
                    "lines": fb_lines,
                }
            }

            inv_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices"
            res = fb_request(inv_url, env, method="POST", payload=inv_payload)
            inv = res.get("response", {}).get("result", {}).get("invoice") or res.get("invoice") or {}
            fb_invoice_id = str(inv.get("id") or "")
            if not fb_invoice_id:
                raise RuntimeError("FreshBooks did not return an invoice ID.")

            invoice_number = str(inv.get("invoice_number") or fb_invoice_id)
            status = str(inv.get("v3_status") or inv.get("status") or "draft").lower()
            amt_obj = inv.get("amount") or {}
            amount = float(amt_obj.get("amount") or 0) if isinstance(amt_obj, dict) else float(amt_obj or 0)

            billed_te_ids = []
            fb_te_ids = [str(x).strip() for x in (spec.get("fb_time_entry_ids") or []) if str(x).strip()]
            if business_id and fb_te_ids:
                te_base = f"https://api.freshbooks.com/timetracking/business/{business_id}/time_entries"
                for te_id in fb_te_ids:
                    try:
                        te_res = fb_request(f"{te_base}/{te_id}", env)
                        te_obj = te_res.get("time_entry") or te_res.get("response", {}).get("result", {}).get("time_entry") or {}
                        update_te = {
                            "is_logged": bool(te_obj.get("is_logged", True)),
                            "duration": int(te_obj.get("duration") or 0),
                            "started_at": str(te_obj.get("started_at") or ""),
                            "client_id": int(te_obj.get("client_id") or client_id),
                            "billable": bool(te_obj.get("billable", True)),
                            "billed": True,
                        }
                        if te_obj.get("project_id"):
                            update_te["project_id"] = int(te_obj["project_id"])
                        if te_obj.get("note") is not None:
                            update_te["note"] = str(te_obj.get("note") or "")
                        fb_request(f"{te_base}/{te_id}", env, method="PUT", payload={"time_entry": update_te})
                        billed_te_ids.append(te_id)
                    except Exception as exc:
                        print(f"[{datetime.now().isoformat()}] Warning: failed marking FB time entry {te_id} billed: {exc}")

            db_path = Path(env.get("DB_PATH") or DB_PATH)
            conn = sqlite3.connect(db_path, timeout=30)
            conn.row_factory = sqlite3.Row
            cur = conn.cursor()
            sync_invoices(cur, env, account_id, client_id)
            conn.commit()
            conn.close()

            print(json.dumps({
                "ok": True,
                "fb_invoice_id": fb_invoice_id,
                "invoice_number": invoice_number,
                "status": status,
                "amount": amount,
                "billed_te_ids": billed_te_ids,
            }))
        except urllib.error.HTTPError as exc:
            body = ""
            try:
                body = exc.read().decode("utf-8", errors="replace")
            except Exception:
                pass
            print(json.dumps({"ok": False, "error": f"FreshBooks HTTP {exc.code}: {body or exc.reason}"}))
            sys.exit(1)
        except Exception as exc:
            print(json.dumps({"ok": False, "error": str(exc)}))
            sys.exit(1)


def mark_and_prepare_invoice_from_spec(spec_path: str) -> None:
    with file_lock(SYNC_LOCK_PATH):
        try:
            env = load_env(ENV_PATH)
            token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
            account_id = env.get("FRESHBOOKS_ACCOUNT_ID", "")
            default_client_id = env.get("FRESHBOOKS_CLIENT_ID_ICSC", "")

            if not token or token.startswith("your_") or not account_id:
                raise RuntimeError("FreshBooks credentials are not configured.")

            spec = json.loads(Path(spec_path).read_text(encoding="utf-8"))
            fb_invoice_id = str(spec.get("fb_invoice_id") or "").strip()
            if not fb_invoice_id:
                raise RuntimeError("fb_invoice_id is required.")

            inv_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices/{fb_invoice_id}"
            try:
                res = fb_request(inv_url, env, method="PUT", payload={"invoice": {"action_mark_as_sent": True}})
                inv = res.get("response", {}).get("result", {}).get("invoice") or res.get("invoice") or {}
            except urllib.error.HTTPError as exc:
                cur_res = fb_request(inv_url, env, method="GET")
                inv = cur_res.get("response", {}).get("result", {}).get("invoice") or cur_res.get("invoice") or {}
                cur_status = str(inv.get("v3_status") or inv.get("display_status") or "").lower()
                if not inv or cur_status == "draft":
                    raise exc

            invoice_number = str(inv.get("invoice_number") or fb_invoice_id)
            status = str(inv.get("v3_status") or inv.get("display_status") or "sent").lower()
            payment_url = str((inv.get("direct_links") or {}).get("share_link") or "")
            try:
                sl_url = f"{inv_url}/share_link?share_method=share_link"
                sl_res = fb_request(sl_url, env, method="GET")
                sl_val = str(sl_res.get("response", {}).get("result", {}).get("share_link", {}).get("share_link") or "")
                if sl_val:
                    payment_url = sl_val
            except Exception:
                pass

            download_pdf = bool(spec.get("download_pdf"))
            pdf_path = str(spec.get("pdf_path") or "").strip()
            pdf_downloaded = False
            pdf_error = ""
            if download_pdf and pdf_path:
                try:
                    pdf_bytes = fb_request_bytes(f"{inv_url}/pdf", env, accept="application/pdf")
                    if pdf_bytes:
                        Path(pdf_path).write_bytes(pdf_bytes)
                        pdf_downloaded = True
                except Exception as exc:
                    pdf_error = str(exc)

            db_path = Path(env.get("DB_PATH") or DB_PATH)
            conn = sqlite3.connect(db_path, timeout=30)
            conn.row_factory = sqlite3.Row
            cur = conn.cursor()
            client_id = str(spec.get("customerid") or default_client_id or "").strip()
            if client_id:
                sync_invoices(cur, env, account_id, client_id)
            try:
                cur.execute("UPDATE invoice_generations SET status = ? WHERE fb_invoice_id = ?", (status, fb_invoice_id))
            except Exception:
                pass
            conn.commit()
            conn.close()

            print(json.dumps({
                "ok": True,
                "fb_invoice_id": fb_invoice_id,
                "invoice_number": invoice_number,
                "status": status,
                "payment_url": payment_url,
                "pdf_path": pdf_path,
                "pdf_downloaded": pdf_downloaded,
                "pdf_error": pdf_error,
            }))
        except urllib.error.HTTPError as exc:
            body = ""
            try:
                body = exc.read().decode("utf-8", errors="replace")
            except Exception:
                pass
            print(json.dumps({"ok": False, "error": f"FreshBooks HTTP {exc.code}: {body or exc.reason}"}))
            sys.exit(1)
        except Exception as exc:
            print(json.dumps({"ok": False, "error": str(exc)}))
            sys.exit(1)


def main() -> None:
    if len(sys.argv) >= 3 and sys.argv[1] == "--create-invoice":
        create_invoice_from_spec(sys.argv[2])
        return
    if len(sys.argv) >= 3 and sys.argv[1] == "--mark-send-invoice":
        mark_and_prepare_invoice_from_spec(sys.argv[2])
        return

    with file_lock(SYNC_LOCK_PATH):
        env = load_env(ENV_PATH)
        token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
        account_id = env.get("FRESHBOOKS_ACCOUNT_ID", "")
        business_id = env.get("FRESHBOOKS_BUSINESS_ID", "")
        client_id = env.get("FRESHBOOKS_CLIENT_ID_ICSC", "")

        if not token or token.startswith("your_"):
            print(f"[{datetime.now().isoformat()}] FreshBooks token not configured yet; skipping sync.")
            return

        db_path = Path(env.get("DB_PATH") or DB_PATH)
        conn = sqlite3.connect(db_path, timeout=30)
        conn.row_factory = sqlite3.Row
        cur = conn.cursor()

        invoiced_by_code: dict[str, tuple[str, str]] = {}
        if account_id and client_id:
            invoiced_by_code = sync_invoices(cur, env, account_id, client_id)

        if business_id and client_id:
            sync_projects_and_time(conn, cur, env, business_id, client_id, invoiced_by_code)

        conn.commit()
        conn.close()


if __name__ == "__main__":
    main()
