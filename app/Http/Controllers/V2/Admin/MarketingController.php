<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Services\MarketingMailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 自动营销：用量升级推荐、流失召回的设置、预览名单、统计和发送记录。
 */
class MarketingController extends Controller
{
    public function config()
    {
        return $this->success($this->state());
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'upgrade.enable' => 'required|boolean',
            'upgrade.threshold' => 'required|integer|min:50|max:99',
            'upgrade.coupon' => 'nullable|string|max:64',
            'upgrade.plan_ids' => 'present|array',
            'upgrade.plan_ids.*' => 'integer|min:1',
            'winback.enable' => 'required|boolean',
            'winback.days' => 'required|integer|min:1|max:90',
            'winback.lookback' => 'required|integer|min:2|max:365',
            'winback.coupon' => 'nullable|string|max:64',
        ], [
            'upgrade.threshold.min' => '提醒阈值不能低于 50%',
            'upgrade.threshold.max' => '提醒阈值不能高于 99%',
            'winback.days.max' => '到期天数最多 90 天',
            'winback.lookback.max' => '最多回溯 365 天',
        ]);
        if ((int) $data['winback']['lookback'] <= (int) $data['winback']['days']) {
            return $this->fail([422, '最多回溯天数要大于到期天数']);
        }
        $planIds = array_values(array_unique(array_map('intval', $data['upgrade']['plan_ids'])));
        sort($planIds);
        admin_setting([
            MarketingMailService::SETTING_UPGRADE_ENABLE => $data['upgrade']['enable'] ? 1 : 0,
            MarketingMailService::SETTING_UPGRADE_THRESHOLD => (int) $data['upgrade']['threshold'],
            MarketingMailService::SETTING_UPGRADE_COUPON => strtoupper(trim((string) ($data['upgrade']['coupon'] ?? ''))),
            MarketingMailService::SETTING_UPGRADE_PLAN_IDS => implode(',', $planIds),
            MarketingMailService::SETTING_WINBACK_ENABLE => $data['winback']['enable'] ? 1 : 0,
            MarketingMailService::SETTING_WINBACK_DAYS => (int) $data['winback']['days'],
            MarketingMailService::SETTING_WINBACK_LOOKBACK => (int) $data['winback']['lookback'],
            MarketingMailService::SETTING_WINBACK_COUPON => strtoupper(trim((string) ($data['winback']['coupon'] ?? ''))),
        ]);
        return $this->success($this->state());
    }

    /** 按当前设置（不管开没开）下一轮会发给谁：人数和前 10 个 */
    public function preview(MarketingMailService $service)
    {
        return $this->success($service->run(true, true));
    }

    public function stats()
    {
        return $this->success(MarketingMailService::stats(30));
    }

    public function logs(Request $request)
    {
        $data = $request->validate([
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:10|max:100',
            'kind' => 'nullable|in:upgrade,winback',
            'keyword' => 'nullable|string|max:128',
        ]);
        $query = DB::table('v2_marketing_log as m')
            ->leftJoin('v2_user as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('v2_plan as p', 'p.id', '=', 'm.plan_id')
            ->leftJoin('v2_plan as t', 't.id', '=', 'm.target_plan_id')
            ->when(!empty($data['kind']), fn ($q) => $q->where('m.kind', $data['kind']))
            ->when(!empty($data['keyword']), function ($q) use ($data) {
                $kw = $data['keyword'];
                $q->where(fn ($w) => ctype_digit($kw)
                    ? $w->where('m.user_id', (int) $kw)->orWhere('u.email', 'like', "%{$kw}%")
                    : $w->where('u.email', 'like', "%{$kw}%"));
            });
        $total = (clone $query)->count();
        $rows = $query
            ->select('m.id', 'm.user_id', 'm.kind', 'm.coupon_code', 'm.amount', 'm.created_at', 'u.email', 'p.name as plan_name', 't.name as target_plan_name')
            ->selectSub(MarketingMailService::convertedOrderQuery('count(*)'), 'orders')
            ->selectSub(MarketingMailService::convertedOrderQuery('sum(o.total_amount + coalesce(o.balance_amount, 0))'), 'revenue')
            ->orderByDesc('m.id')
            ->forPage((int) ($data['page'] ?? 1), (int) ($data['page_size'] ?? 20))
            ->get();
        return response()->json([
            'data' => $rows->map(fn ($r) => [
                'id' => (int) $r->id,
                'user_id' => (int) $r->user_id,
                'email' => $r->email,
                'kind' => $r->kind,
                'plan_name' => $r->plan_name,
                'target_plan_name' => $r->target_plan_name,
                'coupon_code' => $r->coupon_code,
                'amount' => $r->amount !== null ? (int) $r->amount : null,
                'converted' => (int) $r->orders > 0,
                'revenue' => (int) $r->revenue,
                'created_at' => (int) $r->created_at,
            ]),
            'total' => $total,
        ]);
    }

    private function state(): array
    {
        return MarketingMailService::settings() + ['coupon_status' => MarketingMailService::couponStatus()];
    }
}
