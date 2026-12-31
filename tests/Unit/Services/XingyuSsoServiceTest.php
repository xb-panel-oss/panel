<?php

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\XingyuSsoService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class XingyuSsoServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['xingyu.sso_secret' => str_repeat('a', 48)]);
    }

    public function test_sign_and_verify_once(): void
    {
        $user = new User(['email' => 'Test@Example.com']);
        $user->id = 1001;
        $ticket = XingyuSsoService::sign($user, XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS);
        $this->assertNotNull($ticket);
        $data = XingyuSsoService::verify($ticket, XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS);
        $this->assertSame('test@example.com', $data['email'] ?? null);
        $this->assertSame(1001, $data['uid'] ?? null);
        // nonce 单次：重放拒绝
        $this->assertNull(XingyuSsoService::verify($ticket, XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS));
    }

    public function test_wrong_aud_rejected(): void
    {
        $user = new User(['email' => 'a@b.com']);
        $user->id = 1002;
        $ticket = XingyuSsoService::sign($user, XingyuSsoService::AI_ISS, XingyuSsoService::MAIN_ISS);
        $this->assertNull(XingyuSsoService::verify($ticket, XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS));
    }

    public function test_tampered_rejected(): void
    {
        $user = new User(['email' => 'a@b.com']);
        $user->id = 1003;
        $ticket = XingyuSsoService::sign($user, XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS);
        $this->assertNull(XingyuSsoService::verify($ticket . 'x', XingyuSsoService::MAIN_ISS, XingyuSsoService::AI_ISS));
    }

    public function test_api_ticket_uses_isolated_secret(): void
    {
        config(['xingyu.api_sso_secret' => str_repeat('b', 48)]);
        $user = new User(['email' => 'api@example.com']);
        $user->id = 1004;
        $url = XingyuSsoService::apiLoginUrl($user);
        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://api.xingyu350.com/auth/bridge?ticket=', $url);
        // 未配 API 密钥时拒绝签发，不回退星屿AI 密钥
        config(['xingyu.api_sso_secret' => null]);
        $this->assertNull(XingyuSsoService::apiLoginUrl($user));
    }
}
