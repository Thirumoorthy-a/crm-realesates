import 'dart:async';
import 'dart:convert';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'core/language.dart';
import 'core/app_lock.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';
import 'core/api.dart';
import 'core/brand.dart';
import 'core/alerts.dart';
import 'core/firebase_config.dart';
import 'screens/login.dart';
import 'screens/dashboard.dart';
import 'screens/leads.dart';
import 'screens/schedule.dart';
import 'features/workspace/presentation/workspace.dart';
import 'screens/settings.dart';
import 'screens/forms.dart';
import 'widgets/common.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await Brand.restore();
  await AppLanguage.restore();
  await crmAlerts.initialize();
  try {
    await FirebaseConfig.initialize();
    if (FirebaseConfig.configured) {
      FirebaseMessaging.onBackgroundMessage(crmBackgroundPush);
    }
  } catch (_) {
    crmAlerts.pushError = 'Firebase initialization needs configuration.';
  }
  runApp(const ProviderScope(child: CrmApp()));
}

class CrmApp extends StatefulWidget {
  const CrmApp({super.key, this.api});
  final CrmApi? api;
  @override
  State<CrmApp> createState() => _CrmAppState();
}

class _CrmAppState extends State<CrmApp> {
  late final api = widget.api ?? CrmApi();
  final navigatorKey = GlobalKey<NavigatorState>();
  bool loading = true, signedIn = false;
  Object? error;
  final session = ValueNotifier<int>(0);
  late final router = GoRouter(
    navigatorKey: navigatorKey,
    routes: [
      GoRoute(
        path: '/',
        builder: (context, state) => ValueListenableBuilder<int>(
          valueListenable: session,
          builder: (context, value, _) => homePage(),
        ),
      ),
      GoRoute(
        path: '/lead/:id',
        redirect: (context, state) => signedIn ? null : '/',
        builder: (context, state) => LeadScreen(
          api: api,
          id: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
        ),
      ),
    ],
  );
  Widget homePage() {
    if (loading) {
      return const Scaffold(
        backgroundColor: Brand.logoBackground,
        body: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              BrandLogo(size: 140),
              SizedBox(height: 20),
              CircularProgressIndicator(),
            ],
          ),
        ),
      );
    }
    if (error != null) {
      return Scaffold(
        body: Column(
          children: [
            Expanded(child: ErrorView(error!, restore)),
            TextButton(
              onPressed: () async {
                await api.clear();
                error = null;
                signedIn = false;
                session.value++;
              },
              child: const CrmText('Return to sign in'),
            ),
          ],
        ),
      );
    }
    return signedIn
        ? CrmShell(api: api, onLogout: logout)
        : LoginScreen(
            api: api,
            onLogin: () {
              signedIn = true;
              session.value++;
            },
          );
  }

  @override
  void initState() {
    super.initState();
    AppLanguage.locale.addListener(refreshLanguage);
    restore();
  }

  void refreshLanguage() {
    if (mounted) setState(() {});
  }

  @override
  void dispose() {
    AppLanguage.locale.removeListener(refreshLanguage);
    router.dispose();
    session.dispose();
    super.dispose();
  }

  Future<void> restore() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final ok = await api.restore();
      if (mounted) setState(() => signedIn = ok);
    } on ApiException catch (e) {
      if (e.status != 401) error = e;
    } catch (e) {
      error = e;
    } finally {
      if (mounted) {
        setState(() => loading = false);
        session.value++;
      }
    }
  }

  Future<void> logout() async {
    try {
      await api.logout();
    } catch (_) {
      await api.clear();
    }
    await crmAlerts.clear();
    navigatorKey.currentState?.popUntil((route) => route.isFirst);
    if (mounted) {
      setState(() => signedIn = false);
      session.value++;
    }
  }

  @override
  Widget build(BuildContext context) => ValueListenableBuilder<ThemeMode>(
    valueListenable: Brand.mode,
    builder: (context, mode, _) => MaterialApp.router(
      title: 'Murugan CRM',
      debugShowCheckedModeBanner: false,
      theme: Brand.theme(Brightness.light),
      darkTheme: Brand.theme(Brightness.dark),
      themeMode: Brand.mode.value,
      routerConfig: router,
      builder: (context, child) =>
          AppLock(child: child ?? const SizedBox.shrink()),
      locale: AppLanguage.locale.value,
      supportedLocales: const [Locale('en'), Locale('ta')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
    ),
  );
}

class CrmShell extends StatefulWidget {
  const CrmShell({super.key, required this.api, required this.onLogout});
  final CrmApi api;
  final Future<void> Function() onLogout;
  @override
  State<CrmShell> createState() => _CrmShellState();
}

