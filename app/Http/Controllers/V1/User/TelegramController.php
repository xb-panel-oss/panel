<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TelegramCouponService;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class TelegramController extends Controller
{
    public function getBotInfo()
    {
        $telegramService = new TelegramService();
        $response = $telegramService->getMe();
        $data = [
            'username' => $response->result->username
        ];
        return $this->success($data);
    }

    /**
     * 首页「加入 Telegram 领专属优惠码」模块：开关、频道/群链接、是否已绑定、已领的码。
     */
    public function couponPromo(Request $request)
    {
        $promo = TelegramCouponService::fromPlugin();
        if (!$promo->enabled()) {
            return $this->success(['enable' => false]);
        }
        return $this->success($promo->statusFor($request->user()));
    }

    public function unbind(Request $request)
    {
        $user = User::where('user_id', $request->user()->id)->first();
    }
}
