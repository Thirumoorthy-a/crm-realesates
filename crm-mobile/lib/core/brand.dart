import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

class Brand {
  static const logoBackground = Colors.black;
  static const green = Color(0xff087c42);
  static const charcoal = Color(0xff101820);
  static const gold = Color(0xffd4af37);
  static final mode = ValueNotifier(ThemeMode.system);
  static Future<void> restore() async {
    final saved = (await SharedPreferences.getInstance()).getString(
      'theme_mode',
    );
    mode.value = ThemeMode.values.firstWhere(
      (v) => v.name == saved,
      orElse: () => ThemeMode.system,
    );
  }

  static Future<void> setMode(ThemeMode value) async {
    mode.value = value;
    await (await SharedPreferences.getInstance()).setString(
      'theme_mode',
      value.name,
    );
  }

  static ThemeData theme(Brightness brightness) {
    final dark = brightness == Brightness.dark;
    final scheme =
        ColorScheme.fromSeed(seedColor: green, brightness: brightness).copyWith(
          primary: dark ? const Color(0xff76d69e) : green,
          onPrimary: dark ? charcoal : Colors.white,
          secondary: dark ? gold : const Color(0xff705900),
          surface: dark ? const Color(0xff19232c) : Colors.white,
          onSurface: dark ? const Color(0xffedf3ef) : charcoal,
        );
    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: scheme,
      fontFamily: 'Roboto',
      scaffoldBackgroundColor: dark ? charcoal : const Color(0xfff5f7fa),
      appBarTheme: AppBarTheme(
        backgroundColor: dark ? charcoal : const Color(0xfff5f7fa),
        centerTitle: false,
        elevation: 0,
      ),
      cardTheme: CardThemeData(
        color: scheme.surface,
        elevation: 0,
        margin: const EdgeInsets.symmetric(vertical: 6),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(24),
          side: BorderSide(color: scheme.outlineVariant.withValues(alpha: .45)),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: scheme.surface,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(16),
          borderSide: BorderSide(color: scheme.outlineVariant),
        ),
        contentPadding: const EdgeInsets.all(16),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(48, 48),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
          ),
        ),
      ),
      iconButtonTheme: IconButtonThemeData(
        style: IconButton.styleFrom(minimumSize: const Size(48, 48)),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: scheme.surface,
        indicatorColor: scheme.primaryContainer,
      ),
    );
  }
}

class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, this.size = 96});
  final double size;
  @override
  Widget build(BuildContext context) => SizedBox.square(
    dimension: size,
    child: ClipRect(
      child: OverflowBox(
        maxWidth: size * 150 / 124,
        maxHeight: size * 150 / 124,
        child: Image.asset(
          'assets/brand/murugan-original.png',
          width: size * 150 / 124,
          height: size * 150 / 124,
          fit: BoxFit.contain,
          semanticLabel: 'Murugan Land Developers',
        ),
      ),
    ),
  );
}
