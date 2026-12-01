#!/usr/bin/python3
"""
Safe, idempotent SQLite migration for data/portal.sqlite.
Adds missing columns and tables without altering or losing existing rows.
"""
from __future__ import annotations

import sqlite3
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent
ENV_PATH = BASE_DIR / ".env"


def resolve_db_path() -> Path:
    if ENV_PATH.exists():
        for line in ENV_PATH.read_text(encoding="utf-8").splitlines():
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            if k.strip() == "DB_PATH":
                val = v.strip().strip('"').strip("'")
                if val:
                    return Path(val)
    return BASE_DIR / "data" / "portal.sqlite"


DB_PATH = resolve_db_path()


def migrate(db_path: Path = DB_PATH) -> None:
    if not db_path.exists():
        raise FileNotFoundError(f"Database not found at {db_path}")

    conn = sqlite3.connect(db_path)
    conn.execute("PRAGMA journal_mode = WAL;")
    conn.execute("PRAGMA foreign_keys = ON;")

    cols = {r[1] for r in conn.execute("PRAGMA table_info(projects)").fetchall()}
    migrations: list[str] = []

    if "request_type" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN request_type TEXT NOT NULL DEFAULT 'project'")
        migrations.append("projects.request_type")

    if "scope_details" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN scope_details TEXT DEFAULT ''")
        migrations.append("projects.scope_details")

    if "fb_project_id" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN fb_project_id TEXT DEFAULT NULL")
        migrations.append("projects.fb_project_id")

    if "source_message_id" not in cols:
        conn.execute("ALTER TABLE projects ADD COLUMN source_message_id TEXT")
        migrations.append("projects.source_message_id")

    conn.execute("CREATE UNIQUE INDEX IF NOT EXISTS idx_projects_source_msg_id ON projects(source_message_id)")

    conn.execute("""
        CREATE TABLE IF NOT EXISTS invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fb_invoice_id TEXT NOT NULL UNIQUE,
            invoice_number TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'draft',
            create_date TEXT,
            due_date TEXT,
            amount REAL NOT NULL DEFAULT 0.0,
            outstanding REAL NOT NULL DEFAULT 0.0,
            payment_url TEXT DEFAULT '',
            lines_json TEXT DEFAULT '[]',
            notes TEXT DEFAULT '',
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )
    """)

    conn.execute("""
        CREATE TABLE IF NOT EXISTS project_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
            user_name TEXT NOT NULL,
            summary TEXT NOT NULL,
            note TEXT DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    """)

    conn.commit()
    conn.close()

    if migrations:
        print(f"Applied migrations to {db_path}: {', '.join(migrations)}")
    else:
        print(f"Database {db_path} is already up to date.")


if __name__ == "__main__":
    migrate()
