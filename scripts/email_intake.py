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


def parse_tags(subject: str) -> tuple[str, str, float]:
    entity = "ICSC"
    est_hours = 0.0

    if re.search(r"\[(3L|Three\s*Lanterns)\]", subject, re.I):
        entity = "Three Lanterns"
    elif re.search(r"\[Both\]", subject, re.I):
        entity = "Both"

    hrs_match = re.search(r"\[(\d+(?:\.\d+)?)\s*h(?:rs?)?\]", subject, re.I)
    if hrs_match:
        est_hours = float(hrs_match.group(1))

    clean = re.sub(
        r"\[(TASK|PORTAL|ICSC|3L|Three\s*Lanterns|Both|\d+(?:\.\d+)?\s*h(?:rs?)?)\]",
        "",
        subject,
        flags=re.I,
    )
    clean = re.sub(r"^(Re:|Fwd?:)\s*", "", clean, flags=re.I).strip()
    return (clean or "Email Task Request"), entity, est_hours


def ingest_message(raw_bytes: bytes) -> bool:
    msg = email.message_from_bytes(raw_bytes)
    _, sender_email = parseaddr(msg.get("From", ""))
    sender_email = sender_email.lower().strip()
    subject = decode_mime_str(msg.get("Subject", ""))
    msg_id = (msg.get("Message-ID") or "").strip() or None
    body = extract_plain_body(msg)

    conn = sqlite3.connect(DB_PATH)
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

    title, entity, est_hours = parse_tags(subject)
    next_id = cur.execute("SELECT COALESCE(MAX(id), 0) + 1 FROM projects").fetchone()[0]
    code = f"PRJ-{next_id:03d}"

    cur.execute(
        """
        INSERT INTO projects (code, title, entity, requested_by, problem_goal, status, est_hours, source_message_id)
        VALUES (?, ?, ?, ?, ?, 'intake', ?, ?)
        """,
        (code, title, entity, user["name"], body, est_hours, msg_id),
    )

    conn.commit()
    conn.close()
    print(f"Ingested {code}: '{title}' ({entity}, {est_hours}h) from {sender_email}")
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
        criteria = f'(UNSEEN SUBJECT "{tag_filter}")'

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
