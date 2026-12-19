<?php

namespace App\Http\Controllers\V1\Server;

use App\Http\Controllers\Controller;
use App\Services\SpeedLimitService;
use Illuminate\Http\Request;

/**
 * 给节点侧同步脚本读取的限速名单。
 *
 * GET /api/v1/server/SpeedLimit/list
 * 请求头 Authorization: Bearer <通讯密钥 server_token>（或 X-Server-Token），不放在 URL 里以免进访问日志。
 * 只列出当前可用且需要限速的用户；speed_limit 单位十进制 Mbps（1 Mbps = 1,000,000 bps，整数，上下行共用），
 * source = plan（套餐上限）/ manual（手动）/ burst（突发高流量）/ usage（周期用量），
 * expires_at 为空表示没有固定结束时间（时间都是 Unix 秒）。不在名单里的用户不限速（全量快照）。
 * scope 目前固定为 all（所有节点）；ttl_seconds：节点侧超过这么久没成功拉到名单，应解除全部限速（fail-open）。
 */
class SpeedLimitController extends Controller
{
    /** 节点侧超过这么久没拉到名单就解除全部限速，避免面板故障时用户被一直限速 */
    public const TTL_SECONDS = 600;

    public function list(Request $request, SpeedLimitService $service)
    {
        $token = (string) ($request->bearerToken() ?: $request->header('X-Server-Token', ''));
        $expected = (string) admin_setting('server_token', '');
        if ($expected === '' || !hash_equals($expected, $token)) {
            return $this->fail([403, 'token is error']);
        }
        $users = $service->effectiveList();
        $eTag = sha1(json_encode($users) ?: '');
        if (str_contains($request->header('If-None-Match', ''), $eTag)) {
            return response(null, 304);
        }
        return response([
            'generated_at' => time(),
            'ttl_seconds' => self::TTL_SECONDS,
            'auto_enable' => SpeedLimitService::settings()['auto_enable'],
            'users' => array_map(fn (array $u) => $u + ['scope' => 'all'], $users),
        ])->header('ETag', "\"{$eTag}\"");
    }
}
