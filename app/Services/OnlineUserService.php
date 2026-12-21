<?php

namespace App\Services;

use App\Models\Server;
use App\Models\StatUser;
use App\Models\StatUserServer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 后台「节点管理 → 在线用户」：谁在线、正在用哪个节点、今天/近 3 天/近 7 天用了多少流量、一天里哪些时段在用。
 *
 * 数据来源：
 * - 正在用的节点、按节点的流量、按小时的时段：v2_stat_user_server（节点每次上报流量时按小时累加，保留 8 天）。
 * - 今天/近 3 天/近 7 天总流量：v2_stat_user（每日计费流量，上线前的历史也有）。
 * 两者都是计费流量（已乘节点倍率），和用户已用流量同口径。
 */
class OnlineUserService
{
    /** 最近 10 分钟有流量上报算在线，和仪表盘「在线用户」、users.t 的口径一致 */
    public const ONLINE_WINDOW = 600;
    /** 明细保留天数（reset:log 清理） */
    public const KEEP_DAYS = 8;
    /** 列表最多返回的人数，防止异常情况下一次查太多 */
    private const MAX_USERS = 1000;

    /**
     * 节点上报流量时调用：把这一包按用户累加到当前小时。
     *
     * @param array<int|string, mixed> $data 用户ID => [上行, 下行]（实际字节）
     */
    public function record(int $serverId, float $rate, array $data, int $reportedAt): void
    {
        $hour = strtotime(date('Y-m-d H:00:00', $reportedAt));
        $rows = [];
        foreach ($data as $uid => $v) {
            $uid = (int) $uid;
            if ($uid <= 0 || !is_array($v) || !isset($v[0], $v[1])) {
                continue;
            }
            $u = max(0, (int) round(((float) $v[0]) * $rate));
            $d = max(0, (int) round(((float) $v[1]) * $rate));
            $rows[] = '(' . $uid . ',' . $serverId . ',' . $hour . ',' . $u . ',' . $d . ',' . $reportedAt . ')';
        }
        if (!$rows) {
            return;
        }

        $conn = DB::connection();
        $table = $conn->getTablePrefix() . (new StatUserServer())->getTable();
        $insert = "INSERT INTO {$table} (user_id, server_id, record_at, u, d, last_at) VALUES ";
        $driver = $conn->getDriverName();
        if ($driver === 'pgsql') {
            $tail = " ON CONFLICT (user_id, server_id, record_at) DO UPDATE SET u = {$table}.u + EXCLUDED.u, d = {$table}.d + EXCLUDED.d, last_at = GREATEST({$table}.last_at, EXCLUDED.last_at)";
        } elseif ($driver === 'sqlite') {
            $tail = ' ON CONFLICT (user_id, server_id, record_at) DO UPDATE SET u = u + excluded.u, d = d + excluded.d, last_at = MAX(last_at, excluded.last_at)';
        } else {
            $tail = ' ON DUPLICATE KEY UPDATE u = u + VALUES(u), d = d + VALUES(d), last_at = GREATEST(last_at, VALUES(last_at))';
        }

        // 值全部是整数，直接拼入 SQL；分批避免单条语句过长
        foreach (array_chunk($rows, 500) as $chunk) {
            $conn->statement($insert . implode(',', $chunk) . $tail);
        }
    }

