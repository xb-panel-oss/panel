<?php

namespace Tests\Feature\Server;

use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Services\EntryRotationService;
use App\Services\ServerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * 入口轮换：enabled 时订阅只暴露当班轮换池入口（cst1/cst2/mini/cstjp），
 * 派生 UUID 带周期版本（code@cycle_id 再算 HMAC，与同步脚本同公式）；
 * us38 常开但同样带版本；*v6 与无 derived_code 永不过滤、永不带版本。
 * disabled/影子行为与上线前完全一致；状态缺失/损坏/字段异常 fail-open。
 *
 * 测试向量（假密钥/假 UUID，Python 手工 HMAC 对齐）：
 *   secret = test-secret-do-not-use-0123456789
 *   base   = 11111111-2222-3333-4444-555555555555
 *   cst1-jp          => 83ca39d0-1534-417f-b0c2-8883f6f5bec9
 *   cst1-jp@20261227 => a67ed176-7484-4390-8558-edb5fe1b5c9c
 *   us38-us@20261227 => 524e9e78-c2cd-4644-89a1-65f412617313
 */
class EntryRotationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-do-not-use-0123456789';
    private const BASE_UUID = '11111111-2222-3333-4444-555555555555';
    private const CYCLE = '20261227';

    protected function setUp(): void
    {
        parent::setUp();
        config(['derived_uuid.secret' => self::SECRET]);
        $this->makeNodes();
    }

    public function test_enabled_hides_off_duty_rotation_entries_only(): void
    {
        $this->setState([
            'enabled' => true,
            'shadow' => false,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ]);

        $servers = ServerService::getAvailableServers($this->makeUser(1));

        $this->assertSame(
            ['cst1-node', 'cst2-node', 'us38-node', 'v6-node', 'plain-node', 'unknown-node'],
            array_column($servers, 'name'),
            'mini/cstjp 藏匿，38/v6/无 derived_code/未知前缀永可见'
        );
    }

    public function test_enabled_versions_derived_uuid_for_pool_and_us38_only(): void
    {
        $this->setState([
            'enabled' => true,
            'shadow' => false,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ]);

        $byName = collect(ServerService::getAvailableServers($this->makeUser(1)))->keyBy('name');

        // 硬编码向量（Python 手工 HMAC）+ 测试内独立复刻公式，双重对齐同步侧
        $this->assertSame('a67ed176-7484-4390-8558-edb5fe1b5c9c', $byName['cst1-node']['password']);
        $this->assertSame($this->manualDerived('cst1-jp@' . self::CYCLE), $byName['cst1-node']['password']);
        $this->assertSame($this->manualDerived('cst2-us@' . self::CYCLE), $byName['cst2-node']['password']);
        $this->assertSame('524e9e78-c2cd-4644-89a1-65f412617313', $byName['us38-node']['password']);
        $this->assertSame($this->manualDerived('us38-us@' . self::CYCLE), $byName['us38-node']['password']);
        // v6 与未知前缀不带版本，无 derived_code 用基础 UUID
        $this->assertSame($this->manualDerived('cst1v6-jp'), $byName['v6-node']['password']);
        $this->assertSame($this->manualDerived('evoxt-hk'), $byName['unknown-node']['password']);
        $this->assertSame(self::BASE_UUID, $byName['plain-node']['password']);
    }

    public function test_speedtest_account_is_filtered_too(): void
    {
        $this->setState([
            'enabled' => true,
            'shadow' => false,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ]);

        // 测速专用账号：隐藏套餐、权限组加在所有节点上（组 7），不豁免轮换
        $names = array_column(ServerService::getAvailableServers($this->makeUser(7)), 'name');
        $this->assertNotContains('mini-node', $names);
        $this->assertNotContains('cstjp-node', $names);
        $this->assertContains('cst1-node', $names);
        $this->assertContains('us38-node', $names);
    }

    public function test_disabled_and_shadow_behave_exactly_as_before(): void
    {
        $this->setState([
            'enabled' => false,
            'shadow' => true,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ]);

        $servers = ServerService::getAvailableServers($this->makeUser(1));
        $this->assertSame(
            ['cst1-node', 'cst2-node', 'mini-node', 'cstjp-node', 'us38-node', 'v6-node', 'plain-node', 'unknown-node'],
            array_column($servers, 'name'),
            'disabled 不过滤'
        );
        $byName = collect($servers)->keyBy('name');
        $this->assertSame('83ca39d0-1534-417f-b0c2-8883f6f5bec9', $byName['cst1-node']['password'], 'disabled 不加版本后缀');
        $this->assertSame($this->manualDerived('us38-us'), $byName['us38-node']['password']);
    }

    public function test_missing_state_fails_open_with_warning(): void
    {
        Log::spy();

        $servers = ServerService::getAvailableServers($this->makeUser(1));

        $this->assertCount(8, $servers, '状态缺失全暴露');
        $byName = collect($servers)->keyBy('name');
        $this->assertSame('83ca39d0-1534-417f-b0c2-8883f6f5bec9', $byName['cst1-node']['password'], '状态缺失无版本后缀');
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_corrupt_json_fails_open_with_warning(): void
    {
        DB::table('v2_settings')->insert([
            'name' => EntryRotationService::SETTING_KEY,
            'value' => '{"enabled":true,"cycle_id":',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Log::spy();

        $servers = ServerService::getAvailableServers($this->makeUser(1));

        $this->assertCount(8, $servers, 'JSON 损坏全暴露');
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_invalid_fields_fail_open(): void
    {
        $base = [
            'enabled' => true,
            'shadow' => false,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ];
        $cases = [
            'on_duty 含未知入口' => ['on_duty' => ['cst1', 'hk9']],
            'on_duty 为空' => ['on_duty' => []],
            'on_duty 非数组' => ['on_duty' => 'cst1'],
            'cycle_id 含 @' => ['cycle_id' => '2026@1227'],
            'cycle_id 含 |' => ['cycle_id' => '2026|1227'],
            'cycle_id 为空' => ['cycle_id' => ''],
            'grace_days 异常' => ['grace_days' => 'four'],
            'prev_cycle_id 异常' => ['prev_cycle_id' => 'bad|cycle'],
        ];
        foreach ($cases as $label => $override) {
            $this->setState(array_merge($base, $override));
            $servers = ServerService::getAvailableServers($this->makeUser(1));
            $this->assertCount(8, $servers, $label . ' 应 fail-open 全暴露');
            $byName = collect($servers)->keyBy('name');
            $this->assertSame(
                '83ca39d0-1534-417f-b0c2-8883f6f5bec9',
                $byName['cst1-node']['password'],
                $label . ' 应无版本后缀'
            );
        }

        // enabled 非布尔同样 fail-open
        $this->setState(array_merge($base, ['enabled' => 'yes']));
        $this->assertCount(8, ServerService::getAvailableServers($this->makeUser(1)));
    }

    public function test_version_suffix_only_on_subscription_path(): void
    {
        $this->setState([
            'enabled' => true,
            'shadow' => false,
            'cycle_id' => self::CYCLE,
            'on_duty' => ['cst1', 'cst2'],
            'prev_cycle_id' => null,
            'grace_days' => 4,
        ]);

        // 直接调 generateServerPassword（不传周期）不拼版本，
        // 版本拼接只发生在 getAvailableServers 订阅生成路径。
        $server = Server::where('name', 'cst1-node')->firstOrFail();
        $this->assertSame(
            '83ca39d0-1534-417f-b0c2-8883f6f5bec9',
            $server->generateServerPassword($this->makeUser(1))
        );
        $this->assertSame(
            'a67ed176-7484-4390-8558-edb5fe1b5c9c',
            $server->generateServerPassword($this->makeUser(1), self::CYCLE)
        );
    }

    public function test_entry_parsing_edges(): void
    {
        $this->assertSame('cstjp', EntryRotationService::entryOf('cstjp-jp'));
        $this->assertSame('cst1', EntryRotationService::entryOf('cst1-jp'));
        $this->assertSame('cst1v6', EntryRotationService::entryOf('cst1v6-jp'));
        $this->assertNull(EntryRotationService::entryOf('mini'));
        $this->assertNull(EntryRotationService::entryOf(''));
        $this->assertNull(EntryRotationService::entryOf(null));
        $this->assertSame('cst1-jp', EntryRotationService::versionedCode('cst1-jp', null));
        $this->assertSame('cst1v6-jp', EntryRotationService::versionedCode('cst1v6-jp', self::CYCLE));
    }

    /** 独立复刻同步侧公式：HMAC 输入 "v1|<code>|<base uuid 小写>" */
    private function manualDerived(string $code): string
    {
        $mac = hash_hmac('sha256', 'v1|' . $code . '|' . strtolower(self::BASE_UUID), self::SECRET, true);
        $bytes = substr($mac, 0, 16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    private function setState(array $state): void
    {
        Setting::createOrUpdate(
            EntryRotationService::SETTING_KEY,
            json_encode($state, JSON_UNESCAPED_UNICODE)
        );
    }

    private function makeUser(int $groupId): User
    {
        static $seq = 0;
        $seq++;
        return User::create([
            'email' => "rotation-{$groupId}-{$seq}@example.com",
            'password' => 'password',
            'uuid' => self::BASE_UUID,
            'token' => md5('rotation-' . $groupId . '-' . $seq),
            'plan_id' => 2,
            'group_id' => $groupId,
            'transfer_enable' => 0,
            'u' => 0,
            'd' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ]);
    }

    private function makeNodes(): void
    {
        $nodes = [
            ['cst1-node', 'cst1-jp'],
            ['cst2-node', 'cst2-us'],
            ['mini-node', 'mini-hk'],
            ['cstjp-node', 'cstjp-jp'],
            ['us38-node', 'us38-us'],
            ['v6-node', 'cst1v6-jp'],
            ['plain-node', null],
            ['unknown-node', 'evoxt-hk'],
        ];
        foreach ($nodes as $i => [$name, $code]) {
            Server::create([
                'name' => $name,
                'type' => Server::TYPE_VLESS,
                'host' => '127.0.0.1',
                'port' => 443,
                'server_port' => 443,
                'rate' => '1',
                'group_ids' => ['1', '7'],
                'show' => true,
                'sort' => $i + 1,
                'enabled' => true,
                'protocol_settings' => $code === null ? [] : ['derived_code' => $code],
            ]);
        }
    }
}
