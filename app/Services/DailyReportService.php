<?php

namespace App\Services;

use App\Jobs\SendTelegramJob;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Support\AdminPermission;
use Illuminate\Support\Facades\Cache;

/**
 * Telegram 每日经营日报：每天定时把前一天的收入、订单、注册、到期、工单和告警发给管理员。
 *
 * 设置存 admin_setting：daily_report_enable、daily_report_hour（0–23，按服务器时区）。
 * 收件人：绑定了 Telegram 且有「仪表盘与经营分析」权限的管理员（超级管理员都有）。
 */
class DailyReportService
{
    public static function enabled(): bool
    {
        return (bool) admin_setting('daily_report_enable', false);
    }

    public static function hour(): int
    {
        return max(0, min(23, (int) admin_setting('daily_report_hour', 9)));
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    public static function recipients()
    {
        return User::where('is_admin', 1)->whereNotNull('telegram_id')->where('telegram_id', '!=', 0)
            ->get()
            ->filter(fn (User $u) => !$u->banned && in_array('dashboard', AdminPermission::modules($u) ?? ['dashboard'], true))
            ->values();
    }

    /**
     * 统计某一天（默认昨天）的数据。金额单位：分。
     *
     * @return array<string, mixed>
     */
    public static function collect(?string $date = null): array
    {
        $start = $date ? strtotime($date . ' 00:00:00') : strtotime('yesterday');
        $end = $start + 86400;

        $paid = fn (int $from, int $to) => Order::query()->toBase()
            ->whereIn('status', AnalyticsService::PAID_STATUSES)
            ->where('total_amount', '>', 0)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to);

        $byType = $paid($start, $end)->groupBy('type')
            ->selectRaw('type, COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as amount')
            ->get()->keyBy('type');
        // 余额充值按到账时间算进收入（用余额买的套餐实付为 0，不会重复计）
        $recharge = ['count' => RechargeService::paidCount($start, $end), 'amount' => RechargeService::paidSum($start, $end)];
        $income = (int) $byType->sum('amount') + $recharge['amount'];
        $prevIncome = (int) $paid($start - 86400, $start)->sum('total_amount') + RechargeService::paidSum($start - 86400, $start);
        $weekAvg = (int) round(((int) $paid($start - 7 * 86400, $start)->sum('total_amount') + RechargeService::paidSum($start - 7 * 86400, $start)) / 7);

        $type = fn (int $t) => ['count' => (int) ($byType[$t]->cnt ?? 0), 'amount' => (int) ($byType[$t]->amount ?? 0)];

        $now = time();
        $alerts = collect(app(AlertService::class)->all());
        $hours = TicketConfigService::overdueHours();
        $waiting = Ticket::where('status', Ticket::STATUS_OPENING)->where('reply_status', Ticket::REPLY_STATUS_WAITING);

        return [
            'date' => date('Y-m-d', $start),
            'income' => $income,
            'prev_income' => $prevIncome,
            'week_avg' => $weekAvg,
            'orders' => (int) $byType->sum('cnt'),
            'paying_users' => (int) $paid($start, $end)->distinct()->count('user_id'),
            'new' => $type(Order::TYPE_NEW_PURCHASE),
            'renew' => $type(Order::TYPE_RENEWAL),
            'upgrade' => $type(Order::TYPE_UPGRADE),
            'reset' => $type(Order::TYPE_RESET_TRAFFIC),
            'pack' => $type(Order::TYPE_TRAFFIC_PACK),
            'recharge' => $recharge,
            'registered' => User::where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'expiring_3d' => User::whereNotNull('plan_id')->where('expired_at', '>=', $now)->where('expired_at', '<', $now + 3 * 86400)->count(),
            'expired_yesterday' => User::whereNotNull('plan_id')->where('expired_at', '>=', $start)->where('expired_at', '<', $end)->count(),
            'tickets_created' => Ticket::where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'tickets_waiting' => (clone $waiting)->count(),
            'tickets_overdue' => (clone $waiting)->where('updated_at', '<', $now - $hours * 3600)->count(),
            'alerts_danger' => $alerts->where('level', 'danger')->pluck('title')->values()->all(),
            'alerts_warning' => $alerts->where('level', 'warning')->count(),
            // 用户规模：功能开着才有，统计口径与前台「用户规模」页一致
            'capacity' => CapacityService::enabled() ? (function () {
                $s = CapacityService::status();
                return ['total' => $s['total'], 'premium' => $s['premium'], 'normal' => $s['normal'], 'limit' => $s['limit'], 'full' => $s['full']];
            })() : null,
        ];
    }

