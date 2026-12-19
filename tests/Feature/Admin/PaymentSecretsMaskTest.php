<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\V2\Admin\PaymentController;
use App\Models\Payment;
use App\Models\Plugin;
use App\Services\PaymentService;
use App\Services\Plugin\PluginConfigService;
use App\Services\Plugin\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 支付配置不再返回密钥明文：fetch / getPaymentForm 掩码回显，
 * save 发回掩码/空值/缺失时保持原值，只有真实新值才更新。
 * 另覆盖 PluginConfigService 的共享掩码逻辑。
 */
class PaymentSecretsMaskTest extends TestCase
{
    use RefreshDatabase;

    private const MASK = PluginConfigService::SENSITIVE_MASK;

    private const EPAY_CONFIG = [
        'url' => 'https://gateway-test.example.com/',
        'pid' => '10001',
        'key' => 'epay-key-test-1',
        'type' => 'alipay',
    ];

    private const ZHIYISHOU_CONFIG = [
        'app_id' => '2021000000000000',
        'private_key' => 'zhs-private-test-1',
        'public_key' => 'zhs-public-test-1',
        'product_name' => 'TestProduct',
        'agent_id' => 'agent-test-1',
        'agent_name' => 'AgentTest',
    ];

    private Payment $epay;
    private Payment $zhiyishou;

