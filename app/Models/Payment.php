<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'v2_payment';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'config' => 'array',
        'enable' => 'boolean'
    ];

    protected $hidden = [
        'config',
    ];

    /** 通道单笔限额（分），config.max_amount_yuan 未填/<=0 表示不限 */
    public function maxAmountCents(): ?int
    {
        $yuan = $this->config['max_amount_yuan'] ?? null;
        if ($yuan === null || $yuan === '' || (float) $yuan <= 0) return null;
        return (int) round((float) $yuan * 100);
    }

    /** 含手续费的实付金额（分） */
    public function payableCents(int $amountCents): int
    {
        $handling = 0;
        if ($this->handling_fee_fixed || $this->handling_fee_percent) {
            $handling = (int) round(($amountCents * ($this->handling_fee_percent / 100)) + $this->handling_fee_fixed);
        }
        return $amountCents + $handling;
    }

    public function exceedsLimit(int $amountCents): bool
    {
        $max = $this->maxAmountCents();
        return $max !== null && $this->payableCents($amountCents) > $max;
    }
}
