<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 节点连接记录：节点 alive 上报的真实连接源 IP，按用户+节点+IP 合并一行，
 * first_seen_at/last_seen_at 记首末次，seen_count 记上报次数，保留 90 天。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_node_connection_log')) {
            return;
        }
        Schema::create('v2_node_connection_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('node_id');
            $table->string('ip', 64);
            $table->integer('first_seen_at');
            $table->integer('last_seen_at');
            $table->unsignedInteger('seen_count')->default(1);
            $table->unique(['user_id', 'node_id', 'ip']);
            $table->index(['user_id', 'last_seen_at']);
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_node_connection_log');
    }
};
