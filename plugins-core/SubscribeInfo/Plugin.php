<?php

namespace Plugin\SubscribeInfo;

use App\Services\Plugin\AbstractPlugin;

class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        $this->filter('client.subscribe.servers', function ($servers, $user = null) {
            if (!is_array($servers) || empty($servers)) {
                return $servers;
            }
            // 测速专用账号不加信息行，避免污染测速列表
            if ($user && str_starts_with((string) ($user->email ?? ''), 'speedtest@')) {
                return $servers;
            }
            $lines = array_values(array_filter(array_map(
                'trim',
                preg_split('/\r\n|\r|\n/', (string) $this->getConfig('lines', ''))
            )));
            if (empty($lines)) {
                return $servers;
            }
            $source = $this->pickCloneSource($servers);
            if (!$source) {
                return $servers;
            }
            // 静态行克隆香港直连节点：用户误选也能连通，且排在列表最前，
            // 核心 setSubscribeInfoToServers 克隆 servers[0] 生成动态行，
            // 于是动态行也一并克隆香港节点，不会误走日本住宅。
            $infoServers = array_map(
                fn ($line) => array_merge($source, ['name' => $line]),
                $lines
            );
            return array_merge($infoServers, $servers);
        });
    }

    /**
     * 选克隆源：优先香港直连（hk1/hk2 精品入口，其次 hk3/hk0），
     * 排除中转（名称带「精品」）和防失联假节点；同档取倍率最低。
     */
    private function pickCloneSource(array $servers): ?array
    {
        $hostPriority = ['hk1.' => 0, 'hk2.' => 1, 'hk3.' => 2, 'hk0.' => 3];
        $candidates = [];
        foreach ($servers as $server) {
            $name = (string) ($server['name'] ?? '');
            $host = (string) ($server['host'] ?? '');
            if (str_contains($name, '防失联') || str_contains($name, '精品')) {
                continue;
            }
            $priority = null;
            foreach ($hostPriority as $prefix => $p) {
                if (str_starts_with($host, $prefix)) {
                    $priority = $p;
                    break;
                }
            }
            if ($priority === null) {
                continue;
            }
            $candidates[] = [$priority, (float) ($server['rate'] ?? 1), $server];
        }
        if (!empty($candidates)) {
            usort($candidates, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            return $candidates[0][2];
        }
        // 没有香港直连时退回第一个非假节点
        foreach ($servers as $server) {
            if (!str_contains((string) ($server['name'] ?? ''), '防失联')) {
                return $server;
            }
        }
        return null;
    }
}
