<?php

namespace Tests\Feature\Admin;

use App\Models\NodeConnectionLog;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerOnlineLog;
use App\Models\StatServer;
use App\Models\StatUserServer;
use App\Models\User;
use App\Services\IpRegionService;
use App\Services\ScreenService;
use App\Support\AdminPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 数据大屏接口：口径与仪表盘一致，不泄露完整邮箱和 IP。
 */
class ScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $email, array $attrs = []): User
    {
        $u = new User();
        $u->forceFill($attrs + [
            'email' => $email, 'password' => 'x', 'uuid' => md5($email), 'token' => substr(md5($email), 0, 32),
            'created_at' => time() - 40 * 86400, 'updated_at' => time(),
        ])->save();
        return $u;
    }

    private function node(string $name, array $attrs = []): Server
    {
        return Server::create($attrs + [
            'type' => 'vless', 'name' => $name, 'host' => 'example.com', 'port' => 443, 'server_port' => 443,
            'group_ids' => [1], 'rate' => 1, 'show' => 1, 'sort' => 0, 'protocol_settings' => [],
        ]);
    }

    private function order(User $u, int $amount, int $status, int $at, array $attrs = []): void
    {
        (new Order())->forceFill($attrs + [
            'user_id' => $u->id, 'plan_id' => $this->plan()->id, 'period' => 'monthly', 'type' => 1, 'trade_no' => uniqid('t', true),
            'total_amount' => $amount, 'status' => $status, 'created_at' => $at, 'updated_at' => $at,
        ])->save();
    }

    private function plan(): Plan
    {
        return Plan::first() ?? Plan::create([
            'group_id' => null, 'transfer_enable' => 100, 'name' => '标准', 'show' => 1, 'sort' => 0, 'renew' => 1,
            'prices' => [Plan::PERIOD_MONTHLY => 10], 'sell' => 1,
        ]);
    }

    public function test_income_nodes_sources_and_masking(): void
    {
        $now = time();
        $a = $this->user('alice@example.com', ['t' => $now - 30, 'plan_id' => $this->plan()->id, 'expired_at' => $now + 3 * 86400]);
        $b = $this->user('bob@example.com', ['t' => $now - 7200]);
        $this->order($a, 1500, Order::STATUS_COMPLETED, $now);
        $this->order($a, 700, Order::STATUS_DISCOUNTED, $now);
        $this->order($b, 9900, Order::STATUS_PENDING, $now);
        $this->order($b, 9900, Order::STATUS_CANCELLED, $now);

        $hk = $this->node('香港 01', ['last_check_at' => $now - 10]);
        $jp = $this->node('东京 01', ['last_check_at' => $now - 3600]);
        $this->node('洛杉矶 转售');
        $this->node('停用 香港', ['enabled' => false]);
        $spare = $this->node('备用线路', ['enabled' => false]);
        $this->node('香港 子节点', ['parent_id' => $hk->id]);
        ServerOnlineLog::insert([
            ['server_id' => $hk->id, 'online' => 1, 'is_online' => true, 'recorded_at' => $now],
            ['server_id' => $jp->id, 'online' => 0, 'is_online' => false, 'recorded_at' => $now],
        ]);
        StatServer::create(['server_id' => $hk->id, 'server_type' => 'vless', 'u' => 100, 'd' => 200, 'record_type' => 'd', 'record_at' => strtotime('today'), 'created_at' => $now, 'updated_at' => $now]);
        StatUserServer::create(['user_id' => $a->id, 'server_id' => $hk->id, 'record_at' => strtotime(date('Y-m-d H:00:00', $now)), 'u' => 10, 'd' => 20, 'last_at' => $now]);
        foreach ([[$a, $hk, '113.108.182.52'], [$a, $hk, '113.108.182.53'], [$a, $jp, '113.108.182.52'], [$b, $hk, '126.0.0.1'], [$b, $spare, '126.0.0.1']] as [$u, $s, $ip]) {
            NodeConnectionLog::create(['user_id' => $u->id, 'node_id' => $s->id, 'ip' => $ip, 'first_seen_at' => $now, 'last_seen_at' => $now, 'seen_count' => 1]);
        }

        $d = app(ScreenService::class)->all();

        $this->assertSame(2200, $d['kpi']['today_income']);
        $this->assertSame(2, $d['kpi']['today_orders']);
        $this->assertSame(1, $d['kpi']['online_users']);
        $this->assertNull($d['kpi']['online_devices']);
        $this->assertSame(300, $d['kpi']['today_traffic']);
        $this->assertCount(30, $d['income_daily']);
        $this->assertSame(['date' => date('Y-m-d'), 'amount' => 2200], end($d['income_daily']));

        // 停用的和子节点不算；没有过心跳的单独标出
        $this->assertSame(['online', 'offline', 'untracked'], array_column($d['nodes'], 'status'));
        $this->assertSame(['香港', '日本', '美国'], array_column($d['nodes'], 'region'));
        $this->assertSame([1, 0, 0], array_column($d['nodes'], 'users'));
        $this->assertSame([1.0, 0.0, null], array_map(fn ($n) => $n['uptime_24h'][23], $d['nodes']));

        $h = (int) date('G');
        $this->assertSame(['traffic' => 30, 'users' => 1], $d['hourly']['today'][$h]);
        if ($h < 23) {
            $this->assertNull($d['hourly']['today'][$h + 1]);
        }
        $this->assertNotNull($d['hourly']['yesterday'][23]);
        $this->assertSame(1, $d['members']['total']);
        $this->assertSame(1, $d['members']['expiring_7d']);

        // 同一人多个 IP 只算一次
        $this->assertEqualsCanonicalizing([['name' => '广东', 'users' => 1], ['name' => '日本', 'users' => 1]], $d['sources']['regions']);
        $this->assertContains(['from' => '广东', 'to' => '香港', 'users' => 1], $d['sources']['flows']);
        // 节点名认不出地区的归到「其他地区」
        $this->assertContains(['from' => '日本', 'to' => '其他地区', 'users' => 1], $d['sources']['flows']);
        $this->assertCount(4, $d['sources']['flows']);

        $json = json_encode($d, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('al***@example.com', $json);
        $this->assertStringNotContainsString('alice@', $json);
        $this->assertStringNotContainsString('113.108', $json);
    }

    public function test_mask_and_area(): void
    {
        $this->assertSame('b***@x.com', ScreenService::maskEmail('bob@x.com'));
        $this->assertSame('已删除用户', ScreenService::maskEmail(''));
        $this->assertSame('香港', IpRegionService::area('1.36.0.1'));
        $this->assertSame('台湾', IpRegionService::area('1.162.0.1'));
        $this->assertSame('宁夏', IpRegionService::area('222.75.1.1'));
        $this->assertNull(IpRegionService::area('192.168.1.1'));
        $this->assertNull(IpRegionService::area('not-ip'));
    }

    public function test_endpoint_requires_dashboard_module(): void
    {
        $path = '/api/v2/' . admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key')))) . '/stat/getScreen';
        $this->getJson($path)->assertStatus(403);

        $admin = $this->user('admin@example.com', ['is_admin' => 1]);
        Sanctum::actingAs($admin);
        $this->getJson($path)->assertOk()->assertJsonPath('data.kpi.today_income', 0)->assertJsonPath('data.nodes', []);

        $support = $this->user('cs@example.com', ['is_admin' => 1, 'admin_modules' => json_encode(['tickets'])]);
        $this->assertFalse(AdminPermission::allows($support, 'stat/getScreen'));
        Sanctum::actingAs($support);
        $this->getJson($path)->assertStatus(403);
    }
}
