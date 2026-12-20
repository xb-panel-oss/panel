<?php

namespace Tests\Unit\Plugins;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Plugin\Telegram\Plugin;
use Tests\TestCase;
use Tests\Unit\Services\RecordingTelegramService;
use Tests\Unit\Services\TelegramGroupTestSupport;

require_once dirname(__DIR__, 3) . '/plugins-core/Telegram/Plugin.php';

/**
 * 插件层路由：群管命令、违禁词、服务消息、按钮回调都能走到对应处理。
 */
class TelegramGroupPluginTest extends TestCase
{
    use RefreshDatabase;
    use TelegramGroupTestSupport;

    private Plugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->tg = new RecordingTelegramService();
        $this->tg->memberStatus[1] = 'administrator';
        $this->plugin = new Plugin('telegram');
        $this->plugin->setConfig(['group_banned_words' => '代充']);
        $this->plugin->setTelegramService($this->tg);
        $method = new \ReflectionMethod($this->plugin, 'registerDefaultCommands');
        $method->setAccessible(true);
        $method->invoke($this->plugin);
    }

    private function handle(object $msg): bool
    {
        return $this->plugin->handleMessage(false, [$msg]);
    }

    public function test_admin_warn_via_reply(): void
    {
        $this->assertTrue($this->handle($this->command('/warn 刷屏', [
            'from_id' => 1, 'message_type' => 'reply_message', 'reply_text' => '广告',
            'reply_to_message_id' => 555, 'reply_to_from_id' => 42, 'reply_to_from_name' => '小明',
        ])));
        $this->assertSame(1, DB::table('v2_telegram_warn')->where('telegram_id', 42)->count());
        $this->assertStringContainsString('1/3', $this->tg->lastText());
    }

    public function test_banned_word_deleted_before_keyword_reply(): void
    {
        $this->assertTrue($this->handle($this->groupMsg(['text' => '代充多少钱', 'command' => '代充多少钱'])));
        $this->assertSame(500, $this->tg->callsOf('deleteMessage')[0]['message_id']);
        $this->assertStringNotContainsString('套餐', $this->tg->lastText());
    }

    public function test_service_message_deleted_and_not_guarded(): void
    {
        $this->assertTrue($this->handle($this->groupMsg(['service_type' => 'pinned_message', 'text' => '', 'command' => ''])));
        $this->assertCount(1, $this->tg->callsOf('deleteMessage'));
        $this->assertSame([], $this->tg->callsOf('sendMessage'));
    }

    public function test_red_packet_command_and_callback(): void
    {
        $this->handle($this->command('/hongbao 10M 2 恭喜', ['from_id' => 1, 'message_id' => 601]));
        $this->assertContains(601, array_column($this->tg->callsOf('deleteMessage'), 'message_id'), '命令消息删掉');
        $id = (int) DB::table('v2_telegram_red_packet')->value('id');

        $this->makeUser(['telegram_id' => 42]);
        $this->assertTrue($this->handle($this->tap("rp:{$id}", 42)));
        $this->assertStringContainsString('抢到', $this->tg->callsOf('answerCallbackQuery')[0]['text']);
    }

    public function test_unknown_callback_is_answered(): void
    {
        $this->assertTrue($this->handle($this->tap('old:1', 42)));
        $this->assertStringContainsString('失效', $this->tg->callsOf('answerCallbackQuery')[0]['text']);
    }

    public function test_keyword_not_triggered_when_replying_without_text(): void
    {
        $this->assertFalse($this->handle($this->groupMsg([
            'text' => '多少钱', 'command' => '多少钱', 'reply_to_from_id' => 43, 'reply_to_message_id' => 9,
        ])));
    }

    public function test_activity_recorded_for_normal_message(): void
    {
        $this->handle($this->groupMsg(['text' => '大家晚上好', 'command' => '大家晚上好']));
        $this->assertSame(1, (int) DB::table('v2_telegram_member')->where('telegram_id', 42)->value('week_count'));
    }

    public function test_webhook_parses_reply_service_and_callback(): void
    {
        $controller = app(\App\Http\Controllers\V1\Guest\TelegramController::class);
        $prop = new \ReflectionProperty($controller, 'msg');
        $prop->setAccessible(true);
        $format = new \ReflectionMethod($controller, 'formatMessage');
        $format->setAccessible(true);
        $formatCallback = new \ReflectionMethod($controller, 'formatCallbackQuery');
        $formatCallback->setAccessible(true);

        $format->invoke($controller, ['message' => [
            'message_id' => 10,
            'from' => ['id' => 1, 'first_name' => '管理员'],
            'chat' => ['id' => -1001, 'type' => 'supergroup'],
            'text' => '/warn 广告',
            'reply_to_message' => ['message_id' => 9, 'from' => ['id' => 42, 'first_name' => '小', 'last_name' => '明'], 'photo' => []],
        ]]);
        $msg = $prop->getValue($controller);
        $this->assertSame(42, $msg->reply_to_from_id);
        $this->assertSame(9, $msg->reply_to_message_id);
        $this->assertSame('小 明', $msg->reply_to_from_name);
        $this->assertSame('message', $msg->message_type, '被回复的是图片时仍按普通消息走');

        $prop->setValue($controller, null);
        $format->invoke($controller, ['message' => [
            'message_id' => 11,
            'from' => ['id' => 42, 'first_name' => '甲'],
            'chat' => ['id' => -1001, 'type' => 'supergroup'],
            'left_chat_member' => ['id' => 42],
        ]]);
        $this->assertSame('left_chat_member', $prop->getValue($controller)->service_type);

        $prop->setValue($controller, null);
        $formatCallback->invoke($controller, ['callback_query' => [
            'id' => 'abc',
            'from' => ['id' => 42, 'first_name' => '甲'],
            'message' => ['message_id' => 12, 'chat' => ['id' => -1001, 'type' => 'supergroup']],
            'data' => 'rp:5',
        ]]);
        $msg = $prop->getValue($controller);
        $this->assertSame('callback_query', $msg->message_type);
        $this->assertSame('rp:5', $msg->callback_data);
        $this->assertSame(-1001, $msg->chat_id);
        $this->assertFalse($msg->is_private);
    }

    public function test_schedule_registers_all_closure_tasks(): void
    {
        $schedule = new \Illuminate\Console\Scheduling\Schedule();
        $this->plugin->schedule($schedule);
        $names = array_map(fn($e) => $e->description, $schedule->events());
        foreach (['telegram-join-verify-scan', 'telegram-group-ticks', 'telegram-group-expire'] as $name) {
            $this->assertContains($name, $names);
        }
    }
}
