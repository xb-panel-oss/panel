<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 邀请奖励表：只新增一张表，不动任何现有表。
return new class extends Migration {
    public function up(): void
    {
        Schema::create('v2_invite_reward', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('邀请人');
            $table->unsignedBigInteger('invitee_user_id')->unique()->comment('被邀请人（唯一：每人只发一次奖励）');
            $table->unsignedBigInteger('order_id')->comment('触发奖励的订单');
            $table->string('type', 16)->comment('reset=重置卡 topup=流量加油包');
            $table->unsignedBigInteger('amount')->default(0)->comment('加油包额度（字节），重置卡为0');
            $table->unsignedTinyInteger('status')->default(0)->comment('0未使用 1已用 2过期');
            $table->unsignedBigInteger('created_at')->comment('发放时间（unix时间戳）');
            $table->unsignedBigInteger('updated_at')->comment('unix时间戳');
            $table->unsignedBigInteger('expires_at')->comment('过期时间（unix时间戳）');
            $table->unsignedBigInteger('used_at')->nullable()->comment('使用时间（unix时间戳）');
            $table->index('user_id');
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_invite_reward');
    }
};
