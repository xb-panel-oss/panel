<?php

namespace Tests\Unit\Support;

use App\Support\UserAgentParser;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    /** @dataProvider samples */
    public function test_parse(string $ua, string $type, string $label): void
    {
        $r = UserAgentParser::parse($ua);
        $this->assertSame($type, $r['type'], $ua);
        $this->assertSame($label, $r['label'], $ua);
    }

    public static function samples(): array
    {
        return [
            'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'phone', 'iPhone · Safari'],
            'iPhone Chrome' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/126.0.6478.54 Mobile/15E148 Safari/604.1', 'phone', 'iPhone · Chrome'],
            'iPhone 微信' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 MicroMessenger/8.0.47(0x18002f2c) NetType/WIFI Language/zh_CN', 'phone', 'iPhone · 微信'],
            'iPad' => ['Mozilla/5.0 (iPad; CPU OS 16_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1', 'tablet', 'iPad · Safari'],
            'Android 型号' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36', 'phone', 'Pixel 8 · Chrome'],
            'Android 精简 UA' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36', 'phone', 'Android 手机 · Chrome'],
            'Android Build' => ['Mozilla/5.0 (Linux; Android 13; 23049RAD8C Build/TKQ1.221114.001) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/116.0.0.0 Mobile Safari/537.36 XiaoMi/MiuiBrowser/18.1', 'phone', '23049RAD8C · 小米浏览器'],
            'Windows Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 Edg/126.0.0.0', 'desktop', 'Windows · Edge'],
            'Mac Firefox' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:127.0) Gecko/20100101 Firefox/127.0', 'desktop', 'Mac · Firefox'],
            'Mac Safari' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', 'desktop', 'Mac · Safari'],
            '测速客户端' => ['StarLinkSpeedTest/1.0', 'app', '星屿测速客户端'],
            '空' => ['', 'unknown', '未知设备'],
            '乱码' => ['something-weird', 'unknown', '未知设备'],
        ];
    }
}
