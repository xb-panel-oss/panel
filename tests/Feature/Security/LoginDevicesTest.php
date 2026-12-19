<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * 登录设备管理：登录令牌记 IP/UA，列表标本机，可下线单个或其他全部，最近使用 IP 跟着请求更新。
 */
class LoginDevicesTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
    private const WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // 不走在线归属地查询
        foreach (['203.0.113.5' => '日本 东京', '198.51.100.7' => '中国 广东 深圳', '192.0.2.9' => '美国 洛杉矶'] as $ip => $region) {
            Cache::put('ip_region:' . $ip, $region, 3600);
        }
    }

    public function test_login_records_device_and_list_marks_current(): void
    {
        $user = $this->user();
        $phone = $this->login($user, '203.0.113.5', self::IPHONE);
        $pc = $this->login($user, '198.51.100.7', self::WINDOWS);
        $legacy = $user->createToken('legacy')->plainTextToken; // 升级前的令牌：没有设备信息

        $row = PersonalAccessToken::findToken($phone);
        $this->assertSame('203.0.113.5', $row->ip);
        $this->assertSame('203.0.113.5', $row->last_ip);
        $this->assertSame(self::IPHONE, $row->ua);

        $list = $this->as($phone, '203.0.113.5')->getJson('/api/v1/user/getActiveSession')->assertOk()->json('data');
        $this->assertCount(3, $list);
        $current = collect($list)->firstWhere('is_current', true);
        $this->assertSame((int) $row->id, $current['id']);
        $this->assertSame('iPhone · Safari', $current['device']['label']);
        $this->assertSame('日本 东京', $current['region']);
        $this->assertSame(1, collect($list)->where('is_current', true)->count());

        $pcRow = collect($list)->firstWhere('id', PersonalAccessToken::findToken($pc)->id);
        $this->assertSame('Windows · Chrome', $pcRow['device']['label']);
        $this->assertSame('中国 广东 深圳', $pcRow['region']);
        $this->assertFalse($pcRow['is_current']);

        $legacyRow = collect($list)->firstWhere('id', PersonalAccessToken::findToken($legacy)->id);
        $this->assertFalse($legacyRow['has_device_info']);
        $this->assertNull($legacyRow['ip']);

        // 不能泄露令牌哈希或名称
        $this->assertArrayNotHasKey('token', $current);
        $this->assertArrayNotHasKey('name', $current);
    }

    public function test_request_from_new_ip_updates_last_ip(): void
    {
        $user = $this->user();
        $phone = $this->login($user, '203.0.113.5', self::IPHONE);

        $list = $this->as($phone, '192.0.2.9')->getJson('/api/v1/user/getActiveSession')->assertOk()->json('data');
        $row = PersonalAccessToken::findToken($phone);
        $this->assertSame('192.0.2.9', $row->last_ip);
        $this->assertSame('203.0.113.5', $row->ip, '登录 IP 不变');
        $this->assertNotNull($row->last_used_at);
        $this->assertSame('192.0.2.9', $list[0]['ip']);
        $this->assertSame('203.0.113.5', $list[0]['login_ip']);
    }

    public function test_remove_one_and_remove_others(): void
    {
        $user = $this->user();
        $other = $this->user();
        $phone = $this->login($user, '203.0.113.5', self::IPHONE);
        $pc = $this->login($user, '198.51.100.7', self::WINDOWS);
        $this->login($user, '192.0.2.9', self::WINDOWS);
        $foreign = $this->login($other, '192.0.2.9', self::WINDOWS);

        // 下线单个
        $pcId = PersonalAccessToken::findToken($pc)->id;
        $this->as($phone, '203.0.113.5')->postJson('/api/v1/user/removeActiveSession', ['session_id' => $pcId])->assertOk();
        $this->assertNull(PersonalAccessToken::find($pcId));

        // 不能下线别人的会话
        $foreignId = PersonalAccessToken::findToken($foreign)->id;
        $this->as($phone, '203.0.113.5')->postJson('/api/v1/user/removeActiveSession', ['session_id' => $foreignId])->assertOk();
        $this->assertNotNull(PersonalAccessToken::find($foreignId));

        // 下线其他所有：只剩本机，别人的不受影响
        $this->as($phone, '203.0.113.5')->postJson('/api/v1/user/removeOtherSessions')->assertOk()->assertJsonPath('data', 1);
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNotNull(PersonalAccessToken::findToken($phone));
        $this->assertNotNull(PersonalAccessToken::find($foreignId));
    }

    private function login(User $user, string $ip, string $ua): string
    {
        $this->app->instance('request', \Illuminate\Http\Request::create('/api/v1/passport/auth/login', 'POST', [], [], [], [
            'REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $ua,
        ]));
        $auth = (new AuthService($user))->generateAuthData();
        return str_replace('Bearer ', '', $auth['auth_data']);
    }

    private function as(string $token, string $ip): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('Authorization', 'Bearer ' . $token);
    }

    private int $seq = 0;

    private function user(): User
    {
        $n = ++$this->seq;
        return User::create([
            'email' => "dev-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0009-%012d', $n), 'token' => md5('dev-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ]);
    }
}
