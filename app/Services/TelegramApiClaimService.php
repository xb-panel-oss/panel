<?php

namespace App\Services;

use App\Models\TelegramApiClaim;
use Illuminate\Support\Facades\DB;

/**
 * Telegram 群友私聊领取内测 API Key（sub2api 小范围免费内测）。
 *
 * 规则：已验证的群成员私聊机器人发送关键词（默认「领取API」），
 * 从预生成 Key 池里一人发一份，Key + API 地址 + CC Switch 教程只私聊发。
 * 池子是 v2_telegram_api_claim 表里 telegram_id 为空的行，领取即记对应关系。
 * 配置放在 Telegram 插件配置里（api_claim_*），默认关闭，池子就绪后再打开。
 */
class TelegramApiClaimService
{
    public const DEFAULTS = [
        'api_claim_enable' => false,
        'api_claim_keyword' => '领取API',
        'api_claim_base_url' => 'https://api-8f3k.sp1128.top/v1',
        'api_claim_group_id' => '',
        // 群 ID 留空时依次用主群 ID、领优惠码群 ID（插件配置里已有）
        'group_main_chat_id' => '',
        'coupon_promo_group_id' => '',
    ];

    public const TUTORIAL_URL = 'https://ccswitch.io/zh/';

    /** 同一个 Telegram 账号的领取请求冷却秒数（防刷屏连发） */
    public const COOLDOWN_SECONDS = 20;

    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = array_merge(self::DEFAULTS, array_filter($config, fn($v) => $v !== null));
    }

    public function enabled(): bool
    {
        return filter_var($this->config['api_claim_enable'], FILTER_VALIDATE_BOOLEAN);
    }

    public function keyword(): string
    {
        $keyword = trim((string) $this->config['api_claim_keyword']);
        return $keyword !== '' ? $keyword : self::DEFAULTS['api_claim_keyword'];
    }

    public function baseUrl(): string
    {
        $url = trim((string) $this->config['api_claim_base_url']);
        return $url !== '' ? $url : self::DEFAULTS['api_claim_base_url'];
    }

    /** 校验成员身份的群 id（-100 开头）；都没配置返回 null，领取按未开放处理 */
    public function groupId(): ?int
    {
        foreach (['api_claim_group_id', 'group_main_chat_id', 'coupon_promo_group_id'] as $key) {
            $id = trim((string) ($this->config[$key] ?? ''));
            if (preg_match('/^-?\d+$/', $id)) {
                return (int) $id;
            }
        }
        return null;
    }

    /**
     * 消息是不是领取关键词：整句匹配（忽略空白标点和大小写），
     * 认「领取API / 领API / API / 我要API」等说法，聊天里顺带提到不会触发。
     */
    public function matchesKeyword(string $text): bool
    {
        $normalized = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($text)) ?? '';
        if ($normalized === '') {
            return false;
        }
        $keyword = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower($this->keyword())) ?? '';
        $accepted = array_unique(array_filter([
            $keyword,
            '领取api',
            '领api',
            'api',
            '我要api',
            '我要领api',
            '领取key',
            '领key',
        ]));
        return in_array($normalized, $accepted, true);
    }

    public function findClaim(int $telegramId): ?TelegramApiClaim
    {
        return TelegramApiClaim::query()->where('telegram_id', $telegramId)->first();
    }

    /** 池子里还剩多少份没发 */
    public function remaining(): int
    {
        return TelegramApiClaim::query()->whereNull('telegram_id')->count();
    }

    /**
     * 领取一份。已领过返回原来那份（created=false）；
     * 池子发完返回 null。新领的和重复的都由调用方私聊发同一份文案。
     *
     * @return array{claim: TelegramApiClaim, created: bool}|null
     */
    public function claim(int $telegramId): ?array
    {
        return DB::transaction(function () use ($telegramId) {
            $existing = TelegramApiClaim::query()
                ->where('telegram_id', $telegramId)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['claim' => $existing, 'created' => false];
            }

            $row = TelegramApiClaim::query()
                ->whereNull('telegram_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
            if (!$row) {
                return null;
            }

            // 条件更新兜底并发：只有还未被领走的行才能记到自己名下
            $updated = TelegramApiClaim::query()
                ->where('id', $row->id)
                ->whereNull('telegram_id')
                ->update([
                    'telegram_id' => $telegramId,
                    'claimed_at' => time(),
                    'updated_at' => time(),
                ]);
            if ($updated !== 1) {
                // 被并发请求抢先：若抢到的是自己（同账号连发）返回那份，否则视为发完重试由用户再发
                $mine = $this->findClaim($telegramId);
                return $mine ? ['claim' => $mine, 'created' => false] : null;
            }

            return ['claim' => $row->refresh(), 'created' => true];
        });
    }

    /**
     * 把预生成 Key 池导入表里。重复的 Key 跳过（可重复执行补池）。
     *
     * @param list<array{api_key: string, key_name?: string|null}> $pool
     * @return int 新导入的份数
     */
    public static function importPool(array $pool): int
    {
        $now = time();
        $rows = [];
        foreach ($pool as $item) {
            $key = trim((string) ($item['api_key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $rows[] = [
                'telegram_id' => null,
                'api_key' => $key,
                'key_name' => isset($item['key_name']) && trim((string) $item['key_name']) !== ''
                    ? trim((string) $item['key_name'])
                    : null,
                'claimed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows === []) {
            return 0;
        }
        return TelegramApiClaim::query()->insertOrIgnore($rows);
    }

    /**
     * 从 key-pool.json 的解码结果里提取 Key 列表，兼容几种常见形状：
     * ["sk-...", ...] / [{"key": "...", "name": "..."}] / {"keys": [...]}。
     *
     * @return list<array{api_key: string, key_name: string|null}>
     */
    public static function poolFromJson(mixed $decoded): array
    {
        if (is_array($decoded)) {
            foreach (['keys', 'pool'] as $wrapper) {
                if (isset($decoded[$wrapper]) && is_array($decoded[$wrapper])) {
                    $decoded = $decoded[$wrapper];
                    break;
                }
            }
        }
        if (!is_array($decoded)) {
            return [];
        }
        $pool = [];
        foreach ($decoded as $item) {
            if (is_string($item)) {
                $pool[] = ['api_key' => $item, 'key_name' => null];
            } elseif (is_array($item)) {
                $key = $item['api_key'] ?? $item['key'] ?? $item['token'] ?? null;
                if (is_string($key) && trim($key) !== '') {
                    $name = $item['key_name'] ?? $item['name'] ?? null;
                    $pool[] = [
                        'api_key' => $key,
                        'key_name' => is_string($name) ? $name : null,
                    ];
                }
            }
        }
        return $pool;
    }

    /** 私聊发给领取人的文案（纯文本发送，Key 里有下划线等字符不走 Markdown） */
    public function claimMessage(TelegramApiClaim $claim, bool $created): string
    {
        $head = $created
            ? '🎉 领取成功，这是你的内测 API（一人一份，请勿外传）：'
            : '你已经领取过了，这是你之前那份（一人一份，请勿外传）：';

        return $head . "\n\n"
            . "API 地址（Base URL）：\n" . $this->baseUrl() . "\n\n"
            . "API Key：\n" . $claim->api_key . "\n\n"
            . "📖 使用教程（CC Switch）：\n"
            . "1. 打开 " . self::TUTORIAL_URL . " 下载安装 CC Switch\n"
            . "2. 在 CC Switch 里新建供应商，API 地址填上面的 Base URL，API Key 填上面这串\n"
            . "3. 保存并启用，即可在 Claude Code / Codex 里使用\n\n"
            . "🤖 模型全开、额度不限，日常推荐用 luna；高端模型耗额度快，也会挤占大家共用的上游窗口，非必要别一直开。\n"
            . '先到先得、领完即止；内测期间如有调整以群公告为准。用不了先看教程，还不行在群里反馈。';
    }
}
