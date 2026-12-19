import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:flutter/services.dart';
import 'package:path/path.dart' as p;

import 'models.dart';

/// 测速内核：随包分发的 mihomo（开源 Clash Meta 内核，GPL-3.0），作为独立进程运行。
///
/// 只开本机 127.0.0.1 上带密钥的控制接口，不开任何代理端口、不改系统代理。
/// 测速时对每个节点调用 GET /proxies/{name}/delay：mihomo 用该节点真实建立代理连接访问测速地址，返回耗时。
abstract class SpeedCore {
  Future<void> load(List<Map<String, dynamic>> proxies);

  /// 返回毫秒；超时或失败返回 -1
  Future<int> delay(String name, {required String url, required int timeoutMs});

  Future<void> stop();
}

class CoreException implements Exception {
  CoreException(this.message);
  final String message;
  @override
  String toString() => message;
}

class MihomoCore implements SpeedCore {
  MihomoCore({required this.workDir});

  final String workDir;
  static const _channel = MethodChannel('starlink_speedtest/native');

  Process? _proc;
  int? _port;
  String? _secret;
  String? _loadedHash;
  Timer? _idle;
  final HttpClient _http = HttpClient()..connectionTimeout = const Duration(seconds: 3);
  final List<String> _log = [];

  /// 内核空闲多久后自动退出
  static const idleTimeout = Duration(minutes: 3);

  Future<String> _binaryPath() async {
    final env = Platform.environment['STARLINK_CORE'];
    if (env != null && env.isNotEmpty) return env;
    if (Platform.isAndroid) {
      final dir = await _channel.invokeMethod<String>('nativeLibraryDir');
      return p.join(dir ?? '', 'libmihomo.so');
    }
    final exeDir = p.dirname(Platform.resolvedExecutable);
    if (Platform.isWindows) return p.join(exeDir, 'mihomo.exe');
    return p.join(exeDir, 'mihomo');
  }

  static Future<int> _freePort() async {
    final s = await ServerSocket.bind(InternetAddress.loopbackIPv4, 0);
    final port = s.port;
    await s.close();
    return port;
  }

  static String _randomSecret() {
    final r = Random.secure();
    return List.generate(24, (_) => r.nextInt(16).toRadixString(16)).join();
  }

  bool get running => _proc != null;

  Map<String, dynamic> _config(List<Map<String, dynamic>> proxies) => {
        'allow-lan': false,
        'mode': 'rule',
        'log-level': 'warning',
        'ipv6': true,
        'external-controller': '127.0.0.1:$_port',
        'secret': _secret,
        // 统一延迟：只算建立连接后的一次往返，排除握手，数字和 ping 更接近、更可比
        'unified-delay': true,
        'tcp-concurrent': true,
        'geo-auto-update': false,
        'profile': {'store-selected': false, 'store-fake-ip': false},
        'proxies': proxies,
        'proxy-groups': [],
        'rules': ['MATCH,DIRECT'],
      };

  @override
  Future<void> load(List<Map<String, dynamic>> proxies) async {
    _touch();
    final hash = jsonEncode(proxies).hashCode.toString();
    if (_proc != null && _loadedHash == hash) return;
    await stop();

    final bin = await _binaryPath();
    if (!await File(bin).exists()) {
      throw CoreException('测速内核缺失，请重新安装客户端');
    }
    final dir = Directory(p.join(workDir, 'core'));
    await dir.create(recursive: true);
    _port = await _freePort();
    _secret = _randomSecret();
    // YAML 是 JSON 的超集，直接写 JSON
    final cfg = File(p.join(dir.path, 'config.yaml'));
    await cfg.writeAsString(jsonEncode(_config(proxies)));

    _log.clear();
    final proc = await Process.start(bin, ['-d', dir.path, '-f', cfg.path], workingDirectory: dir.path);
    _proc = proc;
    proc.stdout.transform(utf8.decoder).listen(_keepLog, onError: (_) {});
    proc.stderr.transform(utf8.decoder).listen(_keepLog, onError: (_) {});
    unawaited(proc.exitCode.then((_) {
      if (identical(_proc, proc)) {
        _proc = null;
        _loadedHash = null;
      }
    }));

    // 等控制接口起来
    final deadline = DateTime.now().add(const Duration(seconds: 10));
    while (DateTime.now().isBefore(deadline)) {
      if (_proc == null) break;
      try {
        await _get('/version');
        _loadedHash = hash;
        return;
      } catch (_) {
        await Future<void>.delayed(const Duration(milliseconds: 150));
      }
    }
    final tail = _log.isEmpty ? '' : '：${_log.last}';
    await stop();
    throw CoreException('测速内核启动失败$tail');
  }

  void _keepLog(String s) {
    for (final line in const LineSplitter().convert(s)) {
      if (line.trim().isEmpty) continue;
      _log.add(line.trim());
      if (_log.length > 50) _log.removeAt(0);
    }
  }

  Future<Map<String, dynamic>> _get(String path, {Duration timeout = const Duration(seconds: 3)}) async {
    final uri = Uri.parse('http://127.0.0.1:$_port$path');
    final req = await _http.getUrl(uri);
    req.headers.set(HttpHeaders.authorizationHeader, 'Bearer $_secret');
    final res = await req.close().timeout(timeout);
    final body = await res.transform(utf8.decoder).join();
    final json = body.isEmpty ? <String, dynamic>{} : jsonDecode(body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw HttpException('${res.statusCode} ${json['message'] ?? ''}');
    }
    return json;
  }

  @override
  Future<int> delay(String name, {required String url, required int timeoutMs}) async {
    if (_proc == null) throw CoreException('测速内核没有运行');
    _touch();
    final q = Uri(queryParameters: {'url': url, 'timeout': '$timeoutMs'}).query;
    try {
      final j = await _get('/proxies/${Uri.encodeComponent(name)}/delay?$q', timeout: Duration(milliseconds: timeoutMs + 3000));
      final d = (j['delay'] as num?)?.toInt() ?? 0;
      return d > 0 ? d : Latency.timeout;
    } catch (_) {
      return Latency.timeout;
    }
  }

  void _touch() {
    _idle?.cancel();
    _idle = Timer(idleTimeout, () => stop());
  }

  @override
  Future<void> stop() async {
    _idle?.cancel();
    final proc = _proc;
    _proc = null;
    _loadedHash = null;
    if (proc == null) return;
    proc.kill();
    try {
      await proc.exitCode.timeout(const Duration(seconds: 2));
    } catch (_) {
      proc.kill(ProcessSignal.sigkill);
    }
  }
}
