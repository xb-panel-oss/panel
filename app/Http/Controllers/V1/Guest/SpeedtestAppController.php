<?php

namespace App\Http\Controllers\V1\Guest;

use App\Http\Controllers\Controller;
use App\Services\SpeedtestAppService;

/**
 * 测速客户端的公开接口：启动配置、测速专用通道的节点。
 */
class SpeedtestAppController extends Controller
{
    public function config(SpeedtestAppService $service)
    {
        return $this->success($service->publicConfig());
    }

    public function nodes(SpeedtestAppService $service)
    {
        $config = $service->publicConfig();
        if (!$config['enable'] || !$config['probe']) {
            return $this->fail([403, '测速专用通道未开启，请登录后测速']);
        }
        $user = $service->probeUser();
        if ($reason = $service->prepareProbeUser($user)) {
            return $this->fail([503, $reason]);
        }
        return $this->success(['source' => 'probe'] + $service->nodesFor($user, true));
    }
}
