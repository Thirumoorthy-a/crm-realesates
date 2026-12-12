# cPanel upgrade to mobile workspace 1.1

This is an incremental update for this Laravel CRM, not a fresh installation. Preserve the live `.env`, APP_KEY, uploaded files and database.

1. Export the live database and back up all matching files before upload.
2. If mobile support has never been installed, first import `MOBILE_DATABASE_SETUP.sql` in phpMyAdmin. If already installed, skip it.
3. Import `MOBILE_WORKSPACE_UPGRADE.sql`. It adds Hot/Warm/Cold classification, record revisions and the Sanctum/request/target tables. It does not delete or reset existing data. Reimport checks existing columns/tables. Verify phpMyAdmin reports success before replacing PHP files. The automated migration tests use SQLite; this phpMyAdmin SQL has not been executed on the live MySQL server.
4. Extract `mobile-backend-update.zip` beside the live `artisan` file at `/home/muruganlanddev/crm.muruganlanddevelopers.com`. Merge and replace matching files, including the supplied `vendor/laravel/sanctum`, `vendor/composer` and package manifests. Composer install is not needed for this matched update. These vendor manifests belong to this CRM's locked dependencies; do not reuse them on a different Laravel project.
5. Keep the supplied `bootstrap/cache/packages.php` and `services.php`. Remove only stale `bootstrap/cache/config.php`, `events.php` and `routes-*.php`, if present. Remove compiled `.php` views inside `storage/framework/views`, keeping the directory and `.gitignore`.
6. Keep the existing queue cron. Password reset mail requires working Laravel mail settings. Firebase sending requires the private server service-account file outside the served application directory, as described in CPANEL_SETUP.md. Do not upload private keys into public/ or a download folder.
7. Check `/public/api/mobile/v1/me` without credentials: it must return a JSON 401 response, not HTML or a directory listing. Install the new Android APK, sign in, test the role scopes and compare dashboard counts to the website.
8. Test one existing lead, one repeat enquiry, one newly assigned lead and a future reminder on a physical phone. Check notifications in foreground/background/locked-screen states. Enable optional app lock only after testing device authentication on that phone.

If the domain document root points directly to Laravel public/, use `https://crm.muruganlanddevelopers.com` as the app server instead of the current `/public` base. Use the same public path for configured webhook callbacks; don't change Meta settings merely for this mobile update.

Rollback means restoring the matching backed-up files and database together. Do not drop new tables or rotate APP_KEY to solve an installation problem. Never import the CRM's initial schema over live data.
