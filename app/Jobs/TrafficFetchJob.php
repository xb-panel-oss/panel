<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class TrafficFetchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    protected $data;
    protected $server;
    protected $protocol;
    protected $timestamp;
    // 整批流量用一条 UPDATE 原子写入，失败不会部分生效，可以安全重试，避免流量丢失（少扣用户流量）。
    public $tries = 3;
    public $timeout = 20;

    public function backoff(): array
    {
        return [1, 5];
    }

    public function __construct(array $server, array $data, $protocol, int $timestamp)
    {
        $this->onQueue('traffic_fetch');
        $this->server = $server;
        $this->data = $data;
        $this->protocol = $protocol;
        $this->timestamp = $timestamp;
    }

    public function handle(): void
    {
        $rate = (float) $this->server['rate'];
        $increments = [];
        foreach ($this->data as $uid => $v) {
            $increments[(int) $uid] = [(int) round($v[0] * $rate), (int) round($v[1] * $rate)];
        }

        if (empty($increments)) {
            return;
        }

        ksort($increments);

        // 先登记待检查用户再写流量：写库失败重试时只会多检查一次，不会漏检超额用户。
        Redis::sadd('traffic:pending_check', ...array_keys($increments));
        self::applyIncrements($increments, time());
    }

    /**
     * 用一条 UPDATE ... CASE 批量累加用户流量。
     * 原来每个用户一条 UPDATE，1000 人一包就是 1000 次往返。
     * 所有值都已转为整数，直接拼入 SQL，兼容 MySQL / PostgreSQL / SQLite。
     *
     * @param array<int, array{0:int,1:int}> $increments user_id => [上行, 下行]
     */
    public static function applyIncrements(array $increments, int $now): void
    {
        $uCase = '';
        $dCase = '';
        foreach ($increments as $uid => [$u, $d]) {
            $uid = (int) $uid;
            $uCase .= ' WHEN ' . $uid . ' THEN ' . (int) $u;
            $dCase .= ' WHEN ' . $uid . ' THEN ' . (int) $d;
        }
        $ids = implode(',', array_map('intval', array_keys($increments)));
        $table = (new User())->getTable();

        DB::update(
            "UPDATE {$table} SET u = u + (CASE id{$uCase} ELSE 0 END), d = d + (CASE id{$dCase} ELSE 0 END), t = ? WHERE id IN ({$ids})",
            [$now]
        );
    }
}
