<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\RechargeOrder;
use App\Services\RechargeService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 余额充值：规则设置、充值记录和统计。金额单位都是分。
 */
class RechargeController extends Controller
{
    public function __construct(private RechargeService $service)
    {
    }

    public function config()
    {
        return $this->success($this->configPayload());
    }

    /** 设置 + 全部支付方式（财务权限的管理员看不到支付配置页，这里只给名称和启用状态） */
    private function configPayload(): array
    {
        return RechargeService::settings() + [
            'payments' => Payment::orderBy('sort')->get(['id', 'name', 'payment', 'enable'])
                ->map(fn (Payment $p) => ['id' => $p->id, 'name' => $p->name, 'payment' => $p->payment, 'enable' => (bool) $p->enable])
                ->values()->all(),
        ];
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'min' => 'required|integer|min:100|max:' . RechargeService::HARD_MAX,
            'max' => 'required|integer|min:100|max:' . RechargeService::HARD_MAX,
            'presets' => 'present|array|max:' . RechargeService::MAX_PRESETS,
            'presets.*' => 'integer|min:100|max:' . RechargeService::HARD_MAX,
            'bonus' => 'present|array|max:' . RechargeService::MAX_BONUS_TIERS,
            'bonus.*.amount' => 'required|integer|min:100|max:' . RechargeService::HARD_MAX,
            'bonus.*.bonus' => 'required|integer|min:1|max:' . RechargeService::HARD_MAX,
            'payment_ids' => 'present|array',
            'payment_ids.*' => 'integer|min:1',
        ], [
            'min.min' => '最低充值金额不能低于 ¥1',
            'presets.max' => '快捷金额最多 ' . RechargeService::MAX_PRESETS . ' 个',
            'bonus.max' => '赠送规则最多 ' . RechargeService::MAX_BONUS_TIERS . ' 档',
        ]);
        if ($data['max'] < $data['min']) {
            throw ValidationException::withMessages(['max' => '最高充值金额不能低于最低金额']);
        }
        foreach ($data['bonus'] as $t) {
            if ($t['bonus'] >= $t['amount']) {
                throw ValidationException::withMessages(['bonus' => '赠送金额必须小于充值门槛']);
            }
        }
        $presets = array_values(array_unique(array_map('intval', $data['presets'])));
        sort($presets);
        foreach ($presets as $p) {
            if ($p < $data['min'] || $p > $data['max']) {
                throw ValidationException::withMessages(['presets' => '快捷金额要在最低和最高金额之间']);
            }
        }
        $bonus = [];
        foreach ($data['bonus'] as $t) {
            $bonus[(int) $t['amount']] = (int) $t['bonus'];
        }
        ksort($bonus);
        $paymentIds = array_values(array_unique(array_map('intval', $data['payment_ids'])));
        sort($paymentIds);

        admin_setting([
            RechargeService::SETTING_ENABLE => $data['enable'] ? 1 : 0,
            RechargeService::SETTING_MIN => (int) $data['min'],
            RechargeService::SETTING_MAX => (int) $data['max'],
            RechargeService::SETTING_PRESETS => implode(',', $presets),
            RechargeService::SETTING_BONUS => implode(',', array_map(fn ($a, $b) => "{$a}:{$b}", array_keys($bonus), $bonus)),
            RechargeService::SETTING_PAYMENT_IDS => implode(',', $paymentIds),
        ]);
        return $this->success($this->configPayload());
    }

    public function fetch(Request $request)
    {
        $data = $request->validate([
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:10|max:100',
            'keyword' => 'nullable|string|max:128',
            'status' => 'nullable|integer|in:0,1',
        ]);
        $query = RechargeOrder::with(['user:id,email', 'payment:id,name'])->orderByDesc('id');
        if (isset($data['status'])) {
            $query->where('status', (int) $data['status']);
        }
        if (!empty($data['keyword'])) {
            $kw = trim($data['keyword']);
            $query->where(function ($q) use ($kw) {
                $q->where('trade_no', $kw)
                    ->orWhereHas('user', fn ($u) => ctype_digit($kw)
                        ? $u->where('id', (int) $kw)->orWhere('email', 'like', "%{$kw}%")
                        : $u->where('email', 'like', "%{$kw}%"));
            });
        }
        $total = (clone $query)->count();
        $rows = $query->forPage((int) ($data['page'] ?? 1), (int) ($data['page_size'] ?? 20))->get();
        return response()->json([
            'data' => $rows->map(fn (RechargeOrder $r) => [
                'id' => $r->id,
                'user_id' => $r->user_id,
                'email' => $r->user?->email,
                'trade_no' => $r->trade_no,
                'amount' => $r->amount,
                'bonus_amount' => $r->bonus_amount,
                'handling_amount' => $r->handling_amount,
                'payment' => $r->payment?->name,
                'status' => $r->status,
                'callback_no' => $r->callback_no,
                'paid_at' => $r->paid_at,
                'created_at' => (int) $r->getRawOriginal('created_at'),
            ]),
            'total' => $total,
        ]);
    }

    public function stats()
    {
        return $this->success($this->service->stats());
    }
}
