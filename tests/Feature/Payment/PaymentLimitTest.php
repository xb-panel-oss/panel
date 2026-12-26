<?php

namespace Tests\Feature\Payment;

use App\Models\Payment;
use Tests\TestCase;

class PaymentLimitTest extends TestCase
{
    private function payment(array $config, $fixed = null, $percent = null): Payment
    {
        $p = new Payment();
        $p->config = $config;
        $p->handling_fee_fixed = $fixed;
        $p->handling_fee_percent = $percent;
        return $p;
    }

    public function test_alipay_limit_200(): void
    {
        $p = $this->payment(['max_amount_yuan' => 200]);
        $this->assertFalse($p->exceedsLimit(20000));
        $this->assertTrue($p->exceedsLimit(20001));
    }

    public function test_wechat_limit_500(): void
    {
        $p = $this->payment(['max_amount_yuan' => 500]);
        $this->assertFalse($p->exceedsLimit(50000));
        $this->assertTrue($p->exceedsLimit(50001));
    }

    public function test_no_limit_when_unset(): void
    {
        $this->assertFalse($this->payment([])->exceedsLimit(99999999));
        $this->assertNull($this->payment([])->maxAmountCents());
    }

    public function test_handling_fee_counts_toward_limit(): void
    {
        // ¥200 订单 + ¥0.10 手续费 = 实付 ¥200.10，超支付宝限额
        $p = $this->payment(['max_amount_yuan' => 200], 10);
        $this->assertTrue($p->exceedsLimit(20000));
        $this->assertFalse($p->exceedsLimit(19990));
    }
}
