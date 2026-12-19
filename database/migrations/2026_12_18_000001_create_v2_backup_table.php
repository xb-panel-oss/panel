<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 数据库备份记录：本地文件在 storage/backup，可选同时上传到 S3 兼容存储（R2 等）。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_backup')) {
            return;
        }
        Schema::create('v2_backup', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 128);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('status', 16)->default('running'); // pending / running / success / failed
            $table->string('trigger', 16)->default('manual'); // manual / schedule
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('remote_status', 16)->nullable(); // null 未开启 / uploaded / failed / deleted
            $table->string('remote_key', 255)->nullable();
            $table->boolean('local_deleted')->default(false);
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->integer('created_at')->index();
            $table->integer('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_backup');
    }
};
