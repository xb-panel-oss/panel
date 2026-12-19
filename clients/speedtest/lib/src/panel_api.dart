import 'dart:convert';
import 'dart:io';

import 'models.dart';

class ApiException implements Exception {
  ApiException(this.message, {this.status});
  final String message;
  final int? status;
  bool get unauthorized => status == 401 || status == 403 && message.contains('登');
  @override
  String toString() => message;
}

/// 下发的节点清单：节点元信息 + mihomo 的 proxies 配置
class NodeBundle {
  NodeBundle({required this.source, required this.nodes, required this.proxies, this.needPlan = false});
  final String source;
  final List<SpeedNode> nodes;
  final List<Map<String, dynamic>> proxies;
  final bool needPlan;
}

class PanelConfig {
  PanelConfig({
    required this.enable,
    required this.probe,
    required this.testUrl,
    required this.timeoutMs,
    required this.notice,
    required this.appName,
  });
  final bool enable;
  final bool probe;
  final String testUrl;
  final int timeoutMs;
  final String notice;
  final String appName;
}

/// 面板接口。面板在 Cloudflare 后面，默认的 Dart UA 可能被拦，统一带自己的 UA。
class PanelApi {
  PanelApi(this.baseUrl, {this.token});

  final String baseUrl;
  String? token;

  static const userAgent = 'StarLinkSpeedTest/1.0';

  final HttpClient _client = HttpClient()
    ..connectionTimeout = const Duration(seconds: 10)
    ..userAgent = userAgent;

  Uri _uri(String path, [Map<String, String>? query]) {
    final base = baseUrl.endsWith('/') ? baseUrl.substring(0, baseUrl.length - 1) : baseUrl;
    return Uri.parse('$base/api/v1/$path').replace(queryParameters: query);
  }

  Future<dynamic> _send(String method, String path, {Map<String, String>? form, bool auth = false}) async {
    final HttpClientRequest req;
    try {
      req = await _client.openUrl(method, _uri(path));
    } on SocketException {
      throw ApiException('连不上服务器，请检查网络');
    } on HandshakeException {
      throw ApiException('连不上服务器（证书错误）');
    }
    req.headers.set(HttpHeaders.acceptHeader, 'application/json');
    if (auth && token != null) {
      req.headers.set(HttpHeaders.authorizationHeader, token!);
    }
    if (form != null) {
      req.headers.contentType = ContentType('application', 'x-www-form-urlencoded', charset: 'utf-8');
      req.write(form.entries.map((e) => '${Uri.encodeQueryComponent(e.key)}=${Uri.encodeQueryComponent(e.value)}').join('&'));
    }
    final HttpClientResponse res;
    final String body;
    try {
      res = await req.close().timeout(const Duration(seconds: 20));
      body = await res.transform(utf8.decoder).join();
    } catch (_) {
      throw ApiException('服务器没有响应，请稍后再试');
    }
    dynamic json;
    try {
      json = jsonDecode(body);
    } catch (_) {
      throw ApiException('服务器返回异常（${res.statusCode}）', status: res.statusCode);
    }
    if (res.statusCode >= 400 || (json is Map && json['status'] == 'fail')) {
      final msg = json is Map ? (json['message'] ?? json['msg'] ?? '请求失败').toString() : '请求失败';
      throw ApiException(msg, status: res.statusCode);
    }
    return json is Map ? json['data'] : json;
  }

  Future<PanelConfig> config() async {
    final d = await _send('GET', 'guest/speedtest/config') as Map;
    return PanelConfig(
      enable: d['enable'] == true,
      probe: d['probe'] == true,
      testUrl: (d['test_url'] ?? 'http://cp.cloudflare.com/generate_204').toString(),
      timeoutMs: (d['timeout_ms'] as num?)?.toInt() ?? 5000,
      notice: (d['notice'] ?? '').toString(),
      appName: (d['app_name'] ?? '').toString(),
    );
  }

  NodeBundle _bundle(Map d) => NodeBundle(
        source: (d['source'] ?? 'probe').toString(),
        needPlan: d['need_plan'] == true,
        nodes: ((d['nodes'] as List?) ?? const []).map((e) => SpeedNode.fromJson(Map<String, dynamic>.from(e as Map))).toList(),
        proxies: ((d['proxies'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList(),
      );

  Future<NodeBundle> probeNodes() async => _bundle(await _send('GET', 'guest/speedtest/nodes') as Map);

  Future<NodeBundle> userNodes() async => _bundle(await _send('GET', 'user/speedtest/nodes', auth: true) as Map);

  /// 登录，返回 Authorization 头的值（Bearer ...）
  Future<String> login(String email, String password) async {
    final d = await _send('POST', 'passport/auth/login', form: {'email': email, 'password': password}) as Map;
    final auth = (d['auth_data'] ?? '').toString();
    if (auth.isEmpty) throw ApiException('登录失败');
    token = auth;
    return auth;
  }

  Future<AccountInfo> account() async {
    final d = await _send('GET', 'user/getSubscribe', auth: true) as Map;
    final plan = d['plan'];
    final exp = (d['expired_at'] as num?)?.toInt();
    return AccountInfo(
      email: d['email']?.toString(),
      planName: plan is Map ? plan['name']?.toString() : null,
      used: ((d['u'] as num?)?.toInt() ?? 0) + ((d['d'] as num?)?.toInt() ?? 0),
      total: (d['transfer_enable'] as num?)?.toInt() ?? 0,
      expiredAt: exp == null || exp == 0 ? null : DateTime.fromMillisecondsSinceEpoch(exp * 1000),
    );
  }
}
