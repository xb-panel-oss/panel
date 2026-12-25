<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CityGuard 限制标记：节点多城触发暂时取消订阅时打上 order_restricted_at，
 * 标记在位期间不能下单（order/save 拦截提示联系客服），客服核实后手动清标记解除。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_user') && !Schema::hasColumn('v2_user', 'order_restricted_at')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->integer('order_restricted_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('v2_user') && Schema::hasColumn('v2_user', 'order_restricted_at')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->dropColumn('order_restricted_at');
            });
        }
    }
};
