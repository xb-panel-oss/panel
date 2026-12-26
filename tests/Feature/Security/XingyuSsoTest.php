<?php

namespace Tests\Feature\Security;

use App\Models\LoginLog;
use App\Models\User;
use App\Services\AuthService;
use App\Services\UserService;
use App\Services\XingyuSsoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** 星屿AI 票据登录主站：不能冒登别人、不能进管理员账号、不能绕过注册限制。 */
class XingyuSsoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-secret-test-secret-test-secret-test';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['xingyu.sso_secret' => self::SECRET]);
        admin_setting(['stop_register' => 0, 'invite_force' => 0, 'app_url' => '', 'blacklist_ips' => []]);
    }

    protected function tearDown(): void
    {
        // admin_setting 存在 Redis 里，不随数据库回滚
        admin_setting(['stop_register' => 0, 'invite_force' => 0, 'blacklist_ips' => []]);
        parent::tearDown();
    }

    private function ticket(string $email, array $override = []): string
    {
        $b64 = fn (string $raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $body = $b64('{"alg":"HS256","typ":"JWT"}') . '.' . $b64((string) json_encode($override + [
            'iss' => XingyuSsoService::AI_ISS,
            'aud' => XingyuSsoService::MAIN_ISS,
            'sub' => '9',
            'email' => $email,
            'email_verified' => true,
            'iat' => time(),
            'exp' => time() + 60,
            'nonce' => bin2hex(random_bytes(16)),
        ]));
        return $body . '.' . $b64(hash_hmac('sha256', $body, self::SECRET, true));
    }

    private function ssoCallback(string $ticket): TestResponse
    {
        return $this->get('/api/v1/passport/auth/xingyuCallback?ticket=' . urlencode($ticket));
    }

    private function makeUser(string $email, array $attrs = []): User
    {
        $user = app(UserService::class)->createUser(['email' => $email, 'password' => 'password1']);
        $user->forceFill($attrs)->save();
        return $user;
    }

    private function assertFailed(TestResponse $res, string $reason): void
    {
        $res->assertRedirect();
        $this->assertStringEndsWith('/#/login?sso_error=' . $reason, (string) $res->headers->get('Location'));
    }

    public function test_verified_ticket_logs_in_once(): void
    {
        $user = $this->makeUser('a@example.com');
        $ticket = $this->ticket('A@Example.com');
        $location = (string) $this->ssoCallback($ticket)->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('~/#/login\?verify=[^&]+&redirect=dashboard&from=ai$~', $location);
        $this->assertSame(1, LoginLog::where('user_id', $user->id)->where('method', 'xingyu_sso')->where('success', true)->count());

        $this->assertFailed($this->ssoCallback($ticket), 'expired');
    }

    public function test_unverified_email_cannot_take_over_account(): void
    {
        $this->makeUser('victim@example.com');
        $this->assertFailed($this->ssoCallback($this->ticket('victim@example.com', ['email_verified' => false])), 'unverified');
        $this->assertFailed($this->ssoCallback($this->ticket('victim@example.com', ['email_verified' => null])), 'unverified');
        $this->assertSame(0, LoginLog::count());
    }

    public function test_admin_staff_and_banned_are_refused(): void
    {
        $this->makeUser('admin@example.com', ['is_admin' => 1]);
        $this->makeUser('staff@example.com', ['is_staff' => 1]);
        $this->makeUser('banned@example.com', ['banned' => 1]);
        $this->assertFailed($this->ssoCallback($this->ticket('admin@example.com')), 'admin');
        $this->assertFailed($this->ssoCallback($this->ticket('staff@example.com')), 'admin');
        $this->assertFailed($this->ssoCallback($this->ticket('banned@example.com')), 'banned');
        // JSON 方式同样拦
        $this->postJson('/api/v1/passport/auth/xingyuCallback', ['ticket' => $this->ticket('admin@example.com')])
            ->assertStatus(403)->assertJsonPath('reason', 'admin');
    }

    public function test_auto_register_follows_register_rules(): void
    {
        admin_setting(['stop_register' => 1]);
        $this->assertFailed($this->ssoCallback($this->ticket('new@example.com')), 'register');
        admin_setting(['stop_register' => 0, 'invite_force' => 1]);
        $this->assertFailed($this->ssoCallback($this->ticket('new@example.com')), 'register');
        $this->assertFalse(User::byEmail('new@example.com')->exists());

        admin_setting(['invite_force' => 0]);
        $this->assertStringContainsString('verify=', (string) $this->ssoCallback($this->ticket('new@example.com'))->headers->get('Location'));
        $this->assertTrue(User::byEmail('new@example.com')->exists());
    }

    public function test_main_uid_wins_over_email(): void
    {
        $bound = $this->makeUser('renamed@example.com');
        $other = $this->makeUser('old@example.com');
        $res = $this->ssoCallback($this->ticket('old@example.com', ['main_uid' => $bound->id]));
        $this->assertStringContainsString('verify=', (string) $res->headers->get('Location'));
        $this->assertSame(1, LoginLog::where('user_id', $bound->id)->where('success', true)->count());
        $this->assertSame(0, LoginLog::where('user_id', $other->id)->count());
    }

    public function test_bad_main_uid_never_falls_back_to_email(): void
    {
        $user = $this->makeUser('a@example.com');
        foreach ([999999, 0, -1, null, (string) $user->id, true, [$user->id]] as $uid) {
            $this->assertFailed($this->ssoCallback($this->ticket('a@example.com', ['main_uid' => $uid])), 'unlinked');
        }
        $this->assertFailed($this->ssoCallback($this->ticket('new@example.com', ['main_uid' => 999999])), 'unlinked');
        $this->assertFalse(User::byEmail('new@example.com')->exists());
        $this->assertSame(0, LoginLog::count());
    }

    public function test_main_uid_keeps_account_checks(): void
    {
        $admin = $this->makeUser('admin@example.com', ['is_admin' => 1]);
        $staff = $this->makeUser('staff@example.com', ['is_staff' => 1]);
        $banned = $this->makeUser('banned@example.com', ['banned' => 1]);
        $user = $this->makeUser('a@example.com');
        $this->assertFailed($this->ssoCallback($this->ticket('x@example.com', ['main_uid' => $admin->id])), 'admin');
        $this->assertFailed($this->ssoCallback($this->ticket('x@example.com', ['main_uid' => $staff->id])), 'admin');
        $this->assertFailed($this->ssoCallback($this->ticket('x@example.com', ['main_uid' => $banned->id])), 'banned');
        $this->assertFailed($this->ssoCallback($this->ticket('x@example.com', ['main_uid' => $user->id, 'email_verified' => false])), 'unverified');
    }

    public function test_server_post_still_gets_json(): void
    {
        $this->makeUser('a@example.com');
        $res = $this->postJson('/api/v1/passport/auth/xingyuCallback', ['ticket' => $this->ticket('a@example.com')])->assertOk();
        $this->assertStringStartsWith('Bearer ', (string) $res->json('data.auth_data'));
    }

    public function test_blocked_ip_and_wrong_target_are_refused(): void
    {
        $this->makeUser('a@example.com');
        $this->assertFailed($this->ssoCallback($this->ticket('a@example.com', ['aud' => 'other.com'])), 'expired');
        $this->assertFailed($this->ssoCallback($this->ticket('a@example.com', ['exp' => time() - 5])), 'expired');
        admin_setting(['blacklist_ips' => ['127.0.0.1']]);
        $this->assertFailed($this->ssoCallback($this->ticket('a@example.com')), 'blocked');
    }

    public function test_ai_url_for_banned_user_is_not_treated_as_expired_login(): void
    {
        $user = $this->makeUser('a@example.com');
        $auth = (new AuthService($user))->generateAuthData()['auth_data'];
        $url = $this->getJson('/api/v1/user/sso/aiUrl', ['Authorization' => $auth])->assertOk()->json('data.url');
        $this->assertStringStartsWith('https://ai.xingyu350.com/auth/xingyu/callback?ticket=', $url);

        $user->forceFill(['banned' => 1])->save();
        $this->app['auth']->forgetGuards();
        $res = $this->getJson('/api/v1/user/sso/aiUrl', ['Authorization' => $auth])->assertStatus(403);
        $this->assertStringNotContainsString('未登录', (string) $res->json('message'));
    }
}
