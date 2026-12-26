<?php

namespace App\Providers;

use App\Models\Server;
use App\Models\ServerRoute;
use App\Models\Plan;
use App\Models\User;
use App\Observers\PlanObserver;
use App\Observers\ServerObserver;
use App\Observers\ServerRouteObserver;
use App\Observers\UserObserver;
use App\Services\BalanceLogService;
use App\Services\LoginLogService;
use App\Support\BalanceLogContext;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Events\TokenAuthenticated;

class EventServiceProvider extends ServiceProvider
{
    /**
     * 事件监听器映射
     * @var array<string, array<int, class-string>>
     */
    protected $listen = [
    ];

    /**
     * 注册任何事件
     * @return void
     */
    public function register()
    {
        parent::register();
        $this->app->scoped(BalanceLogContext::class, fn () => new BalanceLogContext());
    }

    public function boot()
    {
        parent::boot();

        User::observe(UserObserver::class);
        Plan::observe(PlanObserver::class);
        Server::observe(ServerObserver::class);
        ServerRoute::observe(ServerRouteObserver::class);

        // 余额流水：不走 afterCommit，和余额变更在同一个事务里，回滚时一起回滚
        User::updated(fn (User $user) => BalanceLogService::record($user));

        // 登录设备管理：记下令牌最近一次使用的 IP。Sanctum 触发这个事件后紧接着会保存 last_used_at，
        // 这里只改属性不单独保存，IP 没变时不多写一次库
        Event::listen(TokenAuthenticated::class, function (TokenAuthenticated $event) {
            $attrs = $event->token->getAttributes();
            if (!array_key_exists('last_ip', $attrs)) {
                return; // 还没跑迁移：不能写不存在的列，否则每个请求都会报错
            }
            $ip = mb_substr((string) request()->ip(), 0, 64);
            if ($ip !== '' && $attrs['last_ip'] !== $ip) {
                $event->token->forceFill(['last_ip' => $ip]);
            }
        });

        // 令牌自动登录也算登录：刷新最后登录时间，每天首次访问记一条登录记录
        Event::listen(TokenAuthenticated::class, function (TokenAuthenticated $event) {
            $user = $event->token->tokenable;
            if ($user instanceof User) {
                LoginLogService::touch($user, request());
            }
        });
    }
}
