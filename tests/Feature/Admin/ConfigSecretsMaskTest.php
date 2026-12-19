<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\V2\Admin\ConfigController;
use App\Http\Requests\Admin\ConfigSave;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * getConfig 不再返回密钥明文；save 发回掩码/空值时保持原值，只有真实新值才更新。
 */
class ConfigSecretsMaskTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_KEYS = [
        'email_password',
        'telegram_bot_token',
        'server_token',
        'recaptcha_key',
        'recaptcha_v3_secret_key',
        'turnstile_secret_key',
    ];

    private const SECRET_VALUES = [
        'email_password' => 'smtp-pass-1',
        'telegram_bot_token' => 'tg-token-1',
        'server_token' => 'server-token-12345678',
        'recaptcha_key' => 'recaptcha-secret-1',
        'recaptcha_v3_secret_key' => 'recaptcha-v3-secret-1',
        'turnstile_secret_key' => 'turnstile-secret-1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSettings();
    }

    protected function tearDown(): void
    {
        // 设置有 Redis 缓存，不随数据库回滚，必须清掉，避免影响其他测试
        $this->clearSettings();
        parent::tearDown();
    }

    public function test_fetch_masks_set_secrets(): void
    {
        admin_setting(self::SECRET_VALUES);
        admin_setting(['email_username' => 'mail-user', 'recaptcha_site_key' => 'site-key-1']);

        $data = $this->fetchData();

        foreach (self::SECRET_KEYS as $key) {
            $this->assertSame(ConfigController::SENSITIVE_MASK, $this->findKey($data, $key), "{$key} 应返回掩码而非明文");
        }
        // 非密钥字段不受影响
        $this->assertSame('mail-user', $this->findKey($data, 'email_username'));
        // 公开的 site key 不是密钥，不掩码
        $this->assertSame('site-key-1', $this->findKey($data, 'recaptcha_site_key'));
    }

    public function test_fetch_single_key_masks_secrets(): void
    {
        admin_setting(self::SECRET_VALUES);

        $data = $this->fetchData('email');

        $this->assertSame(ConfigController::SENSITIVE_MASK, $data['email']['email_password']);
        $this->assertArrayNotHasKey('telegram', $data);
    }

    public function test_fetch_returns_empty_for_unset_secrets(): void
    {
        $data = $this->fetchData();

        foreach (self::SECRET_KEYS as $key) {
            $this->assertEmpty($this->findKey($data, $key), "{$key} 未设置时应返回空而非掩码");
        }
    }

    public function test_save_with_mask_keeps_original(): void
    {
        admin_setting(self::SECRET_VALUES);

        $payload = array_fill_keys(self::SECRET_KEYS, ConfigController::SENSITIVE_MASK);
        $payload['app_name'] = 'NewName';
        $this->save($payload);

        foreach (self::SECRET_VALUES as $key => $value) {
            $this->assertSame($value, admin_setting($key), "{$key} 发回掩码时不得被覆盖");
        }
        $this->assertSame('NewName', admin_setting('app_name'), '普通字段应正常保存');
    }

    public function test_save_with_empty_keeps_original(): void
    {
        admin_setting(self::SECRET_VALUES);

        $payload = array_fill_keys(self::SECRET_KEYS, '');
        $this->save($payload);

        foreach (self::SECRET_VALUES as $key => $value) {
            $this->assertSame($value, admin_setting($key), "{$key} 发回空值时不得被覆盖");
        }
    }

    public function test_save_with_new_value_updates(): void
    {
        admin_setting(self::SECRET_VALUES);

        $this->save([
            'email_password' => 'smtp-pass-2',
            'telegram_bot_token' => 'tg-token-2',
            'server_token' => 'server-token-87654321',
        ]);

        $this->assertSame('smtp-pass-2', admin_setting('email_password'));
        $this->assertSame('tg-token-2', admin_setting('telegram_bot_token'));
        $this->assertSame('server-token-87654321', admin_setting('server_token'));
        // 未提交的密钥字段不受影响
        $this->assertSame('recaptcha-secret-1', admin_setting('recaptcha_key'));
    }

    public function test_save_empty_when_unset_stays_unset(): void
    {
        $this->save(array_fill_keys(self::SECRET_KEYS, ''));

        foreach (self::SECRET_KEYS as $key) {
            $this->assertEmpty(admin_setting($key), "{$key} 未设置时发回空值应继续为空");
        }
    }

    public function test_resolve_telegram_token_uses_stored_on_mask(): void
    {
        admin_setting(['telegram_bot_token' => 'tg-token-1']);
        $controller = new ConfigController();
        $method = new \ReflectionMethod($controller, 'resolveTelegramBotToken');
        $method->setAccessible(true);

        $this->assertSame('tg-token-1', $method->invoke($controller, ConfigController::SENSITIVE_MASK));
        $this->assertSame('tg-token-1', $method->invoke($controller, ''));
        $this->assertSame('tg-token-1', $method->invoke($controller, null));
        $this->assertSame('tg-token-2', $method->invoke($controller, 'tg-token-2'));
    }

    /**
     * @return array fetch 返回的 data 部分（按分组嵌套）
     */
    private function fetchData(?string $key = null): array
    {
        $params = $key !== null ? ['key' => $key] : [];
        $response = (new ConfigController())->fetch(Request::create('/', 'GET', $params));
        $this->assertSame(200, $response->getStatusCode());
        $decoded = json_decode((string) $response->getContent(), true);
        $this->assertSame('success', $decoded['status']);
        return $decoded['data'];
    }

    private function findKey(array $data, string $key): mixed
    {
        foreach ($data as $group) {
            if (is_array($group) && array_key_exists($key, $group)) {
                return $group[$key];
            }
        }
        $this->fail("fetch 结果里找不到 {$key}");
    }

    private function save(array $payload): void
    {
        $request = ConfigSave::create('/', 'POST', $payload);
        $request->setContainer(app());
        // 手动构造的 FormRequest 不走路由中间件，validator 为空，需自行挂上
        $factory = app(\Illuminate\Contracts\Validation\Factory::class);
        $request->setValidator($factory->make(
            $request->all(),
            $request->rules(),
            $request->messages()
        ));
        $response = (new ConfigController())->save($request);
        $this->assertSame(200, $response->getStatusCode());
    }

    private function clearSettings(): void
    {
        $setting = app(Setting::class);
        foreach (array_merge(self::SECRET_KEYS, ['email_username', 'recaptcha_site_key', 'app_name']) as $key) {
            $setting->remove($key);
        }
    }
}
