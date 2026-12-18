import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/language.dart';
import '../../../widgets/common.dart';
import '../../../screens/leads.dart';
import '../../../screens/inbox.dart';
import 'call_reports.dart';

bool isCrmAdmin(CrmApi api) =>
    ['admin', 'super_admin'].contains(api.profile?['user']?['role']);

class AdminScreen extends StatefulWidget {
  const AdminScreen({super.key, required this.api, this.initialSection = 0});
  final CrmApi api;
  final int initialSection;
  @override
  State<AdminScreen> createState() => _AdminState();
}

class _AdminState extends State<AdminScreen> {
  Map<String, dynamic>? data;
  Object? error;
  String search = '';
  int section = 0;
  @override
  void initState() {
    super.initState();
    section = widget.initialSection;
    load();
  }

  Future<void> load() async {
    try {
      final value = await widget.api.get('/admin/directory');
      if (mounted) {
        setState(() {
          data = value;
          error = null;
        });
      }
    } catch (e) {
      if (mounted) setState(() => error = e);
    }
  }

  Future<void> edit({Map<String, dynamic>? record}) async {
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => AdminEditScreen(
          api: widget.api,
          directory: data!,
          team: section == 1,
          record: record,
        ),
      ),
    );
    if (saved == true) await load();
  }

  Future<void> remove(Map<String, dynamic> employee) async {
    final yes = await showFormDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const CrmText('Delete employee?'),
        content: Text(
          'Delete ${employee['name']}? Employees with CRM history must be disabled instead.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const CrmText('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const CrmText('Delete employee'),
          ),
        ],
      ),
    );
    if (yes != true) return;
    try {
      await widget.api.request(
        'DELETE',
        '/admin/employees/${employee['id']}',
        body: {'confirmed': true},
      );
      await load();
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }

  void open(String title, Widget screen) => Navigator.push(
    context,
    MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: CrmText(title)),
        body: screen,
      ),
    ),
  );
  @override
  Widget build(BuildContext context) {
    if (!isCrmAdmin(widget.api)) {
      return const Center(child: CrmText('Administrator access required'));
    }
    if (error != null) return ErrorView(error!, load);
    if (data == null) return const LoadingView();
    final d = data!;
    final staff = jsonRecords(d['employees']);
    final teams = jsonRecords(d['teams']);
    final canEdit =
        d[section == 0 ? 'can_manage_staff' : 'can_manage_teams'] == true;
    final rows = (section == 0 ? staff : teams)
        .where(
          (r) => '${r['name']} ${r['email'] ?? ''} ${r['team_name'] ?? ''}'
              .toLowerCase()
              .contains(search.toLowerCase()),
        )
        .toList();
    return RefreshIndicator(
      onRefresh: load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(
            'Administration',
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          const SizedBox(height: 8),
          Text('${staff.length} employees · ${teams.length} teams'),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: () =>
                    open('All leads', LeadsScreen(api: widget.api)),
                icon: const Icon(Icons.people),
                label: const CrmText('All leads'),
              ),
              OutlinedButton.icon(
                onPressed: () => Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => CallReportsScreen(api: widget.api),
                  ),
                ),
                icon: const Icon(Icons.call),
                label: const CrmText('Call reports'),
              ),
              OutlinedButton.icon(
                onPressed: () =>
                    open('Notifications', InboxScreen(api: widget.api)),
                icon: const Icon(Icons.campaign),
                label: const CrmText('Announcements'),
              ),
              OutlinedButton.icon(
                onPressed: () => open(
                  'Integration delivery',
                  AdminIntegrationsScreen(api: widget.api),
                ),
                icon: const Icon(Icons.hub_outlined),
                label: const CrmText('Integration delivery'),
              ),
            ],
          ),
          const SizedBox(height: 16),
          SegmentedButton<int>(
            segments: const [
              ButtonSegment(value: 0, label: CrmText('Employees')),
              ButtonSegment(value: 1, label: CrmText('Teams')),
            ],
            selected: {section},
            onSelectionChanged: (v) => setState(() {
              section = v.first;
              search = '';
            }),
          ),
          const SizedBox(height: 12),
          TextField(
            key: ValueKey(section),
            onChanged: (v) => setState(() => search = v),
            decoration: const InputDecoration(
              labelText: 'Search',
              prefixIcon: Icon(Icons.search),
            ),
          ),
          if (canEdit)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: FilledButton.icon(
                onPressed: () => edit(),
                icon: const Icon(Icons.add),
                label: CrmText(section == 0 ? 'Add employee' : 'Add team'),
              ),
            ),
          if (rows.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: CrmText('No matching records'),
            ),
          for (final row in rows)
            Card(
              child: ListTile(
                title: Text('${row['name']}'),
                subtitle: Text(
                  section == 0
                      ? '${row['email']}\n${row['role']} · ${row['team_name'] ?? 'No team'}\n${row['is_active'] == true || row['is_active'] == 1 ? 'Active' : 'Disabled'} · ${row['assigned_leads_count']} leads'
                      : '${row['members_count']} members · ${row['is_active'] == true || row['is_active'] == 1 ? 'Active' : 'Inactive'}',
                ),
                isThreeLine: section == 0,
                trailing:
                    canEdit &&
                        (section == 1 ||
                            (row['id'] != widget.api.profile?['user']?['id'] &&
                                (row['role'] != 'super_admin' ||
                                    widget.api.profile?['user']?['role'] ==
                                        'super_admin')))
                    ? PopupMenuButton<String>(
                        onSelected: (v) =>
                            v == 'edit' ? edit(record: row) : remove(row),
                        itemBuilder: (_) => [
                          const PopupMenuItem(
                            value: 'edit',
                            child: CrmText('Edit'),
                          ),
                          if (section == 0)
                            const PopupMenuItem(
                              value: 'delete',
                              child: CrmText('Delete employee'),
                            ),
                        ],
                      )
                    : null,
              ),
            ),
        ],
      ),
    );
  }
}

