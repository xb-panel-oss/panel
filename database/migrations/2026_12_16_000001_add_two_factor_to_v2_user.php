<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 管理员两步验证（TOTP）。密钥加密存储；enabled_at 为空表示未开启。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('v2_user', 'two_factor_secret')) {
            return;
        }
        Schema::table('v2_user', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->integer('two_factor_enabled_at')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('v2_user', 'two_factor_secret')) {
            return;
        }
        Schema::table('v2_user', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_enabled_at']);
        });
    }
};
