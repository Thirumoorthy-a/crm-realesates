import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/language.dart';
import '../../sync/data/offline_store.dart';

class CallNoteDialog extends StatefulWidget {
  const CallNoteDialog({
    super.key,
    required this.api,
    required this.leadId,
    this.callId,
  });
  final CrmApi api;
  final int leadId;
  final String? callId;
  @override
  State<CallNoteDialog> createState() => _CallNoteState();
}

class _CallNoteState extends State<CallNoteDialog> {
  final form = GlobalKey<FormState>();
  final notes = TextEditingController();
  final seconds = TextEditingController();
  String callResult = 'NO_ANSWER';
  String outcome = 'Interested',
      requestKey = OfflineStore.key(),
      lastPayload = '';
  String? error;
  bool busy = false;
  @override
  void dispose() {
    notes.dispose();
    seconds.dispose();
    super.dispose();
  }

  Future<void> save() async {
    if (busy || !form.currentState!.validate()) return;
    final text = notes.text.trim(),
        payload =
            '$outcome\u0000${notes.text.trim()}\u0000$callResult\u0000${seconds.text}';
    if (payload != lastPayload) {
      requestKey = OfflineStore.key();
      lastPayload = payload;
    }
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final response = await widget.api.request(
        widget.callId == null ? 'POST' : 'PATCH',
        widget.callId == null
            ? '/leads/${widget.leadId}/notes'
            : '/leads/${widget.leadId}/calls/${widget.callId}',
        body: {
          'remarks': text,
          'outcome': outcome,
          if (widget.callId != null) ...{
            'result': callResult,
            'duration_seconds': callResult == 'CONNECTED'
                ? int.tryParse(seconds.text)
                : 0,
          },
        },
        requestKey: requestKey,
      );
      if (response['queued'] != true && response['saved'] != true) {
        throw ApiException(
          'The note was not confirmed by the CRM. Please retry.',
        );
      }
      if (mounted) {
        Navigator.pop(context, response['queued'] == true ? 'queued' : 'saved');
      }
    } catch (e) {
      if (mounted) {
        setState(
          () => error = e is ApiException && e.status < 500
              ? e.toString()
              : 'Unable to save this note. Your text is kept. Please try again.',
        );
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: !busy,
    child: AlertDialog(
      title: const CrmText('Record call note'),
      content: SingleChildScrollView(
        child: Form(
          key: form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (widget.callId != null) ...[
                const CrmText(
                  'Confirm the actual call result. Dialler time is not talk time.',
                ),
                DropdownButtonFormField<String>(
                  initialValue: callResult,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Call result'),
                  items: const [
                    DropdownMenuItem(
                      value: 'CONNECTED',
                      child: Text('Connected'),
                    ),
                    DropdownMenuItem(
                      value: 'NO_ANSWER',
                      child: Text('No answer'),
                    ),
                    DropdownMenuItem(value: 'BUSY', child: Text('Busy')),
                    DropdownMenuItem(
                      value: 'CANCELLED',
                      child: Text('Cancelled / did not call'),
                    ),
                    DropdownMenuItem(
                      value: 'WRONG_NUMBER',
                      child: Text('Wrong number'),
                    ),
                  ],
                  onChanged: busy
                      ? null
                      : (v) => setState(() => callResult = v!),
                ),
                if (callResult == 'CONNECTED')
                  TextFormField(
                    controller: seconds,
                    enabled: !busy,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(
                      labelText: 'Talk duration (seconds)',
                    ),
                    validator: (v) {
                      final n = int.tryParse(v ?? '');
                      return n == null || n < 0 || n > 86400
                          ? 'Enter seconds from 0 to 86400'
                          : null;
                    },
                  ),
              ],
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
                          (v) => DropdownMenuItem(value: v, child: CrmText(v)),
                        )
                        .toList(),
                onChanged: busy ? null : (v) => setState(() => outcome = v!),
              ),
              TextFormField(
                controller: notes,
                minLines: 3,
                maxLines: 5,
                maxLength: 5000,
                enabled: !busy,
                decoration: InputDecoration(
                  labelText: AppLanguage.translate('Call notes'),
                ),
                validator: (v) =>
                    v == null || v.trim().isEmpty ? 'Enter a call note' : null,
              ),
              if (error != null)
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: Semantics(
                    liveRegion: true,
                    child: CrmText(
                      error!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: busy ? null : () => Navigator.pop(context),
          child: const CrmText('Cancel'),
        ),
        FilledButton(
          onPressed: busy ? null : save,
          child: CrmText(busy ? 'Saving...' : 'Save'),
        ),
      ],
    ),
  );
}
