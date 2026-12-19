<?php

namespace Tests\Unit\Plugins;

use Plugin\Coinremitter\Plugin;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/plugins-core/Coinremitter/Plugin.php';

/**
 * 替换掉真实的 HTTP 请求：记录调用，按预设返回 CoinRemitter 接口响应。
 */
class FakeCoinRemitterPlugin extends Plugin
{
    public array $calls = [];
    public string|false $response = false;

    protected function apiPost(string $url, array $params): string|false
    {
        $this->calls[] = ['url' => $url, 'params' => $params];
        return $this->response;
    }
}

class CoinRemitterNotifyTest extends TestCase
{
    public function test_paid_invoice_confirmed_by_api_passes(): void
    {
        $plugin = $this->plugin();
        $plugin->response = $this->paidInvoice();

        $this->assertSame([
            'trade_no' => '2026120412345678',
            'callback_no' => 'INV-001',
        ], $plugin->notify($this->notification()));

        $this->assertCount(1, $plugin->calls);
        $this->assertSame('https://api.coinremitter.com/api/v1/USDTTRC20/get-invoice', $plugin->calls[0]['url']);
        $this->assertSame(['invoice_id' => 'INV-001'], $plugin->calls[0]['params']);
    }

    public function test_uses_erc20_endpoint_when_configured(): void
    {
        $plugin = $this->plugin(['network' => 'erc20']);
        $plugin->response = $this->paidInvoice();

        $this->assertIsArray($plugin->notify($this->notification()));
        $this->assertSame('https://api.coinremitter.com/api/v1/USDTERC20/get-invoice', $plugin->calls[0]['url']);
    }

    public function test_rejects_forged_callback_when_api_says_unpaid(): void
    {
        $plugin = $this->plugin();
        $plugin->response = $this->paidInvoice(['status_code' => 0]);

        $this->assertFalse($plugin->notify($this->notification()));
    }

    public function test_rejects_when_api_request_fails(): void
    {
        $plugin = $this->plugin();
        $plugin->response = false;

        $this->assertFalse($plugin->notify($this->notification()));
    }

    public function test_rejects_when_api_returns_error(): void
    {
        $plugin = $this->plugin();
        $plugin->response = json_encode(['success' => false, 'msg' => 'Invalid invoice']);

        $this->assertFalse($plugin->notify($this->notification()));
    }

    public function test_rejects_when_api_returns_non_json(): void
    {
        $plugin = $this->plugin();
        $plugin->response = '<html>502 Bad Gateway</html>';

        $this->assertFalse($plugin->notify($this->notification()));
    }

    public function test_rejects_unpaid_status_without_calling_api(): void
    {
        foreach (['0', '2', '3', ''] as $status) {
            $plugin = $this->plugin();
            $plugin->response = $this->paidInvoice();

            $this->assertFalse($plugin->notify($this->notification(['status_code' => $status])), "status_code={$status}");
            $this->assertCount(0, $plugin->calls);
        }
    }

    public function test_rejects_missing_invoice_id_or_trade_no(): void
    {
        $plugin = $this->plugin();
        $plugin->response = $this->paidInvoice();

        $this->assertFalse($plugin->notify($this->notification(['invoice_id' => ''])));
        $this->assertFalse($plugin->notify($this->notification(['custom_data1' => ''])));
        $this->assertCount(0, $plugin->calls);
    }

    public function test_rejects_paid_invoice_belonging_to_another_order(): void
    {
        // 攻击场景：拿一张已付的便宜账单 INV-001（属于订单 A），回调里把 custom_data1 改成订单 B
        $plugin = $this->plugin();
        $plugin->response = $this->paidInvoice(['custom_data1' => '2026120400000001']);

        $this->assertFalse($plugin->notify($this->notification(['custom_data1' => '2026120499999999'])));
    }

    public function test_rejects_when_invoice_has_no_order_number(): void
    {
        $plugin = $this->plugin();
        $plugin->response = json_encode(['success' => true, 'data' => ['status_code' => 1]]);

        $this->assertFalse($plugin->notify($this->notification()));
    }

    public function test_falls_back_to_invoice_name_for_order_number(): void
    {
        $plugin = $this->plugin();
        $plugin->response = json_encode(['success' => true, 'data' => [
            'status_code' => 1,
            'name' => 'StarLink-2026120412345678',
        ]]);

        $this->assertSame([
            'trade_no' => '2026120412345678',
            'callback_no' => 'INV-001',
        ], $plugin->notify($this->notification()));
    }

    public function test_rejects_when_api_returns_a_different_invoice(): void
    {
        $plugin = $this->plugin();
        $plugin->response = $this->paidInvoice(['invoice_id' => 'INV-999']);

        $this->assertFalse($plugin->notify($this->notification()));
    }

    private function paidInvoice(array $overrides = []): string
    {
        return json_encode(['success' => true, 'data' => array_merge([
            'invoice_id' => 'INV-001',
            'status_code' => 1,
            'custom_data1' => '2026120412345678',
        ], $overrides)]);
    }

    private function plugin(array $config = []): FakeCoinRemitterPlugin
    {
        $plugin = new FakeCoinRemitterPlugin('coin_remitter');
        $plugin->setConfig(array_merge([
            'api_key' => 'test-api-key',
            'api_password' => 'test-api-password',
        ], $config));
        return $plugin;
    }

    private function notification(array $overrides = []): array
    {
        return array_merge([
            'invoice_id' => 'INV-001',
            'status_code' => '1',
            'custom_data1' => '2026120412345678',
        ], $overrides);
    }
}