class _CrmShellState extends State<CrmShell> with WidgetsBindingObserver {
  int tab = 0, revision = 0;
  bool checking = false, showingReminder = false, permissionDialog = false;
  Timer? timer;
  Timer? dueTimer;
  StreamSubscription? messages, opened, tokenChanges;
  final List<Map<String, dynamic>> _pending = [];
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    crmAlerts.onResponse = handleResponse;
    WidgetsBinding.instance.addPostFrameCallback((_) => start());
    timer = Timer.periodic(const Duration(seconds: 30), (_) => sync());
  }

  Future<void> start() async {
    await checkPermissions();
    await sync();
    final launch = await crmAlerts.plugin.getNotificationAppLaunchDetails();
    if (launch?.didNotificationLaunchApp == true &&
        launch?.notificationResponse?.payload != null) {
      handleResponse(
        jsonDecode(launch!.notificationResponse!.payload!)
            as Map<String, dynamic>,
        launch.notificationResponse!.actionId ?? '',
      );
    }
    if (FirebaseConfig.configured) {
      messages = FirebaseMessaging.onMessage.listen((m) async {
        if (m.data['kind'] == 'schedule_changed') {
          await crmAlerts.scheduleSignal(m.data);
        } else {
          await crmAlerts.showPush(m);
        }
        await sync();
        if (mounted) setState(() => revision++);
      });
      opened = FirebaseMessaging.onMessageOpenedApp.listen(
        (m) => handleResponse(m.data, ''),
      );
      // ignore: deprecated_member_use
      tokenChanges = FirebaseMessaging.instance.onTokenRefresh.listen((_) {
        if (widget.api.token != null) crmAlerts.connectPush(widget.api);
      });
      final initial = await FirebaseMessaging.instance.getInitialMessage();
      if (initial != null) handleResponse(initial.data, '');
    }
  }

  @override
  void dispose() {
    timer?.cancel();
    dueTimer?.cancel();
    messages?.cancel();
    opened?.cancel();
    tokenChanges?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    crmAlerts.onResponse = null;
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      checkPermissions();
      sync();
    }
    if (state == AppLifecycleState.paused) {
      /* Device-scheduled reminders remain active. */
    }
  }

  Future<void> checkPermissions() async {
    if (!mounted || permissionDialog) return;
    if (!await crmAlerts.enabled() && mounted) {
      permissionDialog = true;
      await showDialog<void>(
        context: context,
        barrierDismissible: false,
        builder: (ctx) => PopScope(
          canPop: false,
          child: AlertDialog(
            title: const CrmText('Notifications are off'),
            content: const CrmText(
              'Enable notifications to hear new leads and scheduled reminders. You can also continue without alerts.',
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(ctx),
                child: const CrmText('Continue without alerts'),
              ),
              FilledButton(
                onPressed: () async {
                  Navigator.pop(ctx);
                  if (await Permission.notification.isPermanentlyDenied) {
                    await openAppSettings();
                  } else {
                    await crmAlerts.requestPermission();
                  }
                },
                child: const CrmText('Enable notifications'),
              ),
            ],
          ),
        ),
      );
      permissionDialog = false;
    }
    if (widget.api.token != null) {
      try {
        await crmAlerts.connectPush(widget.api);
      } catch (e) {
        if (e is ApiException && e.status == 401) await widget.onLogout();
      }
    }
  }

  Future<void> sync() async {
    if (checking || widget.api.token == null) return;
    checking = true;
    try {
      await widget.api.flush();
      await crmAlerts.sync(widget.api);
      final result = await widget.api.get('/reminders');
      for (final row in result['data'] as List) {
        final data = row as Map<String, dynamic>;
        final due = DateTime.parse(data['due_at']);
        if (!due.isAfter(DateTime.now()) &&
            !await crmAlerts.wasAcknowledged(data) &&
            !_pending.any((e) => e['key'] == data['key'])) {
          _pending.add(data);
        }
      }
      dueTimer?.cancel();
      final future = (result['data'] as List)
          .cast<Map<String, dynamic>>()
          .where((e) => DateTime.parse(e['due_at']).isAfter(DateTime.now()))
          .toList();
      if (future.isNotEmpty) {
        final next = future.first;
        dueTimer = Timer(
          DateTime.parse(next['due_at']).difference(DateTime.now()),
          () async {
            if (mounted && !await crmAlerts.wasAcknowledged(next)) {
              _pending.add(next);
              await showNextReminder();
            }
          },
        );
      }
      await showNextReminder();
    } catch (e) {
      if (e is ApiException && e.status == 401) await widget.onLogout();
    } finally {
      checking = false;
    }
  }

  Future<void> showNextReminder() async {
    if (!mounted || showingReminder || _pending.isEmpty) return;
    showingReminder = true;
    final data = _pending.removeAt(0);
    final action = await showDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) => PopScope(
        canPop: false,
        child: AlertDialog(
          icon: const Icon(Icons.alarm, color: Colors.deepPurple, size: 40),
          title: CrmText(data['title'] ?? 'Scheduled reminder'),
          content: CrmText(
            'Scheduled: ${friendlyDate(data['due_at'])}\n\nChoose OK or Cancel reminder to close this alert. Your task stays pending until you update it in Schedule.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, 'cancel'),
              child: const CrmText('Cancel reminder'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, 'ok'),
              child: const CrmText('OK'),
            ),
          ],
        ),
      ),
    );
    if (action != null) {
      try {
        await crmAlerts.acknowledge(widget.api, data, action);
      } catch (e) {
        if (mounted) showError(context, e);
      }
    }
    showingReminder = false;
    if (mounted && _pending.isNotEmpty) await showNextReminder();
  }

  void handleResponse(Map<String, dynamic> data, String action) async {
    if (!mounted) return;
    if (data['kind'] == 'followup' || data['kind'] == 'visit') {
      if (action == 'ok' || action == 'cancel') {
        try {
          await crmAlerts.acknowledge(widget.api, data, action);
        } catch (e) {
          if (mounted) showError(context, e);
        }
        return;
      }
      _pending.insert(0, data);
      await showNextReminder();
      return;
    }
    if (data['recipient_id'] != null &&
        data['recipient_id'].toString() !=
            widget.api.profile?['user']?['id'].toString()) {
      return;
    }
    final match = RegExp(
      r'/leads/(\d+)',
    ).firstMatch(data['url']?.toString() ?? '');
    if (match != null && mounted) {
      Navigator.push(
        context,
        MaterialPageRoute(
          builder: (_) =>
              LeadScreen(api: widget.api, id: int.parse(match.group(1)!)),
        ),
      );
    } else {
      setState(() => tab = 3);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      bottom: PreferredSize(
        preferredSize: const Size.fromHeight(30),
        child: ValueListenableBuilder<String>(
          valueListenable: widget.api.syncStatus,
          builder: (context, value, _) => Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: CrmText(
              value,
              style: Theme.of(context).textTheme.labelMedium,
            ),
          ),
        ),
      ),
      title: CrmText(['Home', 'Leads', 'Follow-ups', 'Reports', 'More'][tab]),
      actions: [
        IconButton(
          tooltip: 'Refresh',
          onPressed: () {
            setState(() => revision++);
            sync();
          },
          icon: const Icon(Icons.refresh),
        ),
        IconButton(
          tooltip: 'Settings',
          onPressed: () => Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => SettingsScreen(
                api: widget.api,
                onLogout: () async {
                  Navigator.pop(context);
                  await widget.onLogout();
                },
              ),
            ),
          ),
          icon: const Icon(Icons.settings_outlined),
        ),
      ],
    ),
    body: KeyedSubtree(
      key: ValueKey('$tab-$revision'),
      child: switch (tab) {
        0 => DashboardScreen(api: widget.api),
        1 => LeadsScreen(api: widget.api),
        2 => ScheduleScreen(api: widget.api),
        3 => ReportsScreen(api: widget.api),
        _ => MoreScreen(api: widget.api, logout: widget.onLogout),
      },
    ),
    floatingActionButton:
        tab == 1 && widget.api.profile?['can_create_lead'] == true
        ? FloatingActionButton.extended(
            onPressed: () async {
              await Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => NewLeadForm(api: widget.api)),
              );
              if (mounted) setState(() => revision++);
            },
            icon: const Icon(Icons.add),
            label: const CrmText('Add lead'),
          )
        : null,
    bottomNavigationBar: NavigationBar(
      selectedIndex: tab,
      onDestinationSelected: (i) => setState(() => tab = i),
      destinations: [
        NavigationDestination(
          icon: Icon(Icons.space_dashboard_outlined),
          selectedIcon: Icon(Icons.space_dashboard),
          label: AppLanguage.translate('Home'),
        ),
        NavigationDestination(
          icon: Icon(Icons.people_outline),
          selectedIcon: Icon(Icons.people),
          label: AppLanguage.translate('Leads'),
        ),
        NavigationDestination(
          icon: Icon(Icons.calendar_month_outlined),
          label: AppLanguage.translate('Follow-ups'),
        ),
        NavigationDestination(
          icon: Icon(Icons.bar_chart_outlined),
          label: AppLanguage.translate('Reports'),
        ),
        NavigationDestination(
          icon: Icon(Icons.grid_view_outlined),
          label: AppLanguage.translate('More'),
        ),
      ],
    ),
  );
}
