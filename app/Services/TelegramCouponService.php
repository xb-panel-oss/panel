<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Plugin;
use App\Models\TelegramCouponClaim;
use App\Models\User;
use App\Services\Plugin\PluginConfigService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Telegram 群领专属优惠码（首页引流到频道 + 群组）。
 *
 * 规则：关注频道 + 在群里发送关键词（默认「优惠码」），机器人在群里回复一张专属折扣码。
 * 码写入 v2_coupon.only_user_id，只有领取人本人账号能用；别人在群里看到也用不了。
 * 每个账号、每个 Telegram 各只能领一次（换绑也不能重复领）。
 * 配置放在 Telegram 插件配置里（coupon_promo_*），默认关闭。
 */
class TelegramCouponService
{
    public const DEFAULTS = [
        'coupon_promo_enable' => false,
        'coupon_promo_keyword' => '优惠码',
        'coupon_promo_percent' => '20',
        'coupon_promo_days' => '7',
        'coupon_promo_plan_ids' => '',
        'coupon_promo_channel' => '@starLink2817',
        'coupon_promo_channel_url' => TelegramGroupGuard::CHANNEL_URL,
        'coupon_promo_group_id' => '',
        'coupon_promo_group_url' => '',
    ];

    /** 首页「打开机器人领取」深链参数：t.me/<bot>?start=coupon */
    public const START_PARAM = 'coupon';

    /** 同一个 Telegram 账号的领取请求冷却秒数（防刷屏连发） */
    public const COOLDOWN_SECONDS = 20;

    private array $config;
    private bool $pluginEnabled;

    public function __construct(array $config = [], bool $pluginEnabled = true)
    {
        $this->config = array_merge(self::DEFAULTS, array_filter($config, fn($v) => $v !== null));
        $this->pluginEnabled = $pluginEnabled;
    }

    /**
     * 从 Telegram 插件配置读取（用户端接口用；插件里直接用插件自己的配置构造）。
     */
    public static function fromPlugin(): self
    {
        $plugin = Plugin::query()->where('code', 'telegram')->first();
        $config = [];
        if ($plugin) {
            $config = (new PluginConfigService())->getDbConfig('telegram');
        }
        return new self(is_array($config) ? $config : [], (bool) ($plugin?->is_enabled));
    }

    public function enabled(): bool
    {
        return $this->pluginEnabled && filter_var($this->config['coupon_promo_enable'], FILTER_VALIDATE_BOOLEAN);
    }

    public function keyword(): string
    {
        $keyword = trim((string) $this->config['coupon_promo_keyword']);
        return $keyword !== '' ? $keyword : self::DEFAULTS['coupon_promo_keyword'];
    }

    /** 减免百分比，1–90（20 = 8 折） */
    public function percent(): int
    {
        return max(1, min(90, (int) $this->config['coupon_promo_percent'] ?: 20));
    }

    /** 「8 折」「8.5 折」 */
    public function discountLabel(): string
    {
        $zhe = (100 - $this->percent()) / 10;
        return rtrim(rtrim(number_format($zhe, 1, '.', ''), '0'), '.') . ' 折';
    }

    public function days(): int
    {
        return max(1, min(365, (int) $this->config['coupon_promo_days'] ?: 7));
    }

    /** @return list<int> 空 = 所有套餐可用 */
    public function planIds(): array
    {
        $ids = preg_split('/[\s,，]+/', (string) $this->config['coupon_promo_plan_ids'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    }

    /** 频道：getChatMember 用的 @用户名 或数字 id；空 = 不检查频道 */
    public function channelChat(): int|string|null
    {
        $channel = trim((string) $this->config['coupon_promo_channel']);
        if ($channel === '') {
            return null;
        }
        if (preg_match('/^-?\d+$/', $channel)) {
            return (int) $channel;
        }
        // 兼容直接填 https://t.me/xxx
        if (preg_match('#t\.me/([A-Za-z0-9_]+)#', $channel, $m)) {
            return '@' . $m[1];
        }
        return '@' . ltrim($channel, '@');
    }

    public function channelUrl(): string
    {
        $url = trim((string) $this->config['coupon_promo_channel_url']);
        if ($url !== '') {
            return $url;
        }
        $chat = $this->channelChat();
        return is_string($chat) ? 'https://t.me/' . ltrim($chat, '@') : '';
    }

    /** 指定的群 id（-100 开头）；空 = 机器人所在的任意群都能领 */
    public function groupId(): ?int
    {
        $id = trim((string) $this->config['coupon_promo_group_id']);
        return preg_match('/^-?\d+$/', $id) ? (int) $id : null;
    }

    public function groupUrl(): string
    {
        $url = trim((string) $this->config['coupon_promo_group_url']);
        if ($url !== '') {
            return $url;
        }
        return (string) (admin_setting('telegram_discuss_link') ?: '');
    }

    /**
     * 消息是不是领码关键词：去掉空白和常见标点后等于关键词，或「领/要/求 + 关键词」。
     * 只做整句匹配，聊天里顺带提到「优惠码」不会触发。
     */
    public function matchesKeyword(string $text): bool
    {
        $normalized = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($text)) ?? '';
        $keyword = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($this->keyword())) ?? '';
        if ($keyword === '' || $normalized === '') {
            return false;
        }
        if ($normalized === $keyword) {
            return true;
        }
        foreach (['领', '领取', '要', '求', '我要', '我要领'] as $prefix) {
            if ($normalized === $prefix . $keyword) {
                return true;
            }
        }
        return false;
    }

    public function findClaim(int $userId): ?TelegramCouponClaim
    {
        return TelegramCouponClaim::query()->where('user_id', $userId)->first();
    }

