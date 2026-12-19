<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserTag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 用户规模与付费用户上限。
 *
 * 小团队只服务有限的付费用户：在订付费用户数到上限就自动关闭新用户注册，掉到重开线以下再重新开放。
 * 老用户的登录、续费、升级、买流量包永远不受影响。
 *
 * 口径（页面上展示的数字和关注册用的是同一个数，不做两套）：
 * - 在订付费用户 = 有套餐、没到期（或一次性套餐没有到期时间）、没封禁的账号，一人一票；
 * - 排除：管理员/客服账号、测速专用账号、后台「不计名额」白名单里的用户 ID、带「不计名额」标签的用户；
 * - 排除：免费套餐（所有周期都没有正价）、注册试用套餐、后台勾选排除的套餐；
 * - 精品/普通按当前套餐的线路类型分（套餐标签「精品线路」，与订阅商店一致），其余都算普通。
 *
 * 统计缓存 60 秒；状态有回差：到上限关、掉到重开线才开，避免在边界上反复开关。
 */
class CapacityService
{
    public const SETTING_ENABLE = 'capacity_enable';
    public const SETTING_LIMIT = 'capacity_limit';
    public const SETTING_REOPEN = 'capacity_reopen_at';
    public const SETTING_MODE = 'capacity_mode';
    public const SETTING_PUBLIC_THRESHOLD = 'capacity_public_threshold';
    public const SETTING_BLOCK_NEW_BUYER = 'capacity_block_new_buyer';
    public const SETTING_EXCLUDE_USER_IDS = 'capacity_exclude_user_ids';
    public const SETTING_EXCLUDE_TAGS = 'capacity_exclude_tags';
    public const SETTING_EXCLUDE_PLAN_IDS = 'capacity_exclude_plan_ids';
    /** 自动模式下当前是否处于「已满、注册关闭」，只在状态切换时写 */
    public const SETTING_AUTO_CLOSED = 'capacity_auto_closed';

    public const MODE_AUTO = 'auto';
    public const MODE_OPEN = 'open';
    public const MODE_CLOSED = 'closed';

    public const DEFAULT_LIMIT = 350;
    public const DEFAULT_REOPEN = 340;
    public const DEFAULT_PUBLIC_THRESHOLD = 150;
    public const DEFAULT_EXCLUDE_TAG = '不计名额';

    public const CACHE_KEY = 'capacity_stats_v1';
    public const CACHE_TTL = 60;

    /** @return array{enable:bool,limit:int,reopen_at:int,mode:string,public_threshold:int,block_new_buyer:bool,exclude_user_ids:list<int>,exclude_tags:list<string>,exclude_plan_ids:list<int>} */
    public static function settings(): array
    {
        $limit = max(1, (int) admin_setting(self::SETTING_LIMIT, self::DEFAULT_LIMIT));
        $reopen = (int) admin_setting(self::SETTING_REOPEN, self::DEFAULT_REOPEN);
        $reopen = max(0, min($limit - 1, $reopen));
        $mode = (string) admin_setting(self::SETTING_MODE, self::MODE_AUTO);
        if (!in_array($mode, [self::MODE_AUTO, self::MODE_OPEN, self::MODE_CLOSED], true)) {
            $mode = self::MODE_AUTO;
        }
        $tags = admin_setting(self::SETTING_EXCLUDE_TAGS, null);
        return [
            'enable' => (bool) (int) admin_setting(self::SETTING_ENABLE, 0),
            'limit' => $limit,
            'reopen_at' => $reopen,
            'mode' => $mode,
            'public_threshold' => max(0, (int) admin_setting(self::SETTING_PUBLIC_THRESHOLD, self::DEFAULT_PUBLIC_THRESHOLD)),
            'block_new_buyer' => (bool) (int) admin_setting(self::SETTING_BLOCK_NEW_BUYER, 1),
            'exclude_user_ids' => self::intList(admin_setting(self::SETTING_EXCLUDE_USER_IDS, '')),
            'exclude_tags' => $tags === null ? [self::DEFAULT_EXCLUDE_TAG] : self::stringList($tags),
            'exclude_plan_ids' => self::intList(admin_setting(self::SETTING_EXCLUDE_PLAN_IDS, '')),
        ];
    }

    public static function enabled(): bool
    {
        return (bool) (int) admin_setting(self::SETTING_ENABLE, 0);
    }

