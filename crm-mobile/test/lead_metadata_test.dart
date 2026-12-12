import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/brand.dart';
import 'package:murugan_crm/screens/leads.dart';

void main() {
  for (final metadata in [
    [],
    <String, dynamic>{},
    null,
    {'meta_page_name': 'QA Facebook Page', 'meta_form_name': 'QA Instant Form'},
  ]) {
    testWidgets('Lead list accepts legacy metadata ${metadata.runtimeType}', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final api = CrmApi(
        client: MockClient(
          (r) async => http.Response(
            jsonEncode({
              'data': [
                {
                  'id': 1,
                  'name': 'QA Buyer',
                  'phone': '9876500001',
                  'status': 'New',
                  'source': 'Walk-in',
                  'created_at': '2026-11-27T09:00:00+05:30',
                  'enquiries_count': 1,
                  'meta': metadata,
                },
              ],
              'next_page_url': null,
            }),
            200,
          ),
        ),
      );
      await tester.pumpWidget(
        MaterialApp(
          theme: Brand.theme(Brightness.dark),
          home: Scaffold(body: LeadsScreen(api: api)),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('QA Buyer'), findsOneWidget);
      expect(tester.takeException(), isNull);
      if (metadata is Map && metadata.isNotEmpty) {
        expect(find.textContaining('QA Facebook Page'), findsOneWidget);
      }
    });
  }
  testWidgets(
    'Lead detail accepts old empty enquiry objects and nested details',
    (tester) async {
      final api = CrmApi(
        client: MockClient(
          (r) async => http.Response(
            jsonEncode({
              'id': 1,
              'name': 'QA Buyer',
              'phone': '9876500001',
              'status': 'New',
              'source': 'Walk-in',
              'can_update': true,
              'can_assign': false,
              'enquiries_count': 2,
              'enquiries': {
                'data': [
                  {
                    'id': 1,
                    'source': 'Walk-in',
                    'created_at': '2026-11-27T09:00:00+05:30',
                    'metadata': [],
                  },
                  {
                    'id': 2,
                    'source': 'Facebook Ads',
                    'created_at': '2026-11-27T10:00:00+05:30',
                    'metadata': {'enquiry_details': []},
                  },
                ],
                'last_page': 1,
                'current_page': 1,
              },
            }),
            200,
          ),
        ),
      );
      await tester.pumpWidget(MaterialApp(home: LeadScreen(api: api, id: 1)));
      await tester.pumpAndSettle();
      await tester.drag(find.byType(Scrollable).first, const Offset(0, -900));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    },
  );
}
