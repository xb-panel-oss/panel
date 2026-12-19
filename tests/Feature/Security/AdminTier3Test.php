<?php

namespace Tests\Feature\Security;

use App\Models\Backup;
use App\Models\User;
use App\Models\UserTag;
use App\Services\AlertService;
use App\Services\BackupService;
use App\Services\UserTagService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 第二轮第三档：数据库备份、用户标签。
 */
class AdminTier3Test extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        admin_setting(['admin_ip_whitelist' => '', 'backup_enable' => false, 'backup_keep' => 7, 'backup_s3_enable' => false, 'backup_s3_secret_key' => '']);
        $this->prefix = '/api/v2/' . admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key'))));
        File::deleteDirectory(BackupService::dir());
        // 本地没有 sqlite3/mysqldump 命令，导出换成写一个假的 gzip 文件
        $this->app->bind(BackupService::class, fn () => new class extends BackupService {
            public bool $fail = false;
            protected function dump(string $path): void
            {
                if ($this->fail) {
                    throw new \RuntimeException('mysqldump: Access denied using password secret-db-pass');
                }
                file_put_contents($path, gzencode(str_repeat("INSERT INTO t VALUES (1);\n", 50)));
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(BackupService::dir());
        parent::tearDown();
    }

    public function test_manual_backup_is_queued_then_run_by_scheduler_and_downloadable(): void
    {
        $root = $this->user(['is_admin' => 1]);
        Sanctum::actingAs($root);

        $this->postJson($this->prefix . '/backup/create')->assertOk();
        $this->postJson($this->prefix . '/backup/create')->assertJsonPath('status', 'fail'); // 已有排队
        $this->assertSame(Backup::STATUS_PENDING, Backup::first()->status);

        $this->artisan('backup:run')->assertSuccessful();
        $backup = Backup::first();
        $this->assertSame(Backup::STATUS_SUCCESS, $backup->status);
        $this->assertGreaterThan(20, $backup->size);
        $this->assertFileExists(BackupService::path($backup));

        $res = $this->getJson($this->prefix . '/backup/fetch')->assertOk();
        $this->assertTrue($res->json('data.list.0.local_available'));
        $this->assertSame($root->email, $res->json('data.list.0.operator'));

        $download = $this->get($this->prefix . '/backup/download?id=' . $backup->id);
        $download->assertOk();
        $this->assertStringContainsString($backup->filename, (string) $download->headers->get('content-disposition'));

        $this->postJson($this->prefix . '/backup/drop', ['id' => $backup->id])->assertOk();
        $this->assertFileDoesNotExist(BackupService::path($backup));
        $this->assertSame(0, Backup::count());
    }

    public function test_limited_admin_cannot_reach_backups(): void
    {
        Sanctum::actingAs($this->user(['is_admin' => 1, 'admin_modules' => json_encode(['system', 'users'])]));
        $this->getJson($this->prefix . '/backup/fetch')->assertStatus(403);
        $this->postJson($this->prefix . '/backup/create')->assertStatus(403);
    }

    public function test_prune_keeps_latest_and_failure_shows_in_alerts_without_password(): void
    {
        admin_setting(['backup_keep' => 2]);
        config(['database.connections.' . config('database.default') . '.password' => 'secret-db-pass']);
        $service = app(BackupService::class);
        $made = [];
        for ($i = 0; $i < 3; $i++) {
            $made[] = $service->run(BackupService::start('manual'));
        }
        $this->assertTrue($made[0]->fresh()->local_deleted);
        $this->assertFileDoesNotExist(BackupService::path($made[0]));
        $this->assertFileExists(BackupService::path($made[2]));

        $service->fail = true;
        $failed = $service->run(BackupService::start('schedule'));
        $this->assertSame(Backup::STATUS_FAILED, $failed->status);
        $this->assertStringNotContainsString('secret-db-pass', (string) $failed->error);

        $alert = collect(app(AlertService::class)->all())->firstWhere('key', 'backup');
        $this->assertSame('danger', $alert['level']);
        $this->assertSame('/backups', $alert['link']);
    }

    public function test_scheduled_backup_runs_once_at_configured_hour(): void
    {
        admin_setting(['backup_enable' => true, 'backup_hour' => (int) date('G')]);
        $this->assertNotNull(BackupService::runIfDue());
        $this->assertNull(BackupService::runIfDue());
        admin_setting(['backup_hour' => ((int) date('G') + 1) % 24]);
        Cache::flush();
        $this->assertNull(BackupService::runIfDue());
        $this->assertSame(1, Backup::count());
    }

    public function test_upload_to_s3_and_secret_is_write_only(): void
    {
        Sanctum::actingAs($this->user(['is_admin' => 1]));
        Http::fake(['https://r2.example.com/*' => Http::response('', 200)]);

        $payload = ['enable' => true, 'hour' => 4, 'keep' => 7, 's3_enable' => true, 's3_endpoint' => 'https://r2.example.com/',
            's3_region' => '', 's3_bucket' => 'bk', 's3_prefix' => '/xb/', 's3_access_key' => 'AK', 's3_secret_key' => 'SK-123', 's3_keep' => 30];
        $res = $this->postJson($this->prefix . '/backup/config', $payload)->assertOk();
        $this->assertTrue($res->json('data.s3_secret_set'));
        $this->assertArrayNotHasKey('s3_secret_key', $res->json('data'));
        $this->assertSame('SK-123', Crypt::decryptString((string) admin_setting('backup_s3_secret_key')));

        // 留空 = 不改
        $this->postJson($this->prefix . '/backup/config', array_merge($payload, ['s3_secret_key' => '']))->assertOk();
        $this->assertSame('SK-123', Crypt::decryptString((string) admin_setting('backup_s3_secret_key')));
        $this->postJson($this->prefix . '/backup/config', array_merge($payload, ['s3_endpoint' => 'http://10.0.0.1']))->assertJsonPath('status', 'fail');

        $backup = app(BackupService::class)->run(BackupService::start('manual'));
        $this->assertSame('uploaded', $backup->remote_status);
        $this->assertSame('xb/' . $backup->filename, $backup->remote_key);
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->url() === 'https://r2.example.com/bk/xb/' . $backup->filename
            && str_starts_with($r->header('Authorization')[0] ?? '', 'AWS4-HMAC-SHA256 Credential=AK/'));

        $this->postJson($this->prefix . '/backup/test', $payload)->assertOk();
    }

    public function test_tags_set_filter_batch_and_manage(): void
    {
        Sanctum::actingAs($this->user(['is_admin' => 1]));
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();

        $this->postJson($this->prefix . '/user/tag/set', ['user_id' => $a->id, 'tags' => [' 大客户 ', '大客户', 'a,b']])
            ->assertOk()->assertJsonPath('data', ['大客户', 'a b']);
        $this->postJson($this->prefix . '/user/tag/batch', ['scope' => 'selected', 'user_ids' => [$a->id, $b->id], 'action' => 'add', 'tags' => ['回访']])
            ->assertOk()->assertJsonPath('data.changed', 2);

        $rows = $this->postJson($this->prefix . '/user/fetch', ['pageSize' => 20, 'current' => 1, 'filter' => [['id' => 'tag', 'value' => ['回访']]]])->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($rows, 'id'));
        $rowA = collect($rows)->firstWhere('id', $a->id);
        $this->assertEqualsCanonicalizing(['大客户', 'a b', '回访'], $rowA['tags']);

        $none = $this->postJson($this->prefix . '/user/fetch', ['pageSize' => 20, 'current' => 1, 'filter' => [['id' => 'tag', 'value' => 'none:']]])->json('data');
        $this->assertContains($c->id, array_column($none, 'id'));
        $this->assertNotContains($a->id, array_column($none, 'id'));

        // 按标签筛选范围批量去标签
        $this->postJson($this->prefix . '/user/tag/batch', ['scope' => 'filtered', 'filter' => [['id' => 'tag', 'value' => 'eq:大客户']], 'action' => 'remove', 'tags' => ['回访']])
            ->assertOk()->assertJsonPath('data.matched', 1);
        $this->assertSame(['回访'], UserTag::where('user_id', $b->id)->pluck('tag')->all());

        // 按标签批量操作（延期）只影响带标签的人
        $this->postJson($this->prefix . '/user/batchUpdate', ['scope' => 'filtered', 'filter' => [['id' => 'tag', 'value' => ['回访']]], 'action' => 'add_traffic', 'traffic_gb' => 1])
            ->assertOk()->assertJsonPath('data.updated', 1);

        $this->postJson($this->prefix . '/user/tag/manage', ['tag' => '回访', 'action' => 'rename', 'to' => '大客户'])->assertOk();
        $this->assertSame([['tag' => '大客户', 'count' => 2], ['tag' => 'a b', 'count' => 1]], UserTagService::all());
        $this->getJson($this->prefix . '/user/getUserInfoById?id=' . $b->id)->assertJsonPath('data.tags', ['大客户']);

        $this->postJson($this->prefix . '/user/tag/manage', ['tag' => '大客户', 'action' => 'delete'])->assertOk()->assertJsonPath('data.changed', 2);
        $this->postJson($this->prefix . '/user/destroy', ['id' => $a->id])->assertOk();
        $this->assertSame(0, UserTag::count());
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "t3-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0005-%012d', $n), 'token' => md5('t3-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
