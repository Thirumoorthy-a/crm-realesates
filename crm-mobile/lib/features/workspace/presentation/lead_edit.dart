import '../../../core/language.dart';
import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../widgets/common.dart';

class EditLeadScreen extends StatefulWidget {
  const EditLeadScreen({super.key, required this.api, required this.lead});
  final CrmApi api;
  final Map<String, dynamic> lead;
  @override
  State<EditLeadScreen> createState() => _EditState();
}

class _EditState extends State<EditLeadScreen> {
  final form = GlobalKey<FormState>();
  late final Map<String, TextEditingController> fields = {
    for (final key in [
      'name',
      'email',
      'budget_min',
      'budget_max',
      'plot_size',
      'preferred_location',
      'inquiry',
    ])
      key: TextEditingController(text: widget.lead[key]?.toString() ?? ''),
  };
  late String temperature = widget.lead['temperature'] ?? 'WARM';
  late int? project = widget.lead['project_id'];
  List<dynamic> projects = [];
  bool busy = false;
  @override
  void initState() {
    super.initState();
    loadProjects();
  }

  Future<void> loadProjects() async {
    try {
      final all = <dynamic>[];
      int page = 1;
      while (true) {
        final d = await widget.api.get('/projects?page=$page');
        all.addAll(d['data']);
        if (d['next_page_url'] == null) break;
        page++;
      }
      if (mounted) setState(() => projects = all);
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }

  @override
  void dispose() {
    for (final c in fields.values) {
      c.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext ctx) => Scaffold(
    appBar: AppBar(title: const CrmText('Edit lead')),
    body: Form(
      key: form,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          for (final e in fields.entries)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: TextFormField(
                controller: e.value,
                decoration: InputDecoration(
                  labelText: e.key.replaceAll('_', ' '),
                ),
                keyboardType: e.key.startsWith('budget')
                    ? TextInputType.number
                    : TextInputType.text,
                maxLines: e.key == 'inquiry' ? 3 : 1,
                validator: e.key == 'name'
                    ? (v) => v == null || v.trim().isEmpty
                          ? 'Name is required'
                          : null
                    : null,
              ),
            ),
          DropdownButtonFormField<String>(
            isExpanded: true,
            initialValue: temperature,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Interest level'),
            ),
            items: ['HOT', 'WARM', 'COLD']
                .map((v) => DropdownMenuItem(value: v, child: CrmText(v)))
                .toList(),
            onChanged: (v) => temperature = v!,
          ),
          const SizedBox(height: 14),
          if (projects.isNotEmpty)
            DropdownButtonFormField<int>(
              isExpanded: true,
              initialValue: projects.any((v) => v['id'] == project)
                  ? project
                  : 0,
              decoration: InputDecoration(
                labelText: AppLanguage.translate('Project'),
              ),
              items: [
                const DropdownMenuItem(value: 0, child: CrmText('No project')),
                ...projects.map(
                  (v) => DropdownMenuItem<int>(
                    value: v['id'],
                    child: CrmText(v['name']),
                  ),
                ),
              ],
              onChanged: (v) => project = v == 0 ? null : v,
            ),
          const SizedBox(height: 20),
          FilledButton(
            onPressed: busy
                ? null
                : () async {
                    if (!form.currentState!.validate()) return;
                    setState(() => busy = true);
                    try {
                      await widget.api.request(
                        'PATCH',
                        '/leads/${widget.lead['id']}',
                        body: {
                          for (final e in fields.entries)
                            e.key: e.value.text.isEmpty
                                ? null
                                : e.key.startsWith('budget')
                                ? num.tryParse(e.value.text)
                                : e.value.text,
                          'temperature': temperature,
                          'project_id': project,
                          'expected_updated_at': widget.lead['updated_at'],
                          'expected_version': widget.lead['sync_version'],
                        },
                      );
                      if (ctx.mounted) Navigator.pop(ctx, true);
                    } catch (e) {
                      if (ctx.mounted) showError(ctx, e);
                    } finally {
                      if (mounted) setState(() => busy = false);
                    }
                  },
            child: const CrmText('Save changes'),
          ),
        ],
      ),
    ),
  );
}

