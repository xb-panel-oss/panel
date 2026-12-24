<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 入口轮换（防一锅端被墙）：IPv4 入口池 CST1/CST2/Mini/新日本机每班只在
 * 订阅里暴露当班 2 台，藏匿台节点不进订阅产物；派生 UUID 带周期版本
 * （derived_code 拼 "@<cycle_id>" 再算 HMAC），旧订阅凭证过宽限后失效。
 * 38 入口常开不藏、但凭证同样带周期版本；IPv6 入口与无 derived_code
 * 的直连节点永不过滤、永不带版本。设计见
 * entry-rotation-plan-20261224.md，同步脚本（sync_xray_users.py）读同一份
 * 状态、同一公式下发当班+宽限版本派生用户，两侧口径必须一致。
 *
 * 状态存 v2_settings.entry_rotation_state（JSON），由切换脚本唯一写入：
 *   {"enabled":false,"shadow":true,"cycle_id":"20261227",
 *    "on_duty":["cst1","cst2"],"prev_cycle_id":null,"grace_days":4}
 *
 * enabled=false（或影子运行）时本服务返回 null，订阅生成行为与轮换上线前
 * 完全一致（不过滤、派生不带版本后缀，订阅 hash 不变）。
 * 状态缺失/JSON 损坏/字段异常一律 fail-open（全暴露、无版本后缀）：
 * 轮换是防封优化，订阅可用是红线，配置坏了宁可全暴露也不能让用户没节点；
 * 同时 Log::warning 告警（节流，避免预生成每 2 分钟刷爆日志）。
 */
class EntryRotationService
{
    public const SETTING_KEY = 'entry_rotation_state';

    /** 参与轮换藏匿的入口（derived_code 前缀 "<entry>-..."） */
    public const ROTATION_ENTRIES = ['cst1', 'cst2', 'mini', 'cstjp'];

    /** 派生凭证带周期版本的入口：轮换池 + 常开的 38 */
    public const VERSIONED_ENTRIES = ['cst1', 'cst2', 'mini', 'cstjp', 'us38'];

    /** cycle_id 允许字符集：禁 @ 与 |，否则会污染 HMAC 输入串结构 */
    private const CYCLE_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*$/';

    private const WARNING_THROTTLE_KEY = 'entry_rotation_state_warning';
    private const WARNING_THROTTLE_SECONDS = 600;

    /**
     * 当前生效的轮换状态。enabled=true 且状态合法时返回
     * ['cycle_id' => string, 'on_duty' => string[]]；其余情况
     * （disabled / 影子 / 缺失 / 损坏）返回 null，调用方按无轮换处理。
     *
     * 直读 DB 而不走 admin_setting()：切换脚本在商城机上直接写
     * v2_settings，不会清 admin_settings 的 rememberForever 缓存，
     * 走缓存会让轮换状态永远不生效。每次订阅生成多一次小表查询，
     * 换状态切换 ≤ 下一轮预生成即生效。
     *
     * @return array{cycle_id: string, on_duty: string[]}|null
     */
    public static function activeState(): ?array
    {
        try {
            $raw = Setting::where('name', self::SETTING_KEY)->value('value');
        } catch (\Throwable $e) {
            self::warnFailOpen('读取轮换状态失败: ' . $e->getMessage());
            return null;
        }

        if ($raw === null || $raw === '') {
            self::warnFailOpen('轮换状态缺失（v2_settings.' . self::SETTING_KEY . ' 不存在）');
            return null;
        }

        // Setting 的 value 访问器会把 JSON 解成数组；直读也可能拿到原串，两边都收。
        $state = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($state)) {
            self::warnFailOpen('轮换状态 JSON 损坏');
            return null;
        }

        if (!array_key_exists('enabled', $state) || !is_bool($state['enabled'])) {
            self::warnFailOpen('轮换状态 enabled 字段异常');
            return null;
        }

        if ($state['enabled'] === false) {
            // 关闭/影子运行：行为与轮换上线前完全一致，不告警。
            return null;
        }

