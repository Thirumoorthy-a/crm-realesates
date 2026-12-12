import 'dart:convert';
import 'dart:io';
import 'dart:ui';
import 'package:drift/native.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:murugan_crm/core/api.dart';
import 'package:murugan_crm/core/language.dart';
import 'package:murugan_crm/features/sync/data/offline_store.dart';
import 'package:murugan_crm/features/workspace/domain/lead_record.dart';

class TestApi extends CrmApi {
  TestApi(this.db, http.Client client) : super(client: client);
  final OfflineStore db;
  @override
  Future<OfflineStore?> store() async => db;
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late OfflineStore db;
  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    db = OfflineStore(NativeDatabase.memory());
  });
  tearDown(() async => db.close());
  test(
    'Expired authentication preserves encrypted pending notes for the same account',
    () async {
      bool authorized = false;
      final api =
          TestApi(
              db,
              MockClient(
                (r) async => http.Response(
                  jsonEncode(
                    authorized
                        ? {'saved': true}
                        : {'message': 'Please sign in again.'},
                  ),
                  authorized ? 200 : 401,
                ),
              ),
            )
            ..token = 'expired'
            ..profile = {
              'user': {'id': 1},
            };
      final originalOwner = api.owner;
      await db.cache(originalOwner, '/leads', {'data': []});
      await db.enqueue(originalOwner, {
        'method': 'POST',
        'path': '/leads/1/notes',
        'body': {'remarks': 'Keep my note', 'outcome': 'Interested'},
        'request_key': OfflineStore.key(),
      });
      await expectLater(api.get('/me'), throwsA(isA<ApiException>()));
      expect(api.token, isNull);
      expect(await db.queue(originalOwner), hasLength(1));
      expect(await db.cached(originalOwner, '/leads'), isNull);
      api.profile = {
        'user': {'id': 2},
      };
      expect(await db.queue(api.owner), isEmpty);
      authorized = true;
      api.profile = {
        'user': {'id': 1},
      };
      api.token = 'fresh';
      await api.flush();
      expect(await db.queue(originalOwner), isEmpty);
    },
  );
  test(
    'Cache is owner scoped, search terms stay out of SQLite and expires after six hours',
    () async {
      await db.cache('user1', '/leads?q=9876501234', {
        'data': [
          {'name': 'Buyer'},
        ],
      });
      expect(await db.cached('user2', '/leads?q=9876501234'), isNull);
      expect(
        (await db.cached('user1', '/leads?q=9876501234'))?['data'],
        isNotEmpty,
      );
      final row = await db.customSelect('SELECT kind FROM entries').getSingle();
      expect(row.read<String>('kind'), isNot(contains('9876501234')));
      await db.customStatement('UPDATE entries SET created=?', [
        DateTime.now().subtract(const Duration(hours: 7)).toIso8601String(),
      ]);
      expect(await db.cached('user1', '/leads?q=9876501234'), isNull);
    },
  );
  test(
    'Offline notes replay with the original idempotency key, conflict blocks and logout clears private data',
    () async {
      bool online = false, conflict = false;
      final keys = <String>[];
      final api = TestApi(
        db,
        MockClient((r) async {
          if (!online) throw const SocketException('offline');
          keys.add(r.headers['idempotency-key']!);
          return http.Response(
            conflict
                ? jsonEncode({'message': 'Record changed'})
                : '{"saved":true}',
            conflict ? 409 : 200,
          );
        }),
      );
      api.token = 'token';
      api.profile = {
        'user': {'id': 1},
      };
      final result = await api.request(
        'POST',
        '/leads/1/notes',
        body: {'remarks': 'Call completed', 'outcome': 'Interested'},
      );
      expect(result['queued'], true);
      final pending = await db.queue(api.owner);
      expect(pending.length, 1);
      online = true;
      conflict = true;
      await api.flush();
      expect((await db.queue(api.owner)).length, 1);
      expect(api.syncStatus.value, contains('conflict'));
      conflict = false;
      await api.flush();
      expect(await db.queue(api.owner), isEmpty);
      expect(keys.toSet().length, 1);
      await db.cache(api.owner, '/leads', {'data': []});
      await api.clear();
      expect(await db.cached('${api.baseUrl}|1', '/leads'), isNull);
    },
  );
  test(
    'Only versioned follow-up changes may enter the offline mutation queue',
    () async {
      final api = TestApi(
        db,
        MockClient((r) async => throw const SocketException('offline')),
      );
      api.token = 'token';
      api.profile = {
        'user': {'id': 1},
      };
      await expectLater(
        api.request('PATCH', '/followups/1', body: {'action': 'cancel'}),
        throwsA(isA<ApiException>()),
      );
      await expectLater(
        api.request('POST', '/leads', body: {'name': 'Buyer'}),
        throwsA(isA<ApiException>()),
      );
      expect(await db.queue(api.owner), isEmpty);
      expect(
        (await api.request(
          'PATCH',
          '/followups/1',
          body: {
            'action': 'cancel',
            'expected_updated_at': '2026-11-26T12:00:00Z',
            'expected_version': 1,
          },
        ))['queued'],
        true,
      );
    },
  );
  test('Typed lead decoding and Tamil labels retain canonical API values', () {
    final lead = LeadRecord.fromJson({
      'id': 1,
      'name': 'Buyer',
      'status': 'Won',
      'temperature': 'HOT',
    });
    expect(lead.toJson()['status'], 'Won');
    AppLanguage.locale.value = const Locale('ta');
    expect(AppLanguage.translate('Home'), 'முகப்பு');
    expect(AppLanguage.translate('Buyer'), 'Buyer');
    AppLanguage.locale.value = const Locale('en');
  });
}