    /** @param array<string, mixed> $d */
    public static function format(array $d): string
    {
        $yuan = fn (int $cents) => number_format($cents / 100, 2);
        $trend = function (int $now, int $prev): string {
            if ($prev <= 0) {
                return $now > 0 ? '（前一天为 0）' : '';
            }
            $pct = round(($now - $prev) / $prev * 100);
            return $pct >= 0 ? "（较前一天 +{$pct}%）" : "（较前一天 {$pct}%）";
        };
        $line = fn (string $label, array $t) => $t['count'] ? "  · {$label} {$t['count']} 单 ¥{$yuan($t['amount'])}" : null;

        $lines = array_filter([
            '📊 *' . admin_setting('app_name', 'XBoard') . ' 日报 ' . $d['date'] . '*',
            '',
            '💰 收入 ¥' . $yuan($d['income']) . $trend($d['income'], $d['prev_income']),
            '    近 7 天日均 ¥' . $yuan($d['week_avg']),
            "🧾 付费订单 {$d['orders']} 单，{$d['paying_users']} 人付费",
            $line('新购', $d['new']),
            $line('续费', $d['renew']),
            $line('升级', $d['upgrade']),
            $line('流量重置', $d['reset']),
            isset($d['pack']) ? $line('流量加油包', $d['pack']) : null,
            isset($d['recharge']) && $d['recharge']['count'] ? "  · 余额充值 {$d['recharge']['count']} 笔 ¥{$yuan($d['recharge']['amount'])}" : null,
            "👤 新注册 {$d['registered']} 人",
            !empty($d['capacity']) ? self::capacityLine($d['capacity']) : null,
            "⏳ 昨日到期 {$d['expired_yesterday']} 人，未来 3 天到期 {$d['expiring_3d']} 人",
            "💬 新工单 {$d['tickets_created']} 个，待回复 {$d['tickets_waiting']} 个" . ($d['tickets_overdue'] ? "（{$d['tickets_overdue']} 个已超时）" : ''),
            $d['alerts_danger'] ? '🚨 需要马上处理：' . implode('；', $d['alerts_danger']) : null,
            $d['alerts_warning'] ? "⚠️ 另有 {$d['alerts_warning']} 条告警，见后台告警中心" : null,
            !$d['alerts_danger'] && !$d['alerts_warning'] ? '✅ 没有告警' : null,
        ], fn ($l) => $l !== null);

        // Telegram markdown 下 _ * ` [ 有特殊含义，正文里的统一转义（标题行除外）
        return implode("\n", array_map(
            fn ($l, $i) => $i === 0 ? $l : str_replace(['_', '*', '`', '['], ['\_', '\*', '\`', '\['], $l),
            $lines,
            array_keys($lines)
        ));
    }

    /** 付费用户 X/上限；离上限 50 人以内提醒准备满员话术 */
    private static function capacityLine(array $c): string
    {
        $line = "👥 付费用户 {$c['total']}/{$c['limit']}（精品 {$c['premium']} · 普通 {$c['normal']}）";
        if ($c['full']) {
            return $line . '，已满员，新用户注册已关闭';
        }
        $left = $c['limit'] - $c['total'];
        return $left <= 50 ? $line . "，还剩 {$left} 个名额，注意准备满员话术" : $line;
    }

    /** @return int 发送的人数 */
    public static function send(?string $date = null, ?int $onlyUserId = null): int
    {
        $text = self::format(self::collect($date));
        $sent = 0;
        foreach (self::recipients() as $user) {
            if ($onlyUserId && $user->id !== $onlyUserId) {
                continue;
            }
            SendTelegramJob::dispatch((int) $user->telegram_id, $text);
            $sent++;
        }
        return $sent;
    }

    /** 定时任务每小时调一次：到点且今天还没发过才发 */
    public static function sendIfDue(): bool
    {
        if (!self::enabled() || !(bool) admin_setting('telegram_bot_enable', 0) || (int) date('G') !== self::hour()) {
            return false;
        }
        if (!Cache::add('daily_report_sent:' . date('Ymd'), 1, 86400 * 2)) {
            return false;
        }
        self::send();
        return true;
    }
}
