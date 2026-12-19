<?php

namespace App\Support;

/**
 * 把 User-Agent 解析成给用户看的设备名，例如「iPhone · Safari」「Windows · Chrome」。
 * 只用于登录设备列表展示，认不出来的部分留空，不追求覆盖所有浏览器。
 */
class UserAgentParser
{
    /**
     * @return array{type: string, os: string|null, browser: string|null, label: string}
     *   type：phone / tablet / desktop / app / unknown，前台据此选图标
     */
    public static function parse(?string $ua): array
    {
        $ua = trim((string) $ua);
        if ($ua === '') {
            return ['type' => 'unknown', 'os' => null, 'browser' => null, 'label' => '未知设备'];
        }

        // 自家客户端
        if (stripos($ua, 'StarLinkSpeedTest') !== false) {
            return ['type' => 'app', 'os' => null, 'browser' => null, 'label' => '星屿测速客户端'];
        }

        [$os, $type] = self::os($ua);
        $browser = self::browser($ua);
        $parts = array_values(array_filter([$os, $browser]));

        return [
            'type' => $type,
            'os' => $os,
            'browser' => $browser,
            'label' => $parts ? implode(' · ', $parts) : '未知设备',
        ];
    }

    /** @return array{0: string|null, 1: string} */
    private static function os(string $ua): array
    {
        if (stripos($ua, 'iPad') !== false) {
            return ['iPad', 'tablet'];
        }
        if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPod') !== false) {
            return ['iPhone', 'phone'];
        }
        if (stripos($ua, 'HarmonyOS') !== false || stripos($ua, 'OpenHarmony') !== false) {
            return ['鸿蒙', stripos($ua, 'Tablet') !== false ? 'tablet' : 'phone'];
        }
        if (stripos($ua, 'Android') !== false) {
            $model = null;
            if (preg_match('/Android[^;)]*;\s*(?:[a-z]{2}[-_][a-z]{2};\s*)?([^;)]+?)(?:\s+Build\/[^;)]*)?[;)]/i', $ua, $m)) {
                $candidate = trim($m[1]);
                // Chrome 精简版 UA 的型号是「K」，没有意义
                if ($candidate !== '' && $candidate !== 'K' && mb_strlen($candidate) <= 24 && !preg_match('/^(wv|U|Linux)$/i', $candidate)) {
                    $model = $candidate;
                }
            }
            $isTablet = stripos($ua, 'Mobile') === false;
            return [$model ?? ($isTablet ? 'Android 平板' : 'Android 手机'), $isTablet ? 'tablet' : 'phone'];
        }
        if (stripos($ua, 'Windows') !== false) {
            return ['Windows', 'desktop'];
        }
        if (stripos($ua, 'CrOS') !== false) {
            return ['ChromeOS', 'desktop'];
        }
        if (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false) {
            return ['Mac', 'desktop'];
        }
        if (stripos($ua, 'Linux') !== false) {
            return ['Linux', 'desktop'];
        }
        return [null, 'unknown'];
    }

    private static function browser(string $ua): ?string
    {
        // 顺序要紧：国产/套壳浏览器的 UA 里也带 Chrome、Safari，先判断它们
        $rules = [
            'MicroMessenger' => '微信',
            'DingTalk' => '钉钉',
            ' QQ/' => 'QQ',
            'MQQBrowser' => 'QQ 浏览器',
            'QQBrowser' => 'QQ 浏览器',
            'Quark' => '夸克',
            'UCBrowser' => 'UC 浏览器',
            'UCWEB' => 'UC 浏览器',
            'HuaweiBrowser' => '华为浏览器',
            'MiuiBrowser' => '小米浏览器',
            'HeyTapBrowser' => 'OPPO 浏览器',
            'VivoBrowser' => 'vivo 浏览器',
            'SamsungBrowser' => '三星浏览器',
            'Telegram' => 'Telegram',
            'Edg' => 'Edge',
            'OPR/' => 'Opera',
            'Opera' => 'Opera',
            'YaBrowser' => 'Yandex',
            'Firefox' => 'Firefox',
            'FxiOS' => 'Firefox',
            'CriOS' => 'Chrome',
            'Chrome' => 'Chrome',
            'Safari' => 'Safari',
        ];
        foreach ($rules as $needle => $name) {
            if (strpos($ua, $needle) !== false) {
                return $name;
            }
        }
        if (stripos($ua, 'curl') !== false || stripos($ua, 'python') !== false || stripos($ua, 'okhttp') !== false) {
            return '程序访问';
        }
        return null;
    }
}
