import '../../../core/language.dart';
import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../widgets/common.dart';
import '../../leads/presentation/leads.dart';

class InboxScreen extends StatelessWidget {
  const InboxScreen({super.key, required this.api});
  final CrmApi api;
  @override
  Widget build(BuildContext context) => Column(
    children: [
      if (api.profile?['can_announce'] == true)
        Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton.icon(
            onPressed: () => announce(context),
            icon: const Icon(Icons.campaign),
            label: const CrmText('Send announcement to all employees'),
          ),
        ),
      Expanded(
        child: PagedList(
          api: api,
          path: '/notifications',
          empty:
              'You are up to date. New assignments and announcements appear here.',
          itemBuilder: (ctx, item, reload) {
            final data = jsonObject(item['data']);
            return Card(
              child: ListTile(
                contentPadding: const EdgeInsets.all(16),
                leading: CircleAvatar(
                  backgroundColor: item['read_at'] == null
                      ? Theme.of(ctx).colorScheme.primaryContainer
                      : Theme.of(ctx).colorScheme.surfaceContainerHighest,
                  child: Icon(
                    item['read_at'] == null
                        ? Icons.notifications_active
                        : Icons.notifications_none,
                  ),
                ),
                title: CrmText(data['message'] ?? 'CRM notification'),
                subtitle: Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: CrmText(friendlyDate(item['created_at'])),
                ),
                onTap: () async {
                  try {
                    await api.request(
                      'POST',
                      '/notifications/${item['id']}/read',
                    );
                    final match = RegExp(
                      r'/leads/(\d+)',
                    ).firstMatch(data['url'] ?? '');
                    if (match != null && context.mounted) {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) => LeadScreen(
                            api: api,
                            id: int.parse(match.group(1)!),
                          ),
                        ),
                      );
                    }
                    reload();
                  } catch (e) {
                    if (context.mounted) showError(context, e);
                  }
                },
              ),
            );
          },
        ),
      ),
    ],
  );
  Future<void> announce(BuildContext context) async {
    final text = TextEditingController();
    final send = await showFormDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const CrmText('Notify all active employees'),
        content: TextField(
          controller: text,
          maxLines: 5,
          maxLength: 1000,
          decoration: InputDecoration(
            hintText: AppLanguage.translate('Write your announcement...'),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const CrmText('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const CrmText('Send to all'),
          ),
        ],
      ),
    );
    final message = text.text;
    text.dispose();
    if (send != true || !context.mounted) return;
    try {
      await api.request('POST', '/announcements', body: {'message': message});
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: CrmText('Announcement queued for all active employees.'),
          ),
        );
      }
    } catch (e) {
      if (context.mounted) showError(context, e);
    }
  }
}
