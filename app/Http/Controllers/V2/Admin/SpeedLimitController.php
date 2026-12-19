<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\SpeedLimit;
use App\Models\SpeedRule;
use App\Models\User;
use App\Services\SpeedLimitService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 限速规则：总开关和用户端提示、自动降速规则、限速记录、手动限速、白名单。
 */
class SpeedLimitController extends Controller
{
    private const GB = 1073741824;

    public function __construct(private SpeedLimitService $service)
    {
    }

    public function overview()
    {
        $now = time();
        $active = SpeedLimit::active($now)->get(['source', 'rule_id', 'user_id']);
        $byRule = $active->whereNotNull('rule_id')->groupBy('rule_id')->map->count();
        $list = $this->service->effectiveList($now);
        return $this->success([
            'settings' => SpeedLimitService::settings(),
            'rules' => SpeedRule::orderBy('id')->get()->map(fn (SpeedRule $r) => $this->presentRule($r, (int) ($byRule[$r->id] ?? 0)))->values(),
            'stats' => [
                'limited_users' => collect($list)->where('source', '!=', 'plan')->count(),
                'plan_capped_users' => collect($list)->where('source', 'plan')->count(),
                'manual' => $active->where('source', SpeedLimit::SOURCE_MANUAL)->count(),
                'burst' => $active->where('source', SpeedRule::TYPE_BURST)->count(),
                'usage' => $active->where('source', SpeedRule::TYPE_USAGE)->count(),
                'triggered_24h' => SpeedLimit::where('started_at', '>=', $now - 86400)->count(),
                'exempt_users' => User::where('speed_exempt', true)->count(),
            ],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'auto_enable' => 'required|boolean',
            'notice_enable' => 'required|boolean',
            'notice_temp' => 'required|string|max:200',
            'notice_long' => 'required|string|max:200',
        ], [
            'notice_temp.required' => '请填写临时降速时的提示语',
            'notice_long.required' => '请填写长期降速时的提示语',
        ]);
        admin_setting([
            SpeedLimitService::SETTING_AUTO_ENABLE => $data['auto_enable'] ? 1 : 0,
            SpeedLimitService::SETTING_NOTICE_ENABLE => $data['notice_enable'] ? 1 : 0,
            SpeedLimitService::SETTING_NOTICE_TEMP => trim($data['notice_temp']),
            SpeedLimitService::SETTING_NOTICE_LONG => trim($data['notice_long']),
        ]);
        // 关掉总开关时立即结束自动降速；打开时下一分钟开始评估
        $this->service->evaluate();
        SpeedLimitService::changed();
        return $this->success(SpeedLimitService::settings());
    }

    public function saveRule(Request $request)
    {
        $data = $this->validateRule($request);
        $rule = !empty($data['id']) ? SpeedRule::find($data['id']) : new SpeedRule();
        if (!$rule) {
            return $this->fail([404, '规则不存在']);
        }
        $rule->fill([
            'name' => $data['name'],
            'type' => $data['type'],
            'enabled' => $data['enabled'],
            'plan_ids' => $data['plan_ids'] ?: null,
            'speed_limit' => $data['speed_limit'],
            'params' => $data['params'],
        ]);
        $changedSpeed = $rule->exists && $rule->isDirty('speed_limit');
        $rule->save();
        if ($changedSpeed) {
            // 正在生效的降速跟着改成新速度
            SpeedLimit::whereNull('ended_at')->where('rule_id', $rule->id)->update(['speed_limit' => $rule->speed_limit]);
        }
        $this->service->evaluate();
        SpeedLimitService::changed();
        return $this->success($this->presentRule($rule->refresh(), SpeedLimit::active()->where('rule_id', $rule->id)->count()));
    }

    public function toggleRule(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer', 'enabled' => 'required|boolean']);
        $rule = SpeedRule::find($data['id']);
        if (!$rule) {
            return $this->fail([404, '规则不存在']);
        }
        $rule->enabled = $data['enabled'];
        $rule->save();
        $this->service->evaluate();
        SpeedLimitService::changed();
        return $this->success(true);
    }

    public function dropRule(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer']);
        $rule = SpeedRule::find($data['id']);
        if (!$rule) {
            return $this->fail([404, '规则不存在']);
        }
        SpeedLimit::whereNull('ended_at')->where('rule_id', $rule->id)
            ->update(['ended_at' => time(), 'end_reason' => SpeedLimit::END_CLEARED]);
        $rule->delete();
        SpeedLimitService::changed();
        return $this->success(true);
    }

