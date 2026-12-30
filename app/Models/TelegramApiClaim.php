<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Telegram 群友领取内测 API Key 的记录（一行一个预生成 Key）。
 * telegram_id 为空 = 还在池子里未被领取；领取后记下领取人，一人一份。
 *
 * @property int $id
 * @property int|null $telegram_id
 * @property string $api_key
 * @property string|null $key_name
 * @property int|null $claimed_at
 * @property int $created_at
 * @property int $updated_at
 */
class TelegramApiClaim extends Model
{
    protected $table = 'v2_telegram_api_claim';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'claimed_at' => 'timestamp',
        'telegram_id' => 'integer',
    ];
}
