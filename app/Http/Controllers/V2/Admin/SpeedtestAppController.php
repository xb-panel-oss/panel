<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SpeedtestAppService;
use Illuminate\Http\Request;

/**
 * 后台「测速客户端」设置：总开关、测速专用通道（账号、覆盖节点）、测速地址、下载链接、公告。
 */
class SpeedtestAppController extends Controller
{
    public function config(SpeedtestAppService $service)
    {
        return $this->success($this->state($service));
    }

    public function save(Request $request, SpeedtestAppService $service)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'probe_enable' => 'required|boolean',
            'probe_user' => 'nullable|string|max:128',
            'test_url' => 'required|string|max:255',
            'timeout_ms' => 'required|integer|min:1000|max:15000',
            'notice' => 'nullable|string|max:500',
            'downloads' => 'present|array',
            'downloads.*.url' => 'nullable|string|max:500',
            'downloads.*.version' => 'nullable|string|max:32',
        ], [
            'timeout_ms.*' => '超时时间要在 1000–15000 毫秒之间',
        ]);
        if (!SpeedtestAppService::validTestUrl(trim($data['test_url']))) {
            return $this->fail([422, '测速地址要是 http(s):// 开头的网址']);
        }
        $probeUserId = null;
        $probe = trim((string) ($data['probe_user'] ?? ''));
        if ($probe !== '') {
            $user = ctype_digit($probe) ? User::find((int) $probe) : User::where('email', $probe)->first();
            if (!$user) {
                return $this->fail([422, '找不到这个测速专用账号（填用户 ID 或邮箱）']);
            }
            $probeUserId = (int) $user->id;
        }
        if ($data['probe_enable'] && !$probeUserId) {
            return $this->fail([422, '开启测速专用通道前先指定测速专用账号']);
        }
        $downloads = [];
        foreach (SpeedtestAppService::PLATFORMS as $p) {
            $url = trim((string) data_get($data, "downloads.$p.url", ''));
            if ($url === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $url)) {
                return $this->fail([422, '下载链接要以 http:// 或 https:// 开头']);
            }
            $downloads[$p] = ['url' => $url, 'version' => trim((string) data_get($data, "downloads.$p.version", ''))];
        }
        admin_setting([
            SpeedtestAppService::SETTING_ENABLE => $data['enable'] ? 1 : 0,
            SpeedtestAppService::SETTING_PROBE_ENABLE => $data['probe_enable'] ? 1 : 0,
            SpeedtestAppService::SETTING_PROBE_USER => $probeUserId ?: 0,
            SpeedtestAppService::SETTING_TEST_URL => trim($data['test_url']),
            SpeedtestAppService::SETTING_TIMEOUT => (int) $data['timeout_ms'],
            SpeedtestAppService::SETTING_NOTICE => trim((string) ($data['notice'] ?? '')),
            SpeedtestAppService::SETTING_DOWNLOADS => json_encode((object) $downloads),
        ]);
        return $this->success($this->state($service));
    }

    private function state(SpeedtestAppService $service): array
    {
        $s = SpeedtestAppService::settings();
        $user = $s['probe_user_id'] ? User::find($s['probe_user_id']) : null;
        return [
            'enable' => $s['enable'],
            'probe_enable' => $s['probe_enable'],
            'test_url' => $s['test_url'],
            'timeout_ms' => $s['timeout_ms'],
            'notice' => $s['notice'],
            'downloads' => (object) $s['downloads'],
            'probe_user' => $user ? [
                'id' => (int) $user->id,
                'email' => (string) $user->email,
                'uuid' => (string) $user->uuid,
                'group_id' => $user->group_id ? (int) $user->group_id : null,
                'banned' => (bool) $user->banned,
                'used' => (int) $user->u + (int) $user->d,
                'transfer_enable' => (int) $user->transfer_enable,
                'expired_at' => $user->expired_at ? (int) $user->expired_at : null,
            ] : null,
            'coverage' => $service->probeCoverage(),
        ];
    }
}
