import '../../../core/language.dart';
import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/brand.dart';
import '../../../widgets/common.dart';
import '../../leads/presentation/leads.dart';
import '../../followups/presentation/schedule.dart';
import '../../workspace/presentation/workspace.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  Map<String, dynamic>? data;
  Object? error;
  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final result = await widget.api.get('/dashboard');
      if (mounted) {
        setState(() {
          data = result;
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
          Container(
            padding: const EdgeInsets.all(24),
            decoration: BoxDecoration(
              color: Brand.logoBackground,
              borderRadius: BorderRadius.circular(24),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const BrandLogo(size: 68),
                const SizedBox(height: 12),
                CrmText(
                  'Hello, ${widget.api.profile?['user']?['name'] ?? 'there'}',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 24,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                const SizedBox(height: 8),
                CrmText(
                  'Your day at a glance | ${d['today']}',
                  style: const TextStyle(color: Colors.white70),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),

          LayoutBuilder(
            builder: (ctx, c) => GridView.count(
              crossAxisCount: c.maxWidth > 600 ? 4 : 2,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              mainAxisExtent: 210,
              mainAxisSpacing: 12,
              crossAxisSpacing: 12,
              children: [
                metric(
                  'Today\'s leads',
                  '${d['today_leads']}',
                  Icons.person_add_alt_1,
                  Brand.green,
                  () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => Scaffold(
                        appBar: AppBar(title: const CrmText('Today\'s leads')),
                        body: LeadsScreen(api: widget.api, today: true),
                      ),
                    ),
                  ),
                ),
                metric(
                  'Today\'s follow-ups',
                  '${d['today_followups']}',
                  Icons.event_repeat,
                  Brand.green,
                  () => openSchedule(false),
                ),
                metric(
                  'Today\'s site visits',
                  '${d['today_visits']}',
                  Icons.location_on_outlined,
                  Brand.green,
                  () => openSchedule(true),
                ),
                metric(
                  'Today\'s sales',
                  '${d['today_sales']}',
                  Icons.handshake_outlined,
                  const Color(0xff9b7715),
                  () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => BookingsScreen(api: widget.api),
                    ),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          ...extraMetrics(d),
          Card(
            child: ListTile(
              leading: const Icon(
                Icons.warning_amber_rounded,
                color: Color(0xff9b7715),
              ),
              title: CrmText('${d['overdue']} overdue follow-ups'),
              subtitle: const CrmText(
                'Review pending tasks and contact your customers.',
              ),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => Scaffold(
                    appBar: AppBar(title: const CrmText('Follow-ups')),
                    body: ScheduleScreen(
                      api: widget.api,
                      initialFilter: 'overdue',
                    ),
                  ),
                ),
              ),
            ),
          ),
          const SizedBox(height: 10),
          CrmText(
            '${d['total_leads']} leads in your access scope',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          const SizedBox(height: 70),
        ],
      ),
    );
  }

  void openSchedule(bool visits) => Navigator.push(
    context,
    MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(
          title: CrmText(
            visits ? 'Today\'s site visits' : 'Today\'s follow-ups',
          ),
        ),
        body: ScheduleScreen(
          api: widget.api,
          initialVisits: visits,
          today: true,
        ),
      ),
    ),
  );
  void openPage(String title, Widget page) => Navigator.push(
    context,
    MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: CrmText(title)),
        body: page,
      ),
    ),
  );
  List<Widget> extraMetrics(Map<String, dynamic> d) => [
    Card(
      child: ListTile(
        title: CrmText('${d['total_leads']} total leads'),
        onTap: () => openLeads({}),
      ),
    ),
    for (final item in [
      ('Pending leads', 'pending_leads', {'pending': '1'}),
      ('Hot leads', 'hot_leads', {'temperature': 'HOT'}),
      ('Closed won', 'won', {'status': 'Won'}),
      ('Closed lost', 'lost', {'status': 'Lost'}),
    ])
      Card(
        child: ListTile(
          title: CrmText(item.$1),
          trailing: CrmText('${d[item.$2] ?? 0}'),
          onTap: () => openLeads(item.$3),
        ),
      ),
    Card(
      child: ListTile(
        title: CrmText('${d['conversion_rate'] ?? 0}% conversion rate'),
        onTap: () => openPage('Reports', ReportsScreen(api: widget.api)),
      ),
    ),
    for (final item in [
      ('Completed site visits', 'completed_visits', 'completed'),
      ('Scheduled site visits', 'scheduled_visits', 'all'),
    ])
      Card(
        child: ListTile(
          title: CrmText(item.$1),
          trailing: CrmText('${d[item.$2] ?? 0}'),
          onTap: () => openPage(
            'Site visits',
            ScheduleScreen(
              api: widget.api,
              initialVisits: true,
              initialFilter: item.$3,
            ),
          ),
        ),
      ),
    FutureBuilder<Map<String, dynamic>>(
      future: widget.api.get('/target'),
      builder: (context, snapshot) {
        if (!snapshot.hasData) return const SizedBox.shrink();
        final t = snapshot.data!;
        return Card(
          child: ListTile(
            title: const CrmText('Monthly booking target'),
            subtitle: CrmText(
              '${t['achievement']} / ${t['bookings_target'] ?? 'Not set'} | ${t['month']}',
            ),
            onTap: () => openPage(
              'Bookings',
              BookingsScreen(api: widget.api, today: false),
            ),
          ),
        );
      },
    ),
    const CrmText(
      'Recent leads',
      style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
    ),
    for (final lead in d['recent_leads'] ?? [])
      Card(
        child: ListTile(
          title: CrmText(lead['name']),
          subtitle: CrmText(lead['source']),
          onTap: () => Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => LeadScreen(api: widget.api, id: lead['id']),
            ),
          ),
        ),
      ),
    const CrmText(
      'Upcoming tasks',
      style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
    ),
    for (final task in d['upcoming_tasks'] ?? [])
      Card(
        child: ListTile(
          title: CrmText(task['lead']?['name'] ?? 'Customer'),
          subtitle: CrmText(friendlyDate(task['due_at'])),
          onTap: () => Navigator.push(
            context,
            MaterialPageRoute(
              builder: (_) => LeadScreen(api: widget.api, id: task['lead_id']),
            ),
          ),
        ),
      ),
  ];
  void openLeads(Map<String, String> filters) => Navigator.push(
    context,
    MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: const CrmText('Leads')),
        body: LeadsScreen(api: widget.api, filters: filters),
      ),
    ),
  );
  Widget metric(
    String label,
    String value,
    IconData icon,
    Color color,
    VoidCallback tap,
  ) => Card(
    color: Theme.of(context).colorScheme.surface,
    child: InkWell(
      borderRadius: BorderRadius.circular(20),
      onTap: tap,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Icon(icon, color: color),
            CrmText(
              value,
              style: TextStyle(
                fontSize: 30,
                color: Theme.of(context).colorScheme.primary,
                fontWeight: FontWeight.bold,
              ),
            ),
            CrmText(label, style: const TextStyle(fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    ),
  );
}
