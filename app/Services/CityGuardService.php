<?php

namespace App\Services;

use App\Jobs\SendEmailJob;
use App\Models\CityGuardEvent;
use App\Models\NodeConnectionLog;
use App\Models\SubscribeLog;
use App\Models\User;
use App\Utils\Helper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 明显异常检测（1 小时窗口、横跨 >5 个城市/省份），触发后不自动处理：
 * 先建待审核事件（pending）并通过 Telegram 机器人提醒管理员（邮箱/数量/省份列表/类型，
 * 带「处理 / 放行」按钮），等人工审核决定，避免误报直接伤用户。
 * - 订阅拉取源 IP >5 → 审核点「处理」后重置订阅链接（token/uuid）+ 发邮件通知找客服。
 * - 节点连接源 IP >5 → 审核点「处理」后暂时取消订阅（不封号）+ 打下单限制标记 + 发邮件找客服。
 *   标记（order_restricted_at）在位期间不能下单，客服核实后手动清标记解除。
 * - 点「放行」只记录 dismissed，不动订阅；同一批 IP 不会反复触发。
 *
 * 排除：机房/代理 IP（ip-api hosting/proxy 标记，经节点/WARP 访问不算所在地）、
 * 自有机器 IP（own_node_ips 设置 + 节点 host）、测试/管理员账号、已封号（手动封的不再触发）。
 *
 * 防误报计数口径（2026-12-26 佛山用户误报后改）：
 * - IPv6 不计城市：v6 段定位不可靠（电信 v6 常被定位到北京），只计 IPv4。
 * - 中国 IP 按省份计数：同省城市/区/镇（佛山/桂城/广州）合并为 1，
 *   区镇级地名与相邻城市不再拆开虚增；境外按城市计数。
 *   全国探针横跨多省仍可触发，正常用户同省活动不会误伤。
 *
 * 触发点：订阅拉取 / 节点连接记录落库之后。开关 admin_setting
 * city_guard_mode = off/observe/enforce，默认 enforce；observe 只记录事件。
 * 城市阈值 city_guard_city_limit 默认 5（>5 触发）。
 */
class CityGuardService
{
    public const MODE_OFF = 'off';
    public const MODE_OBSERVE = 'observe';
    public const MODE_ENFORCE = 'enforce';

    public const SOURCE_SUBSCRIBE = 'subscribe';
    public const SOURCE_NODE = 'node';

    /** 测试/管理员账号，永不触发 */
    public const EXCLUDE_IDS = [1, 2, 122, 123, 147, 180, 181, 214];

    public const DEFAULT_CITY_LIMIT = 5;
    public const WINDOW_SECONDS = 3600;
    /** 同一用户同一来源两次全量检查的最小间隔，alive 高频上报不重复算 */
    private const THROTTLE_SECONDS = 30;
    /** IP 城市缓存有效期（秒），过期重新查 */
    private const CITY_CACHE_TTL = 30 * 86400;

    public static function mode(): string
    {
        $mode = (string) admin_setting('city_guard_mode', self::MODE_ENFORCE);
        return in_array($mode, [self::MODE_OFF, self::MODE_OBSERVE, self::MODE_ENFORCE], true)
            ? $mode
            : self::MODE_ENFORCE;
    }

    /** 横跨城市数超过这个值触发 */
    public static function cityLimit(): int
    {
        return max(2, (int) admin_setting('city_guard_city_limit', self::DEFAULT_CITY_LIMIT));
    }

    /** 订阅拉取落库后调用 */
    public static function checkSubscribe(int $userId): void
    {
        self::check($userId, self::SOURCE_SUBSCRIBE);
    }

    /** 节点连接落库后调用 */
    public static function checkNode(int $userId): void
    {
        self::check($userId, self::SOURCE_NODE);
    }

