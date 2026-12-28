<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 入口隐藏：host_alias 为下发给用户的诱饵域名。
 * 非空时订阅生成把 host 改写为 host_alias，真实入口只留在 DB 的 host 列；
 * Clash 系格式另注入 hosts 映射（诱饵域名 -> 真实入口 IP）防 DNS 污染。
 * 为空时行为与上线前完全一致。见 ServerService::applyHostAlias。
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('v2_server') && !Schema::hasColumn('v2_server', 'host_alias')) {
            Schema::table('v2_server', function (Blueprint $table) {
                $table->string('host_alias')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('v2_server') && Schema::hasColumn('v2_server', 'host_alias')) {
            Schema::table('v2_server', function (Blueprint $table) {
                $table->dropColumn('host_alias');
            });
        }
    }
};
