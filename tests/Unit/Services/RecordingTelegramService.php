<?php

namespace Tests\Unit\Services;

use App\Services\TelegramService;

/**
 * 记录所有 Telegram API 调用的假服务（底层 request 被替换，不发真实请求）。
 */
class RecordingTelegramService extends TelegramService
{
    /** @var array<int, array{0: string, 1: array}> */
    public array $calls = [];
    public int $nextMessageId = 7000;
    public int $diceValue = 6;
    /** @var array<int, string> telegram id => 群成员状态 */
    public array $memberStatus = [];
    public ?array $chatPermissions = ['can_send_messages' => true, 'can_send_photos' => true, 'can_invite_users' => false];

    public function __construct()
    {
        $this->apiUrl = 'https://telegram.invalid/';
    }

    protected function request(string $method, array $params = []): object
    {
        $this->calls[] = [$method, $params];
        return match ($method) {
            'sendMessage' => (object) ['ok' => true, 'result' => (object) ['message_id' => ++$this->nextMessageId]],
            'sendDice' => (object) ['ok' => true, 'result' => (object) ['message_id' => ++$this->nextMessageId, 'dice' => (object) ['value' => $this->diceValue]]],
            'getChat' => (object) ['ok' => true, 'result' => (object) ['permissions' => (object) ($this->chatPermissions ?? [])]],
            'getChatMember' => (object) ['ok' => true, 'result' => (object) [
                'status' => $this->memberStatus[(int) ($params['user_id'] ?? 0)] ?? 'member',
                'is_member' => true,
            ]],
            default => (object) ['ok' => true, 'result' => true],
        };
    }

    /** @return array<int, array> 某个方法的全部调用参数 */
    public function callsOf(string $method): array
    {
        return array_values(array_map(fn($c) => $c[1], array_filter($this->calls, fn($c) => $c[0] === $method)));
    }

    public function texts(): array
    {
        return array_map(fn($p) => (string) $p['text'], [...$this->callsOf('sendMessage'), ...$this->callsOf('editMessageText')]);
    }

    public function lastText(): string
    {
        $texts = $this->texts();
        return (string) end($texts);
    }
}
