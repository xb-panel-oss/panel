<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * 星屿双站账号互通票据：HS256 JWT，60 秒有效，nonce 单次使用。
 * 主商城 iss=xingyu350.com aud=ai.xingyu350.com；
 * AI 商城 iss=ai.xingyu350.com aud=xingyu350.com。
 * 星屿 API（sub2api）iss=xingyu350.com aud=api.xingyu350.com，
 * 用独立密钥 XINGYU_API_SSO_SECRET，与星屿AI 密钥隔离。
 * 共享密钥只放服务器 .env，不进仓库。
 */
class XingyuSsoService
{
    public const MAIN_ISS = 'xingyu350.com';
    public const AI_ISS = 'ai.xingyu350.com';
    public const API_AUD = 'api.xingyu350.com';
    public const TTL = 60;

    public static function secret(): ?string
    {
        $s = config('xingyu.sso_secret');
        return is_string($s) && strlen($s) >= 32 ? $s : null;
    }

    /** 星屿 API 专用密钥，与星屿AI 的 XINGYU_SSO_SECRET 隔离，互不通用 */
    public static function apiSecret(): ?string
    {
        $s = config('xingyu.api_sso_secret');
        return is_string($s) && strlen($s) >= 32 ? $s : null;
    }

    public static function apiBaseUrl(): string
    {
        return rtrim((string) config('xingyu.api_url', 'https://api.xingyu350.com'), '/');
    }

    /** 已登录主商城用户 -> 跳星屿 API 兑换落地页的带票据 URL（路径待 sub2api 侧定稿） */
    public static function apiLoginUrl(User $user): ?string
    {
        $ticket = self::sign($user, self::MAIN_ISS, self::API_AUD, self::apiSecret());
        return $ticket ? self::apiBaseUrl() . '/auth/bridge?ticket=' . urlencode($ticket) : null;
    }

    public static function aiBaseUrl(): string
    {
        return rtrim((string) config('xingyu.ai_url', 'https://ai.xingyu350.com'), '/');
    }

    /** 已登录主商城用户 -> 跳 AI 商城的带票据 URL */
    public static function aiLoginUrl(User $user): ?string
    {
        $ticket = self::sign($user, self::MAIN_ISS, self::AI_ISS);
        return $ticket ? self::aiBaseUrl() . '/auth/xingyu/callback?ticket=' . urlencode($ticket) : null;
    }

    /** $secret=false 用星屿AI 密钥；传字符串用指定密钥；传 null 表示未配置、直接拒绝（不回退旧密钥） */
    public static function sign(User $user, string $iss, string $aud, string|false|null $secret = false): ?string
    {
        $secret = $secret === false ? self::secret() : $secret;
        if (!$secret) {
            return null;
        }
        $now = time();
        $header = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::b64(json_encode([
            'iss' => $iss,
            'aud' => $aud,
            'sub' => (string) $user->id,
            'uid' => (int) $user->id,
            'email' => User::normalizeEmail((string) $user->email),
            // 第二期补带：商城无 email_verified 列，注册邮箱验证开启时账号邮箱即已验证
            'email_verified' => XingyuBridgeService::emailVerified(),
            'iat' => $now,
            'exp' => $now + self::TTL,
            'nonce' => Str::random(32),
            'jti' => Str::uuid()->toString(),
        ]));
        $sig = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));
        return "$header.$payload.$sig";
    }

    /**
     * 验票：签名/iss/aud/exp 全过且 nonce 未用过才返回 payload，nonce 立即烧掉（单次）。
     * @return array<string,mixed>|null
     */
    public static function verify(string $ticket, string $expectedIss, string $expectedAud): ?array
    {
        $secret = self::secret();
        if (!$secret) {
            return null;
        }
        $parts = explode('.', $ticket);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $payload, $sig] = $parts;
        $expected = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $head = json_decode(self::unb64($header), true);
        $data = json_decode(self::unb64($payload), true);
        if (!is_array($head) || ($head['alg'] ?? null) !== 'HS256' || !is_array($data)) {
            return null;
        }
        if (($data['iss'] ?? null) !== $expectedIss || ($data['aud'] ?? null) !== $expectedAud) {
            return null;
        }
        $now = time();
        if (!is_int($data['exp'] ?? null) || $data['exp'] < $now || $data['exp'] > $now + self::TTL + 30) {
            return null;
        }
        if (!is_string($data['email'] ?? null) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $nonce = $data['nonce'] ?? $data['jti'] ?? null;
        if (!is_string($nonce) || $nonce === '') {
            return null;
        }
        // 单次使用：Cache::add 原子占位，重复票据直接拒
        if (!Cache::add('xingyu_sso_nonce:' . hash('sha256', $nonce), 1, self::TTL + 60)) {
            return null;
        }
        return $data;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
