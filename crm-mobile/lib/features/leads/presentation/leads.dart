import 'call_note.dart';
import 'quick_assignment.dart';
import '../../sync/data/offline_store.dart';
import '../../../core/language.dart';
import 'dart:async';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../core/api.dart';
import '../../../widgets/common.dart';
import '../../followups/presentation/schedule.dart';
import './forms.dart';
import '../../workspace/presentation/workspace.dart';
import '../../workspace/presentation/lead_edit.dart';

Future<bool> callCustomer(BuildContext context, String phone) async {
  final number = phone.replaceAll(RegExp(r'[^+0-9]'), '');
  if (number.isEmpty) {
    showError(context, 'No phone number is recorded.');
    return false;
  }
  try {
    final launched = await launchUrl(
      Uri(scheme: 'tel', path: number),
      mode: LaunchMode.externalApplication,
    );
    if (!launched && context.mounted) {
      showError(context, 'This phone cannot open the dialler.');
    }
    return launched;
  } catch (e) {
    if (context.mounted) showError(context, e);
    return false;
  }
}

class LeadsScreen extends StatefulWidget {
  const LeadsScreen({
    super.key,
    required this.api,
    this.today = false,
    this.filters = const {},
  });
  final CrmApi api;
  final bool today;
  final Map<String, String> filters;
  @override
  State<LeadsScreen> createState() => _LeadsScreenState();
}

class _LeadsScreenState extends State<LeadsScreen> {
  final search = TextEditingController();
  Timer? debounce;
  String q = '', status = '';
  Map<String, String> filters = {};
  Map<String, dynamic>? assignmentSummary;
  bool waiting = false;
  bool get adminAssign =>
      ['admin', 'super_admin'].contains(widget.api.profile?['user']?['role']) &&
      widget.api.profile?['can_assign'] == true;
  @override
  void initState() {
    super.initState();
    waiting = widget.filters['unassigned'] == '1';
  }

  Future<void> loadSummary() async {
    if (!adminAssign) return;
    try {
      final d = await widget.api.get('/admin/assignment-summary');
      if (mounted) setState(() => assignmentSummary = d);
    } catch (_) {
      /* The list remains usable if summary delivery is temporarily unavailable. */
    }
  }

