# Architecture Decision Record — Folio Take-Home

This document captures the non-obvious design choices made during implementation, along with the reasoning and tradeoffs behind each.

---

## 1. Migration System

**Decision**: Implemented a lightweight bespoke migration runner (`run_migrations()` in `lib/bootstrap.php`) instead of a framework dependency.

**Why**: The constraint says `schema.sql` cannot be edited and changes must live in migration files. A full migration library (Phinx, Flyway) would be overkill for a 3-table SQLite app. A ~20-line runner achieves the same guarantees: migrations are ordered by filename, applied exactly once, tracked in `schema_migrations`, and idempotent on re-run.

**Tradeoff**: No rollback support. For this app that's acceptable — the DB is fully reset on `seed.php`. In a production system, I'd add DOWN migrations or use a proper tool.

**Application order**: `seed.php` applies `schema.sql` first, then calls `run_migrations()`. The `db()` function also calls it lazily (guarded: only when `documents` table exists) to handle code paths that skip seed.

---

## 2. Scheduled Publishing — NULL vs. boolean flag

**Decision**: `publish_at TEXT DEFAULT NULL` — a single nullable datetime column. NULL means "published immediately."

**Why**: A boolean `is_draft` flag paired with a separate date column would require two columns and more complex logic. A single nullable column is self-documenting: "if this is set and in the future, the document isn't visible yet." It's also backward-compatible — existing rows get NULL automatically via the migration, so old share links continue to work.

**Tradeoff**: You can't distinguish "intentionally unpublished draft" from "published with no schedule." For v1 that's fine. If drafts become a product requirement, adding an `is_draft BOOLEAN DEFAULT 0` migration would be straightforward.

**Timezone note**: All datetimes are stored in UTC and displayed in `America/Chicago` (as set in bootstrap.php). The `datetime-local` HTML input captures the staff member's local time; we convert via PHP's `strtotime()`. A proper multi-timezone setup would store explicit timezone offsets.

**Gate location**: The gate is in `view.php` (the public-facing side), not in the admin queries. Staff always see all documents in admin regardless of schedule — useful for preview and editing. Only the recipient-facing view enforces the gate.

---

## 3. Human-Readable Slugs — Complement vs. Replace

**Decision**: Slugs *complement* integer IDs. Internal routes still use `?doc=1`. Slugs provide a human-speakable alternate identifier.

**Why**: Replacing the integer PK would require updating every FK reference in `shares` and `audit_log`, and potentially break integrations that already hold numeric IDs. Augmenting is safer and reversible.

**Format**: `{kebab-title}-{3-char-base36}` → e.g. `welcome-packet-3kf`. The suffix prevents collisions between documents with identical titles. Base-36 over 3 chars gives 46,656 possible values — enough for any reasonable number of documents per title.

**Collision handling**: `create_document()` retries up to 5 times on a UNIQUE constraint violation, incrementing a counter in the suffix. In practice, collisions are extremely rare.

**URL design**: `share.php` accepts `?slug=welcome-packet-3kf` as an alternate to `?doc=1`. Both resolve to the same document. This lets staff share a short, speakable URL internally without breaking existing numeric links.

---

## 4. Search by Name — LIKE vs. FTS5

**Decision**: `WHERE title LIKE ?` with a `%term%` pattern.

**Why**: At the scale of this app (tens to hundreds of documents), a full LIKE scan is instant. SQLite's FTS5 virtual table would be the right upgrade for thousands of documents or full-body search, but adds complexity (a separate virtual table, sync triggers or manual `fts_documents` inserts) that isn't justified here.

**Tradeoff**: LIKE `%term%` doesn't support relevance ranking, typo tolerance, or full-body search. Noted as upgrade path. If search becomes a core feature: `CREATE VIRTUAL TABLE docs_fts USING fts5(title, body, content=documents)` plus a trigger on insert/update.

---

## 5. CSRF Protection

**Decision**: Added CSRF token validation to all POST forms using PHP sessions.

**Why**: Not required by the spec, but any form that mutates state is vulnerable to cross-site request forgery. Adding it took ~10 lines in bootstrap.php and a hidden field per form — low cost, meaningful security lift. The token is stored in `$_SESSION` and validated with `hash_equals()` to prevent timing attacks.

**Tradeoff**: Requires `session_start()`, which adds a tiny overhead and requires cookie support in the browser. Both are standard and acceptable.

---

## 6. Audit Log Viewer

**Decision**: Added a "Recent Activity" timeline to admin.php that reads from `audit_log`.

**Why**: The `audit_log` table was already in the schema but nothing in the original app read from it. Displaying it closes the loop — staff can see what happened and when. It also serves as a useful debug tool during development.

**Tradeoff**: The query is unbounded by default (we limit to 20 rows). For a high-volume system, the audit log would be paginated or moved to a dedicated page.

---

## 7. What I'd do with more time

- **Expiring share links**: Add an `expires_at` column to `shares`. `view.php` would gate on expiry the same way it gates on `publish_at`.
- **Revoke shares**: A DELETE endpoint with an audit log entry.
- **FTS5 search**: For full-body document search with ranking.
- **Staff authentication**: The current app hardcodes `staff.id = 1`. A session-based login would use the existing `staff` table.
- **Pagination**: The document list and audit log should paginate at scale.
- **Email delivery**: Currently just shows the share link on screen. Integration with a transactional email provider (SendGrid, Postmark) would complete the workflow.
