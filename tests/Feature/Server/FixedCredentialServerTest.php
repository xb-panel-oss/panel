<?php

namespace Tests\Feature\Server;

use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 固定凭证（转售上游）节点：所有用户共用同一个 UUID/密码，无法按用户吊销，
 * 所以体验包用户拿不到这类节点；其他套餐照常下发。
 */
class FixedCredentialServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_plan_user_does_not_receive_fixed_credential_nodes(): void
    {
        $this->makeServer('normal-node');
        $this->makeServer('resold-node', ['fixed_uuid' => '11111111-2222-3333-4444-555555555555']);

        $names = $this->availableNames($this->makeUser(ServerService::FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS[0]));

        $this->assertSame(['normal-node'], $names);
    }

    public function test_paid_plan_user_receives_fixed_credential_nodes_with_fixed_uuid(): void
    {
        $this->makeServer('normal-node');
        $this->makeServer('resold-node', ['fixed_uuid' => '11111111-2222-3333-4444-555555555555']);

        $servers = ServerService::getAvailableServers($this->makeUser(2));

        $this->assertSame(['normal-node', 'resold-node'], array_column($servers, 'name'));
        $resold = collect($servers)->firstWhere('name', 'resold-node');
        $this->assertSame('11111111-2222-3333-4444-555555555555', $resold['password']);
    }

    private function availableNames(User $user): array
    {
        return array_column(ServerService::getAvailableServers($user), 'name');
    }

    private function makeUser(int $planId): User
    {
        return User::create([
            'email' => "fixed-cred-{$planId}@example.com",
            'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0000-%012d', $planId),
            'token' => md5('fixed-cred-' . $planId),
            'plan_id' => $planId,
            'group_id' => 1,
            'transfer_enable' => 0,
            'u' => 0,
            'd' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ]);
    }

    private function makeServer(string $name, array $protocolSettings = []): Server
    {
        static $sort = 0;
        return Server::create([
            'name' => $name,
            'type' => Server::TYPE_VMESS,
            'host' => '127.0.0.1',
            'port' => 443,
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => ['1'],
            'show' => true,
            'sort' => ++$sort,
            'enabled' => true,
            'protocol_settings' => $protocolSettings,
        ]);
    }
}
