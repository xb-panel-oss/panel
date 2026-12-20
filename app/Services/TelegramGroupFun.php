<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendTelegramGroupJob;
use App\Models\BalanceLog;
use App\Models\CheckinLog;
use App\Models\User;
use App\Services\TelegramGroupKit as Kit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Telegram 群娱乐：签到、掷骰子、流量红包、群抽奖、每日一题、活跃排行榜。
 * 奖励都发到绑定的账号：流量奖励 = 抵扣本期已用流量（和网站签到/抽奖一致），余额奖励记余额流水。
 */
class TelegramGroupFun
{
    public const DICE_EMOJI = '🎲';
    /** 掷骰子动画大约 4 秒，播完再公布结果 */
    public const DICE_ANNOUNCE_DELAY = 4;
    public const RED_PACKET_TTL = 86400;
    public const RED_PACKET_MAX_COUNT = 100;
    public const GIVEAWAY_MAX_TRAFFIC_MB = 102400;
    public const GIVEAWAY_MAX_BALANCE_CENTS = 10000;
    public const RANK_SIZE = 10;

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

    // ---------------------------------------------------------------- 发言统计

    /** 群里的有效发言（非命令、至少 2 个字）计入本周活跃榜，顺带记下群友名字。 */
    public function recordActivity(object $msg, ?int $now = null): void
    {
        if (($msg->is_private ?? true) || empty($msg->from_id) || ($msg->from_is_bot ?? false)) {
            return;
        }
        $chatId = (int) $msg->chat_id;
        if (!Kit::inMainGroup($this->config, $chatId)) {
            return;
        }
        $text = trim((string) ($msg->text ?? ''));
        $counts = $text !== '' && !str_starts_with($text, '/') && mb_strlen($text) >= 2;
        $this->touchMember($chatId, (int) $msg->from_id, (string) ($msg->from_name ?? ''), $msg->from_username ?? null, $counts, $now);
    }

