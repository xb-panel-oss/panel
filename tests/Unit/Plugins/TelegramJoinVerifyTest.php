<?php

namespace Tests\Unit\Plugins;

use App\Models\User;
use App\Services\TelegramGroupGuard;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Plugin\Telegram\Plugin;
use Tests\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';

/**
 * 记录调用的假 TelegramService，不真发任何请求。
 */
class FakeJoinVerifyTelegramService extends TelegramService
{
    public array $sent = [];
    public array $deleted = [];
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
 * 入群验证：先禁言 + 私聊订阅链接验证 + 自动解禁；未验证一直禁言不移出，群提示 30 分钟后删除。
 */
class TelegramJoinVerifyTest extends TestCase
{
    use RefreshDatabase;

    private FakeJoinVerifyTelegramService $fake;
    private Plugin $plugin;
    private int $userSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fake = new FakeJoinVerifyTelegramService();
        $this->plugin = new Plugin('telegram');
        $this->plugin->setConfig([]);
        $this->plugin->setTelegramService($this->fake);
        $method = new \ReflectionMethod($this->plugin, 'registerDefaultCommands');
        $method->setAccessible(true);
        $method->invoke($this->plugin);
    }

    private function makeUser(array $overrides = []): User
    {
        $this->userSeq++;
        return User::create(array_merge([
            'email' => 'join-verify-' . $this->userSeq . '@example.com',
            'password' => 'password',
            'uuid' => '00000000-0000-0000-0000-' . str_pad((string) $this->userSeq, 12, '0', STR_PAD_LEFT),
            'token' => str_repeat(dechex($this->userSeq % 16), 32),
            'balance' => 0,
            'commission_balance' => 0,
            'transfer_enable' => 80 * 1024 * 1024 * 1024,
            'u' => 0,
            'd' => 0,
            'banned' => 0,
            'is_admin' => 0,
            'is_staff' => 0,
            'plan_id' => 15,
            'expired_at' => time() + 86400 * 20,
            'remind_expire' => 1,
            'remind_traffic' => 1,
            'created_at' => time(),
            'updated_at' => time(),
        ], $overrides));
    }

    private function joinMsg(int $memberId, string $name = '小明'): object
    {
        return (object) [
            'command' => '',
            'args' => [],
            'chat_id' => -1001,
            'message_id' => 500,
            'message_type' => 'new_members',
            'text' => '',
            'is_private' => false,
            'chat_type' => 'supergroup',
            'from_id' => $memberId,
            'from_name' => $name,
            'from_username' => null,
            'from_is_bot' => false,
            'is_forward' => false,
            'new_chat_members' => [
                ['id' => $memberId, 'first_name' => $name, 'username' => null, 'is_bot' => false],
            ],
        ];
    }

    private function privateMsg(int $telegramId, string $text): object
    {
        $parts = explode(' ', $text);
        return (object) [
            'command' => $parts[0],
            'args' => array_slice($parts, 1),
            'chat_id' => $telegramId,
            'message_id' => 900,
            'message_type' => 'message',
            'text' => $text,
            'is_private' => true,
            'chat_type' => 'private',
            'from_id' => $telegramId,
            'from_name' => '小明',
            'from_username' => null,
            'from_is_bot' => false,
            'is_forward' => false,
            'new_chat_members' => [],
        ];
    }

    private function subscribeUrl(User $user): string
    {
        return 'https://store.example.com/api/v1/client/subscribe?token=' . $user->token;
    }

    public function test_unbound_new_member_is_muted_and_prompted(): void
    {
        $this->assertTrue($this->plugin->handleMessage(false, [$this->joinMsg(111)]));

        $this->assertSame([['chatId' => -1001, 'userId' => 111]], $this->fake->muted);
        $this->assertSame([['chatId' => -1001, 'messageId' => 500]], $this->fake->deleted);
        // 欢迎与验证提示合并成一条
        $this->assertCount(1, $this->fake->sent);
        $this->assertStringContainsString('[小明](tg://user?id=111)', $this->fake->sent[0]['text']);
        $this->assertStringContainsString('@StarLinkShopBot', $this->fake->sent[0]['text']);
        $this->assertStringContainsString('一直保持禁言', $this->fake->sent[0]['text']);
        $this->assertStringNotContainsString('移出', $this->fake->sent[0]['text']);
        $this->assertStringContainsString('不要发到群里', $this->fake->sent[0]['text']);
        // 待验证名单已记录
        $pending = TelegramGroupGuard::pendingVerifyForUser(111);
        $this->assertCount(1, $pending);
        $this->assertSame(-1001, $pending[0]['chat_id']);
    }