    /** @return list<int> */
    public static function intList(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : preg_split('/[\s,，;；]+/u', (string) $raw);
        $ids = [];
        foreach ($parts ?: [] as $p) {
            $n = (int) trim((string) $p);
            if ($n > 0) {
                $ids[$n] = $n;
            }
        }
        ksort($ids);
        return array_values($ids);
    }

    /** @return list<string> */
    public static function stringList(mixed $raw): array
    {
        $parts = is_array($raw) ? $raw : preg_split('/[,，;；\n]+/u', (string) $raw);
        $out = [];
        foreach ($parts ?: [] as $p) {
            $t = trim((string) $p);
            if ($t !== '' && mb_strlen($t) <= 32) {
                $out[$t] = $t;
            }
        }
        return array_values($out);
    }

    /**
     * 不计入名额的套餐：免费套餐（没有任何正价周期）、注册试用套餐、后台勾选排除的套餐。
     *
     * @return array<int,string> 套餐 ID => 排除原因
     */
    public static function excludedPlans(?array $settings = null): array
    {
        $settings ??= self::settings();
        $out = [];
        $tryOut = (int) admin_setting('try_out_plan_id', 0);
        foreach (Plan::query()->get(['id', 'prices']) as $plan) {
            $id = (int) $plan->id;
            if (in_array($id, $settings['exclude_plan_ids'], true)) {
                $out[$id] = '后台设置排除';
            } elseif ($tryOut > 0 && $id === $tryOut) {
                $out[$id] = '注册试用套餐';
            } elseif (!self::hasPositivePrice($plan)) {
                $out[$id] = '免费套餐';
            }
        }
        return $out;
    }

    private static function hasPositivePrice(Plan $plan): bool
    {
        $prices = is_array($plan->prices) ? $plan->prices : [];
        foreach ($prices as $period => $price) {
            if ($period !== Plan::PERIOD_RESET_TRAFFIC && is_numeric($price) && (float) $price > 0) {
                return true;
            }
        }
        return false;
    }

    /** 自动排除的用户（不含套餐维度）：管理员/客服、测速专用账号、白名单 ID、带排除标签的 */
    private static function applyUserExclusions(Builder $q, array $settings): Builder
    {
        $ids = $settings['exclude_user_ids'];
        $probe = (int) admin_setting(SpeedtestAppService::SETTING_PROBE_USER, 0);
        if ($probe > 0) {
            $ids[] = $probe;
        }
        $q->where('is_admin', 0)->where('is_staff', 0);
        if ($ids) {
            $q->whereNotIn('id', $ids);
        }
        if ($settings['exclude_tags']) {
            $tagged = UserTag::query()->select('user_id')->whereIn('tag', $settings['exclude_tags']);
            $q->whereNotIn('id', $tagged);
        }
        return $q;
    }

    /** 在订用户（未叠加任何排除条件） */
    private static function activeQuery(): Builder
    {
        return User::query()
            ->whereNotNull('plan_id')
            ->where('banned', 0)
            ->where(fn ($q) => $q->whereNull('expired_at')->orWhere('expired_at', '>', time()));
    }

    /**
     * 实时统计（不走缓存）。
     *
     * @return array{total:int,premium:int,normal:int,by_plan:array<int,int>,excluded_users:int}
     */
    public static function computeStats(?array $settings = null): array
    {
        $settings ??= self::settings();
        $excludedPlans = self::excludedPlans($settings);

        $q = self::applyUserExclusions(self::activeQuery(), $settings);
        if ($excludedPlans) {
            $q->whereNotIn('plan_id', array_keys($excludedPlans));
        }
        $byPlan = $q->toBase()->groupBy('plan_id')->selectRaw('plan_id, COUNT(*) as cnt')
            ->pluck('cnt', 'plan_id')->map(fn ($c) => (int) $c)->all();

        $premiumIds = [];
        foreach (Plan::query()->whereIn('id', array_keys($byPlan))->get(['id', 'name', 'tags']) as $plan) {
            if (SpeedtestAppService::isPremiumPlan($plan)) {
                $premiumIds[(int) $plan->id] = true;
            }
        }
        $premium = 0;
        $total = 0;
        foreach ($byPlan as $planId => $cnt) {
            $total += $cnt;
            if (isset($premiumIds[(int) $planId])) {
                $premium += $cnt;
            }
        }

        // 被排除的在订用户（测试号、员工、免费套餐等），给后台核对用
        $excludedUsers = self::activeQuery()->count() - $total;

        return [
            'total' => $total,
            'premium' => $premium,
            'normal' => $total - $premium,
            'by_plan' => $byPlan,
            'excluded_users' => max(0, $excludedUsers),
        ];
    }

