<?php

namespace App\Console\Commands;

use App\Models\AdminAuditLog;
use App\Support\AuditLogRedactor;
use Illuminate\Console\Command;

/**
 * 清理历史操作日志里的明文密钥：按 AuditLogRedactor 的规则重新脱敏已入库的
 * request_data。只改需要改的行，可重复执行；--dry-run 只统计不写库。
 */
class RedactAuditLog extends Command
{
    protected $signature = 'audit-log:redact
        {--dry-run : 只统计会被脱敏的行数，不修改数据}
        {--batch=1000 : 每批读取的行数}';

    protected $description = '对后台操作日志中已记录的密码、令牌、支付密钥等明文做脱敏';

    public function handle(): int
    {
        $batch = max(100, (int) $this->option('batch'));
        $dryRun = (bool) $this->option('dry-run');
        $scanned = 0;
        $changed = 0;

        AdminAuditLog::query()
            ->select(['id', 'request_data'])
            ->whereNotNull('request_data')
            ->chunkById($batch, function ($rows) use ($dryRun, &$scanned, &$changed) {
                foreach ($rows as $row) {
                    $scanned++;
                    $redacted = AuditLogRedactor::redactJson($row->request_data);
                    if ($redacted === null) {
                        continue;
                    }
                    $changed++;
                    if (!$dryRun) {
                        // 不动 updated_at：保留日志原始时间
                        AdminAuditLog::whereKey($row->id)->toBase()->update(['request_data' => $redacted]);
                    }
                }
            });

        $this->info(($dryRun ? '[dry-run] ' : '') . "扫描 {$scanned} 行，" . ($dryRun ? '需要' : '已') . "脱敏 {$changed} 行");

        return self::SUCCESS;
    }
}
