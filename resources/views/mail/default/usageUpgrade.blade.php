<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>流量升级推荐</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f4f5;padding:40px 20px;">
<tr><td align="center">
<table width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;">
    <!-- Logo -->
    <tr><td style="padding-bottom:24px;text-align:center;">
        <span style="font-size:20px;font-weight:700;color:#18181b;">{{$name}}</span>
    </td></tr>
    <!-- Card -->
    <tr><td style="background:#ffffff;border-radius:12px;border:1px solid #e4e4e7;padding:40px;">
        <table width="100%" cellpadding="0" cellspacing="0">
            <tr><td style="font-size:22px;font-weight:700;color:#18181b;padding-bottom:8px;">本月流量已用 {{$used_percent}}%</td></tr>
            <tr><td style="font-size:15px;color:#52525b;line-height:1.7;padding-bottom:20px;">您的「{{$plan_name}}」本期流量快用完了。升级到更大流量的套餐，补上差价就能马上用，剩余时长不变。</td></tr>
            <tr><td style="padding-bottom:20px;">
                <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;border-radius:10px;">
                    <tr><td style="padding:18px 20px 4px;font-size:13px;color:#71717a;">推荐升级 · {{$period_name}}</td></tr>
                    <tr><td style="padding:0 20px 6px;font-size:22px;font-weight:700;color:#18181b;">{{$target_plan_name}}<span style="font-size:14px;font-weight:500;color:#71717a;"> · {{$target_transfer}}</span></td></tr>
                    <tr><td style="padding:0 20px 18px;font-size:13px;color:#71717a;line-height:1.7;">原价 {{$target_price}}，现在升级只需补 <strong style="color:#18181b;font-size:15px;">{{$pay_amount}}</strong>@if(!empty($surplus_text))<br>{{$surplus_text}}@endif</td></tr>
                </table>
            </td></tr>
@if(!empty($coupon_code))
            <tr><td style="padding-bottom:20px;">
                <table width="100%" cellpadding="0" cellspacing="0" style="border:1px dashed #d4d4d8;border-radius:10px;">
                    <tr><td style="padding:14px 20px 2px;font-size:13px;color:#71717a;">升级优惠码 · {{$coupon_desc}}（上面的金额已按此码计算）</td></tr>
                    <tr><td style="padding:0 20px 4px;font-size:22px;font-weight:700;letter-spacing:2px;color:#18181b;font-family:Menlo,Consolas,monospace;">{{$coupon_code}}</td></tr>
                    <tr><td style="padding:0 20px 14px;font-size:13px;color:#71717a;">有效期至 {{$coupon_expire}}，下单时填入即可</td></tr>
                </table>
            </td></tr>
@endif
            <tr><td style="font-size:13px;color:#a1a1aa;line-height:1.7;padding-bottom:28px;">实际金额以下单页为准。不想再收到这类邮件，可在「我的 → 通知」里关闭「流量耗尽邮件提醒」。</td></tr>
            <tr><td style="font-size:13px;color:#52525b;line-height:1.8;padding:20px 0;">商城可用地址（任一可打开）：<br><a href="https://starlink350.com">https://starlink350.com</a>（入口）<br><a href="https://xingyu350.com">https://xingyu350.com</a><br><a href="https://xk7m9q2p.dpdns.org">https://xk7m9q2p.dpdns.org</a><br><a href="https://k7x9p2m4.cc.cd">https://k7x9p2m4.cc.cd</a><br><a href="https://r4v8n3z6.ccwu.cc">https://r4v8n3z6.ccwu.cc</a><br><a href="https://store.sp1128.top">https://store.sp1128.top</a><br>地址检测：<a href="https://go.starlink350.com">https://go.starlink350.com</a></td></tr>
            <tr><td align="center">
                <a href="{{$url}}/#/plan" style="display:inline-block;background:#18181b;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;padding:12px 28px;border-radius:8px;">去升级</a>
            </td></tr>
        </table>
    </td></tr>
    <!-- Footer -->
    <tr><td style="padding-top:24px;text-align:center;">
        <a href="{{$url}}" style="font-size:13px;color:#a1a1aa;text-decoration:none;">{{$url}}</a>
        <p style="font-size:12px;color:#d4d4d8;margin:8px 0 0;">此邮件由系统自动发送，请勿直接回复。</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
