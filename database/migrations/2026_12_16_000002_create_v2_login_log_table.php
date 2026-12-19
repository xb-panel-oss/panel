<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 登录记录：用户和管理员每次登录（成功或密码错误）的时间、IP、客户端。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_login_log')) {
            return;
        }
        Schema::create('v2_login_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('ip', 64)->nullable();
            $table->string('ua', 255)->nullable();
            $table->string('method', 16);
            $table->boolean('success')->default(true);
            $table->boolean('is_admin')->default(false);
            $table->integer('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index(['is_admin', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_login_log');
    }
};