  @override
  void dispose() {
    debounce?.cancel();
    search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            if (adminAssign)
              LeadAssignmentSummary(
                data: assignmentSummary,
                waiting: waiting,
                onWaiting: (v) => setState(() => waiting = v),
              ),
            TextField(
              controller: search,
              onChanged: (v) {
                debounce?.cancel();
                debounce = Timer(
                  const Duration(milliseconds: 400),
                  () => setState(() => q = v),
                );
              },
              decoration: InputDecoration(
                hintText: AppLanguage.translate('Search name, phone or email'),
                prefixIcon: Icon(Icons.search),
              ),
            ),
            const SizedBox(height: 12),
            Align(
              alignment: Alignment.centerRight,
              child: TextButton.icon(
                onPressed: () async {
                  final f = await filterLeads(context, widget.api, filters);
                  if (f != null && mounted) setState(() => filters = f);
                },
                icon: const Icon(Icons.tune),
                label: CrmText('Filters (${filters.length})'),
              ),
            ),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children:
                    [
                          '',
                          ...((widget.api.profile?['statuses'] as List?) ??
                              ['New', 'Contacted', 'Qualified', 'Won', 'Lost']),
                        ]
                        .map(
                          (s) => Padding(
                            padding: const EdgeInsets.only(right: 8),
                            child: ChoiceChip(
                              label: CrmText(
                                s == '' ? 'All leads' : s.toString(),
                              ),
                              selected: status == s,
                              onSelected: (_) =>
                                  setState(() => status = s.toString()),
                            ),
                          ),
                        )
                        .toList(),
              ),
            ),
          ],
        ),
      ),
      Expanded(
        child: PagedList(
          api: widget.api,
          onLoaded: adminAssign
              ? () {
                  loadSummary();
                }
              : null,
          path:
              '/leads?q=${Uri.encodeQueryComponent(q)}&status=${Uri.encodeQueryComponent(status)}${widget.today ? '&today=1' : ''}&${Uri(queryParameters: {...widget.filters, ...filters, if (adminAssign) 'unassigned': waiting ? '1' : ''}).query}',
          empty: 'No leads found. New assignments will appear here.',
          itemBuilder: (ctx, lead, reload) {
            final meta = jsonObject(lead['meta']);
            final origin = jsonObject(lead['origin']);
            return Card(
              child: InkWell(
                borderRadius: BorderRadius.circular(20),
                onTap: () async {
                  await Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) =>
                          LeadScreen(api: widget.api, id: lead['id']),
                    ),
                  );
                  reload();
                },
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          CircleAvatar(
                            radius: 24,
                            backgroundColor: Theme.of(
                              context,
                            ).colorScheme.primaryContainer,
                            child: Icon(
                              Icons.person_outline,
                              color: Theme.of(
                                context,
                              ).colorScheme.onPrimaryContainer,
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: CrmText(
                              lead['name']?.toString().isNotEmpty == true
                                  ? lead['name']
                                  : 'Unnamed customer',
                              style: const TextStyle(
                                fontSize: 18,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                          ),
                          StatusPill(lead['status'] ?? 'New'),
                        ],
                      ),
                      const SizedBox(height: 8),
                      CrmText(lead['phone'] ?? ''),
                      if (lead['project'] != null)
                        DetailLine('Project', lead['project']),
                      if (origin['campaign']?.toString().isNotEmpty == true)
                        DetailLine('Campaign', origin['campaign']),
                      if (origin['ad_id'] != null)
                        DetailLine('Ad ID', origin['ad_id']),
                      if (origin['ad_headline'] != null)
                        DetailLine('Ad headline', origin['ad_headline']),
                      if (origin['page_name'] != null ||
                          origin['page_id'] != null)
                        DetailLine(
                          'Page',
                          origin['page_name'] ?? origin['page_id'],
                        ),
                      if (origin['form_name'] != null ||
                          origin['form_id'] != null)
                        DetailLine(
                          'Form',
                          origin['form_name'] ?? origin['form_id'],
                        ),
                      if (lead['assignee'] != null)
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: Theme.of(
                              context,
                            ).colorScheme.primaryContainer,
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Text(
                            'Assigned to: ${lead['assignee']}',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              color: Theme.of(
                                context,
                              ).colorScheme.onPrimaryContainer,
                            ),
                          ),
                        ),
                      if (lead['assignment_mode'] == 'automatic')
                        const StatusPill(
                          'Automatically assigned',
                          color: Color(0xff1d4ed8),
                        ),
                      if (lead['assignment_mode'] == 'manual')
                        const StatusPill(
                          'Manually assigned',
                          color: Color(0xff087c42),
                        ),
                      if (lead['temperature'] != null)
                        StatusPill(lead['temperature']),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        children: [
                          StatusPill(
                            lead['source'] ?? 'Other',
                            color: Colors.teal,
                          ),
                          if ((lead['enquiries_count'] ?? 0) > 1)
                            const StatusPill(
                              'Repeat customer',
                              color: Colors.orange,
                            ),
                        ],
                      ),
                      if (origin.isEmpty && meta['meta_page_name'] != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 8),
                          child: CrmText(
                            '${meta['meta_page_name']} | ${meta['meta_form_name'] ?? 'Form not recorded'}',
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ),
                      const SizedBox(height: 10),
                      if (adminAssign &&
                          (lead['can_quick_assign'] == true ||
                              (!lead.containsKey('can_quick_assign') &&
                                  lead.containsKey('assignee') &&
                                  lead['assignee'] == null)))
                        QuickLeadAssignment(
                          key: ValueKey('assign-${lead['id']}'),
                          api: widget.api,
                          lead: lead,
                          onAssigned: reload,
                        ),
                      Wrap(
                        spacing: 12,
                        runSpacing: 8,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          CrmText(
                            friendlyDate(lead['created_at']),
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                          FilledButton.tonalIcon(
                            onPressed: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => LeadScreen(
                                  api: widget.api,
                                  id: lead['id'],
                                  callOnOpen: true,
                                ),
                              ),
                            ),
                            icon: const Icon(Icons.call, size: 18),
                            label: const CrmText('Call'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            );
          },
        ),
      ),
    ],
  );
}

