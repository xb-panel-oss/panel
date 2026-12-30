<?php

namespace App\Support;

/**
 * 下单须知：用户点「提交订单并支付」时弹出，确认后才创建订单。
 * 开关和内容在后台「系统配置 → 站点设置 → 下单须知」里改，这里只是默认值。
 */
class OrderNotice
{
    public const SETTING_ENABLE = 'order_notice_enable';
    public const SETTING_TEXT = 'order_notice_text';

    /** 一行一条，第一个冒号前面的文字会加粗当小标题 */
    public const DEFAULT_TEXT = <<<'TEXT'
不支持退款：套餐是虚拟商品，一经售出不支持退款，也不能以「无法使用」为由要求退款。
禁止行为：严禁使用本服务进行 BT/PT 下载、共享或转售账号/订阅，以及其他滥用行为。首次发现将提醒警告，再次发现将直接取消订阅且不予退款。
不放心可以先测试：可以先买最便宜的套餐试用，满意后再买合适的套餐。用来测试的套餐同样不支持退款。
节点都经过充分测试：节点正常时，不会出现只有你一个人用不了的情况。
如果只有你用不了：通常是网络环境、客户端配置或软件版本的问题，请先逐项检查，也可以提交工单，我们会协助排查。
谢绝恶意下单：同行故意找茬、抹黑的，我们不予处理。
TEXT;

    public static function enabled(): bool
    {
        return (bool) admin_setting(self::SETTING_ENABLE, 1);
    }

    /** 后台把内容清空时恢复默认文案；不想弹出应关闭开关 */
    public static function text(): string
    {
        $text = trim((string) admin_setting(self::SETTING_TEXT, ''));
        return $text !== '' ? $text : self::DEFAULT_TEXT;
    }

    /** 给用户端的内容，关闭时为 null */
    public static function forUser(): ?string
    {
        return self::enabled() ? self::text() : null;
    }
}
