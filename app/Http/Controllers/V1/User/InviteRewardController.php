<?php

namespace App\Http\Controllers\V1\User;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Services\InviteRewardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InviteRewardController extends Controller
{
    /**
     * 我的奖励：汇总（卡数、加油包、有效期）+ 历史
     */
    public function fetch(Request $request)
    {
        $current = $request->input('current') ? (int) $request->input('current') : 1;
        $pageSize = $request->input('page_size') >= 10 ? (int) $request->input('page_size') : 10;
        $data = app(InviteRewardService::class)->listForUser($request->user(), $current, $pageSize);
        return $this->success($data);
    }

    /**
     * 使用重置卡
     */
    public function useReset(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:v2_invite_reward,id',
        ]);
        try {
            $result = app(InviteRewardService::class)->useResetCard($request->user(), (int) $request->input('id'));
            return $this->success($result);
        } catch (ApiException $e) {
            return $this->fail([400, $e->getMessage()]);
        } catch (\Exception $e) {
            Log::error('重置卡使用失败', [
                'reward_id' => $request->input('id'),
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);
            return $this->fail([500, '使用失败，请稍后重试']);
        }
    }

    /**
     * 使用流量加油包
     */
    public function useTopup(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:v2_invite_reward,id',
        ]);
        try {
            $result = app(InviteRewardService::class)->useTopup($request->user(), (int) $request->input('id'));
            return $this->success($result);
        } catch (ApiException $e) {
            return $this->fail([400, $e->getMessage()]);
        } catch (\Exception $e) {
            Log::error('加油包使用失败', [
                'reward_id' => $request->input('id'),
                'user_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);
            return $this->fail([500, '使用失败，请稍后重试']);
        }
    }
}
