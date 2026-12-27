<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\MailLog;
use App\Models\NodeConnectionLog;
use App\Models\Order;
use App\Models\Plan;
use App\Models\RechargeOrder;
use App\Models\Server;
use App\Models\ServerMachine;
use App\Models\ServerOnlineLog;
use App\Models\StatServer;
use App\Models\StatUserServer;
use App\Models\User;
use App\Support\LandingFacts;
use App\Utils\CacheKey;
use Illuminate\Support\Facades\Cache;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\MetricsRepository;

/**
 * 后台「数据大屏」：一个接口返回整屏数据，前端每 15 秒取一次。
 *
 * 口径与其他页面一致，数字能互相对上：
 * - 收入：付费订单实付 + 已到账充值（同仪表盘、经营分析），按创建/到账时间归属；
 * - 在线用户：10 分钟内有流量上报（同仪表盘）；
 * - 在订付费用户：CapacityService（同「用户规模」页，已排除员工、测试号和免费套餐）；
 * - 节点和地区的在用人数：每人只算在用得最多的节点上，合计不超过在线用户；
 * - 节点：只看启用中的主节点（同告警中心）；从没有过心跳的节点单独标出，不算离线。
 *
 * 大屏会投到公共场合，用户邮箱在这里就打码，接口不返回完整邮箱和任何 IP。
 */
class ScreenService
{
    /** 实时部分的缓存秒数；多块屏幕同时打开时共用一份 */
    public const LIVE_TTL = 10;
    /** 趋势、排行等变化慢的部分 */
    public const TREND_TTL = 60;
    /** 用户来源要逐个 IP 查离线库，缓存久一点 */
    public const SOURCE_TTL = 600;

    private const FEED_LIMIT = 12;
    private const DAYS = 30;

    /** @return array<string, mixed> */
    public function all(): array
    {
        $live = Cache::remember('ADMIN_SCREEN_LIVE', self::LIVE_TTL, fn () => [
            'now' => time(),
            'utc_offset' => (int) date('Z'),
            'kpi' => $this->kpi(),
            'nodes' => $this->nodes(),
            'feed' => $this->feed(),
            'system' => $this->system(),
        ]);
        $trend = Cache::remember('ADMIN_SCREEN_TREND', self::TREND_TTL, fn () => [
            'income_daily' => $this->incomeDaily(),
            'hourly' => $this->hourly(),
            'members' => $this->members(),
            'machines' => $this->machines(),
        ]);
        $sources = Cache::remember('ADMIN_SCREEN_SOURCES', self::SOURCE_TTL, fn () => $this->sources());
        // 和告警中心、仪表盘横幅共用缓存
        $alerts = Cache::remember('ADMIN_ALERTS:' . intdiv(time(), 60), 60, fn () => app(AlertService::class)->all());

        return $live + $trend + ['sources' => $sources, 'alerts' => $alerts];
    }

    private function income(int $from, int $to): int
    {
        return (int) AnalyticsService::paidOrders()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->sum('total_amount') + RechargeService::paidSum($from, $to);
    }

    /** @return array<string, int|null> */
    private function kpi(): array
    {
        $now = time();
        $today = strtotime('today');
        $yesterday = strtotime('-1 day', $today);
        $month = strtotime(date('Y-m-01'));
        $lastMonth = strtotime('-1 month', $month);
        // 上月同期：上月 1 号到同一天同一时刻；上月没有这一天时截到上月底
        $lastMonthSame = min($month, $lastMonth + ($now - $month));
        $online = User::where('t', '>=', $now - OnlineUserService::ONLINE_WINDOW);
        $reportedAt = (int) Cache::get(ServerService::ALIVE_REPORTED_AT_KEY);

        return [
            'today_income' => $this->income($today, $now + 1),
            'yesterday_same_income' => $this->income($yesterday, $yesterday + ($now - $today)),
            'yesterday_income' => $this->income($yesterday, $today),
            'today_orders' => AnalyticsService::paidOrders()->where('created_at', '>=', $today)->count(),
            'today_registers' => User::where('created_at', '>=', $today)->count(),
            'month_income' => $this->income($month, $now + 1),
            'last_month_same_income' => $this->income($lastMonth, $lastMonthSame),
            'last_month_income' => $this->income($lastMonth, $month),
            'online_users' => (clone $online)->count(),
            // 节点超过 15 分钟没上报连接 IP 时设备数恒为 0，返回 null 表示无法统计（同仪表盘）
            'online_devices' => $now - $reportedAt < 900 ? (int) (clone $online)->sum('online_count') : null,
            'today_traffic' => $this->traffic($today),
            'month_traffic' => $this->traffic($month),
        ];
    }

