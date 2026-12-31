<?php

namespace App\Services;

use App\Models\User;
use App\Utils\CacheKey;
use App\Utils\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 星屿 API 同邮箱同密码登录（第二期）：sub2api 回调商城验证密码，商城是密码权威源。
 * 契约：~/workspace/xingyu-relay/password-bridge-contract.md（沙箱侧文档）。
 * 三重防护：来源 IP 白名单 + HMAC-SHA256 签名（独立密钥）+ 限流（复用 password_limit）。
 * 响应绝不返回密码哈希；错误不区分邮箱不存在/密码错；审计不记请求体/密码。
 */
class XingyuBridgeService
{
    /** 签名时间戳允许偏差（秒） */
    public const TIMESTAMP_WINDOW = 120;
    /** nonce 防重放记录时长（秒） */
    public const NONCE_TTL = 300;

    /** 用户不存在时跑一遍 bcrypt 拉平时序，避免按响应时间枚举账号 */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public static function secret(): ?string
    {
        $s = config('xingyu.api_password_verify_secret');
        return is_string($s) && strlen($s) >= 32 ? $s : null;
    }

    /** @return string[] */
    public static function allowedIps(): array
    {
        $raw = (string) config('xingyu.api_bridge_ips', '');
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    public static function ipAllowed(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && in_array($ip, self::allowedIps(), true);
    }

    /**
     * 验签：HMAC-SHA256(secret, timestamp + "\n" + nonce + "\n" + sha256hex(rawBody))。
     * 时间戳 ±120 秒；nonce 单次（Cache 原子占位记 5 分钟）。任一不过返回 false，不泄露原因。
     */
    public static function verifySignature(Request $request): bool
    {
        $secret = self::secret();
        if (!$secret) {
            return false;
        }
        $timestamp = (string) $request->header('X-Xingyu-Timestamp', '');
        $nonce = (string) $request->header('X-Xingyu-Nonce', '');
        $signature = (string) $request->header('X-Xingyu-Signature', '');
        if (!ctype_digit($timestamp) || strlen($nonce) < 16 || strlen($nonce) > 128 || $signature === '') {
            return false;
        }
        if (abs(time() - (int) $timestamp) > self::TIMESTAMP_WINDOW) {
            return false;
        }
        $bodyHash = hash('sha256', (string) $request->getContent());
        $expected = hash_hmac('sha256', $timestamp . "\n" . $nonce . "\n" . $bodyHash, $secret);
        if (!hash_equals($expected, strtolower($signature))) {
            return false;
        }
        // 签名过了才占 nonce，防攻击者用伪造请求烧掉正常 nonce
        return Cache::add('xingyu_bridge_nonce:' . hash('sha256', $nonce), 1, self::NONCE_TTL);
    }

    /**
     * 验证邮箱密码。返回 [httpStatus, payload]，payload 形状见契约。
     * 限流复用商城 password_limit：email 计数与商城登录共享，另加 email+IP 计数防单源撞库。
     *
     * @return array{0:int,1:array<string,mixed>}
     */
    public static function verifyPassword(string $email, string $password, string $ip): array
    {
        $email = User::normalizeEmail($email);
        $limitEnabled = (bool) (int) admin_setting('password_limit_enable', true);
        $limitCount = (int) admin_setting('password_limit_count', 5);
        $limitExpire = 60 * (int) admin_setting('password_limit_expire', 60);
        $emailKey = CacheKey::get('PASSWORD_ERROR_LIMIT', $email);
        $ipEmailKey = 'xingyu_bridge_fail:' . hash('sha256', $ip . '|' . $email);

        if ($limitEnabled && $limitCount > 0) {
            if ((int) Cache::get($emailKey, 0) >= $limitCount
                || (int) Cache::get($ipEmailKey, 0) >= $limitCount) {
                return [429, ['valid' => false]];
            }
        }

        $user = User::byEmail($email)->first();
        if (!$user) {
            password_verify($password, self::DUMMY_HASH);
            self::recordFailure($limitEnabled, $emailKey, $ipEmailKey, $limitExpire);
            return [200, ['valid' => false]];
        }

        $ok = Helper::multiPasswordVerify(
            $user->password_algo,
            $user->password_salt,
            $password,
            $user->password
        );
        if (!$ok) {
            self::recordFailure($limitEnabled, $emailKey, $ipEmailKey, $limitExpire);
            Log::info('xingyu bridge verify failed', ['uid' => (int) $user->id, 'ip' => $ip]);
            return [200, ['valid' => false]];
        }

        // 管理员/员工禁互通（与一期 SSO 一致）：密码对也不放行，且不泄露身份信息
        if ($user->is_admin || $user->is_staff) {
            Log::info('xingyu bridge verify admin rejected', ['uid' => (int) $user->id, 'ip' => $ip]);
            return [200, ['valid' => false]];
        }

        self::upgradeHashIfNeeded($user, $password);
        Cache::forget($ipEmailKey);
        Log::info('xingyu bridge verify ok', ['uid' => (int) $user->id, 'ip' => $ip, 'banned' => (bool) $user->banned]);

        return [200, [
            'valid' => true,
            'uid' => (int) $user->id,
            'email' => User::normalizeEmail((string) $user->email),
            'email_verified' => self::emailVerified(),
            'banned' => (bool) $user->banned,
        ]];
    }

    /**
     * 商城用户表无 email_verified 列：注册邮箱验证开启时，账号邮箱即已验证。
     * 部署前须确认生产 admin_setting email_verify=1，否则此处如实返回 false，
     * sub2api 侧会拒绝互通登录（宁可拒，不可冒登）。
     */
    public static function emailVerified(): bool
    {
        return (bool) (int) admin_setting('email_verify', 0);
    }

    private static function recordFailure(bool $enabled, string $emailKey, string $ipEmailKey, int $expire): void
    {
        if (!$enabled) {
            return;
        }
        Cache::put($emailKey, (int) Cache::get($emailKey, 0) + 1, $expire);
        Cache::put($ipEmailKey, (int) Cache::get($ipEmailKey, 0) + 1, $expire);
    }

    /** 历史弱哈希（md5/sha256 等）或 bcrypt 参数过时：验证成功顺带升级，与改密路径一致 */
    private static function upgradeHashIfNeeded(User $user, string $password): void
    {
        $algo = $user->password_algo;
        $needs = ($algo !== null && $algo !== '')
            || password_needs_rehash((string) $user->password, PASSWORD_DEFAULT);
        if (!$needs) {
            return;
        }
        $user->password = password_hash($password, PASSWORD_DEFAULT);
        $user->password_algo = null;
        $user->password_salt = null;
        $user->save();
    }
}
