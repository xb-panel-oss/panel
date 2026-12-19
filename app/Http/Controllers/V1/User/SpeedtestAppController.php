<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SpeedtestAppService;
use App\Services\UserService;
use Illuminate\Http\Request;

/**
 * 测速客户端：已登录用户用自己套餐里的节点测速。
 */
class SpeedtestAppController extends Controller
{
    public function nodes(Request $request, SpeedtestAppService $service)
    {
        if (!SpeedtestAppService::settings()['enable']) {
            return $this->fail([403, '测速客户端暂未开放']);
        }
        $user = User::findOrFail($request->user()->id);
        if (!(new UserService())->isAvailable($user)) {
            return $this->success(['source' => 'user', 'need_plan' => true, 'nodes' => [], 'proxies' => []]);
        }
        return $this->success(['source' => 'user', 'need_plan' => false] + $service->nodesFor($user, false));
    }
}
