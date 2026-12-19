<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\Admin;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\AuthService;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * 后台账号安全：TOTP 算法、两步验证拦截、IP 白名单、登录记录。
 */
class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        admin_setting(['admin_ip_whitelist' => '', 'password_limit_enable' => 0]);
    }

    public function test_totp_matches_rfc6238_vector_and_rejects_replay(): void
    {
        // RFC 6238 附录 B：密钥 "12345678901234567890"，T=59 时 8 位码 94287082，取后 6 位
        $secret = TwoFactorService::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('287082', TwoFactorService::codeAt($secret, 1));
        $this->assertTrue(TwoFactorService::verifyCode($secret, '287082', null, 59));
        $this->assertTrue(TwoFactorService::verifyCode($secret, '287 082', null, 59 + 30)); // 允许 1 个周期误差
        $this->assertFalse(TwoFactorService::verifyCode($secret, '287082', null, 59 + 120));
        $this->assertFalse(TwoFactorService::verifyCode($secret, 'abcdef', null, 59));

        // 同一个码不能用两次
        $this->assertTrue(TwoFactorService::verifyCode($secret, '287082', 7, 59));
        $this->assertFalse(TwoFactorService::verifyCode($secret, '287082', 7, 59));
    }

    public function test_admin_with_2fa_needs_verified_token(): void
    {
        $secret = TwoFactorService::generateSecret();
        $admin = $this->user(['is_admin' => 1, 'two_factor_secret' => Crypt::encryptString($secret), 'two_factor_enabled_at' => time()]);

        $auth = (new AuthService($admin))->generateAuthData();
        $this->assertTrue($auth['two_factor_required']);

        $token = PersonalAccessToken::findToken(str_replace('Bearer ', '', $auth['auth_data']));
        $res = $this->runMiddleware($admin, $token, 'api/v2/admin/user/fetch');
        $this->assertSame(403, $res->getStatusCode());
        $this->assertTrue($res->getData(true)['two_factor_required']);

        // 验证接口本身放行
        $this->assertSame(200, $this->runMiddleware($admin, $token, 'api/v2/admin/security/2fa/verify')->getStatusCode());

        // 输错码有次数限制，输对后令牌被标记
        [$ok] = TwoFactorService::checkUserCode($admin, '000000');
        $this->assertFalse($ok);
        [$ok] = TwoFactorService::checkUserCode($admin, TwoFactorService::codeAt($secret, intdiv(time(), 30)));
        $this->assertTrue($ok);
        TwoFactorService::markTokenVerified($token);
        $this->assertSame(200, $this->runMiddleware($admin, $token->fresh(), 'api/v2/admin/user/fetch')->getStatusCode());

        // 没开两步验证的管理员不受影响；普通用户登录数据不带要求
        $plain = $this->user(['is_admin' => 1]);
        $plainToken = PersonalAccessToken::findToken(str_replace('Bearer ', '', (new AuthService($plain))->generateAuthData()['auth_data']));
        $this->assertSame(200, $this->runMiddleware($plain, $plainToken, 'api/v2/admin/user/fetch')->getStatusCode());
        $this->assertFalse((new AuthService($this->user()))->generateAuthData()['two_factor_required']);
    }

    public function test_two_factor_attempts_are_limited(): void
    {
        $secret = TwoFactorService::generateSecret();
        $admin = $this->user(['is_admin' => 1, 'two_factor_secret' => Crypt::encryptString($secret), 'two_factor_enabled_at' => time()]);
        for ($i = 0; $i < 5; $i++) {
            TwoFactorService::checkUserCode($admin, '000000');
        }
        [$ok, $msg] = TwoFactorService::checkUserCode($admin, TwoFactorService::codeAt($secret, intdiv(time(), 30)));
        $this->assertFalse($ok);
        $this->assertStringContainsString('次数过多', $msg);
    }

    public function test_ip_whitelist_blocks_other_ips(): void
    {
        $admin = $this->user(['is_admin' => 1]);
        $token = PersonalAccessToken::findToken(str_replace('Bearer ', '', (new AuthService($admin))->generateAuthData()['auth_data']));
        admin_setting(['admin_ip_whitelist' => "203.0.113.0/24\n198.51.100.7"]);

        $this->assertSame(200, $this->runMiddleware($admin, $token, 'api/v2/admin/x', '203.0.113.9')->getStatusCode());
        $this->assertSame(200, $this->runMiddleware($admin, $token, 'api/v2/admin/x', '198.51.100.7')->getStatusCode());
        $blocked = $this->runMiddleware($admin, $token, 'api/v2/admin/x', '192.0.2.1');
        $this->assertSame(403, $blocked->getStatusCode());
        $this->assertTrue($blocked->getData(true)['ip_blocked']);

        $this->artisan('admin:security-reset', ['--whitelist' => true])->assertSuccessful();
        $this->assertSame(200, $this->runMiddleware($admin, $token, 'api/v2/admin/x', '192.0.2.1')->getStatusCode());
    }

    public function test_login_records_success_and_wrong_password(): void
    {
        $user = $this->user(['password' => password_hash('right-pass', PASSWORD_DEFAULT)]);
        $service = app(LoginService::class);

        [$ok] = $service->login($user->email, 'wrong-pass');
        $this->assertFalse($ok);
        [$ok] = $service->login($user->email, 'right-pass');
        $this->assertTrue($ok);

        $logs = LoginLog::where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertFalse($logs[0]->success);
        $this->assertTrue($logs[1]->success);
        $this->assertSame('password', $logs[1]->method);
    }

    public function test_security_reset_command_disables_2fa(): void
    {
        $admin = $this->user(['is_admin' => 1, 'two_factor_secret' => Crypt::encryptString('ABC'), 'two_factor_enabled_at' => time()]);
        $this->artisan('admin:security-reset', ['--2fa' => $admin->email])->assertSuccessful();
        $this->assertFalse(TwoFactorService::isEnabled($admin->fresh()));
        $this->assertArrayNotHasKey('two_factor_secret', $admin->fresh()->toArray());
    }

    private function runMiddleware(User $user, PersonalAccessToken $token, string $path, string $ip = '127.0.0.1')
    {
        $request = Request::create('/' . $path, 'POST', [], [], [], ['REMOTE_ADDR' => $ip]);
        $user->withAccessToken($token);
        Auth::guard('sanctum')->setUser($user);
        return (new Admin())->handle($request, fn () => response()->json(['ok' => true]));
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "sec-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0003-%012d', $n), 'token' => md5('sec-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
