<?php

namespace Tests\Feature\Admin;

use App\Models\Server;
use App\Models\StatUser;
use App\Models\StatUserServer;
use App\Models\User;
use App\Services\OnlineUserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 节点管理 → 在线用户：按小时累加用户×节点流量，在线名单、所用节点、今天/3 天/7 天流量和使用时段。
 */
class OnlineUserTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    public function test_record_accumulates_per_user_node_hour_with_rate(): void
    {
        $svc = new OnlineUserService();
        $at = strtotime(date('Y-m-d 10:20:00'));
        $svc->record(5, 2.0, [1 => [100, 200], '2' => [1, 1]], $at);
        $svc->record(5, 2.0, [1 => [10, 20]], $at + 60);
        $svc->record(6, 1.0, [1 => [7, 3]], $at + 30);
        // 下一小时单独一行
        $svc->record(5, 1.0, [1 => [1, 1]], $at + 3600);

        $row = StatUserServer::where(['user_id' => 1, 'server_id' => 5, 'record_at' => strtotime(date('Y-m-d 10:00:00'))])->first();
        $this->assertSame(220, $row->u);
        $this->assertSame(440, $row->d);
        $this->assertSame($at + 60, $row->last_at);
        $this->assertSame(4, StatUserServer::count());
    }

    public function test_online_list_shows_current_nodes_totals_and_hours(): void
    {
        $a = $this->server('日本住宅');
        $b = $this->server('美国住宅');
        $alice = $this->user(['t' => time()]);
        $bob = $this->user(['t' => time() - 3600]); // 1 小时前用过，不在线
        $carol = $this->user(['t' => time() - 60]); // 在线但明细表里还没记录

        $now = time();
        $hour = strtotime(date('Y-m-d H:00:00', $now));
        StatUserServer::insert([
            ['user_id' => $alice->id, 'server_id' => $a->id, 'record_at' => $hour, 'u' => 100, 'd' => 900, 'last_at' => $now - 30],
            ['user_id' => $alice->id, 'server_id' => $b->id, 'record_at' => $hour - 2 * 86400, 'u' => 0, 'd' => 5000, 'last_at' => $hour - 2 * 86400 + 60],
            ['user_id' => $bob->id, 'server_id' => $a->id, 'record_at' => $hour - 3600, 'u' => 0, 'd' => 10, 'last_at' => $now - 3600],
        ]);
        $today = strtotime('today');
        StatUser::insert([
            ['user_id' => $alice->id, 'server_rate' => 1, 'record_type' => 'd', 'record_at' => $today, 'u' => 100, 'd' => 900, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $alice->id, 'server_rate' => 1, 'record_type' => 'd', 'record_at' => strtotime('-2 days', $today), 'u' => 0, 'd' => 5000, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $alice->id, 'server_rate' => 1, 'record_type' => 'd', 'record_at' => strtotime('-5 days', $today), 'u' => 0, 'd' => 20000, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $svc = new OnlineUserService();
        $list = $svc->onlineList();
        $users = collect($list['users'])->keyBy('id');
        $this->assertSame([$alice->id, $carol->id], $users->keys()->sort()->values()->all());

        $u = $users[$alice->id];
        $this->assertSame([$a->id], array_column($u['nodes_now'], 'id'));
        $this->assertSame('日本住宅', $u['nodes_now'][0]['name']);
        $this->assertSame(1000, $u['today']);
        $this->assertSame(6000, $u['d3']);
        $this->assertSame(26000, $u['d7']);
        $this->assertSame(6000, $u['hours'][(int) date('G', $hour)]); // 同一钟点两天合计
        $this->assertSame($b->id, $u['nodes_7d'][0]['id']);
        $this->assertSame([], $users[$carol->id]['nodes_now']);

        // 按节点筛选只看正在用这个节点的人
        $this->assertSame([$alice->id], array_column($svc->onlineList($a->id)['users'], 'id'));
        $this->assertSame([], $svc->onlineList($b->id)['users']);
        // 搜索
        $this->assertSame([$carol->id], array_column($svc->onlineList(null, $carol->email)['users'], 'id'));

        $detail = $svc->userDetail($alice->id);
        $this->assertCount(7, $detail['days']);
        $this->assertSame(1000, end($detail['days'])['total']);
        $this->assertSame(1000, end($detail['days'])['hours'][(int) date('G', $hour)]);
        $nodes = collect($detail['nodes'])->keyBy('id');
        $this->assertSame(1000, $nodes[$a->id]['today']);
        $this->assertSame(5000, $nodes[$b->id]['d3']);
    }

    public function test_reset_log_prunes_old_rows(): void
    {
        StatUserServer::insert([
            ['user_id' => 1, 'server_id' => 1, 'record_at' => time() - 9 * 86400, 'u' => 1, 'd' => 1, 'last_at' => time() - 9 * 86400],
            ['user_id' => 1, 'server_id' => 1, 'record_at' => time() - 3600, 'u' => 1, 'd' => 1, 'last_at' => time() - 3600],
        ]);
        $this->artisan('reset:log')->assertExitCode(0);
        $this->assertSame(1, StatUserServer::count());
    }

    private function server(string $name): Server
    {
        return Server::create([
            'name' => $name, 'type' => Server::TYPE_VLESS, 'host' => '127.0.0.1', 'port' => 443, 'server_port' => 443,
            'rate' => '1', 'group_ids' => ['1'], 'show' => true, 'sort' => ++$this->seq, 'enabled' => true, 'protocol_settings' => [],
        ]);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "online-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0009-%012d', $n), 'token' => md5('online-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
