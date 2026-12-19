<?php

namespace Tests\Unit\Plugins;

use Plugin\Zhiyishou\Plugin;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Zhiyishou/Plugin.php';

class ZhiyishouNotifyTest extends TestCase
{
    private static ?\OpenSSLAsymmetricKey $privateKey = null;
    private static string $publicKeyBody = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // 每次跑测试临时生成一对 RSA 密钥，模拟支付宝私钥签名、插件用公钥验签
        self::$privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $pem = openssl_pkey_get_details(self::$privateKey)['key'];
        // 后台配置里填的是去掉头尾和换行的单行 base64
        self::$publicKeyBody = preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // 生产环境下 Laravel 会把 PHP warning 转成 ErrorException（插件的 catch 依赖这一点），
        // 这里不启动整个应用，用同样的规则模拟；openssl_free_key 的弃用提示忽略掉。
        set_error_handler(function (int $level, string $message, string $file = '', int $line = 0): bool {
            if ($level & (E_DEPRECATED | E_USER_DEPRECATED)) {
                return true;
            }
            throw new \ErrorException($message, 0, $level, $file, $line);
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        parent::tearDown();
    }

    public function test_valid_signature_passes(): void
    {
        $this->assertSame([
            'trade_no' => '2026120412345678',
            'callback_no' => '2026120422001400000000000001',
            'amount' => 1000,
        ], $this->plugin()->notify($this->signed()));
    }

    public function test_rejects_notification_for_another_app(): void
    {
        // 签名有效，但通知是发给另一个支付宝应用的
        $this->assertFalse($this->plugin()->notify($this->signed(['app_id' => '2021999999999999'])));
    }

    public function test_rejects_malformed_total_amount(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['total_amount' => 'abc'])));
    }

    public function test_yuan_to_cents(): void
    {
        $this->assertSame(1888, Plugin::yuanToCents('18.88'));
        $this->assertSame(1000, Plugin::yuanToCents('10'));
        $this->assertSame(10, Plugin::yuanToCents('0.1'));
        $this->assertNull(Plugin::yuanToCents('-1.00'));
        $this->assertNull(Plugin::yuanToCents('1.234'));
        $this->assertNull(Plugin::yuanToCents(null));
    }

    public function test_rejects_tampered_params(): void
    {
        $params = $this->signed();
        $params['total_amount'] = '0.01';

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_tampered_out_trade_no(): void
    {
        $params = $this->signed();
        $params['out_trade_no'] = '2026120499999999';

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_signature_from_other_key(): void
    {
        $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $this->assertFalse($this->plugin()->notify($this->signed([], $otherKey)));
    }

    public function test_rejects_missing_sign(): void
    {
        $params = $this->signed();
        unset($params['sign']);

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_garbage_sign(): void
    {
        $params = $this->signed();
        $params['sign'] = 'not-a-valid-signature';

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_non_success_trade_status_before_verifying(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['trade_status' => 'WAIT_BUYER_PAY'])));
        $this->assertFalse($this->plugin()->notify($this->signed(['trade_status' => 'TRADE_CLOSED'])));
    }

    public function test_rejects_when_public_key_is_invalid(): void
    {
        $plugin = $this->plugin(['public_key' => 'invalid-public-key']);

        $this->assertFalse($plugin->notify($this->signed()));
    }

    private function plugin(array $config = []): Plugin
    {
        $plugin = new Plugin('zhiyishou');
        $plugin->setConfig(array_merge([
            'app_id' => '2021000000000000',
            'private_key' => 'unused-in-notify',
            'public_key' => self::$publicKeyBody,
        ], $config));
        return $plugin;
    }

    /**
     * 按支付宝异步通知规则签名：去掉 sign / sign_type，按 key 排序 k=v 拼接，RSA2(SHA256) 签名后 base64。
     */
    private function signed(array $overrides = [], ?\OpenSSLAsymmetricKey $key = null): array
    {
        $params = array_merge([
            'app_id' => '2021000000000000',
            'notify_type' => 'trade_status_sync',
            'out_trade_no' => '2026120412345678',
            'trade_no' => '2026120422001400000000000001',
            'trade_status' => 'TRADE_SUCCESS',
            'total_amount' => '10.00',
            'subject' => 'XBoard - 订阅',
        ], $overrides);

        $signParams = $params;
        ksort($signParams);
        $parts = [];
        foreach ($signParams as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        openssl_sign(implode('&', $parts), $signature, $key ?? self::$privateKey, OPENSSL_ALGO_SHA256);
        $params['sign'] = base64_encode($signature);
        $params['sign_type'] = 'RSA2';
        return $params;
    }
}
