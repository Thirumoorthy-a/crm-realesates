import '../../../core/language.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/api.dart';
import '../../../widgets/common.dart';
import '../../workspace/data/workspace_repository.dart';
import '../../../screens/leads.dart';

class SyncScreen extends ConsumerWidget {
  const SyncScreen({super.key, required this.api});
  final CrmApi api;
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final pending = ref.watch(pendingChangesProvider(api));
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        ValueListenableBuilder(
          valueListenable: api.syncStatus,
          builder: (c, value, _) => CrmText(value.toString()),
        ),
        const CrmText(
          'Queued notes and follow-up changes are sent in order. A conflict stops synchronization. Open the current lead, review the latest data, then discard the outdated local change and enter the correct update. Nothing is overwritten automatically.',
        ),
        FilledButton.icon(
          onPressed: () async {
            await api.flush();
            ref.invalidate(pendingChangesProvider(api));
          },
          icon: const Icon(Icons.sync),
          label: const CrmText('Sync now'),
        ),
        ...pending.when(
          data: (items) => [
            for (final op in items)
              Card(
                child: ListTile(
                  title: CrmText('${op['method']} ${op['path']}'),
                  subtitle: CrmText(
                    (op['body']?['remarks'] ??
                            op['body']?['action'] ??
                            'Pending change')
                        .toString(),
                  ),
                  onTap: () {
                    final match = RegExp(
                      r'/leads/(\d+)',
                    ).firstMatch(op['path']);
                    if (match != null) {
                      Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => LeadScreen(
                            api: api,
                            id: int.parse(match.group(1)!),
                          ),
                        ),
                      );
                    }
                  },
                  trailing: IconButton(
                    tooltip: 'Discard local change',
                    icon: const Icon(Icons.delete_outline),
                    onPressed: () async {
                      if (await confirm(
                        context,
                        'Discard local change?',
                        'This removes this unsent update only. Server records are kept.',
                      )) {
                        await (await api.store())?.remove(op);
                        ref.invalidate(pendingChangesProvider(api));
                      }
                    },
                  ),
                ),
              ),
          ],
          error: (e, s) => [CrmText(e.toString())],
          loading: () => [const LinearProgressIndicator()],
        ),
      ],
    );
  }
}
