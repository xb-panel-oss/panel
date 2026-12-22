<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\LotteryChance;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 节日活动（如圣诞+元旦「冬日福利季」、农历新年）：一个有专属页面和氛围（下雪、节日音乐）的大活动，
 * 把已有的优惠码、签到、抽奖、充值赠送、Telegram 引流串在一起展示。
 *
 * 优惠都来自已有模块，这里只存「展示和编排」的配置（v2_settings.campaign_config，JSON），另外：
 *  - 完成 Telegram 绑定 + 关注频道，一次性送翻牌次数（来源见 telegramSource，ref_id=用户 ID）
 *  - 活动期内下单送的抽奖次数按订单周期给（覆盖抽奖设置里固定的「下单送 N 次」）
 */
class CampaignService
{
    public const SETTING = 'campaign_config';
    public const MAX_FLASHES = 6;
    /** 页面主题：winter 冬日雪夜（圣诞+元旦），spring 新春（农历新年） */
    public const THEMES = ['winter', 'spring'];
    /** 频道关注状态查询结果缓存，避免用户反复点按钮刷 Telegram 接口 */
    private const MEMBER_CACHE_TTL = 60;

    public const ORDER_PERIODS = [
        Plan::PERIOD_MONTHLY, Plan::PERIOD_QUARTERLY, Plan::PERIOD_HALF_YEARLY, Plan::PERIOD_YEARLY,
        Plan::PERIOD_TWO_YEARLY, Plan::PERIOD_THREE_YEARLY, Plan::PERIOD_ONETIME,
    ];

