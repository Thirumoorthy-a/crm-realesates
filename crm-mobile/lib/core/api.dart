import 'dart:convert';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import '../features/sync/data/offline_store.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

/// PHP serializes an empty associative array as []. Optional JSON objects from
/// older server versions must not crash a screen while widgets are building.
Map<String, dynamic> jsonObject(dynamic value) =>
    value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

List<Map<String, dynamic>> jsonRecords(dynamic value) {
  if (value is! List || value.any((row) => row is! Map)) {
    throw ApiException(
      'The server returned an invalid record list. Please update the CRM server and retry.',
    );
  }
  return value.map(jsonObject).toList();
}

class ApiException implements Exception {
  final String message;
  final int status;
  ApiException(this.message, [this.status = 0]);
  @override
  String toString() => message;
}

class CrmApi {
  CrmApi({this._client});
  final http.Client? _client;
  final Dio _dio = Dio(
    BaseOptions(
      connectTimeout: const Duration(seconds: 20),
      receiveTimeout: const Duration(seconds: 20),
      validateStatus: (s) => s != null && s < 600,
    ),
  );
  final syncStatus = ValueNotifier<String>('Online');
  bool syncing = false;
  String get owner => '$baseUrl|${profile?['user']?['id'] ?? 'anonymous'}';
  Future<OfflineStore?> store() async {
    if (_client != null) return null;
    try {
      return await OfflineStore.open();
    } catch (_) {
      return null;
    }
  }

  Future<void> flush() async {
    if (syncing || token == null) return;
    syncing = true;
    try {
      final db = await store();
      if (db == null) return;
      final pending = await db.queue(owner);
      for (final op in pending) {
        try {
          await request(
            op['method'],
            op['path'],
            body: Map<String, dynamic>.from(op['body']),
            requestKey: op['request_key'],
            replay: true,
          );
          await db.remove(op);
        } on ApiException catch (e) {
          syncStatus.value = e.status == 0
              ? 'Offline · ${pending.length} pending'
              : e.status == 409
              ? 'Sync conflict · review in More'
              : 'Sync blocked · review in More';
          return;
        }
      }
      syncStatus.value = 'Online';
    } finally {
      syncing = false;
    }
  }

  final FlutterSecureStorage storage = const FlutterSecureStorage();
  String baseUrl = const String.fromEnvironment(
    'CRM_URL',
    defaultValue: 'https://crm.muruganlanddevelopers.com/public',
  );
  String? token;
  Map<String, dynamic>? profile;
  Future<bool> restore() async {
    baseUrl = await storage.read(key: 'base_url') ?? baseUrl;
    token = await storage.read(key: 'token');
    if (token == null) return false;
    try {
      profile = await get('/me');
      await storage.write(key: 'offline_profile', value: jsonEncode(profile));
      await storage.write(
        key: 'session_expires',
        value: DateTime.now().add(const Duration(hours: 6)).toIso8601String(),
      );
      await storage.write(
        key: 'user_id',
        value: profile!['user']['id'].toString(),
      );
      return true;
    } on ApiException catch (e) {
      if (e.status == 401) await clear(preservePending: true);
      if (e.status == 0) {
        final saved = await storage.read(key: 'offline_profile');
        final expires = DateTime.tryParse(
          await storage.read(key: 'session_expires') ?? '',
        );
        if (saved != null &&
            expires != null &&
            expires.isAfter(DateTime.now())) {
          profile = jsonDecode(saved);
          syncStatus.value = 'Offline · cached data';
          return true;
        }
      }
      rethrow;
    }
  }

  static String normalizeUrl(String value) {
    final uri = Uri.tryParse(value.trim());
    if (uri == null ||
        uri.scheme != 'https' ||
        uri.host.isEmpty ||
        uri.userInfo.isNotEmpty ||
        uri.hasQuery ||
        uri.hasFragment) {
      throw ApiException('Enter the CRM HTTPS address, without a login path.');
    }
    return value.trim().replaceAll(RegExp(r'/+$'), '');
  }

  Future<void> login(String server, String email, String password) async {
    baseUrl = normalizeUrl(server);
    final result = await request(
      'POST',
      '/login',
      body: {
        'email': email.trim(),
        'password': password,
        'device_name': 'Flutter CRM',
      },
    );
    token = result['token'] as String;
    await storage.write(key: 'base_url', value: baseUrl);
    await storage.write(key: 'token', value: token);
    profile = await get('/me');
    await storage.write(key: 'offline_profile', value: jsonEncode(profile));
    await storage.write(
      key: 'session_expires',
      value: DateTime.now().add(const Duration(hours: 6)).toIso8601String(),
    );
    await storage.write(
      key: 'user_id',
      value: profile!['user']['id'].toString(),
    );
  }

