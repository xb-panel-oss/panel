<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 用户在每个节点上每小时的流量（计费流量，已乘节点倍率，和 v2_stat_user 同口径）。
 * 后台「节点管理 → 在线用户」用它显示用户正在用哪个节点、各节点用了多少、一天里哪些时段在用。
 * 唯一索引 (user_id, server_id, record_at) 让节点每次上报直接累加；只保留 8 天，由 reset:log 清理。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_stat_user_server')) {
            return;
        }
        Schema::create('v2_stat_user_server', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('user_id');
            $table->integer('server_id');
            $table->integer('record_at')->comment('整点时间戳（按面板时区）');
            $table->bigInteger('u')->default(0);
            $table->bigInteger('d')->default(0);
            $table->integer('last_at')->comment('这一小时内最后一次上报时间');
            $table->unique(['user_id', 'server_id', 'record_at']);
            $table->index('record_at');
            $table->index('last_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_stat_user_server');
    }
};
