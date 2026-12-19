<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 余额流水：每次 v2_user.balance 变化记一笔（单位：分）。只记录上线后的变化。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_balance_log')) {
            return;
        }
        Schema::create('v2_balance_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 24);
            $table->integer('amount');
            $table->integer('balance_before');
            $table->integer('balance_after');
            $table->string('trade_no', 64)->nullable();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('remark', 255)->nullable();
            $table->integer('created_at');
            $table->index(['user_id', 'id']);
            $table->index(['type', 'created_at']);
            $table->index('created_at');
            $table->index('trade_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_balance_log');
    }
};
