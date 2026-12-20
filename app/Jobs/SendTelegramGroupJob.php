<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * 群里延迟发一条 HTML 消息（掷骰子等动画播完再公布结果用）。
 */
class SendTelegramGroupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 10;

    public function __construct(public int $chatId, public string $text, public ?int $replyTo = null)
    {
        $this->onQueue('send_telegram');
    }

    public function handle(): void
    {
        (new TelegramService())->sendMessage($this->chatId, $this->text, 'HTML', $this->replyTo);
    }
}
