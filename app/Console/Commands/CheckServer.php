<?php

namespace App\Console\Commands;

use App\Models\Server;
use App\Services\TelegramService;
use App\Utils\CacheKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * 节点掉线 / 恢复告警。
 *
 * 由调度每 5 分钟执行一次：节点心跳中断超过阈值时，通过 Telegram 通知管理员一次；
 * 节点恢复心跳后再发一次恢复通知。告警状态记在缓存里，同一次掉线不会重复刷屏。
 * 只检查主节点（子节点共用父节点的心跳），从未上报过心跳和已停用的节点不告警。
 */
class CheckServer extends Command
{
    protected $signature = 'check:server
        {--threshold=10 : 心跳中断多少分钟后判定为掉线}
        {--dry-run : 只输出检查结果，不发送通知也不记录状态}';

    protected $description = '节点掉线/恢复检查，并通过 Telegram 通知管理员';

    public function handle(): int
    {
        $threshold = max(1, (int) $this->option('threshold')) * 60;
        $dryRun = (bool) $this->option('dry-run');
        $now = time();

        $offline = [];
        $recovered = [];

        $servers = Server::query()
            ->whereNull('parent_id')
            ->orderBy('sort', 'ASC')
            ->get();

        foreach ($servers as $server) {
            if ($server->enabled === false) {
                continue;
            }
            $lastCheckAt = $server->last_check_at ? (int) $server->last_check_at : null;
            if (!$lastCheckAt) {
                continue;
            }

            $alertKey = CacheKey::get('SERVER_OFFLINE_ALERTED', $server->id);
            $alerted = Cache::has($alertKey);
            $isOffline = ($now - $lastCheckAt) > $threshold;

            if ($isOffline && !$alerted) {
                $offline[] = [$server, $lastCheckAt];
                if (!$dryRun) {
                    Cache::forever($alertKey, $lastCheckAt);
                }
            } elseif (!$isOffline && $alerted) {
                $recovered[] = [$server, (int) Cache::get($alertKey)];
                if (!$dryRun) {
                    Cache::forget($alertKey);
                }
            }
        }

        if ($offline) {
            $this->notify($this->buildMessage('节点掉线通知', $offline, $now, true), $dryRun);
        }
        if ($recovered) {
            $this->notify($this->buildMessage('节点恢复通知', $recovered, $now, false), $dryRun);
        }

        $this->info(sprintf('检查 %d 个节点：新掉线 %d 个，恢复 %d 个。', $servers->count(), count($offline), count($recovered)));
        return self::SUCCESS;
    }

    /**
     * @param array<int, array{0: Server, 1: int}> $items
     */
    private function buildMessage(string $title, array $items, int $now, bool $isOffline): string
    {
        $lines = [$title, '----'];
        foreach ($items as [$server, $lastCheckAt]) {
            $line = sprintf('%s（%s）', $server->name, $server->host);
            if ($isOffline) {
                $line .= sprintf('，已 %d 分钟无心跳', intdiv($now - $lastCheckAt, 60));
            } elseif ($lastCheckAt > 0) {
                $line .= sprintf('，离线约 %d 分钟', max(1, intdiv($now - $lastCheckAt, 60)));
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    private function notify(string $message, bool $dryRun): void
    {
        $this->line($message);
        if ($dryRun || !admin_setting('telegram_bot_enable', 0)) {
            return;
        }
        (new TelegramService())->sendMessageWithAdmin($message);
    }
}
