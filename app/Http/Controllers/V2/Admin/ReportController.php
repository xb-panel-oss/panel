<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DailyReportService;
use Illuminate\Http\Request;

/**
 * Telegram 每日经营日报设置（仅超级管理员）。
 */
class ReportController extends Controller
{
    public function config(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        return $this->success([
            'enable' => DailyReportService::enabled(),
            'hour' => DailyReportService::hour(),
            'telegram_enabled' => (bool) admin_setting('telegram_bot_enable', 0),
            'self_bound' => (bool) $user->telegram_id,
            'recipients' => DailyReportService::recipients()->map(fn (User $u) => $u->email)->values(),
            'preview' => DailyReportService::format(DailyReportService::collect()),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function save(Request $request)
    {
        $request->validate(['enable' => 'required|boolean', 'hour' => 'required|integer|min:0|max:23']);
        admin_setting([
            'daily_report_enable' => $request->boolean('enable'),
            'daily_report_hour' => (int) $request->input('hour'),
        ]);
        return $this->config($request);
    }

    /** 立即把昨天的日报发给自己，用来确认 Telegram 能收到 */
    public function test(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        if (!(bool) admin_setting('telegram_bot_enable', 0)) {
            return $this->fail([400, '还没有在系统配置里开启 Telegram 机器人']);
        }
        if (!$user->telegram_id) {
            return $this->fail([400, '你的账号还没有绑定 Telegram，请先在用户端绑定']);
        }
        DailyReportService::send(null, $user->id);
        return $this->success(true);
    }
}
