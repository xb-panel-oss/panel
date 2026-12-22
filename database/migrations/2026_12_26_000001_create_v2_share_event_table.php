<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 防共享：一行是一次「多个网络持续同时使用同一订阅」的记录和当时采取的处理。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_share_event')) {
            return;
        }
        Schema::create('v2_share_event', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            // observe 只记录 / remind 提醒 / limit 限速 / reset 重置订阅
            $table->string('action', 16);
            // 同时使用的不同网络数，以及当时允许的数量
            $table->unsignedInteger('networks');
            $table->unsignedInteger('allowed');
            $table->json('ips')->nullable();
            // 超限从什么时候开始、持续了多少分钟
            $table->integer('started_at');
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->unsignedBigInteger('speed_limit_id')->nullable();
            // 后台手动处理时的管理员
            $table->unsignedBigInteger('admin_id')->nullable();
            // 标记为误判的时间；误判不计入累计次数
            $table->integer('ignored_at')->nullable();
            $table->integer('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_share_event');
    }
};