    /**
     * 在线用户列表。
     *
     * @return array{users: list<array<string, mixed>>, total: int, truncated: bool, tracked_since: int|null, window: int}
     */
    public function onlineList(?int $serverId = null, string $keyword = ''): array
    {
        $now = time();
        $since = $now - self::ONLINE_WINDOW;

        // 用户 => [节点 => 最后上报时间]
        $current = [];
        StatUserServer::where('last_at', '>=', $since)
            ->groupBy('user_id', 'server_id')
            ->selectRaw('user_id, server_id, MAX(last_at) as last_at')
            ->toBase()
            ->get()
            ->each(function ($r) use (&$current) {
                $current[(int) $r->user_id][(int) $r->server_id] = (int) $r->last_at;
            });

        if ($serverId) {
            $uids = array_keys(array_filter($current, fn ($nodes) => isset($nodes[$serverId])));
        } else {
            // 明细表刚上线时还没数据，users.t 兜底（这部分用户暂时不知道在哪个节点）
            $uids = array_values(array_unique(array_merge(
                array_keys($current),
                User::where('t', '>=', $since)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            )));
        }

        $query = User::with('plan:id,name')->whereIn('id', $uids ?: [0]);
        $keyword = trim($keyword);
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('email', 'like', '%' . $keyword . '%');
                if (ctype_digit($keyword)) {
                    $q->orWhere('id', (int) $keyword);
                }
            });
        }
        $users = $query->get(['id', 'email', 'plan_id', 't', 'online_count', 'expired_at', 'banned', 'u', 'd', 'transfer_enable']);
        $total = $users->count();
        $users = $users
            ->sortByDesc(fn ($u) => max([(int) $u->t, ...array_values($current[$u->id] ?? [])]))
            ->take(self::MAX_USERS)
            ->values();

        $ids = $users->pluck('id')->all();
        $totals = $this->dailyTotals($ids);
        $hourly = $this->hourly($ids);

        $serverIds = [];
        foreach ($ids as $id) {
            $serverIds = array_merge($serverIds, array_keys($current[$id] ?? []), array_keys($hourly[$id]['nodes'] ?? []));
        }
        $names = $this->serverNames($serverIds);

        $list = [];
        foreach ($users as $user) {
            $id = (int) $user->id;
            $h = $hourly[$id] ?? null;
            $nowNodes = [];
            foreach ($current[$id] ?? [] as $sid => $at) {
                $nowNodes[] = ['id' => $sid, 'name' => $names[$sid]['name'] ?? "#{$sid}", 'type' => $names[$sid]['type'] ?? null, 'last_at' => $at];
            }
            usort($nowNodes, fn ($a, $b) => $b['last_at'] <=> $a['last_at']);

            $nodes7 = [];
            foreach ($h['nodes'] ?? [] as $sid => $n) {
                $nodes7[] = ['id' => $sid, 'name' => $names[$sid]['name'] ?? "#{$sid}", 'today' => $n['today'], 'd7' => $n['d7']];
            }
            usort($nodes7, fn ($a, $b) => $b['d7'] <=> $a['d7']);

            $t = $totals[$id] ?? ['today' => 0, 'd3' => 0, 'd7' => 0];
            $list[] = [
                'id' => $id,
                'email' => $user->email,
                'plan' => $user->plan->name ?? null,
                'expired_at' => $user->expired_at ? (int) $user->expired_at : null,
                'banned' => (bool) $user->banned,
                'devices' => (int) $user->online_count,
                'used' => (int) $user->u + (int) $user->d,
                'transfer_enable' => (int) $user->transfer_enable,
                'last_at' => max([(int) $user->t, ...array_column($nowNodes, 'last_at')]),
                'nodes_now' => $nowNodes,
                'nodes_7d' => array_slice($nodes7, 0, 6),
                'today' => $t['today'],
                'd3' => $t['d3'],
                'd7' => $t['d7'],
                'hours' => $h['hours'] ?? array_fill(0, 24, 0),
                'first_today' => $h['first_today'] ?? null,
            ];
        }

        return [
            'users' => $list,
            'total' => $total,
            'truncated' => $total > count($list),
            'tracked_since' => $this->trackedSince(),
            'window' => self::ONLINE_WINDOW,
        ];
    }

    /**
     * 单个用户近 7 天：每天每小时的流量（7×24）和每个节点的流量。
     *
     * @return array<string, mixed>
     */
    public function userDetail(int $userId): array
    {
        $today = strtotime('today');
        $day3 = strtotime('-2 days', $today);
        $day7 = strtotime('-6 days', $today);

        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $start = strtotime("-{$i} days", $today);
            $days[date('Y-m-d', $start)] = ['date' => date('Y-m-d', $start), 'total' => 0, 'hours' => array_fill(0, 24, 0)];
        }
        foreach (StatUser::where('user_id', $userId)->where('record_type', 'd')->where('record_at', '>=', $day7)
            ->groupBy('record_at')->selectRaw('record_at, SUM(u + d) as total')->toBase()->get() as $r) {
            $key = date('Y-m-d', (int) $r->record_at);
            if (isset($days[$key])) {
                $days[$key]['total'] = (int) $r->total;
            }
        }

        $nodes = [];
        $rows = StatUserServer::where('user_id', $userId)->where('record_at', '>=', $day7)
            ->get(['server_id', 'record_at', 'u', 'd', 'last_at']);
        foreach ($rows as $r) {
            $bytes = $r->u + $r->d;
            $key = date('Y-m-d', $r->record_at);
            if (isset($days[$key])) {
                $days[$key]['hours'][(int) date('G', $r->record_at)] += $bytes;
            }
            $n = $nodes[$r->server_id] ?? ['today' => 0, 'd3' => 0, 'd7' => 0, 'last_at' => 0, 'hours' => 0];
            $n['d7'] += $bytes;
            if ($r->record_at >= $day3) {
                $n['d3'] += $bytes;
            }
            if ($r->record_at >= $today) {
                $n['today'] += $bytes;
            }
            if ($bytes > 0) {
                $n['hours']++;
            }
            $n['last_at'] = max($n['last_at'], $r->last_at);
            $nodes[$r->server_id] = $n;
        }

        $names = $this->serverNames(array_keys($nodes));
        $nodeList = [];
        foreach ($nodes as $sid => $n) {
            $nodeList[] = ['id' => $sid, 'name' => $names[$sid]['name'] ?? "#{$sid}", 'type' => $names[$sid]['type'] ?? null] + $n;
        }
        usort($nodeList, fn ($a, $b) => $b['d7'] <=> $a['d7']);

        $user = User::with('plan:id,name')->find($userId, ['id', 'email', 'plan_id', 't', 'online_count', 'expired_at']);

        return [
            'user' => $user ? [
                'id' => $user->id,
                'email' => $user->email,
                'plan' => $user->plan->name ?? null,
                'expired_at' => $user->expired_at ? (int) $user->expired_at : null,
                'devices' => (int) $user->online_count,
                'last_at' => (int) $user->t,
            ] : null,
            'days' => array_values($days),
            'nodes' => $nodeList,
            'tracked_since' => $this->trackedSince(),
        ];
    }

    /** 明细表里最早一条记录的时间，前端据此提示「按节点/时段的数据从何时开始」 */
    private function trackedSince(): ?int
    {
        $min = StatUserServer::min('record_at');
        return $min ? (int) $min : null;
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{today:int,d3:int,d7:int}>
     */
    private function dailyTotals(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $today = strtotime('today');
        $day3 = strtotime('-2 days', $today);
        $day7 = strtotime('-6 days', $today);
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            StatUser::whereIn('user_id', $chunk)->where('record_type', 'd')->where('record_at', '>=', $day7)
                ->groupBy('user_id', 'record_at')
                ->selectRaw('user_id, record_at, SUM(u + d) as total')
                ->toBase()
                ->get()
                ->each(function ($r) use (&$out, $today, $day3) {
                    $o = $out[(int) $r->user_id] ?? ['today' => 0, 'd3' => 0, 'd7' => 0];
                    $o['d7'] += (int) $r->total;
                    if ((int) $r->record_at >= $day3) {
                        $o['d3'] += (int) $r->total;
                    }
                    if ((int) $r->record_at >= $today) {
                        $o['today'] += (int) $r->total;
                    }
                    $out[(int) $r->user_id] = $o;
                });
        }
        return $out;
    }

    /**
     * 每个用户近 7 天按小时（0–23 点合计）的流量、各节点流量、今天第一次有流量的整点。
     *
     * @param list<int> $ids
     * @return array<int, array{hours: list<int>, nodes: array<int, array{today:int,d7:int}>, first_today: int|null}>
     */
    private function hourly(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $today = strtotime('today');
        $day7 = strtotime('-6 days', $today);
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = StatUserServer::whereIn('user_id', $chunk)->where('record_at', '>=', $day7)
                ->get(['user_id', 'server_id', 'record_at', 'u', 'd']);
            foreach ($rows as $r) {
                $uid = $r->user_id;
                $o = $out[$uid] ?? ['hours' => array_fill(0, 24, 0), 'nodes' => [], 'first_today' => null];
                $bytes = $r->u + $r->d;
                $o['hours'][(int) date('G', $r->record_at)] += $bytes;
                $n = $o['nodes'][$r->server_id] ?? ['today' => 0, 'd7' => 0];
                $n['d7'] += $bytes;
                if ($r->record_at >= $today) {
                    $n['today'] += $bytes;
                    if ($bytes > 0 && ($o['first_today'] === null || $r->record_at < $o['first_today'])) {
                        $o['first_today'] = $r->record_at;
                    }
                }
                $o['nodes'][$r->server_id] = $n;
                $out[$uid] = $o;
            }
        }
        return $out;
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array{name:string,type:string}>
     */
    private function serverNames(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if (!$ids) {
            return [];
        }
        return Server::whereIn('id', $ids)->get(['id', 'name', 'type'])
            ->mapWithKeys(fn ($s) => [(int) $s->id => ['name' => (string) $s->name, 'type' => (string) $s->type]])
            ->all();
    }
}
