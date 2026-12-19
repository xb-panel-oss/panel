import 'package:material_ui/material_ui.dart';

import '../models.dart';
import '../theme.dart';

/// 星屿 logo：品牌 logo 图片（assets/brand/logo-blue-256.png，蓝底圆角方块）
class BrandLogo extends StatelessWidget {
  const BrandLogo({super.key, this.size = 34});
  final double size;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(size * 0.26);
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        borderRadius: radius,
        boxShadow: [BoxShadow(color: const Color(0xFF0A3FE0).withValues(alpha: 0.3), blurRadius: 12, offset: const Offset(0, 4))],
      ),
      child: ClipRRect(
        borderRadius: radius,
        child: Image.asset('assets/brand/logo-blue-256.png', width: size, height: size, fit: BoxFit.cover, filterQuality: FilterQuality.medium),
      ),
    );
  }
}

/// 延迟胶囊（同 Clash Verge Rev）：绿 <250 / 蓝 <400 / 橙 ≥400 / 红 超时
class LatencyPill extends StatelessWidget {
  const LatencyPill({super.key, required this.ms, this.testing = false});
  final int? ms;
  final bool testing;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    if (testing) {
      return Row(mainAxisSize: MainAxisSize.min, children: [
        SizedBox(width: 11, height: 11, child: CircularProgressIndicator(strokeWidth: 2, color: pal.accent, backgroundColor: pal.line)),
        const SizedBox(width: 5),
        Text('测速中', style: TextStyle(fontSize: 12, color: pal.text3)),
      ]);
    }
    final c = pal.latency(Latency.level(ms));
    if (ms == null) {
      return Text('未测', style: TextStyle(fontSize: 12, color: pal.text3));
    }
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(color: c.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(6)),
      child: Text(
        Latency.text(ms),
        style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: c, fontFeatures: const [FontFeature.tabularFigures()]),
      ),
    );
  }
}

/// 地区徽标（HK / JP / US），代替 Windows 上不显示的国旗表情
class RegionBadge extends StatelessWidget {
  const RegionBadge({super.key, required this.node, this.size = 22});
  final SpeedNode node;
  final double size;

  static const _colors = {
    'HK': Color(0xFFE5484D),
    'JP': Color(0xFFD6409F),
    'US': Color(0xFF3E63DD),
    'SG': Color(0xFFF76808),
    'TW': Color(0xFF12A594),
    'KR': Color(0xFF8E4EC6),
    'GB': Color(0xFF0090FF),
    'DE': Color(0xFF6E56CF),
  };

  @override
  Widget build(BuildContext context) {
    final b = node.badge;
    final c = _colors[b] ?? context.pal.text3;
    return Container(
      width: size + 6,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: c.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(6)),
      child: Text(b, style: TextStyle(fontSize: size * 0.48, fontWeight: FontWeight.w800, color: c, letterSpacing: 0.2)),
    );
  }
}

class Tag extends StatelessWidget {
  const Tag(this.text, {super.key, this.premium = false, this.color});
  final String text;
  final bool premium;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    final fg = color ?? (premium ? pal.gold : pal.text2);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
        color: premium ? pal.gold.withValues(alpha: 0.14) : (color != null ? color!.withValues(alpha: 0.12) : pal.card2),
        borderRadius: BorderRadius.circular(5),
        border: Border.all(color: premium ? pal.gold.withValues(alpha: 0.35) : (color ?? pal.line).withValues(alpha: color != null ? 0.5 : 1)),
      ),
      child: Text(text, style: TextStyle(fontSize: 11, color: fg, height: 1.3)),
    );
  }
}

/// 卡片容器
class Panel extends StatelessWidget {
  const Panel({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.radius = 14});
  final Widget child;
  final EdgeInsetsGeometry padding;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    return Container(
      padding: padding,
      decoration: BoxDecoration(
        color: pal.card,
        borderRadius: BorderRadius.circular(radius),
        border: Border.all(color: pal.line),
        boxShadow: Theme.of(context).brightness == Brightness.light
            ? const [BoxShadow(color: Color(0x0F101828), blurRadius: 3, offset: Offset(0, 1))]
            : null,
      ),
      child: child,
    );
  }
}

class Banner2 extends StatelessWidget {
  const Banner2({super.key, required this.text, this.error = false, this.action});
  final String text;
  final bool error;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    final c = error ? pal.bad : pal.accent;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
      decoration: BoxDecoration(color: c.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(10)),
      child: Row(children: [
        Icon(error ? Icons.error_outline_rounded : Icons.info_outline_rounded, size: 17, color: c),
        const SizedBox(width: 8),
        Expanded(child: Text(text, style: TextStyle(fontSize: 12.5, color: c, height: 1.45))),
        ?action,
      ]),
    );
  }
}

String fmtTime(DateTime t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

String fmtDateTime(DateTime t) =>
    '${t.month}月${t.day}日 ${fmtTime(t)}';

String fmtBytes(int b) {
  if (b <= 0) return '0 GB';
  final gb = b / 1073741824;
  return gb >= 100 ? '${gb.toStringAsFixed(0)} GB' : '${gb.toStringAsFixed(1)} GB';
}
