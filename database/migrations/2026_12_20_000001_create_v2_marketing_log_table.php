<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 自动营销邮件（用量升级推荐、流失召回）的发送记录。
 * 唯一索引 (user_id, kind, cycle_key) 做持久去重：同一用户同一周期只发一次，清缓存或重新部署也不会重发。
 * 后台用它统计发送量和 7 天内付款转化。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_marketing_log')) {
            return;
        }
        Schema::create('v2_marketing_log', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('kind', 16)->comment('upgrade=用量升级推荐 winback=流失召回');
            $table->string('cycle_key', 64)->comment('去重周期：升级=套餐+上次流量重置时间，召回=到期时间');
            $table->integer('plan_id')->nullable()->comment('发送时用户的套餐');
            $table->integer('target_plan_id')->nullable()->comment('推荐升级到的套餐');
            $table->string('coupon_code', 64)->nullable();
            $table->integer('amount')->nullable()->comment('邮件里写的应付金额（分）');
            $table->integer('created_at');
            $table->unique(['user_id', 'kind', 'cycle_key']);
            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_marketing_log');
    }
};
