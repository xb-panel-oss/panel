<?php

namespace Tests\Feature\Jobs;

use App\Jobs\StatUserJob;
use App\Models\StatUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatJobAtomicityTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_batch_rolls_back_so_retry_does_not_double_count(): void
    {
        $server = ['id' => 1, 'rate' => 1];
        $data = [1 => [100, 200], 2 => [300, 400], 3 => [500, 600]];

        $failing = new class($server, $data, 'vmess') extends StatUserJob {
            public int $calls = 0;
            protected function processUserStat(int $uid, array $v, int $recordAt): void
            {
                parent::processUserStat($uid, $v, $recordAt);
                if (++$this->calls === 2) {
                    throw new \RuntimeException('模拟中途失败');
                }
            }
        };

        try {
            $failing->handle();
            $this->fail('应当抛出异常');
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, StatUser::count(), '失败时应整体回滚');

        // 模拟队列重试成功：每个用户只记一次
        (new StatUserJob($server, $data, 'vmess'))->handle();
        $this->assertSame(3, StatUser::count());
        $this->assertSame(100, (int) StatUser::where('user_id', 1)->value('u'));
        $this->assertSame(600, (int) StatUser::where('user_id', 3)->value('d'));
    }
}
