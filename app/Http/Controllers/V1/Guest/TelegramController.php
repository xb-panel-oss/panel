<?php

namespace App\Http\Controllers\V1\Guest;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Plugin\HookManager;
use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\Request;

class TelegramController extends Controller
{
    protected ?object $msg = null;
    protected TelegramService $telegramService;
    protected UserService $userService;

    public function __construct(TelegramService $telegramService, UserService $userService)
    {
        $this->telegramService = $telegramService;
        $this->userService = $userService;
    }

    public function webhook(Request $request): void
    {
        $expectedToken = md5(admin_setting('telegram_bot_token'));
        if ($request->input('access_token') !== $expectedToken) {
            throw new ApiException('access_token is error', 401);
        }

        $data = $request->json()->all();

        $this->formatMessage($data);
        $this->formatChatJoinRequest($data);
        $this->handle();
    }

    private function handle(): void
    {
        if (!$this->msg)
            return;
        $msg = $this->msg;
        $this->processBotName($msg);
        try {
            HookManager::call('telegram.message.before', [$msg]);
            $handled = HookManager::filter('telegram.message.handle', false, [$msg]);
            if (!$handled) {
                HookManager::call('telegram.message.unhandled', [$msg]);
            }
            HookManager::call('telegram.message.after', [$msg]);
        } catch (\Exception $e) {
            HookManager::call('telegram.message.error', [$msg, $e]);
            $this->telegramService->sendMessage($msg->chat_id, $e->getMessage());
        }
    }

    private function processBotName(object $msg): void
    {
        // 只处理 /命令@机器人名 形式，普通带 @ 的消息不要白调一次 getMe
        if (!str_starts_with($msg->command ?? '', '/')) {
            return;
        }
        $commandParts = explode('@', $msg->command);

        if (count($commandParts) === 2) {
            $botName = $this->getBotName();
            if ($commandParts[1] === $botName) {
                $msg->command = $commandParts[0];
            }
        }
    }

    private function getBotName(): string
    {
        $response = $this->telegramService->getMe();
        return $response->result->username;
    }

    private function formatMessage(array $data): void
    {
        if (!isset($data['message']) || !is_array($data['message']))
            return;

        $message = $data['message'];
        // 图片/文件消息的说明文字也纳入文本（防广告看 caption 里的链接）
        $rawText = $message['text'] ?? $message['caption'] ?? null;
        $newMembers = $message['new_chat_members'] ?? null;
        // 群里的贴纸/无说明图片/语音等非文字消息也要过群组守卫（防刷屏、转发防广告）；
        // 私聊的非文字消息仍然忽略，避免回帮助文本
        $isGroup = in_array($message['chat']['type'] ?? '', ['group', 'supergroup'], true);
        if ($rawText === null && empty($newMembers) && !($isGroup && isset($message['from'])))
            return;

        $text = $rawText !== null ? explode(' ', $rawText) : [''];
        $from = $message['from'] ?? [];

        $this->msg = (object) [
            'command' => $text[0],
            'args' => array_slice($text, 1),
            'chat_id' => $message['chat']['id'],
            'message_id' => $message['message_id'],
            'message_type' => 'message',
            'text' => $rawText ?? '',
            'is_private' => $message['chat']['type'] === 'private',
            'chat_type' => $message['chat']['type'] ?? 'private',
            'from_id' => $from['id'] ?? null,
            'from_name' => trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')),
            'from_username' => $from['username'] ?? null,
            'from_is_bot' => $from['is_bot'] ?? false,
            'is_forward' => isset($message['forward_origin'])
                || isset($message['forward_from'])
                || isset($message['forward_from_chat']),
            'new_chat_members' => array_map(fn($member) => [
                'id' => $member['id'] ?? null,
                'first_name' => $member['first_name'] ?? '',
                'username' => $member['username'] ?? null,
                'is_bot' => $member['is_bot'] ?? false,
            ], is_array($newMembers) ? $newMembers : []),
        ];

        if (!empty($newMembers)) {
            $this->msg->message_type = 'new_members';
        } elseif (isset($message['reply_to_message']['text'])) {
            $this->msg->message_type = 'reply_message';
            $this->msg->reply_text = $message['reply_to_message']['text'];
        }
    }

    private function formatChatJoinRequest(array $data): void
    {
        $joinRequest = $data['chat_join_request'] ?? null;
        if (!$joinRequest)
            return;

        $chatId = $joinRequest['chat']['id'] ?? null;
        $userId = $joinRequest['from']['id'] ?? null;

        if (!$chatId || !$userId)
            return;

        $user = User::where('telegram_id', $userId)->first();

        if (!$user) {
            $this->telegramService->declineChatJoinRequest($chatId, $userId);
            return;
        }

        if (!$this->userService->isAvailable($user)) {
            $this->telegramService->declineChatJoinRequest($chatId, $userId);
            return;
        }

        $this->telegramService->approveChatJoinRequest($chatId, $userId);
    }
}
