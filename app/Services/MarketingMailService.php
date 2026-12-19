<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendEmailJob;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 自动营销邮件：
 *
 * 1. 用量升级推荐（upgrade）：周期订阅用户本期流量用到阈值（默认 80%）时，推荐补差价升级到下一档更大流量的套餐。
 *    金额直接用下单试算 OrderService::preview 算（含剩余价值折抵、可选优惠码），和用户真去下单看到的一致。
 *    每个流量周期最多一封，且 20 天内不重复。
 * 2. 流失召回（winback）：到期 N 天（默认 7）还没续费的老客户，发一封带回归优惠码的邮件。每个到期周期一封。
 *
 * 两项默认关闭；发送记录写 v2_marketing_log（唯一索引持久去重），后台据此统计 7 天内付款转化。
 * 尊重用户的提醒开关：升级推荐看 remind_traffic，召回看 remind_expire。
 */
class MarketingMailService
{
    public const KIND_UPGRADE = 'upgrade';
    public const KIND_WINBACK = 'winback';

    public const TEMPLATE_UPGRADE = 'usageUpgrade';
    public const TEMPLATE_WINBACK = 'winback';

    public const SETTING_UPGRADE_ENABLE = 'marketing_upgrade_enable';
    public const SETTING_UPGRADE_THRESHOLD = 'marketing_upgrade_threshold';
    public const SETTING_UPGRADE_COUPON = 'marketing_upgrade_coupon';
    public const SETTING_UPGRADE_PLAN_IDS = 'marketing_upgrade_plan_ids';
    public const SETTING_WINBACK_ENABLE = 'marketing_winback_enable';
    public const SETTING_WINBACK_DAYS = 'marketing_winback_days';
    public const SETTING_WINBACK_LOOKBACK = 'marketing_winback_lookback';
    public const SETTING_WINBACK_COUPON = 'marketing_winback_coupon';

    /** 升级推荐：同一用户两封之间至少隔这么久（流量周期是按月的，防止月中重置的套餐一个月收两封） */
    public const UPGRADE_COOLDOWN = 20 * 86400;
    /** 转化统计窗口：邮件发出后这么久内有付款订单算转化 */
    public const CONVERT_WINDOW = 7 * 86400;

    private const PERIOD_ORDER = [
        Plan::PERIOD_MONTHLY, Plan::PERIOD_QUARTERLY, Plan::PERIOD_HALF_YEARLY,
        Plan::PERIOD_YEARLY, Plan::PERIOD_TWO_YEARLY, Plan::PERIOD_THREE_YEARLY,
    ];

    /** @var array<int, Plan>|null 本次运行内的套餐缓存 */
    private ?array $plans = null;

    /**
     * @return array{upgrade: array{enable: bool, threshold: int, coupon: string, plan_ids: list<int>}, winback: array{enable: bool, days: int, lookback: int, coupon: string}}
     */
    public static function settings(): array
    {
        $planIds = array_values(array_filter(array_map('intval', explode(',', (string) admin_setting(self::SETTING_UPGRADE_PLAN_IDS, '')))));
        $days = self::clamp((int) admin_setting(self::SETTING_WINBACK_DAYS, 7), 1, 90);
        return [
            'upgrade' => [
                'enable' => (bool) (int) admin_setting(self::SETTING_UPGRADE_ENABLE, 0),
                'threshold' => self::clamp((int) admin_setting(self::SETTING_UPGRADE_THRESHOLD, 80), 50, 99),
                'coupon' => self::normalizeCode(admin_setting(self::SETTING_UPGRADE_COUPON, '')),
                'plan_ids' => $planIds,
            ],
            'winback' => [
                'enable' => (bool) (int) admin_setting(self::SETTING_WINBACK_ENABLE, 0),
                'days' => $days,
                'lookback' => self::clamp((int) admin_setting(self::SETTING_WINBACK_LOOKBACK, 30), $days + 1, 365),
                'coupon' => self::normalizeCode(admin_setting(self::SETTING_WINBACK_COUPON, '')),
            ],
        ];
    }

