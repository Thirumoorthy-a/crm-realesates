import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:path_provider/path_provider.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:murugan_crm/main.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/alerts.dart';
import 'package:murugan_crm/core/brand.dart';
import 'package:murugan_crm/core/language.dart';

class EmulatorApi extends CrmApi {
  EmulatorApi() {baseUrl='http://127.0.0.1:8012';}
  @override
  Future<bool> restore() async => false;
}

void main() {
  final binding=IntegrationTestWidgetsFlutterBinding.ensureInitialized();
  testWidgets('Regular admin creates employee and assigns a WhatsApp lead on Android', (t) async {
    await Brand.restore();await AppLanguage.change('en');await crmAlerts.initialize();
    final api=EmulatorApi();
    Future<void> waitFor(Finder finder) async {
      for(var n=0;n<100;n++) {await t.pump(const Duration(milliseconds:300));if(finder.evaluate().isNotEmpty)return;}
      throw TestFailure('Expected screen control not found: $finder');
    }
    Future<void> settle() async => t.pumpAndSettle(const Duration(milliseconds:200));
    Future<void> screenshot(String name) async {
      final bytes=await binding.takeScreenshot(name);
      final directory=await getApplicationDocumentsDirectory();
      await File('${directory.path}/$name.png').writeAsBytes(bytes);
    }
    await t.pumpWidget(ProviderScope(child:CrmApp(api:api)));
    await waitFor(find.widgetWithText(TextFormField,'Email'));
    await t.enterText(find.widgetWithText(TextFormField,'Email'),'qa-mobile-admin@example.test');
    await t.enterText(find.widgetWithText(TextFormField,'Password'),'Local-QA-2026!');
    t.testTextInput.hide();await settle();
    await t.tap(find.text('Sign in'));await waitFor(find.text('More'));
    await t.pump(const Duration(seconds:2));
    if(find.text('Continue without alerts').evaluate().isNotEmpty){await t.tap(find.text('Continue without alerts'));await settle();}
    await t.tap(find.text('More'));await waitFor(find.text('Employees'));
    await binding.convertFlutterSurfaceToImage();await settle();await screenshot('admin-more');
    await t.tap(find.text('Employees'));await waitFor(find.text('Add employee'));
    await t.tap(find.text('Add employee'));await settle();
    final email='emulator-${DateTime.now().millisecondsSinceEpoch}@example.test';
    await t.enterText(find.widgetWithText(TextFormField,'Name'),'Emulator New Employee');
    await t.enterText(find.widgetWithText(TextFormField,'Email'),email);
    t.testTextInput.hide();await settle();
    final team=find.widgetWithText(DropdownButtonFormField<int>,'Team');
    await t.ensureVisible(team);await settle();await t.tap(team);await settle();await t.tap(find.text('Browser QA team').last);await settle();
    for(final label in ['Password','Confirm password']) {
      final field=find.widgetWithText(TextFormField,label);await t.ensureVisible(field);await settle();await t.enterText(field,'Emulator-fixture-2026!');t.testTextInput.hide();await settle();
    }
    await t.ensureVisible(find.text('Save'));await settle();await t.tap(find.text('Save'));
    await waitFor(find.text('Add employee'));
    await t.enterText(find.widgetWithText(TextField,'Search'),email);t.testTextInput.hide();await settle();
    expect(find.text('Emulator New Employee'),findsOneWidget);await screenshot('admin-employee-created');
    final directory=await api.get('/admin/directory');
    final employee=jsonRecords(directory['employees']).firstWhere((e)=>e['email']==email);
    Navigator.of(t.element(find.text('Administration'))).pop();await settle();
    await t.tap(find.text('WhatsApp leads'));await waitFor(find.text('Choose employee'));
    await t.dragUntilVisible(find.text('Choose employee'),find.byType(ListView),const Offset(0,-200));await settle();await screenshot('admin-whatsapp-unassigned');
    await t.tap(find.text('Choose employee'));await waitFor(find.byType(DropdownButtonFormField<int>));
    final picker=find.byType(DropdownButtonFormField<int>);
    await t.ensureVisible(picker);await settle();await t.tap(picker);await settle();
    await t.tap(find.text('Emulator New Employee').last);await settle();
    await t.ensureVisible(find.text('Assign'));await settle();await t.tap(find.text('Assign'));await settle();await t.tap(find.text('Assign').last);
    await waitFor(find.text('Manually assigned'));await settle();
    final records=await api.get('/leads?source=WhatsApp&q=Emulator%20WhatsApp%20Buyer');
    expect(jsonRecords(records['data']).first['assignee'],'Emulator New Employee');
    expect(employee['team_id'],isNotNull);expect(find.text('Choose employee'),findsNothing);
    await screenshot('admin-whatsapp-assigned');expect(t.takeException(),isNull);
    await t.pumpWidget(const SizedBox());await t.pump();
  });
}
