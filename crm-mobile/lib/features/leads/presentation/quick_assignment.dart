import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/language.dart';
import '../../../widgets/common.dart';
import '../../sync/data/offline_store.dart';

class QuickLeadAssignment extends StatefulWidget {
  const QuickLeadAssignment({
    super.key,
    required this.api,
    required this.lead,
    required this.onAssigned,
  });
  final CrmApi api;
  final Map<String, dynamic> lead;
  final VoidCallback onAssigned;
  @override
  State<QuickLeadAssignment> createState() => _QuickAssignmentState();
}

class _QuickAssignmentState extends State<QuickLeadAssignment> {
  List<Map<String, dynamic>>? employees;
  int? employee;
  Object? error;
  bool loading = false, saving = false;
  String? key, lastTarget;
  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final d = await widget.api.get('/assignees');
      if (mounted) {
        setState(() {
          employees = jsonRecords(d['data']);
          loading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          error = e;
          loading = false;
        });
      }
    }
  }

  Future<void> save() async {
    if (employee == null || saving) return;
    final yes = await showFormDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const CrmText('Assign this lead?'),
        content: Text(
          '${widget.lead['name']} → ${employees!.firstWhere((e) => e['id'] == employee)['name']}',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const CrmText('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const CrmText('Assign'),
          ),
        ],
      ),
    );
    if (yes != true || !mounted) return;
    setState(() {
      saving = true;
      error = null;
    });
    if (lastTarget != '$employee') {
      key = OfflineStore.key();
      lastTarget = '$employee';
    }
    try {
      await widget.api.request(
        'POST',
        '/leads/${widget.lead['id']}/quick-assign',
        body: {'assigned_user_id': employee, 'idempotency_key': key},
        requestKey: key,
      );
      if (mounted) {
        widget.onAssigned();
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          saving = false;
          error = e;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      const SizedBox(height: 8),
      const StatusPill('Awaiting assignment', color: Color(0xffb45309)),
      if (employees == null)
        OutlinedButton.icon(
          onPressed: loading ? null : load,
          icon: const Icon(Icons.person_add_alt),
          style: OutlinedButton.styleFrom(
            foregroundColor: Theme.of(context).brightness == Brightness.dark
                ? const Color(0xfffcd34d)
                : const Color(0xff92400e),
            backgroundColor: const Color(0xffd4af37).withValues(alpha: .15),
            side: const BorderSide(color: Color(0xffb45309)),
            textStyle: const TextStyle(fontWeight: FontWeight.w700),
          ),
          label: CrmText(loading ? 'Loading employees...' : 'Choose employee'),
        ),
      if (employees != null) ...[
        if (employees!.isEmpty)
          const CrmText(
            'No available employees. Check team and availability in Administration.',
          ),
        DropdownButtonFormField<int>(
          initialValue: employee,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'Assign employee'),
          items: [
            for (final e in employees!)
              DropdownMenuItem(
                value: e['id'] as int,
                enabled: e['eligible'] != false,
                child: Text(
                  '${e['label'] ?? e['name']}',
                  overflow: TextOverflow.ellipsis,
                ),
              ),
          ],
          onChanged: saving ? null : (v) => setState(() => employee = v),
        ),
        const SizedBox(height: 8),
        FilledButton(
          onPressed: employee == null || saving ? null : save,
          child: CrmText(saving ? 'Assigning...' : 'Assign'),
        ),
      ],
      if (error != null)
        Text(
          '$error',
          style: TextStyle(color: Theme.of(context).colorScheme.error),
        ),
    ],
  );
}

class LeadAssignmentSummary extends StatelessWidget {
  const LeadAssignmentSummary({
    super.key,
    required this.data,
    required this.waiting,
    required this.onWaiting,
  });
  final Map<String, dynamic>? data;
  final bool waiting;
  final ValueChanged<bool> onWaiting;
  @override
  Widget build(BuildContext context) => Column(
    children: [
      if (data != null)
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (final e in const {
                'ad_leads_today': 'Ad leads today',
                'ad_assigned_today': 'Ad assigned today',
                'automatic_today': 'Auto today',
                'manual_today': 'Manual today',
                'unassigned': 'Awaiting assignment',
              }.entries)
                Container(
                  margin: const EdgeInsets.only(right: 8),
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: Theme.of(
                      context,
                    ).colorScheme.surfaceContainerHighest,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Column(
                    children: [
                      Text(
                        '${data![e.key]}',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      CrmText(e.value),
                    ],
                  ),
                ),
            ],
          ),
        ),
      Align(
        alignment: Alignment.centerLeft,
        child: FilterChip(
          label: const CrmText('Awaiting assignment only'),
          selected: waiting,
          onSelected: onWaiting,
        ),
      ),
    ],
  );
}
