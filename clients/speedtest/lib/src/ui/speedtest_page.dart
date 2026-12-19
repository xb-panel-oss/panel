import 'package:material_ui/material_ui.dart';

import '../models.dart';
import '../store.dart';
import '../theme.dart';
import 'common.dart';

const _lineTitle = {Line.premium: '精品线路', Line.normal: '普通线路'};
const _lineHint = {Line.premium: '晚高峰稳定流畅', Line.normal: '晚高峰可能卡顿'};

/// 线路测速页（电脑端：分组卡片网格；手机端：精品/普通切换 + 列表）
class SpeedtestPage extends StatefulWidget {
  const SpeedtestPage({super.key, required this.state, required this.compact});
  final AppState state;
  final bool compact;

  @override
  State<SpeedtestPage> createState() => _SpeedtestPageState();
}

class _SpeedtestPageState extends State<SpeedtestPage> {
  Line mobileLine = Line.premium;

  AppState get s => widget.state;

  @override
  Widget build(BuildContext context) {
    return widget.compact ? _mobile(context) : _desktop(context);
  }

  // ---------- 公共部分 ----------

  Widget _sourceSwitch(BuildContext context) {
    final pal = context.pal;
    if (!s.loggedIn || !s.probeAvailable) return const SizedBox.shrink();
    Widget seg(String label, NodeSource v) {
      final on = s.source == v;
      return Expanded(
        child: GestureDetector(
          onTap: () => s.switchSource(v),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            alignment: Alignment.center,
            padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 10),
            decoration: BoxDecoration(
              color: on ? pal.card : Colors.transparent,
              borderRadius: BorderRadius.circular(7),
              boxShadow: on ? const [BoxShadow(color: Color(0x1F000000), blurRadius: 3, offset: Offset(0, 1))] : null,
            ),
            child: Text(label,
                style: TextStyle(fontSize: 12.5, fontWeight: on ? FontWeight.w600 : FontWeight.w400, color: on ? pal.text : pal.text2)),
          ),
        ),
      );
    }

    return Container(
      width: 200,
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(color: pal.card2, borderRadius: BorderRadius.circular(9), border: Border.all(color: pal.line)),
      child: Row(children: [seg('我的套餐', NodeSource.user), seg('全部线路', NodeSource.probe)]),
    );
  }

  Widget _testAllButton(BuildContext context, {bool big = false}) {
    final pal = context.pal;
    final label = s.runningAll ? '测速中 ${s.done}/${s.total}' : '全部测速';
    final enabled = s.bundle != null && s.bundle!.nodes.isNotEmpty && !s.runningAll;
    return FilledButton.icon(
      onPressed: enabled ? s.testAll : null,
      style: FilledButton.styleFrom(
        backgroundColor: pal.accent,
        disabledBackgroundColor: pal.accent.withValues(alpha: s.runningAll ? 0.75 : 0.35),
        disabledForegroundColor: Colors.white,
        foregroundColor: Colors.white,
        padding: big ? const EdgeInsets.symmetric(horizontal: 22, vertical: 16) : const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(big ? 26 : 9)),
        elevation: big ? 3 : 0,
        shadowColor: pal.accent.withValues(alpha: 0.35),
      ),
      icon: Icon(Icons.bolt_rounded, size: big ? 20 : 17),
      label: Text(label, style: TextStyle(fontSize: big ? 14.5 : 13, fontWeight: FontWeight.w700)),
    );
  }

  Widget _sortChip(BuildContext context) {
    final pal = context.pal;
    return OutlinedButton.icon(
      onPressed: s.toggleSort,
      style: OutlinedButton.styleFrom(
        foregroundColor: pal.text2,
        side: BorderSide(color: pal.line),
        backgroundColor: pal.card,
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(9)),
      ),
      icon: const Icon(Icons.swap_vert_rounded, size: 16),
      label: Text(s.sortByLatency ? '按延迟' : '默认顺序', style: const TextStyle(fontSize: 12.5)),
    );
  }

  List<Widget> _banners() {
    final out = <Widget>[];
    final notice = s.config?.notice ?? '';
    if (s.error != null) out.add(Banner2(text: s.error!, error: true));
    if (notice.isNotEmpty) out.add(Banner2(text: notice));
    return out;
  }

  ({String name, int ms})? _fastest(Line line) {
    final n = s.bestOf(line);
    if (n == null) return null;
    return (name: n, ms: s.results[n]!);
  }

  Widget _stat(BuildContext context, String label, String value, {String? extra, Color? extraColor}) {
    final pal = context.pal;
    return Panel(
      radius: 12,
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: TextStyle(fontSize: 11.5, color: pal.text3)),
        const SizedBox(height: 6),
        Text.rich(
          TextSpan(children: [
            TextSpan(text: value, style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: pal.text)),
            if (extra != null)
              TextSpan(text: '  $extra', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: extraColor ?? pal.text3)),
          ]),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ]),
    );
  }

  List<Widget> _stats(BuildContext context, {required bool compact}) {
    final pal = context.pal;
    final nodes = s.bundle?.nodes ?? const <SpeedNode>[];
    final tested = nodes.where((n) => s.results[n.name] != null).toList();
    final ok = tested.where((n) => (s.results[n.name] ?? -1) > 0).length;
    Widget fast(Line l) {
      final f = _fastest(l);
      final node = f == null ? null : nodes.firstWhere((n) => n.name == f.name);
      return _stat(context, '最快${_lineTitle[l]}', node?.displayName ?? '—',
          extra: f == null ? null : '${f.ms} ms', extraColor: pal.latency(Latency.level(f?.ms)));
    }

    final hasPremium = nodes.any((n) => n.lines.contains(Line.premium));
    final hasNormal = nodes.any((n) => n.lines.contains(Line.normal));
    final timeout = tested.length - ok;
    if (compact) {
      return [
        fast(mobileLine),
        _stat(context, '可用节点', tested.isEmpty ? '—' : '$ok / ${tested.length}',
            extra: s.lastTestAt == null ? null : fmtTime(s.lastTestAt!)),
      ];
    }
    return [
      if (hasPremium) fast(Line.premium),
      if (hasNormal) fast(Line.normal),
      _stat(context, '可用节点', tested.isEmpty ? '—' : '$ok / ${tested.length}', extra: timeout > 0 ? '$timeout 个超时' : null),
      _stat(context, '上次测速', s.lastTestAt == null ? '还没测' : fmtTime(s.lastTestAt!),
          extra: s.source == NodeSource.probe ? '全部线路' : '我的套餐'),
    ];
  }

  // ---------- 电脑端 ----------

  Widget _desktop(BuildContext context) {
    final pal = context.pal;
    final lines = [Line.premium, Line.normal].where((l) => s.nodesOf(l).isNotEmpty).toList();
    return ListView(
      padding: const EdgeInsets.fromLTRB(26, 22, 26, 26),
      children: [
        Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('线路测速', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: pal.text, letterSpacing: -0.2)),
              const SizedBox(height: 4),
              Text('经每个节点真实访问测速地址，测的是你当前网络经入口、中转、出口到外网的完整延迟',
                  style: TextStyle(fontSize: 12.5, color: pal.text2)),
            ]),
          ),
          _sourceSwitch(context),
          const SizedBox(width: 10),
          _sortChip(context),
          const SizedBox(width: 10),
          _testAllButton(context),
        ]),
        const SizedBox(height: 14),
        if (s.runningAll)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(2),
              child: LinearProgressIndicator(value: s.total == 0 ? null : s.done / s.total, minHeight: 3, backgroundColor: pal.line, color: pal.accent),
            ),
          ),
        for (final b in _banners()) Padding(padding: const EdgeInsets.only(bottom: 12), child: b),
        if (s.loading && s.bundle == null)
          const Padding(padding: EdgeInsets.all(60), child: Center(child: CircularProgressIndicator()))
        else ...[
          LayoutBuilder(builder: (context, c) {
            final stats = _stats(context, compact: false);
            const gap = 12.0;
            final w = (c.maxWidth - gap * (stats.length - 1)) / stats.length;
            return Wrap(spacing: gap, runSpacing: gap, children: [for (final st in stats) SizedBox(width: w, child: st)]);
          }),
          const SizedBox(height: 16),
          for (final l in lines) ...[_group(context, l), const SizedBox(height: 16)],
          _legend(context),
        ],
      ],
    );
  }

  Widget _group(BuildContext context, Line line) {
    final pal = context.pal;
    final nodes = s.nodesOf(line);
    final best = s.bestOf(line);
    final collapsed = s.collapsed.contains(line);
    final groupBusy = nodes.any((n) => s.testing.contains(n.name));
    return Panel(
      padding: EdgeInsets.zero,
      child: Column(children: [
        InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: () => s.toggleCollapsed(line),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 10, 12),
            child: Row(children: [
              Text(_lineTitle[line]!, style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, color: pal.text)),
              const SizedBox(width: 10),
              Tag(line == Line.premium ? '精品' : '普通', premium: line == Line.premium),
              const SizedBox(width: 6),
              Tag('${nodes.length} 个节点'),
              const SizedBox(width: 12),
              Flexible(
                child: Wrap(spacing: 4, runSpacing: 4, children: [
                  for (final n in nodes)
                    Container(
                      width: 7,
                      height: 7,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color: s.testing.contains(n.name) ? pal.line : pal.latency(Latency.level(s.results[n.name])).withValues(alpha: s.results[n.name] == null ? 0.35 : 1),
                      ),
                    ),
                ]),
              ),
              const Spacer(),
              Text(_lineHint[line]!, style: TextStyle(fontSize: 12, color: pal.text3)),
              const SizedBox(width: 8),
              Tooltip(
                message: '测这一组',
                child: IconButton.filledTonal(
                  onPressed: groupBusy ? null : () => s.testGroup(line),
                  style: IconButton.styleFrom(backgroundColor: pal.accentSoft, foregroundColor: pal.accent, minimumSize: const Size(32, 32), fixedSize: const Size(32, 32), padding: EdgeInsets.zero),
                  icon: const Icon(Icons.bolt_rounded, size: 17),
                ),
              ),
              Icon(collapsed ? Icons.expand_more_rounded : Icons.expand_less_rounded, color: pal.text3, size: 20),
            ]),
          ),
        ),
        if (!collapsed)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: LayoutBuilder(builder: (context, c) {
              final cols = c.maxWidth > 1100 ? 4 : (c.maxWidth > 760 ? 3 : 2);
              const gap = 10.0;
              final w = (c.maxWidth - gap * (cols - 1)) / cols;
              return Wrap(spacing: gap, runSpacing: gap, children: [
                for (final n in nodes) SizedBox(width: w, child: _nodeCard(context, n, line, best == n.name)),
              ]);
            }),
          ),
      ]),
    );
  }

  Widget _nodeCard(BuildContext context, SpeedNode n, Line line, bool best) {
    final pal = context.pal;
    final testing = s.testing.contains(n.name);
    return Stack(clipBehavior: Clip.none, children: [
      Material(
        color: best ? pal.accentSoft : pal.card2,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(11),
          side: BorderSide(color: best ? pal.accent : pal.line, width: best ? 1.5 : 1),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(11),
          onTap: testing ? null : () => s.testOne(n.name),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 11, 12, 11),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                RegionBadge(node: n, size: 18),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(n.displayName,
                      maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600, color: pal.text)),
                ),
              ]),
              const SizedBox(height: 8),
              Row(children: [
                Expanded(child: Text(n.protocolLabel, style: TextStyle(fontSize: 11, color: pal.text3))),
                LatencyPill(ms: s.results[n.name], testing: testing),
              ]),
            ]),
          ),
        ),
      ),
      if (best)
        Positioned(
          top: -8,
          right: 10,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
            decoration: BoxDecoration(color: pal.good, borderRadius: BorderRadius.circular(10)),
            child: const Text('推荐', style: TextStyle(fontSize: 10.5, color: Colors.white, fontWeight: FontWeight.w700)),
          ),
        ),
    ]);
  }

  Widget _legend(BuildContext context) {
    final pal = context.pal;
    Widget item(Color c, String t) => Row(mainAxisSize: MainAxisSize.min, children: [
          Container(width: 8, height: 8, decoration: BoxDecoration(color: c, shape: BoxShape.circle)),
          const SizedBox(width: 5),
          Text(t, style: TextStyle(fontSize: 11.5, color: pal.text3)),
        ]);
    return Wrap(spacing: 16, runSpacing: 6, crossAxisAlignment: WrapCrossAlignment.center, children: [
      item(pal.good, '<250 ms 流畅'),
      item(pal.mid, '250–400 ms 良好'),
      item(pal.slow, '≥400 ms 偏慢'),
      item(pal.bad, '超时 / 不可用'),
      Text('点节点可单独重测 · 晚高峰（20–23 点）测更有参考价值', style: TextStyle(fontSize: 11.5, color: pal.text3)),
    ]);
  }

  // ---------- 手机端 ----------

  Widget _mobile(BuildContext context) {
    final pal = context.pal;
    final hasPremium = s.nodesOf(Line.premium).isNotEmpty;
    final hasNormal = s.nodesOf(Line.normal).isNotEmpty;
    if (!hasPremium && hasNormal) mobileLine = Line.normal;
    if (!hasNormal && hasPremium) mobileLine = Line.premium;
    final nodes = s.nodesOf(mobileLine);
    final best = s.bestOf(mobileLine);
    final stats = _stats(context, compact: true);

    Widget seg(Line l) {
      final on = mobileLine == l;
      return Expanded(
        child: GestureDetector(
          onTap: () => setState(() => mobileLine = l),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 160),
            alignment: Alignment.center,
            padding: const EdgeInsets.symmetric(vertical: 8),
            decoration: BoxDecoration(
              color: on ? pal.card : Colors.transparent,
              borderRadius: BorderRadius.circular(8),
              boxShadow: on ? const [BoxShadow(color: Color(0x1F000000), blurRadius: 3, offset: Offset(0, 1))] : null,
            ),
            child: Text('${_lineTitle[l]} ${s.nodesOf(l).length}',
                style: TextStyle(fontSize: 13, fontWeight: on ? FontWeight.w600 : FontWeight.w400, color: on ? pal.text : pal.text2)),
          ),
        ),
      );
    }

    return Stack(children: [
      RefreshIndicator(
        onRefresh: s.refresh,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 110),
          children: [
            if (s.loggedIn && s.probeAvailable) ...[
              Center(child: _sourceSwitch(context)),
              const SizedBox(height: 8),
            ],
            if (hasPremium && hasNormal)
              Container(
                padding: const EdgeInsets.all(3),
                decoration: BoxDecoration(color: pal.card2, borderRadius: BorderRadius.circular(10), border: Border.all(color: pal.line)),
                child: Row(children: [seg(Line.premium), seg(Line.normal)]),
              ),
            const SizedBox(height: 10),
            if (s.runningAll)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: LinearProgressIndicator(value: s.total == 0 ? null : s.done / s.total, minHeight: 3, backgroundColor: pal.line, color: pal.accent),
              ),
            Row(children: [Expanded(child: stats[0]), const SizedBox(width: 10), Expanded(child: stats[1])]),
            const SizedBox(height: 10),
            for (final b in _banners()) Padding(padding: const EdgeInsets.only(bottom: 10), child: b),
            if (s.bundle != null && nodes.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Banner2(
                    text: mobileLine == Line.premium
                        ? '精品线路走专线中转，晚高峰稳定流畅。延迟为经节点访问外网的真实耗时。'
                        : '普通线路晚高峰可能卡顿。延迟为经节点访问外网的真实耗时。'),
              ),
            if (s.loading && s.bundle == null)
              const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator())),
            for (final n in nodes)
              Padding(padding: const EdgeInsets.only(bottom: 8), child: _row(context, n, best == n.name)),
          ],
        ),
      ),
      Positioned(right: 18, bottom: 18, child: _testAllButton(context, big: true)),
    ]);
  }

  Widget _row(BuildContext context, SpeedNode n, bool best) {
    final pal = context.pal;
    final testing = s.testing.contains(n.name);
    return Material(
      color: pal.card,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: BorderSide(color: best ? pal.accent : pal.line, width: best ? 1.5 : 1),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: testing ? null : () => s.testOne(n.name),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
          child: Row(children: [
            RegionBadge(node: n, size: 24),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  Flexible(
                    child: Text(n.displayName,
                        maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600, color: pal.text)),
                  ),
                  if (best) ...[const SizedBox(width: 6), Tag('推荐', color: pal.good)],
                ]),
                const SizedBox(height: 3),
                Text(n.protocolLabel, style: TextStyle(fontSize: 11.5, color: pal.text3)),
              ]),
            ),
            LatencyPill(ms: s.results[n.name], testing: testing),
          ]),
        ),
      ),
    );
  }
}
