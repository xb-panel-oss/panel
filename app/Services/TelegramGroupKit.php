<?php

namespace App\Services;

use App\Models\User;

/**
 * Telegram 群管 / 群娱乐共用的小工具：配置默认值、时长和流量解析、HTML @人、账号校验。
 */
class TelegramGroupKit
{
    public const MB = 1048576;

    /**
     * 插件配置默认值（后台没填或留空时用）。开关类默认值见 config.json，和这里保持一致。
     */
    public const DEFAULTS = [
        'group_main_chat_id' => '',
        // 群管
        'group_admin_cmd_enable' => true,
        'group_warn_limit' => '3',
        'group_warn_mute' => '1d',
        'group_banned_words' => '',
        'group_report_enable' => true,
        'group_report_threshold' => '3',
        'group_clean_service_enable' => true,
        'group_night_enable' => false,
        'group_night_start' => '01:00',
        'group_night_end' => '07:00',
        'group_night_mode' => 'text',
        'group_schedule_messages' => '',
        'group_schedule_delete_previous' => true,
        'group_expire_enable' => false,
        'group_expire_grace_days' => '3',
        'group_expire_action' => 'mute',
        // 娱乐
        'group_checkin_enable' => true,
        'group_dice_enable' => true,
        'group_dice_rewards' => '0,50,100,200,300,500',
        'group_dice_daily_limit' => '1',
        'group_dice_daily_cap_mb' => '5120',
        'group_red_packet_enable' => true,
        'group_giveaway_enable' => true,
        'group_rank_enable' => true,
        'group_rank_weekday' => '7',
        'group_rank_time' => '21:00',
        'group_rank_rewards_mb' => '1024,512,256',
        'group_quiz_enable' => false,
        'group_quiz_time' => '20:00',
        'group_quiz_minutes' => '60',
        'group_quiz_reward_mb' => '500',
        'group_quiz_questions' => self::DEFAULT_QUIZ,
    ];

    /** 每日一题默认题库：题目|选项1|选项2|选项3（可更多）|正确选项序号（从 1 起） */
    public const DEFAULT_QUIZ = "订阅链接相当于账号密码，下面哪种做法是对的？|发到群里让大家帮忙看|只在自己设备和私聊机器人里用|分享给朋友一起用|2\n"
        . "怀疑订阅链接被别人拿到了，第一步应该？|重置订阅链接|换个客户端|什么都不用做|1\n"
        . "晚高峰觉得卡，最先该试哪个？|卸载客户端|在客户端里换一个节点|重启路由器三次|2\n"
        . "客户端里节点全部超时，先做什么？|刷新/更新一次订阅|删掉所有节点|改系统时间|1\n"
        . "下面哪个是 Telegram 里查自己流量的命令（私聊机器人）？|/traffic|/price|/nodes|1\n"
        . "想在 Telegram 里拿最新订阅链接，私聊机器人发什么？|/start|/getlatesturl|/help|2\n"
        . "签到奖励的流量是怎么发的？|直接提高流量上限|抵扣本期已用流量|下个月才生效|2\n"
        . "手机系统时间不准，可能导致什么？|部分协议连不上|电量变快|没有影响|1\n"
        . "群里发什么能看到套餐价格？|/price|/dice|/rank|1\n"
        . "以下哪种情况最可能是被限速了？|某个时段持续大流量下载后变慢|刚续费完|换了个头像|1";

    /** 合并默认值：后台没保存过的新配置项、留空的项都用默认值。 */
    public static function config(array $config): array
    {
        $merged = self::DEFAULTS;
        foreach ($config as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $merged[$key] = $value;
        }
        return $merged;
    }

