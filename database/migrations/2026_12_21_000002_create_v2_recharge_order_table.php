<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 余额充值单：用户先充值到余额，再用余额买套餐。
 * 和套餐订单（v2_order）分开存，订单统计、体验包资格、旧套餐折抵等按订单表算的逻辑都不受影响；
 * trade_no 与订单号同一格式（纯数字），支付回调按单号先查订单再查充值单。
 * 充值单不会被取消：网关晚到的回调照样到账。
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('v2_recharge_order')) {
            Schema::create('v2_recharge_order', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('user_id');
                $table->string('trade_no', 36)->unique();
                $table->integer('amount')->comment('充值金额（分），按此金额支付');
                $table->integer('bonus_amount')->default(0)->comment('赠送金额（分），到账时一并加到余额');
                $table->integer('payment_id')->nullable();
                $table->integer('handling_amount')->nullable()->comment('通道手续费（分）');
                $table->tinyInteger('status')->default(0)->comment('0 待支付 1 已到账');
                $table->string('callback_no', 255)->nullable()->comment('网关流水号');
                $table->integer('paid_at')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['user_id', 'status']);
                $table->index(['status', 'paid_at']);
                $table->index('callback_no');
            });
        }

        // 余额里由充值得来的部分（不含赠送）：用余额买套餐时，这部分按实付算返佣和邀请奖励
        if (!Schema::hasColumn('v2_user', 'recharge_balance')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->integer('recharge_balance')->default(0)->after('balance');
            });
        }
        // 订单的余额抵扣里有多少来自充值
        if (!Schema::hasColumn('v2_order', 'recharge_amount')) {
            Schema::table('v2_order', function (Blueprint $table) {
                $table->integer('recharge_amount')->nullable()->after('balance_amount');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_recharge_order');
        if (Schema::hasColumn('v2_user', 'recharge_balance')) {
            Schema::table('v2_user', fn (Blueprint $table) => $table->dropColumn('recharge_balance'));
        }
        if (Schema::hasColumn('v2_order', 'recharge_amount')) {
            Schema::table('v2_order', fn (Blueprint $table) => $table->dropColumn('recharge_amount'));
        }
    }
};
