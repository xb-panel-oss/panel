<?php

namespace App\Services;

use App\Jobs\SendEmailJob;
use App\Models\ShareEvent;
use App\Models\SpeedLimit;
use App\Models\User;
use App\Utils\Helper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * 防共享：找出多个网络持续同时使用同一订阅的用户，并按累计次数分级处理。
 *
 * 面板只看得到连接 IP，看不到真实设备，所以判定按「不同网络」而不是 IP 个数：
 * - 同一个 IPv4 /16 或 IPv6 /48 算一个网络（家里多台设备、运营商出口 IP 漂移不会多算）；
 * - IPv4、IPv6 分别计数取较大值（双栈设备同时有两种地址，不会算成两台）；
 * - 要连续超限满 sustain_minutes 分钟才算一次（Wi-Fi 切流量只会短暂重叠）。
 *
 * 处理按 window_days 天内的累计次数升级：提醒 → 限速 → 重置订阅。不会自动封号。
 * 管理员和限速白名单（speed_exempt）用户不参与判定。
 */
class ShareGuardService
{
    public const MODE_OFF = 'off';
    public const MODE_OBSERVE = 'observe';
    public const MODE_ENFORCE = 'enforce';

    private const PREFIX = 'share_guard_';
    private const STREAK_KEY = 'share_guard_streak';
    /** 两次评估间隔超过这个秒数，说明中间断过，重新计时 */
    private const STREAK_GAP = 300;
    /** 处理后用户端首页提示保留多久 */
    private const NOTICE_SECONDS = 3 * 86400;
    public const KEEP_DAYS = 180;

    /** 数值设置：键 => [默认, 最小, 最大] */
    public const NUMBERS = [
        'default_limit' => [3, 1, 50],
        'sustain_minutes' => [15, 10, 240],
        'cooldown_hours' => [24, 1, 168],
        'window_days' => [30, 1, 180],
        'limit_at' => [2, 1, 20],
        'limit_speed' => [40, 1, 10000],
        'limit_hours' => [24, 1, 720],
        'reset_at' => [3, 1, 20],
    ];

    public function __construct(
        private readonly DeviceStateService $devices,
        private readonly SpeedLimitService $speed,
    ) {
    }

    /**
     * @return array{mode: string, limit_enable: bool, reset_enable: bool, default_limit: int, sustain_minutes: int, cooldown_hours: int, window_days: int, limit_at: int, limit_speed: int, limit_hours: int, reset_at: int}
     */
    public static function settings(): array
    {
        $mode = (string) admin_setting(self::PREFIX . 'mode', self::MODE_OBSERVE);
        $num = fn (string $key): int => max(self::NUMBERS[$key][1], min(
            self::NUMBERS[$key][2],
            (int) admin_setting(self::PREFIX . $key, self::NUMBERS[$key][0])
        ));
        return [
            'mode' => in_array($mode, [self::MODE_OFF, self::MODE_OBSERVE, self::MODE_ENFORCE], true) ? $mode : self::MODE_OBSERVE,
            'limit_enable' => (bool) (int) admin_setting(self::PREFIX . 'limit_enable', 1),
            'reset_enable' => (bool) (int) admin_setting(self::PREFIX . 'reset_enable', 1),
            'default_limit' => $num('default_limit'),
            'sustain_minutes' => $num('sustain_minutes'),
            'cooldown_hours' => $num('cooldown_hours'),
            'window_days' => $num('window_days'),
            'limit_at' => $num('limit_at'),
            'limit_speed' => $num('limit_speed'),
            'limit_hours' => $num('limit_hours'),
            'reset_at' => $num('reset_at'),
        ];
    }

    /** @param array<string, mixed> $data 已校验的设置 */
    public function saveSettings(array $data): void
    {
        $save = [];
        foreach (['mode', ...array_keys(self::NUMBERS)] as $key) {
            $save[self::PREFIX . $key] = $data[$key];
        }
        foreach (['limit_enable', 'reset_enable'] as $key) {
            $save[self::PREFIX . $key] = $data[$key] ? 1 : 0;
        }
        $wasEnforcing = self::settings()['mode'] === self::MODE_ENFORCE;
        admin_setting($save);
        if ($wasEnforcing && $data['mode'] !== self::MODE_ENFORCE) {
            // 不再处罚：正在生效的共享限速立即解除
            $this->endLimits(SpeedLimit::whereNull('ended_at')->where('source', SpeedLimit::SOURCE_SHARE));
        }
        if ($data['mode'] === self::MODE_OFF) {
            Redis::del(self::STREAK_KEY);
        }
    }