Future<void> assignLead(BuildContext context, CrmApi api, int id) async {
  try {
    final d = await api.get('/assignees');
    if (!context.mounted) return;
    int? assignee;
    final reason = TextEditingController();
    final yes = await showFormDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const CrmText('Assign lead'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            DropdownButtonFormField<int>(
              isExpanded: true,
              decoration: InputDecoration(
                labelText: AppLanguage.translate('Executive'),
              ),
              items: (d['data'] as List)
                  .map(
                    (u) => DropdownMenuItem<int>(
                      value: u['id'],
                      child: CrmText(u['name']),
                    ),
                  )
                  .toList(),
              onChanged: (v) => assignee = v,
            ),
            TextField(
              controller: reason,
              decoration: InputDecoration(
                labelText: AppLanguage.translate('Reason'),
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(c, false),
            child: const CrmText('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(c, true),
            child: const CrmText('Assign'),
          ),
        ],
      ),
    );
    final text = reason.text;
    reason.dispose();
    if (yes == true && assignee != null) {
      await api.request(
        'POST',
        '/leads/$id/assign',
        body: {
          'assigned_user_id': assignee,
          'reason': text,
          'idempotency_key': 'assign_${DateTime.now().microsecondsSinceEpoch}',
        },
      );
    }
  } catch (e) {
    if (context.mounted) showError(context, e);
  }
}

Future<Map<String, String>?> filterLeads(
  BuildContext context,
  CrmApi api,
  Map<String, String> current,
) async {
  final filters = Map<String, String>.from(current);
  DateTimeRange? range;
  List projects = [];
  try {
    projects = (await api.get('/projects'))['data'];
  } catch (_) {}
  if (!context.mounted) return null;
  return showFormDialog<Map<String, String>>(
    context: context,
    builder: (ctx) => AlertDialog(
      title: const CrmText('Filter leads'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final spec in [
              ('source', ['', ...?api.profile?['sources'] as List?]),
              ('temperature', ['', 'HOT', 'WARM', 'COLD']),
            ])
              Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: DropdownButtonFormField<String>(
                  isExpanded: true,
                  initialValue: filters[spec.$1] ?? '',
                  decoration: InputDecoration(labelText: spec.$1),
                  items: spec.$2
                      .map(
                        (v) => DropdownMenuItem<String>(
                          value: v.toString(),
                          child: CrmText(v == '' ? 'All' : v.toString()),
                        ),
                      )
                      .toList(),
                  onChanged: (v) {
                    if (v == null || v.isEmpty) {
                      filters.remove(spec.$1);
                    } else {
                      filters[spec.$1] = v;
                    }
                  },
                ),
              ),
            DropdownButtonFormField<String>(
              isExpanded: true,
              initialValue:
                  projects.any((p) => '${p['id']}' == filters['project_id'])
                  ? filters['project_id']
                  : '',
              decoration: InputDecoration(
                labelText: AppLanguage.translate('Project'),
              ),
              items: [
                const DropdownMenuItem(
                  value: '',
                  child: CrmText('All projects'),
                ),
                ...projects.map(
                  (p) => DropdownMenuItem(
                    value: '${p['id']}',
                    child: CrmText(p['name']),
                  ),
                ),
              ],
              onChanged: (v) {
                if (v == null || v.isEmpty) {
                  filters.remove('project_id');
                } else {
                  filters['project_id'] = v;
                }
              },
            ),
            TextButton.icon(
              onPressed: () async {
                range = await showDateRangePicker(
                  context: ctx,
                  firstDate: DateTime(2020),
                  lastDate: DateTime.now(),
                );
                if (range != null) {
                  filters['from'] = range!.start.toIso8601String().substring(
                    0,
                    10,
                  );
                  filters['to'] = range!.end.toIso8601String().substring(0, 10);
                }
              },
              icon: const Icon(Icons.date_range),
              label: const CrmText('Choose enquiry dates'),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(ctx, <String, String>{}),
          child: const CrmText('Clear filters'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(ctx, filters),
          child: const CrmText('Apply'),
        ),
      ],
    ),
  );
}
