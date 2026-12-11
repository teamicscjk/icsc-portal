#!/usr/bin/python3.12
from __future__ import annotations
"""
Email-to-Task Intake for roi-portal.
Supports two modes:
  1. cPanel Forwarder (Pipe to Program):
     python3 /home/<user>/roi-portal/scripts/email_intake.py --pipe
  2. Gmail / Google Workspace IMAP Poller (Cron every 5 min):
     */5 * * * * /usr/bin/python3 /home/<user>/roi-portal/scripts/email_intake.py --imap
"""
import sys
import re
import imaplib
import email
from email.header import decode_header
from email.utils import parseaddr
from datetime import datetime, timedelta, timezone
import sqlite3
from pathlib import Path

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


def ensure_schema_migration(conn: sqlite3.Connection) -> None:
    cols = [r[1] for r in conn.execute("PRAGMA table_info(projects)").fetchall()]
    if "source_message_id" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN source_message_id TEXT")
        conn.execute("CREATE UNIQUE INDEX IF NOT EXISTS idx_projects_source_msg_id ON projects(source_message_id)")
    if "request_type" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN request_type TEXT NOT NULL DEFAULT 'project'")
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS project_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
            user_name TEXT NOT NULL,
            summary TEXT NOT NULL,
            note TEXT DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
        """
    )
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS project_email_messages (
            message_id TEXT PRIMARY KEY,
            project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
        """
    )


def decode_mime_str(val: str) -> str:
    if not val:
        return ""
    out = []
    for chunk, enc in decode_header(val):
        if isinstance(chunk, bytes):
            out.append(chunk.decode(enc or "utf-8", errors="replace"))
        else:
            out.append(chunk)
    return "".join(out).strip()


def extract_plain_body(msg: email.message.Message) -> str:
    body = ""
    if msg.is_multipart():
        for part in msg.walk():
            ctype = part.get_content_type()
            disp = str(part.get("Content-Disposition", ""))
            if ctype == "text/plain" and "attachment" not in disp:
                charset = part.get_content_charset() or "utf-8"
                payload = part.get_payload(decode=True)
                if payload:
                    body = payload.decode(charset, errors="replace")
                    break
    else:
        charset = msg.get_content_charset() or "utf-8"
        payload = msg.get_payload(decode=True)
        if payload:
            body = payload.decode(charset, errors="replace")

    lines = []
    for line in body.splitlines():
        stripped = line.strip()
        if stripped.startswith(">") or re.match(r"^On .+ wrote:$", stripped):
            break
        if stripped in ("--", "-- "):
            break
        lines.append(line)
    cleaned = "\n".join(lines).strip()
    return cleaned if cleaned else "(Submitted via email — see original thread)"


def parse_tags(subject: str) -> tuple[str, str, float, str]:
    entity = "ICSC"
    est_hours = 0.0
    request_type = "project"

    if re.search(r"\[(BREAK[-\s]?FIX|FIX|BUG)\]", subject, re.I):
        request_type = "breakfix"
    elif re.search(r"\[TASK\]", subject, re.I):
        request_type = "task"
    elif re.search(r"\[(PROJECT|PROJ|PRJ)\]", subject, re.I):
        request_type = "project"

    if re.search(r"\[(3L|Three\s*Lanterns)\]", subject, re.I):
        entity = "Three Lanterns"
    elif re.search(r"\[Both\]", subject, re.I):
        entity = "Both"

    hrs_match = re.search(r"\[(\d+(?:\.\d+)?)\s*h(?:rs?)?\]", subject, re.I)
    mins_match = re.search(r"\[(\d+(?:\.\d+)?)\s*m(?:ins?)?\]", subject, re.I)
    if hrs_match:
        est_hours = float(hrs_match.group(1))
    elif mins_match:
        est_hours = round(float(mins_match.group(1)) / 60.0, 2)

    clean = re.sub(
        r"\[(TASK|PROJECT|PROJ|PRJ|BREAK[-\s]?FIX|FIX|BUG|ICSC|3L|Three\s*Lanterns|Both|\d+(?:\.\d+)?\s*(?:h(?:rs?)?|m(?:ins?)?))\]",
        "",
        subject,
        flags=re.I,
    )
    clean = re.sub(r"^(?:(?:Re|Fwd?)\s*:\s*)+", "", clean, flags=re.I).strip()
    return (clean or "Email Task Request"), entity, est_hours, request_type


