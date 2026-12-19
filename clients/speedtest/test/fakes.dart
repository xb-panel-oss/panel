import 'dart:async';

import 'package:starlink_speedtest/src/core.dart';
import 'package:starlink_speedtest/src/models.dart';
import 'package:starlink_speedtest/src/panel_api.dart';

/// 演示/测试用的假数据：和线上节点结构一致（VLESS Reality + HY2，普通/精品两条线路）
const demoNodes = [
  ['🇭🇰 香港 01', 'vless', 'normal', 68],
  ['🇭🇰 香港 02', 'vless', 'normal', 74],
  ['🇭🇰 香港 03', 'vless', 'normal', 121],
  ['🇭🇰 香港 HY2', 'hysteria', 'normal', 59],
  ['🇯🇵 日本 01', 'vless', 'normal', 96],
  ['🇯🇵 日本 HY2', 'hysteria', 'normal', 88],
  ['🇺🇸 美国 01', 'vless', 'normal', 182],
  ['🇺🇸 美国 02', 'vless', 'normal', 214],
  ['🇺🇸 美国 03', 'vless', 'normal', 356],
  ['🇸🇬 新加坡 01', 'vless', 'normal', -1],
  ['🇯🇵 日本 精品', 'vless', 'premium', 92],
  ['🇺🇸 洛杉矶 精品', 'vless', 'premium', 158],
  ['🇺🇸 圣何塞 精品', 'vless', 'premium', 171],
  ['🇺🇸 美国 住宅', 'vless', 'premium', 176],
  ['🇭🇰 香港 精品', 'vless', 'premium', 41],
  ['🇯🇵 日本 精品 B', 'vless', 'premium', 84],
  ['🇺🇸 洛杉矶 精品 B', 'vless', 'premium', 161],
  ['🇭🇰 香港 优化 HY2', 'hysteria', 'premium', 38],
];

class FakeApi extends PanelApi {
  FakeApi({this.probe = true, this.loggedIn = false}) : super('https://demo.example.com');
  final bool probe;
  bool loggedIn;

  @override
  Future<PanelConfig> config() async => PanelConfig(
        enable: true,
        probe: probe,
        testUrl: 'http://cp.cloudflare.com/generate_204',
        timeoutMs: 5000,
        notice: '',
        appName: '星屿',
      );

  NodeBundle _bundle(String source, bool Function(String line) keep) {
    var id = 0;
    final nodes = <SpeedNode>[];
    final proxies = <Map<String, dynamic>>[];
    for (final n in demoNodes) {
      id++;
      if (!keep(n[2] as String)) continue;
      nodes.add(SpeedNode.fromJson({'id': id, 'name': n[0], 'type': n[1], 'line': n[2]}));
      proxies.add({'name': n[0], 'type': n[1] == 'hysteria' ? 'hysteria2' : 'vless', 'server': 'n$id.example.com', 'port': 11443});
    }
    return NodeBundle(source: source, nodes: nodes, proxies: proxies);
  }

  @override
  Future<NodeBundle> probeNodes() async => _bundle('probe', (_) => true);

  @override
  Future<NodeBundle> userNodes() async => _bundle('user', (l) => l == 'normal');

  @override
  Future<String> login(String email, String password) async {
    loggedIn = true;
    return 'Bearer demo';
  }

  @override
  Future<AccountInfo> account() async =>
      AccountInfo(email: 'demo@example.com', planName: '50G 月付', used: 19 * 1073741824, total: 50 * 1073741824);
}

class FakeCore implements SpeedCore {
  FakeCore({this.delayFor = const Duration(milliseconds: 5)});
  final Duration delayFor;
  bool loaded = false;
  int loads = 0;

  @override
  Future<void> load(List<Map<String, dynamic>> proxies) async {
    loaded = true;
    loads++;
  }

  @override
  Future<int> delay(String name, {required String url, required int timeoutMs}) async {
    await Future<void>.delayed(delayFor);
    final row = demoNodes.firstWhere((n) => n[0] == name);
    return row[3] as int;
  }

  @override
  Future<void> stop() async => loaded = false;
}
