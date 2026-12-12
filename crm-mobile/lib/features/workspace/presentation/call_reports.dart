import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/language.dart';
import '../../../widgets/common.dart';
import '../../leads/presentation/call_note.dart';

class CallReportsScreen extends StatefulWidget {
  const CallReportsScreen({super.key, required this.api});
  final CrmApi api;
  @override
  State<CallReportsScreen> createState() => _CallReportsState();
}

class _CallReportsState extends State<CallReportsScreen> {
  Map<String, dynamic>? data;
  Object? error;
  DateTimeRange? range;
  String employee = '';
  int page = 1;
  String duration(dynamic value) {
    final seconds = (num.tryParse('$value') ?? 0).round();
    return '${seconds ~/ 3600}:${(seconds ~/ 60 % 60).toString().padLeft(2, '0')}:${(seconds % 60).toString().padLeft(2, '0')}';
  }

  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    final params = <String, String>{
      'page': '$page',
      if (employee.isNotEmpty) 'employee_id': employee,
      if (range != null)
        'from': range!.start.toIso8601String().substring(0, 10),
      if (range != null) 'to': range!.end.toIso8601String().substring(0, 10),
    };
    try {
      final result = await widget.api.get(
        '/call-reports?${Uri(queryParameters: params).query}',
      );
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
    final d = data;
    return Scaffold(
      appBar: AppBar(title: const CrmText('Call reports')),
      body: error != null
          ? ErrorView(error!, load)
          : d == null
          ? const LoadingView()
          : RefreshIndicator(
              onRefresh: load,
              child: ListView(
                padding: const EdgeInsets.all(20),
                children: [
                  OutlinedButton.icon(
                    icon: const Icon(Icons.date_range),
                    label: CrmText('${d['from']} to ${d['to']}'),
                    onPressed: () async {
                      final selected = await showDateRangePicker(
                        context: context,
                        firstDate: DateTime(2020),
                        lastDate: DateTime.now(),
                      );
                      if (selected != null) {
                        range = selected;
                        page = 1;
                        await load();
                      }
                    },
                  ),
                  DropdownButtonFormField<String>(
                    initialValue: employee,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Employee'),
                    items: [
                      const DropdownMenuItem(
                        value: '',
                        child: Text('All permitted employees'),
                      ),
                      for (final staff in jsonRecords(d['staff']))
                        DropdownMenuItem(
                          value: '${staff['id']}',
                          child: Text('${staff['name']}'),
                        ),
                    ],
                    onChanged: (v) {
                      employee = v ?? '';
                      page = 1;
                      load();
                    },
                  ),
                  const SizedBox(height: 16),
                  const CrmText(
                    'Attempts are dialler launches. Connections and talk time are confirmed by the employee.',
                  ),
                  for (final metric in const {
                    'attempted': 'Call attempts',
                    'connected': 'Connected (confirmed)',
                    'talk_seconds': 'Total talk time',
                    'average_seconds': 'Average duration',
                    'unconfirmed': 'Awaiting result',
                  }.entries)
                    Card(
                      child: ListTile(
                        title: CrmText(metric.value),
                        trailing: Text(
                          metric.key.endsWith('seconds')
                              ? duration(d['summary'][metric.key])
                              : '${d['summary'][metric.key]}',
                        ),
                      ),
                    ),
                  for (final person in jsonRecords(d['employees']))
                    Card(
                      child: ListTile(
                        title: Text('${person['name']}'),
                        subtitle: Text(
                          'Attempts: ${person['attempted']} · Connected: ${person['connected']}\nTalk: ${duration(person['talk_seconds'])} · Average: ${duration(person['average_seconds'])}',
                        ),
                      ),
                    ),
                  const CrmText('Call history'),
                  for (final call in jsonRecords(d['calls']['data']))
                    Card(
                      child: ListTile(
                        title: Text(
                          '${call['lead_name'] ?? 'Deleted lead'} · ${call['result'] ?? 'Unconfirmed'}',
                        ),
                        subtitle: Text(
                          '${call['employee_name']}\n${call['started_at']} · ${duration(call['duration_seconds'])}',
                        ),
                        onTap:
                            call['lead_id'] != null &&
                                call['completed_at'] == null &&
                                call['dial_status'] == 'DIALLED' &&
                                call['user_id'] ==
                                    widget.api.profile?['user']?['id']
                            ? () async {
                                await showFormDialog<String>(
                                  context: context,
                                  barrierDismissible: false,
                                  builder: (_) => CallNoteDialog(
                                    api: widget.api,
                                    leadId: call['lead_id'],
                                    callId: call['client_id'],
                                  ),
                                );
                                await load();
                              }
                            : null,
                      ),
                    ),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      TextButton(
                        onPressed: page > 1
                            ? () {
                                page--;
                                load();
                              }
                            : null,
                        child: const Text('Previous'),
                      ),
                      Text('Page $page'),
                      TextButton(
                        onPressed: page < d['calls']['last_page']
                            ? () {
                                page++;
                                load();
                              }
                            : null,
                        child: const Text('Next'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
    );
  }
}