def has_portal_tag(subject: str) -> bool:
    return bool(
        re.search(
            r"\[(TASK|PROJECT|PROJ|PRJ|BREAK[-\s]?FIX|FIX|BUG|ICSC|3L|Three\s*Lanterns|Both|\d+(?:\.\d+)?\s*(?:h(?:rs?)?|m(?:ins?)?))\]",
            subject,
            re.I,
        )
    )


def extract_message_id_list(header_val: str | None) -> list[str]:
    if not header_val:
        return []
    ids = re.findall(r"<[^>\s]+>", header_val)
    if ids:
        return ids
    return [tok.strip() for tok in header_val.split() if tok.strip()]


def find_reply_target_project(
    cur: sqlite3.Cursor,
    subject: str,
    in_reply_to: str | None,
    references: str | None,
) -> sqlite3.Row | None:
    ref_ids = extract_message_id_list(in_reply_to) + extract_message_id_list(references)
    for ref_id in ref_ids:
        row = cur.execute(
            """
            SELECT p.* FROM project_email_messages m
            JOIN projects p ON p.id = m.project_id
            WHERE m.message_id = ? LIMIT 1
            """,
            (ref_id,),
        ).fetchone()
        if row:
            return row
        row = cur.execute(
            "SELECT * FROM projects WHERE source_message_id = ? LIMIT 1",
            (ref_id,),
        ).fetchone()
        if row:
            return row

    is_reply = bool(ref_ids or re.match(r"^(?:Re|Fwd?)\s*:", subject.strip(), re.I))
    if not is_reply:
        return None

    m_code = re.search(r"\b((?:PRJ|TSK)-\d+)\b", subject, re.I)
    if m_code:
        row = cur.execute(
            "SELECT * FROM projects WHERE UPPER(code) = ? LIMIT 1",
            (m_code.group(1).upper(),),
        ).fetchone()
        if row:
            return row

    clean_title, _, _, _ = parse_tags(subject)
    if clean_title and clean_title != "Email Task Request":
        row = cur.execute(
            "SELECT * FROM projects WHERE LOWER(TRIM(title)) = LOWER(TRIM(?)) ORDER BY id DESC LIMIT 1",
            (clean_title,),
        ).fetchone()
        if row:
            return row

    return None


def is_approval_reply(body: str) -> bool:
    return bool(
        re.search(
            r"\b(?:approved?|lgtm|looks\s+good|go\s+ahead|green\s+light)\b",
            body or "",
            re.I,
        )
    )


def parse_structured_body(
    body: str,
    default_entity: str,
    default_requester: str,
    default_hours: float,
    default_type: str = "project",
) -> tuple[str, str, float, str, str, str]:
    entity = default_entity
    requester = default_requester
    est_hours = default_hours
    request_type = default_type
    problem_lines = []
    scope_lines = []
    section = None
    matched_any = False

    for raw_line in body.splitlines():
        line = raw_line.strip()
        m_type = re.match(r"^(?:Request\s*)?Type\s*:\s*(.+)$", line, re.I)
        if m_type:
            val = m_type.group(1).strip()
            if re.search(r"(break[-\s/]?fix|fix|bug)", val, re.I):
                request_type = "breakfix"
            elif re.search(r"^tasks?$", val, re.I):
                request_type = "task"
            else:
                request_type = "project"
            matched_any = True
            section = None
            continue

        m_ent = re.match(r"^Entity\s*:\s*(.+)$", line, re.I)
        if m_ent:
            val = m_ent.group(1).strip()
            if re.search(r"(3L|Three\s*Lanterns)", val, re.I):
                entity = "Three Lanterns"
            elif re.search(r"Both", val, re.I):
                entity = "Both"
            else:
                entity = "ICSC"
            matched_any = True
            section = None
            continue

        m_req = re.match(r"^Requested\s*By\s*:\s*(.+)$", line, re.I)
        if m_req:
            if m_req.group(1).strip():
                requester = m_req.group(1).strip()
            matched_any = True
            section = None
            continue

        m_hrs = re.match(r"^Est(?:imated)?\s*Hours?\s*:\s*(\d+(?:\.\d+)?)", line, re.I)
        if m_hrs:
            est_hours = float(m_hrs.group(1))
            matched_any = True
            section = None
            continue

        m_prob = re.match(r"^Problem(?:\s*/\s*Goal)?\s*:\s*(.*)$", line, re.I)
        if m_prob:
            matched_any = True
            section = "problem"
            if m_prob.group(1).strip():
                problem_lines.append(m_prob.group(1).strip())
            continue

        m_scope = re.match(r"^Scope(?:\s*(?:&|and)\s*Deliverables|\s*Details)?\s*:\s*(.*)$", line, re.I)
        if m_scope:
            matched_any = True
            section = "scope"
            if m_scope.group(1).strip():
                scope_lines.append(m_scope.group(1).strip())
            continue

        if section == "problem" and line:
            problem_lines.append(line)
        elif section == "scope" and line:
            scope_lines.append(line)

    if not matched_any:
        return entity, requester, est_hours, body, "", request_type

    problem_goal = "\n".join(problem_lines).strip() or body
    scope_details = "\n".join(scope_lines).strip()
    return entity, requester, est_hours, problem_goal, scope_details, request_type


