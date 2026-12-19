<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 余额充值单
 *
 * @property int $id
 * @property int $user_id
 * @property string $trade_no
 * @property int $amount
 * @property int $bonus_amount
 * @property int|null $payment_id
 * @property int|null $handling_amount
 * @property int $status
 * @property string|null $callback_no
 * @property int|null $paid_at
 * @property int $created_at
 * @property int $updated_at
 *
 * @property-read User|null $user
 * @property-read Payment|null $payment
 */
class RechargeOrder extends Model
{
    // 和 Order 的待支付状态取同一个值，支付插件的查单逻辑可以共用
    public const STATUS_PENDING = 0;
    public const STATUS_PAID = 1;

    protected $table = 'v2_recharge_order';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'amount' => 'integer',
        'bonus_amount' => 'integer',
        'status' => 'integer',
        'payment_id' => 'integer',
        'handling_amount' => 'integer',
        'paid_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
