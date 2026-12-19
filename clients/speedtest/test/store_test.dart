import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:starlink_speedtest/src/models.dart';
import 'package:starlink_speedtest/src/store.dart';

import 'fakes.dart';

void main() {
  late Directory dir;
  setUp(() => dir = Directory.systemTemp.createTempSync('sl'));
  tearDown(() => dir.deleteSync(recursive: true));

  AppState make(FakeApi api, FakeCore core) {
    final s = AppState(dataDir: dir.path, core: core, apiFactory: (url, token) => api);
    s.panelUrl = 'https://demo.example.com';
    return s;
  }

  test('访客走测速专用通道，全部测速后有结果、推荐和记录', () async {
    final core = FakeCore();
    final s = make(FakeApi(), core);
    await s.init();
    expect(s.source, NodeSource.probe);
    expect(s.nodesOf(Line.premium).length, 8);
    expect(s.nodesOf(Line.normal).length, 10);

    await s.testAll();
    expect(core.loads, 1);
    expect(s.results['🇭🇰 香港 优化 HY2'], 38);
    expect(s.results['🇸🇬 新加坡 01'], Latency.timeout);
    expect(s.bestOf(Line.premium), '🇭🇰 香港 优化 HY2');
    expect(s.bestOf(Line.normal), '🇭🇰 香港 HY2');
    // 按延迟排序：超时排在最后
    expect(s.nodesOf(Line.normal).last.name, '🇸🇬 新加坡 01');
    expect(s.history.length, 1);
    expect(s.history.first.bestOf(Line.premium), 38);

    // 记录写到磁盘，重启后还在
    final s2 = make(FakeApi(), FakeCore());
    await s2.init();
    expect(s2.history.length, 1);
  });

  test('登录后默认测自己的套餐，可切回全部线路', () async {
    final api = FakeApi();
    final s = make(api, FakeCore());
    await s.init();
    await s.login('demo@example.com', 'x');
    expect(s.loggedIn, isTrue);
    expect(s.source, NodeSource.user);
    expect(s.nodesOf(Line.premium), isEmpty);
    expect(s.account?.planName, '50G 月付');
    await s.switchSource(NodeSource.probe);
    expect(s.nodesOf(Line.premium).length, 8);
  });

  test('测速专用通道关闭时，访客看到登录提示', () async {
    final s = make(FakeApi(probe: false), FakeCore());
    await s.init();
    expect(s.bundle, isNull);
    expect(s.error, contains('登录'));
  });

  test('节点名去掉国旗表情、徽标转字母', () {
    final n = SpeedNode.fromJson({'id': 1, 'name': '🇭🇰 香港 01', 'type': 'vless', 'line': 'both'});
    expect(n.displayName, '香港 01');
    expect(n.badge, 'HK');
    expect(n.lines, [Line.premium, Line.normal]);
    expect(SpeedNode.fromJson({'id': 2, 'name': '日本住宅', 'type': 'hysteria', 'region': '日本'}).badge, '日');
  });
}
