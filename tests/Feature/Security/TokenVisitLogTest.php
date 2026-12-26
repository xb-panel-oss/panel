<?php

namespace Tests\Feature\Security;

use App\Models\LoginLog;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 令牌自动登录：每天首次访问记一条登录记录，持续访问时最后登录时间跟着走。
 */
class TokenVisitLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_first_visit_of_the_day_is_logged_once(): void
    {
        [$user, $token] = $this->loggedIn(strtotime('yesterday noon'));
        $updatedAt = DB::table('v2_user')->where('id', $user->id)->value('updated_at');

        $this->visit($token);
        $this->visit($token);
        $this->visit($token);

        $logs = LoginLog::where('user_id', $user->id)->get();
        $this->assertCount(1, $logs);
        $this->assertSame('token', $logs[0]->method);
        $this->assertTrue($logs[0]->success);
        $this->assertSame('203.0.113.5', $logs[0]->ip);
        $this->assertEqualsWithDelta(time(), $this->lastLogin($user), 5);
        $this->assertSame($updatedAt, DB::table('v2_user')->where('id', $user->id)->value('updated_at'), '不改用户资料的更新时间');
    }

    public function test_user_without_last_login_is_logged(): void
    {
        [$user, $token] = $this->loggedIn(null);
        $this->visit($token);
        $this->assertSame(1, LoginLog::where('user_id', $user->id)->count());
        $this->assertNotNull($this->lastLogin($user));
    }

    public function test_later_visit_same_day_only_refreshes_last_login(): void
    {
        if (time() - strtotime('today') < 1300) {
            $this->markTestSkipped('刚过零点，凑不出当天 20 分钟前的登录');
        }
        [$user, $token] = $this->loggedIn(time() - 1200);
        $this->visit($token);
        $this->assertSame(0, LoginLog::where('user_id', $user->id)->count());
        $this->assertEqualsWithDelta(time(), $this->lastLogin($user), 5);

        // 10 分钟内不重复写库
        $recent = time() - 300;
        DB::table('v2_user')->where('id', $user->id)->update(['last_login_at' => $recent]);
        $this->visit($token);
        $this->assertSame($recent, $this->lastLogin($user));
    }

    public function test_mail_link_login_updates_last_login_without_extra_visit_log(): void
    {
        [$user] = $this->loggedIn(strtotime('yesterday noon'));
        Cache::put(\App\Utils\CacheKey::get('TEMP_TOKEN', 'abc'), $user->id, 60);
        $auth = $this->getJson('/api/v1/passport/auth/token2Login?verify=abc')->assertOk()->json('data.auth_data');
        $this->assertEqualsWithDelta(time(), $this->lastLogin($user), 5);

        $this->visit($auth);
        $this->assertSame(['mail_link'], LoginLog::where('user_id', $user->id)->pluck('method')->all());
    }

    /** @return array{0: User, 1: string} */
    private function loggedIn(?int $lastLoginAt): array
    {
        $user = User::create([
            'email' => 'visit' . uniqid() . '@example.com',
            'password' => password_hash('password123', PASSWORD_DEFAULT),
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'token' => md5(uniqid('', true)),
        ]);
        $token = (new AuthService($user))->generateAuthData()['auth_data'];
        DB::table('v2_user')->where('id', $user->id)->update(['last_login_at' => $lastLoginAt]);
        return [$user, $token];
    }

    private function lastLogin(User $user): ?int
    {
        $v = DB::table('v2_user')->where('id', $user->id)->value('last_login_at');
        return $v === null ? null : (int) $v;
    }

    private function visit(string $token): void
    {
        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->withHeaders(['Authorization' => $token])
            ->getJson('/api/v1/user/checkLogin')
            ->assertOk();
    }
}
