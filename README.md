# dokumendiregistrid.karlerss.com

An application that aggregates documents from Estonian public-sector
document registries into a single searchable archive.

It periodically scrapes the registries, downloads attached files, extracts
text from a wide range of formats, and exposes the result through a web UI
and full-text search.

A live instance is hosted at <https://dokumendiregistrid.karlerss.com/>.

## What it indexes

Fetchers exist for the following registries:

- **ADR** (`adr.rik.ee`, `adr.politsei.ee`, `adr.smit.ee`, etc.) — ministries,
  prosecutor's office, courts, agencies. See `resources/registries.txt` for
  the full list seeded into the database.
- **RMK** (`adr.rmk.ee`) — Riigimetsa Majandamise Keskus.
- **Riigikantselei** (`dhs.riigikantselei.ee`).
- **Riigikogu** (`riigikogu.ee/tegevus/dokumendiregister`).
- **Tallinn** (`dhs.tallinn.ee/atp`).

For each document the application stores metadata (title, type, date,
counterparties, access restriction, etc.), downloads attached files, and
parses them into searchable plain text and HTML.

## Supported file formats

Parsing is dispatched by `FileParser` based on extension:

- PDF — text and HTML via Apache PDFBox (bundled jar at
  `app/Lib/Parser/bin/pdfbox-app-3.0.2.jar`).
- DOCX, RTF, TXT.
- EML and MSG (Outlook) email messages.
- ASiC-E / BDOC containers (`.asice`, `.bdoc`) — Estonian digitally signed
  containers; signatures are extracted into the `signatures` table and the
  contained files are parsed recursively.
- Generic directories.

## Requirements