    /**
     * 领取（幂等）：已领过直接返回原记录。
     * 这个 Telegram 之前给别的账号领过（换绑再领）→ 返回 null。
     *
     * @return array{claim: TelegramCouponClaim, created: bool}|null
     */
    public function claim(User $user, int $telegramId, ?int $chatId = null): ?array
    {
        return DB::transaction(function () use ($user, $telegramId, $chatId) {
            $existing = TelegramCouponClaim::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['claim' => $existing, 'created' => false];
            }
            $byTelegram = TelegramCouponClaim::query()
                ->where('telegram_id', $telegramId)
                ->lockForUpdate()
                ->first();
            if ($byTelegram) {
                return null;
            }

            $now = time();
            $planIds = $this->planIds();
            $coupon = Coupon::create([
                // user_id 是「邀请码主人自己不能用」，这里要的是相反的「只有本人能用」，用 only_user_id
                'user_id' => null,
                'only_user_id' => $user->id,
                'code' => $this->uniqueCode(),
                'name' => 'TG 群专属 ' . $this->discountLabel() . ' · 用户 ' . $user->id,
                'type' => 2,
                'value' => $this->percent(),
                'show' => 1,
                'limit_use' => 1,
                'limit_use_with_user' => 1,
                'limit_plan_ids' => $planIds ?: null,
                'limit_period' => null,
                'started_at' => $now,
                'ended_at' => $now + $this->days() * 86400,
            ]);

            $claim = TelegramCouponClaim::create([
                'user_id' => $user->id,
                'telegram_id' => $telegramId,
                'coupon_id' => $coupon->id,
                'code' => $coupon->code,
                'chat_id' => $chatId,
            ]);
            return ['claim' => $claim, 'created' => true];
        });
    }

    /**
     * 领取记录对应码的状态：unused / used / expired（码被删了也算 expired）。
     *
     * @return array{code: string, ended_at: int|null, state: string, discount: string}
     */
    public function claimInfo(TelegramCouponClaim $claim): array
    {
        $coupon = Coupon::query()->find($claim->coupon_id);
        $state = 'unused';
        if (!$coupon || !$coupon->show || time() > (int) $coupon->ended_at) {
            $state = 'expired';
        }
        if ($coupon && $coupon->limit_use !== null && (int) $coupon->limit_use <= 0) {
            $state = 'used';
        }
        return [
            'code' => $claim->code,
            'ended_at' => $coupon ? (int) $coupon->ended_at : null,
            'state' => $state,
            'discount' => $coupon && (int) $coupon->type === 2
                ? rtrim(rtrim(number_format((100 - (int) $coupon->value) / 10, 1, '.', ''), '0'), '.') . ' 折'
                : $this->discountLabel(),
        ];
    }

    /** 适用套餐名（不限返回空数组） */
    public function planNames(): array
    {
        $ids = $this->planIds();
        if (!$ids) {
            return [];
        }
        return Plan::query()->whereIn('id', $ids)->pluck('name')->all();
    }

    /**
     * 机器人发给用户的领取成功/已领取文本（Markdown，码放在反引号里方便点按复制）。
     */
    public function claimMessage(TelegramCouponClaim $claim, bool $created): string
    {
        $info = $this->claimInfo($claim);
        $until = $info['ended_at'] ? date('Y-m-d H:i', $info['ended_at']) : '长期';
        $lines = [];
        if ($created) {
            $lines[] = "🎁 专属 {$info['discount']}优惠码已发放";
        } else {
            $lines[] = '🎁 你已经领过专属优惠码了（每个账号限领一次）';
        }
        $lines[] = '';
        $lines[] = '`' . $claim->code . '`';
        $lines[] = '';
        if ($info['state'] === 'used') {
            $lines[] = '✅ 这张码已经用过了，感谢支持！';
            return implode("\n", $lines);
        }
        if ($info['state'] === 'expired') {
            $lines[] = '⌛ 这张码已过期。';
            return implode("\n", $lines);
        }
        $lines[] = '🔒 只限你本人账号使用，别人看到也用不了';
        $lines[] = "⏰ 有效期至 {$until}，限用 1 次";
        $names = $this->planNames();
        if ($names) {
            $lines[] = '📦 适用套餐：' . implode('、', $names);
        }
        $lines[] = '🛒 下单时填入优惠码即可：' . TelegramGroupGuard::STORE_URL;
        return implode("\n", $lines);
    }

    /**
     * 首页引流模块用的状态。
     */
    public function statusFor(User $user): array
    {
        $claim = $this->findClaim($user->id);
        return [
            'enable' => $this->enabled(),
            'keyword' => $this->keyword(),
            'discount' => $this->discountLabel(),
            'days' => $this->days(),
            'plan_names' => $this->planNames(),
            'channel_url' => $this->channelUrl(),
            'group_url' => $this->groupUrl(),
            'bot_username' => TelegramGroupGuard::BOT_USERNAME,
            'bot_claim_url' => 'https://t.me/' . TelegramGroupGuard::BOT_USERNAME . '?start=' . self::START_PARAM,
            'bound' => !empty($user->telegram_id),
            'claim' => $claim ? $this->claimInfo($claim) : null,
        ];
    }

    private function uniqueCode(): string
    {
        do {
            $code = 'TG' . Str::upper(Str::random(8));
            // 去掉易混字符，方便手抄
            $code = strtr($code, ['0' => '8', 'O' => 'P', 'I' => 'J', 'L' => 'M', '1' => '7']);
        } while (Coupon::query()->where('code', $code)->exists());
        return $code;
    }
}
