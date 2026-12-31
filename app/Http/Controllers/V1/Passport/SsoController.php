<?php

namespace App\Http\Controllers\V1\Passport;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\RegisterService;
use App\Services\AuthService;
use App\Services\BlacklistService;
use App\Services\LoginLogService;
use App\Services\UserService;
use App\Services\XingyuSsoService;
use App\Utils\CacheKey;
use App\Utils\Helper;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** 星屿AI 商城账号互通：签票跳 AI、验 AI 票据回调登录主商城。 */
class SsoController extends Controller
{
    /** 已登录用户拿跳星屿 API 的带票据 URL（60 秒、单次，独立密钥） */
    public function apiUrl(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'unauthorized'], 401);
        }
        if ($user->banned) {
            return response()->json(['message' => __('Your account has been suspended')], 403);
        }
        $url = XingyuSsoService::apiLoginUrl($user);
        if (!$url) {
            return response()->json(['message' => 'sso not configured'], 503);
        }
        return $this->success(['url' => $url]);
    }

    /** 已登录用户拿跳 AI 商城的带票据 URL（60 秒、单次） */
    public function aiUrl(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'unauthorized'], 401);
        }
        // 用 403 + 明确提示：前端把 401 当登录失效处理，会误清令牌
        if ($user->banned) {
            return response()->json(['message' => __('Your account has been suspended')], 403);
        }
        $url = XingyuSsoService::aiLoginUrl($user);
        if (!$url) {
            return response()->json(['message' => 'sso not configured'], 503);
        }
        return $this->success(['url' => $url]);
    }

    /**
     * AI 商城跳回主商城：GET /api/v1/passport/auth/xingyuCallback?ticket=<JWT>
     * 验 iss=ai.xingyu350.com aud=xingyu350.com，找到主站账号后走现有邮件链接登录的 verify 流程进前端。
     *
     * 票据带 main_uid（已绑定的主站用户 id）时只认这个 id：不存在就拒绝，不退回邮箱匹配，也不建号，
     * 避免任一站改过邮箱后登进别人的账号。没带时才按邮箱关联已有账号，无则建号。
     *
     * 票据必须声明 email_verified=true（AI 站确认过这个邮箱归本人），
     * 否则任何人在 AI 站填别人的邮箱注册，就能登录别人的主站账号。
     */
    public function xingyuCallback(Request $request)
    {
        $ticket = $request->input('ticket');
        $data = is_string($ticket) && $ticket !== ''
            ? XingyuSsoService::verify($ticket, XingyuSsoService::AI_ISS, XingyuSsoService::MAIN_ISS)
            : null;
        if (!$data) {
            return $this->ssoFailed($request, 401, 'expired', '登录票据无效或已过期');
        }
        if (($data['email_verified'] ?? null) !== true) {
            return $this->ssoFailed($request, 403, 'unverified', '星屿AI账号的邮箱还没有验证');
        }
        if ($blocked = BlacklistService::check($request->ip())) {
            return $this->ssoFailed($request, 403, 'blocked', (string) $blocked[1]);
        }

        $email = User::normalizeEmail((string) $data['email']);
        if (array_key_exists('main_uid', $data)) {
            $uid = $data['main_uid'];
            $user = is_int($uid) && $uid > 0 ? User::find($uid) : null;
            if (!$user) {
                return $this->ssoFailed($request, 403, 'unlinked', '绑定的主站账号不存在');
            }
        } else {
            $user = User::byEmail($email)->first();
        }
        if (!$user) {
            // 自动建号等同注册，注册黑名单、邮箱限制、停止注册、付费用户满员、强制邀请码都要照样生效
            $blocked = app(RegisterService::class)->checkEligibility($email, $request->ip());
            if (!$blocked && (int) admin_setting('invite_force', 0)) {
                $blocked = [422, __('You must use the invitation code to register')];
            }
            if ($blocked) {
                return $this->ssoFailed($request, 403, 'register', (string) $blocked[1]);
            }
            $user = $this->createSsoUser($email, $request);
        }
        if ($user->banned) {
            return $this->ssoFailed($request, 403, 'banned', __('Your account has been suspended'));
        }
        // 管理员、员工不走互通登录：AI 站出问题时不能连带拿到后台权限
        if ($user->is_admin || $user->is_staff) {
            LoginLogService::record($user, LoginLogService::METHOD_SSO, false, $request);
            return $this->ssoFailed($request, 403, 'admin', '管理员账号请用密码登录');
        }
        $user->last_login_at = time();
        $user->save();
        LoginLogService::record($user, LoginLogService::METHOD_SSO, true, $request);

        if ($this->wantsJsonReply($request)) {
            return $this->success((new AuthService($user))->generateAuthData());
        }
        $code = Helper::guid();
        Cache::put(CacheKey::get('TEMP_TOKEN', $code), $user->id, 60);
        return $this->toFrontend('/#/login?verify=' . $code . '&redirect=dashboard&from=ai');
    }

    private function createSsoUser(string $email, Request $request): User
    {
        $user = app(UserService::class)->createUser([
            'email' => $email,
            'password' => Str::random(32),
        ]);
        $user->register_ip = substr((string) $request->ip(), 0, 64) ?: null;
        try {
            $user->save();
        } catch (UniqueConstraintViolationException $e) {
            // 同一用户两个标签页同时跳回：另一个请求已经建好了
            return User::byEmail($email)->first() ?? throw $e;
        }
        return $user;
    }

    /** 浏览器跳转失败时回登录页说明原因，不把用户留在一页 JSON 上 */
    private function ssoFailed(Request $request, int $status, string $reason, string $message)
    {
        if ($this->wantsJsonReply($request)) {
            return response()->json(['message' => $message, 'reason' => $reason], $status);
        }
        return $this->toFrontend('/#/login?sso_error=' . $reason);
    }

    /**
     * 浏览器跳转过来的要回前端页面，服务端 POST 或显式 format=json 的才返回 JSON。
     * 不能用 expectsJson()：api 路由组的 ForceJson 把所有请求的 Accept 都改成了 JSON，浏览器会停在一页 JSON 上。
     */
    private function wantsJsonReply(Request $request): bool
    {
        if ($request->input('format') === 'json') {
            return true;
        }
        return !$request->isMethod('GET') && $request->header('Sec-Fetch-Mode') !== 'navigate';
    }

    private function toFrontend(string $path)
    {
        return redirect()->to(admin_setting('app_url') ? admin_setting('app_url') . $path : url($path));
    }
}
