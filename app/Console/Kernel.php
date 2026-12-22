<?php

namespace App\Console;

use App\Services\Plugin\PluginManager;
use App\Utils\CacheKey;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param \Illuminate\Console\Scheduling\Schedule $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule): void
    {
        Cache::put(CacheKey::get('SCHEDULE_LAST_CHECK_AT', null), time());
        // v2board
        $schedule->command('xboard:statistics')->dailyAt('0:10')->onOneServer();
        // check
        $schedule->command('check:order')->everyMinute()->onOneServer()->withoutOverlapping(5);
        $schedule->command('check:commission')->everyMinute()->onOneServer()->withoutOverlapping(5);
        $schedule->command('check:ticket')->everyMinute()->onOneServer()->withoutOverlapping(5);
        $schedule->command('check:server')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
        $schedule->command('server:sample-online')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
        $schedule->command('mail:send-scheduled')->everyMinute()->onOneServer()->withoutOverlapping(10);
        // 限速规则：到期结束、按规则自动降速/恢复
        $schedule->command('speed-limit:evaluate')->everyMinute()->onOneServer()->withoutOverlapping(5);
        // 防共享：多个网络持续同时使用同一订阅
        $schedule->command('share-guard:evaluate')->everyMinute()->onOneServer()->withoutOverlapping(5);
        $schedule->command('check:traffic-exceeded')->everyMinute()->onOneServer()->withoutOverlapping(10)->runInBackground();
        // reset
        $schedule->command('reset:traffic')->everyMinute()->onOneServer()->withoutOverlapping(10);
        $schedule->command('reset:log')->daily()->onOneServer();
        // 智易收：异步通知不可靠，每 3 分钟主动查一次待支付订单
        $schedule->command('zhiyishou:poll')->everyThreeMinutes()->onOneServer()->withoutOverlapping(10);
        // invite rewards: mark overdue unused rewards as expired
        $schedule->command('invite-reward:expire')->daily()->onOneServer();
        // send
        $schedule->command('send:remindMail', ['--force'])->hourly()->onOneServer();
        // 自动营销邮件（用量升级推荐、流失召回），后台「自动营销」里开启才会发
        $schedule->command('marketing:send')->hourlyAt(20)->onOneServer()->withoutOverlapping(60);
        // Telegram 日报：每小时检查一次，到后台设置的整点才发送
        $schedule->command('report:daily')->hourly()->onOneServer();
        // horizon metrics
        $schedule->command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
        // cleanup stale online_count (GC for Redis TTL expiration)
        $schedule->command('cleanup:online-status')->everyFiveMinutes()->onOneServer();
        // 数据库备份：每分钟执行一次，跑后台排队的手动备份，并在设置的整点做每日备份
        $schedule->command('backup:run')->everyMinute()->onOneServer()->withoutOverlapping(180)->runInBackground();
        // backup Timing
        // if (env('ENABLE_AUTO_BACKUP_AND_UPDATE', false)) {
        //     $schedule->command('backup:database', ['true'])->daily()->onOneServer();
        // }
        app(PluginManager::class)->registerPluginSchedules($schedule);

    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        try {
            app(PluginManager::class)->initializeEnabledPlugins();
        } catch (\Exception $e) {
        }
        require base_path('routes/console.php');
    }
}
