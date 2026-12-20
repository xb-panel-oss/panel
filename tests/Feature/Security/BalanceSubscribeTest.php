<?php

namespace Tests\Feature\Security;

use App\Models\BalanceLog;
use App\Models\Order;
use App\Models\Plan;
use App\Models\SubscribeLog;
use App\Models\User;
use App\Services\BalanceLogService;
use App\Services\OrderService;
use App\Services\SubscribeLogService;
use App\Services\UserService;
use App\Support\BalanceLogContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 余额流水、订阅拉取记录。
 */
class BalanceSubscribeTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_balance_changes_are_logged_with_context(): void
    {
        $user = $this->user(['balance' => 1000]);

        BalanceLogService::with(['type' => BalanceLog::TYPE_GIFT_CARD, 'remark' => '兑换礼品卡 X'], fn () => (new UserService())->addBalance($user->id, 500));
        $log = BalanceLog::where('user_id', $user->id)->latest('id')->first();
        $this->assertSame('gift_card', $log->type);
        $this->assertSame(500, $log->amount);
        $this->assertSame(1000, $log->balance_before);
        $this->assertSame(1500, $log->balance_after);

        // 没有上下文 → 其他；后台请求默认上下文 → 后台调整 + 操作人
        $user->refresh()->update(['balance' => 1400]);
        $this->assertSame('other', BalanceLog::latest('id')->first()->type);
        app(BalanceLogContext::class)->setDefault(['type' => BalanceLog::TYPE_ADMIN, 'operator_id' => 99]);
        $user->refresh()->update(['balance' => 1300]);
        $last = BalanceLog::latest('id')->first();
        $this->assertSame('admin', $last->type);
        $this->assertSame(99, (int) $last->operator_id);
        $this->assertSame(-100, $last->amount);

        // 不改余额不记账；事务回滚时流水一起回滚
        $count = BalanceLog::count();
        $user->refresh()->update(['remarks' => 'x']);
        try {
            DB::transaction(function () use ($user) {
                $user->refresh()->update(['balance' => 1]);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($count, BalanceLog::count());

        // model increment 也会记账（佣金直接入余额走这条路）
        BalanceLogService::with(['type' => BalanceLog::TYPE_COMMISSION], fn () => $user->refresh()->increment('balance', 250));
        $this->assertSame('commission', BalanceLog::latest('id')->first()->type);
        $this->assertSame(250, BalanceLog::latest('id')->first()->amount);
    }

    public function test_order_balance_deduction_and_cancel_are_logged(): void
    {
        $plan = $this->plan([Plan::PERIOD_MONTHLY => 20]);
        $user = $this->user(['balance' => 800]);
        $order = OrderService::createFromRequest($user, $plan, Plan::PERIOD_MONTHLY);
        $deduct = BalanceLog::where('user_id', $user->id)->where('type', 'order_deduct')->first();
        $this->assertNotNull($deduct);
        $this->assertSame(-800, $deduct->amount);
        $this->assertSame($order->trade_no, $deduct->trade_no);

        (new OrderService($order))->cancel();
        $back = BalanceLog::where('user_id', $user->id)->where('type', 'order_cancel')->first();
        $this->assertSame(800, $back->amount);
        $this->assertSame(800, (int) $user->fresh()->balance);
    }

    public function test_subscribe_pulls_are_deduped_and_flag_leaks(): void
    {
        $user = $this->user();
        $req = fn (string $ip, string $ua = 'clash-verge/v2.0.3') => Request::create('/s/x', 'GET', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua]);

        SubscribeLogService::record($user, $req('203.0.113.1'));
        SubscribeLogService::record($user, $req('203.0.113.1')); // 10 分钟内重复不记
        SubscribeLogService::record($user, $req('203.0.113.1', 'Shadowrocket/2070'));
        $this->assertSame(2, SubscribeLog::where('user_id', $user->id)->count());
        $this->assertSame('Clash Verge', SubscribeLog::orderBy('id')->first()->client);
        $this->assertSame('Shadowrocket', SubscribeLog::orderByDesc('id')->first()->client);

        for ($i = 2; $i <= 6; $i++) {
            SubscribeLogService::record($user, $req("198.51.100.{$i}"));
        }
        $data = SubscribeLogService::forUser($user->id);
        $this->assertSame(6, $data['ips_24h']);
        $sus = SubscribeLogService::suspicious(24, 5);
        $this->assertCount(1, $sus);
        $this->assertSame($user->id, $sus[0]['user_id']);
        $this->assertSame(6, $sus[0]['ip_count']);
        $this->assertSame([], SubscribeLogService::suspicious(24, 7));
    }

    public function test_subscribe_devices_are_counted_by_client_ignoring_version(): void
    {
        $user = $this->user();
        $other = $this->user();
        $req = fn (string $ip, string $ua) => Request::create('/s/x', 'GET', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua]);

        SubscribeLogService::record($user, $req('203.0.113.1', 'clash-verge/v2.0.3'));
        SubscribeLogService::record($user, $req('198.51.100.9', 'clash-verge/v2.1.0')); // 升级 + 换 IP，仍是同一台
        SubscribeLogService::record($user, $req('203.0.113.1', 'Shadowrocket/2070 CFNetwork/1498.700.2 Darwin/23.6.0'));
        SubscribeLogService::record($other, $req('203.0.113.5', 'ClashMetaForAndroid/2.11.5.Meta'));
        // 8 天前的记录不算
        SubscribeLog::create(['user_id' => $user->id, 'ip' => '192.0.2.1', 'ua' => 'Hiddify/1.0', 'client' => 'Hiddify', 'created_at' => time() - 8 * 86400]);

        $counts = SubscribeLogService::deviceCounts([$user->id, $other->id, 999999]);
        $this->assertSame([$user->id => 2, $other->id => 1], $counts);

        $devices = SubscribeLogService::forUser($user->id)['devices'];
        $this->assertCount(2, $devices);
        $clash = collect($devices)->firstWhere('client', 'Clash Verge');
        $this->assertSame('198.51.100.9', $clash['last_ip']);
        $this->assertSame(2, $clash['pulls']);
        $this->assertSame(2, $clash['ips']);
    }

    private function plan(array $prices): Plan
    {
        return Plan::create([
            'group_id' => null, 'transfer_enable' => 10, 'name' => 'P' . (++$this->seq), 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => $prices, 'sell' => 1, 'capacity_limit' => null, 'reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY,
            'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function order(User $user, Plan $plan, string $period, array $overrides = []): Order
    {
        $n = ++$this->seq;
        return Order::create(array_merge([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'type' => Order::TYPE_NEW_PURCHASE,
            'period' => $period, 'trade_no' => sprintf('2026121600%05d', $n),
            'total_amount' => 100, 'status' => Order::STATUS_COMPLETED, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "bal-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0004-%012d', $n), 'token' => md5('bal-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
