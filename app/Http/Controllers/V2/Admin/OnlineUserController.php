<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Services\OnlineUserService;
use Illuminate\Http\Request;

/**
 * 节点管理页的「在线用户」：在线名单、所用节点、今天/近 3 天/近 7 天流量、使用时段。
 */
class OnlineUserController extends Controller
{
    public function fetch(Request $request, OnlineUserService $service)
    {
        $request->validate([
            'server_id' => 'nullable|integer|min:1',
            'keyword' => 'nullable|string|max:100',
        ]);
        $serverId = $request->input('server_id');
        return $this->success($service->onlineList($serverId ? (int) $serverId : null, (string) $request->input('keyword', '')));
    }

    public function detail(Request $request, OnlineUserService $service)
    {
        $request->validate(['user_id' => 'required|integer|min:1']);
        return $this->success($service->userDetail((int) $request->input('user_id')));
    }
}