def ingest_message(raw_bytes: bytes, env: dict | None = None, require_tag_for_new: bool = False) -> bool:
    msg = email.message_from_bytes(raw_bytes)
    _, sender_email = parseaddr(msg.get("From", ""))
    sender_email = sender_email.lower().strip()
    subject = decode_mime_str(msg.get("Subject", ""))
    msg_id = (msg.get("Message-ID") or "").strip() or None
    in_reply_to = msg.get("In-Reply-To")
    references = msg.get("References")
    body = extract_plain_body(msg)

    active_env = env if env is not None else load_env(ENV_PATH)
    db_path = Path(active_env.get("DB_PATH") or DB_PATH)
    conn = sqlite3.connect(db_path)
    conn.row_factory = sqlite3.Row
    ensure_schema_migration(conn)
    cur = conn.cursor()

    user = cur.execute(
        "SELECT * FROM users WHERE email = ? AND active = 1 LIMIT 1",
        (sender_email,),
    ).fetchone()
    if not user:
        conn.close()
        return False

    if msg_id:
        seen_msg = cur.execute(
            "SELECT 1 FROM project_email_messages WHERE message_id = ? LIMIT 1",
            (msg_id,),
        ).fetchone()
        seen_proj = cur.execute(
            "SELECT 1 FROM projects WHERE source_message_id = ? LIMIT 1",
            (msg_id,),
        ).fetchone()
        if seen_msg or seen_proj:
            conn.close()
            return False

    # Check if this email is a reply to an existing project thread
    reply_proj = find_reply_target_project(cur, subject, in_reply_to, references)
    if reply_proj:
        proj_id = reply_proj["id"]
        if msg_id:
            cur.execute(
                "INSERT OR IGNORE INTO project_email_messages (message_id, project_id) VALUES (?, ?)",
                (msg_id, proj_id),
            )
        approved = is_approval_reply(body)
        summary = "Email reply"
        if approved and reply_proj["status"] in ("intake", "pending_approval"):
            cur.execute(
                "UPDATE projects SET status = 'active', deposit_status = 'na', updated_at = datetime('now') WHERE id = ?",
                (proj_id,),
            )
            summary = "Email reply (Approved → Active)"
        elif approved:
            summary = "Email reply (Approved)"
        cur.execute(
            "INSERT INTO project_logs (project_id, user_name, summary, note) VALUES (?, ?, ?, ?)",
            (proj_id, user["name"], summary, body),
        )
        conn.commit()
        conn.close()
        print(f"Logged email reply on {reply_proj['code']} from {sender_email}: {summary}")
        return True

    if require_tag_for_new and not has_portal_tag(subject):
        conn.close()
        return False

    title, tag_entity, tag_hours, tag_type = parse_tags(subject)
    entity, requester, est_hours, problem_goal, scope_details, request_type = parse_structured_body(
        body, tag_entity, user["name"], tag_hours, tag_type
    )
    is_task = request_type in ("breakfix", "task")
    prefix = "TSK" if is_task else "PRJ"
    next_num = cur.execute(
        "SELECT COALESCE(MAX(CAST(SUBSTR(code, 5) AS INTEGER)), 0) + 1 FROM projects WHERE code LIKE ?",
        (f"{prefix}-%",),
    ).fetchone()[0]
    code = f"{prefix}-{next_num:03d}"
    status = "active" if is_task else "intake"
    rate_row = cur.execute("SELECT value FROM settings WHERE key = 'default_rate_usd' LIMIT 1").fetchone()
    try:
        hourly_rate = float(rate_row[0]) if rate_row else 90.0
    except (TypeError, ValueError):
        hourly_rate = 90.0

    cur.execute(
        """
        INSERT INTO projects (code, title, request_type, entity, requested_by, problem_goal, scope_details, status, est_hours, hourly_rate, source_message_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        (code, title, request_type, entity, requester, problem_goal, scope_details, status, est_hours, hourly_rate, msg_id),
    )
    proj_id = cur.lastrowid
    if msg_id:
        cur.execute(
            "INSERT OR IGNORE INTO project_email_messages (message_id, project_id) VALUES (?, ?)",
            (msg_id, proj_id),
        )
    cur.execute(
        "INSERT INTO project_logs (project_id, user_name, summary, note) VALUES (?, ?, ?, ?)",
        (proj_id, user["name"], f"Ingested via email ({request_type}, {entity}, {est_hours}h)", f"Subject: {subject}"),
    )

    conn.commit()
    conn.close()
    print(f"Ingested {code} [{request_type}]: '{title}' ({entity}, {est_hours}h) from {sender_email}")
    return True


def run_imap(env: dict) -> None:
    host = env.get("GMAIL_IMAP_HOST", "imap.gmail.com")
    user = env.get("GMAIL_IMAP_USER", "")
    app_pw = env.get("GMAIL_IMAP_APP_PASSWORD", "")
    mailbox = env.get("GMAIL_IMAP_MAILBOX", "INBOX")
    label_filter = env.get("GMAIL_LABEL_FILTER", "").strip()

    if not user or not app_pw or app_pw.startswith("your_"):
        print("IMAP credentials not configured in .env; skipping.")
        return

    mail = imaplib.IMAP4_SSL(host)
    mail.login(user, app_pw)

    target_box = f'"{label_filter}"' if label_filter else mailbox
    mail.select(target_box)

    status, data = mail.search(None, "(UNSEEN)")
    if status == "OK" and data and data[0]:
        for num in data[0].split():
            _, msg_data = mail.fetch(num, "(BODY.PEEK[])")
            if msg_data and msg_data[0] and isinstance(msg_data[0], tuple):
                handled = ingest_message(msg_data[0][1], env=env, require_tag_for_new=(not bool(label_filter)))
                if handled:
                    mail.store(num, "+FLAGS", r"\Seen")

    scan_sent = env.get("GMAIL_SCAN_SENT", "1").strip().lower() in ("1", "true", "yes", "on")
    if scan_sent:
        sent_mailbox = env.get("GMAIL_IMAP_SENT_MAILBOX", "[Gmail]/Sent Mail")
        try:
            sent_days = max(1, int(env.get("GMAIL_SENT_LOOKBACK_DAYS", "7")))
        except ValueError:
            sent_days = 7
        since_str = (datetime.now(timezone.utc) - timedelta(days=sent_days)).strftime("%d-%b-%Y")
        sel_status, _ = mail.select(f'"{sent_mailbox}"', readonly=True)
        if sel_status == "OK":
            s_status, s_data = mail.search(None, f'(SINCE "{since_str}")')
            if s_status == "OK" and s_data and s_data[0]:
                for num in s_data[0].split():
                    _, msg_data = mail.fetch(num, "(BODY.PEEK[])")
                    if msg_data and msg_data[0] and isinstance(msg_data[0], tuple):
                        ingest_message(msg_data[0][1], env=env, require_tag_for_new=True)

    mail.logout()


if __name__ == "__main__":
    env = load_env(ENV_PATH)
    if "--imap" in sys.argv:
        run_imap(env)
    else:
        raw = sys.stdin.buffer.read()
        if raw:
            ingest_message(raw)
