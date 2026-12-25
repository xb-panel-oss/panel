<?php

namespace App\Console\Commands;

use App\Models\AdminAuditLog;
use App\Models\LoginLog;
use App\Models\SubscribeLog;
use App\Models\NodeConnectionLog;
use App\Services\ShareGuardService;
use App\Services\SubscribeLogService;
use App\Services\NodeConnectionLogService;
use App\Models\CityGuardEvent;
use App\Models\ShareEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\StatServer;
use App\Models\StatUser;
use App\Models\StatUserServer;
use App\Services\OnlineUserService;
use Illuminate\Console\Command;

class ResetLog extends Command
{
    protected $builder;
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reset:log {--batch=5000 : 每批删除的行数}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空日志';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $batch = max(100, (int) $this->option('batch'));
        $statBefore = strtotime('-2 month', time());

        $deleted = [
            'v2_stat_user' => $this->deleteInBatches(StatUser::where('record_at', '<', $statBefore), $batch),
            'v2_stat_user_server' => $this->deleteInBatches(StatUserServer::where('record_at', '<', time() - OnlineUserService::KEEP_DAYS * 86400), $batch),
            'v2_stat_server' => $this->deleteInBatches(StatServer::where('record_at', '<', $statBefore), $batch),
            'admin_audit_log' => $this->deleteInBatches(AdminAuditLog::where('created_at', '<', strtotime('-3 month', time())), $batch),
            'v2_subscribe_log' => $this->deleteInBatches(SubscribeLog::where('created_at', '<', time() - SubscribeLogService::KEEP_DAYS * 86400), $batch),
            'v2_share_event' => $this->deleteInBatches(ShareEvent::where('created_at', '<', time() - ShareGuardService::KEEP_DAYS * 86400), $batch),
            'v2_node_connection_log' => $this->deleteInBatches(NodeConnectionLog::where('last_seen_at', '<', time() - NodeConnectionLogService::KEEP_DAYS * 86400), $batch),
            'v2_city_guard_event' => Schema::hasTable('v2_city_guard_event')
                ? $this->deleteInBatches(CityGuardEvent::where('created_at', '<', time() - 180 * 86400), $batch) : 0,
            'v2_ip_city_cache' => Schema::hasTable('v2_ip_city_cache')
                ? $this->deleteInBatches(DB::table('v2_ip_city_cache')->where('checked_at', '<', time() - 90 * 86400), $batch) : 0,
            'v2_login_log' => $this->deleteInBatches(LoginLog::where('created_at', '<', strtotime('-6 month', time())), $batch),
        ];

        foreach ($deleted as $table => $count) {
            $this->info("{$table}: 删除 {$count} 行");
        }
    }

    /**
     * 分批删除，避免一条 DELETE 删除大量行时长时间锁表、撑大 undo 日志。
     * 每批之间稍作停顿，让在线的流量上报写入有机会执行。
     */
    private function deleteInBatches($query, int $batch): int
    {
        $total = 0;
        do {
            $affected = (clone $query)->limit($batch)->delete();
            $total += $affected;
            if ($affected === $batch) {
                usleep(100000);
            }
        } while ($affected === $batch);

        return $total;
    }
}
