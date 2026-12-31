<?php
return [
    'sso_secret' => env('XINGYU_SSO_SECRET'),
    'ai_url' => env('XINGYU_AI_URL', 'https://ai.xingyu350.com'),
    // 星屿 API（sub2api）互通：独立密钥，与上面的星屿AI 密钥隔离
    'api_sso_secret' => env('XINGYU_API_SSO_SECRET'),
    'api_url' => env('XINGYU_API_URL', 'https://api.xingyu350.com'),
    // 第二期同邮箱同密码：内部验证接口独立密钥，与 SSO 票据密钥再隔离
    'api_password_verify_secret' => env('XINGYU_API_PASSWORD_VERIFY_SECRET'),
    // 允许调用内部验证接口的来源 IP（逗号分隔）：台湾机 sub2api 出口 + yoomiao 备用出口
    'api_bridge_ips' => env('XINGYU_API_BRIDGE_IPS', '82.152.90.210,8.218.76.170'),
];