        $cycleId = $state['cycle_id'] ?? null;
        if (is_int($cycleId)) {
            $cycleId = (string) $cycleId;
        }
        if (!is_string($cycleId) || !preg_match(self::CYCLE_ID_PATTERN, $cycleId)) {
            self::warnFailOpen('轮换状态 cycle_id 字段异常');
            return null;
        }

        $onDuty = $state['on_duty'] ?? null;
        if (!is_array($onDuty) || $onDuty === []) {
            self::warnFailOpen('轮换状态 on_duty 字段异常（为空或非数组）');
            return null;
        }
        $onDuty = array_values(array_unique($onDuty));
        foreach ($onDuty as $entry) {
            if (!is_string($entry) || !in_array($entry, self::ROTATION_ENTRIES, true)) {
                self::warnFailOpen('轮换状态 on_duty 含未知入口: ' . json_encode($entry));
                return null;
            }
        }

        // Xboard 不消费的字段也做类型校验：写坏了说明状态整体不可信，
        // fail-open 并告警，而不是带着半坏状态继续藏节点。
        if (array_key_exists('shadow', $state) && !is_bool($state['shadow'])) {
            self::warnFailOpen('轮换状态 shadow 字段异常');
            return null;
        }
        if (array_key_exists('grace_days', $state)
            && (!is_int($state['grace_days']) || $state['grace_days'] < 0)) {
            self::warnFailOpen('轮换状态 grace_days 字段异常');
            return null;
        }
        if (array_key_exists('prev_cycle_id', $state) && $state['prev_cycle_id'] !== null) {
            $prev = $state['prev_cycle_id'];
            if (is_int($prev)) {
                $prev = (string) $prev;
            }
            if (!is_string($prev) || !preg_match(self::CYCLE_ID_PATTERN, $prev)) {
                self::warnFailOpen('轮换状态 prev_cycle_id 字段异常');
                return null;
            }
        }

        return ['cycle_id' => $cycleId, 'on_duty' => $onDuty];
    }

    /**
     * derived_code 的入口段："cst1-jp" => "cst1"；无 "-" 或为空返回 null
     * （未知形态永不过滤、永不带版本，避免误藏常开节点）。
     * 匹配大小写不敏感，但 HMAC 仍用原始 code，与同步侧一致。
     */
    public static function entryOf(?string $derivedCode): ?string
    {
        $code = trim((string) $derivedCode);
        $pos = strpos($code, '-');
        if ($pos === false || $pos === 0) {
            return null;
        }
        return strtolower(substr($code, 0, $pos));
    }

    /**
     * 该节点在本周期是否被藏匿：仅轮换池入口且不在当班名单时藏匿。
     * us38-、*v6-、无 derived_code、未知前缀永不藏匿。
     *
     * @param array{cycle_id: string, on_duty: string[]} $state
     */
    public static function isHidden(?string $derivedCode, array $state): bool
    {
        $entry = self::entryOf($derivedCode);
        return $entry !== null
            && in_array($entry, self::ROTATION_ENTRIES, true)
            && !in_array($entry, $state['on_duty'], true);
    }

    /**
     * 派生 UUID 的 HMAC 输入 code：轮换启用且入口在版本池
     * （轮换池 + us38）时拼 "@<cycle_id>"，其余原样返回。
     * 同步脚本同公式：HMAC 输入 "v1|<code@cycle>|<base uuid 小写>"。
     */
    public static function versionedCode(string $derivedCode, ?string $cycleId): string
    {
        if ($cycleId === null || $cycleId === '') {
            return $derivedCode;
        }
        $entry = self::entryOf($derivedCode);
        if ($entry === null || !in_array($entry, self::VERSIONED_ENTRIES, true)) {
            return $derivedCode;
        }
        return $derivedCode . '@' . $cycleId;
    }

    private static function warnFailOpen(string $reason): void
    {
        try {
            if (!Cache::add(self::WARNING_THROTTLE_KEY, 1, self::WARNING_THROTTLE_SECONDS)) {
                return;
            }
        } catch (\Throwable) {
            // 缓存不可用时照常告警，不能因为节流把告警吞了。
        }
        Log::warning('[entry-rotation] ' . $reason . '，fail-open 全暴露');
    }
}
