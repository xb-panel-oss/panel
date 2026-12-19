<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 节点限速规则系统：自动降速规则、限速记录（手动/自动），以及用户白名单标记。
 * 面板只负责算出「谁该限到多少」，实际限速由节点侧同步脚本读取名单后执行。
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('v2_speed_rule')) {
            Schema::create('v2_speed_rule', function (Blueprint $table) {
                $table->id();
                $table->string('name', 64);
                // burst：短时间用量过大临时降速；usage：本周期用量超过比例后降速
                $table->string('type', 16);
                $table->boolean('enabled')->default(true);
                // 适用套餐，null 表示全部套餐
                $table->json('plan_ids')->nullable();
                $table->unsignedInteger('speed_limit');
                $table->json('params')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');
            });
        }

        if (!Schema::hasTable('v2_speed_limit')) {
            Schema::create('v2_speed_limit', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                // manual / burst / usage
                $table->string('source', 16);
                $table->unsignedBigInteger('rule_id')->nullable();
                $table->unsignedInteger('speed_limit');
                $table->string('reason', 255)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->integer('started_at');
                $table->integer('expires_at')->nullable();
                $table->integer('ended_at')->nullable();
                // expired / released（人工解除）/ cleared（条件不再满足）
                $table->string('end_reason', 16)->nullable();
                $table->index(['user_id', 'ended_at']);
                $table->index(['ended_at', 'expires_at']);
                $table->index('rule_id');
            });
        }

        if (!Schema::hasColumn('v2_user', 'speed_exempt')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->boolean('speed_exempt')->default(false)->after('speed_limit');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_speed_rule');
        Schema::dropIfExists('v2_speed_limit');
        if (Schema::hasColumn('v2_user', 'speed_exempt')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->dropColumn('speed_exempt');
            });
        }
    }
};
