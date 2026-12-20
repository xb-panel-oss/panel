<?php

namespace Tests\Unit\Plugins;

use App\Models\Server;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Plugin\Telegram\Plugin;
use Tests\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';

/**
 * 记录调用的假 TelegramService，不真发任何请求。
 */
class FakeTelegramService extends TelegramService
{
    public array $sent = [];
    public array $deleted = [];
    public array $restricted = [];
    public array $muted = [];
    public array $unrestricted = [];
    public array $banned = [];
    public array $unbanned = [];
    /** @var array<int, string> userId => status */
    public array $memberStatus = [];

    public function __construct()
    {
        // 不走父类构造，避免读配置/建 HTTP 客户端
    }

    public function sendMessage(int $chatId, string $text, string $parseMode = '', ?int $replyToMessageId = null): void
    {
        $this->sent[] = compact('chatId', 'text', 'parseMode', 'replyToMessageId');
    }

    public function sendMessageForId(int $chatId, string $text, string $parseMode = ''): ?int
    {
        $replyToMessageId = null;
        $this->sent[] = compact('chatId', 'text', 'parseMode', 'replyToMessageId');
        return 9000 + count($this->sent);
    }

    public function deleteMessage(int $chatId, int $messageId): void
    {
        $this->deleted[] = compact('chatId', 'messageId');
    }

    public function restrictChatMember(int $chatId, int $userId, int $untilDate): void
    {
        $this->restricted[] = compact('chatId', 'userId', 'untilDate');
    }

    public function muteChatMember(int $chatId, int $userId): void
    {
        $this->muted[] = compact('chatId', 'userId');
    }

    public function unrestrictChatMember(int $chatId, int $userId): void
    {
        $this->unrestricted[] = compact('chatId', 'userId');
    }

    public function banChatMember(int $chatId, int $userId, ?int $untilDate = null): void
    {
        $this->banned[] = compact('chatId', 'userId', 'untilDate');
    }

    public function unbanChatMember(int $chatId, int $userId): void
    {
        $this->unbanned[] = compact('chatId', 'userId');
    }

    public function getChatMember(int|string $chatId, int $userId): object
    {
        return (object) ['result' => (object) ['status' => $this->memberStatus[$userId] ?? 'member']];
    }
}

/**
 * Telegram 群组管理五件套的插件层流程：欢迎/防广告/关键词/群命令/防刷屏。
 */
class TelegramGroupManageTest extends TestCase
{
    use RefreshDatabase;

