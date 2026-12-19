<?php

namespace App\Console\Commands;

use App\Services\InviteRewardService;
use Illuminate\Console\Command;

class ExpireInviteRewards extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'invite-reward:expire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '将过期的未使用邀请奖励标记为已过期';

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
     */
    public function handle(): int
    {
        $count = app(InviteRewardService::class)->expireOverdue();
        $this->info("Expired {$count} invite reward(s).");
        return 0;
    }
}
