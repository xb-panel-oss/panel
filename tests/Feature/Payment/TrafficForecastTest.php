<?php

namespace Tests\Feature\Payment;

use App\Models\Plan;
use App\Models\StatUser;
use App\Models\TrafficPack;
use App\Models\User;
use App\Services\InviteRewardService;
use App\Services\TrafficForecastService;
use App\Services\TrafficPackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * 流量预估：按近期用量判断能不能撑到流量重置或到期，撑不到时推荐加油包。
 */
class TrafficForecastTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1073741824;
    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        admin_setting([TrafficPackService::SETTING_ENABLE => 1, InviteRewardService::SETTING_TRIAL_PLAN_ID => 0]);
        $this->plan = Plan::create([
            'name' => '普通 80G', 'group_id' => 1, 'transfer_enable' => 80, 'prices' => ['monthly' => 18.88],
            'show' => true, 'sell' => true, 'renew' => true, 'reset_traffic_method' => Plan::RESET_TRAFFIC_NEVER,
        ]);
        foreach ([10, 30, 80] as $i => $gb) {
            TrafficPack::create(['name' => "{$gb}G", 'traffic_gb' => $gb, 'price' => 100 * $gb, 'plan_ids' => null, 'show' => true, 'sort' => $i]);
        }
    }

    /** @param array<int,float> $daily 几天前 => GB；0 是今天。默认离到期 10 天 */
    private function forecast(float $usedGb, array $daily, array $attrs = []): ?array
    {
        static $n = 0;
        $n++;
        $user = User::create($attrs + [
            'email' => "fc{$n}@example.com", 'password' => 'x', 'uuid' => "fc-uuid-{$n}", 'token' => "fc-token-{$n}",
            'plan_id' => $this->plan->id, 'group_id' => 1, 'transfer_enable' => 80 * self::GB,
            'u' => 0, 'd' => (int) ($usedGb * self::GB), 'expired_at' => time() + 10 * 86400,
        ]);
        foreach ($daily as $ago => $gb) {
            StatUser::create([
                'user_id' => $user->id, 'server_rate' => 2, 'record_type' => 'd', 'u' => 0, 'd' => (int) ($gb * self::GB),
                'record_at' => strtotime("-{$ago} days", strtotime(date('Y-m-d'))),
            ]);
        }
        return TrafficForecastService::forUser($user);
    }

    private function days(int $from, int $to, float $gb): array
    {
        return array_fill_keys(range($from, $to), $gb);
    }

    public function test_short_when_pace_outruns_period_and_recommends_smallest_enough_pack(): void
    {
        // 每天 5G，剩 30G，还有 10 天：第 6 天用完，差 20G → 30G 的包。流量记录已乘倍率，不再乘一次
        $f = $this->forecast(50, $this->days(1, 10, 5));
        $this->assertSame(['short', 30, 'expire', false], [$f['level'], $f['pack_gb'], $f['end_type'], $f['over_packs']]);
        $this->assertEqualsWithDelta(5 * self::GB, $f['daily'], 10);
        $this->assertEqualsWithDelta(20 * self::GB, $f['shortfall'], 0.01 * self::GB);
        $this->assertEqualsWithDelta(time() + 6 * 86400, $f['run_out_at'], 5);

        // 同样用了 50G，但每天只用 2G：够用，不提醒
        $f = $this->forecast(50, $this->days(1, 10, 2));
        $this->assertSame(['ok', null], [$f['level'], $f['pack_id']]);

        // 用量很低就能提前发现：才用 30%，但每天 10G
        $this->assertSame('short', $this->forecast(24, $this->days(1, 3, 10))['level']);

        // 缺口比最大的包还大
        $f = $this->forecast(70, $this->days(1, 10, 20));
        $this->assertSame([80, true], [$f['pack_gb'], $f['over_packs']]);
    }

    public function test_one_off_spike_is_ignored_but_recent_growth_counts(): void
    {
        // 平时每天 1G，昨天一次下了 40G
        $this->assertSame('ok', $this->forecast(50, [1 => 40] + $this->days(2, 12, 1))['level']);
        // 之前每天 1G，最近三天涨到 8G：按涨后的速度算
        $f = $this->forecast(50, $this->days(1, 3, 8) + $this->days(4, 14, 1));
        $this->assertSame('short', $f['level']);
        // 之前用得多，最近几乎不用：够用
        $this->assertSame('ok', $this->forecast(60, $this->days(1, 7, 0.1) + $this->days(8, 14, 5))['level']);
    }

    public function test_too_little_data_and_used_up(): void
    {
        $this->assertSame('unknown', $this->forecast(5, [1 => 5])['level']);
        $this->assertSame('unknown', $this->forecast(0, [])['level']);
        // 记录不满 3 天，但已经用掉很多
        $this->assertSame('short', $this->forecast(40, [1 => 20, 0 => 20])['level']);
        // 已用完：没有记录也推荐最小的包
        $f = $this->forecast(80, []);
        $this->assertSame(['out', 10], [$f['level'], $f['pack_gb']]);
        $this->assertNull($this->forecast(10, [], ['expired_at' => time() - 1]));
        $this->assertNull($this->forecast(10, [], ['plan_id' => null]));
    }

    public function test_reset_date_no_end_date_and_plan_without_packs(): void
    {
        // 不限时套餐：几天内会用完才提醒
        $this->assertSame('short', $this->forecast(60, $this->days(1, 10, 5), ['expired_at' => null])['level']);
        $f = $this->forecast(10, $this->days(1, 10, 5), ['expired_at' => null]);
        $this->assertSame(['ok', null], [$f['level'], $f['end_at']]);

        // 每月重置：比到期先到，按重置日算
        $this->plan->update(['reset_traffic_method' => Plan::RESET_TRAFFIC_MONTHLY]);
        $f = $this->forecast(75, $this->days(1, 10, 5), ['expired_at' => strtotime('+100 days')]);
        $this->assertSame('reset', $f['end_type']);
        $this->assertLessThan(time() + 32 * 86400, $f['end_at']);

        // 没有可买的加油包：照样提示不够用，但不推荐包
        admin_setting([TrafficPackService::SETTING_ENABLE => 0]);
        $f = $this->forecast(50, $this->days(1, 10, 5));
        $this->assertSame(['short', null], [$f['level'], $f['pack_id']]);
    }
}
