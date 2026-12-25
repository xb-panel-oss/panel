<?php

namespace App\Services;

use App\Models\SubscribeLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 订阅拉取记录。客户端会频繁自动更新订阅，所以同一用户 + IP + 客户端 10 分钟内只记一次。
 * 记录保留 90 天（xboard:prune-logs 每天清理）。
 */
class SubscribeLogService
{
    public const DEDUPE_SECONDS = 600;
    public const KEEP_DAYS = 90;

    /** 客户端识别：按 UA 里出现的关键字，长的优先 */
    private const CLIENTS = [
        'clash-verge' => 'Clash Verge', 'clashforwindows' => 'Clash for Windows', 'clashmetaforandroid' => 'Clash Meta',
        'flclash' => 'FlClash', 'clash.meta' => 'Clash Meta', 'mihomo' => 'Mihomo', 'stash' => 'Stash', 'clash' => 'Clash',
        'shadowrocket' => 'Shadowrocket', 'quantumult%20x' => 'Quantumult X', 'quantumult x' => 'Quantumult X', 'quantumult' => 'Quantumult',
        'surge' => 'Surge', 'loon' => 'Loon', 'sing-box' => 'sing-box', 'sfa' => 'sing-box', 'sfi' => 'sing-box', 'sfm' => 'sing-box',
        'hiddify' => 'Hiddify', 'v2rayng' => 'v2rayNG', 'v2rayn' => 'v2rayN', 'nekobox' => 'NekoBox', 'nekoray' => 'NekoRay',
        'karing' => 'Karing', 'streisand' => 'Streisand', 'surfboard' => 'Surfboard', 'egern' => 'Egern', 'passwall' => 'PassWall',
        'ssrplus' => 'SSR Plus', 'openclash' => 'OpenClash', 'mozilla' => '浏览器', 'curl' => 'curl', 'wget' => 'wget',
    ];

