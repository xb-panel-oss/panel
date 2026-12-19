<?php

namespace Tests\Feature\Payment;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * zhiyishou:poll 命令：查到支付宝已付且金额足额才开通，少付不开通。
 */
class ZhiyishouPollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
    }

    public function test_opens_order_when_alipay_reports_full_payment(): void
    {
        $order = $this->prepare('10.00');

        $this->artisan('zhiyishou:poll')->assertSuccessful();

        $this->assertSame(Order::STATUS_PROCESSING, (int) $order->fresh()->status);
        $this->assertSame('2026120422001400000000000001', $order->fresh()->callback_no);
    }

    public function test_keeps_order_pending_when_alipay_reports_underpayment(): void
    {
        $order = $this->prepare('0.01');

        $this->artisan('zhiyishou:poll')->assertSuccessful();

        $this->assertSame(Order::STATUS_PENDING, (int) $order->fresh()->status);
    }

    public function test_succeeds_without_zhiyishou_payment(): void
    {
        Http::fake();

        $this->artisan('zhiyishou:poll')->assertSuccessful();

        Http::assertNothingSent();
    }

    private function prepare(string $alipayAmount): Order
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $privateBody = preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);

        $now = time();
        $payment = Payment::forceCreate([
            'uuid' => str_repeat('a', 32),
            'payment' => 'Zhiyishou',
            'name' => '支付宝智易收',
            'config' => [
                'app_id' => '2021000000000000',
                'private_key' => $privateBody,
                'public_key' => 'unused-in-query',
            ],
            'enable' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Http::fake([
            'openapi.alipay.com/*' => Http::response([
                'alipay_trade_query_response' => [
                    'code' => '10000',
                    'msg' => 'Success',
                    'trade_status' => 'TRADE_SUCCESS',
                    'trade_no' => '2026120422001400000000000001',
                    'out_trade_no' => '2026120412345678',
                    'total_amount' => $alipayAmount,
                ],
            ]),
        ]);

        return Order::forceCreate([
            'user_id' => 1,
            'plan_id' => 2,
            'payment_id' => $payment->id,
            'type' => 1,
            'period' => 'month_price',
            'trade_no' => '2026120412345678',
            'total_amount' => 1000,
            'status' => Order::STATUS_PENDING,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
