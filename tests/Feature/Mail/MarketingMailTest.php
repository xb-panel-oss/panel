<?php

namespace Tests\Feature\Mail;

use App\Http\Controllers\V2\Admin\MailTemplateController;
use App\Http\Controllers\V2\Admin\MarketingController;
use App\Jobs\SendEmailJob;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\MarketingMailService as M;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 自动营销：用量升级推荐（按下单试算算补差价、每个流量周期一封）、流失召回（到期 N 天带回归码、每个到期周期一封），
 * 默认关闭、尊重提醒开关、持久去重、预览不发、转化统计。
 */
class MarketingMailTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1073741824;
    private int $seq = 0;
    private Plan $p50;
    private Plan $p100;
    private Plan $p200;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake([SendEmailJob::class]);
        $this->p50 = $this->plan('月付50G', 50, 20);
        $this->p100 = $this->plan('月付100G', 100, 30);
        $this->p200 = $this->plan('月付200G', 200, 50);
        admin_setting([
            'app_name' => '星屿', 'app_url' => 'https://store.example.com',
            M::SETTING_UPGRADE_ENABLE => 1, M::SETTING_UPGRADE_THRESHOLD => 80, M::SETTING_UPGRADE_COUPON => '', M::SETTING_UPGRADE_PLAN_IDS => '',
            M::SETTING_WINBACK_ENABLE => 1, M::SETTING_WINBACK_DAYS => 7, M::SETTING_WINBACK_LOOKBACK => 30, M::SETTING_WINBACK_COUPON => 'BACK20',
        ]);
        $this->coupon('BACK20', 20);
    }

    // ───────── 用量升级推荐 ─────────

    public function test_upgrade_recommends_next_plan_with_preview_amount(): void
    {
        $user = $this->subscriber($this->p50, 0.85);
        $this->run_();

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame('usageUpgrade', $sent[0]['template_name']);
        $v = $sent[0]['template_value'];
        $this->assertSame('月付100G', $v['target_plan_name']);
        $this->assertSame('85', $v['used_percent']);
        $this->assertSame('¥30', $v['target_price']);
        // 刚买的 20 元月付，剩余价值折抵封顶为新套餐价的一半 15 元，补 15 元
        $this->assertSame('¥15', $v['pay_amount']);
        $this->assertSame('当前套餐剩余价值已抵扣 ¥15', $v['surplus_text']);
        $this->assertSame('', $v['coupon_code']);
        $this->assertSame('流量已用 85%，升级到月付100G只需补 ¥15', $sent[0]['subject']);
        $log = DB::table('v2_marketing_log')->first();
        $this->assertSame([$user->id, 'upgrade', $this->p100->id, 1500], [(int) $log->user_id, $log->kind, (int) $log->target_plan_id, (int) $log->amount]);
    }

    public function test_upgrade_once_per_cycle_and_cooldown(): void
    {
        $user = $this->subscriber($this->p50, 0.9, ['expired_at' => time() + 60 * 86400]);
        $this->run_();
        $this->run_();
        $this->assertCount(1, $this->sent());

        // 下个流量周期（重置后又用到 90%）但 20 天冷却内：不发
        $user->update(['last_reset_at' => time()]);
        $this->run_();
        $this->assertCount(1, $this->sent());

        // 过了冷却期：新周期再发一次
        $this->run_(time() + 21 * 86400);
        $this->assertCount(2, $this->sent());
    }

    public function test_upgrade_skips_ineligible_users(): void
    {
        $this->subscriber($this->p50, 0.5);                            // 没到阈值
        $this->subscriber($this->p50, 0.9, ['remind_traffic' => 0]);   // 关了流量提醒
        $this->subscriber($this->p200, 0.95);                          // 已是最大流量
        $this->subscriber($this->p50, 0.9, ['banned' => 1]);           // 封禁
        $this->subscriber($this->p50, 0.9, ['expired_at' => time() - 60]); // 已过期
        $pending = $this->subscriber($this->p50, 0.9);                 // 有待支付订单
        $this->order($pending, $this->p100, Order::STATUS_PENDING);
        $this->run_();
        $this->assertCount(0, $this->sent());
    }

    public function test_upgrade_with_coupon_and_fallback_when_coupon_unusable(): void
    {
        $this->coupon('UP10', 10, ['limit_plan_ids' => [(string) $this->p100->id]]);
        admin_setting([M::SETTING_UPGRADE_COUPON => 'up10']);
        $this->subscriber($this->p50, 0.85);
        $this->run_();
        $v = $this->sent()[0]['template_value'];
        $this->assertSame('UP10', $v['coupon_code']);
        $this->assertSame('9 折', $v['coupon_desc']);
        // 30 元打 9 折 = 27，剩余价值折抵封顶为 27 的一半 13.5，补 13.5
        $this->assertSame('¥13.50', $v['pay_amount']);

        // 码过期：照样推荐，不带码
        Coupon::where('code', 'UP10')->update(['ended_at' => time() - 1]);
        $this->subscriber($this->p50, 0.85);
        $this->run_();
        $this->assertSame('', $this->sent()[1]['template_value']['coupon_code']);
    }

    public function test_upgrade_respects_plan_filter_and_disable(): void
    {
        $this->subscriber($this->p50, 0.9);
        admin_setting([M::SETTING_UPGRADE_PLAN_IDS => (string) $this->p100->id]);
        $this->run_();
        $this->assertCount(0, $this->sent());

        admin_setting([M::SETTING_UPGRADE_PLAN_IDS => '', M::SETTING_UPGRADE_ENABLE => 0]);
        $this->run_();
        $this->assertCount(0, $this->sent());
    }

    // ───────── 流失召回 ─────────

    public function test_winback_sends_coupon_to_lapsed_paying_users(): void
    {
        $user = $this->subscriber($this->p50, 0.3, ['expired_at' => time() - 8 * 86400]);
        $this->run_();

        $sent = $this->sent();
        $this->assertCount(1, $sent);
        $this->assertSame('winback', $sent[0]['template_name']);
        $this->assertSame('好久不见，回来续费享8 折', $sent[0]['subject']);
        $v = $sent[0]['template_value'];
        $this->assertSame('BACK20', $v['coupon_code']);
        $this->assertSame('8', $v['expired_days']);
        $this->assertSame('月付50G（月付）¥20，用码后 ¥16', $v['price_text']);
        $this->assertSame(1, DB::table('v2_marketing_log')->where('kind', 'winback')->where('user_id', $user->id)->count());

        $this->run_();
        $this->assertCount(1, $this->sent());
    }

    public function test_winback_window_and_eligibility(): void
    {
        $this->subscriber($this->p50, 0, ['expired_at' => time() - 3 * 86400]);   // 还没到 7 天
        $this->subscriber($this->p50, 0, ['expired_at' => time() - 40 * 86400]);  // 超过回溯 30 天
        $this->subscriber($this->p50, 0, ['expired_at' => time() - 8 * 86400, 'remind_expire' => 0]);
        $this->user($this->p50, ['expired_at' => time() - 8 * 86400]);              // 从没付过款
        $this->run_();
        $this->assertCount(0, $this->sent());
    }

    public function test_winback_paused_when_coupon_invalid_and_skips_user_who_used_it(): void
    {
        $this->subscriber($this->p50, 0, ['expired_at' => time() - 8 * 86400]);
        Coupon::where('code', 'BACK20')->update(['show' => 0]);
        $r = $this->run_();
        $this->assertSame('优惠码已停用', $r['winback']['blocked']);
        $this->assertCount(0, $this->sent());

        // 码恢复，但这个用户已经用过（每人限 1 次）：不发给他
        $coupon = Coupon::where('code', 'BACK20')->first();
        $coupon->update(['show' => 1]);
        $used = $this->subscriber($this->p50, 0, ['expired_at' => time() - 9 * 86400]);
        $this->order($used, $this->p50, Order::STATUS_COMPLETED, ['coupon_id' => $coupon->id, 'created_at' => time() - 40 * 86400]);
        $this->run_();
        $this->assertCount(1, $this->sent());
    }

    // ───────── 预览、统计、后台 ─────────

    public function test_preview_does_not_send_or_log_even_when_disabled(): void
    {
        admin_setting([M::SETTING_UPGRADE_ENABLE => 0, M::SETTING_WINBACK_ENABLE => 0]);
        $this->subscriber($this->p50, 0.9);
        $this->subscriber($this->p50, 0, ['expired_at' => time() - 8 * 86400]);
        $data = app(MarketingController::class)->preview(app(M::class))->getData(true)['data'];
        $this->assertSame(1, $data['upgrade']['sent']);
        $this->assertFalse($data['upgrade']['enabled']);
        $this->assertStringContainsString('月付50G → 月付100G，补 ¥15', $data['upgrade']['samples'][0]['text']);
        $this->assertSame(1, $data['winback']['sent']);
        $this->assertCount(0, $this->sent());
        $this->assertSame(0, DB::table('v2_marketing_log')->count());
        // 开关关着时定时任务不发
        $this->run_();
        $this->assertCount(0, $this->sent());
    }

    public function test_stats_count_orders_paid_within_seven_days(): void
    {
        // 20 天前那一轮：两人当时都已到期 8、9 天
        $a = $this->subscriber($this->p50, 0, ['expired_at' => time() - 28 * 86400]);
        $b = $this->subscriber($this->p50, 0, ['expired_at' => time() - 29 * 86400]);
        $this->run_(time() - 20 * 86400);
        $this->order($a, $this->p50, Order::STATUS_COMPLETED, ['total_amount' => 1600, 'balance_amount' => null, 'created_at' => time() - 18 * 86400]);
        $this->order($b, $this->p50, Order::STATUS_CANCELLED, ['created_at' => time() - 18 * 86400]);

        $s = M::stats(30);
        $this->assertSame(['sent' => 2, 'converted' => 1, 'revenue' => 1600], $s['winback']);
        $this->assertSame(['sent' => 0, 'converted' => 0, 'revenue' => 0], $s['upgrade']);

        $rows = app(MarketingController::class)->logs(Request::create('/', 'GET', ['kind' => 'winback']))->getData(true);
        $this->assertSame(2, $rows['total']);
        $conv = collect($rows['data'])->keyBy('user_id');
        $this->assertTrue($conv[$a->id]['converted']);
        $this->assertFalse($conv[$b->id]['converted']);
    }

    public function test_save_settings_validates_and_normalizes(): void
    {
        $ctrl = app(MarketingController::class);
        $data = $ctrl->save(Request::create('/', 'POST', [
            'upgrade' => ['enable' => true, 'threshold' => 85, 'coupon' => ' up10 ', 'plan_ids' => [$this->p100->id, $this->p50->id, $this->p50->id]],
            'winback' => ['enable' => false, 'days' => 10, 'lookback' => 60, 'coupon' => 'back20'],
        ]))->getData(true)['data'];
        $this->assertSame(['enable' => true, 'threshold' => 85, 'coupon' => 'UP10', 'plan_ids' => [$this->p50->id, $this->p100->id]], $data['upgrade']);
        $this->assertSame(['enable' => false, 'days' => 10, 'lookback' => 60, 'coupon' => 'BACK20'], $data['winback']);
        $this->assertSame('优惠码不存在', $data['coupon_status']['upgrade']['problem']);
        $this->assertTrue($data['coupon_status']['winback']['valid']);

        $bad = $ctrl->save(Request::create('/', 'POST', [
            'upgrade' => ['enable' => true, 'threshold' => 85, 'coupon' => '', 'plan_ids' => []],
            'winback' => ['enable' => true, 'days' => 30, 'lookback' => 20, 'coupon' => 'BACK20'],
        ]));
        $this->assertSame(422, $bad->getStatusCode());

        $this->expectException(ValidationException::class);
        $ctrl->save(Request::create('/', 'POST', [
            'upgrade' => ['enable' => true, 'threshold' => 30, 'coupon' => '', 'plan_ids' => []],
            'winback' => ['enable' => true, 'days' => 7, 'lookback' => 30, 'coupon' => ''],
        ]));
    }

    public function test_templates_render_and_are_editable(): void
    {
        $ctrl = app(MailTemplateController::class);
        $up = ['name' => '星屿', 'url' => 'https://store.example.com', 'used_percent' => '85', 'plan_name' => '月付50G', 'target_plan_name' => '月付100G',
            'target_transfer' => '100 GB', 'period_name' => '月付', 'target_price' => '¥30', 'pay_amount' => '¥15', 'surplus_text' => '',
            'coupon_code' => '', 'coupon_desc' => '', 'coupon_expire' => ''];
        $html = view('mail.default.usageUpgrade', $up)->render();
        $this->assertStringContainsString('月付100G', $html);
        $this->assertStringContainsString('¥15', $html);
        $this->assertStringNotContainsString('升级优惠码', $html);
        $html = view('mail.default.usageUpgrade', ['coupon_code' => 'UP10', 'coupon_desc' => '9 折', 'coupon_expire' => '2027-01-31'] + $up)->render();
        $this->assertStringContainsString('UP10', $html);

        $wb = ['name' => '星屿', 'url' => 'https://store.example.com', 'plan_name' => '月付50G', 'expired_date' => '2026-12-08', 'expired_days' => '8',
            'coupon_code' => 'BACK20', 'coupon_desc' => '8 折', 'coupon_expire' => '2027-01-31', 'price_text' => '月付50G（月付）¥20，用码后 ¥16'];
        $html = view('mail.default.winback', $wb)->render();
        $this->assertStringContainsString('BACK20', $html);
        $this->assertStringContainsString('用码后 ¥16', $html);
        $this->assertStringContainsString('https://store.example.com/#/plan', $html);

        foreach (['usageUpgrade' => '{{pay_amount}}', 'winback' => '{{coupon_code}}'] as $name => $var) {
            $tpl = $ctrl->get(Request::create('/', 'GET', ['name' => $name]))->getData(true)['data'];
            $this->assertStringContainsString($var, $tpl['content']);
        }
    }

    // ───────── helpers ─────────

    /** @return array<string, array<string, mixed>> */
    private function run_(?int $now = null): array
    {
        return app(M::class)->run(false, false, null, $now);
    }

    /** @return array<int, array<string, mixed>> */
    private function sent(): array
    {
        return Queue::pushed(SendEmailJob::class)
            ->map(fn (SendEmailJob $job) => (fn () => $this->params)->call($job))
            ->values()->all();
    }

    private function plan(string $name, int $gb, float $price): Plan
    {
        return Plan::create([
            'group_id' => null, 'transfer_enable' => $gb, 'name' => $name, 'show' => 1, 'sort' => $gb, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => $price], 'reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY, 'sell' => 1, 'capacity_limit' => null,
            'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function coupon(string $code, int $percentOff, array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => $code, 'name' => $code, 'type' => 2, 'value' => $percentOff, 'show' => 1,
            'limit_use' => null, 'limit_use_with_user' => 1, 'limit_plan_ids' => null, 'limit_period' => null,
            'started_at' => time() - 60 * 86400, 'ended_at' => time() + 30 * 86400, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }

    /** 付过款的用户：一笔刚完成的月付订单 */
    private function subscriber(Plan $plan, float $usedRatio, array $overrides = []): User
    {
        $user = $this->user($plan, array_merge(['d' => (int) (50 * self::GB * $usedRatio), 'transfer_enable' => 50 * self::GB], $overrides));
        if ($plan->id !== $this->p50->id && !isset($overrides['transfer_enable'])) {
            $user->update(['transfer_enable' => $plan->transfer_enable * self::GB, 'd' => (int) ($plan->transfer_enable * self::GB * $usedRatio)]);
        }
        $this->order($user, $plan, Order::STATUS_COMPLETED, ['total_amount' => (int) ($plan->prices[Plan::PERIOD_MONTHLY] * 100), 'created_at' => time() - 3600]);
        return $user;
    }

    private function user(Plan $plan, array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "mk-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0020-%012d', $n), 'token' => md5('mk-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 50 * self::GB, 'u' => 0, 'd' => 0,
            'plan_id' => $plan->id, 'expired_at' => time() + 20 * 86400, 'remind_traffic' => 1, 'remind_expire' => 1,
            'banned' => 0, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }

    private function order(User $user, Plan $plan, int $status, array $overrides = []): Order
    {
        $n = ++$this->seq;
        return Order::create(array_merge([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'type' => Order::TYPE_NEW_PURCHASE,
            'period' => Plan::PERIOD_MONTHLY, 'trade_no' => sprintf('2026121600%05d', $n),
            'total_amount' => 2000, 'status' => $status, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
