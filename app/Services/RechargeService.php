<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\BalanceLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\Plugin\HookManager;
use App\Utils\Helper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 余额充值：建充值单 → 走现有支付插件付款 → 回调核对金额后加余额（含赠送）。
 *
 * 规则：
 * - 充值得来的余额只能用来买套餐/续费，不退款、不提现（业务不支持退款）。
 * - 余额里由充值得来的部分（不含赠送）记在 v2_user.recharge_balance；下单用余额抵扣时，
 *   这部分记到订单 recharge_amount，按实付算返佣和邀请奖励（见 OrderService::commissionBase）。
 * - 充值单不取消，晚到的回调照样到账；同一网关流水号只能用一次（订单表和充值单表一起查）。
 */
class RechargeService
{
    public const SETTING_ENABLE = 'recharge_enable';
    public const SETTING_MIN = 'recharge_min';
    public const SETTING_MAX = 'recharge_max';
    public const SETTING_PRESETS = 'recharge_presets';
    public const SETTING_BONUS = 'recharge_bonus';
    public const SETTING_PAYMENT_IDS = 'recharge_payment_ids';

    public const DEFAULT_PRESETS = [1000, 3000, 5000, 10000, 20000, 50000];
    /** 金额上限的上限：¥100,000 */
    public const HARD_MAX = 10000000;
    public const MAX_PRESETS = 8;
    public const MAX_BONUS_TIERS = 6;
    /** 1 小时内最多新建的待支付充值单数，防刷表 */
    public const MAX_PENDING_PER_HOUR = 10;

    /**
     * @return array{enable:bool,min:int,max:int,presets:int[],bonus:array<int,array{amount:int,bonus:int}>,payment_ids:int[]}
     */
    public static function settings(): array
    {
        $min = max(100, (int) admin_setting(self::SETTING_MIN, 1000));
        $max = min(self::HARD_MAX, max($min, (int) admin_setting(self::SETTING_MAX, 100000)));
        $presets = self::parseIntList((string) admin_setting(self::SETTING_PRESETS, implode(',', self::DEFAULT_PRESETS)));
        $presets = array_values(array_filter($presets, fn ($v) => $v >= $min && $v <= $max));
        return [
            'enable' => (bool) (int) admin_setting(self::SETTING_ENABLE, 0),
            'min' => $min,
            'max' => $max,
            'presets' => array_slice($presets, 0, self::MAX_PRESETS),
            'bonus' => self::parseBonus((string) admin_setting(self::SETTING_BONUS, '')),
            'payment_ids' => self::parseIntList((string) admin_setting(self::SETTING_PAYMENT_IDS, '')),
        ];
    }

    /**
     * 「满 X 送 Y」：存成 "10000:500,20000:1500"（分），按门槛从低到高。
     *
     * @return array<int,array{amount:int,bonus:int}>
     */
    public static function parseBonus(string $raw): array
    {
        $tiers = [];
        foreach (explode(',', $raw) as $part) {
            $pair = explode(':', trim($part));
            if (count($pair) !== 2 || !ctype_digit(trim($pair[0])) || !ctype_digit(trim($pair[1]))) {
                continue;
            }
            $amount = (int) $pair[0];
            $bonus = (int) $pair[1];
            if ($amount <= 0 || $bonus <= 0) {
                continue;
            }
            $tiers[$amount] = $bonus;
        }
        ksort($tiers);
        $out = [];
        foreach ($tiers as $amount => $bonus) {
            $out[] = ['amount' => $amount, 'bonus' => $bonus];
        }
        return array_slice($out, 0, self::MAX_BONUS_TIERS);
    }

    /** 按金额取能拿到的最高一档赠送 */
    public static function bonusFor(int $amount, ?array $tiers = null): int
    {
        $tiers ??= self::settings()['bonus'];
        $bonus = 0;
        foreach ($tiers as $t) {
            if ($amount >= $t['amount']) {
                $bonus = max($bonus, (int) $t['bonus']);
            }
        }
        return $bonus;
    }

