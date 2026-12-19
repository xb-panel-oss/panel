<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 公告「首次进入首页时弹窗」：popup 为 1 的公告，用户进入首页时弹出一次（每人每条只弹一次）。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('v2_notice', 'popup')) {
            return;
        }
        Schema::table('v2_notice', function (Blueprint $table) {
            $table->boolean('popup')->default(false)->after('show');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('v2_notice', 'popup')) {
            return;
        }
        Schema::table('v2_notice', function (Blueprint $table) {
            $table->dropColumn('popup');
        });
    }
};
