<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\InviteReward;
use App\Models\User;
use App\Services\InviteRewardService;
use App\Services\ServerService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * 邀请奖励后台管理：查看全部奖励、手动发放、作废未使用的奖励。
 * 注意：手动发放不走订单触发逻辑（没有被邀请人/订单），仅作管理员补偿或补发用。
 */
class InviteRewardController extends Controller
{
    /**
     * 奖励列表（可按用户邮箱/ID、类型、状态筛选）。
     */
    public function fetch(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'nullable|integer',
            'user_email' => 'nullable|string',
            'type' => 'nullable|string|in:reset,topup',
            'status' => 'nullable|integer|in:0,1,2',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ]);

        $query = InviteReward::with(['user:id,email', 'invitee:id,email'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->user_id);
        }

        if ($request->filled('user_email')) {
            $email = User::normalizeEmail($request->user_email);
            $query->whereHas('user', function ($query) use ($email) {
                $query->where('email', 'like', '%' . $email . '%');
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', (int) $request->status);
        }

        $perPage = (int) $request->get('per_page', 20);
        $page = $query->paginate($perPage);

        $typeNames = InviteReward::typeNames();
        $statusNames = InviteReward::statusNames();

        $rows = $page->getCollection()->map(function (InviteReward $r) use ($typeNames, $statusNames) {
            return [
                'id' => $r->id,
                'user_id' => $r->user_id,
                'user_email' => $r->user->email ?? 'N/A',
                'invitee_email' => $r->invitee->email ?? null,
                'order_id' => $r->order_id,
                'type' => $r->type,
                'type_name' => $typeNames[$r->type] ?? $r->type,
                'amount' => (int) $r->amount,
                'amount_gb' => round($r->amount / InviteRewardService::BYTES_PER_GB, 2),
                'status' => (int) $r->status,
                'status_name' => $statusNames[$r->status] ?? '',
                'created_at' => (int) $r->created_at,
                'expires_at' => (int) $r->expires_at,
                'used_at' => $r->used_at ? (int) $r->used_at : null,
            ];
        });

        return response()->json([
            'data' => $rows->toArray(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * 奖励统计。
     */
    public function stats(): JsonResponse
    {
        return response()->json(['data' => [
            'total' => InviteReward::count(),
            'unused_reset' => InviteReward::where('type', InviteReward::TYPE_RESET)->where('status', InviteReward::STATUS_UNUSED)->count(),
            'unused_topup' => InviteReward::where('type', InviteReward::TYPE_TOPUP)->where('status', InviteReward::STATUS_UNUSED)->count(),
            'used' => InviteReward::where('status', InviteReward::STATUS_USED)->count(),
            'expired' => InviteReward::where('status', InviteReward::STATUS_EXPIRED)->count(),
        ]]);
    }

    /**
     * 手动发放一张奖励给指定用户（按邮箱或用户 ID）。
     * 重置卡 amount 为 0；加油包需给 amount_gb（上限 100GB）。
     * 同种未使用奖励持有上限 3 个，与自动发放一致。
     */
    public function grant(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'nullable|integer|exists:v2_user,id',
            'user_email' => 'nullable|string',
            'type' => 'required|string|in:reset,topup',
            'amount_gb' => 'nullable|numeric|min:0|max:' . max(1, InviteRewardService::topupCapGb()),
        ]);

        $user = null;
        if ($request->filled('user_id')) {
            $user = User::find((int) $request->user_id);
        } elseif ($request->filled('user_email')) {
            $user = User::where('email', User::normalizeEmail($request->user_email))->first();
        }
        if (!$user) {
            return response()->json(['message' => '用户不存在'], 400);
        }

        $type = $request->type;
        $amount = 0;
        if ($type === InviteReward::TYPE_TOPUP) {
            $gb = (float) $request->get('amount_gb', 0);
            if ($gb <= 0) {
                return response()->json(['message' => '加油包额度必须大于 0'], 400);
            }
            $amount = (int) ($gb * InviteRewardService::BYTES_PER_GB);
        }

        $holding = InviteReward::where('user_id', $user->id)
            ->where('type', $type)
            ->where('status', InviteReward::STATUS_UNUSED)
            ->count();
        if ($holding >= InviteRewardService::maxHold()) {
            return response()->json(['message' => '该用户此种奖励未使用已达 ' . InviteRewardService::maxHold() . ' 个上限'], 400);
        }

        $now = time();
        $reward = InviteReward::create([
            'user_id' => $user->id,
            'invitee_user_id' => null,
            'order_id' => null,
            'type' => $type,
            'amount' => $amount,
            'status' => InviteReward::STATUS_UNUSED,
            'created_at' => $now,
            'updated_at' => $now,
            'expires_at' => $now + InviteRewardService::validDays() * 86400,
            'used_at' => null,
        ]);

        return response()->json([
            'message' => '发放成功',
            'data' => ['id' => $reward->id],
        ]);
    }

    /**
     * 读取邀请奖励与体验包相关的运营参数（当前生效值）。
     */
    public function getConfig(): JsonResponse
    {
        return response()->json(['data' => InviteRewardService::currentSettings()]);
    }

    /**
     * 保存运营参数。金额按元、比例按百分比提交，存库时换算。
     */
    public function saveConfig(Request $request): JsonResponse
    {
        $data = $request->validate([
            'max_hold' => 'required|integer|min:1|max:100',
            'valid_days' => 'required|integer|min:1|max:3650',
            'monthly_reset_limit' => 'required|integer|min:0|max:31',
            'topup_rate_percent' => 'required|numeric|min:0|max:100',
            'topup_cap_gb' => 'required|numeric|min:0|max:100000',
            'min_paid_amount_yuan' => 'required|numeric|min:0|max:1000000',
            'trial_plan_id' => 'required|integer|min:0',
            'fixed_credential_excluded_plan_ids' => 'present|array',
            'fixed_credential_excluded_plan_ids.*' => 'integer|min:1',
        ]);

        $excluded = array_values(array_unique(array_map('intval', $data['fixed_credential_excluded_plan_ids'])));
        sort($excluded);

        admin_setting([
            InviteRewardService::SETTING_MAX_HOLD => (int) $data['max_hold'],
            InviteRewardService::SETTING_VALID_DAYS => (int) $data['valid_days'],
            InviteRewardService::SETTING_MONTHLY_RESET_LIMIT => (int) $data['monthly_reset_limit'],
            InviteRewardService::SETTING_TOPUP_RATE => round((float) $data['topup_rate_percent'] / 100, 4),
            InviteRewardService::SETTING_TOPUP_CAP_GB => (float) $data['topup_cap_gb'],
            InviteRewardService::SETTING_MIN_PAID_AMOUNT => (int) round((float) $data['min_paid_amount_yuan'] * 100),
            InviteRewardService::SETTING_TRIAL_PLAN_ID => (int) $data['trial_plan_id'],
            // 清空时存 '0'，与「未设置（用默认值）」区分
            ServerService::SETTING_FIXED_CREDENTIAL_EXCLUDED_PLAN_IDS => $excluded ? implode(',', $excluded) : '0',
        ]);

        return response()->json(['message' => '保存成功', 'data' => InviteRewardService::currentSettings()]);
    }

    /**
     * 作废一张未使用的奖励（置为已过期，用户端即不可再用）。
     */
    public function void(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|integer|exists:v2_invite_reward,id',
        ]);

        $reward = InviteReward::find((int) $request->id);
        if ((int) $reward->status !== InviteReward::STATUS_UNUSED) {
            return response()->json(['message' => '只有未使用的奖励可以作废'], 400);
        }
        $reward->update(['status' => InviteReward::STATUS_EXPIRED, 'updated_at' => time()]);

        return response()->json(['message' => '已作废']);
    }
}
