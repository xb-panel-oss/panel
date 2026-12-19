<?php

namespace Tests\Feature\Server;

use App\Http\Controllers\V2\Admin\SpeedLimitController as AdminSpeedLimitController;
use App\Models\Plan;
use App\Models\Server;
use App\Models\SpeedLimit;
use App\Models\SpeedRule;
use App\Models\User;
use App\Services\ServerService;
use App\Services\SpeedLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * 限速规则系统：手动限速、白名单、突发高流量、周期用量、生效名单和节点接口、用户端提示。
 */
class SpeedLimitTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1073741824;
    private int $seq = 0;
    private Plan $plan;
    private SpeedLimitService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        for ($i = -2; $i < 70; $i++) {
            Redis::del('speed_traffic:' . date('YmdHi', time() - $i * 60));
        }
        $this->plan = Plan::create([
            'group_id' => 1, 'transfer_enable' => 100, 'name' => '50G', 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => 10], 'sell' => 1, 'created_at' => time(), 'updated_at' => time(),
        ]);
        $this->service = app(SpeedLimitService::class);
        admin_setting([
            SpeedLimitService::SETTING_AUTO_ENABLE => 1,
            SpeedLimitService::SETTING_NOTICE_ENABLE => 1,
            'server_token' => 'node-secret-token-123',
        ]);
    }

    public function test_manual_limit_is_effective_and_replaced_and_released(): void
    {
        $user = $this->user(['speed_limit' => 200]);
        $this->assertSame([['id' => $user->id, 'uuid' => $user->uuid, 'speed_limit' => 200, 'source' => 'plan', 'rule_id' => null, 'expires_at' => null]], $this->service->effectiveList());

        $first = $this->service->addManual($user, 10, 6, '跑满入口', null);
        $this->assertSame(10, $this->service->effectiveList()[0]['speed_limit']);
        $this->assertSame('manual', $this->service->effectiveList()[0]['source']);

        $second = $this->service->addManual($user, 5, null, null, null);
        $this->assertNotNull($first->refresh()->ended_at, '新的手动限速替换旧的');
        $this->assertSame(5, $this->service->effectiveList()[0]['speed_limit']);

        $this->service->release($second);
        $this->assertSame(200, $this->service->effectiveList()[0]['speed_limit'], '解除后回到套餐上限');
        $this->assertSame(SpeedLimit::END_RELEASED, $second->refresh()->end_reason);
    }

    public function test_expired_manual_limit_ends_on_evaluate(): void
    {
        $user = $this->user();
        $row = $this->service->addManual($user, 10, 1, null, null);
        $row->expires_at = time() - 5;
        $row->save();
        $this->assertSame([], $this->service->effectiveList(), '过期的不再出现在名单里');
        $this->assertSame(1, $this->service->evaluate()['ended']);
        $this->assertSame(SpeedLimit::END_EXPIRED, $row->refresh()->end_reason);
    }

    public function test_whitelisted_user_only_keeps_plan_cap(): void
    {
        $user = $this->user(['speed_limit' => 300]);
        $row = $this->service->addManual($user, 10, null, null, null);
        $this->service->setExempt($user, true);
        $this->assertNotNull($row->refresh()->ended_at);
        $this->assertSame(300, $this->service->effectiveList()[0]['speed_limit']);

        $this->rule(SpeedRule::TYPE_USAGE, 20, ['percent' => 50]);
        $user->update(['u' => 80, 'd' => 0]);
        $this->assertSame(0, $this->service->evaluate()['started'], '白名单不触发自动降速');
    }

    public function test_burst_rule_limits_heavy_user_then_expires(): void
    {
        $heavy = $this->user();
        $light = $this->user();
        $rule = $this->rule(SpeedRule::TYPE_BURST, 20, ['window_minutes' => 10, 'threshold_gb' => 5, 'duration_minutes' => 30]);

        SpeedLimitService::recordTraffic([$heavy->id => [1 * self::GB, 3 * self::GB], $light->id => [0, self::GB]]);
        SpeedLimitService::recordTraffic([$heavy->id => [0, 2 * self::GB]]);
        $this->assertSame(1, $this->service->evaluate()['started']);
        $this->assertSame(0, $this->service->evaluate()['started'], '已在降速中不重复记录');

        $limit = SpeedLimit::where('user_id', $heavy->id)->firstOrFail();
        $this->assertSame($rule->id, $limit->rule_id);
        $this->assertSame(20, $limit->speed_limit);
        $this->assertStringContainsString('用了 6 GB', (string) $limit->reason);
        $this->assertEqualsWithDelta(time() + 1800, $limit->expires_at, 5);
        $this->assertSame([$heavy->id], array_column($this->service->effectiveList(), 'id'));

        $this->assertSame(1, $this->service->evaluate(time() + 1801)['ended']);
    }

    public function test_burst_rule_respects_plan_filter(): void
    {
        $user = $this->user();
        $this->rule(SpeedRule::TYPE_BURST, 20, ['window_minutes' => 10, 'threshold_gb' => 1, 'duration_minutes' => 30], [$this->plan->id + 99]);
        SpeedLimitService::recordTraffic([$user->id => [0, 2 * self::GB]]);
        $this->assertSame(0, $this->service->evaluate()['started']);
    }

    public function test_usage_rule_starts_and_clears_after_traffic_reset(): void
    {
        $user = $this->user(['transfer_enable' => 100 * self::GB, 'd' => 85 * self::GB]);
        $this->user(['transfer_enable' => 100 * self::GB, 'd' => 10 * self::GB]);
        $this->rule(SpeedRule::TYPE_USAGE, 30, ['percent' => 80]);

        $this->assertSame(1, $this->service->evaluate()['started']);
        $this->assertSame([$user->id], array_column($this->service->effectiveList(), 'id'));
        $this->assertNull(SpeedLimit::where('user_id', $user->id)->value('expires_at'));

        $user->update(['d' => 0]);
        $r = $this->service->evaluate();
        $this->assertSame(1, $r['ended'], '流量重置后自动恢复');
        $this->assertSame(SpeedLimit::END_CLEARED, SpeedLimit::where('user_id', $user->id)->value('end_reason'));
    }

    public function test_master_switch_off_ends_auto_limits_but_keeps_manual(): void
    {
        $a = $this->user(['transfer_enable' => 100, 'd' => 90]);
        $b = $this->user();
        $this->rule(SpeedRule::TYPE_USAGE, 30, ['percent' => 80]);
        $this->service->evaluate();
        $this->service->addManual($b, 8, null, null, null);
        $this->assertCount(2, $this->service->effectiveList());

        admin_setting([SpeedLimitService::SETTING_AUTO_ENABLE => 0]);
        $this->assertSame(1, $this->service->evaluate()['ended']);
        $this->assertSame([$b->id], array_column($this->service->effectiveList(), 'id'));
        $this->assertSame(0, $this->service->evaluate()['started']);
        $this->assertNotNull(SpeedLimit::where('user_id', $a->id)->value('ended_at'));
    }

    public function test_lowest_speed_wins_and_unavailable_users_are_skipped(): void
    {
        $user = $this->user(['speed_limit' => 100, 'transfer_enable' => 100, 'd' => 90]);
        $this->rule(SpeedRule::TYPE_USAGE, 30, ['percent' => 80]);
        $this->service->evaluate();
        $this->service->addManual($user, 50, null, null, null);
        $entry = $this->service->effectiveList()[0];
        $this->assertSame(30, $entry['speed_limit']);
        $this->assertSame('usage', $entry['source']);

        $banned = $this->user(['banned' => 1]);
        $this->service->addManual($banned, 5, null, null, null);
        $this->assertNotContains($banned->id, array_column($this->service->effectiveList(), 'id'));
    }

    public function test_node_user_list_uses_effective_speed(): void
    {
        $server = Server::create([
            'name' => 'hk', 'type' => Server::TYPE_VMESS, 'host' => '127.0.0.1', 'port' => 443,
            'server_port' => 443, 'rate' => '1', 'group_ids' => ['1'], 'enabled' => true,
        ]);
        $user = $this->user(['group_id' => 1, 'speed_limit' => 100]);
        $other = $this->user(['group_id' => 1]);
        $this->assertSame(100, (int) ServerService::getAvailableUsers($server)->firstWhere('id', $user->id)->speed_limit);

        $this->service->addManual($user, 7, null, null, null);
        $users = ServerService::getAvailableUsers($server);
        $this->assertSame(7, (int) $users->firstWhere('id', $user->id)->speed_limit);
        $this->assertNull($users->firstWhere('id', $other->id)->speed_limit);
    }

    public function test_node_list_endpoint_requires_token(): void
    {
        $user = $this->user();
        $this->service->addManual($user, 9, 2, null, null);

        $this->getJson('/api/v1/server/SpeedLimit/list', ['Authorization' => 'Bearer wrong'])->assertStatus(403);
        $this->getJson('/api/v1/server/SpeedLimit/list?token=node-secret-token-123')->assertStatus(403);
        $res = $this->getJson('/api/v1/server/SpeedLimit/list', ['Authorization' => 'Bearer node-secret-token-123'])->assertOk();
        $this->assertSame(600, $res->json('ttl_seconds'));
        $this->assertSame('all', $res->json('users.0.scope'));
        $this->assertSame($user->uuid, $res->json('users.0.uuid'));
        $this->assertSame(9, $res->json('users.0.speed_limit'));
        $this->assertSame('manual', $res->json('users.0.source'));
        $etag = $res->headers->get('ETag');
        $this->get('/api/v1/server/SpeedLimit/list', ['X-Server-Token' => 'node-secret-token-123', 'If-None-Match' => $etag])->assertStatus(304);
    }

    public function test_user_notice_wording_and_switch(): void
    {
        $user = $this->user();
        $this->assertFalse($this->service->userNotice($user)['active']);

        $this->service->addManual($user, 9, 2, null, null);
        $notice = $this->service->userNotice($user);
        $this->assertTrue($notice['active']);
        $this->assertStringContainsString('智能调度', $notice['message']);
        $this->assertStringNotContainsString('{time}', $notice['message']);
        $this->assertStringNotContainsString('限速', $notice['message']);

        $this->service->addManual($user, 9, null, null, null);
        $this->assertStringContainsString('流量重置', $this->service->userNotice($user)['message']);

        admin_setting([SpeedLimitService::SETTING_NOTICE_ENABLE => 0]);
        $this->assertFalse($this->service->userNotice($user)['active']);
    }

    public function test_admin_rule_save_validates_and_preview_counts(): void
    {
        $this->user(['transfer_enable' => 100, 'd' => 95]);
        $ctrl = app(AdminSpeedLimitController::class);

        $preview = $ctrl->previewRule($this->req(['type' => 'usage', 'plan_ids' => [], 'params' => ['percent' => 90]]));
        $this->assertSame(1, $preview->getData(true)['data']['count']);

        $res = $ctrl->saveRule($this->req([
            'name' => '用量超 90%', 'type' => 'usage', 'enabled' => true, 'plan_ids' => [],
            'speed_limit' => 30, 'params' => ['percent' => 90],
        ]));
        $rule = $res->getData(true)['data'];
        $this->assertSame(1, $rule['active_count'], '保存后立即评估');

        $ctrl->saveRule($this->req(['id' => $rule['id'], 'name' => '用量超 90%', 'type' => 'usage', 'enabled' => true, 'plan_ids' => [], 'speed_limit' => 15, 'params' => ['percent' => 90]]));
        $this->assertSame(15, SpeedLimit::whereNull('ended_at')->value('speed_limit'), '改速度后生效中的记录跟着改');

        $ctrl->toggleRule($this->req(['id' => $rule['id'], 'enabled' => false]));
        $this->assertSame(0, SpeedLimit::whereNull('ended_at')->count());

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $ctrl->saveRule($this->req(['name' => 'x', 'type' => 'burst', 'enabled' => true, 'plan_ids' => [], 'speed_limit' => 10, 'params' => ['window_minutes' => 120, 'threshold_gb' => 1, 'duration_minutes' => 10]]));
    }

    /** @param list<int>|null $planIds */
    private function rule(string $type, int $speed, array $params, ?array $planIds = null): SpeedRule
    {
        return SpeedRule::create([
            'name' => $type, 'type' => $type, 'enabled' => true, 'plan_ids' => $planIds,
            'speed_limit' => $speed, 'params' => $params,
        ]);
    }

    private function req(array $data): Request
    {
        return Request::create('/', 'POST', $data);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "spd-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0020-%012d', $n), 'token' => md5('spd-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 100 * self::GB, 'u' => 0, 'd' => 0,
            'plan_id' => $this->plan->id, 'expired_at' => time() + 86400,
            'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
