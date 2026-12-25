<?php

namespace Plugin\EpayV2;

use App\Services\Plugin\AbstractPlugin;
use App\Contracts\PaymentInterface;

/**
 * EPay V2 (天一支付新接口) 插件，与 V1 Epay 插件并行，互不影响。
 *
 * 文档: https://ty.waf0.cn/doc/index.html
 * - 下单: GET/POST {url}/api/pay/submit，参数 pid/type/out_trade_no/
 *   notify_url/return_url/name/money/timestamp/sign/sign_type=RSA
 * - 签名: 除 sign/sign_type/空值外参数按 key 排序拼 k=v&k=v（值不编码），
 *   商户私钥 SHA256WithRSA 签名后 base64
 * - 回调: GET notify_url，平台私钥签名，商户用平台公钥验签；
 *   字段含 api_trade_no/addtime/endtime/buyer/timestamp 等 V2 新增字段，
 *   文档要求验签支持扩展字段
 * - 密钥: 商户后台->个人资料->API信息 生成商户 RSA 密钥对，
 *   对接只用【商户私钥】(签名) 与【平台公钥】(验签)
 */
class Plugin extends AbstractPlugin implements PaymentInterface
{
    public function boot(): void
    {
        $this->filter('available_payment_methods', function ($methods) {
            if ($this->getConfig('enabled', true)) {
                $methods['EPayV2'] = [
                    'name' => $this->getConfig('display_name', '易支付V2'),
                    'icon' => $this->getConfig('icon', '💳'),
                    'plugin_code' => $this->getPluginCode(),
                    'type' => 'plugin'
                ];
            }
            return $methods;
        });
    }

    public function form(): array
    {
        return [
            'url' => [
                'label' => '支付网关地址',
                'type' => 'string',
                'required' => true,
                'description' => '如 https://ty.waf0.cn（不带路径，插件自动拼 /api/pay/submit）'
            ],
            'pid' => [
                'label' => '商户ID',
                'type' => 'string',
                'required' => true,
                'description' => '商户后台 API 信息里的商户ID'
            ],
            'private_key' => [
                'label' => '商户私钥',
                'type' => 'string',
                'required' => true,
                'description' => '商户后台生成 RSA 密钥对后保存的商户私钥（PEM 或纯 base64 均可）'
            ],
            'platform_public_key' => [
                'label' => '平台公钥',
                'type' => 'string',
                'required' => true,
                'description' => '商户后台 API 信息里的平台公钥，用于回调验签（PEM 或纯 base64 均可）'
            ],
            'type' => [
                'label' => '支付类型',
                'type' => 'string',
                'description' => 'alipay / wxpay 等；留空跳收银台选支付方式'
            ],
            'fee_inclusive' => [
                'label' => '网关金额含手续费',
                'type' => 'string',
                'description' => '填 1 传含手续费总价；留空传原价（天一网关自动加费，留空）'
            ],
            'excluded_plan_ids' => [
                'label' => '禁用套餐ID',
                'type' => 'string',
                'description' => '逗号分隔套餐 id，命中的套餐不开放此支付方式；留空全部可用'
            ],
        ];
    }

    public function pay($order): array
    {
        if (!empty($this->getConfig('fee_inclusive'))) {
            $gatewayAmount = $order['total_amount'] / 100;
        } else {
            $gatewayAmount = ($order['total_amount'] - ($order['handling_amount'] ?? 0)) / 100;
        }
        // 每尝试唯一 out_trade_no，理由同 V1 插件（换通道参数变化被拒）
        $outTradeNo = $order['trade_no'] . '-' . time() . mt_rand(1000, 9999);
        $params = [
            'pid' => $this->getConfig('pid'),
            'out_trade_no' => $outTradeNo,
            'notify_url' => $order['notify_url'],
            'return_url' => $order['return_url'],
            'name' => $order['trade_no'],
            'money' => number_format($gatewayAmount, 2, '.', ''),
            'timestamp' => (string) time(),
        ];
        if ($paymentType = $this->getConfig('type')) {
            $params['type'] = $paymentType;
        }
        $params['sign'] = $this->sign($params);
        $params['sign_type'] = 'RSA';

        return [
            'type' => 1,
            'data' => rtrim($this->getConfig('url'), '/') . '/api/pay/submit?' . http_build_query($params)
        ];
    }

