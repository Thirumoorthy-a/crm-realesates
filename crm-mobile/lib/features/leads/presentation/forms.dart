import '../../../core/language.dart';
import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/alerts.dart';
import '../../../widgets/common.dart';

class VisitForm extends StatefulWidget {
  const VisitForm({super.key, required this.api, required this.leadId});
  final CrmApi api;
  final int leadId;
  @override
  State<VisitForm> createState() => _VisitFormState();
}

class _VisitFormState extends State<VisitForm> {
  List<dynamic>? projects;
  int? project;
  DateTime? due;
  bool busy = false;
  Object? error;
  final notes = TextEditingController();
  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    notes.dispose();
    super.dispose();
  }

  Future<void> load() async {
    try {
      final r = await widget.api.get('/projects');
      if (mounted) setState(() => projects = r['data'] as List);
    } catch (e) {
      if (mounted) setState(() => error = e);
    }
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
    if (project == null || due == null || !due!.isAfter(DateTime.now())) {
      showError(context, 'Choose a project and a future date/time.');
      return;
    }
    setState(() => busy = true);
    try {
      await widget.api.request(
        'POST',
        '/visits',
        body: {
          'lead_id': widget.leadId,
          'project_id': project,
          'scheduled_at': due!.toUtc().toIso8601String(),
          'notes': notes.text,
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
    appBar: AppBar(title: const CrmText('Schedule site visit')),
    body: error != null
        ? ErrorView(error!, load)
        : projects == null
        ? const LoadingView()
        : ListView(
            padding: const EdgeInsets.all(24),
            children: [
              if (projects!.isEmpty)
                const CrmText(
                  'No active projects are assigned to your team. Ask your administrator to map a project.',
                ),
              DropdownButtonFormField<int>(
                isExpanded: true,
                initialValue: project,
                decoration: InputDecoration(
                  labelText: AppLanguage.translate('Project'),
                ),
                items: projects!
                    .map(
                      (p) => DropdownMenuItem<int>(
                        value: p['id'],
                        child: CrmText(p['name']),
                      ),
                    )
                    .toList(),
                onChanged: (v) => setState(() => project = v),
              ),
              const SizedBox(height: 20),
              ListTile(
                leading: const Icon(Icons.calendar_month),
                title: CrmText(
                  due == null
                      ? 'Choose date and time'
                      : friendlyDate(due!.toIso8601String()),
                ),
                onTap: choose,
              ),
              const SizedBox(height: 20),
              TextField(
                controller: notes,
                maxLines: 4,
                decoration: InputDecoration(
                  labelText: AppLanguage.translate('Visit notes'),
                ),
              ),
              const SizedBox(height: 24),
              FilledButton(
                onPressed: busy ? null : save,
                child: CrmText(busy ? 'Saving...' : 'Schedule visit'),
              ),
            ],
          ),
  );
}

class NewLeadForm extends StatefulWidget {
  const NewLeadForm({super.key, required this.api});
  final CrmApi api;
  @override
  State<NewLeadForm> createState() => _NewLeadFormState();
}

class _NewLeadFormState extends State<NewLeadForm> {
  final form = GlobalKey<FormState>();
  final name = TextEditingController(),
      phone = TextEditingController(),
      email = TextEditingController(),
      notes = TextEditingController(),
      referrer = TextEditingController();
  String source = 'Other';
  int? assignee;
  List<dynamic> users = [];
  bool busy = false;
  bool get needsAssignee => [
    'admin',
    'super_admin',
    'receptionist',
  ].contains(widget.api.profile?['user']?['role']);
  @override
  void initState() {
    super.initState();
    if (widget.api.profile?['user']?['role'] == 'receptionist') {
      source = 'Walk-in';
    }
    if (needsAssignee) loadUsers();
  }

  Future<void> loadUsers() async {
    try {
      final r = await widget.api.get('/assignees');
      if (mounted) setState(() => users = r['data'] as List);
    } catch (e) {
      if (mounted) showError(context, e);
    }
  }

  @override
  void dispose() {
    name.dispose();
    phone.dispose();
    email.dispose();
    notes.dispose();
    referrer.dispose();
    super.dispose();
  }

  Future<void> save() async {
    if (!form.currentState!.validate()) return;
    setState(() => busy = true);
    try {
      final r = await widget.api.request(
        'POST',
        '/leads',
        body: {
          'name': name.text,
          'phone': phone.text,
          'email': email.text,
          'source': source,
          'inquiry': notes.text,
          if (needsAssignee) 'assignee_id': assignee,
          if (source == 'Referral') 'referrer_name': referrer.text,
        },
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: CrmText(
              r['repeat'] == true
                  ? 'Repeat enquiry recorded on the existing lead.'
                  : 'Lead added.',
            ),
          ),
        );
        Navigator.pop(context, r['id']);
      }
    } catch (e) {
      if (mounted) showError(context, e);
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const CrmText('Add lead')),
    body: Form(
      key: form,
      child: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          TextFormField(
            controller: name,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Customer name'),
            ),
            validator: (v) =>
                v?.trim().isNotEmpty == true ? null : 'Enter a name',
          ),
          const SizedBox(height: 16),
          TextFormField(
            controller: phone,
            keyboardType: TextInputType.phone,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Mobile number'),
            ),
            validator: (v) =>
                v?.trim().isNotEmpty == true ? null : 'Enter a phone number',
          ),
          const SizedBox(height: 16),
          TextFormField(
            controller: email,
            keyboardType: TextInputType.emailAddress,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Email (optional)'),
            ),
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            isExpanded: true,
            initialValue: source,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Source'),
            ),
            items:
                ((widget.api.profile?['user']?['role'] == 'receptionist'
                            ? ['Walk-in']
                            : widget.api.profile?['sources'] as List?) ??
                        ['Other'])
                    .map(
                      (s) => DropdownMenuItem(
                        value: s.toString(),
                        child: CrmText(s.toString()),
                      ),
                    )
                    .toList(),
            onChanged: (v) => setState(() => source = v!),
          ),
          if (source == 'Referral')
            Padding(
              padding: const EdgeInsets.only(top: 16),
              child: TextFormField(
                controller: referrer,
                decoration: InputDecoration(
                  labelText: AppLanguage.translate('Referrer name'),
                ),
                validator: (v) => v?.trim().isNotEmpty == true
                    ? null
                    : 'Enter the referrer name',
              ),
            ),
          if (needsAssignee)
            Padding(
              padding: const EdgeInsets.only(top: 16),
              child: DropdownButtonFormField<int>(
                isExpanded: true,
                initialValue: assignee,
                decoration: InputDecoration(
                  labelText: AppLanguage.translate('Assign to executive'),
                ),
                items: users
                    .map(
                      (u) => DropdownMenuItem<int>(
                        value: u['id'],
                        enabled: u['eligible'] != false,
                        child: CrmText(u['label'] ?? u['name']),
                      ),
                    )
                    .toList(),
                onChanged: (v) => setState(() => assignee = v),
                validator: (v) => v == null ? 'Choose an executive' : null,
              ),
            ),
          const SizedBox(height: 16),
          TextField(
            controller: notes,
            maxLines: 4,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Requirements / notes'),
            ),
          ),
          const SizedBox(height: 24),
          FilledButton(
            onPressed: busy ? null : save,
            child: CrmText(busy ? 'Saving...' : 'Save lead'),
          ),
        ],
      ),
    ),
  );
}
