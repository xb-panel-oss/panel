<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\UserService;
use App\Services\XingyuSsoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** 星屿 API 内部验证接口（第二期）：签名/IP/限流三重防护，错误不泄露账号存在性。 */
class XingyuBridgeVerifyTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-test-secret-bridge-test-secret-0123456789';
    private const TAIWAN_IP = '82.152.90.210';
    private const URL = '/api/v1/internal/xingyu-api/verify-password';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'xingyu.api_password_verify_secret' => self::SECRET,
            'xingyu.api_bridge_ips' => self::TAIWAN_IP . ',8.218.76.170',
            'xingyu.api_sso_secret' => str_repeat('b', 48),
        ]);
        admin_setting([
            'email_verify' => 1,
            'password_limit_enable' => 1,
            'password_limit_count' => 5,
            'password_limit_expire' => 60,
        ]);
    }

    protected function tearDown(): void
    {
        admin_setting(['email_verify' => 0, 'password_limit_enable' => 0]);
        parent::tearDown();
    }

    private function makeUser(string $email, string $password = 'password1', array $attrs = []): User
    {
        $user = app(UserService::class)->createUser(['email' => $email, 'password' => $password]);
        // 测试库首个用户会被 createUser 设为管理员，默认降回普通用户（attrs 可覆盖）
        $user->forceFill(array_merge(['is_admin' => 0, 'is_staff' => 0], $attrs))->save();
        return $user;
    }

    private function callVerify(array $body, array $opts = []): TestResponse
    {
        $raw = (string) json_encode($body);
        $timestamp = (string) ($opts['timestamp'] ?? time());
        $nonce = $opts['nonce'] ?? bin2hex(random_bytes(16));
        $secret = $opts['secret'] ?? self::SECRET;
        $signature = $opts['signature']
            ?? hash_hmac('sha256', $timestamp . "\n" . $nonce . "\n" . hash('sha256', $raw), $secret);
        $server = [
            'REMOTE_ADDR' => $opts['ip'] ?? self::TAIWAN_IP,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_XINGYU_TIMESTAMP' => $timestamp,
            'HTTP_X_XINGYU_NONCE' => $nonce,
            'HTTP_X_XINGYU_SIGNATURE' => $signature,
        ];
        return $this->call('POST', self::URL, [], [], [], $server, $raw);
    }

    public function test_valid_password_returns_identity_without_hash(): void
    {
        $user = $this->makeUser('a@example.com');
        $res = $this->callVerify(['email' => 'A@Example.com', 'password' => 'password1']);
        $res->assertOk()->assertExactJson([
            'valid' => true,
            'uid' => $user->id,
            'email' => 'a@example.com',
            'email_verified' => true,
            'banned' => false,
        ]);
    }

    public function test_wrong_password_and_unknown_user_unified(): void
    {
        $this->makeUser('a@example.com');
        $this->callVerify(['email' => 'a@example.com', 'password' => 'wrong-pass'])
            ->assertOk()->assertExactJson(['valid' => false]);
        $this->callVerify(['email' => 'nobody@example.com', 'password' => 'password1'])
            ->assertOk()->assertExactJson(['valid' => false]);
    }

    public function test_bad_signature_ip_and_replay_rejected_403(): void
    {
        $this->makeUser('a@example.com');
        $body = ['email' => 'a@example.com', 'password' => 'password1'];
        // 签名错
        $this->callVerify($body, ['secret' => str_repeat('x', 48)])
            ->assertStatus(403)->assertExactJson(['valid' => false]);
        // IP 不在白名单（签名正确也不行）
        $this->callVerify($body, ['ip' => '203.0.113.9'])
            ->assertStatus(403)->assertExactJson(['valid' => false]);
        // 时间戳过期
        $this->callVerify($body, ['timestamp' => time() - 121])
            ->assertStatus(403)->assertExactJson(['valid' => false]);
        // nonce 重放
        $nonce = bin2hex(random_bytes(16));
        $this->callVerify($body, ['nonce' => $nonce])->assertOk();
        $this->callVerify($body, ['nonce' => $nonce])
            ->assertStatus(403)->assertExactJson(['valid' => false]);
    }

    public function test_banned_returned_and_admin_rejected(): void
    {
        $this->makeUser('banned@example.com', 'password1', ['banned' => 1]);
        $this->callVerify(['email' => 'banned@example.com', 'password' => 'password1'])
            ->assertOk()->assertJsonPath('valid', true)->assertJsonPath('banned', true);

        $this->makeUser('admin@example.com', 'password1', ['is_admin' => 1]);
        $this->callVerify(['email' => 'admin@example.com', 'password' => 'password1'])
            ->assertOk()->assertExactJson(['valid' => false]);

        $this->makeUser('staff@example.com', 'password1', ['is_staff' => 1]);
        $this->callVerify(['email' => 'staff@example.com', 'password' => 'password1'])
            ->assertOk()->assertExactJson(['valid' => false]);
    }

    public function test_rate_limit_after_password_limit_count(): void
    {
        $this->makeUser('a@example.com');
        for ($i = 0; $i < 5; $i++) {
            $this->callVerify(['email' => 'a@example.com', 'password' => 'wrong-pass'])
                ->assertOk()->assertExactJson(['valid' => false]);
        }
        // 第 6 次即使密码正确也限流（与商城登录共享 password_limit 计数）
        $this->callVerify(['email' => 'a@example.com', 'password' => 'password1'])
            ->assertStatus(429)->assertExactJson(['valid' => false]);
    }

    public function test_weak_hash_compatible_and_upgraded(): void
    {
        $user = $this->makeUser('old@example.com');
        $user->forceFill([
            'password' => md5('password1'),
            'password_algo' => 'md5',
            'password_salt' => null,
        ])->save();

        $this->callVerify(['email' => 'old@example.com', 'password' => 'password1'])
            ->assertOk()->assertJsonPath('valid', true);

        $user->refresh();
        $this->assertNull($user->password_algo);
        $this->assertTrue(password_verify('password1', $user->password));
    }

    public function test_sso_ticket_carries_email_verified_claim(): void
    {
        $user = $this->makeUser('a@example.com');
        $url = XingyuSsoService::apiLoginUrl($user);
        $this->assertNotNull($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $payload = json_decode((string) base64_decode(strtr(explode('.', $query['ticket'])[1], '-_', '+/')), true);
        $this->assertSame(true, $payload['email_verified'] ?? null);
        $this->assertSame('api.xingyu350.com', $payload['aud'] ?? null);
    }
}
