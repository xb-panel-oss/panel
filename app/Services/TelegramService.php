<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\SendTelegramJob;
use App\Models\User;
use App\Services\Plugin\HookManager;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected PendingRequest $http;
    protected string $apiUrl;

    public function __construct(?string $token = null)
    {
        $botToken = admin_setting('telegram_bot_token', $token);
        $this->apiUrl = "https://api.telegram.org/bot{$botToken}/";

        $this->http = Http::timeout(30)
            ->retry(3, 1000)
            ->withHeaders([
                'Accept' => 'application/json',
            ]);
    }

    public function sendMessage(int $chatId, string $text, string $parseMode = '', ?int $replyToMessageId = null): void
    {
        $this->request('sendMessage', $this->buildSendMessageParams($chatId, $text, $parseMode, $replyToMessageId));
    }

    /**
     * 发送消息并返回消息 id（之后要删这条消息时用）；返回里没有 id 时为 null。
     */
    public function sendMessageForId(int $chatId, string $text, string $parseMode = ''): ?int
    {
        $result = $this->request('sendMessage', $this->buildSendMessageParams($chatId, $text, $parseMode, null));
        $messageId = $result->result->message_id ?? null;
        return $messageId !== null ? (int) $messageId : null;
    }

    private function buildSendMessageParams(int $chatId, string $text, string $parseMode, ?int $replyToMessageId): array
    {
        $text = $parseMode === 'markdown' ? str_replace('_', '\_', $text) : $text;

        $params = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode ?: null,
        ];
        if ($replyToMessageId) {
            $params['reply_to_message_id'] = $replyToMessageId;
            // 原消息已被删除时也照常发送，不要整条失败
            $params['allow_sending_without_reply'] = true;
        }
        return $params;
    }

    public function deleteMessage(int $chatId, int $messageId): void
    {
        $this->request('deleteMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    /**
     * 禁言群成员（untilDate 为 Unix 时间戳，到期自动解除）。
     * 需要机器人是群管理员且有封禁用户权限。
     */
    public function restrictChatMember(int $chatId, int $userId, int $untilDate): void
    {
        $this->request('restrictChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'permissions' => json_encode(['can_send_messages' => false]),
            'until_date' => $untilDate,
        ]);
    }

    /**
     * 长期禁言群成员（不带 until_date，解禁前一直不能发言，入群验证用）。
     * 需要机器人是群管理员且有封禁用户权限。
     */
    public function muteChatMember(int $chatId, int $userId): void
    {
        $this->request('restrictChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'permissions' => json_encode(['can_send_messages' => false]),
        ]);
    }

    /**
     * 解除禁言，恢复成群的默认成员权限（群设置里没给普通成员的权限，比如邀请成员，
     * 解禁后也不会多给）；查不到群默认权限时只恢复发消息类权限。
     */
    public function unrestrictChatMember(int $chatId, int $userId): void
    {
        $this->request('restrictChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'permissions' => json_encode(
                TelegramGroupGuard::memberPermissions($this->chatDefaultPermissions($chatId))
            ),
        ]);
    }

    /**
     * 群的默认成员权限（getChat 的 permissions），缓存 10 分钟；查询失败返回 null。
     */
    protected function chatDefaultPermissions(int $chatId): ?array
    {
        // 夜间模式期间群默认权限被临时收紧，解禁时要按白天的权限给，否则解禁后一直发不了图
        $nightSaved = Cache::get("tg_night_saved:{$chatId}");
        if (is_array($nightSaved) && !empty($nightSaved)) {
            return $nightSaved;
        }
        $key = "tg_chat_default_permissions:{$chatId}";
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $chat = $this->getChat($chatId);
            $permissions = isset($chat->result->permissions)
                ? json_decode(json_encode($chat->result->permissions), true)
                : null;
        } catch (\Exception $e) {
            Log::warning('Telegram 查询群默认权限失败，解禁改用只恢复发言的权限', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
        if (is_array($permissions) && !empty($permissions)) {
            Cache::put($key, $permissions, 600);
            return $permissions;
        }
        return null;
    }

    /**
     * 发带按钮的消息（inline keyboard），返回消息 id。
     * $buttons：二维数组，每个按钮 ['text' => ..., 'callback_data' => ...] 或 ['text' => ..., 'url' => ...]。
     */
    public function sendMessageWithButtons(int $chatId, string $text, array $buttons, string $parseMode = '', ?int $replyToMessageId = null): ?int
    {
        $params = $this->buildSendMessageParams($chatId, $text, $parseMode, $replyToMessageId);
        $params['reply_markup'] = json_encode(['inline_keyboard' => $buttons], JSON_UNESCAPED_UNICODE);
        $result = $this->request('sendMessage', $params);
        $messageId = $result->result->message_id ?? null;
        return $messageId !== null ? (int) $messageId : null;
    }

    /**
     * 修改已发消息的文字；$buttons 为 null 表示去掉按钮。
     * 内容没变时 Telegram 会报 "message is not modified"，这里忽略。
     */
    public function editMessageText(int $chatId, int $messageId, string $text, ?array $buttons = null, string $parseMode = ''): void
    {
        $params = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $parseMode === 'markdown' ? str_replace('_', '\_', $text) : $text,
            'parse_mode' => $parseMode ?: null,
            'reply_markup' => json_encode(['inline_keyboard' => $buttons ?? []], JSON_UNESCAPED_UNICODE),
        ];
        try {
            $this->request('editMessageText', $params);
        } catch (ApiException $e) {
            if (!str_contains($e->getMessage(), 'message is not modified')) {
                throw $e;
            }
        }
    }

    /** 回应按钮点击（不回应的话用户那边按钮会一直转圈）。$alert=true 时弹窗显示。 */
    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $alert = false): void
    {
        $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
            'show_alert' => $alert ? 'true' : 'false',
        ]);
    }

    /**
     * 发 Telegram 自带的骰子类动画，点数由 Telegram 决定（机器人和用户都改不了）。
     * 返回点数（🎲🎯🎳 为 1–6，🏀⚽ 为 1–5）和消息 id。
     *
     * @return array{value: int, message_id: int|null}
     */
    public function sendDice(int $chatId, string $emoji = '🎲', ?int $replyToMessageId = null): array
    {
        $params = ['chat_id' => $chatId, 'emoji' => $emoji];
        if ($replyToMessageId) {
            $params['reply_to_message_id'] = $replyToMessageId;
            $params['allow_sending_without_reply'] = true;
        }
        $result = $this->request('sendDice', $params);
        $messageId = $result->result->message_id ?? null;
        return [
            'value' => (int) ($result->result->dice->value ?? 0),
            'message_id' => $messageId !== null ? (int) $messageId : null,
        ];
    }

    public function pinChatMessage(int $chatId, int $messageId): void
    {
        $this->request('pinChatMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'disable_notification' => 'true',
        ]);
    }

    /**
     * 设置全群普通成员默认权限（夜间模式用）。改完清掉默认权限缓存，解禁时按新权限算。
     */
    public function setChatPermissions(int $chatId, array $permissions): void
    {
        $this->request('setChatPermissions', [
            'chat_id' => $chatId,
            'permissions' => json_encode($permissions),
            'use_independent_chat_permissions' => 'true',
        ]);
        Cache::forget("tg_chat_default_permissions:{$chatId}");
    }

    /** 群当前的默认成员权限（不走缓存）；查询失败返回 null。 */
    public function currentChatPermissions(int $chatId): ?array
    {
        Cache::forget("tg_chat_default_permissions:{$chatId}");
        return $this->chatDefaultPermissions($chatId);
    }

    public function getChat(int $chatId): object
    {
        return $this->request('getChat', ['chat_id' => $chatId]);
    }

    /**
     * 封禁（踢出）群成员。untilDate 为空表示永久封禁；
     * 入群验证超时踢人时 ban 后立刻 unban，允许以后重新加入。
     */
    public function banChatMember(int $chatId, int $userId, ?int $untilDate = null): void
    {
        $params = [
            'chat_id' => $chatId,
            'user_id' => $userId,
        ];
        if ($untilDate !== null) {
            $params['until_date'] = $untilDate;
        }
        $this->request('banChatMember', $params);
    }

    public function unbanChatMember(int $chatId, int $userId): void
    {
        $this->request('unbanChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'only_if_banned' => true,
        ]);
    }

    /**
     * 查询群成员状态，result->status 为 creator/administrator/member/restricted/left/kicked。
     */
    /**
     * @param int|string $chatId 群/频道数字 id，或公开频道的 @用户名
     */
    public function getChatMember(int|string $chatId, int $userId): object
    {
        return $this->request('getChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
        ]);
    }

    public function approveChatJoinRequest(int $chatId, int $userId): void
    {
        $this->request('approveChatJoinRequest', [
            'chat_id' => $chatId,
            'user_id' => $userId,
        ]);
    }

    public function declineChatJoinRequest(int $chatId, int $userId): void
    {
        $this->request('declineChatJoinRequest', [
            'chat_id' => $chatId,
            'user_id' => $userId,
        ]);
    }

    public function getMe(): object
    {
        return $this->request('getMe');
    }

    public function setWebhook(string $url): object
    {
        $result = $this->request('setWebhook', ['url' => $url]);
        return $result;
    }

    /**
     * 注册 Bot 命令列表
     */
    public function registerBotCommands(): void
    {
        try {
            $commands = HookManager::filter('telegram.bot.commands', []);

            if (empty($commands)) {
                Log::warning('没有找到任何 Telegram Bot 命令');
                return;
            }

            $this->request('setMyCommands', [
                'commands' => json_encode($commands),
                'scope' => json_encode(['type' => 'default'])
            ]);

            Log::info('Telegram Bot 命令注册成功', [
                'commands_count' => count($commands),
                'commands' => $commands
            ]);

        } catch (\Exception $e) {
            Log::error('Telegram Bot 命令注册失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * 获取当前注册的命令列表
     */
    public function getMyCommands(): object
    {
        return $this->request('getMyCommands');
    }

    /**
     * 删除所有命令
     */
    public function deleteMyCommands(): object
    {
        return $this->request('deleteMyCommands');
    }

    public function sendMessageWithAdmin(string $message, bool $isStaff = false): void
    {
        $query = User::where('telegram_id', '!=', null);
        $query->where(
            fn($q) => $q->where('is_admin', 1)
                ->when($isStaff, fn($q) => $q->orWhere('is_staff', 1))
        );
        $users = $query->get();
        foreach ($users as $user) {
            SendTelegramJob::dispatch($user->telegram_id, $message);
        }
    }

    protected function request(string $method, array $params = []): object
    {
        try {
            $response = $this->http->get($this->apiUrl . $method, $params);

            if (!$response->successful()) {
                throw new ApiException("HTTP 请求失败: {$response->status()}");
            }

            $data = $response->object();

            if (!isset($data->ok)) {
                throw new ApiException('无效的 Telegram API 响应');
            }

            if (!$data->ok) {
                $description = $data->description ?? '未知错误';
                throw new ApiException("Telegram API 错误: {$description}");
            }

            return $data;

        } catch (\Exception $e) {
            Log::error('Telegram API 请求失败', [
                'method' => $method,
                'params' => $params,
                'error' => $e->getMessage(),
            ]);

            throw new ApiException("Telegram 服务错误: {$e->getMessage()}");
        }
    }
}