    /**
     * 当前状态（缓存 60 秒）：统计 + 是否满员关闭注册。
     *
     * @return array{enable:bool,full:bool,reason:?string,mode:string,limit:int,reopen_at:int,total:int,premium:int,normal:int,by_plan:array<int,int>,excluded_users:int,updated_at:int}
     */
    public static function status(): array
    {
        $settings = self::settings();
        $stats = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () use ($settings) {
            return self::computeStats($settings) + ['updated_at' => time()];
        });
        return self::decide($settings, $stats);
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** 按设置和统计决定是否关闭注册；自动模式有回差，状态切换时落库并记日志 */
    private static function decide(array $settings, array $stats): array
    {
        $full = false;
        $reason = null;
        if ($settings['enable']) {
            if ($settings['mode'] === self::MODE_CLOSED) {
                $full = true;
                $reason = 'manual';
            } elseif ($settings['mode'] === self::MODE_AUTO) {
                $prev = (bool) (int) admin_setting(self::SETTING_AUTO_CLOSED, 0);
                if ($stats['total'] >= $settings['limit']) {
                    $closed = true;
                } elseif ($stats['total'] <= $settings['reopen_at']) {
                    $closed = false;
                } else {
                    $closed = $prev;
                }
                if ($closed !== $prev) {
                    admin_setting([self::SETTING_AUTO_CLOSED => $closed ? 1 : 0]);
                    Log::info($closed ? '付费用户已满，自动关闭新用户注册' : '付费用户回落，自动重新开放注册', [
                        'total' => $stats['total'], 'limit' => $settings['limit'], 'reopen_at' => $settings['reopen_at'],
                    ]);
                }
                $full = $closed;
                $reason = $closed ? 'full' : null;
            }
        }

        return [
            'enable' => $settings['enable'],
            'full' => $full,
            'reason' => $reason,
            'mode' => $settings['mode'],
            'limit' => $settings['limit'],
            'reopen_at' => $settings['reopen_at'],
        ] + $stats;
    }

    /**
     * 后台核对用：每个有在订用户的套餐有多少人、算不算名额、属于精品还是普通，以及被排除的用户数。
     *
     * @return array{plans:list<array<string,mixed>>,excluded:array<string,int>}
     */
    public static function breakdown(): array
    {
        $settings = self::settings();
        $excludedPlans = self::excludedPlans($settings);

        $after = self::applyUserExclusions(self::activeQuery(), $settings)->toBase()
            ->groupBy('plan_id')->selectRaw('plan_id, COUNT(*) as cnt')->pluck('cnt', 'plan_id')->all();
        $all = self::activeQuery()->toBase()
            ->groupBy('plan_id')->selectRaw('plan_id, COUNT(*) as cnt')->pluck('cnt', 'plan_id')->all();

        $plans = Plan::query()->whereIn('id', array_keys($all))->orderBy('sort')->get(['id', 'name', 'tags', 'show', 'sell']);
        $rows = [];
        foreach ($plans as $plan) {
            $id = (int) $plan->id;
            $rows[] = [
                'id' => $id,
                'name' => (string) $plan->name,
                'premium' => SpeedtestAppService::isPremiumPlan($plan),
                'show' => (bool) $plan->show,
                'sell' => (bool) $plan->sell,
                'active' => (int) ($all[$id] ?? 0),
                'counted' => isset($excludedPlans[$id]) ? 0 : (int) ($after[$id] ?? 0),
                'excluded_reason' => $excludedPlans[$id] ?? null,
            ];
        }

        // 被用户维度排除的人（只统计套餐本身计入名额的，免费套餐上的不重复算）
        $userLevel = fn (callable $scope) => $scope(self::activeQuery()->whereNotIn('plan_id', array_keys($excludedPlans) ?: [0]))->count();
        $probe = (int) admin_setting(SpeedtestAppService::SETTING_PROBE_USER, 0);
        $excluded = [
            'staff' => $userLevel(fn ($q) => $q->where(fn ($w) => $w->where('is_admin', 1)->orWhere('is_staff', 1))),
            'user_ids' => $settings['exclude_user_ids'] ? $userLevel(fn ($q) => $q->whereIn('id', $settings['exclude_user_ids'])) : 0,
            'tags' => $settings['exclude_tags']
                ? $userLevel(fn ($q) => $q->whereIn('id', UserTag::query()->select('user_id')->whereIn('tag', $settings['exclude_tags'])))
                : 0,
            'probe' => $probe > 0 ? $userLevel(fn ($q) => $q->where('id', $probe)) : 0,
            'plans' => $excludedPlans ? self::activeQuery()->whereIn('plan_id', array_keys($excludedPlans))->count() : 0,
        ];

        return ['plans' => $rows, 'excluded' => $excluded];
    }

