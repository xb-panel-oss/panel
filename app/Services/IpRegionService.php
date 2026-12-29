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
if (!$ip || filter_var($ip, FILTER_VALIDATE_IP) === false) {
return null;
}
if (array_key_exists($ip, self::$cache)) {
return self::$cache[$ip];
}
if (count(self::$cache) > 2000) {
self::$cache = [];
}
$region = self::lookupOnline($ip)?? (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? self::lookupOffline($ip) : null);
return self::$cache[$ip] = $region;
}

/**
* 大地区名：中国大陆到省级简称（广东、新疆），其余到国家/地区（日本、香港）。
* 只查离线库，不发外部请求，适合批量统计。
*/
public static function area(string $ip):?string
{
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false || !class_exists(\Ip2Region::class)) {
return null;
}
try {
self::$searcher ??= new \Ip2Region();
$parts = explode('|', (string) (self::$searcher->memorySearch($ip)['region'] ?? ''));
} catch (\Throwable) {
return null;
}
$country = trim($parts[0]);
$name = $country === '中国' ? trim($parts[2] ?? '') : $country;
$name = preg_replace('/(特别行政区|壮族自治区|回族自治区|维吾尔自治区|自治区|省|市)$/u', '', $name) ?? $name;
return $name === '' || $name === '0' || str_contains($name, '内网') ? null : $name;
}

/**
* 离线库城市键（CityGuard 在线查询失败时回退）：「国家|城市」归一化同 CityGuardService::cityKey。
* ip2region 只支持 IPv4，v6 返回 null。
*/
public static function cityKeyOffline(?string $ip):?string
{
if (!$ip || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false || !class_exists(\Ip2Region::class)) {
return null;
}
try {
self::$searcher ??= new \Ip2Region();
$parts = explode('|', (string) (self::$searcher->memorySearch($ip)['region'] ?? ''));
} catch (\Throwable) {
return null;
}
$country = trim($parts[0]);
$province = trim($parts[2] ?? '');
$city = trim($parts[3] ?? '');
if ($country === '' || $country === '0' || str_contains($country, '内网')) {
return null;
}
return CityGuardService::cityKey($country, $province, $city === '0' ? '' : $city);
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
