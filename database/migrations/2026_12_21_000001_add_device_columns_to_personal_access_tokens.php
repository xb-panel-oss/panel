<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 登录设备管理：登录令牌记下登录时的 IP、客户端（User-Agent）和最近一次使用的 IP。
 * 升级前已有的令牌这三列为空，前台显示为「未知设备」。
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            if (!Schema::hasColumn('personal_access_tokens', 'ip')) {
                $table->string('ip', 64)->nullable();
            }
            if (!Schema::hasColumn('personal_access_tokens', 'ua')) {
                $table->string('ua', 255)->nullable();
            }
            if (!Schema::hasColumn('personal_access_tokens', 'last_ip')) {
                $table->string('last_ip', 64)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            foreach (['ip', 'ua', 'last_ip'] as $col) {
                if (Schema::hasColumn('personal_access_tokens', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
