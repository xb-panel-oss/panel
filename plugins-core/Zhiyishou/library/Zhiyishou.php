<?php
namespace Plugin\Zhiyishou\library;

use Illuminate\Support\Facades\Http;

class Zhiyishou
{
    private $appId;
    private $privateKey;
    private $alipayPublicKey;
    private $signType = 'RSA2';
    public $bizContent;
    public $method;
    public $notifyUrl;
    public $returnUrl;
    public $response;

    public function __construct()
    {
    }

    public function verify($data): bool
    {
        if (is_string($data)) {
            parse_str($data, $data);
        }
        $sign = $data['sign'] ?? '';
        if ($sign === '')
            return false;
        unset($data['sign']);
        unset($data['sign_type']);
        ksort($data);
        $data = $this->buildQuery($data);
        $res = "-----BEGIN PUBLIC KEY-----\n" .
            wordwrap($this->alipayPublicKey, 64, "\n", true) .
            "\n-----END PUBLIC KEY-----";
        if ("RSA2" == $this->signType) {
            $result = (openssl_verify($data, base64_decode($sign), $res, OPENSSL_ALGO_SHA256) === 1);
        } else {
            $result = (openssl_verify($data, base64_decode($sign), $res) === 1);
        }
        openssl_free_key(openssl_get_publickey($res));
        return $result;
    }

    public function setBizContent($bizContent = [])
    {
        $this->bizContent = json_encode($bizContent);
    }

    public function setMethod($method)
    {
        $this->method = $method;
    }

    public function setAppId($appId)
    {
        $this->appId = $appId;
    }

    public function setPrivateKey($privateKey)
    {
        $this->privateKey = $privateKey;
    }

    public function setAlipayPublicKey($alipayPublicKey)
    {
        $this->alipayPublicKey = $alipayPublicKey;
    }

    public function setNotifyUrl($url)
    {
        $this->notifyUrl = $url;
    }

    public function setReturnUrl($url)
    {
        $this->returnUrl = $url;
    }

    /**
     * 电脑网站支付（page.pay）：不调网关取 JSON，直接返回带签名的网关 URL，
     * 用户打开后进入支付宝收银台扫码付款。
     */
    public function getPagePayUrl(): string
    {
        $params = $this->buildParam();
        return 'https://openapi.alipay.com/gateway.do?' . http_build_query($params);
    }

    public function send()
    {
        // 短超时：查单在用户请求里同步执行，支付宝慢时不能长时间占住 worker
        $response = Http::connectTimeout(3)->timeout(5)->get('https://openapi.alipay.com/gateway.do', $this->buildParam())->json();
        $resKey = str_replace('.', '_', $this->method) . '_response';
        if (!isset($response[$resKey]))
            throw new \Exception('从支付宝请求失败');
        $response = $response[$resKey];
        if ($response['msg'] !== 'Success')
            throw new \Exception($response['sub_msg']);
        $this->response = $response;
    }

    public function getQrCodeUrl()
    {
        $response = $this->response;
        if (!isset($response['qr_code']))
            throw new \Exception('获取付款二维码失败');
        return $response['qr_code'];
    }

    /**
     * 智能体收款单（alipay.aipay.trade.precreate）返回的是 pay_url（alipays:// 深链）
     * 与 pic_url（二维码图片地址）。前端把 type 0 的 data 编成二维码展示，
     * 扫码后直接唤起支付宝 App 付款，所以返回 pay_url。
     */
    public function getPayUrl()
    {
        $response = $this->response;
        if (!isset($response['pay_url']))
            throw new \Exception('获取付款链接失败');
        return $response['pay_url'];
    }

    public function getResponse()
    {
        return $this->response;
    }

    public function buildParam(): array
    {
        $params = [
            'app_id' => $this->appId,
            'method' => $this->method,
            'charset' => 'UTF-8',
            'sign_type' => $this->signType,
            'timestamp' => date('Y-m-d H:i:s'),
            'biz_content' => $this->bizContent,
            'version' => '1.0',
            '_input_charset' => 'UTF-8'
        ];
        if ($this->notifyUrl)
            $params['notify_url'] = $this->notifyUrl;
        if ($this->returnUrl)
            $params['return_url'] = $this->returnUrl;
        ksort($params);
        $params['sign'] = $this->buildSign($this->buildQuery($params));
        return $params;
    }

    public function buildQuery($query)
    {
        if (!$query) {
            throw new \Exception('参数构造错误');
        }
        //将要 参数 排序
        ksort($query);

        //重新组装参数
        $params = array();
        foreach ($query as $key => $value) {
            $params[] = $key . '=' . $value;
        }
        $data = implode('&', $params);
        return $data;
    }

    private function buildSign(string $signData): string
    {
        $privateKey = $this->privateKey;
        $p_key = array();
        //如果私钥是 1行
        if (!stripos($privateKey, "\n")) {
            $i = 0;
            while ($key_str = substr($privateKey, $i * 64, 64)) {
                $p_key[] = $key_str;
                $i++;
            }
        }
        $body = implode("\n", $p_key);
        // 优先按 PKCS#8 解析（支付宝密钥生成器默认输出 PKCS#8），失败再试 PKCS#1
        $privateId = openssl_pkey_get_private("-----BEGIN PRIVATE KEY-----\n" . $body . "\n-----END PRIVATE KEY-----", '');
        if ($privateId === false) {
            $privateId = openssl_pkey_get_private("-----BEGIN RSA PRIVATE KEY-----\n" . $body . "\n-----END RSA PRIVATE KEY-----", '');
        }
        if ($privateId === false) {
            throw new \Exception('应用私钥格式错误，无法解析');
        }

        // 签名
        $signature = '';

        if ("RSA2" == $this->signType) {

            openssl_sign($signData, $signature, $privateId, OPENSSL_ALGO_SHA256);
        } else {

            openssl_sign($signData, $signature, $privateId, OPENSSL_ALGO_SHA1);
        }

        openssl_free_key($privateId);

        //加密后的内容通常含有特殊字符，需要编码转换下
        $signature = base64_encode($signature);
        return $signature;
    }
}
