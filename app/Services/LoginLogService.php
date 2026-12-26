<?php

namespace App\Services;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 登录记录。密码登录（成功/密码错误）、邮件链接登录、注册、后台两步验证都会记一笔；
 * 带着已有令牌打开网站（自动登录）每天只记当天第一次。
 * 管理员从没用过的 IP 登录成功时，推 Telegram 提醒所有绑定了 Telegram 的管理员。
 */
class LoginLogService
{
    public const METHOD_PASSWORD = 'password';
    public const METHOD_MAIL_LINK = 'mail_link';
    public const METHOD_REGISTER = 'register';
    public const METHOD_TWO_FACTOR = '2fa';
    public const METHOD_SSO = 'xingyu_sso';
    public const METHOD_TOKEN = 'token';

    /** 持续访问时，最后登录时间最多隔这么多秒更新一次 */
    private const TOUCH_INTERVAL = 600;

    public const METHOD_NAMES = [
        self::METHOD_PASSWORD => '密码登录',
        self::METHOD_MAIL_LINK => '邮件链接登录',
        self::METHOD_REGISTER => '注册',
        self::METHOD_TWO_FACTOR => '后台两步验证',
        self::METHOD_SSO => '星屿AI 互通登录',
        self::METHOD_TOKEN => '自动登录',
    ];

    public static function record(User $user, string $method, bool $success, Request $request): void
    {
        try {
            $ip = (string) $request->ip();
            $isAdmin = (bool) $user->is_admin;
            $isNewAdminIp = $isAdmin && $success && $method === self::METHOD_PASSWORD
                && LoginLog::where('user_id', $user->id)->where('success', true)->exists()
                // 自动登录不算「用过的 IP」：令牌被盗用时先留下的访问记录不能让后面的新 IP 提醒失效
                && !LoginLog::where('user_id', $user->id)->where('success', true)
                    ->where('method', '!=', self::METHOD_TOKEN)->where('ip', $ip)->exists();

            LoginLog::create([
                'user_id' => $user->id,
                'ip' => $ip !== '' ? mb_substr($ip, 0, 64) : null,
                'ua' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'method' => $method,
                'success' => $success,
                'is_admin' => $isAdmin,
            ]);


            if ($isNewAdminIp && (int) admin_setting('admin_login_alert', 1) && admin_setting('telegram_bot_enable', 0)) {
                $region = IpRegionService::lookup($ip);
                $message = "⚠️ 后台账号新 IP 登录\n账号：{$user->email}\nIP：{$ip}" . ($region ? "（{$region}）" : '')
                    . "\n时间：" . date('Y-m-d H:i:s') . "\n不是你本人操作的话，请立即修改密码并开启两步验证。";
                (new TelegramService())->sendMessageWithAdmin($message);
            }
        } catch (\Throwable $e) {
            Log::warning('登录记录写入失败', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 令牌自动登录：刷新最后登录时间，当天第一次访问时补一条「自动登录」记录。
     * 每个带令牌的请求都会进来，所以先看内存里的时间，要写库时再用条件更新抢占，并发请求只有一个能记上。
     */
    public static function touch(User $user, Request $request): void
    {
        try {
            $now = time();
            $last = (int) $user->getRawOriginal('last_login_at');
            $today = strtotime('today', $now);
            $firstToday = $last < $today;
            if (!$firstToday && $now - $last < self::TOUCH_INTERVAL) {
                return;
            }

            // toBase：不触发模型事件，也不改 updated_at
            $updated = User::query()->whereKey($user->id)
                ->where(fn ($q) => $q->whereNull('last_login_at')
                    ->orWhere('last_login_at', '<', $firstToday ? $today : $now - self::TOUCH_INTERVAL + 1))
                ->toBase()
                ->update(['last_login_at' => $now]);
            if (!$updated) {
                return;
            }
            $user->setAttribute('last_login_at', $now);
            $user->syncOriginalAttribute('last_login_at');

            if ($firstToday) {
                self::record($user, self::METHOD_TOKEN, true, $request);
            }
        } catch (\Throwable $e) {
            Log::warning('最后登录时间更新失败', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
