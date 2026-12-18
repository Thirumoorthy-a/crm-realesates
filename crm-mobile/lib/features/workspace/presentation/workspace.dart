import 'call_reports.dart';
import 'admin.dart';
import '../../../core/language.dart';
import 'package:flutter/material.dart';
import 'package:fl_chart/fl_chart.dart';
import '../../../core/api.dart';
import '../../../widgets/common.dart';
import '../../../screens/leads.dart';
import '../../../screens/inbox.dart';
import '../../../screens/settings.dart';
import '../../../screens/schedule.dart';
import '../../sync/presentation/sync_screen.dart';

class MoreScreen extends StatelessWidget {
  const MoreScreen({super.key, required this.api, required this.logout});
  final CrmApi api;
  final Future<void> Function() logout;
  @override
  Widget build(BuildContext context) => ListView(
    padding: const EdgeInsets.all(20),
    children: [
      for (final item in [
        if (isCrmAdmin(api))
          ('Employees', Icons.badge_outlined, AdminScreen(api: api)),
        if (isCrmAdmin(api))
          ('Teams', Icons.groups_outlined, AdminScreen(api: api, initialSection: 1)),
        if (isCrmAdmin(api))
          ('WhatsApp leads', Icons.chat_outlined, LeadsScreen(api: api, filters: const {'source': 'WhatsApp'})),
        if (isCrmAdmin(api))
          (
            'Administration',
            Icons.admin_panel_settings_outlined,
            AdminScreen(api: api),
          ),
        ('Offline changes', Icons.sync, SyncScreen(api: api)),
        if (api.profile?['can_assign'] == true)
          (
            'Unassigned leads',
            Icons.person_add_disabled_outlined,
            LeadsScreen(api: api, filters: const {'unassigned': '1'}),
          ),
        (
          'Customers',
          Icons.people_alt_outlined,
          DirectoryScreen(api: api, kind: 'customers'),
        ),
        (
          'Projects',
          Icons.apartment_outlined,
          DirectoryScreen(api: api, kind: 'projects'),
        ),
        ('Calendar', Icons.calendar_month, CalendarScreen(api: api)),
        (
          'Site visits',
          Icons.location_on_outlined,
          ScheduleScreen(api: api, initialVisits: true),
        ),
        ('Notifications', Icons.notifications_outlined, InboxScreen(api: api)),
        if (api.profile?['can_assign'] == true)
          (
            'Team dashboard',
            Icons.groups_outlined,
            DirectoryScreen(api: api, kind: 'team'),
          ),
        ('My profile', Icons.person_outline, ProfileScreen(api: api)),
        (
          'Settings',
          Icons.settings_outlined,
          SettingsScreen(api: api, onLogout: logout),
        ),
      ])
        Card(
          child: ListTile(
            minVerticalPadding: 18,
            leading: Icon(item.$2),
            title: CrmText(item.$1),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => item.$3 is SettingsScreen
                    ? item.$3
                    : Scaffold(
                        appBar: AppBar(title: CrmText(item.$1)),
                        body: item.$3,
                      ),
              ),
            ),
          ),
        ),
    ],
  );
}

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<ReportsScreen> createState() => _ReportsState();
}

