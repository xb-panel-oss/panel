<?php
namespace App\Http\Routes\V1;

use App\Http\Controllers\V1\Internal\XingyuBridgeController;
use Illuminate\Contracts\Routing\Registrar;

/** 内部接口：仅星屿 API（台湾机 sub2api）服务间调用，IP 白名单+HMAC 签名在控制器内校验。 */
class InternalRoute
{
    public function map(Registrar $router)
    {
        $router->group([
            'prefix' => 'internal'
        ], function ($router) {
            $router->post('/xingyu-api/verify-password', [XingyuBridgeController::class, 'verifyPassword'])
                ->middleware('throttle:60,1');
        });
    }
}
