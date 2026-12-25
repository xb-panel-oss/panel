<?php

namespace App\Services;

use App\Models\NodeConnectionLog;
use App\Models\Server;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 节点连接记录：alive 上报的真实连接源 IP 落库（按用户+节点+IP 合并），保留 90 天。
 * 自有节点/入口/出口机器的 IP 不算用户 IP：alive 里过滤掉，订阅拉取里标注「经节点拉取」
 * 且不计入不同 IP 数。自有 IP 名单放后台设置 own_node_ips（逗号/空格分隔），
 * 另自动并入节点 host 里直接写的 IP。
 */
class NodeConnectionLogService
{
    public const KEEP_DAYS = 90;
    /** 同一行两次落库的最小间隔，避免每轮上报都写库 */
    private const WRITE_THROTTLE = 120;

    /** @return string[] 自有机器 IP 名单 */
    public static function ownIps(): array
    {
        return Cache::remember('own_node_ips', 600, function () {
            $ips = [];
            $setting = (string) admin_setting('own_node_ips', '');
            foreach (preg_split('/[\s,;]+/', $setting) ?: [] as $ip) {
                $ip = trim($ip);
                if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $ips[] = $ip;
                }
            }
            foreach (Server::pluck('host') as $host) {
                $host = trim((string) $host);
                if (filter_var($host, FILTER_VALIDATE_IP)) {
                    $ips[] = $host;
                }
            }
            return array_values(array_unique($ips));
        });
    }

    public static function isOwnIp(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && in_array($ip, self::ownIps(), true);
    }

    /** alive 上报落库：过滤自有 IP 后按用户+节点+IP 合并更新 */
    public static function record(int $userId, int $nodeId, array $ips): void
    {
        $ips = array_values(array_filter($ips, fn ($ip) => !self::isOwnIp($ip)));
        if (empty($ips)) {
            return;
        }
        try {
            if (!Schema::hasTable('v2_node_connection_log')) {
                return;
            }
            $now = time();
            foreach ($ips as $ip) {
                $row = NodeConnectionLog::where('user_id', $userId)
                    ->where('node_id', $nodeId)
                    ->where('ip', $ip)
                    ->first(['id', 'last_seen_at']);
                if ($row === null) {
                    NodeConnectionLog::create([
                        'user_id' => $userId,
                        'node_id' => $nodeId,
                        'ip' => mb_substr($ip, 0, 64),
                        'first_seen_at' => $now,
                        'last_seen_at' => $now,
                        'seen_count' => 1,
                    ]);
                } elseif ($now - (int) $row->last_seen_at >= self::WRITE_THROTTLE) {
                    NodeConnectionLog::whereKey($row->id)->update([
                        'last_seen_at' => $now,
                        'seen_count' => DB::raw('seen_count + 1'),
                    ]);
                }
            }
            CityGuardService::checkNode($userId);
        } catch (\Throwable $e) {
            Log::warning('节点连接记录失败', ['user_id' => $userId, 'node_id' => $nodeId, 'error' => $e->getMessage()]);
        }
    }

    /** 某个用户的节点连接记录 + 汇总（不同连接 IP 数） */
    public static function forUser(int $userId, int $limit = 100): array
    {
        if (!Schema::hasTable('v2_node_connection_log')) {
            return ['ips_24h' => 0, 'ips_7d' => 0, 'list' => []];
        }
        $rows = NodeConnectionLog::where('user_id', $userId)
            ->orderByDesc('last_seen_at')
            ->limit($limit)
            ->get();
        $nodeNames = Server::whereIn('id', $rows->pluck('node_id')->unique())->pluck('name', 'id');
        $distinct = fn (int $since) => NodeConnectionLog::where('user_id', $userId)
            ->where('last_seen_at', '>=', $since)
            ->distinct()
            ->count('ip');
        return [
            'ips_24h' => $distinct(time() - 86400),
            'ips_7d' => $distinct(time() - 7 * 86400),
            'list' => $rows->map(fn ($log) => [
                'id' => $log->id,
                'node_id' => (int) $log->node_id,
                'node_name' => $nodeNames[$log->node_id] ?? ('节点 ' . $log->node_id),
                'ip' => $log->ip,
                'region' => IpRegionService::lookup($log->ip),
                'first_seen_at' => (int) $log->first_seen_at,
                'last_seen_at' => (int) $log->last_seen_at,
                'seen_count' => (int) $log->seen_count,
            ])->all(),
        ];
    }
}
