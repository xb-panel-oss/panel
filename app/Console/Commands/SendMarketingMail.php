<?php

namespace App\Console\Commands;

use App\Services\MarketingMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SendMarketingMail extends Command
{
    protected $signature = 'marketing:send
                            {--dry-run : 只统计会发给多少人，不发送}
                            {--only= : 只跑一项：upgrade（用量升级推荐）或 winback（流失召回）}';

    protected $description = '自动营销邮件：流量用到阈值推荐补差价升级、到期 N 天未续费发回归优惠码（后台「自动营销」开启后才发）';

    public function handle(MarketingMailService $service): int
    {
        $only = $this->option('only');
        if ($only !== null && !in_array($only, [MarketingMailService::KIND_UPGRADE, MarketingMailService::KIND_WINBACK], true)) {
            $this->error('--only 只能是 upgrade 或 winback');
            return 1;
        }
        $dry = (bool) $this->option('dry-run');
        $result = $service->run($dry, false, $only ? [$only] : null);
        $labels = [MarketingMailService::KIND_UPGRADE => '用量升级推荐', MarketingMailService::KIND_WINBACK => '流失召回'];
        foreach ($result as $kind => $r) {
            $line = $labels[$kind] . '：';
            if (!$r['enabled']) {
                $line .= '未开启';
            } elseif ($r['blocked']) {
                $line .= '已暂停（' . $r['blocked'] . '）';
            } else {
                $line .= ($dry ? '[试运行] 将发送 ' : '已发送 ') . $r['sent'] . ' 封';
            }
            $this->info($line);
        }
        if (!$dry && array_sum(array_column($result, 'sent')) > 0) {
            Log::info('marketing:send 完成', array_map(fn ($r) => $r['sent'], $result));
        }
        return 0;
    }
}
