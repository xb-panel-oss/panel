<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $tag
 * @property int $created_at
 */
class UserTag extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'v2_user_tag';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = ['created_at' => 'timestamp'];
}