    public static function record(User $user, Request $request): void
    {
        try {
            $ip = (string) $request->ip();
            $ua = mb_substr((string) $request->userAgent(), 0, 255);
            $key = 'subscribe_log:' . $user->id . ':' . md5($ip . '|' . $ua);
            if (!Cache::add($key, 1, self::DEDUPE_SECONDS)) {
                return;
            }
            SubscribeLog::create([
                'user_id' => $user->id,
                'ip' => $ip !== '' ? mb_substr($ip, 0, 64) : null,
                'ua' => $ua !== '' ? $ua : null,
                'client' => self::detectClient($ua),
            ]);
            CityGuardService::checkSubscribe((int) $user->id);
        } catch (\Throwable $e) {
            Log::warning('订阅拉取记录失败', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    public static function detectClient(?string $ua): ?string
    {
        $ua = strtolower((string) $ua);
        if ($ua === '') {
            return null;
        }
        foreach (self::CLIENTS as $needle => $name) {
            if (str_contains($ua, $needle)) {
                return $name;
            }
        }
        return mb_substr(strtok($ua, '/ ') ?: $ua, 0, 32);
    }

    public const DEVICE_DAYS = 7;

    /**
     * 订阅设备指纹：去掉 UA 里的版本号，客户端升级不会被算成新设备。
     * 同一款客户端装在两台同型号设备上 UA 完全相同，会合并成一个，所以这是「至少几台」的估计。
     */
    public static function deviceKey(?string $ua, ?string $client): string
    {
        $ua = strtolower(trim((string) $ua));
        if ($ua === '') {
            return 'client:' . strtolower((string) $client);
        }
        $ua = preg_replace('/\d+(?:[._]\d+)*/', '#', $ua) ?? $ua;
        return preg_replace('/\s+/', ' ', $ua) ?? $ua;
    }

    /**
     * 批量统计用户近 N 天用订阅的设备数（按去掉版本号的 UA 去重）。
     * 返回 [userId => int]，没有记录的用户不在结果里。
     */
    public static function deviceCounts(array $userIds, int $days = self::DEVICE_DAYS): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if (empty($userIds)) {
            return [];
        }
        $rows = SubscribeLog::whereIn('user_id', $userIds)
            ->where('created_at', '>=', time() - $days * 86400)
            ->toBase()
            ->select('user_id', 'ua', 'client')
            ->distinct()
            ->get();
        $keys = [];
        foreach ($rows as $row) {
            $keys[(int) $row->user_id][self::deviceKey($row->ua, $row->client)] = true;
        }
        return array_map('count', $keys);
    }

    /**
     * 某个用户近 N 天用订阅的设备明细：每台设备的客户端、最后一次拉取的 IP 和时间、拉取次数。
     */
    public static function devicesForUser(int $userId, int $days = self::DEVICE_DAYS): array
    {
        $logs = SubscribeLog::where('user_id', $userId)
            ->where('created_at', '>=', time() - $days * 86400)
            ->orderByDesc('id')
            ->limit(2000)
            ->get();
        $devices = [];
        foreach ($logs as $log) {
            $key = self::deviceKey($log->ua, $log->client);
            if (!isset($devices[$key])) {
                $devices[$key] = [
                    'client' => $log->client,
                    'ua' => $log->ua,
                    'last_ip' => $log->ip,
                    'via_node' => NodeConnectionLogService::isOwnIp($log->ip),
                    'region' => IpRegionService::lookup($log->ip),
                    'last_at' => (int) $log->getRawOriginal('created_at'),
                    'first_at' => (int) $log->getRawOriginal('created_at'),
                    'pulls' => 0,
                    'ips' => [],
                ];
            }
            $devices[$key]['pulls']++;
            $devices[$key]['first_at'] = (int) $log->getRawOriginal('created_at');
            if ($log->ip !== null && count($devices[$key]['ips']) < 10) {
                $devices[$key]['ips'][$log->ip] = true;
            }
        }
        return array_values(array_map(function ($d) {
            $d['ips'] = count($d['ips']);
            return $d;
        }, $devices));
    }

    /** 某个用户最近的拉取记录 + 汇总。不同 IP 数排除自有节点出口（经节点拉取不算用户 IP）。 */
    public static function forUser(int $userId, int $limit = 50): array
    {
        $since = time() - 86400;
        $ownIps = NodeConnectionLogService::ownIps();
        $rows = SubscribeLog::where('user_id', $userId)->orderByDesc('id')->limit($limit)->get();
        $distinct = fn (int $from) => SubscribeLog::where('user_id', $userId)
            ->where('created_at', '>=', $from)
            ->when(!empty($ownIps), fn ($q) => $q->whereNotIn('ip', $ownIps))
            ->distinct()->count('ip');
        return [
            'ips_24h' => $distinct($since),
            'ips_7d' => $distinct(time() - 7 * 86400),
            'devices' => self::devicesForUser($userId),
            'list' => $rows->map(fn ($log) => [
                'id' => $log->id,
                'ip' => $log->ip,
                'via_node' => NodeConnectionLogService::isOwnIp($log->ip),
                'region' => IpRegionService::lookup($log->ip),
                'client' => $log->client,
                'ua' => $log->ua,
                'created_at' => (int) $log->getRawOriginal('created_at'),
            ])->all(),
        ];
    }

    /**
     * 疑似订阅泄露：最近 $hours 小时内用 ≥ $minIps 个不同 IP 拉取订阅的用户。
     */
    public static function suspicious(int $hours = 24, int $minIps = 5, int $limit = 100): array
    {
        $since = time() - $hours * 3600;
        $ownIps = NodeConnectionLogService::ownIps();
        $rows = SubscribeLog::where('created_at', '>=', $since)
            ->when(!empty($ownIps), fn ($q) => $q->whereNotIn('ip', $ownIps))
            ->toBase()
            ->select('user_id', DB::raw('COUNT(DISTINCT ip) as ip_count'), DB::raw('COUNT(*) as pulls'), DB::raw('MAX(created_at) as last_at'))
            ->groupBy('user_id')
            ->havingRaw('COUNT(DISTINCT ip) >= ?', [$minIps])
            ->orderByDesc('ip_count')
            ->limit($limit)
            ->get();
        $users = User::whereIn('id', $rows->pluck('user_id'))->get(['id', 'email', 'plan_id', 'device_limit', 'banned'])->keyBy('id');
        return $rows->map(function ($r) use ($users, $since, $ownIps) {
            $user = $users->get($r->user_id);
            $ips = SubscribeLog::where('user_id', $r->user_id)->where('created_at', '>=', $since)
                ->when(!empty($ownIps), fn ($q) => $q->whereNotIn('ip', $ownIps))
                ->distinct()->limit(8)->pluck('ip')->all();
            $regions = collect($ips)->map(fn ($ip) => IpRegionService::lookup($ip))->filter()->unique()->values()->all();
            return [
                'user_id' => (int) $r->user_id,
                'email' => $user?->email,
                'banned' => (bool) ($user?->banned),
                'device_limit' => $user?->device_limit,
                'ip_count' => (int) $r->ip_count,
                'pulls' => (int) $r->pulls,
                'last_at' => (int) $r->last_at,
                'sample_ips' => $ips,
                'regions' => $regions,
            ];
        })->all();
    }
}
