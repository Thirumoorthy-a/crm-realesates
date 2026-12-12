import '../../../core/language.dart';
import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/alerts.dart';
import '../../../widgets/common.dart';
import '../../leads/presentation/leads.dart';

class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen({
    super.key,
    required this.api,
    this.initialVisits = false,
    this.today = false,
    this.date,
    this.initialFilter = 'all',
  });
  final CrmApi api;
  final bool initialVisits, today;
  final String? date;
  final String initialFilter;
  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen> {
  late bool visits, today;
  String filter = 'all';
  @override
  void initState() {
    super.initState();
    visits = widget.initialVisits;
    today = widget.today;
    filter = widget.initialFilter;
  }

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            SegmentedButton<bool>(
              segments: const [
                ButtonSegment(
                  value: false,
                  label: CrmText('Follow-ups'),
                  icon: Icon(Icons.event_repeat),
                ),
                ButtonSegment(
                  value: true,
                  label: CrmText('Site visits'),
                  icon: Icon(Icons.location_on_outlined),
                ),
              ],
              selected: {visits},
              onSelectionChanged: (v) => setState(() => visits = v.first),
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const CrmText('Today only'),
              value: today,
              onChanged: (v) => setState(() => today = v),
            ),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final value in [
                    'upcoming',
                    'overdue',
                    'completed',
                    'cancelled',
                  ])
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        label: CrmText(value),
                        selected: filter == value && !today,
                        onSelected: (_) => setState(() {
                          filter = value;
                          today = false;
                        }),
                      ),
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
      Expanded(
        child: PagedList(
          api: widget.api,
          path:
              '/${visits ? 'visits' : 'followups'}?filter=${today ? 'today' : filter}${widget.date == null ? '' : '&date=${widget.date}'}',
          empty: visits
              ? 'No scheduled site visits.'
              : 'No pending follow-ups.',
          itemBuilder: (ctx, item, reload) {
            final lead = jsonObject(item['lead']);
            return Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    CrmText(
                      lead['name'] ?? 'Customer',
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 8),
                    CrmText(
                      friendlyDate(item[visits ? 'scheduled_at' : 'due_at']),
                      style: const TextStyle(
                        color: Color(0xff087c42),
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    if (visits) DetailLine('Project', item['project']?['name']),
                    if (!visits) DetailLine('Type', item['type']),
                    if ((item['remarks'] ?? item['notes'] ?? '')
                        .toString()
                        .isNotEmpty)
                      CrmText(item['remarks'] ?? item['notes']),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        FilledButton.tonalIcon(
                          onPressed: () =>
                              callCustomer(context, lead['phone'] ?? ''),
                          icon: const Icon(Icons.call),
                          label: const CrmText('Call'),
                        ),
                        if (item['status'] == 'PENDING' ||
                            item['status'] == 'SCHEDULED')
                          OutlinedButton(
                            onPressed: () async {
                              await Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => LeadScreen(
                                    api: widget.api,
                                    id: item['lead_id'],
                                  ),
                                ),
                              );
                              reload();
                            },
                            child: const CrmText('Lead'),
                          ),
                        OutlinedButton(
                          onPressed: () => reschedule(item, reload),
                          child: const CrmText('Reschedule'),
                        ),
                        if (item['status'] == 'PENDING' ||
                            item['status'] == 'SCHEDULED')
                          FilledButton(
                            onPressed: () => update(item, reload),
                            child: const CrmText('Complete'),
                          ),
                        if (item['status'] == 'PENDING' ||
                            item['status'] == 'SCHEDULED')
                          TextButton(
                            onPressed: () => cancel(item, reload),
                            child: const CrmText('Cancel task'),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    ],
  );
  Future<void> reschedule(
    Map<String, dynamic> item,
    VoidCallback reload,
  ) async {
    final date = await showDatePicker(
      context: context,
      initialDate: DateTime.now(),
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 730)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.now(),
    );
    if (time == null) return;
    final due = DateTime(
      date.year,
      date.month,
      date.day,
      time.hour,
      time.minute,
    ).toUtc().toIso8601String();
    try {
      await widget.api.request(
        'PATCH',
        '/${visits ? 'visits' : 'followups'}/${item['id']}',
        body: visits
            ? {'status': 'SCHEDULED', 'scheduled_at': due}
            : {
                'action': 'reschedule',
                'due_at': due,
                'expected_updated_at': item['updated_at'],
                'expected_version': item['sync_version'],
              },
      );
      await crmAlerts.sync(widget.api);
      reload();
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }

  Future<void> cancel(Map<String, dynamic> item, VoidCallback reload) async {
    if (!await confirm(
      context,
      'Cancel this task?',
      'This cancels the scheduled task, not just its reminder.',
    )) {
      return;
    }
    try {
      await widget.api.request(
        'PATCH',
        '/${visits ? 'visits' : 'followups'}/${item['id']}',
        body: visits
            ? {'status': 'CANCELLED'}
            : {
                'action': 'cancel',
                'expected_updated_at': item['updated_at'],
                'expected_version': item['sync_version'],
              },
      );
      await crmAlerts.sync(widget.api);
      reload();
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }

  Future<void> update(Map<String, dynamic> item, VoidCallback reload) async {
    final notes = TextEditingController();
    String outcome = 'Interested';
    final isVisit = visits;
    final result = await showFormDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) => AlertDialog(
          title: CrmText(
            isVisit ? 'Complete site visit' : 'Complete follow-up',
          ),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (!isVisit)
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    initialValue: outcome,
                    items:
                        const [
                              'Not reachable',
                              'Call back requested',
                              'Interested',
                              'Not interested',
                              'Wrong number',
                              'Already purchased',
                              'Budget mismatch',
                              'Other',
                            ]
                            .map(
                              (s) =>
                                  DropdownMenuItem(value: s, child: CrmText(s)),
                            )
                            .toList(),
                    onChanged: (v) => set(() => outcome = v!),
                  ),
                TextField(
                  controller: notes,
                  maxLines: 3,
                  decoration: InputDecoration(
                    labelText: isVisit
                        ? 'Visit feedback (required)'
                        : 'Call notes',
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const CrmText('Back'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const CrmText('Complete'),
            ),
          ],
        ),
      ),
    );
    final text = notes.text;
    notes.dispose();
    if (result != true) return;
    try {
      await widget.api.request(
        'PATCH',
        '/${isVisit ? 'visits' : 'followups'}/${item['id']}',
        body: isVisit
            ? {'status': 'COMPLETED', 'feedback': text}
            : {
                'action': 'complete',
                'expected_updated_at': item['updated_at'],
                'expected_version': item['sync_version'],
                'outcome': outcome,
                'remarks': text,
              },
      );
      await crmAlerts.sync(widget.api);
      reload();
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }
}

