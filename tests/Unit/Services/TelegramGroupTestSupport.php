<?php

namespace Tests\Unit\Services;

use App\Models\User;

trait TelegramGroupTestSupport
{
    protected RecordingTelegramService $tg;
    /** @var int[] 群管理员 telegram id */
    protected array $admins = [1];
    private int $userSeq = 0;

    protected function isAdminFn(): callable
    {
        return fn(int $chatId, int $userId) => in_array($userId, $this->admins, true);
    }

    protected function makeUser(array $overrides = []): User
    {
        $this->userSeq++;
        return User::create(array_merge([
            'email' => 'tg-group-' . $this->userSeq . '@example.com',
            'password' => 'password',
            'uuid' => '00000000-0000-0000-0001-' . str_pad((string) $this->userSeq, 12, '0', STR_PAD_LEFT),
            'token' => md5('tg-group-' . $this->userSeq),
            'balance' => 0,
            'commission_balance' => 0,
            'transfer_enable' => 80 * 1024 * 1024 * 1024,
            'u' => 0,
            'd' => 10 * 1024 * 1024 * 1024,
            'banned' => 0,
            'is_admin' => 0,
            'is_staff' => 0,
            'plan_id' => 15,
            'expired_at' => time() + 86400 * 20,
            'remind_expire' => 1,
            'remind_traffic' => 1,
            'created_at' => time(),
            'updated_at' => time(),
        ], $overrides));
    }

    protected function groupMsg(array $overrides = []): object
    {
        return (object) array_merge([
            'command' => 'hello',
            'args' => [],
            'chat_id' => -1001,
            'message_id' => 500,
            'message_type' => 'message',
            'text' => 'hello',
            'is_private' => false,
            'chat_type' => 'supergroup',
            'from_id' => 42,
            'from_name' => '小明',
            'from_username' => null,
            'from_is_bot' => false,
            'is_forward' => false,
            'new_chat_members' => [],
        ], $overrides);
    }

    protected function command(string $text, array $overrides = []): object
    {
        $parts = explode(' ', $text);
        return $this->groupMsg(array_merge(['command' => $parts[0], 'args' => array_slice($parts, 1), 'text' => $text], $overrides));
    }

    protected function tap(string $data, int $fromId, string $name = '群友'): object
    {
        return $this->groupMsg([
            'message_type' => 'callback_query', 'command' => '', 'text' => '',
            'from_id' => $fromId, 'from_name' => $name, 'callback_id' => 'cb' . $fromId, 'callback_data' => $data,
        ]);
    }
}
