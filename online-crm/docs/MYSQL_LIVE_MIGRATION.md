# Move the CRM database to a live MySQL server

The migration package contains a full schema-and-data SQL file, a schema-only review copy and a verification manifest. Import **real-estate-crm.sql** into one **new, empty database**. It already includes the administrator, permissions, reference records and migration history. Do not import both SQL files into the same database. The schema-only copy is for review, not a substitute for Laravel migrations/reference data on a fresh install. Do not use the older `database/sql/schema.sql`, which predates the current schema.

The local application remains on SQLite unless you explicitly choose a local switch. No live server was accessed. The prepared SQL has been restored and checked on XAMPP MariaDB 10.4.32 using Laravel's MySQL driver. A real MySQL 8 live-server smoke test and concurrency checks are still required.

## What is preserved

- All 42 current CRM tables are created. All durable records, IDs, password hashes, roles, permissions, monetary values, attribution and encrypted strings are copied and verified.
- Existing admin credentials remain valid. No shared/default password is seeded and no extra administrator is created.
- Sessions, password-reset tokens, cache, cache locks, pending/failed jobs and job batches are intentionally empty. Users must sign in again; remember-me tokens are cleared in the export. Drain real jobs before a final export.
- A consistent SQLite snapshot is retained in the private export directory. The source database and local `.env` database connection are not overwritten by the preparation tool.
- File contents are not part of SQL. Also transfer existing private documents and branding files, keeping their paths under `storage/app/private/documents` and `storage/app/private/branding`.

## 1. Create a clean database

In cPanel/phpMyAdmin, create a database and its dedicated user. Hosting may prepend an account prefix to their names; use the exact full names in `.env`.

For a server you administer, create the database with a privileged deployment account:

```sql
CREATE DATABASE real_estate_crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'crm_user'@'localhost' IDENTIFIED BY 'REPLACE_WITH_A_UNIQUE_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON real_estate_crm.* TO 'crm_user'@'localhost';
```

Use a deployment/database-owner account for importing SQL and applying future migrations; the limited runtime user above cannot create or alter tables. Do not use MySQL root as the public application's runtime account. Never import over an existing business database without a reviewed backup and migration plan.

## 2. Import the SQL

phpMyAdmin: select the new empty database, choose **Import**, upload **real-estate-crm.sql**, and run the import. There are no `CREATE USER`, `GRANT`, `CREATE DATABASE`, `USE`, or `DROP TABLE` statements in this export; choose the target database explicitly.

CLI alternative, prompting securely for the deployment account password:

```bash
mysql --default-character-set=utf8mb4 -u YOUR_DEPLOYMENT_USER -p real_estate_crm < real-estate-crm.sql
```

The SQL includes migration history. `php artisan migrate:status` should show every current migration as Ran. Do not run `migrate:fresh`, and do not seed sample data on the live database.

## 3. Configure the live application

Copy `.env.production.example` to `.env` on the server and fill in the actual domain/database credentials. Keep real credentials out of source control and chat.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://crm.your-domain.com
APP_KEY=SECURELY_COPY_THE_EXISTING_APPLICATION_KEY
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=YOUR_EXACT_DATABASE_NAME
DB_USERNAME=YOUR_RUNTIME_DATABASE_USER
DB_PASSWORD="YOUR_UNIQUE_DATABASE_PASSWORD"
DB_TIMEZONE=+05:30

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
```

**Preserve the current APP_KEY when migrating existing encrypted data. Do not run `key:generate` on this imported installation.** Integration credentials, WhatsApp message bodies and event payloads use that key. Transfer it privately from the old `.env`. Password hashes are copied without rehashing. A new key is appropriate only for a genuinely fresh empty installation, or after a separately designed data re-encryption procedure.

`DB_TIMEZONE=+05:30` keeps MySQL sessions consistent with this CRM's Asia/Kolkata timestamps. The dump uses UTC-aware timestamp export/import; the application connection restores the intended local display. If the business timezone changes, review both settings together.

## 4. Deploy files and start processes

Use PHP 8.3+ with PDO MySQL, BCMath, mbstring, XML, ZIP, fileinfo and the other Laravel requirements. The web document root must be the application's **public** directory. Configure HTTPS before production cookies or Meta webhooks are enabled. SQL backups, `.env`, private documents and the project root must never be publicly served.

```bash
composer install --no-dev --prefer-dist --optimize-autoloader
# Build on the server, or upload the public/build assets built locally:
npm ci
npm run build

php artisan config:clear
php artisan migrate:status
php artisan optimize
php artisan queue:restart
```

Make `storage` and `bootstrap/cache` writable by the PHP user without world-writable permissions. Supervise `php artisan queue:work --tries=3 --timeout=60`. Run exactly one scheduler through a once-per-minute `php artisan schedule:run` cron entry. Configure and test SMTP before enabling email notifications; log mail does not deliver mail.

The Nginx/PHP-FPM example in README remains applicable. Shared hosting must point its document root to `public` and provide a reliable background-worker arrangement.

## 5. Cutover checks

Before the final export, stop writes and webhook intake on the old installation, drain queued work, then generate a fresh package. The current package is a point-in-time snapshot; records added after it are not included. Take a host-level backup before importing or deploying. Never run old and new intake endpoints in parallel without an explicit deduplication/cutover plan.

Check admin login, roles, customer/lead totals, project assignments, reports, private downloads, booking PDF/collections, queues and scheduler on the actual live server. Verify encrypted integration fields can be decrypted using the retained APP_KEY. Perform real MySQL concurrency tests before enabling live assignment/booking workloads.

Only after HTTPS and the official WhatsApp Business App coexistence setup are ready should the new callback URL be configured. Your chosen behavior remains **future enquiries only**, without importing old chats or disconnecting the current phone app.

## Regenerating the package locally

```powershell
php scripts/prepare-mysql-export.php
```

The script creates uniquely named staging/restore databases and private output directories, applies the Laravel migrations, copies raw data, checks foreign keys and table fingerprints, dumps SQL, restores it into the second empty database and compares it again. It refuses existing destination databases and existing business records. Files are written under `storage/app/private/exports`; no credentials or APP_KEY are put in the SQL/manifest. SQL still contains private business data and password hashes, so protect it and remove transfer copies from hosting after import.

Connection overrides, when needed, are `CRM_EXPORT_HOST`, `CRM_EXPORT_PORT`, `CRM_EXPORT_USERNAME`, `CRM_EXPORT_PASSWORD`, `CRM_MYSQLDUMP` and `CRM_MYSQL_CLIENT` environment variables. Passwords are passed to client processes through their environment, not command-line arguments. The script is currently for SQLite-to-MySQL exports; it does not silently alter an active MySQL installation.

References: [SQLite snapshot behavior](https://www.sqlite.org/lang_vacuum.html), [MySQL dump/import options](https://dev.mysql.com/doc/refman/8.0/en/mysqldump.html).