class _ReportsState extends State<ReportsScreen> {
  Map<String, dynamic>? data;
  Object? error;
  DateTimeRange? range;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final d = await widget.api.get(
        '/reports${range == null ? '' : '?from=${range!.start.toIso8601String().substring(0, 10)}&to=${range!.end.toIso8601String().substring(0, 10)}'}',
      );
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
    final d = data!;
    return RefreshIndicator(
      onRefresh: load,
      child: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          FilledButton.icon(
            onPressed: () => Navigator.push(
              context,
              MaterialPageRoute(
                builder: (_) => CallReportsScreen(api: widget.api),
              ),
            ),
            icon: const Icon(Icons.call),
            label: const CrmText('Employee call reports'),
          ),
          OutlinedButton.icon(
            onPressed: () async {
              final r = await showDateRangePicker(
                context: context,
                firstDate: DateTime(2020),
                lastDate: DateTime.now(),
              );
              if (r != null) {
                range = r;
                load();
              }
            },
            icon: const Icon(Icons.date_range),
            label: CrmText(
              range == null
                  ? 'All dates'
                  : '${range!.start.toString().substring(0, 10)} – ${range!.end.toString().substring(0, 10)}',
            ),
          ),
          TextButton(
            onPressed: () {
              range = null;
              load();
            },
            child: const CrmText('Clear date filter'),
          ),
          CrmText(
            '${d['total']} leads · ${d['conversion']}% conversion',
            style: Theme.of(context).textTheme.titleLarge,
          ),
          const SizedBox(height: 20),
          CrmText('${d['won']} won · ${d['lost']} lost'),
          if ((d['stages'] as List).isNotEmpty)
            SizedBox(
              height: 220,
              child: PieChart(
                PieChartData(
                  sections: (d['stages'] as List)
                      .asMap()
                      .entries
                      .map(
                        (e) => PieChartSectionData(
                          value: (e.value['total'] as num).toDouble(),
                          title: '${e.value['total']}',
                          color: Color.lerp(
                            Theme.of(context).colorScheme.primary,
                            Theme.of(context).colorScheme.primaryContainer,
                            e.key / (d['stages'] as List).length,
                          ),
                          radius: 65,
                        ),
                      )
                      .toList(),
                ),
              ),
            ),
          const CrmText(
            'Sales pipeline',
            style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold),
          ),
          for (final row in d['stages'])
            Card(
              child: ListTile(
                title: CrmText(row['stage']),
                trailing: CrmText('${row['total']}'),
                onTap: () => Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => Scaffold(
                      appBar: AppBar(title: CrmText(row['stage'])),
                      body: LeadsScreen(
                        api: widget.api,
                        filters: {
                          'stage': row['stage'],
                          if (range != null)
                            'from': range!.start.toIso8601String().substring(
                              0,
                              10,
                            ),
                          if (range != null)
                            'to': range!.end.toIso8601String().substring(0, 10),
                        },
                      ),
                    ),
                  ),
                ),
              ),
            ),
          const SizedBox(height: 20),
          const CrmText(
            'Lead sources',
            style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold),
          ),
          for (final row in d['sources'])
            Card(
              child: ListTile(
                title: CrmText(row['source']),
                trailing: CrmText('${row['total']}'),
                onTap: () => Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (_) => Scaffold(
                      appBar: AppBar(title: CrmText(row['source'])),
                      body: LeadsScreen(
                        api: widget.api,
                        filters: {
                          'source': row['source'],
                          if (range != null)
                            'from': range!.start.toIso8601String().substring(
                              0,
                              10,
                            ),
                          if (range != null)
                            'to': range!.end.toIso8601String().substring(0, 10),
                        },
                      ),
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class DirectoryScreen extends StatelessWidget {
  const DirectoryScreen({super.key, required this.api, required this.kind});
  final CrmApi api;
  final String kind;
  @override
  Widget build(BuildContext context) => PagedList(
    api: api,
    path: '/$kind',
    empty: 'No records available.',
    itemBuilder: (ctx, item, reload) => Card(
      child: ListTile(
        contentPadding: const EdgeInsets.all(18),
        title: CrmText(item['name'] ?? ''),
        subtitle: CrmText(
          kind == 'customers'
              ? '${item['phone']}\n${item['leads_count']} leads'
              : kind == 'team'
              ? '${item['team']?['name'] ?? 'No team'}\n${item['assigned_leads_count'] ?? 0} leads · ${item['won_count'] ?? 0} won'
              : '${item['location'] ?? ''} ${item['city'] ?? ''}',
        ),
        isThreeLine: kind != 'projects',
        trailing: const Icon(Icons.chevron_right),
        onTap: () async {
          if (kind == 'customers') {
            await Navigator.push(
              ctx,
              MaterialPageRoute(
                builder: (_) => Scaffold(
                  appBar: AppBar(title: CrmText(item['name'])),
                  body: LeadsScreen(
                    api: api,
                    filters: {'customer_id': '${item['id']}'},
                  ),
                ),
              ),
            );
          } else if (kind == 'projects') {
            await Navigator.push(
              ctx,
              MaterialPageRoute(
                builder: (_) => ProjectDetail(api: api, id: item['id']),
              ),
            );
          } else {
            final c = TextEditingController();
            if (!ctx.mounted) return;
            final save = await showFormDialog<bool>(
              context: ctx,
              builder: (x) => AlertDialog(
                title: const CrmText('Monthly booking target'),
                content: TextField(
                  controller: c,
                  keyboardType: TextInputType.number,
                  decoration: InputDecoration(
                    labelText: AppLanguage.translate('Target bookings'),
                  ),
                ),
                actions: [
                  TextButton(
                    onPressed: () => Navigator.pop(x, false),
                    child: const CrmText('Cancel'),
                  ),
                  FilledButton(
                    onPressed: () => Navigator.pop(x, true),
                    child: const CrmText('Save'),
                  ),
                ],
              ),
            );
            final target = int.tryParse(c.text);
            c.dispose();
            if (save == true && target != null) {
              try {
                await api.request(
                  'PUT',
                  '/targets',
                  body: {
                    'user_id': item['id'],
                    'month': DateTime.now().toIso8601String().substring(0, 7),
                    'bookings_target': target,
                  },
                );
              } catch (e) {
                if (ctx.mounted) showError(ctx, e);
              }
            }
          }
        },
      ),
    ),
  );
}

class ProjectDetail extends StatefulWidget {
  const ProjectDetail({super.key, required this.api, required this.id});
  final CrmApi api;
  final int id;
  @override
  State<ProjectDetail> createState() => _ProjectState();
}

class _ProjectState extends State<ProjectDetail> {
  Map<String, dynamic>? d;
  Object? error;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final v = await widget.api.get('/projects/${widget.id}');
      if (mounted) setState(() => d = v);
    } catch (e) {
      if (mounted) setState(() => error = e);
    }
  }

  @override
  Widget build(BuildContext c) => Scaffold(
    appBar: AppBar(title: CrmText(d?['name'] ?? 'Project')),
    body: error != null
        ? ErrorView(error!, load)
        : d == null
        ? const LoadingView()
        : ListView(
            padding: const EdgeInsets.all(20),
            children: [
              for (final key in [
                'code',
                'type',
                'location',
                'city',
                'district',
                'price_per_sqft',
                'approval_reference',
                'description',
                'amenities',
              ])
                DetailLine(key.replaceAll('_', ' '), d![key]),
              FilledButton(
                onPressed: () => Navigator.push(
                  c,
                  MaterialPageRoute(
                    builder: (_) => Scaffold(
                      appBar: AppBar(title: const CrmText('Project leads')),
                      body: LeadsScreen(
                        api: widget.api,
                        filters: {'project_id': '${widget.id}'},
                      ),
                    ),
                  ),
                ),
                child: const CrmText('View leads'),
              ),
            ],
          ),
  );
}

class CalendarScreen extends StatefulWidget {
  const CalendarScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<CalendarScreen> createState() => _CalendarState();
}

class _CalendarState extends State<CalendarScreen> {
  DateTime date = DateTime.now();
  @override
  Widget build(BuildContext c) => Column(
    children: [
      CalendarDatePicker(
        initialDate: date,
        firstDate: DateTime.now().subtract(const Duration(days: 365)),
        lastDate: DateTime.now().add(const Duration(days: 730)),
        onDateChanged: (v) => setState(() => date = v),
      ),
      Expanded(
        child: ScheduleScreen(
          key: ValueKey(date),
          api: widget.api,
          date: date.toIso8601String().substring(0, 10),
        ),
      ),
    ],
  );
}

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<ProfileScreen> createState() => _ProfileState();
}

