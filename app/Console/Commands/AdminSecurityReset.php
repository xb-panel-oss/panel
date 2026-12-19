<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * 被后台安全设置锁在外面时的应急命令（在服务器上运行）：
 *   php artisan admin:security-reset --whitelist            清空后台 IP 白名单
 *   php artisan admin:security-reset --2fa=admin@example.com 关闭某个管理员的两步验证
 */
class AdminSecurityReset extends Command
{
    protected $signature = 'admin:security-reset {--whitelist : 清空后台 IP 白名单} {--2fa= : 关闭该邮箱管理员的两步验证}';

    protected $description = '应急：清空后台 IP 白名单或关闭管理员两步验证';

    public function handle(): int
    {
        $did = false;
        if ($this->option('whitelist')) {
            admin_setting(['admin_ip_whitelist' => '']);
            $this->info('后台 IP 白名单已清空');
            $did = true;
        }
        if ($email = $this->option('2fa')) {
            $user = User::byEmail((string) $email)->first();
            if (!$user) {
                $this->error("找不到用户 {$email}");
                return self::FAILURE;
            }
            $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled_at' => null])->save();
            $this->info("已关闭 {$user->email} 的两步验证");
            $did = true;
        }
        if (!$did) {
            $this->line('用法：php artisan admin:security-reset --whitelist 或 --2fa=邮箱');
        }
        return self::SUCCESS;
    }
}
