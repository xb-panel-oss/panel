<?php

namespace App\Services;

use App\Models\StatUser;
use App\Models\TrafficPack;
use App\Models\User;

/**
 * 流量预估：按最近的用量速度，算剩余流量能不能撑到流量重置或套餐到期，不够就提醒买加油包。
 *
 * 用量速度：最近 14 个整天的加权日均，越近的天权重越高（每 5 天减半）；
 * 用量最高的一天压到第二高，偶尔一次大下载不会误报；今天已经用得比日均还多时，把今天也算进去。
 * v2_stat_user 里的 u、d 已乘节点倍率，和账号扣量同口径。
 */
class TrafficForecastService
{
    public const LEVEL_OUT = 'out';         // 已用完
    public const LEVEL_SHORT = 'short';     // 预计撑不到重置/到期
    public const LEVEL_OK = 'ok';           // 够用
    public const LEVEL_UNKNOWN = 'unknown'; // 用量记录太少，先不判断

    private const WINDOW_DAYS = 14;
    private const HALF_LIFE = 5;
    /** 至少有这么多整天的记录才估算；不够时，用掉总流量的 EARLY_USED_PERCENT% 才估算 */
    private const MIN_DAYS = 3;
    private const EARLY_USED_PERCENT = 30;
    /** 有这么多天的记录才压低最高的一天 */
    private const SMOOTH_DAYS = 5;
    /** 缺口不到 1 GB 不提醒，避免在边界上反复出现 */
    private const MIN_SHORTFALL = TrafficPackService::GB;
    /** 套餐没有重置日也不会到期时，几天内会用完才提醒 */
    private const OPEN_END_DAYS = 7;

    /**
     * @return array{level:string,daily:int|null,run_out_at:int|null,end_at:int|null,end_type:string|null,shortfall:int,pack_id:int|null,pack_gb:int|null,over_packs:bool}|null
     *         没有有效套餐返回 null。流量单位是字节；pack_* 是建议买的加油包，over_packs 表示最大的包也补不够
     */
    public static function forUser(User $user, ?int $now = null): ?array
    {
        $now ??= time();
        $total = (int) $user->transfer_enable;
        if (!$user->plan_id || $user->banned || $total <= 0 || ($user->expired_at !== null && (int) $user->expired_at <= $now)) {
            return null;
        }
        $used = (int) $user->u + (int) $user->d;
        $left = max(0, $total - $used);
        $daily = self::dailyUsage((int) $user->id, $used * 100 >= $total * self::EARLY_USED_PERCENT, $now);
        [$endAt, $endType] = self::periodEnd($user, $now);

        $runOutAt = $daily ? $now + (int) round($left / $daily * 86400) : null;
        $shortfall = $daily && $endAt ? max(0, (int) round($daily * ($endAt - $now) / 86400) - $left) : 0;
        $level = match (true) {
            $left <= 0 => self::LEVEL_OUT,
            !$daily => self::LEVEL_UNKNOWN,
            $endAt !== null => $shortfall >= self::MIN_SHORTFALL ? self::LEVEL_SHORT : self::LEVEL_OK,
            default => $runOutAt - $now <= self::OPEN_END_DAYS * 86400 ? self::LEVEL_SHORT : self::LEVEL_OK,
        };

        $pack = null;
        $overPacks = false;
        if (in_array($level, [self::LEVEL_OUT, self::LEVEL_SHORT], true) && TrafficPackService::blockReason($user) === null) {
            // 够补缺口的最小的包；都不够就选最大的
            $packs = TrafficPackService::packsFor($user)->sortBy('traffic_gb');
            $pack = $packs->first(fn (TrafficPack $p) => $p->traffic_gb * TrafficPackService::GB >= $shortfall) ?? $packs->last();
            $overPacks = $pack !== null && $pack->traffic_gb * TrafficPackService::GB < $shortfall;
        }
        return [
            'level' => $level,
            'daily' => $daily,
            'run_out_at' => $runOutAt,
            'end_at' => $endAt,
            'end_type' => $endType,
            'shortfall' => $shortfall,
            'pack_id' => $pack?->id,
            'pack_gb' => $pack?->traffic_gb,
            'over_packs' => $overPacks,
        ];
    }

    /** 预计每天用多少字节；记录太少返回 null */
    private static function dailyUsage(int $userId, bool $usedALot, int $now): ?int
    {
        $today = strtotime(date('Y-m-d', $now));
        $from = strtotime('-' . self::WINDOW_DAYS . ' days', $today);
        $byDay = StatUser::where('user_id', $userId)->where('record_type', 'd')->where('record_at', '>=', $from)
            ->groupBy('record_at')->selectRaw('record_at, SUM(u + d) AS total')->toBase()->pluck('total', 'record_at');

        // 几天前 => 用量；从有记录的第一天算起，中间没用的天按 0 算
        $days = [];
        $todayUsed = 0;
        foreach ($byDay as $at => $bytes) {
            $age = (int) round(($today - strtotime(date('Y-m-d', (int) $at))) / 86400);
            if ($age <= 0) {
                $todayUsed += (int) $bytes;
            } else {
                $days[$age] = ($days[$age] ?? 0) + (int) $bytes;
            }
        }
        $full = $days ? max(array_keys($days)) : 0;
        if ($full < self::MIN_DAYS && !$usedALot) {
            return null;
        }
        for ($age = 1; $age <= $full; $age++) {
            $days[$age] ??= 0;
        }
        $rate = self::weightedAverage($days);
        if ($todayUsed > $rate) {
            $rate = max($rate, self::weightedAverage([0 => $todayUsed] + $days));
        }
        return $rate >= 1 ? (int) round($rate) : null;
    }

    /** @param array<int,int> $days 几天前 => 用量 */
    private static function weightedAverage(array $days): float
    {
        if (!$days) {
            return 0;
        }
        if (count($days) >= self::SMOOTH_DAYS) {
            $sorted = array_values($days);
            rsort($sorted);
            $days = array_map(fn (int $v) => min($v, $sorted[1]), $days);
        }
        $sum = $weights = 0.0;
        foreach ($days as $age => $bytes) {
            $w = 0.5 ** ($age / self::HALF_LIFE);
            $sum += $bytes * $w;
            $weights += $w;
        }
        return $sum / $weights;
    }

    /** @return array{0:int|null,1:string|null} 流量重置和套餐到期里先到的那个 */
    private static function periodEnd(User $user, int $now): array
    {
        $ends = [];
        if ($user->expired_at !== null) {
            $ends['expire'] = (int) $user->expired_at;
        }
        $reset = app(TrafficResetService::class)->calculateNextResetTime($user)?->timestamp;
        if ($reset && $reset > $now) {
            $ends['reset'] = $reset;
        }
        if (!$ends) {
            return [null, null];
        }
        asort($ends);
        return [reset($ends), (string) array_key_first($ends)];
    }
}
