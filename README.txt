JUFbook — production-hardened working build (V21)
=================================================

Stack
-----
PHP 8.1+, MySQL/MariaDB, HTML/CSS, vanilla JavaScript/AJAX.

Homepage rule
-------------
The existing index.php section order and core structural positions are preserved.
Colors, typography, spacing, book-card visual language, animation and responsive
styling may be refined when needed. V21 keeps the same homepage section order and core structural positions. Razorpay checkout is linked from Premium book/audio pages and does not restructure index.php.

Install / update
----------------
Fresh installation:
1. Create/select the real hosting database in cPanel/phpMyAdmin, then import config/schema.sql into that selected database. database.sql is the same canonical fresh schema. The SQL does not hard-code jufbook_db.
2. Copy config/private.example.php to config/private.php on the server and fill
   private values, or use server environment variables.
3. Set the exact HTTPS JUF_BASE_URL and a random JUF_PRIVACY_SALT.
4. Configure JUF_SETUP_TOKEN temporarily, create the first administrator at
   /admin/setup.php, then REMOVE JUF_SETUP_TOKEN.
5. Open /admin/system_health.php and resolve every red error before launch.

Existing installation:
1. Take a full database + site backup.
2. Select the EXISTING JUFbook database in phpMyAdmin, then apply/review config/schema_update.sql. V17 removed hard-coded USE/CREATE DATABASE statements and uses portable information_schema checks for missing columns.
3. Upload all files INCLUDING hidden .htaccess files.
4. Confirm uploads/audio, uploads/audio/books and uploads/audio/chapters deny
   direct HTTP requests; managed audio must play through media.php.
5. Open /admin/system_health.php and complete the production checks.




V21 — Razorpay Standard Checkout + verified Premium fulfilment
-------------------------------------------------------------
- Premium book pages now link to a clean digital checkout; no shipping/card fields are collected by JUFbook.
- Browser payment UI is Razorpay Standard Checkout loaded from checkout.razorpay.com.
- Every attempt creates/reuses a server-side Razorpay Order tied to a JUFbook purchase row.
- Browser success is never trusted by itself: JUFbook verifies HMAC-SHA256 using the server-stored order id, then fetches payment status from Razorpay.
- Premium entitlement activates only when payment is captured.
- Signed webhook endpoint queues events idempotently; CLI/admin worker handles captured/failed/refund/dispute events.
- Admin -> Razorpay Payments shows transaction status and supports provider sync/queue processing without exposing secrets.
- Key Secret and Webhook Secret live only in environment/config/private.php.
- Existing V20 databases must apply config/schema_update.sql before enabling checkout.

V20 — AI Book Assistant + access-aware context
------------------------------------------------
- New logged-in Book Assistant for each book, available from Details and Reader pages when enabled.
- AI requests are server-side only; provider URL/API key never reach JavaScript.
- Context is selected only from published chapters the current reader can access. Premium locked chapters are never sent without entitlement.
- Admin controls Assistant on/off, model fallback, per-reader daily limit and context size.
- Admin AI usage dashboard stores metadata only; raw questions/answers are not stored.
- Account export/closure, Privacy Policy, System Health, Live Integration Test, preflight and maintenance are AI-aware.
- Existing V19 database requires config/schema_update.sql for ai_assistant_usage/settings.
- Real answers require PHP cURL and server-side JUF_AI_API_URL/JUF_AI_API_KEY plus a model.

V17 — shared-hosting deployment safety
-------------------------------------------
- Fresh schema and additive migration no longer CREATE/USE a hard-coded jufbook_db database.
- Import SQL into the database selected in cPanel/phpMyAdmin, including hosts that prefix database names.
- schema_update.sql no longer relies on ADD COLUMN IF NOT EXISTS; missing-column changes use information_schema + prepared ALTER statements for MySQL/MariaDB portability.
- New CLI production preflight: php bin/preflight.php (or --json). It checks PHP extensions, private config, HTTPS URL, media guards/permissions, package SQL portability, database tables/columns/indexes and first-admin setup state without printing secrets.

