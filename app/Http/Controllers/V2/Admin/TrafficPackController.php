<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\TrafficPack;
use App\Services\PlanService;
use App\Services\TrafficPackService;
use Illuminate\Http\Request;

/**
 * 流量加油包：商品、开关和购买门槛。金额单位是分。
 */
class TrafficPackController extends Controller
{
    public function fetch()
    {
        $sold = TrafficPackService::soldCounts();
        return $this->success([
            'settings' => TrafficPackService::settings(),
            'packs' => TrafficPack::orderBy('sort')->orderBy('traffic_gb')->get()->map(fn (TrafficPack $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'traffic_gb' => $p->traffic_gb,
                'price' => $p->price,
                'plan_ids' => array_map('intval', $p->plan_ids ?? []),
                'show' => $p->show,
                'sort' => $p->sort,
                'sold' => $sold[$p->id] ?? 0,
            ]),
            // 财务权限的管理员看不到套餐管理，这里只给选择套餐和对比单价要用的字段；体验套餐不能买加油包
            'plans' => Plan::orderBy('sort')->get(['id', 'name', 'transfer_enable', 'prices', 'show', 'tags'])
                ->reject(fn (Plan $p) => PlanService::isTrialPlan((int) $p->id))
                ->map(fn (Plan $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'transfer_enable' => (int) $p->transfer_enable,
                    'monthly' => isset($p->prices['monthly']) ? (int) round((float) $p->prices['monthly'] * 100) : null,
                    'show' => (bool) $p->show,
                    'tags' => $p->tags ?? [],
                ])->values(),
            'stats' => TrafficPackService::stats(),
        ]);
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'threshold' => 'required|integer|min:0|max:100',
        ]);
        admin_setting([
            TrafficPackService::SETTING_ENABLE => $data['enable'] ? 1 : 0,
            TrafficPackService::SETTING_THRESHOLD => (int) $data['threshold'],
        ]);
        return $this->success(TrafficPackService::settings());
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:64',
            'traffic_gb' => 'required|integer|min:1|max:100000',
            'price' => 'required|integer|min:1|max:10000000',
            'plan_ids' => 'present|array',
            'plan_ids.*' => 'integer|min:1',
            'show' => 'required|boolean',
            'sort' => 'nullable|integer|min:0|max:100000',
        ], [
            'name.required' => '请填写名称',
            'traffic_gb.min' => '流量至少 1 GB',
            'price.min' => '价格必须大于 0',
        ]);
        $id = $data['id'] ?? null;
        unset($data['id']);
        $data['plan_ids'] = array_values(array_unique(array_map('intval', $data['plan_ids']))) ?: null;
        $data['sort'] = (int) ($data['sort'] ?? 0);
        if ($id) {
            $pack = TrafficPack::find($id);
            if (!$pack) {
                return $this->fail([400202, '加油包不存在']);
            }
            $pack->update($data);
        } else {
            TrafficPack::create($data);
        }
        return $this->success(true);
    }

    public function drop(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer|min:1']);
        // 订单里存了 GB 数，删掉商品不影响已下的单
        TrafficPack::whereKey($data['id'])->delete();
        return $this->success(true);
    }
}
