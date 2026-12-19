<?php

namespace Tests\Feature\Jobs;

use App\Jobs\TrafficFetchJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class TrafficFetchJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_update_applies_rate_and_marks_pending_check(): void
    {
        Redis::del('traffic:pending_check');
        $a = $this->makeUser('a@example.com', 100, 200);
        $b = $this->makeUser('b@example.com', 0, 0);
        $c = $this->makeUser('c@example.com', 5, 5);

        (new TrafficFetchJob(['id' => 1, 'rate' => 1.5], [
            $a->id => [10, 20],
            $b->id => [1, 3],
        ], 'vmess', time()))->handle();

        $a->refresh();
        $b->refresh();
        $c->refresh();
        $this->assertSame(115, (int) $a->u);
        $this->assertSame(230, (int) $a->d);
        $this->assertSame(2, (int) $b->u); // 1.5 四舍五入
        $this->assertSame(5, (int) $b->d); // 4.5 四舍五入
        $this->assertGreaterThan(0, (int) $a->t);
        $this->assertSame(5, (int) $c->u, '不在本批的用户不受影响');

        $pending = array_map('intval', Redis::smembers('traffic:pending_check'));
        sort($pending);
        $this->assertSame([$a->id, $b->id], $pending);
        Redis::del('traffic:pending_check');
    }

    private function makeUser(string $email, int $u, int $d): User
    {
        return User::create([
            'email' => $email,
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => md5($email),
            'token' => md5('t' . $email),
            'u' => $u,
            'd' => $d,
            'transfer_enable' => 1073741824,
        ]);
    }
}
