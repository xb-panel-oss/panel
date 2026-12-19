<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property int $amount
 * @property int $balance_before
 * @property int $balance_after
 * @property string|null $trade_no
 * @property int|null $operator_id
 * @property string|null $remark
 * @property int $created_at
 */
class BalanceLog extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_ADMIN = 'admin';
    public const TYPE_ORDER_DEDUCT = 'order_deduct';
    public const TYPE_ORDER_CANCEL = 'order_cancel';
    public const TYPE_SURPLUS = 'surplus';
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_COMMISSION_TRANSFER = 'commission_transfer';
    public const TYPE_GIFT_CARD = 'gift_card';
    public const TYPE_LOTTERY = 'lottery';
    public const TYPE_RECHARGE = 'recharge';
    public const TYPE_OTHER = 'other';

    public const TYPE_NAMES = [
        self::TYPE_ADMIN => '后台调整',
        self::TYPE_ORDER_DEDUCT => '下单抵扣',
        self::TYPE_ORDER_CANCEL => '取消订单退回',
        self::TYPE_SURPLUS => '升级折抵返还',
        self::TYPE_COMMISSION => '佣金入账',
        self::TYPE_COMMISSION_TRANSFER => '佣金转余额',
        self::TYPE_GIFT_CARD => '礼品卡',
        self::TYPE_LOTTERY => '抽奖奖品',
        self::TYPE_RECHARGE => '余额充值',
        self::TYPE_OTHER => '其他',
    ];

    protected $table = 'v2_balance_log';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        
    ];
}
