<?php

namespace Tests\Feature\Subscribe;

use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * SingBox 生成器必须与 ClashMeta 一致下发 per-server 密码
 * （ServerService::getAvailableServers 算好的 $item['password']）：
 * derived_code 入口只认派生凭证，旧实现对 VLESS/HY2/Trojan/VMess/TUIC
 * 重套用户 base UUID，导致 sing-box 格式下派生节点全部不可用且泄漏
 * base UUID（AnyTLS/SS 当时已修）。无 derived_code/fixed 的普通节点
 * password 即 base UUID，输出必须与修复前逐字一致。
 */
class SingBoxDerivedPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '0123456789abcdef0123456789abcdef';
    private const BASE_UUID = '11111111-2222-3333-4444-555555555555';
    private const SECRET = 'test-secret-do-not-use-0123456789';

    /** @var array<string,string> 节点名 => 期望凭证（派生或 base） */
    private array $expected = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('derived_uuid.secret', self::SECRET);
        admin_setting([
            'app_name' => 'XboardTest',
            'app_url' => 'https://panel.example.com',
            'subscribe_url' => 'https://panel.example.com',
            'show_info_to_server_enable' => 0,
            'show_protocol_to_server_enable' => 0,
        ]);
        $this->seedFixtures();
    }

    public function test_singbox_issues_derived_password_for_derived_code_nodes(): void
    {
        $response = $this->withHeader('User-Agent', 'sing-box/1.11.0')
            ->get('/api/v1/client/subscribe?token=' . self::TOKEN);
        $response->assertOk();

        $config = json_decode($response->getContent(), true);
        $this->assertIsArray($config);
        $byTag = [];
        foreach ($config['outbounds'] ?? [] as $outbound) {
            if (in_array($outbound['type'] ?? '', ['selector', 'urltest', 'direct', 'block', 'dns'], true)) {
                continue;
            }
            $byTag[$outbound['tag']] = $outbound;
        }

        foreach ($this->expected as $name => $credential) {
            $this->assertArrayHasKey($name, $byTag, "singbox 缺节点 {$name}");
            $outbound = $byTag[$name];
            $issued = $outbound['password'] ?? $outbound['uuid'] ?? $outbound['auth_str'] ?? null;
            $this->assertSame($credential, $issued, "singbox 节点 {$name} 凭证不是 per-server 密码");
            if ($credential !== self::BASE_UUID) {
                $this->assertStringNotContainsString(
                    self::BASE_UUID,
                    json_encode($outbound),
                    "singbox 派生节点 {$name} 泄漏 base UUID"
                );
            }
        }
    }

    public function test_singbox_derived_password_matches_clashmeta(): void
    {
        $clash = $this->withHeader('User-Agent', 'clash.meta/1.0')
            ->get('/api/v1/client/subscribe?token=' . self::TOKEN);
        $clash->assertOk();
        foreach ($this->expected as $name => $credential) {
            if ($credential === self::BASE_UUID) {
                continue;
            }
            $this->assertStringContainsString($credential, $clash->getContent(), "clashmeta 缺派生凭证 {$name}");
        }
    }

    private function seedFixtures(): void
    {
        $group = new ServerGroup();
        $group->forceFill(['name' => 'default'])->save();
        $plan = (new Plan())->forceFill([
            'group_id' => $group->id,
            'name' => 'derived-plan',
            'transfer_enable' => 100,
            'show' => true,
            'sell' => true,
            'renew' => true,
        ]);
        $plan->save();

        $user = User::create([
            'email' => 'derived-singbox@example.com',
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => self::BASE_UUID,
            'token' => self::TOKEN,
            'group_id' => $group->id,
            'plan_id' => $plan->id,
            'transfer_enable' => 100 * 1073741824,
            'u' => 0,
            'd' => 0,
            'expired_at' => 4102444800,
        ]);

        $servers = [
            [Server::TYPE_VLESS, 443, ['tls' => 2, 'flow' => 'xtls-rprx-vision', 'network' => 'tcp',
                'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'pubkey', 'short_id' => 'abcd'],
                'derived_code' => 'atx-test-vless']],
            [Server::TYPE_HYSTERIA, 8446, ['version' => 2,
                'tls' => ['server_name' => 'hy2.example.com', 'allow_insecure' => true],
                'derived_code' => 'atx-test-hy2']],
            [Server::TYPE_ANYTLS, 8443, ['tls' => ['server_name' => 'anytls.example.com', 'allow_insecure' => true],
                'derived_code' => 'atx-test-at']],
            [Server::TYPE_TROJAN, 8444, ['tls' => 1, 'network' => 'tcp',
                'tls_settings' => ['server_name' => 'trojan.example.com'],
                'derived_code' => 'atx-test-trojan']],
            [Server::TYPE_VMESS, 10086, ['tls' => 1, 'network' => 'ws',
                'network_settings' => ['path' => '/ws', 'headers' => ['Host' => 'cdn.example.com']],
                'derived_code' => 'atx-test-vmess']],
            [Server::TYPE_TUIC, 9444, ['version' => 5,
                'tls' => ['server_name' => 'tuic.example.com'],
                'derived_code' => 'atx-test-tuic']],
            // 普通节点：无 derived_code，凭证仍是 base UUID
            [Server::TYPE_VLESS, 8445, ['tls' => 2, 'flow' => 'xtls-rprx-vision', 'network' => 'tcp',
                'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'pubkey', 'short_id' => 'abcd']]],
        ];

        foreach ($servers as $i => [$type, $port, $settings]) {
            $settings['utls'] = ['enabled' => true, 'fingerprint' => 'chrome'];
            $name = isset($settings['derived_code']) ? "{$type}-derived" : "{$type}-plain";
            $server = Server::create([
                'name' => $name,
                'type' => $type,
                'host' => "{$name}.example.com",
                'port' => $port,
                'server_port' => $port,
                'rate' => '1',
                'group_ids' => [(string) $group->id],
                'show' => true,
                'enabled' => true,
                'sort' => $i,
                'protocol_settings' => $settings,
            ]);
            $this->expected[$name] = $server->generateServerPassword($user);
            if (isset($settings['derived_code'])) {
                $this->assertNotSame(self::BASE_UUID, $this->expected[$name]);
            }
        }
    }
}
