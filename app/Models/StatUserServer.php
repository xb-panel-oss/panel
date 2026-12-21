<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 用户在单个节点上每小时的计费流量，见迁移 create_v2_stat_user_server_table。
 *
 * @property int $user_id
 * @property int $server_id
 * @property int $record_at
 * @property int $u
 * @property int $d
 * @property int $last_at
 */
class StatUserServer extends Model
{
    protected $table = 'v2_stat_user_server';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'user_id' => 'integer',
        'server_id' => 'integer',
        'record_at' => 'integer',
        'u' => 'integer',
        'd' => 'integer',
        'last_at' => 'integer',
    ];
}
