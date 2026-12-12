import 'language.dart';
import 'package:flutter/material.dart';
import 'package:local_auth/local_auth.dart';
import 'package:shared_preferences/shared_preferences.dart';

class AppLock extends StatefulWidget {
  const AppLock({super.key, required this.child});
  final Widget child;
  @override
  State<AppLock> createState() => _LockState();
}

class _LockState extends State<AppLock> with WidgetsBindingObserver {
  bool locked = true, busy = false, enabled = false;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    check();
  }

  Future<void> check() async {
    enabled =
        (await SharedPreferences.getInstance()).getBool('biometric') ?? false;
    if (!mounted) return;
    setState(() => locked = enabled);
    if (enabled) unlock();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused && enabled && !busy) {
      setState(() => locked = true);
    }
    if (state == AppLifecycleState.resumed && !busy) check();
  }

  Future<void> unlock() async {
    if (busy) return;
    busy = true;
    try {
      final ok = await LocalAuthentication().authenticate(
        localizedReason: 'Unlock Murugan CRM',
      );
      if (mounted && ok) setState(() => locked = false);
    } catch (_) {
    } finally {
      busy = false;
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  Widget build(BuildContext c) => Stack(
    fit: StackFit.expand,
    children: [
      Offstage(offstage: locked, child: widget.child),
      if (locked)
        Scaffold(
          body: Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.lock_outline, size: 52),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: unlock,
                  child: const CrmText('Unlock Murugan CRM'),
                ),
              ],
            ),
          ),
        ),
    ],
  );
}
