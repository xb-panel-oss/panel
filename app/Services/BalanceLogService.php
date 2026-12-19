<?php

namespace App\Services;

use App\Models\BalanceLog;
use App\Models\User;
use App\Support\BalanceLogContext;
use Illuminate\Support\Facades\Log;

class BalanceLogService
{
    /**
     * 在给定上下文里执行一段会改余额的代码。
     *
     * @template T
     * @param array{type: string, trade_no?: string|null, remark?: string|null, operator_id?: int|null} $context
     * @param callable(): T $fn
     * @return T
     */
    public static function with(array $context, callable $fn): mixed
    {
        $ctx = app(BalanceLogContext::class);
        $ctx->push($context);
        try {
            return $fn();
        } finally {
            $ctx->pop();
        }
    }

    /**
     * User 模型 updated 事件里调用：余额变了就记一笔。
     * 记账失败只写日志，不影响业务。
     */
    public static function record(User $user): void
    {
        if (!$user->wasChanged('balance')) {
            return;
        }
        $before = (int) $user->getRawOriginal('balance');
        $after = (int) $user->balance;
        if ($before === $after) {
            return;
        }
        $context = app(BalanceLogContext::class)->current();
        try {
            BalanceLog::create([
                'user_id' => $user->id,
                'type' => $context['type'] ?? BalanceLog::TYPE_OTHER,
                'amount' => $after - $before,
                'balance_before' => $before,
                'balance_after' => $after,
                'trade_no' => $context['trade_no'] ?? null,
                'operator_id' => $context['operator_id'] ?? null,
                'remark' => isset($context['remark']) ? mb_substr((string) $context['remark'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('余额流水记录失败', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
