<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * 数据库备份。定时任务每分钟执行一次：先跑后台点了「立即备份」排队的任务，
 * 再看是否到了后台设置的每日备份时间。
 * 手动执行：php artisan backup:run --now
 */
class RunBackup extends Command
{
    protected $signature = 'backup:run {--now : 不看设置立即备份一次}';

    protected $description = '数据库备份（本地 + 可选 S3/R2），按后台「数据库备份」页的设置执行';

    public function handle(): int
    {
        if ($this->option('now')) {
            $backup = app(BackupService::class)->run(BackupService::start('manual'));
            return $this->report($backup);
        }
        $count = BackupService::runPending();
        if ($count) {
            $this->info("已执行 {$count} 个排队中的手动备份");
        }
        $backup = BackupService::runIfDue();
        if ($backup) {
            return $this->report($backup);
        }
        return self::SUCCESS;
    }

    private function report(Backup $backup): int
    {
        if ($backup->status !== Backup::STATUS_SUCCESS) {
            $this->error('备份失败：' . $backup->error);
            return self::FAILURE;
        }
        $this->info(sprintf('备份完成：%s（%.1f MB，%.1f 秒）', BackupService::path($backup), $backup->size / 1048576, $backup->duration_ms / 1000));
        if ($backup->remote_status === 'uploaded') {
            $this->info('已上传到对象存储：' . $backup->remote_key);
        } elseif ($backup->remote_status === 'failed') {
            $this->warn((string) $backup->error);
        }
        return self::SUCCESS;
    }
}
