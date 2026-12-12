import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher_platform_interface/url_launcher_platform_interface.dart';
import 'package:url_launcher_platform_interface/link.dart';
import 'package:murugan_crm/main.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/alerts.dart';
import 'package:murugan_crm/core/brand.dart';
import 'package:murugan_crm/core/language.dart';
import 'package:murugan_crm/screens/settings.dart';
import 'package:murugan_crm/screens/leads.dart';
import 'package:murugan_crm/screens/forms.dart';
import 'package:murugan_crm/screens/schedule.dart';
import 'package:murugan_crm/features/workspace/presentation/lead_edit.dart';

class Dialler extends UrlLauncherPlatform {
  @override
  LinkDelegate? get linkDelegate => null;
  String? dialled;
  @override
  Future<bool> launchUrl(String url, LaunchOptions options) async {
    dialled = url;
    return true;
  }
}

class FixtureApi extends CrmApi {
  FixtureApi() {
    profile = {
      'user': {
        'id': 1,
        'role': 'sales_executive',
        'name': 'QA Employee',
        'email': 'qa@example.test',
      },
      'statuses': ['New', 'Contacted', 'Qualified', 'Won', 'Lost'],
    };
  }
  final writes = <Map<String, dynamic>>[];
  @override
  Future<bool> restore() async => false;
  @override
  Future<Map<String, dynamic>> get(String path) async =>
      path.startsWith('/followups?') || path.startsWith('/visits?')
      ? {
          'data': [
            {
              'id': 4,
              'lead_id': 1,
              'lead': {'name': 'QA Customer', 'phone': '9876500001'},
              'project': {'name': 'QA Garden'},
              'type': 'Call',
              'status': path.startsWith('/visits') ? 'SCHEDULED' : 'PENDING',
              'due_at': '2026-12-30T10:00:00+05:30',
              'scheduled_at': '2026-12-30T10:00:00+05:30',
              'sync_version': 1,
              'updated_at': '2026-11-27T10:00:00+05:30',
            },
          ],
        }
      : path.startsWith('/leads/')
      ? {
          'id': 1,
          'name': 'QA Customer',
          'phone': '9876500001',
          'status': 'New',
          'source': 'Website',
          'can_update': true,
          'can_assign': false,
          'enquiries_count': 1,
          'enquiries': {'data': [], 'last_page': 1, 'current_page': 1},
        }
      : {'data': []};
  @override
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    writes.add({'method': method, 'path': path, 'body': body});
    return {'id': 1, 'saved': true, 'activity_id': 1};
  }
}

