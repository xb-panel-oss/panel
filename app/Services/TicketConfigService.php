<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;

/**
 * 工单增强：分类、快捷回复、超时时长（存 admin_setting），以及首响统计。
 */
class TicketConfigService
{
    public const DEFAULT_CATEGORIES = ['无法连接', '速度慢', '支付问题', '套餐咨询', '账号问题', '其他'];

    public const DEFAULT_QUICK_REPLIES = [
        ['title' => '已收到', 'content' => "您好，问题已收到，我们正在排查，请稍候。"],
        ['title' => '更新订阅', 'content' => "您好，请在客户端里更新一次订阅（或删除后重新导入订阅链接），然后切换其他节点试试。如果仍然不行，请告诉我们使用的客户端和设备。"],
        ['title' => '支付未到账', 'content' => "您好，请提供订单号和付款截图，我们核实后会为您处理。"],
        ['title' => '已处理', 'content' => "您好，问题已处理，请再试一下。如还有问题随时回复这个工单。"],
    ];

    /** @return list<string> */
    public static function categories(): array
    {
        $list = admin_setting('ticket_categories');
        if (!is_array($list)) {
            return self::DEFAULT_CATEGORIES;
        }
        return array_values(array_filter(array_map(fn ($c) => trim((string) $c), $list), fn ($c) => $c !== ''));
    }

    /** @return list<array{title:string, content:string}> */
    public static function quickReplies(): array
    {
        $list = admin_setting('ticket_quick_replies');
        if (!is_array($list)) {
            return self::DEFAULT_QUICK_REPLIES;
        }
        $out = [];
        foreach ($list as $item) {
            if (is_array($item) && trim((string) ($item['title'] ?? '')) !== '' && trim((string) ($item['content'] ?? '')) !== '') {
                $out[] = ['title' => trim((string) $item['title']), 'content' => (string) $item['content']];
            }
        }
        return $out;
    }

    public static function overdueHours(): int
    {
        return max(1, min(168, (int) admin_setting('ticket_overdue_hours', 24)));
    }

    /**
     * @param array{categories?: array<mixed>, quick_replies?: array<mixed>, overdue_hours?: int} $data
     */
    public static function save(array $data): void
    {
        $save = [];
        if (array_key_exists('categories', $data)) {
            $cats = array_values(array_unique(array_filter(array_map(fn ($c) => mb_substr(trim((string) $c), 0, 32), $data['categories']), fn ($c) => $c !== '')));
            $save['ticket_categories'] = array_slice($cats, 0, 30);
        }
        if (array_key_exists('quick_replies', $data)) {
            $list = [];
            foreach ($data['quick_replies'] as $item) {
                $title = mb_substr(trim((string) ($item['title'] ?? '')), 0, 40);
                $content = mb_substr(trim((string) ($item['content'] ?? '')), 0, 4000);
                if ($title !== '' && $content !== '') {
                    $list[] = ['title' => $title, 'content' => $content];
                }
            }
            $save['ticket_quick_replies'] = array_slice($list, 0, 50);
        }
        if (array_key_exists('overdue_hours', $data)) {
            $save['ticket_overdue_hours'] = max(1, min(168, (int) $data['overdue_hours']));
        }
        if ($save) {
            admin_setting($save);
        }
    }

    /**
     * 最近 N 天的工单统计：新建/关闭数、首响时间、按分类、按管理员回复数。
     *
     * @return array<string, mixed>
     */
    public static function stats(int $days): array
    {
        $since = strtotime('today') - ($days - 1) * 86400;
        $hours = self::overdueHours();

        $created = Ticket::query()->toBase()->where('created_at', '>=', $since)
            ->get(['id', 'user_id', 'category', 'created_at', 'first_reply_at', 'status']);
        $waits = $created->filter(fn ($t) => $t->first_reply_at)
            ->map(fn ($t) => max(0, (int) $t->first_reply_at - (int) $t->created_at))
            ->sort()->values();
        $median = null;
        if ($waits->count()) {
            $mid = intdiv($waits->count(), 2);
            $median = $waits->count() % 2 ? $waits[$mid] : intdiv($waits[$mid - 1] + $waits[$mid], 2);
        }

        $byCategory = $created->groupBy(fn ($t) => $t->category ?: '未分类')
            ->map(fn ($g, $k) => ['category' => (string) $k, 'count' => $g->count()])
            ->sortByDesc('count')->values();

        // 管理员回复数：工单发起人以外的人发的消息
        $replies = TicketMessage::query()->toBase()
            ->join('v2_ticket', 'v2_ticket.id', '=', 'v2_ticket_message.ticket_id')
            ->where('v2_ticket_message.created_at', '>=', $since)
            ->whereColumn('v2_ticket_message.user_id', '!=', 'v2_ticket.user_id')
            ->groupBy('v2_ticket_message.user_id')
            ->selectRaw('v2_ticket_message.user_id as admin_id, COUNT(*) as replies, COUNT(DISTINCT v2_ticket_message.ticket_id) as tickets')
            ->get();
        $emails = User::whereIn('id', $replies->pluck('admin_id'))->pluck('email', 'id');
        $byAdmin = $replies->map(fn ($r) => [
            'admin_id' => (int) $r->admin_id,
            'email' => $emails[$r->admin_id] ?? ('#' . $r->admin_id),
            'replies' => (int) $r->replies,
            'tickets' => (int) $r->tickets,
        ])->sortByDesc('replies')->values();

        $waiting = Ticket::where('status', Ticket::STATUS_OPENING)->where('reply_status', Ticket::REPLY_STATUS_WAITING);

        return [
            'days' => $days,
            'overdue_hours' => $hours,
            'created' => $created->count(),
            'closed' => Ticket::where('status', Ticket::STATUS_CLOSED)->where('updated_at', '>=', $since)->count(),
            'waiting' => (clone $waiting)->count(),
            'overdue' => (clone $waiting)->where('updated_at', '<', time() - $hours * 3600)->count(),
            'responded' => $waits->count(),
            'avg_first_response' => $waits->count() ? (int) round($waits->avg()) : null,
            'median_first_response' => $median,
            'within_target' => $waits->filter(fn ($w) => $w <= $hours * 3600)->count(),
            'by_category' => $byCategory,
            'by_admin' => $byAdmin,
        ];
    }
}
