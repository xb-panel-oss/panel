<?php

namespace Tests\Feature\Security;

use App\Jobs\SendEmailJob;
use App\Models\CityGuardEvent;
use App\Models\NodeConnectionLog;
use App\Models\SubscribeLog;
use App\Models\User;
use App\Services\CityGuardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * 明显异常检测（1 小时窗口、>5 城市）：触发只建待审核事件并 TG 提醒管理员，
 * 不自动处理；审核点「处理」后订阅拉取重置链接、节点连接暂时取消订阅（不封号），
 * 点「放行」不动订阅。机房 IP 不计、观察模式只记录、测试/管理员不触发。
 * 城市解析全部预置缓存，不打 ip-api；测试未开 telegram_bot_enable，不真发 TG。
 */
class CityGuardTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake([SendEmailJob::class]);
    }

    private function user(array $extra = []): User
    {
        $n = ++$this->seq;
        $user = User::create(array_merge([
            'email' => "cg-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0008-%012d', $n), 'token' => md5('cg-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 1024, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => 1, 'group_id' => 1,
            'expired_at' => time() + 86400,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $extra));
        // 测试用户 id 必须避开 CityGuard EXCLUDE_IDS（1,2,122,...），否则免检
        $user->forceFill(['id' => $n])->save();
        return $user;
    }

    /** 给用户塞 $count 个源 IP（每 IP 一个城市或同城），并预置城市缓存 */
    private function seedIps(User $user, string $source, int $count, bool $sameCity = false, bool $hosting = false): void
    {
        for ($i = 0; $i < $count; $i++) {
            $ip = '45.10.' . intdiv($i, 250) . '.' . ($i % 250 + 1);
            if ($source === CityGuardService::SOURCE_NODE) {
                NodeConnectionLog::create([
                    'user_id' => $user->id, 'node_id' => 1, 'ip' => $ip,
                    'first_seen_at' => time(), 'last_seen_at' => time(), 'seen_count' => 1,
                ]);
            } else {
                SubscribeLog::create([
                    'user_id' => $user->id, 'ip' => $ip, 'ua' => 'test', 'client' => 'test',
                ]);
            }
            DB::table('v2_ip_city_cache')->insertOrIgnore([
                'ip' => $ip,
                'city_key' => $sameCity ? '中国|北京|北京' : '中国|省份' . $i . '|城市' . $i,
                'hosting' => $hosting ? 1 : 0,
                'checked_at' => time(),
            ]);
        }
    }

    public function test_node_over_five_cities_pending_then_review_suspends_without_ban(): void
    {
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 6);

        CityGuardService::checkNode((int) $user->id);

        // 触发只建待审核事件，不自动取消订阅、不发邮件
        $user->refresh();
        $this->assertFalse((bool) $user->banned);
        $this->assertSame(1, (int) $user->plan_id);
        $this->assertSame(1024, (int) $user->transfer_enable);
        $this->assertNull($user->order_restricted_at);
        $event = CityGuardEvent::where('user_id', $user->id)->first();
        $this->assertNotNull($event);
        $this->assertSame(CityGuardEvent::ACTION_PENDING, $event->action);
        $this->assertSame(6, $event->city_count);
        Queue::assertNotPushed(SendEmailJob::class);

        // 人工审核点「处理」后才暂时取消订阅（不封号）+ 限制下单 + 邮件
        [$ok] = CityGuardService::review((int) $event->id, true);
        $this->assertTrue($ok);
        $user->refresh();
        $this->assertFalse((bool) $user->banned);
        $this->assertNull($user->plan_id);
        $this->assertNull($user->group_id);
        $this->assertNull($user->expired_at);
        $this->assertSame(0, (int) $user->transfer_enable);
        $this->assertNotNull($user->order_restricted_at);
        $this->assertSame(CityGuardEvent::ACTION_SUSPEND, $event->refresh()->action);
        Queue::assertPushed(SendEmailJob::class, 1);
    }

    public function test_subscribe_over_five_cities_pending_then_review_resets_link(): void
    {
        $user = $this->user();
        $oldUuid = $user->uuid;
        $oldToken = $user->token;
        $this->seedIps($user, CityGuardService::SOURCE_SUBSCRIBE, 6);

        CityGuardService::checkSubscribe((int) $user->id);

        // 触发只待审核，链接不变、不发邮件
        $user->refresh();
        $this->assertSame($oldUuid, $user->uuid);
        $this->assertSame($oldToken, $user->token);
        $event = CityGuardEvent::where('user_id', $user->id)->first();
        $this->assertNotNull($event);
        $this->assertSame(CityGuardEvent::ACTION_PENDING, $event->action);
        Queue::assertNotPushed(SendEmailJob::class);

        [$ok] = CityGuardService::review((int) $event->id, true);
        $this->assertTrue($ok);
        $user->refresh();
        $this->assertFalse((bool) $user->banned);
        $this->assertNotSame($oldUuid, $user->uuid);
        $this->assertNotSame($oldToken, $user->token);
        $this->assertSame(1, (int) $user->plan_id);
        $this->assertSame(CityGuardEvent::ACTION_RESET, $event->refresh()->action);
        Queue::assertPushed(SendEmailJob::class, 1);
    }

    public function test_review_dismiss_keeps_subscription_and_no_duplicate_pending(): void
    {
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 6);

        CityGuardService::checkNode((int) $user->id);
        $event = CityGuardEvent::where('user_id', $user->id)->first();
        $this->assertNotNull($event);

        // 待审核期间重复检查不建第二个事件
        Cache::flush();
        CityGuardService::checkNode((int) $user->id);
        $this->assertSame(1, CityGuardEvent::where('user_id', $user->id)->count());

        [$ok] = CityGuardService::review((int) $event->id, false);
        $this->assertTrue($ok);
        $this->assertSame(CityGuardEvent::ACTION_DISMISSED, $event->refresh()->action);
        $this->assertSame(1, (int) $user->refresh()->plan_id);
        Queue::assertNotPushed(SendEmailJob::class);

        // 已审核的事件不能重复处理
        [$okAgain] = CityGuardService::review((int) $event->id, true);
        $this->assertFalse($okAgain);
        $this->assertSame(1, (int) $user->refresh()->plan_id);
    }

    public function test_five_cities_not_touched(): void
    {
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 5);
        $this->seedIps($user, CityGuardService::SOURCE_SUBSCRIBE, 5);

        CityGuardService::checkNode((int) $user->id);
        CityGuardService::checkSubscribe((int) $user->id);

        $this->assertFalse((bool) $user->refresh()->banned);
        $this->assertSame(0, CityGuardEvent::where('user_id', $user->id)->count());
        Queue::assertNotPushed(SendEmailJob::class);
    }

    public function test_many_ips_same_city_not_touched(): void
    {
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 30, sameCity: true);

        CityGuardService::checkNode((int) $user->id);

        $this->assertFalse((bool) $user->refresh()->banned);
        $this->assertSame(0, CityGuardEvent::count());
    }

    public function test_hosting_ips_excluded(): void
    {
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 10, hosting: true);

        CityGuardService::checkNode((int) $user->id);

        $this->assertFalse((bool) $user->refresh()->banned);
        $this->assertSame(0, CityGuardEvent::count());
    }

    public function test_proxy_ips_excluded(): void
    {
        // WARP 出口多城跳：proxy=true 不计入，避免误伤
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_SUBSCRIBE, 10);
        DB::table('v2_ip_city_cache')->update(['proxy' => 1]);

        CityGuardService::checkSubscribe((int) $user->id);

        $this->assertSame(0, CityGuardEvent::count());
    }

    public function test_observe_mode_records_only(): void
    {
        admin_setting(['city_guard_mode' => 'observe']);
        $user = $this->user();
        $this->seedIps($user, CityGuardService::SOURCE_NODE, 8);

        CityGuardService::checkNode((int) $user->id);

        $this->assertFalse((bool) $user->refresh()->banned);
        $this->assertSame(
            CityGuardEvent::ACTION_OBSERVE,
            CityGuardEvent::where('user_id', $user->id)->value('action')
        );
        Queue::assertNotPushed(SendEmailJob::class);
    }

    public function test_excluded_and_admin_not_touched(): void
    {
        $admin = $this->user(['is_admin' => 1]);
        $this->seedIps($admin, CityGuardService::SOURCE_NODE, 10);
        CityGuardService::checkNode((int) $admin->id);
        $this->assertFalse((bool) $admin->refresh()->banned);

        CityGuardService::checkNode(CityGuardService::EXCLUDE_IDS[0]);
        CityGuardService::checkSubscribe(CityGuardService::EXCLUDE_IDS[0]);
        $this->assertSame(0, CityGuardEvent::count());
    }

    public function test_city_key_normalization(): void
    {
        $this->assertSame('中国|北京|北京', CityGuardService::cityKey('中国', '北京市', '西城区'));
        $this->assertSame('中国|北京|北京', CityGuardService::cityKey('中国', '北京市', '北京'));
        $this->assertSame('中国|广东|广州', CityGuardService::cityKey('中国', '广东省', '广州市'));
        $this->assertSame('中国|广东|桂城', CityGuardService::cityKey('中国', '广东省', '桂城'));
        $this->assertSame('中国|香港|香港', CityGuardService::cityKey('中国', '香港特别行政区', '香港'));
        $this->assertNull(CityGuardService::cityKey('中国', '', ''));
        // 计数键：中国按省份合并，境外按城市，旧格式不计
        $this->assertSame('中国|广东', CityGuardService::countKey('中国|广东|佛山'));
        $this->assertSame('中国|广东', CityGuardService::countKey('中国|广东|桂城'));
        $this->assertSame('日本|东京', CityGuardService::countKey('日本|东京都|东京'));
        $this->assertNull(CityGuardService::countKey('中国|北京'));
        $this->assertNull(CityGuardService::countKey(null));
    }

    public function test_same_province_cities_merged_not_touched(): void
    {
        // 佛山用户误报复现：佛山+桂城(区镇)+广州同属广东，合并为 1，不触发
        $user = $this->user();
        $keys = ['中国|广东|佛山', '中国|广东|桂城', '中国|广东|广州', '中国|广东|深圳', '中国|广东|东莞', '中国|广东|中山', '中国|广东|珠海', '中国|广东|惠州'];
        foreach ($keys as $i => $key) {
            $ip = '45.20.0.' . ($i + 1);
            NodeConnectionLog::create([
                'user_id' => $user->id, 'node_id' => 1, 'ip' => $ip,
                'first_seen_at' => time(), 'last_seen_at' => time(), 'seen_count' => 1,
            ]);
            DB::table('v2_ip_city_cache')->insertOrIgnore([
                'ip' => $ip, 'city_key' => $key, 'hosting' => 0, 'checked_at' => time(),
            ]);
        }

        CityGuardService::checkNode((int) $user->id);

        $this->assertSame(0, CityGuardEvent::count());
        $this->assertSame(1, (int) $user->refresh()->plan_id);
    }

    public function test_ipv6_not_counted(): void
    {
        // 电信 v6 误报北京：6 个 v6 分属 6 省也不计城市，不触发
        $user = $this->user();
        for ($i = 0; $i < 6; $i++) {
            $ip = '240e:3b7:' . dechex($i + 1) . '::1';
            NodeConnectionLog::create([
                'user_id' => $user->id, 'node_id' => 1, 'ip' => $ip,
                'first_seen_at' => time(), 'last_seen_at' => time(), 'seen_count' => 1,
            ]);
            DB::table('v2_ip_city_cache')->insertOrIgnore([
                'ip' => $ip, 'city_key' => '中国|省份' . $i . '|城市' . $i, 'hosting' => 0, 'checked_at' => time(),
            ]);
        }

        CityGuardService::checkNode((int) $user->id);

        $this->assertSame(0, CityGuardEvent::count());
        $this->assertSame(1, (int) $user->refresh()->plan_id);
    }
}
