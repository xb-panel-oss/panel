// 真实 mihomo 内核联调：STARLINK_CORE=/path/to/mihomo flutter test test/core_integration_test.dart
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:starlink_speedtest/src/core.dart';

void main() {
  final bin = Platform.environment['STARLINK_CORE'];
  test('mihomo 启动、测速、超时、停止', () async {
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    server.listen((r) {
      r.response.statusCode = 204;
      r.response.close();
    });
    final dir = Directory.systemTemp.createTempSync('core');
    final core = MihomoCore(workDir: dir.path);
    await core.load([
      {'name': '直连 节点', 'type': 'direct'},
      {'name': '🇭🇰 坏节点', 'type': 'vless', 'server': '127.0.0.1', 'port': 1, 'uuid': '11111111-2222-3333-4444-555555555555', 'network': 'tcp'},
    ]);
    expect(core.running, isTrue);
    final ok = await core.delay('直连 节点', url: 'http://127.0.0.1:${server.port}/generate_204', timeoutMs: 3000);
    expect(ok, greaterThan(0));
    final bad = await core.delay('🇭🇰 坏节点', url: 'http://127.0.0.1:${server.port}/generate_204', timeoutMs: 1500);
    expect(bad, -1);
    final missing = await core.delay('不存在', url: 'http://127.0.0.1:${server.port}/', timeoutMs: 1000);
    expect(missing, -1);
    await core.stop();
    expect(core.running, isFalse);
    await server.close(force: true);
  }, skip: bin == null ? '没有指定 STARLINK_CORE' : false);
}
