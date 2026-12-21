<?php

namespace App\Jobs;

use App\Services\OnlineUserService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 记录用户在这个节点上每小时的流量，供后台「在线用户」用。
 * 整包一条 INSERT ... ON CONFLICT 累加，失败不会部分写入。统计失败不影响扣流量（扣流量在 TrafficFetchJob）。
 */
class StatUserServerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 30;

    /**
     * @param array<string, mixed> $server
     * @param array<int|string, mixed> $data
     */
    public function __construct(protected array $server, protected array $data, protected int $reportedAt)
    {
        $this->onQueue('stat');
    }

    public function backoff(): array
    {
        return [1, 5, 10];
    }

    public function handle(OnlineUserService $service): void
    {
        $service->record((int) $this->server['id'], (float) $this->server['rate'], $this->data, $this->reportedAt);
    }
}
