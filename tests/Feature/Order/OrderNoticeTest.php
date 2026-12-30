<?php

namespace Tests\Feature\Order;

use App\Http\Controllers\V1\User\CommController;
use App\Http\Controllers\V2\Admin\ConfigController;
use App\Http\Requests\Admin\ConfigSave;
use App\Support\OrderNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OrderNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // admin_setting 走 Redis，先清掉上一个用例留下的值
        admin_setting([OrderNotice::SETTING_ENABLE => 1, OrderNotice::SETTING_TEXT => '']);
    }

    private function userNotice(): ?string
    {
        return app(CommController::class)->config()->getData(true)['data']['order_notice'];
    }

    public function test_default_notice_is_on_and_shown_in_admin(): void
    {
        $this->assertSame(OrderNotice::DEFAULT_TEXT, $this->userNotice());

        $site = app(ConfigController::class)->fetch(new Request(['key' => 'site']))->getData(true)['data']['site'];
        $this->assertTrue($site['order_notice_enable']);
        $this->assertSame(OrderNotice::DEFAULT_TEXT, $site['order_notice_text']);
    }

    public function test_default_notice_and_welcome_mail_warn_prohibited_behavior(): void
    {
        foreach (['BT/PT', '共享或转售', '滥用', '首次发现', '再次发现', '取消订阅且不予退款'] as $keyword) {
            $this->assertStringContainsString($keyword, OrderNotice::DEFAULT_TEXT);
        }

        $welcome = file_get_contents(resource_path('views/mail/default/welcomeFirstOrder.blade.php'));
        foreach (['禁止行为提醒', 'BT/PT', '共享或转售', '滥用', '首次发现', '再次发现', '取消订阅且不予退款'] as $keyword) {
            $this->assertStringContainsString($keyword, $welcome);
        }
    }

    public function test_custom_text_and_switch(): void
    {
        admin_setting([OrderNotice::SETTING_TEXT => "自定义：内容\n第二条"]);
        $this->assertSame("自定义：内容\n第二条", $this->userNotice());

        admin_setting([OrderNotice::SETTING_ENABLE => false]);
        $this->assertNull($this->userNotice());
    }

    public function test_text_length_is_limited(): void
    {
        $rules = ['order_notice_text' => ConfigSave::RULES['order_notice_text']];
        $this->assertTrue(Validator::make(['order_notice_text' => null], $rules)->passes());
        $this->assertTrue(Validator::make(['order_notice_text' => str_repeat('长', 2001)], $rules)->fails());
    }
}
