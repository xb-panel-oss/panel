<?php

namespace Tests\Feature\Payment;

use App\Http\Controllers\V1\User\OrderController;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** 收银台下单前按套餐列支付方式 */
class PaymentMethodForPlanTest extends TestCase
{
    use RefreshDatabase;

    private function method(string $name, array $config, int $sort, bool $enable = true): void
    {
        Payment::create([
            'uuid' => Str::random(8), 'payment' => 'EPay', 'name' => $name,
            'config' => $config, 'enable' => $enable, 'sort' => $sort,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function fetch(array $query): array
    {
        return app(OrderController::class)->getPaymentMethod(new Request($query))->getData(true)['data'];
    }

    public function test_plan_id_drops_methods_excluded_for_that_plan(): void
    {
        $this->method('支付宝', ['max_amount_yuan' => 200], 1);
        $this->method('易彩', ['excluded_plan_ids' => '1, 5'], 2);
        $this->method('停用', [], 3, false);

        $this->assertSame(['支付宝'], array_column($this->fetch(['plan_id' => 5]), 'name'));
        $this->assertSame(['支付宝', '易彩'], array_column($this->fetch(['plan_id' => 2]), 'name'));
        $this->assertSame(['支付宝', '易彩'], array_column($this->fetch([]), 'name'));
    }

    public function test_limit_is_returned_so_the_checkout_can_check_it(): void
    {
        $this->method('支付宝', ['max_amount_yuan' => 200], 1);
        $this->method('微信', [], 2);

        $this->assertSame([20000, null], array_column($this->fetch(['plan_id' => 1]), 'max_amount'));
    }
}
