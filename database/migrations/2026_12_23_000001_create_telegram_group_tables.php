<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Telegram 群机器人：群管（警告、过期用户处理）+ 群娱乐（掷骰子、流量红包、群抽奖、每日一题、活跃榜）。
     * 时间字段都是 Unix 时间戳（和项目其他表一致）。
     */
    public function up(): void
    {
        if (!Schema::hasTable('v2_telegram_warn')) {
            Schema::create('v2_telegram_warn', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('telegram_id');
                $table->bigInteger('admin_telegram_id')->nullable()->comment('发警告的管理员；空 = 机器人自动（违禁词）');
                $table->string('reason', 255)->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['chat_id', 'telegram_id']);
            });
        }

        if (!Schema::hasTable('v2_telegram_member')) {
            Schema::create('v2_telegram_member', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('telegram_id');
                $table->string('name', 128)->default('');
                $table->string('username', 64)->nullable();
                $table->string('week_key', 16)->default('')->comment('本周（ISO 年-周），换周后 week_count 从 0 算');
                $table->unsignedInteger('week_count')->default(0)->comment('本周有效发言数');
                $table->unsignedInteger('total_count')->default(0);
                $table->integer('last_seen_at')->default(0);
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->unique(['chat_id', 'telegram_id']);
                $table->index(['chat_id', 'week_key', 'week_count']);
            });
        }

        if (!Schema::hasTable('v2_telegram_reward_log')) {
            Schema::create('v2_telegram_reward_log', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('telegram_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('name', 128)->default('')->comment('当时的 Telegram 显示名，红包/排行展示用');
                $table->string('source', 16)->comment('dice / red_packet / giveaway / quiz / rank');
                $table->unsignedBigInteger('ref_id')->nullable()->comment('红包/抽奖/题目 id，排行榜为周序号');
                $table->string('date', 10)->comment('Y-m-d，按天限次用');
                $table->integer('value')->default(0)->comment('骰子点数 / 排行名次');
                $table->unsignedBigInteger('reward_bytes')->default(0);
                $table->unsignedBigInteger('granted_bytes')->default(0)->comment('实际抵扣的已用流量');
                $table->integer('reward_cents')->default(0)->comment('余额奖励（分）');
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['telegram_id', 'source', 'date']);
                $table->index(['chat_id', 'source', 'date']);
                $table->unique(['source', 'ref_id', 'telegram_id'], 'tg_reward_unique_ref');
            });
        }

        if (!Schema::hasTable('v2_telegram_red_packet')) {
            Schema::create('v2_telegram_red_packet', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('message_id')->nullable();
                $table->bigInteger('creator_telegram_id');
                $table->unsignedBigInteger('total_bytes');
                $table->unsignedInteger('total_count');
                $table->unsignedBigInteger('remaining_bytes');
                $table->unsignedInteger('remaining_count');
                $table->tinyInteger('status')->default(0)->comment('0 进行中 1 已抢完 2 已过期');
                $table->integer('expires_at');
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['status', 'expires_at']);
            });
        }

        if (!Schema::hasTable('v2_telegram_giveaway')) {
            Schema::create('v2_telegram_giveaway', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('message_id')->nullable();
                $table->bigInteger('creator_telegram_id');
                $table->string('title', 128)->default('');
                $table->string('prize_type', 16)->comment('traffic（MB）/ balance（分）/ other（人工发）');
                $table->unsignedBigInteger('prize_value')->default(0);
                $table->string('prize_label', 64)->default('')->comment('奖品显示文字');
                $table->unsignedInteger('winners_count');
                $table->tinyInteger('status')->default(0)->comment('0 进行中 1 已开奖');
                $table->integer('ends_at');
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['status', 'ends_at']);
            });
        }

        if (!Schema::hasTable('v2_telegram_giveaway_entry')) {
            Schema::create('v2_telegram_giveaway_entry', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('giveaway_id');
                $table->bigInteger('telegram_id');
                $table->unsignedBigInteger('user_id');
                $table->string('name', 128)->default('');
                $table->boolean('is_winner')->default(false);
                $table->string('result', 255)->nullable()->comment('发奖说明');
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->unique(['giveaway_id', 'telegram_id']);
            });
        }

        if (!Schema::hasTable('v2_telegram_quiz')) {
            Schema::create('v2_telegram_quiz', function (Blueprint $table) {
                $table->id();
                $table->bigInteger('chat_id');
                $table->bigInteger('message_id')->nullable();
                $table->string('question', 512);
                $table->text('options')->comment('JSON 数组');
                $table->unsignedTinyInteger('answer')->comment('正确选项序号，从 0 起');
                $table->unsignedBigInteger('reward_bytes')->default(0);
                $table->bigInteger('winner_telegram_id')->nullable();
                $table->string('winner_name', 128)->nullable();
                $table->tinyInteger('status')->default(0)->comment('0 进行中 1 有人答对 2 超时');
                $table->integer('expires_at');
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->index(['status', 'expires_at']);
            });
        }

        if (!Schema::hasTable('v2_telegram_quiz_attempt')) {
            Schema::create('v2_telegram_quiz_attempt', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quiz_id');
                $table->bigInteger('telegram_id');
                $table->unsignedTinyInteger('choice');
                $table->boolean('correct')->default(false);
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->unique(['quiz_id', 'telegram_id']);
            });
        }

        if (!Schema::hasTable('v2_telegram_expire_action')) {
            Schema::create('v2_telegram_expire_action', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->bigInteger('telegram_id');
                $table->bigInteger('chat_id');
                $table->integer('expired_at')->comment('处理的是哪一次到期（续费后 expired_at 变化即新周期）');
                $table->integer('reminded_at')->nullable();
                $table->integer('muted_at')->nullable();
                $table->integer('created_at');
                $table->integer('updated_at');
                $table->unique(['user_id', 'chat_id']);
                $table->index('muted_at');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'v2_telegram_expire_action', 'v2_telegram_quiz_attempt', 'v2_telegram_quiz',
            'v2_telegram_giveaway_entry', 'v2_telegram_giveaway', 'v2_telegram_red_packet',
            'v2_telegram_reward_log', 'v2_telegram_member', 'v2_telegram_warn',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
