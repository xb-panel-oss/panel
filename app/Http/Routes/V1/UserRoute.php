<?php
namespace App\Http\Routes\V1;

use App\Http\Controllers\V1\User\ActivityController;
use App\Http\Controllers\V1\User\CampaignController;
use App\Http\Controllers\V1\User\CapacityController;
use App\Http\Controllers\V1\User\CheckinController;
use App\Http\Controllers\V1\User\RechargeController;
use App\Http\Controllers\V1\User\LotteryController;
use App\Http\Controllers\V1\User\CommController;
use App\Http\Controllers\V1\User\CouponController;
use App\Http\Controllers\V1\User\GiftCardController;
use App\Http\Controllers\V1\User\InviteController;
use App\Http\Controllers\V1\User\InviteRewardController;
use App\Http\Controllers\V1\User\KnowledgeController;
use App\Http\Controllers\V1\User\SpeedtestAppController;
use App\Http\Controllers\V1\User\NoticeController;
use App\Http\Controllers\V1\User\OrderController;
use App\Http\Controllers\V1\User\PlanController;
use App\Http\Controllers\V1\User\ServerController;
use App\Http\Controllers\V1\User\StatController;
use App\Http\Controllers\V1\User\TelegramController;
use App\Http\Controllers\V1\User\TicketController;
use App\Http\Controllers\V1\User\TrafficPackController;
use App\Http\Controllers\V1\User\UserController;
use App\Http\Controllers\V1\Passport\SsoController;
use Illuminate\Contracts\Routing\Registrar;

class UserRoute
{
    public function map(Registrar $router)
    {
        $router->group([
            'prefix' => 'user',
            'middleware' => 'user'
        ], function ($router) {
            // User
            $router->get('/resetSecurity', [UserController::class, 'resetSecurity']);
            $router->get('/info', [UserController::class, 'info']);
            $router->post('/changePassword', [UserController::class, 'changePassword']);
            $router->post('/update', [UserController::class, 'update']);
            $router->get('/getSubscribe', [UserController::class, 'getSubscribe']);
            $router->get('/getStat', [UserController::class, 'getStat']);
            $router->get('/checkLogin', [UserController::class, 'checkLogin']);
            $router->get('/sso/aiUrl', [SsoController::class, 'aiUrl']);
            $router->get('/sso/apiUrl', [SsoController::class, 'apiUrl']);
            $router->post('/transfer', [UserController::class, 'transfer']);
            $router->post('/getQuickLoginUrl', [UserController::class, 'getQuickLoginUrl']);
            $router->get('/getActiveSession', [UserController::class, 'getActiveSession']);
            $router->get('/speedNotice', [UserController::class, 'speedNotice']);
            $router->get('/shareNotice', [UserController::class, 'shareNotice']);
            $router->post('/removeActiveSession', [UserController::class, 'removeActiveSession']);
            $router->post('/removeOtherSessions', [UserController::class, 'removeOtherSessions']);
            // Order
            $router->post('/order/save', [OrderController::class, 'save']);
            $router->post('/order/preview', [OrderController::class, 'preview']);
            $router->post('/order/checkout', [OrderController::class, 'checkout']);
            $router->get('/order/check', [OrderController::class, 'check']);
            $router->get('/order/detail', [OrderController::class, 'detail']);
            $router->get('/order/fetch', [OrderController::class, 'fetch']);
            $router->get('/order/getPaymentMethod', [OrderController::class, 'getPaymentMethod']);
            $router->post('/order/cancel', [OrderController::class, 'cancel']);
            // Plan
            $router->get('/plan/fetch', [PlanController::class, 'fetch']);
            // Invite
            $router->get('/invite/save', [InviteController::class, 'save']);
            $router->get('/invite/fetch', [InviteController::class, 'fetch']);
            $router->get('/invite/details', [InviteController::class, 'details']);
            $router->get('/invite/coupon', [InviteController::class, 'coupon']);
            // Invite rewards: reset cards & traffic top-up packs
            $router->get('/invite/rewards', [InviteRewardController::class, 'fetch']);
            $router->post('/invite/rewards/use-reset', [InviteRewardController::class, 'useReset']);
            $router->post('/invite/rewards/use-topup', [InviteRewardController::class, 'useTopup']);
            // Notice
            $router->get('/notice/fetch', [NoticeController::class, 'fetch']);
            // 活动
            $router->get('/activity/fetch', [ActivityController::class, 'fetch']);
            $router->post('/activity/track', [ActivityController::class, 'track']);
            $router->get('/campaign/fetch', [CampaignController::class, 'fetch']);
            $router->post('/campaign/telegramReward', [CampaignController::class, 'telegramReward']);
            // 流量加油包
            $router->get('/traffic-pack/fetch', [TrafficPackController::class, 'fetch']);
            $router->post('/traffic-pack/save', [TrafficPackController::class, 'save']);
            $router->get('/recharge/config', [RechargeController::class, 'config']);
            $router->post('/recharge/save', [RechargeController::class, 'save']);
            $router->post('/recharge/checkout', [RechargeController::class, 'checkout']);
            $router->get('/recharge/check', [RechargeController::class, 'check']);
            $router->get('/recharge/fetch', [RechargeController::class, 'fetch']);
            $router->get('/checkin/status', [CheckinController::class, 'status']);
            $router->post('/checkin', [CheckinController::class, 'checkin']);
            $router->get('/lottery/status', [LotteryController::class, 'status']);
            $router->post('/lottery/draw', [LotteryController::class, 'draw']);
            $router->get('/lottery/records', [LotteryController::class, 'records']);
            // Ticket
            $router->post('/ticket/reply', [TicketController::class, 'reply']);
            $router->post('/ticket/close', [TicketController::class, 'close']);
            $router->post('/ticket/save', [TicketController::class, 'save']);
            $router->get('/ticket/fetch', [TicketController::class, 'fetch']);
            $router->post('/ticket/withdraw', [TicketController::class, 'withdraw']);
            // Server
            $router->get('/server/fetch', [ServerController::class, 'fetch']);
            // 测速客户端：用自己套餐里的节点测速
            $router->get('/speedtest/nodes', [SpeedtestAppController::class, 'nodes'])->middleware('throttle:20,1');
            // Coupon
            $router->post('/coupon/check', [CouponController::class, 'check']);
            // Gift Card
            $router->post('/gift-card/check', [GiftCardController::class, 'check']);
            $router->post('/gift-card/redeem', [GiftCardController::class, 'redeem']);
            $router->get('/gift-card/history', [GiftCardController::class, 'history']);
            $router->get('/gift-card/detail', [GiftCardController::class, 'detail']);
            $router->get('/gift-card/types', [GiftCardController::class, 'types']);
            // Telegram
            $router->get('/telegram/getBotInfo', [TelegramController::class, 'getBotInfo']);
            $router->get('/telegram/couponPromo', [TelegramController::class, 'couponPromo']);
            // Comm
            $router->get('/comm/config', [CommController::class, 'config']);
            // 用户规模（带「满员时能不能开通新订阅」）
            $router->get('/capacity', [CapacityController::class, 'fetch']);
            $router->Post('/comm/getStripePublicKey', [CommController::class, 'getStripePublicKey']);
            // Knowledge
            $router->get('/knowledge/fetch', [KnowledgeController::class, 'fetch']);
            $router->get('/knowledge/getCategory', [KnowledgeController::class, 'getCategory']);
            // Stat
            $router->get('/stat/getTrafficLog', [StatController::class, 'getTrafficLog']);
        });
    }
}
