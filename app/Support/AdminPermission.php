<?php

namespace App\Support;

use App\Models\User;

/**
 * 多管理员权限。
 *
 * v2_user.admin_modules 为空 = 超级管理员（全部功能，包括管理其他管理员）；
 * 否则是功能模块 key 的数组，后台接口按「相对后台前缀的路径」匹配模块。
 * 没列进任何模块的接口（管理员管理、后台安全设置、日报设置等）只有超级管理员能用。
 */
class AdminPermission
{
    /** @var array<string, array{label:string, desc:string, prefixes:list<string>}> */
    public const MODULES = [
        'dashboard' => ['label' => '仪表盘与经营分析', 'desc' => '收入、订单、用户等经营数据', 'prefixes' => ['stat/', 'analytics/']],
        'users' => ['label' => '用户与风控', 'desc' => '用户管理、用户规模、异常用户、注册黑名单、流量重置记录', 'prefixes' => ['user/', 'capacity/', 'risk/', 'traffic-reset/', 'stat/getStatUser']],
        'orders' => ['label' => '订单', 'desc' => '查看订单、标记支付、取消、分配订单', 'prefixes' => ['order/']],
        'tickets' => ['label' => '工单', 'desc' => '回复和关闭工单、快捷回复', 'prefixes' => ['ticket/']],
        'finance' => ['label' => '财务', 'desc' => '优惠券、礼品卡、邀请奖励、佣金、余额流水、余额充值、流量加油包', 'prefixes' => ['coupon/', 'gift-card/', 'invite-reward/', 'commission/', 'balance/', 'recharge/', 'traffic-pack/']],
        'servers' => ['label' => '套餐与节点', 'desc' => '套餐、节点、服务器、VPS 资产、权限组、路由、节点趋势、限速规则、测速客户端', 'prefixes' => ['plan/', 'server/', 'vps/', 'speed-limit/', 'speedtest-app/']],
        'content' => ['label' => '内容与活动', 'desc' => '活动、节日活动、签到、抽奖、自动营销、公告、知识库', 'prefixes' => ['activity/', 'campaign/', 'checkin/', 'lottery/', 'marketing/', 'notice/', 'knowledge/']],
        'mail' => ['label' => '邮件', 'desc' => '邮件模板、邮件记录、定时群发', 'prefixes' => ['mail/']],
        'system' => ['label' => '系统设置', 'desc' => '系统配置、支付、主题、插件、系统状态和操作日志', 'prefixes' => ['config/', 'payment/', 'theme/', 'plugin/', 'system/']],
    ];

    /** 预设角色，只是快捷勾选，存的仍是模块列表 */
    public const PRESETS = [
        'support' => ['label' => '客服', 'modules' => ['users', 'orders', 'tickets', 'content']],
        'finance' => ['label' => '财务', 'modules' => ['dashboard', 'orders', 'finance', 'users']],
        'ops' => ['label' => '运维', 'modules' => ['servers', 'mail']],
    ];

    /** 所有管理员都能用的接口：自己的两步验证、告警、各页面要用的基础下拉数据（只读） */
    private const COMMON = [
        'security/2fa/',
        'security/me',
        'alert/fetch',
        'GET plan/fetch',
        'GET server/group/fetch',
        'GET server/route/fetch',
    ];

    public static function isSuper(User $user): bool
    {
        return (bool) $user->is_admin && self::modules($user) === null;
    }

    public static function superCount(): int
    {
        return User::where('is_admin', 1)->where(fn ($q) => $q->whereNull('admin_modules')->orWhere('admin_modules', ''))->count();
    }

    /** @return list<string>|null null 表示超级管理员 */
    public static function modules(User $user): ?array
    {
        $raw = $user->admin_modules;
        if ($raw === null || $raw === '') {
            return null;
        }
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            return [];
        }
        return self::normalize($list);
    }

    /**
     * @param array<mixed> $modules
     * @return list<string>
     */
    public static function normalize(array $modules): array
    {
        return array_values(array_intersect(array_keys(self::MODULES), array_map('strval', $modules)));
    }

    /** 把请求路径转成相对后台前缀的路径：api/v2/{secure_path}/user/fetch → user/fetch */
    public static function relativePath(string $path): string
    {
        return (string) preg_replace('#^api/v[12]/[^/]+/#', '', trim($path, '/'));
    }

    public static function allows(User $user, string $relativePath, string $method = 'GET'): bool
    {
        $modules = self::modules($user);
        if ($modules === null) {
            return true;
        }
        $method = strtoupper($method);
        foreach (self::COMMON as $rule) {
            if (str_starts_with($rule, 'GET ')) {
                if (in_array($method, ['GET', 'HEAD'], true) && $relativePath === substr($rule, 4)) {
                    return true;
                }
            } elseif (str_starts_with($relativePath, $rule)) {
                return true;
            }
        }
        foreach ($modules as $module) {
            foreach (self::MODULES[$module]['prefixes'] as $prefix) {
                if (str_starts_with($relativePath, $prefix)) {
                    return true;
                }
            }
        }
        return false;
    }

    public static function moduleFor(string $relativePath): ?string
    {
        foreach (self::MODULES as $key => $def) {
            foreach ($def['prefixes'] as $prefix) {
                if (str_starts_with($relativePath, $prefix)) {
                    return $key;
                }
            }
        }
        return null;
    }
}
