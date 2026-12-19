<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\RequestLog;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\AuditLogRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 后台操作日志不能明文记录 SMTP 密码、Telegram 令牌、支付密钥等敏感值。
 */
class AuditLogRedactTest extends TestCase
{
    use RefreshDatabase;

    private const MASK = AuditLogRedactor::MASK;

    private function makeAdmin(): User
    {
        return User::create([
            'email' => 'admin-audit@example.com',
            'password' => password_hash('x', PASSWORD_DEFAULT),
            'uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'token' => 'tok' . bin2hex(random_bytes(8)),
            'is_admin' => 1,
        ]);
    }

    private function logRequest(string $path, array $payload): array
    {
        $admin = $this->makeAdmin();
        $request = Request::create('/api/v2/admin/' . $path, 'POST', $payload);
        $request->setUserResolver(fn () => $admin);

        (new RequestLog())->handle($request, fn () => response('ok'));

        $log = AdminAuditLog::latest('id')->firstOrFail();
        return json_decode($log->request_data, true);
    }

    public function test_config_save_secrets_are_masked(): void
    {
        $data = $this->logRequest('config/save', [
            'app_name' => 'Xboard',
            'email_password' => 'smtp-pass-PLAIN',
            'telegram_bot_token' => '123:tg-PLAIN',
            'server_token' => 'server-token-PLAIN-123',
            'recaptcha_key' => 'recaptcha-PLAIN',
            'recaptcha_v3_secret_key' => 'v3-PLAIN',
            'recaptcha_v3_site_key' => 'site-key-public',
            'turnstile_secret_key' => 'turnstile-PLAIN',
            'turnstile_site_key' => 'turnstile-site-public',
            'password_limit_count' => 5,
            'email_username' => 'mailer@example.com',
        ]);

        foreach (['email_password', 'telegram_bot_token', 'server_token', 'recaptcha_key', 'recaptcha_v3_secret_key', 'turnstile_secret_key'] as $key) {
            $this->assertSame(self::MASK, $data[$key], "{$key} 应被脱敏");
        }
        // 非密钥字段原样保留，便于审计
        $this->assertSame('Xboard', $data['app_name']);
        $this->assertSame('site-key-public', $data['recaptcha_v3_site_key']);
        $this->assertSame('turnstile-site-public', $data['turnstile_site_key']);
        $this->assertSame('5', (string) $data['password_limit_count']);
        $this->assertSame('mailer@example.com', $data['email_username']);
        $this->assertStringNotContainsString('PLAIN', json_encode($data));
    }

    public function test_nested_payment_and_plugin_config_secrets_are_masked(): void
    {
        $data = $this->logRequest('payment/save', [
            'name' => '支付宝',
            'payment' => 'AlipayF2f',
            'config' => [
                'app_id' => '2021000',
                'private_key' => 'MIIE-PRIVATE-PLAIN',
                'public_key' => 'MIIB-PUBLIC',
                'key' => 'epay-key-PLAIN',
                'api_password' => 'coinremitter-PLAIN',
                'mgate_app_secret' => 'mgate-PLAIN',
                'btcpay_webhook_key' => 'webhook-PLAIN',
                'deep' => ['bot_token' => 'nested-PLAIN', 'title' => 'hi'],
            ],
        ]);

        $this->assertSame('2021000', $data['config']['app_id']);
        $this->assertSame('MIIB-PUBLIC', $data['config']['public_key']);
        $this->assertSame(self::MASK, $data['config']['private_key']);
        $this->assertSame(self::MASK, $data['config']['key']);
        $this->assertSame(self::MASK, $data['config']['deep']['bot_token']);
        $this->assertSame('hi', $data['config']['deep']['title']);
        $this->assertStringNotContainsString('PLAIN', json_encode($data));
    }

    public function test_user_password_and_node_credentials_are_masked_and_empty_values_kept(): void
    {
        $data = $this->logRequest('server/manage/save', [
            'name' => 'node-1',
            'fixed_uuid' => '11111111-2222-3333-4444-555555555555',
            'fixed_password' => 'fixed-PLAIN',
            'password' => 'user-PLAIN',
            'email_password' => '',
        ]);

        $this->assertSame(self::MASK, $data['fixed_uuid']);
        $this->assertSame(self::MASK, $data['fixed_password']);
        $this->assertSame(self::MASK, $data['password']);
        // 空值不掩码：能看出是「清空/未填」
        $this->assertSame('', $data['email_password'] ?? '');
        $this->assertSame('node-1', $data['name']);
    }

    public function test_redact_command_cleans_existing_plaintext_logs(): void
    {
        $plain = json_encode(['email_password' => 'old-PLAIN', 'config' => ['key' => 'old-key-PLAIN', 'pid' => '1001']], JSON_UNESCAPED_UNICODE);
        $clean = json_encode(['app_name' => 'Xboard'], JSON_UNESCAPED_UNICODE);
        $base = ['admin_id' => 1, 'action' => 'config.save', 'method' => 'POST', 'uri' => '/x', 'ip' => '127.0.0.1', 'created_at' => 1000, 'updated_at' => 1000];
        AdminAuditLog::insert([
            $base + ['request_data' => $plain],
            $base + ['request_data' => $clean],
            $base + ['request_data' => null],
            $base + ['request_data' => 'not-json'],
        ]);

        $this->artisan('audit-log:redact', ['--dry-run' => true])
            ->expectsOutputToContain('需要脱敏 1 行')
            ->assertSuccessful();
        $this->assertStringContainsString('old-PLAIN', AdminAuditLog::orderBy('id')->first()->request_data);

        $this->artisan('audit-log:redact')
            ->expectsOutputToContain('已脱敏 1 行')
            ->assertSuccessful();

        $rows = AdminAuditLog::orderBy('id')->get();
        $first = json_decode($rows[0]->request_data, true);
        $this->assertSame(self::MASK, $first['email_password']);
        $this->assertSame(self::MASK, $first['config']['key']);
        $this->assertSame('1001', $first['config']['pid']);
        $this->assertSame(1000, (int) $rows[0]->getRawOriginal('updated_at'));
        $this->assertSame($clean, $rows[1]->request_data);
        $this->assertNull($rows[2]->request_data);
        $this->assertSame('not-json', $rows[3]->request_data);

        // 可重复执行
        $this->artisan('audit-log:redact')->expectsOutputToContain('已脱敏 0 行')->assertSuccessful();
    }
}
