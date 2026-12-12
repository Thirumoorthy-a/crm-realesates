# cPanel mobile backend setup

1. Export a database backup and back up the matching application files.
2. In phpMyAdmin, select `muruganlanddev_crmmuruganland` and import `MOBILE_DATABASE_SETUP.sql` from the server package. This creates ONLY mobile token and reminder-acknowledgement tables and records the migration. It does not delete leads. If the mobile tables already exist from an earlier experimental installation, compare their structure with the migration before reimporting; CREATE IF NOT EXISTS does not upgrade existing columns.
3. Extract the server ZIP into `/home/muruganlanddev/crm.muruganlanddevelopers.com`, merging `app`, `bootstrap`, `config`, `routes`, and `database` with existing folders beside artisan. Replace matching files. No Composer dependency install is required for this update.
4. In File Manager, delete only compiled `.php` files inside `storage/framework/views`. In `bootstrap/cache`, delete `config.php`, `events.php`, and `routes-v7.php`/other `routes-*.php` route-cache files IF present. Keep `services.php`, `packages.php`, `.gitignore` and the directories.
5. Verify `https://crm.muruganlanddevelopers.com/public/api/mobile/v1/me` returns JSON requiring sign-in. Do not put any password or token in that URL. Use the same base URL in the phone app.
6. Keep the existing once-per-minute queue cron enabled:

```
cd /home/muruganlanddev/crm.muruganlanddevelopers.com && /usr/local/bin/php artisan queue:work --stop-when-empty --max-time=50 --tries=3
```

No new email-fetching or duplicate scheduler cron is required for mobile model-change notifications.

## Private server Firebase credentials

- In Firebase `murugan-crm` -> Project settings -> Service accounts, generate/download the server credential using your authorized account.
- In cPanel File Manager, create `/home/muruganlanddev/crm-private` OUTSIDE the subdomain/application document root. Upload the service-account JSON as `/home/muruganlanddev/crm-private/firebase-service-account.json`; restrict its permissions to the hosting user (for example 0600).
- Never put that private file in public/, the APK, a public download ZIP or chat.
- Append the following to the LIVE .env beside artisan; preserve all existing values, especially APP_KEY and database credentials:

```
MOBILE_FIREBASE_PROJECT_ID=murugan-crm
MOBILE_FIREBASE_CREDENTIALS=/home/muruganlanddev/crm-private/firebase-service-account.json
```

- If config.php was cached, remove just that cached file again after editing .env.
- Enable Firebase Cloud Messaging HTTP v1 API for the project and ensure the service account can send FCM messages. The server must allow outbound HTTPS to oauth2.googleapis.com and fcm.googleapis.com.
- API device tokens are hashed; FCM target tokens are encrypted with the existing Laravel APP_KEY. Do not regenerate APP_KEY.

## Test in order

1. Install the Android test APK and sign in as an actual employee. Confirm their permitted leads, today's dashboard and correct Page/Form enquiry history.
2. Schedule a follow-up at least several minutes ahead. Allow notifications and Android exact alarms. Verify sound, vibration and both acknowledgement actions on a real phone. Verify completing/rescheduling/cancelling the task updates reminders.
3. Install a Firebase-CONFIGURED build, sign in and allow notifications. Assign a new lead to this employee. Check both the database notification inbox and a phone alert while the app is backgrounded and terminated normally. Force-stop and restrictive OEM battery policies can prevent delivery until reopening.
4. Sign in as administrator and send a test announcement from Alerts. Verify a non-admin cannot broadcast.
5. Disable an employee or change their password on the website; the old app token must be rejected on the next server request. Logout must remove local reminders.

Do not assume Firebase push works merely because login/local reminders work. It needs the app config, server credential, FCM project permissions, queue worker and device notification permission. Keep all these checks visible in the delivery checklist.
