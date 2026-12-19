<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $ip
 * @property string|null $ua
 * @property string|null $client
 * @property int $created_at
 */
class SubscribeLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'v2_subscribe_log';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        
    ];
}
