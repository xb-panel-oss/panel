<?php

namespace App\Console\Commands;

use App\Services\DailyReportService;
use Illuminate\Console\Command;

/**
 * Telegram 每日经营日报。定时任务每小时执行一次，到了后台设置的整点才真正发送；
 * 手动执行：php artisan report:daily --now [--date=2026-12-15] [--dry-run]
 */
class SendDailyReport extends Command
{
    protected $signature = 'report:daily {--now : 不看设置的时间立即发送} {--date= : 统计哪一天，默认昨天} {--dry-run : 只打印内容不发送}';

    protected $description = '发送 Telegram 每日经营日报';

    public function handle(): int
    {
        $date = $this->option('date') ?: null;
        if ($date && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $this->error('日期格式应为 YYYY-MM-DD');
            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->line(DailyReportService::format(DailyReportService::collect($date)));
            $this->info('收件人：' . DailyReportService::recipients()->count() . ' 人（只打印，未发送）');
            return self::SUCCESS;
        }
        if ($this->option('now')) {
            $sent = DailyReportService::send($date);
            $this->info("已发给 {$sent} 位管理员");
            return self::SUCCESS;
        }
        DailyReportService::sendIfDue();
        return self::SUCCESS;
    }
}
