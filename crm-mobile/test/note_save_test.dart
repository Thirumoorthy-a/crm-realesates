import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/features/leads/presentation/call_note.dart';
import 'package:murugan_crm/widgets/common.dart';

class NoteApi extends CrmApi {
  bool fail = true, queued = false;
  final keys = <String?>[];
  String? lastMethod, lastPath;
  Map<String, dynamic>? lastBody;
  @override
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    keys.add(requestKey);
    lastMethod = method;
    lastPath = path;
    lastBody = body;
    if (fail) {
      throw ApiException(
        'Unable to save this note. Your text is kept. Please try again.',
        500,
      );
    }
    return queued ? {'queued': true} : {'saved': true, 'activity_id': 42};
  }
}

void main() {
  Future<void> open(
    WidgetTester tester,
    NoteApi api,
    void Function(String?) onDone, {
    String? callId,
  }) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Builder(
            builder: (context) => FilledButton(
              onPressed: () async {
                onDone(
                  await showFormDialog<String>(
                    context: context,
                    builder: (_) =>
                        CallNoteDialog(api: api, leadId: 1, callId: callId),
                  ),
                );
              },
              child: const Text('Open note'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Open note'));
    await tester.pumpAndSettle();
  }

  testWidgets(
    'Rejected note keeps text and retries using the same receipt key',
    (tester) async {
      final api = NoteApi();
      String? result;
      await open(tester, api, (v) => result = v);
      await tester.enterText(
        find.byType(TextFormField),
        'Customer asked for tomorrow',
      );
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(find.text('Customer asked for tomorrow'), findsOneWidget);
      expect(find.textContaining('Your text is kept'), findsOneWidget);
      expect(result, isNull);
      api.fail = false;
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(result, 'saved');
      expect(api.keys.length, 2);
      expect(api.keys[0], api.keys[1]);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('Offline note returns queued rather than claiming server save', (
    tester,
  ) async {
    final api = NoteApi()
      ..fail = false
      ..queued = true;
    String? result;
    await open(tester, api, (v) => result = v);
    await tester.enterText(find.byType(TextFormField), 'Pending upload');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(result, 'queued');
    expect(tester.takeException(), isNull);
  });
  testWidgets('Empty note stays open and sends no request', (tester) async {
    final api = NoteApi();
    await open(tester, api, (_) {});
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Enter a call note'), findsOneWidget);
    expect(api.keys, isEmpty);
  });

  testWidgets(
    'Tracked call requires confirmed duration and uses the call receipt',
    (tester) async {
      final api = NoteApi()..fail = false;
      await open(tester, api, (_) {}, callId: 'fixture-call-123456789');
      await tester.tap(find.byType(DropdownButtonFormField<String>).first);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Connected').last);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byType(TextFormField).last,
        'Discussed pricing',
      );
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(api.keys, isEmpty);
      await tester.enterText(find.byType(TextFormField).first, '120');
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(api.lastMethod, 'PATCH');
      expect(api.lastPath, '/leads/1/calls/fixture-call-123456789');
      expect(api.lastBody?['duration_seconds'], 120);
      expect(api.lastBody?['result'], 'CONNECTED');
      expect(tester.takeException(), isNull);
    },
  );
}