    /** 新用户注册是否关闭（功能没开时永远是开放的） */
    public static function registerClosed(): bool
    {
        if (!self::enabled()) {
            return false;
        }
        return self::status()['full'];
    }

    public static function closedMessage(?array $status = null): string
    {
        $status ??= self::status();
        if (($status['reason'] ?? null) === 'manual') {
            return '新用户注册暂时关闭，有空缺时会重新开放。老用户续费不受影响。';
        }
        return '付费用户已满 ' . $status['limit'] . ' 人，新用户注册暂时关闭。有空缺时会重新开放，老用户续费不受影响。';
    }

    /**
     * 给访客和用户看的数据。人数没到公开阈值时不给具体数字，只说名额充足。
     *
     * @return array<string,mixed>
     */
    public static function publicStatus(): array
    {
        if (!self::enabled()) {
            return ['enable' => false];
        }
        $s = self::status();
        $threshold = self::settings()['public_threshold'];
        $showNumbers = $s['full'] || $s['total'] >= $threshold;
        $out = [
            'enable' => true,
            'full' => $s['full'],
            'reason' => $s['reason'],
            'limit' => $s['limit'],
            'show_numbers' => $showNumbers,
            'updated_at' => $s['updated_at'],
        ];
        if ($showNumbers) {
            $out += [
                'total' => $s['total'],
                'premium' => $s['premium'],
                'normal' => $s['normal'],
                'remaining' => max(0, $s['limit'] - $s['total']),
            ];
        }
        if ($s['full']) {
            $out['message'] = self::closedMessage($s);
        }
        return $out;
    }

    /**
     * 「老用户」：买过套餐（有开通中/已完成/已折抵的订单），或账号上现在挂着正式套餐（礼品卡、后台指派）。
     * 满员时老用户续费、升级、到期后回来重新买都不受影响。
     */
    public static function isReturningUser(User $user): bool
    {
        if (!$user->id) {
            return false;
        }
        if ($user->plan_id) {
            $tryOut = (int) admin_setting('try_out_plan_id', 0);
            if ($tryOut <= 0 || (int) $user->plan_id !== $tryOut) {
                return true;
            }
        }
        return Order::where('user_id', $user->id)
            ->whereIn('status', [Order::STATUS_PROCESSING, Order::STATUS_COMPLETED, Order::STATUS_DISCOUNTED])
            ->exists();
    }

    /** 满员时，从没买过套餐的账号不能开通新订阅（否则满员前注册的空号能绕过上限）；不能买时返回原因 */
    public static function newBuyerBlockReason(User $user): ?string
    {
        if (!self::enabled()) {
            return null;
        }
        $settings = self::settings();
        if (!$settings['block_new_buyer']) {
            return null;
        }
        $status = self::status();
        if (!$status['full'] || self::isReturningUser($user)) {
            return null;
        }
        if (in_array((int) $user->id, $settings['exclude_user_ids'], true) || $user->is_admin || $user->is_staff) {
            return null;
        }
        return ($status['reason'] === 'manual' ? '名额暂时关闭' : '付费用户已满 ' . $status['limit'] . ' 人')
            . '，暂时不能开通新订阅。有空缺时会重新开放，可以在「用户规模」页查看。';
    }

    /** @throws ApiException */
    public static function assertCanBuy(User $user): void
    {
        $reason = self::newBuyerBlockReason($user);
        if ($reason !== null) {
            throw new ApiException($reason);
        }
    }
}
