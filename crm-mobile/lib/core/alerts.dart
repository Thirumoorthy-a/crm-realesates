import 'dart:convert';
import 'dart:io';
import 'package:flutter/services.dart';
import 'package:flutter/foundation.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:timezone/data/latest.dart' as tzdata;
import 'package:timezone/timezone.dart' as tz;
import 'api.dart';
import 'firebase_config.dart';

final crmAlerts = CrmAlerts();

@pragma('vm:entry-point')
Future<void> crmBackgroundPush(RemoteMessage message) async {
  final user = await const FlutterSecureStorage().read(key: 'user_id');
  if (user == null || message.data['recipient_id'] != user) return;
  await FirebaseConfig.initialize();
  final alerts = CrmAlerts();
  await alerts.initialize();
  if (message.data['kind'] == 'schedule_changed') {
    await alerts.scheduleSignal(message.data);
  }
}

class CrmAlerts {
  static const soundChannel = MethodChannel('murugan_crm/alerts');
  Future<void> previewSound() async {
    if (defaultTargetPlatform == TargetPlatform.android) {
      await soundChannel.invokeMethod<void>('previewSound');
      return;
    }
    await initialize();
    await requestPermission();
    if (!await enabled()) throw StateError('Notifications are disabled');
    await plugin.show(
      id: 1000000001,
      title: 'CRM sound test',
      body: 'This is your lead alert sound.',
      notificationDetails: details(),
    );
  }

