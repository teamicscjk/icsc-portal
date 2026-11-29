# ICSC / Three Lanterns — Project ROI & WIP Portal

A lightweight, database-driven client portal and project intake/scoring tracker built with **PHP 8+**, **SQLite (WAL mode)**, **Google Workspace SSO**, **Email-to-Task Intake**, and **Python FreshBooks sync**.

## Screenshots

### Dashboard & WIP Guardrails
![Dashboard](docs/screenshots/dashboard.png)

### Active Project Queue
![Project Queue](docs/screenshots/tab_project_queue.png)

### FreshBooks Invoices & Billing Visibility
![Invoices](docs/screenshots/tab_invoices_4.png)

### Client Project Intake & 1–3 ROI Scoring
![Submit Request Form](docs/screenshots/tab_submit_request.png)

### Admin & Google Workspace SSO Access Control
![Admin & Access Control](docs/screenshots/tab_admin_access_control.png)

---

## Scoring Model (1–3 Scale, 21 Points Max)
- **Revenue & Retention (2x):** 1 = None, 2 = Indirect, 3 = Direct MRR / stops active churn
- **Speed to ROI (2x):** 1 = 3+ months, 2 = 30–90 days, 3 = Immediate (<= 30 days)
- **Hard Cost Savings (1x):** 1 = Negligible, 2 = Saves admin hours, 3 = Eliminates license/carrier fee
- **Customer Experience (1x):** 1 = Internal only, 2 = Portal polish, 3 = Eliminates recurring support tickets
- **Uptime & Compliance (1x):** 1 = Low risk, 2 = Minor bug fix, 3 = Prevents outage, security, or 10DLC block

- **15–21 pts**: High-Impact -> Enters Active Queue (subject to WIP Cap & Overdue Lock)
- **7–14 pts**: Backlog -> Parked until high-ROI items ship, or unlocked immediately with a 50% upfront deposit.
- **Break / Fix**: Urgent fixes, outages, or broken workflows -> Bypass ROI scoring and enter the Active Queue directly (prioritized ahead of standard feature backlog items).

---

## Email-to-Task Intake
Authorized users in the `users` table can submit tasks directly via email:
- **Subject Tags:** Include `[TASK]` (standard ROI project) or `[BREAKFIX]` / `[FIX]` / `[BUG]` (fast-tracked Break / Fix), plus optional `[ICSC]`, `[3L]`, `[Both]`, and `[4h]` hour estimates.
- **Structured Body Fields:** Optionally include `Type: Break / Fix`, `Entity: ICSC`, `Estimated Hours: 2`, `Problem / Goal:`, and `Scope & Deliverables:`.
- **cPanel Forwarder Pipe:** Pipe `tasks@yourdomain.com` to `roi-portal/scripts/email_intake.py --pipe`.
- **Gmail IMAP Cron:** Poll your Workspace inbox via `scripts/email_intake.py --imap`.

---

## Quick Local Setup (macOS / Linux)
1. `cp .env.example .env`
2. `sqlite3 data/portal.sqlite < schema.sql`
3. `php -S 127.0.0.1:8080 -t public`

## cPanel Deployment
1. Clone repository to `/home/<cpanel_user>/roi-portal` (outside `public_html`).
2. Copy `.env.example` to `.env` and populate `GOOGLE_CLIENT_ID`, FreshBooks OAuth credentials, and `GMAIL_IMAP_*`.
3. Run `sqlite3 data/portal.sqlite < schema.sql && chmod 750 data && chmod 660 data/portal.sqlite`.
4. Symlink your subdomain document root to `/home/<cpanel_user>/roi-portal/public`.
5. Add cron jobs:
   - FreshBooks sync (every 15 min): `*/15 * * * * /usr/bin/python3 /home/<cpanel_user>/roi-portal/scripts/freshbooks_sync.py >> /home/<cpanel_user>/roi-portal/data/sync.log 2>&1`
   - Gmail IMAP intake (every 5 min): `*/5 * * * * /usr/bin/python3 /home/<cpanel_user>/roi-portal/scripts/email_intake.py --imap >> /home/<cpanel_user>/roi-portal/data/intake.log 2>&1`
