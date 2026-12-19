/// 线路：普通 / 精品。面板下发的 line 还可能是 both（同时在两条线路的套餐里）。
enum Line { premium, normal }

class SpeedNode {
  SpeedNode({
    required this.id,
    required this.name,
    required this.type,
    required this.lines,
    this.flag,
    this.region,
    this.tags = const [],
  });

  final int id;
  final String name;
  final String type;
  final List<Line> lines;
  final String? flag;
  final String? region;
  final List<String> tags;

  bool get isUdp => type == 'hysteria' || type == 'hysteria2' || type == 'tuic';

  /// 协议说明，如「VLESS · Reality」「HY2 · UDP」
  String get protocolLabel {
    switch (type) {
      case 'hysteria':
        return 'HY2 · UDP';
      case 'vless':
        return 'VLESS · Reality';
      case 'tuic':
        return 'TUIC · UDP';
      default:
        return type.toUpperCase();
    }
  }

  /// 去掉名字开头的国旗表情（Windows 不显示国旗，统一用地区徽标代替）
  String get displayName {
    final runes = name.runes.toList();
    var i = 0;
    while (i < runes.length && (_isRegional(runes[i]) || runes[i] == 0x20)) {
      i++;
    }
    final s = String.fromCharCodes(runes.sublist(i)).trim();
    return s.isEmpty ? name : s;
  }

  /// 地区徽标文字：国旗表情转成两位字母（🇭🇰 → HK），没有就取地区名首字
  String get badge {
    final source = '${flag ?? ''}$name';
    final letters = <int>[];
    for (final r in source.runes) {
      if (_isRegional(r)) {
        letters.add(r - 0x1F1E6 + 0x41);
        if (letters.length == 2) break;
      } else if (letters.isNotEmpty) {
        letters.clear();
      }
    }
    if (letters.length == 2) return String.fromCharCodes(letters);
    final reg = region ?? '';
    return reg.isNotEmpty ? reg.characters1 : '·';
  }

  static bool _isRegional(int r) => r >= 0x1F1E6 && r <= 0x1F1FF;

  factory SpeedNode.fromJson(Map<String, dynamic> j) {
    final line = (j['line'] ?? 'normal').toString();
    return SpeedNode(
      id: (j['id'] as num?)?.toInt() ?? 0,
      name: (j['name'] ?? '').toString(),
      type: (j['type'] ?? '').toString(),
      flag: j['flag']?.toString(),
      region: j['region']?.toString(),
      tags: ((j['tags'] as List?) ?? const []).map((e) => e.toString()).toList(),
      lines: line == 'both'
          ? const [Line.premium, Line.normal]
          : [line == 'premium' ? Line.premium : Line.normal],
    );
  }
}

extension on String {
  String get characters1 => runes.isEmpty ? '' : String.fromCharCode(runes.first);
}

/// 延迟结果：null = 还没测；-1 = 超时/不可用；>0 = 毫秒
class Latency {
  static const timeout = -1;

  static LatencyLevel level(int? ms) {
    if (ms == null) return LatencyLevel.none;
    if (ms < 0) return LatencyLevel.bad;
    // 阈值和 Clash Verge Rev 一致：<250 绿、250–399 蓝、≥400 橙、超时红
    if (ms < 250) return LatencyLevel.good;
    if (ms < 400) return LatencyLevel.mid;
    return LatencyLevel.slow;
  }

  static String text(int? ms) {
    if (ms == null) return '未测';
    if (ms < 0) return '超时';
    return '$ms ms';
  }
}

enum LatencyLevel { none, good, mid, slow, bad }

/// 一次「全部测速」的记录
class HistoryRun {
  HistoryRun({required this.at, required this.source, required this.results, required this.lines});

  final DateTime at;

  /// probe = 测速专用通道（全部线路）；user = 我的套餐
  final String source;

  /// 节点名 → 延迟（-1 超时）
  final Map<String, int> results;

  /// 节点名 → 线路（premium/normal/both）
  final Map<String, String> lines;

  int? bestOf(Line line) {
    int? best;
    results.forEach((name, ms) {
      final l = lines[name] ?? 'normal';
      final match = l == 'both' || l == (line == Line.premium ? 'premium' : 'normal');
      if (match && ms > 0 && (best == null || ms < best!)) best = ms;
    });
    return best;
  }

  int get okCount => results.values.where((v) => v > 0).length;

  Map<String, dynamic> toJson() => {
        'at': at.millisecondsSinceEpoch,
        'source': source,
        'results': results,
        'lines': lines,
      };

  factory HistoryRun.fromJson(Map<String, dynamic> j) => HistoryRun(
        at: DateTime.fromMillisecondsSinceEpoch((j['at'] as num).toInt()),
        source: (j['source'] ?? 'probe').toString(),
        results: ((j['results'] as Map?) ?? {}).map((k, v) => MapEntry(k.toString(), (v as num).toInt())),
        lines: ((j['lines'] as Map?) ?? {}).map((k, v) => MapEntry(k.toString(), v.toString())),
      );
}

class AccountInfo {
  AccountInfo({this.email, this.planName, this.used = 0, this.total = 0, this.expiredAt});

  final String? email;
  final String? planName;
  final int used;
  final int total;
  final DateTime? expiredAt;
}
