<?php

namespace App\Services;

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 登录记录。密码登录（成功/密码错误）、邮件链接登录、注册、后台两步验证都会记一笔。
 * 管理员从没用过的 IP 登录成功时，推 Telegram 提醒所有绑定了 Telegram 的管理员。
 */
class LoginLogService
{
    public const METHOD_PASSWORD = 'password';
    public const METHOD_MAIL_LINK = 'mail_link';
    public const METHOD_REGISTER = 'register';
    public const METHOD_TWO_FACTOR = '2fa';

    public const METHOD_NAMES = [
        self::METHOD_PASSWORD => '密码登录',
        self::METHOD_MAIL_LINK => '邮件链接登录',
        self::METHOD_REGISTER => '注册',
        self::METHOD_TWO_FACTOR => '后台两步验证',
    ];

    public static function record(User $user, string $method, bool $success, Request $request): void
    {
        try {
            $ip = (string) $request->ip();
            $isAdmin = (bool) $user->is_admin;
            $isNewAdminIp = $isAdmin && $success && $method === self::METHOD_PASSWORD
                && LoginLog::where('user_id', $user->id)->where('success', true)->exists()
                && !LoginLog::where('user_id', $user->id)->where('success', true)->where('ip', $ip)->exists();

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
}
