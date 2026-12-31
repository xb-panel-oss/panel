<?php

namespace App\Http\Controllers\V1\Internal;

use App\Http\Controllers\Controller;
use App\Services\XingyuBridgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 星屿 API 内部验证接口（第二期同邮箱同密码）：仅台湾机 sub2api 调用。
 * IP 白名单 + HMAC 签名任一不过统一 403 {"valid":false}，不泄露原因。
 * 响应形状按契约直出（不走商城 success 包装），绝不返回密码哈希。
 */
class XingyuBridgeController extends Controller
{
    public function verifyPassword(Request $request)
    {
        try {
            if (!XingyuBridgeService::ipAllowed($request->ip())
                || !XingyuBridgeService::verifySignature($request)) {
                return response()->json(['valid' => false], 403);
            }

            $data = json_decode((string) $request->getContent(), true);
            $email = is_array($data) ? ($data['email'] ?? null) : null;
            $password = is_array($data) ? ($data['password'] ?? null) : null;
            if (!is_string($email) || !is_string($password) || $email === '' || $password === ''
                || strlen($email) > 255 || strlen($password) > 1024) {
                return response()->json(['valid' => false], 200);
            }

            [$status, $payload] = XingyuBridgeService::verifyPassword($email, $password, (string) $request->ip());
            return response()->json($payload, $status);
        } catch (\Throwable $e) {
            // 不记请求体/密码，只记异常类名
            Log::error('xingyu bridge verify error', ['exception' => get_class($e)]);
            return response()->json(['valid' => false], 500);
        }
    }
}