    /**
     * 两个优惠码现在能不能用（给后台显示）。升级推荐的码可以不填；召回的码必填，不可用时召回整体暂停。
     *
     * @return array{upgrade: array{valid: bool, problem: ?string, desc: ?string, expire: ?int}, winback: array{valid: bool, problem: ?string, desc: ?string, expire: ?int}}
     */
    public static function couponStatus(): array
    {
        $s = self::settings();
        $one = function (string $code, bool $required): array {
            if ($code === '') {
                return ['valid' => !$required, 'problem' => $required ? '没有配置回归优惠码' : null, 'desc' => null, 'expire' => null];
            }
            $coupon = Coupon::where('code', $code)->first();
            $problem = self::couponProblem($coupon);
            return [
                'valid' => $problem === null,
                'problem' => $problem,
                'desc' => $coupon ? TrialUpgradeMailService::couponDesc($coupon) : null,
                'expire' => $coupon?->ended_at ? (int) $coupon->ended_at : null,
            ];
        };
        return [
            'upgrade' => $one($s['upgrade']['coupon'], false),
            'winback' => $one($s['winback']['coupon'], true),
        ];
    }

    /**
     * 跑一轮。$dryRun 只统计不发；$ignoreEnable 用于后台「预览名单」（开关关着也能看会发给谁）。
     *
     * @param list<string>|null $kinds 只跑哪几项，null = 全部
     * @return array<string, array{enabled: bool, blocked: ?string, sent: int, samples: list<array<string, mixed>>}>
     */
    public function run(bool $dryRun = false, bool $ignoreEnable = false, ?array $kinds = null, ?int $now = null, int $sampleLimit = 10): array
    {
        $now ??= time();
        $this->plans = null;
        $s = self::settings();
        $result = [];
        foreach ([self::KIND_UPGRADE, self::KIND_WINBACK] as $kind) {
            if ($kinds !== null && !in_array($kind, $kinds, true)) {
                continue;
            }
            $enabled = $s[$kind]['enable'];
            $result[$kind] = ['enabled' => $enabled, 'blocked' => null, 'sent' => 0, 'samples' => []];
            if (!$enabled && !$ignoreEnable) {
                continue;
            }
            $kind === self::KIND_UPGRADE
                ? $this->runUpgrade($s['upgrade'], $dryRun, $now, $sampleLimit, $result[$kind])
                : $this->runWinback($s['winback'], $dryRun, $now, $sampleLimit, $result[$kind]);
        }
        return $result;
    }

    // ───────────────────────────── 用量升级推荐 ─────────────────────────────

    /** @param array{enable: bool, threshold: int, coupon: string, plan_ids: list<int>} $cfg */
    private function runUpgrade(array $cfg, bool $dryRun, int $now, int $sampleLimit, array &$out): void
    {
        $coupon = null;
        if ($cfg['coupon'] !== '') {
            $c = Coupon::where('code', $cfg['coupon'])->first();
            // 码不可用时照样推荐升级，只是不带码
            $coupon = self::couponProblem($c, $now) === null ? $c : null;
        }
        User::query()
            ->where('banned', 0)
            ->whereNotNull('email')
            ->where('remind_traffic', 1)
            ->whereNotNull('plan_id')
            ->when($cfg['plan_ids'] !== [], fn ($q) => $q->whereIn('plan_id', $cfg['plan_ids']))
            ->whereNotNull('expired_at')
            ->where('expired_at', '>', $now)
            ->where('transfer_enable', '>', 0)
            ->whereRaw('(u + d) >= transfer_enable * ?', [$cfg['threshold'] / 100])
            ->chunkById(200, function ($users) use ($dryRun, $now, $sampleLimit, $coupon, &$out) {
                foreach ($users as $user) {
                    /** @var User $user */
                    $cycleKey = $user->plan_id . ':' . (int) $user->getRawOriginal('last_reset_at');
                    if ($this->logged($user->id, self::KIND_UPGRADE, $cycleKey)
                        || $this->recentlyLogged($user->id, self::KIND_UPGRADE, $now - self::UPGRADE_COOLDOWN)
                        || $this->hasPendingOrder($user->id)) {
                        continue;
                    }
                    $offer = $this->upgradeOffer($user, $coupon);
                    if ($offer === null) {
                        continue;
                    }
                    if ($dryRun) {
                        $out['sent']++;
                        if (count($out['samples']) < $sampleLimit) {
                            $out['samples'][] = ['user_id' => $user->id, 'email' => $user->email, 'text' => "{$offer['vars']['plan_name']} → {$offer['vars']['target_plan_name']}，补 {$offer['vars']['pay_amount']}" . ($offer['coupon'] ? "（用码 {$offer['coupon']}）" : '')];
                        }
                        continue;
                    }
                    $inserted = DB::table('v2_marketing_log')->insertOrIgnore([
                        'user_id' => $user->id,
                        'kind' => self::KIND_UPGRADE,
                        'cycle_key' => $cycleKey,
                        'plan_id' => $user->plan_id,
                        'target_plan_id' => $offer['target']->id,
                        'coupon_code' => $offer['coupon'],
                        'amount' => $offer['amount'],
                        'created_at' => $now,
                    ]);
                    if ($inserted < 1) {
                        continue;
                    }
                    SendEmailJob::dispatch([
                        'email' => $user->email,
                        'subject' => "流量已用 {$offer['vars']['used_percent']}%，升级到{$offer['vars']['target_plan_name']}只需补 {$offer['vars']['pay_amount']}",
                        'template_name' => self::TEMPLATE_UPGRADE,
                        'template_value' => $offer['vars'],
                    ]);
                    $out['sent']++;
                }
            });
    }