class ScheduleForm extends StatefulWidget {
  const ScheduleForm({super.key, required this.api, required this.leadId});
  final CrmApi api;
  final int leadId;
  @override
  State<ScheduleForm> createState() => _ScheduleFormState();
}

class _ScheduleFormState extends State<ScheduleForm> {
  DateTime? due;
  String type = 'Call';
  final notes = TextEditingController();
  bool busy = false;
  @override
  void dispose() {
    notes.dispose();
    super.dispose();
  }

  Future<void> choose() async {
    final date = await showDatePicker(
      context: context,
      initialDate: DateTime.now(),
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 730)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.now(),
    );
    if (time != null) {
      setState(
        () => due = DateTime(
          date.year,
          date.month,
          date.day,
          time.hour,
          time.minute,
        ),
      );
    }
  }

  Future<void> save() async {
    if (due == null || !due!.isAfter(DateTime.now())) {
      showError(context, 'Choose a future date and time.');
      return;
    }
    setState(() => busy = true);
    try {
      await widget.api.request(
        'POST',
        '/followups',
        body: {
          'lead_id': widget.leadId,
          'due_at': due!.toUtc().toIso8601String(),
          'type': type,
          'remarks': notes.text,
        },
      );
      await crmAlerts.sync(widget.api);
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const CrmText('Schedule follow-up')),
    body: ListView(
      padding: const EdgeInsets.all(24),
      children: [
        const CrmText(
          'Choose when to contact this customer. Your assigned executive will receive the reminder.',
        ),
        const SizedBox(height: 24),
        DropdownButtonFormField<String>(
          isExpanded: true,
          initialValue: type,
          decoration: InputDecoration(
            labelText: AppLanguage.translate('Follow-up type'),
          ),
          items: const [
            'Call',
            'WhatsApp',
            'SMS',
            'Email',
            'Meeting',
            'Site Visit',
            'Other',
          ].map((s) => DropdownMenuItem(value: s, child: CrmText(s))).toList(),
          onChanged: (v) => setState(() => type = v!),
        ),
        const SizedBox(height: 20),
        Card(
          child: ListTile(
            leading: const Icon(Icons.calendar_month),
            title: CrmText(
              due == null
                  ? 'Choose date and time'
                  : friendlyDate(due!.toIso8601String()),
            ),
            subtitle: const CrmText('Shown in your phone\'s local time'),
            trailing: const Icon(Icons.edit_calendar),
            onTap: choose,
          ),
        ),
        const SizedBox(height: 20),
        TextField(
          controller: notes,
          maxLines: 4,
          decoration: InputDecoration(
            labelText: AppLanguage.translate('Notes (optional)'),
          ),
        ),
        const SizedBox(height: 24),
        FilledButton(
          onPressed: busy ? null : save,
          child: CrmText(busy ? 'Saving...' : 'Save follow-up'),
        ),
      ],
    ),
  );
}
