# Murugan CRM 1.1.1 — 27 November 2026

## Install without terminal access

1. Back up the website files and database in cPanel.
2. Extract the delivery ZIP on your computer. Upload **mobile-backend-update.zip** to `/home/muruganlanddev/crm.muruganlanddevelopers.com` and extract it beside `artisan`. This is the Laravel application root, not its `public` subfolder. Replace the included existing files.
3. Keep your existing `.env`, `APP_KEY`, database, private Firebase credentials and customer uploads. They are not included in this update.
4. In File Manager, remove only compiled PHP view files inside `storage/framework/views` (keep `.gitignore` and the folder). Laravel regenerates them. Refresh the browser. CSS and JavaScript URLs include modification timestamps to refresh cached assets.
5. Install **murugan-crm-android-test.apk** over the previous test app, then open it and sign in normally. Version: **1.1.1 (3)**. The installed app must be updated to receive the Flutter fix.

This fix requires no additional SQL if the 1.1 mobile database setup was already completed. The additive `MOBILE_COMPLETE_SETUP.sql` is included for installations still missing that earlier setup; select the intended database in phpMyAdmin before importing it. Do not import an old database backup over live leads.

## Changes

- Fixes the Leads crash when optional metadata is an empty JSON array. The app accepts legacy empty arrays, nulls and objects; the server returns objects for optional lead/enquiry metadata.
- Preserves Facebook Page and Instant Form attribution and separate enquiry history.
- Fixes a small-phone lead date/call-button overflow.
- Fixes website horizontal overflow caused by a hidden status label escaping the table container.
- Displays simple website tables as labeled cards below 768px, preserving forms and desktop tables. Adds wider touch controls and phone filters. The sidebar supports Escape dismissal.

## Verification

- Laravel: **96 tests passed, 709 assertions**, isolated SQLite test database.
- Flutter: **13 tests passed**, including legacy metadata and small-phone layout regressions.
- Website: **101 responsive checks** across 20 routes at 320, 360, 390, 768 and 1440px, including the phone sidebar. No page-level horizontal overflow, failed page responses or JavaScript errors in this audit.
- Phone-sized browser: **8 workflow checks passed** covering employee creation/read/update/password/login, canceling deletion, confirmed deletion, lead creation/read/status/detail/history. Synthetic local records only.
- Backend tests also cover access restrictions, validation, follow-up/visit transitions, protected employee deletion, repeated enquiries, idempotency and revision conflicts. No lead-delete operation was introduced.
- Android debug APK compiled with the supplied public Firebase configuration.

This is an Android debug test build, not a production-signed release. cPanel upload, live MySQL operations, physical-phone push delivery/calling/alarm timing and iOS compilation were not verified by these local checks. Existing Firebase/private-server setup and operating-system notification permissions still apply.
