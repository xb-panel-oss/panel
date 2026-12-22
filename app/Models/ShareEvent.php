<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 防共享记录。
 *
 * @property int $id
 * @property int $user_id
 * @property string $action observe / remind / limit / reset
 * @property int $networks 同时使用的不同网络数
 * @property int $allowed 当时允许的网络数
 * @property list<string>|null $ips
 * @property int $started_at
 * @property int $duration_minutes
 * @property int|null $speed_limit_id
 * @property int|null $admin_id
 * @property int|null $ignored_at
 * @property int $created_at
 * @property-read User|null $user
 */
class ShareEvent extends Model
{
    public const ACTION_OBSERVE = 'observe';
    public const ACTION_REMIND = 'remind';
    public const ACTION_LIMIT = 'limit';
    public const ACTION_RESET = 'reset';

    public $timestamps = false;
    protected $table = 'v2_share_event';
    protected $guarded = ['id'];
    protected $casts = [
        'user_id' => 'integer',
        'networks' => 'integer',
        'allowed' => 'integer',
        'ips' => 'array',
        'started_at' => 'integer',
        'duration_minutes' => 'integer',
        'speed_limit_id' => 'integer',
        'admin_id' => 'integer',
        'ignored_at' => 'integer',
        'created_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
