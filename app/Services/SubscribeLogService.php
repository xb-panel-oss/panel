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

    /** 某个用户最近的拉取记录 + 汇总 */
    public static function forUser(int $userId, int $limit = 50): array
    {
        $since = time() - 86400;
        $rows = SubscribeLog::where('user_id', $userId)->orderByDesc('id')->limit($limit)->get();
        $ips24h = SubscribeLog::where('user_id', $userId)->where('created_at', '>=', $since)->distinct()->count('ip');
        $ips7d = SubscribeLog::where('user_id', $userId)->where('created_at', '>=', time() - 7 * 86400)->distinct()->count('ip');
        return [
            'ips_24h' => $ips24h,
            'ips_7d' => $ips7d,
            'list' => $rows->map(fn ($log) => [
                'id' => $log->id,
                'ip' => $log->ip,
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
        $rows = SubscribeLog::where('created_at', '>=', $since)
            ->toBase()
            ->select('user_id', DB::raw('COUNT(DISTINCT ip) as ip_count'), DB::raw('COUNT(*) as pulls'), DB::raw('MAX(created_at) as last_at'))
            ->groupBy('user_id')
            ->havingRaw('COUNT(DISTINCT ip) >= ?', [$minIps])
            ->orderByDesc('ip_count')
            ->limit($limit)
            ->get();
        $users = User::whereIn('id', $rows->pluck('user_id'))->get(['id', 'email', 'plan_id', 'device_limit', 'banned'])->keyBy('id');
        return $rows->map(function ($r) use ($users, $since) {
            $user = $users->get($r->user_id);
            $ips = SubscribeLog::where('user_id', $r->user_id)->where('created_at', '>=', $since)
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
