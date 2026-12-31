<?php
return [
    'sso_secret' => env('XINGYU_SSO_SECRET'),
    'ai_url' => env('XINGYU_AI_URL', 'https://ai.xingyu350.com'),
    // 星屿 API（sub2api）互通：独立密钥，与上面的星屿AI 密钥隔离
    'api_sso_secret' => env('XINGYU_API_SSO_SECRET'),
    'api_url' => env('XINGYU_API_URL', 'https://api.xingyu350.com'),
];
