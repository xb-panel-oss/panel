<?php

namespace Tests\Feature\Console;

use App\Jobs\SendEmailJob;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * 佣金到账邮件口径：提现关闭时佣金进普通余额，邮件须写账户余额+可抵扣；
 * 提现开启时写佣金余额+后台配置的提现门槛/方式，不能写死。
 */
class CheckCommissionMailTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([SendEmailJob::class]);
        admin_setting(['app_name' => '星屿', 'commission_distribution_enable' => 0]);
    }

    public function test_withdraw_closed_mail_shows_account_balance_and_deduction_note(): void
    {
        admin_setting(['withdraw_close_enable' => 1, 'commission_withdraw_limit' => 50]);
        $inviter = $this->user(['balance' => 1000, 'commission_balance' => 0]);
        $this->commissionOrder($inviter);

        $this->artisan('check:commission')->assertSuccessful();

        $vars = $this->sentVars();
        // 佣金 289 分进普通余额：1000 + 289 = 1289
        $this->assertSame('账户余额', $vars['balance_label']);
        $this->assertSame('12.89', $vars['total_balance']);
        $this->assertStringContainsString('已直接到账您的账户余额', $vars['balance_note']);
        $this->assertStringContainsString('可直接抵扣', $vars['balance_note']);
        $this->assertStringNotContainsString('提现', $vars['balance_note']);
        $this->assertSame(1289, (int) $inviter->fresh()->balance);
    }

    public function test_withdraw_open_mail_shows_commission_balance_and_configured_limit(): void
    {
        admin_setting([
            'withdraw_close_enable' => 0,
            'commission_withdraw_limit' => 50,
            'commission_withdraw_method' => ['支付宝'],
        ]);
        $inviter = $this->user(['balance' => 0, 'commission_balance' => 1000]);
        $this->commissionOrder($inviter);

        $this->artisan('check:commission')->assertSuccessful();

        $vars = $this->sentVars();
        $this->assertSame('佣金余额', $vars['balance_label']);
        $this->assertSame('12.89', $vars['total_balance']);
        $this->assertSame('满 ¥50 即可提现（支付宝）。', $vars['balance_note']);
    }

    private function sentVars(): array
    {
        $pushed = Queue::pushed(SendEmailJob::class);
        $this->assertCount(1, $pushed);
        $params = (fn () => $this->params)->call($pushed->first());
        $this->assertSame('commissionEarned', $params['template_name']);
        return $params['template_value'];
    }

    private function commissionOrder(User $inviter): Order
    {
        $buyer = $this->user(['invite_user_id' => $inviter->id]);
        $n = ++$this->seq;
        return Order::create([
            'user_id' => $buyer->id,
            'invite_user_id' => $inviter->id,
            'plan_id' => 1,
            'period' => 'monthly',
            'trade_no' => 'commission-mail-' . $n,
            'total_amount' => 2888,
            'commission_balance' => 289,
            'commission_status' => 1,
            'status' => Order::STATUS_COMPLETED,
            'type' => Order::TYPE_NEW_PURCHASE,
            'created_at' => time(),
            'updated_at' => time(),
        ]);
    }

    private function user(array $overrides = []): User
    {
        $n = ++$this->seq;
        return User::create(array_merge([
            'email' => "cm-{$n}@example.com", 'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0014-%012d', $n), 'token' => md5('cm-' . $n),
            'balance' => 0, 'commission_balance' => 0, 'transfer_enable' => 0, 'u' => 0, 'd' => 0,
            'created_at' => time(), 'updated_at' => time(),
        ], $overrides));
    }
}
