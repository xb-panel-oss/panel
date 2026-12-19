<?php

namespace Tests\Feature\Payment;

use App\Exceptions\ApiException;
use App\Http\Controllers\V1\Guest\PaymentController;
use App\Models\BalanceLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\InviteRewardService;
use App\Services\OrderService;
use App\Services\RechargeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 余额充值：建单规则、回调到账（金额核对、流水号防重放、幂等）、
 * 充值余额买套餐时按实付算返佣，取消订单退回充值额度。
 */
class RechargeTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;
    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->payment = Payment::create([
            'uuid' => 'rc-test-uuid', 'payment' => 'EPay', 'name' => '测试通道', 'config' => [],
            'enable' => 1, 'sort' => 1, 'handling_fee_fixed' => null, 'handling_fee_percent' => null,
        ]);
        admin_setting([
            RechargeService::SETTING_ENABLE => 1,
            RechargeService::SETTING_MIN => 1000,
            RechargeService::SETTING_MAX => 100000,
            RechargeService::SETTING_PRESETS => '1000,5000,10000',
            RechargeService::SETTING_BONUS => '10000:500,20000:1500',
            RechargeService::SETTING_PAYMENT_IDS => '',
            'invite_commission' => 10,
            'commission_first_time_enable' => 0,
        ]);
    }

    public function test_settings_and_bonus_tiers(): void
    {
        $s = RechargeService::settings();
        $this->assertTrue($s['enable']);
        $this->assertSame([1000, 5000, 10000], $s['presets']);
        $this->assertSame(0, RechargeService::bonusFor(9999));
        $this->assertSame(500, RechargeService::bonusFor(10000));
        $this->assertSame(500, RechargeService::bonusFor(19999));
        $this->assertSame(1500, RechargeService::bonusFor(50000));
        // 写坏的档位被忽略
        $this->assertSame([['amount' => 100, 'bonus' => 5]], RechargeService::parseBonus('abc, 100:5, 0:3, 7:-1'));
    }

    public function test_create_validates_enable_and_range(): void
    {
        $user = $this->user();
        $order = app(RechargeService::class)->create($user, 10000);
        $this->assertSame(RechargeOrder::STATUS_PENDING, $order->status);
        $this->assertSame(500, $order->bonus_amount);
        $this->assertMatchesRegularExpression('/^\d+$/', $order->trade_no);

        foreach ([999, 100001] as $bad) {
            try {
                app(RechargeService::class)->create($user, $bad);
                $this->fail('超出范围的金额应被拒绝');
            } catch (ApiException $e) {
                $this->assertStringContainsString('充值金额', $e->getMessage());
            }
        }

        admin_setting([RechargeService::SETTING_ENABLE => 0]);
        $this->expectException(ApiException::class);
        app(RechargeService::class)->create($user, 10000);
    }

    public function test_only_selected_payments_can_be_used(): void
    {
        $other = Payment::create([
            'uuid' => 'rc-test-uuid-2', 'payment' => 'EPay', 'name' => '另一个通道', 'config' => [],
            'enable' => 1, 'sort' => 2,
        ]);
        admin_setting([RechargeService::SETTING_PAYMENT_IDS => (string) $other->id]);
        $this->assertSame([$other->id], RechargeService::paymentMethods()->pluck('id')->all());

        $order = app(RechargeService::class)->create($this->user(), 5000);
        $this->expectException(ApiException::class);
        app(RechargeService::class)->checkout($order, $this->payment->id);
    }

    public function test_callback_credits_balance_with_bonus_once(): void
    {
        $user = $this->user(['balance' => 300]);
        $order = app(RechargeService::class)->create($user, 10000);

        $this->assertTrue($this->handle($order->trade_no, 'GW-1', 10000));
        $user->refresh();
        $this->assertSame(300 + 10000 + 500, (int) $user->balance);
        $this->assertSame(10000, (int) $user->recharge_balance);
        $this->assertSame(RechargeOrder::STATUS_PAID, $order->fresh()->status);
        $this->assertSame('GW-1', $order->fresh()->callback_no);

        $log = BalanceLog::where('user_id', $user->id)->where('type', BalanceLog::TYPE_RECHARGE)->first();
        $this->assertNotNull($log);
        $this->assertSame(10500, (int) $log->amount);
        $this->assertSame($order->trade_no, $log->trade_no);

        // 网关重复推送：幂等，不重复加钱
        $this->assertTrue($this->handle($order->trade_no, 'GW-1', 10000));
        $this->assertSame(10800, (int) $user->fresh()->balance);
    }

    public function test_underpaid_callback_is_rejected(): void
    {
        $user = $this->user();
        $order = app(RechargeService::class)->create($user, 5000);
        $this->assertFalse($this->handle($order->trade_no, 'GW-2', 4989));
        $this->assertSame(0, (int) $user->fresh()->balance);
        $this->assertSame(RechargeOrder::STATUS_PENDING, $order->fresh()->status);
        // 随机立减 10 分以内放行
        $this->assertTrue($this->handle($order->trade_no, 'GW-2', 4990));
        $this->assertSame(5000, (int) $user->fresh()->balance);
    }

    public function test_callback_no_cannot_be_replayed_across_orders_and_recharges(): void
    {
        $user = $this->user();
        $now = time();
        Order::forceCreate([
            'user_id' => $user->id, 'plan_id' => 1, 'type' => 1, 'period' => 'month_price', 'trade_no' => '2026121800000001',
            'callback_no' => 'GW-USED', 'total_amount' => 5000, 'status' => Order::STATUS_COMPLETED, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $a = app(RechargeService::class)->create($user, 5000);
        $this->assertFalse($this->handle($a->trade_no, 'GW-USED', 5000));

        $this->assertTrue($this->handle($a->trade_no, 'GW-R1', 5000));
        $b = app(RechargeService::class)->create($user, 5000);
        $this->assertFalse($this->handle($b->trade_no, 'GW-R1', 5000));
        $this->assertSame(5000, (int) $user->fresh()->balance);

        // 反过来：充值单用过的流水号也不能开通套餐订单
        $pending = Order::forceCreate([
            'user_id' => $user->id, 'plan_id' => 1, 'type' => 1, 'period' => 'month_price', 'trade_no' => '2026121800000002',
            'total_amount' => 5000, 'status' => Order::STATUS_PENDING, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->assertFalse($this->handle($pending->trade_no, 'GW-R1', 5000));
        $this->assertSame(Order::STATUS_PENDING, (int) $pending->fresh()->status);
    }

    public function test_buying_with_recharged_balance_counts_for_commission(): void
    {
        $inviter = $this->user();
        $user = $this->user(['invite_user_id' => $inviter->id]);
        $plan = $this->plan(30);

        // 充 ¥100 送 ¥5：余额 ¥105，其中 ¥100 来自充值
        $recharge = app(RechargeService::class)->create($user, 10000);
        $this->assertTrue($this->handle($recharge->trade_no, 'GW-C1', 10000));

        $order = OrderService::createFromRequest($user->fresh(), $plan, Plan::PERIOD_MONTHLY);
        $this->assertSame(0, (int) $order->total_amount);
        $this->assertSame(3000, (int) $order->balance_amount);
        $this->assertSame(3000, (int) $order->recharge_amount);
        $this->assertSame(3000, OrderService::commissionBase($order));
        $this->assertSame($inviter->id, (int) $order->invite_user_id);
        $this->assertEquals(300, $order->commission_balance);

        $user->refresh();
        $this->assertSame(7500, (int) $user->balance);
        $this->assertSame(7000, (int) $user->recharge_balance);

        // 取消订单：余额和充值额度一起退回
        $this->assertTrue((new OrderService($order))->cancel());
        $user->refresh();
        $this->assertSame(10500, (int) $user->balance);
        $this->assertSame(10000, (int) $user->recharge_balance);
    }

    public function test_bonus_and_other_balance_do_not_count_for_commission(): void
    {
        $inviter = $this->user();
        // 余额 ¥50 全是佣金转入等非充值来源
        $user = $this->user(['invite_user_id' => $inviter->id, 'balance' => 5000, 'recharge_balance' => 0]);
        $order = OrderService::createFromRequest($user, $this->plan(30), Plan::PERIOD_MONTHLY);
        $this->assertSame(0, (int) $order->total_amount);
        $this->assertNull($order->recharge_amount);
        $this->assertSame(0, OrderService::commissionBase($order));
        $this->assertNull($order->invite_user_id);

        // 管理员扣过余额后，充值额度不超过余额本身
        $u2 = $this->user(['balance' => 2000, 'recharge_balance' => 9000]);
        $this->assertSame(2000, RechargeService::rechargeBalanceOf($u2));
    }

    public function test_invite_reward_threshold_uses_recharge_amount(): void
    {
        $order = new Order(['total_amount' => 0, 'recharge_amount' => 1500]);
        $this->assertSame(1500, OrderService::commissionBase($order));
        $this->assertGreaterThanOrEqual(InviteRewardService::minPaidAmount(), OrderService::commissionBase($order));
    }

    public function test_admin_stats(): void
    {
        $user = $this->user();
        $order = app(RechargeService::class)->create($user, 20000);
        $this->assertTrue($this->handle($order->trade_no, 'GW-S1', 20000));
        app(RechargeService::class)->create($user, 5000);

        $s = app(RechargeService::class)->stats();
        $this->assertSame(20000, $s['today_amount']);
        $this->assertSame(1, $s['month_count']);
        $this->assertSame(1500, $s['month_bonus']);
        $this->assertSame(1, $s['pending_count']);
        $this->assertCount(30, $s['series']);
        $this->assertSame(20000, $s['series'][29]['amount']);
    }

    public function test_recharge_counts_as_income_without_double_counting(): void
    {
        $user = $this->user();
        $recharge = app(RechargeService::class)->create($user, 10000);
        $this->assertTrue($this->handle($recharge->trade_no, 'GW-I1', 10000));
        // 用充值余额全额买套餐：订单实付 0，不再计入收入
        $order = OrderService::createFromRequest($user->fresh(), $this->plan(30), Plan::PERIOD_MONTHLY);
        (new OrderService($order))->paid('balance');

        $today = strtotime('today');
        $this->assertSame(10000, RechargeService::paidSum($today, $today + 86400));
        $summary = app(\App\Services\AnalyticsService::class)->summary($today, $today + 86400);
        $this->assertSame(10000, $summary['income']);
        $this->assertSame(10000, $summary['recharge']);

        $overview = app(\App\Services\AnalyticsService::class)->overview($today, $today + 86400);
        $this->assertSame(10000, $overview['daily'][0]['recharge']);

        $report = \App\Services\DailyReportService::collect(date('Y-m-d'));
        $this->assertSame(10000, $report['income']);
        $this->assertSame(['count' => 1, 'amount' => 10000], $report['recharge']);
    }

    private function handle(string $tradeNo, string $callbackNo, ?int $amount = null): bool
    {
        $method = new \ReflectionMethod(PaymentController::class, 'handle');
        $method->setAccessible(true);
        return (bool) $method->invoke(new PaymentController(), $tradeNo, $callbackNo, $amount);
    }

    private function plan(int $monthly): Plan
    {
        return Plan::create([
            'group_id' => null, 'transfer_enable' => 10, 'name' => '充值测试套餐', 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => $monthly], 'sell' => 1, 'capacity_limit' => null,
            'reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY, 'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "rc-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0021-%012d', $n), 'token' => md5('rc-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
