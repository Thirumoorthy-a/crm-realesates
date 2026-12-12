# Builds and release preparation

Android application ID: `com.maac.muruganlanddevelopers`. iOS bundle ID: `com.muruganlanddevelopers.muruganCrm`. Version: 1.1.3+4006.

```
flutter pub get
dart run build_runner build
flutter analyze
flutter test
powershell -ExecutionPolicy Bypass -File scripts/configure-firebase.ps1
flutter build apk --debug --dart-define-from-file=firebase-config.json
```

Use `config/development.example.json`, `staging.example.json`, or `production.example.json` as the template for each environment. Fill public Firebase app configuration and use matching native resources. Do not place a server service-account file, Meta credentials or signing keys in these files.

## Android production

Create and back up an owner-controlled upload keystore outside the repository using Android Studio or keytool. Keep its passwords in your private password manager. Copy `android/key.properties.example` to ignored `android/key.properties` and fill the local absolute keystore path and credentials. Debug signing is never substituted for release signing.

```
flutter build appbundle --release --dart-define-from-file=firebase-config.json
flutter build apk --release --dart-define-from-file=firebase-config.json
```

A dedicated local release keystore is now configured in the ignored .private/release-signing folder; it is excluded from deliveries. Back up this folder securely. Complete Play Console signing, privacy/data-safety declarations, privacy policy URL, screenshots and real-device acceptance before publishing. The supplied launcher preserves the original logo inside a padded black canvas with no added text.

## iOS later

On a Mac, install Flutter/Xcode tooling, register the iOS app in Firebase, create the native GoogleService-Info.plist and add it to Runner, configure the Apple team and APNs key, and enable Push Notifications plus Background Modes/remote notifications. Face ID usage text is included. The project currently uses development push entitlements; distribution must use production entitlements through the correct provisioning profile.

```
flutter build ios --release --dart-define-from-file=firebase-config.json
flutter build ipa --release --dart-define-from-file=firebase-config.json
```

These iOS commands have not been run here. Silent mode, Focus, battery policies and notification permissions can affect sound/delivery. No app can guarantee an uninterruptible alert at an exact time on every phone; validate real employee devices against DEVICE_ACCEPTANCE.md.


Signed compact APKs are in dist/signed-release-1.1.3. Read its README.md before replacing an older debug installation. Modern ARM64 phones use the 21.6 MiB APK. The build used --release --split-per-abi --obfuscate --split-debug-info=.private/release-symbols/1.1.3 and the existing Firebase public configuration.

Play Store AAB: dist/play-store-1.1.3/murugan-crm-1.1.3-4006-release.aab. Validated with bundletool 1.18.3 and the existing release certificate. Read PLAY-STORE-UPLOAD.md for Play App Signing compatibility and version-code guidance.
