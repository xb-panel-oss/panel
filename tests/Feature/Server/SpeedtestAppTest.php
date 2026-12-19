<?php

namespace Tests\Feature\Server;

use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Services\SpeedtestAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SpeedtestAppTest extends TestCase
{
    use RefreshDatabase;

    private Server $normal;
    private Server $premium;
    private Server $hy2;
    private Server $fixed;
    private User $probe;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // 权限组 1 = 普通线路，2 = 精品线路，9 = 测速专用（加在所有节点上）
        $this->plan(1, '50G 普通', []);
        $this->plan(2, '50G', ['精品线路']);
        $reality = [
            'tls' => 2, 'network' => 'tcp', 'flow' => 'xtls-rprx-vision',
            'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'orSy9R4hrhE5gKEqNMREJTO3btUNrKR2dY9WhpwrSNA', 'short_id' => 'ab12'],
        ];
        $this->normal = $this->server('🇯🇵 日本 01', Server::TYPE_VLESS, ['1', '9'], $reality);
        $this->premium = $this->server('精品线路（香港）· 日本', Server::TYPE_VLESS, ['2', '9'], $reality);
        $this->hy2 = $this->server('🇭🇰 香港 HY2', Server::TYPE_HYSTERIA, ['1', '9'], ['version' => 2, 'tls' => ['server_name' => 'hk.example.com']]);
        $this->fixed = $this->server('固定凭证节点', Server::TYPE_VLESS, ['1', '9'], $reality + ['fixed_uuid' => '11111111-2222-3333-4444-555555555555']);
        $this->server('隐藏节点', Server::TYPE_VLESS, ['1', '9'], $reality, false);
        // 测速专用账号挂隐藏的 0 元套餐（节点同步只认有套餐的账号）
        $probePlan = Plan::create([
            'group_id' => 9, 'transfer_enable' => 10, 'name' => '测速专用', 'show' => 0, 'sort' => 0, 'renew' => 0,
            'prices' => [], 'sell' => 0, 'tags' => [], 'created_at' => time(), 'updated_at' => time(),
        ]);
        $this->probe = $this->user(9, 'probe@example.com', 1073741824, $probePlan->id);
        admin_setting([
            SpeedtestAppService::SETTING_ENABLE => 1,
            SpeedtestAppService::SETTING_PROBE_ENABLE => 1,
            SpeedtestAppService::SETTING_PROBE_USER => $this->probe->id,
        ]);
    }

    public function test_public_config(): void
    {
        $data = $this->getJson('/api/v1/guest/speedtest/config')->assertOk()->json('data');
        $this->assertTrue($data['enable']);
        $this->assertTrue($data['probe']);
        $this->assertSame(SpeedtestAppService::DEFAULT_TEST_URL, $data['test_url']);
        $this->assertSame(5000, $data['timeout_ms']);
    }

    public function test_probe_channel_gives_all_lines_without_fixed_credential_nodes(): void
    {
        $data = $this->getJson('/api/v1/guest/speedtest/nodes')->assertOk()->json('data');
        $byName = collect($data['nodes'])->keyBy('name');
        $this->assertSame('probe', $data['source']);
        $this->assertCount(3, $byName, '固定凭证节点和隐藏节点不下发');
        $this->assertArrayNotHasKey('固定凭证节点', $byName);
        $this->assertSame('normal', $byName['🇯🇵 日本 01']['line']);
        $this->assertSame('premium', $byName['精品线路（香港）· 日本']['line']);
        $this->assertSame('日本', $byName['🇯🇵 日本 01']['region']);

        // 联调用：把下发的 mihomo 配置写出来，交给真实内核校验（mihomo -t）
        if ($dump = getenv('SPEEDTEST_DUMP')) {
            file_put_contents($dump, json_encode(['proxies' => $data['proxies'], 'rules' => ['MATCH,DIRECT']], JSON_UNESCAPED_UNICODE));
        }
        $proxies = collect($data['proxies'])->keyBy('name');
        $this->assertCount(3, $proxies);
        $vless = $proxies['🇯🇵 日本 01'];
        $this->assertSame('vless', $vless['type']);
        $this->assertSame($this->probe->uuid, $vless['uuid']);
        $this->assertSame('orSy9R4hrhE5gKEqNMREJTO3btUNrKR2dY9WhpwrSNA', $vless['reality-opts']['public-key']);
        $this->assertSame('hysteria2', $proxies['🇭🇰 香港 HY2']['type']);
        $this->assertStringNotContainsString('11111111-2222-3333-4444-555555555555', json_encode($data));
    }

    public function test_probe_channel_off_or_unassigned_is_refused(): void
    {
        admin_setting([SpeedtestAppService::SETTING_PROBE_ENABLE => 0]);
        $this->getJson('/api/v1/guest/speedtest/nodes')->assertStatus(403);
        $this->assertFalse($this->getJson('/api/v1/guest/speedtest/config')->json('data.probe'));

        admin_setting([SpeedtestAppService::SETTING_PROBE_ENABLE => 1]);
        $this->probe->banned = true;
        $this->probe->save();
        $this->getJson('/api/v1/guest/speedtest/nodes')->assertStatus(403);

        admin_setting([SpeedtestAppService::SETTING_ENABLE => 0]);
        $this->assertFalse($this->getJson('/api/v1/guest/speedtest/config')->json('data.enable'));
    }

    public function test_probe_traffic_resets_before_running_out(): void
    {
        $this->probe->u = 500 * 1048576;
        $this->probe->d = 400 * 1048576; // 已用约 88%
        $this->probe->save();
        $this->getJson('/api/v1/guest/speedtest/nodes')->assertOk();
        $this->probe->refresh();
        $this->assertSame(0, (int) ($this->probe->u + $this->probe->d));
    }

    public function test_node_in_both_lines_is_grouped_as_normal(): void
    {
        $reality = [
            'tls' => 2, 'network' => 'tcp', 'flow' => 'xtls-rprx-vision',
            'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'orSy9R4hrhE5gKEqNMREJTO3btUNrKR2dY9WhpwrSNA', 'short_id' => 'ab12'],
        ];
        $this->server('🇺🇸 美国 01', Server::TYPE_VLESS, ['1', '2', '9'], $reality);
        $byName = collect($this->getJson('/api/v1/guest/speedtest/nodes')->assertOk()->json('data.nodes'))->keyBy('name');
        $this->assertSame('normal', $byName['🇺🇸 美国 01']['line'], '普通和精品套餐都有的节点只归普通组');
        $this->assertSame('premium', $byName['精品线路（香港）· 日本']['line']);
    }

    public function test_logged_in_user_tests_own_nodes_with_own_credential(): void
    {
        $user = $this->user(2, 'paid@example.com', 53687091200, Plan::where('group_id', 2)->value('id'));
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $data = $this->getJson('/api/v1/user/speedtest/nodes')->assertOk()->json('data');
        $this->assertSame('user', $data['source']);
        $this->assertFalse($data['need_plan']);
        $this->assertSame(['精品线路（香港）· 日本'], collect($data['nodes'])->pluck('name')->all());
        $this->assertSame($user->uuid, $data['proxies'][0]['uuid']);

        $expired = $this->user(1, 'old@example.com', 0);
        \Laravel\Sanctum\Sanctum::actingAs($expired);
        $data = $this->getJson('/api/v1/user/speedtest/nodes')->assertOk()->json('data');
        $this->assertTrue($data['need_plan']);
        $this->assertSame([], $data['proxies']);
    }

    public function test_admin_save_validates_and_reports_coverage(): void
    {
        $svc = app(SpeedtestAppService::class);
        $coverage = collect($svc->probeCoverage())->keyBy('id');
        $this->assertTrue($coverage[$this->normal->id]['covered']);
        $this->assertFalse($coverage[$this->fixed->id]['covered']);
        $this->assertTrue($coverage[$this->fixed->id]['fixed_credential']);

        $this->assertFalse(SpeedtestAppService::validTestUrl('javascript:alert(1)'));
        $this->assertTrue(SpeedtestAppService::validTestUrl('http://cp.cloudflare.com/generate_204'));
    }

    private function plan(int $group, string $name, array $tags): Plan
    {
        return Plan::create([
            'group_id' => $group, 'transfer_enable' => 50, 'name' => $name, 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => 10], 'sell' => 1, 'tags' => $tags, 'created_at' => time(), 'updated_at' => time(),
        ]);
    }

    private function server(string $name, string $type, array $groups, array $settings, bool $show = true): Server
    {
        return Server::create([
            'name' => $name, 'type' => $type, 'host' => strtolower(substr(md5($name), 0, 6)) . '.example.com', 'port' => 11443, 'server_port' => 11443,
            'rate' => '1', 'group_ids' => $groups, 'show' => $show, 'enabled' => true, 'protocol_settings' => $settings,
        ]);
    }

    private function user(int $group, string $email, int $transfer, ?int $planId = null): User
    {
        return User::create([
            'email' => $email, 'password' => password_hash('x', PASSWORD_DEFAULT), 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'token' => md5('t' . $email),
            'group_id' => $group, 'plan_id' => $planId, 'transfer_enable' => $transfer, 'expired_at' => $transfer ? time() + 86400 : null,
        ]);
    }
}