class LeadScreen extends StatefulWidget {
  const LeadScreen({
    super.key,
    required this.api,
    required this.id,
    this.callOnOpen = false,
  });
  final CrmApi api;
  final int id;
  final bool callOnOpen;
  @override
  State<LeadScreen> createState() => _LeadScreenState();
}

class _LeadScreenState extends State<LeadScreen> with WidgetsBindingObserver {
  bool awaitingCall = false;
  bool didAutoCall = false;
  String? activeCallId;
  Future<void>? callLogged;
  Future<void> startCall(String phone) async {
    if (awaitingCall) return;
    awaitingCall = true;
    final registered = Completer<void>();
    callLogged = registered.future;
    activeCallId = OfflineStore.key();
    final opened = await callCustomer(context, phone);
    if (!opened) awaitingCall = false;
    try {
      await widget.api.request(
        'POST',
        '/leads/${widget.id}/calls',
        body: {
          'client_id': activeCallId,
          'dial_status': opened ? 'DIALLED' : 'LAUNCH_FAILED',
        },
      );
    } catch (e) {
      activeCallId = null;
      if (mounted) {
        showError(
          context,
          'Call tracking could not be saved. Check your connection.',
        );
      }
    } finally {
      registered.complete();
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && awaitingCall && mounted) {
      awaitingCall = false;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted &&
            ModalRoute.of(context)?.isCurrent == true &&
            lead?['can_update'] == true) {
          recordNote();
        }
      });
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  Map<String, dynamic>? lead;
  Object? error;
  bool busy = false;
  int historyPage = 1, activityPage = 1;
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    load();
  }

  Future<void> load() async {
    try {
      final d = await widget.api.get(
        '/leads/${widget.id}?history_page=$historyPage&activity_page=$activityPage',
      );
      if (mounted) {
        setState(() {
          lead = d;
          error = null;
        });
        if (widget.callOnOpen && !didAutoCall) {
          didAutoCall = true;
          await startCall(d['phone'] ?? '');
        }
      }
    } catch (e) {
      if (mounted) setState(() => error = e);
    }
  }

  Future<void> changeStatus() async {
    String selected = lead!['status'];
    final reason = TextEditingController(text: lead!['lost_reason'] ?? '');
    final result = await showFormDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, set) => AlertDialog(
          title: const CrmText('Update lead status'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  isExpanded: true,
                  initialValue: selected,
                  items:
                      ((widget.api.profile?['statuses'] as List?) ??
                              ['New', 'Contacted', 'Qualified', 'Won', 'Lost'])
                          .map(
                            (s) => DropdownMenuItem(
                              value: s.toString(),
                              child: CrmText(s.toString()),
                            ),
                          )
                          .toList(),
                  onChanged: (v) => set(() => selected = v!),
                ),
                if (selected == 'Lost')
                  TextField(
                    controller: reason,
                    maxLines: 3,
                    decoration: InputDecoration(
                      labelText: AppLanguage.translate(
                        'Lost reason (required)',
                      ),
                    ),
                  ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(ctx, false),
              child: const CrmText('Cancel'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const CrmText('Save'),
            ),
          ],
        ),
      ),
    );
    final reasonText = reason.text;
    reason.dispose();
    if (result != true || !mounted) return;
    setState(() => busy = true);
    try {
      await widget.api.request(
        'PATCH',
        '/leads/${widget.id}/status',
        body: {
          'status': selected,
          if (selected == 'Lost') 'lost_reason': reasonText,
        },
      );
      await load();
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> recordNote() async {
    await callLogged;
    if (!mounted) return;
    final result = await showFormDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (_) => CallNoteDialog(
        api: widget.api,
        leadId: widget.id,
        callId: activeCallId,
      ),
    );
    if (!mounted || result == null) return;
    activeCallId = null;
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(
        SnackBar(
          content: CrmText(
            result == 'queued'
                ? 'Note kept on this phone. Waiting for internet to upload.'
                : 'Call note saved.',
          ),
        ),
      );
    if (result == 'saved') {
      activityPage = 1;
      await load();
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const CrmText('Lead details'),
      actions: [
        if (lead?['can_update'] == true)
          IconButton(
            tooltip: 'Edit lead',
            icon: const Icon(Icons.edit_outlined),
            onPressed: () async {
              await Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => EditLeadScreen(api: widget.api, lead: lead!),
                ),
              );
              load();
            },
          ),
      ],
    ),
    body: error != null
        ? ErrorView(error!, load)
        : lead == null
        ? const LoadingView()
        : RefreshIndicator(
            onRefresh: load,
            child: ListView(
              padding: const EdgeInsets.all(20),
              children: [
                CrmText(
                  lead!['name'] ?? 'Customer',
                  style: Theme.of(context).textTheme.headlineMedium,
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    StatusPill(lead!['status'] ?? 'New'),
                    if ((lead!['enquiries_count'] ?? 0) > 1)
                      StatusPill(
                        '${lead!['enquiries_count']} enquiries',
                        color: Colors.orange,
                      ),
                  ],
                ),
                const SizedBox(height: 18),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        onPressed: () => startCall(lead!['phone'] ?? ''),
                        icon: const Icon(Icons.call),
                        label: const CrmText('Call customer'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    if (lead!['can_update'] == true)
                      Expanded(
                        child: OutlinedButton.icon(
                          onPressed: busy ? null : changeStatus,
                          icon: const Icon(Icons.edit_outlined),
                          label: const CrmText('Update status'),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                if (lead!['can_update'] == true)
                  FilledButton.tonalIcon(
                    onPressed: () async {
                      await Navigator.push(
                        context,
                        MaterialPageRoute(
                          builder: (_) =>
                              ScheduleForm(api: widget.api, leadId: widget.id),
                        ),
                      );
                      await load();
                    },
                    icon: const Icon(Icons.event_available),
                    label: const CrmText('Schedule follow-up'),
                  ),
                const SizedBox(height: 12),
                if (lead!['can_update'] == true)
                  Wrap(
                    spacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) =>
                                VisitForm(api: widget.api, leadId: widget.id),
                          ),
                        ),
                        icon: const Icon(Icons.location_on_outlined),
                        label: const CrmText('Site visit'),
                      ),
                      TextButton.icon(
                        onPressed: recordNote,
                        icon: const Icon(Icons.note_add_outlined),
                        label: const CrmText('Call note'),
                      ),
                    ],
                  ),
                const SizedBox(height: 16),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      children: [
                        DetailLine('Phone', lead!['phone']),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            OutlinedButton.icon(
                              onPressed: () async {
                                final digits = (lead!['phone'] ?? '')
                                    .toString()
                                    .replaceAll(RegExp(r'\D'), '');
                                final normalized = digits.length == 10
                                    ? '91$digits'
                                    : digits;
                                try {
                                  if (!await launchUrl(
                                    Uri.parse('https://wa.me/$normalized'),
                                    mode: LaunchMode.externalApplication,
                                  )) {
                                    throw ApiException('Cannot open WhatsApp.');
                                  }
                                } catch (e) {
                                  if (context.mounted) showError(context, e);
                                }
                              },
                              icon: const Icon(Icons.chat_outlined),
                              label: const CrmText('WhatsApp'),
                            ),
                            OutlinedButton(
                              onPressed: () => Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) => ActivityScreen(
                                    api: widget.api,
                                    id: widget.id,
                                  ),
                                ),
                              ),
                              child: const CrmText('Activity timeline'),
                            ),
                            if (lead!['can_assign'] == true)
                              OutlinedButton(
                                onPressed: () async {
                                  await assignLead(
                                    context,
                                    widget.api,
                                    widget.id,
                                  );
                                  load();
                                },
                                child: const CrmText('Assign lead'),
                              ),
                          ],
                        ),
                        DetailLine('Project', lead!['project']),
                        DetailLine('Interest level', lead!['temperature']),
                        DetailLine(
                          'Budget',
                          '${lead!['budget_min'] ?? '—'} – ${lead!['budget_max'] ?? '—'}',
                        ),
                        DetailLine('Plot size', lead!['plot_size']),
                        DetailLine(
                          'Preferred location',
                          lead!['preferred_location'],
                        ),
                        DetailLine(
                          'Last contacted',
                          friendlyDate(lead!['last_contacted_at']),
                        ),
                        DetailLine(
                          'Next follow-up',
                          friendlyDate(lead!['next_followup']),
                        ),
                        DetailLine('Email', lead!['email']),
                        DetailLine('Source', lead!['source']),
                        DetailLine('Team', lead!['team']),
                        DetailLine('Executive', lead!['assignee']),
                        DetailLine('Added', friendlyDate(lead!['created_at'])),
                        DetailLine('Notes', lead!['inquiry']),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 20),
                CrmText(
                  'Activity history',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                if ((jsonObject(lead!['activities'])['data'] as List? ?? [])
                    .isEmpty)
                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 12),
                    child: CrmText('No recorded activities yet.'),
                  ),
                for (final activity in jsonRecords(
                  jsonObject(lead!['activities'])['data'] ?? [],
                ))
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          CrmText(
                            '${activity['type'] ?? 'Activity'} · ${activity['outcome'] ?? ''}',
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                          CrmText(friendlyDate(activity['created_at'])),
                          if (activity['recorded_by'] != null)
                            CrmText(activity['recorded_by'].toString()),
                          const SizedBox(height: 8),
                          CrmText(activity['remarks']?.toString() ?? ''),
                        ],
                      ),
                    ),
                  ),
                Wrap(
                  spacing: 12,
                  children: [
                    if (activityPage > 1)
                      TextButton(
                        onPressed: () {
                          activityPage--;
                          load();
                        },
                        child: const CrmText('Previous activities'),
                      ),
                    if ((jsonObject(lead!['activities'])['last_page'] as num? ??
                            1) >
                        activityPage)
                      TextButton(
                        onPressed: () {
                          activityPage++;
                          load();
                        },
                        child: const CrmText('More activities'),
                      ),
                  ],
                ),
                const SizedBox(height: 20),
                CrmText(
                  'Enquiry history',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const CrmText(
                  'Each Page and form submission is kept separately.',
                ),
                ...((jsonObject(lead!['enquiries'])['data'] as List?) ?? [])
                    .map((entry) {
                      final e = jsonObject(entry);
                      final meta = jsonObject(e['metadata']);
                      final details = jsonObject(meta['enquiry_details']);
                      return Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              StatusPill(
                                e['source'] ?? 'Enquiry',
                                color: Colors.teal,
                              ),
                              DetailLine(
                                'Received',
                                friendlyDate(e['created_at']),
                              ),
                              DetailLine(
                                'Page',
                                meta['meta_page_name'] ?? meta['meta_page_id'],
                              ),
                              DetailLine(
                                'Instant Form',
                                meta['meta_form_name'] ?? meta['meta_form_id'],
                              ),
                              DetailLine('Campaign', e['campaign']),
                              DetailLine('Lead ID', e['external_id']),
                              if (details.isNotEmpty)
                                DetailLine('Answers', details['inquiry']),
                            ],
                          ),
                        ),
                      );
                    }),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    TextButton(
                      onPressed: historyPage > 1
                          ? () {
                              historyPage--;
                              load();
                            }
                          : null,
                      child: const CrmText('Previous'),
                    ),
                    TextButton(
                      onPressed: lead!['enquiries']?['next_page_url'] != null
                          ? () {
                              historyPage++;
                              load();
                            }
                          : null,
                      child: const CrmText('More history'),
                    ),
                  ],
                ),
                const SizedBox(height: 40),
              ],
            ),
          ),
  );
}
