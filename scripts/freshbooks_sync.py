#!/usr/bin/python3.12
from __future__ import annotations
"""
Cron-scheduled FreshBooks API v2 sync & automatic OAuth token rotation for roi-portal.
- Refreshes access_token automatically if FreshBooks returns HTTP 401 and persists new tokens to .env.
- Checks Curtis's FreshBooks invoices for overdue balances and toggles `overdue_lock`.
- Pushes unbilled SQLite `time_logs` to FreshBooks Time Tracking and records returned entry IDs.
"""
import re
import sqlite3
import json
import urllib.request
import urllib.error
from pathlib import Path
from datetime import datetime, timezone

BASE_DIR = Path(__file__).resolve().parent.parent
ENV_PATH = BASE_DIR / ".env"
DB_PATH = BASE_DIR / "data" / "portal.sqlite"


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
    path.write_text("\n".join(new_lines) + "\n", encoding="utf-8")


def refresh_fb_token(env: dict) -> str:
    refresh_token = env.get("FRESHBOOKS_REFRESH_TOKEN", "")
    client_id = env.get("FRESHBOOKS_OAUTH_CLIENT_ID", "")
    client_secret = env.get("FRESHBOOKS_OAUTH_CLIENT_SECRET", "")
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

    new_access = data["access_token"]
    new_refresh = data.get("refresh_token", refresh_token)
    env["FRESHBOOKS_ACCESS_TOKEN"] = new_access
    env["FRESHBOOKS_REFRESH_TOKEN"] = new_refresh
    update_env_values(ENV_PATH, {
        "FRESHBOOKS_ACCESS_TOKEN": new_access,
        "FRESHBOOKS_REFRESH_TOKEN": new_refresh,
    })
    print(f"[{datetime.now().isoformat()}] Rotated FreshBooks OAuth access token.")
    return new_access


def fb_request(url: str, env: dict, method: str = "GET", payload: dict | None = None) -> dict:
    token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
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


def main() -> None:
    env = load_env(ENV_PATH)
    token = env.get("FRESHBOOKS_ACCESS_TOKEN", "")
    account_id = env.get("FRESHBOOKS_ACCOUNT_ID", "")
    business_id = env.get("FRESHBOOKS_BUSINESS_ID", "")
    client_id = env.get("FRESHBOOKS_CLIENT_ID_ICSC", "")

    if not token or token.startswith("your_"):
        print(f"[{datetime.now().isoformat()}] FreshBooks token not configured yet; skipping sync.")
        return

    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    cur = conn.cursor()

    if account_id and client_id:
        inv_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices?search[customerid]={client_id}&include[]=lines"
        try:
            inv_data = fb_request(inv_url, env)
            invoices = inv_data.get("response", {}).get("result", {}).get("invoices", [])
            has_overdue = any(inv.get("v3_status") == "overdue" for inv in invoices)
            for inv in invoices:
                fb_id = str(inv.get("id", ""))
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
            cur.execute(
                "INSERT INTO settings (key, value) VALUES ('overdue_lock', ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value",
                ("1" if has_overdue else "0",),
            )
            cur.execute(
                "INSERT INTO settings (key, value) VALUES ('last_fb_sync', datetime('now')) ON CONFLICT(key) DO UPDATE SET value = datetime('now')"
            )
            print(f"[{datetime.now().isoformat()}] Synced {len(invoices)} invoices; overdue_lock={int(has_overdue)}")
        except urllib.error.HTTPError as exc:
            print(f"[{datetime.now().isoformat()}] Invoice check failed ({exc.code}): {exc.read().decode()}")
        except Exception as exc:
            print(f"[{datetime.now().isoformat()}] Invoice check failed: {exc}")

    if business_id and client_id:
        # 1. Create FreshBooks projects for any billable portal projects missing fb_project_id
        unlinked_projects = cur.execute("""
            SELECT id, code, title, problem_goal, scope_details, est_hours, hourly_rate
            FROM projects
            WHERE (fb_project_id IS NULL OR fb_project_id = '')
              AND status != 'non_billable'
        """).fetchall()

        proj_url = f"https://api.freshbooks.com/projects/business/{business_id}/projects"
        for p in unlinked_projects:
            desc_parts = [p["problem_goal"] or ""]
            if p["scope_details"] and p["scope_details"].strip():
                desc_parts.append("Scope & Deliverables:\n" + p["scope_details"].strip())
            fb_proj_body = {
                "project": {
                    "title": f"{p['code']} — {p['title']}"[:255],
                    "client_id": int(client_id),
                    "project_type": "hourly_rate",
                    "billing_method": "project_rate",
                    "rate": f"{float(p['hourly_rate'] or 90):.2f}",
                    "description": "\n\n".join(part for part in desc_parts if part),
                }
            }
            if float(p["est_hours"] or 0) > 0:
                fb_proj_body["project"]["budget"] = int(round(float(p["est_hours"]) * 3600))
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

        # 2. Push unbilled time_logs linked to their FreshBooks project_id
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
                "note": f"[{r['code']}] {r['title']} — {r['note'] or ''}".strip(),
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

    conn.commit()
    conn.close()


if __name__ == "__main__":
    main()
