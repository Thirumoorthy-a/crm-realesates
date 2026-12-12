import 'dart:io';
import 'package:firebase_core/firebase_core.dart';

class FirebaseConfig {
  static bool get configured =>
      const String.fromEnvironment('FIREBASE_PROJECT_ID').isNotEmpty;
  static Future<void> initialize() async {
    if (Firebase.apps.isNotEmpty || !configured) return;
    await Firebase.initializeApp(
      options: FirebaseOptions(
        apiKey: const String.fromEnvironment('FIREBASE_API_KEY'),
        appId: Platform.isIOS
            ? const String.fromEnvironment('FIREBASE_IOS_APP_ID')
            : const String.fromEnvironment('FIREBASE_ANDROID_APP_ID'),
        messagingSenderId: const String.fromEnvironment('FIREBASE_SENDER_ID'),
        projectId: const String.fromEnvironment('FIREBASE_PROJECT_ID'),
        iosBundleId: 'com.muruganlanddevelopers.muruganCrm',
      ),
    );
  }
}
