<?php

namespace App\Services;

use App\Jobs\SendTelegramJob;
use App\Models\User;
use App\Services\TelegramGroupKit as Kit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Telegram 群管理：管理员快捷命令、违禁词、举报、服务消息清理、夜间模式、定时消息、过期用户处理。
 * Telegram 调用失败一律只记日志，不打断消息处理。
 */
class TelegramGroupAdmin
{
    public const ADMIN_COMMANDS = ['/warn', '/unwarn', '/warns', '/mute', '/unmute', '/kick', '/ban', '/unban', '/del', '/adminhelp'];

    /** 举报：同一人两次举报间隔（秒）/ 举报计数保留时长 */
    public const REPORT_COOLDOWN_SECONDS = 60;
    public const REPORT_TTL_SECONDS = 86400;

    protected array $config;
    /** @var callable(int, int): bool */
    protected $isAdmin;

    public function __construct(protected TelegramService $tg, array $config, callable $isAdmin)
    {
        $this->config = Kit::config($config);
        $this->isAdmin = $isAdmin;
    }

    protected function admin(int $chatId, int $userId): bool
    {
        return (bool) call_user_func($this->isAdmin, $chatId, $userId);
    }

    // ---------------------------------------------------------------- 管理员命令

    public function isAdminCommand(string $command): bool
    {
        return in_array($command, self::ADMIN_COMMANDS, true);
    }

    /**
     * 管理员命令（群里用）。普通成员发这些命令直接删掉不理。
     * 目标：回复某人的消息；/unban /unmute /unwarn /warns 也可以直接跟 Telegram 数字 id。
     */
    public function handleAdminCommand(object $msg): bool
    {
        $command = (string) $msg->command;
        if (!$this->isAdminCommand($command) || ($msg->is_private ?? true)) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        $fromId = (int) ($msg->from_id ?? 0);
        if (!Kit::bool($this->config, 'group_admin_cmd_enable')) {
            return false;
        }
        $this->safeDelete($chatId, (int) $msg->message_id);
        if (!$fromId || !$this->admin($chatId, $fromId)) {
            return true;
        }

        if ($command === '/adminhelp') {
            $this->say($chatId, $this->adminHelpText());
            return true;
        }

        $args = array_values(array_filter($msg->args ?? [], fn($a) => $a !== ''));
        [$targetId, $targetName] = $this->target($msg, $args);
        if ($command === '/del') {
            if (!empty($msg->reply_to_message_id)) {
                $this->safeDelete($chatId, (int) $msg->reply_to_message_id);
            }
            return true;
        }
        if (!$targetId) {
            $this->say($chatId, "用法：回复要处理的那个人的消息，再发 {$command}。发 /adminhelp 看全部命令。");
            return true;
        }
        if (!in_array($command, ['/unban', '/unmute', '/unwarn', '/warns'], true)
            && (!empty($msg->reply_to_is_bot) || $this->admin($chatId, $targetId))) {
            $this->say($chatId, '不能对管理员或机器人这样操作。');
            return true;
        }
        $who = Kit::mention($targetId, $targetName);
        $reason = trim(implode(' ', $args));

        switch ($command) {
            case '/warn':
                $this->warn($chatId, $targetId, $targetName, $reason, $fromId);
                break;
            case '/unwarn':
                $last = DB::table('v2_telegram_warn')->where('chat_id', $chatId)->where('telegram_id', $targetId)
                    ->orderByDesc('id')->first();
                if ($last) {
                    DB::table('v2_telegram_warn')->where('id', $last->id)->delete();
                }
                $this->say($chatId, "✅ 已撤销 {$who} 的一次警告，当前 {$this->warnCount($chatId, $targetId)}/{$this->warnLimit()} 次。", 'HTML');
                break;
            case '/warns':
                $this->say($chatId, "{$who} 当前警告 {$this->warnCount($chatId, $targetId)}/{$this->warnLimit()} 次。", 'HTML');
                break;
            case '/mute':
                $seconds = 3600;
                if (isset($args[0]) && ($parsed = Kit::parseDuration($args[0])) !== null) {
                    $seconds = $parsed;
                    $reason = trim(implode(' ', array_slice($args, 1)));
                }
                if ($this->restrict($chatId, $targetId, time() + $seconds)) {
                    $this->say($chatId, "🔇 {$who} 已被禁言 " . Kit::durationText($seconds) . $this->reasonSuffix($reason) . '。', 'HTML');
                }
                break;
            case '/unmute':
                try {
                    $this->tg->unrestrictChatMember($chatId, $targetId);
                    TelegramGroupGuard::removePendingVerify($chatId, $targetId);
                    $this->say($chatId, "🔊 {$who} 已解除禁言。", 'HTML');
                } catch (\Exception $e) {
                    $this->logFail('解除禁言', $chatId, $targetId, $e);
                }
                break;
            case '/kick':
                try {
                    $this->tg->banChatMember($chatId, $targetId);
                    $this->tg->unbanChatMember($chatId, $targetId);
                    $this->say($chatId, "👢 {$who} 已被移出群组（可以重新加入）" . $this->reasonSuffix($reason) . '。', 'HTML');
                } catch (\Exception $e) {
                    $this->logFail('移出群组', $chatId, $targetId, $e);
                }
                break;
            case '/ban':
                try {
                    $this->tg->banChatMember($chatId, $targetId);
                    if (!empty($msg->reply_to_message_id)) {
                        $this->safeDelete($chatId, (int) $msg->reply_to_message_id);
                    }
                    $this->say($chatId, "⛔ {$who} 已被封禁（不能再加入）" . $this->reasonSuffix($reason) . '。', 'HTML');
                } catch (\Exception $e) {
                    $this->logFail('封禁', $chatId, $targetId, $e);
                }
                break;
            case '/unban':
                try {
                    $this->tg->unbanChatMember($chatId, $targetId);
                    $this->say($chatId, "✅ {$who} 已解除封禁，可以重新加入。", 'HTML');
                } catch (\Exception $e) {
                    $this->logFail('解除封禁', $chatId, $targetId, $e);
                }
                break;
        }
        return true;
    }

