<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 流量加油包：本期流量快用完或已用完的用户按 GB 购买。
 * 订单仍放 v2_order（period = traffic_pack、type = 5），下单时把 GB 数快照到订单，之后改商品不影响已下的单。
 * v2_user.pack_traffic 是已包含在 transfer_enable 里的加油包余量（字节），重置流量时按实际用量结算。
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('v2_traffic_pack')) {
            Schema::create('v2_traffic_pack', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 64);
                $table->integer('traffic_gb');
                $table->integer('price')->comment('价格（分）');
                $table->text('plan_ids')->nullable()->comment('可购买的套餐 id（JSON），空 = 全部套餐');
                $table->boolean('show')->default(false);
                $table->integer('sort')->default(0);
                $table->integer('created_at');
                $table->integer('updated_at');
            });
        }
        if (!Schema::hasColumn('v2_user', 'pack_traffic')) {
            Schema::table('v2_user', function (Blueprint $table) {
                $table->bigInteger('pack_traffic')->default(0)->after('transfer_enable')->comment('总流量里属于加油包的字节数');
            });
        }
        if (!Schema::hasColumn('v2_order', 'pack_id')) {
            Schema::table('v2_order', function (Blueprint $table) {
                $table->integer('pack_id')->nullable()->comment('流量加油包 id');
                $table->integer('pack_gb')->nullable()->comment('下单时的加油包流量（GB）');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_traffic_pack');
        if (Schema::hasColumn('v2_user', 'pack_traffic')) {
            Schema::table('v2_user', fn (Blueprint $table) => $table->dropColumn('pack_traffic'));
        }
        if (Schema::hasColumn('v2_order', 'pack_id')) {
            Schema::table('v2_order', fn (Blueprint $table) => $table->dropColumn(['pack_id', 'pack_gb']));
        }
    }
};