class AdminEditScreen extends StatefulWidget {
  const AdminEditScreen({
    super.key,
    required this.api,
    required this.directory,
    required this.team,
    this.record,
  });
  final CrmApi api;
  final Map<String, dynamic> directory;
  final bool team;
  final Map<String, dynamic>? record;
  @override
  State<AdminEditScreen> createState() => _AdminEditState();
}

class _AdminEditState extends State<AdminEditScreen> {
  final form = GlobalKey<FormState>();
  late final TextEditingController name,
      email,
      password,
      confirmation,
      capacity;
  late String role;
  int? teamId, branchId, leaderId;
  final Set<int> managedBranches = {};
  late bool active, available;
  bool busy = false;
  Object? error;
  bool truth(dynamic v) => v == true || v == 1;
  @override
  void initState() {
    super.initState();
    final r = widget.record ?? {};
    name = TextEditingController(text: r['name'] ?? '');
    email = TextEditingController(text: r['email'] ?? '');
    password = TextEditingController();
    confirmation = TextEditingController();
    capacity = TextEditingController(
      text: '${r['assignment_capacity'] ?? 100}',
    );
    role = r['role'] == 'member'
        ? 'sales_executive'
        : r['role'] ?? 'sales_executive';
    teamId = r['team_id'];
    branchId = r['branch_id'];
    leaderId = r['leader_id'];
    managedBranches.addAll(
      (r['managed_branch_ids'] as List? ?? []).cast<int>(),
    );
    active = r.isEmpty || truth(r['is_active']);
    available = r.isEmpty || truth(r['is_available']);
  }