    public function adminHelpText(): string
    {
        return "🛡 管理员命令（回复某人的消息后发送；命令消息会自动删掉）\n"
            . "/warn 原因 - 警告，满 {$this->warnLimit()} 次自动禁言 " . Kit::durationText($this->warnMuteSeconds()) . "\n"
            . "/unwarn - 撤销一次警告\n"
            . "/warns - 查看警告次数\n"
            . "/mute 30m 原因 - 禁言（时长 30m / 2h / 1d，默认 1 小时）\n"
            . "/unmute - 解除禁言\n"
            . "/kick - 移出群组（可重新加入）\n"
            . "/ban - 封禁并删掉这条消息\n"
            . "/unban - 解除封禁（也可以 /unban 数字ID）\n"
            . "/del - 删掉这条消息\n"
            . "/hongbao 10G 10 祝福语 - 发流量红包\n"
            . "/giveaway 30m 3 1G 标题 - 发起抽奖（奖品写 1G 或 5元，其他文字需人工发奖）\n"
            . "/quiz - 立即出一道题";
    }

    /** @return array{0: int|null, 1: string} */
    protected function target(object $msg, array &$args): array
    {
        if (!empty($msg->reply_to_from_id)) {
            $name = (string) ($msg->reply_to_from_name ?? '');
            return [(int) $msg->reply_to_from_id, $name !== '' ? $name : (string) ($msg->reply_to_from_username ?? '')];
        }
        if (isset($args[0]) && preg_match('/^\d{5,}$/', $args[0])) {
            $id = (int) array_shift($args);
            return [$id, (string) $id];
        }
        return [null, ''];
    }

    protected function reasonSuffix(string $reason): string
    {
        return $reason !== '' ? '，原因：' . Kit::e(mb_substr($reason, 0, 100)) : '';
    }

    // ---------------------------------------------------------------- 警告

