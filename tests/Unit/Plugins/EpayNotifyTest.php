<?php

namespace Tests\Unit\Plugins;

use Plugin\Epay\Plugin;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Epay/Plugin.php';

class EpayNotifyTest extends TestCase
{
    private const KEY = 'test-secret-key';
    private const PID = '1001';

    public function test_valid_notification_passes_and_strips_trade_no_suffix(): void
    {
        $params = $this->signed([
            'out_trade_no' => '2026120412345678-17331234561234',
        ]);

        $this->assertSame([
            'trade_no' => '2026120412345678',
            'callback_no' => 'EP20261204000001',
            'amount' => 1000,
        ], $this->plugin()->notify($params));
    }

    /**
     * 商品名 name 可以含 &（EPay 签名串不做 URL 编码，商品名天然可能带 &），
     * 只要不含 = 和换行就不影响验签。与 22b927a「兼容商品名含&」一致。
     */
    public function test_name_may_contain_ampersand(): void
    {
        $this->assertIsArray($this->plugin()->notify($this->signed(['name' => '订阅 Pro & 年付'])));
    }

    /**
     * 回归测试：2026-12-17 签名串注入事故。攻击者在回调参数值里塞 = 拼出
     * 「键=值」重塑签名串、复用下单链接里公开的 sign 冒充验签。防护要求任一
     * 参数值含 = 或换行即整体拒绝——没有 = 就无法注入新的键值对。
     *
     * @dataProvider injectionCharProvider
     */
    public function test_rejects_value_containing_equals_or_newline(string $injected): void
    {
        foreach (['name', 'trade_no', 'out_trade_no', 'type', 'money'] as $field) {
            $params = $this->signed([$field => $injected]);
            $this->assertFalse(
                $this->plugin()->notify($params),
                "含注入字符的 {$field} 必须被拒绝"
            );
        }
    }

    public static function injectionCharProvider(): array
    {
        return [
            '含 = 号' => ['a=b'],
            '注入状态与流水号' => ['x&trade_no=FAKE999&trade_status=TRADE_SUCCESS'],
            '含回车换行' => ["line1\r\nline2"],
            '仅含换行' => ["a\nb"],
        ];
    }

    /**
     * 核心防线：下单时生成的签名串里含 notify_url、return_url 字段，它们不在
     * 回调白名单内。攻击者想复用下单公开的 sign，回调必须带这些字段，一律被拒，
     * 重放路径不存在。任何白名单外字段都拒绝。
     *
     * @dataProvider unknownFieldProvider
     */
    public function test_rejects_unknown_field(string $field, string $value): void
    {
        $params = $this->signed();
        $params[$field] = $value;
        // 重新对含该字段的参数签名，确保即便签名“正确”也因白名单被拒
        $params = $this->resign($params);
        $this->assertFalse($this->plugin()->notify($params), "白名单外字段 {$field} 必须被拒绝");
    }

    public static function unknownFieldProvider(): array
    {
        return [
            'notify_url' => ['notify_url', 'https://x/api'],
            'return_url' => ['return_url', 'https://x/'],
            '任意未知字段' => ['attach', 'anything'],
        ];
    }

    public function test_rejects_malformed_out_trade_no(): void
    {
        // out_trade_no 必须是 数字 或 数字-数字；字母等非法
        $this->assertFalse($this->plugin()->notify($this->signed(['out_trade_no' => 'abc123'])));
    }

    public function test_rejects_malformed_trade_no(): void
    {
        // trade_no 只允许字母数字下划线连字符
        $this->assertFalse($this->plugin()->notify($this->signed(['trade_no' => 'EP 001'])));
    }