- PHP 8.3 with `ext-dom`, `ext-libxml`, `ext-simplexml`, `ext-zip`.
- Composer.
- Node.js + npm (for the front-end assets).
- Java (required by the bundled PDFBox jar for PDF parsing).
- Python 3 with the [`extract_msg`](https://pypi.org/project/extract-msg/)
  module (required for parsing Outlook `.msg` files).
- SQLite (default database; FTS5 is used for full-text search).
- Optional: OpenAI API key or a local Ollama instance, for document
  summarisation.

## Installation

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed --class=OrgSeeder
npm run build
```

Then serve the application with `php artisan serve` (or any PHP-FPM /
web-server setup).

## Configuration

Relevant `.env` entries beyond the Laravel defaults:

- `DB_CONNECTION=sqlite` — the application is developed against SQLite and
  relies on its FTS5 virtual table.
- `OPENAI_SECRET` — to enable OpenAI-powered summarisation
  (`app/Lib/LLM/OpenAI.php`).
- `ADMIN_TOKEN` — token used by the login route to grant admin privileges
  in the session (required for destructive actions such as deleting or
  replacing files).

## Ingesting documents

The primary ingestion command is `app:fetch`:

```bash
# Fetch recent documents for an organisation (by id from the organisations table)
php artisan app:fetch <orgId>

# Walk a date range
php artisan app:fetch <orgId> --start=2024-01-01 --end=2024-01-31

# Fetch a single date, going backwards through the registry
php artisan app:fetch <orgId> --date=2024-06-01 --backwards --limit=100

# Skip downloading attached files (metadata only)
php artisan app:fetch <orgId> --no-files
```

Other useful commands:

- `php artisan app:fetch-single <orgId> <docId>` — re-fetch a specific
  document.
- `php artisan app:orgs [--with-names]` — list configured organisations.
- `php artisan fts:reindex-documents [--chunk=1000]` — rebuild the SQLite
  FTS index.
- `php artisan document:fast-rebuild` — rebuild derived document state.

## Re-checking documents at the source

`app:recheck-daemon` is a long-running process that re-fetches every
document that was public at ingest and records whether it is still public,
has become access-restricted (personal-data restrictions under AvTS § 35 lg 1
p 12 are flagged separately) or has disappeared from the registry. It never
hides or deletes anything by itself: every change lands in the admin review
queue at `/haldus/kontroll`, where the admin can hide the document, delete
its files, re-fetch it or dismiss the change. A daily digest is mailed to
`ADMIN_EMAIL`.

```bash
# Run continuously (see deploy/docregistries-recheck.service for systemd)
php artisan app:recheck-daemon

# Process everything currently due, then exit
php artisan app:recheck-daemon --once

# Probe without writing anything
php artisan app:recheck-daemon --dry-run --limit=20

# Specific documents / organisation
php artisan app:recheck-daemon --document=123 --document=456
php artisan app:recheck-daemon --once --org=7

# From cron, hourly: mail the admin if the daemon has stopped
php artisan app:recheck-health

# Undo "gone" verdicts recorded on HTTP 429/403 and re-queue those documents
php artisan app:recheck-reset-false-gone [--dry-run] [--http-status=429 ...]
```

Behaviour is configured in `config/recheck.php` (per-host request spacing
with per-host overrides, re-check intervals, error backoff). Only HTTP 404
and 410 mean a document is gone. Transient errors (5xx, timeouts, bot
checks, 429 rate limits, 403) never change a document's recorded state; the
host is paused and retried later, and a 429 does not count against the
document's own error backoff. The daemon writes constantly, so the SQLite connection is
configured for WAL mode (`DB_JOURNAL_MODE`, `DB_BUSY_TIMEOUT` in `.env`).

## Web routes

The public UI is in Estonian; the most relevant routes (see
`routes/web.php`) are:

- `/` — search and recent documents.
- `/dokumendid/{document}` — document detail page.
- `/toimikud/{slug}` — dossier (grouped documents).
- `/arhiiv`, `/arhiiv/{org}`, `/arhiiv/{org}/{year}`,
  `/arhiiv/{org}/{year}/{month}` — archive browsing.
- `/projektist` — about page.

Admin-only routes (gated by an `is_admin` session flag set after logging
in with `ADMIN_TOKEN`) cover document/file deletion, file replacement and
re-indexing.

Documents with `visible = false` (hidden or removed) are left out of
search, the API list, dossiers, archive month pages and related
documents. Removed documents answer `410 Gone`.

## Indexing policy

This fork has no sitemap endpoints or sitemap declarations in robots.txt. HTTP
responses, including Laravel errors, carry X-Robots-Tag: noindex, nofollow,
noarchive. Apache also applies that header to static files; enable mod_headers.
For an Nginx deployment use add_header X-Robots-Tag "noindex, nofollow, noarchive"
always at the server level and inherit it in asset locations that add their own
headers. Apply the same header at any separate attachment CDN edge before
making that CDN public, or keep the bucket private. A header at the application
cannot control a separate public file host.

Do not disallow the portal in robots.txt: crawlers need to see the noindex
response to remove already discovered URLs. This is not access control and
only applies to search engines that honor the directive. Keep restricted data
out of public storage.

## Compliance review queue (MCP)

Documents that need a data-protection decision wait in a review queue
(`review_items`). Every flagged document has one open item, which is closed
by a single decision: **remove** (deletes every stored copy of the files plus
the text, leaving only an identifying row so fetchers do not re-ingest it),
**redact** (the PII assessment's plan, or strings the reviewer names) or **keep** (no change, with
the reason recorded). Nothing is removed automatically. Every decision and
its effects are logged in `compliance_actions`.

Agents work the queue over MCP at `POST /mcp` (`routes/ai.php`, tools in
`app/Mcp/Tools`). Every tool, reads included, requires the admin token:

```bash
claude mcp add --transport http registrid https://dokumendiregistrid.karlerss.com/mcp --header "Authorization: Bearer $ADMIN_TOKEN"
```

Tools: `flag` (enter the URLs a letter names), `list_queue`, `get_item`,
`resolve_urls`, `check_exposure` (live HTTP probes, also usable as proof) and
`decide`. `remove` is a two-step call: a dry run returns a `plan_id`, which
must be passed back with `confirm=true`. Each flag records whether its
requester is a public-sector body and whether it concerns personal data;
`list_queue` filters on both (`public_sector`, `personal_data`, the latter
also matching documents the source restricts under AvTS § 35 lg 1 p 12).

`COMPLIANCE_TOMBSTONE_KEEP_TEXT=false` makes removal also blank the title,
recipient and responsible person (default: kept).

Files are served from R2 through Cloudflare, which caches them for up to
4 hours. Set `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_API_TOKEN` (a token with
only Zone > Cache Purge > Purge on the zone) so every delete, withhold or
removal of a public file also purges its URL; without them a deleted file
can stay downloadable from the cache. `check_exposure` probes with a
one-byte GET, so it sees what the cache serves and reports `cache`
(`HIT`, `MISS`, ...).

## Tests

```bash
./vendor/bin/phpunit
```

GitHub Actions runs the offline suite on PostgreSQL 16 and in-memory SQLite.
For a local SQLite run use the PHPUnit defaults; for PostgreSQL, supply
DB_CONNECTION=pgsql and the credentials of a disposable test database.
Never point the PHPUnit suite at a live database. Install the Java, Python and
LibreOffice parser dependencies listed in the workflow. Registry tests use
fixtures under `tests/__fixtures/`; use `--exclude-group external` to skip
explicit live integration probes.

See [import health](docs/import-health.md), [disk health](docs/disk-health.md)
and [private read-only MCP](docs/private-mcp.md) for deployment checks.

## License

Licensed under the [GNU Affero General Public License v3.0](LICENSE)
(AGPL-3.0). Any modified version — including one offered as a network
service — must be made available under the same license.

## Personal data (PII) pipeline

Documents that the source registry has since restricted for personal data
(`AvTS § 35 lg 1 p 12`, detected by the re-check daemon) are run through a
detection → assessment → manual redaction pipeline. Design and decisions are
in `pii_plan.md`.

- **Extraction** (`App\Lib\Pii\Extractor`): one strict-JSON-schema model call
  per document (prompt in `resources/prompts/`), every returned string verified
  against the document, unattributed personal codes swept in.
- **Assessment** (`App\Lib\Pii\Rules`): deterministic rules produce a band
  (INFO / WARN / HIGH), a recommendation and per-subject actions. Advisory only.
- **Admin UI** at `/haldus/isikuandmed`: review, override a person's context,
  preview and apply a redaction, revert it, hide or unhide the document.
- **Redaction** (`App\Lib\Pii\Redactor`): text, HTML, file names, metadata,
  signatures and the FTS index are rewritten; originals move to the private R2
  bucket and touched files get a redacted copy: PDFs are redacted in place
  (PyMuPDF), office files are converted to PDF first (spreadsheets get their
  cells, comments, print headers and properties rewritten beforehand by
  `App\Lib\Pii\SpreadsheetRedactor`, since printing clips cells and turns
  long numbers into `3,94E+10`; `.xls` goes through an `.xlsx` copy), `.txt`
  is rewritten, and
  `.eml`/`.msg`/`.html` are rebuilt as sanitised HTML (headers and body, no
  scripts, images or links), replaced, verified and rendered to PDF with
  dompdf (`App\Lib\Pii\MessageRenderer`) before the PyMuPDF pass. Images and
  signed containers are withheld. Fully revertible.

Nothing is hidden or redacted automatically; the source registry, the model
and takedown requesters never affect visibility directly.

Runtime pieces:

- `php artisan schedule:run` every minute (cron) → `pii:enqueue` dispatches jobs.
- `deploy/docregistries-queue.service` runs `queue:work database`.
- `pip3 install pymupdf`; LibreOffice for office → PDF conversion.
- `.env`: `OPENAI_MODEL`, `PII_DAILY_TOKEN_CAP`, `R2_PRIVATE_BUCKET`; the R2
  API token must have access to both buckets.

## PostgreSQL 16+: production cutover

Install PDO PgSQL in production and both PDO PgSQL and PDO SQLite on the
migration host. Configure an empty, separate PostgreSQL 16+ database using the
example environment variables. Set PG_DATA_PATH for PostgreSQL storage on the
same server. If remote, check its capacity separately, including WAL and indexes.

1. Rehearse on an isolated database and verify a restorable backup on a different
   filesystem. Do not copy the full database onto its existing filesystem.
2. In a maintenance window, stop HTTP traffic, imports, queues, cron and the
   recheck daemon. Checkpoint the SQLite WAL; close all writers. Keep the
   original and verified backup intact after this point.
3. Switch the app configuration to the empty PostgreSQL database, clear Laravel's
   config cache and run php artisan migrate --force, without seeding.
4. Run php artisan app:migrate-sqlite-to-postgres /backup/source.sqlite --dry-run,
   then rerun without --dry-run (optionally --batch=250). Resume with exactly
   the same frozen source and target; each committed batch records progress.
5. Require a zero exit and MATCH for all tables. Spot-check document visibility,
   representative searches and attachments and the admin queue. Derived SQLite
   FTS tables and the old migration ledger are not copied. This tool does not
   move file objects; verify their storage separately.
6. Only then restart the app, queue and daemon with PostgreSQL settings. Before
   new writes, roll back by restoring old code and SQLite environment settings,
   clearing the config cache and restarting services. After new writes, freeze
   and reconcile PostgreSQL changes before reverting. There is no reverse copier.

PostgreSQL uses a generated tsvector, GIN and the simple configuration (which
does not apply Estonian stemming). The same search form, date and filters remain;
equivalent results need not have identical relevance scores. Quotes, OR and
exclusion with - follow PostgreSQL web search syntax; SQLite-specific column,
NEAR and wildcard syntax is not portable. The searchable attachment text is
limited to the first 120,000 characters per document to bound vector size, not
the stored text; exceptionally long metadata also has its own cap.