    public function warnLimit(): int
    {
        return Kit::int($this->config, 'group_warn_limit', 1, 20);
    }

    public function warnMuteSeconds(): int
    {
        return Kit::parseDuration((string) $this->config['group_warn_mute']) ?? 86400;
    }

    public function warnCount(int $chatId, int $telegramId): int
    {
        return DB::table('v2_telegram_warn')->where('chat_id', $chatId)->where('telegram_id', $telegramId)->count();
    }

    /** 记一次警告，满次数禁言并清零。返回当前次数（禁言后为 0）。 */
    public function warn(int $chatId, int $telegramId, string $name, string $reason, ?int $adminId): int
    {
        $now = time();
        DB::table('v2_telegram_warn')->insert([
            'chat_id' => $chatId,
            'telegram_id' => $telegramId,
            'admin_telegram_id' => $adminId,
            'reason' => mb_substr($reason, 0, 255),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $count = $this->warnCount($chatId, $telegramId);
        $limit = $this->warnLimit();
        $who = Kit::mention($telegramId, $name);
        if ($count >= $limit) {
            $seconds = $this->warnMuteSeconds();
            DB::table('v2_telegram_warn')->where('chat_id', $chatId)->where('telegram_id', $telegramId)->delete();
            $this->restrict($chatId, $telegramId, $now + $seconds);
            $this->say($chatId, "🔇 {$who} 警告满 {$limit} 次，已禁言 " . Kit::durationText($seconds) . $this->reasonSuffix($reason) . '。', 'HTML');
            return 0;
        }
        $this->say($chatId, "⚠️ {$who} 收到警告（{$count}/{$limit}）" . $this->reasonSuffix($reason) . "。满 {$limit} 次将禁言 " . Kit::durationText($this->warnMuteSeconds()) . '。', 'HTML');
        return $count;
    }

    // ---------------------------------------------------------------- 违禁词

    /** 违禁词：后台一行一个（也可逗号分隔），不区分大小写，忽略空格和常见分隔符。 */
    public function bannedWords(): array
    {
        return array_values(array_filter(array_map(
            fn($w) => self::normalize($w),
            Kit::lines((string) $this->config['group_banned_words'], true)
        )));
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        return (string) preg_replace('/[\s\.\-_\*·,，。!！?？~～|\/\\\\]+/u', '', $text);
    }

    public function matchBannedWord(string $text): ?string
    {
        $normalized = self::normalize($text);
        if ($normalized === '') {
            return null;
        }
        foreach ($this->bannedWords() as $word) {
            if ($word !== '' && str_contains($normalized, $word)) {
                return $word;
            }
        }
        return null;
    }

    /** 群里非管理员消息命中违禁词：删掉 + 记一次警告。返回 true 表示已处理（消息已删）。 */
    public function checkBannedWords(object $msg): bool
    {
        if (($msg->is_private ?? true) || empty($msg->from_id) || ($msg->from_is_bot ?? false)) {
            return false;
        }
        $text = (string) ($msg->text ?? '');
        if ($text === '' || $this->matchBannedWord($text) === null) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        if ($this->admin($chatId, (int) $msg->from_id)) {
            return false;
        }
        $this->safeDelete($chatId, (int) $msg->message_id);
        $this->warn($chatId, (int) $msg->from_id, (string) ($msg->from_name ?? ''), '发送违禁内容', null);
        return true;
    }

    // ---------------------------------------------------------------- 举报

    public function handleReport(object $msg): bool
    {
        if (($msg->command ?? '') !== '/report') {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        if ($msg->is_private ?? true) {
            $this->say($chatId, '举报请在群里回复那条消息后发送 /report。');
            return true;
        }
        if (!Kit::bool($this->config, 'group_report_enable')) {
            return false;
        }
        $this->safeDelete($chatId, (int) $msg->message_id);
        $reporterId = (int) ($msg->from_id ?? 0);
        $targetId = (int) ($msg->reply_to_from_id ?? 0);
        $targetMessageId = (int) ($msg->reply_to_message_id ?? 0);
        if (!$reporterId || !$targetId || !$targetMessageId) {
            $this->say($chatId, '举报方法：回复那条可疑消息，再发送 /report。');
            return true;
        }
        if ($targetId === $reporterId || !empty($msg->reply_to_is_bot) || $this->admin($chatId, $targetId)) {
            return true;
        }
        if (!Cache::add("tg_report_cd:{$chatId}:{$reporterId}", 1, self::REPORT_COOLDOWN_SECONDS)) {
            return true;
        }

        $key = "tg_report:{$chatId}:{$targetMessageId}";
        $reporters = Cache::get($key, []);
        $reporters = is_array($reporters) ? $reporters : [];
        if (in_array($reporterId, $reporters, true)) {
            return true;
        }
        $reporters[] = $reporterId;
        Cache::put($key, $reporters, self::REPORT_TTL_SECONDS);
        $count = count($reporters);
        $threshold = Kit::int($this->config, 'group_report_threshold', 1, 50);

        $link = Kit::messageLink($chatId, $targetMessageId);
        $excerpt = Kit::plain(mb_substr((string) ($msg->reply_to_text ?? ''), 0, 120));
        $this->tg->sendMessageWithAdmin(
            "🚩 群举报（第 {$count} 人举报）\n"
            . '被举报：' . Kit::plain((string) ($msg->reply_to_from_name ?? '')) . "（ID {$targetId}）\n"
            . '举报人：' . Kit::plain((string) ($msg->from_name ?? '')) . "（ID {$reporterId}）\n"
            . ($excerpt !== '' ? "内容：{$excerpt}\n" : '')
            . ($link ? "查看：{$link}" : ''),
            true
        );

        if ($count >= $threshold) {
            $this->safeDelete($chatId, $targetMessageId);
            $this->say($chatId, "🚩 一条消息被 {$count} 人举报，已先删除，等管理员复核。");
        } else {
            $this->say($chatId, '✅ 已通知管理员，感谢举报。');
        }
        return true;
    }

    // ---------------------------------------------------------------- 服务消息

    /** 有人退群、置顶、改群名/头像等系统提示：自动删掉。返回 true 表示是服务消息（不用再往下处理）。 */
    public function handleServiceMessage(object $msg): bool
    {
        if (empty($msg->service_type) || ($msg->is_private ?? true)) {
            return false;
        }
        if (Kit::bool($this->config, 'group_clean_service_enable')) {
            $this->safeDelete((int) $msg->chat_id, (int) $msg->message_id);
        }
        return true;
    }

    // ---------------------------------------------------------------- 夜间模式

    /** 当前分钟是否在夜间时段（支持跨零点，比如 23:00–07:00）。 */
    public static function inWindow(int $minute, int $start, int $end): bool
    {
        if ($start === $end) {
            return false;
        }
        return $start < $end
            ? ($minute >= $start && $minute < $end)
            : ($minute >= $start || $minute < $end);
    }

    public static function nightPermissions(string $mode, ?array $dayPermissions): array
    {
        $media = [
            'can_send_audios', 'can_send_documents', 'can_send_photos', 'can_send_videos',
            'can_send_video_notes', 'can_send_voice_notes', 'can_send_polls', 'can_send_other_messages',
            'can_add_web_page_previews',
        ];
        if ($mode === 'mute') {
            $permissions = ['can_send_messages' => false];
            foreach ($media as $key) {
                $permissions[$key] = false;
            }
            return $permissions;
        }
        $permissions = TelegramGroupGuard::memberPermissions($dayPermissions);
        foreach ($media as $key) {
            $permissions[$key] = false;
        }
        return $permissions;
    }

    /**
     * 每分钟调用：进入夜间时段时改全群权限并发通知，离开时恢复白天的权限。
     * 返回 'on' / 'off'（本次切换了）或 null（没变化）。
     */
    public function runNightMode(?int $now = null): ?string
    {
        $chatId = Kit::mainChatId($this->config);
        if ($chatId === null) {
            return null;
        }
        $now = $now ?? time();
        $stateKey = "tg_night_state:{$chatId}";
        $savedKey = "tg_night_saved:{$chatId}";
        $isOn = Cache::get($stateKey) === 'on';
        $start = Kit::minuteOfDay((string) $this->config['group_night_start']);
        $end = Kit::minuteOfDay((string) $this->config['group_night_end']);
        $enabled = Kit::bool($this->config, 'group_night_enable') && $start !== null && $end !== null;
        $minute = (int) date('G', $now) * 60 + (int) date('i', $now);
        $shouldOn = $enabled && self::inWindow($minute, (int) $start, (int) $end);

        try {
            if ($shouldOn && !$isOn) {
                $day = $this->tg->currentChatPermissions($chatId);
                Cache::forever($savedKey, $day ?? []);
                $mode = (string) $this->config['group_night_mode'] === 'mute' ? 'mute' : 'text';
                $this->tg->setChatPermissions($chatId, self::nightPermissions($mode, $day));
                Cache::forever($stateKey, 'on');
                $this->say($chatId, "🌙 夜间模式开始（{$this->config['group_night_start']}–{$this->config['group_night_end']}）："
                    . ($mode === 'mute' ? '全群暂停发言' : '只能发文字，暂停图片、视频、文件和贴纸')
                    . '，到点自动恢复。晚安～');
                return 'on';
            }
            if (!$shouldOn && $isOn) {
                $saved = Cache::get($savedKey);
                $this->tg->setChatPermissions($chatId, TelegramGroupGuard::memberPermissions(is_array($saved) && $saved ? $saved : null));
                Cache::forget($savedKey);
                Cache::forever($stateKey, 'off');
                $this->say($chatId, '☀️ 夜间模式结束，群里恢复正常发言。早上好～');
                return 'off';
            }
        } catch (\Exception $e) {
            Log::warning('Telegram 夜间模式切换失败（检查机器人管理员权限）', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
        }
        return null;
    }

    // ---------------------------------------------------------------- 定时消息

    /**
     * 定时消息配置，一行一条：`09:00 | 内容` 或 `09:00 | 置顶 | 内容`，内容里写 \n 换行。
     *
     * @return array<int, array{key: string, minute: int, pin: bool, text: string}>
     */
    public function scheduledMessages(): array
    {
        $items = [];
        foreach (Kit::lines((string) $this->config['group_schedule_messages']) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 2 || ($minute = Kit::minuteOfDay($parts[0])) === null) {
                continue;
            }
            $pin = false;
            if (count($parts) >= 3 && in_array($parts[1], ['置顶', 'pin'], true)) {
                $pin = true;
                $text = implode('|', array_slice($parts, 2));
            } else {
                $text = implode('|', array_slice($parts, 1));
            }
            $text = trim(str_replace('\\n', "\n", $text));
            if ($text === '') {
                continue;
            }
            $items[] = ['key' => md5($line), 'minute' => $minute, 'pin' => $pin, 'text' => $text];
        }
        return $items;
    }

    /** 每分钟调用：到点发送（错过最多 10 分钟内补发），每条每天一次。返回发送条数。 */
    public function runScheduledMessages(?int $now = null): int
    {
        $chatId = Kit::mainChatId($this->config);
        if ($chatId === null) {
            return 0;
        }
        $now = $now ?? time();
        $minute = (int) date('G', $now) * 60 + (int) date('i', $now);
        $date = date('Y-m-d', $now);
        $sent = 0;
        foreach ($this->scheduledMessages() as $item) {
            if ($minute < $item['minute'] || $minute > $item['minute'] + 10) {
                continue;
            }
            if (!Cache::add("tg_sched:{$chatId}:{$date}:{$item['key']}", 1, 2 * 86400)) {
                continue;
            }
            try {
                $messageId = $this->tg->sendMessageForId($chatId, $item['text']);
            } catch (\Exception $e) {
                Log::warning('Telegram 定时消息发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
                continue;
            }
            $sent++;
            $lastKey = "tg_sched_last:{$chatId}:{$item['key']}";
            $previous = (int) Cache::get($lastKey, 0);
            if ($previous > 0 && Kit::bool($this->config, 'group_schedule_delete_previous')) {
                $this->safeDelete($chatId, $previous);
            }
            if ($messageId) {
                Cache::forever($lastKey, $messageId);
                if ($item['pin']) {
                    try {
                        $this->tg->pinChatMessage($chatId, $messageId);
                    } catch (\Exception $e) {
                        Log::warning('Telegram 定时消息置顶失败（检查机器人置顶权限）', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
                    }
                }
            }
        }
        return $sent;
    }

    // ---------------------------------------------------------------- 过期用户

    /**
     * 每小时调用：已绑定 Telegram、套餐到期且还在主群里的人——到期后私聊提醒一次，
     * 超过宽限天数仍未续费则禁言（或移出）；续费后自动恢复。
     *
     * @return array{reminded: int, acted: int, restored: int}
     */
    public function runExpiredMembers(?int $now = null): array
    {
        $stats = ['reminded' => 0, 'acted' => 0, 'restored' => 0];
        $chatId = Kit::mainChatId($this->config);
        if ($chatId === null) {
            return $stats;
        }
        $now = $now ?? time();
        $stats['restored'] = $this->restoreRenewed($chatId, $now);
        if (!Kit::bool($this->config, 'group_expire_enable')) {
            return $stats;
        }
        $grace = Kit::int($this->config, 'group_expire_grace_days', 0, 60) * 86400;
        $action = (string) $this->config['group_expire_action'] === 'kick' ? 'kick' : 'mute';

        User::query()
            ->select(['id', 'telegram_id', 'expired_at', 'plan_id', 'banned'])
            ->whereNotNull('telegram_id')
            ->where('telegram_id', '!=', 0)
            ->where('banned', 0)
            ->whereNotNull('expired_at')
            ->where('expired_at', '>', 0)
            ->where('expired_at', '<=', $now)
            ->chunkById(200, function ($users) use ($chatId, $now, $grace, $action, &$stats) {
                foreach ($users as $user) {
                    $tgId = (int) $user->telegram_id;
                    $expiredAt = (int) $user->expired_at;
                    $row = DB::table('v2_telegram_expire_action')->where('user_id', $user->id)->where('chat_id', $chatId)->first();
                    if ($row && (int) $row->expired_at === $expiredAt && $row->muted_at) {
                        continue;
                    }
                    if (!$this->stillInGroup($chatId, $tgId)) {
                        continue;
                    }
                    if (!$row || (int) $row->expired_at !== $expiredAt) {
                        DB::table('v2_telegram_expire_action')->updateOrInsert(
                            ['user_id' => $user->id, 'chat_id' => $chatId],
                            ['telegram_id' => $tgId, 'expired_at' => $expiredAt, 'reminded_at' => $now, 'muted_at' => null,
                                'created_at' => $now, 'updated_at' => $now]
                        );
                        SendTelegramJob::dispatch($tgId, $this->expireReminderText($grace, $action));
                        $stats['reminded']++;
                        continue;
                    }
                    if ($now < $expiredAt + $grace) {
                        continue;
                    }
                    try {
                        if ($action === 'kick') {
                            $this->tg->banChatMember($chatId, $tgId);
                            $this->tg->unbanChatMember($chatId, $tgId);
                        } else {
                            $this->tg->muteChatMember($chatId, $tgId);
                            // 进待验证名单：续费后私聊发订阅链接即可马上解禁（不用等下一轮扫描）
                            TelegramGroupGuard::addPendingVerify($chatId, $tgId, $now);
                        }
                    } catch (\Exception $e) {
                        $this->logFail('到期处理', $chatId, $tgId, $e, false);
                        continue;
                    }
                    DB::table('v2_telegram_expire_action')->where('id', $row->id)->update(['muted_at' => $now, 'updated_at' => $now]);
                    $stats['acted']++;
                }
            });
        return $stats;
    }

    public function expireReminderText(int $graceSeconds, string $action): string
    {
        $days = intdiv($graceSeconds, 86400);
        $result = $action === 'kick' ? '移出群组' : '在群里禁言';
        return "⏰ 您的套餐已到期\n\n"
            . ($days > 0 ? "{$days} 天内续费可以继续在群里正常发言，超时会被{$result}。" : "群里只对有效套餐的用户开放发言，现在会被{$result}。")
            . "\n续费后会自动恢复。商城：" . TelegramGroupGuard::STORE_URL;
    }

    /** 已处理过（提醒/禁言）的人续费了：解除禁言、清记录。返回恢复人数。 */
    protected function restoreRenewed(int $chatId, int $now): int
    {
        $restored = 0;
        $rows = DB::table('v2_telegram_expire_action')->where('chat_id', $chatId)->get();
        foreach ($rows as $row) {
            $user = User::find($row->user_id);
            $renewed = $user && Kit::planValid($user, $now) && (int) $user->telegram_id === (int) $row->telegram_id;
            if (!$renewed && $user && !$user->banned) {
                continue;
            }
            // 移出群组的人没有禁言可解，续费后自己重新进群即可（入群时已绑定有效套餐免验证）
            if ($renewed && $row->muted_at && (string) $this->config['group_expire_action'] !== 'kick') {
                try {
                    $this->tg->unrestrictChatMember($chatId, (int) $row->telegram_id);
                } catch (\Exception $e) {
                    $this->logFail('续费后解禁', $chatId, (int) $row->telegram_id, $e, false);
                    continue;
                }
                TelegramGroupGuard::removePendingVerify($chatId, (int) $row->telegram_id);
                $restored++;
            }
            DB::table('v2_telegram_expire_action')->where('id', $row->id)->delete();
        }
        return $restored;
    }

    /** 还在群里（含被禁言的）且不是管理员。查不到的结果缓存 1 天，免得每小时都查。 */
    protected function stillInGroup(int $chatId, int $telegramId): bool
    {
        $key = "tg_not_in_group:{$chatId}:{$telegramId}";
        if (Cache::has($key)) {
            return false;
        }
        try {
            $member = $this->tg->getChatMember($chatId, $telegramId)->result ?? null;
        } catch (\Exception $e) {
            return false;
        }
        $status = (string) ($member->status ?? '');
        $in = $status === 'member' || ($status === 'restricted' && !empty($member->is_member));
        if (!$in) {
            Cache::put($key, 1, 86400);
        }
        return $in;
    }

    // ---------------------------------------------------------------- 工具

    protected function restrict(int $chatId, int $userId, int $until): bool
    {
        try {
            $this->tg->restrictChatMember($chatId, $userId, $until);
            return true;
        } catch (\Exception $e) {
            $this->logFail('禁言', $chatId, $userId, $e);
            return false;
        }
    }

    protected function say(int $chatId, string $text, string $parseMode = ''): void
    {
        try {
            $this->tg->sendMessage($chatId, $text, $parseMode);
        } catch (\Exception $e) {
            Log::warning('Telegram 群管消息发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
        }
    }

    protected function safeDelete(int $chatId, int $messageId): void
    {
        if ($messageId <= 0) {
            return;
        }
        try {
            $this->tg->deleteMessage($chatId, $messageId);
        } catch (\Exception $e) {
            Log::warning('Telegram 删除群消息失败（检查机器人管理员权限）', ['chat_id' => $chatId, 'message_id' => $messageId, 'error' => $e->getMessage()]);
        }
    }

    protected function logFail(string $action, int $chatId, int $userId, \Exception $e, bool $notify = true): void
    {
        Log::warning("Telegram 群管{$action}失败（检查机器人管理员权限）", ['chat_id' => $chatId, 'user_id' => $userId, 'error' => $e->getMessage()]);
        if ($notify) {
            $this->say($chatId, "{$action}失败：机器人可能没有对应的管理员权限。");
        }
    }
}
