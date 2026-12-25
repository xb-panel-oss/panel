<?php

namespace App\Services\Plugin;

use App\Models\Plugin;
use Illuminate\Support\Facades\File;

class PluginConfigService
{
    /**
     * 敏感字段掩码：fetch 返回此值代替明文；save 收到此值（或空值）视为保持原值。
     * 与 ConfigController::SENSITIVE_MASK 保持一致（16 星）。
     */
    public const SENSITIVE_MASK = '****************';

    /**
     * 各插件的密钥类字段（form() 定义 + pay() 实际使用的字段逐个确认）。
     * public_key 不在其中：那是支付宝平台公钥，用于验签，本身不是密钥；
     * app_id / pid / agent_id 等是商户标识，不是密钥，与 getConfig 的处理一致。
     */
    public const SECRET_FIELDS = [
        'epay' => ['key'],
        'epay_v2' => ['private_key'],
        'zhiyishou' => ['private_key'],
        'alipay_f2f' => ['private_key'],
        'btcpay' => ['btcpay_api_key', 'btcpay_webhook_key'],
        'coin_payments' => ['coinpayments_ipn_secret'],
        'coinbase' => ['coinbase_api_key', 'coinbase_webhook_key'],
        'coinremitter' => ['api_key', 'api_password'],
        'mgate' => ['mgate_app_secret'],
    ];

    /**
     * 是否密钥类字段：先查插件的显式映射，未命中时走通用名称启发式
     *（字段名本身就是 key，或含 secret/password/private_key/api_key/token）。
     * pluginCode 未知时只走启发式，照样能盖住各支付插件的密钥字段。
     */
    public static function isSecretField(string $pluginCode, string $key): bool
    {
        if (in_array($key, self::SECRET_FIELDS[$pluginCode] ?? [], true)) {
            return true;
        }
        if ($key === 'key') {
            return true;
        }
        return (bool) preg_match('/secret|password|passwd|private[_-]?key|api[_-]?key|webhook[_-]?key|token/i', $key);
    }

    /**
     * 已设置的值返回掩码，未设置的值保持原样（空），以便前端区分是否已配置。
     */
    public static function maskValue(mixed $value): mixed
    {
        if (blank($value)) {
            return $value;
        }
        return self::SENSITIVE_MASK;
    }

    /**
     * 敏感字段是否应保持原值：发回掩码或空值都视为未改动。
     */
    public static function shouldKeepValue(mixed $value): bool
    {
        return $value === self::SENSITIVE_MASK || blank($value);
    }

    /**
     * 掩码一组配置值（只掩密钥类字段），返回新数组，不改原数组。
     */
    public static function maskConfig(string $pluginCode, array $values): array
    {
        foreach ($values as $key => $value) {
            if (self::isSecretField($pluginCode, $key)) {
                $values[$key] = self::maskValue($value);
            }
        }
        return $values;
    }

    /**
     * 保存时合并密钥字段：密钥类字段发回掩码/空值、或根本未提交时，保持
     * 数据库原值，绝不把掩码存成真密钥；只有真实新值才更新。提交里带掩码
     * 但库里没有原值的，置空（掩码不能落库）。非密钥字段不受影响。
     */
    public static function mergeSecretsForSave(string $pluginCode, array $submitted, array $stored): array
    {
        foreach ($stored as $key => $storedValue) {
            if (!self::isSecretField($pluginCode, $key)) {
                continue;
            }
            if (!array_key_exists($key, $submitted) || self::shouldKeepValue($submitted[$key])) {
                $submitted[$key] = $storedValue;
            }
        }
        foreach ($submitted as $key => $value) {
            if (self::isSecretField($pluginCode, $key) && $value === self::SENSITIVE_MASK && !array_key_exists($key, $stored)) {
                $submitted[$key] = '';
            }
        }
        return $submitted;
    }

    protected $pluginManager;

    public function __construct()
    {
        $this->pluginManager = app(PluginManager::class);
    }

    /**
     * 获取插件配置
     *
     * @param string $pluginCode
     * @return array
     */
    public function getConfig(string $pluginCode): array
    {
        $defaultConfig = $this->getDefaultConfig($pluginCode);
        if (empty($defaultConfig)) {
            return [];
        }
        $dbConfig = $this->getDbConfig($pluginCode);

        $result = [];
        foreach ($defaultConfig as $key => $item) {
            $value = $dbConfig[$key] ?? $item['default'];
            // 密钥类字段不返回明文：显式映射命中，或表单类型就是 password
            if (self::isSecretField($pluginCode, $key) || ($item['type'] ?? null) === 'password') {
                $value = self::maskValue($value);
            }
            $result[$key] = [
                'type' => $item['type'],
                'label' => $item['label'] ?? '',
                'placeholder' => $item['placeholder'] ?? '',
                'description' => $item['description'] ?? '',
                'value' => $value,
                'options' => $item['options'] ?? []
            ];
        }

        return $result;
    }

    /**
     * 更新插件配置
     *
     * @param string $pluginCode
     * @param array $config
     * @return bool
     */
    public function updateConfig(string $pluginCode, array $config): bool
    {
        $defaultConfig = $this->getDefaultConfig($pluginCode);
        if (empty($defaultConfig)) {
            throw new \Exception('插件配置结构不存在');
        }
        $values = [];
        foreach ($config as $key => $value) {
            if (!isset($defaultConfig[$key])) {
                continue;
            }
            $values[$key] = $value;
        }
        // 密钥类字段发回掩码/空值或未提交时保持数据库原值，绝不把掩码存成真密钥
        $values = self::mergeSecretsForSave($pluginCode, $values, $this->getDbConfig($pluginCode));
        Plugin::query()
            ->where('code', $pluginCode)
            ->update([
                'config' => json_encode($values),
                'updated_at' => now()
            ]);

        return true;
    }

    /**
     * 获取插件默认配置
     *
     * @param string $pluginCode
     * @return array
     */
    protected function getDefaultConfig(string $pluginCode): array
    {
        $configFile = $this->pluginManager->getPluginPath($pluginCode) . '/config.json';
        if (!File::exists($configFile)) {
            return [];
        }

        $config = json_decode(File::get($configFile), true);
        return $config['config'] ?? [];
    }

    /**
     * 获取数据库中的配置
     *
     * @param string $pluginCode
     * @return array
     */
    public function getDbConfig(string $pluginCode): array
    {
        $plugin = Plugin::query()
            ->where('code', $pluginCode)
            ->first();

        if (!$plugin || empty($plugin->config)) {
            return [];
        }

        return json_decode($plugin->config, true);
    }
}