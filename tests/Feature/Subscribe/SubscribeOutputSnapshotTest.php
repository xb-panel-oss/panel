<?php

namespace Tests\Feature\Subscribe;

use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 订阅输出快照测试：用固定的用户和节点拉取各客户端的订阅，与已提交的快照逐字比较。
 * 协议生成器的任何改动都会在这里显出差异，避免改错一处导致所有客户端导入失败。
 *
 * 有意修改输出时，用 UPDATE_SNAPSHOTS=1 vendor/bin/phpunit --filter SubscribeOutputSnapshotTest
 * 重新生成快照，并在 PR 中检查快照的 diff。
 */
class SubscribeOutputSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT_DIR = __DIR__ . '/__snapshots__';
    private const TOKEN = '0123456789abcdef0123456789abcdef';
    private const EXPIRED_AT = 4102444800; // 2100-01-01 00:00:00 UTC

    public static function clients(): array
    {
        return [
            'general' => ['v2rayN/6.0', 'general'],
            'clash' => ['clash/1.0', 'clash'],
            'clashmeta' => ['clash.meta/1.0', 'clashmeta'],
            'singbox' => ['sing-box/1.11.0', 'singbox'],
            'stash' => ['Stash/2.4.0', 'stash'],
            'surge' => ['Surge/5.0', 'surge'],
            'surfboard' => ['Surfboard/2.0', 'surfboard'],
            'shadowrocket' => ['Shadowrocket/2.2', 'shadowrocket'],
            'quantumultx' => ['Quantumult%20X/1.0', 'quantumultx'],
            'loon' => ['Loon/3.0', 'loon'],
            'shadowsocks' => ['shadowsocks/1.0', 'shadowsocks'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('app.timezone', 'UTC');
        date_default_timezone_set('UTC');
        admin_setting([
            'app_name' => 'XboardTest',
            'app_url' => 'https://panel.example.com',
            'subscribe_url' => 'https://panel.example.com',
            'show_info_to_server_enable' => 1,
            'show_protocol_to_server_enable' => 0,
        ]);
        $this->seedFixtures();
    }

    #[DataProvider('clients')]
    public function test_subscribe_output_matches_snapshot(string $userAgent, string $name): void
    {
        $response = $this->withHeader('User-Agent', $userAgent)
            ->get('/api/v1/client/subscribe?token=' . self::TOKEN);

        $response->assertOk();
        $content = $this->normalize($response->getContent());
        $file = self::SNAPSHOT_DIR . "/{$name}.txt";

        if (getenv('UPDATE_SNAPSHOTS') || !is_file($file)) {
            if (!is_dir(self::SNAPSHOT_DIR)) {
                mkdir(self::SNAPSHOT_DIR, 0777, true);
            }
            file_put_contents($file, $content);
            if (!getenv('UPDATE_SNAPSHOTS')) {
                $this->markTestIncomplete("快照 {$name}.txt 不存在，已生成，请检查后提交");
            }
        }

        $this->assertSame(file_get_contents($file), $content, "{$name} 订阅输出与快照不一致");
    }

    /**
     * 「距离下次重置剩余 N 天」随当前日期变化，比较前替换成占位符。
     * 部分客户端的订阅是整体 base64 编码的，先解码再替换。
     * singbox / shadowsocks 输出是 JSON，中文是 \uXXXX 转义的，
     * 字面 UTF-8 规则匹配不到，须单独处理转义形式，否则天数一变就挂。
     */
    private function normalize(string $content): string
    {
        $decoded = base64_decode($content, true);
        $isBase64 = $decoded !== false && preg_match('#^[A-Za-z0-9+/=\r\n]+$#', $content) && mb_check_encoding($decoded, 'UTF-8');
        $text = $isBase64 ? $decoded : $content;

        $text = preg_replace('/(距离下次重置剩余：)\d+( 天)/u', '$1N$2', $text);
        $text = preg_replace('/(%E8%B7%9D%E7%A6%BB%E4%B8%8B%E6%AC%A1%E9%87%8D%E7%BD%AE%E5%89%A9%E4%BD%99%EF%BC%9A)\d+/', '$1N', $text);
        $text = preg_replace('/(\\\\u8ddd\\\\u79bb\\\\u4e0b\\\\u6b21\\\\u91cd\\\\u7f6e\\\\u5269\\\\u4f59\\\\uff1a)\d+( \\\\u5929)/', '$1N$2', $text);

        return $text;
    }

    private function seedFixtures(): void
    {
        $group = new ServerGroup();
        $group->forceFill(['name' => 'default'])->save();
        $plan = (new Plan())->forceFill([
            'group_id' => $group->id,
            'name' => 'snapshot-plan',
            'transfer_enable' => 100,
            'show' => true,
            'sell' => true,
            'renew' => true,
        ]);
        $plan->save();

        User::create([
            'email' => 'snapshot@example.com',
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => '11111111-2222-3333-4444-555555555555',
            'token' => self::TOKEN,
            'group_id' => $group->id,
            'plan_id' => $plan->id,
            'transfer_enable' => 100 * 1073741824,
            'u' => 1073741824,
            'd' => 2 * 1073741824,
            'expired_at' => self::EXPIRED_AT,
        ]);

        $servers = [
            [Server::TYPE_SHADOWSOCKS, 8388, ['cipher' => 'aes-128-gcm']],
            [Server::TYPE_VMESS, 10086, ['tls' => 1, 'network' => 'ws', 'network_settings' => ['path' => '/ws', 'headers' => ['Host' => 'cdn.example.com']]]],
            [Server::TYPE_VLESS, 443, ['tls' => 2, 'flow' => 'xtls-rprx-vision', 'network' => 'tcp', 'reality_settings' => ['server_name' => 'www.example.com', 'public_key' => 'pubkey', 'short_id' => 'abcd']]],
            [Server::TYPE_TROJAN, 8443, ['server_name' => 'trojan.example.com', 'allow_insecure' => false]],
            [Server::TYPE_HYSTERIA, 9443, ['version' => 2, 'tls' => ['server_name' => 'hy2.example.com', 'allow_insecure' => false]]],
            [Server::TYPE_TUIC, 9444, ['tls' => ['server_name' => 'tuic.example.com'], 'congestion_control' => 'bbr']],
            [Server::TYPE_ANYTLS, 9445, ['tls' => ['server_name' => 'anytls.example.com']]],
        ];

        foreach ($servers as $i => [$type, $port, $settings]) {
            // 固定 TLS 指纹，否则会随机挑选，快照不稳定
            $settings['utls'] = ['enabled' => true, 'fingerprint' => 'chrome'];
            Server::create([
                'name' => "{$type}-node",
                'type' => $type,
                'host' => "{$type}.example.com",
                'port' => $port,
                'server_port' => $port,
                'rate' => '1',
                'group_ids' => [(string) $group->id],
                'show' => true,
                'enabled' => true,
                'sort' => $i,
                'protocol_settings' => $settings,
            ]);
        }
    }
}
