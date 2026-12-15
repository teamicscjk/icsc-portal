PRAGMA journal_mode = WAL;
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

INSERT OR IGNORE INTO settings (key, value) VALUES
    ('wip_cap_usd', '2000.00'),
    ('default_rate_usd', '90.00'),
    ('active_score_threshold', '15'),
    ('overdue_lock', '0'),
    ('billing_notify_email', 'billing@team-icsc.com');

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT UNIQUE NOT NULL COLLATE NOCASE,
    name TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'client',         -- admin | client | billing
    active INTEGER NOT NULL DEFAULT 1,           -- 1 = enabled, 0 = revoked
    google_sub TEXT,
    avatar_url TEXT,
    last_login_at TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO users (email, name, role, active) VALUES
    ('jonathan@kos-designs.com', 'Jonathan Kosakowski', 'admin', 1),
    ('jonathan@team-icsc.com', 'Jonathan Kosakowski', 'admin', 1),
    ('curtis.davis@team-icsc.com', 'Curtis Davis', 'client', 1),
    ('kyle.mcnulty@team-icsc.com', 'Kyle McNulty', 'client', 1),
    ('billing@team-icsc.com', 'ICSC Billing', 'billing', 1);

CREATE TABLE IF NOT EXISTS projects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT UNIQUE NOT NULL,
    title TEXT NOT NULL,
    request_type TEXT NOT NULL DEFAULT 'project', -- project | breakfix
    entity TEXT NOT NULL DEFAULT 'ICSC',
    requested_by TEXT NOT NULL DEFAULT 'Curtis Davis',
    problem_goal TEXT NOT NULL,
    scope_details TEXT DEFAULT '',
    status TEXT NOT NULL DEFAULT 'intake',         -- intake | active | backlog | waiting_deposit | completed | billed
    score_revenue INTEGER CHECK(score_revenue BETWEEN 1 AND 3),
    score_speed INTEGER CHECK(score_speed BETWEEN 1 AND 3),
    score_savings INTEGER CHECK(score_savings BETWEEN 1 AND 3),
    score_cx INTEGER CHECK(score_cx BETWEEN 1 AND 3),
    score_uptime INTEGER CHECK(score_uptime BETWEEN 1 AND 3),
    total_score INTEGER DEFAULT NULL,
    est_hours REAL NOT NULL DEFAULT 0,
    hourly_rate REAL NOT NULL DEFAULT 90.00,
    fb_project_id TEXT DEFAULT NULL,
    deposit_status TEXT NOT NULL DEFAULT 'na',     -- na | required | paid
    freshbooks_project_id TEXT,
    freshbooks_invoice_id TEXT,
    source_message_id TEXT UNIQUE,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS time_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    hours REAL NOT NULL,
    note TEXT,
    billed INTEGER NOT NULL DEFAULT 0,
    freshbooks_time_entry_id TEXT,
    logged_at TEXT NOT NULL DEFAULT (datetime('now'))
);

INSERT OR IGNORE INTO projects (id, code, title, entity, requested_by, problem_goal, status, score_revenue, score_speed, score_savings, score_cx, score_uptime, est_hours, hourly_rate, deposit_status) VALUES
    (1, 'PRJ-001', 'WTI-Splynx Overage & Reactivation Bridge', 'ICSC', 'Curtis Davis', 'Automate cellular data cap enforcement, overage invoice generation, and mid-cycle customer reactivation.', 'active', 3, 3, 2, 3, 3, 16.0, 125.00, 'paid'),
    (2, 'PRJ-002', 'Multi-Domain Workspace & cp02 Mail Migration', 'Both', 'Curtis Davis', 'Consolidate legacy domains off cp02 into team-icsc.com Workspace and prevent mail delivery disruptions.', 'active', 2, 3, 3, 2, 3, 12.0, 125.00, 'required'),
    (3, 'PRJ-003', 'Custom Client Portal CSS Theme Refresh', 'Three Lanterns', 'Kyle McNulty', 'Update portal header colors and fonts to match updated marketing deck.', 'backlog', 1, 1, 1, 2, 1, 6.0, 125.00, 'required');

INSERT OR IGNORE INTO time_logs (id, project_id, hours, note, billed) VALUES
    (1, 1, 6.5, 'API usage polling & Splynx webhook handler', 0),
    (2, 1, 3.0, 'Overage billing line-item sync testing', 0),
    (3, 2, 4.0, 'GAM/GYB mailbox export & DNS MX cutover prep', 0);

CREATE TRIGGER IF NOT EXISTS trg_projects_score_insert
AFTER INSERT ON projects
BEGIN
    UPDATE projects
    SET total_score = CASE
        WHEN NEW.score_revenue IS NULL THEN NULL
        ELSE COALESCE(NEW.score_revenue, 0) * 2
           + COALESCE(NEW.score_speed, 0) * 2
           + COALESCE(NEW.score_savings, 0)
           + COALESCE(NEW.score_cx, 0)
           + COALESCE(NEW.score_uptime, 0)
    END
    WHERE id = NEW.id;
END;

CREATE TRIGGER IF NOT EXISTS trg_projects_score_update
AFTER UPDATE OF score_revenue, score_speed, score_savings, score_cx, score_uptime ON projects
BEGIN
    UPDATE projects
    SET total_score = CASE
        WHEN NEW.score_revenue IS NULL THEN NULL
        ELSE COALESCE(NEW.score_revenue, 0) * 2
           + COALESCE(NEW.score_speed, 0) * 2
           + COALESCE(NEW.score_savings, 0)
           + COALESCE(NEW.score_cx, 0)
           + COALESCE(NEW.score_uptime, 0)
    END
    WHERE id = NEW.id;
END;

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
);


CREATE TABLE IF NOT EXISTS project_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
    user_name TEXT NOT NULL,
    summary TEXT NOT NULL,
    note TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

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
);
);
