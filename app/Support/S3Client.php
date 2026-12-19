<?php

namespace App\Support;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 极简 S3 兼容客户端（AWS S3、Cloudflare R2、MinIO、腾讯云 COS 等），只做上传、删除和连通性检查。
 * 使用路径风格 URL（{endpoint}/{bucket}/{key}）和 AWS Signature V4，免得为备份引入整个 AWS SDK。
 */
class S3Client
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $region,
        private readonly string $bucket,
        private readonly string $accessKey,
        private readonly string $secretKey,
    ) {
    }

    public function put(string $key, string $file): void
    {
        $hash = hash_file('sha256', $file);
        $headers = $this->sign('PUT', $key, $hash, ['content-type' => 'application/gzip']);
        $res = Http::timeout(600)->withHeaders($headers)
            ->withBody(Utils::streamFor(fopen($file, 'r')), 'application/gzip')
            ->put($this->url($key));
        if (!$res->successful()) {
            throw new RuntimeException('上传失败（HTTP ' . $res->status() . '）：' . $this->errorText($res->body()));
        }
    }

    public function delete(string $key): void
    {
        $headers = $this->sign('DELETE', $key, hash('sha256', ''));
        $res = Http::timeout(30)->withHeaders($headers)->delete($this->url($key));
        if (!$res->successful() && $res->status() !== 404) {
            throw new RuntimeException('删除失败（HTTP ' . $res->status() . '）：' . $this->errorText($res->body()));
        }
    }

    /** 上传一个小文件再删掉，用来检查配置 */
    public function check(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xb');
        file_put_contents($tmp, 'xboard backup check ' . date('c'));
        $key = '.xboard-check-' . bin2hex(random_bytes(4));
        try {
            $this->put($key, $tmp);
            $this->delete($key);
        } finally {
            @unlink($tmp);
        }
    }

    private function url(string $key): string
    {
        return rtrim($this->endpoint, '/') . $this->path($key);
    }

    private function path(string $key): string
    {
        $segments = array_map('rawurlencode', explode('/', $this->bucket . '/' . ltrim($key, '/')));
        return '/' . implode('/', $segments);
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function sign(string $method, string $key, string $payloadHash, array $extra = [], ?string $amzDate = null): array
    {
        $host = (string) parse_url($this->endpoint, PHP_URL_HOST);
        $port = parse_url($this->endpoint, PHP_URL_PORT);
        if ($port) {
            $host .= ':' . $port;
        }
        $amzDate ??= gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $headers = array_merge($extra, [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ]);
        ksort($headers);
        $canonicalHeaders = '';
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= strtolower($k) . ':' . trim($v) . "\n";
        }
        $signedHeaders = implode(';', array_keys($headers));
        $canonical = implode("\n", [$method, $this->path($key), '', $canonicalHeaders, $signedHeaders, $payloadHash]);
        $scope = "{$date}/{$this->region}/s3/aws4_request";
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $amzDate, $scope, hash('sha256', $canonical)]);
        $k = hash_hmac('sha256', $date, 'AWS4' . $this->secretKey, true);
        $k = hash_hmac('sha256', $this->region, $k, true);
        $k = hash_hmac('sha256', 's3', $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        $signature = hash_hmac('sha256', $toSign, $k);
        unset($headers['host']);
        $headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
        return $headers;
    }

    private function errorText(string $body): string
    {
        if (preg_match('#<Code>(.*?)</Code>.*?(?:<Message>(.*?)</Message>)?#s', $body, $m)) {
            return trim($m[1] . ' ' . ($m[2] ?? ''));
        }
        return mb_substr(trim(strip_tags($body)), 0, 200) ?: '无返回内容';
    }
}
