import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/brand.dart';
import 'package:murugan_crm/screens/dashboard.dart';

void main() {
  testWidgets('Dashboard fits a small phone and shows bookings separately', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final api =
        CrmApi(
            client: MockClient(
              (request) async => http.Response(
                jsonEncode({
                  'today': '2026-11-26',
                  'today_leads': 3,
                  'today_followups': 2,
                  'today_visits': 1,
                  'today_sales': 4,
                  'today_sales_value': '100000',
                  'overdue': 0,
                  'total_leads': 25,
                }),
                200,
              ),
            ),
          )
          ..profile = {
            'user': {'name': 'Employee'},
          };
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(body: DashboardScreen(api: api)),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text("Today's sales"), findsOneWidget);
    expect(find.text('4'), findsOneWidget);
    expect(find.text("Today's follow-ups"), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(
      MaterialApp(
        theme: Brand.theme(Brightness.dark),
        home: Scaffold(body: DashboardScreen(api: api)),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text("Today's sales"), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  test(
    'API sends bearer token and gives a readable authentication error',
    () async {
      final api = CrmApi(
        client: MockClient((request) async {
          expect(request.headers['authorization'], 'Bearer private-test-token');
          return http.Response('{"message":"Please sign in again."}', 401);
        }),
      )..token = 'private-test-token';
      await expectLater(
        api.get('/me'),
        throwsA(
          isA<ApiException>()
              .having((e) => e.status, 'status', 401)
              .having((e) => e.message, 'message', 'Please sign in again.'),
        ),
      );
    },
  );
}
