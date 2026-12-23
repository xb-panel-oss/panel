<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Coupon;
use App\Models\TelegramCouponClaim;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 后台订单里显示「用了哪张优惠码、码从哪来」。
 *
 * v2_coupon 没有来源字段，按发码时留下的痕迹判断：
 * - 个人码（一定准确）：群领取（only_user_id / 领取记录）、好友邀请码（user_id）、抽奖（LT 开头 + 固定名称前缀）；
 * - 公共码：按它被用在哪些地方判断（节日活动、活动中心、营销邮件），可能同时有多个；都没有就是后台手动创建。
 */
class CouponSourceService
{
    private const LOTTERY_NAME = '抽奖 · ';

    /**
     * @param iterable<int|string|null> $couponIds
     * @return array<int, array{id: int, code: string|null, name: string|null, type: int|null, value: int|null, sources: list<array{key: string, label: string, detail: string|null}>}>
     */
    public static function describe(iterable $couponIds): array
    {
        $ids = collect($couponIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $coupons = Coupon::query()->whereIn('id', $ids)->get()->keyBy('id');
        $claims = TelegramCouponClaim::query()->whereIn('coupon_id', $ids)->get()->keyBy('coupon_id');
        $owners = User::query()->whereIn('id', $coupons->pluck('user_id')->filter()->unique())->pluck('email', 'id');
        $placements = self::placements($coupons->all());

        $out = [];
        foreach ($ids as $id) {
            $coupon = $coupons->get($id);
            $claim = $claims->get($id);
            if ($claim || $coupon?->only_user_id) {
                $sources = [self::source('telegram', 'Telegram 群领取')];
            } elseif (!$coupon) {
                $sources = [self::source('deleted', '优惠码已删除')];
            } elseif ($coupon->user_id) {
                $sources = [self::source('invite', '好友邀请码', $owners[$coupon->user_id] ?? "用户 #{$coupon->user_id}")];
            } elseif (self::isLottery($coupon)) {
                // 名称格式：抽奖 · 奖品名 · 用户 ID
                $prize = preg_replace('/ · 用户 \d+$/u', '', mb_substr((string) $coupon->name, mb_strlen(self::LOTTERY_NAME)));
                $sources = [self::source('lottery', '抽奖中奖', $prize)];
            } else {
                $sources = $placements[$id] ?? [self::source('admin', '后台创建')];
            }
            $out[$id] = [
                'id' => $id,
                'code' => $coupon->code ?? $claim?->code,
                'name' => $coupon?->name,
                'type' => $coupon ? (int) $coupon->type : null,
                'value' => $coupon ? (int) $coupon->value : null,
                'sources' => $sources,
            ];
        }
        return $out;
    }

    private static function isLottery(Coupon $coupon): bool
    {
        return str_starts_with((string) $coupon->code, 'LT') && str_starts_with((string) $coupon->name, self::LOTTERY_NAME);
    }

    /**
     * 公共码被用在哪些地方。
     *
     * @param array<int, Coupon> $coupons
     * @return array<int, list<array{key: string, label: string, detail: string|null}>>
     */
    private static function placements(array $coupons): array
    {
        if (!$coupons) {
            return [];
        }
        $out = [];

        $campaign = CampaignService::config();
        $used = [[$campaign['main']['coupon_id'], $campaign['main']['title']]];
        foreach ($campaign['flashes'] as $flash) {
            $used[] = [$flash['coupon_id'], $flash['title']];
        }
        foreach ($used as [$couponId, $title]) {
            if ($couponId && isset($coupons[$couponId])) {
                $out[$couponId][] = self::source('campaign', '节日活动', $title);
            }
        }

        $activities = Activity::query()->whereIn('coupon_id', array_keys($coupons))->orderBy('id')->get(['id', 'title', 'coupon_id']);
        foreach ($activities as $activity) {
            $out[(int) $activity->coupon_id][] = self::source('activity', '活动中心', $activity->title);
        }

        // 邮件用的码：当前设置 + 发送记录（设置里换过码以后，旧订单仍能认出来）
        $idByCode = [];
        foreach ($coupons as $id => $coupon) {
            $idByCode[strtoupper((string) $coupon->code)] = $id;
        }
        $marketing = MarketingMailService::settings();
        $mail = [
            [TrialUpgradeMailService::couponCode(), 'trial_mail'],
            [TrialUpgradeMailService::DEFAULT_COUPON, 'trial_mail'],
            [$marketing['upgrade']['coupon'], 'upgrade_mail'],
            [$marketing['winback']['coupon'], 'winback_mail'],
        ];
        $logs = DB::table('v2_marketing_log')
            ->whereIn('coupon_code', array_map(fn (Coupon $c) => $c->code, array_values($coupons)))
            ->distinct()->get(['coupon_code', 'kind']);
        foreach ($logs as $log) {
            $mail[] = [$log->coupon_code, $log->kind . '_mail'];
        }
        $labels = ['trial_mail' => '体验升级邮件', 'upgrade_mail' => '用量升级邮件', 'winback_mail' => '流失召回邮件'];
        $seen = [];
        foreach ($mail as [$code, $key]) {
            $id = $idByCode[strtoupper((string) $code)] ?? null;
            if ($id === null || !isset($labels[$key]) || isset($seen["$id:$key"])) {
                continue;
            }
            $seen["$id:$key"] = true;
            $out[$id][] = self::source($key, $labels[$key]);
        }

        return $out;
    }

    /** @return array{key: string, label: string, detail: string|null} */
    private static function source(string $key, string $label, ?string $detail = null): array
    {
        return ['key' => $key, 'label' => $label, 'detail' => $detail === '' ? null : $detail];
    }
}
