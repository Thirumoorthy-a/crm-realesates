# Upload this CRM from the local computer to hosting

The ZIP is an upload-ready application package, not an already deployed website. Its application directory includes production Composer dependencies and compiled frontend assets. Real environment secrets, SQLite files, development dependencies, logs, sessions, cache and local backups are excluded. A separate database-import directory includes the verified full MySQL-compatible SQL export, which contains private account/business data and must not be publicly served.

## Required hosting details

- Domain/subdomain, such as crm.yourdomain.com, and HTTPS.
- Hosting type: cPanel/shared hosting or a VPS with SSH.
- PHP 8.3+ with the Laravel/Composer-required extensions.
- An empty MySQL database and a dedicated database user.
- A reliable queue worker and one scheduled cron entry.
- Authorized upload/server access. Do not put passwords or SSH private keys in chat.

## cPanel / shared hosting

1. Back up any existing site and database. Create the intended subdomain and enable SSL.
2. Extract the ZIP into a private directory outside the publicly served document root, for example /home/ACCOUNT/real-estate-crm/.
3. Set the subdomain document root to /home/ACCOUNT/real-estate-crm/application/public. If hosting cannot point to Laravel's public directory, resolve that restriction with the host before activation. Do not expose the application root, vendor directory, .env or database-import directory under public_html.
4. Create an empty MySQL database/user. Import database-import/real-estate-crm.sql into it using phpMyAdmin. Do not import onto an existing business database and do not import a second schema-only file.
5. In application, copy .env.production.example to .env. Set the real HTTPS APP_URL and DB_* credentials. Transfer the existing local APP_KEY securely to preserve encrypted data. Do not generate a replacement key for this imported database.
6. Set PHP to 8.3+ and verify extensions. Dependencies/assets are already included; Node and Composer are not required merely to extract the package. Run composer check-platform-reqs --no-dev if Composer is available, or have the host verify the required extensions.
7. Make storage and bootstrap/cache writable by the PHP account. Never make the whole application world-writable.
8. In cPanel Terminal or the host's authorized command facility, run the validation/optimization commands below. No public installer or unrestricted web command runner is included.
9. Configure a supervised queue worker if hosting supports it. If it does not, use a supported host-managed queue arrangement before enabling integrations; do not assume web requests will process background jobs.
10. Add one once-per-minute cron invoking php /home/ACCOUNT/real-estate-crm/application/artisan schedule:run.

### If cPanel fixes the domain root at public_html

Use the split layout only when the host cannot point the domain at application/public:

- Keep the full **application** folder at /home/ACCOUNT/real-estate-crm/application, outside public_html.
- Copy only the **contents of application/public** into the intended public domain root (public_html for the main domain, or its configured subdirectory).
- Replace the public copy of index.php with the included cpanel-public-index.php, renaming it index.php. Edit its applicationRoot to the actual private application path shown in cPanel File Manager. Do not modify or expose the private .env.
- Keep public .htaccess, build assets and other public files together. Do not copy app, vendor, config, storage or database-import into public_html.
- The split index sets Laravel's public path to the served directory. If the application uses public storage links, create the host-approved storage link for that served public directory; private document downloads use their authenticated controllers.

The supplied override deliberately returns 503 until its private path is configured. Do not place database SQL files or a database installer in the public directory.

## Ubuntu / VPS

1. Use an authorized SSH connection, provision PHP-FPM/Nginx/MySQL/HTTPS and back up existing content. Choose a new release directory to avoid overwriting a working site during preparation.
2. Extract the ZIP outside the Nginx document root, configure .env and import the SQL into a new empty database as described above.
3. Point the HTTPS virtual host at application/public with Laravel's try_files routing and the correct PHP-FPM socket. Restrict .env and private files.
4. Set file ownership and writable storage/bootstrap/cache directories appropriately. Avoid chmod 777.
5. Run the checks below, configure a supervised queue worker and exactly one schedule:run cron, then smoke-test the release before routing public traffic to it.

## Commands after server configuration and database import

```bash
cd /path/to/real-estate-crm/application
php artisan config:clear
php artisan migrate:status
php artisan optimize
php artisan queue:restart
```

Every bundled current migration should already be Ran because the SQL includes migration history. Do not run migrate:fresh. Do not seed sample data. For future code releases, use a privileged deployment account for pending migrations; the restricted runtime account may not have schema-changing privileges.

Queue worker example (supervise using the host's process manager):

```bash
php artisan queue:work --tries=3 --timeout=60 --sleep=3
```

Use cron for schedule:run in production; do not start multiple unsupervised schedule:work processes. Email notifications require SMTP configuration and a delivery test; default log mail does not send messages.

## Verify before cutover

Check HTTPS, admin login, authorization boundaries, customer/lead counts, private documents, booking PDF, reports, queue processing and scheduled reminders. The import has been restore-tested on local XAMPP MariaDB; verify actual MySQL behavior on the selected hosting. Keep a rollback backup and do not run old and new capture endpoints in parallel without a deliberate cutover plan.

The SQL is a point-in-time snapshot. If new records arrive after it was built, stop writes/drain jobs on the old installation and create a fresh verified package before final cutover.

## WhatsApp ads

You selected future enquiries only and currently use the WhatsApp Business app on your phone. Hosting the CRM alone does not connect WhatsApp. Official Business App coexistence eligibility/onboarding and the authorized WABA/phone-number/app-secret configuration are still required. Use the public HTTPS callback on the WhatsApp enquiries screen after hosting is verified. Do not delete/disconnect the existing phone account or import old history as an onboarding shortcut.

See MYSQL-MIGRATION.md for database import, APP_KEY preservation and timestamp settings. Keep transfer archives and SQL files private and remove temporary hosting upload copies after a verified import.