Future<void> reveal(WidgetTester tester, Finder target, double delta) =>
    tester.scrollUntilVisible(
      target,
      delta,
      scrollable: find
          .descendant(
            of: find.byType(ListView).last,
            matching: find.byType(Scrollable),
          )
          .first,
    );
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUp(() {
    SharedPreferences.setMockInitialValues({});
    Brand.mode.value = ThemeMode.dark;
    AppLanguage.locale.value = const Locale('en');
    final messenger =
        TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
    messenger.setMockMethodCallHandler(
      const MethodChannel('flutter.baseflow.com/permissions/methods'),
      (c) async => 1,
    );
    messenger.setMockMethodCallHandler(
      const MethodChannel('dexterous.com/flutter/local_notifications'),
      (c) async => c.method == 'pendingNotificationRequests' ? [] : true,
    );
  });
  tearDown(() {
    debugDefaultTargetPlatformOverride = null;
  });
  Future<void> open(WidgetTester tester, FixtureApi api, Widget screen) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(CrmApp(api: api));
    await tester.pumpAndSettle();
    final context = tester.element(find.byType(Scaffold).first);
    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
    await tester.pumpAndSettle();
  }

  testWidgets(
    'Settings switches theme and app-only Tamil with dropdown routes open',
    (tester) async {
      final api = FixtureApi();
      await open(tester, api, SettingsScreen(api: api, onLogout: () async {}));
      expect(find.text('CRM server'), findsNothing);
      expect(find.textContaining('https://crm.'), findsNothing);
      for (final mode in ['Light', 'Dark', 'Use phone theme']) {
        await tester.ensureVisible(
          find.byType(DropdownButtonFormField<ThemeMode>),
        );
        await tester.tap(find.byType(DropdownButtonFormField<ThemeMode>));
        await tester.pumpAndSettle();
        await tester.tap(find.text(mode).last);
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
      }
      final deviceLocale = WidgetsBinding.instance.platformDispatcher.locale;
      await reveal(tester, find.byType(DropdownButtonFormField<String>), -300);
      await tester.tap(find.byType(DropdownButtonFormField<String>));
      await tester.pumpAndSettle();
      await tester.tap(find.text('தமிழ்').last);
      await tester.pumpAndSettle();
      expect(AppLanguage.locale.value.languageCode, 'ta');
      expect(WidgetsBinding.instance.platformDispatcher.locale, deviceLocale);
      expect(tester.takeException(), isNull);
      await AppLanguage.change('en');
      await tester.pumpAndSettle();
      expect(find.text('Settings'), findsOneWidget);
    },
  );
  testWidgets(
    'Call opens dialler and resume note survives app lock and theme change',
    (tester) async {
      final api = FixtureApi(), dialler = Dialler();
      UrlLauncherPlatform.instance = dialler;
      await open(tester, api, LeadScreen(api: api, id: 1));
      await tester.tap(find.text('Call customer'));
      await tester.pumpAndSettle();
      expect(dialler.dialled, 'tel:9876500001');
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(find.text('Record call note'), findsOneWidget);
      await Brand.setMode(ThemeMode.light);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.enterText(find.byType(TextField).last, 'QA phone follow-up');
      await tester.tap(find.text('Save').last);
      await tester.pumpAndSettle();
      expect(api.writes.length, 2);
      expect(api.writes.first['path'], '/leads/1/calls');
      expect((api.writes.first['body'] as Map)['dial_status'], 'DIALLED');
      expect(api.writes.last['method'], 'PATCH');
      expect(api.writes.last['path'], startsWith('/leads/1/calls/'));
      expect((api.writes.last['body'] as Map)['result'], 'NO_ANSWER');
      expect(tester.takeException(), isNull);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool('biometric', true);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(find.text('Unlock Murugan CRM'), findsOneWidget);
      expect(find.text('QA Customer', skipOffstage: false), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'Lead-list call opens dialler once and call-note cancellation is safe',
    (tester) async {
      final api = FixtureApi(), dialler = Dialler();
      UrlLauncherPlatform.instance = dialler;
      await open(tester, api, LeadScreen(api: api, id: 1, callOnOpen: true));
      expect(dialler.dialled, 'tel:9876500001');
      for (final state in [
        AppLifecycleState.inactive,
        AppLifecycleState.hidden,
        AppLifecycleState.paused,
        AppLifecycleState.hidden,
        AppLifecycleState.inactive,
        AppLifecycleState.resumed,
      ]) {
        tester.binding.handleAppLifecycleStateChanged(state);
      }
      await tester.pumpAndSettle();
      expect(find.text('Record call note'), findsOneWidget);
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(api.writes.length, 1);
      expect(api.writes.single['path'], '/leads/1/calls');
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'Sound preview uses native playback and reports failures safely',
    (tester) async {
      debugDefaultTargetPlatformOverride = TargetPlatform.android;
      var plays = 0;
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
          .setMockMethodCallHandler(CrmAlerts.soundChannel, (c) async {
            expect(c.method, 'previewSound');
            plays++;
            return null;
          });
      final api = FixtureApi();
      await open(tester, api, SettingsScreen(api: api, onLogout: () async {}));
      await reveal(tester, find.text('Test alert sound'), 300);
      await tester.tap(find.text('Test alert sound'));
      await tester.pumpAndSettle();
      expect(plays, 1);
      expect(tester.takeException(), isNull);
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
          .setMockMethodCallHandler(
            CrmAlerts.soundChannel,
            (c) async => throw PlatformException(code: 'SOUND_UNAVAILABLE'),
          );
      await tester.tap(find.text('Test alert sound'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Unable to play alert sound'), findsOneWidget);
      expect(tester.takeException(), isNull);
      debugDefaultTargetPlatformOverride = null;
    },
  );
  testWidgets('Lead create and edit forms submit from a small phone', (
    tester,
  ) async {
    final api = FixtureApi();
    await open(tester, api, NewLeadForm(api: api));
    await tester.enterText(find.byType(TextFormField).at(0), 'App QA Buyer');
    await tester.enterText(find.byType(TextFormField).at(1), '9876500001');
    await reveal(tester, find.text('Save lead'), 300);
    await tester.tap(find.text('Save lead'));
    await tester.pumpAndSettle();
    expect(api.writes.last['path'], '/leads');
    expect(api.writes.last['body']['name'], 'App QA Buyer');
    expect(tester.takeException(), isNull);
    final context = tester.element(find.byType(Scaffold).first);
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => EditLeadScreen(
          api: api,
          lead: {'id': 1, 'name': 'App QA Buyer', 'sync_version': 1},
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byType(TextFormField).first,
      'Updated App QA Buyer',
    );
    await reveal(tester, find.text('Save changes'), 300);
    await tester.tap(find.text('Save changes'));
    await tester.pumpAndSettle();
    expect(api.writes.last['method'], 'PATCH');
    expect(api.writes.last['body']['name'], 'Updated App QA Buyer');
    expect(tester.takeException(), isNull);
  });
  testWidgets('Lead status save and cancel close dialogs safely', (
    tester,
  ) async {
    final api = FixtureApi();
    await open(tester, api, LeadScreen(api: api, id: 1));
    await tester.tap(find.text('Update status'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(DropdownButtonFormField<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Contacted').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save').last);
    await tester.pumpAndSettle();
    expect(api.writes.last['body']['status'], 'Contacted');
    expect(tester.takeException(), isNull);
    await tester.tap(find.text('Update status'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(api.writes.length, 1);
    expect(tester.takeException(), isNull);
  });
  for (final visits in [false, true]) {
    testWidgets(
      '${visits ? 'Visit' : 'Follow-up'} complete and confirmed cancel preserve form lifecycle',
      (tester) async {
        final api = FixtureApi();
        await open(
          tester,
          api,
          Scaffold(
            body: ScheduleScreen(api: api, initialVisits: visits),
          ),
        );
        await reveal(tester, find.text('Complete'), 250);
        await tester.tap(find.text('Complete').first);
        await tester.pumpAndSettle();
        await tester.enterText(
          find.byType(TextField).last,
          'QA customer interested',
        );
        await tester.tap(find.text('Complete').last);
        await tester.pumpAndSettle();
        expect(api.writes.last['method'], 'PATCH');
        expect(
          api.writes.last['body'][visits ? 'status' : 'action'],
          visits ? 'COMPLETED' : 'complete',
        );
        expect(tester.takeException(), isNull);
        await reveal(tester, find.text('Cancel task'), 200);
        await tester.tap(find.text('Cancel task'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Keep'));
        await tester.pumpAndSettle();
        expect(api.writes.length, 1);
        await tester.tap(find.text('Cancel task'));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Confirm'));
        await tester.pumpAndSettle();
        expect(
          api.writes.last['body'][visits ? 'status' : 'action'],
          visits ? 'CANCELLED' : 'cancel',
        );
        expect(tester.takeException(), isNull);
      },
    );
  }
}
