import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:murugan_crm/main.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/alerts.dart';
import 'package:murugan_crm/core/brand.dart';
import 'package:murugan_crm/core/language.dart';
import 'package:murugan_crm/screens/settings.dart';

class LocalFixtureApi extends CrmApi {
  @override
  Future<bool> restore() async => false;
}

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();
  testWidgets('Android native sound and settings navigation', (tester) async {
    await Brand.restore();
    await AppLanguage.change('en');
    await crmAlerts.initialize();
    final api = LocalFixtureApi();
    await tester.pumpWidget(CrmApp(api: api));
    await tester.pumpAndSettle();
    expect(find.text('CRM server address'), findsNothing);
    final context = tester.element(find.byType(Scaffold).first);
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => SettingsScreen(api: api, onLogout: () async {}),
      ),
    );
    await tester.pumpAndSettle();
    for (final mode in [ThemeMode.light, ThemeMode.dark, ThemeMode.system]) {
      await Brand.setMode(mode);
      await tester.pumpAndSettle();
      expect(find.text('Settings'), findsOneWidget);
      expect(tester.takeException(), isNull);
    }
    final original = WidgetsBinding.instance.platformDispatcher.locale;
    await AppLanguage.change('ta');
    await tester.pumpAndSettle();
    expect(WidgetsBinding.instance.platformDispatcher.locale, original);
    await AppLanguage.change('en');
    await tester.pumpAndSettle();
    await crmAlerts.previewSound();
    await tester.pump(const Duration(seconds: 2));
    expect(tester.takeException(), isNull);
    expect(find.text('CRM server'), findsNothing);
  });
}
