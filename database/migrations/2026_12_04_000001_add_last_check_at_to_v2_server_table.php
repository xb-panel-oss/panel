<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Server::touchNode() 会把节点最后心跳时间写入 v2_server.last_check_at，
     * 但此前没有迁移创建该列。线上库可能已手动加过，所以先判断是否存在。
     */
    public function up(): void
    {
        if (Schema::hasColumn('v2_server', 'last_check_at')) {
            return;
        }

        Schema::table('v2_server', function (Blueprint $table) {
            $table->integer('last_check_at')->nullable()->comment('最后检查时间（Unix 时间戳）');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('v2_server', 'last_check_at')) {
            return;
        }

        Schema::table('v2_server', function (Blueprint $table) {
            $table->dropColumn('last_check_at');
        });
    }
};
