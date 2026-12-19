<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 补充高频查询缺失的索引：
 * - v2_user.token：订阅接口每次按 token 查用户，原来是全表扫描
 * - v2_order(user_id, status)：用户订单列表、未完成订单判断、邀请首单判断
 * - v2_ticket.user_id / v2_ticket_message.ticket_id：工单列表与详情
 * - v2_commission_log.invite_user_id：用户邀请页佣金记录
 * - v2_invite_code.code / user_id：注册时校验邀请码、用户邀请码列表
 *
 * 已存在同名索引时跳过，方便手工加过索引的站点重复执行。
 */
return new class extends Migration
{
    private const INDEXES = [
        'v2_user' => ['idx_user_token' => ['token']],
        'v2_order' => ['idx_order_user_status' => ['user_id', 'status']],
        'v2_ticket' => ['idx_ticket_user' => ['user_id']],
        'v2_ticket_message' => ['idx_ticket_message_ticket' => ['ticket_id']],
        'v2_commission_log' => ['idx_commission_log_invite_user' => ['invite_user_id']],
        'v2_invite_code' => [
            'idx_invite_code_code' => ['code'],
            'idx_invite_code_user' => ['user_id'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (Schema::hasIndex($tableName, $name)) {
                    continue;
                }
                Schema::table($tableName, function (Blueprint $table) use ($columns, $name) {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if (!Schema::hasIndex($tableName, $name)) {
                    continue;
                }
                Schema::table($tableName, function (Blueprint $table) use ($name) {
                    $table->dropIndex($name);
                });
            }
        }
    }
};
