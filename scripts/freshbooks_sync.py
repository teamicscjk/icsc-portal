#!/usr/bin/env python3
"""
Cron-scheduled FreshBooks API v2 sync for roi-portal.
- Checks Curtis's FreshBooks invoices for overdue balances and toggles `overdue_lock`.
- Pushes unbilled SQLite `time_logs` to FreshBooks Time Tracking and saves returned entry IDs.
"""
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
    for line in path.read_text().splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        k, v = line.split("=", 1)
        env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def fb_request(url: str, token: str, method: str = "GET", payload: dict | None = None) -> dict:
    headers = {
        "Authorization": f"Bearer {token}",
        "Api-Version": "alpha",
        "Content-Type": "application/json",
    }
    data = json.dumps(payload).encode("utf-8") if payload is not None else None
    req = urllib.request.Request(url, data=data, headers=headers, method=method)
    with urllib.request.urlopen(req, timeout=20) as resp:
        return json.loads(resp.read().decode("utf-8"))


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
        inv_url = f"https://api.freshbooks.com/accounting/account/{account_id}/invoices/invoices?search[customerid]={client_id}"
        try:
            inv_data = fb_request(inv_url, token)
            invoices = inv_data.get("response", {}).get("result", {}).get("invoices", [])
            has_overdue = any(inv.get("v3_status") == "overdue" for inv in invoices)
            cur.execute(
                "INSERT INTO settings (key, value) VALUES ('overdue_lock', ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value",
                ("1" if has_overdue else "0",),
            )
            print(f"[{datetime.now().isoformat()}] Overdue check complete: overdue_lock={int(has_overdue)}")
        except urllib.error.URLError as exc:
            print(f"[{datetime.now().isoformat()}] Invoice check failed: {exc}")

    if business_id and client_id:
        rows = cur.execute("""
            SELECT t.id, t.hours, t.note, t.logged_at, p.code, p.title
            FROM time_logs t
            JOIN projects p ON p.id = t.project_id
            WHERE t.freshbooks_time_entry_id IS NULL AND t.billed = 0
        """).fetchall()

        te_url = f"https://api.freshbooks.com/timetracking/business/{business_id}/time_entries"
        for r in rows:
            duration_sec = int(round(float(r["hours"]) * 3600))
            started_at = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
            payload = {
                "time_entry": {
                    "is_logged": True,
                    "duration": duration_sec,
                    "note": f"[{r['code']}] {r['title']} — {r['note'] or ''}".strip(),
                    "started_at": started_at,
                    "client_id": int(client_id),
                    "billable": True,
                }
            }
            try:
                res = fb_request(te_url, token, method="POST", payload=payload)
                entry_id = str(res.get("response", {}).get("result", {}).get("time_entry", {}).get("id", ""))
                if entry_id:
                    cur.execute("UPDATE time_logs SET freshbooks_time_entry_id = ? WHERE id = ?", (entry_id, r["id"]))
                    print(f"[{datetime.now().isoformat()}] Synced time_log #{r['id']} -> FB entry {entry_id}")
            except urllib.error.URLError as exc:
                print(f"[{datetime.now().isoformat()}] Failed syncing time_log #{r['id']}: {exc}")

    conn.commit()
    conn.close()


if __name__ == "__main__":
    main()
