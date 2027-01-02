<?php

namespace Tests\Feature\Payment;

use App\Exceptions\ApiException;
use App\Http\Controllers\V1\Guest\PaymentController;
use App\Models\Order;
use App\Models\Plan;
use App\Models\TrafficPack;
use App\Models\TrafficResetLog;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\InviteRewardService;
use App\Services\OrderService;
use App\Services\TrafficPackService;
use App\Services\TrafficResetService;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 流量加油包：购买资格、付款到账、流量重置时按实际用量结算、续费和换套餐后保留。用量预估见 TrafficForecastTest。
 */
class TrafficPackTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1073741824;
    private Plan $plan;
    private Plan $bigPlan;
    private TrafficPack $pack;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        admin_setting([
            TrafficPackService::SETTING_ENABLE => 1,
            InviteRewardService::SETTING_TRIAL_PLAN_ID => 0,
            'change_order_event_id' => 0,
        ]);
        $this->plan = $this->makePlan('普通 100G', 100, 20);
        $this->bigPlan = $this->makePlan('普通 300G', 300, 50);
        $this->pack = TrafficPack::create(['name' => '标准包', 'traffic_gb' => 30, 'price' => 1188, 'plan_ids' => null, 'show' => true, 'sort' => 1]);
    }

    private function makePlan(string $name, int $gb, float $price): Plan
    {
        return Plan::create([
            'name' => $name, 'group_id' => 1, 'transfer_enable' => $gb, 'prices' => ['monthly' => $price],
            'show' => true, 'sell' => true, 'renew' => true, 'capacity_limit' => null, 'reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY,
        ]);
    }

    private function makeUser(float $usedGb, array $attrs = []): User
    {
        static $n = 0;
        $n++;
        return User::create($attrs + [
            'email' => "pack{$n}@example.com", 'password' => 'x', 'uuid' => "pack-uuid-{$n}", 'token' => "pack-token-{$n}",
            'plan_id' => $this->plan->id, 'group_id' => 1, 'transfer_enable' => 100 * self::GB,
            'u' => 0, 'd' => (int) ($usedGb * self::GB), 'expired_at' => time() + 20 * 86400, 'balance' => 0,
        ]);
    }

    private function buyAndPay(User $user): Order
    {
        $order = OrderService::createTrafficPackOrder($user, $this->pack->id);
        $this->assertTrue((new OrderService($order))->paid('cb-' . $order->trade_no));
        $user->refresh();
        return $order->refresh();
    }

    private function gb(User $user, string $field): float
    {
        return $user->refresh()->{$field} / self::GB;
    }

    private function assertBlocked(User $user, string $message): void
    {
        try {
            OrderService::createTrafficPackOrder($user, $this->pack->id);
            $this->fail('应当不能购买');
        } catch (ApiException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame(0, Order::where('user_id', $user->id)->count());
    }

    public function test_only_eligible_users_can_buy(): void
    {
        $this->assertBlocked($this->makeUser(100, ['expired_at' => time() - 10]), '没有有效套餐');
        // 随时能买，和已用多少无关
        $this->assertNull(TrafficPackService::blockReason($this->makeUser(0)));
        $this->assertNull(TrafficPackService::blockReason($this->makeUser(100)));

        admin_setting([InviteRewardService::SETTING_TRIAL_PLAN_ID => $this->plan->id]);
        $this->assertBlocked($this->makeUser(100), '体验套餐');
        admin_setting([InviteRewardService::SETTING_TRIAL_PLAN_ID => 0]);

        $this->pack->update(['plan_ids' => [$this->bigPlan->id]]);
        $this->assertBlocked($this->makeUser(100), '不适用');
        $this->pack->update(['plan_ids' => null, 'show' => false]);
        $this->assertBlocked($this->makeUser(100), '已下架');
        admin_setting([TrafficPackService::SETTING_ENABLE => 0]);
        $this->assertBlocked($this->makeUser(100), '暂未开放');
    }

    public function test_payment_adds_traffic_and_keeps_plan(): void
    {
        $user = $this->makeUser(100, ['speed_limit' => 7, 'device_limit' => 9]);
        $expired = $user->expired_at;
        $order = OrderService::createTrafficPackOrder($user, $this->pack->id);
        $this->assertSame([1188, Order::TYPE_TRAFFIC_PACK, 30], [$order->total_amount, $order->type, $order->pack_gb]);
        // 下单后改价、改流量不影响已下的单
        $this->pack->update(['traffic_gb' => 500, 'price' => 1]);

        $handle = new \ReflectionMethod(PaymentController::class, 'handle');
        $this->assertFalse($handle->invoke(new PaymentController(), $order->trade_no, 'gw-1', 100));
        $this->assertSame(100.0, $this->gb($user, 'transfer_enable'));
        $this->assertTrue($handle->invoke(new PaymentController(), $order->trade_no, 'gw-1', 1188));
        $this->assertTrue($handle->invoke(new PaymentController(), $order->trade_no, 'gw-1', 1188));

        $this->assertSame(130.0, $this->gb($user, 'transfer_enable'));
        $this->assertSame(30.0, $this->gb($user, 'pack_traffic'));
        $this->assertSame(100.0, $this->gb($user, 'd'));
        $this->assertSame([$this->plan->id, $expired, 7, 9], [$user->plan_id, $user->expired_at, $user->speed_limit, $user->device_limit]);
        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
    }

    public function test_balance_payment_and_cancel(): void
    {
        $user = $this->makeUser(100, ['balance' => 1000]);
        $order = OrderService::createTrafficPackOrder($user, $this->pack->id);
        $this->assertSame([188, 1000], [$order->total_amount, $order->balance_amount]);
        $this->assertTrue((new OrderService($order))->cancel());
        $this->assertSame(1000, $user->refresh()->balance);

        $user->update(['discount' => 10]);
        $this->assertSame(1070, OrderService::packPrice($user, $this->pack));
    }

    public function test_reset_consumes_plan_first_and_carries_the_rest(): void
    {
        $user = $this->makeUser(100);
        $this->buyAndPay($user);
        $user->update(['d' => 112 * self::GB]);
        $this->assertSame(18 * self::GB, TrafficPackService::remaining($user));

        $this->assertTrue(app(TrafficResetService::class)->performReset($user, TrafficResetLog::SOURCE_AUTO));
        $this->assertSame([118.0, 18.0, 0.0], [$this->gb($user, 'transfer_enable'), $this->gb($user, 'pack_traffic'), $this->gb($user, 'd')]);

        // 下个周期没用到加油包，原样保留
        $user->update(['d' => 60 * self::GB]);
        app(TrafficResetService::class)->performReset($user, TrafficResetLog::SOURCE_AUTO);
        $this->assertSame([118.0, 18.0], [$this->gb($user, 'transfer_enable'), $this->gb($user, 'pack_traffic')]);

        // 用超了就清零，套餐流量不受影响
        $user->update(['d' => 125 * self::GB]);
        app(TrafficResetService::class)->performReset($user, TrafficResetLog::SOURCE_AUTO);
        $this->assertSame([100.0, 0.0], [$this->gb($user, 'transfer_enable'), $this->gb($user, 'pack_traffic')]);
    }

    public function test_pack_survives_renewal_upgrade_and_repurchase(): void
    {
        $buy = function (User $user, Plan $plan) {
            $order = OrderService::createFromRequest($user->refresh(), $plan, 'monthly');
            $this->assertTrue((new OrderService($order))->paid('p-' . $order->trade_no));
            $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
        };

        $user = $this->makeUser(100);
        $this->buyAndPay($user);
        $user->update(['d' => 110 * self::GB]);
        $buy($user, $this->plan); // 续费不清已用流量
        $this->assertSame([130.0, 30.0, 110.0], [$this->gb($user, 'transfer_enable'), $this->gb($user, 'pack_traffic'), $this->gb($user, 'd')]);
        $this->assertSame(20 * self::GB, TrafficPackService::remaining($user));

        $buy($user, $this->bigPlan); // 升级
        $this->assertSame([330.0, 30.0], [$this->gb($user, 'transfer_enable'), $this->gb($user, 'pack_traffic')]);

        // 过期后重新买更大的套餐：先按旧套餐结算用掉的 10G，再换成新套餐流量
        $expired = $this->makeUser(100);
        $this->buyAndPay($expired);
        $expired->update(['d' => 110 * self::GB, 'expired_at' => time() - 86400]);
        $buy($expired, $this->bigPlan);
        $this->assertSame([320.0, 20.0, 0.0], [$this->gb($expired, 'transfer_enable'), $this->gb($expired, 'pack_traffic'), $this->gb($expired, 'd')]);

        // 礼品卡换套餐同样保留
        app(UserService::class)->assignPlan($expired->refresh(), $this->plan, 30);
        $this->assertSame(120.0, $this->gb($expired, 'transfer_enable'));
    }

    public function test_pack_order_is_not_a_plan_purchase(): void
    {
        $user = $this->makeUser(100);
        $this->buyAndPay($user);
        $service = app(AnalyticsService::class);
        $orders = Order::where('user_id', $user->id)->get()->all();
        $this->assertSame([], $service->coverage($orders));
        // 旧套餐折抵不把加油包的钱算进去
        $this->assertSame(0, OrderService::preview($user->refresh(), $this->bigPlan, 'monthly')['surplus_amount']);
    }

    public function test_user_and_admin_api(): void
    {
        $user = $this->makeUser(90);
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/user/traffic-pack/fetch')->assertOk()
            ->assertJsonPath('data.can_buy', true)->assertJsonPath('data.packs.0.price', 1188);
        $this->getJson('/api/v1/user/getSubscribe')->assertOk()->assertJsonPath('data.traffic_pack.can_buy', true)
            ->assertJsonPath('data.traffic_pack.enabled', true)
            ->assertJsonPath('data.traffic_forecast.level', 'unknown');
        $no = $this->postJson('/api/v1/user/traffic-pack/save', ['pack_id' => $this->pack->id])->assertOk()->json('data');
        $this->getJson('/api/v1/user/order/detail?trade_no=' . $no)->assertOk()
            ->assertJsonPath('data.period', 'traffic_pack')->assertJsonPath('data.pack_gb', 30);

        $admin = $this->makeUser(0, ['is_admin' => 1]);
        Sanctum::actingAs($admin);
        $base = '/api/v2/' . admin_setting('secure_path', hash('crc32b', config('app.key'))) . '/traffic-pack';
        $this->postJson("$base/save", ['name' => '小包', 'traffic_gb' => 10, 'price' => 488, 'plan_ids' => [$this->plan->id], 'show' => true])->assertOk();
        $this->postJson("$base/save", ['name' => '坏包', 'traffic_gb' => 0, 'price' => 0, 'plan_ids' => [], 'show' => true])->assertStatus(422);
        $this->postJson("$base/config/save", ['enable' => true])->assertOk()->assertJsonPath('data.enable', true);
        $this->getJson("$base/fetch")->assertOk()->assertJsonCount(2, 'data.packs')->assertJsonPath('data.settings.enable', true);
        $this->postJson("$base/drop", ['id' => $this->pack->id])->assertOk();
        $this->assertSame(1, TrafficPack::count());
    }
}
