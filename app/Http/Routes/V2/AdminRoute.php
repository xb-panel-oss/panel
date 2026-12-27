<?php
namespace App\Http\Routes\V2;

use App\Http\Controllers\V2\Admin\ConfigController;
use App\Http\Controllers\V2\Admin\MailTemplateController;
use App\Http\Controllers\V2\Admin\PlanController;
use App\Http\Controllers\V2\Admin\Server\GroupController;
use App\Http\Controllers\V2\Admin\Server\RouteController;
use App\Http\Controllers\V2\Admin\Server\ManageController;
use App\Http\Controllers\V2\Admin\Server\MachineController;
use App\Http\Controllers\V2\Admin\OrderController;
use App\Http\Controllers\V2\Admin\UserController;
use App\Http\Controllers\V2\Admin\StatController;
use App\Http\Controllers\V2\Admin\AnalyticsController;
use App\Http\Controllers\V2\Admin\RiskController;
use App\Http\Controllers\V2\Admin\CommissionController;
use App\Http\Controllers\V2\Admin\ServerTrendController;
use App\Http\Controllers\V2\Admin\OnlineUserController;
use App\Http\Controllers\V2\Admin\MailLogController;
use App\Http\Controllers\V2\Admin\MailScheduleController;
use App\Http\Controllers\V2\Admin\ActivityController;
use App\Http\Controllers\V2\Admin\CampaignController;
use App\Http\Controllers\V2\Admin\CheckinController;
use App\Http\Controllers\V2\Admin\RechargeController;
use App\Http\Controllers\V2\Admin\TrafficPackController;
use App\Http\Controllers\V2\Admin\CapacityController;
use App\Http\Controllers\V2\Admin\LotteryController;
use App\Http\Controllers\V2\Admin\MarketingController;
use App\Http\Controllers\V2\Admin\AlertController;
use App\Http\Controllers\V2\Admin\VpsAssetController;
use App\Http\Controllers\V2\Admin\SecurityController;
use App\Http\Controllers\V2\Admin\AdminController;
use App\Http\Controllers\V2\Admin\ReportController;
use App\Http\Controllers\V2\Admin\BackupController;
use App\Http\Controllers\V2\Admin\ShareGuardController;
use App\Http\Controllers\V2\Admin\SpeedLimitController;
use App\Http\Controllers\V2\Admin\SpeedtestAppController;
use App\Http\Controllers\V2\Admin\BalanceLogController;
use App\Http\Controllers\V2\Admin\NoticeController;
use App\Http\Controllers\V2\Admin\TicketController;
use App\Http\Controllers\V2\Admin\CouponController;
use App\Http\Controllers\V2\Admin\GiftCardController;
use App\Http\Controllers\V2\Admin\KnowledgeController;
use App\Http\Controllers\V2\Admin\PaymentController;
use App\Http\Controllers\V2\Admin\SystemController;
use App\Http\Controllers\V2\Admin\ThemeController;
use App\Http\Controllers\V2\Admin\TrafficResetController;
use App\Http\Controllers\V2\Admin\InviteRewardController;
use Illuminate\Contracts\Routing\Registrar;

