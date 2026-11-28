# ICSC / Three Lanterns — Project ROI & WIP Portal

A lightweight, database-driven client portal and project intake/scoring tracker built with PHP 8+, SQLite (WAL mode), Google Workspace SSO, and Python FreshBooks sync.

## Scoring Model (1–3 Scale, 21 Points Max)
- Revenue & Retention (2x)
- Speed to ROI (2x)
- Hard Cost Savings (1x)
- Customer Experience (1x)
- Uptime & Compliance (1x)

- 15–21 pts: High-Impact -> Enters Active Queue (subject to WIP Cap & Overdue Lock)
- 7–14 pts: Backlog -> Parked until high-ROI items ship, or unlocked immediately with a 50% upfront deposit.

## Quick Local Setup
1. cp .env.example .env
2. sqlite3 data/portal.sqlite < schema.sql
3. php -S 127.0.0.1:8080 -t public
