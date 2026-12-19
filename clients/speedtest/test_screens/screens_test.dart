// 生成效果截图（不在 CI 跑）：flutter test test_screens --update-goldens
import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:starlink_speedtest/src/models.dart';
import 'package:starlink_speedtest/src/store.dart';
import 'package:starlink_speedtest/src/theme.dart';
import 'package:starlink_speedtest/src/ui/shell.dart';

import '../test/fakes.dart';

Future<void> _font(String family, List<String> files) async {
  final loader = FontLoader(family);
  for (final f in files) {
    final bytes = File(f).readAsBytesSync();
    loader.addFont(Future.value(ByteData.view(bytes.buffer)));
  }
  await loader.load();
}

void main() {
  setUpAll(() async {
    await _font('Inter', [
      '/usr/share/fonts/opentype/inter/Inter-Regular.otf',
      '/usr/share/fonts/opentype/inter/Inter-SemiBold.otf',
      '/usr/share/fonts/opentype/inter/Inter-Bold.otf',
    ]);
    await _font('WenQuanYi Zen Hei', ['/usr/share/fonts/truetype/wqy/wqy-zenhei.ttc']);
    await _font('MaterialIcons', ['/opt/flutter/bin/cache/artifacts/material_fonts/MaterialIcons-Regular.otf']);
  });

  ThemeData theme(Brightness b) {
    return buildTheme(b, fontFamily: 'Inter', fontFallback: const ['WenQuanYi Zen Hei']);
  }

  Future<AppState> state({bool login = false, bool tested = true, bool testing = false}) async {
    final dir = Directory.systemTemp.createTempSync('shot');
    final s = AppState(dataDir: dir.path, core: FakeCore(delayFor: Duration.zero), apiFactory: (u, t) => FakeApi());
    s.panelUrl = 'https://demo.example.com';
    await s.init();
    if (login) await s.login('demo@example.com', 'x');
    if (tested) {
      for (var i = 0; i < 4; i++) {
        await s.testAll();
        s.history.first.results.updateAll((k, v) => v > 0 ? v + (i * 23 % 40) - 15 : v);
      }
      s.lastTestAt = DateTime(2026, 12, 17, 20, 41);
    }
    if (testing) {
      var i = 0;
      for (final n in s.bundle!.nodes) {
        if (i++ % 3 != 0) {
          s.testing.add(n.name);
          s.results[n.name] = null;
        }
      }
      s.runningAll = true;
      s.total = s.bundle!.nodes.length;
      s.done = 7;
    }
    return s;
  }

  Future<void> shot(WidgetTester t, AppState s, Brightness b, Size size, String name, {int tab = 0}) async {
    t.view.physicalSize = size * 2;
    t.view.devicePixelRatio = 2;
    await t.pumpWidget(MaterialApp(
      debugShowCheckedModeBanner: false,
      theme: theme(b),
      home: Shell(state: s),
    ));
    await t.pump(const Duration(milliseconds: 300));
    if (tab > 0) {
      await t.tap(find.text(tab == 1 ? (size.width < 760 ? '记录' : '测速记录') : '设置').first);
      await t.pump(const Duration(milliseconds: 300));
    }
    await expectLater(find.byType(MaterialApp), matchesGoldenFile('out/$name.png'));
    t.view.resetPhysicalSize();
  }

  const desk = Size(1360, 900);
  const phone = Size(400, 860);

  testWidgets('电脑 浅色 访客', (t) async {
    final s = await t.runAsync(() => state());
    await shot(t, s!, Brightness.light, desk, '01-电脑-浅色-全部线路');
  });
  testWidgets('电脑 深色 测速中', (t) async {
    final s = await t.runAsync(() => state(testing: true));
    await shot(t, s!, Brightness.dark, desk, '02-电脑-深色-测速中');
  });
  testWidgets('电脑 浅色 登录后', (t) async {
    final s = await t.runAsync(() => state(login: true));
    await shot(t, s!, Brightness.light, desk, '03-电脑-浅色-我的套餐');
  });
  testWidgets('电脑 深色 记录', (t) async {
    final s = await t.runAsync(() => state());
    await shot(t, s!, Brightness.dark, desk, '04-电脑-深色-测速记录', tab: 1);
  });
  testWidgets('手机 浅色', (t) async {
    final s = await t.runAsync(() => state());
    await shot(t, s!, Brightness.light, phone, '05-手机-浅色');
  });
  testWidgets('手机 深色', (t) async {
    final s = await t.runAsync(() => state());
    await shot(t, s!, Brightness.dark, phone, '06-手机-深色');
  });
  testWidgets('手机 设置', (t) async {
    final s = await t.runAsync(() => state(tested: false));
    await shot(t, s!, Brightness.light, phone, '07-手机-设置', tab: 2);
  });
  test('line enum', () => expect(Line.values.length, 2));
}
