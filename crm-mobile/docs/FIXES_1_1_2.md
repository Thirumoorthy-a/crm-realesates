# Murugan CRM 1.1.2 (4) — 27 November 2026

## Installation with cPanel File Manager

1. Back up the application files and database.
2. Extract this delivery ZIP on your computer. Upload and extract the inner **mobile-backend-update.zip** beside `artisan` in `/home/muruganlanddev/crm.muruganlanddevelopers.com`. Do not extract the server ZIP inside `public`.
3. Keep the existing `.env`, `APP_KEY`, database, private Firebase credentials and customer uploads. The package does not replace them.
4. Remove only compiled PHP view files inside `storage/framework/views` in File Manager; keep its folder and `.gitignore`. Refresh the website. Updated asset URLs include cache timestamps.
5. Install **murugan-crm-android-test.apk** over the existing Android test app. App version must show 1.1.2 (4). Updating website files alone cannot fix an already installed APK.

No new SQL is required for this fix if the previous mobile database setup is complete. Earlier additive SQL setup files are included only for installations still missing that setup. Do not overwrite the live database with test data.

## Fixes

- Form dialogs now wait until their closing animation and widget removal finish before disposing text controllers. The new call-return test reproduced the disposed-controller error; the fix also covers status, task completion, assignment, targets and announcement forms.
- App lock keeps the navigation tree mounted while hiding it behind the lock screen. A call-note dialog is opened after the resume frame, and failed dialler launches do not leave a pending call-note prompt.
- Theme/language selection waits until the dropdown selection frame finishes. Dropdown content fits narrow form dialogs.
- Login and Settings no longer display the CRM address. Technical Firebase/server setup details are removed from employee Settings. The CRM endpoint remains configured internally.
- Tamil changes this application's locale and saved application preference only. It does not change Android's language, keyboard, other apps or the phone locale.
- Android's Test alert sound now directly plays the bundled `crm_alert.wav` through native MediaPlayer, with visible success/error feedback. It no longer relies on a notification being audible. Phone notification volume, silent mode, Do Not Disturb and OS policies still control audibility. This preview does not prove background push delivery.
- Includes the previous optional-metadata Leads crash fix and phone-friendly website tables.

## Local retest results and scope

| Area | Verified |
| --- | --- |
| Laravel full suite | 98 tests passed, 721 assertions; isolated SQLite database |
| Flutter full suite | 21 widget/unit/data tests passed; analyzer clean |
| Call interactions | Both lead-list automatic call and lead-detail Call button, dialler URI, resume, note save/cancel, lock navigation preservation, theme changes while a dialog is open |
| App lead forms | Create, edit, status save/cancel; repeat enquiries and metadata decoding covered separately |
| App task forms | Follow-up and site-visit completion, cancel confirmation and cancellation, controller cleanup |
| Backend operations | Authentication/revocation, lead scoping/create/edit/status/notes/repeats, schedule/create/reschedule/complete/cancel, reminders/acknowledgement, assignment/capacity, notification permissions, idempotency/revision checks |
| Employee management | Create/read/edit/password/login/disable, explicit delete confirmation and protected-record deletion guards |
| Website browser workflows | 8 phone-sized workflow checks passed on synthetic local records; employee CRUD/login and lead creation/read/status/detail/history |
| Website responsiveness | 101 checks across 20 routes at 320/360/390/768/1440px; no failed responses, page-level horizontal overflow or JavaScript errors |
| Android compilation | Native sound bridge and debug APK compile |

Customers and projects remain read-only in the mobile app where designed. Task cancellation preserves lead/customer history. No lead deletion feature was added.

## Device verification remains open

Two attempts to run the Android native integration test on the connected emulator did not complete: the Flutter VM service disconnected, including a WebSocket connection-closed error. They are **not counted as passes**. Only an emulator was connected; no physical phone was available. Native sound audibility, real dialler return behaviour on employee phones, background/locked/terminated push delivery, exact-alarm timing and biometric hardware must still be checked on the intended phones. Live cPanel/MySQL deployment and iOS compilation were not performed. All browser mutations used synthetic local data, not production leads.

The final normal APK was installed on the emulator, its version was checked as 1.1.2 (4), and its login screen rendered without the server-address control. This startup check does not turn the interrupted native integration tests into passes.

The APK is a debug test build using the existing Firebase public configuration. Production signing is still required before a store release. No private service-account or signing keys are included.
