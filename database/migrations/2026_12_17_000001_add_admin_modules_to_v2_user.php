<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 多管理员权限：admin_modules 为空表示超级管理员（与以前一样能用全部功能），
 * 否则是 JSON 数组，只能用其中的功能模块（见 App\Support\AdminPermission）。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('v2_user', 'admin_modules')) {
            return;
        }
        Schema::table('v2_user', function (Blueprint $table) {
            $table->text('admin_modules')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('v2_user', 'admin_modules')) {
            return;
        }
        Schema::table('v2_user', function (Blueprint $table) {
            $table->dropColumn('admin_modules');
        });
    }
};
