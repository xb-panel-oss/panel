<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CampaignService;
use Illuminate\Http\Request;

/**
 * 节日活动专属页（#/campaign）：活动配置、闪购场次、Telegram 任务进度；领 Telegram 任务的翻牌次数。
 */
class CampaignController extends Controller
{
    public function __construct(private CampaignService $service)
    {
    }

    public function fetch(Request $request)
    {
        /** @var User $user */
        $user = $request->user();
        return $this->success($this->service->statusFor($user));
    }

    public function telegramReward(Request $request)
    {
        /** @var User $user */
        $user = User::findOrFail($request->user()->id);
        return $this->success($this->service->claimTelegramReward($user));
    }
}
