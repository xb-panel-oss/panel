<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_V2BOARD_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mailjet 备用发信通道
    |--------------------------------------------------------------------------
    |
    | 主发信通道（Resend SMTP，见 .env MAIL_HOST）失败时，MailService 自动
    | 切换到 Mailjet SMTP（in-v3.mailjet.com:587）。凭证放这里，不放
    | config/mail.php，避免随 mail 配置写进 v2_mail_log。
    | 注意：Mailjet 免费版目前临时限制 50 封/小时。
    |
    */

    'mailjet' => [
        'key' => env('MAILJET_API_KEY'),
        'secret' => env('MAILJET_SECRET_KEY'),
    ],

];
