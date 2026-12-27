<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Plan;
use App\Models\TrafficPack;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 流量加油包：卖给本期流量快用完或已用完的用户，付款后立即加流量。
 *
 * 规则：
 * - 先用套餐流量，再用加油包；没用完的加油包在流量重置后保留，用完为止。
 * - 套餐到期后加油包跟着停用，续费或换套餐后继续能用。
 * - 已用流量达到后台设置的比例才能买；体验套餐不能买；不能用优惠码。
 *
 * v2_user.transfer_enable 一直是「套餐流量 + 其它赠送 + 加油包余量」，节点和订阅按它判断，不用改；
 * v2_user.pack_traffic 记其中有多少属于加油包，已用流量清零时用 settle() 扣掉本期实际用掉的部分。
 */
class TrafficPackService
{
    public const SETTING_ENABLE = 'traffic_pack_enable';
    public const SETTING_THRESHOLD = 'traffic_pack_threshold';
    public const DEFAULT_THRESHOLD = 80;
    public const GB = 1073741824;

    /** @return array{enable:bool,threshold:int} */
    public static function settings(): array
    {
        return [
            'enable' => (bool) (int) admin_setting(self::SETTING_ENABLE, 0),
            'threshold' => max(0, min(100, (int) admin_setting(self::SETTING_THRESHOLD, self::DEFAULT_THRESHOLD))),
        ];
    }

    /** @return Collection<int,TrafficPack> 该用户当前套餐能买的加油包 */
    public static function packsFor(User $user): Collection
    {
        if (!$user->plan_id) {
            return collect();
        }
        return TrafficPack::where('show', true)->orderBy('sort')->orderBy('traffic_gb')->get()
            ->filter(fn (TrafficPack $p) => $p->availableForPlan((int) $user->plan_id))
            ->values();
    }

    /** 不能买的原因；能买返回 null */
    public static function blockReason(User $user): ?string
    {
        $s = self::settings();
        if (!$s['enable']) {
            return '流量加油包暂未开放';
        }
        if (!$user->plan_id || !app(UserService::class)->isAvailable($user)) {
            return '当前没有有效套餐，请先购买或续费套餐';
        }
        if (PlanService::isTrialPlan((int) $user->plan_id)) {
            return '体验套餐不能购买加油包，请直接升级正式套餐';
        }
        // 整数比较，不受取整影响：刚好到比例就能买
        if (self::usedBytes($user) * 100 < (int) $user->transfer_enable * $s['threshold']) {
            return "已用流量达到 {$s['threshold']}% 后才能购买加油包";
        }
        return null;
    }

    /** 首页展示用：能不能买、加油包还剩多少（字节） */
    public static function summary(User $user): array
    {
        return [
            'can_buy' => self::blockReason($user) === null && self::packsFor($user)->isNotEmpty(),
            'remaining' => self::remaining($user),
        ];
    }

    private static function usedBytes(User $user): int
    {
        return (int) $user->u + (int) $user->d;
    }

    /** 加油包此刻还剩多少字节：先扣套餐流量，超出的部分才算加油包用掉的 */
    public static function remaining(User $user): int
    {
        $total = (int) $user->transfer_enable;
        $pack = min(max(0, (int) $user->pack_traffic), max(0, $total));
        return max(0, min($pack, $total - self::usedBytes($user)));
    }

    /**
     * 已用流量清零前调用：把本期用掉的加油包从总流量里扣掉，只留没用完的部分。
     * 只改模型属性，由调用方和清零一起保存。
     */
    public static function settle(User $user): void
    {
        if ((int) $user->pack_traffic <= 0) {
            return;
        }
        $remaining = self::remaining($user);
        $user->transfer_enable = max(0, (int) $user->transfer_enable - (int) $user->pack_traffic) + $remaining;
        $user->pack_traffic = $remaining;
    }

    /** 开通/续费/换套餐时的总流量：套餐流量 + 账号上的加油包 */
    public static function quotaFor(User $user, Plan $plan): int
    {
        return (int) $plan->transfer_enable * self::GB + max(0, (int) $user->pack_traffic);
    }

    /** 订单开通：加到总流量上，不动套餐、到期时间和已用流量。只改模型属性，由调用方保存 */
    public static function apply(User $user, Order $order): void
    {
        $bytes = (int) $order->pack_gb * self::GB;
        if ($bytes <= 0) {
            throw new \RuntimeException('加油包订单缺少流量数');
        }
        $user->transfer_enable = (int) $user->transfer_enable + $bytes;
        $user->pack_traffic = max(0, (int) $user->pack_traffic) + $bytes;
    }

    /** 订阅里的用量信息有缓存，到账后清掉 */
    public static function forgetCache(User $user): void
    {
        Cache::forget("user_traffic_{$user->id}");
        Cache::forget("user_subscription_{$user->token}");
    }

    /** 后台统计：近 30 天和累计卖出的单数、GB、实付（分） */
    public static function stats(): array
    {
        $agg = fn (int $from) => Order::where('period', Plan::PERIOD_TRAFFIC_PACK)
            ->where('status', Order::STATUS_COMPLETED)
            ->where('created_at', '>=', $from)
            ->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(pack_gb),0) AS gb, COALESCE(SUM(total_amount + COALESCE(balance_amount,0)),0) AS amount, COUNT(DISTINCT user_id) AS users')
            ->toBase()->first();
        $row = fn ($r) => ['count' => (int) $r->cnt, 'gb' => (int) $r->gb, 'amount' => (int) $r->amount, 'users' => (int) $r->users];
        return ['month' => $row($agg(time() - 30 * 86400)), 'total' => $row($agg(0))];
    }

    /** @return array<int,int> 每个加油包卖出的单数 */
    public static function soldCounts(): array
    {
        return Order::where('period', Plan::PERIOD_TRAFFIC_PACK)->where('status', Order::STATUS_COMPLETED)
            ->selectRaw('pack_id, COUNT(*) AS cnt')->groupBy('pack_id')->pluck('cnt', 'pack_id')
            ->map(fn ($n) => (int) $n)->all();
    }
}