    // ---------------------------------------------------------------- 判定

    /** 不同网络数：IPv4 按 /16、IPv6 按 /48 归并，两种地址分别计数取较大值 */
    public static function networkCount(array $ips): int
    {
        $v4 = $v6 = [];
        foreach ($ips as $ip) {
            $bin = @inet_pton((string) $ip);
            if ($bin === false) {
                continue;
            }
            // ::ffff:1.2.3.4 是 IPv4
            if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
                $bin = substr($bin, 12);
            }
            if (strlen($bin) === 4) {
                $v4[bin2hex(substr($bin, 0, 2))] = true;
            } else {
                $v6[bin2hex(substr($bin, 0, 6))] = true;
            }
        }
        return max(count($v4), count($v6));
    }

    /** @param array{default_limit: int} $settings */
    private static function allowed(User $user, array $settings): int
    {
        return (int) $user->device_limit > 0 ? (int) $user->device_limit : $settings['default_limit'];
    }

    /**
     * 每分钟执行一次。
     *
     * @return array{over: int, triggered: int}
     */
    public function evaluate(?int $now = null): array
    {
        $now ??= time();
        $settings = self::settings();
        if ($settings['mode'] === self::MODE_OFF) {
            return ['over' => 0, 'triggered' => 0];
        }

        $over = [];
        User::where('online_count', '>', 1)
            ->where('banned', 0)
            ->where('is_admin', 0)
            ->where('speed_exempt', false)
            ->chunkById(500, function (Collection $users) use (&$over, $settings) {
                $online = $this->devices->getUsersDevices($users->pluck('id')->all());
                foreach ($users as $user) {
                    $ips = $online[$user->id] ?? [];
                    $n = self::networkCount($ips);
                    $allowed = self::allowed($user, $settings);
                    if ($n > $allowed) {
                        $over[$user->id] = ['user' => $user, 'n' => $n, 'allowed' => $allowed, 'ips' => $ips];
                    }
                }
            });

        $streaks = $this->streaks();
        foreach (array_diff(array_keys($streaks), array_keys($over)) as $uid) {
            Redis::hdel(self::STREAK_KEY, (string) $uid);
        }

        $triggered = 0;
        foreach ($over as $uid => $hit) {
            $old = $streaks[$uid] ?? null;
            $streak = $old && $now - $old['last'] <= self::STREAK_GAP
                ? $old
                : ['since' => $now, 'n' => 0, 'ips' => []];
            $streak['last'] = $now;
            $streak['allowed'] = $hit['allowed'];
            if ($hit['n'] >= $streak['n']) {
                $streak['n'] = $hit['n'];
                $streak['ips'] = array_slice($hit['ips'], 0, 20);
            }
            Redis::hset(self::STREAK_KEY, (string) $uid, json_encode($streak));

            if ($now - $streak['since'] < $settings['sustain_minutes'] * 60 || $this->coolingDown($uid, $settings, $now)) {
                continue;
            }
            try {
                $action = $settings['mode'] === self::MODE_ENFORCE
                    ? self::nextAction($this->strikes($uid, $settings, $now) + 1, $settings)
                    : ShareEvent::ACTION_OBSERVE;
                $this->apply($hit['user'], $action, $streak, $settings, null, $now);
                $triggered++;
            } catch (\Throwable $e) {
                // 一个用户处理失败不影响其他人
                Log::error('防共享处理失败', ['user_id' => $uid, 'error' => $e->getMessage()]);
            }
        }
        return ['over' => count($over), 'triggered' => $triggered];
    }

    /** @return array<int, array{since: int, last: int, n: int, allowed: int, ips: list<string>}> */
    public function streaks(): array
    {
        $out = [];
        foreach (Redis::hgetall(self::STREAK_KEY) ?: [] as $uid => $json) {
            $row = json_decode((string) $json, true);
            if (is_array($row) && isset($row['since'], $row['last'], $row['n'])) {
                $out[(int) $uid] = [
                    'since' => (int) $row['since'],
                    'last' => (int) $row['last'],
                    'n' => (int) $row['n'],
                    'allowed' => (int) ($row['allowed'] ?? 0),
                    'ips' => array_values((array) ($row['ips'] ?? [])),
                ];
            }
        }
        return $out;
    }

    /** 冷却期内不重复处理。只观察的记录不影响切到「自动处理」后的第一次提醒 */
    private function coolingDown(int $userId, array $settings, int $now): bool
    {
        return ShareEvent::where('user_id', $userId)
            ->where('created_at', '>', $now - $settings['cooldown_hours'] * 3600)
            ->when($settings['mode'] === self::MODE_ENFORCE, fn ($q) => $q->where(
                fn ($q) => $q->where('action', '!=', ShareEvent::ACTION_OBSERVE)->orWhereNotNull('ignored_at')
            ))
            ->exists();
    }

    /** 统计窗口内真正处理过的次数（不含只观察和误判） */
    private function strikes(int $userId, array $settings, int $now): int
    {
        return ShareEvent::where('user_id', $userId)
            ->where('created_at', '>', $now - $settings['window_days'] * 86400)
            ->where('action', '!=', ShareEvent::ACTION_OBSERVE)
            ->whereNull('ignored_at')
            ->count();
    }

    /** 第 $n 次该怎么处理 */
    public static function nextAction(int $n, array $settings): string
    {
        // 第一次一定先提醒，不会不打招呼就处罚
        if ($n > 1 && $settings['reset_enable'] && $n >= $settings['reset_at']) {
            return ShareEvent::ACTION_RESET;
        }
        if ($n > 1 && $settings['limit_enable'] && $n >= $settings['limit_at']) {
            return ShareEvent::ACTION_LIMIT;
        }
        return ShareEvent::ACTION_REMIND;
    }

    // ---------------------------------------------------------------- 处理

    /** @param array{since: int, n: int, allowed: int, ips: list<string>} $evidence */
    private function apply(User $user, string $action, array $evidence, array $settings, ?int $adminId, int $now): ShareEvent
    {
        $event = ShareEvent::create([
            'user_id' => $user->id,
            'action' => $action,
            'networks' => $evidence['n'],
            'allowed' => $evidence['allowed'],
            'ips' => $evidence['ips'],
            'started_at' => $evidence['since'],
            'duration_minutes' => intdiv(max(0, $now - $evidence['since']), 60),
            'admin_id' => $adminId,
            'created_at' => $now,
        ]);
        if ($action === ShareEvent::ACTION_LIMIT) {
            $this->endLimits(SpeedLimit::whereNull('ended_at')->where('source', SpeedLimit::SOURCE_SHARE)->where('user_id', $user->id));
            $limit = SpeedLimit::create([
                'user_id' => $user->id,
                'source' => SpeedLimit::SOURCE_SHARE,
                'speed_limit' => $settings['limit_speed'],
                'reason' => sprintf('%d 个网络同时使用（允许 %d 个）', $evidence['n'], $evidence['allowed']),
                'admin_id' => $adminId,
                'started_at' => $now,
                'expires_at' => $now + $settings['limit_hours'] * 3600,
            ]);
            $event->update(['speed_limit_id' => $limit->id]);
            SpeedLimitService::changed();
        } elseif ($action === ShareEvent::ACTION_RESET) {
            $user->uuid = Helper::guid(true);
            $user->token = Helper::guid();
            $user->save();
        }
        if ($action !== ShareEvent::ACTION_OBSERVE) {
            $this->mail($user, $event, $settings);
        }
        return $event;
    }

    /** 管理员按某条记录手动处理 */
    public function handle(ShareEvent $source, string $action, ?int $adminId): ?ShareEvent
    {
        $user = $source->user;
        if (!$user) {
            return null;
        }
        return $this->apply($user, $action, [
            'since' => time() - $source->duration_minutes * 60,
            'n' => $source->networks,
            'allowed' => $source->allowed,
            'ips' => $source->ips ?? [],
        ], self::settings(), $adminId, time());
    }

    /** 标记误判：不计入累计次数，并解除这条记录带来的限速（重置过的订阅无法恢复） */
    public function ignore(ShareEvent $event): void
    {
        $event->update(['ignored_at' => $event->ignored_at ?? time()]);
        if ($event->speed_limit_id) {
            $this->endLimits(SpeedLimit::whereNull('ended_at')->whereKey($event->speed_limit_id));
        }
    }

    /** 加入或移出白名单（和限速共用同一份） */
    public function setExempt(User $user, bool $exempt): void
    {
        $this->speed->setExempt($user, $exempt);
        if ($exempt) {
            Redis::hdel(self::STREAK_KEY, (string) $user->id);
        }
    }

    /** @param \Illuminate\Database\Eloquent\Builder<SpeedLimit> $query */
    private function endLimits($query): void
    {
        if ($query->update(['ended_at' => time(), 'end_reason' => SpeedLimit::END_RELEASED]) > 0) {
            SpeedLimitService::changed();
        }
    }

    // ---------------------------------------------------------------- 通知用户

    private function mail(User $user, ShareEvent $event, array $settings): void
    {
        if (!$user->email) {
            return;
        }
        $app = (string) admin_setting('app_name', 'XBoard');
        $lead = "您好，系统检测到您的订阅在 {$event->networks} 个不同网络中同时使用，超过了允许的 {$event->allowed} 个。";
        $help = '如果订阅链接不是您本人分享出去的，请登录后在「我的」里重置订阅链接。如果是正常使用，请提交工单联系我们。';
        [$subject, $body] = match ($event->action) {
            ShareEvent::ACTION_LIMIT => ['订阅多处同时使用，已临时调整网速', "由于再次出现这种情况，您的网速已临时调整，{$settings['limit_hours']} 小时后自动恢复。\n\n{$help}"],
            ShareEvent::ACTION_RESET => ['订阅链接已重置，请重新导入', "由于多次出现这种情况，为保护您的流量，订阅链接已重置，旧链接不能再使用。套餐时长和流量不受影响。\n\n请登录后重新复制订阅链接并导入客户端。如果是正常使用，请提交工单联系我们。"],
            default => ['您的订阅正在多处同时使用', "套餐仅供本人使用，多人共用会加快流量消耗，也可能导致网速调整或订阅链接重置。\n\n{$help}"],
        };
        SendEmailJob::dispatch([
            'email' => $user->email,
            'subject' => "{$app} - {$subject}",
            'template_name' => 'notify',
            'template_value' => ['name' => $app, 'url' => admin_setting('app_url'), 'content' => "{$lead}\n\n{$body}"],
        ]);
    }

    /**
     * 用户端首页提示：最近一次处理后保留 3 天；换过订阅链接后不再提示「去重置」。
     *
     * @return array{active: bool, action?: string, message?: string}
     */
    public function userNotice(User $user, ?int $now = null): array
    {
        $now ??= time();
        // 只观察模式下管理员也可以手动处理，照样提示
        if (self::settings()['mode'] === self::MODE_OFF || $user->speed_exempt) {
            return ['active' => false];
        }
        $event = ShareEvent::where('user_id', $user->id)
            ->where('created_at', '>', $now - self::NOTICE_SECONDS)
            ->where('action', '!=', ShareEvent::ACTION_OBSERVE)
            ->whereNull('ignored_at')
            ->orderByDesc('id')
            ->first();
        if (!$event) {
            return ['active' => false];
        }
        $message = match ($event->action) {
            ShareEvent::ACTION_LIMIT => SpeedLimit::active($now)->whereKey((int) $event->speed_limit_id)->exists()
                ? '订阅在多个网络同时使用，网速已临时调整。如非本人分享，请重置订阅链接'
                : null,
            ShareEvent::ACTION_RESET => '订阅因多处同时使用已重置，请重新复制链接并导入客户端',
            default => "订阅正在 {$event->networks} 个网络同时使用。如非本人分享，请重置订阅链接",
        };
        return $message === null
            ? ['active' => false]
            : ['active' => true, 'action' => $event->action, 'message' => $message];
    }
}
