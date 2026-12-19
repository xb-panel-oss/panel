<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * 注册/登录黑名单：邮箱域名（含常见临时邮箱）和 IP / IP 段。
 *
 * 作用范围：发送邮箱验证码、注册（域名 + IP），密码登录、邮件链接登录（只看 IP，管理员不受限）。
 * 已注册用户换邮箱域名不受影响；被拦截的次数按天计数，供后台查看。
 */
class BlacklistService
{
    /** 常见临时/一次性邮箱域名（开关 blacklist_disposable 打开时生效） */
    public const DISPOSABLE_DOMAINS = [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', 'guerrillamail.com', 'guerrillamail.net',
        'guerrillamail.org', 'guerrillamail.biz', 'guerrillamailblock.com', 'sharklasers.com', 'grr.la',
        'mailinator.com', 'mailinator.net', 'mailinator2.com', 'maildrop.cc', 'yopmail.com', 'yopmail.net',
        'yopmail.fr', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'tempmail.net', 'tempmailo.com',
        'tempmail.plus', 'tempr.email', 'throwawaymail.com', 'trashmail.com', 'trashmail.de', 'getnada.com',
        'nada.email', 'dispostable.com', 'mintemail.com', 'mohmal.com', 'mailnesia.com', 'mailcatch.com',
        'emailondeck.com', 'fakeinbox.com', 'spambox.us', 'spam4.me', 'mytemp.email', 'tmpmail.org',
        'tmpmail.net', 'tmail.ws', 'moakt.com', 'emailfake.com', 'fakemail.net', 'burnermail.io',
        'mail.tm', 'mail.gw', 'linshiyouxiang.net', 'bccto.me', '027168.com', 'chacuo.net', '1secmail.com',
        '1secmail.net', '1secmail.org', 'harakirimail.com', 'inboxkitten.com', 'mailpoof.com', 'dropmail.me',
        'emltmp.com', 'tempinbox.com', 'mvrht.net', 'cuvox.de', 'armyspy.com', 'dayrep.com', 'einrot.com',
        'fleckens.hu', 'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us',
    ];

    public const TYPE_EMAIL = 'email';
    public const TYPE_IP = 'ip';

    /** @return list<string> */
    public static function emailDomains(): array
    {
        $list = admin_setting('blacklist_email_domains');
        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }

    /** @return list<string> */
    public static function ips(): array
    {
        $list = admin_setting('blacklist_ips');
        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }

    public static function disposableEnabled(): bool
    {
        return (bool) admin_setting('blacklist_disposable', false);
    }

    /** 邮箱被拦截时返回命中的规则，否则 null。子域名也算命中：mail.example.com 命中 example.com */
    public static function emailRule(string $email): ?string
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return null;
        }
        $domain = strtolower(trim(substr($email, $at + 1)));
        if ($domain === '') {
            return null;
        }
        $rules = self::emailDomains();
        if (self::disposableEnabled()) {
            $rules = array_merge($rules, self::DISPOSABLE_DOMAINS);
        }
        foreach ($rules as $rule) {
            $rule = ltrim(strtolower($rule), '@.');
            if ($rule !== '' && ($domain === $rule || str_ends_with($domain, '.' . $rule))) {
                return $rule;
            }
        }
        return null;
    }

    public static function ipBlocked(?string $ip): bool
    {
        if (!$ip) {
            return false;
        }
        $list = self::ips();
        return $list && IpUtils::checkIp($ip, $list);
    }

    /** 统一检查并计数；被拦截时返回给用户看的错误（不说明具体原因，避免被试探） */
    public static function check(?string $ip, ?string $email = null): ?array
    {
        if (self::ipBlocked($ip)) {
            self::hit(self::TYPE_IP);
            return [403, __('The current network environment is restricted, please try again later or contact support')];
        }
        if ($email !== null && self::emailRule($email) !== null) {
            self::hit(self::TYPE_EMAIL);
            return [400, __('This email domain is not supported, please use another email')];
        }
        return null;
    }

    public static function hit(string $type): void
    {
        $key = 'blacklist_hits:' . date('Ymd') . ':' . $type;
        Cache::add($key, 0, 8 * 86400);
        Cache::increment($key);
    }

    /** @return list<array{date:string, ip:int, email:int}> 最近 7 天的拦截次数 */
    public static function hits(): array
    {
        $out = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Ymd', strtotime("-{$i} days"));
            $out[] = [
                'date' => date('m-d', strtotime($day)),
                'ip' => (int) Cache::get("blacklist_hits:{$day}:" . self::TYPE_IP, 0),
                'email' => (int) Cache::get("blacklist_hits:{$day}:" . self::TYPE_EMAIL, 0),
            ];
        }
        return $out;
    }

    /**
     * 解析并校验 IP 规则，返回 [合法列表, 不合法的行]
     *
     * @param array<mixed> $lines
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function parseIps(array $lines): array
    {
        $ok = [];
        $bad = [];
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            [$ip, $mask] = array_pad(explode('/', $line, 2), 2, null);
            $valid = filter_var($ip, FILTER_VALIDATE_IP) !== false;
            if ($valid && $mask !== null) {
                $max = str_contains($ip, ':') ? 128 : 32;
                $valid = ctype_digit($mask) && (int) $mask >= 8 && (int) $mask <= $max;
            }
            $valid ? $ok[] = $line : $bad[] = $line;
        }
        return [array_values(array_unique($ok)), $bad];
    }

    /**
     * @param array<mixed> $lines
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function parseDomains(array $lines): array
    {
        $ok = [];
        $bad = [];
        foreach ($lines as $line) {
            $line = ltrim(strtolower(trim((string) $line)), '@.');
            if ($line === '') {
                continue;
            }
            preg_match('/^([a-z0-9-]+\.)+[a-z0-9-]{2,}$/', $line) ? $ok[] = $line : $bad[] = $line;
        }
        return [array_values(array_unique($ok)), $bad];
    }
}