    public function test_bound_available_member_joins_without_mute(): void
    {
        $this->makeUser(['telegram_id' => 222]);

        $this->assertTrue($this->plugin->handleMessage(false, [$this->joinMsg(222)]));
        $this->assertSame([], $this->fake->muted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(222));
        $this->assertCount(1, $this->fake->sent);
        $this->assertStringContainsString('欢迎', $this->fake->sent[0]['text']);
        $this->assertStringNotContainsString('禁言', $this->fake->sent[0]['text']);
    }

    public function test_admin_joins_without_mute(): void
    {
        $this->fake->memberStatus[333] = 'administrator';

        $this->assertTrue($this->plugin->handleMessage(false, [$this->joinMsg(333)]));
        $this->assertSame([], $this->fake->muted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(333));
    }

    public function test_bind_with_valid_link_unmutes_and_binds(): void
    {
        $user = $this->makeUser();
        $this->plugin->handleMessage(false, [$this->joinMsg(111)]);
        $this->fake->sent = [];

        $msg = $this->privateMsg(111, '/bind ' . $this->subscribeUrl($user));
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));

        $this->assertSame(111, (int) $user->fresh()->telegram_id);
        $this->assertSame([['chatId' => -1001, 'userId' => 111]], $this->fake->unrestricted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(111));
        $this->assertStringContainsString('验证成功', $this->fake->sent[0]['text']);
    }

    public function test_private_direct_link_is_recognized_as_verify(): void
    {
        $user = $this->makeUser();
        $this->plugin->handleMessage(false, [$this->joinMsg(111)]);
        $this->fake->sent = [];

        $msg = $this->privateMsg(111, $this->subscribeUrl($user));
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));

        $this->assertSame(111, (int) $user->fresh()->telegram_id);
        $this->assertSame([['chatId' => -1001, 'userId' => 111]], $this->fake->unrestricted);
        $this->assertStringContainsString('验证成功', $this->fake->sent[0]['text']);
    }

    public function test_invalid_link_does_not_unmute(): void
    {
        $this->plugin->handleMessage(false, [$this->joinMsg(111)]);
        $this->fake->sent = [];

        $badUrl = 'https://store.example.com/api/v1/client/subscribe?token=' . str_repeat('f', 32);
        $msg = $this->privateMsg(111, '/bind ' . $badUrl);
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));

        $this->assertSame([], $this->fake->unrestricted);
        $this->assertCount(1, TelegramGroupGuard::pendingVerifyForUser(111));
        $this->assertStringContainsString('验证失败', $this->fake->sent[0]['text']);
    }

    public function test_expired_plan_does_not_unmute_but_retry_after_renew_works(): void
    {
        $user = $this->makeUser(['expired_at' => time() - 3600]);
        $this->plugin->handleMessage(false, [$this->joinMsg(111)]);
        $this->fake->sent = [];

        $msg = $this->privateMsg(111, '/bind ' . $this->subscribeUrl($user));
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        $this->assertSame([], $this->fake->unrestricted);
        $this->assertCount(1, TelegramGroupGuard::pendingVerifyForUser(111));
        $this->assertStringContainsString('套餐已到期', $this->fake->sent[0]['text']);

        // 续费后重新发送同一链接（此时账号已绑定到自己）→ 解禁
        $user->update(['expired_at' => time() + 86400 * 30]);
        $this->fake->sent = [];
        $this->assertTrue($this->plugin->handleMessage(false, [$msg]));
        $this->assertSame([['chatId' => -1001, 'userId' => 111]], $this->fake->unrestricted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(111));
        $this->assertStringContainsString('验证成功', $this->fake->sent[0]['text']);
    }

    public function test_timeout_scan_never_kicks_and_keeps_pending(): void
    {
        TelegramGroupGuard::addPendingVerify(-1001, 777, time() - 90000, 4321);
        TelegramGroupGuard::addPendingVerify(-1001, 778, time() - 600, 4322);

        $this->assertSame(1, $this->plugin->scanExpiredJoinVerify());
        // 不踢人、不解禁，两个人都还在待验证名单里
        $this->assertSame([], $this->fake->banned);
        $this->assertSame([], $this->fake->unbanned);
        $this->assertSame([], $this->fake->unrestricted);
        $this->assertCount(1, TelegramGroupGuard::pendingVerifyForUser(777));
        $this->assertNull(TelegramGroupGuard::pendingVerifyForUser(777)[0]['prompt_message_id']);
        $this->assertSame(4322, TelegramGroupGuard::pendingVerifyForUser(778)[0]['prompt_message_id']);

        // 再扫一次不重复删
        $this->fake->deleted = [];
        $this->assertSame(0, $this->plugin->scanExpiredJoinVerify());
        $this->assertSame([], $this->fake->deleted);
    }

    public function test_verify_long_after_join_still_unmutes(): void
    {
        $user = $this->makeUser();
        TelegramGroupGuard::addPendingVerify(-1001, 111, time() - 5 * 86400, 4321);
        $this->plugin->scanExpiredJoinVerify();

        $this->plugin->handleMessage(false, [$this->privateMsg(111, $this->subscribeUrl($user))]);
        $this->assertSame([['chatId' => -1001, 'userId' => 111]], $this->fake->unrestricted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(111));
    }

    public function test_verify_disabled_falls_back_to_plain_welcome(): void
    {
        $this->plugin->setConfig(['group_join_verify_enable' => false]);

        $this->assertTrue($this->plugin->handleMessage(false, [$this->joinMsg(111)]));
        $this->assertSame([], $this->fake->muted);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(111));
        $this->assertCount(1, $this->fake->sent);
        $this->assertStringContainsString('欢迎', $this->fake->sent[0]['text']);
        $this->assertStringNotContainsString('禁言', $this->fake->sent[0]['text']);
    }

    public function test_extract_subscribe_token_formats(): void
    {
        $token = str_repeat('a', 32);
        $this->assertSame($token, TelegramGroupGuard::extractSubscribeToken(
            'https://store.example.com/api/v1/client/subscribe?token=' . $token
        ));
        $this->assertSame($token, TelegramGroupGuard::extractSubscribeToken(
            'https://store.example.com/subscribe/' . $token
        ));
        $this->assertSame($token, TelegramGroupGuard::extractSubscribeToken($token));
        $this->assertNull(TelegramGroupGuard::extractSubscribeToken('你好，我的订阅链接丢了'));
        $this->assertNull(TelegramGroupGuard::extractSubscribeToken('https://example.com/some/page'));
    }

    public function test_prompt_deleted_after_verify(): void
    {
        $user = $this->makeUser();
        $this->plugin->handleMessage(false, [$this->joinMsg(111)]);
        $this->assertSame(9001, TelegramGroupGuard::pendingVerifyForUser(111)[0]['prompt_message_id']);
        $this->fake->deleted = [];

        $this->plugin->handleMessage(false, [$this->privateMsg(111, $this->subscribeUrl($user))]);
        $this->assertSame([['chatId' => -1001, 'messageId' => 9001]], $this->fake->deleted);
    }

    public function test_shared_prompt_kept_until_last_member_done(): void
    {
        $first = $this->makeUser();
        $second = $this->makeUser();
        $msg = $this->joinMsg(111);
        $msg->new_chat_members[] = ['id' => 112, 'first_name' => '小红', 'username' => null, 'is_bot' => false];
        $this->plugin->handleMessage(false, [$msg]);
        $this->fake->deleted = [];

        // 第一个人验证完，提示里还 @ 着第二个人，先不删
        $this->plugin->handleMessage(false, [$this->privateMsg(111, $this->subscribeUrl($first))]);
        $this->assertSame([], $this->fake->deleted);

        $this->plugin->handleMessage(false, [$this->privateMsg(112, $this->subscribeUrl($second))]);
        $this->assertSame([['chatId' => -1001, 'messageId' => 9001]], $this->fake->deleted);
    }

    public function test_prompt_deleted_after_timeout(): void
    {
        TelegramGroupGuard::addPendingVerify(-1001, 777, time() - 90000, 4321);

        $this->assertSame(1, $this->plugin->scanExpiredJoinVerify());
        $this->assertSame([['chatId' => -1001, 'messageId' => 4321]], $this->fake->deleted);
    }

    public function test_shared_prompt_kept_while_someone_still_within_24h(): void
    {
        // 同一条提示 @ 了两个人，一个已过 30 分钟，另一个刚进群：先不删
        TelegramGroupGuard::addPendingVerify(-1001, 777, time() - 90000, 4321);
        TelegramGroupGuard::addPendingVerify(-1001, 778, time() - 60, 4321);

        $this->assertSame(0, $this->plugin->scanExpiredJoinVerify());
        $this->assertSame([], $this->fake->deleted);
    }

    public function test_prompt_send_failure_still_records_pending(): void
    {
        $failing = new class extends FakeJoinVerifyTelegramService {
            public function sendMessageForId(int $chatId, string $text, string $parseMode = ''): ?int
            {
                throw new \RuntimeException('network');
            }
        };
        $this->plugin->setTelegramService($failing);

        $this->assertTrue($this->plugin->handleMessage(false, [$this->joinMsg(111)]));
        $pending = TelegramGroupGuard::pendingVerifyForUser(111);
        $this->assertCount(1, $pending);
        $this->assertNull($pending[0]['prompt_message_id']);
    }
}
