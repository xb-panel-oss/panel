<?php

namespace Tests\Feature\Campaign;

use App\Exceptions\ApiException;
use App\Http\Controllers\V2\Admin\CampaignController as AdminCampaignController;
use App\Models\Coupon;
use App\Models\LotteryChance;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\LotteryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 节日活动：配置清洗、活动窗口、闪购开场前不露码/售罄、按周期送抽奖次数、Telegram 任务送翻牌、后台保存校验。
 */
class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;
    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->plan = Plan::create([
            'group_id' => null, 'transfer_enable' => 100, 'name' => '精品', 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => 10, Plan::PERIOD_YEARLY => 100], 'sell' => 1, 'created_at' => time(), 'updated_at' => time(),
        ]);
        admin_setting([
            'lottery_enable' => 1, 'lottery_start_at' => 0, 'lottery_end_at' => 0,
            'lottery_chance_order' => 3, 'lottery_chance_invite' => 2, 'trial_plan_id' => 0,
        ]);
    }

    public function test_not_running_without_window_or_switch(): void
    {
        $user = $this->user();
        $this->assertFalse(app(CampaignService::class)->statusFor($user)['enable'], '默认关闭');

        CampaignService::save(['enable' => true, 'start_at' => 0, 'end_at' => 0]);
        $this->assertFalse(CampaignService::running(), '没填时间不算进行中');

        $this->configure(['start_at' => time() + 3600]);
        $this->assertFalse(app(CampaignService::class)->statusFor($user)['enable'], '未开始');

        $this->configure();
        $this->assertTrue(app(CampaignService::class)->statusFor($user)['enable']);
    }

    public function test_normalize_cleans_input(): void
    {
        $c = CampaignService::normalize([
            'title' => '',
            'music_url' => 'http://example.com/a.mp3',
            'tg_chances' => 99,
            'order_chances' => ['yearly' => 10, 'monthly' => 0, 'bogus' => 5],
            'flashes' => [
                ['title' => 'B', 'start_at' => 200, 'end_at' => 300],
                ['title' => 'A', 'start_at' => 100, 'end_at' => 150],
                'oops',
            ],
        ]);
        $this->assertSame('星屿冬日福利季', $c['title']);
        $this->assertSame('', $c['music_url'], '只接受 https 音频');
        $this->assertSame(20, $c['tg_chances']);
        $this->assertSame(['yearly' => 10], $c['order_chances']);
        $this->assertSame(['A', 'B'], array_column($c['flashes'], 'title'), '按开始时间排序，丢掉非法项');
    }

    public function test_main_coupon_and_flash_codes(): void
    {
        $now = time();
        $main = $this->coupon(['code' => 'WINTER26', 'type' => 2, 'value' => 15, 'limit_period' => [Plan::PERIOD_QUARTERLY, Plan::PERIOD_YEARLY]]);
        $xmas = $this->coupon(['code' => 'XMAS80', 'type' => 2, 'value' => 20, 'limit_use' => 50, 'limit_plan_ids' => [$this->plan->id]]);
        $ny = $this->coupon(['code' => 'NY80', 'type' => 2, 'value' => 20, 'limit_use' => 0]);
        $late = $this->coupon(['code' => 'LATE', 'type' => 1, 'value' => 1000]);
        $this->configure([
            'main' => ['coupon_id' => $main->id, 'title' => '季付以上', 'note' => '每人 1 次'],
            'flashes' => [
                ['title' => '圣诞场', 'start_at' => $now - 60, 'end_at' => $now + 3600, 'coupon_id' => $xmas->id, 'total' => 50],
                ['title' => '元旦场', 'start_at' => $now - 60, 'end_at' => $now + 3600, 'coupon_id' => $ny->id, 'total' => 50],
                ['title' => '后面', 'start_at' => $now + 3600, 'end_at' => $now + 7200, 'coupon_id' => $late->id],
            ],
        ]);
        $s = app(CampaignService::class)->statusFor($this->user());
        $this->assertSame('WINTER26', $s['main']['code']);
        $this->assertSame('8.5 折', $s['main']['discount']);
        $this->assertSame(['季付', '年付'], $s['main']['periods']);

        [$a, $b, $c] = $s['flashes'];
        $this->assertSame(['ongoing', 'XMAS80', '8 折', 50, ['精品']], [$a['status'], $a['code'], $a['discount'], $a['remaining'], $a['plan_names']]);
        $this->assertSame(['soldout', null], [$b['status'], $b['code']], '用完的码显示已抢完、不给码');
        $this->assertSame(['upcoming', null, '立减 10 元'], [$c['status'], $c['code'], $c['discount']], '开场前不露码');
    }

    public function test_order_chances_follow_period_during_campaign(): void
    {
        $user = $this->user();
        $this->configure(['order_chances' => [Plan::PERIOD_YEARLY => 10, Plan::PERIOD_MONTHLY => 1]]);

        LotteryService::grantForOrder($this->order($user, Plan::PERIOD_YEARLY));
        LotteryService::grantForOrder($this->order($user, Plan::PERIOD_MONTHLY));
        LotteryService::grantForOrder($this->order($user, Plan::PERIOD_QUARTERLY));
        // 旧周期键也能认
        LotteryService::grantForOrder($this->order($user, 'year_price'));
        $this->assertSame([10, 1, 3, 10], LotteryChance::where('user_id', $user->id)->orderBy('id')->pluck('amount')->all(), '没配的周期沿用抽奖设置');

        $this->configure(['end_at' => time() - 1, 'start_at' => time() - 100, 'order_chances' => [Plan::PERIOD_YEARLY => 10]]);
        LotteryService::grantForOrder($this->order($user, Plan::PERIOD_YEARLY));
        $this->assertSame(3, (int) LotteryChance::where('user_id', $user->id)->orderByDesc('id')->value('amount'), '活动结束后恢复');
    }

    public function test_telegram_reward_requires_binding_and_channel_once(): void
    {
        $this->configure(['tg_chances' => 2]);
        $service = new class extends CampaignService {
            public ?bool $member = true;
            protected function isChannelMember(int|string $channel, int $telegramId): ?bool
            {
                return $this->member;
            }
        };
        $user = $this->user();
        $this->assertFails(fn () => $service->claimTelegramReward($user), '请先绑定 Telegram 账号');

        $user->update(['telegram_id' => 123456]);
        $service->member = false;
        $this->assertFails(fn () => $service->claimTelegramReward($user->fresh()), '还没有关注频道');
        $service->member = null;
        $this->assertFails(fn () => $service->claimTelegramReward($user->fresh()), '暂时无法确认');

        $service->member = true;
        $this->assertSame(['chances' => 2], $service->claimTelegramReward($user->fresh()));
        $this->assertFails(fn () => $service->claimTelegramReward($user->fresh()), '已经领过了');
        $this->assertTrue($service->statusFor($user->fresh())['telegram']['rewarded']);

        admin_setting(['lottery_enable' => 0]);
        $other = $this->user(['telegram_id' => 999]);
        $this->assertFails(fn () => $service->claimTelegramReward($other), '当前没有可领的翻牌次数');
    }

    public function test_spring_theme_status(): void
    {
        $user = $this->user();
        $service = app(CampaignService::class);
        $this->assertSame('winter', CampaignService::normalize(['theme' => 'bogus'])['theme'], '认不出的主题按冬日');

        $this->configure(['theme' => 'spring', 'title' => '新春灯会']);
        $s = $service->statusFor($user);
        $this->assertSame('spring', $s['theme']);
        $this->assertFalse($s['music']['enable'], '新春没有内置曲子，没填链接不显示按钮');

        $this->configure(['theme' => 'spring', 'music_url' => 'https://example.com/a.mp3']);
        $this->assertTrue($service->statusFor($user)['music']['enable']);
    }

    public function test_winter_version_unchanged_after_theme_added(): void
    {
        $this->configure();
        $legacy = CampaignService::config();
        unset($legacy['theme']);
        $this->assertSame(
            substr(md5((string) json_encode($legacy)), 0, 8),
            app(CampaignService::class)->statusFor($this->user())['version'],
            '升级后冬日活动不应重新弹窗'
        );
    }

    public function test_telegram_reward_can_be_claimed_again_in_spring(): void
    {
        $winter = strtotime('2026-12-22 00:00:00 +0800');
        $spring = strtotime('2027-01-30 00:00:00 +0800');
        $this->assertSame('telegram', CampaignService::telegramSource(['theme' => 'winter', 'start_at' => $winter]), '冬日沿用旧来源');
        $this->assertSame('tg_spring_2027', CampaignService::telegramSource(['theme' => 'spring', 'start_at' => $spring]));

        $service = new class extends CampaignService {
            protected function isChannelMember(int|string $channel, int $telegramId): ?bool
            {
                return true;
            }
        };
        $user = $this->user(['telegram_id' => 123456]);
        CampaignService::save(['enable' => true, 'start_at' => $winter, 'end_at' => $winter + 86400, 'tg_chances' => 2]);
        $service->claimTelegramReward($user, $winter + 10);
        $this->assertFails(fn () => $service->claimTelegramReward($user, $winter + 20), '已经领过了');

        CampaignService::save(['enable' => true, 'theme' => 'spring', 'start_at' => $spring, 'end_at' => $spring + 86400, 'tg_chances' => 2]);
        $this->assertFalse($service->statusFor($user, $spring + 10)['telegram']['rewarded']);
        $this->assertSame(['chances' => 2], $service->claimTelegramReward($user, $spring + 10));
        $this->assertFails(fn () => $service->claimTelegramReward($user, $spring + 20), '已经领过了');
    }

    public function test_admin_save_validation(): void
    {
        $ctl = new AdminCampaignController();
        $base = [
            'enable' => true, 'title' => '冬日', 'subtitle' => '', 'start_at' => 100, 'end_at' => 50,
            'popup' => true, 'home' => true, 'snow' => true, 'music' => true, 'music_url' => '',
            'main' => ['coupon_id' => null], 'flashes' => [], 'giftcard_note' => '', 'tg_enable' => true, 'tg_chances' => 2,
            'order_chances' => [],
        ];
        $this->assertStringContainsString('结束要晚于开始', $this->message($ctl->save($this->req($base))));

        $base['end_at'] = 200;
        $base['flashes'] = [['title' => 'x', 'start_at' => 100, 'end_at' => 90]];
        $this->assertStringContainsString('第 1 场闪购', $this->message($ctl->save($this->req($base))));

        $base['flashes'] = [['title' => 'x', 'start_at' => 100, 'end_at' => 190, 'total' => 50]];
        $base['order_chances'] = ['yearly' => 5];
        $data = json_decode($ctl->save($this->req($base))->getContent(), true)['data'];
        $this->assertSame(['yearly' => 5], $data['order_chances']);
        $this->assertSame(50, CampaignService::config()['flashes'][0]['total']);
    }

    private function message($response): string
    {
        return (string) (json_decode($response->getContent(), true)['message'] ?? '');
    }

    private function configure(array $overrides = []): void
    {
        CampaignService::save(array_merge([
            'enable' => true, 'start_at' => time() - 60, 'end_at' => time() + 86400,
        ], $overrides));
    }

    private function assertFails(callable $fn, string $message): void
    {
        try {
            $fn();
            $this->fail('应该失败：' . $message);
        } catch (ApiException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function coupon(array $attrs): Coupon
    {
        return Coupon::create(array_merge([
            'name' => $attrs['code'], 'show' => 1, 'limit_use' => null, 'limit_use_with_user' => 1,
            'started_at' => time() - 60, 'ended_at' => time() + 86400 * 10, 'created_at' => time(), 'updated_at' => time(),
        ], $attrs));
    }

    private function order(User $user, string $period): Order
    {
        static $n = 0;
        $n++;
        return Order::create([
            'user_id' => $user->id, 'plan_id' => $this->plan->id, 'period' => $period, 'trade_no' => 'CP' . $user->id . '-' . $n,
            'total_amount' => 1000, 'status' => Order::STATUS_COMPLETED, 'type' => Order::TYPE_NEW_PURCHASE,
            'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function req(array $data): Request
    {
        return Request::create('/', 'POST', $data);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "cp-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0022-%012d', $n), 'token' => md5('cp-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'plan_id' => $this->plan->id, 'expired_at' => time() + 86400,
            'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
