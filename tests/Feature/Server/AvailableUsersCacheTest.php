<?php

namespace Tests\Feature\Server;

use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AvailableUsersCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_nodes_in_same_group_share_cache_and_user_changes_flush_it(): void
    {
        Cache::flush();
        $nodeA = $this->makeServer();
        $nodeB = $this->makeServer();
        $user = $this->makeUser('first@example.com');

        DB::enableQueryLog();
        $first = ServerService::getAvailableUsers($nodeA);
        $second = ServerService::getAvailableUsers($nodeB);
        $userQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'v2_user'))->count();
        DB::disableQueryLog();

        $this->assertSame(1, $userQueries, '同组节点应复用同一次查询');
        $this->assertCount(1, $first);
        $this->assertSame($user->uuid, $second->first()->uuid);

        // 经 Eloquent 修改用户（如封禁）后缓存立即失效
        $user->banned = 1;
        $user->save();
        $this->assertCount(0, ServerService::getAvailableUsers($nodeA));
    }

    private function makeServer(): Server
    {
        return Server::create([
            'name' => 'node-' . uniqid(),
            'type' => Server::TYPE_VMESS,
            'host' => '127.0.0.1',
            'port' => 443,
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => ['1'],
            'enabled' => true,
        ]);
    }

    private function makeUser(string $email): User
    {
        return User::create([
            'email' => $email,
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => md5($email),
            'token' => md5('t' . $email),
            'group_id' => 1,
            'transfer_enable' => 1073741824,
            'expired_at' => null,
        ]);
    }
}
