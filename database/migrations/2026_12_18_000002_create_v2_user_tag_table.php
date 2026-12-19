<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 用户标签：一个用户多个标签，按标签筛选、批量操作、群发。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_user_tag')) {
            return;
        }
        Schema::create('v2_user_tag', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('tag', 32);
            $table->integer('created_at');
            $table->unique(['user_id', 'tag']);
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_user_tag');
    }
};
