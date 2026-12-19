<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\RechargeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 余额充值：配置、建单、拉起支付、查状态、充值记录。金额单位都是分。
 */
class RechargeController extends Controller
{
    public function __construct(private RechargeService $service)
    {
    }

    public function config(Request $request)
    {
        $user = User::findOrFail($request->user()->id);
        $s = RechargeService::settings();
        return $this->success([
            'enable' => $s['enable'],
            'min' => $s['min'],
            'max' => $s['max'],
            'presets' => $s['presets'],
            'bonus' => $s['bonus'],
            'balance' => (int) $user->balance,
            'methods' => $s['enable'] ? RechargeService::paymentMethods()->map(fn (Payment $m) => $m->only([
                'id', 'name', 'payment', 'icon', 'handling_fee_fixed', 'handling_fee_percent',
            ]))->values() : [],
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'amount' => 'required|integer|min:1|max:' . RechargeService::HARD_MAX,
        ]);
        $user = User::findOrFail($request->user()->id);
        $order = $this->service->create($user, (int) $data['amount']);
        return $this->success([
            'trade_no' => $order->trade_no,
            'amount' => $order->amount,
            'bonus_amount' => $order->bonus_amount,
        ]);
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'trade_no' => 'required|string|max:36',
            'method' => 'required|integer',
        ]);
        $order = RechargeOrder::where('trade_no', $data['trade_no'])
            ->where('user_id', $request->user()->id)
            ->first();
        if (!$order) {
            return $this->fail([400, '充值单不存在']);
        }
        $result = $this->service->checkout($order, (int) $data['method'], $request->input('token'));
        return response([
            'type' => $result['type'],
            'data' => $result['data'],
        ]);
    }

    public function check(Request $request)
    {
        $tradeNo = (string) $request->input('trade_no');
        $order = RechargeOrder::where('trade_no', $tradeNo)
            ->where('user_id', $request->user()->id)
            ->first();
        if (!$order) {
            return $this->fail([400, '充值单不存在']);
        }
        // 智易收异步通知不可靠：轮询时顺带查一次支付宝（同一单 10 秒内最多一次）
        if ($order->status === RechargeOrder::STATUS_PENDING && $order->payment_id
            && class_exists(\Plugin\Zhiyishou\Plugin::class)
            && Cache::add('zhiyishou_sync_r' . $order->id, 1, 10)) {
            \Plugin\Zhiyishou\Plugin::syncOrder($order);
            $order->refresh();
        }
        return $this->success([
            'status' => (int) $order->status,
            'balance' => (int) User::whereKey($order->user_id)->value('balance'),
        ]);
    }

    public function fetch(Request $request)
    {
        $rows = RechargeOrder::where('user_id', $request->user()->id)
            ->where(fn ($q) => $q->where('status', RechargeOrder::STATUS_PAID)
                // 待支付的只显示 24 小时内拉起过支付的，没付的旧单不堆在列表里
                ->orWhere(fn ($q) => $q->where('status', RechargeOrder::STATUS_PENDING)
                    ->whereNotNull('payment_id')
                    ->where('created_at', '>=', time() - 86400)))
            ->orderByDesc('id')
            ->limit(30)
            ->get();
        return $this->success($rows->map(fn (RechargeOrder $r) => [
            'trade_no' => $r->trade_no,
            'amount' => $r->amount,
            'bonus_amount' => $r->bonus_amount,
            'status' => $r->status,
            'created_at' => (int) $r->getRawOriginal('created_at'),
            'paid_at' => $r->paid_at,
        ]));
    }
}
