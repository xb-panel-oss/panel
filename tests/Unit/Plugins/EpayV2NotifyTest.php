<?php

namespace Tests\Unit\Plugins;

use Plugin\EpayV2\Plugin;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/EpayV2/Plugin.php';

class EpayV2NotifyTest extends TestCase
{
    private string $privateKey;
    private string $publicKey;

    protected function setUp(): void
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pem);
        $this->privateKey = $pem;
        $this->publicKey = openssl_pkey_get_details($res)['key'];
    }

    private function plugin(): Plugin
    {
        $plugin = new Plugin('epay_v2');
        $plugin->setConfig([
            'url' => 'https://ty.waf0.cn',
            'pid' => '1001',
            'private_key' => $this->privateKey,
            'platform_public_key' => $this->publicKey,
            'type' => 'alipay',
        ]);
        return $plugin;
    }

    private function signed(array $overrides = []): array
    {
        $params = array_merge([
            'pid' => '1001',
            'trade_no' => 'TY20261225000001',
            'out_trade_no' => '2026122512345678-17331234561234',
            'api_trade_no' => '40001249985198893',
            'type' => 'alipay',
            'trade_status' => 'TRADE_SUCCESS',
            'addtime' => '2026-12-25 10:00:00',
            'endtime' => '2026-12-25 10:01:00',
            'name' => '2026122512345678',
            'money' => '10.00',
            'buyer' => 'openid123',
            'timestamp' => '1766632800',
        ], $overrides);
        $signParams = array_filter($params, fn($v) => $v !== '' && $v !== null);
        ksort($signParams);
        $parts = [];
        foreach ($signParams as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        openssl_sign(implode('&', $parts), $sig, $this->privateKey, OPENSSL_ALGO_SHA256);
        $params['sign'] = base64_encode($sig);
        $params['sign_type'] = 'RSA';
        return $params;
    }

    public function test_valid_notification_passes_and_strips_suffix(): void
    {
        $this->assertSame([
            'trade_no' => '2026122512345678',
            'callback_no' => 'TY20261225000001',
            'amount' => 1000,
        ], $this->plugin()->notify($this->signed()));
    }

    public function test_rejects_tampered_amount(): void
    {
        $params = $this->signed();
        $params['money'] = '0.01';
        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_unknown_field_even_if_signed(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['notify_url' => 'https://x/api'])));
    }

    public function test_rejects_injection_chars(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['name' => 'x&trade_no=FAKE'])));
    }

    public function test_pay_builds_submit_url_with_rsa_sign(): void
    {
        $result = $this->plugin()->pay([
            'trade_no' => '2026122512345678',
            'total_amount' => 1010,
            'handling_amount' => 10,
            'notify_url' => 'https://store.sp1128.top/api/v1/guest/payment/notify/EPayV2/uuid',
            'return_url' => 'https://xingyu350.com/',
        ]);
        $this->assertSame(1, $result['type']);
        $this->assertStringStartsWith('https://ty.waf0.cn/api/pay/submit?', $result['data']);
        parse_str(parse_url($result['data'], PHP_URL_QUERY), $q);
        $this->assertSame('10.00', $q['money']); // 原价，网关自加费
        $this->assertSame('RSA', $q['sign_type']);
        $this->assertArrayHasKey('timestamp', $q);
        $sign = $q['sign'];
        unset($q['sign'], $q['sign_type']);
        ksort($q);
        $parts = [];
        foreach ($q as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        $this->assertSame(1, openssl_verify(
            implode('&', $parts), base64_decode($sign), $this->publicKey, OPENSSL_ALGO_SHA256
        ));
    }
}
