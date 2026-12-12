# Murugan CRM 1.1.3 (5): notes and session repair

## Apply to your existing live website — no terminal required

1. Back up the application and export the database in cPanel/phpMyAdmin.
2. Extract this delivery ZIP on your computer. In phpMyAdmin select **muruganlanddev_crmmuruganland**, then import **GO_LIVE_DATABASE.sql** from the inner server ZIP. This additive script supplies missing mobile fields/tables, repairs token timestamps and adds the call disposition field when absent. It does not delete leads or activity history. Do not import a database backup over the live data.
3. Upload the inner **mobile-backend-update.zip** to `/home/muruganlanddev/crm.muruganlanddevelopers.com`, then extract it beside **artisan**. Replace the included files; do not extract inside `public`.
4. Keep the existing `.env`, `APP_KEY`, uploads and private Firebase credentials. In the existing `.env`, use `APP_ENV=production` and `APP_DEBUG=false`. Do not generate a new APP_KEY.
5. Clear compiled PHP files in `storage/framework/views` using File Manager, keeping `.gitignore` and the folder. If present, remove only `bootstrap/cache/config.php` and the `bootstrap/cache/routes-*.php` cache file. Keep `packages.php` and `services.php`. Laravel regenerates these caches as needed.
6. Install **murugan-crm-android-test.apk**, version **1.1.3 (5)**, over the existing app. **Do not uninstall or clear app data**: pending notes may exist on the phone. This update keeps the existing signing identity to preserve installation compatibility.
7. If the app asks you to sign in again, use the same employee account. Old sessions already expired by the database behaviour cannot be recovered. Let pending changes upload in **More > Offline changes**, then open a lead and record a note. The confirmed note appears in **Activity history** in both app and website, with time, outcome and author.

The default endpoint remains configured internally as `https://crm.muruganlanddevelopers.com/public`. Users no longer edit or see server configuration on login or Settings.

## What was fixed

- A legacy MySQL/MariaDB TIMESTAMP rule could add `ON UPDATE CURRENT_TIMESTAMP` to token expiry. Updating `last_used_at` then expired the session, so later requests failed authentication. Reproduced against an isolated MariaDB instance and fixed with explicit stable timestamp definitions and an existing-table repair.
- Call note saving now validates the text, waits for the server receipt and keeps the form/text open on failure. Retries use the same idempotency key for unchanged content to prevent duplicate notes after interrupted responses.
- Offline notes are clearly marked as waiting to upload rather than reported as saved to the CRM. Encrypted queued changes are retained for the same account after an authentication-expiry response; another account cannot access that queue. Explicit sign-out retains its existing cleanup policy, so sync pending changes before voluntarily signing out.
- New activity-history sections show saved notes in the app and website. History is paginated and scoped to the permitted lead. The app refreshes the newest page after a confirmed save.
- Includes the earlier call/dialog lifecycle, appearance/language, sound preview and responsive website fixes.

## Verification

- Entire Laravel suite: **101 tests / 736 assertions passed on SQLite and on isolated MariaDB 10.4** (MySQL-compatible). No SQL modes were relaxed. Fixture assumptions about auto-increment IDs and decimal formatting were corrected for cross-database testing.
- **25 Flutter tests passed**, analyzer clean. Includes failed-save text retention, idempotent retry, queued-vs-saved results, empty-note validation, account-scoped queue survival after expiry, call-note save/cancel, theme changes and metadata handling.
- **9 phone-sized browser workflows passed**, including writing a website note and reading it back from Activity history. Synthetic local records only.
- The combined database upgrade was imported **twice** into a simulated older schema. The existing lead, note and token expiry remained intact, and updating token usage no longer changed expiry.
- New backend cases verify that a saved note is physically stored, receives an activity ID, and is returned in app and website history.

## Deployment boundaries

No cPanel session or server access is connected here, so the live hosting files/database have not been modified. Apply the steps above before using the repaired version. Live MySQL 8 deployment is not established by the local MariaDB run.

The APK is an install-compatible debug build using the existing development signing certificate, not an app-store production release. A dedicated release signing setup is still required for store distribution. Private keys and server credentials are not included. Physical-phone push delivery, sound audibility, exact alarms and biometric hardware still need device verification; the earlier emulator native integration runs disconnected and are not counted as passes.
