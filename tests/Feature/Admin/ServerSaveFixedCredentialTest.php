<?php

namespace Tests\Feature\Admin;

use App\Http\Requests\Admin\ServerSave;
use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * 后台保存节点时，固定凭证（fixed_uuid / fixed_password）要通过校验并原样保存。
 * 之前 ServerSave 没有这两个字段的规则，validated() 会把它们丢掉，
 * 在后台编辑一次转售节点就会把固定凭证清空。
 */
class ServerSaveFixedCredentialTest extends TestCase
{
    use RefreshDatabase;

    private function validated(array $input): array
    {
        $request = ServerSave::create('/', 'POST', $input);
        return Validator::make($input, $request->rules())->validated();
    }

    private function base(string $type, array $settings): array
    {
        return [
            'type' => $type,
            'name' => 'resold',
            'host' => 'example.com',
            'port' => '443',
            'server_port' => '443',
            'rate' => '1',
            'protocol_settings' => $settings,
        ];
    }

    public function test_fixed_uuid_is_kept_for_uuid_protocols(): void
    {
        $uuid = '11111111-2222-3333-4444-555555555555';
        $cases = [
            'vmess' => ['tls' => 0, 'network' => 'tcp'],
            'vless' => ['tls' => 0, 'network' => 'tcp'],
            'trojan' => ['tls' => 1, 'network' => 'tcp'],
            'hysteria' => ['version' => 2],
            'tuic' => ['version' => 5],
        ];
        foreach ($cases as $type => $settings) {
            $data = $this->validated($this->base($type, $settings + ['fixed_uuid' => $uuid]));
            $this->assertSame($uuid, $data['protocol_settings']['fixed_uuid'] ?? null, $type);

            $server = Server::create($data);
            $this->assertSame($uuid, $server->fresh()->protocol_settings['fixed_uuid'], $type);
        }
    }

    public function test_tuic_fixed_password_is_kept(): void
    {
        $data = $this->validated($this->base('tuic', ['version' => 5, 'fixed_uuid' => 'u', 'fixed_password' => 'p']));
        $this->assertSame('p', $data['protocol_settings']['fixed_password']);
    }

    public function test_unknown_protocol_keys_are_still_dropped(): void
    {
        $data = $this->validated($this->base('vmess', ['tls' => 0, 'network' => 'tcp', 'whatever' => 1]));
        $this->assertArrayNotHasKey('whatever', $data['protocol_settings']);
    }
}
