<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 订阅拉取记录：同一用户、IP、客户端 10 分钟内只记一次，保留 90 天。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_subscribe_log')) {
            return;
        }
        Schema::create('v2_subscribe_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ip', 64)->nullable();
            $table->string('ua', 255)->nullable();
            $table->string('client', 32)->nullable();
            $table->integer('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_subscribe_log');
    }
};
