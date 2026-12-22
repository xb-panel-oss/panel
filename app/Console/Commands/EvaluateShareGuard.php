<?php

namespace App\Console\Commands;

use App\Services\ShareGuardService;
use Illuminate\Console\Command;

class EvaluateShareGuard extends Command
{
    protected $signature = 'share-guard:evaluate';

    protected $description = '防共享：检查多个网络持续同时使用同一订阅的用户，并按设置处理';

    public function handle(ShareGuardService $service): int
    {
        $r = $service->evaluate();
        if ($r['over']) {
            $this->info("正在超限 {$r['over']} 人，本次处理 {$r['triggered']} 人");
        }
        return self::SUCCESS;
    }
}