    private function buildSignString(array $params): string
    {
        unset($params['sign'], $params['sign_type']);
        $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
        ksort($params);
        $parts = [];
        foreach ($params as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        return implode('&', $parts);
    }

    private function sign(array $params): string
    {
        $key = openssl_pkey_get_private($this->normalizeKey($this->getConfig('private_key'), true));
        if ($key === false) {
            throw new \RuntimeException('EPayV2 merchant private key invalid');
        }
        openssl_sign($this->buildSignString($params), $signature, $key, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    private function normalizeKey($key, bool $private): string
    {
        $key = trim((string) $key);
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }
        $body = chunk_split(preg_replace('/\s+/', '', $key), 64, "\n");
        $label = $private ? 'PRIVATE KEY' : 'PUBLIC KEY';
        return "-----BEGIN {$label}-----\n{$body}-----END {$label}-----\n";
    }

    public function notify($params): array|bool
    {
        if (!is_array($params)) {
            return false;
        }
        $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
        foreach ($params as $key => $value) {
            if (!is_string($value) && !is_int($value)) {
                return false;
            }
            // 防签名串注入，同 V1 插件 2026-12-17 事故防护；
            // sign 本身是 base64（含 = 填充）且不参与签名串，须排除
            if ($key !== 'sign' && preg_match('/[=\r\n]/', (string) $value)) {
                return false;
            }
        }
        if (!is_string($params['sign'] ?? null)
            || !is_string($params['out_trade_no'] ?? null) || trim($params['out_trade_no']) === ''
            || !is_string($params['trade_no'] ?? null) || trim($params['trade_no']) === '') {
            return false;
        }
        $pid = $this->getConfig('pid');
        if ((!is_string($pid) && !is_int($pid)) || trim((string) $pid) === ''
            || (string) ($params['pid'] ?? '') !== (string) $pid
            || ($params['trade_status'] ?? null) !== 'TRADE_SUCCESS'
            || ($params['sign_type'] ?? 'RSA') !== 'RSA') {
            return false;
        }
        // V2 回调字段白名单（文档字段表）；未知扩展字段拒绝，防注入
        $allowed = ['pid', 'trade_no', 'out_trade_no', 'api_trade_no', 'type',
            'trade_status', 'addtime', 'endtime', 'name', 'money', 'param',
            'buyer', 'timestamp', 'sign', 'sign_type'];
        if (array_diff(array_keys($params), $allowed)) {
            return false;
        }
        if (!preg_match('/^[A-Za-z0-9_-]+$/', (string) $params['trade_no'])
            || !preg_match('/^\d+(-\d+)?$/', (string) $params['out_trade_no'])
            || (isset($params['type']) && !preg_match('/^[a-z]+$/', (string) $params['type']))
            || (isset($params['param']) && preg_match('/[&]/', (string) $params['param']))) {
            return false;
        }
        $pub = openssl_pkey_get_public($this->normalizeKey($this->getConfig('platform_public_key'), false));
        if ($pub === false) {
            return false;
        }
        $signature = base64_decode($params['sign'], true);
        if ($signature === false
            || openssl_verify($this->buildSignString($params), $signature, $pub, OPENSSL_ALGO_SHA256) !== 1) {
            return false;
        }
        $outTradeNo = $params['out_trade_no'];
        $dashPos = strpos($outTradeNo, '-');
        if ($dashPos !== false) {
            $outTradeNo = substr($outTradeNo, 0, $dashPos);
        }
        if (!isset($params['money']) || !preg_match('/^\d+(\.\d{1,2})?$/', trim((string) $params['money']))) {
            return false;
        }
        return [
            'trade_no' => $outTradeNo,
            'callback_no' => $params['trade_no'],
            'amount' => (int) round(((float) $params['money']) * 100),
        ];
    }
}