    private FakeTelegramService $fake;
    private Plugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fake = new FakeTelegramService();
        $this->plugin = new Plugin('telegram');
        $this->plugin->setConfig([]);
        $this->plugin->setTelegramService($this->fake);
        // 只注册命令表，不走 boot() 的钩子注册，避免污染其他测试
        $method = new \ReflectionMethod($this->plugin, 'registerDefaultCommands');
        $method->setAccessible(true);
        $method->invoke($this->plugin);
    }

    private function groupMsg(array $overrides = []): object
    {
        return (object) array_merge([
            'command' => 'hello',
            'args' => [],
            'chat_id' => -1001,
            'message_id' => 500,
            'message_type' => 'message',
            'text' => 'hello',
            'is_private' => false,
            'chat_type' => 'supergroup',
            'from_id' => 42,
            'from_name' => '普通用户',
            'from_username' => 'normal_user',
            'from_is_bot' => false,
            'is_forward' => false,
            'new_chat_members' => [],
        ], $overrides);
    }

    public function test_new_member_welcome_and_service_message_deleted(): void
    {
        // 纯欢迎路径（入群验证关闭时）；验证开启的路径见 TelegramJoinVerifyTest
        $this->plugin->setConfig(['group_join_verify_enable' => false]);
        $msg = $this->groupMsg([
            'message_type' => 'new_members',
            'command' => '',
            'text' => '',
            'new_chat_members' => [
                ['id' => 111, 'first_name' => '小明', 'username' => 'xiaoming', 'is_bot' => false],
            ],
        ]);

        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        $this->assertSame([['chatId' => -1001, 'messageId' => 500]], $this->fake->deleted);
        $this->assertCount(1, $this->fake->sent);
        $this->assertStringContainsString('[小明](tg://user?id=111)', $this->fake->sent[0]['text']);
        $this->assertStringContainsString('t.me/starLink2817', $this->fake->sent[0]['text']);
    }

    public function test_ad_message_deleted_and_third_strike_mutes(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $msg = $this->groupMsg([
                'message_id' => 500 + $i,
                'command' => '便宜机场',
                'text' => '便宜机场 https://example.com',
            ]);
            $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        }

        $this->assertCount(3, $this->fake->deleted);
        $this->assertCount(1, $this->fake->restricted);
        $this->assertSame(42, $this->fake->restricted[0]['userId']);
        $this->assertGreaterThan(time() + 3500, $this->fake->restricted[0]['untilDate']);
    }

    public function test_admin_ad_message_is_allowed(): void
    {
        $this->fake->memberStatus[42] = 'administrator';
        $msg = $this->groupMsg([
            'command' => '频道',
            'text' => '频道在这里 https://t.me/starLink2817',
        ]);

        $this->plugin->handleMessage(false, [$msg]);
        $this->assertSame([], $this->fake->deleted);
        $this->assertSame([], $this->fake->restricted);
    }

    public function test_forwarded_message_deleted(): void
    {
        $msg = $this->groupMsg(['is_forward' => true, 'text' => '转发内容', 'command' => '转发内容']);
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        $this->assertCount(1, $this->fake->deleted);
    }

    public function test_keyword_reply_with_cooldown(): void
    {
        $msg = $this->groupMsg(['command' => '续费', 'text' => '续费多少钱']);
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        $this->assertCount(1, $this->fake->sent);
        $this->assertStringContainsString('28.88', $this->fake->sent[0]['text']);
        $this->assertSame(500, $this->fake->sent[0]['replyToMessageId']);

        // 冷却期内同一人再问不重复回
        $this->assertFalse($this->plugin->handleMessage(false, [$msg]));
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_keyword_not_triggered_when_replying_to_someone(): void
    {
        // 回复别人的消息是在对话，机器人不插嘴
        $msg = $this->groupMsg([
            'message_type' => 'reply_message',
            'reply_text' => '你用的什么套餐',
            'command' => '多少钱',
            'text' => '多少钱我忘了',
        ]);
        $this->assertFalse($this->plugin->handleMessage(false, [$msg]));
        $this->assertSame([], $this->fake->sent);
    }

    public function test_keyword_not_triggered_in_private_chat(): void
    {
        $msg = $this->groupMsg([
            'is_private' => true,
            'chat_type' => 'private',
            'chat_id' => 42,
            'command' => '续费',
            'text' => '续费多少钱',
        ]);
        $this->assertFalse($this->plugin->handleMessage(false, [$msg]));
        $this->assertSame([], $this->fake->sent);
    }

    public function test_flood_mutes_on_fifth_message(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $msg = $this->groupMsg(['message_id' => 600 + $i, 'command' => 'hi', 'text' => 'hi']);
            $this->plugin->handleMessage(false, [$msg]);
        }

        $this->assertCount(1, $this->fake->restricted);
        $this->assertSame(42, $this->fake->restricted[0]['userId']);
        $this->assertLessThan(time() + 400, $this->fake->restricted[0]['untilDate']);
        $this->assertStringContainsString('刷屏', $this->fake->sent[0]['text']);
    }

    public function test_group_commands_price_and_help(): void
    {
        $this->assertTrue($this->plugin->handleMessage(false, [
            $this->groupMsg(['command' => '/price', 'text' => '/price']),
        ]));
        $this->assertStringContainsString('精品线路 80G', $this->fake->sent[0]['text']);

        $this->assertTrue($this->plugin->handleMessage(false, [
            $this->groupMsg(['command' => '/help', 'text' => '/help', 'from_id' => 43]),
        ]));
        $this->assertStringContainsString('/nodes', $this->fake->sent[1]['text']);
    }

    public function test_nodes_command_counts_online_and_excludes_fake_node(): void
    {
        $base = ['type' => 'vless', 'host' => '127.0.0.1', 'port' => 443, 'server_port' => 443, 'rate' => '1', 'group_ids' => ['1']];
        Server::create(array_merge($base, ['name' => '在线节点', 'show' => 1, 'last_check_at' => time()]));
        Server::create(array_merge($base, ['name' => '离线节点', 'show' => 1, 'last_check_at' => time() - 3600]));
        Server::create(array_merge($base, ['name' => '隐藏节点', 'show' => 0, 'last_check_at' => time()]));
        // 防失联假节点 id 97 不计入
        Server::forceCreate(array_merge($base, ['id' => 97, 'name' => '防失联', 'show' => 1, 'last_check_at' => time()]));

        $this->assertTrue($this->plugin->handleMessage(false, [
            $this->groupMsg(['command' => '/nodes', 'text' => '/nodes']),
        ]));
        $this->assertStringContainsString('在线 1 / 共 2 个节点', $this->fake->sent[0]['text']);
        $this->assertStringNotContainsString('在线节点', $this->fake->sent[0]['text']);
    }

    public function test_group_features_can_be_disabled_by_config(): void
    {
        $this->plugin->setConfig([
            'group_anti_ad_enable' => false,
            'group_antiflood_enable' => false,
            'group_keyword_enable' => false,
            'group_welcome_enable' => false,
            'group_join_verify_enable' => false,
        ]);

        $ad = $this->groupMsg(['command' => 'x', 'text' => 'https://example.com']);
        $this->assertFalse($this->plugin->handleMessage(false, [$ad]));
        $this->assertSame([], $this->fake->deleted);

        $welcome = $this->groupMsg([
            'message_type' => 'new_members',
            'command' => '',
            'text' => '',
            'new_chat_members' => [['id' => 111, 'first_name' => '小明', 'username' => null, 'is_bot' => false]],
        ]);
        $this->assertFalse($this->plugin->handleMessage(false, [$welcome]));
        $this->assertSame([], $this->fake->sent);
    }

    public function test_sticker_flood_mutes_and_forwarded_photo_deleted(): void
    {
        // 贴纸/无说明图片：text 为空，也要计入防刷屏
        for ($i = 1; $i <= 5; $i++) {
            $msg = $this->groupMsg(['message_id' => 700 + $i, 'command' => '', 'text' => '']);
            $this->plugin->handleMessage(false, [$msg]);
        }
        $this->assertCount(1, $this->fake->restricted);
        $this->assertSame(42, $this->fake->restricted[0]['userId']);

        // 不带说明文字的转发图片也按广告删
        $forward = $this->groupMsg(['message_id' => 800, 'from_id' => 43, 'command' => '', 'text' => '', 'is_forward' => true]);
        $this->assertTrue($this->plugin->handleMessage(false, [$forward]));
        $this->assertContains(['chatId' => -1001, 'messageId' => 800], $this->fake->deleted);
    }

    public function test_webhook_keeps_group_non_text_and_ignores_private_non_text(): void
    {
        $controller = app(\App\Http\Controllers\V1\Guest\TelegramController::class);
        $format = new \ReflectionMethod($controller, 'formatMessage');
        $format->setAccessible(true);
        $prop = new \ReflectionProperty($controller, 'msg');
        $prop->setAccessible(true);

        $sticker = [
            'message_id' => 9,
            'from' => ['id' => 42, 'first_name' => '甲', 'is_bot' => false],
            'chat' => ['id' => -1001, 'type' => 'supergroup'],
            'sticker' => ['file_id' => 'x'],
        ];
        $format->invoke($controller, ['message' => $sticker]);
        $msg = $prop->getValue($controller);
        $this->assertNotNull($msg);
        $this->assertSame('', $msg->text);
        $this->assertSame(42, $msg->from_id);
        $this->assertSame('message', $msg->message_type);

        $prop->setValue($controller, null);
        $private = $sticker;
        $private['chat'] = ['id' => 42, 'type' => 'private'];
        $format->invoke($controller, ['message' => $private]);
        $this->assertNull($prop->getValue($controller));
    }
}
