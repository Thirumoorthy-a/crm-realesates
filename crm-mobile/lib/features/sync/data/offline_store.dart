import 'dart:convert';
import 'dart:io';
import 'dart:math';
import 'package:crypto/crypto.dart';
import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:path_provider/path_provider.dart';

// Customer payloads stay in OS-protected secure storage. SQLite contains only
// cache/queue references, timestamps and a monotonically increasing sequence.
class OfflineStore extends GeneratedDatabase {
  OfflineStore(super.executor);
  static OfflineStore? _instance;
  static Future<OfflineStore> open() async => _instance ??= OfflineStore(
    NativeDatabase.createInBackground(
      File('${(await getApplicationSupportDirectory()).path}/crm-sync.sqlite'),
    ),
  );
  static String key() => List.generate(
    24,
    (_) => Random.secure().nextInt(256).toRadixString(16).padLeft(2, '0'),
  ).join();
  static const secure = FlutterSecureStorage();
  @override
  int get schemaVersion => 1;
  @override
  Iterable<TableInfo<Table, Object?>> get allTables => const [];
  @override
  MigrationStrategy get migration => MigrationStrategy(
    onCreate: (m) async {
      await customStatement(
        'CREATE TABLE entries (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, kind TEXT NOT NULL, reference TEXT NOT NULL, created TEXT NOT NULL)',
      );
    },
  );
  Future<void> cache(
    String owner,
    String path,
    Map<String, dynamic> data,
  ) async {
    path = sha256.convert(utf8.encode(path)).toString();
    final rows = await customSelect(
      'SELECT reference FROM entries WHERE owner=? AND kind=?',
      variables: [Variable(owner), Variable('cache:$path')],
    ).get();
    for (final row in rows) {
      await secure.delete(key: row.read<String>('reference'));
    }
    await customStatement('DELETE FROM entries WHERE owner=? AND kind=?', [
      owner,
      'cache:$path',
    ]);
    final ref = 'crm_${key()}';
    await secure.write(key: ref, value: jsonEncode(data));
    await customStatement(
      'INSERT INTO entries(owner,kind,reference,created) VALUES(?,?,?,?)',
      [owner, 'cache:$path', ref, DateTime.now().toUtc().toIso8601String()],
    );
  }

  Future<Map<String, dynamic>?> cached(String owner, String path) async {
    path = sha256.convert(utf8.encode(path)).toString();
    final rows = await customSelect(
      'SELECT reference,created FROM entries WHERE owner=? AND kind=? ORDER BY id DESC LIMIT 1',
      variables: [Variable(owner), Variable('cache:$path')],
    ).get();
    if (rows.isEmpty) return null;
    if (DateTime.now().difference(
          DateTime.parse(rows.first.read<String>('created')),
        ) >
        const Duration(hours: 6)) {
      return null;
    }
    final value = await secure.read(key: rows.first.read<String>('reference'));
    return value == null ? null : jsonDecode(value) as Map<String, dynamic>;
  }

  Future<void> enqueue(String owner, Map<String, dynamic> operation) async {
    final ref = 'crm_${key()}';
    await secure.write(key: ref, value: jsonEncode(operation));
    await customStatement(
      'INSERT INTO entries(owner,kind,reference,created) VALUES(?,?,?,?)',
      [owner, 'queue', ref, DateTime.now().toUtc().toIso8601String()],
    );
  }

  Future<List<Map<String, dynamic>>> queue(String owner) async {
    final rows = await customSelect(
      'SELECT id,reference FROM entries WHERE owner=? AND kind=? ORDER BY id',
      variables: [Variable(owner), Variable('queue')],
    ).get();
    final result = <Map<String, dynamic>>[];
    for (final row in rows) {
      final value = await secure.read(key: row.read<String>('reference'));
      if (value != null) {
        result.add({
          ...jsonDecode(value) as Map<String, dynamic>,
          'local_id': row.read<int>('id'),
          'reference': row.read<String>('reference'),
        });
      }
    }
    return result;
  }

  Future<void> remove(Map<String, dynamic> op) async {
    await secure.delete(key: op['reference']);
    await customStatement('DELETE FROM entries WHERE id=?', [op['local_id']]);
  }

  Future<void> clear(String owner, {bool keepPending = false}) async {
    final filter = keepPending ? " AND kind <> 'queue'" : '';
    final rows = await customSelect(
      'SELECT reference FROM entries WHERE owner=?$filter',
      variables: [Variable(owner)],
    ).get();
    for (final row in rows) {
      await secure.delete(key: row.read<String>('reference'));
    }
    await customStatement('DELETE FROM entries WHERE owner=?$filter', [owner]);
  }
}
