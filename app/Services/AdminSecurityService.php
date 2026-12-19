<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * 后台访问控制：IP 白名单。
 * 设置项 admin_ip_whitelist：每行一个 IP 或网段（如 1.2.3.4、10.0.0.0/8），留空表示不限制。
 * 被锁在外面时在服务器上运行 php artisan admin:security-reset --whitelist 清空。
 */
class AdminSecurityService
{
    /** @return string[] */
    public static function whitelist(): array
    {
        return self::parseList((string) admin_setting('admin_ip_whitelist', ''));
    }

    /** @return string[] */
    public static function parseList(string $raw): array
    {
        $items = preg_split('/[\s,，;；]+/u', $raw) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $items), fn ($v) => $v !== '')));
    }

    public static function isValidEntry(string $entry): bool
    {
        if (str_contains($entry, '/')) {
            [$ip, $mask] = explode('/', $entry, 2);
            if (!ctype_digit($mask)) {
                return false;
            }
            $max = str_contains($ip, ':') ? 128 : 32;
            return filter_var($ip, FILTER_VALIDATE_IP) !== false && (int) $mask <= $max;
        }
        return filter_var($entry, FILTER_VALIDATE_IP) !== false;
    }

    public static function ipAllowed(?string $ip, ?array $list = null): bool
    {
        $list = $list ?? self::whitelist();
        if (!$list) {
            return true;
        }
        if (!$ip) {
            return false;
        }
        return IpUtils::checkIp($ip, $list);
    }
}
