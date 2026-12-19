<?php

namespace App\Http\Middleware;

use App\Models\BalanceLog;
use App\Services\AdminSecurityService;
use App\Services\TwoFactorService;
use App\Support\AdminPermission;
use App\Support\BalanceLogContext;
use Illuminate\Support\Facades\Auth;
use Closure;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class Admin
{
    /** 未通过两步验证时仍可访问的接口（相对后台前缀） */
    private const TWO_FACTOR_EXEMPT = ['security/2fa/verify'];

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        /** @var User|null $user */
        $user = Auth::guard('sanctum')->user();

        if (!$user || !$user->is_admin) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!AdminSecurityService::ipAllowed($request->ip())) {
            return response()->json([
                'message' => '当前 IP（' . $request->ip() . '）不在后台白名单内',
                'ip_blocked' => true,
            ], 403);
        }

        if (TwoFactorService::isEnabled($user) && !$this->isExempt($request)) {
            /** @var mixed $token 用 cookie 登录时可能是 TransientToken */
            $token = $user->currentAccessToken();
            if (!$token instanceof PersonalAccessToken || !TwoFactorService::tokenVerified($token)) {
                return response()->json([
                    'message' => '请先完成两步验证',
                    'two_factor_required' => true,
                ], 403);
            }
        }

        $relative = AdminPermission::relativePath($request->path());
        if (!AdminPermission::allows($user, $relative, $request->method())) {
            $module = AdminPermission::moduleFor($relative);
            return response()->json([
                'message' => $module
                    ? '没有「' . AdminPermission::MODULES[$module]['label'] . '」权限，请联系超级管理员开通'
                    : '只有超级管理员可以进行这个操作',
                'forbidden' => true,
            ], 403);
        }

        // 后台请求里改了余额，默认记为「后台调整」，操作人是当前管理员
        app(BalanceLogContext::class)->setDefault([
            'type' => BalanceLog::TYPE_ADMIN,
            'operator_id' => $user->id,
        ]);

        return $next($request);
    }

    private function isExempt($request): bool
    {
        $path = trim($request->path(), '/');
        foreach (self::TWO_FACTOR_EXEMPT as $suffix) {
            if (str_ends_with($path, '/' . $suffix)) {
                return true;
            }
        }
        return false;
    }
}
