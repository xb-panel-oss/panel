<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $ip
 * @property string|null $ua
 * @property string $method
 * @property bool $success
 * @property bool $is_admin
 * @property int $created_at
 */
class LoginLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'v2_login_log';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'success' => 'boolean', 'is_admin' => 'boolean',
    ];
}
