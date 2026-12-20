<?php

namespace Tests\Unit\Services;

use App\Jobs\SendTelegramGroupJob;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\TelegramGroupFun;
use App\Services\TelegramGroupKit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramGroupFunTest extends TestCase
{
    use RefreshDatabase;
    use TelegramGroupTestSupport;

    private const GB = 1073741824;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->tg = new RecordingTelegramService();
    }

    private function fun(array $config = []): TelegramGroupFun
    {
        return new TelegramGroupFun($this->tg, $config, $this->isAdminFn());
    }

    private function used(User $user): int
    {
        $user->refresh();
        return (int) $user->u + (int) $user->d;
    }

    public function test_dice_rewards_by_value_once_per_day(): void
    {
        $user = $this->makeUser(['telegram_id' => 42]);
        $fun = $this->fun(['group_dice_rewards' => '0,0,0,0,0,500']);
        $this->tg->diceValue = 6;

        $this->assertTrue($fun->handleDice($this->command('/dice')));
        $this->assertCount(1, $this->tg->callsOf('sendDice'));
        $this->assertSame(10 * self::GB - 500 * TelegramGroupKit::MB, $this->used($user));
        Queue::assertPushed(SendTelegramGroupJob::class, fn($job) => str_contains($job->text, '<b>6</b>') && str_contains($job->text, '500 MB'));

        // 第二次：今天机会用完，不再掷
        $fun->handleDice($this->command('/dice'));
        $this->assertCount(1, $this->tg->callsOf('sendDice'));
        $this->assertStringContainsString('用完了', $this->tg->lastText());
    }

    public function test_dice_requires_bound_valid_plan_and_respects_group_cap(): void
    {
        $fun = $this->fun(['group_dice_rewards' => '300,300,300,300,300,300', 'group_dice_daily_cap_mb' => '500']);
        $fun->handleDice($this->command('/dice'));
        $this->assertStringContainsString('/bind', $this->tg->lastText());
        $this->assertSame([], $this->tg->callsOf('sendDice'));

        $this->makeUser(['telegram_id' => 42]);
        $this->makeUser(['telegram_id' => 43]);
        $this->makeUser(['telegram_id' => 44]);
        $fun->handleDice($this->command('/dice'));
        $fun->handleDice($this->command('/dice', ['from_id' => 43]));
        // 奖池 500：第一人 300，第二人只剩 200
        $rewards = DB::table('v2_telegram_reward_log')->where('source', 'dice')->orderBy('id')->pluck('reward_bytes')->all();
        $this->assertSame([300 * TelegramGroupKit::MB, 200 * TelegramGroupKit::MB], array_map('intval', $rewards));
        $fun->handleDice($this->command('/dice', ['from_id' => 44]));
        $this->assertCount(2, $this->tg->callsOf('sendDice'));
        $this->assertStringContainsString('奖池', $this->tg->lastText());
    }

    public function test_dice_only_in_main_group(): void
    {
        $this->makeUser(['telegram_id' => 42]);
        $this->assertFalse($this->fun(['group_main_chat_id' => '-1009'])->handleDice($this->command('/dice')));
        $this->assertSame([], $this->tg->callsOf('sendDice'));
    }

    public function test_split_share_bounds(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $share = TelegramGroupFun::splitShare(100, 10);
            $this->assertGreaterThanOrEqual(1, $share);
            $this->assertLessThanOrEqual(20, $share);
        }
        $this->assertSame(37, TelegramGroupFun::splitShare(37, 1));
        $this->assertSame(1, TelegramGroupFun::splitShare(3, 3));
    }

    public function test_red_packet_flow(): void
    {
        $fun = $this->fun();
        // 普通成员不能发
        $fun->handleRedPacketCommand($this->command('/hongbao 1G 3', ['from_id' => 42]));
        $this->assertSame(0, DB::table('v2_telegram_red_packet')->count());

        $fun->handleRedPacketCommand($this->command('/hongbao 30M 3 新年快乐', ['from_id' => 1, 'from_name' => '群主']));
        $packet = DB::table('v2_telegram_red_packet')->first();
        $this->assertSame(30 * TelegramGroupKit::MB, (int) $packet->total_bytes);
        $this->assertStringContainsString('rp:' . $packet->id, $this->tg->callsOf('sendMessage')[0]['reply_markup']);

        $users = [];
        foreach ([42, 43, 44, 45] as $tg) {
            $users[$tg] = $this->makeUser(['telegram_id' => $tg]);
        }
        $this->assertTrue($fun->handleCallback($this->tap("rp:{$packet->id}", 42, '甲')));
        $fun->handleCallback($this->tap("rp:{$packet->id}", 42, '甲'));
        $this->assertStringContainsString('已经抢过', $this->tg->callsOf('answerCallbackQuery')[1]['text']);
        $fun->handleCallback($this->tap("rp:{$packet->id}", 43, '乙'));
        $fun->handleCallback($this->tap("rp:{$packet->id}", 44, '丙'));
        $fun->handleCallback($this->tap("rp:{$packet->id}", 45, '丁'));
        $this->assertStringContainsString('抢完', $this->tg->callsOf('answerCallbackQuery')[4]['text']);

        $claims = DB::table('v2_telegram_reward_log')->where('source', 'red_packet')->get();
        $this->assertCount(3, $claims);
        $this->assertSame(30 * TelegramGroupKit::MB, (int) $claims->sum('reward_bytes'));
        $this->assertSame(1, (int) DB::table('v2_telegram_red_packet')->value('status'));
        $this->assertStringContainsString('手气最佳', $this->tg->lastText());
        $this->assertSame(10 * self::GB - (int) $claims->firstWhere('telegram_id', 42)->reward_bytes, $this->used($users[42]));
    }

    public function test_red_packet_needs_binding_and_expires(): void
    {
        $fun = $this->fun();
        $fun->handleRedPacketCommand($this->command('/hongbao 10M 2', ['from_id' => 1]));
        $id = (int) DB::table('v2_telegram_red_packet')->value('id');
        $fun->handleCallback($this->tap("rp:{$id}", 77));
        $this->assertStringContainsString('/bind', $this->tg->callsOf('answerCallbackQuery')[0]['text']);

        $this->assertSame(1, $fun->expireRedPackets(time() + TelegramGroupFun::RED_PACKET_TTL + 1));
        $this->assertSame(2, (int) DB::table('v2_telegram_red_packet')->value('status'));
        $this->assertStringContainsString('已过期', $this->tg->lastText());
    }

    public function test_giveaway_join_and_draw_grants_traffic(): void
    {
        $fun = $this->fun();
        $fun->handleGiveawayCommand($this->command('/giveaway 10m 2 100M 周末福利', ['from_id' => 1]));
        $giveaway = DB::table('v2_telegram_giveaway')->first();
        $this->assertSame('traffic', $giveaway->prize_type);
        $this->assertSame(100, (int) $giveaway->prize_value);

        $users = [];
        foreach ([42, 43, 44] as $tg) {
            $users[$tg] = $this->makeUser(['telegram_id' => $tg]);
            $fun->handleCallback($this->tap("ga:{$giveaway->id}", $tg, "群友{$tg}"));
        }
        $fun->handleCallback($this->tap("ga:{$giveaway->id}", 42));
        $this->assertStringContainsString('已经参与', $this->tg->lastText() . implode('', array_column($this->tg->callsOf('answerCallbackQuery'), 'text')));
        $this->assertSame(3, DB::table('v2_telegram_giveaway_entry')->count());

        $this->assertSame(0, $fun->drawDueGiveaways(time()));
        $this->assertSame(1, $fun->drawDueGiveaways(time() + 601));
        $this->assertSame(0, $fun->drawDueGiveaways(time() + 700), '不重复开奖');

        $winners = DB::table('v2_telegram_giveaway_entry')->where('is_winner', true)->pluck('telegram_id')->all();
        $this->assertCount(2, $winners);
        foreach ($users as $tg => $user) {
            $expected = in_array($tg, array_map('intval', $winners), true) ? 10 * self::GB - 100 * TelegramGroupKit::MB : 10 * self::GB;
            $this->assertSame($expected, $this->used($user));
        }
        $this->assertStringContainsString('中奖名单', $this->tg->lastText());
    }

    public function test_giveaway_balance_prize_and_usage(): void
    {
        $fun = $this->fun();
        $fun->handleGiveawayCommand($this->command('/giveaway 1m 1 5元', ['from_id' => 1]));
        $giveaway = DB::table('v2_telegram_giveaway')->first();
        $this->assertSame('balance', $giveaway->prize_type);
        $user = $this->makeUser(['telegram_id' => 42]);
        $fun->handleCallback($this->tap("ga:{$giveaway->id}", 42));
        $fun->drawDueGiveaways(time() + 61);
        $this->assertSame(500, (int) $user->refresh()->balance);
        $this->assertSame(1, DB::table('v2_balance_log')->where('user_id', $user->id)->count());

        $this->tg->calls = [];
        $fun->handleGiveawayCommand($this->command('/giveaway abc', ['from_id' => 1]));
        $this->assertStringContainsString('用法', $this->tg->lastText());
    }

    public function test_quiz_first_correct_wins_once(): void
    {
        $fun = $this->fun(['group_quiz_questions' => "1+1 等于几？|1|2|3|2", 'group_quiz_reward_mb' => '100']);
        $quizId = $fun->postQuiz(-1001);
        $this->assertNotNull($quizId);
        $a = $this->makeUser(['telegram_id' => 42]);
        $b = $this->makeUser(['telegram_id' => 43]);

        $fun->handleCallback($this->tap("qz:{$quizId}:0", 42));
        $this->assertStringContainsString('答错', $this->tg->callsOf('answerCallbackQuery')[0]['text']);
        $fun->handleCallback($this->tap("qz:{$quizId}:1", 42));
        $this->assertStringContainsString('答过', $this->tg->callsOf('answerCallbackQuery')[1]['text']);

        $fun->handleCallback($this->tap("qz:{$quizId}:1", 43, '小红'));
        $this->assertStringContainsString('答对', $this->tg->callsOf('answerCallbackQuery')[2]['text']);
        $this->assertSame(10 * self::GB - 100 * TelegramGroupKit::MB, $this->used($b));
        $this->assertSame(10 * self::GB, $this->used($a));
        $this->assertStringContainsString('第一个答对', $this->tg->lastText());
        $this->assertSame(1, (int) DB::table('v2_telegram_quiz')->value('status'));
    }

    public function test_quiz_daily_post_and_timeout(): void
    {
        $fun = $this->fun(['group_main_chat_id' => '-1001', 'group_quiz_enable' => true, 'group_quiz_time' => '20:00', 'group_quiz_minutes' => '30']);
        $this->assertGreaterThan(5, count($fun->quizQuestions()), '默认题库可用');
        $fun->runQuiz(strtotime('2026-12-20 19:59:00'));
        $this->assertSame(0, DB::table('v2_telegram_quiz')->count());
        $fun->runQuiz(strtotime('2026-12-20 20:01:00'));
        $fun->runQuiz(strtotime('2026-12-20 20:02:00'));
        $this->assertSame(1, DB::table('v2_telegram_quiz')->count());

        $quiz = DB::table('v2_telegram_quiz')->first();
        $fun->runQuiz((int) $quiz->expires_at + 1);
        $this->assertSame(2, (int) DB::table('v2_telegram_quiz')->value('status'));
        $this->assertStringContainsString('没有人答对', $this->tg->lastText());
    }

    public function test_activity_counting_and_weekly_rank_rewards(): void
    {
        $fun = $this->fun(['group_main_chat_id' => '-1001', 'group_rank_rewards_mb' => '100,50', 'group_rank_weekday' => '7', 'group_rank_time' => '21:00']);
        $now = strtotime('2026-12-20 10:00:00'); // 周日
        $winner = $this->makeUser(['telegram_id' => 42]);
        $second = $this->makeUser(['telegram_id' => 43]);
        for ($i = 0; $i < 5; $i++) {
            $fun->recordActivity($this->groupMsg(['text' => '今天线路挺稳的']), $now);
        }
        $fun->recordActivity($this->groupMsg(['text' => '/dice']), $now);
        $fun->recordActivity($this->groupMsg(['text' => '嗯']), $now);
        $fun->recordActivity($this->groupMsg(['from_id' => 43, 'from_name' => '小红', 'text' => '晚上好呀']), $now);
        $fun->recordActivity($this->groupMsg(['chat_id' => -1009, 'text' => '别的群']), $now);
        $this->assertSame(5, (int) DB::table('v2_telegram_member')->where('telegram_id', 42)->value('week_count'));

        // 下周的发言从 0 算
        $fun->recordActivity($this->groupMsg(['from_id' => 43, 'from_name' => '小红', 'text' => '新的一周']), $now + 7 * 86400);
        $this->assertSame(1, (int) DB::table('v2_telegram_member')->where('telegram_id', 43)->value('week_count'));
        DB::table('v2_telegram_member')->where('telegram_id', 43)->update(['week_key' => date('o-W', $now), 'week_count' => 2]);

        $this->assertFalse($fun->runWeeklyRank(strtotime('2026-12-20 20:59:00')));
        $this->assertTrue($fun->runWeeklyRank(strtotime('2026-12-20 21:00:00')));
        $this->assertFalse($fun->runWeeklyRank(strtotime('2026-12-20 21:05:00')), '每周只发一次');
        $this->assertSame(10 * self::GB - 100 * TelegramGroupKit::MB, $this->used($winner));
        $this->assertSame(10 * self::GB - 50 * TelegramGroupKit::MB, $this->used($second));
        $this->assertStringContainsString('🥇 小明 — 5 条', $this->tg->lastText());
    }

    public function test_checkin_command_uses_site_checkin(): void
    {
        $fun = $this->fun();
        $fun->handleCheckin($this->command('/checkin'));
        $this->assertStringContainsString('/bind', $this->tg->lastText());

        $user = $this->makeUser(['telegram_id' => 42]);
        admin_setting([CheckinService::SETTING_ENABLE => 1]);
        $fun->handleCheckin($this->command('/checkin'));
        $this->assertStringContainsString('签到成功', $this->tg->lastText());
        $this->assertLessThan(10 * self::GB, $this->used($user));
        $fun->handleCheckin($this->command('/checkin'));
        $this->assertStringContainsString('已经签到过', $this->tg->lastText());
    }

    public function test_unknown_callback_not_handled(): void
    {
        $this->assertFalse($this->fun()->handleCallback($this->tap('zz:1', 42)));
    }
}
