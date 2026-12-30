<?php

namespace Tests\Unit\Plugins;

use App\Models\TelegramApiClaim;
use App\Services\TelegramApiClaimService;
use App\Services\TelegramGroupGuard;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Plugin\Telegram\Plugin;
use Tests\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';


class FakeApiClaimTelegramService extends TelegramService
{
    public array $sent = [];
    /** @var array<string, string> "chat:user" => status；没配的按 member */
    public array $status = [];

    public function __construct()
    {
    }

    public function sendMessage(int $chatId, string $text, string $parseMode = '', ?int $replyToMessageId = null): void
    {
        $this->sent[] = compact('chatId', 'text', 'parseMode', 'replyToMessageId');
    }

    public function getChatMember(int|string $chatId, int $userId): object
    {
        $status = $this->status["{$chatId}:{$userId}"] ?? 'member';
        return (object) ['result' => (object) ['status' => $status, 'is_member' => false]];
    }

    public function lastText(): string
    {
        return (string) (end($this->sent)['text'] ?? '');
    }
}

/**
 * 群友私聊「领取API」领内测 Key：已验证群成员一人一份，
 * Key 只私聊发；重复领取发回原来那份；池子发完有明确回复。
 */
class TelegramApiClaimTest extends TestCase
{
    use RefreshDatabase;

    private const GROUP = -4242;

    private FakeApiClaimTelegramService $fake;
    private Plugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fake = new FakeApiClaimTelegramService();
        $this->plugin = new Plugin('telegram');
        $this->plugin->setConfig([
            'api_claim_enable' => true,
            'api_claim_group_id' => (string) self::GROUP,
            'group_antiflood_enable' => false,
            'group_anti_ad_enable' => false,
            'group_keyword_enable' => false,
        ]);
        $this->plugin->setTelegramService($this->fake);
    }

    private function msg(int $fromId, string $text, bool $private = true): object
    {
        return (object) [
            'command' => $text,
            'args' => [],
            'chat_id' => $private ? $fromId : self::GROUP,
            'message_id' => 88,
            'message_type' => 'message',
            'text' => $text,
            'is_private' => $private,
            'from_id' => $fromId,
            'from_is_bot' => false,
            'is_forward' => false,
        ];
    }

    private function seedPool(int $count): void
    {
        $pool = [];
        for ($i = 1; $i <= $count; $i++) {
            $pool[] = ['api_key' => "sk-test-{$i}", 'key_name' => "beta-{$i}"];
        }
        TelegramApiClaimService::importPool($pool);
    }

    public function test_verified_member_claims_one_key_privately(): void
    {
        $this->seedPool(2);

        $this->assertTrue($this->plugin->handleApiClaim($this->msg(1001, '领取API')));

        $text = $this->fake->lastText();
        $this->assertStringContainsString('sk-test-1', $text);
        $this->assertStringContainsString('https://api-8f3k.sp1128.top/v1', $text);
        $this->assertStringContainsString('https://ccswitch.io/zh/', $text);
        $this->assertStringContainsString('推荐用 luna', $text);
        $this->assertSame(1001, $this->fake->sent[0]['chatId']);
        $this->assertSame(1001, TelegramApiClaim::where('api_key', 'sk-test-1')->value('telegram_id'));
        $this->assertSame(1, (new TelegramApiClaimService())->remaining());
    }

    public function test_repeat_claim_returns_same_key_without_consuming_pool(): void
    {
        $this->seedPool(2);
        $this->plugin->handleApiClaim($this->msg(1001, '领取API'));
        Cache::flush(); // 跳过冷却
        $this->plugin->handleApiClaim($this->msg(1001, '领取API'));

        $this->assertStringContainsString('已经领取过', $this->fake->lastText());
        $this->assertStringContainsString('sk-test-1', $this->fake->lastText());
        $this->assertSame(1, (new TelegramApiClaimService())->remaining());
        $this->assertSame(1, TelegramApiClaim::whereNotNull('telegram_id')->count());
    }

    public function test_exhausted_pool_replies_sold_out(): void
    {
        $this->seedPool(1);
        $this->plugin->handleApiClaim($this->msg(1001, '领取API'));
        $this->plugin->handleApiClaim($this->msg(1002, '领取API'));

        $this->assertStringContainsString('已经发完了', $this->fake->lastText());
        $this->assertStringNotContainsString('sk-test-', $this->fake->lastText());
    }

    public function test_non_member_and_pending_verify_are_rejected(): void
    {
        $this->seedPool(2);
        $this->fake->status[self::GROUP . ':2001'] = 'left';
        $this->plugin->handleApiClaim($this->msg(2001, '领取API'));
        $this->assertStringContainsString('只发给群成员', $this->fake->lastText());

        TelegramGroupGuard::addPendingVerify(self::GROUP, 2002);
        $this->plugin->handleApiClaim($this->msg(2002, '领取API'));
        $this->assertStringContainsString('还没完成入群验证', $this->fake->lastText());

        $this->assertSame(2, (new TelegramApiClaimService())->remaining());
    }

    public function test_group_message_only_guides_to_private_chat(): void
    {
        $this->seedPool(1);
        $this->assertTrue($this->plugin->handleApiClaim($this->msg(1001, '领取API', false)));
        $this->assertStringContainsString('私聊', $this->fake->lastText());
        $this->assertStringNotContainsString('sk-test-', $this->fake->lastText());
        $this->assertSame(1, (new TelegramApiClaimService())->remaining());
    }

    public function test_keyword_matching_is_whole_sentence(): void
    {
        $service = new TelegramApiClaimService();
        $this->assertTrue($service->matchesKeyword('领取API'));
        $this->assertTrue($service->matchesKeyword(' 领 api '));
        $this->assertTrue($service->matchesKeyword('API'));
        $this->assertFalse($service->matchesKeyword('这个API怎么用'));
        $this->assertFalse($service->matchesKeyword('优惠码'));
    }

    public function test_import_pool_is_idempotent_and_parses_json_shapes(): void
    {
        $pool = TelegramApiClaimService::poolFromJson(['pool' => [
            ['key' => 'sk-a', 'name' => 'beta-1'],
            'sk-b',
            ['api_key' => 'sk-c'],
            ['name' => 'no-key'],
        ]]);
        $this->assertCount(3, $pool);
        $this->assertSame(3, TelegramApiClaimService::importPool($pool));
        $this->assertSame(0, TelegramApiClaimService::importPool($pool));
        $this->assertSame(3, (new TelegramApiClaimService())->remaining());
    }
}
