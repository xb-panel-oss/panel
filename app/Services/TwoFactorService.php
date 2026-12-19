<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * 管理员两步验证（TOTP，RFC 6238：30 秒一码、6 位、HMAC-SHA1），
 * 兼容 Google Authenticator、Microsoft Authenticator、1Password 等。
 *
 * 开启后，后台接口要求当前登录令牌带 ABILITY 能力；
 * 密码登录拿到的令牌没有这个能力，需再输一次验证码（verifyToken）后才能访问后台。
 * 普通用户前台登录不受影响。
 */
class TwoFactorService
{
    public const ABILITY = 'admin-2fa';
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const MAX_ATTEMPTS = 5;
    private const ATTEMPT_WINDOW = 600;

    public static function isEnabled(User $user): bool
    {
        return !empty($user->two_factor_enabled_at) && !empty($user->two_factor_secret);
    }

    public static function generateSecret(): string
    {
        $bytes = random_bytes(20);
        return self::base32Encode($bytes);
    }

    public static function otpauthUrl(string $secret, string $account): string
    {
        $issuer = (string) admin_setting('app_name', 'Xboard');
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function qrSvg(string $content): string
    {
        $renderer = new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($content);
        // 去掉 XML 声明，方便直接嵌进页面
        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /**
     * 校验验证码，允许前后各 1 个周期的时钟误差；同一个码不能重复使用。
     */
    public static function verifyCode(string $secret, string $code, ?int $userId = null, ?int $now = null): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $now = $now ?? time();
        $counter = intdiv($now, 30);
        foreach ([-1, 0, 1] as $offset) {
            if (hash_equals(self::codeAt($secret, $counter + $offset), $code)) {
                if ($userId !== null) {
                    $key = "admin_2fa_used:{$userId}:" . ($counter + $offset);
                    if (!Cache::add($key, 1, 120)) {
                        return false;
                    }
                }
                return true;
            }
        }
        return false;
    }

    public static function codeAt(string $secret, int $counter): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('N*', 0, $counter), $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function decryptSecret(User $user): ?string
    {
        if (empty($user->two_factor_secret)) {
            return null;
        }
        try {
            return Crypt::decryptString($user->two_factor_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 校验某个管理员输入的验证码，带失败次数限制（10 分钟内最多 5 次）。
     *
     * @return array{0: bool, 1: string}
     */
    public static function checkUserCode(User $user, string $code): array
    {
        $attemptKey = "admin_2fa_attempts:{$user->id}";
        $attempts = (int) Cache::get($attemptKey, 0);
        if ($attempts >= self::MAX_ATTEMPTS) {
            return [false, '验证码错误次数过多，请 10 分钟后再试'];
        }
        $secret = self::decryptSecret($user);
        if (!$secret || !self::verifyCode($secret, $code, $user->id)) {
            Cache::put($attemptKey, $attempts + 1, self::ATTEMPT_WINDOW);
            return [false, '验证码不正确'];
        }
        Cache::forget($attemptKey);
        return [true, ''];
    }

    public static function tokenVerified(?PersonalAccessToken $token): bool
    {
        if (!$token) {
            return false;
        }
        return in_array(self::ABILITY, (array) $token->abilities, true);
    }

    public static function markTokenVerified(PersonalAccessToken $token): void
    {
        $abilities = (array) $token->abilities;
        if (!in_array(self::ABILITY, $abilities, true)) {
            $abilities[] = self::ABILITY;
            $token->forceFill(['abilities' => $abilities])->save();
        }
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }
        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[\s=]+/', '', $text) ?? '');
        $bits = '';
        foreach (str_split($text) as $char) {
            $pos = strpos(self::ALPHABET, $char);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }
}