    /**
     * 给这个用户找升级目标并算补差价：同周期、流量更大的套餐里从小到大试，第一个能买的就是。
     * 先带码试算，码对该用户/套餐不适用就不带码再算一次。
     *
     * @return array{target: Plan, coupon: ?string, amount: int, vars: array<string, string>}|null
     */
    public function upgradeOffer(User $user, ?Coupon $coupon): ?array
    {
        $plans = $this->plans();
        $current = $plans[(int) $user->plan_id] ?? null;
        if (!$current) {
            return null;
        }
        $period = $this->currentPeriod($user, $current);
        if ($period === null) {
            return null;
        }
        // 体验套餐等买不了的目标由下单试算（validatePurchase）挡掉，自动换下一档
        $candidates = array_filter($plans, fn (Plan $p) => $p->id !== $current->id
            && (int) $p->transfer_enable > (int) $current->transfer_enable
            && (float) ($p->prices[$period] ?? 0) > 0);
        usort($candidates, fn (Plan $a, Plan $b) => [(int) $a->transfer_enable, (float) $a->prices[$period]] <=> [(int) $b->transfer_enable, (float) $b->prices[$period]]);

        foreach (array_slice($candidates, 0, 3) as $target) {
            $preview = null;
            $usedCoupon = null;
            foreach ($coupon ? [$coupon->code, null] : [null] as $code) {
                try {
                    $preview = OrderService::preview($user, $target, $period, $code);
                    $usedCoupon = $code;
                    break;
                } catch (ApiException) {
                    $preview = null;
                }
            }
            if ($preview === null) {
                continue;
            }
            $amount = (int) $preview['payable_amount'] + (int) $preview['balance_amount'];
            $percent = (int) floor(((int) $user->u + (int) $user->d) / max(1, (int) $user->transfer_enable) * 100);
            $vars = [
                'name' => (string) admin_setting('app_name', 'XBoard'),
                'url' => (string) admin_setting('app_url'),
                'used_percent' => (string) $percent,
                'plan_name' => (string) $current->name,
                'target_plan_name' => (string) $target->name,
                'target_transfer' => $target->transfer_enable . ' GB',
                'period_name' => self::periodName($period),
                'target_price' => '¥' . self::money((int) $preview['original_amount']),
                'pay_amount' => '¥' . self::money($amount),
                'surplus_text' => (int) $preview['surplus_amount'] > 0 ? '当前套餐剩余价值已抵扣 ¥' . self::money((int) $preview['surplus_amount']) : '',
                'coupon_code' => '',
                'coupon_desc' => '',
                'coupon_expire' => '',
            ];
            if ($usedCoupon !== null && $coupon !== null) {
                $vars['coupon_code'] = (string) $coupon->code;
                $vars['coupon_desc'] = TrialUpgradeMailService::couponDesc($coupon);
                $vars['coupon_expire'] = $coupon->ended_at ? date('Y-m-d', (int) $coupon->ended_at) : '长期有效';
            }
            return ['target' => $target, 'coupon' => $usedCoupon, 'amount' => $amount, 'vars' => $vars];
        }
        return null;
    }

    // ───────────────────────────── 流失召回 ─────────────────────────────

