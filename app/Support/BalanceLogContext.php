<?php

namespace App\Support;

/**
 * 余额流水的「来源」上下文。
 *
 * 余额变化由 User 模型事件统一记账（见 BalanceLogService::record），
 * 调用方用 BalanceLogService::with() 说明这次变化是什么（类型、订单号、备注）。
 * 在容器里以 scoped 方式注册：Octane 下每个请求、队列里每个任务都是新实例，不会串。
 */
class BalanceLogContext
{
    /** @var array<int, array<string, mixed>> */
    private array $stack = [];

    /** 当前请求的默认上下文（后台请求时由 Admin 中间件设为「后台调整」+ 操作人） */
    private array $default = [];

    public function push(array $context): void
    {
        $this->stack[] = $context;
    }

    public function pop(): void
    {
        array_pop($this->stack);
    }

    public function setDefault(array $context): void
    {
        $this->default = $context;
    }

    public function current(): array
    {
        $top = end($this->stack);
        return $top !== false ? $top : $this->default;
    }
}
