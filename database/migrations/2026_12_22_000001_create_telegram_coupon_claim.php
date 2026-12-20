<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Telegram 群领专属优惠码：
     * - v2_coupon.only_user_id：专属优惠码，只有这个用户能用（别人看得到也用不了）；空 = 不限。
     *   注意和 user_id 区分：user_id 是邀请码主人「自己不能用」，含义相反。
     * - v2_telegram_coupon_claim：领取记录，账号和 Telegram 各只能领一次（换绑也不能重复领）。
     */
    public function up(): void
    {
        if (!Schema::hasColumn('v2_coupon', 'only_user_id')) {
            Schema::table('v2_coupon', function (Blueprint $table) {
                $table->unsignedBigInteger('only_user_id')->nullable()->index()->comment('专属用户ID：只有该用户能用，空为不限');
            });
        }

        if (!Schema::hasTable('v2_telegram_coupon_claim')) {
            Schema::create('v2_telegram_coupon_claim', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->bigInteger('telegram_id')->unique();
                $table->unsignedBigInteger('coupon_id');
                $table->string('code', 64);
                $table->bigInteger('chat_id')->nullable()->comment('在哪个会话领取（群或私聊）');
                $table->integer('created_at');
                $table->integer('updated_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_telegram_coupon_claim');
        if (Schema::hasColumn('v2_coupon', 'only_user_id')) {
            Schema::table('v2_coupon', function (Blueprint $table) {
                $table->dropColumn('only_user_id');
            });
        }
    }
};
