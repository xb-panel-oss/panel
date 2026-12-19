import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../models.dart';
import '../store.dart';
import '../theme.dart';
import 'common.dart';

/// 测速记录：最近每次「全部测速」的最快精品/普通延迟走势 + 列表
class HistoryPage extends StatelessWidget {
  const HistoryPage({super.key, required this.state, required this.compact});
  final AppState state;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    final runs = state.history;
    return ListView(
      padding: compact ? const EdgeInsets.fromLTRB(16, 4, 16, 24) : const EdgeInsets.fromLTRB(26, 22, 26, 26),
      children: [
        if (!compact) ...[
          Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('测速记录', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: pal.text)),
                const SizedBox(height: 4),
                Text('每次「全部测速」都会记一笔，只保存在这台设备上。多在不同时段测几次，对比更准。',
                    style: TextStyle(fontSize: 12.5, color: pal.text2)),
              ]),
            ),
            if (runs.isNotEmpty)
              TextButton.icon(
                onPressed: () => _confirmClear(context),
                icon: const Icon(Icons.delete_outline_rounded, size: 17),
                label: const Text('清空记录'),
                style: TextButton.styleFrom(foregroundColor: pal.text2),
              ),
          ]),
          const SizedBox(height: 16),
        ],
        if (runs.isEmpty)
          Panel(
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 40),
              child: Column(children: [
                Icon(Icons.insights_rounded, size: 40, color: pal.text3),
                const SizedBox(height: 10),
                Text('还没有测速记录', style: TextStyle(color: pal.text2, fontSize: 14)),
                const SizedBox(height: 4),
                Text('在「线路测速」点「全部测速」后会出现在这里', style: TextStyle(color: pal.text3, fontSize: 12)),
              ]),
            ),
          )
        else ...[
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Text('最快延迟走势', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: pal.text)),
                const Spacer(),
                _legendDot(pal.gold, '精品线路', pal),
                const SizedBox(width: 12),
                _legendDot(pal.accent, '普通线路', pal),
              ]),
              const SizedBox(height: 12),
              SizedBox(height: compact ? 150 : 190, child: _TrendChart(runs: runs.take(20).toList().reversed.toList(), pal: pal)),
            ]),
          ),
          const SizedBox(height: 14),
          for (final r in runs) Padding(padding: const EdgeInsets.only(bottom: 8), child: _runRow(context, r)),
          if (compact)
            Center(
              child: TextButton(onPressed: () => _confirmClear(context), child: Text('清空记录', style: TextStyle(color: pal.text3))),
            ),
        ],
      ],
    );
  }

  Widget _legendDot(Color c, String t, Palette pal) => Row(mainAxisSize: MainAxisSize.min, children: [
        Container(width: 10, height: 3, decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(2))),
        const SizedBox(width: 5),
        Text(t, style: TextStyle(fontSize: 11.5, color: pal.text3)),
      ]);

  Widget _runRow(BuildContext context, HistoryRun r) {
    final pal = context.pal;
    final p = r.bestOf(Line.premium);
    final n = r.bestOf(Line.normal);
    Widget cell(String label, int? ms) => Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: TextStyle(fontSize: 11, color: pal.text3)),
            const SizedBox(height: 3),
            ms == null ? Text('—', style: TextStyle(color: pal.text3)) : LatencyPill(ms: ms),
          ]),
        );
    return Panel(
      radius: 12,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Row(children: [
        SizedBox(
          width: compact ? 96 : 150,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(fmtDateTime(r.at), style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: pal.text)),
            const SizedBox(height: 3),
            Text(r.source == 'user' ? '我的套餐' : '全部线路', style: TextStyle(fontSize: 11, color: pal.text3)),
          ]),
        ),
        cell('最快精品', p),
        cell('最快普通', n),
        Text('${r.okCount}/${r.results.length} 可用', style: TextStyle(fontSize: 12, color: pal.text2)),
      ]),
    );
  }

  Future<void> _confirmClear(BuildContext context) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('清空测速记录？'),
        content: const Text('只删除这台设备上的记录，不能恢复。'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('取消')),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('清空')),
        ],
      ),
    );
    if (ok == true) await state.clearHistory();
  }
}

class _TrendChart extends StatelessWidget {
  const _TrendChart({required this.runs, required this.pal});
  final List<HistoryRun> runs;
  final Palette pal;

  @override
  Widget build(BuildContext context) =>
      CustomPaint(painter: _TrendPainter(runs, pal, DefaultTextStyle.of(context).style), size: Size.infinite);
}

class _TrendPainter extends CustomPainter {
  _TrendPainter(this.runs, this.pal, this.base);
  final List<HistoryRun> runs;
  final Palette pal;
  final TextStyle base;

  @override
  void paint(Canvas canvas, Size size) {
    const left = 40.0, bottom = 20.0, top = 6.0;
    final w = size.width - left - 8;
    final h = size.height - bottom - top;
    final values = <int>[
      for (final r in runs) ...[r.bestOf(Line.premium) ?? 0, r.bestOf(Line.normal) ?? 0]
    ].where((v) => v > 0);
    final maxV = values.isEmpty ? 300 : math.max(100, (values.reduce(math.max) * 1.2 / 50).ceil() * 50);

    final grid = Paint()
      ..color = pal.line
      ..strokeWidth = 1;
    final tp = TextPainter(textDirection: TextDirection.ltr);
    for (var i = 0; i <= 3; i++) {
      final y = top + h - h * i / 3;
      canvas.drawLine(Offset(left, y), Offset(left + w, y), grid);
      tp.text = TextSpan(text: '${(maxV * i / 3).round()}', style: base.copyWith(fontSize: 10, color: pal.text3));
      tp.layout();
      tp.paint(canvas, Offset(left - tp.width - 6, y - tp.height / 2));
    }
    if (runs.isEmpty) return;
    double x(int i) => runs.length == 1 ? left + w / 2 : left + w * i / (runs.length - 1);
    double y(int v) => top + h - h * v / maxV;

    void series(Line line, Color c) {
      final path = Path();
      var started = false;
      final dot = Paint()..color = c;
      for (var i = 0; i < runs.length; i++) {
        final v = runs[i].bestOf(line);
        if (v == null) continue;
        final o = Offset(x(i), y(v));
        if (!started) {
          path.moveTo(o.dx, o.dy);
          started = true;
        } else {
          path.lineTo(o.dx, o.dy);
        }
        canvas.drawCircle(o, 3, dot);
      }
      canvas.drawPath(
          path,
          Paint()
            ..color = c
            ..style = PaintingStyle.stroke
            ..strokeWidth = 2
            ..strokeJoin = StrokeJoin.round);
    }

    series(Line.normal, pal.accent);
    series(Line.premium, pal.gold);

    // 横轴：首尾时间
    for (final i in {0, runs.length - 1}) {
      tp.text = TextSpan(text: fmtTime(runs[i].at), style: base.copyWith(fontSize: 10, color: pal.text3));
      tp.layout();
      final dx = (x(i) - tp.width / 2).clamp(left, left + w - tp.width);
      tp.paint(canvas, Offset(dx, top + h + 5));
    }
  }

  @override
  bool shouldRepaint(covariant _TrendPainter old) => old.runs != runs || old.pal != pal;
}
