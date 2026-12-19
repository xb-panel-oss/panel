<?php

namespace App\Http\Controllers\V2\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\Plugin\PluginConfigService;
use App\Services\Plugin\PluginManager;
use App\Utils\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function getPaymentMethods()
    {
        $methods = [];

        $pluginMethods = PaymentService::getAllPaymentMethodNames();
        $methods = array_merge($methods, $pluginMethods);

        return $this->success(array_unique($methods));
    }

    public function fetch()
    {
        $payments = Payment::orderBy('sort', 'ASC')->get()->makeVisible('config');
        $methods = $this->getPaymentMethodPluginCodes();
        foreach ($payments as $k => $v) {
            $notifyUrl = url("/api/v1/guest/payment/notify/{$v->payment}/{$v->uuid}");
            if ($v->notify_domain) {
                $parseUrl = parse_url($notifyUrl);
                $notifyUrl = $v->notify_domain . $parseUrl['path'];
            }
            $payments[$k]['notify_url'] = $notifyUrl;
            // 支付配置里的密钥类字段不返回明文，掩码代替
            $config = $v->config ?? [];
            $payments[$k]['config'] = PluginConfigService::maskConfig(
                $methods[$v->payment] ?? '',
                $config
            );
        }
        return $this->success($payments);
    }

    /**
     * 支付方式名到插件代码的映射（EPay -> epay 等），用于确定每行配置里
     * 哪些字段是密钥。插件未初始化或方式已下线时返回空映射，掩码走通用
     * 名称启发式，照样能盖住 key / private_key / api_key 这类字段。
     *
     * @return array<string, string>
     */
    private function getPaymentMethodPluginCodes(): array
    {
        try {
            app(PluginManager::class)->initializeEnabledPlugins();
            $methods = (new PaymentService('temp'))->getAvailablePaymentMethods();
        } catch (\Throwable) {
            return [];
        }
        $map = [];
        foreach ($methods as $method => $info) {
            if (isset($info['plugin_code'])) {
                $map[$method] = $info['plugin_code'];
            }
        }
        return $map;
    }

    public function getPaymentForm(Request $request)
    {
        try {
            $paymentService = new PaymentService($request->input('payment'), $request->input('id'));
            return $this->success(collect($paymentService->form()));
        } catch (\Exception $e) {
            return $this->fail([400, '支付方式不存在或未启用']);
        }
    }

    public function show(Request $request)
    {
        $payment = Payment::find($request->input('id'));
        if (!$payment)
            return $this->fail([400202, '支付方式不存在']);
        $payment->enable = !$payment->enable;
        if (!$payment->save())
            return $this->fail([500, '保存失败']);
        return $this->success(true);
    }

    public function save(Request $request)
    {
        if (!admin_setting('app_url')) {
            return $this->fail([400, '请在站点配置中配置站点地址']);
        }
        $params = $request->validate([
            'name' => 'required',
            'icon' => 'nullable',
            'payment' => 'required',
            'config' => 'required',
            'notify_domain' => 'nullable|url',
            'handling_fee_fixed' => 'nullable|integer',
            'handling_fee_percent' => 'nullable|numeric|between:0,100'
        ], [
            'name.required' => '显示名称不能为空',
            'payment.required' => '网关参数不能为空',
            'config.required' => '配置参数不能为空',
            'notify_domain.url' => '自定义通知域名格式有误',
            'handling_fee_fixed.integer' => '固定手续费格式有误',
            'handling_fee_percent.between' => '百分比手续费范围须在0-100之间'
        ]);
        if ($request->input('id')) {
            $payment = Payment::find($request->input('id'));
            if (!$payment)
                return $this->fail([400202, '支付方式不存在']);
            try {
                // 密钥类字段发回掩码/空值或未提交时保持原值，绝不把掩码存成真密钥
                $params['config'] = PluginConfigService::mergeSecretsForSave(
                    $this->getPaymentMethodPluginCodes()[$params['payment']] ?? '',
                    $params['config'],
                    $payment->config ?? []
                );
                $payment->update($params);
            } catch (\Exception $e) {
                Log::error($e);
                return $this->fail([500, '保存失败']);
            }
            return $this->success(true);
        }
        // 新建：库里没有原值可保持，发回的掩码不能落库，置空
        $params['config'] = PluginConfigService::mergeSecretsForSave(
            $this->getPaymentMethodPluginCodes()[$params['payment']] ?? '',
            $params['config'],
            []
        );
        $params['uuid'] = Helper::randomChar(8);
        if (!Payment::create($params)) {
            return $this->fail([500, '保存失败']);
        }
        return $this->success(true);
    }

    public function drop(Request $request)
    {
        $payment = Payment::find($request->input('id'));
        if (!$payment)
            return $this->fail([400202, '支付方式不存在']);
        return $this->success($payment->delete());
    }


    public function sort(Request $request)
    {
        $request->validate([
            'ids' => 'required|array'
        ], [
            'ids.required' => '参数有误',
            'ids.array' => '参数有误'
        ]);
        try {
            DB::beginTransaction();
            foreach ($request->input('ids') as $k => $v) {
                if (!Payment::find($v)->update(['sort' => $k + 1])) {
                    throw new \Exception();
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->fail([500, '保存失败']);
        }

        return $this->success(true);
    }
}
