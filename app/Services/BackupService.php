<?php

namespace App\Services;

use App\Models\Backup;
use App\Support\S3Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Spatie\DbDumper\Compressors\GzipCompressor;
use Spatie\DbDumper\Databases\MySql;
use Spatie\DbDumper\Databases\Sqlite;
use Throwable;

/**
 * 数据库备份：导出 + gzip 压缩到 storage/backup，按设置上传到 S3 兼容存储，并按份数清理旧备份。
 *
 * 设置（admin_setting）：backup_enable、backup_hour（0–23）、backup_keep（本地保留份数）、
 * backup_s3_enable、backup_s3_endpoint、backup_s3_region、backup_s3_bucket、backup_s3_prefix、
 * backup_s3_access_key、backup_s3_secret_key（加密保存）、backup_s3_keep（远端保留份数）。
 */
class BackupService
{
    public const DIR = 'backup';

    public static function dir(): string
    {
        return storage_path(self::DIR);
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            'enable' => (bool) admin_setting('backup_enable', false),
            'hour' => max(0, min(23, (int) admin_setting('backup_hour', 4))),
            'keep' => max(1, min(90, (int) admin_setting('backup_keep', 7))),
            's3_enable' => (bool) admin_setting('backup_s3_enable', false),
            's3_endpoint' => (string) admin_setting('backup_s3_endpoint', ''),
            's3_region' => (string) admin_setting('backup_s3_region', 'auto') ?: 'auto',
            's3_bucket' => (string) admin_setting('backup_s3_bucket', ''),
            's3_prefix' => trim((string) admin_setting('backup_s3_prefix', 'xboard-backup'), '/'),
            's3_access_key' => (string) admin_setting('backup_s3_access_key', ''),
            's3_secret_set' => (string) admin_setting('backup_s3_secret_key', '') !== '',
            's3_keep' => max(1, min(365, (int) admin_setting('backup_s3_keep', 30))),
        ];
    }

    public static function s3(): ?S3Client
    {
        $s = self::settings();
        $secret = (string) admin_setting('backup_s3_secret_key', '');
        if (!$s['s3_enable'] || !$s['s3_endpoint'] || !$s['s3_bucket'] || !$s['s3_access_key'] || $secret === '') {
            return null;
        }
        try {
            $secret = Crypt::decryptString($secret);
        } catch (Throwable) {
            return null;
        }
        return new S3Client($s['s3_endpoint'], $s['s3_region'], $s['s3_bucket'], $s['s3_access_key'], $secret);
    }

    public static function path(Backup $backup): string
    {
        return self::dir() . DIRECTORY_SEPARATOR . $backup->filename;
    }

    /**
     * 新建一条备份记录，真正的导出在 run() 里。
     * 后台点「立即备份」只建一条 pending 记录，由每分钟的 backup:run 定时任务取走执行
     * （导出大库可能超过队列 90 秒的超时，放在定时任务的后台进程里跑没有时长限制）。
     */
    public static function start(string $trigger, ?int $operatorId = null, string $status = Backup::STATUS_RUNNING): Backup
    {
        $driver = (string) config('database.default');
        $name = 'xboard_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '_' . $driver . '.sql.gz';
        return Backup::create([
            'filename' => $name,
            'status' => $status,
            'trigger' => $trigger,
            'operator_id' => $operatorId,
            'created_at' => time(),
        ]);
    }

    public function run(Backup $backup): Backup
    {
        $started = microtime(true);
        if ($backup->status !== Backup::STATUS_RUNNING) {
            $backup->status = Backup::STATUS_RUNNING;
            $backup->save();
        }
        File::ensureDirectoryExists(self::dir(), 0750);
        $path = self::path($backup);
        try {
            $this->dump($path);
            clearstatcache(true, $path);
            if (!is_file($path) || filesize($path) < 20) {
                throw new \RuntimeException('导出的文件为空');
            }
            $backup->size = (int) filesize($path);
            $backup->status = Backup::STATUS_SUCCESS;
        } catch (Throwable $e) {
            @unlink($path);
            $backup->status = Backup::STATUS_FAILED;
            $backup->error = mb_substr($this->cleanError($e->getMessage()), 0, 1000);
            Log::channel(config('logging.channels.backup') ? 'backup' : null)->error('数据库备份失败：' . $this->cleanError($e->getMessage()));
        }

        if ($backup->status === Backup::STATUS_SUCCESS && ($s3 = self::s3())) {
            $key = (self::settings()['s3_prefix'] ? self::settings()['s3_prefix'] . '/' : '') . $backup->filename;
            try {
                $s3->put($key, $path);
                $backup->remote_status = 'uploaded';
                $backup->remote_key = $key;
            } catch (Throwable $e) {
                $backup->remote_status = 'failed';
                $backup->error = mb_substr('上传到对象存储失败：' . $e->getMessage(), 0, 1000);
            }
        }

        $backup->duration_ms = (int) round((microtime(true) - $started) * 1000);
        $backup->finished_at = time();
        $backup->save();

        if ($backup->status === Backup::STATUS_SUCCESS) {
            $this->prune();
        }
        return $backup;
    }

    /** 导出数据库到 gzip 文件（测试里会替换掉） */
    protected function dump(string $path): void
    {
        $driver = (string) config('database.default');
        $conn = config("database.connections.{$driver}");
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $dumper = MySql::create();
            $dumper->useSingleTransaction()->skipLockTables();
            $dumper->setHost((string) $conn['host'])
                ->setPort((int) ($conn['port'] ?? 3306))
                ->setDbName((string) $conn['database'])
                ->setUserName((string) $conn['username'])
                ->setPassword((string) $conn['password']);
            if (!empty($conn['unix_socket'])) {
                $dumper->setSocket((string) $conn['unix_socket']);
            }
        } elseif ($driver === 'sqlite') {
            $dumper = Sqlite::create()->setDbName((string) $conn['database']);
        } else {
            throw new \RuntimeException("暂不支持 {$driver} 数据库的备份");
        }
        $dumper->useCompressor(new GzipCompressor())->dumpToFile($path);
    }

    /** 按份数清理：本地保留最近 keep 份成功备份，远端保留最近 s3_keep 份 */
    public function prune(): void
    {
        $s = self::settings();
        $old = Backup::where('status', Backup::STATUS_SUCCESS)->where('local_deleted', false)
            ->orderByDesc('id')->skip($s['keep'])->take(1000)->get();
        foreach ($old as $b) {
            @unlink(self::path($b));
            $b->local_deleted = true;
            $b->save();
        }
        $s3 = self::s3();
        if ($s3) {
            $remote = Backup::where('remote_status', 'uploaded')->orderByDesc('id')->skip($s['s3_keep'])->take(1000)->get();
            foreach ($remote as $b) {
                try {
                    $s3->delete((string) $b->remote_key);
                    $b->remote_status = 'deleted';
                    $b->save();
                } catch (Throwable) {
                    // 下次再删
                }
            }
        }
        // 失败记录只留最近 50 条，本地和远端都删掉的记录留 180 天
        $failedIds = Backup::where('status', Backup::STATUS_FAILED)->orderByDesc('id')->skip(50)->take(1000)->pluck('id');
        Backup::whereIn('id', $failedIds)->delete();
        Backup::where('local_deleted', true)->where('remote_status', '!=', 'uploaded')->where('created_at', '<', time() - 180 * 86400)->delete();
    }

    public function delete(Backup $backup): void
    {
        @unlink(self::path($backup));
        if ($backup->remote_status === 'uploaded' && ($s3 = self::s3())) {
            $s3->delete((string) $backup->remote_key);
        }
        $backup->delete();
    }

    /** 取走排队中的手动备份，并把卡住超过 2 小时的「进行中」记录标为失败（进程被杀等） */
    public static function runPending(): int
    {
        Backup::where('status', Backup::STATUS_RUNNING)->where('created_at', '<', time() - 7200)
            ->update(['status' => Backup::STATUS_FAILED, 'error' => '备份进程中断（超过 2 小时未完成）', 'finished_at' => time()]);
        $count = 0;
        while ($pending = Backup::where('status', Backup::STATUS_PENDING)->orderBy('id')->first()) {
            // 抢占：只有把 pending 改成 running 成功的进程才执行，避免两台机器重复导出
            if (!Backup::where('id', $pending->id)->where('status', Backup::STATUS_PENDING)->update(['status' => Backup::STATUS_RUNNING])) {
                continue;
            }
            $pending->status = Backup::STATUS_RUNNING;
            app(self::class)->run($pending);
            $count++;
        }
        return $count;
    }

    /** 定时任务调用：到点且今天还没备份过才备份 */
    public static function runIfDue(): ?Backup
    {
        $s = self::settings();
        if (!$s['enable'] || (int) date('G') !== $s['hour']) {
            return null;
        }
        if (!Cache::add('backup_scheduled:' . date('Ymd'), 1, 86400 * 2)) {
            return null;
        }
        return app(self::class)->run(self::start('schedule'));
    }

    /** 给告警中心用：开启了定时备份但最近一次失败，或超过 36 小时没有成功备份 */
    public static function problem(): ?array
    {
        $last = Backup::whereIn('status', [Backup::STATUS_SUCCESS, Backup::STATUS_FAILED])->orderByDesc('id')->first();
        if ($last && $last->status === Backup::STATUS_FAILED) {
            return ['level' => 'danger', 'title' => '最近一次数据库备份失败', 'detail' => (string) $last->error];
        }
        if ($last && $last->remote_status === 'failed') {
            return ['level' => 'warning', 'title' => '最近一次备份没能上传到对象存储', 'detail' => '本地备份已成功。' . (string) $last->error];
        }
        $stuck = Backup::where('status', Backup::STATUS_PENDING)->where('created_at', '<', time() - 600)->exists();
        if ($stuck) {
            return ['level' => 'warning', 'title' => '有手动备份排队超过 10 分钟', 'detail' => '手动备份由每分钟的定时任务执行，请检查 schedule:run 是否在运行。'];
        }
        if (!self::settings()['enable']) {
            return null;
        }
        $lastOk = (int) Backup::where('status', Backup::STATUS_SUCCESS)->max('created_at');
        if (!$lastOk || $lastOk < time() - 36 * 3600) {
            return ['level' => 'warning', 'title' => '超过 36 小时没有成功的数据库备份', 'detail' => $lastOk ? '最后一次成功在 ' . date('Y-m-d H:i', $lastOk) . '，请检查定时任务。' : '还没有成功的备份，请在「数据库备份」页点一次立即备份试试。'];
        }
        return null;
    }

    /** 报错里可能带数据库密码，统一打码 */
    private function cleanError(string $message): string
    {
        $password = (string) config('database.connections.' . config('database.default') . '.password');
        if ($password !== '') {
            $message = str_replace($password, '******', $message);
        }
        return $message;
    }
}