    protected function setUp(): void
    {
        parent::setUp();
        admin_setting(['app_url' => 'https://store.sp1128.top']);
        $this->seedPlugins();
        $now = time();
        $this->epay = Payment::forceCreate([
            'uuid' => str_repeat('a', 8),
            'payment' => 'EPay',
            'name' => '支付宝-YC',
            'config' => self::EPAY_CONFIG,
            'enable' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->zhiyishou = Payment::forceCreate([
            'uuid' => str_repeat('b', 8),
            'payment' => 'Zhiyishou',
            'name' => '支付宝智易收',
            'config' => self::ZHIYISHOU_CONFIG,
            'enable' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function tearDown(): void
    {
        app(\App\Support\Setting::class)->remove('app_url');
        parent::tearDown();
    }

    private function seedPlugins(): void
    {
        $now = time();
        foreach (['epay', 'zhiyishou'] as $code) {
            Plugin::forceCreate([
                'code' => $code,
                'name' => $code,
                'version' => '1.0.0',
                'type' => 'payment',
                'is_enabled' => 1,
                'config' => json_encode([]),
                'installed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        // 测试启动时应用已引导，Console Kernel 已把 pluginsInitialized 置 true，
        // 此时插件表还是空的；种子写好后必须复位标志再初始化，否则插件挂不上。
        $manager = app(PluginManager::class);
        $ref = new \ReflectionClass($manager);
        $flag = $ref->getProperty('pluginsInitialized');
        $flag->setAccessible(true);
        $flag->setValue($manager, false);
        $loaded = $ref->getProperty('loadedPlugins');
        $loaded->setAccessible(true);
        $loaded->setValue($manager, []);
        $manager->initializeEnabledPlugins();
    }

    public function test_fetch_masks_payment_secrets(): void
    {
        $data = $this->fetchPayments();

        $epay = $this->findPayment($data, 'EPay');
        $this->assertSame(self::MASK, $epay['config']['key'], 'EPay 通信密钥应返回掩码而非明文');
        $this->assertSame('10001', $epay['config']['pid'], '商户号不是密钥，不掩码');
        $this->assertSame('https://gateway-test.example.com/', $epay['config']['url']);

        $zhs = $this->findPayment($data, 'Zhiyishou');
        $this->assertSame(self::MASK, $zhs['config']['private_key'], '智易收私钥应返回掩码而非明文');
        $this->assertSame('zhs-public-test-1', $zhs['config']['public_key'], '支付宝平台公钥不是密钥，不掩码');
        $this->assertSame('2021000000000000', $zhs['config']['app_id']);
        $this->assertSame('agent-test-1', $zhs['config']['agent_id']);
    }

    public function test_form_masks_payment_secrets(): void
    {
        $epayForm = (new PaymentService('EPay', $this->epay->id))->form();
        $this->assertSame(self::MASK, $epayForm['key']['value'], '表单回显的通信密钥应掩码');
        $this->assertSame('10001', $epayForm['pid']['value']);

        $zhsForm = (new PaymentService('Zhiyishou', $this->zhiyishou->id))->form();
        $this->assertSame(self::MASK, $zhsForm['private_key']['value'], '表单回显的私钥应掩码');
        $this->assertSame('zhs-public-test-1', $zhsForm['public_key']['value']);
        $this->assertSame('agent-test-1', $zhsForm['agent_id']['value']);
    }

    public function test_save_with_mask_keeps_original(): void
    {
        $this->savePayment($this->epay->id, 'EPay', array_merge(self::EPAY_CONFIG, [
            'key' => self::MASK,
            'type' => 'wxpay',
        ]));

        $fresh = $this->epay->fresh();
        $this->assertSame('epay-key-test-1', $fresh->config['key'], '发回掩码时通信密钥不得被覆盖');
        $this->assertSame('wxpay', $fresh->config['type'], '普通字段应正常保存');
    }

    public function test_save_with_empty_keeps_original(): void
    {
        $this->savePayment($this->zhiyishou->id, 'Zhiyishou', array_merge(self::ZHIYISHOU_CONFIG, [
            'private_key' => '',
        ]));

        $this->assertSame('zhs-private-test-1', $this->zhiyishou->fresh()->config['private_key'], '发回空值时私钥不得被覆盖');
    }

    public function test_save_missing_secret_field_keeps_original(): void
    {
        // 模拟 form() 缺字段导致提交里根本没有该密钥：不得丢（2026-11-24 智易收教训）
        $config = self::EPAY_CONFIG;
        unset($config['key']);
        $this->savePayment($this->epay->id, 'EPay', $config);

        $this->assertSame('epay-key-test-1', $this->epay->fresh()->config['key'], '未提交的密钥字段应保持原值');
    }

    public function test_save_with_new_value_updates(): void
    {
        $this->savePayment($this->epay->id, 'EPay', array_merge(self::EPAY_CONFIG, [
            'key' => 'epay-key-test-2',
        ]));

        $this->assertSame('epay-key-test-2', $this->epay->fresh()->config['key'], '发回真实新值时应更新');
    }

    public function test_save_create_strips_mask(): void
    {
        $this->savePayment(null, 'EPay', array_merge(self::EPAY_CONFIG, [
            'key' => self::MASK,
        ]));

        $created = Payment::where('payment', 'EPay')->where('name', '支付宝-新建')->first();
        $this->assertNotNull($created);
        $this->assertSame('', $created->config['key'], '新建时库里没有原值，掩码不能落库');
    }

    public function test_secret_field_detection(): void
    {
        // 显式映射
        $this->assertTrue(PluginConfigService::isSecretField('epay', 'key'));
        $this->assertTrue(PluginConfigService::isSecretField('zhiyishou', 'private_key'));
        $this->assertTrue(PluginConfigService::isSecretField('btcpay', 'btcpay_api_key'));
        $this->assertTrue(PluginConfigService::isSecretField('coinremitter', 'api_password'));
        $this->assertTrue(PluginConfigService::isSecretField('mgate', 'mgate_app_secret'));
        // 非密钥字段不掩码：商户标识、平台公钥、网关地址
        $this->assertFalse(PluginConfigService::isSecretField('epay', 'pid'));
        $this->assertFalse(PluginConfigService::isSecretField('epay', 'url'));
        $this->assertFalse(PluginConfigService::isSecretField('zhiyishou', 'public_key'));
        $this->assertFalse(PluginConfigService::isSecretField('zhiyishou', 'agent_id'));
        // 启发式兜底：插件代码未知时，名字像密钥的字段照样盖住
        $this->assertTrue(PluginConfigService::isSecretField('', 'key'));
        $this->assertTrue(PluginConfigService::isSecretField('', 'some_api_key'));
        $this->assertTrue(PluginConfigService::isSecretField('', 'webhook_secret'));
        $this->assertFalse(PluginConfigService::isSecretField('', 'merchant_id'));
    }

    public function test_merge_secrets_for_save(): void
    {
        $stored = ['key' => 'real-key', 'pid' => '10001', 'url' => 'https://x/'];

        // 掩码 / 空值 / 缺失都保持原值
        $merged = PluginConfigService::mergeSecretsForSave('epay', ['key' => self::MASK, 'pid' => '10002'], $stored);
        $this->assertSame('real-key', $merged['key']);
        $this->assertSame('10002', $merged['pid']);

        $merged = PluginConfigService::mergeSecretsForSave('epay', ['key' => '', 'pid' => '10002'], $stored);
        $this->assertSame('real-key', $merged['key']);

        $merged = PluginConfigService::mergeSecretsForSave('epay', ['pid' => '10002'], $stored);
        $this->assertSame('real-key', $merged['key']);

        // 真实新值更新
        $merged = PluginConfigService::mergeSecretsForSave('epay', ['key' => 'new-key', 'pid' => '10002'], $stored);
        $this->assertSame('new-key', $merged['key']);

        // 库里没有原值时掩码置空，不落库
        $merged = PluginConfigService::mergeSecretsForSave('epay', ['key' => self::MASK, 'pid' => '10002'], []);
        $this->assertSame('', $merged['key']);
    }

    /**
     * @return array fetch 返回的 data 部分（支付方式列表）
     */
    private function fetchPayments(): array
    {
        $response = (new PaymentController())->fetch();
        $this->assertSame(200, $response->getStatusCode());
        $decoded = json_decode((string) $response->getContent(), true);
        $this->assertSame('success', $decoded['status']);
        return $decoded['data'];
    }

    private function findPayment(array $data, string $method): array
    {
        foreach ($data as $row) {
            if (($row['payment'] ?? null) === $method) {
                return $row;
            }
        }
        $this->fail("fetch 结果里找不到 {$method}");
    }

    private function savePayment(?int $id, string $method, array $config): void
    {
        $payload = [
            'name' => $id ? '支付宝-YC' : '支付宝-新建',
            'payment' => $method,
            'config' => $config,
        ];
        if ($id) {
            $payload['id'] = $id;
        }
        $request = Request::create('/', 'POST', $payload);
        $response = (new PaymentController())->save($request);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $decoded = json_decode((string) $response->getContent(), true);
        $this->assertSame('success', $decoded['status']);
    }
}
