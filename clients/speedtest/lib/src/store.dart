import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart' show ThemeMode;
import 'package:path/path.dart' as p;

import 'core.dart';
import 'models.dart';
import 'panel_api.dart';

/// 面板地址：默认官网，编译时可用 --dart-define=PANEL_URL=https://... 覆盖（传空值时仍用默认）
const _envPanelUrl = String.fromEnvironment('PANEL_URL');
const kDefaultPanelUrl = _envPanelUrl == '' ? 'https://store.sp1128.top' : _envPanelUrl;

/// 同时测速的节点数
const kConcurrency = 6;

/// 本地保存的测速记录条数
const kHistoryLimit = 60;

enum NodeSource { probe, user }

class AppState extends ChangeNotifier {
  AppState({required this.dataDir, required this.core, PanelApi Function(String url, String? token)? apiFactory})
      : _apiFactory = apiFactory ?? ((url, token) => PanelApi(url, token: token));

  final String dataDir;
  final SpeedCore core;
  final PanelApi Function(String url, String? token) _apiFactory;

  // 设置
  String panelUrl = kDefaultPanelUrl;
  String? token;
  ThemeMode themeMode = ThemeMode.system;
  bool sortByLatency = true;

  // 面板
  PanelConfig? config;
  AccountInfo? account;
  NodeSource source = NodeSource.probe;
  NodeBundle? bundle;
  bool loading = false;
  String? error;

  // 测速
  final Map<String, int?> results = {};
  final Set<String> testing = {};
  bool runningAll = false;
  int done = 0;
  int total = 0;
  DateTime? lastTestAt;
  final Set<Line> collapsed = {};

  List<HistoryRun> history = [];

  PanelApi get api => _apiFactory(panelUrl, token);
  bool get loggedIn => token != null && token!.isNotEmpty;
  bool get probeAvailable => config?.probe == true;
  bool get busy => testing.isNotEmpty;

  File get _settingsFile => File(p.join(dataDir, 'settings.json'));
  File get _historyFile => File(p.join(dataDir, 'history.json'));

