<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\V2\Admin\OrderController;
use App\Models\Activity;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Plan;
use App\Models\TelegramCouponClaim;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\MarketingMailService;
use App\Services\TrialUpgradeMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 订单管理：列表和详情返回用的优惠码和来源。
 */
class OrderCouponTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    public function test_personal_codes_show_where_they_came_from(): void
    {
        $owner = $this->user();
        $buyer = $this->user();

        $invite = $this->coupon('INVITE01', ['user_id' => $owner->id, 'name' => '好友9折邀请码']);
        $this->assertSame(['invite', '好友邀请码', $owner->email], $this->sourceOf($buyer, $invite->id));

        $telegram = $this->coupon('TGCODE01', ['only_user_id' => $buyer->id]);
        $this->assertSame(['telegram', 'Telegram 群领取', null], $this->sourceOf($buyer, $telegram->id));

        $lottery = $this->coupon('LTABCDEFGH', ['name' => "抽奖 · 8 折 · 限时 · 用户 {$buyer->id}"]);
        $this->assertSame(['lottery', '抽奖中奖', '8 折 · 限时'], $this->sourceOf($buyer, $lottery->id));

        $manual = $this->coupon('LTMANUAL');
        $this->assertSame(['admin', '后台创建', null], $this->sourceOf($buyer, $manual->id));
    }

    public function test_public_codes_list_every_placement(): void
    {
        $buyer = $this->user();
        $shared = $this->coupon('NEWYEAR');
        Activity::create(['title' => '元旦活动', 'type' => 'coupon', 'color' => 'sunset', 'start_at' => time(), 'show' => true, 'audience' => 'all', 'action_type' => 'none', 'coupon_id' => $shared->id]);
        $flash = $this->coupon('FLASH');
        $trial = $this->coupon('TRIALNEW');
        $oldWinback = $this->coupon('BACK1');
        admin_setting([
            CampaignService::SETTING => json_encode([
                'main' => ['coupon_id' => $shared->id, 'title' => '主会场'],
                'flashes' => [['title' => '第一场', 'coupon_id' => $flash->id, 'start_at' => 1, 'end_at' => 2]],
            ]),
            TrialUpgradeMailService::SETTING_COUPON => 'TRIALNEW',
            MarketingMailService::SETTING_WINBACK_COUPON => 'BACK2',
        ]);
        // 设置里已经换成 BACK2，旧码靠发送记录认出来
        DB::table('v2_marketing_log')->insert(['user_id' => $buyer->id, 'kind' => 'winback', 'cycle_key' => 'x', 'coupon_code' => 'BACK1', 'created_at' => time()]);

        $sources = $this->couponOf($this->order($buyer, $shared->id))['sources'];
        $this->assertSame([['节日活动', '主会场'], ['活动中心', '元旦活动']], array_map(fn ($s) => [$s['label'], $s['detail']], $sources));
        $this->assertSame(['campaign', '节日活动', '第一场'], $this->sourceOf($buyer, $flash->id));
        $this->assertSame(['trial_mail', '体验升级邮件', null], $this->sourceOf($buyer, $trial->id));
        $this->assertSame(['winback_mail', '流失召回邮件', null], $this->sourceOf($buyer, $oldWinback->id));
    }

    public function test_deleted_codes_and_orders_without_code(): void
    {
        $buyer = $this->user();
        $this->assertNull($this->couponOf($this->order($buyer, null)));

        $gone = $this->couponOf($this->order($buyer, 9999));
        $this->assertNull($gone['code']);
        $this->assertSame('deleted', $gone['sources'][0]['key']);

        // 群领取的码被删后，仍能从领取记录找回券码
        TelegramCouponClaim::create(['user_id' => $buyer->id, 'telegram_id' => 1, 'coupon_id' => 8888, 'code' => 'TGGONE']);
        $claimed = $this->couponOf($this->order($buyer, 8888));
        $this->assertSame('TGGONE', $claimed['code']);
        $this->assertSame('telegram', $claimed['sources'][0]['key']);
    }

    /** @return array{0: string, 1: string, 2: string|null} */
    private function sourceOf(User $buyer, int $couponId): array
    {
        $coupon = $this->couponOf($this->order($buyer, $couponId));
        $this->assertCount(1, $coupon['sources']);
        return array_values($coupon['sources'][0]);
    }

    /** 列表和详情应返回同样的优惠码信息 */
    private function couponOf(Order $order): ?array
    {
        $controller = app(OrderController::class);
        $detail = $controller->detail(Request::create('/', 'POST', ['id' => $order->id]))->getData(true)['data'];
        $list = $controller->fetch(Request::create('/', 'POST', ['pageSize' => 100]))->getData(true)['data'];
        $row = collect($list)->firstWhere('id', $order->id);
        $this->assertSame($detail['coupon'], $row['coupon']);
        return $detail['coupon'];
    }

    private function coupon(string $code, array $overrides = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => $code, 'name' => $code . ' 券', 'type' => 2, 'value' => 10, 'show' => 1,
            'started_at' => time() - 60, 'ended_at' => time() + 86400,
        ], $overrides));
    }

    private function user(): User
    {
        $n = ++$this->seq;
        return User::create([
            'email' => "oc-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0009-%012d', $n), 'token' => md5('oc-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
        ]);
    }

    private function order(User $user, ?int $couponId): Order
    {
        return Order::create([
            'user_id' => $user->id, 'plan_id' => 1, 'type' => Order::TYPE_NEW_PURCHASE, 'period' => Plan::PERIOD_MONTHLY,
            'trade_no' => uniqid('oc_', true), 'status' => Order::STATUS_COMPLETED, 'commission_status' => 0, 'commission_balance' => 0,
            'total_amount' => 900, 'discount_amount' => 100, 'coupon_id' => $couponId,
        ]);
    }
}
