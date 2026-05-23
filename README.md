# Folio — Document Sharing App

> Take-home extension of [getstreamline/folio-takehome](https://github.com/getstreamline/folio-takehome) for the CivicPlus AI Product Engineer role.

Staff create documents and generate one-time share links for recipients. This submission implements all three requested features plus several unrequested additions that demonstrate production engineering instincts.

---

## Run Locally

**Requirements**: Docker Desktop (running)

```bash
# 1. Clone
git clone https://github.com/Akhilesh1243/CivicPlus-folio-takehome.git
cd CivicPlus-folio-takehome

# 2. Start (builds image, seeds DB, runs migrations, starts server)
docker compose up --build

# 3. Open
open http://localhost:8000/admin.php
```

**Run the test suite:**
```bash
docker compose exec app php tests/test.php
# → 7 passed, 0 failed
```

**Stop:**
```bash
docker compose down
```

> No environment variables, no manual setup, no database to configure. It just works.

---

## What Was Built

### Feature 1 — Scheduled Publishing

Staff can set a future `Publish at` date when creating a document. Until that time, anyone hitting the share link sees a branded **"Not yet available"** page — not the document.

- Admin sees all documents regardless of schedule, with an amber **Scheduled** badge showing the exact publish time
- Recipients are gated at `view.php` — the only place enforcement belongs
- Stored as a nullable UTC datetime (`NULL` = published immediately — backward-compatible)
- Logged to `audit_log` on creation including the scheduled time

![Admin form with Publish at field](screenshots/01-admin-form.png)

![Documents table showing Scheduled and Published badges](screenshots/02-documents-table.png)

![Not yet available page](screenshots/05-not-yet-available.png)

---

### Feature 2 — Human-Readable Document IDs (Slugs)

Every document gets a short, memorable slug automatically on creation.

**Format:** `{kebab-title}-{3-char-base36}` → e.g. `welcome-packet-3kf`, `schedule-test-t42`

- Displayed in the admin documents table
- Staff can reach the share page via `/share.php?slug=welcome-packet-3kf` instead of `/share.php?doc=1`
- Slugs **complement** integer IDs — existing numeric links still work
- Collision-safe: retries up to 5× on `UNIQUE` violation with a fresh suffix
- Enforced via a unique partial index (SQLite doesn't allow `ADD COLUMN ... UNIQUE`)

![Slug chips in the documents table](screenshots/02-documents-table.png)

---

### Feature 3 — Search by Name

A search bar sits above the document list in admin. Filters live with `WHERE title LIKE ?`.

- Shows result count: *"2 results for 'test'"*
- Shows a clear "Clear" link when active
- Empty state when no results match
- LIKE `%term%` is fast at this scale — FTS5 is the documented upgrade path

![Search bar in documents list](screenshots/02-documents-table.png)

---

## Above & Beyond

These were not requested. They're here because they reflect how I'd actually build this.

### Audit Log Timeline

The `audit_log` table was in the original schema but **nothing read from it**. Added a "Recent Activity" timeline to admin — colour-coded dots, relative timestamps, every create and share action visible.

> This was the first thing I noticed after reading the full schema before writing any code.

![Recent Activity timeline](screenshots/03-audit-log.png)

---

### Existing Shares Panel

`share.php` now lists every previous share link for a document — recipient, date, URL — each with a **Copy** button. No more generating a duplicate link because you forgot you already shared it.

![Existing shares panel with copy buttons](screenshots/04-share-page.png)

---

### CSRF Protection

Every POST form is protected with a session-based CSRF token validated via `hash_equals()`. Not in the spec. Added because any form that mutates state needs it, especially in a civic document context.

---

### GitHub Actions CI

Tests run automatically on every push via `.github/workflows/ci.yml`. Green badge = the Docker flow works from a fresh clone.

---

### `DECISIONS.md`

A full architectural decision record covering every non-obvious choice:
- Why `NULL` instead of a boolean flag for `publish_at`
- Why slugs complement rather than replace integer IDs
- Why `LIKE` now and `FTS5` later
- Migration system design
- What I'd build next with more time

---

## Schema

`schema.sql` is **unchanged** (as required). Two migrations extend it:

```
migrations/
  001_scheduled_publishing.sql  →  ALTER TABLE documents ADD COLUMN publish_at TEXT DEFAULT NULL
  002_human_readable_ids.sql    →  ALTER TABLE documents ADD COLUMN slug TEXT + UNIQUE INDEX
```

Migrations are tracked in `schema_migrations` and applied exactly once on every `docker compose up`.

---

## Tests

```
tests/test.php
  [ok] seeded share link resolves to the seeded document       ← original
  [ok] future-scheduled document has publish_at > now          ← feature 1
  [ok] past-scheduled document is accessible                   ← feature 1
  [ok] seeded document has a non-empty URL-safe slug            ← feature 2
  [ok] document can be looked up by slug                        ← feature 2
  [ok] search by name finds matching document                   ← feature 3
  [ok] search by name returns empty for no match                ← feature 3

7 passed, 0 failed
```

---

## File Structure

```
├── schema.sql                          # original, untouched
├── seed.php                            # seeds DB + runs migrations
├── Dockerfile / docker-compose.yml     # container setup
├── Makefile                            # make up / make test / make down
├── DECISIONS.md                        # architectural decision record
├── migrations/
│   ├── 001_scheduled_publishing.sql
│   └── 002_human_readable_ids.sql
├── lib/
│   ├── bootstrap.php                   # db(), helpers, migration runner
│   └── layout.php                      # render_header/footer
├── public/
│   ├── admin.php                       # document list, create, search, audit log
│   ├── share.php                       # create + list share links
│   ├── view.php                        # recipient view with schedule gate
│   └── assets/style.css               # full design system
└── tests/
    └── test.php                        # 7 tests
```

---

## AI Collaboration Note

Used Claude Code as a coding partner throughout. The approach I took:

1. **Read everything first** — fetched and read the full repo (schema, all PHP, Dockerfile, tests) before writing a single line
2. **Plan before implement** — wrote a full architectural plan with tradeoffs and file list before touching code
3. **AI for speed, human judgment for decisions** — let AI handle CSS boilerplate and HTML structure; made every architectural choice myself and documented it in `DECISIONS.md`
4. **The audit log viewer came from reading the schema** — not from an AI suggestion. That's the habit that matters.
