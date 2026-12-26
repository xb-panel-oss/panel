<?php

namespace App\Http\Controllers\V1\Passport;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthService;
use App\Services\LoginLogService;
use App\Services\UserService;
use App\Services\XingyuSsoService;
use App\Utils\CacheKey;
use App\Utils\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** 星屿AI 商城账号互通：签票跳 AI、验 AI 票据回调登录主商城。 */
class SsoController extends Controller
{
    /** 已登录用户拿跳 AI 商城的带票据 URL（60 秒、单次） */
    public function aiUrl(Request $request)
    {
        $user = $request->user();
        if (!$user || $user->banned) {
            return response()->json(['message' => 'unauthorized'], 401);
        }
        $url = XingyuSsoService::aiLoginUrl($user);
        if (!$url) {
            return response()->json(['message' => 'sso not configured'], 503);
        }
        return $this->success(['url' => $url]);
    }

    /**
     * AI 商城跳回主商城：GET /api/v1/passport/auth/xingyuCallback?ticket=<JWT>
     * 验 iss=ai.xingyu350.com aud=xingyu350.com，按邮箱关联已有账号，无则建号，
     * 然后走现有邮件链接登录的 verify 流程进前端。
     */
    public function xingyuCallback(Request $request)
    {
        $ticket = (string) $request->input('ticket', '');
        $data = $ticket !== ''
            ? XingyuSsoService::verify($ticket, XingyuSsoService::AI_ISS, XingyuSsoService::MAIN_ISS)
            : null;
        if (!$data) {
            return response()->json(['message' => 'ticket invalid or expired'], 401);
        }
        $email = User::normalizeEmail((string) $data['email']);
        $user = User::byEmail($email)->first();
        if (!$user) {
            $user = app(UserService::class)->createUser([
                'email' => $email,
                'password' => Str::random(32),
            ]);
            $user->register_ip = substr((string) $request->ip(), 0, 64) ?: null;
            $user->save();
        }
        if ($user->banned) {
            return response()->json(['message' => 'user banned'], 403);
        }
        $user->last_login_at = time();
        $user->save();
        LoginLogService::record($user, LoginLogService::METHOD_SSO, true, $request);

        if ($request->expectsJson() || $request->input('format') === 'json') {
            return $this->success((new AuthService($user))->generateAuthData());
        }
        $code = Helper::guid();
        Cache::put(CacheKey::get('TEMP_TOKEN', $code), $user->id, 300);
        $redirect = '/#/login?verify=' . $code . '&redirect=dashboard';
        return redirect()->to(admin_setting('app_url') ? admin_setting('app_url') . $redirect : url($redirect));
    }
}