    public function test_rejects_missing_money(): void
    {
        $params = $this->signed();
        unset($params['money']);
        // 缺金额的回调会导致上层跳过金额核对，必须直接拒绝（事故附带问题）。
        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_malformed_money(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['money' => 'free'])));
    }

    public function test_trade_no_without_suffix_is_kept_as_is(): void
    {
        $result = $this->plugin()->notify($this->signed(['out_trade_no' => '2026120412345678']));

        $this->assertSame('2026120412345678', $result['trade_no']);
    }

    public function test_empty_values_do_not_participate_in_signature(): void
    {
        $params = $this->signed();
        $params['param'] = '';
        $params['extra'] = null;

        $this->assertIsArray($this->plugin()->notify($params));
    }

    public function test_rejects_wrong_signature(): void
    {
        $params = $this->signed();
        $params['sign'] = md5('forged');

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_tampered_amount(): void
    {
        $params = $this->signed();
        $params['money'] = '0.01';

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_signature_made_with_other_key(): void
    {
        $params = $this->signed([], 'another-key');

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_pid_mismatch(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['pid' => '9999'])));
    }

    public function test_rejects_non_success_trade_status(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['trade_status' => 'WAIT_BUYER_PAY'])));
    }

    public function test_rejects_non_md5_sign_type(): void
    {
        $params = $this->signed();
        $params['sign_type'] = 'RSA';

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_when_key_not_configured(): void
    {
        $plugin = $this->plugin(['key' => '']);

        $this->assertFalse($plugin->notify($this->signed([], '')));
    }

    public function test_rejects_missing_sign(): void
    {
        $params = $this->signed();
        unset($params['sign']);

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_rejects_missing_trade_no(): void
    {
        $this->assertFalse($this->plugin()->notify($this->signed(['trade_no' => ''])));
    }

    public function test_rejects_array_values(): void
    {
        $params = $this->signed();
        $params['money'] = ['1.00'];

        $this->assertFalse($this->plugin()->notify($params));
    }

    public function test_pay_money_is_rounded_to_two_decimals(): void
    {
        foreach ([2888.4, 2888.5, 2888.6] as $cents) {
            $result = $this->plugin(['fee_inclusive' => '1'])->pay([
                'trade_no' => '2026122712345678',
                'total_amount' => $cents,
                'handling_amount' => 0,
                'notify_url' => 'https://example.com/notify',
                'return_url' => 'https://example.com/',
            ]);
            parse_str(parse_url($result['data'], PHP_URL_QUERY), $query);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $query['money']);
        }
        $result = $this->plugin(['fee_inclusive' => '1'])->pay([
            'trade_no' => '2026122712345678', 'total_amount' => 2888.6, 'handling_amount' => 0,
            'notify_url' => 'https://example.com/notify', 'return_url' => 'https://example.com/',
        ]);
        parse_str(parse_url($result['data'], PHP_URL_QUERY), $query);
        $this->assertSame('28.89', $query['money']);
    }

    private function plugin(array $config = []): Plugin
    {
        $plugin = new Plugin('epay');
        $plugin->setConfig(array_merge([
            'url' => 'https://pay.example.com',
            'pid' => self::PID,
            'key' => self::KEY,
        ], $config));
        return $plugin;
    }

    /**
     * 按 EPay V1 规则签名：去掉空值、按 key 排序、k=v 拼接（不做 URL 编码）后拼密钥取 MD5。
     */
    private function signed(array $overrides = [], string $key = self::KEY): array
    {
        $params = array_merge([
            'pid' => self::PID,
            'trade_no' => 'EP20261204000001',
            'out_trade_no' => '2026120412345678-17331234561234',
            'type' => 'alipay',
            'name' => '2026120412345678',
            'money' => '10.00',
            'trade_status' => 'TRADE_SUCCESS',
        ], $overrides);

        $signParams = array_filter($params, fn($v) => $v !== '' && $v !== null);
        ksort($signParams);
        $parts = [];
        foreach ($signParams as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        $params['sign'] = md5(implode('&', $parts) . $key);
        $params['sign_type'] = 'MD5';
        return $params;
    }

    /**
     * 对已有参数（可能新增了字段）重新签名，模拟一个“签名正确”但字段非法的回调。
     */
    private function resign(array $params, string $key = self::KEY): array
    {
        unset($params['sign'], $params['sign_type']);
        $signParams = array_filter($params, fn($v) => $v !== '' && $v !== null);
        ksort($signParams);
        $parts = [];
        foreach ($signParams as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        $params['sign'] = md5(implode('&', $parts) . $key);
        $params['sign_type'] = 'MD5';
        return $params;
    }
}
