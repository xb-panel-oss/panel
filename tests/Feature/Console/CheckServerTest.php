<?php

namespace Tests\Feature\Console;

use App\Jobs\SendTelegramJob;
use App\Models\Server;
use App\Models\User;
use App\Utils\CacheKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CheckServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Cache::flush();
        admin_setting(['telegram_bot_enable' => 1, 'telegram_bot_token' => 'test-token']);

        User::create([
            'email' => 'admin@example.com',
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => 'admin-uuid',
            'token' => str_repeat('a', 32),
            'is_admin' => 1,
            'telegram_id' => 10001,
        ]);
    }

    public function test_offline_node_alerts_once_then_recovers(): void
    {
        $server = $this->makeServer(time() - 3600);

        $this->artisan('check:server')->assertSuccessful();
        Bus::assertDispatchedTimes(SendTelegramJob::class, 1);
        $this->assertTrue(Cache::has(CacheKey::get('SERVER_OFFLINE_ALERTED', $server->id)));

        // 同一次掉线不重复告警
        $this->artisan('check:server')->assertSuccessful();
        Bus::assertDispatchedTimes(SendTelegramJob::class, 1);

        // 心跳恢复后发恢复通知并清除标记
        $server->forceFill(['last_check_at' => time()])->save();
        $this->artisan('check:server')->assertSuccessful();
        Bus::assertDispatchedTimes(SendTelegramJob::class, 2);
        $this->assertFalse(Cache::has(CacheKey::get('SERVER_OFFLINE_ALERTED', $server->id)));
    }

    public function test_online_disabled_and_never_reported_nodes_do_not_alert(): void
    {
        $this->makeServer(time());
        $this->makeServer(null);
        $disabled = $this->makeServer(time() - 3600);
        $disabled->forceFill(['enabled' => false])->save();

        $this->artisan('check:server')->assertSuccessful();
        Bus::assertNotDispatched(SendTelegramJob::class);
    }

    public function test_dry_run_does_not_send_or_record(): void
    {
        $server = $this->makeServer(time() - 3600);

        $this->artisan('check:server', ['--dry-run' => true])->assertSuccessful();
        Bus::assertNotDispatched(SendTelegramJob::class);
        $this->assertFalse(Cache::has(CacheKey::get('SERVER_OFFLINE_ALERTED', $server->id)));
    }

    private function makeServer(?int $lastCheckAt): Server
    {
        $server = Server::create([
            'name' => 'node-' . uniqid(),
            'type' => Server::TYPE_VMESS,
            'host' => '127.0.0.1',
            'port' => 443,
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => [1],
            'enabled' => true,
        ]);
        $server->forceFill(['last_check_at' => $lastCheckAt])->save();
        return $server->fresh();
    }
}
