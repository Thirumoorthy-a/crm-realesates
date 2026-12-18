import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/features/workspace/presentation/lead_edit.dart';
import 'package:murugan_crm/features/leads/presentation/leads.dart';
import 'package:murugan_crm/features/leads/presentation/quick_assignment.dart';

class AssignmentApi extends CrmApi {
  AssignmentApi() {
    profile = {
      'user': {'id': 1, 'role': 'admin'},
      'can_assign': true,
    };
  }
  bool assigned = false, fail = false;
  final keys = <String?>[];
  String? lastPath;
  Map<String, dynamic> get waitingLead => {
    'id': 1,
    'name': 'Green City buyer',
    'phone': '9876500001',
    'source': 'WhatsApp',
    'status': 'New',
    'can_quick_assign': !assigned,
    'assignment_mode': assigned ? 'manual' : 'unassigned',
    'assignee': assigned ? 'QA Executive' : null,
    'origin': {
      'ad_id': '120255654933740547',
      'ad_headline': 'Green City plots',
      'campaign': 'Green City',
      'page_name': 'Murugan Page',
    },
  };
  @override
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    if (method == 'GET') {
      if (path == '/admin/assignment-summary') {
        return {
          'ad_leads_today': 2,
          'ad_assigned_today': assigned ? 2 : 1,
          'automatic_today': 1,
          'manual_today': assigned ? 1 : 0,
          'unassigned': assigned ? 0 : 1,
        };
      }
      if (path == '/assignees') {
        return {
          'data': [
            {'id': 7, 'name': 'QA Executive'},
          ],
        };
      }
      if (path.startsWith('/leads?')) {
        return {
          'data': [
            waitingLead,
            {
              'id': 2,
              'name': 'Auto buyer',
              'source': 'Facebook Ads',
              'status': 'New',
              'phone': '9876500002',
              'can_quick_assign': false,
              'assignment_mode': 'automatic',
              'assignee': 'Other executive',
            },
          ],
          'next_page_url': null,
        };
      }
    }
    keys.add(requestKey);
    lastPath = path;
    if (fail) throw ApiException('Employee capacity reached.', 422);
    assigned = true;
    return {'saved': true};
  }
}

void main() {
  testWidgets('Assignment dialog omits reason and offers sales managers', (
    t,
  ) async {
    final api = ManagerAssignmentApi();
    await t.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: TextButton(
              onPressed: () => assignLead(context, api, 1),
              child: const Text('Open assignment'),
            ),
          ),
        ),
      ),
    );
    await t.tap(find.text('Open assignment'));
    await t.pumpAndSettle();
    expect(find.text('Reason'), findsNothing);
    await t.tap(find.byType(DropdownButtonFormField<int>));
    await t.pumpAndSettle();
    await t.tap(find.text('QA Manager ? Sales Manager').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Assign').last);
    await t.pumpAndSettle();
    expect(api.body?['assigned_user_id'], 8);
    expect(api.body?.containsKey('reason'), false);
    expect(t.takeException(), isNull);
  });
  testWidgets(
    'Unassigned legacy server rows retain the admin assignment control',
    (t) async {
      final api = LegacyAssignmentApi();
      await t.pumpWidget(
        MaterialApp(
          home: Scaffold(body: LeadsScreen(api: api)),
        ),
      );
      await t.pumpAndSettle();
      await t.dragUntilVisible(
        find.text('Choose employee'),
        find.byType(ListView),
        const Offset(0, -200),
      );
      await t.pumpAndSettle();
      expect(find.text('Choose employee'), findsOneWidget);
      expect(t.takeException(), isNull);
    },
  );
  testWidgets(
    'Admin can see ad details and assign from the lead list without opening a lead',
    (t) async {
      t.view.physicalSize = const Size(390, 844);
      t.view.devicePixelRatio = 1;
      addTearDown(t.view.resetPhysicalSize);
      addTearDown(t.view.resetDevicePixelRatio);
      final api = AssignmentApi();
      await t.pumpWidget(
        MaterialApp(
          home: Scaffold(body: LeadsScreen(api: api)),
        ),
      );
      await t.pumpAndSettle();
      expect(find.text('Ad assigned today'), findsOneWidget);
      await t.dragUntilVisible(
        find.text('Choose employee'),
        find.byType(ListView),
        const Offset(0, -220),
      );
      await t.pumpAndSettle();
      expect(find.byType(QuickLeadAssignment), findsOneWidget);
      await t.tap(find.text('Choose employee'));
      await t.pumpAndSettle();
      final picker = find.byType(DropdownButtonFormField<int>);
      await t.ensureVisible(picker);
      await t.pumpAndSettle();
      await t.tap(picker);
      await t.pumpAndSettle();
      await t.tap(find.text('QA Executive').last);
      await t.pumpAndSettle();
      await t.ensureVisible(find.text('Assign'));
      await t.pumpAndSettle();
      await t.tap(find.text('Assign'));
      await t.pumpAndSettle();
      await t.tap(find.text('Assign').last);
      await t.pumpAndSettle();
      expect(api.lastPath, '/leads/1/quick-assign');
      expect(api.keys.length, 1);
      expect(find.byType(QuickLeadAssignment), findsNothing);
      expect(t.takeException(), isNull);
    },
  );

  testWidgets(
    'Failed quick assignment retains employee selection and reuses its request key',
    (t) async {
      final api = AssignmentApi()..fail = true;
      int saved = 0;
      await t.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: QuickLeadAssignment(
              api: api,
              lead: api.waitingLead,
              onAssigned: () => saved++,
            ),
          ),
        ),
      );
      await t.tap(find.text('Choose employee'));
      await t.pumpAndSettle();
      await t.tap(find.byType(DropdownButtonFormField<int>));
      await t.pumpAndSettle();
      await t.tap(find.text('QA Executive').last);
      await t.pumpAndSettle();
      Future<void> assign() async {
        await t.tap(find.text('Assign'));
        await t.pumpAndSettle();
        await t.tap(find.text('Assign').last);
        await t.pumpAndSettle();
      }

      await assign();
      expect(find.text('Employee capacity reached.'), findsOneWidget);
      expect(saved, 0);
      api.fail = false;
      await assign();
      expect(saved, 1);
      expect(api.keys[0], api.keys[1]);
      expect(t.takeException(), isNull);
    },
  );
}

class LegacyAssignmentApi extends AssignmentApi {
  @override
  Map<String, dynamic> get waitingLead =>
      super.waitingLead..remove('can_quick_assign');
}

class ManagerAssignmentApi extends AssignmentApi {
  Map<String, dynamic>? body;
  @override
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    if (method == 'GET' && path == '/assignees') {
      return {
        'data': [
          {
            'id': 8,
            'name': 'QA Manager',
            'label': 'QA Manager ? Sales Manager',
            'eligible': true,
          },
        ],
      };
    }
    this.body = body;
    return {'saved': true};
  }
}
