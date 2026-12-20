<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Telegram 群组管理纯逻辑：防广告判定、关键词匹配、欢迎语、刷屏/违规计数。
 * 只做判定与计数，不直接调用 Telegram API（发送/删除/禁言由插件层执行），方便单测。
 */
class TelegramGroupGuard
{
    public const BOT_USERNAME = 'StarLinkShopBot';
    public const CHANNEL_URL = 'https://t.me/starLink2817';
    // 必须带 https://，裸域名在 Telegram 里会和前面中文粘成一个链接
    public const STORE_URL = 'https://go.sp1128.top';

    /** 防刷屏：窗口秒数 / 窗口内条数上限（达到即触发） */
    public const FLOOD_WINDOW_SECONDS = 10;
    public const FLOOD_MAX_MESSAGES = 5;
    public const FLOOD_MUTE_SECONDS = 300;

    /** 防广告：统计窗口 / 窗口内违规次数上限 / 禁言秒数 */
    public const AD_STRIKE_WINDOW_SECONDS = 3600;
    public const AD_STRIKE_LIMIT = 3;
    public const AD_MUTE_SECONDS = 3600;

    /** 关键词回复冷却（同一人同一规则） */
    public const KEYWORD_COOLDOWN_SECONDS = 600;

    /** 价格回复：消息超过这么多字不触发；全群冷却（几个人接连问只回一次） */
    public const PRICE_MAX_LENGTH = 30;
    public const PRICE_GROUP_COOLDOWN_SECONDS = 180;

    /**
     * 入群验证：未验证的人一直保持禁言，不移出群组。
     * 群里那条「请私聊验证」提示保留这么久后自动删掉（人仍在待验证名单里，随时可以验证）。
     */
    public const JOIN_VERIFY_PROMPT_KEEP_SECONDS = 1800;

    /** 待验证名单缓存键：整个名单存一个键，方便定时扫描（Cache 无法枚举键） */
    private const PENDING_VERIFY_KEY = 'tg_join_verify_pending';

