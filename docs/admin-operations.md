# Administration setup and recovery

## Deploying on Hostinger shared hosting

1. Deploy source and the production assets in `public/build`. Point the domain's document root at Laravel's `public` directory; do not expose the repository root.
2. Preserve the existing `.env` and `APP_KEY`. Configure the absolute `BACKUP_DUMP_BINARY` and `BACKUP_RESTORE_BINARY` paths for `mysqldump`/`mysql` (or compatible MariaDB tools). `BACKUP_TIMEOUT` defaults to 300 seconds.
3. Configure `BACKUP_STORAGE_PATH` only if the default `storage/app/private/database-backups` is not outside the web document root. The directory must be private, writable by PHP, and have at least 100 MB free; actual backups may need more space. Never link it into `public/storage`.
4. Run `php artisan migrate --force` and rebuild any production configuration cache. The new migration adds backup metadata, a nullable sale tax-rate column, an activity-log retention index, and non-overwriting settings defaults.
5. Run `php artisan backup:check` using the same PHP CLI binary as cron. Native process execution (`proc_open`), gzip, MySQL/MariaDB tools, and their database privileges are required. All application tables must use InnoDB. Dumps include schema/data, views, triggers, routines, and events. If privileges or hosting restrictions prevent export, the request fails without publishing a partial backup.
6. Create **one hPanel cron task every minute** invoking your account's PHP CLI binary, the application's absolute `artisan` path, and `admin:maintenance`. For example: `/absolute/php /absolute/application/artisan admin:maintenance`. Obtain those paths from your hosting account. A permanent queue worker is not required for this feature.
7. Check cron output, create a backup from Administration > Database Backup, wait for Completed, and download it. The readiness warning clears after cron has checked in. Perform an isolated restore rehearsal before release.

Cron only processes backups requested by an administrator; it does **not** create scheduled backups. It processes at most one request per run and prunes activity logs once per Manila calendar day. A filesystem lock prevents overlapping backup/restore operations. Requests interrupted by a killed process become Interrupted at the next maintenance run.

## Settings and retention

Administrators can change business name/contact details, receipt heading/footer, default tax percentage, log-retention months, and the number of successful backups to retain. Currency remains PHP and timezone remains Asia/Manila. Tax is a percentage: `12` means 12%, with the existing calculation order preserved. Changes apply to new carts; draft sales preserve their saved rate, and legacy drafts infer it from their saved subtotal/tax amount. Completed amounts are never recalculated.

Defaults are two calendar months of activity logs and the latest 14 successful backup artifacts. Retention reductions display their impact before confirmation. Activity pruning runs daily; backup pruning runs only after a new successful backup. Failed requests never remove good backups. Missing files do not consume retained-backup slots. Admins may separately confirm permanent deletion of an individual artifact.

The audit viewer supports filters, before/after details, and filtered CSV export. Model writes and their audit entries share a database transaction. Authentication audit failures go to the application log without disabling login. Bulk SQL or `saveQuietly` in future code bypasses model events: add an explicit audit event inside the operation's transaction, or use the audited model methods. Audit payloads allowlist business fields and exclude credentials, tokens and uploaded-file content. History before deployment cannot be reconstructed.

## Restore procedure (CLI only)

This operation replaces the active configured database. Rehearse it against an isolated database first. Pause other application workers, imports and external database writers. Confirm the `.env` connection points at the intended target and preserve the application key and files separately.

Run `php artisan backup:restore BACKUP_ID --force --confirm-database=EXACT_DATABASE_NAME`.

The command requires a completed local artifact and matching SHA-256 checksum, acquires the operation lock, enables maintenance mode, and creates a verified pre-restore safety backup. If that backup fails, import never starts. It streams the selected SQL into the active database and preserves metadata for the source and safety artifacts after restoration. Pending/running requests in the restored snapshot become Interrupted rather than being replayed.

On success the command releases maintenance mode only if it enabled it. On failure, maintenance stays enabled: inspect the database and use the safety backup for recovery before explicitly running `php artisan up`. Do not blindly retry against a partially restored database. If the schema is unusable, use the hosting administrator's native database import tools with the preserved safety artifact. Do not delete safety files during recovery.

Backups contain database content, including sensitive customer/account data. They do not contain product images, source files, `.env`, or `APP_KEY`. Maintain separately protected copies of those and download/off-site copies of important database backups; same-server retention does not protect against loss of the hosting account.

## Verification commands

- `php artisan test --compact` — isolated SQLite feature/unit tests, including permissions, retention, settings, audit rollback, download integrity and backup failure cleanup.
- `php tests/Integration/verify-backup.php --run` — opt-in native MySQL dump/restore rehearsal. Requires local MySQL database-creation privileges and the client binaries. It creates a randomly named disposable database and separate storage/maintenance directory, compares restored schema and data, then drops only that test database. It never selects the application database.
- `php -S 127.0.0.1:8099 -t public tests/Browser/admin-router.php` — local-only admin UI preview with a synthetic administrator and isolated SQLite fixture. Open `/admin/settings`, `/admin/activity-logs` and `/admin/backup`. Do not expose or deploy this test router.

Before release, verify the actual Hostinger cron/runtime configuration and test phone/tablet interaction, receipt printing/PDF output, database download protection, and an isolated restore. These hosting checks cannot be inferred from a local passing test.
