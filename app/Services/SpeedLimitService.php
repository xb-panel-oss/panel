<?php

namespace App\Services;

use App\Models\SpeedLimit;
use App\Models\SpeedRule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * 节点限速规则系统。
 *
 * 面板只负责算出「谁该限到多少」：
 * - 基础上限：用户自身的 speed_limit（来自套餐的「限速」字段）；
 * - 手动限速：后台给某个用户临时或长期限速；
 * - 自动降速：突发高流量（最近 N 分钟用量超阈值，临时降速）、周期用量（已用超过比例后降速）。
 * 多个来源同时生效时取最低速度。白名单用户只受基础上限约束。
 *
 * 节点侧（同步脚本或带限速的后端）通过 /api/v1/server/SpeedLimit/list 读取名单后执行；
 * 节点拉取的用户列表（UniProxy/user）里的 speed_limit 也会换成生效速度。
 */
class SpeedLimitService
{
    public const SETTING_AUTO_ENABLE = 'speed_limit_auto_enable';
    public const SETTING_NOTICE_ENABLE = 'speed_notice_enable';
    public const SETTING_NOTICE_TEMP = 'speed_notice_temp';
    public const SETTING_NOTICE_LONG = 'speed_notice_long';

    public const DEFAULT_NOTICE_TEMP = '当前线路繁忙，已为你启用智能调度，预计 {time} 后恢复正常速度。';
    public const DEFAULT_NOTICE_LONG = '本周期流量已使用较多，已为你切换为均衡调度，流量重置或续费后恢复。';

    /** 每分钟一个哈希：用户 id => 字节数，保留 65 分钟 */
    private const TRAFFIC_KEY = 'speed_traffic:';
    private const TRAFFIC_TTL = 3900;
    public const MAX_WINDOW_MINUTES = 60;

    private const MAP_CACHE_KEY = 'SPEED_LIMIT_EFFECTIVE_MAP';
    private const GB = 1073741824;

    /** @return array{auto_enable: bool, notice_enable: bool, notice_temp: string, notice_long: string} */
    public static function settings(): array
    {
        return [
            'auto_enable' => (bool) (int) admin_setting(self::SETTING_AUTO_ENABLE, 0),
            'notice_enable' => (bool) (int) admin_setting(self::SETTING_NOTICE_ENABLE, 0),
            'notice_temp' => (string) (admin_setting(self::SETTING_NOTICE_TEMP) ?: self::DEFAULT_NOTICE_TEMP),
            'notice_long' => (string) (admin_setting(self::SETTING_NOTICE_LONG) ?: self::DEFAULT_NOTICE_LONG),
        ];
    }

    // ---------------------------------------------------------------- 流量窗口

    /**
     * 节点上报流量时记一笔（实际字节，不乘节点倍率），供「突发高流量」规则统计最近 N 分钟用量。
     *
     * @param array<int|string, mixed> $data 用户 id => [上行, 下行]
     */
    public static function recordTraffic(array $data): void
    {
        if (empty($data)) {
            return;
        }
        try {
            $key = self::TRAFFIC_KEY . date('YmdHi');
            $wrote = false;
            foreach ($data as $uid => $item) {
                if (!is_array($item) || count($item) < 2 || !is_numeric($uid)) {
                    continue;
                }
                $bytes = (int) $item[0] + (int) $item[1];
                if ($bytes > 0) {
                    Redis::hincrby($key, (string) (int) $uid, $bytes);
                    $wrote = true;
                }
            }
            if ($wrote) {
                Redis::expire($key, self::TRAFFIC_TTL);
            }
        } catch (\Throwable $e) {
            // 统计失败不能影响流量入账
            Log::warning('speed limit traffic record failed: ' . $e->getMessage());
        }
    }

