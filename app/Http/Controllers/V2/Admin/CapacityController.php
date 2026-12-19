<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\CapacityService;
use App\Services\SpeedtestAppService;
use App\Services\UserTagService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 用户规模：付费用户上限、重开线、手动开关、公开阈值、不计名额的账号和套餐。
 */
class CapacityController extends Controller
{
    public function overview()
    {
        CapacityService::forgetCache();
        $status = CapacityService::status();
        $settings = CapacityService::settings();
        $ids = $settings['exclude_user_ids'];
        return $this->success([
            'settings' => $settings,
            'status' => [
                'full' => $status['full'],
                'reason' => $status['reason'],
                'total' => $status['total'],
                'premium' => $status['premium'],
                'normal' => $status['normal'],
                'updated_at' => $status['updated_at'],
                // 访客现在看到的数据，后台预览用
                'public' => CapacityService::publicStatus(),
            ],
            'breakdown' => CapacityService::breakdown(),
            'exclude_users' => $ids
                ? User::whereIn('id', $ids)->get(['id', 'email', 'plan_id', 'expired_at'])
                    ->map(fn (User $u) => ['id' => $u->id, 'email' => $u->email, 'plan_id' => $u->plan_id, 'expired_at' => $u->expired_at])->values()->all()
                : [],
            'plans' => Plan::orderBy('sort')->get(['id', 'name', 'tags', 'prices', 'show', 'sell'])
                ->map(fn (Plan $p) => ['id' => $p->id, 'name' => $p->name, 'premium' => SpeedtestAppService::isPremiumPlan($p), 'show' => (bool) $p->show, 'sell' => (bool) $p->sell])
                ->values()->all(),
            'tags' => UserTagService::all(),
            'try_out_plan_id' => (int) admin_setting('try_out_plan_id', 0),
            'probe_user_id' => (int) admin_setting(SpeedtestAppService::SETTING_PROBE_USER, 0),
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'limit' => 'required|integer|min:1|max:1000000',
            'reopen_at' => 'required|integer|min:0|max:1000000',
            'mode' => 'required|string|in:auto,open,closed',
            'public_threshold' => 'required|integer|min:0|max:1000000',
            'block_new_buyer' => 'required|boolean',
            'exclude_user_ids' => 'present|array|max:500',
            'exclude_user_ids.*' => 'integer|min:1',
            'exclude_tags' => 'present|array|max:20',
            'exclude_tags.*' => 'string|max:32',
            'exclude_plan_ids' => 'present|array|max:200',
            'exclude_plan_ids.*' => 'integer|min:1',
        ], [
            'limit.min' => '上限至少 1 人',
        ]);
        if ($data['reopen_at'] >= $data['limit']) {
            throw ValidationException::withMessages(['reopen_at' => '重新开放的人数要小于上限']);
        }
        $ids = CapacityService::intList($data['exclude_user_ids']);
        $missing = array_diff($ids, User::whereIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all());
        if ($missing) {
            throw ValidationException::withMessages(['exclude_user_ids' => '找不到用户 ID：' . implode('、', $missing)]);
        }

        admin_setting([
            CapacityService::SETTING_ENABLE => $data['enable'] ? 1 : 0,
            CapacityService::SETTING_LIMIT => (int) $data['limit'],
            CapacityService::SETTING_REOPEN => (int) $data['reopen_at'],
            CapacityService::SETTING_MODE => $data['mode'],
            CapacityService::SETTING_PUBLIC_THRESHOLD => (int) $data['public_threshold'],
            CapacityService::SETTING_BLOCK_NEW_BUYER => $data['block_new_buyer'] ? 1 : 0,
            CapacityService::SETTING_EXCLUDE_USER_IDS => implode(',', $ids),
            CapacityService::SETTING_EXCLUDE_TAGS => implode(',', CapacityService::stringList($data['exclude_tags'])),
            CapacityService::SETTING_EXCLUDE_PLAN_IDS => implode(',', CapacityService::intList($data['exclude_plan_ids'])),
        ]);
        CapacityService::forgetCache();
        return $this->overview();
    }
}
