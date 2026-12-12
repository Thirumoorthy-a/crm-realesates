import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/screens/login.dart';

void main() {
  testWidgets('Employee login validates inputs and can reveal password', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(
        home: LoginScreen(api: CrmApi(), onLogin: () {}),
      ),
    );
    await tester.tap(find.text('Sign in'));
    await tester.pump();
    expect(find.text('Enter your email'), findsOneWidget);
    expect(find.text('Enter your password'), findsOneWidget);
    final icon = find.byIcon(Icons.visibility_outlined);
    expect(icon, findsOneWidget);
    await tester.tap(icon);
    await tester.pump();
    expect(find.byIcon(Icons.visibility_off_outlined), findsOneWidget);
  });
  test('Production server URLs require HTTPS and preserve public path', () {
    expect(
      CrmApi.normalizeUrl('https://crm.example.com/public/'),
      'https://crm.example.com/public',
    );
    expect(
      () => CrmApi.normalizeUrl('http://crm.example.com'),
      throwsA(isA<ApiException>()),
    );
    expect(
      () => CrmApi.normalizeUrl('https://user:pass@crm.example.com'),
      throwsA(isA<ApiException>()),
    );
  });
}
