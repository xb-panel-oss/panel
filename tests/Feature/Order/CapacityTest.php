<?php

namespace Tests\Feature\Order;

use App\Exceptions\ApiException;
use App\Http\Controllers\V2\Admin\CapacityController as AdminCapacityController;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserTag;
use App\Services\Auth\RegisterService;
use App\Services\CapacityService;
use App\Services\DailyReportService;
use App\Services\InviteRewardService;
use App\Services\OrderService;
use App\Services\PlanService;
use App\Services\SpeedtestAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 用户规模：付费用户计数口径、满员自动关注册（带回差）、满员时老用户续费不受影响、新号不能开通。
 */
class CapacityTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;
    private Plan $premium;
    private Plan $normal;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->premium = $this->plan('精品 80G', [Plan::PERIOD_MONTHLY => 28.88], ['精品线路']);
        $this->normal = $this->plan('普通 80G', [Plan::PERIOD_MONTHLY => 18.88]);
        admin_setting([
            'try_out_plan_id' => 0,
            InviteRewardService::SETTING_TRIAL_PLAN_ID => 0,
            'email_verify' => 0,
            'captcha_enable' => 0,
            'stop_register' => 0,
            CapacityService::SETTING_ENABLE => 1,
            CapacityService::SETTING_LIMIT => 3,
            CapacityService::SETTING_REOPEN => 1,
            CapacityService::SETTING_MODE => 'auto',
            CapacityService::SETTING_PUBLIC_THRESHOLD => 0,
            CapacityService::SETTING_BLOCK_NEW_BUYER => 1,
            CapacityService::SETTING_EXCLUDE_USER_IDS => '',
            CapacityService::SETTING_EXCLUDE_PLAN_IDS => '',
            CapacityService::SETTING_AUTO_CLOSED => 0,
            SpeedtestAppService::SETTING_PROBE_USER => 0,
        ]);
    }

    public function test_counts_only_active_paid_users_and_splits_premium(): void
    {
        $this->paid($this->premium);
        $this->paid($this->premium);
        $this->paid($this->normal);
        // 一次性套餐没有到期时间，也算在订
        $this->user(['plan_id' => $this->normal->id, 'expired_at' => null]);

        // 以下都不算
        $this->user(['plan_id' => $this->premium->id, 'expired_at' => time() - 60]);          // 已到期
        $this->user(['plan_id' => $this->premium->id, 'expired_at' => time() + 86400, 'banned' => 1]);
        $this->user(['plan_id' => $this->premium->id, 'expired_at' => time() + 86400, 'is_admin' => 1]);
        $this->user(['plan_id' => $this->premium->id, 'expired_at' => time() + 86400, 'is_staff' => 1]);
        $this->user();                                                                           // 注册了没买
        $white = $this->paid($this->premium);
        $tagged = $this->paid($this->normal);
        $probe = $this->paid($this->normal);
        UserTag::create(['user_id' => $tagged->id, 'tag' => CapacityService::DEFAULT_EXCLUDE_TAG]);
        $free = $this->plan('测速专用', [Plan::PERIOD_MONTHLY => 0]);
        $this->paid($free);
        $tryOut = $this->plan('注册试用', [Plan::PERIOD_MONTHLY => 5]);
        $this->paid($tryOut);
        $hiddenOff = $this->plan('机房流量包（已下架）', [Plan::PERIOD_ONETIME => 10], [], ['show' => 0, 'sell' => 0]);
        $this->user(['plan_id' => $hiddenOff->id, 'expired_at' => null]);

        admin_setting([
            CapacityService::SETTING_LIMIT => 100,
            CapacityService::SETTING_REOPEN => 90,
            CapacityService::SETTING_EXCLUDE_USER_IDS => (string) $white->id,
            SpeedtestAppService::SETTING_PROBE_USER => $probe->id,
            'try_out_plan_id' => $tryOut->id,
        ]);

        $s = CapacityService::computeStats();
        // 精品 2 + 普通 1 + 一次性 1 + 已下架流量包 1（算普通）
        $this->assertSame(5, $s['total']);
        $this->assertSame(2, $s['premium']);
        $this->assertSame(3, $s['normal']);

        $b = CapacityService::breakdown();
        $this->assertSame(['staff' => 2, 'user_ids' => 1, 'tags' => 1, 'probe' => 1, 'plans' => 2], $b['excluded']);
        $byId = collect($b['plans'])->keyBy('id');
        $this->assertSame('免费套餐', $byId[$free->id]['excluded_reason']);
        $this->assertSame('注册试用套餐', $byId[$tryOut->id]['excluded_reason']);
        $this->assertTrue($byId[$this->premium->id]['premium']);

        // 后台勾选排除某个套餐
        admin_setting([CapacityService::SETTING_EXCLUDE_PLAN_IDS => (string) $hiddenOff->id]);
        $this->assertSame(4, CapacityService::computeStats()['total']);
    }

    public function test_closes_at_limit_and_reopens_only_at_reopen_line(): void
    {
        $a = $this->paid($this->premium);
        $b = $this->paid($this->premium);
        $this->assertFalse($this->fresh()['full']);                 // 2 / 3

        $c = $this->paid($this->normal);
        $this->assertTrue($this->fresh()['full']);                  // 3 / 3 关闭
        $this->assertSame('full', $this->fresh()['reason']);

        $c->update(['expired_at' => time() - 1]);
        $this->assertTrue($this->fresh()['full'], '2 人在回差区间内，保持关闭');

        $b->update(['expired_at' => time() - 1]);
        $this->assertFalse($this->fresh()['full'], '掉到重开线（1 人）重新开放');

        $b->update(['expired_at' => time() + 86400]);
        $this->assertFalse($this->fresh()['full'], '2 人在回差区间内，保持开放');
        $this->assertSame(2, $this->fresh()['total']);
        $this->assertNotNull($a->fresh()->plan_id);
    }

    public function test_manual_mode_overrides_and_disabled_never_closes(): void
    {
        admin_setting([CapacityService::SETTING_MODE => 'closed']);
        $s = $this->fresh();
        $this->assertTrue($s['full']);
        $this->assertSame('manual', $s['reason']);

        foreach (range(1, 3) as $_) {
            $this->paid($this->premium);
        }
        admin_setting([CapacityService::SETTING_MODE => 'open']);
        $this->assertFalse($this->fresh()['full']);

        admin_setting([CapacityService::SETTING_MODE => 'auto', CapacityService::SETTING_ENABLE => 0]);
        CapacityService::forgetCache();
        $this->assertFalse(CapacityService::registerClosed());
        $this->assertSame(['enable' => false], CapacityService::publicStatus());
    }

    public function test_register_is_refused_when_full_even_with_invite_code(): void
    {
        $this->fill();
        $req = Request::create('/', 'POST', ['email' => 'newbie@example.com', 'password' => 'password123', 'invite_code' => 'ABCDEFGH']);
        [$ok, $err] = app(RegisterService::class)->validateRegister($req);
        $this->assertFalse($ok);
        $this->assertSame(400, $err[0]);
        $this->assertStringContainsString('已满 3 人', $err[1]);

        $res = $this->getJson('/api/v1/guest/comm/config')->json('data');
        $this->assertSame(1, $res['register_full']);

        // 注册验证码也不再发给新邮箱
        admin_setting(['email_verify' => 1]);
        $this->postJson('/api/v1/passport/comm/sendEmailVerify', ['email' => 'newbie@example.com'])
            ->assertStatus(400)->assertJsonFragment(['message' => CapacityService::closedMessage()]);
    }

    public function test_returning_users_can_still_buy_but_never_paid_accounts_cannot(): void
    {
        $this->fill();
        CapacityService::forgetCache();
        $this->assertTrue(CapacityService::status()['full']);

        // 老用户：已到期回来续费 / 换套餐都放行，总数可能短暂超过上限
        $back = $this->user(['plan_id' => $this->normal->id, 'expired_at' => time() - 86400]);
        $this->order($back, $this->normal, Order::STATUS_COMPLETED);
        (new PlanService($this->premium))->validatePurchase($back, Plan::PERIOD_MONTHLY);
        $this->assertNotNull(OrderService::createFromRequest($back, $this->normal, Plan::PERIOD_MONTHLY)->id);

        // 满员前注册、一直没买的账号：不能开通
        $empty = $this->user();
        $this->assertNotNull(CapacityService::newBuyerBlockReason($empty));
        try {
            OrderService::preview($empty, $this->premium, Plan::PERIOD_MONTHLY);
            $this->fail('满员时新号试算应被拒');
        } catch (ApiException $e) {
            $this->assertStringContainsString('暂时不能开通新订阅', $e->getMessage());
        }

        // 用户接口告诉前台
        $token = $empty->createToken('t')->plainTextToken;
        $data = $this->withHeader('Authorization', 'Bearer ' . $token)->getJson('/api/v1/user/capacity')->assertOk()->json('data');
        $this->assertTrue($data['full']);
        $this->assertTrue($data['new_buy_blocked']);
        $this->assertFalse($data['returning']);

        // 关掉「满员时不能开通」就只关注册
        admin_setting([CapacityService::SETTING_BLOCK_NEW_BUYER => 0]);
        $this->assertNull(CapacityService::newBuyerBlockReason($empty));
        (new PlanService($this->premium))->validatePurchase($empty, Plan::PERIOD_MONTHLY);
    }

    public function test_public_status_hides_numbers_below_threshold(): void
    {
        admin_setting([CapacityService::SETTING_LIMIT => 350, CapacityService::SETTING_REOPEN => 340, CapacityService::SETTING_PUBLIC_THRESHOLD => 150]);
        $this->paid($this->premium);
        CapacityService::forgetCache();

        $pub = $this->getJson('/api/v1/guest/capacity')->assertOk()->json('data');
        $this->assertTrue($pub['enable']);
        $this->assertFalse($pub['show_numbers']);
        $this->assertArrayNotHasKey('total', $pub);
        $this->assertSame(350, $pub['limit']);

        admin_setting([CapacityService::SETTING_PUBLIC_THRESHOLD => 1]);
        $pub = CapacityService::publicStatus();
        $this->assertTrue($pub['show_numbers']);
        $this->assertSame(1, $pub['total']);
        $this->assertSame(349, $pub['remaining']);
    }

    public function test_admin_save_validates_and_refreshes(): void
    {
        $ctl = app(AdminCapacityController::class);
        $body = [
            'enable' => true, 'limit' => 350, 'reopen_at' => 350, 'mode' => 'auto', 'public_threshold' => 150,
            'block_new_buyer' => true, 'exclude_user_ids' => [], 'exclude_tags' => [], 'exclude_plan_ids' => [],
        ];
        try {
            $ctl->save(Request::create('/', 'POST', $body));
            $this->fail('重开线不小于上限应被拒');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reopen_at', $e->errors());
        }

        try {
            $ctl->save(Request::create('/', 'POST', ['reopen_at' => 340, 'exclude_user_ids' => [99999]] + $body));
            $this->fail('不存在的用户 ID 应被拒');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('exclude_user_ids', $e->errors());
        }

        $u = $this->paid($this->premium);
        $res = $ctl->save(Request::create('/', 'POST', ['reopen_at' => 340, 'exclude_user_ids' => [$u->id], 'exclude_tags' => []] + $body));
        $data = $res->getData(true)['data'];
        $this->assertSame([$u->id], $data['settings']['exclude_user_ids']);
        $this->assertSame([], $data['settings']['exclude_tags'], '清空标签后不应回到默认标签');
        $this->assertSame(0, $data['status']['total']);
    }

    public function test_daily_report_has_capacity_line(): void
    {
        admin_setting([CapacityService::SETTING_LIMIT => 50, CapacityService::SETTING_REOPEN => 40]);
        $this->paid($this->premium);
        CapacityService::forgetCache();
        $text = DailyReportService::format(DailyReportService::collect());
        $this->assertStringContainsString('付费用户 1/50（精品 1 · 普通 0）', $text);
        $this->assertStringContainsString('还剩 49 个名额', $text);
    }

    private function fresh(): array
    {
        CapacityService::forgetCache();
        return CapacityService::status();
    }

    private function fill(): void
    {
        foreach (range(1, 3) as $_) {
            $this->paid($this->premium);
        }
    }

    private function paid(Plan $plan): User
    {
        $user = $this->user(['plan_id' => $plan->id, 'expired_at' => time() + 30 * 86400]);
        $this->order($user, $plan, Order::STATUS_COMPLETED);
        return $user;
    }

    private function plan(string $name, array $prices, array $tags = [], array $extra = []): Plan
    {
        return Plan::create(array_merge([
            'group_id' => null, 'transfer_enable' => 80, 'name' => $name, 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => $prices, 'sell' => 1, 'capacity_limit' => null, 'reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY,
            'tags' => $tags, 'created_at' => time(), 'updated_at' => time(),
        ], $extra));
    }

    private function order(User $user, Plan $plan, int $status): Order
    {
        $n = ++$this->seq;
        return Order::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'type' => Order::TYPE_NEW_PURCHASE,
            'period' => array_key_first($plan->prices), 'trade_no' => sprintf('2026121800%05d', $n),
            'total_amount' => 100, 'status' => $status, 'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "cap-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0003-%012d', $n), 'token' => md5('cap-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
