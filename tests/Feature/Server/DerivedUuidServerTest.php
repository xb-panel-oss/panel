<?php

namespace Tests\Feature\Server;

use App\Http\Requests\Admin\ServerSave;
use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * 单 443 入口派生 UUID（protocol_settings.derived_code）：
 * 每用户每出口一个 HMAC 派生 UUID，同步脚本用同一公式在入口建 user。
 * 无 derived_code 时行为与改造前完全一致；fixed_uuid 优先于 derived_code
 * （多个协议生成器会把 fixed_uuid 二次覆盖到 password 上，派生优先会让
 * 各订阅格式不一致，测速/固定凭证排除也以 fixed_uuid 是否存在为准）。
 *
 * 测试向量（假密钥/假 UUID，同步脚本 Python 侧用同一组对齐）：
 *   secret = test-secret-do-not-use-0123456789
 *   code   = us38-us
 *   base   = 11111111-2222-3333-4444-555555555555
 *   => ca533d71-6bba-464b-a6f2-2410269b594b
 */
class DerivedUuidServerTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-do-not-use-0123456789';
    private const BASE_UUID = '11111111-2222-3333-4444-555555555555';
    private const EXPECTED = 'ca533d71-6bba-464b-a6f2-2410269b594b';

    protected function setUp(): void
    {
        parent::setUp();
        config(['derived_uuid.secret' => self::SECRET]);
    }

    private function user(string $uuid = self::BASE_UUID): User
    {
        $user = new User();
        $user->uuid = $uuid;
        return $user;
    }

    private function server(array $settings, string $type = Server::TYPE_VLESS): Server
    {
        $server = new Server();
        $server->type = $type;
        $server->protocol_settings = $settings;
        return $server;
    }

    public function test_without_derived_code_returns_base_uuid(): void
    {
        $this->assertSame(self::BASE_UUID, $this->server([])->generateServerPassword($this->user()));
        $this->assertSame(self::BASE_UUID, $this->server(['derived_code' => null])->generateServerPassword($this->user()));
        $this->assertSame(self::BASE_UUID, $this->server(['derived_code' => ''])->generateServerPassword($this->user()));
        $this->assertSame(self::BASE_UUID, $this->server(['derived_code' => '  '])->generateServerPassword($this->user()));
    }

    public function test_derived_uuid_matches_test_vector_and_is_stable(): void
    {
        $server = $this->server(['derived_code' => 'us38-us']);
        $this->assertSame(self::EXPECTED, $server->generateServerPassword($this->user()));
        $this->assertSame(self::EXPECTED, $server->generateServerPassword($this->user()));
    }

    public function test_anytls_derived_code_issues_derived_password_not_base(): void
    {
        // AnyTLS 商城节点：密码必须是派生 UUID（入口按 auth_user 分出口），
        // 不能回落基础 UUID。公式与协议无关，同 code 与 vless 一致。
        $anytls = $this->server(
            ['derived_code' => 'us38-us-at', 'tls' => ['server_name' => 'www.microsoft.com', 'allow_insecure' => true]],
            Server::TYPE_ANYTLS
        );
        $derived = $anytls->generateServerPassword($this->user());
        $this->assertNotSame(self::BASE_UUID, $derived);
        $this->assertSame(
            $this->server(['derived_code' => 'us38-us-at'])->generateServerPassword($this->user()),
            $derived
        );
        // protocol_settings 往返保留 derived_code 与 alpn 默认
        $settings = $anytls->protocol_settings;
        $this->assertSame('us38-us-at', $settings['derived_code']);
        $this->assertSame(['h2', 'http/1.1'], $settings['alpn']);
    }

    public function test_derived_uuid_has_v4_shape(): void
    {
        $derived = $this->server(['derived_code' => 'us38-us'])->generateServerPassword($this->user());
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $derived
        );
    }

    public function test_different_code_and_different_user_derive_differently(): void
    {
        $a = $this->server(['derived_code' => 'us38-us'])->generateServerPassword($this->user());
        $b = $this->server(['derived_code' => 'us38-jp'])->generateServerPassword($this->user());
        $c = $this->server(['derived_code' => 'us38-us'])
            ->generateServerPassword($this->user('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'));
        $this->assertNotSame($a, $b);
        $this->assertNotSame($a, $c);
        $this->assertNotSame(self::BASE_UUID, $a);
    }

    public function test_base_uuid_case_does_not_change_derived(): void
    {
        $upper = $this->server(['derived_code' => 'us38-us'])
            ->generateServerPassword($this->user(strtoupper(self::BASE_UUID)));
        $this->assertSame(self::EXPECTED, $upper);
    }

    public function test_fixed_uuid_wins_over_derived_code(): void
    {
        $fixed = '99999999-8888-7777-6666-555555555555';
        $server = $this->server(['fixed_uuid' => $fixed, 'derived_code' => 'us38-us']);
        $this->assertSame($fixed, $server->generateServerPassword($this->user()));
    }

    public function test_missing_or_short_secret_fails_loudly_only_for_derived_nodes(): void
    {
        config(['derived_uuid.secret' => null]);
        // 无 derived_code 的节点不受影响
        $this->assertSame(self::BASE_UUID, $this->server([])->generateServerPassword($this->user()));

        $this->expectException(\RuntimeException::class);
        $this->server(['derived_code' => 'us38-us'])->generateServerPassword($this->user());
    }

    public function test_short_secret_fails_loudly(): void
    {
        config(['derived_uuid.secret' => 'too-short']);
        $this->expectException(\RuntimeException::class);
        $this->server(['derived_code' => 'us38-us'])->generateServerPassword($this->user());
    }

    public function test_derived_code_survives_admin_save_and_db_roundtrip(): void
    {
        $cases = [
            'vmess' => ['tls' => 0, 'network' => 'tcp'],
            'vless' => ['tls' => 0, 'network' => 'tcp'],
            'trojan' => ['tls' => 1, 'network' => 'tcp'],
            'hysteria' => ['version' => 2],
            'tuic' => ['version' => 5],
            'anytls' => ['tls' => ['server_name' => 'www.microsoft.com', 'allow_insecure' => true]],
        ];
        foreach ($cases as $type => $settings) {
            $input = [
                'type' => $type,
                'name' => 'derived-' . $type,
                'host' => 'example.com',
                'port' => '443',
                'server_port' => '443',
                'rate' => '1',
                'group_ids' => ['1'],
                'show' => true,
                'protocol_settings' => $settings + ['derived_code' => 'us38-us'],
            ];
            $request = ServerSave::create('/', 'POST', $input);
            $data = Validator::make($input, $request->rules())->validated();
            $this->assertSame('us38-us', $data['protocol_settings']['derived_code'] ?? null, $type);

            $server = Server::create($data);
            $this->assertSame('us38-us', $server->fresh()->protocol_settings['derived_code'], $type);
        }
    }

    public function test_derived_code_with_illegal_characters_is_rejected(): void
    {
        $input = [
            'type' => 'vless',
            'name' => 'derived-bad',
            'host' => 'example.com',
            'port' => '443',
            'server_port' => '443',
            'rate' => '1',
            'protocol_settings' => ['tls' => 0, 'network' => 'tcp', 'derived_code' => 'us38|us'],
        ];
        $request = ServerSave::create('/', 'POST', $input);
        $this->assertTrue(Validator::make($input, $request->rules())->fails());
    }

    public function test_get_available_servers_issues_derived_password(): void
    {
        $user = User::create([
            'email' => 'derived@example.com',
            'password' => 'password',
            'uuid' => self::BASE_UUID,
            'token' => md5('derived'),
            'plan_id' => 2,
            'group_id' => 1,
            'transfer_enable' => 0,
            'u' => 0,
            'd' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ]);
        Server::create([
            'name' => 'derived-node',
            'type' => Server::TYPE_VLESS,
            'host' => '127.0.0.1',
            'port' => 443,
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => ['1'],
            'show' => true,
            'sort' => 1,
            'enabled' => true,
            'protocol_settings' => ['derived_code' => 'us38-us'],
        ]);

        $servers = ServerService::getAvailableServers($user);
        $this->assertSame(self::EXPECTED, $servers[0]['password']);
    }
}