  Future<Map<String, dynamic>> get(String path) => request('GET', path);
  Future<Map<String, dynamic>> request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? requestKey,
    bool replay = false,
  }) async {
    final uri = Uri.parse('$baseUrl/api/mobile/v1$path');
    final key = requestKey ?? (method == 'GET' ? null : OfflineStore.key());
    final headers = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
      'Idempotency-Key': ?key,
    };
    try {
      late http.Response response;
      if (_client != null) {
        final req = http.Request(method, uri)..headers.addAll(headers);
        if (body != null) req.body = jsonEncode(body);
        response = await http.Response.fromStream(
          await _client.send(req).timeout(const Duration(seconds: 20)),
        );
      } else {
        final result = await _dio.requestUri<String>(
          uri,
          data: body,
          options: Options(
            method: method,
            headers: headers,
            responseType: ResponseType.plain,
          ),
        );
        response = http.Response(result.data ?? '', result.statusCode ?? 500);
      }
      Map<String, dynamic> data;
      try {
        data = jsonDecode(response.body) as Map<String, dynamic>;
      } catch (_) {
        throw ApiException(
          'Server did not return CRM data. Check the server address and API installation.',
          response.statusCode,
        );
      }
      if (response.statusCode >= 400) {
        if (response.statusCode == 401 && !path.contains('login')) {
          await clear(preservePending: true);
        }
        final errors = jsonObject(data['errors']);
        throw ApiException(
          (errors.isNotEmpty
                  ? errors.values
                        .map((v) => v is List ? v.join(' ') : v.toString())
                        .join('\n')
                  : null) ??
              data['message']?.toString() ??
              'Request failed.',
          response.statusCode,
        );
      }
      if (method == 'GET' && token != null && path != '/reminders') {
        final db = await store();
        try {
          await db?.cache(owner, path, data);
        } catch (_) {}
      }
      if (!syncing) syncStatus.value = 'Online';
      return data;
    } on ApiException {
      rethrow;
    } catch (_) {
      if (!replay && token != null) {
        final db = await store();
        if (method == 'GET') {
          final cached = await db?.cached(owner, path);
          if (cached != null) {
            syncStatus.value = 'Offline · cached data';
            return cached;
          }
        }
        final safeNote =
            method == 'POST' && RegExp(r'^/leads/\d+/notes$').hasMatch(path);
        final safeCall =
            (method == 'POST' &&
                RegExp(r'^/leads/\d+/calls$').hasMatch(path)) ||
            (method == 'PATCH' &&
                RegExp(
                  r'^/leads/\d+/calls/[a-zA-Z0-9_-]{16,100}$',
                ).hasMatch(path));
        final safeTask =
            method == 'PATCH' &&
            RegExp(r'^/followups/\d+$').hasMatch(path) &&
            body?['expected_updated_at'] != null &&
            body?['expected_version'] != null;
        if (db != null && (safeNote || safeTask || safeCall)) {
          await db.enqueue(owner, {
            'method': method,
            'path': path,
            'body': body,
            'request_key': key,
          });
          syncStatus.value = 'Offline · changes queued';
          return {'queued': true};
        }
      }
      throw ApiException(
        'Cannot reach the CRM. Check your internet connection and try again.',
      );
    }
  }

  Future<void> clear({bool preservePending = false}) async {
    final db = await store();
    await db?.clear(owner, keepPending: preservePending);
    token = null;
    profile = null;
    try {
      await storage.delete(key: 'token');
      await storage.delete(key: 'user_id');
      await storage.delete(key: 'offline_profile');
      await storage.delete(key: 'session_expires');
    } catch (_) {}
  }

  Future<void> logout() async {
    try {
      await request('POST', '/logout');
    } finally {
      await clear();
    }
  }
}

String friendlyDate(dynamic value) {
  final dt = DateTime.tryParse(value?.toString() ?? '')?.toLocal();
  if (dt == null) return 'Not recorded';
  String two(int n) => n.toString().padLeft(2, '0');
  return '${two(dt.day)}/${two(dt.month)}/${dt.year} ${two(dt.hour)}:${two(dt.minute)}';
}
