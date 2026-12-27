<?php

namespace Plugin\Zhiyishou;

use App\Services\Plugin\AbstractPlugin;
use App\Contracts\PaymentInterface;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Log;
use Plugin\Zhiyishou\library\Zhiyishou;

require_once __DIR__ . '/library/Zhiyishou.php';

class Plugin extends AbstractPlugin implements PaymentInterface
{
    public function boot(): void
    {
        $this->filter('available_payment_methods', function ($methods) {
            if ($this->getConfig('enabled', true)) {
                $methods['Zhiyishou'] = [
                    'name' => $this->getConfig('display_name', '支付宝智易收'),
                    'icon' => $this->getConfig('icon', '💙'),
                    'plugin_code' => $this->getPluginCode(),
                    'type' => 'plugin'
                ];
            }
            return $methods;
        });
    }

    public function form(): array
    {
        return [
            'app_id' => [
                'label' => '支付宝APPID',
                'type' => 'string',
                'required' => true,
                'description' => '支付宝开放平台应用的APPID'
            ],
            'private_key' => [
                'label' => '应用私钥',
                'type' => 'text',
                'required' => true,
                'description' => '应用私钥，用于签名（PKCS#8 单行 base64 即可）'
            ],
            'public_key' => [
                'label' => '支付宝公钥',
                'type' => 'text',
                'required' => true,
                'description' => '支付宝公钥，用于验签'
            ],
            'product_name' => [
                'label' => '自定义商品名称',
                'type' => 'string',
                'description' => '将会体现在支付宝账单中'
            ],
            'agent_id' => [
                'label' => '智能体App ID',
                'type' => 'string',
                'required' => true,
                'description' => '百炼智能体应用ID（alipay.aipay.trade.precreate 必传）'
            ],
            'agent_name' => [
                'label' => '智能体名称',
                'type' => 'string',
                'required' => true,
                'description' => '百炼智能体应用名称（alipay.aipay.trade.precreate 必传）'
            ]
        ];
    }

    public function pay($order): array
    {
        try {
            $gateway = new Zhiyishou();
            // 智能体个人收款的下单接口（应用已签约）：alipay.aipay.trade.precreate
            // 注意不是当面付的 alipay.trade.precreate，也不是电脑网站支付的 page.pay
            $gateway->setMethod('alipay.aipay.trade.precreate');
            $gateway->setAppId($this->getConfig('app_id'));
            $gateway->setPrivateKey($this->getConfig('private_key'));
            $gateway->setAlipayPublicKey($this->getConfig('public_key'));
            $gateway->setNotifyUrl($order['notify_url']);
            $gateway->setBizContent([
                'subject' => $this->getConfig('product_name') ?? (admin_setting('app_name', 'XBoard') . ' - 订阅'),
                'out_trade_no' => $order['trade_no'],
                'total_amount' => number_format(round($order['total_amount']) / 100, 2, '.', ''),
                'amount' => number_format(round($order['total_amount']) / 100, 2, '.', ''),
                'agent_id' => $this->getConfig('agent_id') ?? '',
                'agent_name' => $this->getConfig('agent_name') ?? '',
            ]);
            $gateway->send();
            return [
                'type' => 0,
                'data' => $gateway->getPayUrl()
            ];
        } catch (\Exception $e) {
            Log::error($e);
            throw new ApiException($e->getMessage());
        }
    }

    public function notify($params): array|bool
    {
        if (($params['trade_status'] ?? '') !== 'TRADE_SUCCESS')
            return false;

        $gateway = new Zhiyishou();
        $gateway->setAppId($this->getConfig('app_id'));
        $gateway->setPrivateKey($this->getConfig('private_key'));
        $gateway->setAlipayPublicKey($this->getConfig('public_key'));

        try {
            if (!$gateway->verify($params)) {
                return false;
            }
        } catch (\Exception $e) {
            return false;
        }

        // 签名通过后再核对：通知必须是发给本应用的，且带上实付金额交给上层核对订单金额
        $appId = (string) $this->getConfig('app_id');
        if ($appId === '' || (string) ($params['app_id'] ?? '') !== $appId) {
            return false;
        }
        $amount = self::yuanToCents($params['total_amount'] ?? null);
        if ($amount === null) {
            return false;
        }

        return [
            'trade_no' => $params['out_trade_no'],
            'callback_no' => $params['trade_no'],
            'amount' => $amount,
        ];
    }