    /** @param array{enable: bool, days: int, lookback: int, coupon: string} $cfg */
    private function runWinback(array $cfg, bool $dryRun, int $now, int $sampleLimit, array &$out): void
    {
        $coupon = $cfg['coupon'] === '' ? null : Coupon::where('code', $cfg['coupon'])->first();
        $problem = $cfg['coupon'] === '' ? '没有配置回归优惠码' : self::couponProblem($coupon, $now);
        if ($problem !== null) {
            // 召回邮件的核心就是优惠码，码不可用就整体暂停，不发空邮件
            $out['blocked'] = $problem;
            return;
        }

        User::query()
            ->where('banned', 0)
            ->whereNotNull('email')
            ->where('remind_expire', 1)
            ->whereNotNull('plan_id')
            ->whereNotNull('expired_at')
            ->where('expired_at', '<=', $now - $cfg['days'] * 86400)
            ->where('expired_at', '>', $now - $cfg['lookback'] * 86400)
            // 只召回付过款的老客户
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('v2_order')
                ->whereColumn('v2_order.user_id', 'v2_user.id')
                ->where('v2_order.status', Order::STATUS_COMPLETED))
            ->chunkById(200, function ($users) use ($dryRun, $now, $sampleLimit, $coupon, &$out) {
                foreach ($users as $user) {
                    /** @var User $user */
                    $cycleKey = (string) (int) $user->getRawOriginal('expired_at');
                    if ($this->logged($user->id, self::KIND_WINBACK, $cycleKey) || $this->hasPendingOrder($user->id)) {
                        continue;
                    }
                    $offer = $this->winbackOffer($user, $coupon, $now);
                    if ($offer === null) {
                        continue;
                    }
                    if ($dryRun) {
                        $out['sent']++;
                        if (count($out['samples']) < $sampleLimit) {
                            $out['samples'][] = ['user_id' => $user->id, 'email' => $user->email, 'text' => "{$offer['vars']['plan_name']}，到期 {$offer['vars']['expired_days']} 天" . ($offer['vars']['price_text'] ? "，{$offer['vars']['price_text']}" : '')];
                        }
                        continue;
                    }
                    $inserted = DB::table('v2_marketing_log')->insertOrIgnore([
                        'user_id' => $user->id,
                        'kind' => self::KIND_WINBACK,
                        'cycle_key' => $cycleKey,
                        'plan_id' => $user->plan_id,
                        'target_plan_id' => $user->plan_id,
                        'coupon_code' => $coupon->code,
                        'amount' => $offer['amount'],
                        'created_at' => $now,
                    ]);
                    if ($inserted < 1) {
                        continue;
                    }
                    SendEmailJob::dispatch([
                        'email' => $user->email,
                        'subject' => "好久不见，回来续费享{$offer['vars']['coupon_desc']}",
                        'template_name' => self::TEMPLATE_WINBACK,
                        'template_value' => $offer['vars'],
                    ]);
                    $out['sent']++;
                }
            });
    }

    /**
     * 召回邮件内容。码对这个用户不能用（例如每人限用次数已用完）返回 null，不发。
     * 码只是不适用于他原来的套餐/周期时照样发，只是不写「用码后价格」。
     *
     * @return array{amount: ?int, vars: array<string, string>}|null
     */
    public function winbackOffer(User $user, Coupon $coupon, int $now): ?array
    {
        $plan = $this->plans()[(int) $user->plan_id] ?? Plan::find($user->plan_id);
        $period = $plan ? ($this->currentPeriod($user, $plan) ?? Plan::PERIOD_MONTHLY) : Plan::PERIOD_MONTHLY;

        $applies = true;
        $svc = new CouponService($coupon->code);
        $svc->setUserId($user->id);
        $svc->setPlanId($plan?->id);
        $svc->setPeriod($period);
        try {
            $svc->check();
        } catch (ApiException) {
            $applies = false;
            $svc->setPlanId(null);
            $svc->period = null;
            try {
                $svc->check();
            } catch (ApiException) {
                return null;
            }
        }

        $priceText = '';
        $amount = null;
        $price = $plan ? (float) ($plan->prices[$period] ?? 0) : 0;
        if ($applies && $plan && $price > 0) {
            $cents = (int) round($price * 100);
            $discount = (int) $coupon->type === 1 ? (int) $coupon->value : (int) round($cents * ((int) $coupon->value / 100));
            $amount = max(0, $cents - min($discount, $cents));
            $priceText = "{$plan->name}（" . self::periodName($period) . '）¥' . self::money($cents) . '，用码后 ¥' . self::money($amount);
        }

        $expiredAt = (int) $user->getRawOriginal('expired_at');
        return [
            'amount' => $amount,
            'vars' => [
                'name' => (string) admin_setting('app_name', 'XBoard'),
                'url' => (string) admin_setting('app_url'),
                'plan_name' => (string) ($plan->name ?? '订阅'),
                'expired_date' => date('Y-m-d', $expiredAt),
                'expired_days' => (string) max(1, intdiv($now - $expiredAt, 86400)),
                'coupon_code' => (string) $coupon->code,
                'coupon_desc' => TrialUpgradeMailService::couponDesc($coupon),
                'coupon_expire' => $coupon->ended_at ? date('Y-m-d', (int) $coupon->ended_at) : '长期有效',
                'price_text' => $priceText,
            ],
        ];
    }

    // ───────────────────────────── 统计 ─────────────────────────────

    /**
     * 近 $days 天每项的发送数、7 天内付款转化数和转化订单金额（分）。
     *
     * @return array<string, array{sent: int, converted: int, revenue: int}>
     */
    public static function stats(int $days = 30, ?int $now = null): array
    {
        $now ??= time();
        $since = $now - $days * 86400;
        $out = [];
        foreach ([self::KIND_UPGRADE, self::KIND_WINBACK] as $kind) {
            $rows = DB::table('v2_marketing_log as m')
                ->where('m.kind', $kind)
                ->where('m.created_at', '>=', $since)
                ->select('m.id')
                ->selectSub(self::convertedOrderQuery('sum(o.total_amount + coalesce(o.balance_amount, 0))'), 'revenue')
                ->selectSub(self::convertedOrderQuery('count(*)'), 'orders')
                ->get();
            $out[$kind] = [
                'sent' => $rows->count(),
                'converted' => $rows->filter(fn ($r) => (int) $r->orders > 0)->count(),
                'revenue' => (int) $rows->sum(fn ($r) => (int) $r->revenue),
            ];
        }
        return $out;
    }

    /** 某条营销记录发出后 7 天内该用户的已付款订单（开通中/已完成） */
    public static function convertedOrderQuery(string $aggregate): \Illuminate\Database\Query\Builder
    {
        return DB::table('v2_order as o')
            ->selectRaw($aggregate)
            ->whereColumn('o.user_id', 'm.user_id')
            ->whereIn('o.status', [Order::STATUS_PROCESSING, Order::STATUS_COMPLETED])
            ->whereColumn('o.created_at', '>=', 'm.created_at')
            ->whereRaw('o.created_at <= m.created_at + ?', [self::CONVERT_WINDOW]);
    }

    // ───────────────────────────── 工具 ─────────────────────────────

    /** 码当前能不能用；能用返回 null。和体验包升级邮件同一套校验 */
    public static function couponProblem(?Coupon $coupon, ?int $now = null): ?string
    {
        if (!$coupon) {
            return '优惠码不存在';
        }
        return TrialUpgradeMailService::couponProblem($coupon, $now);
    }

    /** @return array<int, Plan> */
    private function plans(): array
    {
        if ($this->plans === null) {
            $this->plans = Plan::query()->get()->keyBy('id')->all();
        }
        return $this->plans;
    }

    /**
     * 用户当前的付费周期：取当前套餐最近一笔已完成的周期订单；查不到就用该套餐最短的有价周期。
     */
    private function currentPeriod(User $user, Plan $plan): ?string
    {
        $last = Order::where('user_id', $user->id)
            ->where('plan_id', $plan->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->whereNotIn('period', [Plan::PERIOD_RESET_TRAFFIC, 'reset_price', Plan::PERIOD_ONETIME, 'onetime_price'])
            ->orderByDesc('id')
            ->value('period');
        if ($last) {
            $key = PlanService::getPeriodKey((string) $last);
            if (in_array($key, self::PERIOD_ORDER, true)) {
                return $key;
            }
        }
        foreach (self::PERIOD_ORDER as $p) {
            if ((float) ($plan->prices[$p] ?? 0) > 0) {
                return $p;
            }
        }
        return null;
    }

    private function logged(int $userId, string $kind, string $cycleKey): bool
    {
        return DB::table('v2_marketing_log')->where('user_id', $userId)->where('kind', $kind)->where('cycle_key', $cycleKey)->exists();
    }

    private function recentlyLogged(int $userId, string $kind, int $since): bool
    {
        return DB::table('v2_marketing_log')->where('user_id', $userId)->where('kind', $kind)->where('created_at', '>', $since)->exists();
    }

    private function hasPendingOrder(int $userId): bool
    {
        return Order::where('user_id', $userId)->where('status', Order::STATUS_PENDING)->exists();
    }

    public static function periodName(string $period): string
    {
        return Plan::getAvailablePeriods()[$period]['name'] ?? $period;
    }

    /** 分 → 元：整数不带小数，否则两位 */
    public static function money(int $cents): string
    {
        return $cents % 100 === 0 ? (string) intdiv($cents, 100) : number_format($cents / 100, 2, '.', '');
    }

    private static function clamp(int $v, int $min, int $max): int
    {
        return max($min, min($max, $v));
    }

    private static function normalizeCode(mixed $code): string
    {
        return strtoupper(trim((string) $code));
    }
}
