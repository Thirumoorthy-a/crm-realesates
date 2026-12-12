import 'package:flutter/material.dart';
import 'package:permission_handler/permission_handler.dart';
import '../../../core/api.dart';
import '../../../core/brand.dart';
import '../../../core/alerts.dart';
import '../../../widgets/common.dart';
import '../../../core/language.dart';
import 'package:local_auth/local_auth.dart';
import 'package:shared_preferences/shared_preferences.dart';

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key, required this.api, required this.onLogout});
  final CrmApi api;
  final Future<void> Function() onLogout;
  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  bool enabled = false, exact = false;
  @override
  void initState() {
    super.initState();
    refresh();
  }

  Future<void> refresh() async {
    final e = await crmAlerts.enabled(), x = await crmAlerts.exactAllowed();
    if (mounted) {
      setState(() {
        enabled = e;
        exact = x;
      });
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const CrmText('Settings')),
    body: ListView(
      padding: const EdgeInsets.all(20),
      children: [
        DropdownButtonFormField<String>(
          isExpanded: true,
          initialValue: AppLanguage.locale.value.languageCode,
          decoration: InputDecoration(
            labelText: AppLanguage.translate('Language'),
          ),
          items: const [
            DropdownMenuItem(value: 'en', child: CrmText('English')),
            DropdownMenuItem(value: 'ta', child: CrmText('தமிழ்')),
          ],
          onChanged: (v) {
            if (v != null) {
              WidgetsBinding.instance.addPostFrameCallback(
                (_) => AppLanguage.change(v),
              );
            }
          },
        ),
        FutureBuilder<SharedPreferences>(
          future: SharedPreferences.getInstance(),
          builder: (context, s) {
            if (!s.hasData) return const SizedBox.shrink();
            return SwitchListTile(
              title: const CrmText('Biometric unlock'),
              subtitle: const CrmText(
                'Require device authentication when opening the app.',
              ),
              value: s.data!.getBool('biometric') ?? false,
              onChanged: (v) async {
                try {
                  if (v) {
                    final auth = LocalAuthentication();
                    if (!await auth.isDeviceSupported() ||
                        !await auth.authenticate(
                          localizedReason: 'Enable Murugan CRM app lock',
                        )) {
                      return;
                    }
                  }
                  await s.data!.setBool('biometric', v);
                  if (mounted) setState(() {});
                } catch (e) {
                  if (context.mounted) {
                    showError(context, 'Device authentication is unavailable.');
                  }
                }
              },
            );
          },
        ),
        ValueListenableBuilder<ThemeMode>(
          valueListenable: Brand.mode,
          builder: (context, value, _) => DropdownButtonFormField<ThemeMode>(
            isExpanded: true,
            initialValue: value,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Appearance'),
              prefixIcon: Icon(Icons.palette_outlined),
            ),
            items: const [
              DropdownMenuItem(
                value: ThemeMode.system,
                child: CrmText('Use phone theme'),
              ),
              DropdownMenuItem(value: ThemeMode.light, child: CrmText('Light')),
              DropdownMenuItem(value: ThemeMode.dark, child: CrmText('Dark')),
            ],
            onChanged: (mode) {
              if (mode != null) {
                WidgetsBinding.instance.addPostFrameCallback(
                  (_) => Brand.setMode(mode),
                );
              }
            },
          ),
        ),
        const SizedBox(height: 16),
        Card(
          child: ListTile(
            leading: const CircleAvatar(child: Icon(Icons.person)),
            title: CrmText(widget.api.profile?['user']?['name'] ?? ''),
            subtitle: CrmText(
              '${widget.api.profile?['user']?['email']}\n${widget.api.profile?['user']?['role']}',
            ),
          ),
        ),
        const SizedBox(height: 16),
        CrmText(
          'Notifications & reminders',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        SwitchListTile(
          title: const CrmText('Phone notifications'),
          subtitle: CrmText(
            enabled
                ? 'Enabled on this phone'
                : 'Disabled: reminders may not sound',
          ),
          value: enabled,
          onChanged: (v) async {
            if (v) {
              await crmAlerts.requestPermission();
            } else {
              await openAppSettings();
            }
            await refresh();
            try {
              await crmAlerts.connectPush(widget.api);
            } catch (e) {
              if (context.mounted) showError(context, e);
            }
          },
        ),
        ListTile(
          title: const CrmText('Precise reminder timing'),
          subtitle: CrmText(
            exact
                ? 'Exact scheduling available'
                : 'Allow alarms/reminders in Android settings for precise timing',
          ),
          trailing: const Icon(Icons.alarm),
          onTap: () async {
            await crmAlerts.requestPermission();
            await refresh();
          },
        ),
        ListTile(
          title: const CrmText('Test alert sound'),
          subtitle: const CrmText(
            'Use phone volume/settings to adjust loudness.',
          ),
          leading: const Icon(Icons.volume_up_outlined),
          onTap: () async {
            try {
              await crmAlerts.previewSound();
              if (context.mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(
                    content: CrmText(
                      'Playing alert sound. Check phone volume if silent.',
                    ),
                  ),
                );
              }
            } catch (_) {
              if (context.mounted) {
                showError(
                  context,
                  'Unable to play alert sound. Check notification permission and phone sound settings.',
                );
              }
            }
          },
        ),
        const Padding(
          padding: EdgeInsets.all(12),
          child: CrmText(
            'Reminders have OK and Cancel reminder actions. These acknowledge the alert only; complete or cancel the actual task in Schedule. iPhone silent mode, Focus, notification settings and operating-system limits can silence or delay alerts. Android users can also restrict alerts or precise alarm permissions.',
          ),
        ),
        const Divider(),
        const SizedBox(height: 16),
        OutlinedButton.icon(
          onPressed: () async {
            if (await confirm(
              context,
              'Sign out?',
              'This stops reminders for this account on this phone.',
            )) {
              await widget.onLogout();
            }
          },
          icon: const Icon(Icons.logout),
          label: const CrmText('Sign out'),
        ),
      ],
    ),
  );
}
