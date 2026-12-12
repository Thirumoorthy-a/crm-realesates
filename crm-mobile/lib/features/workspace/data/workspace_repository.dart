import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/api.dart';
import '../domain/lead_record.dart';

class WorkspaceRepository {
  const WorkspaceRepository(this.api);
  final CrmApi api;
  Future<LeadRecord> lead(int id) async =>
      LeadRecord.fromJson(await api.get('/leads/$id'));
  Future<List<Map<String, dynamic>>> pending() async =>
      await (await api.store())?.queue(api.owner) ?? [];
}

final workspaceProvider = Provider.family<WorkspaceRepository, CrmApi>(
  (ref, api) => WorkspaceRepository(api),
);
final pendingChangesProvider = FutureProvider.autoDispose
    .family<List<Map<String, dynamic>>, CrmApi>(
      (ref, api) => ref.watch(workspaceProvider(api)).pending(),
    );
