<?php

namespace Tests\Unit\Services;

use App\Services\TelegramGroupAdmin;
use App\Services\TelegramGroupGuard;
use App\Services\TelegramGroupKit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramGroupAdminTest extends TestCase
{
    use RefreshDatabase;
    use TelegramGroupTestSupport;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->tg = new RecordingTelegramService();
    }

    private function admin(array $config = []): TelegramGroupAdmin
    {
        return new TelegramGroupAdmin($this->tg, $config, $this->isAdminFn());
    }

    private function replyCmd(string $text, int $fromId = 1, int $targetId = 42): object
    {
        return $this->command($text, [
            'from_id' => $fromId, 'from_name' => '管理员', 'message_id' => 600,
            'reply_to_message_id' => 555, 'reply_to_from_id' => $targetId, 'reply_to_from_name' => '小明', 'reply_to_is_bot' => false,
            'reply_to_text' => '买号私聊我',
        ]);
    }

    public function test_parse_helpers(): void
    {
        $this->assertSame(1800, TelegramGroupKit::parseDuration('30m'));
        $this->assertSame(7200, TelegramGroupKit::parseDuration('2h'));
        $this->assertSame(86400, TelegramGroupKit::parseDuration('1d'));
        $this->assertSame(600, TelegramGroupKit::parseDuration('10'));
        $this->assertNull(TelegramGroupKit::parseDuration('abc'));
        $this->assertSame(10240, TelegramGroupKit::parseTrafficMb('10G'));
        $this->assertSame(1536, TelegramGroupKit::parseTrafficMb('1.5GB'));
        $this->assertSame(500, TelegramGroupKit::parseTrafficMb('500M'));
        $this->assertSame(500, TelegramGroupKit::parseYuanCents('5元'));
        $this->assertSame(550, TelegramGroupKit::parseYuanCents('¥5.5'));
        $this->assertNull(TelegramGroupKit::parseYuanCents('5'));
        $this->assertSame('https://t.me/c/123456/77', TelegramGroupKit::messageLink(-100123456, 77));
    }

    public function test_non_admin_command_is_deleted_silently(): void
    {
        $this->assertTrue($this->admin()->handleAdminCommand($this->replyCmd('/ban', 42, 43)));
        $this->assertSame([['chat_id' => -1001, 'message_id' => 600]], $this->tg->callsOf('deleteMessage'));
        $this->assertSame([], $this->tg->callsOf('banChatMember'));
        $this->assertSame([], $this->tg->callsOf('sendMessage'));
    }

    public function test_mute_with_duration_and_reason(): void
    {
        $before = time();
        $this->admin()->handleAdminCommand($this->replyCmd('/mute 2h 刷广告'));
        $restrict = $this->tg->callsOf('restrictChatMember')[0];
        $this->assertSame(42, $restrict['user_id']);
        $this->assertGreaterThanOrEqual($before + 7200, $restrict['until_date']);
        $this->assertStringContainsString('2 小时', $this->tg->lastText());
        $this->assertStringContainsString('刷广告', $this->tg->lastText());
    }

    public function test_cannot_act_on_admin(): void
    {
        $this->admins = [1, 42];
        $this->admin()->handleAdminCommand($this->replyCmd('/kick'));
        $this->assertSame([], $this->tg->callsOf('banChatMember'));
        $this->assertStringContainsString('不能对管理员', $this->tg->lastText());
    }

    public function test_warn_limit_mutes_and_resets(): void
    {
        $admin = $this->admin(['group_warn_limit' => '2', 'group_warn_mute' => '1d']);
        $admin->handleAdminCommand($this->replyCmd('/warn 第一次'));
        $this->assertStringContainsString('1/2', $this->tg->lastText());
        $this->assertSame([], $this->tg->callsOf('restrictChatMember'));

        $admin->handleAdminCommand($this->replyCmd('/warn 第二次'));
        $this->assertCount(1, $this->tg->callsOf('restrictChatMember'));
        $this->assertStringContainsString('1 天', $this->tg->lastText());
        $this->assertSame(0, $admin->warnCount(-1001, 42));
    }

    public function test_ban_deletes_replied_message_and_unban_by_id(): void
    {
        $admin = $this->admin();
        $admin->handleAdminCommand($this->replyCmd('/ban'));
        $this->assertCount(1, $this->tg->callsOf('banChatMember'));
        $this->assertContains(555, array_column($this->tg->callsOf('deleteMessage'), 'message_id'));

        $admin->handleAdminCommand($this->command('/unban 987654321', ['from_id' => 1]));
        $this->assertSame(987654321, $this->tg->callsOf('unbanChatMember')[0]['user_id']);
    }

    public function test_banned_words_delete_and_warn(): void
    {
        $admin = $this->admin(['group_banned_words' => "代充\n便宜 出号, 某某机场"]);
        $this->assertSame('便宜出号', $admin->matchBannedWord('便-宜 出 号 了'));
        $this->assertNull($admin->matchBannedWord('今天线路挺稳'));

        $this->assertTrue($admin->checkBannedWords($this->groupMsg(['text' => '需要代充的找我'])));
        $this->assertSame(500, $this->tg->callsOf('deleteMessage')[0]['message_id']);
        $this->assertSame(1, $admin->warnCount(-1001, 42));

        // 管理员不受限制
        $this->assertFalse($admin->checkBannedWords($this->groupMsg(['text' => '代充是骗子', 'from_id' => 1])));
        // 没配置词表不检查
        $this->assertFalse($this->admin()->checkBannedWords($this->groupMsg(['text' => '代充'])));
    }

    public function test_report_notifies_admins_and_auto_deletes_at_threshold(): void
    {
        Queue::fake();
        $this->makeUser(['is_admin' => 1, 'telegram_id' => 1]);
        $admin = $this->admin(['group_report_threshold' => '2']);
        $report = fn(int $from) => $admin->handleReport($this->command('/report', [
            'from_id' => $from, 'from_name' => '举报人', 'message_id' => 700 + $from,
            'reply_to_message_id' => 555, 'reply_to_from_id' => 99, 'reply_to_from_name' => '广告号', 'reply_to_text' => '加我 V 买便宜号',
        ]));
        $this->assertTrue($report(42));
        Queue::assertPushed(\App\Jobs\SendTelegramJob::class, 1);
        $this->assertNotContains(555, array_column($this->tg->callsOf('deleteMessage'), 'message_id'));
        $this->assertStringContainsString('已通知管理员', $this->tg->lastText());

        // 同一人重复举报不算
        Cache::forget('tg_report_cd:-1001:42');
        $report(42);
        $this->assertNotContains(555, array_column($this->tg->callsOf('deleteMessage'), 'message_id'));

        $report(43);
        $this->assertContains(555, array_column($this->tg->callsOf('deleteMessage'), 'message_id'));
        $this->assertStringContainsString('2 人举报', $this->tg->lastText());
    }

    public function test_service_message_cleanup(): void
    {
        $msg = $this->groupMsg(['service_type' => 'left_chat_member', 'text' => '']);
        $this->assertTrue($this->admin()->handleServiceMessage($msg));
        $this->assertCount(1, $this->tg->callsOf('deleteMessage'));

        $this->tg->calls = [];
        $this->assertTrue($this->admin(['group_clean_service_enable' => false])->handleServiceMessage($msg));
        $this->assertSame([], $this->tg->callsOf('deleteMessage'));
    }

    public function test_night_window_wraps_midnight(): void
    {
        $this->assertTrue(TelegramGroupAdmin::inWindow(23 * 60 + 30, 23 * 60, 7 * 60));
        $this->assertTrue(TelegramGroupAdmin::inWindow(3 * 60, 23 * 60, 7 * 60));
        $this->assertFalse(TelegramGroupAdmin::inWindow(12 * 60, 23 * 60, 7 * 60));
        $this->assertTrue(TelegramGroupAdmin::inWindow(90, 60, 420));
        $this->assertFalse(TelegramGroupAdmin::inWindow(420, 60, 420));
    }

    public function test_night_mode_switches_on_and_restores_day_permissions(): void
    {
        $admin = $this->admin([
            'group_main_chat_id' => '-1001', 'group_night_enable' => true,
            'group_night_start' => '01:00', 'group_night_end' => '07:00', 'group_night_mode' => 'text',
        ]);
        $night = strtotime('2026-12-20 02:00:00');
        $this->assertSame('on', $admin->runNightMode($night));
        $set = json_decode($this->tg->callsOf('setChatPermissions')[0]['permissions'], true);
        $this->assertTrue($set['can_send_messages']);
        $this->assertFalse($set['can_send_photos']);
        $this->assertFalse($set['can_invite_users'], '白天就没给的权限晚上也不给');
        $this->assertNull($admin->runNightMode($night + 60), '已经开了不重复切换');

        // 夜间解禁某人时按白天权限给（否则解禁后一直发不了图）
        $this->tg->unrestrictChatMember(-1001, 42);
        $unrestrict = json_decode($this->tg->callsOf('restrictChatMember')[0]['permissions'], true);
        $this->assertTrue($unrestrict['can_send_photos']);

        $this->assertSame('off', $admin->runNightMode(strtotime('2026-12-20 07:00:00')));
        $restored = json_decode($this->tg->callsOf('setChatPermissions')[1]['permissions'], true);
        $this->assertTrue($restored['can_send_photos']);
        $this->assertStringContainsString('夜间模式结束', $this->tg->lastText());
    }

    public function test_night_mode_needs_main_group(): void
    {
        $admin = $this->admin(['group_night_enable' => true]);
        $this->assertNull($admin->runNightMode(strtotime('2026-12-20 02:00:00')));
        $this->assertSame([], $this->tg->calls);
    }

    public function test_scheduled_messages_send_once_pin_and_replace_previous(): void
    {
        $admin = $this->admin([
            'group_main_chat_id' => '-1001',
            'group_schedule_messages' => "09:00 | 置顶 | 群规\\n1. 不发广告\n21:30 | 晚安\nbad line",
        ]);
        $items = $admin->scheduledMessages();
        $this->assertCount(2, $items);
        $this->assertTrue($items[0]['pin']);
        $this->assertSame("群规\n1. 不发广告", $items[0]['text']);

        $this->assertSame(0, $admin->runScheduledMessages(strtotime('2026-12-20 08:59:00')));
        $this->assertSame(1, $admin->runScheduledMessages(strtotime('2026-12-20 09:02:00')));
        $this->assertSame(0, $admin->runScheduledMessages(strtotime('2026-12-20 09:03:00')), '当天不重复发');
        $this->assertCount(1, $this->tg->callsOf('pinChatMessage'));

        // 第二天发新的，删掉昨天那条
        $firstId = $this->tg->callsOf('pinChatMessage')[0]['message_id'];
        $this->assertSame(1, $admin->runScheduledMessages(strtotime('2026-12-21 09:00:00')));
        $this->assertContains($firstId, array_column($this->tg->callsOf('deleteMessage'), 'message_id'));
    }

    public function test_expired_member_reminded_then_muted_then_restored_after_renew(): void
    {
        Queue::fake();
        $now = time();
        $user = $this->makeUser(['telegram_id' => 4242, 'expired_at' => $now - 3600]);
        $this->makeUser(['telegram_id' => 4343, 'expired_at' => $now - 3600]);
        $this->tg->memberStatus[4343] = 'left';
        $admin = $this->admin(['group_main_chat_id' => '-1001', 'group_expire_enable' => true, 'group_expire_grace_days' => '3']);

        $stats = $admin->runExpiredMembers($now);
        $this->assertSame(1, $stats['reminded'], '不在群里的人不提醒');
        Queue::assertPushed(\App\Jobs\SendTelegramJob::class, 1);
        $this->assertSame(0, $admin->runExpiredMembers($now + 3600)['reminded'], '同一次到期只提醒一次');

        // 宽限期过了 → 禁言，并进入待验证名单（续费后发订阅链接可马上解禁）
        $stats = $admin->runExpiredMembers($now + 4 * 86400);
        $this->assertSame(1, $stats['acted']);
        $this->assertSame(4242, $this->tg->callsOf('restrictChatMember')[0]['user_id']);
        $this->assertCount(1, TelegramGroupGuard::pendingVerifyForUser(4242));
        $this->assertSame(0, $admin->runExpiredMembers($now + 5 * 86400)['acted'], '已禁言不重复处理');

        // 续费 → 自动解禁、清记录
        $user->update(['expired_at' => $now + 30 * 86400]);
        $stats = $admin->runExpiredMembers($now + 5 * 86400 + 60);
        $this->assertSame(1, $stats['restored']);
        $this->assertSame([], TelegramGroupGuard::pendingVerifyForUser(4242));
        $this->assertSame(0, DB::table('v2_telegram_expire_action')->count());
    }

    public function test_expired_member_disabled_does_nothing(): void
    {
        Queue::fake();
        $this->makeUser(['telegram_id' => 4242, 'expired_at' => time() - 10 * 86400]);
        $stats = $this->admin(['group_main_chat_id' => '-1001'])->runExpiredMembers();
        $this->assertSame(['reminded' => 0, 'acted' => 0, 'restored' => 0], $stats);
        Queue::assertNotPushed(\App\Jobs\SendTelegramJob::class);
    }
}
