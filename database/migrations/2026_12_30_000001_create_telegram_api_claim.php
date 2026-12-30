<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Telegram 群友私聊领取内测 API Key：
     * 预生成的 Key 先整批导入本表（telegram_id 为空 = 未领取），
     * 领取时把一行原子地记到领取人的 telegram_id 名下，一人一份，
     * 本表同时就是 Key 与领取人的对应关系记录。
     */
    public function up(): void
    {
        if (!Schema::hasTable('v2_telegram_api_claim')) {
            Schema::create('v2_telegram_api_claim', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('telegram_id')->nullable()->unique()->comment('领取人 Telegram ID，空为未领取');
                $table->string('api_key', 255)->unique();
                $table->string('key_name', 128)->nullable()->comment('sub2api 后台里的 Key 名称，便于对账');
                $table->integer('claimed_at')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_telegram_api_claim');
    }
};
