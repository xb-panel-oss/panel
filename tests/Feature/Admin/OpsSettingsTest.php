<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\V2\Admin\InviteRewardController;
use App\Models\Server;
use App\Models\User;
use App\Services\InviteRewardService;
use App\Services\ServerService;
use App\Support\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 运营参数改为后台可配置：未设置时取代码默认值，保存后立即生效。
 */
class OpsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = [
        InviteRewardService::SETTING_MAX_HOLD,
        InviteRewardService::SETTING_VALID_DAYS,
        InviteRewardService::SETTING_MONTHLY_RESET_LIMIT,
        InviteRewardService::SETTING_TOPUP_RATE,
        InviteRewardService::SETTING_TOPUP_CAP_GB,
        InviteRewardService::SETTING_MIN_PAID_AMOUNT,
        InviteRewardService::SETTING_TRIAL_PLAN_ID,
        ServerService::SETTING_FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS,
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

    public function test_defaults_match_previous_constants(): void
    {
        $this->assertSame([
            'max_hold' => 3,
            'valid_days' => 30,
            'monthly_reset_limit' => 1,
            'topup_rate_percent' => 10.0,
            'topup_cap_gb' => 100.0,
            'min_paid_amount_yuan' => 10.0,
            'trial_plan_id' => 1,
            'fixed_credential_excluded_plan_ids' => [1],
        ], InviteRewardService::currentSettings());
    }

    public function test_save_config_converts_units_and_takes_effect(): void
    {
        $response = $this->controller()->saveConfig(Request::create('/', 'POST', [
            'max_hold' => 5,
            'valid_days' => 60,
            'monthly_reset_limit' => 2,
            'topup_rate_percent' => 15,
            'topup_cap_gb' => 50,
            'min_paid_amount_yuan' => 19.9,
            'trial_plan_id' => 3,
            'fixed_credential_excluded_plan_ids' => [3, 4, 3],
        ]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(5, InviteRewardService::maxHold());
        $this->assertSame(60, InviteRewardService::validDays());
        $this->assertSame(2, InviteRewardService::monthlyResetLimit());
        $this->assertEqualsWithDelta(0.15, InviteRewardService::topupRate(), 1e-9);
        $this->assertEqualsWithDelta(50.0, InviteRewardService::topupCapGb(), 1e-9);
        $this->assertSame(1990, InviteRewardService::minPaidAmount());
        $this->assertSame(3, InviteRewardService::trialPlanId());
        $this->assertSame([3, 4], ServerService::fixedCredentialExcludedPlanIds());
    }

    public function test_empty_excluded_plan_list_is_kept_empty(): void
    {
        $payload = InviteRewardService::currentSettings();
        $payload['fixed_credential_excluded_plan_ids'] = [];
        $this->controller()->saveConfig(Request::create('/', 'POST', $payload));

        $this->assertSame([], ServerService::fixedCredentialExcludedPlanIds());
    }

    public function test_invalid_config_is_rejected(): void
    {
        $payload = InviteRewardService::currentSettings();
        $payload['max_hold'] = 0;

        $this->expectException(ValidationException::class);
        $this->controller()->saveConfig(Request::create('/', 'POST', $payload));
    }

    public function test_excluded_plan_setting_controls_fixed_credential_nodes(): void
    {
        admin_setting([ServerService::SETTING_FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS => '7']);

        Server::create([
            'name' => 'resold-node',
            'type' => Server::TYPE_VMESS,
            'host' => '127.0.0.1',
            'port' => 443,
            'server_port' => 443,
            'rate' => '1',
            'group_ids' => ['1'],
            'show' => true,
            'protocol_settings' => ['fixed_uuid' => '11111111-2222-3333-4444-555555555555'],
        ]);

        $this->assertSame([], ServerService::getAvailableServers($this->makeUser(7)));
        $this->assertCount(1, ServerService::getAvailableServers($this->makeUser(1)), '套餐 1 不再被排除');
    }

    private function controller(): InviteRewardController
    {
        return new InviteRewardController();
    }

    private function makeUser(int $planId): User
    {
        static $n = 0;
        $n++;
        return User::create([
            'email' => "ops-{$n}-{$planId}@example.com",
            'password' => 'password',
            'uuid' => sprintf('00000000-0000-0000-0001-%012d', $n),
            'token' => md5("ops-{$n}-{$planId}"),
            'group_id' => 1,
            'plan_id' => $planId,
            'transfer_enable' => 1073741824,
        ]);
    }

    private function clearSettings(): void
    {
        $setting = app(Setting::class);
        foreach (self::KEYS as $key) {
            $setting->remove($key);
        }
    }
}