    public const PERIOD_LABELS = [
        Plan::PERIOD_MONTHLY => '月付',
        Plan::PERIOD_QUARTERLY => '季付',
        Plan::PERIOD_HALF_YEARLY => '半年付',
        Plan::PERIOD_YEARLY => '年付',
        Plan::PERIOD_TWO_YEARLY => '两年付',
        Plan::PERIOD_THREE_YEARLY => '三年付',
        Plan::PERIOD_ONETIME => '一次性',
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'enable' => false,
            'theme' => 'winter',
            'title' => '星屿冬日福利季',
            'subtitle' => '圣诞与新年，一起过',
            'start_at' => 0,
            'end_at' => 0,
            'popup' => true,
            'home' => true,
            'snow' => true,
            'music' => true,
            'music_url' => '',
            'music_start_at' => 0,
            'music_end_at' => 0,
            'main' => ['coupon_id' => null, 'title' => '季付、半年付、年付通用', 'note' => '每人 1 次 · 月付不参与'],
            'flashes' => [],
            'giftcard_note' => '',
            'tg_enable' => true,
            'tg_chances' => 2,
            'order_chances' => [],
        ];
    }

    /** @return array<string, mixed> */
    public static function config(): array
    {
        $raw = admin_setting(self::SETTING, '');
        $saved = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        return self::normalize($saved);
    }

    /**
     * 清洗、补默认值。后台保存和读取都走这里。
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public static function normalize(array $in): array
    {
        $d = self::defaults();
        $str = fn ($v, int $max) => mb_substr(trim((string) $v), 0, $max);
        $ts = fn ($v) => max(0, (int) $v);
        $main = is_array($in['main'] ?? null) ? $in['main'] : [];
        $flashes = [];
        foreach (array_slice(is_array($in['flashes'] ?? null) ? $in['flashes'] : [], 0, self::MAX_FLASHES) as $f) {
            if (!is_array($f)) {
                continue;
            }
            $flashes[] = [
                'title' => $str($f['title'] ?? '', 32),
                'note' => $str($f['note'] ?? '', 64),
                'start_at' => $ts($f['start_at'] ?? 0),
                'end_at' => $ts($f['end_at'] ?? 0),
                'coupon_id' => !empty($f['coupon_id']) ? (int) $f['coupon_id'] : null,
                'total' => max(0, min(100000, (int) ($f['total'] ?? 0))),
            ];
        }
        usort($flashes, fn ($a, $b) => $a['start_at'] <=> $b['start_at']);
        $orderChances = [];
        foreach (self::ORDER_PERIODS as $p) {
            $v = (int) (($in['order_chances'] ?? [])[$p] ?? 0);
            if ($v > 0) {
                $orderChances[$p] = min(100, $v);
            }
        }
        $musicUrl = $str($in['music_url'] ?? '', 500);
        if ($musicUrl !== '' && !preg_match('#^https://#i', $musicUrl)) {
            $musicUrl = '';
        }
        return [
            'theme' => in_array($in['theme'] ?? '', self::THEMES, true) ? $in['theme'] : $d['theme'],
            'enable' => (bool) ($in['enable'] ?? $d['enable']),
            'title' => $str($in['title'] ?? '', 32) ?: $d['title'],
            'subtitle' => $str($in['subtitle'] ?? $d['subtitle'], 64),
            'start_at' => $ts($in['start_at'] ?? 0),
            'end_at' => $ts($in['end_at'] ?? 0),
            'popup' => (bool) ($in['popup'] ?? $d['popup']),
            'home' => (bool) ($in['home'] ?? $d['home']),
            'snow' => (bool) ($in['snow'] ?? $d['snow']),
            'music' => (bool) ($in['music'] ?? $d['music']),
            'music_url' => $musicUrl,
            'music_start_at' => $ts($in['music_start_at'] ?? 0),
            'music_end_at' => $ts($in['music_end_at'] ?? 0),
            'main' => [
                'coupon_id' => !empty($main['coupon_id']) ? (int) $main['coupon_id'] : null,
                'title' => $str($main['title'] ?? $d['main']['title'], 32),
                'note' => $str($main['note'] ?? $d['main']['note'], 64),
            ],
            'flashes' => $flashes,
            'giftcard_note' => $str($in['giftcard_note'] ?? '', 200),
            'tg_enable' => (bool) ($in['tg_enable'] ?? $d['tg_enable']),
            'tg_chances' => max(0, min(20, (int) ($in['tg_chances'] ?? $d['tg_chances']))),
            'order_chances' => $orderChances,
        ];
    }

    /** @param array<string, mixed> $config */
    public static function save(array $config): array
    {
        $c = self::normalize($config);
        admin_setting([self::SETTING => json_encode($c, JSON_UNESCAPED_UNICODE)]);
        return $c;
    }

    /** 活动是否在进行（开关开着且在时间窗口内）。没填开始/结束时间不算进行中，免得忘了关 */
    public static function running(?int $now = null, ?array $c = null): bool
    {
        $now ??= time();
        $c ??= self::config();
        return $c['enable'] && $c['start_at'] > 0 && $c['end_at'] > $c['start_at']
            && $c['start_at'] <= $now && $c['end_at'] > $now;
    }

    /**
     * 活动期内某个周期的订单送几次抽奖；不在活动期或没配这个周期返回 null（沿用抽奖设置）。
     */
    public static function orderChances(?string $period, ?int $now = null): ?int
    {
        if (!$period) {
            return null;
        }
        $c = self::config();
        if (!self::running($now, $c)) {
            return null;
        }
        $key = PlanService::getPeriodKey($period);
        return isset($c['order_chances'][$key]) ? (int) $c['order_chances'][$key] : null;
    }

    /** 优惠码的折扣文案：「8.5 折」「立减 10 元」 */
    public static function discountLabel(Coupon $coupon): string
    {
        if ((int) $coupon->type === 2) {
            $v = (100 - (int) $coupon->value) / 10;
            return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . ' 折';
        }
        return '立减 ' . rtrim(rtrim(number_format((int) $coupon->value / 100, 2, '.', ''), '0'), '.') . ' 元';
    }

    /** @return array<int, string> */
    private static function periodLabels(Coupon $coupon): array
    {
        $periods = (array) ($coupon->limit_period ?? []);
        return array_values(array_filter(array_map(fn ($p) => self::PERIOD_LABELS[$p] ?? null, $periods)));
    }

    /** @return array<int, string> */
    private static function planNames(Coupon $coupon): array
    {
        $ids = array_map('intval', (array) ($coupon->limit_plan_ids ?? []));
        return $ids ? Plan::query()->whereIn('id', $ids)->orderBy('sort')->pluck('name')->all() : [];
    }

    /**
     * 用户端活动页数据。活动没在进行时只返回 enable=false。
     *
     * @return array<string, mixed>
     */
    public function statusFor(User $user, ?int $now = null): array
    {
        $now ??= time();
        $c = self::config();
        if (!self::running($now, $c)) {
            return ['enable' => false];
        }

        $couponIds = array_filter(array_merge([$c['main']['coupon_id']], array_column($c['flashes'], 'coupon_id')));
        $coupons = $couponIds ? Coupon::query()->whereIn('id', $couponIds)->get()->keyBy('id') : collect();

        $main = null;
        $mc = $c['main']['coupon_id'] ? $coupons->get($c['main']['coupon_id']) : null;
        if ($mc && $mc->show && (int) $mc->ended_at > $now) {
            $main = [
                'code' => $mc->code,
                'discount' => self::discountLabel($mc),
                'title' => $c['main']['title'],
                'note' => $c['main']['note'],
                'ended_at' => (int) $mc->ended_at,
                'periods' => self::periodLabels($mc),
                'plan_names' => self::planNames($mc),
                'soldout' => $mc->limit_use !== null && (int) $mc->limit_use <= 0,
            ];
        }

        $flashes = [];
        foreach ($c['flashes'] as $f) {
            $coupon = $f['coupon_id'] ? $coupons->get($f['coupon_id']) : null;
            $status = $now < $f['start_at'] ? 'upcoming' : ($f['end_at'] && $now >= $f['end_at'] ? 'ended' : 'ongoing');
            $remaining = $coupon && $coupon->limit_use !== null ? max(0, (int) $coupon->limit_use) : null;
            if ($status === 'ongoing' && (!$coupon || !$coupon->show || ($remaining !== null && $remaining <= 0))) {
                $status = $coupon ? 'soldout' : 'ended';
            }
            $flashes[] = [
                'title' => $f['title'],
                'note' => $f['note'],
                'start_at' => $f['start_at'],
                'end_at' => $f['end_at'],
                'status' => $status,
                'discount' => $coupon ? self::discountLabel($coupon) : null,
                // 开场前不露码，开场后才给
                'code' => $status === 'ongoing' && $coupon ? $coupon->code : null,
                'total' => $f['total'] ?: null,
                'remaining' => $status === 'upcoming' ? null : $remaining,
                'plan_names' => $coupon ? self::planNames($coupon) : [],
            ];
        }

        $music = $c['music'] && (!$c['music_start_at'] || $c['music_start_at'] <= $now) && (!$c['music_end_at'] || $c['music_end_at'] > $now);
        $lotteryRunning = LotteryService::running($now);

        // 新春主题没有内置曲子，没填音频链接就不显示音乐按钮
        if ($c['theme'] === 'spring' && $c['music_url'] === '') {
            $music = false;
        }

        return [
            'enable' => true,
            'theme' => $c['theme'],
            'title' => $c['title'],
            'subtitle' => $c['subtitle'],
            'start_at' => $c['start_at'],
            'end_at' => $c['end_at'],
            'now' => $now,
            'popup' => $c['popup'],
            'home' => $c['home'],
            'snow' => $c['snow'],
            'music' => ['enable' => $music, 'url' => $c['music_url'], 'start_at' => $c['music_start_at'], 'end_at' => $c['music_end_at']],
            'main' => $main,
            'flashes' => $flashes,
            'giftcard_note' => $c['giftcard_note'],
            'telegram' => $this->telegramStatus($user, $c, $lotteryRunning),
            'order_chances' => $lotteryRunning ? $this->orderChanceList($c) : [],
            // 版本号：后台改配置后弹窗重新弹一次
            'version' => self::version($c),
        ];
    }

    /** 冬日主题不把 theme 算进去：升级后正在进行的冬日活动版本号不变，不会给所有人再弹一次 */
    private static function version(array $c): string
    {
        if ($c['theme'] === 'winter') {
            unset($c['theme']);
        }
        return substr(md5((string) json_encode($c)), 0, 8);
    }

    /**
     * Telegram 任务的发放来源，按「主题 + 年份」区分，每次活动每人可领一次。
     * 2026 冬日活动沿用最早的 telegram，已经领过的人不会重复领。
     *
     * @param array<string, mixed> $c
     */
    public static function telegramSource(array $c): string
    {
        // 冬日活动跨年：按开始时间所在年份算（北京时间）
        $year = gmdate('Y', (int) $c['start_at'] + 8 * 3600);
        return $c['theme'] === 'winter' && $year <= '2026' ? 'telegram' : 'tg_' . $c['theme'] . '_' . $year;
    }

    /** @param array<string, mixed> $c */
    private static function telegramRewarded(User $user, array $c): bool
    {
        return LotteryChance::query()->where('user_id', $user->id)
            ->where('source', self::telegramSource($c))->where('ref_id', $user->id)->exists();
    }

    /** @return array<int, array{period: string, label: string, chances: int}> */
    private function orderChanceList(array $c): array
    {
        $out = [];
        foreach ($c['order_chances'] as $p => $n) {
            $out[] = ['period' => $p, 'label' => self::PERIOD_LABELS[$p] ?? $p, 'chances' => (int) $n];
        }
        return $out;
    }

    /** @return array<string, mixed> */
    private function telegramStatus(User $user, array $c, bool $lotteryRunning): array
    {
        if (!$c['tg_enable']) {
            return ['enable' => false];
        }
        $promo = TelegramCouponService::fromPlugin();
        $claim = $promo->enabled() ? $promo->findClaim((int) $user->id) : null;
        $chances = $lotteryRunning ? $c['tg_chances'] : 0;
        return [
            'enable' => true,
            'bound' => !empty($user->telegram_id),
            'channel_url' => $promo->channelUrl(),
            'group_url' => $promo->groupUrl(),
            'promo' => $promo->enabled(),
            'promo_discount' => $promo->enabled() ? $promo->discountLabel() : null,
            'keyword' => $promo->keyword(),
            'claimed' => $claim !== null,
            'reward_chances' => $chances,
            'rewarded' => $chances > 0 && self::telegramRewarded($user, $c),
        ];
    }

    /**
     * 领「绑定 Telegram + 关注频道」的翻牌次数（每次活动每人一次）。
     *
     * @return array{chances: int}
     */
    public function claimTelegramReward(User $user, ?int $now = null): array
    {
        $now ??= time();
        $c = self::config();
        if (!self::running($now, $c) || !$c['tg_enable']) {
            throw new ApiException('活动未在进行');
        }
        if (!LotteryService::running($now) || $c['tg_chances'] <= 0) {
            throw new ApiException('当前没有可领的翻牌次数');
        }
        if (empty($user->telegram_id)) {
            throw new ApiException('请先绑定 Telegram 账号');
        }
        if (self::telegramRewarded($user, $c)) {
            throw new ApiException('已经领过了');
        }
        $promo = TelegramCouponService::fromPlugin();
        $channel = $promo->channelChat();
        if ($channel !== null) {
            $member = $this->isChannelMember($channel, (int) $user->telegram_id);
            if ($member === null) {
                throw new ApiException('暂时无法确认你是否已关注频道，请稍后再试');
            }
            if (!$member) {
                throw new ApiException('还没有关注频道，关注后再来领取');
            }
        }
        $granted = LotteryService::grantChanceAmount((int) $user->id, self::telegramSource($c), (int) $user->id, (int) $c['tg_chances']);
        if ($granted <= 0) {
            throw new ApiException('已经领过了');
        }
        return ['chances' => $granted];
    }

    /** 是否频道成员；查询失败返回 null。已关注的结果缓存 60 秒 */
    protected function isChannelMember(int|string $channel, int $telegramId): ?bool
    {
        $key = 'campaign_tg_member:' . $telegramId;
        if (Cache::get($key)) {
            return true;
        }
        try {
            $member = (new TelegramService())->getChatMember($channel, $telegramId);
        } catch (\Throwable $e) {
            Log::warning('节日活动：查询频道成员失败（检查机器人是否为频道管理员）', ['error' => $e->getMessage()]);
            return null;
        }
        $status = $member->result->status ?? '';
        $ok = in_array($status, ['creator', 'administrator', 'member'], true)
            || ($status === 'restricted' && !empty($member->result->is_member));
        // 只缓存「已关注」：没关注的人去关注后马上再点要能查到
        if ($ok) {
            Cache::put($key, 1, self::MEMBER_CACHE_TTL);
        }
        return $ok;
    }
}
