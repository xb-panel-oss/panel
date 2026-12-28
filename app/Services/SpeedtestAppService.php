<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Protocols\ClashMeta;
use App\Support\LandingFacts;
use Symfony\Component\Yaml\Yaml;

/**
 * 星屿测速客户端（桌面/安卓）的接口数据。
 *
 * 客户端内置 mihomo 内核，对每个节点真实建立代理连接去访问测速地址，测出「用户网络 → 入口 → 中转 → 出口 → 外网」
 * 整条链路的延迟。这里负责给客户端下发节点（mihomo 的 proxies 配置）和每个节点属于普通/精品哪条线路。
 *
 * 节点来源有两种：
 * - 已登录且套餐有效的用户：用他自己的凭证和他能用的节点（和订阅一致）。
 * - 测速专用通道（访客、或想对比普通/精品的用户）：用后台指定的「测速专用账号」的凭证。这个凭证是公开下发的，
 *   必须由节点侧把该账号的流量限制为只能访问测速地址（在 Xray/sing-box 里按用户路由），否则等于公开一个免费代理。
 *   因此默认关闭，节点侧确认限制生效后再在后台打开。固定凭证节点（所有人共用同一个 UUID/密码）无法按用户限制，一律不下发。
 */
class SpeedtestAppService
{
    public const SETTING_ENABLE = 'speedtest_app_enable';
    public const SETTING_PROBE_ENABLE = 'speedtest_app_probe_enable';
    public const SETTING_PROBE_USER = 'speedtest_app_probe_user_id';
    public const SETTING_TEST_URL = 'speedtest_app_test_url';
    public const SETTING_TIMEOUT = 'speedtest_app_timeout_ms';
    public const SETTING_DOWNLOADS = 'speedtest_app_downloads';
    public const SETTING_NOTICE = 'speedtest_app_notice';

    public const DEFAULT_TEST_URL = 'http://cp.cloudflare.com/generate_204';
    public const DEFAULT_TIMEOUT = 5000;

    /** 测速专用账号流量用到这个比例就自动清零，避免被节点判定超额后失效 */
    public const PROBE_RESET_RATIO = 0.8;

    public const PREMIUM_TAG = '精品线路';

    /** 下载区支持的平台 */
    public const PLATFORMS = ['windows', 'macos', 'android'];

    public static function settings(): array
    {
        $timeout = (int) admin_setting(self::SETTING_TIMEOUT, self::DEFAULT_TIMEOUT);
        $url = trim((string) admin_setting(self::SETTING_TEST_URL, self::DEFAULT_TEST_URL));
        return [
            'enable' => (bool) (int) admin_setting(self::SETTING_ENABLE, 0),
            'probe_enable' => (bool) (int) admin_setting(self::SETTING_PROBE_ENABLE, 0),
            'probe_user_id' => (int) admin_setting(self::SETTING_PROBE_USER, 0) ?: null,
            'test_url' => self::validTestUrl($url) ? $url : self::DEFAULT_TEST_URL,
            'timeout_ms' => $timeout >= 1000 && $timeout <= 15000 ? $timeout : self::DEFAULT_TIMEOUT,
            'notice' => (string) admin_setting(self::SETTING_NOTICE, ''),
            'downloads' => self::downloads(),
        ];
    }

