<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 订阅拉取限制：只放行正常客户端 UA + 住宅 IP。
 * - 浏览器 UA（Mozilla 且无客户端特征）直接打开订阅链接 → 不返回内容（404 空响应）；
 * - 机房/代理 IP（ip-api hosting/proxy 标记，含自有节点 IP）拉取 → 不返回内容。
 *
 * 目的：订阅链接被贴到浏览器/测速站/探针服务时拿不到节点内容，
 * 减少入口 IP 暴露。正常客户端（Clash/Shadowrocket/v2rayNG/FlClash 等）
 * 在住宅 IP 拉取不受影响。
 *
 * 开关 admin_setting subscribe_guard_mode = off/observe/enforce，默认 enforce；
 * observe 只记日志不拦截。测试/管理员账号不拦截（内部调试/测速）。
 * IP 属性查不到时放行（fail-open），ip-api 故障不能把全体客户订阅打挂。
 */
class SubscribeGuardService
{
    public const MODE_OFF = 'off';
    public const MODE_OBSERVE = 'observe';
    public const MODE_ENFORCE = 'enforce';

    /** 正常客户端 UA 关键字（小写匹配），与 SubscribeLogService 识别清单对齐并扩充 */
    private const CLIENT_KEYWORDS = [
        'clash', 'mihomo', 'flclash', 'shadowrocket', 'quantumult', 'surge', 'loon',
        'sing-box', 'sfa', 'sfi', 'sfm', 'hiddify', 'v2ray', 'nekobox', 'nekoray',
        'karing', 'streisand', 'surfboard', 'egern', 'passwall', 'ssrplus',
        'openclash', 'stash', 'th-box', 'singbox', 'box4magisk', 'homeproxy',
        'daed', 'dae', 'v2raya', 'qv2ray', 'trojan', 'hysteria', 'tuic',
        'xray', 'sagernet', 'matsuri', 'anxray', 'shadowsocks', 'outline',
        'potatso', 'kitsunebi', 'pepi', 'fair', 'onebox', 'ibclash', 'nextin', 'meta/',
    ];

    public static function mode(): string
    {
        $mode = (string) admin_setting('subscribe_guard_mode', self::MODE_ENFORCE);
        return in_array($mode, [self::MODE_OFF, self::MODE_OBSERVE, self::MODE_ENFORCE], true)
            ? $mode
            : self::MODE_ENFORCE;
    }

    public static function isClientUa(?string $ua): bool
    {
        $ua = strtolower(trim((string) $ua));
        if ($ua === '') {
            return false;
        }
        foreach (self::CLIENT_KEYWORDS as $keyword) {
            if (str_contains($ua, $keyword)) {
                return true;
            }
        }
        return false;
    }

    public static function isBrowserUa(?string $ua): bool
    {
        $ua = strtolower(trim((string) $ua));
        return str_contains($ua, 'mozilla/')
            || str_contains($ua, 'applewebkit')
            || str_contains($ua, 'gecko/');
    }

    /**
     * 返回拦截原因（browser_ua / unknown_ua / own_ip / hosting_ip / proxy_ip），
     * 放行返回 null。observe 模式下调用方只记日志不拦截。
     */
    public static function blockedReason(Request $request, ?User $user): ?string
    {
        try {
            if (self::mode() === self::MODE_OFF) {
                return null;
            }
            if ($user && ($user->is_admin || in_array((int) $user->id, CityGuardService::EXCLUDE_IDS, true))) {
                return null;
            }

            $ua = (string) $request->userAgent();
            if (!self::isClientUa($ua)) {
                return self::isBrowserUa($ua) ? 'browser_ua' : 'unknown_ua';
            }

            $ip = trim((string) $request->ip());
            if ($ip === '') {
                return null;
            }
            // IP 白名单（国内中转旧链接、日/美住宅出口等）：正常客户经这些 IP 拉取不拦
            $whitelist = array_filter(array_map('trim', preg_split('/[\s,;]+/',
                (string) admin_setting('subscribe_guard_ip_whitelist', '')) ?: []));
            if (in_array($ip, $whitelist, true)) {
                return null;
            }
            if (NodeConnectionLogService::isOwnIp($ip)) {
                return 'own_ip';
            }
            // 内网/保留地址（本机预生成等内部调用）放行
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
            if (!Schema::hasTable('v2_ip_city_cache')) {
                return null;
            }
            $info = CityGuardService::resolveIps([$ip])[$ip] ?? null;
            if ($info === null) {
                return null;
            }
            if ($info['hosting']) {
                return 'hosting_ip';
            }
            if ($info['proxy']) {
                return 'proxy_ip';
            }
            return null;
        } catch (\Throwable $e) {
            // 判定异常放行，绝不因防护逻辑打挂订阅
            Log::warning('SubscribeGuard 判定失败', ['error' => $e->getMessage()]);
            return null;
        }
    }
}
