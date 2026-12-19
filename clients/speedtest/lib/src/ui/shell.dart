import 'package:material_ui/material_ui.dart';

import '../store.dart';
import '../theme.dart';
import 'common.dart';
import 'history_page.dart';
import 'settings_page.dart';
import 'speedtest_page.dart';

/// 外壳：宽屏左侧导航（Clash 式），窄屏底部导航
class Shell extends StatefulWidget {
  const Shell({super.key, required this.state});
  final AppState state;

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int tab = 0;

  static const _items = [
    (Icons.speed_rounded, '线路测速', '测速'),
    (Icons.insights_rounded, '测速记录', '记录'),
    (Icons.settings_outlined, '设置', '设置'),
  ];

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.state,
      builder: (context, _) => LayoutBuilder(builder: (context, c) {
        final compact = c.maxWidth < 760;
        final page = switch (tab) {
          0 => SpeedtestPage(state: widget.state, compact: compact),
          1 => HistoryPage(state: widget.state, compact: compact),
          _ => SettingsPage(state: widget.state, compact: compact),
        };
        return compact ? _mobile(context, page) : _desktop(context, page);
      }),
    );
  }

  Widget _desktop(BuildContext context, Widget page) {
    final pal = context.pal;
    final s = widget.state;
    final acc = s.account;
    return Scaffold(
      body: Row(children: [
        Container(
          width: 212,
          decoration: BoxDecoration(color: pal.side, border: Border(right: BorderSide(color: pal.line))),
          padding: const EdgeInsets.fromLTRB(12, 18, 12, 14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(8, 2, 8, 18),
              child: Row(children: [
                const BrandLogo(),
                const SizedBox(width: 10),
                Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('星屿测速', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: pal.text)),
                  Text('StarLink SpeedTest', style: TextStyle(fontSize: 11, color: pal.text3)),
                ]),
              ]),
            ),
            for (var i = 0; i < _items.length; i++)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Material(
                  color: tab == i ? pal.accentSoft : Colors.transparent,
                  borderRadius: BorderRadius.circular(9),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(9),
                    onTap: () => setState(() => tab = i),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9),
                      child: Row(children: [
                        Icon(_items[i].$1, size: 18, color: tab == i ? pal.accent : pal.text2),
                        const SizedBox(width: 10),
                        Text(_items[i].$2,
                            style: TextStyle(
                                fontSize: 13.5, color: tab == i ? pal.accent : pal.text2, fontWeight: tab == i ? FontWeight.w600 : FontWeight.w400)),
                      ]),
                    ),
                  ),
                ),
              ),
            const Spacer(),
            Panel(
              radius: 12,
              padding: const EdgeInsets.all(12),
              child: s.loggedIn
                  ? Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(acc?.email ?? '已登录',
                          maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: pal.text)),
                      const SizedBox(height: 4),
                      Text(acc?.planName ?? '暂无有效套餐', style: TextStyle(fontSize: 12, color: pal.text2)),
                      if (acc != null && acc.total > 0) ...[
                        const SizedBox(height: 8),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(3),
                          child: LinearProgressIndicator(
                              value: (acc.used / acc.total).clamp(0, 1).toDouble(), minHeight: 5, backgroundColor: pal.line, color: pal.accent),
                        ),
                        const SizedBox(height: 6),
                        Text('已用 ${fmtBytes(acc.used)} / ${fmtBytes(acc.total)}', style: TextStyle(fontSize: 11.5, color: pal.text2)),
                      ],
                    ])
                  : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('未登录', style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: pal.text)),
                      const SizedBox(height: 4),
                      Text('正在测全部线路', style: TextStyle(fontSize: 12, color: pal.text2)),
                      const SizedBox(height: 8),
                      SizedBox(
                        width: double.infinity,
                        child: OutlinedButton(onPressed: () => showLoginDialog(context, s), child: const Text('登录测我的套餐')),
                      ),
                    ]),
            ),
          ]),
        ),
        Expanded(child: page),
      ]),
    );
  }

  Widget _mobile(BuildContext context, Widget page) {
    final pal = context.pal;
    return Scaffold(
      appBar: AppBar(
        backgroundColor: pal.bg,
        surfaceTintColor: Colors.transparent,
        titleSpacing: 16,
        title: Row(children: [
          const BrandLogo(size: 30),
          const SizedBox(width: 10),
          Text(_items[tab].$2, style: TextStyle(fontSize: 21, fontWeight: FontWeight.w700, color: pal.text)),
        ]),
        actions: [
          if (tab == 0)
            IconButton(
              tooltip: widget.state.sortByLatency ? '按延迟排序' : '默认顺序',
              onPressed: widget.state.toggleSort,
              icon: Icon(Icons.swap_vert_rounded, color: pal.text2),
            ),
          const SizedBox(width: 6),
        ],
      ),
      body: page,
      bottomNavigationBar: NavigationBar(
        selectedIndex: tab,
        onDestinationSelected: (i) => setState(() => tab = i),
        backgroundColor: pal.side,
        indicatorColor: pal.accentSoft,
        height: 64,
        destinations: [for (final it in _items) NavigationDestination(icon: Icon(it.$1), label: it.$3)],
      ),
    );
  }
}
