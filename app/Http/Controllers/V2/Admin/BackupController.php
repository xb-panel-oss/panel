<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\User;
use App\Services\BackupService;
use App\Support\S3Client;
use App\Utils\CacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * 数据库备份（仅超级管理员：backup/ 不在任何权限模块里）。
 */
class BackupController extends Controller
{
    public function fetch()
    {
        $rows = Backup::orderByDesc('id')->limit(100)->get();
        $operators = User::whereIn('id', $rows->pluck('operator_id')->filter()->unique())->pluck('email', 'id');
        $dir = BackupService::dir();
        $lastSchedule = (int) Cache::get(CacheKey::get('SCHEDULE_LAST_CHECK_AT', null));
        return $this->success([
            'list' => $rows->map(fn (Backup $b) => [
                'id' => $b->id,
                'filename' => $b->filename,
                'size' => $b->size,
                'status' => $b->status,
                'trigger' => $b->trigger,
                'operator' => $b->operator_id ? ($operators[$b->operator_id] ?? null) : null,
                'remote_status' => $b->remote_status,
                'local_available' => $b->status === Backup::STATUS_SUCCESS && !$b->local_deleted && is_file(BackupService::path($b)),
                'error' => $b->error,
                'duration_ms' => $b->duration_ms,
                'created_at' => $b->created_at,
                'finished_at' => $b->finished_at,
            ])->values(),
            'settings' => BackupService::settings(),
            'driver' => (string) config('database.default'),
            'dir' => $dir,
            'disk_free' => is_dir($dir) ? @disk_free_space($dir) : @disk_free_space(storage_path()),
            'local_total' => (int) Backup::where('status', Backup::STATUS_SUCCESS)->where('local_deleted', false)->sum('size'),
            'schedule_ok' => $lastSchedule > 0 && time() - $lastSchedule < 120,
            'problem' => BackupService::problem(),
        ]);
    }

    /** 立即备份：建一条排队记录，由每分钟的 backup:run 取走执行 */
    public function create(Request $request)
    {
        if (Backup::whereIn('status', [Backup::STATUS_PENDING, Backup::STATUS_RUNNING])->exists()) {
            return $this->fail([400, '已经有一个备份在排队或进行中，请稍候']);
        }
        $backup = BackupService::start('manual', $request->user()?->id, Backup::STATUS_PENDING);
        return $this->success(['id' => $backup->id]);
    }

    public function download(Request $request)
    {
        $request->validate(['id' => 'required|integer']);
        $backup = Backup::find($request->integer('id'));
        if (!$backup || $backup->status !== Backup::STATUS_SUCCESS || $backup->local_deleted) {
            return $this->fail([404, '备份不存在或本地文件已清理']);
        }
        $path = BackupService::path($backup);
        if (!is_file($path)) {
            return $this->fail([404, '本地文件不存在']);
        }
        return response()->download($path, $backup->filename, ['Content-Type' => 'application/gzip']);
    }

    public function drop(Request $request)
    {
        $request->validate(['id' => 'required|integer']);
        $backup = Backup::find($request->integer('id'));
        if (!$backup) {
            return $this->fail([404, '备份不存在']);
        }
        if (in_array($backup->status, [Backup::STATUS_PENDING, Backup::STATUS_RUNNING], true)) {
            return $this->fail([400, '备份进行中，不能删除']);
        }
        try {
            app(BackupService::class)->delete($backup);
        } catch (Throwable $e) {
            return $this->fail([500, '对象存储里的文件删除失败：' . $e->getMessage()]);
        }
        return $this->success(true);
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'hour' => 'required|integer|min:0|max:23',
            'keep' => 'required|integer|min:1|max:90',
            's3_enable' => 'required|boolean',
            's3_endpoint' => 'nullable|string|max:255',
            's3_region' => 'nullable|string|max:64',
            's3_bucket' => 'nullable|string|max:128',
            's3_prefix' => 'nullable|string|max:128',
            's3_access_key' => 'nullable|string|max:255',
            's3_secret_key' => 'nullable|string|max:255',
            's3_keep' => 'required|integer|min:1|max:365',
        ]);
        $endpoint = trim((string) ($data['s3_endpoint'] ?? ''));
        if ($endpoint !== '' && !preg_match('#^https://[^\s/]+#i', $endpoint)) {
            return $this->fail([422, '对象存储地址要以 https:// 开头']);
        }
        if ($data['s3_enable'] && ($endpoint === '' || empty($data['s3_bucket']) || empty($data['s3_access_key']))) {
            return $this->fail([422, '开启上传前请填写地址、存储桶和 Access Key']);
        }
        $settings = [
            'backup_enable' => $data['enable'],
            'backup_hour' => (int) $data['hour'],
            'backup_keep' => (int) $data['keep'],
            'backup_s3_enable' => $data['s3_enable'],
            'backup_s3_endpoint' => rtrim($endpoint, '/'),
            'backup_s3_region' => trim((string) ($data['s3_region'] ?? '')) ?: 'auto',
            'backup_s3_bucket' => trim((string) ($data['s3_bucket'] ?? '')),
            'backup_s3_prefix' => trim((string) ($data['s3_prefix'] ?? ''), " /"),
            'backup_s3_access_key' => trim((string) ($data['s3_access_key'] ?? '')),
            'backup_s3_keep' => (int) $data['s3_keep'],
        ];
        // 密钥只写不读：留空表示不改
        $secret = trim((string) ($data['s3_secret_key'] ?? ''));
        if ($secret !== '') {
            $settings['backup_s3_secret_key'] = Crypt::encryptString($secret);
        }
        if ($data['s3_enable'] && $secret === '' && (string) admin_setting('backup_s3_secret_key', '') === '') {
            return $this->fail([422, '请填写 Secret Key']);
        }
        admin_setting($settings);
        return $this->success(BackupService::settings());
    }

    /** 用表单里的值（密钥留空就用已保存的）测试对象存储能否写入 */
    public function testS3(Request $request)
    {
        $endpoint = rtrim(trim((string) $request->input('s3_endpoint')), '/');
        $bucket = trim((string) $request->input('s3_bucket'));
        $access = trim((string) $request->input('s3_access_key'));
        $secret = trim((string) $request->input('s3_secret_key'));
        if ($secret === '' && ($saved = (string) admin_setting('backup_s3_secret_key', '')) !== '') {
            try {
                $secret = Crypt::decryptString($saved);
            } catch (Throwable) {
                $secret = '';
            }
        }
        if (!preg_match('#^https://[^\s/]+#i', $endpoint) || $bucket === '' || $access === '' || $secret === '') {
            return $this->fail([422, '请填写完整的地址（https://）、存储桶、Access Key 和 Secret Key']);
        }
        $client = new S3Client($endpoint, trim((string) $request->input('s3_region')) ?: 'auto', $bucket, $access, $secret);
        try {
            $client->check();
        } catch (Throwable $e) {
            return $this->fail([400, $e->getMessage()]);
        }
        return $this->success(true);
    }
}