  @override
  void dispose() {
    for (final c in [name, email, password, confirmation, capacity]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> save() async {
    if (!form.currentState!.validate() || busy) return;
    setState(() {
      busy = true;
      error = null;
    });
    final body = <String, dynamic>{
      'name': name.text.trim(),
      'branch_id': branchId,
    };
    if (widget.team) {
      if (widget.record != null) {
        body.addAll({'is_active': active, 'leader_id': leaderId});
      }
    } else {
      body.addAll({
        'email': email.text.trim(),
        'role': role,
        'team_id': teamId,
        'assignment_capacity': int.parse(capacity.text),
        'is_available': available,
      });
      if (widget.record != null) body['is_active'] = active;
      // Existing branch grants remain intact when unrelated employee details change.
      body['managed_branch_ids'] = managedBranches.toList();
      if (password.text.isNotEmpty) {
        body.addAll({
          'password': password.text,
          'password_confirmation': confirmation.text,
        });
      }
    }
    final resource = widget.team ? 'teams' : 'employees';
    try {
      await widget.api.request(
        widget.record == null ? 'POST' : 'PATCH',
        '/admin/$resource${widget.record == null ? '' : '/${widget.record!['id']}'}',
        body: body,
      );
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() {
          error = e;
          busy = false;
        });
      }
    }
  }

  Widget pick(
    String label,
    int? value,
    List<Map<String, dynamic>> rows,
    ValueChanged<int?> change,
  ) => DropdownButtonFormField<int>(
    initialValue: value,
    isExpanded: true,
    decoration: InputDecoration(labelText: label),
    items: [
      const DropdownMenuItem<int>(value: null, child: CrmText('None')),
      if (value != null && !rows.any((r) => r['id'] == value))
        DropdownMenuItem<int>(
          value: value,
          child: Text('Current selection #$value (inactive)'),
        ),
      for (final r in rows)
        DropdownMenuItem(
          value: r['id'] as int,
          child: Text('${r['name']}', overflow: TextOverflow.ellipsis),
        ),
    ],
    onChanged: busy ? null : change,
  );
  @override
  Widget build(BuildContext context) {
    final roles = jsonObject(widget.directory['roles']);
    final teams = jsonRecords(
      widget.directory['teams'],
    ).where((t) => truth(t['is_active']) || t['id'] == teamId).toList();
    final leaders = jsonRecords(widget.directory['employees'])
        .where(
          (e) =>
              e['team_id'] == widget.record?['id'] &&
              ['team_leader', 'sales_manager'].contains(e['role']) &&
              truth(e['is_active']),
        )
        .toList();
    return Scaffold(
      appBar: AppBar(
        title: CrmText(
          '${widget.record == null ? 'Add' : 'Edit'} ${widget.team ? 'team' : 'employee'}',
        ),
      ),
      body: Form(
        key: form,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            TextFormField(
              controller: name,
              decoration: const InputDecoration(labelText: 'Name'),
              maxLength: widget.team ? 100 : 150,
              validator: (v) => v!.trim().isEmpty ? 'Enter a name' : null,
            ),
            const SizedBox(height: 12),
            if (!widget.team) ...[
              TextFormField(
                controller: email,
                keyboardType: TextInputType.emailAddress,
                decoration: const InputDecoration(labelText: 'Email'),
                validator: (v) =>
                    v != null && v.contains('@') ? null : 'Enter an email',
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: role,
                isExpanded: true,
                decoration: const InputDecoration(labelText: 'Role'),
                items: [
                  for (final e in roles.entries)
                    DropdownMenuItem(value: e.key, child: Text('${e.value}')),
                ],
                onChanged: busy ? null : (v) => setState(() => role = v!),
              ),
              const SizedBox(height: 12),
              pick('Team', teamId, teams, (v) => teamId = v),
              const SizedBox(height: 12),
              TextFormField(
                controller: capacity,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(
                  labelText: 'Open-lead capacity',
                ),
                validator: (v) {
                  final n = int.tryParse(v ?? '');
                  return n == null || n < 0 || n > 10000
                      ? 'Enter 0 to 10000'
                      : null;
                },
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const CrmText('Available for assignment'),
                value: available,
                onChanged: busy ? null : (v) => setState(() => available = v),
              ),
              TextFormField(
                controller: password,
                obscureText: true,
                autocorrect: false,
                enableSuggestions: false,
                decoration: InputDecoration(
                  labelText: widget.record == null
                      ? 'Password'
                      : 'New password (optional)',
                ),
                validator: (v) =>
                    (widget.record == null || v!.isNotEmpty) &&
                        (v?.length ?? 0) < 8
                    ? 'Use at least 8 characters'
                    : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: confirmation,
                obscureText: true,
                autocorrect: false,
                enableSuggestions: false,
                decoration: const InputDecoration(
                  labelText: 'Confirm password',
                ),
                validator: (v) =>
                    v != password.text ? 'Passwords do not match' : null,
              ),
              const SizedBox(height: 12),
            ],
            pick(
              'Branch',
              branchId,
              jsonRecords(widget.directory['branches']),
              (v) => branchId = v,
            ),
            if (!widget.team && role == 'sales_manager') ...[
              const SizedBox(height: 12),
              const CrmText('Managed branches'),
              Wrap(
                spacing: 8,
                children: [
                  for (final branch in jsonRecords(
                    widget.directory['branches'],
                  ))
                    FilterChip(
                      label: Text('${branch['name']}'),
                      selected: managedBranches.contains(branch['id']),
                      onSelected: busy
                          ? null
                          : (selected) => setState(() {
                              if (selected) {
                                managedBranches.add(branch['id'] as int);
                              } else {
                                managedBranches.remove(branch['id']);
                              }
                            }),
                    ),
                ],
              ),
            ],
            if (widget.team && widget.record != null) ...[
              const SizedBox(height: 12),
              pick('Team leader', leaderId, leaders, (v) => leaderId = v),
            ],
            if (widget.record != null)
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const CrmText('Active'),
                subtitle: CrmText(
                  widget.team
                      ? 'Inactive teams cannot receive new assignments'
                      : 'Disabled employees cannot sign in',
                ),
                value: active,
                onChanged: busy ? null : (v) => setState(() => active = v),
              ),
            if (error != null)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Text(
                  '$error',
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: busy ? null : save,
              child: CrmText(busy ? 'Saving...' : 'Save'),
            ),
          ],
        ),
      ),
    );
  }
}

