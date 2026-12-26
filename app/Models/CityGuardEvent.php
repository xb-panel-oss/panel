<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 明显异常自动处理记录：一行是一次触发（24h 内源 IP/城市数超阈值）和当时采取的处理。
 *
 * @property int $id
 * @property int $user_id
 * @property string $source subscribe 订阅拉取 / node 节点连接
 * @property string $action observe 只记录 / pending 待人工审核 / dismissed 审核放行 / reset 重置订阅链接 / suspend 暂时取消订阅（不封号）；ban 为旧版封号记录
 * @property int $ip_count 24h 内不同源 IP 数（已排除机房/自有 IP）
 * @property int $city_count 24h 内不同城市数
 * @property list<string>|null $ips
 * @property list<string>|null $cities
 * @property int $created_at
 * @property-read User|null $user
 */
class CityGuardEvent extends Model
{
    public const ACTION_OBSERVE = 'observe';
    public const ACTION_PENDING = 'pending';
    public const ACTION_DISMISSED = 'dismissed';
    public const ACTION_BAN = 'ban';
    public const ACTION_SUSPEND = 'suspend';
    public const ACTION_RESET = 'reset';

    public $timestamps = false;
    protected $table = 'v2_city_guard_event';
    protected $guarded = ['id'];
    protected $casts = [
        'user_id' => 'integer',
        'ip_count' => 'integer',
        'city_count' => 'integer',
        'ips' => 'array',
        'cities' => 'array',
        'created_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
