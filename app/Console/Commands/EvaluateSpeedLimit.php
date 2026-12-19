<?php

namespace App\Console\Commands;

use App\Services\SpeedLimitService;
use Illuminate\Console\Command;

class EvaluateSpeedLimit extends Command
{
    protected $signature = 'speed-limit:evaluate';

    protected $description = '限速规则：结束到期的限速，按规则开始或结束自动降速';

    public function handle(SpeedLimitService $service): int
    {
        $r = $service->evaluate();
        if ($r['started'] || $r['ended']) {
            $this->info("新增限速 {$r['started']} 条，结束 {$r['ended']} 条");
        }
        return self::SUCCESS;
    }
}