class AdminRoute
{
    public function map(Registrar $router)
    {
        $router->group([
            'prefix' => admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key')))),
            'middleware' => ['admin', 'log'],
        ], function ($router) {
            // Config
            $router->group([
                'prefix' => 'config'
            ], function ($router) {
                $router->get('/fetch', [ConfigController::class, 'fetch']);
                $router->post('/save', [ConfigController::class, 'save']);
                $router->get('/getEmailTemplate', [ConfigController::class, 'getEmailTemplate']);
                $router->get('/getThemeTemplate', [ConfigController::class, 'getThemeTemplate']);
                $router->post('/setTelegramWebhook', [ConfigController::class, 'setTelegramWebhook']);
                $router->post('/testSendMail', [ConfigController::class, 'testSendMail']);
            });

            // Mail Templates
            $router->group([
                'prefix' => 'mail/template'
            ], function ($router) {
                $router->get('/list', [MailTemplateController::class, 'list']);
                $router->get('/get', [MailTemplateController::class, 'get']);
                $router->post('/save', [MailTemplateController::class, 'save']);
                $router->post('/reset', [MailTemplateController::class, 'reset']);
                $router->post('/test', [MailTemplateController::class, 'test']);
                $router->get('/trial-upgrade', [MailTemplateController::class, 'trialUpgradeConfig']);
                $router->post('/trial-upgrade', [MailTemplateController::class, 'saveTrialUpgradeConfig']);
            });

            // Plan
            $router->group([
                'prefix' => 'plan'
            ], function ($router) {
                $router->get('/fetch', [PlanController::class, 'fetch']);
                $router->post('/save', [PlanController::class, 'save']);
                $router->post('/drop', [PlanController::class, 'drop']);
                $router->post('/update', [PlanController::class, 'update']);
                $router->post('/sort', [PlanController::class, 'sort']);
            });

            // Server
            $router->group([
                'prefix' => 'server/group'
            ], function ($router) {
                $router->get('/fetch', [GroupController::class, 'fetch']);
                $router->post('/save', [GroupController::class, 'save']);
                $router->post('/drop', [GroupController::class, 'drop']);
            });
            $router->group([
                'prefix' => 'server/route'
            ], function ($router) {
                $router->get('/fetch', [RouteController::class, 'fetch']);
                $router->post('/save', [RouteController::class, 'save']);
                $router->post('/drop', [RouteController::class, 'drop']);
            });
            // 节点管理接口
            $router->group([
                'prefix' => 'server/manage'
            ], function ($router) {
                $router->get('/getNodes', [ManageController::class, 'getNodes']);
                $router->post('/update', [ManageController::class, 'update']);
                $router->post('/save', [ManageController::class, 'save']);
                $router->post('/drop', [ManageController::class, 'drop']);
                $router->post('/copy', [ManageController::class, 'copy']);
                $router->post('/sort', [ManageController::class, 'sort']);
                $router->post('/batchDelete', [ManageController::class, 'batchDelete']);
                $router->post('/batchUpdate', [ManageController::class, 'batchUpdate']);
                $router->post('/resetTraffic', [ManageController::class, 'resetTraffic']);
                $router->post('/batchResetTraffic', [ManageController::class, 'batchResetTraffic']);
                $router->get('/generateEchKey', [ManageController::class, 'generateEchKey']);
            });

            // 机器管理接口
            $router->group([
                'prefix' => 'server/machine'
            ], function ($router) {
                $router->get('/fetch', [MachineController::class, 'fetch']);
                $router->post('/save', [MachineController::class, 'save']);
                $router->post('/drop', [MachineController::class, 'drop']);
                $router->post('/resetToken', [MachineController::class, 'resetToken']);
                $router->get('/getToken', [MachineController::class, 'getToken']);
                $router->get('/installCommand', [MachineController::class, 'installCommand']);
                $router->get('/nodes', [MachineController::class, 'nodes']);
                $router->get('/history', [MachineController::class, 'history']);
            });

            // Order
            $router->group([
                'prefix' => 'order'
            ], function ($router) {
                $router->any('/fetch', [OrderController::class, 'fetch']);
                $router->post('/update', [OrderController::class, 'update']);
                $router->post('/assign', [OrderController::class, 'assign']);
                $router->post('/paid', [OrderController::class, 'paid']);
                $router->post('/cancel', [OrderController::class, 'cancel']);
                $router->post('/detail', [OrderController::class, 'detail']);
            });

            // User
            $router->group([
                'prefix' => 'user'
            ], function ($router) {
                $router->any('/fetch', [UserController::class, 'fetch']);
                $router->post('/update', [UserController::class, 'update']);
                $router->get('/getUserInfoById', [UserController::class, 'getUserInfoById']);
                $router->get('/timeline', [UserController::class, 'timeline']);
                $router->get('/subscribeLog', [UserController::class, 'subscribeLog']);
                $router->get('/nodeConnectionLog', [UserController::class, 'nodeConnectionLog']);
                $router->get('/balanceLog', [UserController::class, 'balanceLog']);
                $router->get('/loginLog', [UserController::class, 'loginLog']);
                $router->post('/generate', [UserController::class, 'generate']);
                $router->post('/dumpCSV', [UserController::class, 'dumpCSV']);
                $router->post('/sendMail', [UserController::class, 'sendMail']);
                $router->post('/ban', [UserController::class, 'ban']);
                $router->post('/batchUpdate', [UserController::class, 'batchUpdate']);
                $router->get('/tags', [UserController::class, 'tags']);
                $router->post('/tag/set', [UserController::class, 'setTags']);
                $router->post('/tag/batch', [UserController::class, 'batchTag']);
                $router->post('/tag/manage', [UserController::class, 'manageTag']);
                $router->post('/resetSecret', [UserController::class, 'resetSecret']);
                $router->post('/setInviteUser', [UserController::class, 'setInviteUser']);
                $router->post('/destroy', [UserController::class, 'destroy']);
            });

            // Stat
            $router->group([
                'prefix' => 'stat'
            ], function ($router) {
                $router->get('/getOverride', [StatController::class, 'getOverride']);
                $router->get('/getStats', [StatController::class, 'getStats']);
                $router->get('/getServerLastRank', [StatController::class, 'getServerLastRank']);
                $router->get('/getServerYesterdayRank', [StatController::class, 'getServerYesterdayRank']);
                $router->get('/getOrder', [StatController::class, 'getOrder']);
                $router->any('/getStatUser', [StatController::class, 'getStatUser']);
                $router->get('/getRanking', [StatController::class, 'getRanking']);
                $router->get('/getStatRecord', [StatController::class, 'getStatRecord']);
                $router->get('/getTrafficRank', [StatController::class, 'getTrafficRank']);
                $router->get('/getScreen', [StatController::class, 'getScreen']);
            });

            // 经营分析
            $router->group([
                'prefix' => 'analytics'
            ], function ($router) {
                $router->get('/overview', [AnalyticsController::class, 'overview']);
                $router->get('/retention', [AnalyticsController::class, 'retention']);
                $router->get('/funnel', [AnalyticsController::class, 'funnel']);
                $router->get('/churn', [AnalyticsController::class, 'churn']);
            });

            // 异常用户
            $router->group([
                'prefix' => 'risk'
            ], function ($router) {
                $router->get('/shared', [RiskController::class, 'shared']);
                $router->get('/traffic', [RiskController::class, 'traffic']);
                $router->get('/invite', [RiskController::class, 'invite']);
                $router->get('/register-ip', [RiskController::class, 'registerIp']);
                $router->get('/subscribe', [RiskController::class, 'subscribe']);
                $router->get('/blacklist', [RiskController::class, 'blacklist']);
                $router->post('/blacklist/save', [RiskController::class, 'saveBlacklist']);
                $router->post('/blacklist/add', [RiskController::class, 'addBlacklist']);
                // 防共享
                $router->get('/share/overview', [ShareGuardController::class, 'overview']);
                $router->get('/share/events', [ShareGuardController::class, 'events']);
                $router->post('/share/settings', [ShareGuardController::class, 'saveSettings']);
                $router->post('/share/handle', [ShareGuardController::class, 'handle']);
                $router->post('/share/ignore', [ShareGuardController::class, 'ignore']);
            });

            // 佣金管理
            $router->group([
                'prefix' => 'commission'
            ], function ($router) {
                $router->get('/logs', [CommissionController::class, 'logs']);
                $router->get('/stats', [CommissionController::class, 'stats']);
                $router->get('/pending', [CommissionController::class, 'pending']);
                $router->post('/batchUpdate', [CommissionController::class, 'batchUpdate']);
            });

            // 节点趋势、邮件记录、告警中心
            $router->get('/server/trend/overview', [ServerTrendController::class, 'overview']);
            $router->get('/server/online/users', [OnlineUserController::class, 'fetch']);
            $router->get('/server/online/user', [OnlineUserController::class, 'detail']);
            $router->get('/mail/log/fetch', [MailLogController::class, 'fetch']);
            $router->get('/mail/log/stats', [MailLogController::class, 'stats']);
            $router->get('/mail/schedule/fetch', [MailScheduleController::class, 'fetch']);
            $router->post('/mail/schedule/cancel', [MailScheduleController::class, 'cancel']);
            $router->get('/analytics/monthly', [AnalyticsController::class, 'monthly']);
            $router->get('/alert/fetch', [AlertController::class, 'fetch']);

            // 账号安全：两步验证、后台 IP 白名单、登录记录
            $router->group([
                'prefix' => 'security'
            ], function ($router) {
                $router->get('/me', [SecurityController::class, 'me']);
                $router->get('/2fa/status', [SecurityController::class, 'status']);
                $router->post('/2fa/setup', [SecurityController::class, 'setup']);
                $router->post('/2fa/enable', [SecurityController::class, 'enable']);
                $router->post('/2fa/disable', [SecurityController::class, 'disable']);
                $router->post('/2fa/verify', [SecurityController::class, 'verify']);
                $router->get('/settings', [SecurityController::class, 'settings']);
                $router->post('/settings/save', [SecurityController::class, 'saveSettings']);
                $router->get('/login-log', [SecurityController::class, 'loginLog']);
            });

            // 余额流水
            // 管理员与权限（仅超级管理员）
            $router->group([
                'prefix' => 'admin'
            ], function ($router) {
                $router->get('/fetch', [AdminController::class, 'fetch']);
                $router->post('/save', [AdminController::class, 'save']);
                $router->post('/remove', [AdminController::class, 'remove']);
            });

            // Telegram 每日经营日报（仅超级管理员）
            $router->group([
                'prefix' => 'report'
            ], function ($router) {
                $router->get('/config', [ReportController::class, 'config']);
                $router->post('/config', [ReportController::class, 'save']);
                $router->post('/test', [ReportController::class, 'test']);
            });

            // 数据库备份（仅超级管理员）
            $router->group([
                'prefix' => 'backup'
            ], function ($router) {
                $router->get('/fetch', [BackupController::class, 'fetch']);
                $router->post('/create', [BackupController::class, 'create']);
                $router->get('/download', [BackupController::class, 'download']);
                $router->post('/drop', [BackupController::class, 'drop']);
                $router->post('/config', [BackupController::class, 'saveConfig']);
                $router->post('/test', [BackupController::class, 'testS3']);
            });

            $router->group([
                'prefix' => 'balance'
            ], function ($router) {
                $router->get('/logs', [BalanceLogController::class, 'fetch']);
                $router->get('/stats', [BalanceLogController::class, 'stats']);
                $router->get('/export', [BalanceLogController::class, 'export']);
            });

            // 用户规模（付费用户上限、自动关/开注册）
            $router->group([
                'prefix' => 'capacity'
            ], function ($router) {
                $router->get('/overview', [CapacityController::class, 'overview']);
                $router->post('/save', [CapacityController::class, 'save']);
            });

            // 余额充值
            $router->group([
                'prefix' => 'recharge'
            ], function ($router) {
                $router->get('/config', [RechargeController::class, 'config']);
                $router->post('/config/save', [RechargeController::class, 'saveConfig']);
                $router->get('/fetch', [RechargeController::class, 'fetch']);
                $router->get('/stats', [RechargeController::class, 'stats']);
            });

            // 流量加油包
            $router->group([
                'prefix' => 'traffic-pack'
            ], function ($router) {
                $router->get('/fetch', [TrafficPackController::class, 'fetch']);
                $router->post('/config/save', [TrafficPackController::class, 'saveConfig']);
                $router->post('/save', [TrafficPackController::class, 'save']);
                $router->post('/drop', [TrafficPackController::class, 'drop']);
            });

            // VPS 资产（台账，与节点绑定用的 server/machine 无关）
            $router->group([
                'prefix' => 'vps'
            ], function ($router) {
                $router->get('/fetch', [VpsAssetController::class, 'fetch']);
                $router->post('/save', [VpsAssetController::class, 'save']);
                $router->post('/drop', [VpsAssetController::class, 'drop']);
                $router->post('/rates', [VpsAssetController::class, 'rates']);
            });

            // 活动管理
            $router->group([
                'prefix' => 'activity'
            ], function ($router) {
                $router->get('/fetch', [ActivityController::class, 'fetch']);
                $router->get('/coupons', [ActivityController::class, 'coupons']);
                $router->post('/save', [ActivityController::class, 'save']);
                $router->post('/show', [ActivityController::class, 'show']);
                $router->post('/drop', [ActivityController::class, 'drop']);
                $router->post('/sort', [ActivityController::class, 'sort']);
            });

            // 节日活动
            $router->group([
                'prefix' => 'campaign'
            ], function ($router) {
                $router->get('/config', [CampaignController::class, 'config']);
                $router->post('/save', [CampaignController::class, 'save']);
            });

            // 限速规则
            $router->group([
                'prefix' => 'speed-limit'
            ], function ($router) {
                $router->get('/overview', [SpeedLimitController::class, 'overview']);
                $router->post('/settings/save', [SpeedLimitController::class, 'saveSettings']);
                $router->post('/rule/save', [SpeedLimitController::class, 'saveRule']);
                $router->post('/rule/toggle', [SpeedLimitController::class, 'toggleRule']);
                $router->post('/rule/drop', [SpeedLimitController::class, 'dropRule']);
                $router->post('/rule/preview', [SpeedLimitController::class, 'previewRule']);
                $router->get('/records', [SpeedLimitController::class, 'records']);
                $router->post('/manual', [SpeedLimitController::class, 'manual']);
                $router->post('/release', [SpeedLimitController::class, 'release']);
                $router->get('/user', [SpeedLimitController::class, 'user']);
                $router->post('/exempt', [SpeedLimitController::class, 'exempt']);
                $router->get('/exempts', [SpeedLimitController::class, 'exemptList']);
                $router->get('/effective', [SpeedLimitController::class, 'effective']);
            });

            // 测速客户端
            $router->group([
                'prefix' => 'speedtest-app'
            ], function ($router) {
                $router->get('/config', [SpeedtestAppController::class, 'config']);
                $router->post('/save', [SpeedtestAppController::class, 'save']);
            });

            // 每日签到
            $router->group([
                'prefix' => 'checkin'
            ], function ($router) {
                $router->get('/config', [CheckinController::class, 'config']);
                $router->post('/config/save', [CheckinController::class, 'saveConfig']);
                $router->get('/logs', [CheckinController::class, 'logs']);
                $router->get('/stats', [CheckinController::class, 'stats']);
            });

            // 自动营销：用量升级推荐、流失召回
            $router->group([
                'prefix' => 'marketing'
            ], function ($router) {
                $router->get('/config', [MarketingController::class, 'config']);
                $router->post('/save', [MarketingController::class, 'save']);
                $router->get('/preview', [MarketingController::class, 'preview']);
                $router->get('/stats', [MarketingController::class, 'stats']);
                $router->get('/logs', [MarketingController::class, 'logs']);
            });

            // 幸运抽奖
            $router->group([
                'prefix' => 'lottery'
            ], function ($router) {
                $router->get('/config', [LotteryController::class, 'config']);
                $router->post('/save', [LotteryController::class, 'save']);
                $router->get('/records', [LotteryController::class, 'records']);
                $router->get('/stats', [LotteryController::class, 'stats']);
            });

            // Notice
            $router->group([
                'prefix' => 'notice'
            ], function ($router) {
                $router->get('/fetch', [NoticeController::class, 'fetch']);
                $router->post('/save', [NoticeController::class, 'save']);
                $router->post('/update', [NoticeController::class, 'update']);
                $router->post('/drop', [NoticeController::class, 'drop']);
                $router->post('/show', [NoticeController::class, 'show']);
                $router->post('/sort', [NoticeController::class, 'sort']);
            });

            // Ticket
            $router->group([
                'prefix' => 'ticket'
            ], function ($router) {
                $router->any('/fetch', [TicketController::class, 'fetch']);
                $router->post('/reply', [TicketController::class, 'reply']);
                $router->post('/close', [TicketController::class, 'close']);
                $router->post('/category', [TicketController::class, 'category']);
                $router->get('/config', [TicketController::class, 'config']);
                $router->post('/config', [TicketController::class, 'saveConfig']);
                $router->get('/stats', [TicketController::class, 'stats']);
            });

            // Coupon
            $router->group([
                'prefix' => 'coupon'
            ], function ($router) {
                $router->get('/stats', [CouponController::class, 'stats']);
                $router->any('/fetch', [CouponController::class, 'fetch']);
                $router->post('/generate', [CouponController::class, 'generate']);
                $router->post('/drop', [CouponController::class, 'drop']);
                $router->post('/show', [CouponController::class, 'show']);
                $router->post('/update', [CouponController::class, 'update']);
            });

            // Gift Card
            $router->group([
                'prefix' => 'gift-card'
            ], function ($router) {
                // Template management
                $router->any('/templates', [GiftCardController::class, 'templates']);
                $router->post('/create-template', [GiftCardController::class, 'createTemplate']);
                $router->post('/update-template', [GiftCardController::class, 'updateTemplate']);
                $router->post('/delete-template', [GiftCardController::class, 'deleteTemplate']);

                // Code management
                $router->post('/generate-codes', [GiftCardController::class, 'generateCodes']);
                $router->any('/codes', [GiftCardController::class, 'codes']);
                $router->post('/toggle-code', [GiftCardController::class, 'toggleCode']);
                $router->get('/export-codes', [GiftCardController::class, 'exportCodes']);
                $router->post('/update-code', [GiftCardController::class, 'updateCode']);
                $router->post('/delete-code', [GiftCardController::class, 'deleteCode']);

                // Usage records
                $router->any('/usages', [GiftCardController::class, 'usages']);

                // Statistics
                $router->any('/statistics', [GiftCardController::class, 'statistics']);
                $router->get('/types', [GiftCardController::class, 'types']);
            });

            // Knowledge
            $router->group([
                'prefix' => 'knowledge'
            ], function ($router) {
                $router->get('/fetch', [KnowledgeController::class, 'fetch']);
                $router->get('/getCategory', [KnowledgeController::class, 'getCategory']);
                $router->post('/save', [KnowledgeController::class, 'save']);
                $router->post('/show', [KnowledgeController::class, 'show']);
                $router->post('/drop', [KnowledgeController::class, 'drop']);
                $router->post('/sort', [KnowledgeController::class, 'sort']);
            });

            // Payment  
            $router->group([
                'prefix' => 'payment'
            ], function ($router) {
                $router->get('/fetch', [PaymentController::class, 'fetch']);
                $router->get('/getPaymentMethods', [PaymentController::class, 'getPaymentMethods']);
                $router->post('/getPaymentForm', [PaymentController::class, 'getPaymentForm']);
                $router->post('/save', [PaymentController::class, 'save']);
                $router->post('/drop', [PaymentController::class, 'drop']);
                $router->post('/show', [PaymentController::class, 'show']);
                $router->post('/sort', [PaymentController::class, 'sort']);
            });

            // System
            $router->group([
                'prefix' => 'system'
            ], function ($router) {
                $router->get('/getSystemStatus', [SystemController::class, 'getSystemStatus']);
                $router->get('/getQueueStats', [SystemController::class, 'getQueueStats']);
                $router->get('/getQueueWorkload', [SystemController::class, 'getQueueWorkload']);
                $router->get('/getQueueMasters', '\\Laravel\\Horizon\\Http\\Controllers\\MasterSupervisorController@index');
                $router->get('/getHorizonFailedJobs', [SystemController::class, 'getHorizonFailedJobs']);
                $router->any('/getAuditLog', [SystemController::class, 'getAuditLog']);
            });

            // Update
            // $router->group([
            //     'prefix' => 'update'
            // ], function ($router) {
            //     $router->get('/check', [UpdateController::class, 'checkUpdate']);
            //     $router->post('/execute', [UpdateController::class, 'executeUpdate']);
            // });

            // Theme
            $router->group([
                'prefix' => 'theme'
            ], function ($router) {
                $router->get('/getThemes', [ThemeController::class, 'getThemes']);
                $router->post('/upload', [ThemeController::class, 'upload']);
                $router->post('/delete', [ThemeController::class, 'delete']);
                $router->post('/saveThemeConfig', [ThemeController::class, 'saveThemeConfig']);
                $router->post('/getThemeConfig', [ThemeController::class, 'getThemeConfig']);
            });

            // Plugin
            $router->group([
                'prefix' => 'plugin'
            ], function ($router) {
                $router->get('/types', [\App\Http\Controllers\V2\Admin\PluginController::class, 'types']);
                $router->get('/getPlugins', [\App\Http\Controllers\V2\Admin\PluginController::class, 'index']);
                $router->post('/upload', [\App\Http\Controllers\V2\Admin\PluginController::class, 'upload']);
                $router->post('/delete', [\App\Http\Controllers\V2\Admin\PluginController::class, 'delete']);
                $router->post('install', [\App\Http\Controllers\V2\Admin\PluginController::class, 'install']);
                $router->post('uninstall', [\App\Http\Controllers\V2\Admin\PluginController::class, 'uninstall']);
                $router->post('enable', [\App\Http\Controllers\V2\Admin\PluginController::class, 'enable']);
                $router->post('disable', [\App\Http\Controllers\V2\Admin\PluginController::class, 'disable']);
                $router->get('config', [\App\Http\Controllers\V2\Admin\PluginController::class, 'getConfig']);
                $router->post('config', [\App\Http\Controllers\V2\Admin\PluginController::class, 'updateConfig']);
                $router->post('upgrade', [\App\Http\Controllers\V2\Admin\PluginController::class, 'upgrade']);
            });

            // 流量重置管理
            $router->group([
                'prefix' => 'traffic-reset'
            ], function ($router) {
                $router->get('logs', [TrafficResetController::class, 'logs']);
                $router->get('stats', [TrafficResetController::class, 'stats']);
                $router->get('user/{userId}/history', [TrafficResetController::class, 'userHistory']);
                $router->post('reset-user', [TrafficResetController::class, 'resetUser']);
            });

            // 邀请奖励管理
            $router->group([
                'prefix' => 'invite-reward'
            ], function ($router) {
                $router->any('/fetch', [InviteRewardController::class, 'fetch']);
                $router->get('/stats', [InviteRewardController::class, 'stats']);
                $router->post('/grant', [InviteRewardController::class, 'grant']);
                $router->post('/void', [InviteRewardController::class, 'void']);
                $router->get('/config', [InviteRewardController::class, 'getConfig']);
                $router->post('/config', [InviteRewardController::class, 'saveConfig']);
            });
        });

    }
}
