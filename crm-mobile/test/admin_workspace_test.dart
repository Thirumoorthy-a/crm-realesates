import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/features/workspace/presentation/admin.dart';
import 'package:murugan_crm/features/workspace/presentation/workspace.dart';

class AdminApi extends CrmApi {
  bool fail = false;
  String? method, path;
  Map<String, dynamic>? body;
  int writes = 0;
  final directory = <String, dynamic>{
    'employees': <Map<String, dynamic>>[],
    'teams': <Map<String, dynamic>>[],
    'branches': <Map<String, dynamic>>[],
    'roles': {'sales_executive': 'Sales Executive', 'admin': 'Admin'},
    'can_manage_staff': true,
    'can_manage_teams': true,
  };
  @override
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    if (method == 'GET') return directory;
    writes++;
    this.method = method;
    this.path = path;
    this.body = body;
    if (fail) {
      throw ApiException(
        'Employee has CRM history. Disable their account instead.',
        422,
      );
    }
    return {'saved': true};
  }
}

void main() {
  testWidgets('Admin More menu exposes Employees Teams and WhatsApp leads directly', (t) async {
    final api = AdminApi()..profile = {'user': {'id': 1, 'role': 'admin'}, 'can_assign': true};
    await t.pumpWidget(MaterialApp(home: Scaffold(body: MoreScreen(api: api, logout: () async {}))));
    await t.pumpAndSettle();
    expect(find.text('Employees'), findsOneWidget);
    expect(find.text('Teams'), findsOneWidget);
    expect(find.text('WhatsApp leads'), findsOneWidget);
    expect(t.takeException(), isNull);
  });
  Future<void> openEditor(WidgetTester t, Widget editor) async {
    await t.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: FilledButton(
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => editor),
              ),
              child: const Text('Open editor'),
            ),
          ),
        ),
      ),
    );
    await t.tap(find.text('Open editor'));
    await t.pumpAndSettle();
  }

  testWidgets('Administration requires an administrator role', (t) async {
    final api = AdminApi()
      ..profile = {
        'user': {'id': 1, 'role': 'sales_executive'},
      };
    await t.pumpWidget(
      MaterialApp(
        home: Scaffold(body: AdminScreen(api: api)),
      ),
    );
    await t.pumpAndSettle();
    expect(find.text('Administrator access required'), findsOneWidget);
    expect(find.text('Add employee'), findsNothing);
  });

  testWidgets(
    'Employee editor preserves text on failure and saves the selected team and status',
    (t) async {
      final api = AdminApi()..fail = true;
      final record = {
        'id': 2,
        'name': 'Employee fixture',
        'email': 'employee@example.test',
        'role': 'sales_executive',
        'assignment_capacity': 20,
        'is_active': true,
        'is_available': true,
        'team_id': 4,
      };
      api.directory['teams'] = [
        {'id': 4, 'name': 'Sales team', 'is_active': true},
      ];
      await t.pumpWidget(
        MaterialApp(
          home: AdminEditScreen(
            api: api,
            directory: api.directory,
            team: false,
            record: record,
          ),
        ),
      );
      await t.pumpAndSettle();
      final name = find.widgetWithText(TextFormField, 'Name');
      await t.enterText(name, 'Updated employee');
      t.testTextInput.hide();
      await t.pumpAndSettle();
      await t.dragUntilVisible(
        find.text('Save'),
        find.byType(ListView),
        const Offset(0, -300),
      );
      await t.pumpAndSettle();
      await t.tap(find.text('Save'));
      await t.pumpAndSettle();
      expect(api.path, '/admin/employees/2');
      expect(api.method, 'PATCH');
      expect(api.body!['name'], 'Updated employee');
      expect(api.body!['team_id'], 4);
      expect(api.body!['is_active'], true);
      expect(api.body!.containsKey('password'), false);
      expect(find.textContaining('Disable their account'), findsOneWidget);
      expect(t.takeException(), isNull);
    },
  );

  testWidgets(
    'Team creation submits once and employee delete cancellation never writes',
    (t) async {
      final api = AdminApi();
      await openEditor(
        t,
        AdminEditScreen(api: api, directory: api.directory, team: true),
      );
      await t.enterText(
        find.widgetWithText(TextFormField, 'Name'),
        'New sales team',
      );
      t.testTextInput.hide();
      await t.pumpAndSettle();
      await t.tap(find.text('Save'));
      await t.pumpAndSettle();
      expect(api.path, '/admin/teams');
      expect(api.method, 'POST');
      expect(api.body!['name'], 'New sales team');
      api.profile = {
        'user': {'id': 1, 'role': 'admin'},
      };
      api.directory['employees'] = [
        {
          'id': 2,
          'name': 'Employee fixture',
          'email': 'employee@example.test',
          'role': 'sales_executive',
          'assigned_leads_count': 0,
          'is_active': true,
        },
      ];
      await t.pumpWidget(
        MaterialApp(
          home: Scaffold(body: AdminScreen(api: api)),
        ),
      );
      await t.pumpAndSettle();
      await t.dragUntilVisible(
        find.byType(PopupMenuButton<String>),
        find.byType(ListView),
        const Offset(0, -250),
      );
      await t.tap(find.byType(PopupMenuButton<String>));
      await t.pumpAndSettle();
      await t.tap(find.text('Delete employee'));
      await t.pumpAndSettle();
      await t.tap(find.text('Cancel'));
      await t.pumpAndSettle();
      expect(api.writes, 1);
      expect(t.takeException(), isNull);
    },
  );
}
