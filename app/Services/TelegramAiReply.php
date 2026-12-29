<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Telegram 群 AI 回复：关键词触发后，先由 AI 根据完整消息判断是否误触，
 * 误触不回复；确属提问时，只依据下方知识库生成简短回复。
 *
 * 接口为 DeepSeek 的 OpenAI 兼容 chat/completions，地址/密钥/模型在
 * Telegram 插件后台配置（group_ai_*）。未配置密钥时不调用，调用方回退静态回复。
 */
class TelegramAiReply
{
    /** AI 判定误触时要求模型输出的标记 */
    public const SKIP = 'SKIP';

    /** DeepSeek OpenAI 兼容接口默认地址（不要加 /v1） */
    public const DEFAULT_BASE_URL = 'https://api.deepseek.com';

    /** DeepSeek 默认模型；旧名 deepseek-chat 已下线 */
    public const DEFAULT_MODEL = 'deepseek-flash';

    public static function knowledgeBase(): string
    {
        return <<<'KB'
星屿知识库（只依据这里回答，不知道就说请@管理员，不要编造）：

【地址】入口（记这个）：https://starlink350.com ；主站 https://xingyu350.com ；备用 https://xk7m9q2p.dpdns.org 、https://k7x9p2m4.cc.cd 、https://r4v8n3z6.ccwu.cc 、https://store.sp1128.top 。商城打不开时换备用地址，或先关代理再打开。频道 https://t.me/starLink2817 。

【套餐】精品线路 80G ¥28.88/月起，普通线路 80G ¥18.88/月起，还有 150G/300G/450G/750G/1500G 和季付、年付，不限设备。精品比普通多香港优化入口和晚高峰 HY2 节点。购买续费在商城，支持支付宝、微信。流量不够可买流量加油包（用量达 80% 后可买）。

【节点升级】节点已全新升级：新协议 AnyTLS 为主，精品另有标注「HY2·晚高峰」的节点，晚高峰优先选它。请在客户端刷新一次订阅拿新节点。Shadowrocket 用户请先把 App 更新到最新版再刷新订阅，旧版不支持新协议，刷新后节点会变少；暂时不能更新的先不要刷新。地区含香港、日本、美国、台湾、英国等，另有 IPv6 节点。

【客户端】iPhone 用 Shadowrocket（小火箭，美区账号下载）；安卓用 FlClash；Windows/Mac 用 Clash Verge（Mac 按芯片选 M 芯片或 Intel 版）。下载和教程在商城登录后查看。导入方式：商城复制订阅链接，粘贴到客户端添加订阅。

【订阅】订阅链接在商城登录后复制，不要发到群里。链接相当于账号密码，怀疑泄露就在商城重置。刷新订阅：客户端里对订阅点更新/刷新。订阅更新失败：换网络、关代理再刷新、检查手机系统时间自动同步。想在 Telegram 查流量/拿链接：私聊机器人 @StarLinkShopBot 发送 /bind + 订阅链接绑定，之后 /traffic 查流量、/getlatesturl 拿链接。

【连不上/卡】依次试：1 刷新订阅；2 换节点（晚高峰精品选 HY2·晚高峰）；3 Wi-Fi/流量互换；4 检查系统时间自动同步；5 客户端更新到最新版。微信图片发不出：刷新订阅（已内置国内直连规则）并重启微信。Gemini 提示地区不支持：换香港或美国机房节点，不要用住宅节点。还不行把节点名和报错截图发群里@管理员。

【其他】群里 /price 看价格、/nodes 看节点在线、/checkin 签到领流量、/help 看命令。退款、账号异常、付款不到账这类问题不要承诺结果，请@管理员处理。
KB;
    }

    public static function systemPrompt(string $ruleKey): string
    {
        return "你是星屿 Telegram 群的客服机器人。群成员发了一条消息，触发了「{$ruleKey}」类关键词，但可能只是闲聊顺带提到（误触），也可能真在提问求助。\n"
            . "先判断：如果是陈述、闲聊、回复他人、已经自己解决了、或与星屿服务无关，只输出 " . self::SKIP . "，不要输出其他任何内容。\n"
            . "如果确实在提问或求助，依据下面知识库用中文简短回答，1-3 句话，给一个明确动作；链接必须带 https://；不要承诺退款或处理结果；知识库没有的就请他@管理员。\n\n"
            . self::knowledgeBase();
    }

    /**
     * 返回 AI 回复文本；误触返回 self::SKIP；未配置/调用失败返回 null（调用方决定回退）。
     */
    public static function reply(string $text, string $ruleKey, array $config): ?string
    {
        $apiKey = trim((string) ($config['api_key'] ?? ''));
        if ($apiKey === '') {
            return null;
        }
        $baseUrl = rtrim(trim((string) ($config['base_url'] ?? self::DEFAULT_BASE_URL)), '/') ?: self::DEFAULT_BASE_URL;
        $model = trim((string) ($config['model'] ?? self::DEFAULT_MODEL)) ?: self::DEFAULT_MODEL;
        $payload = [
            'model' => $model,
            'temperature' => 0.2,
            'max_tokens' => 300,
            'messages' => [
                ['role' => 'system', 'content' => self::systemPrompt($ruleKey)],
                ['role' => 'user', 'content' => $text],
            ],
        ];
        if (parse_url($baseUrl, PHP_URL_HOST) === 'api.deepseek.com') {
            // DeepSeek 现行模型默认开启思考；群回复只要短答，关闭以免慢且吃 max_tokens。
            $payload['thinking'] = ['type' => 'disabled'];
        }

        try {
            $response = Http::timeout(20)
                ->withToken($apiKey)
                ->post($baseUrl . '/chat/completions', $payload);
            if (!$response->successful()) {
                Log::warning('Telegram AI 回复接口失败', ['status' => $response->status()]);
                return null;
            }
            $content = trim((string) $response->json('choices.0.message.content', ''));
            if ($content === '') {
                return null;
            }
            if (strtoupper($content) === self::SKIP || str_starts_with(strtoupper($content), self::SKIP)) {
                return self::SKIP;
            }
            return mb_substr($content, 0, 800);
        } catch (\Throwable $e) {
            Log::warning('Telegram AI 回复异常', ['error' => $e->getMessage()]);
            return null;
        }
    }
}
