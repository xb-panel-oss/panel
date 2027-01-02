<?php

namespace Tests\Unit\Plugins;

use App\Models\TelegramApiClaim;
use App\Services\TelegramApiClaimService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Plugin\Telegram\Plugin;
use Tests\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';


class FakeApiClaimTelegramService extends TelegramService
{
    public array $sent = [];

    public function __construct()
    {
    }

    public function sendMessage(int $chatId, string $text, string $parseMode = '', ?int $replyToMessageId = null): void
    {
        $this->sent[] = compact('chatId', 'text', 'parseMode', 'replyToMessageId');
    }
}

/**
 * 内测 API 领取已下线，机器人只回复正式上线文案；
 * 发放逻辑（一人一份、重复领取发回原来那份、池子发完返回空）还留在服务里。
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

    /** 内测领取已下线：不管私聊还是群里，都只回复正式上线文案，不再发 Key */
    public function test_claim_is_retired_and_replies_launch_notice(): void
    {
        $this->seedPool(2);

        $this->assertTrue($this->plugin->handleApiClaim($this->msg(1001, '领取API')));
        $this->assertTrue($this->plugin->handleApiClaim($this->msg(1002, '领取API', false)));
        $this->assertFalse($this->plugin->handleApiClaim($this->msg(1003, '这个API怎么用')));

        $this->assertSame([1001, self::GROUP], array_column($this->fake->sent, 'chatId'));
        $this->assertSame([null, 88], array_column($this->fake->sent, 'replyToMessageId'));
        foreach ($this->fake->sent as $sent) {
            $this->assertStringContainsString('已正式上线', $sent['text']);
            $this->assertStringNotContainsString('sk-test-', $sent['text']);
        }
        $this->assertSame(2, (new TelegramApiClaimService())->remaining());
    }

    public function test_service_gives_one_key_per_person_until_pool_is_empty(): void
    {
        $this->seedPool(1);
        $service = new TelegramApiClaimService();

        $first = $service->claim(1001);
        $this->assertSame(['sk-test-1', true], [$first['claim']->api_key, $first['created']]);
        $again = $service->claim(1001);
        $this->assertSame(['sk-test-1', false], [$again['claim']->api_key, $again['created']]);
        $this->assertNull($service->claim(1002));
        $this->assertSame(1, TelegramApiClaim::whereNotNull('telegram_id')->count());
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
