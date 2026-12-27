<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 流量加油包商品
 *
 * @property int $id
 * @property string $name
 * @property int $traffic_gb
 * @property int $price 价格（分）
 * @property array<int,int>|null $plan_ids 可购买的套餐，空 = 全部
 * @property bool $show
 * @property int $sort
 */
class TrafficPack extends Model
{
    protected $table = 'v2_traffic_pack';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'traffic_gb' => 'integer',
        'price' => 'integer',
        'plan_ids' => 'array',
        'show' => 'boolean',
        'sort' => 'integer',
    ];

    public function availableForPlan(int $planId): bool
    {
        $ids = array_map('intval', $this->plan_ids ?? []);
        return !$ids || in_array($planId, $ids, true);
    }
}
