<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $filename
 * @property int $size
 * @property string $status
 * @property string $trigger
 * @property int|null $operator_id
 * @property string|null $remote_status
 * @property string|null $remote_key
 * @property bool $local_deleted
 * @property string|null $error
 * @property int|null $duration_ms
 * @property int $created_at
 * @property int|null $finished_at
 */
class Backup extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    protected $table = 'v2_backup';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'finished_at' => 'integer',
        'size' => 'integer',
        'local_deleted' => 'boolean',
    ];
}
