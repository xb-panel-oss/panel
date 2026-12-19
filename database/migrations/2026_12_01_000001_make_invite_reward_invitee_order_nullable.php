<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 手动发放的奖励没有被邀请人和触发订单，invitee_user_id / order_id 改为可空。
// invitee_user_id 上的唯一索引保留：SQLite/MySQL 下多个 NULL 不冲突，
// 自动发放（有被邀请人）仍受唯一约束保护，不会重复发放。
return new class extends Migration {
    public function up(): void
    {
        Schema::table('v2_invite_reward', function (Blueprint $table) {
            $table->unsignedBigInteger('invitee_user_id')->nullable()->change();
            $table->unsignedBigInteger('order_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('v2_invite_reward', function (Blueprint $table) {
            $table->unsignedBigInteger('invitee_user_id')->nullable(false)->change();
            $table->unsignedBigInteger('order_id')->nullable(false)->change();
        });
    }
};
