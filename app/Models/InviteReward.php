<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InviteReward extends Model
{
    protected $table = 'v2_invite_reward';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'expires_at' => 'integer',
        'used_at' => 'integer',
    ];

    // 奖励类型
    public const TYPE_RESET = 'reset'; // 重置卡
    public const TYPE_TOPUP = 'topup'; // 流量加油包

    // 状态
    public const STATUS_UNUSED = 0; // 未使用
    public const STATUS_USED = 1; // 已用
    public const STATUS_EXPIRED = 2; // 过期

    public static function typeNames(): array
    {
        return [
            self::TYPE_RESET => '重置卡',
            self::TYPE_TOPUP => '流量加油包',
        ];
    }

    public static function statusNames(): array
    {
        return [
            self::STATUS_UNUSED => '未使用',
            self::STATUS_USED => '已使用',
            self::STATUS_EXPIRED => '已过期',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function invitee()
    {
        return $this->belongsTo(User::class, 'invitee_user_id', 'id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }
}
