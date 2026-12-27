<?php

namespace App\Http\Controllers\V1\User;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\TrafficPack;
use App\Models\User;
use App\Services\OrderService;
use App\Services\TrafficPackService;
use Illuminate\Http\Request;

/**
 * 流量加油包：可买的包、下单。付款走普通订单的收银台（order/checkout）。金额单位是分。
 */
class TrafficPackController extends Controller
{
    public function fetch(Request $request)
    {
        $user = User::findOrFail($request->user()->id);
        $reason = TrafficPackService::blockReason($user);
        return $this->success([
            'can_buy' => $reason === null,
            'reason' => $reason,
            'remaining' => TrafficPackService::remaining($user),
            'balance' => (int) $user->balance,
            'packs' => $reason === null ? TrafficPackService::packsFor($user)->map(fn (TrafficPack $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'traffic_gb' => $p->traffic_gb,
                'price' => OrderService::packPrice($user, $p),
                'original_price' => $p->price,
            ]) : [],
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate(['pack_id' => 'required|integer|min:1']);
        $user = User::findOrFail($request->user()->id);
        if ($user->order_restricted_at) {
            throw new ApiException('您的账号已被限制下单，请联系客服说明情况，核实后解除限制');
        }
        return $this->success(OrderService::createTrafficPackOrder($user, (int) $data['pack_id'])->trade_no);
    }
}
