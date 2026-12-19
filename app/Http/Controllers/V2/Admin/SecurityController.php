<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\AdminSecurityService;
use App\Services\IpRegionService;
use App\Services\LoginLogService;
use App\Services\TwoFactorService;
use App\Support\AdminPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * 后台「账号安全」：两步验证、后台 IP 白名单、新 IP 登录提醒、登录记录。
 */
class SecurityController extends Controller
{
    private const PENDING_TTL = 600;

    /** 当前管理员的身份和可用模块，前端据此过滤菜单 */
    public function me(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        $super = AdminPermission::isSuper($user);
        return $this->success([
            'id' => $user->id,
            'email' => $user->email,
            'super' => $super,
            'modules' => $super ? array_keys(AdminPermission::MODULES) : (AdminPermission::modules($user) ?? []),
        ]);
    }

    public function status(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        return $this->success([
            'enabled' => TwoFactorService::isEnabled($user),
            'enabled_at' => $user->two_factor_enabled_at ? (int) $user->two_factor_enabled_at : null,
            'email' => $user->email,
        ]);
    }

    /** 生成新密钥（10 分钟内输入验证码确认才会生效） */
    public function setup(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        if (TwoFactorService::isEnabled($user)) {
            return $this->fail([400, '已开启两步验证，如需更换请先关闭']);
        }
        $secret = TwoFactorService::generateSecret();
        Cache::put($this->pendingKey($user), $secret, self::PENDING_TTL);
        $url = TwoFactorService::otpauthUrl($secret, $user->email);
        return $this->success([
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'otpauth_url' => $url,
            'qr_svg' => TwoFactorService::qrSvg($url),
            'expires_in' => self::PENDING_TTL,
        ]);
    }

    public function enable(Request $request)
    {
        $request->validate(['code' => 'required|string|max:16']);
        /** @var User $user */
        $user = $request->user();
        if (TwoFactorService::isEnabled($user)) {
            return $this->fail([400, '已经开启了']);
        }
        $secret = Cache::get($this->pendingKey($user));
        if (!is_string($secret) || $secret === '') {
            return $this->fail([400, '二维码已过期，请重新生成']);
        }
        if (!TwoFactorService::verifyCode($secret, (string) $request->input('code'), $user->id)) {
            return $this->fail([400, '验证码不正确，请确认手机时间准确后重试']);
        }
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_enabled_at' => time(),
        ])->save();
        Cache::forget($this->pendingKey($user));

        // 当前这次登录直接视为已验证；其他设备上的登录需要重新输入验证码
        /** @var mixed $token 用 cookie 登录时可能是 TransientToken */
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            TwoFactorService::markTokenVerified($token);
        }
        return $this->success(true);
    }

    public function disable(Request $request)
    {
        $request->validate(['code' => 'required|string|max:16']);
        /** @var User $user */
        $user = $request->user();
        if (!TwoFactorService::isEnabled($user)) {
            return $this->success(true);
        }
        [$ok, $message] = TwoFactorService::checkUserCode($user, (string) $request->input('code'));
        if (!$ok) {
            return $this->fail([400, $message]);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_enabled_at' => null])->save();
        return $this->success(true);
    }

    /** 登录后输入验证码，给当前令牌加上「已通过两步验证」 */
    public function verify(Request $request)
    {
        $request->validate(['code' => 'required|string|max:16']);
        /** @var User $user */
        $user = $request->user();
        /** @var mixed $token 用 cookie 登录时可能是 TransientToken */
        $token = $user->currentAccessToken();
        if (!$token instanceof PersonalAccessToken) {
            return $this->fail([400, '当前登录方式不支持两步验证，请重新登录']);
        }
        if (!TwoFactorService::isEnabled($user)) {
            return $this->success(true);
        }
        [$ok, $message] = TwoFactorService::checkUserCode($user, (string) $request->input('code'));
        LoginLogService::record($user, LoginLogService::METHOD_TWO_FACTOR, $ok, $request);
        if (!$ok) {
            return $this->fail([400, $message]);
        }
        TwoFactorService::markTokenVerified($token);
        return $this->success(true);
    }

    public function settings(Request $request)
    {
        $user = $request->user();
        return $this->success([
            'admin_ip_whitelist' => implode("\n", AdminSecurityService::whitelist()),
            'admin_login_alert' => (bool) (int) admin_setting('admin_login_alert', 1),
            'telegram_enabled' => (bool) admin_setting('telegram_bot_enable', 0),
            'telegram_bound' => !empty($user->telegram_id),
            'current_ip' => $request->ip(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $request->validate([
            'admin_ip_whitelist' => 'nullable|string|max:4000',
            'admin_login_alert' => 'nullable|boolean',
        ]);
        $list = AdminSecurityService::parseList((string) $request->input('admin_ip_whitelist', ''));
        foreach ($list as $entry) {
            if (!AdminSecurityService::isValidEntry($entry)) {
                return $this->fail([422, "「{$entry}」不是有效的 IP 或网段"]);
            }
        }
        if ($list && !AdminSecurityService::ipAllowed($request->ip(), $list)) {
            return $this->fail([422, '白名单里没有你当前的 IP（' . $request->ip() . '），保存后你会被挡在外面。请先把它加进去']);
        }
        admin_setting([
            'admin_ip_whitelist' => implode("\n", $list),
            'admin_login_alert' => $request->boolean('admin_login_alert') ? 1 : 0,
        ]);
        return $this->success(true);
    }

    /** 登录记录：默认只看管理员；传 user_id 看某个用户 */
    public function loginLog(Request $request)
    {
        $request->validate([
            'user_id' => 'nullable|integer',
            'email' => 'nullable|string|max:128',
            'scope' => 'nullable|in:admin,all',
            'success' => 'nullable|in:0,1',
            'current' => 'nullable|integer|min:1',
            'pageSize' => 'nullable|integer|min:1|max:100',
        ]);
        $query = LoginLog::query()->orderByDesc('id');
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        } elseif ($request->input('scope', 'admin') === 'admin') {
            $query->where('is_admin', true);
        }
        if ($request->filled('email')) {
            $ids = User::where('email', 'like', '%' . $request->input('email') . '%')->limit(200)->pluck('id');
            $query->whereIn('user_id', $ids);
        }
        if ($request->filled('success')) {
            $query->where('success', (bool) (int) $request->input('success'));
        }
        $pageSize = (int) $request->input('pageSize', 20);
        $page = $query->paginate($pageSize, ['*'], 'page', (int) $request->input('current', 1));
        $emails = User::whereIn('id', collect($page->items())->pluck('user_id')->unique())->pluck('email', 'id');
        $data = collect($page->items())->map(fn ($log) => [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'email' => $emails[$log->user_id] ?? null,
            'ip' => $log->ip,
            'region' => IpRegionService::lookup($log->ip),
            'ua' => $log->ua,
            'method' => $log->method,
            'method_name' => LoginLogService::METHOD_NAMES[$log->method] ?? $log->method,
            'success' => (bool) $log->success,
            'is_admin' => (bool) $log->is_admin,
            'created_at' => (int) $log->getRawOriginal('created_at'),
        ]);
        return response()->json(['data' => $data, 'total' => $page->total()]);
    }

    private function pendingKey(User $user): string
    {
        return "admin_2fa_pending:{$user->id}";
    }
}
