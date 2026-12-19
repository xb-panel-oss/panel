<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Services\BlacklistService;
use App\Services\RiskService;
use App\Services\SubscribeLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 异常用户：疑似共享账号、流量突增、邀请异常、同 IP 批量注册。结果缓存 2 分钟。
 */
class RiskController extends Controller
{
    private const CACHE_TTL = 120;

    public function __construct(private readonly RiskService $service)
    {
    }

    public function shared(Request $request)
    {
        $days = (int) ($request->validate(['days' => 'nullable|integer|min:1|max:7'])['days'] ?? 7);
        return $this->success(Cache::remember("ADMIN_RISK_SHARED:{$days}", self::CACHE_TTL, fn () => $this->service->sharedAccounts($days)));
    }

    public function traffic(Request $request)
    {
        $data = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'min_gb' => 'nullable|numeric|min:1|max:100000',
            'ratio' => 'nullable|numeric|min:1|max:1000',
        ]);
        $date = $data['date'] ?? date('Y-m-d');
        $min = (float) ($data['min_gb'] ?? 20);
        $ratio = (float) ($data['ratio'] ?? 3);
        return $this->success(Cache::remember("ADMIN_RISK_TRAFFIC:{$date}:{$min}:{$ratio}", self::CACHE_TTL, fn () => $this->service->trafficSpikes($date, $min, $ratio)));
    }

    public function invite(Request $request)
    {
        $days = (int) ($request->validate(['days' => 'nullable|integer|min:1|max:365'])['days'] ?? 90);
        return $this->success(Cache::remember("ADMIN_RISK_INVITE:{$days}", self::CACHE_TTL, fn () => $this->service->inviteAbuse($days)));
    }

    public function registerIp(Request $request)
    {
        $days = (int) ($request->validate(['days' => 'nullable|integer|min:1|max:365'])['days'] ?? 30);
        return $this->success(Cache::remember("ADMIN_RISK_REGIP:{$days}", self::CACHE_TTL, fn () => $this->service->registerIpClusters($days)));
    }

    /** 疑似订阅链接泄露：24 小时内多个不同 IP 拉取订阅 */
    public function subscribe(Request $request)
    {
        $params = $request->validate([
            'hours' => 'nullable|integer|min:1|max:168',
            'min_ips' => 'nullable|integer|min:2|max:100',
        ]);
        $hours = (int) ($params['hours'] ?? 24);
        $minIps = (int) ($params['min_ips'] ?? 5);
        return $this->success(Cache::remember(
            "ADMIN_RISK_SUBSCRIBE:{$hours}:{$minIps}",
            self::CACHE_TTL,
            fn () => SubscribeLogService::suspicious($hours, $minIps)
        ));
    }

    /** 注册/登录黑名单 */
    public function blacklist()
    {
        return $this->success([
            'email_domains' => BlacklistService::emailDomains(),
            'ips' => BlacklistService::ips(),
            'disposable' => BlacklistService::disposableEnabled(),
            'disposable_domains' => BlacklistService::DISPOSABLE_DOMAINS,
            'hits' => BlacklistService::hits(),
            'current_ip' => request()->ip(),
        ]);
    }

    public function saveBlacklist(Request $request)
    {
        $request->validate([
            'email_domains' => 'nullable|array|max:2000',
            'ips' => 'nullable|array|max:2000',
            'disposable' => 'required|boolean',
        ]);
        [$domains, $badDomains] = BlacklistService::parseDomains((array) $request->input('email_domains', []));
        [$ips, $badIps] = BlacklistService::parseIps((array) $request->input('ips', []));
        if ($badDomains || $badIps) {
            return $this->fail([422, '格式不正确：' . implode('、', array_slice(array_merge($badDomains, $badIps), 0, 5))]);
        }
        admin_setting([
            'blacklist_email_domains' => $domains,
            'blacklist_ips' => $ips,
            'blacklist_disposable' => $request->boolean('disposable'),
        ]);
        return $this->blacklist();
    }

    /** 从异常用户列表一键拉黑 IP 或邮箱域名 */
    public function addBlacklist(Request $request)
    {
        $request->validate(['type' => 'required|in:ip,domain', 'value' => 'required|string|max:128']);
        $value = trim((string) $request->input('value'));
        if ($request->input('type') === 'ip') {
            [$ok] = BlacklistService::parseIps([$value]);
            if (!$ok) {
                return $this->fail([422, 'IP 格式不正确']);
            }
            admin_setting(['blacklist_ips' => array_values(array_unique([...BlacklistService::ips(), $ok[0]]))]);
        } else {
            [$ok] = BlacklistService::parseDomains([$value]);
            if (!$ok) {
                return $this->fail([422, '域名格式不正确']);
            }
            admin_setting(['blacklist_email_domains' => array_values(array_unique([...BlacklistService::emailDomains(), $ok[0]]))]);
        }
        return $this->success(true);
    }
}