    /** 任何异常都吞掉，绝不影响订阅拉取/连接上报本身。 */
    private static function check(int $userId, string $source): void
    {
        try {
            if (self::mode() === self::MODE_OFF || in_array($userId, self::EXCLUDE_IDS, true)) {
                return;
            }
            if (!Schema::hasTable('v2_city_guard_event') || !Schema::hasTable('v2_ip_city_cache')) {
                return;
            }
            // 节流：30 秒内只全量算一次。探针批量涌入时下一轮检查自然能看到涨上来的数量。
            if (!Cache::add('city_guard_check:' . $source . ':' . $userId, 1, self::THROTTLE_SECONDS)) {
                return;
            }
            $user = User::find($userId);
            if (!$user || $user->banned || $user->is_admin) {
                return;
            }

            $now = time();
            // 上次处理（重置/取消订阅）之后重新计数，避免重置前那批拉取在窗口内反复触发
            $lastActionAt = (int) CityGuardEvent::where('user_id', $userId)
                ->where('source', $source)
                ->where('action', '!=', CityGuardEvent::ACTION_OBSERVE)
                ->max('created_at');
            $since = max($now - self::WINDOW_SECONDS, $lastActionAt);

            $ips = self::recentIps($userId, $source, $since);
            // 预筛：IPv6 不计城市，只看 IPv4 数；连阈值+1 都不到不可能触发，省掉城市解析
            $ipv4Count = count(array_filter($ips, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false));
            if ($ipv4Count <= self::cityLimit()) {
                return;
            }

            $resolved = self::resolveIps($ips);
            $countedIps = [];
            $cities = [];
            foreach ($resolved as $ip => $info) {
                if ($info['hosting'] || $info['proxy']) {
                    continue;
                }
                $countedIps[] = $ip;
                // IPv6 定位不可靠（常误报北京），不计城市
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                    continue;
                }
                $countKey = self::countKey($info['city']);
                if ($countKey !== null) {
                    $cities[$countKey] = true;
                }
            }

            if (count($cities) <= self::cityLimit()) {
                return;
            }

            self::trigger($user, $source, $countedIps, array_keys($cities), $now);
        } catch (\Throwable $e) {
            Log::warning('CityGuard 检查失败', ['user_id' => $userId, 'source' => $source, 'error' => $e->getMessage()]);
        }
    }

    /** 窗口内该来源的源 IP 并集（已排除自有 IP 和内网/保留地址） */
    public static function recentIps(int $userId, string $source, int $since): array
    {
        $ownIps = NodeConnectionLogService::ownIps();
        $rows = $source === self::SOURCE_NODE
            ? (Schema::hasTable('v2_node_connection_log')
                ? NodeConnectionLog::where('user_id', $userId)->where('last_seen_at', '>=', $since)->distinct()->pluck('ip')
                : collect())
            : SubscribeLog::where('user_id', $userId)->where('created_at', '>=', $since)->distinct()->pluck('ip');

        $ips = [];
        foreach ($rows as $ip) {
            $ip = trim((string) $ip);
            if ($ip === '' || in_array($ip, $ownIps, true)) {
                continue;
            }
            // 只留公网地址：内网/保留段不算
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                continue;
            }
            $ips[$ip] = true;
        }
        return array_keys($ips);
    }

    /**
     * IP -> ['city' => 归一化城市键|null, 'hosting' => bool]
     * 先读 v2_ip_city_cache，未命中的批量查 ip-api（带 hosting 标记），
     * 失败的 v4 回退 ip2region 离线库（无 hosting 信息，按非机房计）。
     *
     * @param string[] $ips
     * @return array<string, array{city: ?string, hosting: bool, proxy: bool}>
     */
    public static function resolveIps(array $ips): array
    {
        $out = [];
        $missing = [];
        $rows = DB::table('v2_ip_city_cache')->whereIn('ip', $ips)->get();
        foreach ($rows as $row) {
            // 旧格式缓存（国家|城市，无省份）视为失效重查，否则同省合并无从判定
            $fresh = time() - (int) $row->checked_at <= self::CITY_CACHE_TTL
                && ($row->city_key === null || substr_count((string) $row->city_key, '|') === 2);
            if ($fresh) {
                $out[$row->ip] = ['city' => $row->city_key, 'hosting' => (bool) $row->hosting, 'proxy' => (bool) $row->proxy];
            } else {
                $missing[] = $row->ip;
            }
        }
        foreach ($ips as $ip) {
            if (!isset($out[$ip]) && !in_array($ip, $missing, true)) {
                $missing[] = $ip;
            }
        }
        if (empty($missing)) {
            return $out;
        }

        $fresh = self::lookupOnlineBatch($missing);
        foreach ($missing as $ip) {
            $info = $fresh[$ip] ?? null;
            if ($info === null) {
                // 在线查不到：v4 离线回退城市；查不到城市也缓存，避免反复打 ip-api
                $info = ['city' => IpRegionService::cityKeyOffline($ip), 'hosting' => false, 'proxy' => false];
            }
            $out[$ip] = $info;
            DB::table('v2_ip_city_cache')->updateOrInsert(
                ['ip' => $ip],
                ['city_key' => $info['city'], 'hosting' => $info['hosting'] ? 1 : 0, 'proxy' => $info['proxy'] ? 1 : 0, 'checked_at' => time()]
            );
        }
        return $out;
    }

    /**
     * ip-api 批量查询（一次最多 100 个）。返回 ip => info，查不到的不在结果里。
     *
     * @param string[] $ips
     * @return array<string, array{city: ?string, hosting: bool, proxy: bool}>
     */
    private static function lookupOnlineBatch(array $ips): array
    {
        $out = [];
        foreach (array_chunk($ips, 100) as $chunk) {
            try {
                $payload = json_encode(array_map(fn ($ip) => [
                    'query' => $ip,
                    'fields' => 'status,country,regionName,city,hosting,proxy,query',
                    'lang' => 'zh-CN',
                ], $chunk));
                $ctx = stream_context_create(['http' => [
                    'method' => 'POST',
                    'timeout' => 3,
                    'ignore_errors' => true,
                    'header' => "Content-Type: application/json\r\n",
                    'content' => $payload,
                ]]);
                $raw = @file_get_contents('http://ip-api.com/batch', false, $ctx);
                $data = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($data)) {
                    continue;
                }
                foreach ($data as $row) {
                    if (!is_array($row) || ($row['status'] ?? '') !== 'success' || empty($row['query'])) {
                        continue;
                    }
                    $out[(string) $row['query']] = [
                        'city' => self::cityKey(
                            (string) ($row['country'] ?? ''),
                            (string) ($row['regionName'] ?? ''),
                            (string) ($row['city'] ?? '')
                        ),
                        'hosting' => (bool) ($row['hosting'] ?? false),
                        'proxy' => (bool) ($row['proxy'] ?? false),
                    ];
                }
            } catch (\Throwable) {
                // 在线失败走离线回退
            }
        }
        return $out;
    }

    /**
     * 城市归一化键：「国家|省份|城市」。
     * 直辖市省份=市名（避免「北京 vs 西城区」拆开）；区/县/镇后缀去掉，
     * 区镇级地名（如桂城）保留原名，计数时按省份合并（见 countKey）。
     */
    public static function cityKey(string $country, string $region, string $city): ?string
    {
        $country = trim($country);
        $municipalities = ['北京', '上海', '天津', '重庆'];
        $regionName = preg_replace('/(特别行政区|壮族自治区|回族自治区|维吾尔自治区|自治区|省|市)$/u', '', trim($region)) ?? '';
        if ($country === '' || $country === '0') {
            return null;
        }
        if (in_array($regionName, $municipalities, true)) {
            return $country . '|' . $regionName . '|' . $regionName;
        }
        $name = trim($city);
        if ($name === '') {
            $name = $regionName;
        }
        $name = preg_replace('/(特别行政区|市|区|县|镇)$/u', '', $name) ?? $name;
        if ($name === '' || $name === '0') {
            return null;
        }
        return $country . '|' . $regionName . '|' . $name;
    }

    /**
     * 计数键：中国按省份（同省城市/区镇合并为 1，防相邻城市与区镇地名误报），
     * 境外按城市。旧格式（国家|城市）无省份信息，返回 null 不计（缓存会重查刷新）。
     */
    public static function countKey(?string $cityKey): ?string
    {
        if ($cityKey === null || $cityKey === '') {
            return null;
        }
        $parts = explode('|', $cityKey);
        if (count($parts) !== 3) {
            return null;
        }
        [$country, $region, $city] = $parts;
        if ($country === '中国') {
            return $region !== '' ? '中国|' . $region : '中国|' . $city;
        }
        return $country . '|' . $city;
    }

    /** @param string[] $ips @param string[] $cities */
    private static function trigger(User $user, string $source, array $ips, array $cities, int $now): void
    {
        $mode = self::mode();

        // observe 模式 1 小时内同来源只记录一次，避免事件刷屏
        if ($mode === self::MODE_OBSERVE && CityGuardEvent::where('user_id', $user->id)
            ->where('source', $source)
            ->where('created_at', '>', $now - self::WINDOW_SECONDS)
            ->exists()) {
            return;
        }

        // 已有待审核事件时不重复建、不重复提醒，等管理员处理完再说
        if ($mode === self::MODE_ENFORCE && CityGuardEvent::where('user_id', $user->id)
            ->where('source', $source)
            ->where('action', CityGuardEvent::ACTION_PENDING)
            ->exists()) {
            return;
        }

        $action = $mode !== self::MODE_ENFORCE
            ? CityGuardEvent::ACTION_OBSERVE
            : CityGuardEvent::ACTION_PENDING;

        $event = CityGuardEvent::create([
            'user_id' => $user->id,
            'source' => $source,
            'action' => $action,
            'ip_count' => count($ips),
            'city_count' => count($cities),
            'ips' => array_slice($ips, 0, 200),
            'cities' => $cities,
            'created_at' => $now,
        ]);

        Log::warning('CityGuard 触发', [
            'event_id' => $event->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'source' => $source,
            'action' => $action,
            'ip_count' => count($ips),
            'city_count' => count($cities),
            'cities' => $cities,
        ]);

        if ($mode === self::MODE_ENFORCE) {
            self::notifyAdmins($event, $user, $cities);
        }
    }

    /**
     * Telegram 提醒所有绑定了 Telegram 的管理员，带「处理 / 放行」按钮。
     * 触发时不自动取消订阅/重置链接，等管理员点按钮人工审核。
     *
     * @param string[] $cities 计数键列表（如 中国|广东、美国|Los Angeles）
     */
    private static function notifyAdmins(CityGuardEvent $event, User $user, array $cities): void
    {
        try {
            if (!admin_setting('telegram_bot_enable', 0)) {
                return;
            }
            $admins = User::where('is_admin', 1)->whereNotNull('telegram_id')->get();
            if ($admins->isEmpty()) {
                Log::warning('CityGuard 待审核但无绑定 Telegram 的管理员', ['event_id' => $event->id]);
                return;
            }
            $type = $event->source === self::SOURCE_NODE ? '节点连接' : '订阅拉取';
            $places = array_map(fn ($c) => str_replace('中国|', '', (string) $c), $cities);
            $text = implode("\n", [
                '⚠️ CityGuard 待审核 #' . $event->id,
                '邮箱：' . $user->email . '（uid ' . $user->id . '）',
                '类型：' . $type,
                '1 小时横跨 ' . count($cities) . ' 个省份/城市：' . implode('、', $places),
                '源 IP ' . $event->ip_count . ' 个，时间 ' . date('Y-m-d H:i:s', (int) $event->created_at),
                '尚未自动处理，请审核后点按钮决定。',
            ]);
            $actLabel = $event->source === self::SOURCE_NODE ? '✅ 处理：暂时取消订阅' : '✅ 处理：重置订阅链接';
            $buttons = [[
                ['text' => $actLabel, 'callback_data' => 'cg:' . $event->id . ':act'],
                ['text' => '放行', 'callback_data' => 'cg:' . $event->id . ':dismiss'],
            ]];
            $tg = new TelegramService();
            foreach ($admins as $admin) {
                $tg->sendMessageWithButtons((int) $admin->telegram_id, $text, $buttons);
            }
        } catch (\Throwable $e) {
            Log::warning('CityGuard Telegram 提醒失败', ['event_id' => $event->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 人工审核待处理事件。$act=true 执行处理（节点→暂时取消订阅，订阅→重置链接），
     * false 放行。返回 [是否成功, 结果说明]。
     *
     * @return array{0: bool, 1: string}
     */
    public static function review(int $eventId, bool $act): array
    {
        $event = CityGuardEvent::find($eventId);
        if (!$event) {
            return [false, '事件不存在'];
        }
        if ($event->action !== CityGuardEvent::ACTION_PENDING) {
            return [false, '该事件已处理（' . $event->action . '）'];
        }
        $user = User::find($event->user_id);
        if (!$user) {
            $event->action = CityGuardEvent::ACTION_DISMISSED;
            $event->save();
            return [false, '用户不存在，已关闭事件'];
        }
        if (!$act) {
            $event->action = CityGuardEvent::ACTION_DISMISSED;
            $event->save();
            Log::warning('CityGuard 审核放行', ['event_id' => $event->id, 'user_id' => $user->id]);
            return [true, '已放行，未做处理'];
        }
        if ($event->source === self::SOURCE_NODE) {
            self::applySuspend($user, (int) $event->city_count);
            $event->action = CityGuardEvent::ACTION_SUSPEND;
            $result = '已暂时取消订阅并限制下单，邮件已发';
        } else {
            self::applyReset($user, (int) $event->city_count);
            $event->action = CityGuardEvent::ACTION_RESET;
            $result = '已重置订阅链接，邮件已发';
        }
        $event->save();
        Log::warning('CityGuard 审核处理', ['event_id' => $event->id, 'user_id' => $user->id, 'action' => $event->action]);
        return [true, $result];
    }

    /**
     * 处理 Telegram 按钮点击（callback_data = cg:{eventId}:act|dismiss）。
     * 只有绑定了 Telegram 的管理员能点。返回是否已处理该回调。
     */
    public static function handleTelegramCallback(object $msg): bool
    {
        $data = (string) ($msg->callback_data ?? '');
        if (!preg_match('/^cg:(\d+):(act|dismiss)$/', $data, $m)) {
            return false;
        }
        $tg = new TelegramService();
        $callbackId = (string) ($msg->callback_id ?? '');
        $isAdmin = User::where('telegram_id', $msg->from_id ?? 0)->where('is_admin', 1)->exists();
        if (!$isAdmin) {
            $tg->answerCallbackQuery($callbackId, '只有管理员可以审核', true);
            return true;
        }
        [$ok, $result] = self::review((int) $m[1], $m[2] === 'act');
        $tg->answerCallbackQuery($callbackId, $result, !$ok);
        if (!empty($msg->chat_id) && !empty($msg->message_id)) {
            $original = trim((string) ($msg->text ?? ''));
            $text = ($original !== '' ? $original . "\n" : '⚠️ CityGuard 待审核 #' . $m[1] . "\n")
                . '—— 审核结果：' . $result . '（' . date('m-d H:i') . '）';
            try {
                $tg->editMessageText((int) $msg->chat_id, (int) $msg->message_id, $text, null);
            } catch (\Throwable) {
                // 改消息失败不影响审核结果
            }
        }
        return true;
    }

    /** 审核确认后：暂时取消订阅（不封号）+ 下单限制标记 + 邮件 */
    private static function applySuspend(User $user, int $cityCount): void
    {
        self::mailSuspend($user, $cityCount);
        DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$locked || $locked->banned || $locked->is_admin
                || in_array((int) $locked->id, self::EXCLUDE_IDS, true)) {
                return;
            }
            $locked->order_restricted_at = time();
            $locked->plan_id = null;
            $locked->group_id = null;
            $locked->expired_at = null;
            $locked->transfer_enable = 0;
            $locked->save();
        });
    }

    /** 审核确认后：重置订阅链接（uuid + token）+ 邮件，套餐不受影响 */
    private static function applyReset(User $user, int $cityCount): void
    {
        DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$locked || $locked->banned || $locked->is_admin
                || in_array((int) $locked->id, self::EXCLUDE_IDS, true)) {
                return;
            }
            $locked->uuid = Helper::guid(true);
            $locked->token = Helper::guid();
            $locked->save();
        });
        self::mailReset($user, $cityCount);
    }

    /** @return string[] 客服入口行 */
    private static function supportLines(): array
    {
        $tg = trim((string) admin_setting('city_guard_tg_link', ''));
        $lines = [
            '如有疑问或正当原因，请联系客服解释清楚，我们核实后处理：',
            '1. 直接回复本邮件；',
            '2. 商城首页右下角在线客服；',
        ];
        if ($tg !== '') {
            $lines[] = '3. Telegram 群：' . $tg;
        }
        return $lines;
    }

    private static function mailSuspend(User $user, int $cityCount): void
    {
        if (!$user->email) {
            return;
        }
        $app = (string) admin_setting('app_name', 'XBoard');
        $content = implode("\n", [
            '您好，系统检测到您的账号在 1 小时内从 ' . $cityCount . ' 个城市连接节点，明显超出正常使用范围，订阅已被暂时取消，暂时无法使用，也不能重新下单。账号未封停，请联系客服说明情况，核实后恢复。',
            '',
            ...self::supportLines(),
        ]);
        SendEmailJob::dispatch([
            'email' => $user->email,
            'subject' => "{$app} - 您的订阅已被暂时取消，请联系客服",
            'template_name' => 'notify',
            'template_value' => ['name' => $app, 'url' => admin_setting('app_url'), 'content' => $content],
        ]);
    }

    private static function mailReset(User $user, int $cityCount): void
    {
        if (!$user->email) {
            return;
        }
        $app = (string) admin_setting('app_name', 'XBoard');
        $content = implode("\n", [
            '您好，系统检测到您的订阅在 1 小时内被 ' . $cityCount . ' 个城市的 IP 拉取，订阅链接可能已泄露或被提交给了测速/检测服务。为保护您的账号，订阅链接已重置，旧链接不能再使用，套餐时长和流量不受影响。',
            '',
            '请登录商城重新复制订阅链接并导入客户端，不要把订阅链接发给任何人或提交到测速网站。',
            '',
            ...self::supportLines(),
        ]);
        SendEmailJob::dispatch([
            'email' => $user->email,
            'subject' => "{$app} - 订阅链接已重置，请重新导入",
            'template_name' => 'notify',
            'template_value' => ['name' => $app, 'url' => admin_setting('app_url'), 'content' => $content],
        ]);
    }
}
