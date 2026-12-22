<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $node_id
 * @property string $ip
 * @property int $first_seen_at
 * @property int $last_seen_at
 * @property int $seen_count
 */
class NodeConnectionLog extends Model
{
    public $timestamps = false;

    protected $table = 'v2_node_connection_log';
    protected $guarded = ['id'];
}
