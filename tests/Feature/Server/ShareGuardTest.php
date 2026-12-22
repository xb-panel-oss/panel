<?php

namespace Tests\Feature\Server;

use App\Jobs\SendEmailJob;
use App\Models\Plan;
use App\Models\ShareEvent;
use App\Models\SpeedLimit;
use App\Models\User;
use App\Services\ShareGuardService;
use App\Services\SpeedLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 防共享：网络数判定、持续时间、分级处理、误判和白名单、后台接口、用户端提示。
 */
class ShareGuardTest extends TestCase
{
    use RefreshDatabase;

    private const NETS = ['1.1.0.1', '2.2.0.1', '3.3.0.1', '4.4.0.1'];
    private int $seq = 0;
    private Plan $plan;
    private ShareGuardService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Redis::del('share_guard_streak');
        Queue::fake();
        $this->plan = Plan::create([
            'group_id' => 1, 'transfer_enable' => 100, 'name' => '50G', 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => 10], 'sell' => 1, 'created_at' => time(), 'updated_at' => time(),
        ]);
        $this->service = app(ShareGuardService::class);
        admin_setting(['share_guard_mode' => 'enforce']);
    }

    public function test_network_count_merges_same_network_and_dual_stack(): void
    {
        $this->assertSame(1, ShareGuardService::networkCount(['1.2.3.4', '1.2.200.9', '::ffff:1.2.9.9']));
        $this->assertSame(1, ShareGuardService::networkCount(['1.2.3.4', '2409:8a00:1:2::1', '2409:8a00:1:ffff::9']), '双栈设备只算一个');
        $this->assertSame(2, ShareGuardService::networkCount(['1.2.3.4', '2409:8a00:1::1', '2409:8a00:2::1']));
        $this->assertSame(3, ShareGuardService::networkCount(['1.1.0.1', '2.2.0.1', '3.3.0.1', 'bad']));
    }

    public function test_only_sustained_overuse_triggers(): void
    {
        $user = $this->user();
        $t = time();
        $this->online($user, self::NETS);
        $this->assertSame(['over' => 1, 'triggered' => 0], $this->service->evaluate($t));

        // 中途恢复正常，重新计时
        $this->online($user, ['1.1.0.1']);
        $this->service->evaluate($t + 60);
        $this->online($user, self::NETS);
        $this->assertSame(0, $this->service->evaluate($t + 120)['triggered']);
        $this->assertSame(0, ShareEvent::count());

        $this->assertSame(1, $this->sustain($user, $t + 120));
        $event = ShareEvent::firstOrFail();
        $this->assertSame(ShareEvent::ACTION_REMIND, $event->action);
        $this->assertSame([4, 3], [$event->networks, $event->allowed]);
        $this->assertGreaterThanOrEqual(15, $event->duration_minutes);
        Queue::assertPushed(SendEmailJob::class, 1);
    }

    public function test_device_limit_overrides_default_and_within_limit_is_ignored(): void
    {
        $loose = $this->user(['device_limit' => 5]);
        $strict = $this->user(['device_limit' => 1]);
        $this->online($loose, self::NETS);
        $this->online($strict, ['1.1.0.1', '2.2.0.1']);
        $this->service->evaluate();
        $this->assertSame([$strict->id], array_keys($this->service->streaks()));
    }

    public function test_repeat_offender_escalates_to_limit_then_reset(): void
    {
        $user = $this->user();
        [$uuid, $token] = [$user->uuid, $user->token];
        $t = time() - 3 * 86400;

        $this->assertSame(1, $this->sustain($user, $t));
        $this->assertSame(0, $this->sustain($user, $t + 3600), '冷却期内不重复处理');

        // 自动降速总开关关着，共享限速照样生效，也不会被限速规则的评估清掉
        admin_setting([SpeedLimitService::SETTING_AUTO_ENABLE => 0]);
        $this->assertSame(1, $this->sustain($user, time() - 1800));
        $limit = SpeedLimit::firstOrFail();
        $this->assertSame([SpeedLimit::SOURCE_SHARE, 40], [$limit->source, $limit->speed_limit]);
        $speed = app(SpeedLimitService::class);
        $speed->evaluate();
        $this->assertNull($limit->refresh()->ended_at);
        $this->assertSame('share', $speed->effectiveList()[0]['source']);
        $this->assertSame([$user->id => 40], $speed->effectiveMap());
        $this->assertSame($uuid, $user->refresh()->uuid);

        $this->assertSame(1, $this->sustain($user, time() + 2 * 86400));
        $user->refresh();
        $this->assertNotSame($uuid, $user->uuid);
        $this->assertNotSame($token, $user->token);
        $this->assertSame(0, (int) $user->banned, '不会自动封号');
        $this->assertSame(['remind', 'limit', 'reset'], ShareEvent::orderBy('id')->pluck('action')->all());
        Queue::assertPushed(SendEmailJob::class, 3);
    }

    public function test_observe_mode_only_records_and_does_not_count_as_strike(): void
    {
        admin_setting(['share_guard_mode' => 'observe']);
        $user = $this->user();
        $this->assertSame(1, $this->sustain($user, time() - 3600));
        $this->assertSame('observe', ShareEvent::firstOrFail()->action);
        $this->assertFalse($this->service->userNotice($user)['active']);
        Queue::assertNotPushed(SendEmailJob::class);

        admin_setting(['share_guard_mode' => 'enforce']);
        $this->assertSame(1, $this->sustain($user, time()));
        $this->assertSame('remind', ShareEvent::orderByDesc('id')->firstOrFail()->action, '切到自动处理后先提醒');
    }

    public function test_exempt_admin_and_off_mode_are_skipped(): void
    {
        $this->online($this->user(['speed_exempt' => 1]), self::NETS);
        $this->online($this->user(['is_admin' => 1]), self::NETS);
        $this->assertSame(0, $this->service->evaluate()['over']);
        $this->online($this->user(), self::NETS);
        admin_setting(['share_guard_mode' => 'off']);
        $this->assertSame(0, $this->service->evaluate()['over']);
    }

    public function test_ignore_releases_limit_and_resets_strikes(): void
    {
        $user = $this->user();
        $this->sustain($user, time() - 2 * 86400);
        $this->sustain($user, time() - 1800);
        $event = ShareEvent::where('action', 'limit')->firstOrFail();
        $this->assertTrue($this->service->userNotice($user)['active']);

        $this->service->ignore($event);
        $this->assertNotNull(SpeedLimit::firstOrFail()->ended_at);
        $this->assertSame('remind', $this->service->userNotice($user)['action'], '误判的那条不再提示');
        ShareEvent::where('action', 'remind')->update(['ignored_at' => time()]);
        $this->assertFalse($this->service->userNotice($user)['active']);
    }

    public function test_admin_endpoints(): void
    {
        $user = $this->user();
        $this->sustain($user, time() - 1800);
        $event = ShareEvent::firstOrFail();
        Sanctum::actingAs($this->user(['is_admin' => 1]));
        $base = '/api/v2/' . admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key')))) . '/risk/share';

        $overview = $this->getJson("{$base}/overview")->assertOk()->json('data');
        $this->assertSame(1, $overview['counts']['remind']);
        $this->getJson("{$base}/events?keyword=" . urlencode($user->email))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.plan_name', '50G');
        $this->getJson("{$base}/events?keyword=nobody")->assertJsonPath('total', 0);

        $this->postJson("{$base}/handle", ['id' => $event->id, 'action' => 'limit'])->assertOk();
        $this->assertSame(1, SpeedLimit::active()->count());
        $this->postJson("{$base}/settings", ['sustain_minutes' => 1] + $overview['settings'])->assertStatus(422);
        $this->postJson("{$base}/settings", ['mode' => 'observe'] + $overview['settings'])->assertOk();
        $this->assertSame(0, SpeedLimit::active()->count(), '退出自动处理时解除共享限速');

        $this->postJson("{$base}/ignore", ['id' => $event->id, 'exempt' => true])->assertOk();
        $this->assertTrue((bool) $user->refresh()->speed_exempt);
    }

    /** 从 $from 起连续超限 16 分钟，返回触发次数 */
    private function sustain(User $user, int $from): int
    {
        $triggered = 0;
        for ($i = 0; $i <= 16; $i++) {
            $this->online($user, self::NETS);
            $triggered += $this->service->evaluate($from + $i * 60)['triggered'];
        }
        Redis::del('share_guard_streak');
        return $triggered;
    }

    private function online(User $user, array $ips): void
    {
        $key = "user_devices:{$user->id}";
        Redis::del($key);
        foreach ($ips as $ip) {
            Redis::hset($key, "1:{$ip}", time());
        }
        Redis::expire($key, 60);
        User::whereKey($user->id)->update(['online_count' => count($ips)]);
    }

    private function user(array $attrs = []): User
    {
        $n = ++$this->seq;
        $user = new User();
        $user->forceFill($attrs + [
            'email' => "share{$n}@example.com", 'password' => 'x', 'uuid' => "uuid-{$n}", 'token' => "token-{$n}",
            'plan_id' => $this->plan->id, 'group_id' => 1, 'transfer_enable' => 100, 'u' => 0, 'd' => 0,
            'expired_at' => time() + 90 * 86400, 'created_at' => time(), 'updated_at' => time(),
        ])->save();
        return $user->refresh();
    }
}