    /**
     * 最近 $minutes 分钟（含当前分钟）每个用户的用量。
     *
     * @return array<int, int> 用户 id => 字节
     */
    public function windowBytes(int $minutes, ?int $now = null): array
    {
        $minutes = max(1, min(self::MAX_WINDOW_MINUTES, $minutes));
        $now ??= time();
        $sum = [];
        for ($i = 0; $i < $minutes; $i++) {
            $rows = Redis::hgetall(self::TRAFFIC_KEY . date('YmdHi', $now - $i * 60)) ?: [];
            foreach ($rows as $uid => $bytes) {
                $sum[(int) $uid] = ($sum[(int) $uid] ?? 0) + (int) $bytes;
            }
        }
        return $sum;
    }

    // ---------------------------------------------------------------- 定时评估

    /**
     * 每分钟执行：到期的限速自动结束；按规则开始或结束自动降速。
     *
     * @return array{started: int, ended: int}
     */
    public function evaluate(?int $now = null): array
    {
        $now ??= time();
        $started = 0;

        // 1. 到期的限速
        $ended = SpeedLimit::whereNull('ended_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->update(['ended_at' => $now, 'end_reason' => SpeedLimit::END_EXPIRED]);

        $autoOn = self::settings()['auto_enable'];
        $rules = SpeedRule::all()->keyBy('id');

        // 2. 不再满足条件的自动降速
        $activeAuto = SpeedLimit::whereNull('ended_at')
            ->whereNotIn('source', SpeedLimit::DIRECT_SOURCES)
            ->get();
        if ($activeAuto->isNotEmpty()) {
            $users = User::whereIn('id', $activeAuto->pluck('user_id')->unique())
                ->get(['id', 'plan_id', 'speed_exempt', 'u', 'd', 'transfer_enable'])
                ->keyBy('id');
            foreach ($activeAuto as $row) {
                /** @var SpeedRule|null $rule */
                $rule = $rules->get($row->rule_id);
                $user = $users->get($row->user_id);
                $keep = $autoOn && $rule && $rule->enabled && $user && !$user->speed_exempt
                    && $rule->appliesToPlan($user->plan_id);
                if ($keep && $rule->type === SpeedRule::TYPE_USAGE) {
                    $keep = $this->usageMatches($user, (float) $rule->param('percent', 80));
                }
                if (!$keep) {
                    $row->ended_at = $now;
                    $row->end_reason = SpeedLimit::END_CLEARED;
                    $row->save();
                    $ended++;
                }
            }
        }

        // 3. 触发新的自动降速
        if ($autoOn) {
            foreach ($rules as $rule) {
                if (!$rule->enabled) {
                    continue;
                }
                $started += match ($rule->type) {
                    SpeedRule::TYPE_BURST => $this->applyBurst($rule, $now),
                    SpeedRule::TYPE_USAGE => $this->applyUsage($rule, $now),
                    default => 0,
                };
            }
        }

        if ($started > 0 || $ended > 0) {
            self::changed();
        }
        return ['started' => $started, 'ended' => $ended];
    }

    private function usageMatches(User $user, float $percent): bool
    {
        $total = (int) $user->transfer_enable;
        if ($total <= 0) {
            return false;
        }
        return ((int) $user->u + (int) $user->d) * 100 >= $total * $percent;
    }

    private function applyBurst(SpeedRule $rule, int $now): int
    {
        $window = (int) $rule->param('window_minutes', 10);
        $threshold = (float) $rule->param('threshold_gb', 5) * self::GB;
        $duration = (int) $rule->param('duration_minutes', 30);
        if ($threshold <= 0 || $duration <= 0) {
            return 0;
        }
        $hits = array_filter($this->windowBytes($window, $now), fn (int $b) => $b >= $threshold);
        if (empty($hits)) {
            return 0;
        }
        $already = SpeedLimit::whereNull('ended_at')->where('rule_id', $rule->id)
            ->whereIn('user_id', array_keys($hits))->pluck('user_id')->all();
        $users = User::whereIn('id', array_diff(array_keys($hits), $already))
            ->where('speed_exempt', false)
            ->get(['id', 'plan_id']);
        $count = 0;
        foreach ($users as $user) {
            if (!$rule->appliesToPlan($user->plan_id)) {
                continue;
            }
            SpeedLimit::create([
                'user_id' => $user->id,
                'source' => SpeedRule::TYPE_BURST,
                'rule_id' => $rule->id,
                'speed_limit' => $rule->speed_limit,
                'reason' => sprintf('最近 %d 分钟用了 %s GB（阈值 %s GB）', $window, self::gbText($hits[$user->id]), self::trimNum($rule->param('threshold_gb', 5))),
                'started_at' => $now,
                'expires_at' => $now + $duration * 60,
            ]);
            $count++;
        }
        return $count;
    }

    private function applyUsage(SpeedRule $rule, int $now): int
    {
        $percent = (float) $rule->param('percent', 80);
        if ($percent <= 0) {
            return 0;
        }
        $query = User::query()
            ->where('transfer_enable', '>', 0)
            ->whereRaw('(u + d) * 100 >= transfer_enable * ?', [$percent])
            ->where('banned', 0)
            ->where('speed_exempt', false)
            ->where(fn ($q) => $q->whereNull('expired_at')->orWhere('expired_at', '>=', $now))
            ->whereNotIn('id', SpeedLimit::whereNull('ended_at')->where('rule_id', $rule->id)->select('user_id'));
        if (!empty($rule->plan_ids)) {
            $query->whereIn('plan_id', array_map('intval', $rule->plan_ids));
        }
        $count = 0;
        foreach ($query->get(['id', 'u', 'd', 'transfer_enable']) as $user) {
            $used = round(((int) $user->u + (int) $user->d) * 100 / max(1, (int) $user->transfer_enable));
            SpeedLimit::create([
                'user_id' => $user->id,
                'source' => SpeedRule::TYPE_USAGE,
                'rule_id' => $rule->id,
                'speed_limit' => $rule->speed_limit,
                'reason' => sprintf('本周期已用 %d%%（阈值 %s%%）', $used, self::trimNum($percent)),
                'started_at' => $now,
                'expires_at' => null,
            ]);
            $count++;
        }
        return $count;
    }

    // ---------------------------------------------------------------- 手动操作

    public function addManual(User $user, int $speed, ?int $hours, ?string $reason, ?int $adminId): SpeedLimit
    {
        $now = time();
        // 同一用户只保留一条手动限速，新的替换旧的
        SpeedLimit::whereNull('ended_at')->where('user_id', $user->id)
            ->where('source', SpeedLimit::SOURCE_MANUAL)
            ->update(['ended_at' => $now, 'end_reason' => SpeedLimit::END_RELEASED]);
        $row = SpeedLimit::create([
            'user_id' => $user->id,
            'source' => SpeedLimit::SOURCE_MANUAL,
            'speed_limit' => $speed,
            'reason' => $reason ?: null,
            'admin_id' => $adminId,
            'started_at' => $now,
            'expires_at' => $hours ? $now + $hours * 3600 : null,
        ]);
        self::changed();
        return $row;
    }

    public function release(SpeedLimit $row): void
    {
        if ($row->ended_at !== null) {
            return;
        }
        $row->ended_at = time();
        $row->end_reason = SpeedLimit::END_RELEASED;
        $row->save();
        self::changed();
    }

    public function setExempt(User $user, bool $exempt): void
    {
        $user->speed_exempt = $exempt;
        $user->save();
        if ($exempt) {
            // 加入白名单：结束全部手动和自动限速
            SpeedLimit::whereNull('ended_at')->where('user_id', $user->id)
                ->update(['ended_at' => time(), 'end_reason' => SpeedLimit::END_RELEASED]);
        }
        self::changed();
    }

    // ---------------------------------------------------------------- 生效名单

    /** 限速状态变化后：清掉生效名单缓存和节点用户列表缓存 */
    public static function changed(): void
    {
        Cache::forget(self::MAP_CACHE_KEY);
        ServerService::flushAvailableUsersCache();
    }

    /**
     * 当前可用用户里需要限速的名单（含基础上限），按用户 id 排序。
     *
     * @return list<array{id:int, uuid:string, speed_limit:int, source:string, rule_id:int|null, expires_at:int|null}>
     */
    public function effectiveList(?int $now = null): array
    {
        $now ??= time();
        $rows = SpeedLimit::active($now)->where(function ($q) {
            $q->whereNull('rule_id')->orWhereIn('rule_id', SpeedRule::where('enabled', true)->select('id'));
        })->get(['user_id', 'source', 'rule_id', 'speed_limit', 'expires_at'])->groupBy('user_id');

        $autoOn = self::settings()['auto_enable'];
        $query = User::query()
            ->whereRaw('u + d < transfer_enable')
            ->where('banned', 0)
            ->where(fn ($q) => $q->whereNull('expired_at')->orWhere('expired_at', '>=', $now))
            ->where(function ($q) use ($rows) {
                $q->where('speed_limit', '>', 0);
                if ($rows->isNotEmpty()) {
                    $q->orWhereIn('id', $rows->keys()->all());
                }
            })
            ->orderBy('id');

        $out = [];
        foreach ($query->get(['id', 'uuid', 'speed_limit', 'speed_exempt']) as $user) {
            $best = null;
            if ((int) $user->speed_limit > 0) {
                $best = ['speed_limit' => (int) $user->speed_limit, 'source' => 'plan', 'rule_id' => null, 'expires_at' => null];
            }
            if (!$user->speed_exempt) {
                /** @var Collection<int, SpeedLimit> $limits */
                $limits = $rows->get($user->id, collect());
                foreach ($limits as $l) {
                    if (!in_array($l->source, SpeedLimit::DIRECT_SOURCES, true) && !$autoOn) {
                        continue;
                    }
                    if ($best === null || $l->speed_limit < $best['speed_limit']) {
                        $best = ['speed_limit' => $l->speed_limit, 'source' => $l->source, 'rule_id' => $l->rule_id, 'expires_at' => $l->expires_at];
                    }
                }
            }
            if ($best !== null) {
                $out[] = ['id' => (int) $user->id, 'uuid' => (string) $user->uuid] + $best;
            }
        }
        return $out;
    }

    /**
     * 用户 id => 手动/自动限速里最低的速度（不含套餐上限，节点用户列表本身已带），短暂缓存。
     * 白名单用户的限速在加入白名单时已全部结束，这里不用再查用户表。
     *
     * @return array<int, int>
     */
    public function effectiveMap(): array
    {
        return Cache::remember(self::MAP_CACHE_KEY, 60, function () {
            $autoOn = self::settings()['auto_enable'];
            $rows = SpeedLimit::active()
                ->where(function ($q) {
                    $q->whereNull('rule_id')->orWhereIn('rule_id', SpeedRule::where('enabled', true)->select('id'));
                })
                ->when(!$autoOn, fn ($q) => $q->whereIn('source', SpeedLimit::DIRECT_SOURCES))
                ->get(['user_id', 'speed_limit']);
            $map = [];
            foreach ($rows as $row) {
                $uid = (int) $row->user_id;
                $map[$uid] = isset($map[$uid]) ? min($map[$uid], $row->speed_limit) : $row->speed_limit;
            }
            return $map;
        });
    }

    /**
     * 节点用户列表里把 speed_limit 换成生效速度（与套餐上限取最低）。
     *
     * @param Collection<int, object> $users
     * @return Collection<int, object>
     */
    public function applyToNodeUsers(Collection $users): Collection
    {
        try {
            $map = $this->effectiveMap();
        } catch (\Throwable $e) {
            Log::warning('speed limit map failed: ' . $e->getMessage());
            return $users;
        }
        if (empty($map)) {
            return $users;
        }
        return $users->map(function ($u) use ($map) {
            $id = (int) $u->id;
            if (isset($map[$id])) {
                $base = (int) ($u->speed_limit ?? 0);
                $u = clone $u;
                $u->speed_limit = $base > 0 ? min($base, $map[$id]) : $map[$id];
            }
            return $u;
        });
    }

    // ---------------------------------------------------------------- 展示

    /**
     * 某个用户当前的限速情况（后台用户详情用）。
     *
     * @return array<string, mixed>
     */
    public function userStatus(User $user): array
    {
        $entry = collect($this->effectiveList())->firstWhere('id', $user->id);
        $active = SpeedLimit::active()->where('user_id', $user->id)->with('rule:id,name,enabled')->orderBy('speed_limit')->get();
        return [
            'exempt' => (bool) $user->speed_exempt,
            'base' => (int) $user->speed_limit ?: null,
            'effective' => $entry['speed_limit'] ?? null,
            'effective_source' => $entry['source'] ?? null,
            'auto_enable' => self::settings()['auto_enable'],
            'active' => $active->map(fn (SpeedLimit $l) => $this->present($l))->values(),
        ];
    }

    /**
     * 用户端提示：只在被手动/自动降速时返回，措辞由后台设置。
     *
     * @return array{active: bool, message?: string, until?: int|null}
     */
    public function userNotice(User $user): array
    {
        $settings = self::settings();
        if (!$settings['notice_enable'] || $user->speed_exempt) {
            return ['active' => false];
        }
        // 多处同时使用的限速有单独的提示（ShareGuardService::userNotice），这里不重复
        $rows = SpeedLimit::active()->where('user_id', $user->id)->where('source', '!=', SpeedLimit::SOURCE_SHARE)->get();
        if (!$settings['auto_enable']) {
            $rows = $rows->where('source', SpeedLimit::SOURCE_MANUAL);
        }
        $rows = $rows->filter(fn (SpeedLimit $l) => $l->rule_id === null || SpeedRule::where('id', $l->rule_id)->where('enabled', true)->exists());
        if ($rows->isEmpty()) {
            return ['active' => false];
        }
        if ($rows->contains(fn (SpeedLimit $l) => $l->expires_at === null)) {
            return ['active' => true, 'message' => $settings['notice_long'], 'until' => null];
        }
        $until = (int) $rows->max('expires_at');
        $time = date('Y-m-d', $until) === date('Y-m-d') ? date('H:i', $until) : date('n月j日 H:i', $until);
        return ['active' => true, 'message' => str_replace('{time}', $time, $settings['notice_temp']), 'until' => $until];
    }

    /** @return array<string, mixed> */
    public function present(SpeedLimit $l, ?string $email = null, ?string $adminEmail = null): array
    {
        $now = time();
        $active = $l->ended_at === null && ($l->expires_at === null || $l->expires_at > $now);
        return [
            'id' => $l->id,
            'user_id' => $l->user_id,
            'email' => $email,
            'source' => $l->source,
            'source_name' => SpeedLimit::SOURCE_NAMES[$l->source] ?? $l->source,
            'rule_id' => $l->rule_id,
            'rule_name' => $l->relationLoaded('rule') ? $l->rule?->name : null,
            'speed_limit' => $l->speed_limit,
            'reason' => $l->reason,
            'admin_email' => $adminEmail,
            'started_at' => $l->started_at,
            'expires_at' => $l->expires_at,
            'ended_at' => $l->ended_at ?? ($active ? null : $l->expires_at),
            'end_reason' => $l->end_reason ?? ($active ? null : SpeedLimit::END_EXPIRED),
            'active' => $active,
        ];
    }

    private static function gbText(int $bytes): string
    {
        return self::trimNum(round($bytes / self::GB, 2));
    }

    private static function trimNum(int|float $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