    /**
     * 是否为广告消息：转发、带链接、@他人用户名。
     * @机器人自己不算；邮箱里的 @ 不算（要求 @ 前是行首或空白）；
     * 中文 @管理员 之类不是用户名格式，不算。
     */
    public static function isAdMessage(string $text, bool $isForward = false, string $botUsername = self::BOT_USERNAME): bool
    {
        if ($isForward) {
            return true;
        }

        if (preg_match('#(https?://|www\.|t\.me/)#i', $text)) {
            return true;
        }

        if (preg_match_all('/(?:^|\s)@([A-Za-z][A-Za-z0-9_]{3,})/', $text, $matches)) {
            foreach ($matches[1] as $username) {
                if (strcasecmp($username, $botUsername) !== 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * 关键词规则表：顺序即优先级（先绑定、再价格、再排障、最后下载）。
     *
     * @return array<int, array{key: string, keywords: string[], reply: string, max_length?: int}>
     */
    public static function keywordRules(): array
    {
        return [
            [
                'key' => 'bind',
                'keywords' => ['订阅链接', '订阅地址', '绑定'],
                'reply' => "🔗 订阅链接在商城 " . self::STORE_URL . " 登录后复制。\n"
                    . "想在 Telegram 里查流量、拿最新订阅链接，可以私聊机器人 @" . self::BOT_USERNAME
                    . "，发送 /bind + 您的订阅链接完成绑定。",
            ],
            [
                'key' => 'price',
                // 只认明确在问价/问怎么买的说法；单独的「套餐」「续费」「价格」「购买」
                // 在闲聊里太常见（「我刚续费了」「套餐快到期」），会误触发，已去掉
                'keywords' => [
                    '多少钱', '啥价', '什么价', '价格多少', '价格表', '价目表', '套餐价格', '套餐多少',
                    '有哪些套餐', '有什么套餐', '有啥套餐', '套餐有哪些', '套餐都有',
                    '怎么买', '怎么购买', '如何购买', '在哪买', '哪里买', '去哪买', '怎么续费', '如何续费',
                    '在哪续费', '哪里续费', '去哪续费',
                ],
                // 长消息多半是在聊天顺带提到，不是在问价
                'max_length' => self::PRICE_MAX_LENGTH,
                'reply' => self::priceText(),
            ],
            [
                'key' => 'trouble',
                'keywords' => ['连不上', '卡顿', '很卡', '好卡', '太卡', '卡死', '超时', '掉线', '断流', '用不了', '打不开'],
                'reply' => "🛠 先按这几步排查一下：\n"
                    . "1. 在客户端里刷新一次订阅\n"
                    . "2. 换一个节点试试（晚高峰优先选精品线路）\n"
                    . "3. 换个网络试试（Wi-Fi / 流量互换）\n"
                    . "还不行的话，把您用的节点和报错截图发群里，@管理员 帮您看。",
            ],
            [
                'key' => 'download',
                'keywords' => ['教程', '下载', '客户端', '怎么用', '使用方法'],
                'reply' => "📥 客户端下载和使用教程都在商城 " . self::STORE_URL . "，"
                    . "登录后按您的设备（iPhone / 安卓 / Windows / Mac）查看对应教程，几分钟就能配好。",
            ],
        ];
    }

    /**
     * 命中哪条关键词规则（无命中返回 null）。
     *
     * @return array{key: string, keywords: string[], reply: string, max_length?: int}|null
     */
    public static function matchKeywordRule(string $text): ?array
    {
        $length = mb_strlen(trim($text));
        foreach (self::keywordRules() as $rule) {
            if (isset($rule['max_length']) && $length > $rule['max_length']) {
                continue;
            }
            foreach ($rule['keywords'] as $keyword) {
                if (str_contains($text, $keyword)) {
                    return $rule;
                }
            }
        }
        return null;
    }

    public static function priceText(): string
    {
        return "💰 星屿 StarLink 套餐（月付）\n"
            . "• 精品线路 80G：¥28.88/月起（香港双入口三网优化中转，晚高峰更稳）\n"
            . "• 普通线路 80G：¥18.88/月起\n"
            . "还有 150G / 300G 等更大流量和季付、年付可选，不限设备。\n"
            . "购买和续费都在商城：" . self::STORE_URL;
    }

    public static function helpText(): string
    {
        return "📋 可用命令\n"
            . "群里可用：\n"
            . "/price - 查看套餐价格\n"
            . "/nodes - 查看节点在线情况\n"
            . "/checkin - 每日签到领流量\n"
            . "/dice - 掷骰子赢流量\n"
            . "/rank - 本周活跃榜\n"
            . "/report - 举报（回复那条消息后发送）\n"
            . "/help - 查看帮助\n\n"
            . "私聊机器人 @" . self::BOT_USERNAME . " 可用：\n"
            . "/bind 订阅链接 - 绑定账号\n"
            . "/traffic - 查看流量使用情况\n"
            . "/getlatesturl - 获取订阅链接\n"
            . "/unbind - 解绑账号\n\n"
            . "📣 频道：" . self::CHANNEL_URL . "\n"
            . "🏪 商城：" . self::STORE_URL;
    }

    /**
     * 入群欢迎语。$members 每项含 id / first_name / username（可空）。
     * 用 tg://user?id= 链接 @新人（没有用户名也能 @ 到）。
     */
    public static function buildWelcomeText(array $members): string
    {
        return "👋 欢迎 " . self::mentions($members) . " 加入星屿 StarLink 群组！\n\n"
            . "📣 先加一下我们的频道，线路维护和重要消息会在那里第一时间通知：\n"
            . self::CHANNEL_URL . "\n\n"
            . "🤖 建议私聊机器人 @" . self::BOT_USERNAME . " 绑定账号：发送 /bind + 您的订阅链接，"
            . "之后查流量、获取最新订阅链接都在机器人里完成，不用再登录网站。\n\n"
            . "群里发 /price 看套餐、/nodes 看节点状态、/help 看帮助。有问题直接在群里问，我们看到会回。";
    }

    /**
     * 入群消息（欢迎 + 验证提示合并成一条）。
     * $welcomeMembers：已验证/管理员，直接欢迎；$verifyMembers：已禁言，待私聊验证。
     * 两组至少一组非空。
     */
    /**
     * @param string $verifyExtra 待验证提示末尾追加的一句（如私聊领优惠码引导），空则不加
     */
    public static function buildJoinText(array $welcomeMembers, array $verifyMembers, string $verifyExtra = ''): string
    {
        $parts = [];
        if (!empty($welcomeMembers)) {
            $parts[] = self::buildWelcomeText($welcomeMembers);
        }
        if (!empty($verifyMembers)) {
            $parts[] = "👋 欢迎 " . self::mentions($verifyMembers) . " 加入星屿 StarLink 群组！\n\n"
                . "🔐 为防广告号进群，新成员需要先完成验证才能发言（您已被暂时禁言）：\n"
                . "请私聊机器人 @" . self::BOT_USERNAME . "，发送 /bind + 您的订阅链接"
                . "（也可以直接把订阅链接发给机器人），验证通过会自动解禁。\n"
                . "订阅链接是您专属的，只在私聊里发，不要发到群里。\n"
                . "完成验证前会一直保持禁言，随时私聊机器人验证即可。\n\n"
                . "📣 频道（线路维护和重要消息第一时间通知）：" . self::CHANNEL_URL
                . ($verifyExtra !== '' ? "\n\n" . $verifyExtra : '');
        }
        return implode("\n\n", $parts);
    }

    private static function mentions(array $members): string
    {
        $mentions = [];
        foreach ($members as $member) {
            $name = trim((string) ($member['first_name'] ?? ''));
            if ($name === '') {
                $name = !empty($member['username']) ? $member['username'] : '新朋友';
            }
            // legacy markdown 特殊字符转义（下划线由 TelegramService 发送时统一转义）
            $name = str_replace(['\\', '*', '`', '[', ']'], ['\\\\', '\\*', '\\`', '\\[', '\\]'], $name);
            $id = (int) ($member['id'] ?? 0);
            $mentions[] = $id > 0 ? "[{$name}](tg://user?id={$id})" : $name;
        }
        return implode('、', $mentions);
    }

    /** 查不到群默认权限时，解禁只恢复这些发消息类权限（不碰邀请/置顶/改群信息/话题） */
    public const FALLBACK_MEMBER_PERMISSIONS = [
        'can_send_messages' => true,
        'can_send_audios' => true,
        'can_send_documents' => true,
        'can_send_photos' => true,
        'can_send_videos' => true,
        'can_send_video_notes' => true,
        'can_send_voice_notes' => true,
        'can_send_polls' => true,
        'can_send_other_messages' => true,
        'can_add_web_page_previews' => true,
    ];

    /**
     * 解禁时给成员的权限：有群默认权限就原样沿用（只保留布尔项），否则用发消息类兜底权限。
     */
    public static function memberPermissions(?array $chatDefaults): array
    {
        if (is_array($chatDefaults)) {
            $permissions = array_filter(
                $chatDefaults,
                fn($value, $key) => is_string($key) && str_starts_with($key, 'can_') && is_bool($value),
                ARRAY_FILTER_USE_BOTH
            );
            if (!empty($permissions)) {
                return $permissions;
            }
        }
        return self::FALLBACK_MEMBER_PERMISSIONS;
    }

    /**
     * 从私聊文本里提取订阅 token（32 位十六进制）。
     * 支持：完整订阅链接（?token=xxx 或路径末段）、带 token 参数的文本、裸 token。
     * 提取不到返回 null。只做格式提取，用户是否存在/套餐是否有效由调用方查库。
     */
    public static function extractSubscribeToken(string $text): ?string
    {
        if (preg_match('/[?&]token=([a-f0-9]{32})\b/i', $text, $m)) {
            return strtolower($m[1]);
        }
        if (preg_match('~/([a-f0-9]{32})(?:[/?#\s]|$)~i', $text, $m)) {
            return strtolower($m[1]);
        }
        if (preg_match('/\b([a-f0-9]{32})\b/i', trim($text), $m) && trim($text) === $m[1]) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * 记录一条群消息并判断是否刷屏：窗口内达到上限返回 true（调用方负责禁言）。
     * 触发后清零计数，禁言期间不再重复触发。
     */
    public static function recordMessageAndCheckFlood(int $chatId, int $userId): bool
    {
        $key = "tg_flood:{$chatId}:{$userId}";
        $count = self::incrementWithWindow($key, self::FLOOD_WINDOW_SECONDS);
        if ($count >= self::FLOOD_MAX_MESSAGES) {
            Cache::forget($key);
            return true;
        }
        return false;
    }

    /**
     * 记录一次广告违规，返回窗口内累计次数（达到 AD_STRIKE_LIMIT 时调用方禁言并清零）。
     */
    public static function recordAdStrike(int $chatId, int $userId): int
    {
        return self::incrementWithWindow("tg_ad_strikes:{$chatId}:{$userId}", self::AD_STRIKE_WINDOW_SECONDS);
    }

    public static function clearAdStrikes(int $chatId, int $userId): void
    {
        Cache::forget("tg_ad_strikes:{$chatId}:{$userId}");
    }

    /**
     * 关键词回复冷却：同一人同一规则冷却期内只回一次。
     * 返回 true 表示本次可以回复（并已占用冷却）。
     */
    public static function claimKeywordReply(int $chatId, int $userId, string $ruleKey): bool
    {
        // 价格回复另加全群冷却：刚回过就不再刷一遍（先查全群，避免占用个人冷却）
        $groupKey = "tg_kw_group:{$chatId}:{$ruleKey}";
        if ($ruleKey === 'price' && Cache::has($groupKey)) {
            return false;
        }
        if (!Cache::add("tg_kw:{$chatId}:{$userId}:{$ruleKey}", 1, self::KEYWORD_COOLDOWN_SECONDS)) {
            return false;
        }
        if ($ruleKey === 'price') {
            Cache::put($groupKey, 1, self::PRICE_GROUP_COOLDOWN_SECONDS);
        }
        return true;
    }

    /**
     * 待验证名单：整个名单存一个 Cache 键（map: "chatId:userId" => 条目），
     * 支持多群。条目含 chat_id / user_id / joined_at / prompt_message_id。
     */
    public static function addPendingVerify(int $chatId, int $userId, ?int $joinedAt = null, ?int $promptMessageId = null): void
    {
        self::withPendingLock(function () use ($chatId, $userId, $joinedAt, $promptMessageId) {
            $pending = self::pendingVerifyList();
            $pending["{$chatId}:{$userId}"] = [
                'chat_id' => $chatId,
                'user_id' => $userId,
                'joined_at' => $joinedAt ?? time(),
                // 群里那条「请私聊验证」提示的消息 id，验证通过或提示过期后删掉
                'prompt_message_id' => $promptMessageId,
            ];
            // 不设过期：未验证的人一直禁言，几天后才来验证也要能找到条目解禁
            Cache::forever(self::PENDING_VERIFY_KEY, $pending);
        });
    }

    /** @return array<string, array{chat_id: int, user_id: int, joined_at: int, prompt_message_id?: int|null}> */
    public static function pendingVerifyList(): array
    {
        $pending = Cache::get(self::PENDING_VERIFY_KEY, []);
        return is_array($pending) ? $pending : [];
    }

    /** 该用户在所有群的待验证条目。 */
    public static function pendingVerifyForUser(int $userId): array
    {
        return array_values(array_filter(
            self::pendingVerifyList(),
            fn($entry) => (int) $entry['user_id'] === $userId
        ));
    }

    public static function removePendingVerify(int $chatId, int $userId): void
    {
        self::withPendingLock(function () use ($chatId, $userId) {
            $pending = self::pendingVerifyList();
            unset($pending["{$chatId}:{$userId}"]);
            if (empty($pending)) {
                Cache::forget(self::PENDING_VERIFY_KEY);
            } else {
                Cache::forever(self::PENDING_VERIFY_KEY, $pending);
            }
        });
    }

    /** 清掉条目上的提示消息 id（提示已删，人仍在待验证名单里）。 */
    public static function clearPendingPrompt(int $chatId, int $userId): void
    {
        self::withPendingLock(function () use ($chatId, $userId) {
            $pending = self::pendingVerifyList();
            $key = "{$chatId}:{$userId}";
            if (!isset($pending[$key])) {
                return;
            }
            $pending[$key]['prompt_message_id'] = null;
            Cache::forever(self::PENDING_VERIFY_KEY, $pending);
        });
    }

    /**
     * 这条验证提示是否还有人在等（同一条提示可能同时 @ 了好几个新人）。
     * 没人等了才删，免得后面还没验证的人看不到提示。
     */
    public static function promptStillNeeded(int $chatId, int $promptMessageId): bool
    {
        foreach (self::pendingVerifyList() as $entry) {
            if ((int) $entry['chat_id'] === $chatId
                && (int) ($entry['prompt_message_id'] ?? 0) === $promptMessageId) {
                return true;
            }
        }
        return false;
    }

    /** 入群超过 JOIN_VERIFY_PROMPT_KEEP_SECONDS 仍未验证、群里提示还没删的条目。 */
    public static function promptExpiredPendingVerify(?int $now = null): array
    {
        $deadline = ($now ?? time()) - self::JOIN_VERIFY_PROMPT_KEEP_SECONDS;
        return array_values(array_filter(
            self::pendingVerifyList(),
            fn($entry) => (int) $entry['joined_at'] <= $deadline && (int) ($entry['prompt_message_id'] ?? 0) > 0
        ));
    }

    /**
     * 名单读-改-写加锁，避免并发入群互相覆盖；拿不到锁时直接执行（名单丢失的
     * 后果只是漏记一个待验证的人，不值得为此报错打断入群处理）。
     */
    private static function withPendingLock(callable $callback): void
    {
        try {
            Cache::lock(self::PENDING_VERIFY_KEY . ':lock', 5)->block(3, $callback);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $callback();
        }
    }

    private static function incrementWithWindow(string $key, int $windowSeconds): int
    {
        if (Cache::add($key, 1, $windowSeconds)) {
            return 1;
        }
        $count = Cache::increment($key);
        if ($count === false) {
            // 键刚好过期：重新开窗
            Cache::put($key, 1, $windowSeconds);
            return 1;
        }
        return (int) $count;
    }
}
