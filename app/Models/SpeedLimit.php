<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 限速记录：一行是一次限速，ended_at 为空表示仍在生效。
 *
 * @property int $id
 * @property int $user_id
 * @property string $source manual / burst / usage / share
 * @property int|null $rule_id
 * @property int $speed_limit Mbps
 * @property string|null $reason
 * @property int|null $admin_id
 * @property int $started_at
 * @property int|null $expires_at
 * @property int|null $ended_at
 * @property string|null $end_reason expired / released / cleared
 * @property-read User|null $user
 * @property-read SpeedRule|null $rule
 */
class SpeedLimit extends Model
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_SHARE = 'share';

    /** 不受「自动降速总开关」和降速规则控制的来源 */
    public const DIRECT_SOURCES = [self::SOURCE_MANUAL, self::SOURCE_SHARE];

    public const SOURCE_NAMES = [
        'manual' => '手动限速',
        'share' => '多处同时使用',
        SpeedRule::TYPE_BURST => '突发高流量',
        SpeedRule::TYPE_USAGE => '周期用量',
    ];

    public const END_EXPIRED = 'expired';
    public const END_RELEASED = 'released';
    public const END_CLEARED = 'cleared';

    public $timestamps = false;
    protected $table = 'v2_speed_limit';
    protected $guarded = ['id'];
    protected $casts = [
        'speed_limit' => 'integer',
        'started_at' => 'integer',
        'expires_at' => 'integer',
        'ended_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(SpeedRule::class, 'rule_id');
    }

    /** @param \Illuminate\Database\Eloquent\Builder<SpeedLimit> $query */
    public function scopeActive($query, ?int $now = null)
    {
        $now ??= time();
        return $query->whereNull('ended_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now));
    }
}
