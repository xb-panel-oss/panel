<?php

namespace App\Services;

/**
* IP 归属地：优先 ip-api.com 在线库（中文），失败回退离线库 zoujingli/ip2region。
* ip2region 对部分境外段标注不准（如日本住宅段标英国），故在线优先。只用于后台展示。
*/
class IpRegionService
{
private static?object $searcher = null;

/** @var array<string, string|null> */
private static array $cache = [];

public static function lookup(?string $ip):?string
{
if (!$ip || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
return null;
}
if (array_key_exists($ip, self::$cache)) {
return self::$cache[$ip];
}
if (count(self::$cache) > 2000) {
self::$cache = [];
}
$region = self::lookupOnline($ip)?? self::lookupOffline($ip);
return self::$cache[$ip] = $region;
}

private static function lookupOnline(string $ip):?string
{
try {
$ctx = stream_context_create(['http' => ['timeout' => 2, 'ignore_errors' => true]]);
$raw = @file_get_contents(
'http://ip-api.com/json/'. urlencode($ip). '?lang=zh-CN&fields=status,country,regionName,city',
false,
$ctx
);
if (!is_string($raw) || $raw === '') {
return null;
}
$data = json_decode($raw, true);
if (!is_array($data) || ($data['status']?? '')!== 'success') {
return null;
}
$parts = array_filter([
trim((string) ($data['country']?? '')),
trim((string) ($data['regionName']?? '')),
trim((string) ($data['city']?? '')),
], fn ($p) => $p!== '');
$parts = array_values(array_unique($parts));
return $parts? implode(' ', $parts): null;
} catch (\Throwable) {
return null;
}
}

private static function lookupOffline(string $ip):?string
{
try {
if (class_exists(\Ip2Region::class)) {
self::$searcher??= new \Ip2Region();
$raw = self::$searcher->simple($ip);
return self::normalize(is_string($raw)? $raw: null);
}
} catch (\Throwable) {
return null;
}
return null;
}

private static function normalize(?string $raw):?string
{
if ($raw === null) {
return null;
}
$raw = trim(str_replace([''], [' ', ''], $raw));
$raw = preg_replace('/\s+/u', ' ', $raw)?? $raw;
return $raw!== '' && $raw!== '0'? $raw: null;
}
}
