import 'package:flutter/material.dart';
import '../../../core/api.dart';
import '../../../core/language.dart';
import '../../../widgets/common.dart';

class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({
    super.key,
    required this.api,
    required this.server,
  });
  final CrmApi api;
  final String server;
  @override
  State<ForgotPasswordScreen> createState() => _ForgotState();
}

class _ForgotState extends State<ForgotPasswordScreen> {
  final email = TextEditingController();
  final form = GlobalKey<FormState>();
  bool busy = false;
  String? message;
  @override
  void dispose() {
    email.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const CrmText('Forgot password?')),
    body: Form(
      key: form,
      child: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          TextFormField(
            controller: email,
            keyboardType: TextInputType.emailAddress,
            decoration: InputDecoration(
              labelText: AppLanguage.translate('Email'),
            ),
            validator: (v) => v != null && v.contains('@')
                ? null
                : 'Enter your email address.',
          ),
          const SizedBox(height: 20),
          FilledButton(
            onPressed: busy
                ? null
                : () async {
                    if (!form.currentState!.validate()) return;
                    setState(() => busy = true);
                    try {
                      widget.api.baseUrl = CrmApi.normalizeUrl(widget.server);
                      final d = await widget.api.request(
                        'POST',
                        '/forgot-password',
                        body: {'email': email.text.trim()},
                      );
                      if (mounted) setState(() => message = d['message']);
                    } catch (e) {
                      if (context.mounted) showError(context, e);
                    } finally {
                      if (mounted) setState(() => busy = false);
                    }
                  },
            child: const CrmText('Send reset link'),
          ),
          if (message != null)
            Padding(
              padding: const EdgeInsets.only(top: 20),
              child: CrmText(message!),
            ),
        ],
      ),
    ),
  );
}
