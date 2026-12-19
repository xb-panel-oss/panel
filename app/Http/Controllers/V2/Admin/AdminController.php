<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\AuthService;
use App\Services\TwoFactorService;
use App\Support\AdminPermission;
use Illuminate\Http\Request;

/**
 * 管理员与权限（只有超级管理员能用，接口不属于任何模块）。
 */
class AdminController extends Controller
{
    public function fetch()
    {
        $admins = User::where('is_admin', 1)->orderBy('id')->get();
        $lastLogin = LoginLog::query()->toBase()
            ->whereIn('user_id', $admins->pluck('id'))
            ->where('success', true)
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(created_at) as last_at')
            ->pluck('last_at', 'user_id');
        $data = $admins->map(fn (User $u) => [
            'id' => $u->id,
            'email' => $u->email,
            'super' => AdminPermission::isSuper($u),
            'modules' => AdminPermission::modules($u) ?? [],
            'two_factor' => TwoFactorService::isEnabled($u),
            'telegram_bound' => (bool) $u->telegram_id,
            'banned' => (bool) $u->banned,
            'last_login_at' => isset($lastLogin[$u->id]) ? (int) $lastLogin[$u->id] : null,
        ])->values();
        return $this->success([
            'admins' => $data,
            'modules' => collect(AdminPermission::MODULES)->map(fn ($m, $k) => ['key' => $k, 'label' => $m['label'], 'desc' => $m['desc']])->values(),
            'presets' => collect(AdminPermission::PRESETS)->map(fn ($p, $k) => ['key' => $k, 'label' => $p['label'], 'modules' => $p['modules']])->values(),
        ]);
    }

    /** 新增或修改管理员：super=true 为超级管理员，否则按 modules 授权 */
    public function save(Request $request)
    {
        $request->validate([
            'email' => 'required|string|max:128',
            'super' => 'required|boolean',
            'modules' => 'nullable|array',
            'modules.*' => 'string',
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $target = User::byEmail((string) $request->input('email'))->first();
        if (!$target) {
            return $this->fail([400202, '没有这个邮箱的用户，请先让对方注册账号']);
        }
        $super = $request->boolean('super');
        $modules = AdminPermission::normalize((array) $request->input('modules', []));
        if (!$super && !$modules) {
            return $this->fail([422, '请至少勾选一个功能模块']);
        }
        if ($target->id === $actor->id && !$super) {
            return $this->fail([400, '不能降低自己的权限']);
        }
        if (!$super && AdminPermission::isSuper($target) && AdminPermission::superCount() <= 1) {
            return $this->fail([400, '至少要保留一个超级管理员']);
        }
        if ($target->banned) {
            return $this->fail([400, '这个账号已被封禁，请先解封']);
        }
        $target->is_admin = 1;
        $target->admin_modules = $super ? null : json_encode($modules);
        $target->save();
        return $this->success(true);
    }

    /** 移除管理员身份，并让对方所有登录失效 */
    public function remove(Request $request)
    {
        $request->validate(['id' => 'required|integer']);
        /** @var User $actor */
        $actor = $request->user();
        $target = User::find((int) $request->input('id'));
        if (!$target || !$target->is_admin) {
            return $this->fail([400202, '管理员不存在']);
        }
        if ($target->id === $actor->id) {
            return $this->fail([400, '不能移除自己']);
        }
        if (AdminPermission::isSuper($target) && AdminPermission::superCount() <= 1) {
            return $this->fail([400, '至少要保留一个超级管理员']);
        }
        $target->is_admin = 0;
        $target->admin_modules = null;
        $target->save();
        (new AuthService($target))->removeAllSessions();
        return $this->success(true);
    }
}
