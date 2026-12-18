import '../core/language.dart';
import 'package:flutter/material.dart';
import '../core/api.dart';

/// Keep form controllers alive through the dialog's closing animation.
/// Navigator.pop resolves before the route's widgets have been unmounted.
Future<T?> showFormDialog<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool barrierDismissible = true,
}) async {
  final navigator = Navigator.of(context, rootNavigator: true);
  final route = DialogRoute<T>(
    context: context,
    builder: builder,
    barrierDismissible: barrierDismissible,
    themes: InheritedTheme.capture(from: context, to: navigator.context),
  );
  final result = await navigator.push(route);
  await route.completed;
  return result;
}

class LoadingView extends StatelessWidget {
  const LoadingView({super.key});
  @override
  Widget build(BuildContext context) => Center(
    child: Semantics(
      label: 'Loading CRM records',
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 480),
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const LinearProgressIndicator(),
              const SizedBox(height: 16),
              for (int i = 0; i < 3; i++)
                Container(
                  height: 72,
                  margin: const EdgeInsets.only(bottom: 12),
                  decoration: BoxDecoration(
                    color: Theme.of(
                      context,
                    ).colorScheme.surfaceContainerHighest,
                    borderRadius: BorderRadius.circular(16),
                  ),
                ),
            ],
          ),
        ),
      ),
    ),
  );
}

class ErrorView extends StatelessWidget {
  const ErrorView(this.error, this.retry, {super.key});
  final Object error;
  final VoidCallback retry;
  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(
            Icons.cloud_off_rounded,
            size: 48,
            color: Color(0xff087c42),
          ),
          const SizedBox(height: 16),
          CrmText(error.toString(), textAlign: TextAlign.center),
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: retry,
            icon: const Icon(Icons.refresh),
            label: const CrmText('Try again'),
          ),
        ],
      ),
    ),
  );
}

void showError(BuildContext context, Object error) {
  ScaffoldMessenger.of(context)
    ..clearSnackBars()
    ..showSnackBar(SnackBar(content: CrmText(error.toString())));
}

Future<bool> confirm(
  BuildContext context,
  String title,
  String message,
) async =>
    await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: CrmText(title),
        content: CrmText(message),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const CrmText('Keep'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const CrmText('Confirm'),
          ),
        ],
      ),
    ) ??
    false;

class PagedList extends StatefulWidget {
  const PagedList({
    super.key,
    required this.api,
    required this.path,
    required this.itemBuilder,
    this.onLoaded,
    this.empty = 'Nothing here yet.',
  });
  final CrmApi api;
  final String path;
  final Widget Function(BuildContext, Map<String, dynamic>, VoidCallback)
  itemBuilder;
  final String empty;
  final VoidCallback? onLoaded;
  @override
  State<PagedList> createState() => _PagedListState();
}

class _PagedListState extends State<PagedList> {
  List<Map<String, dynamic>> items = [];
  Object? error;
  bool loading = true, more = false, loadingMore = false;
  int page = 1;
  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void didUpdateWidget(covariant PagedList old) {
    super.didUpdateWidget(old);
    if (old.path != widget.path) load();
  }

  Future<void> load({bool append = false}) async {
    if (append && loadingMore) return;
    setState(() {
      error = null;
      if (append) {
        loadingMore = true;
      } else {
        loading = true;
        page = 1;
      }
    });
    try {
      final result = await widget.api.get(
        '${widget.path}${widget.path.contains('?') ? '&' : '?'}page=$page',
      );
      if (!mounted) return;
      setState(() {
        final rows = jsonRecords(result['data']);
        items = append ? [...items, ...rows] : rows;
        more = result['next_page_url'] != null;
        loading = false;
        loadingMore = false;
      });
      if (!append) widget.onLoaded?.call();
    } catch (e) {
      if (mounted) {
        setState(() {
          error = e;
          loading = false;
          loadingMore = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (loading) return const LoadingView();
    if (error != null && !loadingMore) return ErrorView(error!, () => load());
    return RefreshIndicator(
      onRefresh: () => load(),
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 90),
        physics: const AlwaysScrollableScrollPhysics(),
        itemCount: items.isEmpty ? 1 : items.length + (more ? 1 : 0),
        itemBuilder: (ctx, index) {
          if (items.isEmpty) {
            return Padding(
              padding: const EdgeInsets.all(40),
              child: CrmText(widget.empty, textAlign: TextAlign.center),
            );
          }
          if (index == items.length) {
            return TextButton(
              onPressed: loadingMore
                  ? null
                  : () {
                      page++;
                      load(append: true);
                    },
              child: CrmText(loadingMore ? 'Loading...' : 'Load more'),
            );
          }
          return widget.itemBuilder(ctx, items[index], () => load());
        },
      ),
    );
  }
}

class StatusPill extends StatelessWidget {
  const StatusPill(
    this.text, {
    super.key,
    this.color = const Color(0xff087c42),
  });
  final String text;
  final Color color;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
    decoration: BoxDecoration(
      color: color.withValues(alpha: .10),
      borderRadius: BorderRadius.circular(20),
    ),
    child: CrmText(
      text,
      style: TextStyle(
        color: Theme.of(context).brightness == Brightness.dark
            ? Color.lerp(color, Colors.white, .60)
            : color,
        fontWeight: FontWeight.w600,
        fontSize: 12,
      ),
    ),
  );
}

class DetailLine extends StatelessWidget {
  const DetailLine(this.label, this.value, {super.key});
  final String label;
  final dynamic value;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 6),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 110,
          child: CrmText(
            label,
            style: TextStyle(
              color: Theme.of(context).colorScheme.onSurfaceVariant,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value?.toString().isNotEmpty == true
                ? value.toString()
                : 'Not recorded',
          ),
        ),
      ],
    ),
  );
}
