<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 自动降速规则。
 *
 * @property int $id
 * @property string $name
 * @property string $type burst=短时间用量过大临时降速，usage=本周期用量超过比例后降速
 * @property bool $enabled
 * @property array<int, int>|null $plan_ids 适用套餐，null 为全部
 * @property int $speed_limit 降到的速度（Mbps）
 * @property array<string, mixed>|null $params burst: window_minutes/threshold_gb/duration_minutes；usage: percent
 * @property int $created_at
 * @property int $updated_at
 */
class SpeedRule extends Model
{
    public const TYPE_BURST = 'burst';
    public const TYPE_USAGE = 'usage';

    public const TYPE_NAMES = [
        self::TYPE_BURST => '突发高流量',
        self::TYPE_USAGE => '周期用量',
    ];

    protected $table = 'v2_speed_rule';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'enabled' => 'boolean',
        'plan_ids' => 'array',
        'params' => 'array',
        'speed_limit' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function appliesToPlan(?int $planId): bool
    {
        $ids = $this->plan_ids;
        if (empty($ids)) {
            return true;
        }
        return $planId !== null && in_array($planId, array_map('intval', $ids), true);
    }

    public function param(string $key, int|float $default): int|float
    {
        $v = $this->params[$key] ?? null;
        return is_numeric($v) ? $v + 0 : $default;
    }
}