    /** 按当前数据预估规则会命中多少用户（不写库） */
    public function previewRule(Request $request)
    {
        $data = $this->validateRule($request, false);
        $planIds = $data['plan_ids'];
        $exempt = User::where('speed_exempt', true)->pluck('id')->flip();
        $hits = [];
        if ($data['type'] === SpeedRule::TYPE_BURST) {
            $threshold = (float) $data['params']['threshold_gb'] * self::GB;
            $bytes = $this->service->windowBytes((int) $data['params']['window_minutes']);
            $ids = array_keys(array_filter($bytes, fn ($b) => $b >= $threshold));
            $users = User::whereIn('id', $ids)->get(['id', 'email', 'plan_id']);
            foreach ($users as $u) {
                if (!isset($exempt[$u->id]) && (!$planIds || in_array((int) $u->plan_id, $planIds, true))) {
                    $hits[] = ['id' => $u->id, 'email' => $u->email, 'value' => round($bytes[$u->id] / self::GB, 2) . ' GB'];
                }
            }
        } else {
            $percent = (float) $data['params']['percent'];
            $q = User::where('transfer_enable', '>', 0)
                ->whereRaw('(u + d) * 100 >= transfer_enable * ?', [$percent])
                ->where('banned', 0)->where('speed_exempt', false)
                ->where(fn ($q) => $q->whereNull('expired_at')->orWhere('expired_at', '>=', time()));
            if ($planIds) {
                $q->whereIn('plan_id', $planIds);
            }
            foreach ($q->limit(200)->get(['id', 'email', 'u', 'd', 'transfer_enable']) as $u) {
                $hits[] = ['id' => $u->id, 'email' => $u->email, 'value' => round(($u->u + $u->d) * 100 / $u->transfer_enable) . '%'];
            }
        }
        return $this->success(['count' => count($hits), 'users' => array_slice($hits, 0, 20)]);
    }

    public function records(Request $request)
    {
        $data = $request->validate([
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:10|max:100',
            'keyword' => 'nullable|string|max:128',
            'source' => ['nullable', Rule::in(array_keys(SpeedLimit::SOURCE_NAMES))],
            'status' => 'nullable|in:active,ended',
            'user_id' => 'nullable|integer',
        ]);
        $now = time();
        $query = SpeedLimit::with('rule:id,name')->orderByDesc('id');
        if (!empty($data['source'])) {
            $query->where('source', $data['source']);
        }
        if (!empty($data['user_id'])) {
            $query->where('user_id', (int) $data['user_id']);
        }
        if (($data['status'] ?? null) === 'active') {
            $query->active($now);
        } elseif (($data['status'] ?? null) === 'ended') {
            $query->where(fn ($q) => $q->whereNotNull('ended_at')->orWhere('expires_at', '<=', $now));
        }
        if (!empty($data['keyword'])) {
            $kw = $data['keyword'];
            $ids = User::where('email', 'like', "%{$kw}%")
                ->when(ctype_digit($kw), fn ($q) => $q->orWhere('id', (int) $kw))
                ->limit(500)->pluck('id');
            $query->whereIn('user_id', $ids);
        }
        $total = (clone $query)->count();
        $rows = $query->forPage((int) ($data['page'] ?? 1), (int) ($data['page_size'] ?? 20))->get();
        $emails = User::whereIn('id', $rows->pluck('user_id')->merge($rows->pluck('admin_id'))->filter()->unique())->pluck('email', 'id');
        return response()->json([
            'data' => $rows->map(fn (SpeedLimit $l) => $this->service->present($l, $emails[$l->user_id] ?? null, $l->admin_id ? ($emails[$l->admin_id] ?? null) : null)),
            'total' => $total,
        ]);
    }

