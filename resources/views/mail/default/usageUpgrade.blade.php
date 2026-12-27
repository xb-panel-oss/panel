<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>流量升级推荐</title>
</head>
<body style="margin:0;padding:0;background-color:#edf0f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',Arial,sans-serif;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">本月流量快用完了，补差价即可升级。</div>
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#edf0f5;padding:36px 16px 40px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">
<tr><td style="padding:0 4px 18px;">
<table width="100%" cellpadding="0" cellspacing="0"><tr>
<td><table cellpadding="0" cellspacing="0"><tr>
<td><img src="https://xingyu350.com/brand/logo-blue-128.png" width="44" height="44" alt="星屿" style="display:block;border-radius:11px;background:#0040dd;color:#fff;font-size:12px;text-align:center;line-height:44px;"></td>
<td style="padding-left:12px;font-size:19px;font-weight:800;color:#0f1e46;">{{$name}}<span style="color:#c9a227;">.</span></td>
</tr></table></td>
<td align="right"><span style="display:inline-block;background:#fff4d6;color:#92600a;font-size:12px;font-weight:700;border-radius:999px;padding:5px 12px;">用量提醒</span></td>
</tr></table></td></tr>
<tr><td style="background:#ffffff;border:1px solid #e2e8f0;border-radius:18px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr><td style="font-size:0;line-height:0;"><table width="100%" cellpadding="0" cellspacing="0"><tr>
<td width="72%" height="5" style="background:#0040dd;border-radius:18px 0 0 0;font-size:0;">&nbsp;</td>
<td width="28%" height="5" style="background:#c9a227;border-radius:0 18px 0 0;font-size:0;">&nbsp;</td>
</tr></table></td></tr>
<tr><td style="padding:32px 28px 28px;">
<table width="100%" cellpadding="0" cellspacing="0">
<tr><td style="font-size:24px;font-weight:800;color:#101828;line-height:1.35;padding-bottom:12px;">本月流量已用 {{$used_percent}}%</td></tr>
<tr><td style="font-size:15px;color:#475467;line-height:1.75;padding-bottom:18px;">您的「{{$plan_name}}」本期流量快用完了。升级到更大流量的套餐，补上差价就能马上用，剩余时长不变。</td></tr><tr><td style="padding:6px 0 22px;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8fc;border:1px solid #e4e9f2;border-radius:14px;">
<tr><td align="center" style="padding:18px 20px 2px;font-size:13px;color:#667085;">推荐升级 · {{$period_name}}</td></tr>
<tr><td align="center" style="padding:2px 20px 4px;font-size:22px;font-weight:800;color:#101828;">{{$target_plan_name}}<span style="font-size:14px;font-weight:500;color:#667085;"> · {{$target_transfer}}</span></td></tr>
<tr><td align="center" style="padding:0 20px 18px;font-size:13px;color:#667085;line-height:1.7;">原价 {{$target_price}}，现在升级只需补 <strong style="color:#0040dd;font-size:17px;">{{$pay_amount}}</strong>@if(!empty($surplus_text))<br>{{$surplus_text}}@endif</td></tr>
</table></td></tr>
@if(!empty($coupon_code))<tr><td style="padding:6px 0 22px;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#fdf8ec;border:1px dashed #d9b64a;border-radius:14px;">
<tr><td align="center" style="padding:18px 20px 2px;font-size:13px;color:#92600a;">升级优惠码 · {{$coupon_desc}}</td></tr>
<tr><td align="center" style="padding:2px 20px 4px;font-size:30px;font-weight:800;letter-spacing:3px;color:#101828;font-family:Menlo,Consolas,'Courier New',monospace;">{{$coupon_code}}</td></tr>
<tr><td align="center" style="padding:0 20px 18px;font-size:13px;color:#92600a;line-height:1.7;">上面的金额已按此码计算 · 有效期至 {{$coupon_expire}}，下单时填入即可</td></tr>
</table></td></tr>@endif
<tr><td align="center" style="padding:4px 0 2px;">
<table cellpadding="0" cellspacing="0"><tr><td style="background:#0040dd;border-radius:12px;border-bottom:3px solid #002a8f;">
<a href="{{$url}}/#/plan" style="display:inline-block;padding:14px 44px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;">去升级</a>
</td></tr></table></td></tr><tr><td align="center" style="font-size:13px;color:#98a2b3;line-height:1.7;padding-top:14px;">实际金额以下单页为准。不想再收到这类邮件，可在「我的 → 通知」里关闭「流量耗尽邮件提醒」。</td></tr>
<tr><td style="padding-top:30px;">
<table width="100%" cellpadding="0" cellspacing="0"><tr>
<td style="border-top:1px solid #eaecf0;font-size:0;line-height:0;">&nbsp;</td></tr></table></td></tr>
<tr><td style="padding:20px 0 8px;font-size:13px;font-weight:700;color:#101828;">商城地址 <span style="font-weight:400;color:#98a2b3;">· 任一可打开，收藏备用</span></td></tr>
<tr><td><table width="100%" cellpadding="0" cellspacing="0" style="margin:0 -4px;"><tr><td width="50%" style="padding:4px;"><a href="https://starlink350.com" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">starlink350.com<span style="display:inline-block;background:#c9a227;color:#fff;font-size:11px;font-weight:700;border-radius:6px;padding:1px 6px;margin-left:6px;vertical-align:1px;">入口</span></a></td><td width="50%" style="padding:4px;"><a href="https://xingyu350.com" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">xingyu350.com</a></td></tr><tr><td width="50%" style="padding:4px;"><a href="https://xk7m9q2p.dpdns.org" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">xk7m9q2p.dpdns.org</a></td><td width="50%" style="padding:4px;"><a href="https://k7x9p2m4.cc.cd" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">k7x9p2m4.cc.cd</a></td></tr><tr><td width="50%" style="padding:4px;"><a href="https://r4v8n3z6.ccwu.cc" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">r4v8n3z6.ccwu.cc</a></td><td width="50%" style="padding:4px;"><a href="https://store.sp1128.top" style="display:block;background:#f6f8fc;border:1px solid #e4e9f2;border-radius:10px;padding:10px 8px;font-size:12px;letter-spacing:-0.2px;font-weight:600;color:#175cd3;text-decoration:none;word-break:break-all;">store.sp1128.top</a></td></tr></table></td></tr>
<tr><td align="center" style="padding-top:14px;font-size:13px;color:#667085;">某个地址打不开？先到 <a href="https://go.starlink350.com" style="color:#175cd3;font-weight:600;text-decoration:none;">go.starlink350.com</a> 检测哪个可用</td></tr>
</table></td></tr>
</table></td></tr>
<tr><td align="center" style="padding-top:22px;font-size:12px;color:#98a2b3;line-height:1.8;">
<a href="{{$url}}" style="color:#667085;text-decoration:none;font-weight:600;">{{$url}}</a><br>
此邮件由系统自动发送，请勿直接回复 · 如遇问题请点商城右下角联系客服或提交工单
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
