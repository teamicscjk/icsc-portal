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
        r"\[(TASK|PORTAL|BREAK[-\s]?FIX|FIX|BUG|ICSC|3L|Three\s*Lanterns|Both|\d+(?:\.\d+)?\s*(?:h(?:rs?)?|m(?:ins?)?))\]",
        "",
        subject,
        flags=re.I,
    )
    clean = re.sub(r"^(Re:|Fwd?:)\s*", "", clean, flags=re.I).strip()
    return (clean or "Email Task Request"), entity, est_hours, request_type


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


def ingest_message(raw_bytes: bytes, env: dict | None = None) -> bool:
    msg = email.message_from_bytes(raw_bytes)
    _, sender_email = parseaddr(msg.get("From", ""))
    sender_email = sender_email.lower().strip()
    subject = decode_mime_str(msg.get("Subject", ""))
    msg_id = (msg.get("Message-ID") or "").strip() or None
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
        exists = cur.execute(
            "SELECT id FROM projects WHERE source_message_id = ? LIMIT 1",
            (msg_id,),
        ).fetchone()
        if exists:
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
    tag_filter = env.get("GMAIL_SUBJECT_TAG", "[TASK]").strip()
    label_filter = env.get("GMAIL_LABEL_FILTER", "").strip()

    if not user or not app_pw or app_pw.startswith("your_"):
        print("IMAP credentials not configured in .env; skipping.")
        return

    mail = imaplib.IMAP4_SSL(host)
    mail.login(user, app_pw)

    target_box = f'"{label_filter}"' if label_filter else mailbox
    mail.select(target_box)

    if label_filter:
        criteria = "(UNSEEN)"
    else:
        criteria = f'(UNSEEN OR SUBJECT "{tag_filter}" OR SUBJECT "[BREAKFIX]" SUBJECT "[FIX]")'

    status, data = mail.search(None, criteria)
    if status == "OK" and data and data[0]:
        for num in data[0].split():
            _, msg_data = mail.fetch(num, "(RFC822)")
            if msg_data and msg_data[0] and isinstance(msg_data[0], tuple):
                ingest_message(msg_data[0][1])
                mail.store(num, "+FLAGS", r"\Seen")

    mail.logout()


if __name__ == "__main__":
    env = load_env(ENV_PATH)
    if "--imap" in sys.argv:
        run_imap(env)
    else:
        raw = sys.stdin.buffer.read()
        if raw:
            ingest_message(raw)