    public static function bool(array $config, string $key): bool
    {
        return filter_var($config[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(array $config, string $key, int $min, int $max): int
    {
        return max($min, min($max, (int) ($config[$key] ?? $min)));
    }

    /** 主群 id：没单独设置时用「群领优惠码」里填的群 id；都没有返回 null。 */
    public static function mainChatId(array $config): ?int
    {
        foreach (['group_main_chat_id', 'coupon_promo_group_id'] as $key) {
            $value = trim((string) ($config[$key] ?? ''));
            if (preg_match('/^-?\d+$/', $value)) {
                return (int) $value;
            }
        }
        return null;
    }

    /** 群里的交互功能：设置了主群就只在主群生效，没设置则所有群都生效。 */
    public static function inMainGroup(array $config, int $chatId): bool
    {
        $main = self::mainChatId($config);
        return $main === null || $main === $chatId;
    }

    /**
     * 时长：30m / 2h / 1d / 1w，纯数字按分钟。返回秒；格式不对返回 null。最长 366 天。
     */
    public static function parseDuration(string $text): ?int
    {
        if (!preg_match('/^(\d+)\s*(s|m|min|h|d|w|秒|分钟?|小时|天|周)?$/iu', trim($text), $m)) {
            return null;
        }
        $n = (int) $m[1];
        $unit = mb_strtolower($m[2] ?? 'm');
        $seconds = match ($unit) {
            's', '秒' => $n,
            'h', '小时' => $n * 3600,
            'd', '天' => $n * 86400,
            'w', '周' => $n * 604800,
            default => $n * 60,
        };
        if ($seconds <= 0) {
            return null;
        }
        return min($seconds, 366 * 86400);
    }

    public static function durationText(int $seconds): string
    {
        if ($seconds % 86400 === 0) {
            return ($seconds / 86400) . ' 天';
        }
        if ($seconds % 3600 === 0) {
            return ($seconds / 3600) . ' 小时';
        }
        return max(1, intdiv($seconds, 60)) . ' 分钟';
    }

    /** 流量：10G / 1.5GB / 500M / 500MB，纯数字按 MB。返回 MB；格式不对返回 null。 */
    public static function parseTrafficMb(string $text): ?int
    {
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*(g|gb|m|mb)?$/i', trim($text), $m)) {
            return null;
        }
        $value = (float) $m[1];
        $mb = in_array(strtolower($m[2] ?? 'm'), ['g', 'gb'], true) ? $value * 1024 : $value;
        $mb = (int) round($mb);
        return $mb > 0 ? $mb : null;
    }

    /** 金额：5元 / ¥5 / 5.5元。返回分；格式不对返回 null。 */
    public static function parseYuanCents(string $text): ?int
    {
        if (!preg_match('/^(?:¥|￥)?\s*(\d+(?:\.\d{1,2})?)\s*(?:元|块)?$/u', trim($text), $m)) {
            return null;
        }
        if (!preg_match('/[¥￥元块]/u', $text)) {
            return null;
        }
        $cents = (int) round(((float) $m[1]) * 100);
        return $cents > 0 ? $cents : null;
    }

    public static function trafficText(int $bytes): string
    {
        $mb = $bytes / self::MB;
        if ($mb >= 1024) {
            return rtrim(rtrim(number_format($mb / 1024, 2, '.', ''), '0'), '.') . ' GB';
        }
        return rtrim(rtrim(number_format($mb, 1, '.', ''), '0'), '.') . ' MB';
    }

    public static function yuan(int $cents): string
    {
        return rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    }

    /** HTML 模式下 @人（没有用户名也能 @ 到）。 */
    public static function mention(int $telegramId, string $name): string
    {
        $name = trim($name) !== '' ? $name : (string) $telegramId;
        return '<a href="tg://user?id=' . $telegramId . '">' . self::e(mb_substr($name, 0, 32)) . '</a>';
    }

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** 去掉 Telegram markdown 会出错的字符（发给管理员的通知是 markdown 模式）。 */
    public static function plain(string $text): string
    {
        return str_replace(['*', '_', '`', '[', ']'], ' ', $text);
    }

    public static function boundUser(int $telegramId): ?User
    {
        return User::where('telegram_id', $telegramId)->first();
    }

    /** 套餐有效：有套餐、未到期、未封禁。 */
    public static function planValid(User $user, ?int $now = null): bool
    {
        $now = $now ?? time();
        return !$user->banned
            && !empty($user->plan_id)
            && ($user->expired_at === null || (int) $user->expired_at > $now);
    }

    /** 拿奖励前的账号检查：返回不能领的原因，能领返回 null。 */
    public static function rewardBlockReason(?User $user): ?string
    {
        if (!$user) {
            return '请先私聊机器人发送 /bind + 订阅链接绑定账号';
        }
        if (!self::planValid($user)) {
            return '需要有效套餐才能参加';
        }
        return null;
    }

    /** 时间 HH:MM 转成当天分钟数；格式不对返回 null。 */
    public static function minuteOfDay(string $hhmm): ?int
    {
        if (!preg_match('/^(\d{1,2})[:：](\d{2})$/', trim($hhmm), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        if ($h > 23 || $i > 59) {
            return null;
        }
        return $h * 60 + $i;
    }

    /** 按行或逗号拆分的列表，去空。 */
    public static function lines(string $text, bool $commaToo = false): array
    {
        $parts = preg_split($commaToo ? '/[\r\n,，]+/u' : '/\r\n|\r|\n/', $text) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn($v) => $v !== ''));
    }

    /** 群消息链接（超级群 -100xxx → t.me/c/xxx/消息id）。 */
    public static function messageLink(int $chatId, int $messageId): ?string
    {
        $id = (string) $chatId;
        if (!str_starts_with($id, '-100')) {
            return null;
        }
        return 'https://t.me/c/' . substr($id, 4) . '/' . $messageId;
    }

    /** 抵扣已用流量（发奖用），调用方负责事务；返回实际抵扣字节。 */
    public static function grantTraffic(User $user, int $bytes): int
    {
        return CheckinService::deductUsed($user, $bytes);
    }

    public static function grantText(int $rewardBytes, int $grantedBytes): string
    {
        if ($grantedBytes >= $rewardBytes) {
            return '已抵扣 ' . self::trafficText($rewardBytes) . ' 已用流量';
        }
        if ($grantedBytes > 0) {
            return '本期已用流量不足，已抵扣 ' . self::trafficText($grantedBytes);
        }
        return '本期还没有已用流量，这次没有可抵扣的';
    }
}
