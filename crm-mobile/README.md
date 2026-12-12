# Murugan CRM mobile app

## Workspace 1.1 update

Use the latest `murugan-crm-workspace-1.1.zip` delivery and install its server update before the new APK. Read `docs/UPGRADE_1_1.md` for the no-terminal cPanel steps. The package adds the five-tab Home/Leads/Follow-ups/Reports/More workspace, customers/projects/calendar, lead editing/classification/assignment, monthly targets, reports, English/Tamil controls, device unlock and controlled offline synchronization. See `docs/REQUIREMENTS_STATUS.md` for coverage and pending external release/setup work.

`docs/ARCHITECTURE.md`, `docs/RELEASE.md`, `docs/TEST_RESULTS.md` and `docs/mobile-openapi.json` accompany the source. Android builds include the public Firebase configuration supplied for `murugan-crm`; server FCM credentials remain private and separate. You can recreate the local public configuration from your download with `powershell -ExecutionPolicy Bypass -File scripts/import-firebase.ps1 -GoogleServices C:/path/to/google-services.json`.

Android is the current delivery target. An iOS project is included for later work on a Mac.

Branding: original Murugan Land Developers logo, padded launcher artwork with no added text, Material 3, Roboto, green #087C42, charcoal #101820, restrained gold #D4AF37 and light background #F5F7FA. Settings > Appearance offers Light, Dark or Use phone theme and saves the choice. iOS icon assets are prepared; iOS compilation and physical-device verification remain pending.

## What is implemented

- Existing CRM employee/admin login over HTTPS, secure device token storage, logout and account-revocation checks.
- Dashboard: today's leads, pending follow-ups, scheduled site visits, confirmed bookings (sales), overdue tasks.
- Search and paginate permitted leads, create leads, identify repeat enquiries, read Page/Form enquiry history, call using the phone dialler, update status, record call notes.
- Schedule, reschedule, complete or cancel follow-ups and site visits.
- Native scheduled reminders with sound, vibration, OK / Cancel reminder actions, foreground acknowledgement dialog and offline acknowledgement retry.
- Notification-permission check on app opening/resume: Enable notifications or Continue without alerts.
- Alert inbox and administrator announcements to all active employees.
- FCM integration for new CRM notifications and schedule updates. Each device registers separately; duplicate device tokens are reassigned securely.

## Deliverables and current limits

The updated Android APK includes Firebase Android configuration from your supplied google-services.json and remains a TEST BUILD. Login and server-backed features need the mobile backend installed. It can schedule local reminders after login/sync. Background new-lead/admin push requires a configured Firebase build AND server service-account setup. The project ID `murugan-crm` alone is not sufficient.

No live server was modified. No real Firebase or phone delivery test was performed. There is no attached Android device or configured emulator. Android can block notifications, precise alarms, battery/background activity or sound. The app cannot override a user's volume, Do Not Disturb or system restrictions. Android reminder notifications request ongoing/repeating sound until acknowledged, but the OS retains control. Exact timing is requested only when alarm permission is granted; otherwise scheduling is inexact and Settings reports the limitation.

Acknowledging or cancelling a REMINDER does not complete/cancel the underlying CRM task. Use Schedule for that. The server returns up to the next 60 unacknowledged reminders; open the app after changes to keep them in sync. Existing user-assignment scopes are enforced server-side. iOS background scheduling and loud non-dismissible alerts cannot be guaranteed; iPhone signing/push tests are deferred.

## Install backend without Terminal

See `docs/CPANEL_SETUP.md` and the accompanying server-update ZIP. Import its SQL using phpMyAdmin, upload its app/bootstrap/config/routes files, append the mobile environment settings, and clear only the named Laravel cache files. Existing leads are preserved. Keep the existing queue-worker cron enabled.

The default app URL is `https://crm.muruganlanddevelopers.com/public`. Change it in the login screen's CRM server address if your document root later removes `/public`.

## Enable Android Firebase push

1. Open Firebase project `murugan-crm` -> Project settings -> Your apps -> Add Android app.
2. Register package `com.maac.muruganlanddevelopers` exactly.
3. From the Android app settings/downloaded `google-services.json`, obtain public `mobilesdk_app_id`, `project_number`, `project_id`, and `current_key` API key. These are app configuration; never put server service-account keys in the phone app.
4. Copy `firebase-config.example.json` to `firebase-config.json`. Fill the Android app ID, sender/project number and API key. For Android-only work the iOS ID may be empty.
5. Run `powershell -ExecutionPolicy Bypass -File scripts/configure-firebase.ps1` to generate the native Android Firebase resources. This avoids depending on an unconfigured Google Services Gradle plugin.
6. Build with `flutter build apk --debug --dart-define-from-file=firebase-config.json`. A production distribution must use your release signing key, not the debug signature.
7. Configure server FCM HTTP v1 credentials as described in CPANEL_SETUP.md. Do not send private credentials in chat.
8. Install the configured build, sign in, allow notifications and precise alarms, and open Settings to run the sound test.

Foreground notifications, background notifications and terminated-app notifications must each be tested on a real Android phone, with the screen locked and with network/battery settings representative of employees' phones. Schedule a follow-up several minutes ahead, confirm the displayed time, acknowledge it using both actions, then reschedule/cancel it and confirm the stale alert is removed. Test logging out and disabling an employee as well.

## Development

Flutter 3.44 / Dart 3.12 was available on this workstation. Dependencies are pinned by pubspec.lock. Commands:

```
flutter pub get
flutter analyze
flutter test
flutter build apk --debug
```

This Windows installation's flutter.bat launcher stalled. The installed Flutter tool snapshot was used directly for checks/builds; a standard Flutter installation can use the commands above.

## iOS later

Bundle ID: `com.muruganlanddevelopers.muruganCrm`. Minimum deployment target is iOS 15. On a Mac, configure signing with an Apple Developer team, register the iOS app in Firebase, configure the APNs authentication key in Firebase, enable Push Notifications and Background Modes/remote notifications in Xcode, and add the generated GoogleService-Info.plist to the Runner target. Run Flutter dependency resolution and the iOS build on that Mac. The supplied entitlements use development push; distribution signing must use the correct production entitlement. iOS permission requests use the native notification plugin. Critical Alerts are not requested. An unsigned iPhone install file was not produced on Windows.
