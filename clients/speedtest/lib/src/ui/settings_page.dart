import 'package:material_ui/material_ui.dart';

import '../panel_api.dart';
import '../store.dart';
import '../theme.dart';
import 'common.dart';

const kAppVersion = String.fromEnvironment('APP_VERSION', defaultValue: '1.0.1');
const kCoreVersion = String.fromEnvironment('CORE_VERSION', defaultValue: 'v1.19.35');

/// 设置：账号登录、外观、服务器地址、关于
class SettingsPage extends StatelessWidget {
  const SettingsPage({super.key, required this.state, required this.compact});
  final AppState state;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final pal = context.pal;
    final s = state;
    Widget section(String title, List<Widget> children) => Padding(
          padding: const EdgeInsets.only(bottom: 14),
          child: Panel(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title, style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: pal.text)),
              const SizedBox(height: 10),
              ...children,
            ]),
          ),
        );

    final acc = s.account;
    return ListView(
      padding: compact ? const EdgeInsets.fromLTRB(16, 4, 16, 24) : const EdgeInsets.fromLTRB(26, 22, 26, 26),
      children: [
        if (!compact) ...[
          Text('设置', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: pal.text)),
          const SizedBox(height: 16),
        ],
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 640),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            section('账号', [
              if (s.loggedIn) ...[
                Text(acc?.email ?? '已登录', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: pal.text)),
                const SizedBox(height: 4),
                Text(
                  acc?.planName == null
                      ? '暂无有效套餐'
                      : '${acc!.planName} · 已用 ${fmtBytes(acc.used)} / ${fmtBytes(acc.total)}'
                          '${acc.expiredAt == null ? '' : ' · ${acc.expiredAt!.year}-${acc.expiredAt!.month}-${acc.expiredAt!.day} 到期'}',
                  style: TextStyle(fontSize: 12.5, color: pal.text2),
                ),
                const SizedBox(height: 10),
                Align(
                  alignment: Alignment.centerLeft,
                  child: OutlinedButton(onPressed: s.logout, child: const Text('退出登录')),
                ),
              ] else ...[
                Text('登录后可以测你套餐里的线路。没买套餐也可以直接测「全部线路」。',
                    style: TextStyle(fontSize: 12.5, color: pal.text2, height: 1.5)),
                const SizedBox(height: 10),
                Align(
                  alignment: Alignment.centerLeft,
                  child: FilledButton(onPressed: () => showLoginDialog(context, s), child: const Text('登录账号')),
                ),
              ],
            ]),
            section('外观', [
              SegmentedButton<ThemeMode>(
                segments: const [
                  ButtonSegment(value: ThemeMode.system, label: Text('跟随系统')),
                  ButtonSegment(value: ThemeMode.light, label: Text('浅色')),
                  ButtonSegment(value: ThemeMode.dark, label: Text('深色')),
                ],
                selected: {s.themeMode},
                showSelectedIcon: false,
                onSelectionChanged: (v) => s.setThemeMode(v.first),
              ),
            ]),
            section('服务器', [
              Text(s.panelUrl.isEmpty ? '未设置' : s.panelUrl, style: TextStyle(fontSize: 13, color: pal.text)),
              const SizedBox(height: 4),
              Text('一般不用改。官网域名变更时按客服给的新地址填写。', style: TextStyle(fontSize: 12, color: pal.text3)),
              const SizedBox(height: 10),
              Align(
                alignment: Alignment.centerLeft,
                child: OutlinedButton(onPressed: () => _editUrl(context), child: const Text('修改地址')),
              ),
            ]),
            section('关于', [
              Text('星屿测速 $kAppVersion', style: TextStyle(fontSize: 13, color: pal.text)),
              const SizedBox(height: 6),
              Text(
                '测速内核：mihomo $kCoreVersion（GPL-3.0 开源，源码 github.com/MetaCubeX/mihomo）。\n'
                '本软件只用于测速：不开代理端口、不修改系统代理和网络设置，测完自动关闭内核。',
                style: TextStyle(fontSize: 12, color: pal.text2, height: 1.55),
              ),
            ]),
          ]),
        ),
      ],
    );
  }

  Future<void> _editUrl(BuildContext context) async {
    final c = TextEditingController(text: state.panelUrl);
    final v = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('服务器地址'),
        content: SizedBox(
          width: 360,
          child: TextField(controller: c, decoration: const InputDecoration(hintText: 'https://'), autofocus: true),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('取消')),
          FilledButton(onPressed: () => Navigator.pop(ctx, c.text.trim()), child: const Text('保存')),
        ],
      ),
    );
    if (v == null) return;
    if (!RegExp(r'^https?://[^\s/]+').hasMatch(v)) {
      if (context.mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('地址要以 https:// 开头')));
      }
      return;
    }
    await state.setPanelUrl(v);
  }
}

Future<void> showLoginDialog(BuildContext context, AppState state) async {
  final email = TextEditingController();
  final pw = TextEditingController();
  String? err;
  var busy = false;
  await showDialog<void>(
    context: context,
    builder: (ctx) => StatefulBuilder(builder: (ctx, setD) {
      Future<void> submit() async {
        if (email.text.trim().isEmpty || pw.text.isEmpty) {
          setD(() => err = '请填写邮箱和密码');
          return;
        }
        setD(() {
          busy = true;
          err = null;
        });
        try {
          await state.login(email.text.trim(), pw.text);
          if (ctx.mounted) Navigator.pop(ctx);
        } on ApiException catch (e) {
          setD(() => err = e.message);
        } finally {
          if (ctx.mounted) setD(() => busy = false);
        }
      }

      final pal = ctx.pal;
      return AlertDialog(
        title: Row(children: [const BrandLogo(size: 28), const SizedBox(width: 10), const Text('登录星屿账号')]),
        content: SizedBox(
          width: 340,
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text('和官网同一个账号', style: TextStyle(fontSize: 12.5, color: pal.text2)),
            const SizedBox(height: 12),
            TextField(
              controller: email,
              keyboardType: TextInputType.emailAddress,
              autofillHints: const [AutofillHints.email],
              decoration: const InputDecoration(labelText: '邮箱'),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: pw,
              obscureText: true,
              autofillHints: const [AutofillHints.password],
              decoration: const InputDecoration(labelText: '密码'),
              onSubmitted: (_) => submit(),
            ),
            if (err != null) ...[
              const SizedBox(height: 10),
              Text(err!, style: TextStyle(color: pal.bad, fontSize: 12.5)),
            ],
          ]),
        ),
        actions: [
          TextButton(onPressed: busy ? null : () => Navigator.pop(ctx), child: const Text('取消')),
          FilledButton(
            onPressed: busy ? null : submit,
            child: busy ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)) : const Text('登录'),
          ),
        ],
      );
    }),
  );
}
