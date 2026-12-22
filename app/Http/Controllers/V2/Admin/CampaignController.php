<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\LotteryChance;
use App\Services\CampaignService;
use Illuminate\Http\Request;

/**
 * 节日活动设置（后台「内容与活动 → 节日活动」）。
 */
class CampaignController extends Controller
{
    public function config()
    {
        return $this->success($this->state());
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'enable' => 'required|boolean',
            'theme' => 'nullable|in:' . implode(',', CampaignService::THEMES),
            'title' => 'required|string|max:32',
            'subtitle' => 'nullable|string|max:64',
            'start_at' => 'required|integer|min:0',
            'end_at' => 'required|integer|min:0',
            'popup' => 'required|boolean',
            'home' => 'required|boolean',
            'snow' => 'required|boolean',
            'music' => 'required|boolean',
            'music_url' => ['nullable', 'string', 'max:500', 'regex:#^https://#i'],
            'music_start_at' => 'nullable|integer|min:0',
            'music_end_at' => 'nullable|integer|min:0',
            'main' => 'present|array',
            'main.coupon_id' => 'nullable|integer|exists:v2_coupon,id',
            'main.title' => 'nullable|string|max:32',
            'main.note' => 'nullable|string|max:64',
            'flashes' => 'present|array|max:' . CampaignService::MAX_FLASHES,
            'flashes.*.title' => 'required|string|max:32',
            'flashes.*.note' => 'nullable|string|max:64',
            'flashes.*.start_at' => 'required|integer|min:1',
            'flashes.*.end_at' => 'required|integer|min:1',
            'flashes.*.coupon_id' => 'nullable|integer|exists:v2_coupon,id',
            'flashes.*.total' => 'nullable|integer|min:0|max:100000',
            'giftcard_note' => 'nullable|string|max:200',
            'tg_enable' => 'required|boolean',
            'tg_chances' => 'required|integer|min:0|max:20',
            'order_chances' => 'present|array',
            'order_chances.*' => 'nullable|integer|min:0|max:100',
        ], [
            'music_url.regex' => '音频链接要以 https:// 开头',
            'flashes.max' => '最多 ' . CampaignService::MAX_FLASHES . ' 场闪购',
            'flashes.*.title.required' => '闪购场次要填标题',
            'flashes.*.start_at.*' => '闪购场次要填开始时间',
            'flashes.*.end_at.*' => '闪购场次要填结束时间',
            '*.coupon_id.exists' => '优惠码不存在',
        ]);
        if ($data['enable'] && (!$data['start_at'] || $data['end_at'] <= $data['start_at'])) {
            return $this->fail([422, '开启活动前要填开始和结束时间，结束要晚于开始']);
        }
        foreach ($data['flashes'] as $i => $f) {
            if ($f['end_at'] <= $f['start_at']) {
                return $this->fail([422, '第 ' . ($i + 1) . ' 场闪购的结束时间要晚于开始时间']);
            }
        }
        if (!empty($data['music_end_at']) && !empty($data['music_start_at']) && $data['music_end_at'] <= $data['music_start_at']) {
            return $this->fail([422, '音乐的结束时间要晚于开始时间']);
        }
        CampaignService::save($data);
        return $this->success($this->state());
    }

    private function state(): array
    {
        $c = CampaignService::config();
        return $c + [
            'running' => CampaignService::running(null, $c),
            'tg_rewarded' => LotteryChance::query()->where('source', CampaignService::telegramSource($c))->count(),
        ];
    }
}