  Future<void> init() async {
    await Directory(dataDir).create(recursive: true);
    try {
      final j = jsonDecode(await _settingsFile.readAsString()) as Map<String, dynamic>;
      final url = (j['panel_url'] ?? '').toString();
      if (url.isNotEmpty) panelUrl = url;
      token = j['token']?.toString();
      themeMode = ThemeMode.values.firstWhere((m) => m.name == j['theme'], orElse: () => ThemeMode.system);
      sortByLatency = j['sort_latency'] != false;
    } catch (_) {}
    try {
      final list = jsonDecode(await _historyFile.readAsString()) as List;
      history = list.map((e) => HistoryRun.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    } catch (_) {}
    notifyListeners();
    await refresh();
  }

  Future<void> _saveSettings() async {
    try {
      await _settingsFile.writeAsString(jsonEncode({
        'panel_url': panelUrl == kDefaultPanelUrl ? '' : panelUrl,
        'token': token,
        'theme': themeMode.name,
        'sort_latency': sortByLatency,
      }));
    } catch (_) {}
  }

  Future<void> _saveHistory() async {
    try {
      await _historyFile.writeAsString(jsonEncode(history.map((h) => h.toJson()).toList()));
    } catch (_) {}
  }

  void setThemeMode(ThemeMode m) {
    themeMode = m;
    notifyListeners();
    _saveSettings();
  }

  void toggleSort() {
    sortByLatency = !sortByLatency;
    notifyListeners();
    _saveSettings();
  }

  void toggleCollapsed(Line line) {
    collapsed.contains(line) ? collapsed.remove(line) : collapsed.add(line);
    notifyListeners();
  }

  Future<void> setPanelUrl(String url) async {
    panelUrl = url.trim();
    token = null;
    account = null;
    await _saveSettings();
    await refresh();
  }

  /// 读面板配置、账号和节点
  Future<void> refresh() async {
    if (panelUrl.isEmpty) {
      error = '还没设置服务器地址，请到「设置」里填写';
      notifyListeners();
      return;
    }
    loading = true;
    error = null;
    notifyListeners();
    try {
      config = await api.config();
      if (!config!.enable) {
        bundle = null;
        error = '测速服务暂未开放';
        return;
      }
      if (loggedIn) {
        try {
          account = await api.account();
        } on ApiException catch (e) {
          if (e.status == 401 || e.status == 403) {
            token = null;
            account = null;
            await _saveSettings();
          }
        }
      }
      // 默认：有套餐的已登录用户测自己的节点；否则走测速专用通道
      if (source == NodeSource.user && !loggedIn) source = NodeSource.probe;
      if (bundle == null && loggedIn && (account?.planName != null)) source = NodeSource.user;
      if (source == NodeSource.probe && !probeAvailable && loggedIn) source = NodeSource.user;
      await _loadNodes();
    } on ApiException catch (e) {
      error = e.message;
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  Future<void> _loadNodes() async {
    if (source == NodeSource.probe) {
      if (!probeAvailable) {
        bundle = null;
        error = '登录后即可测速你套餐里的线路';
        return;
      }
      bundle = await api.probeNodes();
    } else {
      bundle = await api.userNodes();
      if (bundle!.needPlan) {
        error = probeAvailable ? '你还没有有效套餐，可以切换到「全部线路」测速' : '你还没有有效套餐，购买后即可测速';
      }
    }
    // 节点变了就清掉不在清单里的旧结果
    final names = bundle!.nodes.map((n) => n.name).toSet();
    results.removeWhere((k, _) => !names.contains(k));
  }

  Future<void> switchSource(NodeSource s) async {
    if (s == source || busy) return;
    source = s;
    results.clear();
    lastTestAt = null;
    await refresh();
  }

  Future<void> login(String email, String password) async {
    final a = api;
    token = await a.login(email, password);
    await _saveSettings();
    source = NodeSource.user;
    bundle = null;
    results.clear();
    await refresh();
  }

  Future<void> logout() async {
    token = null;
    account = null;
    source = NodeSource.probe;
    bundle = null;
    results.clear();
    await _saveSettings();
    await refresh();
  }

  List<SpeedNode> nodesOf(Line line) {
    final list = (bundle?.nodes ?? const <SpeedNode>[]).where((n) => n.lines.contains(line)).toList();
    if (sortByLatency) {
      int key(SpeedNode n) {
        final ms = results[n.name];
        if (ms == null) return 1 << 30;
        if (ms < 0) return (1 << 30) - 1;
        return ms;
      }

      list.sort((a, b) => key(a).compareTo(key(b)));
    }
    return list;
  }

  /// 每组最快的节点名
  String? bestOf(Line line) {
    String? best;
    int? bestMs;
    for (final n in nodesOf(line)) {
      final ms = results[n.name];
      if (ms != null && ms > 0 && (bestMs == null || ms < bestMs)) {
        best = n.name;
        bestMs = ms;
      }
    }
    return best;
  }

  Future<void> testAll() => _run(bundle?.nodes.map((n) => n.name).toList() ?? const [], record: true);

  Future<void> testGroup(Line line) => _run(nodesOf(line).map((n) => n.name).toList(), record: false);

  Future<void> testOne(String name) => _run([name], record: false);

  Future<void> _run(List<String> names, {required bool record}) async {
    final b = bundle;
    final cfg = config;
    if (b == null || cfg == null || names.isEmpty) return;
    names = names.where((n) => !testing.contains(n)).toSet().toList();
    if (names.isEmpty) return;
    error = null;
    if (record) {
      runningAll = true;
      done = 0;
      total = names.length;
    }
    testing.addAll(names);
    for (final n in names) {
      results[n] = null;
    }
    notifyListeners();
    try {
      await core.load(b.proxies);
      var i = 0;
      Future<void> worker() async {
        while (i < names.length) {
          final name = names[i++];
          final ms = await core.delay(name, url: cfg.testUrl, timeoutMs: cfg.timeoutMs);
          results[name] = ms;
          testing.remove(name);
          if (record) done++;
          notifyListeners();
        }
      }

      await Future.wait(List.generate(kConcurrency, (_) => worker()));
      lastTestAt = DateTime.now();
      if (record) {
        history.insert(
          0,
          HistoryRun(
            at: lastTestAt!,
            source: source.name,
            results: {for (final n in names) n: results[n] ?? Latency.timeout},
            lines: {
              for (final node in b.nodes)
                if (names.contains(node.name))
                  node.name: node.lines.length > 1 ? 'both' : (node.lines.first == Line.premium ? 'premium' : 'normal'),
            },
          ),
        );
        if (history.length > kHistoryLimit) history = history.sublist(0, kHistoryLimit);
        unawaited(_saveHistory());
      }
    } on CoreException catch (e) {
      error = e.message;
      for (final n in names) {
        if (results[n] == null) results.remove(n);
      }
    } finally {
      testing.removeAll(names);
      runningAll = false;
      notifyListeners();
    }
  }

  Future<void> clearHistory() async {
    history = [];
    notifyListeners();
    await _saveHistory();
  }

  @override
  void dispose() {
    core.stop();
    super.dispose();
  }
}