    private function traffic(int $from): int
    {
        return (int) StatServer::where('record_type', 'd')->where('record_at', '>=', $from)
            ->selectRaw('COALESCE(SUM(u + d), 0) as total')->toBase()->value('total');
    }

    /**
     * 启用中的主节点：状态、正在用的人数、今日流量、近 24 小时每小时是否掉过线。
     *
     * @return list<array<string, mixed>>
     */
    private function nodes(): array
    {
        $now = time();
        $hourStart = $now - $now % 3600 - 23 * 3600;

        $users = $this->usersByMainNode($now - OnlineUserService::ONLINE_WINDOW);
        $traffic = StatServer::where('record_type', 'd')->where('record_at', '>=', strtotime('today'))
            ->groupBy('server_id')
            ->selectRaw('server_id, SUM(u + d) as total')
            ->toBase()->pluck('total', 'server_id');
        // 每 5 分钟一次采样，按小时算在线比例
        $uptime = Cache::remember('ADMIN_SCREEN_UPTIME', self::TREND_TTL, function () use ($hourStart) {
            $out = [];
            foreach (ServerOnlineLog::where('recorded_at', '>=', $hourStart)->toBase()->get(['server_id', 'is_online', 'recorded_at']) as $l) {
                $h = intdiv((int) $l->recorded_at - $hourStart, 3600);
                $cell = $out[(int) $l->server_id][$h] ?? [0, 0];
                $out[(int) $l->server_id][$h] = [$cell[0] + ($l->is_online ? 1 : 0), $cell[1] + 1];
            }
            return $out;
        });

        $list = [];
        foreach (Server::query()->whereNull('parent_id')->orderBy('sort')->get() as $s) {
            if ($s->enabled === false) {
                continue;
            }
            $hours = [];
            for ($h = 0; $h < 24; $h++) {
                $cell = $uptime[$s->id][$h] ?? null;
                $hours[] = $cell ? round($cell[0] / $cell[1], 2) : null;
            }
            $id = (int) $s->id;
            $list[] = [
                'id' => $id,
                'name' => (string) $s->name,
                'region' => LandingFacts::regionOf((string) $s->name)[1] ?? null,
                'status' => !$s->last_check_at ? 'untracked' : ($s->is_online ? 'online' : 'offline'),
                'last_check_at' => $s->last_check_at ? (int) $s->last_check_at : null,
                'users' => (int) ($users[$id] ?? 0),
                'traffic_today' => (int) ($traffic[$id] ?? 0),
                'uptime_24h' => $hours,
            ];
        }
        return $list;
    }

    /**
     * 每个在线用户只算在当前用得最多的那个节点上，各节点、各地区相加不会超过在线用户数。
     * 客户端会定时给所有节点测速，每个节点都有几 KB 流量，按「有流量就算在用」会把一个人算进几十个节点。
     *
     * @return array<int, int> 主节点 ID => 人数（子节点算在主节点上）
     */
    private function usersByMainNode(int $since): array
    {
        $parents = Server::query()->whereNotNull('parent_id')->toBase()->pluck('parent_id', 'id');
        $traffic = [];
        $rows = StatUserServer::where('last_at', '>=', $since)
            ->groupBy('user_id', 'server_id')
            ->selectRaw('user_id, server_id, SUM(u + d) as total')
            ->orderBy('server_id')
            ->toBase()->get();
        foreach ($rows as $r) {
            $node = (int) ($parents[$r->server_id] ?? $r->server_id);
            $traffic[(int) $r->user_id][$node] = ($traffic[(int) $r->user_id][$node] ?? 0) + (int) $r->total;
        }
        $count = [];
        foreach ($traffic as $nodes) {
            $main = (int) array_search(max($nodes), $nodes, true);
            $count[$main] = ($count[$main] ?? 0) + 1;
        }
        return $count;
    }

