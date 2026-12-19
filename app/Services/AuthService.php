<?php

namespace App\Services;

use App\Models\User;
use App\Support\UserAgentParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    private User $user;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function generateAuthData(): array
    {
        // Create a new Sanctum token with device info
        $token = $this->user->createToken(
            Str::random(20), // token name (device identifier)
            ['*'], // abilities
            now()->addYear() // expiration
        );

        // 登录设备管理：记下登录时的 IP 和客户端，「我的 → 登录设备」里展示
        try {
            $request = request();
            $ip = mb_substr((string) $request->ip(), 0, 64) ?: null;
            $token->accessToken->forceFill([
                'ip' => $ip,
                'last_ip' => $ip,
                'ua' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            ])->save();
        } catch (\Throwable) {
            // 记不上设备信息不影响登录
        }

        // Format token: remove ID prefix and add Bearer
        $tokenParts = explode('|', $token->plainTextToken);
        $formattedToken = 'Bearer ' . ($tokenParts[1] ?? $tokenParts[0]);

        return [
            'token' => $this->user->token,
            'auth_data' => $formattedToken,
            'is_admin' => $this->user->is_admin,
            // 管理员开了两步验证：这个令牌要再验证一次验证码才能进后台（前台不受影响）
            'two_factor_required' => $this->user->is_admin && TwoFactorService::isEnabled($this->user),
        ];
    }

    /**
     * 登录设备列表：最近使用的在前，当前请求用的令牌标 is_current。
     * 不返回令牌本身和名称；IP 归属地按 IP 缓存 7 天，单次最多新查 4 个（在线查询每个最多 2 秒），其余下次再补。
     */
    public function getSessions(?int $currentTokenId = null): array
    {
        $tokens = $this->user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->get();

        $lookups = 0;
        return $tokens->map(function (PersonalAccessToken $t) use ($currentTokenId, &$lookups) {
            $ip = $t->last_ip ?: $t->ip;
            $region = null;
            if ($ip) {
                $key = 'ip_region:' . $ip;
                if (Cache::has($key)) {
                    $region = Cache::get($key) ?: null;
                } elseif ($lookups < 4) {
                    $lookups++;
                    $region = IpRegionService::lookup($ip);
                    // 查不到的只缓存 1 小时，避免在线库临时失败后一周都没有归属地
                    Cache::put($key, $region ?? '', $region ? now()->addDays(7) : now()->addHour());
                }
            }
            return [
                'id' => $t->id,
                'is_current' => $currentTokenId !== null && (int) $t->id === $currentTokenId,
                'device' => UserAgentParser::parse($t->ua),
                'has_device_info' => !empty($t->ua) || !empty($t->ip),
                'ip' => $ip,
                'login_ip' => $t->ip,
                'region' => $region,
                'created_at' => $t->created_at?->timestamp,
                'last_used_at' => ($t->last_used_at ?? $t->created_at)?->timestamp,
                'expires_at' => $t->expires_at?->timestamp,
            ];
        })->values()->all();
    }

    public function removeSession(string $sessionId): bool
    {
        $this->user->tokens()->where('id', $sessionId)->delete();
        return true;
    }

    /** 下线除当前令牌外的所有设备，返回下线数量 */
    public function removeOtherSessions(?int $currentTokenId): int
    {
        $query = $this->user->tokens();
        if ($currentTokenId !== null) {
            $query->where('id', '!=', $currentTokenId);
        }
        return $query->delete();
    }

    public function removeAllSessions(): bool
    {
        $this->user->tokens()->delete();
        return true;
    }

    public static function findUserByBearerToken(string $bearerToken): ?User
    {
        $token = str_replace('Bearer ', '', $bearerToken);
        
        $accessToken = PersonalAccessToken::findToken($token);
        
        $tokenable = $accessToken?->tokenable;
        
        return $tokenable instanceof User ? $tokenable : null;
    }

    /**
     * 解密认证数据
     *
     * @param string $authorization
     * @return array|null 用户数据或null
     */
    public static function decryptAuthData(string $authorization): ?array
    {
        $user = self::findUserByBearerToken($authorization);
        
        if (!$user) {
            return null;
        }
        
        return [
            'id' => $user->id,
            'email' => $user->email,
            'is_admin' => (bool)$user->is_admin,
            'is_staff' => (bool)$user->is_staff
        ];
    }
}
