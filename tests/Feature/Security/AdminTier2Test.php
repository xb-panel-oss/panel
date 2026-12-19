<?php

namespace Tests\Feature\Security;

use App\Jobs\SendTelegramJob;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Auth\LoginService;
use App\Services\BlacklistService;
use App\Services\DailyReportService;
use App\Services\TicketService;
use App\Support\AdminPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 第二轮第二档：多管理员权限、工单增强、注册/登录黑名单、Telegram 日报。
 */
class AdminTier2Test extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;
    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        admin_setting(['admin_ip_whitelist' => '', 'password_limit_enable' => 0, 'blacklist_ips' => [], 'blacklist_email_domains' => [], 'blacklist_disposable' => false]);
        $this->prefix = '/api/v2/' . admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key'))));
    }

    public function test_limited_admin_only_reaches_granted_modules(): void
    {
        $support = $this->user(['is_admin' => 1, 'admin_modules' => json_encode(['tickets'])]);
        Sanctum::actingAs($support);

        $this->postJson($this->prefix . '/ticket/fetch', ['pageSize' => 10, 'current' => 1])->assertOk();
        $this->getJson($this->prefix . '/plan/fetch')->assertOk(); // 公共只读
        $this->getJson($this->prefix . '/security/me')->assertOk()->assertJsonPath('data.super', false)->assertJsonPath('data.modules', ['tickets']);

        $res = $this->postJson($this->prefix . '/order/fetch', []);
        $res->assertStatus(403)->assertJsonPath('forbidden', true);
        $this->assertStringContainsString('订单', $res->json('message'));
        $this->postJson($this->prefix . '/plan/save', [])->assertStatus(403); // 公共的只有 GET
        $this->getJson($this->prefix . '/admin/fetch')->assertStatus(403);   // 管理员管理只给超级管理员
        $this->getJson($this->prefix . '/report/config')->assertStatus(403);

        $this->assertFalse(AdminPermission::isSuper($support));
        $this->assertTrue(AdminPermission::allows($this->user(['is_admin' => 1]), 'admin/fetch'));
    }

    public function test_admin_management_keeps_a_super_admin_and_protects_admin_accounts(): void
    {
        $root = $this->user(['is_admin' => 1]);
        $staff = $this->user();
        Sanctum::actingAs($root);

        $this->postJson($this->prefix . '/admin/save', ['email' => $staff->email, 'super' => false, 'modules' => ['tickets', 'bogus']])->assertOk();
        $this->assertSame(['tickets'], AdminPermission::modules($staff->fresh()));
        $this->postJson($this->prefix . '/admin/save', ['email' => $staff->email, 'super' => false, 'modules' => []])->assertJsonPath('status', 'fail');

        // 唯一的超级管理员不能降级自己、不能被移除
        $this->postJson($this->prefix . '/admin/save', ['email' => $root->email, 'super' => false, 'modules' => ['tickets']])->assertJsonPath('status', 'fail');
        $this->postJson($this->prefix . '/admin/remove', ['id' => $root->id])->assertJsonPath('status', 'fail');

        $list = $this->getJson($this->prefix . '/admin/fetch')->assertOk()->json('data.admins');
        $this->assertCount(2, $list);

        // 受限管理员不能改管理员账号，也不能把别人设成管理员
        $normal = $this->user();
        Sanctum::actingAs($staff->fresh());
        $staffUsers = $this->user(['is_admin' => 1, 'admin_modules' => json_encode(['users'])]);
        Sanctum::actingAs($staffUsers);
        $this->postJson($this->prefix . '/user/update', ['id' => $normal->id, 'is_admin' => 1])->assertJsonPath('status', 'fail');
        $this->assertFalse((bool) $normal->fresh()->is_admin);
        $this->postJson($this->prefix . '/user/update', ['id' => $root->id, 'remarks' => 'x'])->assertJsonPath('status', 'fail');
        $this->postJson($this->prefix . '/user/destroy', ['id' => $root->id])->assertJsonPath('status', 'fail');
        $this->postJson($this->prefix . '/user/update', ['id' => $normal->id, 'remarks' => '正常改'])->assertOk();

        // 批量封禁「全部」不会封到管理员
        $this->postJson($this->prefix . '/user/ban', ['scope' => 'all'])->assertOk();
        $this->assertTrue((bool) $normal->fresh()->banned);
        $this->assertFalse((bool) $root->fresh()->banned);

        // 移除管理员
        Sanctum::actingAs($root);
        $this->postJson($this->prefix . '/admin/remove', ['id' => $staff->id])->assertOk();
        $this->assertFalse((bool) $staff->fresh()->is_admin);
        $this->assertNull($staff->fresh()->admin_modules);
    }

    public function test_ticket_first_reply_category_stats_and_overdue(): void
    {
        $admin = $this->user(['is_admin' => 1]);
        $user = $this->user();
        $ticket = (new TicketService())->createTicket($user->id, '连不上', 1, '所有节点都超时');
        $past = time() - 7200; // 固定一个时间点，避免跨秒导致前后两次 time() 不一致
        Ticket::whereKey($ticket->id)->toBase()->update(['created_at' => $past, 'updated_at' => $past]);

        Sanctum::actingAs($admin);
        admin_setting(['ticket_overdue_hours' => 1]);
        $this->postJson($this->prefix . '/ticket/fetch', ['overdue' => 1])->assertOk()->assertJsonPath('total', 1);

        $this->postJson($this->prefix . '/ticket/config', ['categories' => ['无法连接', ' ', '支付问题'], 'quick_replies' => [['title' => '已收到', 'content' => '处理中']], 'overdue_hours' => 12])
            ->assertOk()->assertJsonPath('data.categories', ['无法连接', '支付问题'])->assertJsonPath('data.overdue_hours', 12);
        $this->postJson($this->prefix . '/ticket/category', ['id' => $ticket->id, 'category' => '不存在'])->assertJsonPath('status', 'fail');
        $this->postJson($this->prefix . '/ticket/category', ['id' => $ticket->id, 'category' => '无法连接'])->assertOk();
        $this->assertSame($past, (int) $ticket->fresh()->getRawOriginal('updated_at')); // 改分类不算新消息

        $this->postJson($this->prefix . '/ticket/reply', ['id' => $ticket->id, 'message' => '请更新订阅'])->assertOk();
        $fresh = $ticket->fresh();
        $this->assertNotNull($fresh->first_reply_at);
        $firstAt = (int) $fresh->first_reply_at;
        (new TicketService())->reply($fresh, '第二次回复', $admin->id);
        $this->assertSame($firstAt, (int) $ticket->fresh()->first_reply_at);

        $detail = $this->getJson($this->prefix . '/ticket/fetch?id=' . $ticket->id)->assertOk()->json('data');
        $this->assertSame($admin->email, collect($detail['messages'])->last()['admin_email']);
        $this->assertNull($detail['messages'][0]['admin_email']);
        $this->assertSame(1, $detail['user_ticket_count']);

        $stats = $this->getJson($this->prefix . '/ticket/stats?days=7')->assertOk()->json('data');
        $this->assertSame(1, $stats['created']);
        $this->assertSame(1, $stats['responded']);
        $this->assertGreaterThanOrEqual(7200, $stats['avg_first_response']);
        $this->assertSame('无法连接', $stats['by_category'][0]['category']);
        $this->assertSame(2, $stats['by_admin'][0]['replies']);
        $this->postJson($this->prefix . '/ticket/fetch', ['category' => '无法连接'])->assertJsonPath('total', 1);
    }

    public function test_blacklist_blocks_register_code_and_login_but_not_admins(): void
    {
        admin_setting(['blacklist_disposable' => true, 'blacklist_email_domains' => ['spam.example'], 'blacklist_ips' => ['203.0.113.0/24']]);
        $this->assertSame('mailinator.com', BlacklistService::emailRule('a@MAILINATOR.com'));
        $this->assertSame('spam.example', BlacklistService::emailRule('a@mx.spam.example'));
        $this->assertNull(BlacklistService::emailRule('a@gmail.com'));
        $this->assertTrue(BlacklistService::ipBlocked('203.0.113.9'));
        $this->assertFalse(BlacklistService::ipBlocked('198.51.100.1'));

        $this->postJson('/api/v1/passport/comm/sendEmailVerify', ['email' => 'new@mailinator.com'], ['REMOTE_ADDR' => '198.51.100.1'])
            ->assertJsonPath('status', 'fail');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson('/api/v1/passport/comm/sendEmailVerify', ['email' => 'ok@gmail.com'])->assertJsonPath('status', 'fail');

        $user = $this->user(['password' => password_hash('pw-123456', PASSWORD_DEFAULT)]);
        $admin = $this->user(['is_admin' => 1, 'password' => password_hash('pw-123456', PASSWORD_DEFAULT)]);
        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.9');
        [$ok] = app(LoginService::class)->login($user->email, 'pw-123456');
        $this->assertFalse($ok);
        [$ok] = app(LoginService::class)->login($admin->email, 'pw-123456');
        $this->assertTrue($ok);
        $this->assertGreaterThanOrEqual(2, collect(BlacklistService::hits())->last()['ip']);

        // 后台保存时校验格式；一键拉黑会去重
        Sanctum::actingAs($this->user(['is_admin' => 1, 'admin_modules' => json_encode(['users'])]));
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->postJson($this->prefix . '/risk/blacklist/save', ['email_domains' => ['ok.com'], 'ips' => ['1.2.3.4/99'], 'disposable' => false])->assertJsonPath('status', 'fail');
        $this->postJson($this->prefix . '/risk/blacklist/save', ['email_domains' => ['@Bad.com'], 'ips' => ['1.2.3.4', '10.0.0.0/8'], 'disposable' => false])
            ->assertOk()->assertJsonPath('data.email_domains', ['bad.com']);
        $this->postJson($this->prefix . '/risk/blacklist/add', ['type' => 'ip', 'value' => '1.2.3.4'])->assertOk();
        $this->assertSame(['1.2.3.4', '10.0.0.0/8'], BlacklistService::ips());
    }

    public function test_daily_report_counts_and_sends_once_to_dashboard_admins(): void
    {
        Queue::fake();
        $yesterday = strtotime('yesterday') + 3600;
        $buyer = $this->user(['created_at' => $yesterday]);
        foreach ([[Order::TYPE_NEW_PURCHASE, 3000], [Order::TYPE_RENEWAL, 2000], [Order::TYPE_RENEWAL, 0]] as [$type, $amount]) {
            Order::create(['user_id' => $buyer->id, 'plan_id' => 1, 'type' => $type, 'period' => 'monthly', 'trade_no' => uniqid('t', true),
                'total_amount' => $amount, 'status' => Order::STATUS_COMPLETED, 'created_at' => $yesterday, 'updated_at' => $yesterday]);
        }
        $data = DailyReportService::collect();
        $this->assertSame(5000, $data['income']);
        $this->assertSame(2, $data['orders']);
        $this->assertSame(1, $data['renew']['count']);
        $this->assertSame(1, $data['registered']);
        $text = DailyReportService::format($data);
        $this->assertStringContainsString('收入 ¥50.00', $text);
        $this->assertStringContainsString('续费 1 单', $text);

        $this->user(['is_admin' => 1, 'telegram_id' => 111]);
        $this->user(['is_admin' => 1, 'telegram_id' => 222, 'admin_modules' => json_encode(['finance', 'dashboard'])]);
        $this->user(['is_admin' => 1, 'telegram_id' => 333, 'admin_modules' => json_encode(['tickets'])]);
        $this->user(['is_admin' => 1]);
        $this->assertCount(2, DailyReportService::recipients());

        admin_setting(['daily_report_enable' => true, 'daily_report_hour' => (int) date('G'), 'telegram_bot_enable' => 1]);
        $this->assertTrue(DailyReportService::sendIfDue());
        $this->assertFalse(DailyReportService::sendIfDue()); // 同一天只发一次
        Queue::assertPushed(SendTelegramJob::class, 2);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "t2-{$n}@example.com", 'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => sprintf('00000000-0000-0000-0004-%012d', $n), 'token' => md5('t2-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'banned' => 0, 'is_admin' => 0, 'is_staff' => 0, 'plan_id' => null, 'expired_at' => null,
            'remind_expire' => 1, 'remind_traffic' => 1, 'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
