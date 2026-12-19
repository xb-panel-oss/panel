<?php

namespace App\Console\Commands;

use App\Jobs\OrderHandleJob;
use App\Services\OrderService;
use Illuminate\Console\Command;
use App\Models\Order;
use App\Models\User;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

class CheckOrder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'check:order';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '订单检查任务';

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
        // 待支付订单只有超过 2 小时才需要处理（取消），未超时的不必每分钟都丢进队列；
        // 开通中的订单每次都派发。超时阈值与 OrderHandleJob 保持一致。
        Order::where(function ($query) {
            $query->where('status', Order::STATUS_PROCESSING)
                ->orWhere(function ($query) {
                    $query->where('status', Order::STATUS_PENDING)
                        ->where('created_at', '<=', time() - OrderHandleJob::PENDING_TIMEOUT);
                });
        })
            ->orderBy('created_at', 'ASC')
            ->lazyById(200)
            ->each(function ($order) {
                OrderHandleJob::dispatch($order->trade_no);
            });
    }
}