class _ProfileState extends State<ProfileScreen> {
  late final c = TextEditingController(
    text: widget.api.profile?['user']?['name'],
  );
  bool busy = false;
  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext ctx) => ListView(
    padding: const EdgeInsets.all(20),
    children: [
      DetailLine('Email', widget.api.profile?['user']?['email']),
      DetailLine('Role', widget.api.profile?['user']?['role']),
      TextField(
        controller: c,
        decoration: InputDecoration(labelText: AppLanguage.translate('Name')),
      ),
      const SizedBox(height: 16),
      FilledButton(
        onPressed: busy
            ? null
            : () async {
                setState(() => busy = true);
                try {
                  await widget.api.request(
                    'PATCH',
                    '/profile',
                    body: {'name': c.text},
                  );
                  widget.api.profile = await widget.api.get('/me');
                  if (ctx.mounted) {
                    ScaffoldMessenger.of(ctx).showSnackBar(
                      const SnackBar(content: CrmText('Profile saved')),
                    );
                  }
                } catch (e) {
                  if (ctx.mounted) showError(ctx, e);
                } finally {
                  if (mounted) setState(() => busy = false);
                }
              },
        child: const CrmText('Save profile'),
      ),
    ],
  );
}

class ActivityScreen extends StatelessWidget {
  const ActivityScreen({super.key, required this.api, required this.id});
  final CrmApi api;
  final int id;
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const CrmText('Activity timeline')),
    body: PagedList(
      api: api,
      path: '/leads/$id/activities',
      empty: 'No activity recorded.',
      itemBuilder: (ctx, row, reload) => Card(
        child: ListTile(
          leading: const Icon(Icons.history),
          title: CrmText(row['outcome'] ?? row['type']),
          subtitle: CrmText(
            '${row['remarks'] ?? ''}\n${friendlyDate(row['created_at'])}',
          ),
        ),
      ),
    ),
  );
}

class BookingsScreen extends StatelessWidget {
  const BookingsScreen({super.key, required this.api, this.today = true});
  final CrmApi api;
  final bool today;
  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: CrmText(today ? "Today's bookings" : 'Monthly bookings'),
    ),
    body: PagedList(
      api: api,
      path: today ? '/bookings?filter=today' : '/bookings?filter=month',
      empty: 'No confirmed bookings today.',
      itemBuilder: (ctx, row, reload) => Card(
        child: ListTile(
          title: CrmText(row['lead']?['name'] ?? 'Customer'),
          subtitle: CrmText(
            'INR ${row['total_sale_value']} · ${row['booking_date']}',
          ),
          onTap: () => Navigator.push(
            ctx,
            MaterialPageRoute(
              builder: (_) => LeadScreen(api: api, id: row['lead_id']),
            ),
          ),
        ),
      ),
    ),
  );
}
