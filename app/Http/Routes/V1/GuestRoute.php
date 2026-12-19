<?php
namespace App\Http\Routes\V1;

use App\Http\Controllers\V1\Guest\CapacityController;
use App\Http\Controllers\V1\Guest\CommController;
use App\Http\Controllers\V1\Guest\PaymentController;
use App\Http\Controllers\V1\Guest\PlanController;
use App\Http\Controllers\V1\Guest\SpeedtestAppController;
use App\Http\Controllers\V1\Guest\TelegramController;
use Illuminate\Contracts\Routing\Registrar;

class GuestRoute
{
    public function map(Registrar $router)
    {
        $router->group([
            'prefix' => 'guest'
        ], function ($router) {
            // Plan
            $router->get('/plan/fetch', [PlanController::class, 'fetch']);
            // Telegram
            $router->post('/telegram/webhook', [TelegramController::class, 'webhook']);
            // Payment
            $router->match(['get', 'post'], '/payment/notify/{method}/{uuid}', [PaymentController::class, 'notify']);
            // Comm
            $router->get('/comm/config', [CommController::class, 'config']);
            // 用户规模：付费用户数和名额（访客可看）
            $router->get('/capacity', [CapacityController::class, 'fetch'])->middleware('throttle:60,1');
            // 测速客户端：启动配置、测速专用通道节点
            $router->get('/speedtest/config', [SpeedtestAppController::class, 'config'])->middleware('throttle:60,1');
            $router->get('/speedtest/nodes', [SpeedtestAppController::class, 'nodes'])->middleware('throttle:20,1');
        });
    }
}
