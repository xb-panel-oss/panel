<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerMachine;
use App\Models\ServerRoute;
use App\Models\User;
use App\Services\Plugin\HookManager;
use App\Utils\CacheKey;
use App\Utils\Helper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

class ServerService
{

    /**
     * 获取所有服务器列表
     * @return Collection
     */
    public static function getAllServers(): Collection
    {
        $query = Server::orderBy('sort', 'ASC');

        return $query->get()->append([
            'last_check_at',
            'last_push_at',
            'online',
            'is_online',
            'available_status',
            'cache_key',
            'load_status',
            'metrics',
            'online_conn'
        ]);
    }

    /**
     * 获取机器下所有已启用节点
     */
    public static function getMachineNodes(ServerMachine $machine): Collection
    {
        return Server::where('machine_id', $machine->id)
            ->where('enabled', true)
            ->orderBy('sort', 'ASC')
            ->get();
    }

    /**
     * 获取指定用户可用的服务器列表
     * @param User $user
     * @return array
     */
    /**
     * 不下发“固定凭证”节点（转售上游节点，所有用户共用同一个 UUID/密码）的套餐 ID。
     * 固定凭证一旦下发就无法按用户吊销，用户到期后仍能继续用，所以体验包用户不给。
     */
    public const FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS = [1];
    public const SETTING_FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS = 'fixed_credential_excluded_plan_ids';

