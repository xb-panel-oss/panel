<?php

namespace App\Support;

use App\Http\Controllers\V2\Admin\ConfigController;
use App\Services\Plugin\PluginConfigService;

/**
 * 后台操作日志脱敏：写入 v2_admin_audit_log.request_data 之前，把请求里的
 * 密码、令牌、支付密钥等敏感值替换成掩码。
 *
 * - 递归处理嵌套数组（支付方式 config、插件 config、主题 config 等都是嵌套提交）。
 * - 保留字段名、只替换值，便于审计时看出「改过哪个密钥」；空值原样保留，便于看出「清空了」。
 * - 字段名判定沿用 PluginConfigService::isSecretField 的启发式，再补上系统配置里
 *   名字不带 secret/token 的密钥字段（如 recaptcha_key），以及节点固定凭证 uuid。
 */
class AuditLogRedactor
{
    public const MASK = PluginConfigService::SENSITIVE_MASK;

    /**
     * 名字像密钥、其实不是的字段：站点公钥（recaptcha/turnstile 的 *site_key）、
     * 验签公钥（public_key），以及登录失败限制的开关和次数（password_limit_*）。
     */
    private const NOT_SECRET_PATTERN = '/(^|_)site_key$|(^|_)public_key$|^password_limit_/';

    public static function isSensitiveKey(string|int $key): bool
    {
        if (!is_string($key)) {
            return false;
        }
        $key = strtolower($key);
        if (preg_match(self::NOT_SECRET_PATTERN, $key)) {
            return false;
        }
        if (in_array($key, ConfigController::SENSITIVE_KEYS, true)) {
            return true;
        }
        if (PluginConfigService::isSecretField('', $key)) {
            return true;
        }
        // 其余 xxx_key（如 recaptcha_key、stripe_sk_key）、pwd、sk、uuid（节点固定凭证/用户凭证）
        return (bool) preg_match('/(^|_)(key|pwd|sk|uuid|credential|credentials)$/', $key);
    }

    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (self::isSensitiveKey($key)) {
                $data[$key] = self::maskValue($value);
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }
        return $data;
    }

    private static function maskValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value === [] ? $value : self::MASK;
        }
        if ($value === null || $value === '' || is_bool($value)) {
            return $value;
        }
        return self::MASK;
    }

    /**
     * 对已入库的 request_data（JSON 字符串）脱敏；无法解析或无需改动时返回 null。
     */
    public static function redactJson(?string $json): ?string
    {
        if ($json === null || $json === '') {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        $redacted = self::redact($data);
        if ($redacted === $data) {
            return null;
        }
        return json_encode($redacted, JSON_UNESCAPED_UNICODE);
    }
}
