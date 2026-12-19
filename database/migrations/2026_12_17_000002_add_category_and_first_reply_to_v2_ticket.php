<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 工单分类、首次回复时间（用于首响统计）。已有工单按消息记录回填首次回复时间。
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('v2_ticket', 'category')) {
            Schema::table('v2_ticket', function (Blueprint $table) {
                $table->string('category', 32)->nullable()->index();
                $table->integer('first_reply_at')->nullable();
            });
        }

        DB::table('v2_ticket')->whereNull('first_reply_at')->select(['id', 'user_id'])->orderBy('id')
            ->chunkById(500, function ($tickets) {
                foreach ($tickets as $t) {
                    $first = DB::table('v2_ticket_message')
                        ->where('ticket_id', $t->id)
                        ->where('user_id', '!=', $t->user_id)
                        ->min('created_at');
                    if ($first) {
                        DB::table('v2_ticket')->where('id', $t->id)->update(['first_reply_at' => (int) $first]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('v2_ticket', 'category')) {
            return;
        }
        Schema::table('v2_ticket', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'first_reply_at']);
        });
    }
};