    /**
     * 当前生效的排除套餐 ID。后台「邀请奖励管理」页可修改（逗号分隔存库），
     * 未设置时用上面的默认值。
     *
     * @return int[]
     */
    public static function fixedCredentialExcludedPlanIds(): array
    {
        $raw = admin_setting(self::SETTING_FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS);
        if ($raw === null) {
            return self::FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS;
        }
        $ids = is_array($raw) ? $raw : explode(',', (string) $raw);
        return array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));
    }

    /**
     * 节点是否配置了固定凭证（protocol_settings.fixed_uuid / fixed_password）。
     */
    public static function hasFixedCredential(Server $server): bool
    {
        return (bool) (data_get($server, 'protocol_settings.fixed_uuid')
            || data_get($server, 'protocol_settings.fixed_password'));
    }

    public static function getAvailableServers(User $user): array
    {
        $servers = Server::whereJsonContains('group_ids', (string) $user->group_id)
            ->where('show', true)
            ->where(function ($query) {
                $query->whereNull('transfer_enable')
                    ->orWhere('transfer_enable', 0)
                    ->orWhereRaw('u + d < transfer_enable');
            })
            ->orderBy('sort', 'ASC')
            ->get()
            ->append(['last_check_at', 'last_push_at', 'online', 'is_online', 'available_status', 'cache_key', 'server_key']);

        if (in_array((int) $user->plan_id, self::fixedCredentialExcludedPlanIds(), true)) {
            $servers = $servers->reject(fn(Server $server) => self::hasFixedCredential($server))->values();
        }

        // 入口轮换：enabled 时藏匿非当班轮换池入口的节点（测速账号同样
        // 过滤，不豁免——12-23 教训就是测速接口泄全表），派生 UUID 带
        // 周期版本。disabled/影子/状态损坏时 $rotation 为 null，行为与
        // 轮换上线前完全一致。见 EntryRotationService。
        $rotation = EntryRotationService::activeState();
        if ($rotation !== null) {
            $servers = $servers->reject(
                fn(Server $server) => EntryRotationService::isHidden(
                    data_get($server, 'protocol_settings.derived_code'),
                    $rotation
                )
            )->values();
        }
        $derivedCycleId = $rotation['cycle_id'] ?? null;

        $servers = collect($servers)->map(function ($server) use ($user, $derivedCycleId) {
            // 判断动态端口
            if (str_contains($server->port, '-')) {
                $port = $server->port;
                $server->port = (int) Helper::randomPort($port);
                $server->ports = $port;
            } else {
                $server->port = (int) $server->port;
            }
            $server->password = $server->generateServerPassword($user, $derivedCycleId);
            $server->rate = $server->getCurrentRate();
            return $server;
        })->toArray();

        return $servers;
    }

    /**
     * 去掉带「仅兼容」标签的旧节点（换协议期间与新节点并行保留的那一份）。
     *
     * 列表里没有任何 AnyTLS 节点时原样返回：某个权限组漏补新节点，
     * 宁可继续下发旧节点，也不能让用户没有节点可用。
     *
     * @param array<int, array<string, mixed>> $servers getAvailableServers() 的结果
     * @return array<int, array<string, mixed>>
     */
    public static function withoutCompatNodes(array $servers): array
    {
        if (!in_array(Server::TYPE_ANYTLS, array_column($servers, 'type'), true)) {
            return $servers;
        }

        return array_values(array_filter(
            $servers,
            fn($server) => !in_array(Server::TAG_COMPAT_ONLY, (array) ($server['tags'] ?? []), true)
        ));
    }

    /**
     * 入口隐藏改写：节点配了 host_alias（诱饵域名）时，订阅下发的 host
     * 换成诱饵域名，真实入口留在 real_host 供 Clash 系生成器注入 hosts
     * 映射。未配 host_alias 的节点原样返回，产物与上线前完全一致。
     *
     * 诱饵域名本身也应在公共 DNS 解析到真实入口：不支持 hosts 的格式
     * （Shadowrocket/通用链接/Surge/Loon/QuantumultX/SingBox）靠 DNS 解析
     * 诱饵域名连接，换入口时改诱饵域名 DNS 即可，用户不用刷新。
     * Clash 系另注入 hosts 钉住真实 IP 防污染，换入口后该格式需刷新一次。
     *
     * @param array<int, array<string, mixed>> $servers getAvailableServers() 的结果
     * @return array<int, array<string, mixed>>
     */
    public static function applyHostAlias(array $servers): array
    {
        return array_map(function ($server) {
            $alias = trim((string) ($server['host_alias'] ?? ''));
            if ($alias === '' || $alias === (string) ($server['host'] ?? '')) {
                unset($server['host_alias']);
                return $server;
            }
            $server['real_host'] = $server['host'];
            $server['host'] = $alias;
            return $server;
        }, $servers);
    }

    /**
     * 解析真实入口 host 的 IP 列表（A + AAAA），供 Clash 系 hosts 映射。
     * host 本身是 IP 时直接返回；解析失败返回空数组，生成器跳过注入，
     * 客户端回落到诱饵域名的公共 DNS 解析，不会因此断连。
     * 结果缓存 5 分钟，预生成每 2 分钟跑一轮不会反复查 DNS。
     *
     * @return string[]
     */
    public static function resolveHostIps(string $host): array
    {
        $host = trim($host, "[] \t\n\r\0\x0B");
        if ($host === '') {
            return [];
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return Cache::remember('host_alias_ips_' . md5(strtolower($host)), 300, function () use ($host) {
            $ips = [];
            foreach (['A' => 'ip', 'AAAA' => 'ipv6'] as $type => $key) {
                $records = @dns_get_record($host, constant('DNS_' . $type)) ?: [];
                foreach ($records as $record) {
                    if (!empty($record[$key])) {
                        $ips[] = $record[$key];
                    }
                }
            }
            return array_values(array_unique($ips));
        });
    }

    /**
     * 根据权限组获取可用的用户列表
     * @param array $groupIds
     * @return Collection
     */
    public static function getAvailableUsers(Server $node)
    {
        $groupIds = $node->group_ids ?? [];
        if (empty($groupIds)) {
            return collect();
        }
        $users = self::queryAvailableUsersByGroups($groupIds);
        // 限速规则系统：speed_limit 换成生效速度（套餐上限、手动限速、自动降速取最低）
        $users = app(SpeedLimitService::class)->applyToNodeUsers($users);
        return HookManager::filter('server.users.get', $users, $node);
    }

    /**
     * 同一分组的多个节点会在同一分钟内各拉一次用户列表，查询结果相同，
     * 这里按分组短暂缓存。用户经 Eloquent 修改（购买、封禁、改分组等）时
     * UserObserver 会调用 flushAvailableUsersCache() 让缓存立即失效；
     * 批量 SQL 更新不经过观察者，最多延迟 AVAILABLE_USERS_CACHE_TTL 秒生效。
     */
    public const AVAILABLE_USERS_CACHE_TTL = 30;

    /** 最近一次有节点调用 alive 上报在线 IP 的时间戳 */
    public const ALIVE_REPORTED_AT_KEY = 'server_alive_reported_at';

    private static function queryAvailableUsersByGroups(array $groupIds): Collection
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
        sort($groupIds);
        $version = (int) Cache::get('AVAILABLE_USERS_VERSION', 0);
        $key = 'AVAILABLE_USERS_' . $version . '_' . md5(implode(',', $groupIds));

        $rows = Cache::remember($key, self::AVAILABLE_USERS_CACHE_TTL, function () use ($groupIds) {
            return User::toBase()
                ->whereIn('group_id', $groupIds)
                ->whereRaw('u + d < transfer_enable')
                ->where(function ($query) {
                    $query->where('expired_at', '>=', time())
                        ->orWhere('expired_at', NULL);
                })
                ->where('banned', 0)
                ->select([
                    'id',
                    'uuid',
                    'speed_limit',
                    'device_limit'
                ])
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        });

        return collect($rows)->map(fn ($row) => (object) $row);
    }

    /**
     * 让节点用户列表缓存失效（递增版本号，旧缓存自然过期）。
     */
    public static function flushAvailableUsersCache(): void
    {
        if (!Cache::add('AVAILABLE_USERS_VERSION', 1)) {
            Cache::increment('AVAILABLE_USERS_VERSION');
        }
    }

    // 获取路由规则
    public static function getRoutes(array $routeIds)
    {
        $routes = ServerRoute::select(['id', 'match', 'action', 'action_value'])->whereIn('id', $routeIds)->get();
        return $routes;
    }

    /**
     * 处理节点流量数据汇报
     */
    public static function processTraffic(Server $node, array $traffic): void
    {
        $data = array_filter($traffic, fn($item) =>
            is_array($item) && count($item) === 2
            && is_numeric($item[0]) && is_numeric($item[1])
        );

        if (empty($data)) {
            return;
        }

        $nodeType = strtoupper($node->type);
        $nodeId = $node->id;

        Cache::put(CacheKey::get("SERVER_{$nodeType}_ONLINE_USER", $nodeId), count($data), 3600);
        Cache::put(CacheKey::get("SERVER_{$nodeType}_LAST_PUSH_AT", $nodeId), time(), 3600);

        (new UserService())->trafficFetch($node, $node->type, $data);
    }

    /**
     * 处理节点在线设备汇报
     */
    public static function processAlive(int $nodeId, array $alive): void
    {
        $service = app(DeviceStateService::class);
        // 记下最近一次有节点上报在线 IP 的时间，仪表盘据此区分「没人在线」和「节点没上报」
        Cache::put(self::ALIVE_REPORTED_AT_KEY, time(), 86400);
        foreach ($alive as $uid => $ips) {
            $service->setDevices((int) $uid, $nodeId, (array) $ips);
        }
    }

    /**
     * 处理节点连接数汇报
     */
    public static function processOnline(Server $node, array $online): void
    {
        $cacheTime = max(300, (int) admin_setting('server_push_interval', 60) * 3);
        $nodeType = $node->type;
        $nodeId = $node->id;

        foreach ($online as $uid => $conn) {
            $cacheKey = CacheKey::get("USER_ONLINE_CONN_{$nodeType}_{$nodeId}", $uid);
            Cache::put($cacheKey, (int) $conn, $cacheTime);
        }
    }

    /**
     * 处理节点负载状态汇报
     */
    public static function processStatus(Server $node, array $status): void
    {
        $nodeType = strtoupper($node->type);
        $nodeId = $node->id;

        $statusData = [
            'cpu' => (float) ($status['cpu'] ?? 0),
            'mem' => [
                'total' => (int) ($status['mem']['total'] ?? 0),
                'used' => (int) ($status['mem']['used'] ?? 0),
            ],
            'swap' => [
                'total' => (int) ($status['swap']['total'] ?? 0),
                'used' => (int) ($status['swap']['used'] ?? 0),
            ],
            'disk' => [
                'total' => (int) ($status['disk']['total'] ?? 0),
                'used' => (int) ($status['disk']['used'] ?? 0),
            ],
            'updated_at' => now()->timestamp,
            'kernel_status' => $status['kernel_status'] ?? null,
        ];

        $cacheTime = max(300, (int) admin_setting('server_push_interval', 60) * 3);
        cache([
            CacheKey::get("SERVER_{$nodeType}_LOAD_STATUS", $nodeId) => $statusData,
            CacheKey::get("SERVER_{$nodeType}_LAST_LOAD_AT", $nodeId) => now()->timestamp,
        ], $cacheTime);
    }

    /**
     * 标记节点心跳
     * 同时写 Cache 和 DB 的 last_check_at 列。只写 Cache 时，一次
     * cache:clear / Redis 重启会把全部节点的心跳一起清掉，所有节点
     * 同时变红；DB 列是持久兜底，Server 模型的 lastCheckAt 访问器
     * 在 Cache 为空时会回落到它，状态不断档。
     */
    public static function touchNode(Server $node): void
    {
        $now = time();
        Cache::put(
            CacheKey::get('SERVER_' . strtoupper($node->type) . '_LAST_CHECK_AT', $node->id),
            $now,
            3600
        );
        $node->newQuery()->where('id', $node->id)->update(['last_check_at' => $now]);
    }

    /**
     * Update node metrics and load status
     */
    public static function updateMetrics(Server $node, array $metrics): void
    {
        $nodeType = strtoupper($node->type);
        $nodeId = $node->id;
        $cacheTime = max(300, (int) admin_setting('server_push_interval', 60) * 3);

        $metricsData = [
            'uptime' => (int) ($metrics['uptime'] ?? 0),
            'goroutines' => (int) ($metrics['goroutines'] ?? 0),
            'active_connections' => (int) ($metrics['active_connections'] ?? 0),
            'total_connections' => (int) ($metrics['total_connections'] ?? 0),
            'total_users' => (int) ($metrics['total_users'] ?? 0),
            'active_users' => (int) ($metrics['active_users'] ?? 0),
            'inbound_speed' => (int) ($metrics['inbound_speed'] ?? 0),
            'outbound_speed' => (int) ($metrics['outbound_speed'] ?? 0),
            'cpu_per_core' => $metrics['cpu_per_core'] ?? [],
            'load' => $metrics['load'] ?? [],
            'speed_limiter' => $metrics['speed_limiter'] ?? [],
            'gc' => $metrics['gc'] ?? [],
            'api' => $metrics['api'] ?? [],
            'ws' => $metrics['ws'] ?? [],
            'limits' => $metrics['limits'] ?? [],
            'updated_at' => now()->timestamp,
            'kernel_status' => (bool) ($metrics['kernel_status'] ?? false),
        ];

        Cache::put(
            CacheKey::get('SERVER_' . $nodeType . '_METRICS', $nodeId),
            $metricsData,
            $cacheTime
        );
    }

    public static function buildNodeConfig(Server $node): array
    {
        $nodeType = $node->type;
        $protocolSettings = $node->protocol_settings;
        $serverPort = $node->server_port;
        $host = $node->host;

        $baseConfig = [
            'protocol' => $nodeType,
            'listen_ip' => '0.0.0.0',
            'server_port' => (int) $serverPort,
            'network' => data_get($protocolSettings, 'network'),
            'networkSettings' => data_get($protocolSettings, 'network_settings') ?: null,
        ];

        $response = match ($nodeType) {
            'shadowsocks' => [
                ...$baseConfig,
                'cipher' => $protocolSettings['cipher'],
                'plugin' => $protocolSettings['plugin'],
                'plugin_opts' => $protocolSettings['plugin_opts'],
                'server_key' => match ($protocolSettings['cipher']) {
                        '2022-blake3-aes-128-gcm' => Helper::getServerKey($node->created_at, 16),
                        '2022-blake3-aes-256-gcm' => Helper::getServerKey($node->created_at, 32),
                        default => null,
                    },
            ],
            'vmess' => [
                ...$baseConfig,
                'tls' => (int) $protocolSettings['tls'],
                'tls_settings' => $protocolSettings['tls_settings'],
                'multiplex' => data_get($protocolSettings, 'multiplex'),
            ],
            'trojan' => [
                ...$baseConfig,
                'host' => $host,
                'server_name' => data_get($protocolSettings, 'tls_settings.server_name'),
                'multiplex' => data_get($protocolSettings, 'multiplex'),
                'tls' => (int) $protocolSettings['tls'],
                'tls_settings' => match ((int) $protocolSettings['tls']) {
                        2 => $protocolSettings['reality_settings'],
                        default => $protocolSettings['tls_settings'],
                    },
            ],
            'vless' => [
                ...$baseConfig,
                'tls' => (int) $protocolSettings['tls'],
                'flow' => $protocolSettings['flow'],
                'decryption' => match (data_get($protocolSettings, 'encryption.enabled')) {
                    true => data_get($protocolSettings, 'encryption.decryption'),
                    default => null,
                },
                'tls_settings' => match ((int) $protocolSettings['tls']) {
                        2 => $protocolSettings['reality_settings'],
                        default => $protocolSettings['tls_settings'],
                    },
                'multiplex' => data_get($protocolSettings, 'multiplex'),
            ],
            'hysteria' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'version' => (int) $protocolSettings['version'],
                'host' => $host,
                'server_name' => $protocolSettings['tls']['server_name'],
                'tls_settings' => $protocolSettings['tls'],
                'up_mbps' => (int) $protocolSettings['bandwidth']['up'],
                'down_mbps' => (int) $protocolSettings['bandwidth']['down'],
                ...match ((int) $protocolSettings['version']) {
                        1 => ['obfs' => $protocolSettings['obfs']['password'] ?? null],
                        2 => [
                            'obfs' => $protocolSettings['obfs']['open'] ? $protocolSettings['obfs']['type'] : null,
                            'obfs-password' => $protocolSettings['obfs']['password'] ?? null,
                        ],
                        default => [],
                    },
            ],
            'tuic' => [
                ...$baseConfig,
                'version' => (int) $protocolSettings['version'],
                'server_port' => (int) $serverPort,
                'server_name' => $protocolSettings['tls']['server_name'],
                'congestion_control' => $protocolSettings['congestion_control'],
                'tls_settings' => $protocolSettings['tls'],
                'auth_timeout' => '3s',
                'zero_rtt_handshake' => false,
                'heartbeat' => '3s',
            ],
            'anytls' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'server_name' => $protocolSettings['tls']['server_name'],
                'tls_settings' => $protocolSettings['tls'],
                'padding_scheme' => $protocolSettings['padding_scheme'],
            ],
            'socks' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'tls' => (int) data_get($protocolSettings, 'tls', 0),
                'tls_settings' => data_get($protocolSettings, 'tls_settings'),
            ],
            'naive' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'tls' => (int) $protocolSettings['tls'],
                'tls_settings' => $protocolSettings['tls_settings'],
            ],
            'http' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'tls' => (int) $protocolSettings['tls'],
                'tls_settings' => $protocolSettings['tls_settings'],
            ],
            'mieru' => [
                ...$baseConfig,
                'server_port' => (int) $serverPort,
                'transport' => data_get($protocolSettings, 'transport', 'TCP'),
                'traffic_pattern' => $protocolSettings['traffic_pattern'],
            ],
            default => [],
        };

        if (!empty($node['route_ids'])) {
            $response['routes'] = self::getRoutes($node['route_ids']);
        }

        if (!empty($node['custom_outbounds'])) {
            $response['custom_outbounds'] = $node['custom_outbounds'];
        }

        if (!empty($node['custom_routes'])) {
            $response['custom_routes'] = $node['custom_routes'];
        }

        if (!empty($node['cert_config'])) {
            $certConfig = $node['cert_config'];
            // Normalize: accept both "mode" and "cert_mode" from the database
            if (isset($certConfig['mode']) && !isset($certConfig['cert_mode'])) {
                $certConfig['cert_mode'] = $certConfig['mode'];
                unset($certConfig['mode']);
            }
            if (data_get($certConfig, 'cert_mode') !== 'none') {
                $response['cert_config'] = $certConfig;
            }
        }

        return $response;
    }

    /**
     * 根据协议类型和标识获取服务器
     * @param int $serverId
     * @param string $serverType
     * @return Server|null
     */
    public static function getServer($serverId, ?string $serverType = null): Server | null
    {
        return Server::query()
            ->when($serverType, function ($query) use ($serverType) {
                $query->where('type', Server::normalizeType($serverType));
            })
            ->where(function ($query) use ($serverId) {
                $query->where('code', $serverId)
                    ->orWhere('id', $serverId);
            })
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [$serverId])
            ->first();
    }
}