V16 — catalog scalability + maintenance
-----------------------------------------
- Search results now use real 20-item pagination instead of loading up to 100 cards at once.
- Authors directory supports search and 24-item pagination.
- Homepage author slider loads a bounded featured set and links to the full directory.
- Sitemap output is streamed rather than accumulated into one large PHP array.
- Admin database backup is streamed in batches instead of assembling the entire SQL dump in memory.
- New composite indexes cover common published-book/category/author/audiobook/moderation queries.
- New CLI-only bin/maintenance.php cleans expired security tokens and retention-bounded raw analytics.
- Catalog AJAX endpoints have a generous session throttle against accidental/request-flood database load.

V15 — reader identity + privacy controls
-----------------------------------------
- Optional email verification policy for new Reader accounts.
- SHA-256-hashed, one-time, 24-hour email verification tokens.
- Public anti-enumeration verification-email resend flow.
- Admin Users can see verification status and manually verify when necessary.
- New Account & Privacy page with portable JSON data export.
- Password-confirmed account closure deletes personal reading data; if financial
  purchase history exists the user record is anonymized/disabled instead of
  breaking financial/audit referential integrity.
- Existing pre-V15 readers are marked verified only during the first V15 migration.
- Enable required verification only after SMTP Test succeeds.

V14 — Premium access foundation
-------------------------------
- Premium books: is_premium, price and INR/BDT/USD currency.
- Admin Books and Bulk CSV can create Premium books.
- Configurable Premium free-chapter preview limit is now enforced.
- Locked chapters return HTTP 403 without exposing chapter content.
- Unlocked Premium books appear in the reader's Premium Library.
- New Admin Premium Access page grants/revokes manual test/complimentary access.
- Purchase rows are structured for a later verified payment-provider integration.
- No real payment gateway or real-money checkout is included in V14.

V14 — protected managed audio
-----------------------------
- Local uploads/audio files are private-by-default and cannot be fetched directly.
- media.php authorizes book/chapter access before streaming managed audio.
- HTTP byte-range requests are supported for browser seeking.
- Premium external audio URLs are blocked because they cannot be protected by
  JUFbook access rules; use local managed audio until signed/private storage exists.
- Audiobook playlist and analytics session creation honor the same entitlement rule.

Major platform features already present
---------------------------------------
- Book/category/author/chapter administration and automatic cover/avatar visuals.
- Custom cover and local book/chapter audio uploads with MIME/size validation.
- Public book details, categories, author profiles, search/live suggestions.
- Zen Reader with Paper/Sepia/Dark themes, font/size/line-height/width controls,
  chapter navigation and saved reading progress.
- Personal bookshelf, bookmarks and text highlights.
- Audiobook hub, sticky player, playlist, playback speed and listen analytics.
- Ratings, moderated reviews and structured data.
- Author follow, release feed and in-app notification centre/broadcasts.
- Reader/admin session revocation, lockouts, security headers, CSRF protection,
  upload protections, audit logs and production health diagnostics.
- SMTP mail, password recovery, contact inbox/replies.
- Dynamic canonical/robots/sitemap/Open Graph/JSON-LD SEO.
- Responsive public UI and shared responsive admin shell.

Important production notes
--------------------------
- Never ship a real config/private.php in a ZIP or public repository.
- Keep display_errors OFF in production and inspect the server error log.
- Existing databases should apply config/schema_update.sql for all later migrations including V21 Razorpay purchase/webhook fields.
- Upload hidden .htaccess files. If direct /uploads/audio/... URLs return audio,
  DO NOT launch Premium content until that is fixed.
- JUF_AUDIO_UPLOAD_MAX_MB controls the application-side audio maximum; PHP/hosting
  upload_max_filesize and post_max_size can still be lower.
- Razorpay Standard Checkout is implemented with server-created Orders, server-side HMAC verification, captured-state entitlement, durable signed webhook queue and idempotent event handling.
- Never place JUF_RAZORPAY_KEY_SECRET or JUF_RAZORPAY_WEBHOOK_SECRET in browser JavaScript or Admin database settings.
- This development environment has no live MySQL/Hostinger target, so migration,
  entitlement and real HTTP streaming still need staging/production verification.
- See DEPLOYMENT_CHECKLIST.txt, V21_AUDIT.txt and ROADMAP_STATUS_V21.txt before public launch.
