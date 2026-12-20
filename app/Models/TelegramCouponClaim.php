<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Telegram 群领取专属优惠码的记录（账号、Telegram 各一次）
 *
 * @property int $id
 * @property int $user_id
 * @property int $telegram_id
 * @property int $coupon_id
 * @property string $code
 * @property int|null $chat_id
 * @property int $created_at
 * @property int $updated_at
 * @property-read Coupon|null $coupon
 */
class TelegramCouponClaim extends Model
{
    protected $table = 'v2_telegram_coupon_claim';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'user_id' => 'integer',
        'telegram_id' => 'integer',
        'coupon_id' => 'integer',
        'chat_id' => 'integer',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }
}
