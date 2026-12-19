<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\BalanceLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * 余额流水：列表、按类型汇总、导出 CSV。金额单位：分。
 */
class BalanceLogController extends Controller
{
    public function fetch(Request $request)
    {
        $this->validateFilters($request);
        $query = $this->filtered($request)->orderByDesc('id');
        $pageSize = (int) $request->input('pageSize', 20);
        $page = $query->paginate($pageSize, ['*'], 'page', (int) $request->input('current', 1));
        $items = collect($page->items());
        $userIds = $items->pluck('user_id')->merge($items->pluck('operator_id'))->filter()->unique();
        $emails = User::whereIn('id', $userIds)->pluck('email', 'id');
        $data = $items->map(fn ($log) => $this->present($log, $emails->all()));
        return response()->json(['data' => $data, 'total' => $page->total()]);
    }

    public function stats(Request $request)
    {
        $this->validateFilters($request);
        $rows = $this->filtered($request)
            ->toBase()
            ->selectRaw('type, COUNT(*) as cnt, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as income, SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) as expense')
            ->groupBy('type')
            ->get();
        $types = $rows->map(fn ($r) => [
            'type' => $r->type,
            'type_name' => BalanceLog::TYPE_NAMES[$r->type] ?? $r->type,
            'count' => (int) $r->cnt,
            'income' => (int) $r->income,
            'expense' => (int) $r->expense,
        ])->sortByDesc(fn (array $r) => (int) $r['income'] - (int) $r['expense'])->values();
        return $this->success([
            'income' => (int) $types->sum('income'),
            'expense' => (int) $types->sum('expense'),
            'count' => (int) $types->sum('count'),
            'types' => $types,
            'type_names' => BalanceLog::TYPE_NAMES,
            // 全站用户当前余额合计（平台对用户的负债）
            'total_balance' => (int) User::sum('balance'),
        ]);
    }

    public function export(Request $request)
    {
        $this->validateFilters($request);
        $query = $this->filtered($request)->orderByDesc('id');
        $filename = 'balance-log-' . date('Ymd-His') . '.csv';
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['时间', '用户', '类型', '变动(元)', '变动前(元)', '变动后(元)', '订单号', '操作人', '备注']);
            $query->chunk(1000, function ($logs) use ($out) {
                $ids = $logs->pluck('user_id')->merge($logs->pluck('operator_id'))->filter()->unique();
                $emails = User::whereIn('id', $ids)->pluck('email', 'id');
                foreach ($logs as $log) {
                    /** @var BalanceLog $log */
                    fputcsv($out, [
                        date('Y-m-d H:i:s', (int) $log->getRawOriginal('created_at')),
                        $emails[$log->user_id] ?? $log->user_id,
                        BalanceLog::TYPE_NAMES[$log->type] ?? $log->type,
                        number_format($log->amount / 100, 2, '.', ''),
                        number_format($log->balance_before / 100, 2, '.', ''),
                        number_format($log->balance_after / 100, 2, '.', ''),
                        $log->trade_no,
                        $log->operator_id ? ($emails[$log->operator_id] ?? $log->operator_id) : '',
                        $log->remark,
                    ]);
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'user_id' => 'nullable|integer',
            'email' => 'nullable|string|max:128',
            'type' => 'nullable|string|max:24',
            'trade_no' => 'nullable|string|max:64',
            'direction' => 'nullable|in:in,out',
            'start' => 'nullable|integer',
            'end' => 'nullable|integer',
            'current' => 'nullable|integer|min:1',
            'pageSize' => 'nullable|integer|min:1|max:100',
        ]);
    }

    private function filtered(Request $request): Builder
    {
        $query = BalanceLog::query();
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('email')) {
            $ids = User::where('email', 'like', '%' . $request->input('email') . '%')->limit(500)->pluck('id');
            $query->whereIn('user_id', $ids);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }
        if ($request->filled('trade_no')) {
            $query->where('trade_no', $request->input('trade_no'));
        }
        if ($request->input('direction') === 'in') {
            $query->where('amount', '>', 0);
        } elseif ($request->input('direction') === 'out') {
            $query->where('amount', '<', 0);
        }
        if ($request->filled('start')) {
            $query->where('created_at', '>=', (int) $request->input('start'));
        }
        if ($request->filled('end')) {
            $query->where('created_at', '<', (int) $request->input('end'));
        }
        return $query;
    }

    /** @param array<int, string> $emails */
    private function present(mixed $log, array $emails): array
    {
        /** @var BalanceLog $log */
        return [
            'id' => $log->id,
            'user_id' => $log->user_id,
            'email' => $emails[$log->user_id] ?? null,
            'type' => $log->type,
            'type_name' => BalanceLog::TYPE_NAMES[$log->type] ?? $log->type,
            'amount' => (int) $log->amount,
            'balance_before' => (int) $log->balance_before,
            'balance_after' => (int) $log->balance_after,
            'trade_no' => $log->trade_no,
            'operator_id' => $log->operator_id,
            'operator_email' => $log->operator_id ? ($emails[$log->operator_id] ?? null) : null,
            'remark' => $log->remark,
            'created_at' => (int) $log->getRawOriginal('created_at'),
        ];
    }
}
