<?php

namespace Tests\Feature\Console;

use App\Jobs\OrderHandleJob;
use App\Models\Order;
use App\Models\StatUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CheckOrderAndResetLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_order_only_dispatches_timed_out_pending_and_processing_orders(): void
    {
        Queue::fake();
        $fresh = $this->makeOrder(Order::STATUS_PENDING, time() - 60);
        $stale = $this->makeOrder(Order::STATUS_PENDING, time() - OrderHandleJob::PENDING_TIMEOUT - 60);
        $processing = $this->makeOrder(Order::STATUS_PROCESSING, time() - 60);
        $this->makeOrder(Order::STATUS_COMPLETED, time() - 99999);

        $this->artisan('check:order')->assertSuccessful();

        $dispatched = [];
        Queue::assertPushed(OrderHandleJob::class, function (OrderHandleJob $job) use (&$dispatched) {
            $dispatched[] = (fn () => $this->tradeNo)->call($job);
            return true;
        });
        sort($dispatched);
        $expected = [$stale->trade_no, $processing->trade_no];
        sort($expected);
        $this->assertSame($expected, $dispatched);
        $this->assertNotContains($fresh->trade_no, $dispatched);
    }

    public function test_reset_log_deletes_old_stats_in_batches(): void
    {
        $old = strtotime('-3 month');
        $rows = [];
        for ($i = 1; $i <= 250; $i++) {
            $rows[] = ['user_id' => $i, 'server_rate' => 1, 'u' => 1, 'd' => 1, 'record_type' => 'd', 'record_at' => $old, 'created_at' => $old, 'updated_at' => $old];
        }
        for ($i = 1; $i <= 5; $i++) {
            $rows[] = ['user_id' => $i, 'server_rate' => 1, 'u' => 1, 'd' => 1, 'record_type' => 'd', 'record_at' => time(), 'created_at' => time(), 'updated_at' => time()];
        }
        StatUser::insert($rows);

        $this->artisan('reset:log', ['--batch' => 100])->assertSuccessful();

        $this->assertSame(5, StatUser::count());
    }

    private function makeOrder(int $status, int $createdAt): Order
    {
        static $n = 0;
        $n++;
        $order = new Order();
        $order->forceFill([
            'user_id' => $n,
            'plan_id' => 1,
            'type' => Order::TYPE_NEW_PURCHASE,
            'period' => 'month_price',
            'trade_no' => 'check-order-' . $n,
            'total_amount' => 1000,
            'status' => $status,
            'commission_status' => 0,
            'commission_balance' => 0,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        $order->timestamps = false;
        $order->save();
        return $order;
    }
}