    public function manual(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|integer',
            'speed_limit' => 'required|integer|min:1|max:100000',
            'hours' => 'nullable|integer|min:0|max:8760',
            'reason' => 'nullable|string|max:200',
        ], [
            'speed_limit.min' => '限速至少 1 Mbps，想断网请用封禁',
        ]);
        $user = User::find($data['user_id']);
        if (!$user) {
            return $this->fail([404, '用户不存在']);
        }
        if ($user->speed_exempt) {
            return $this->fail([422, '该用户在限速白名单里，先移出白名单再限速']);
        }
        $row = $this->service->addManual($user, (int) $data['speed_limit'], ($data['hours'] ?? 0) ?: null, $data['reason'] ?? null, $request->user()?->id);
        return $this->success($this->service->present($row, $user->email));
    }

    public function release(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer']);
        $row = SpeedLimit::find($data['id']);
        if (!$row) {
            return $this->fail([404, '记录不存在']);
        }
        $this->service->release($row);
        return $this->success(true);
    }

    public function user(Request $request)
    {
        $data = $request->validate(['user_id' => 'required|integer']);
        $user = User::find($data['user_id']);
        if (!$user) {
            return $this->fail([404, '用户不存在']);
        }
        return $this->success($this->service->userStatus($user));
    }

    public function exempt(Request $request)
    {
        $data = $request->validate(['user_id' => 'required|integer', 'exempt' => 'required|boolean']);
        $user = User::find($data['user_id']);
        if (!$user) {
            return $this->fail([404, '用户不存在']);
        }
        $this->service->setExempt($user, (bool) $data['exempt']);
        return $this->success($this->service->userStatus($user->refresh()));
    }

    public function exemptList()
    {
        return $this->success(User::where('speed_exempt', true)->orderBy('id')->limit(500)
            ->get(['id', 'email', 'plan_id', 'speed_limit'])
            ->map(fn (User $u) => ['id' => $u->id, 'email' => $u->email, 'plan_id' => $u->plan_id, 'speed_limit' => $u->speed_limit]));
    }

    /** 节点侧读到的生效名单（与 /api/v1/server/SpeedLimit/list 相同），后台核对用 */
    public function effective()
    {
        $list = $this->service->effectiveList();
        $emails = User::whereIn('id', array_column($list, 'id'))->pluck('email', 'id');
        return $this->success(array_map(fn ($r) => $r + ['email' => $emails[$r['id']] ?? null], $list));
    }

    /** @return array{id?: int|null, name: string, type: string, enabled: bool, plan_ids: list<int>, speed_limit: int, params: array<string, int|float>} */
    private function validateRule(Request $request, bool $full = true): array
    {
        $rules = [
            'id' => 'nullable|integer',
            'name' => $full ? 'required|string|max:64' : 'nullable|string|max:64',
            'type' => ['required', Rule::in([SpeedRule::TYPE_BURST, SpeedRule::TYPE_USAGE])],
            'enabled' => $full ? 'required|boolean' : 'nullable|boolean',
            'plan_ids' => 'present|array',
            'plan_ids.*' => 'integer|min:1',
            'speed_limit' => $full ? 'required|integer|min:1|max:100000' : 'nullable|integer|min:1|max:100000',
            'params' => 'required|array',
        ];
        if ($request->input('type') === SpeedRule::TYPE_BURST) {
            $rules += [
                'params.window_minutes' => 'required|integer|min:1|max:' . SpeedLimitService::MAX_WINDOW_MINUTES,
                'params.threshold_gb' => 'required|numeric|min:0.1|max:1000',
                'params.duration_minutes' => 'required|integer|min:1|max:1440',
            ];
        } else {
            $rules += ['params.percent' => 'required|numeric|min:1|max:100'];
        }
        $data = $request->validate($rules, [
            'name.required' => '请填写规则名称',
            'speed_limit.min' => '降到的速度至少 1 Mbps',
            'params.window_minutes.max' => '统计时长最多 ' . SpeedLimitService::MAX_WINDOW_MINUTES . ' 分钟',
            'params.threshold_gb.min' => '用量阈值至少 0.1 GB',
            'params.duration_minutes.max' => '降速时长最多 1440 分钟（24 小时）',
        ]);
        $planIds = array_values(array_unique(array_map('intval', $data['plan_ids'])));
        sort($planIds);
        $params = $data['type'] === SpeedRule::TYPE_BURST
            ? [
                'window_minutes' => (int) $data['params']['window_minutes'],
                'threshold_gb' => (float) $data['params']['threshold_gb'],
                'duration_minutes' => (int) $data['params']['duration_minutes'],
            ]
            : ['percent' => (float) $data['params']['percent']];
        return [
            'id' => $data['id'] ?? null,
            'name' => trim((string) ($data['name'] ?? '')),
            'type' => $data['type'],
            'enabled' => (bool) ($data['enabled'] ?? true),
            'plan_ids' => $planIds,
            'speed_limit' => (int) ($data['speed_limit'] ?? 0),
            'params' => $params,
        ];
    }

    /** @return array<string, mixed> */
    private function presentRule(SpeedRule $r, int $activeCount): array
    {
        return [
            'id' => $r->id,
            'name' => $r->name,
            'type' => $r->type,
            'type_name' => SpeedRule::TYPE_NAMES[$r->type] ?? $r->type,
            'enabled' => $r->enabled,
            'plan_ids' => array_map('intval', $r->plan_ids ?? []),
            'speed_limit' => $r->speed_limit,
            'params' => $r->params ?? [],
            'active_count' => $activeCount,
            'updated_at' => (int) $r->getRawOriginal('updated_at'),
        ];
    }
}