    /** 下载链接：[platform => ['url' => ..., 'version' => ...]]，只保留 http(s) 链接 */
    public static function downloads(): array
    {
        $raw = admin_setting(self::SETTING_DOWNLOADS, []);
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        $out = [];
        foreach (self::PLATFORMS as $p) {
            $item = is_array($raw) ? ($raw[$p] ?? null) : null;
            $url = is_array($item) ? trim((string) ($item['url'] ?? '')) : '';
            if ($url === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            $out[$p] = ['url' => $url, 'version' => mb_substr(trim((string) ($item['version'] ?? '')), 0, 32)];
        }
        return $out;
    }

    public static function validTestUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[^\s]*)?$#i', $url);
    }

    /** 客户端启动时读的公开配置 */
    public function publicConfig(): array
    {
        $s = self::settings();
        return [
            'enable' => $s['enable'],
            'probe' => $s['enable'] && $s['probe_enable'] && $this->probeUser() !== null,
            'test_url' => $s['test_url'],
            'timeout_ms' => $s['timeout_ms'],
            'notice' => $s['notice'],
            'downloads' => (object) $s['downloads'],
            'app_name' => (string) admin_setting('app_name', 'XBoard'),
        ];
    }

    /** 后台指定的测速专用账号（不存在或被封禁时为 null） */
    public function probeUser(): ?User
    {
        $id = self::settings()['probe_user_id'];
        if (!$id) {
            return null;
        }
        $user = User::find($id);
        if (!$user || $user->banned || !$user->group_id) {
            return null;
        }
        return $user;
    }

    /**
     * 测速专用账号的可用状态：流量快用完时自动清零，过期/无流量时返回原因。
     */
    public function prepareProbeUser(User $user): ?string
    {
        if ($user->transfer_enable > 0 && ($user->u + $user->d) >= $user->transfer_enable * self::PROBE_RESET_RATIO) {
            $user->u = 0;
            $user->d = 0;
            $user->save();
        }
        if (!(new UserService())->isAvailable($user)) {
            return '测速专用账号不可用（没有流量或已过期）';
        }
        return null;
    }

    /**
     * 给客户端的节点清单。$probe=true 时去掉固定凭证节点（它们不能按用户限制）。
     *
     * @return array{nodes: array, proxies: array}
     */
    public function nodesFor(User $user, bool $probe): array
    {
        $servers = ServerService::withoutCompatNodes(ServerService::getAvailableServers($user));
        if ($probe) {
            $servers = array_values(array_filter($servers, function ($s) {
                return !data_get($s, 'protocol_settings.fixed_uuid') && !data_get($s, 'protocol_settings.fixed_password');
            }));
        }

        // 测速专用账号挂的是隐藏套餐，它的权限组加在所有节点上，不能把它算进「普通线路」
        $groupLines = self::groupLines(!$probe && $user->plan_id ? (int) $user->plan_id : null);
        // 客户端按名字对应 mihomo 的代理，名字必须唯一
        $seen = [];
        foreach ($servers as &$s) {
            $name = trim((string) $s['name']) ?: ('节点 ' . $s['id']);
            if (isset($seen[$name])) {
                $name .= ' #' . $s['id'];
            }
            $seen[$name] = true;
            $s['name'] = $name;
        }
        unset($s);

        $proxies = $this->buildProxies($user, $servers);
        $byName = [];
        foreach ($proxies as $p) {
            if (isset($p['name'])) {
                $byName[(string) $p['name']] = $p;
            }
        }

        $nodes = [];
        $outProxies = [];
        foreach ($servers as $s) {
            $name = (string) $s['name'];
            if (!isset($byName[$name])) {
                continue; // mihomo 不支持的协议或被版本过滤掉
            }
            $lines = self::nodeLines((array) ($s['group_ids'] ?? []), $groupLines);
            $region = LandingFacts::regionOf($name);
            $nodes[] = [
                'id' => (int) $s['id'],
                'name' => $name,
                'type' => (string) $s['type'],
                'flag' => $region[0] ?? null,
                'region' => $region[1] ?? null,
                // 同时在普通和精品套餐里的节点按普通算：精品组只放纯精品节点，避免两组重复
                'line' => in_array('premium', $lines, true) && !in_array('normal', $lines, true) ? 'premium' : 'normal',
                'tags' => array_values(array_filter((array) ($s['tags'] ?? []), 'is_string')),
            ];
            $outProxies[] = $byName[$name];
        }
        return ['nodes' => $nodes, 'proxies' => $outProxies];
    }

    /** 复用订阅里 ClashMeta 的生成逻辑，拿到 mihomo 的 proxies 配置 */
    private function buildProxies(User $user, array $servers): array
    {
        if (!$servers) {
            return [];
        }
        $protocol = new ClashMeta($user->toArray(), $servers, 'mihomo', '1.19.35', 'mihomo/1.19.35');
        $response = $protocol->handle();
        $config = Yaml::parse((string) $response->getContent());
        return array_values(array_filter((array) ($config['proxies'] ?? []), 'is_array'));
    }

    public static function isPremiumPlan(Plan $plan): bool
    {
        $tags = is_array($plan->tags) ? $plan->tags : [];
        return in_array(self::PREMIUM_TAG, $tags, true) || in_array('精品', $tags, true)
            || mb_strpos((string) $plan->name, '精品') !== false;
    }

    /** 每个权限组属于哪些线路：[group_id => ['normal' => true, 'premium' => true]]，只看在售/可见套餐和用户自己的套餐 */
    public static function groupLines(?int $extraPlanId = null): array
    {
        $plans = Plan::query()
            ->where(function ($q) use ($extraPlanId) {
                $q->where('show', true)->orWhere('sell', true);
                if ($extraPlanId) {
                    $q->orWhere('id', $extraPlanId);
                }
            })
            ->get(['id', 'name', 'tags', 'group_id']);
        $lines = [];
        foreach ($plans as $plan) {
            if ($plan->group_id) {
                $lines[(int) $plan->group_id][self::isPremiumPlan($plan) ? 'premium' : 'normal'] = true;
            }
        }
        return $lines;
    }

    public static function nodeLines(array $groupIds, array $groupLines): array
    {
        $lines = [];
        foreach ($groupIds as $gid) {
            foreach (array_keys($groupLines[(int) $gid] ?? []) as $line) {
                $lines[$line] = true;
            }
        }
        return array_values(array_intersect(['premium', 'normal'], array_keys($lines)));
    }

    /**
     * 后台用：测速专用账号覆盖了哪些节点、漏了哪些（漏掉的要把测速账号的权限组加到节点上）。
     */
    public function probeCoverage(): array
    {
        $user = $this->probeUser();
        $covered = [];
        if ($user) {
            foreach (ServerService::getAvailableServers($user) as $s) {
                $covered[(int) $s['id']] = true;
            }
        }
        $groupLines = self::groupLines();
        return Server::query()->where('show', true)->orderBy('sort')->get()
            ->map(function (Server $s) use ($covered, $groupLines) {
                $fixed = (bool) (data_get($s, 'protocol_settings.fixed_uuid') || data_get($s, 'protocol_settings.fixed_password'));
                return [
                    'id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'type' => (string) $s->type,
                    'lines' => self::nodeLines((array) ($s->group_ids ?? []), $groupLines),
                    'covered' => isset($covered[(int) $s->id]) && !$fixed,
                    'fixed_credential' => $fixed,
                ];
            })->values()->all();
    }
}
