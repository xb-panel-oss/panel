<?php

namespace Tests\Feature\Notice;

use App\Http\Controllers\V1\User\NoticeController as UserNoticeController;
use App\Http\Controllers\V2\Admin\NoticeController as AdminNoticeController;
use App\Http\Requests\Admin\NoticeSave;
use App\Models\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 公告「首次进入首页时弹窗」：后台保存开关，用户端接口单独返回要弹的公告。
 */
class NoticePopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_save_sets_and_keeps_popup_flag(): void
    {
        $this->save(['title' => '维护通知', 'content' => 'x', 'popup' => true]);
        $n = Notice::firstOrFail();
        $this->assertTrue($n->popup);

        // 旧后台不传 popup：不改原值
        $this->save(['id' => $n->id, 'title' => '维护通知2', 'content' => 'x']);
        $this->assertTrue($n->fresh()->popup);

        $this->save(['id' => $n->id, 'title' => '维护通知2', 'content' => 'x', 'popup' => false]);
        $this->assertFalse($n->fresh()->popup);
    }

    public function test_user_fetch_returns_visible_popup_notices_regardless_of_page(): void
    {
        // 弹窗公告排在第 6 位，不在第一页里
        $popup = Notice::create(['title' => '重要', 'content' => 'x', 'show' => 1, 'popup' => 1, 'sort' => 99]);
        for ($i = 0; $i < 5; $i++) {
            Notice::create(['title' => '普通' . $i, 'content' => 'x', 'show' => 1, 'sort' => $i]);
        }
        Notice::create(['title' => '隐藏的', 'content' => 'x', 'show' => 0, 'popup' => 1]);
        Notice::create(['title' => '还没到点', 'content' => 'x', 'show' => 1, 'popup' => 1, 'publish_at' => time() + 3600]);

        $body = json_decode(app(UserNoticeController::class)->fetch(Request::create('/', 'GET'))->getContent(), true);
        $this->assertCount(5, $body['data']);
        $this->assertNotContains('重要', array_column($body['data'], 'title'));
        $this->assertSame([$popup->id], array_column($body['popup'], 'id'));
        $this->assertTrue($body['popup'][0]['popup']);

        $page2 = json_decode(app(UserNoticeController::class)->fetch(Request::create('/', 'GET', ['current' => 2]))->getContent(), true);
        $this->assertSame([], $page2['popup']);
    }

    private function save(array $params): void
    {
        $req = NoticeSave::create('/', 'POST', $params);
        $req->setContainer(app())->setRedirector(app('redirect'));
        $req->validateResolved();
        app(AdminNoticeController::class)->save($req);
    }
}
