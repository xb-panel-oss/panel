<?php

namespace Tests\Unit\Plugins;

use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\TelegramCouponClaim;
use App\Models\User;
use App\Services\CouponService;
use App\Services\TelegramCouponService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Plugin\Telegram\Plugin;
use Tests\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';

class FakeCouponPromoTelegramService extends TelegramService
{
    public array $sent = [];
    /** @var array<string, string> "chat:user" => status；没配的按 member */
    public array $status = [];
    public bool $failMember = false;

    public function __construct()
    {
    }

    public function sendMessage(int $chatId, string $text, string $parseMode = '', ?int $replyToMessageId = null): void
    {
        $this->sent[] = compact('chatId', 'text', 'parseMode', 'replyToMessageId');
    }

    public function getChatMember(int|string $chatId, int $userId): object
    {
        if ($this->failMember) {
            throw new ApiException('Telegram API 错误: member list is inaccessible');
        }
        $status = $this->status["{$chatId}:{$userId}"] ?? 'member';
        $isMember = $status === 'restricted_member';
        return (object) ['result' => (object) [
            'status' => $isMember ? 'restricted' : $status,
            'is_member' => $isMember,
        ]];
    }

    public function lastText(): string
    {
        return (string) (end($this->sent)['text'] ?? '');
    }
}

/**
 * 群里发「优惠码」领专属 8 折码：需绑定 + 关注频道，码只有本人能用，每账号/每 Telegram 一次。
 */
class TelegramCouponPromoTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = -4242;

    private FakeCouponPromoTelegramService $fake;
    private Plugin $plugin;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fake = new FakeCouponPromoTelegramService();
        $this->plugin = new Plugin('telegram');
        $this->plugin->setConfig([
            'coupon_promo_enable' => true,
            'coupon_promo_group_id' => (string) self::GROUP,
            // 测试里关掉群守卫和关键词，只测领码
            'group_antiflood_enable' => false,
            'group_anti_ad_enable' => false,
            'group_keyword_enable' => false,
        ]);
        $this->plugin->setTelegramService($this->fake);
    }

    private function makeUser(?int $telegramId, array $overrides = []): User
    {
        $this->seq++;
        return User::create(array_merge([
            'email' => 'promo-' . $this->seq . '@example.com',
            'password' => 'password',
            'uuid' => '00000000-0000-0000-0000-' . str_pad((string) $this->seq, 12, '0', STR_PAD_LEFT),
            'token' => str_repeat(dechex($this->seq % 16), 32),
            'balance' => 0,
            'commission_balance' => 0,
            'transfer_enable' => 0,
            'u' => 0,
            'd' => 0,
            'banned' => 0,
            'is_admin' => 0,
            'is_staff' => 0,
            'telegram_id' => $telegramId,
            'created_at' => time(),
            'updated_at' => time(),
        ], $overrides));
    }

    private function msg(int $fromId, string $text, bool $private = false, int $chatId = self::GROUP): object
    {
        return (object) [
            'command' => $text,
            'args' => [],
            'chat_id' => $private ? $fromId : $chatId,
            'message_id' => 77,
            'message_type' => 'message',
            'text' => $text,
            'is_private' => $private,
            'from_id' => $fromId,
            'from_is_bot' => false,
            'is_forward' => false,
        ];
    }

    private function send(object $msg): bool
    {
        Cache::flush(); // 冷却不影响多步测试
        return $this->plugin->handleCouponPromo($msg);
    }

    public function test_keyword_matching(): void
    {
        $svc = new TelegramCouponService();
        $this->assertTrue($svc->matchesKeyword('优惠码'));
        $this->assertTrue($svc->matchesKeyword(' 优惠码！'));
        $this->assertTrue($svc->matchesKeyword('领优惠码'));
        $this->assertFalse($svc->matchesKeyword('优惠码怎么用'));
        $this->assertFalse($svc->matchesKeyword('我上次的优惠码过期了'));
        $this->assertSame('8 折', $svc->discountLabel());
        $this->assertSame('8.5 折', (new TelegramCouponService(['coupon_promo_percent' => '15']))->discountLabel());
        $this->assertSame('@starLink2817', $svc->channelChat());
        $this->assertSame('@abc_d', (new TelegramCouponService(['coupon_promo_channel' => 'https://t.me/abc_d']))->channelChat());
    }

    public function test_disabled_does_nothing(): void
    {
        $this->plugin->setConfig(['coupon_promo_enable' => false]);
        $this->makeUser(501);
        $this->assertFalse($this->send($this->msg(501, '优惠码')));
        $this->assertSame([], $this->fake->sent);
    }

    public function test_unbound_user_is_told_to_bind(): void
    {
        $this->assertTrue($this->send($this->msg(502, '优惠码')));
        $this->assertStringContainsString('/bind', $this->fake->lastText());
        $this->assertSame(0, TelegramCouponClaim::count());
    }

    public function test_must_follow_channel(): void
    {
        $this->makeUser(503);
        $this->fake->status['@starLink2817:503'] = 'left';
        $this->send($this->msg(503, '优惠码'));
        $this->assertStringContainsString('关注我们的频道', $this->fake->lastText());
        $this->assertSame(0, Coupon::count());
    }

    public function test_channel_check_failure_does_not_issue(): void
    {
        $this->makeUser(504);
        $this->fake->failMember = true;
        $this->send($this->msg(504, '优惠码'));
        $this->assertStringContainsString('暂时无法确认', $this->fake->lastText());
        $this->assertSame(0, Coupon::count());
    }

    public function test_group_claim_issues_exclusive_coupon_once(): void
    {
        $user = $this->makeUser(505);
        $this->send($this->msg(505, '优惠码'));

        $claim = TelegramCouponClaim::first();
        $this->assertNotNull($claim);
        $coupon = Coupon::find($claim->coupon_id);
        $this->assertSame($user->id, (int) $coupon->only_user_id);
        $this->assertNull($coupon->user_id);
        $this->assertSame(2, (int) $coupon->type);
        $this->assertSame(20, (int) $coupon->value);
        $this->assertSame(1, (int) $coupon->limit_use);
        $this->assertEqualsWithDelta(time() + 7 * 86400, (int) $coupon->ended_at, 5);

        $last = end($this->fake->sent);
        $this->assertSame(self::GROUP, $last['chatId']);
        $this->assertSame(77, $last['replyToMessageId']);
        $this->assertSame('markdown', $last['parseMode']);
        $this->assertStringContainsString($coupon->code, $last['text']);
        $this->assertStringContainsString('8 折', $last['text']);

        // 再发一次：不新建，回原来那张
        $this->send($this->msg(505, '优惠码'));
        $this->assertSame(1, Coupon::count());
        $this->assertStringContainsString('已经领过', $this->fake->lastText());
        $this->assertStringContainsString($coupon->code, $this->fake->lastText());
    }

    public function test_other_group_is_ignored(): void
    {
        $this->makeUser(506);
        $this->assertFalse($this->send($this->msg(506, '优惠码', false, -4343)));
        $this->assertSame(0, Coupon::count());
    }

    public function test_cooldown_ignores_rapid_repeats(): void
    {
        $this->makeUser(507);
        Cache::flush();
        $this->plugin->handleCouponPromo($this->msg(507, '优惠码'));
        $count = count($this->fake->sent);
        $this->assertTrue($this->plugin->handleCouponPromo($this->msg(507, '优惠码')));
        $this->assertCount($count, $this->fake->sent);
    }

    public function test_private_claim_requires_group_membership_and_allows_muted_members(): void
    {
        $this->makeUser(508);
        $this->fake->status[self::GROUP . ':508'] = 'left';
        $this->send($this->msg(508, '优惠码', true));
        $this->assertStringContainsString('先加入我们的用户群', $this->fake->lastText());
        $this->assertSame(0, Coupon::count());

        // 入群待验证被禁言：restricted 但 is_member，算在群里
        $this->fake->status[self::GROUP . ':508'] = 'restricted_member';
        $this->send($this->msg(508, '优惠码', true));
        $this->assertSame(1, Coupon::count());
        $last = end($this->fake->sent);
        $this->assertSame(508, $last['chatId']);
        $this->assertNull($last['replyToMessageId']);
    }

    public function test_same_telegram_cannot_claim_again_for_another_account(): void
    {
        $first = $this->makeUser(509);
        $this->send($this->msg(509, '优惠码'));
        $this->assertSame(1, Coupon::count());

        // 解绑后绑到另一个账号再来领
        $first->update(['telegram_id' => null]);
        $this->makeUser(509);
        $this->send($this->msg(509, '优惠码'));
        $this->assertSame(1, Coupon::count());
        $this->assertStringContainsString('每个 Telegram 限领一次', $this->fake->lastText());
    }

    public function test_exclusive_coupon_rejects_other_users(): void
    {
        $owner = $this->makeUser(510);
        $other = $this->makeUser(null);
        $this->send($this->msg(510, '优惠码'));
        $code = TelegramCouponClaim::first()->code;

        $svc = new CouponService($code);
        $svc->setUserId($owner->id);
        $svc->check();

        $svc = new CouponService($code);
        $svc->setUserId($other->id);
        try {
            $svc->check();
            $this->fail('别人用专属码应当失败');
        } catch (ApiException $e) {
            $this->assertStringContainsString('专属优惠码', $e->getMessage());
        }
    }

    public function test_start_deep_link_claims_in_private_for_muted_member(): void
    {
        $this->makeUser(511);
        // 入群待验证被禁言
        $this->fake->status[self::GROUP . ':511'] = 'restricted_member';
        $msg = $this->msg(511, '/start coupon', true);
        $msg->command = '/start';
        $msg->args = ['coupon'];
        Cache::flush();
        $this->plugin->handleStartCommand($msg);
        $this->assertSame(1, Coupon::count());
        $this->assertStringContainsString(TelegramCouponClaim::first()->code, $this->fake->lastText());
    }

    public function test_bind_without_plan_suggests_coupon(): void
    {
        $user = $this->makeUser(null, ['plan_id' => null]);
        $msg = $this->msg(512, '/bind https://example.com/s/' . $user->token, true);
        $method = new \ReflectionMethod($this->plugin, 'verifyAndBind');
        $method->setAccessible(true);
        $method->invoke($this->plugin, $msg, $user->token);
        $this->assertSame(512, (int) $user->fresh()->telegram_id);
        $this->assertStringContainsString('验证未通过', $this->fake->lastText());
        $this->assertStringContainsString('发送「优惠码」给我', $this->fake->lastText());
    }

    public function test_join_text_mentions_private_coupon(): void
    {
        $text = \App\Services\TelegramGroupGuard::buildJoinText([], [['id' => 9, 'first_name' => 'A']], '🎁 领码提示');
        $this->assertStringEndsWith('🎁 领码提示', $text);
        $plain = \App\Services\TelegramGroupGuard::buildJoinText([], [['id' => 9, 'first_name' => 'A']]);
        $this->assertStringNotContainsString('领码提示', $plain);
    }
}
