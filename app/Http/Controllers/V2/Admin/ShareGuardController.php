<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShareEvent;
use App\Models\User;
use App\Services\ShareGuardService;
use Illuminate\Http\Request;

/**
 * 防共享：设置、正在超限名单、处理记录和手动处理。
 */
class ShareGuardController extends Controller
{
    public function __construct(private readonly ShareGuardService $service)
    {
    }

    public function overview()
    {
        $streaks = $this->service->streaks();
        $users = User::with('plan:id,name')->whereIn('id', array_keys($streaks))
            ->get(['id', 'email', 'plan_id'])->keyBy('id');
        $live = [];
        foreach ($streaks as $uid => $s) {
            $user = $users->get($uid);
            // 超过 5 分钟没更新的是调度停了留下的旧数据
            if (!$user || time() - $s['last'] > 300) {
                continue;
            }
            $live[] = [
                'user_id' => $uid,
                'email' => $user->email,
                'plan_name' => $user->plan?->name,
                'networks' => $s['n'],
                'allowed' => $s['allowed'],
                'ips' => $s['ips'],
                'since' => $s['since'],
            ];
        }
        usort($live, fn ($a, $b) => $a['since'] <=> $b['since']);

        $counts = ShareEvent::where('created_at', '>=', time() - 30 * 86400)->whereNull('ignored_at')
            ->groupBy('action')->selectRaw('action, COUNT(*) as cnt')->pluck('cnt', 'action');
        return $this->success([
            'settings' => ShareGuardService::settings(),
            'live' => $live,
            'counts' => [
                'observe' => (int) ($counts['observe'] ?? 0),
                'remind' => (int) ($counts['remind'] ?? 0),
                'limit' => (int) ($counts['limit'] ?? 0),
                'reset' => (int) ($counts['reset'] ?? 0),
            ],
            'exempt_users' => User::where('speed_exempt', true)->count(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $rules = [
            'mode' => 'required|in:off,observe,enforce',
            'limit_enable' => 'required|boolean',
            'reset_enable' => 'required|boolean',
        ];
        foreach (ShareGuardService::NUMBERS as $key => [, $min, $max]) {
            $rules[$key] = "required|integer|min:{$min}|max:{$max}";
        }
        $data = $request->validate($rules, [
            '*.integer' => '请填写整数',
            '*.required' => '请把设置填写完整',
            '*.min' => '填写的数值太小',
            '*.max' => '填写的数值太大',
        ]);
        $this->service->saveSettings($data);
        return $this->success(ShareGuardService::settings());
    }

    public function events(Request $request)
    {
        $data = $request->validate([
            'page' => 'integer|min:1',
            'page_size' => 'integer|min:1|max:100',
            'action' => 'nullable|in:observe,remind,limit,reset',
            'keyword' => 'nullable|string|max:128',
        ]);
        $page = ShareEvent::with('user:id,email,plan_id,banned,speed_exempt', 'user.plan:id,name')
            ->when($data['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when(trim((string) ($data['keyword'] ?? '')), fn ($q, $v) => $q->whereIn(
                'user_id',
                User::where('email', 'like', "%{$v}%")->select('id')
            ))
            ->orderByDesc('id')
            ->paginate($data['page_size'] ?? 20, ['*'], 'page', $data['page'] ?? 1);
        return response()->json([
            'data' => collect($page->items())->map(fn (ShareEvent $e) => [
                'id' => $e->id,
                'user_id' => $e->user_id,
                'email' => $e->user?->email,
                'plan_name' => $e->user?->plan?->name,
                'banned' => (bool) $e->user?->banned,
                'exempt' => (bool) $e->user?->speed_exempt,
                'action' => $e->action,
                'networks' => $e->networks,
                'allowed' => $e->allowed,
                'ips' => $e->ips ?? [],
                'duration_minutes' => $e->duration_minutes,
                'manual' => $e->admin_id !== null,
                'ignored' => $e->ignored_at !== null,
                'created_at' => $e->created_at,
            ])->all(),
            'total' => $page->total(),
        ]);
    }

    public function handle(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer', 'action' => 'required|in:remind,limit,reset']);
        $event = ShareEvent::find($data['id']);
        if (!$event || !$event->user) {
            return $this->fail([404, '记录或用户不存在']);
        }
        if ($event->user->is_admin) {
            return $this->fail([403, '不能处理管理员账号']);
        }
        $this->service->handle($event, $data['action'], $request->user()?->id);
        return $this->success(true);
    }

    public function ignore(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer', 'exempt' => 'boolean']);
        $event = ShareEvent::find($data['id']);
        if (!$event) {
            return $this->fail([404, '记录不存在']);
        }
        $this->service->ignore($event);
        if (($data['exempt'] ?? false) && $event->user) {
            $this->service->setExempt($event->user, true);
        }
        return $this->success(true);
    }
}
