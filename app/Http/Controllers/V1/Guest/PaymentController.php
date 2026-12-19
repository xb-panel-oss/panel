<?php

namespace App\Http\Controllers\V1\Guest;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\RechargeOrder;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\RechargeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\Plugin\HookManager;

class PaymentController extends Controller
{
    public function notify($method, $uuid, Request $request)
    {
        HookManager::call('payment.notify.before', [$method, $uuid, $request]);
        try {
            $paymentService = new PaymentService($method, null, $uuid);
            $verify = $paymentService->notify($request->input());
            if (!$verify) {
                HookManager::call('payment.notify.failed', [$method, $uuid, $request]);
                return $this->fail([422, 'verify error']);
            }
            HookManager::call('payment.notify.verified', $verify);
            if (!$this->handle($verify['trade_no'], $verify['callback_no'], $verify['amount'] ?? null)) {
                return $this->fail([400, 'handle error']);
            }
            return (isset($verify['custom_result']) ? $verify['custom_result'] : 'success');
        } catch (\Exception $e) {
            Log::error($e);
            return $this->fail([500, 'fail']);
        }
    }

    /**
     * @param int|null $paidAmount 网关回调里的实付金额（分），插件返回了才核对
     */
    private function handle($tradeNo, $callbackNo, $paidAmount = null)
    {
        $order = Order::where('trade_no', $tradeNo)->first();
        if (!$order) {
            // 不是套餐订单，再看是不是余额充值单（两者单号同一格式、互不重复）
            $recharge = RechargeOrder::where('trade_no', $tradeNo)->first();
            if ($recharge) {
                return $this->handleRecharge($recharge, (string) $callbackNo, $paidAmount);
            }
            return $this->fail([400202, 'order is not found']);
        }
        if ($order->status !== Order::STATUS_PENDING)
            return true;
        // 核对实付金额：插件返回了金额时，不能少于订单原价
        if ($paidAmount !== null && !OrderService::isExpectedPaidAmount($order, (int) $paidAmount)) {
            Log::warning('支付回调金额与订单不符，拒绝开通', [
                'trade_no' => $tradeNo,
                'paid_amount' => $paidAmount,
                'total_amount' => $order->total_amount,
                'handling_amount' => $order->handling_amount,
            ]);
            return false;
        }
        // 同一笔网关流水号只能开通一张订单：防止拿一笔已付的回调去重放开通别的订单
        $callbackNo = (string) $callbackNo;
        if ($callbackNo !== '' && (Order::where('callback_no', $callbackNo)
            ->where('id', '!=', $order->id)
            ->exists() || RechargeOrder::where('callback_no', $callbackNo)->exists())) {
            Log::warning('支付回调流水号已被其他订单使用，拒绝开通', [
                'trade_no' => $tradeNo,
                'callback_no' => $callbackNo,
            ]);
            return false;
        }
        $orderService = new OrderService($order);
        if (!$orderService->paid($callbackNo)) {
            return false;
        }

        HookManager::call('payment.notify.success', $order);
        return true;
    }

    /**
     * 余额充值单的回调：和套餐订单同样核对实付金额、防流水号重放，通过后加余额。
     */
    private function handleRecharge(RechargeOrder $recharge, string $callbackNo, $paidAmount = null): bool
    {
        if ((int) $recharge->status !== RechargeOrder::STATUS_PENDING) {
            return true;
        }
        if ($paidAmount !== null && !RechargeService::isExpectedPaidAmount($recharge, (int) $paidAmount)) {
            Log::warning('充值回调金额与充值单不符，拒绝到账', [
                'trade_no' => $recharge->trade_no,
                'paid_amount' => $paidAmount,
                'amount' => $recharge->amount,
            ]);
            return false;
        }
        if ($callbackNo !== '' && (Order::where('callback_no', $callbackNo)->exists()
            || RechargeOrder::where('callback_no', $callbackNo)->where('id', '!=', $recharge->id)->exists())) {
            Log::warning('充值回调流水号已被使用，拒绝到账', [
                'trade_no' => $recharge->trade_no,
                'callback_no' => $callbackNo,
            ]);
            return false;
        }
        return app(RechargeService::class)->markPaid($recharge, $callbackNo);
    }
}