  final plugin = FlutterLocalNotificationsPlugin();
  void Function(Map<String, dynamic>, String)? onResponse;
  bool ready = false;
  String? pushError;
  Future<void> initialize() async {
    if (ready) return;
    tzdata.initializeTimeZones();
    await plugin.initialize(
      settings: InitializationSettings(
        android: const AndroidInitializationSettings('@drawable/ic_stat_crm'),
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
          notificationCategories: [
            DarwinNotificationCategory(
              'CRM_REMINDER',
              actions: [
                DarwinNotificationAction.plain(
                  'ok',
                  'OK',
                  options: {DarwinNotificationActionOption.foreground},
                ),
                DarwinNotificationAction.plain(
                  'cancel',
                  'Cancel reminder',
                  options: {DarwinNotificationActionOption.foreground},
                ),
              ],
            ),
          ],
        ),
      ),
      onDidReceiveNotificationResponse: (response) {
        if (response.payload == null) return;
        final data = jsonDecode(response.payload!) as Map<String, dynamic>;
        onResponse?.call(data, response.actionId ?? '');
      },
    );
    await plugin
        .resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin
        >()
        ?.createNotificationChannel(
          const AndroidNotificationChannel(
            'crm_alerts_v1',
            'Lead and CRM alerts',
            description: 'New leads and administrator messages',
            importance: Importance.max,
            sound: RawResourceAndroidNotificationSound('crm_alert'),
          ),
        );
    await plugin
        .resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin
        >()
        ?.createNotificationChannel(
          const AndroidNotificationChannel(
            'crm_reminders_v1',
            'Scheduled reminders',
            description: 'Follow-up and site visit reminders',
            audioAttributesUsage: AudioAttributesUsage.alarm,
            importance: Importance.max,
            sound: RawResourceAndroidNotificationSound('crm_alert'),
          ),
        );
    ready = true;
  }

  Future<bool> enabled() async {
    if (Platform.isIOS) {
      final permissions = await plugin
          .resolvePlatformSpecificImplementation<
            IOSFlutterLocalNotificationsPlugin
          >()
          ?.checkPermissions();
      return permissions?.isEnabled ?? false;
    }
    return Permission.notification.isGranted;
  }

  Future<void> requestPermission() async {
    if (Platform.isIOS) {
      await plugin
          .resolvePlatformSpecificImplementation<
            IOSFlutterLocalNotificationsPlugin
          >()
          ?.requestPermissions(alert: true, badge: true, sound: true);
    } else {
      await Permission.notification.request();
    }
    if (Platform.isAndroid) {
      await plugin
          .resolvePlatformSpecificImplementation<
            AndroidFlutterLocalNotificationsPlugin
          >()
          ?.requestExactAlarmsPermission();
    }
  }

  Future<bool> exactAllowed() async =>
      !Platform.isAndroid ||
      (await plugin
              .resolvePlatformSpecificImplementation<
                AndroidFlutterLocalNotificationsPlugin
              >()
              ?.canScheduleExactNotifications() ??
          false);
  NotificationDetails details({bool reminder = false}) => NotificationDetails(
    android: AndroidNotificationDetails(
      reminder ? 'crm_reminders_v1' : 'crm_alerts_v1',
      reminder ? 'Scheduled reminders' : 'Lead and CRM alerts',
      importance: Importance.max,
      priority: Priority.high,
      sound: const RawResourceAndroidNotificationSound('crm_alert'),
      playSound: true,
      enableVibration: true,
      vibrationPattern: Int64List.fromList([0, 600, 200, 600]),
      additionalFlags: reminder ? Int32List.fromList([4]) : null,
      audioAttributesUsage: reminder
          ? AudioAttributesUsage.alarm
          : AudioAttributesUsage.notification,
      ongoing: reminder,
      autoCancel: !reminder,
      onlyAlertOnce: false,
      actions: reminder
          ? const [
              AndroidNotificationAction(
                'ok',
                'OK',
                showsUserInterface: true,
                cancelNotification: false,
              ),
              AndroidNotificationAction(
                'cancel',
                'Cancel reminder',
                showsUserInterface: true,
                cancelNotification: false,
              ),
            ]
          : null,
    ),
    iOS: DarwinNotificationDetails(
      presentAlert: true,
      presentSound: true,
      presentBadge: true,
      categoryIdentifier: reminder ? 'CRM_REMINDER' : null,
    ),
  );
  static int reminderId(String kind, int id) =>
      id * 2 + (kind == 'visit' ? 1 : 0);
  Future<void> schedule(Map<String, dynamic> item) async {
    final id = reminderId(item['kind'] as String, (item['id'] as num).toInt());
    final due = DateTime.tryParse(item['due_at'].toString());
    if (due == null) return;
    final prefs = await SharedPreferences.getInstance();
    final acknowledged = prefs.getStringList('acknowledged') ?? [];
    final key = '${item['key']}@${item['due_at']}';
    if (acknowledged.contains(key)) return;
    await plugin.cancel(id: id);
    if (!due.isAfter(DateTime.now())) {
      return; // App displays overdue reminders with OK/Cancel.
    }
    await plugin.zonedSchedule(
      id: id,
      title: item['title']?.toString() ?? 'CRM reminder',
      body:
          'Your scheduled task is due. Open to acknowledge or cancel the reminder.',
      scheduledDate: tz.TZDateTime.from(due, tz.UTC),
      notificationDetails: details(reminder: true),
      androidScheduleMode: await exactAllowed()
          ? AndroidScheduleMode.exactAllowWhileIdle
          : AndroidScheduleMode.inexactAllowWhileIdle,
      payload: jsonEncode(item),
    );
  }

  Future<void> scheduleSignal(Map<String, dynamic> data) async {
    final kind = data['reminder_kind'].toString();
    final id = int.tryParse(data['record_id'].toString());
    if (id == null) return;
    if (data['active'] == '0') {
      await plugin.cancel(id: reminderId(kind, id));
      return;
    }
    await schedule({
      'key': '$kind:$id',
      'kind': kind,
      'id': id,
      'lead_id': int.tryParse(data['lead_id'].toString()),
      'due_at': data['due_at'],
      'title': kind == 'visit' ? 'Site visit due' : 'Follow-up due',
    });
  }

  Future<void> sync(CrmApi api) async {
    await flushAcknowledgements(api);
    final response = await api.get('/reminders');
    final items = (response['data'] as List).cast<Map<String, dynamic>>();
    final desired = items.map((e) => reminderId(e['kind'], e['id'])).toSet();
    final prefs = await SharedPreferences.getInstance();
    for (final old in prefs.getStringList('scheduled_reminder_ids') ?? []) {
      final id = int.tryParse(old);
      if (id != null && !desired.contains(id)) await plugin.cancel(id: id);
    }
    await prefs.setStringList(
      'scheduled_reminder_ids',
      desired.map((id) => id.toString()).toList(),
    );
    for (final pending in await plugin.pendingNotificationRequests()) {
      if (!desired.contains(pending.id)) await plugin.cancel(id: pending.id);
    }
    for (final item in items) {
      await schedule(item);
    }
  }

  Future<void> acknowledge(
    CrmApi api,
    Map<String, dynamic> data,
    String response,
  ) async {
    await plugin.cancel(
      id: reminderId(data['kind'], (data['id'] as num).toInt()),
    );
    final prefs = await SharedPreferences.getInstance();
    final keys = prefs.getStringList('acknowledged') ?? [];
    keys.add('${data['key']}@${data['due_at']}');
    await prefs.setStringList(
      'acknowledged',
      keys.length > 300 ? keys.sublist(keys.length - 300) : keys,
    );
    final pending = prefs.getStringList('pending_acks') ?? [];
    pending.add(
      jsonEncode({
        'kind': data['kind'],
        'id': data['id'],
        'due_at': data['due_at'],
        'response': response,
      }),
    );
    await prefs.setStringList('pending_acks', pending);
    await flushAcknowledgements(api);
  }

  Future<void> flushAcknowledgements(CrmApi api) async {
    final prefs = await SharedPreferences.getInstance();
    final pending = prefs.getStringList('pending_acks') ?? [];
    final remaining = <String>[];
    for (final encoded in pending) {
      try {
        await api.request(
          'POST',
          '/reminders/ack',
          body: jsonDecode(encoded) as Map<String, dynamic>,
        );
      } on ApiException catch (e) {
        if (e.status != 404 && e.status != 422) remaining.add(encoded);
      }
    }
    await prefs.setStringList('pending_acks', remaining);
  }

  Future<bool> wasAcknowledged(Map<String, dynamic> item) async {
    final prefs = await SharedPreferences.getInstance();
    return (prefs.getStringList('acknowledged') ?? []).contains(
      '${item['key']}@${item['due_at']}',
    );
  }

  Future<void> connectPush(CrmApi api) async {
    String? token;
    try {
      await FirebaseConfig.initialize();
      if (FirebaseConfig.configured) {
        if (Platform.isIOS) {
          final apns = await FirebaseMessaging.instance.getAPNSToken();
          if (apns == null) throw Exception('APNs token is not ready.');
        }
        // ignore: deprecated_member_use
        token = await FirebaseMessaging.instance.getToken();
      }
    } catch (_) {
      pushError = 'Push registration is not ready. Check Firebase/APNs setup.';
    }
    await api.request(
      'PUT',
      '/device',
      body: {'push_token': ?token, 'notifications_enabled': await enabled()},
    );
  }

  Future<void> showPush(RemoteMessage message) async {
    final id =
        DateTime.now().millisecondsSinceEpoch.remainder(1000000000) + 1000000;
    await plugin.show(
      id: id,
      title: message.notification?.title ?? 'Murugan CRM',
      body: message.notification?.body ?? 'New CRM update',
      notificationDetails: details(),
      payload: jsonEncode(message.data),
    );
  }

  Future<void> clear() async {
    await plugin.cancelAll();
    if (FirebaseConfig.configured) {
      try {
        // ignore: deprecated_member_use
        await FirebaseMessaging.instance.deleteToken();
      } catch (_) {
        /* Server logout still revokes this device's API token. */
      }
    }
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('acknowledged');
    await prefs.remove('pending_acks');
    await prefs.remove('scheduled_reminder_ids');
  }
}
