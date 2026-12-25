<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 明显异常自动处理（CityGuard）：触发事件留痕 + IP 城市/机房标记缓存。
 * 事件表供申诉核对（当时多少 IP、哪些城市）；缓存表让每个 IP 只查一次 ip-api。
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('v2_city_guard_event')) {
            Schema::create('v2_city_guard_event', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                // subscribe 订阅拉取 / node 节点连接
                $table->string('source', 16);
                // observe 只记录 / reset 重置订阅链接 / ban 封号+取消订阅
                $table->string('action', 16);
                $table->unsignedInteger('ip_count');
                $table->unsignedInteger('city_count');
                $table->json('ips')->nullable();
                $table->json('cities')->nullable();
                $table->integer('created_at');
                $table->index(['user_id', 'created_at']);
                $table->index('created_at');
            });
        }
        if (!Schema::hasTable('v2_ip_city_cache')) {
            Schema::create('v2_ip_city_cache', function (Blueprint $table) {
                $table->string('ip', 64)->primary();
                // 归一化城市键「国家|城市」，查不到为 null
                $table->string('city_key', 128)->nullable();
                // ip-api hosting/proxy 标记：机房/代理 IP 不计入判定（WARP 出口多城跳会误伤）
                $table->boolean('hosting')->default(false);
                $table->boolean('proxy')->default(false);
                $table->integer('checked_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_city_guard_event');
        Schema::dropIfExists('v2_ip_city_cache');
    }
};