    /**
     * 最新动态：付款、充值到账、新注册，按时间倒序。
     *
     * @return list<array{key:string,type:string,at:int,user:string,title:string,amount:int|null}>
     */
    private function feed(): array
    {
        $orders = AnalyticsService::paidOrders()->with('plan:id,name')
            ->orderByDesc('created_at')->limit(self::FEED_LIMIT)
            ->get(['id', 'user_id', 'plan_id', 'period', 'type', 'total_amount', 'created_at']);
        $recharges = RechargeOrder::where('status', RechargeOrder::STATUS_PAID)
            ->orderByDesc('paid_at')->limit(self::FEED_LIMIT)->get(['id', 'user_id', 'amount', 'paid_at']);
        $registers = User::orderByDesc('created_at')->limit(self::FEED_LIMIT)->get(['id', 'email', 'created_at']);
        $emails = User::whereIn('id', $orders->pluck('user_id')->merge($recharges->pluck('user_id'))->unique())->pluck('email', 'id');

        $items = [];
        foreach ($orders as $o) {
            $isReset = PlanService::getPeriodKey((string) $o->period) === Plan::PERIOD_RESET_TRAFFIC;
            $type = $isReset ? Order::TYPE_RESET_TRAFFIC : (int) $o->type;
            $items[] = [
                'key' => 'o' . $o->id,
                'type' => 'order',
                'at' => (int) $o->getRawOriginal('created_at'),
                'user' => self::maskEmail((string) ($emails[$o->user_id] ?? '')),
                'title' => (Order::$typeMap[$type] ?? '购买') . ' ' . ($o->plan->name ?? '已删除套餐'),
                'amount' => (int) $o->total_amount,
            ];
        }
        foreach ($recharges as $r) {
            $items[] = [
                'key' => 'r' . $r->id,
                'type' => 'recharge',
                'at' => (int) $r->paid_at,
                'user' => self::maskEmail((string) ($emails[$r->user_id] ?? '')),
                'title' => '余额充值',
                'amount' => (int) $r->amount,
            ];
        }
        foreach ($registers as $u) {
            $items[] = [
                'key' => 'u' . $u->id,
                'type' => 'register',
                'at' => (int) $u->getRawOriginal('created_at'),
                'user' => self::maskEmail((string) $u->email),
                'title' => '新用户注册',
                'amount' => null,
            ];
        }
        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);
        return array_slice($items, 0, self::FEED_LIMIT);
    }

    /** alice@example.com → al***@example.com */
    public static function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return $email === '' ? '已删除用户' : mb_substr($email, 0, 2) . '***';
        }
        $name = substr($email, 0, $at);
        return mb_substr($name, 0, mb_strlen($name) > 3 ? 2 : 1) . '***' . substr($email, $at);
    }

    /** @return array<string, mixed> 取不到的项为 null，前端显示「无法获取」 */
    private function system(): array
    {
        $schedule = (int) Cache::get(CacheKey::get('SCHEDULE_LAST_CHECK_AT', null));
        $horizon = null;
        try {
            $masters = collect(app(MasterSupervisorRepository::class)->all());
            $horizon = [
                'running' => $masters->isNotEmpty() && !$masters->contains(fn ($m) => $m->status === 'paused'),
                'jobs_per_minute' => (int) app(MetricsRepository::class)->jobsProcessedPerMinute(),
                'failed' => (int) app(JobRepository::class)->countRecentlyFailed(),
            ];
        } catch (\Throwable) {
            // Redis 或 Horizon 不可用
        }
        $since = time() - 86400;
        $backup = Backup::whereIn('status', [Backup::STATUS_SUCCESS, Backup::STATUS_FAILED])->orderByDesc('id')->first();

        return [
            'schedule' => ['running' => $schedule > 0 && time() - $schedule < 120, 'last_at' => $schedule ?: null],
            'horizon' => $horizon,
            'mail' => [
                'total' => MailLog::where('created_at', '>=', $since)->count(),
                'failed' => MailLog::where('created_at', '>=', $since)->whereNotNull('error')->count(),
            ],
            'backup' => [
                'enable' => BackupService::settings()['enable'],
                'ok' => $backup ? $backup->status === Backup::STATUS_SUCCESS : null,
                'last_at' => $backup ? (int) $backup->getRawOriginal('created_at') : null,
            ],
        ];
    }

    /** @return list<array{date:string,amount:int}> */
    private function incomeDaily(): array
    {
        $start = strtotime('-' . (self::DAYS - 1) . ' days', strtotime('today'));
        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $days[date('Y-m-d', strtotime("+{$i} days", $start))] = 0;
        }
        foreach (AnalyticsService::paidOrders()->where('created_at', '>=', $start)->toBase()->get(['total_amount', 'created_at']) as $o) {
            $day = date('Y-m-d', (int) $o->created_at);
            if (isset($days[$day])) {
                $days[$day] += (int) $o->total_amount;
            }
        }
        foreach (RechargeOrder::where('status', RechargeOrder::STATUS_PAID)->where('paid_at', '>=', $start)->toBase()->get(['amount', 'paid_at']) as $r) {
            $day = date('Y-m-d', (int) $r->paid_at);
            if (isset($days[$day])) {
                $days[$day] += (int) $r->amount;
            }
        }
        return array_map(fn ($date, $amount) => ['date' => $date, 'amount' => $amount], array_keys($days), array_values($days));
    }

    /**
     * 今天和昨天每小时的流量（计费流量）和使用人数（去重）。今天还没到的小时为 null。
     *
     * @return array{today: list<array{traffic:int,users:int}|null>, yesterday: list<array{traffic:int,users:int}|null>}
     */
    private function hourly(): array
    {
        $today = strtotime('today');
        $yesterday = strtotime('-1 day', $today);
        $rows = StatUserServer::where('record_at', '>=', $yesterday)
            ->groupBy('record_at')
            ->selectRaw('record_at, SUM(u + d) as traffic, COUNT(DISTINCT user_id) as users')
            ->toBase()->get()->keyBy('record_at');
        $build = function (int $dayStart) use ($rows): array {
            $out = [];
            for ($h = 0; $h < 24; $h++) {
                $at = $dayStart + $h * 3600;
                $r = $rows[$at] ?? null;
                $out[] = $at > time() ? null : ['traffic' => (int) ($r->traffic ?? 0), 'users' => (int) ($r->users ?? 0)];
            }
            return $out;
        };
        return ['today' => $build($today), 'yesterday' => $build($yesterday)];
    }

    /** @return array<string, mixed> 在订付费用户：总数、上限、套餐构成、7 天内到期人数 */
    private function members(): array
    {
        $status = CapacityService::status();
        $names = Plan::whereIn('id', array_keys($status['by_plan']))->pluck('name', 'id');
        $plans = [];
        foreach ($status['by_plan'] as $id => $count) {
            $plans[] = ['id' => (int) $id, 'name' => (string) ($names[$id] ?? "套餐 #{$id}"), 'count' => (int) $count];
        }
        usort($plans, fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'total' => $status['total'],
            'limit' => $status['enable'] ? $status['limit'] : null,
            'plans' => $plans,
            'expiring_7d' => User::whereNotNull('plan_id')->where('banned', 0)
                ->where('expired_at', '>=', time())->where('expired_at', '<', time() + 7 * 86400)->count(),
            'registered' => User::count(),
        ];
    }

    /** @return list<array<string, mixed>> 装了机器端的服务器负载；没有就是空数组 */
    private function machines(): array
    {
        $pct = fn ($v) => is_array($v) && !empty($v['total']) ? round(($v['used'] ?? 0) / $v['total'] * 100, 1) : null;
        return ServerMachine::where('is_active', true)->orderBy('id')->get()
            ->filter(fn (ServerMachine $m) => is_array($m->load_status) && $m->last_seen_at)
            ->map(fn (ServerMachine $m) => [
                'id' => (int) $m->id,
                'name' => (string) $m->name,
                'online' => time() - (int) $m->last_seen_at < 300,
                'cpu' => isset($m->load_status['cpu']) ? round((float) $m->load_status['cpu'], 1) : null,
                'mem' => $pct($m->load_status['mem'] ?? null),
                'disk' => $pct($m->load_status['disk'] ?? null),
            ])->values()->all();
    }

    /**
     * 近 24 小时用户从哪里连过来：按连接 IP 的归属地（中国大陆到省，其余到国家/地区）统计去重人数，
     * flows 是「来源地 → 节点地区」的人数，画流向图用。每人只算到近 24 小时用得最多的那个地区：
     * 客户端会定时给所有节点测速，按连接过的节点算，每个地区的人数都差不多。
     * 节点名认不出地区的归到「其他地区」。只用离线库，不把用户 IP 发给外部接口；返回里只有地区和人数，没有 IP。
     *
     * @return array{regions: list<array{name:string,users:int}>, flows: list<array{from:string,to:string,users:int}>, unknown:int}
     */
    private function sources(): array
    {
        $regionOf = [];
        $users = [];
        $known = [];
        $seen = [];
        $rows = NodeConnectionLog::where('last_seen_at', '>=', time() - 86400)
            ->select(['user_id', 'node_id', 'ip'])->toBase()->get();
        foreach ($rows as $r) {
            $seen[$r->user_id] = true;
            if (!array_key_exists($r->ip, $regionOf)) {
                $regionOf[$r->ip] = IpRegionService::area((string) $r->ip);
            }
            if ($regionOf[$r->ip] !== null) {
                $users[$regionOf[$r->ip]][$r->user_id] = true;
                $known[$r->user_id] = true;
            }
        }
        $list = [];
        foreach ($users as $name => $ids) {
            $list[] = ['name' => (string) $name, 'users' => count($ids)];
        }
        usort($list, fn ($a, $b) => $b['users'] <=> $a['users']);
        $main = $this->mainRegions(time() - 86400);
        $flows = [];
        foreach ($users as $from => $ids) {
            $targets = array_count_values(array_values(array_intersect_key($main, $ids)));
            foreach ($targets as $to => $count) {
                $flows[] = ['from' => (string) $from, 'to' => (string) $to, 'users' => $count];
            }
        }
        usort($flows, fn ($a, $b) => $b['users'] <=> $a['users']);
        return ['regions' => $list, 'flows' => $flows, 'unknown' => count($seen) - count($known)];
    }

    /**
     * 每个用户这段时间里用得最多的节点地区（按流量，子节点算在主节点上）。
     *
     * @return array<int, string> 用户 ID => 地区
     */
    private function mainRegions(int $since): array
    {
        $servers = Server::query()->toBase()->get(['id', 'name', 'parent_id'])->keyBy('id');
        $traffic = [];
        $rows = StatUserServer::where('last_at', '>=', $since)
            ->groupBy('user_id', 'server_id')
            ->selectRaw('user_id, server_id, SUM(u + d) as total')
            ->orderBy('server_id')
            ->toBase()->get();
        foreach ($rows as $r) {
            $node = $servers[$r->server_id] ?? null;
            $node = $servers[$node->parent_id ?? 0] ?? $node;
            if (!$node) {
                continue;
            }
            $region = LandingFacts::regionOf((string) $node->name)[1] ?? '其他地区';
            $traffic[(int) $r->user_id][$region] = ($traffic[(int) $r->user_id][$region] ?? 0) + (int) $r->total;
        }
        return array_map(fn (array $t) => (string) array_search(max($t), $t, true), $traffic);
    }
}