    /**
     * 支付宝金额（元，字符串如 "18.88"）转成分；格式不对返回 null。
     */
    public static function yuanToCents($yuan): ?int
    {
        if (!is_string($yuan) && !is_int($yuan) && !is_float($yuan)) {
            return null;
        }
        $yuan = trim((string) $yuan);
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $yuan)) {
            return null;
        }
        return (int) round(((float) $yuan) * 100);
    }

    /**
     * 主动查单：alipay.aipay.trade.precreate 的异步通知不可靠（实测不推），
     * 前端轮询订单状态时顺带查一次支付宝，付了就立刻开通，不用等 cron。
     * 只对“待支付 + 智易收 + 24 小时内”的订单查，查到 TRADE_SUCCESS 即标已支付。
     * 返回 true 表示本次把订单标成了已支付。
     */
    public static function syncOrder($order): bool
    {
        try {
            // 套餐订单和余额充值单都走这里（两者待支付都是 0）
            $isRecharge = $order instanceof \App\Models\RechargeOrder;
            if ((int) $order->status !== \App\Models\Order::STATUS_PENDING)
                return false;
            if (time() - (int) $order->created_at > 86400)
                return false;
            $pay = \App\Models\Payment::where('payment', 'Zhiyishou')->first();
            if (!$pay || (int) $order->payment_id !== (int) $pay->id)
                return false;
            $cfg = is_string($pay->config) ? json_decode($pay->config, true) : $pay->config;
            $gw = new Zhiyishou();
            $gw->setMethod('alipay.trade.query');
            $gw->setAppId($cfg['app_id'] ?? '');
            $gw->setPrivateKey($cfg['private_key'] ?? '');
            $gw->setAlipayPublicKey($cfg['public_key'] ?? '');
            $gw->setBizContent(['out_trade_no' => $order->trade_no]);
            $gw->send();
            $resp = $gw->getResponse();
            if (($resp['trade_status'] ?? '') !== 'TRADE_SUCCESS')
                return false;
            // 核对实付金额，少付不开通
            $paid = self::yuanToCents($resp['total_amount'] ?? null);
            $expected = $isRecharge
                ? \App\Services\RechargeService::isExpectedPaidAmount($order, (int) $paid)
                : \App\Services\OrderService::isExpectedPaidAmount($order, (int) $paid);
            if ($paid === null || !$expected) {
                Log::warning('Zhiyishou syncOrder amount mismatch', ['trade_no' => $order->trade_no, 'paid' => $resp['total_amount'] ?? null]);
                return false;
            }
            $callbackNo = (string) ($resp['trade_no'] ?? '');
            // 同一笔支付宝流水只能入账一次（订单表和充值单表一起查）
            if ($callbackNo !== '' && (
                \App\Models\Order::where('callback_no', $callbackNo)->when(!$isRecharge, fn ($q) => $q->where('id', '!=', $order->id))->exists()
                || \App\Models\RechargeOrder::where('callback_no', $callbackNo)->when($isRecharge, fn ($q) => $q->where('id', '!=', $order->id))->exists()
            )) {
                Log::warning('Zhiyishou syncOrder callback_no reused', ['trade_no' => $order->trade_no]);
                return false;
            }
            if ($isRecharge) {
                return app(\App\Services\RechargeService::class)->markPaid($order, $callbackNo);
            }
            $svc = new \App\Services\OrderService($order);
            if (!$svc->paid($resp['trade_no'] ?? ''))
                return false;
            \App\Services\Plugin\HookManager::call('payment.notify.success', $order);
            return true;
        } catch (\Throwable $e) {
            Log::warning('Zhiyishou syncOrder failed: ' . $e->getMessage());
            return false;
        }
    }
}
