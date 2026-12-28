<?php

namespace Tests\Feature\Subscribe;

use App\Http\Controllers\V1\Client\ClientController;
use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use App\Services\SpeedtestAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 「仅兼容」节点：换协议期间保留的旧 VLESS，只发给通用格式（v2rayN / v2rayNG / 未识别客户端），
 * 其余客户端只拿 AnyTLS 和没打标签的备用 VLESS。
 */
class CompatNodeTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '0123456789abcdef0123456789abcdef';

    private ServerGroup $group;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->group = new ServerGroup();
        $this->group->forceFill(['name' => 'default'])->save();
        $plan = (new Plan())->forceFill([
            'group_id' => $this->group->id, 'name' => 'p', 'transfer_enable' => 100,
            'show' => true, 'sell' => true, 'renew' => true,
        ]);
        $plan->save();
        $this->user = User::create([
            'email' => 'compat@example.com',
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'token' => self::TOKEN,
            'group_id' => $this->group->id,
            'plan_id' => $plan->id,
            'transfer_enable' => 100 * 1073741824,
            'u' => 0,
            'd' => 0,
            'expired_at' => 4102444800,
        ]);
    }

    public static function modernClients(): array
    {
        return [
            'mihomo' => ['clash.meta/1.19.0'],
            'verge' => ['clash-verge/v2.6.0'],
            'flclash' => ['FlClash/v0.9.7'],
            'shadowrocket' => ['Shadowrocket/2900'],
            'sing-box' => ['sing-box/1.12.0'],
            'stash' => ['Stash/3.3.0'],
        ];
    }

    #[DataProvider('modernClients')]
    public function test_modern_clients_do_not_get_compat_nodes(string $ua): void
    {
        $this->seedNodes();
        $body = $this->subscribe($ua);

        $this->assertStringContainsString('at-node', $body);
        $this->assertStringContainsString('spare-node', $body);
        $this->assertStringNotContainsString('old-node', $body);
        $this->assertStringNotContainsString('过滤掉', $body);
    }

    #[DataProvider('generalClients')]
    public function test_general_clients_keep_compat_nodes(string $ua): void
    {
        $this->seedNodes();
        $body = $this->subscribe($ua);

        $this->assertStringContainsString('at-node', $body);
        $this->assertStringContainsString('spare-node', $body);
        $this->assertStringContainsString('old-node', $body);
    }

    public static function generalClients(): array
    {
        return [
            'v2rayng' => ['v2rayNG/2.4.6'],
            'v2rayn' => ['v2rayN/7.0'],
            'unknown' => ['some-client/1.0'],
        ];
    }

    public function test_compat_nodes_stay_when_group_has_no_anytls(): void
    {
        $this->node('old-node', Server::TYPE_VLESS, [Server::TAG_COMPAT_ONLY]);

        $this->assertStringContainsString('old-node', $this->subscribe('clash.meta/1.19.0'));
    }

    public function test_calling_do_subscribe_directly_applies_the_rule(): void
    {
        $this->seedNodes();
        $request = Request::create('/', 'GET', ['flag' => 'shadowrocket']);
        $body = $this->decode((string) app(ClientController::class)->doSubscribe($request, $this->user)->getContent());

        $this->assertStringContainsString('at-node', $body);
        $this->assertStringNotContainsString('old-node', $body);
    }

    public function test_speedtest_nodes_exclude_compat_nodes(): void
    {
        $this->seedNodes();
        $nodes = app(SpeedtestAppService::class)->nodesFor($this->user, false)['nodes'];

        $this->assertSame(['at-node', 'spare-node'], array_column($nodes, 'name'));
    }

    private function seedNodes(): void
    {
        $this->node('at-node', Server::TYPE_ANYTLS, null);
        $this->node('spare-node', Server::TYPE_VLESS, ['备用']);
        $this->node('old-node', Server::TYPE_VLESS, [Server::TAG_COMPAT_ONLY]);
    }

    private function node(string $name, string $type, ?array $tags): void
    {
        $settings = $type === Server::TYPE_ANYTLS
            ? ['tls' => ['server_name' => 'at.example.com', 'allow_insecure' => true]]
            : [
                'tls' => 2, 'flow' => 'xtls-rprx-vision', 'network' => 'tcp',
                'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'pubkey', 'short_id' => 'abcd'],
                'utls' => ['enabled' => true, 'fingerprint' => 'chrome'],
            ];
        Server::create([
            'name' => $name, 'type' => $type, 'host' => "{$name}.example.com", 'port' => 443, 'server_port' => 443,
            'rate' => '1', 'group_ids' => [(string) $this->group->id], 'show' => true, 'enabled' => true,
            'sort' => Server::count(), 'tags' => $tags, 'protocol_settings' => $settings,
        ]);
    }

    private function subscribe(string $ua): string
    {
        $response = $this->withHeader('User-Agent', $ua)->get('/api/v1/client/subscribe?token=' . self::TOKEN);
        $response->assertOk();
        return $this->decode((string) $response->getContent());
    }

    private function decode(string $content): string
    {
        $decoded = base64_decode($content, true);
        return urldecode($decoded !== false ? $decoded : $content);
    }
}