class AdminIntegrationsScreen extends StatefulWidget {
  const AdminIntegrationsScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<AdminIntegrationsScreen> createState() => _AdminIntegrationsState();
}

class _AdminIntegrationsState extends State<AdminIntegrationsScreen> {
  Map<String, dynamic>? data;
  Object? error;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final d = await widget.api.get('/admin/integrations');
      if (mounted) {
        setState(() {
          data = d;
          error = null;
        });
      }
    } catch (e) {
      if (mounted) setState(() => error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (error != null) return ErrorView(error!, load);
    if (data == null) return const LoadingView();
    return RefreshIndicator(
      onRefresh: load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const CrmText(
            'Connection status and latest 50 delivery events. Manage connection credentials on the website.',
          ),
          for (final a in jsonRecords(data!['accounts']))
            Card(
              child: ListTile(
                title: Text('${a['name']}'),
                subtitle: Text(
                  '${a['provider']} · ${a['status']} · ${a['is_active'] == true ? 'Enabled' : 'Paused'}',
                ),
              ),
            ),
          const SizedBox(height: 16),
          const CrmText('Recent events'),
          for (final e in jsonRecords(data!['events']))
            ListTile(
              title: Text('#${e['id']} · ${e['status']}'),
              subtitle: Text(
                'Account #${e['integration_account_id']} · ${e['created_at']}',
              ),
              trailing: e['lead_id'] == null
                  ? null
                  : Text('Lead #${e['lead_id']}'),
            ),
        ],
      ),
    );
  }
}