    public function touchMember(int $chatId, int $telegramId, string $name, ?string $username, bool $count, ?int $now = null): void
    {
        $now = $now ?? time();
        $week = date('o-W', $now);
        $row = DB::table('v2_telegram_member')->where('chat_id', $chatId)->where('telegram_id', $telegramId)->first();
        if (!$row) {
            DB::table('v2_telegram_member')->insertOrIgnore([
                'chat_id' => $chatId,
                'telegram_id' => $telegramId,
                'name' => mb_substr($name, 0, 128),
                'username' => $username,
                'week_key' => $week,
                'week_count' => $count ? 1 : 0,
                'total_count' => $count ? 1 : 0,
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return;
        }
        $update = ['name' => mb_substr($name, 0, 128), 'username' => $username, 'last_seen_at' => $now, 'updated_at' => $now];
        if ($row->week_key !== $week) {
            $update['week_key'] = $week;
            $update['week_count'] = $count ? 1 : 0;
        } elseif ($count) {
            $update['week_count'] = DB::raw('week_count + 1');
        }
        if ($count) {
            $update['total_count'] = DB::raw('total_count + 1');
        }
        DB::table('v2_telegram_member')->where('id', $row->id)->update($update);
    }

    protected function memberName(int $chatId, int $telegramId): ?string
    {
        $name = DB::table('v2_telegram_member')->where('chat_id', $chatId)->where('telegram_id', $telegramId)->value('name');
        return $name !== null && $name !== '' ? (string) $name : null;
    }

    // ---------------------------------------------------------------- 签到

    public function handleCheckin(object $msg): bool
    {
        if (!Kit::bool($this->config, 'group_checkin_enable')) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        $tgId = (int) ($msg->from_id ?? $msg->chat_id);
        $isGroup = !($msg->is_private ?? true);
        $replyTo = $isGroup ? (int) $msg->message_id : null;
        $who = $isGroup ? Kit::mention($tgId, (string) ($msg->from_name ?? '')) . ' ' : '';

        $user = Kit::boundUser($tgId);
        if (!$user) {
            $this->reply($chatId, $who . '请先私聊机器人发送 /bind + 订阅链接绑定账号，绑定后就能签到。', $replyTo);
            return true;
        }
        try {
            $result = app(CheckinService::class)->checkin($user);
        } catch (ApiException $e) {
            $this->reply($chatId, $who . '⚠️ ' . Kit::e($e->getMessage()), $replyTo);
            return true;
        }
        $this->reply($chatId, $who . "✅ 签到成功，已连续签到 {$result['streak']} 天\n" . Kit::e((string) $result['message']), $replyTo);
        return true;
    }

    // ---------------------------------------------------------------- 掷骰子

    /** @return int[] 1–6 点各自的奖励 MB */
    public function diceRewards(): array
    {
        $values = array_map('intval', Kit::lines((string) $this->config['group_dice_rewards'], true));
        $values = array_pad(array_slice($values, 0, 6), 6, 0);
        return array_map(fn($v) => max(0, min($v, 102400)), $values);
    }

    public function handleDice(object $msg, ?int $now = null): bool
    {
        if (!Kit::bool($this->config, 'group_dice_enable')) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        if ($msg->is_private ?? true) {
            $this->reply($chatId, '掷骰子请在群里发送 /dice。');
            return true;
        }
        if (!Kit::inMainGroup($this->config, $chatId)) {
            return false;
        }
        $now = $now ?? time();
        $tgId = (int) $msg->from_id;
        $name = (string) ($msg->from_name ?? '');
        $who = Kit::mention($tgId, $name);
        $replyTo = (int) $msg->message_id;
        $user = Kit::boundUser($tgId);
        if ($reason = Kit::rewardBlockReason($user)) {
            $this->reply($chatId, "{$who} {$reason}。", $replyTo);
            return true;
        }
        if (!Cache::add("tg_dice_lock:{$tgId}", 1, 10)) {
            return true;
        }
        try {
            $today = date('Y-m-d', $now);
            $limit = Kit::int($this->config, 'group_dice_daily_limit', 1, 20);
            $used = DB::table('v2_telegram_reward_log')->where('telegram_id', $tgId)->where('source', 'dice')->where('date', $today)->count();
            if ($used >= $limit) {
                $this->reply($chatId, "{$who} 今天的 {$limit} 次机会已经用完了，明天再来～", $replyTo);
                return true;
            }
            $capBytes = Kit::int($this->config, 'group_dice_daily_cap_mb', 0, 10485760) * Kit::MB;
            $spent = (int) DB::table('v2_telegram_reward_log')->where('chat_id', $chatId)->where('source', 'dice')->where('date', $today)->sum('reward_bytes');
            if ($capBytes > 0 && $spent >= $capBytes) {
                $this->reply($chatId, "{$who} 今天的骰子奖池已经发完了，明天早点来～", $replyTo);
                return true;
            }

            try {
                $dice = $this->tg->sendDice($chatId, self::DICE_EMOJI, $replyTo);
            } catch (\Exception $e) {
                Log::warning('Telegram 掷骰子发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
                return true;
            }
            $value = max(1, min(6, $dice['value']));
            $reward = $this->diceRewards()[$value - 1] * Kit::MB;
            if ($capBytes > 0) {
                $reward = max(0, min($reward, $capBytes - $spent));
            }
            /** @var User $user */
            $granted = $this->grantAndLog($user, $chatId, $tgId, $name, 'dice', null, $today, $value, $reward);

            $text = $reward > 0
                ? "🎲 {$who} 掷出 <b>{$value}</b> 点，奖励 " . Kit::trafficText($reward) . '（' . Kit::grantText($reward, $granted) . '）'
                : "🎲 {$who} 掷出 <b>{$value}</b> 点，这次没中奖，明天再来～";
            SendTelegramGroupJob::dispatch($chatId, $text, $dice['message_id'])->delay(now()->addSeconds(self::DICE_ANNOUNCE_DELAY));
        } finally {
            Cache::forget("tg_dice_lock:{$tgId}");
        }
        return true;
    }

    /**
     * 发流量奖励并记录（同一来源同一 ref 每人只记一次，由唯一索引保证）。返回实际抵扣字节。
     */
    protected function grantAndLog(User $user, int $chatId, int $tgId, string $name, string $source, ?int $refId, string $date, int $value, int $rewardBytes, int $rewardCents = 0): int
    {
        return DB::transaction(function () use ($user, $chatId, $tgId, $name, $source, $refId, $date, $value, $rewardBytes, $rewardCents) {
            /** @var User $fresh */
            $fresh = User::lockForUpdate()->find($user->id);
            $granted = $rewardBytes > 0 ? Kit::grantTraffic($fresh, $rewardBytes) : 0;
            if ($rewardCents > 0) {
                BalanceLogService::with(
                    ['type' => BalanceLog::TYPE_OTHER, 'remark' => 'Telegram 群' . self::sourceName($source) . '奖励'],
                    fn() => app(UserService::class)->addBalance($fresh->id, $rewardCents)
                );
            }
            $now = time();
            DB::table('v2_telegram_reward_log')->insert([
                'chat_id' => $chatId,
                'telegram_id' => $tgId,
                'user_id' => $fresh->id,
                'name' => mb_substr($name, 0, 128),
                'source' => $source,
                'ref_id' => $refId,
                'date' => $date,
                'value' => $value,
                'reward_bytes' => $rewardBytes,
                'granted_bytes' => $granted,
                'reward_cents' => $rewardCents,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return $granted;
        });
    }

    public static function sourceName(string $source): string
    {
        return match ($source) {
            'dice' => '掷骰子',
            'red_packet' => '红包',
            'giveaway' => '抽奖',
            'quiz' => '每日一题',
            'rank' => '活跃榜',
            default => '活动',
        };
    }

    // ---------------------------------------------------------------- 流量红包

    /** /hongbao 10G 10 祝福语（管理员） */
    public function handleRedPacketCommand(object $msg, ?int $now = null): bool
    {
        if (!Kit::bool($this->config, 'group_red_packet_enable') || ($msg->is_private ?? true)) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        $fromId = (int) ($msg->from_id ?? 0);
        if (!$fromId || !$this->admin($chatId, $fromId)) {
            return true;
        }
        $args = array_values(array_filter($msg->args ?? [], fn($a) => $a !== ''));
        $totalMb = isset($args[0]) ? Kit::parseTrafficMb($args[0]) : null;
        $count = isset($args[1]) && ctype_digit($args[1]) ? (int) $args[1] : 0;
        if (!$totalMb || $count < 1 || $count > self::RED_PACKET_MAX_COUNT || $totalMb < $count || $totalMb > 1048576) {
            $this->reply($chatId, '用法：/hongbao 总流量 份数 祝福语，例如 /hongbao 10G 10 新年快乐（每份至少 1 MB，最多 ' . self::RED_PACKET_MAX_COUNT . ' 份）');
            return true;
        }
        $blessing = trim(implode(' ', array_slice($args, 2)));
        $now = $now ?? time();
        $bytes = $totalMb * Kit::MB;
        $id = DB::table('v2_telegram_red_packet')->insertGetId([
            'chat_id' => $chatId,
            'creator_telegram_id' => $fromId,
            'total_bytes' => $bytes,
            'total_count' => $count,
            'remaining_bytes' => $bytes,
            'remaining_count' => $count,
            'status' => 0,
            'expires_at' => $now + self::RED_PACKET_TTL,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $packet = DB::table('v2_telegram_red_packet')->where('id', $id)->first();
        $creatorName = (string) ($msg->from_name ?? '');
        Cache::put("tg_rp_meta:{$id}", ['creator' => $creatorName, 'blessing' => $blessing], self::RED_PACKET_TTL + 3600);
        try {
            $messageId = $this->tg->sendMessageWithButtons($chatId, $this->redPacketText($packet), $this->redPacketButtons($id), 'HTML');
            DB::table('v2_telegram_red_packet')->where('id', $id)->update(['message_id' => $messageId]);
        } catch (\Exception $e) {
            Log::warning('Telegram 红包消息发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
            DB::table('v2_telegram_red_packet')->where('id', $id)->update(['status' => 2]);
        }
        return true;
    }

    protected function redPacketButtons(int $id): array
    {
        return [[['text' => '🧧 抢红包', 'callback_data' => "rp:{$id}"]]];
    }

    protected function redPacketText(object $packet): string
    {
        $meta = Cache::get("tg_rp_meta:{$packet->id}", []);
        $creator = is_array($meta) ? (string) ($meta['creator'] ?? '') : '';
        $blessing = is_array($meta) ? (string) ($meta['blessing'] ?? '') : '';
        $claims = DB::table('v2_telegram_reward_log')->where('source', 'red_packet')->where('ref_id', $packet->id)->orderBy('id')->get();
        $text = '🧧 ' . ($creator !== '' ? Kit::e($creator) . ' 发了' : '') . '一个流量红包'
            . "\n共 " . Kit::trafficText((int) $packet->total_bytes) . "，{$packet->total_count} 份，拼手气"
            . ($blessing !== '' ? "\n「" . Kit::e(mb_substr($blessing, 0, 60)) . '」' : '')
            . "\n\n已抢 " . $claims->count() . "/{$packet->total_count}";
        if ((int) $packet->status === 2) {
            $text .= '（已过期，剩下的退回）';
        }
        if ($claims->isNotEmpty()) {
            $best = (int) $packet->status === 1 ? $claims->sortByDesc('reward_bytes')->first() : null;
            foreach ($claims as $claim) {
                $text .= "\n• " . Kit::e($claim->name !== '' ? $claim->name : (string) $claim->telegram_id) . ' ' . Kit::trafficText((int) $claim->reward_bytes)
                    . ($best && $best->id === $claim->id ? ' 👑 手气最佳' : '');
            }
        }
        if ((int) $packet->status === 0) {
            $text .= "\n\n需要绑定账号且套餐有效，流量会抵扣你本期已用流量。";
        }
        return $text;
    }

    /** 拼手气：剩最后一份给全部，否则在 [1MB, 2×平均] 里随机（保证后面每份至少 1MB）。返回 MB。 */
    public static function splitShare(int $remainingMb, int $remainingCount): int
    {
        if ($remainingCount <= 1) {
            return $remainingMb;
        }
        $max = min($remainingMb - ($remainingCount - 1), intdiv(2 * $remainingMb, $remainingCount));
        return random_int(1, max(1, $max));
    }

    public function claimRedPacket(object $msg, int $packetId): void
    {
        $tgId = (int) $msg->from_id;
        $name = (string) ($msg->from_name ?? '');
        $user = Kit::boundUser($tgId);
        if ($reason = Kit::rewardBlockReason($user)) {
            $this->answer($msg, $reason, true);
            return;
        }
        /** @var User $user */
        $now = time();
        $result = DB::transaction(function () use ($packetId, $user, $tgId, $name, $now) {
            $packet = DB::table('v2_telegram_red_packet')->where('id', $packetId)->lockForUpdate()->first();
            if (!$packet) {
                return ['error' => '红包不存在'];
            }
            $mine = DB::table('v2_telegram_reward_log')->where('source', 'red_packet')->where('ref_id', $packetId)->where('telegram_id', $tgId)->first();
            if ($mine) {
                return ['error' => '你已经抢过了，抢到 ' . Kit::trafficText((int) $mine->reward_bytes)];
            }
            if ((int) $packet->status !== 0 || (int) $packet->remaining_count <= 0) {
                return ['error' => '红包已经被抢完了'];
            }
            if ((int) $packet->expires_at <= $now) {
                return ['error' => '红包已过期'];
            }
            $shareMb = self::splitShare(intdiv((int) $packet->remaining_bytes, Kit::MB), (int) $packet->remaining_count);
            $bytes = $shareMb * Kit::MB;
            $granted = $this->grantAndLog($user, (int) $packet->chat_id, $tgId, $name, 'red_packet', $packetId, date('Y-m-d', $now), 0, $bytes);
            $left = (int) $packet->remaining_count - 1;
            DB::table('v2_telegram_red_packet')->where('id', $packetId)->update([
                'remaining_bytes' => (int) $packet->remaining_bytes - $bytes,
                'remaining_count' => $left,
                'status' => $left <= 0 ? 1 : 0,
                'updated_at' => $now,
            ]);
            return ['bytes' => $bytes, 'granted' => $granted];
        });

        if (isset($result['error'])) {
            $this->answer($msg, $result['error'], true);
            return;
        }
        $this->answer($msg, '🎉 抢到 ' . Kit::trafficText($result['bytes']) . '！' . Kit::grantText($result['bytes'], $result['granted']), true);
        $this->refreshRedPacket($packetId);
    }

    protected function refreshRedPacket(int $packetId): void
    {
        $packet = DB::table('v2_telegram_red_packet')->where('id', $packetId)->first();
        if (!$packet || !$packet->message_id) {
            return;
        }
        try {
            $this->tg->editMessageText((int) $packet->chat_id, (int) $packet->message_id, $this->redPacketText($packet),
                (int) $packet->status === 0 ? $this->redPacketButtons($packetId) : null, 'HTML');
        } catch (\Exception $e) {
            Log::warning('Telegram 红包消息更新失败', ['packet_id' => $packetId, 'error' => $e->getMessage()]);
        }
    }

    public function expireRedPackets(?int $now = null): int
    {
        $now = $now ?? time();
        $ids = DB::table('v2_telegram_red_packet')->where('status', 0)->where('expires_at', '<=', $now)->pluck('id');
        foreach ($ids as $id) {
            DB::table('v2_telegram_red_packet')->where('id', $id)->where('status', 0)->update(['status' => 2, 'updated_at' => $now]);
            $this->refreshRedPacket((int) $id);
        }
        return $ids->count();
    }

    // ---------------------------------------------------------------- 群抽奖

    /** /giveaway 30m 3 1G 标题（管理员）。奖品：1G / 500M 流量，5元 余额，其他文字需人工发奖。 */
    public function handleGiveawayCommand(object $msg, ?int $now = null): bool
    {
        if (!Kit::bool($this->config, 'group_giveaway_enable') || ($msg->is_private ?? true)) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        $fromId = (int) ($msg->from_id ?? 0);
        if (!$fromId || !$this->admin($chatId, $fromId)) {
            return true;
        }
        $args = array_values(array_filter($msg->args ?? [], fn($a) => $a !== ''));
        $seconds = isset($args[0]) ? Kit::parseDuration($args[0]) : null;
        $winners = isset($args[1]) && ctype_digit($args[1]) ? (int) $args[1] : 0;
        $prizeText = $args[2] ?? '';
        $usage = '用法：/giveaway 时长 名额 奖品 标题，例如 /giveaway 30m 3 1G 周末福利（奖品写 1G / 500M 流量或 5元 余额，其他文字需要人工发奖；时长 1 分钟到 7 天）';
        if (!$seconds || $seconds < 60 || $seconds > 7 * 86400 || $winners < 1 || $winners > 100 || $prizeText === '') {
            $this->reply($chatId, $usage);
            return true;
        }
        [$type, $value, $label] = $this->parsePrize($prizeText);
        if ($type === 'traffic' && $value > self::GIVEAWAY_MAX_TRAFFIC_MB) {
            $this->reply($chatId, '每人奖品最多 100 GB 流量。');
            return true;
        }
        if ($type === 'balance' && $value > self::GIVEAWAY_MAX_BALANCE_CENTS) {
            $this->reply($chatId, '每人奖品最多 100 元余额。');
            return true;
        }
        $now = $now ?? time();
        $id = DB::table('v2_telegram_giveaway')->insertGetId([
            'chat_id' => $chatId,
            'creator_telegram_id' => $fromId,
            'title' => mb_substr(trim(implode(' ', array_slice($args, 3))), 0, 128),
            'prize_type' => $type,
            'prize_value' => $value,
            'prize_label' => mb_substr($label, 0, 64),
            'winners_count' => $winners,
            'status' => 0,
            'ends_at' => $now + $seconds,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $giveaway = DB::table('v2_telegram_giveaway')->where('id', $id)->first();
        try {
            $messageId = $this->tg->sendMessageWithButtons($chatId, $this->giveawayText($giveaway), $this->giveawayButtons($id, 0), 'HTML');
            DB::table('v2_telegram_giveaway')->where('id', $id)->update(['message_id' => $messageId]);
        } catch (\Exception $e) {
            Log::warning('Telegram 抽奖消息发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
            DB::table('v2_telegram_giveaway')->where('id', $id)->update(['status' => 1]);
        }
        return true;
    }

    /** @return array{0: string, 1: int, 2: string} 类型、数值（MB 或分）、显示文字 */
    public function parsePrize(string $text): array
    {
        if (($mb = Kit::parseTrafficMb($text)) !== null && preg_match('/[gm]/i', $text)) {
            return ['traffic', $mb, Kit::trafficText($mb * Kit::MB) . ' 流量'];
        }
        if (($cents = Kit::parseYuanCents($text)) !== null) {
            return ['balance', $cents, '¥' . Kit::yuan($cents) . ' 余额'];
        }
        return ['other', 0, $text];
    }

    protected function giveawayButtons(int $id, int $count): array
    {
        return [[['text' => "🎉 参与抽奖（{$count} 人）", 'callback_data' => "ga:{$id}"]]];
    }

    protected function giveawayText(object $giveaway, ?string $result = null): string
    {
        $text = '🎁 群抽奖' . ($giveaway->title !== '' ? '：' . Kit::e($giveaway->title) : '')
            . "\n奖品：" . Kit::e($giveaway->prize_label) . " × {$giveaway->winners_count} 名"
            . "\n开奖时间：" . date('m-d H:i', (int) $giveaway->ends_at);
        if ($result !== null) {
            return $text . "\n\n" . $result;
        }
        return $text . "\n\n点下面按钮参与（需要绑定账号且套餐有效），到点自动开奖。";
    }

    public function joinGiveaway(object $msg, int $giveawayId): void
    {
        $tgId = (int) $msg->from_id;
        $giveaway = DB::table('v2_telegram_giveaway')->where('id', $giveawayId)->first();
        if (!$giveaway || (int) $giveaway->status !== 0 || (int) $giveaway->ends_at <= time()) {
            $this->answer($msg, '这次抽奖已经结束了', true);
            return;
        }
        $user = Kit::boundUser($tgId);
        if ($reason = Kit::rewardBlockReason($user)) {
            $this->answer($msg, $reason, true);
            return;
        }
        /** @var User $user */
        $now = time();
        $inserted = DB::table('v2_telegram_giveaway_entry')->insertOrIgnore([
            'giveaway_id' => $giveawayId,
            'telegram_id' => $tgId,
            'user_id' => $user->id,
            'name' => mb_substr((string) ($msg->from_name ?? ''), 0, 128),
            'is_winner' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (!$inserted) {
            $this->answer($msg, '你已经参与了，' . date('H:i', (int) $giveaway->ends_at) . ' 开奖', true);
            return;
        }
        $this->answer($msg, '✅ 参与成功，' . date('m-d H:i', (int) $giveaway->ends_at) . ' 开奖，祝你好运！', true);
        $count = DB::table('v2_telegram_giveaway_entry')->where('giveaway_id', $giveawayId)->count();
        if ($giveaway->message_id) {
            try {
                $this->tg->editMessageText((int) $giveaway->chat_id, (int) $giveaway->message_id, $this->giveawayText($giveaway),
                    $this->giveawayButtons($giveawayId, $count), 'HTML');
            } catch (\Exception $e) {
                Log::warning('Telegram 抽奖消息更新失败', ['giveaway_id' => $giveawayId, 'error' => $e->getMessage()]);
            }
        }
    }

    /** 每分钟调用：到点开奖。返回开奖场数。 */
    public function drawDueGiveaways(?int $now = null): int
    {
        $now = $now ?? time();
        $drawn = 0;
        foreach (DB::table('v2_telegram_giveaway')->where('status', 0)->where('ends_at', '<=', $now)->pluck('id') as $id) {
            // 先把状态改掉，抢到的那次才开奖，避免重复开奖
            if (!DB::table('v2_telegram_giveaway')->where('id', $id)->where('status', 0)->update(['status' => 1, 'updated_at' => $now])) {
                continue;
            }
            $this->draw((int) $id, $now);
            $drawn++;
        }
        return $drawn;
    }

    protected function draw(int $giveawayId, int $now): void
    {
        $giveaway = DB::table('v2_telegram_giveaway')->where('id', $giveawayId)->first();
        $entries = DB::table('v2_telegram_giveaway_entry')->where('giveaway_id', $giveawayId)->get()->all();
        // 洗牌用 random_int，结果不可预测
        for ($i = count($entries) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$entries[$i], $entries[$j]] = [$entries[$j], $entries[$i]];
        }
        $winners = array_slice($entries, 0, (int) $giveaway->winners_count);

        $lines = [];
        foreach ($winners as $entry) {
            $resultText = $this->grantGiveawayPrize($giveaway, $entry, $now);
            DB::table('v2_telegram_giveaway_entry')->where('id', $entry->id)->update([
                'is_winner' => true, 'result' => mb_substr($resultText, 0, 255), 'updated_at' => $now,
            ]);
            $lines[] = '• ' . Kit::mention((int) $entry->telegram_id, (string) $entry->name) . ($resultText !== '' ? '（' . Kit::e($resultText) . '）' : '');
        }
        $total = count($entries);
        $result = $winners
            ? "🎉 已开奖！共 {$total} 人参与，中奖名单：\n" . implode("\n", $lines)
                . ($giveaway->prize_type === 'other' ? "\n\n请中奖的朋友私聊管理员领奖。" : '')
            : '😅 没有人参与，这次抽奖作废。';
        $chatId = (int) $giveaway->chat_id;
        try {
            if ($giveaway->message_id) {
                $this->tg->editMessageText($chatId, (int) $giveaway->message_id, $this->giveawayText($giveaway, $result), null, 'HTML');
            }
            if ($winners) {
                $this->tg->sendMessage($chatId, '🎁 ' . ($giveaway->title !== '' ? Kit::e($giveaway->title) . ' ' : '') . $result, 'HTML', $giveaway->message_id ? (int) $giveaway->message_id : null);
            }
        } catch (\Exception $e) {
            Log::warning('Telegram 抽奖开奖消息发送失败', ['giveaway_id' => $giveawayId, 'error' => $e->getMessage()]);
        }
    }

    protected function grantGiveawayPrize(object $giveaway, object $entry, int $now): string
    {
        if ($giveaway->prize_type === 'other') {
            return '';
        }
        $user = User::find($entry->user_id);
        if (!$user) {
            return '账号不存在，未发放';
        }
        $bytes = $giveaway->prize_type === 'traffic' ? (int) $giveaway->prize_value * Kit::MB : 0;
        $cents = $giveaway->prize_type === 'balance' ? (int) $giveaway->prize_value : 0;
        try {
            $granted = $this->grantAndLog($user, (int) $giveaway->chat_id, (int) $entry->telegram_id, (string) $entry->name,
                'giveaway', (int) $giveaway->id, date('Y-m-d', $now), 0, $bytes, $cents);
        } catch (\Exception $e) {
            Log::error('Telegram 群抽奖发奖失败', ['giveaway_id' => $giveaway->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);
            return '发放失败，请联系管理员';
        }
        return $cents > 0 ? '余额 +¥' . Kit::yuan($cents) : Kit::grantText($bytes, $granted);
    }

    // ---------------------------------------------------------------- 每日一题

    /**
     * 题库：一行一题，`题目|选项1|选项2|...|正确选项序号（从 1 起）`，2–6 个选项。
     *
     * @return array<int, array{key: string, question: string, options: string[], answer: int}>
     */
    public function quizQuestions(): array
    {
        $items = [];
        foreach (Kit::lines((string) $this->config['group_quiz_questions']) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if (count($parts) < 4) {
                continue;
            }
            $answer = (int) array_pop($parts);
            $question = array_shift($parts);
            $options = array_values(array_filter($parts, fn($p) => $p !== ''));
            if ($question === '' || count($options) < 2 || count($options) > 6 || $answer < 1 || $answer > count($options)) {
                continue;
            }
            $items[] = ['key' => md5($line), 'question' => $question, 'options' => $options, 'answer' => $answer - 1];
        }
        return $items;
    }

    /** 出一道题（不重复，题库用完一轮再从头）。返回题目 id；没有可用题目返回 null。 */
    public function postQuiz(int $chatId, ?int $now = null): ?int
    {
        $questions = $this->quizQuestions();
        if (!$questions) {
            return null;
        }
        $now = $now ?? time();
        // 同一时间只开一道
        DB::table('v2_telegram_quiz')->where('chat_id', $chatId)->where('status', 0)->pluck('id')
            ->each(fn($id) => $this->closeQuiz((int) $id, $now));

        $usedKey = "tg_quiz_used:{$chatId}";
        $used = Cache::get($usedKey, []);
        $used = is_array($used) ? $used : [];
        $left = array_values(array_filter($questions, fn($q) => !in_array($q['key'], $used, true)));
        if (!$left) {
            $used = [];
            $left = $questions;
        }
        $pick = $left[random_int(0, count($left) - 1)];
        $used[] = $pick['key'];
        Cache::forever($usedKey, $used);

        $rewardBytes = Kit::int($this->config, 'group_quiz_reward_mb', 0, 102400) * Kit::MB;
        $minutes = Kit::int($this->config, 'group_quiz_minutes', 5, 1440);
        $id = DB::table('v2_telegram_quiz')->insertGetId([
            'chat_id' => $chatId,
            'question' => mb_substr($pick['question'], 0, 512),
            'options' => json_encode($pick['options'], JSON_UNESCAPED_UNICODE),
            'answer' => $pick['answer'],
            'reward_bytes' => $rewardBytes,
            'status' => 0,
            'expires_at' => $now + $minutes * 60,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $quiz = DB::table('v2_telegram_quiz')->where('id', $id)->first();
        try {
            $messageId = $this->tg->sendMessageWithButtons($chatId, $this->quizText($quiz), $this->quizButtons($quiz), 'HTML');
            DB::table('v2_telegram_quiz')->where('id', $id)->update(['message_id' => $messageId]);
        } catch (\Exception $e) {
            Log::warning('Telegram 每日一题发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
            DB::table('v2_telegram_quiz')->where('id', $id)->update(['status' => 2]);
            return null;
        }
        return $id;
    }

    protected function quizButtons(object $quiz): array
    {
        $rows = [];
        foreach (json_decode((string) $quiz->options, true) ?: [] as $i => $option) {
            $rows[] = [['text' => chr(65 + $i) . '. ' . mb_substr((string) $option, 0, 40), 'callback_data' => "qz:{$quiz->id}:{$i}"]];
        }
        return $rows;
    }

    protected function quizText(object $quiz): string
    {
        $options = json_decode((string) $quiz->options, true) ?: [];
        $text = "🧠 每日一题\n\n" . Kit::e((string) $quiz->question) . "\n";
        foreach ($options as $i => $option) {
            $text .= "\n" . chr(65 + $i) . '. ' . Kit::e((string) $option);
        }
        $status = (int) $quiz->status;
        if ($status === 0) {
            return $text . "\n\n第一个答对的人奖励 " . Kit::trafficText((int) $quiz->reward_bytes)
                . "（抵扣已用流量），每人只有一次机会，" . date('H:i', (int) $quiz->expires_at) . ' 截止。';
        }
        $answer = chr(65 + (int) $quiz->answer) . '. ' . Kit::e((string) ($options[(int) $quiz->answer] ?? ''));
        if ($status === 1) {
            return $text . "\n\n✅ 正确答案：{$answer}\n🏆 " . Kit::mention((int) $quiz->winner_telegram_id, (string) $quiz->winner_name) . ' 第一个答对！';
        }
        return $text . "\n\n⏰ 已截止，没有人答对。正确答案：{$answer}";
    }

    public function answerQuiz(object $msg, int $quizId, int $choice): void
    {
        $tgId = (int) $msg->from_id;
        $name = (string) ($msg->from_name ?? '');
        $now = time();
        $quiz = DB::table('v2_telegram_quiz')->where('id', $quizId)->first();
        if (!$quiz || (int) $quiz->status !== 0 || (int) $quiz->expires_at <= $now) {
            $this->answer($msg, '这道题已经结束了', true);
            return;
        }
        $user = Kit::boundUser($tgId);
        if ($reason = Kit::rewardBlockReason($user)) {
            $this->answer($msg, $reason, true);
            return;
        }
        /** @var User $user */
        $correct = $choice === (int) $quiz->answer;
        $inserted = DB::table('v2_telegram_quiz_attempt')->insertOrIgnore([
            'quiz_id' => $quizId, 'telegram_id' => $tgId, 'choice' => $choice, 'correct' => $correct,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        if (!$inserted) {
            $this->answer($msg, '你已经答过了，每人只有一次机会', true);
            return;
        }
        if (!$correct) {
            $this->answer($msg, '❌ 答错了，这道题你的机会用完了', true);
            return;
        }
        $won = DB::transaction(function () use ($quizId, $user, $tgId, $name, $now) {
            $locked = DB::table('v2_telegram_quiz')->where('id', $quizId)->lockForUpdate()->first();
            if (!$locked || (int) $locked->status !== 0) {
                return null;
            }
            DB::table('v2_telegram_quiz')->where('id', $quizId)->update([
                'status' => 1, 'winner_telegram_id' => $tgId, 'winner_name' => mb_substr($name, 0, 128), 'updated_at' => $now,
            ]);
            $granted = $this->grantAndLog($user, (int) $locked->chat_id, $tgId, $name, 'quiz', $quizId, date('Y-m-d', $now), 1, (int) $locked->reward_bytes);
            return ['reward' => (int) $locked->reward_bytes, 'granted' => $granted];
        });
        if ($won === null) {
            $this->answer($msg, '答对了，可惜被别人抢先一步', true);
            return;
        }
        $this->answer($msg, '🎉 答对了！' . ($won['reward'] > 0 ? Kit::grantText($won['reward'], $won['granted']) : ''), true);
        $this->refreshQuiz($quizId);
    }

    protected function closeQuiz(int $quizId, int $now): void
    {
        if (DB::table('v2_telegram_quiz')->where('id', $quizId)->where('status', 0)->update(['status' => 2, 'updated_at' => $now])) {
            $this->refreshQuiz($quizId);
        }
    }

    protected function refreshQuiz(int $quizId): void
    {
        $quiz = DB::table('v2_telegram_quiz')->where('id', $quizId)->first();
        if (!$quiz || !$quiz->message_id) {
            return;
        }
        try {
            $this->tg->editMessageText((int) $quiz->chat_id, (int) $quiz->message_id, $this->quizText($quiz),
                (int) $quiz->status === 0 ? $this->quizButtons($quiz) : null, 'HTML');
        } catch (\Exception $e) {
            Log::warning('Telegram 每日一题更新失败', ['quiz_id' => $quizId, 'error' => $e->getMessage()]);
        }
    }

    /** /quiz（管理员）：立刻出一道题 */
    public function handleQuizCommand(object $msg): bool
    {
        if ($msg->is_private ?? true) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        $fromId = (int) ($msg->from_id ?? 0);
        if (!$fromId || !$this->admin($chatId, $fromId)) {
            return true;
        }
        if ($this->postQuiz($chatId) === null) {
            $this->reply($chatId, '题库是空的或格式不对，请在后台 Telegram 插件「每日一题题库」里填写。');
        }
        return true;
    }

    /** 每分钟调用：到点出题（错过 30 分钟内补出，每天一次）、超时收题。 */
    public function runQuiz(?int $now = null): void
    {
        $now = $now ?? time();
        foreach (DB::table('v2_telegram_quiz')->where('status', 0)->where('expires_at', '<=', $now)->pluck('id') as $id) {
            $this->closeQuiz((int) $id, $now);
        }
        $chatId = Kit::mainChatId($this->config);
        $minute = Kit::minuteOfDay((string) $this->config['group_quiz_time']);
        if ($chatId === null || $minute === null || !Kit::bool($this->config, 'group_quiz_enable')) {
            return;
        }
        $nowMinute = (int) date('G', $now) * 60 + (int) date('i', $now);
        if ($nowMinute < $minute || $nowMinute > $minute + 30) {
            return;
        }
        if (Cache::add("tg_quiz_posted:{$chatId}:" . date('Y-m-d', $now), 1, 2 * 86400)) {
            $this->postQuiz($chatId, $now);
        }
    }

    // ---------------------------------------------------------------- 排行榜

    /** @return \Illuminate\Support\Collection<int, \stdClass> 本周发言前 N */
    public function weeklyTop(int $chatId, ?int $now = null, int $limit = self::RANK_SIZE)
    {
        return DB::table('v2_telegram_member')
            ->where('chat_id', $chatId)
            ->where('week_key', date('o-W', $now ?? time()))
            ->where('week_count', '>', 0)
            ->orderByDesc('week_count')
            ->orderBy('last_seen_at')
            ->limit($limit)
            ->get();
    }

    /** @return array<int, array{telegram_id: int, name: string, streak: int}> 当前连签前 N（只列群里见过的人） */
    public function streakTop(int $chatId, ?int $now = null, int $limit = 5): array
    {
        $now = $now ?? time();
        $dates = [date('Y-m-d', $now), date('Y-m-d', strtotime('-1 day', strtotime(date('Y-m-d', $now))))];
        $logs = CheckinLog::query()
            ->whereIn('date', $dates)
            ->orderByDesc('streak')
            ->limit(200)
            ->get(['user_id', 'streak']);
        $best = [];
        foreach ($logs as $log) {
            $best[$log->user_id] = max($best[$log->user_id] ?? 0, (int) $log->streak);
        }
        arsort($best);
        if (!$best) {
            return [];
        }
        $tgIds = User::whereIn('id', array_keys($best))->whereNotNull('telegram_id')->pluck('telegram_id', 'id');
        $names = DB::table('v2_telegram_member')->where('chat_id', $chatId)->whereIn('telegram_id', $tgIds->values())->pluck('name', 'telegram_id');
        $rows = [];
        foreach ($best as $userId => $streak) {
            $tgId = (int) ($tgIds[$userId] ?? 0);
            if (!$tgId || !isset($names[$tgId])) {
                continue;
            }
            $rows[] = ['telegram_id' => $tgId, 'name' => (string) $names[$tgId], 'streak' => $streak];
            if (count($rows) >= $limit) {
                break;
            }
        }
        return $rows;
    }

    /** @return int[] 活跃榜前几名的奖励 MB */
    public function rankRewards(): array
    {
        return array_map(fn($v) => max(0, min((int) $v, 102400)), Kit::lines((string) $this->config['group_rank_rewards_mb'], true));
    }

    public function rankText(int $chatId, bool $final, ?int $now = null, array $granted = []): string
    {
        $now = $now ?? time();
        $top = $this->weeklyTop($chatId, $now);
        $medals = ['🥇', '🥈', '🥉'];
        $rewards = $this->rankRewards();
        $text = $final ? "🏆 本周活跃榜（第 " . date('W', $now) . " 周）\n" : "📊 本周活跃榜（实时，周" . self::weekdayName($this->rankWeekday()) . ' ' . $this->config['group_rank_time'] . " 结算）\n";
        if ($top->isEmpty()) {
            $text .= "\n本周还没有人发言～";
        }
        foreach ($top->values() as $i => $row) {
            $label = $medals[$i] ?? ($i + 1) . '.';
            $text .= "\n{$label} " . Kit::e($row->name !== '' ? $row->name : (string) $row->telegram_id) . " — {$row->week_count} 条";
            if (isset($rewards[$i]) && $rewards[$i] > 0) {
                $text .= $final
                    ? (isset($granted[(int) $row->telegram_id]) ? '（' . Kit::e($granted[(int) $row->telegram_id]) . '）' : '')
                    : '（奖 ' . Kit::trafficText($rewards[$i] * Kit::MB) . '）';
            }
        }
        $streaks = $this->streakTop($chatId, $now);
        if ($streaks) {
            $text .= "\n\n📅 连续签到榜";
            foreach ($streaks as $i => $row) {
                $text .= "\n" . ($i + 1) . '. ' . Kit::e($row['name']) . " — {$row['streak']} 天";
            }
        }
        return $text . ($final ? "\n\n下周继续，发言多多、签到不断～" : "\n\n刷屏不计数，绑定账号且套餐有效才能领奖。");
    }

    protected function rankWeekday(): int
    {
        return Kit::int($this->config, 'group_rank_weekday', 1, 7);
    }

    public static function weekdayName(int $n): string
    {
        return ['一', '二', '三', '四', '五', '六', '日'][$n - 1] ?? '日';
    }

    public function handleRankCommand(object $msg): bool
    {
        if (!Kit::bool($this->config, 'group_rank_enable') || ($msg->is_private ?? true)) {
            return false;
        }
        $chatId = (int) $msg->chat_id;
        if (!Cache::add("tg_rank_cd:{$chatId}", 1, 60)) {
            return true;
        }
        $this->reply($chatId, $this->rankText($chatId, false));
        return true;
    }

    /** 每分钟调用：到每周结算时间发榜并给前几名发奖（每周一次）。 */
    public function runWeeklyRank(?int $now = null): bool
    {
        $now = $now ?? time();
        $chatId = Kit::mainChatId($this->config);
        $minute = Kit::minuteOfDay((string) $this->config['group_rank_time']);
        if ($chatId === null || $minute === null || !Kit::bool($this->config, 'group_rank_enable')) {
            return false;
        }
        $nowMinute = (int) date('G', $now) * 60 + (int) date('i', $now);
        if ((int) date('N', $now) !== $this->rankWeekday() || $nowMinute < $minute || $nowMinute > $minute + 30) {
            return false;
        }
        if (!Cache::add("tg_rank_posted:{$chatId}:" . date('o-W', $now), 1, 8 * 86400)) {
            return false;
        }
        $weekRef = (int) date('oW', $now);
        $granted = [];
        foreach ($this->weeklyTop($chatId, $now)->values() as $i => $row) {
            $mb = $this->rankRewards()[$i] ?? 0;
            if ($mb <= 0) {
                break;
            }
            $tgId = (int) $row->telegram_id;
            $user = Kit::boundUser($tgId);
            if (Kit::rewardBlockReason($user) !== null) {
                $granted[$tgId] = '未绑定或套餐无效，未发奖';
                continue;
            }
            /** @var User $user */
            try {
                $got = $this->grantAndLog($user, $chatId, $tgId, (string) $row->name, 'rank', $weekRef, date('Y-m-d', $now), $i + 1, $mb * Kit::MB);
                $granted[$tgId] = '奖 ' . Kit::trafficText($mb * Kit::MB) . ($got < $mb * Kit::MB ? '，' . Kit::grantText($mb * Kit::MB, $got) : '');
            } catch (\Illuminate\Database\QueryException $e) {
                $granted[$tgId] = '本周已发过';
            }
        }
        $this->reply($chatId, $this->rankText($chatId, true, $now, $granted));
        return true;
    }

    // ---------------------------------------------------------------- 按钮回调

    /** 按钮点击：rp:红包id / ga:抽奖id / qz:题目id:选项。返回 true 表示已处理。 */
    public function handleCallback(object $msg): bool
    {
        $data = (string) ($msg->callback_data ?? '');
        if (empty($msg->from_id) || ($msg->from_is_bot ?? false)) {
            return false;
        }
        try {
            if (preg_match('/^rp:(\d+)$/', $data, $m)) {
                $this->claimRedPacket($msg, (int) $m[1]);
                return true;
            }
            if (preg_match('/^ga:(\d+)$/', $data, $m)) {
                $this->joinGiveaway($msg, (int) $m[1]);
                return true;
            }
            if (preg_match('/^qz:(\d+):(\d)$/', $data, $m)) {
                $this->answerQuiz($msg, (int) $m[1], (int) $m[2]);
                return true;
            }
        } catch (\Exception $e) {
            Log::error('Telegram 群按钮处理失败', ['data' => $data, 'error' => $e->getMessage()]);
            $this->answer($msg, '系统繁忙，请稍后再试', true);
            return true;
        }
        return false;
    }

    /** 每分钟的群娱乐定时任务 */
    public function runTicks(?int $now = null): void
    {
        $now = $now ?? time();
        foreach ([
            fn() => $this->drawDueGiveaways($now),
            fn() => $this->expireRedPackets($now),
            fn() => $this->runQuiz($now),
            fn() => $this->runWeeklyRank($now),
        ] as $task) {
            try {
                $task();
            } catch (\Exception $e) {
                Log::error('Telegram 群娱乐定时任务失败', ['error' => $e->getMessage()]);
            }
        }
    }

    // ---------------------------------------------------------------- 工具

    protected function reply(int $chatId, string $text, ?int $replyTo = null): void
    {
        try {
            $this->tg->sendMessage($chatId, $text, 'HTML', $replyTo);
        } catch (\Exception $e) {
            Log::warning('Telegram 群娱乐消息发送失败', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
        }
    }

    protected function answer(object $msg, string $text, bool $alert = false): void
    {
        if (empty($msg->callback_id)) {
            return;
        }
        try {
            $this->tg->answerCallbackQuery((string) $msg->callback_id, mb_substr($text, 0, 190), $alert);
        } catch (\Exception $e) {
            Log::warning('Telegram 按钮回应失败', ['error' => $e->getMessage()]);
        }
    }
}
