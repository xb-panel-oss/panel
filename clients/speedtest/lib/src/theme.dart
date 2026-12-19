import 'package:material_ui/material_ui.dart';

import 'models.dart';

/// 星屿配色（和商城前台一致的 iOS 蓝），浅色/深色两套
@immutable
class Palette extends ThemeExtension<Palette> {
  const Palette({
    required this.bg,
    required this.side,
    required this.card,
    required this.card2,
    required this.line,
    required this.text,
    required this.text2,
    required this.text3,
    required this.accent,
    required this.accentSoft,
    required this.good,
    required this.mid,
    required this.slow,
    required this.bad,
    required this.gold,
  });

  final Color bg, side, card, card2, line, text, text2, text3, accent, accentSoft, good, mid, slow, bad, gold;

  static const light = Palette(
    bg: Color(0xFFF2F3F7),
    side: Color(0xFFFFFFFF),
    card: Color(0xFFFFFFFF),
    card2: Color(0xFFF7F8FB),
    line: Color(0xFFE6E8EF),
    text: Color(0xFF111827),
    text2: Color(0xFF6B7280),
    text3: Color(0xFF9CA3AF),
    accent: Color(0xFF007AFF),
    accentSoft: Color(0x1A007AFF),
    good: Color(0xFF16A34A),
    mid: Color(0xFF2563EB),
    slow: Color(0xFFEA580C),
    bad: Color(0xFFDC2626),
    gold: Color(0xFFB7791F),
  );

  static const dark = Palette(
    bg: Color(0xFF0D0F14),
    side: Color(0xFF12151C),
    card: Color(0xFF171B23),
    card2: Color(0xFF1C212B),
    line: Color(0xFF262C38),
    text: Color(0xFFE8EBF2),
    text2: Color(0xFF9AA3B5),
    text3: Color(0xFF667085),
    accent: Color(0xFF3D8BFF),
    accentSoft: Color(0x293D8BFF),
    good: Color(0xFF34D399),
    mid: Color(0xFF60A5FA),
    slow: Color(0xFFFB923C),
    bad: Color(0xFFF87171),
    gold: Color(0xFFF6C453),
  );

  Color latency(LatencyLevel l) => switch (l) {
        LatencyLevel.good => good,
        LatencyLevel.mid => mid,
        LatencyLevel.slow => slow,
        LatencyLevel.bad => bad,
        LatencyLevel.none => text3,
      };

  @override
  Palette copyWith() => this;

  @override
  Palette lerp(ThemeExtension<Palette>? other, double t) => t < 0.5 ? this : (other as Palette? ?? this);
}

extension PaletteOf on BuildContext {
  Palette get pal => Theme.of(this).extension<Palette>()!;
}

ThemeData buildTheme(Brightness b, {String? fontFamily, List<String>? fontFallback}) {
  final pal = b == Brightness.dark ? Palette.dark : Palette.light;
  final base = ThemeData(
    brightness: b,
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(seedColor: pal.accent, brightness: b, primary: pal.accent, surface: pal.card),
    scaffoldBackgroundColor: pal.bg,
    fontFamily: fontFamily,
    fontFamilyFallback: fontFallback ?? const ['PingFang SC', 'Microsoft YaHei', 'Noto Sans CJK SC', 'WenQuanYi Zen Hei', 'Noto Color Emoji'],
    dividerColor: pal.line,
    splashFactory: InkRipple.splashFactory,
  );
  return base.copyWith(
    extensions: [pal],
    textTheme: base.textTheme.apply(bodyColor: pal.text, displayColor: pal.text),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: pal.card2,
      isDense: true,
      contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: BorderSide(color: pal.line)),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: BorderSide(color: pal.line)),
      focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: BorderSide(color: pal.accent, width: 1.5)),
    ),
  );
}