    /** @return int[] */
    private static function parseIntList(string $raw): array
    {
        $ids = [];
        foreach (explode(',', $raw) as $v) {
            $v = trim($v);
            if ($v !== '' && ctype_digit($v) && (int) $v > 0) {
                $ids[] = (int) $v;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * 能用来充值的支付方式：已启用，且在后台勾选范围内（不勾选 = 全部）。
     *
     * @return Collection<int,Payment>
     */
    public static function paymentMethods(): Collection
    {
        $allowed = self::settings()['payment_ids'];
        return Payment::where('enable', 1)
            ->when($allowed, fn ($q) => $q->whereIn('id', $allowed))
            ->orderBy('sort', 'ASC')
            ->get();
    }

    /** 余额里还能算作充值来的部分（管理员扣过余额时不会超过余额本身） */
    public static function rechargeBalanceOf(User $user): int
    {
        return max(0, min((int) ($user->recharge_balance ?? 0), (int) $user->balance));
    }

    public function create(User $user, int $amount): RechargeOrder
    {
        $s = self::settings();
        if (!$s['enable']) {
            throw new ApiException('余额充值暂未开放');
        }
        if ($amount < $s['min'] || $amount > $s['max']) {
            throw new ApiException(sprintf('充值金额需在 ¥%s 到 ¥%s 之间', self::yuan($s['min']), self::yuan($s['max'])));
        }
        if (self::paymentMethods()->isEmpty()) {
            throw new ApiException('暂无可用的充值支付方式，请联系客服');
        }
        $recent = RechargeOrder::where('user_id', $user->id)
            ->where('status', RechargeOrder::STATUS_PENDING)
            ->where('created_at', '>=', time() - 3600)
            ->count();
        if ($recent >= self::MAX_PENDING_PER_HOUR) {
            throw new ApiException('待支付的充值单太多了，请先完成支付或稍后再试');
        }

        return RechargeOrder::create([
            'user_id' => $user->id,
            'trade_no' => self::newTradeNo(),
            'amount' => $amount,
            'bonus_amount' => self::bonusFor($amount, $s['bonus']),
            'status' => RechargeOrder::STATUS_PENDING,
        ]);
    }

    /** 和订单号同一格式（支付插件对单号格式有校验），且两张表都不重复 */
    private static function newTradeNo(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $no = Helper::generateOrderNo();
            if (!Order::where('trade_no', $no)->exists() && !RechargeOrder::where('trade_no', $no)->exists()) {
                return $no;
            }
        }
        throw new ApiException(__('Request failed, please try again later'));
    }

    /**
     * 拉起支付，返回插件的 {type, data}。
     */
    public function checkout(RechargeOrder $order, int $paymentId, ?string $stripeToken = null): array
    {
        if ((int) $order->status !== RechargeOrder::STATUS_PENDING) {
            throw new ApiException('充值单已支付');
        }
        if (!self::settings()['enable']) {
            throw new ApiException('余额充值暂未开放');
        }
        $payment = self::paymentMethods()->firstWhere('id', $paymentId);
        if (!$payment) {
            throw new ApiException(__('Payment method is not available'));
        }
        if ($payment->exceedsLimit((int) $order->amount)) {
            throw new ApiException('该支付方式单笔限额 ¥' . number_format($payment->maxAmountCents() / 100, 0) . '，请换一种支付方式，或点右下角联系客服/提交工单处理');
        }
        $handling = null;
        if ($payment->handling_fee_fixed || $payment->handling_fee_percent) {
            $handling = (int) round(($order->amount * ($payment->handling_fee_percent / 100)) + $payment->handling_fee_fixed);
        }
        $order->payment_id = $payment->id;
        $order->handling_amount = $handling;
        if (!$order->save()) {
            throw new ApiException(__('Request failed, please try again later'));
        }
        $paymentService = new PaymentService($payment->payment, $payment->id);
        return $paymentService->pay([
            'trade_no' => $order->trade_no,
            'total_amount' => $order->amount + (int) $handling,
            'handling_amount' => (int) $handling,
            'user_id' => $order->user_id,
            'stripe_token' => $stripeToken,
        ]);
    }

    /** 回调实付金额核对：和套餐订单同一口径（允许网关随机立减 ¥0.10 以内） */
    public static function isExpectedPaidAmount(RechargeOrder $order, int $paidAmount): bool
    {
        return $paidAmount >= (int) $order->amount - 10;
    }

    /**
     * 确认到账：待支付 → 已到账，并把充值金额 + 赠送加到余额。重复回调直接返回 true。
     */
    public function markPaid(RechargeOrder $order, string $callbackNo): bool
    {
        try {
            $paid = DB::transaction(function () use ($order, $callbackNo) {
                /** @var RechargeOrder|null $locked */
                $locked = RechargeOrder::whereKey($order->id)->lockForUpdate()->first();
                if (!$locked) {
                    throw new \RuntimeException('Recharge order not found.');
                }
                if ((int) $locked->status !== RechargeOrder::STATUS_PENDING) {
                    return null;
                }
                $user = User::lockForUpdate()->find($locked->user_id);
                if (!$user) {
                    throw new \RuntimeException('User not found.');
                }

                $locked->status = RechargeOrder::STATUS_PAID;
                $locked->paid_at = time();
                $locked->callback_no = $callbackNo;
                if (!$locked->save()) {
                    throw new \RuntimeException('Failed to save recharge order.');
                }

                $credit = (int) $locked->amount + (int) $locked->bonus_amount;
                $remark = '余额充值 ¥' . self::yuan((int) $locked->amount)
                    . ($locked->bonus_amount > 0 ? '，赠送 ¥' . self::yuan((int) $locked->bonus_amount) : '');
                $user->recharge_balance = self::rechargeBalanceOf($user) + (int) $locked->amount;
                $user->balance = (int) $user->balance + $credit;
                $saved = BalanceLogService::with(
                    ['type' => BalanceLog::TYPE_RECHARGE, 'trade_no' => $locked->trade_no, 'remark' => $remark],
                    fn () => $user->save()
                );
                if (!$saved) {
                    throw new \RuntimeException('Failed to add balance.');
                }
                return $locked;
            });
        } catch (\Throwable $e) {
            Log::error('余额充值到账失败', ['trade_no' => $order->trade_no, 'error' => $e->getMessage()]);
            return false;
        }

        if ($paid) {
            try {
                HookManager::call('recharge.paid', $paid);
            } catch (\Throwable $e) {
                Log::warning('recharge.paid 钩子出错', ['trade_no' => $paid->trade_no, 'error' => $e->getMessage()]);
            }
        }
        return true;
    }

    /**
     * 某段时间（按到账时间）已到账的充值金额，不含赠送。用于把充值算进收入：
     * 用余额买套餐的订单实付（total_amount）不含余额抵扣，所以两者相加不会重复计。
     */
    public static function paidSum(int $from, int $to): int
    {
        return (int) RechargeOrder::where('status', RechargeOrder::STATUS_PAID)
            ->where('paid_at', '>=', $from)
            ->where('paid_at', '<', $to)
            ->sum('amount');
    }

    /** 某段时间已到账的充值笔数 */
    public static function paidCount(int $from, int $to): int
    {
        return RechargeOrder::where('status', RechargeOrder::STATUS_PAID)
            ->where('paid_at', '>=', $from)
            ->where('paid_at', '<', $to)
            ->count();
    }

    /**
     * 后台统计：今天 / 近 30 天已到账金额、赠送、笔数、充值人数，以及全站余额里充值来的部分。
     */
    public function stats(): array
    {
        $today = strtotime('today');
        $since30 = strtotime('-29 days', $today);
        $agg = fn (int $from) => RechargeOrder::where('status', RechargeOrder::STATUS_PAID)
            ->where('paid_at', '>=', $from)
            ->selectRaw('COALESCE(SUM(amount),0) AS amount, COALESCE(SUM(bonus_amount),0) AS bonus, COUNT(*) AS cnt, COUNT(DISTINCT user_id) AS users')
            ->toBase()
            ->first();
        $t = $agg($today);
        $m = $agg($since30);

        $series = [];
        $rows = RechargeOrder::where('status', RechargeOrder::STATUS_PAID)
            ->where('paid_at', '>=', $since30)
            ->get(['amount', 'paid_at']);
        for ($i = 0; $i < 30; $i++) {
            $series[date('Y-m-d', $since30 + $i * 86400)] = 0;
        }
        foreach ($rows as $r) {
            $d = date('Y-m-d', (int) $r->paid_at);
            if (isset($series[$d])) {
                $series[$d] += (int) $r->amount;
            }
        }

        return [
            'today_amount' => (int) ($t->amount ?? 0),
            'today_count' => (int) ($t->cnt ?? 0),
            'month_amount' => (int) ($m->amount ?? 0),
            'month_bonus' => (int) ($m->bonus ?? 0),
            'month_count' => (int) ($m->cnt ?? 0),
            'month_users' => (int) ($m->users ?? 0),
            'pending_count' => RechargeOrder::where('status', RechargeOrder::STATUS_PENDING)
                ->where('created_at', '>=', time() - 86400)->count(),
            'series' => array_map(fn ($d, $v) => ['date' => $d, 'amount' => $v], array_keys($series), array_values($series)),
        ];
    }

    public static function yuan(int $cents): string
    {
        return rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    }
}
