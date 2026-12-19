<?php

namespace App\Console\Commands;

use App\Jobs\SendEmailJob;
use App\Models\BalanceLog;
use App\Models\CommissionLog;
use App\Services\BalanceLogService;
use Illuminate\Console\Command;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CheckCommission extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'check:commission';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '返佣服务';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $this->autoCheck();
        $this->autoPayCommission();
    }

    public function autoCheck()
    {
        if ((int)admin_setting('commission_auto_check_enable', 1)) {
            Order::where('commission_status', 0)
                ->where('invite_user_id', '!=', NULL)
                ->where('status', 3)
                ->where('updated_at', '<=', strtotime('-3 day', time()))
                ->update([
                    'commission_status' => 1
                ]);
        }
    }

    public function autoPayCommission()
    {
        $orders = Order::where('commission_status', 1)
            ->where('invite_user_id', '!=', NULL)
            ->get();
        foreach ($orders as $order) {
            try{
                DB::beginTransaction();
                if (!$this->payHandle($order->invite_user_id, $order)) {
                    DB::rollBack();
                    continue;
                }
                $order->commission_status = 2;
                if (!$order->save()) {
                    DB::rollBack();
                    continue;
                }
                DB::commit();
            } catch (\Exception $e){
                DB::rollBack();
                throw $e;
            }
        }
    }

    public function payHandle($inviteUserId, Order $order)
    {
        $level = 3;
        if ((int)admin_setting('commission_distribution_enable', 0)) {
            $commissionShareLevels = [
                0 => (int)admin_setting('commission_distribution_l1'),
                1 => (int)admin_setting('commission_distribution_l2'),
                2 => (int)admin_setting('commission_distribution_l3')
            ];
        } else {
            $commissionShareLevels = [
                0 => 100
            ];
        }
        for ($l = 0; $l < $level; $l++) {
            $inviter = User::find($inviteUserId);
            if (!$inviter) continue;
            if (!isset($commissionShareLevels[$l])) continue;
            $commissionBalance = $order->commission_balance * ($commissionShareLevels[$l] / 100);
            if (!$commissionBalance) continue;
            if ((int)admin_setting('withdraw_close_enable', 0)) {
                BalanceLogService::with(
                    ['type' => BalanceLog::TYPE_COMMISSION, 'trade_no' => $order->trade_no, 'remark' => '邀请佣金（已关闭提现，直接入余额）'],
                    fn () => $inviter->increment('balance', $commissionBalance)
                );
            } else {
                $inviter->increment('commission_balance', $commissionBalance);
            }
            if (!$inviter->save()) {
                DB::rollBack();
                return false;
            }
            CommissionLog::create([
                'invite_user_id' => $inviteUserId,
                'user_id' => $order->user_id,
                'trade_no' => $order->trade_no,
                'order_amount' => $order->total_amount,
                'get_amount' => $commissionBalance
            ]);
            // 佣金到账邮件提醒
            try {
                $invitedUser = User::find($order->user_id);
                SendEmailJob::dispatch([
                    'email' => $inviter->email,
                    'subject' => admin_setting('app_name', 'XBoard') . ' - 您获得了一笔邀请佣金',
                    'template_name' => 'commissionEarned',
                    'template_value' => [
                        'name' => admin_setting('app_name', 'XBoard'),
                        'amount' => number_format($commissionBalance / 100, 2),
                        // 只给邀请人看打码后的邮箱，与“我的奖励”页面一致
                        'invited_email' => $invitedUser ? \App\Services\InviteRewardService::maskEmail($invitedUser->email) : '',
                        'order_amount' => number_format($order->total_amount / 100, 2),
                        'total_balance' => number_format($inviter->commission_balance / 100, 2),
                    ],
                ]);
            } catch (\Exception $e) {
                \Log::error('commission email failed: ' . $e->getMessage());
            }
            $inviteUserId = $inviter->invite_user_id;
            // update order actual commission balance
            $order->actual_commission_balance = $order->actual_commission_balance + $commissionBalance;
        }
        return true;
    }

}
