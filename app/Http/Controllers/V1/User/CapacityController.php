<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CapacityService;
use Illuminate\Http\Request;

/** 用户规模（登录后）：在访客数据上加「我是不是老用户、满员时能不能开通新订阅」 */
class CapacityController extends Controller
{
    public function fetch(Request $request)
    {
        $data = CapacityService::publicStatus();
        if (!empty($data['enable'])) {
            $user = User::find($request->user()->id);
            $data['returning'] = $user ? CapacityService::isReturningUser($user) : false;
            $data['new_buy_blocked'] = $user ? CapacityService::newBuyerBlockReason($user) !== null : false;
        }
        return $this->success($data);
    }
}
