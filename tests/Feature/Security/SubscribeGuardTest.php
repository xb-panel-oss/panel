<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\SubscribeGuardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 订阅拉取限制：浏览器/未知 UA、机房/代理/自有 IP 不返回内容；
 * 正常客户端 UA + 住宅 IP 放行；管理员/测试账号不拦截。
 */
class SubscribeGuardTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 2000;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(array $extra = []): User
    {
        $n = ++$this->seq;
        $user = User::create(array_merge([
            'email' => "sg-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0007-%012d', $n), 'token' => md5('sg-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 1024, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => 1, 'group_id' => 1,
            'expired_at' => time() + 86400,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $extra));
        // 测试用户 id 必须避开 CityGuard EXCLUDE_IDS（1,2,122,...），否则免检
        $user->forceFill(['id' => $n])->save();
        return $user;
    }

    private function request(string $ua, string $ip): Request
    {
        return Request::create('/api/v1/client/subscribe', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => $ua,
            'REMOTE_ADDR' => $ip,
        ]);
    }

    private function seedIp(string $ip, bool $hosting = false, bool $proxy = false): void
    {
        DB::table('v2_ip_city_cache')->insertOrIgnore([
            'ip' => $ip, 'city_key' => '中国|北京|北京',
            'hosting' => $hosting ? 1 : 0, 'proxy' => $proxy ? 1 : 0,
            'checked_at' => time(),
        ]);
    }

    public function test_browser_ua_blocked(): void
    {
        $user = $this->user();
        $req = $this->request(
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36',
            '45.20.1.1'
        );
        $this->assertSame('browser_ua', SubscribeGuardService::blockedReason($req, $user));
    }

    public function test_unknown_and_empty_ua_blocked(): void
    {
        $user = $this->user();
        $this->assertSame('unknown_ua', SubscribeGuardService::blockedReason(
            $this->request('curl/8.0', '45.20.1.2'), $user));
        $this->assertSame('unknown_ua', SubscribeGuardService::blockedReason(
            $this->request('', '45.20.1.3'), $user));
    }

    public function test_client_ua_residential_allowed(): void
    {
        $user = $this->user();
        $this->seedIp('45.20.1.4');
        foreach (['ClashMetaForAndroid/2.0', 'Shadowrocket/2.2', 'v2rayNG/1.8', 'FlClash/0.8', 'sing-box 1.9', 'Stash/2.0'] as $ua) {
            $this->assertNull(
                SubscribeGuardService::blockedReason($this->request($ua, '45.20.1.4'), $user),
                $ua
            );
        }
    }

    public function test_hosting_and_proxy_ip_blocked(): void
    {
        $user = $this->user();
        $this->seedIp('45.20.1.5', hosting: true);
        $this->seedIp('45.20.1.6', proxy: true);
        $this->assertSame('hosting_ip', SubscribeGuardService::blockedReason(
            $this->request('Clash/1.0', '45.20.1.5'), $user));
        $this->assertSame('proxy_ip', SubscribeGuardService::blockedReason(
            $this->request('Clash/1.0', '45.20.1.6'), $user));
    }

    public function test_own_ip_blocked_and_private_allowed(): void
    {
        admin_setting(['own_node_ips' => '45.20.9.9']);
        Cache::forget('own_node_ips');
        $user = $this->user();
        $this->assertSame('own_ip', SubscribeGuardService::blockedReason(
            $this->request('Clash/1.0', '45.20.9.9'), $user));
        // 本机/内网预生成放行
        $this->assertNull(SubscribeGuardService::blockedReason(
            $this->request('Clash/1.0', '127.0.0.1'), $user));
    }

    public function test_admin_not_blocked(): void
    {
        $admin = $this->user(['is_admin' => 1]);
        $req = $this->request('Mozilla/5.0 AppleWebKit/537.36', '45.20.1.7');
        $this->assertNull(SubscribeGuardService::blockedReason($req, $admin));
    }
}
