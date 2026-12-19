<?php

namespace App\Console\Commands;

use App\Services\MailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

class TestMailFailover extends Command
{
/**
* The name and signature of the console command.
*
* @var string
*/
protected $signature = 'mail:test-failover {--to= : 收件人邮箱（必填）} {--primary : 只测主通道}';

/**
* The console command description.
*
* @var string
*/
protected $description = '发信切换验证：默认模拟主通道故障，验证自动切到 Mailjet；--primary 只测主通道';

/**
* Execute the console command.
*/
public function handle(): int
{
$to = (string) $this->option('to');
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
$this->error('请用 --to=邮箱 指定收件人');
return 1;
}

if (!MailService::mailjetConfigured()) {
$this->error('Mailjet 备用通道未配置（MAILJET_API_KEY / MAILJET_SECRET_KEY 为空），无法测试切换。');
return 1;
}

if ($this->option('primary')) {
$subject = '星屿StarLink 主通道发信验证';
} else {
// 把主通道指向一个必定拒绝连接的地址，模拟 Resend 故障；
// 随后走正常 sendEmail，主通道失败后应自动切到 Mailjet。
// 本命令是独立进程，改动随进程退出失效，不影响 Octane worker。
Config::set('mail.host', '127.0.0.1');
Config::set('mail.port', 1);
Mail::purge();
$subject = '星屿StarLink 备用通道（Mailjet）发信验证';
}

$log = MailService::sendEmail([
'email' => $to,
'subject' => $subject,
'template_name' => 'verify',
'template_value' => [
'name' => '星屿StarLink',
'code' => '000000',
'url' => 'https://store.sp1128.top',
],
]);

$channel = $log['channel']?? 'unknown';
$this->info('channel: '. $channel);
$this->info('error: '. ($log['error']?? 'none'));

$expected = $this->option('primary')? 'resend': 'mailjet';
if ($channel === $expected && empty($log['error'])) {
$this->info('OK: sent via '. $channel. '.');
return 0;
}
$this->error('FAIL: expected channel '. $expected. ', got '. $channel. '.');
return 1;
}
}
