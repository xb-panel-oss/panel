<?php

namespace Tests\Unit\Services;

use App\Services\TelegramGroupGuard;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Telegram 群组守卫纯逻辑：防广告判定、关键词匹配、欢迎语、刷屏/违规计数。
 */
class TelegramGroupGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_ad_detection_links(): void
    {
        $this->assertTrue(TelegramGroupGuard::isAdMessage('便宜机场 https://example.com 来看看'));
        $this->assertTrue(TelegramGroupGuard::isAdMessage('http://example.com'));
        $this->assertTrue(TelegramGroupGuard::isAdMessage('加我频道 t.me/somechannel'));
        $this->assertTrue(TelegramGroupGuard::isAdMessage('www.example.com 免费试用'));
    }

    public function test_ad_detection_mention_and_forward(): void
    {
        $this->assertTrue(TelegramGroupGuard::isAdMessage('有需要找 @some_seller 私聊'));
        $this->assertTrue(TelegramGroupGuard::isAdMessage('@some_seller', false));
        $this->assertTrue(TelegramGroupGuard::isAdMessage('转发的一条普通文字', true));
    }

    public function test_ad_detection_allows_normal_messages(): void
    {
        $this->assertFalse(TelegramGroupGuard::isAdMessage('今天精品线路很稳'));
        $this->assertFalse(TelegramGroupGuard::isAdMessage('@StarLinkShopBot 帮我看看'));
        $this->assertFalse(TelegramGroupGuard::isAdMessage('@starlinkshopbot 在吗'));
        $this->assertFalse(TelegramGroupGuard::isAdMessage('我的邮箱是 test@example.com'));
        $this->assertFalse(TelegramGroupGuard::isAdMessage('@管理员 我的套餐到期了'));
        $this->assertFalse(TelegramGroupGuard::isAdMessage('go.sp1128.top 是商城入口对吧'));
    }

    public function test_keyword_matching(): void
    {
        $this->assertSame('price', TelegramGroupGuard::matchKeywordRule('续费多少钱')['key']);
        $this->assertSame('price', TelegramGroupGuard::matchKeywordRule('套餐价格表有吗')['key']);
        $this->assertSame('trouble', TelegramGroupGuard::matchKeywordRule('香港节点连不上')['key']);
        $this->assertSame('trouble', TelegramGroupGuard::matchKeywordRule('晚高峰好卡')['key']);
        $this->assertSame('bind', TelegramGroupGuard::matchKeywordRule('订阅链接在哪')['key']);
        $this->assertSame('bind', TelegramGroupGuard::matchKeywordRule('怎么绑定机器人')['key']);
        $this->assertSame('download', TelegramGroupGuard::matchKeywordRule('安卓客户端下载')['key']);
        $this->assertSame('download', TelegramGroupGuard::matchKeywordRule('有使用教程吗')['key']);
        $this->assertNull(TelegramGroupGuard::matchKeywordRule('今天天气不错'));
        // 陈述句顺带提到下载/客户端不触发（截图误触案例）
        $this->assertNull(TelegramGroupGuard::matchKeywordRule('有可能，我是在 github 下载的最新的 mac M 芯片的'));
    }

    public function test_price_keyword_not_triggered_by_casual_chat(): void
    {
        // 明确问价/问怎么买才回
        foreach (['多少钱一个月', '有哪些套餐', '怎么续费', '在哪买', '精品线路什么价'] as $text) {
            $this->assertSame('price', TelegramGroupGuard::matchKeywordRule($text)['key'] ?? null, $text);
        }
        // 闲聊里顺带提到套餐/续费/价格/购买，不回
        foreach ([
            '我刚续费了', '套餐快到期了', '这个价格还行', '我买的是精品套餐', '续费成功了谢谢',
            '昨天购买了年付', '同一个套餐两台设备能用吗',
        ] as $text) {
            $this->assertNull(TelegramGroupGuard::matchKeywordRule($text), $text);
        }
        // 长消息里顺带问价，不回
        $long = '昨天和朋友出去吃饭，那家店人均多少钱我都忘了，反正挺贵的，下次不去了哈哈哈';
        $this->assertNull(TelegramGroupGuard::matchKeywordRule($long));
    }

    public function test_store_link_in_copy_has_https(): void
    {
        // 裸域名在 Telegram 里会和前面中文粘成一个链接，文案必须带 https://
        $texts = [
            TelegramGroupGuard::priceText(),
            TelegramGroupGuard::helpText(),
            TelegramGroupGuard::matchKeywordRule('订阅链接在哪')['reply'],
            TelegramGroupGuard::matchKeywordRule('安卓客户端下载')['reply'],
        ];
        foreach ($texts as $text) {
            $this->assertStringContainsString('https://starlink350.com', $text);
            $this->assertStringNotContainsString('：starlink350.com', $text);
            $this->assertStringNotContainsString(' starlink350.com', $text);
        }
    }

    public function test_welcome_text_mentions_new_members(): void
    {
        $text = TelegramGroupGuard::buildWelcomeText([
            ['id' => 111, 'first_name' => '小明', 'username' => 'xiaoming'],
            ['id' => 222, 'first_name' => '', 'username' => 'noname_user'],
        ]);

        $this->assertStringContainsString('[小明](tg://user?id=111)', $text);
        $this->assertStringContainsString('[noname_user](tg://user?id=222)', $text);
        $this->assertStringContainsString('https://t.me/starLink2817', $text);
        $this->assertStringContainsString('/bind', $text);
        $this->assertStringContainsString('@StarLinkShopBot', $text);
    }

    public function test_flood_counter_triggers_on_fifth_message(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->assertFalse(TelegramGroupGuard::recordMessageAndCheckFlood(-1001, 42), "第 {$i} 条不应触发");
        }
        $this->assertTrue(TelegramGroupGuard::recordMessageAndCheckFlood(-1001, 42));
        // 触发后清零，下一条重新计数
        $this->assertFalse(TelegramGroupGuard::recordMessageAndCheckFlood(-1001, 42));
        // 其他人不受影响
        $this->assertFalse(TelegramGroupGuard::recordMessageAndCheckFlood(-1001, 43));
    }

    public function test_ad_strikes_accumulate_and_clear(): void
    {
        $this->assertSame(1, TelegramGroupGuard::recordAdStrike(-1001, 42));
        $this->assertSame(2, TelegramGroupGuard::recordAdStrike(-1001, 42));
        $this->assertSame(3, TelegramGroupGuard::recordAdStrike(-1001, 42));
        TelegramGroupGuard::clearAdStrikes(-1001, 42);
        $this->assertSame(1, TelegramGroupGuard::recordAdStrike(-1001, 42));
    }

    public function test_keyword_reply_cooldown(): void
    {
        $this->assertTrue(TelegramGroupGuard::claimKeywordReply(-1001, 42, 'price'));
        $this->assertFalse(TelegramGroupGuard::claimKeywordReply(-1001, 42, 'price'));
        // 不同规则、不同人不受冷却影响
        $this->assertTrue(TelegramGroupGuard::claimKeywordReply(-1001, 42, 'trouble'));
        $this->assertTrue(TelegramGroupGuard::claimKeywordReply(-1001, 43, 'trouble'));
        // 价格回复有全群冷却：别人刚问过，短时间内再有人问不重复发
        $this->assertFalse(TelegramGroupGuard::claimKeywordReply(-1001, 43, 'price'));
        // 其他群不受影响
        $this->assertTrue(TelegramGroupGuard::claimKeywordReply(-1002, 43, 'price'));
    }

    public function test_member_permissions_follow_chat_defaults(): void
    {
        // 群默认不允许普通成员邀请人：解禁后也不给
        $defaults = [
            'can_send_messages' => true,
            'can_send_photos' => true,
            'can_invite_users' => false,
            'can_pin_messages' => false,
            'unknown' => 'x',
        ];
        $this->assertSame([
            'can_send_messages' => true,
            'can_send_photos' => true,
            'can_invite_users' => false,
            'can_pin_messages' => false,
        ], TelegramGroupGuard::memberPermissions($defaults));
    }

    public function test_member_permissions_fallback_has_no_admin_like_rights(): void
    {
        foreach ([null, []] as $defaults) {
            $permissions = TelegramGroupGuard::memberPermissions($defaults);
            $this->assertTrue($permissions['can_send_messages']);
            $this->assertArrayNotHasKey('can_invite_users', $permissions);
            $this->assertArrayNotHasKey('can_pin_messages', $permissions);
            $this->assertArrayNotHasKey('can_change_info', $permissions);
        }
    }
}
