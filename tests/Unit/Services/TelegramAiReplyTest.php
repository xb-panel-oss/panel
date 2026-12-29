<?php

namespace Tests\Unit\Services;

use App\Services\TelegramAiReply;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramAiReplyTest extends TestCase
{
    public function test_no_api_key_returns_null(): void
    {
        $this->assertNull(TelegramAiReply::reply('多少钱', 'price', ['api_key' => '']));
    }

    public function test_skip_when_ai_judges_misfire(): void
    {
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => 'SKIP']]],
        ])]);
        $this->assertSame(
            TelegramAiReply::SKIP,
            TelegramAiReply::reply('我在 github 下载的最新的 mac 版', 'download', ['api_key' => 'test'])
        );
    }

    public function test_returns_ai_reply_and_sends_knowledge_base(): void
    {
        Http::fake(['*' => Http::response([
            'choices' => [['message' => ['content' => '精品 80G ¥28.88/月，商城 https://starlink350.com']]],
        ])]);
        $reply = TelegramAiReply::reply('精品多少钱', 'price', ['api_key' => 'test']);
        $this->assertStringContainsString('28.88', $reply);
        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], '星屿知识库')
            && str_contains($request['messages'][0]['content'], '误触')
            && $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request['model'] === 'deepseek-flash'
            && $request['thinking']['type'] === 'disabled');
    }

    public function test_api_failure_returns_null(): void
    {
        Http::fake(['*' => Http::response('error', 500)]);
        $this->assertNull(TelegramAiReply::reply('多少钱', 'price', ['api_key' => 'test']));
    }
}
