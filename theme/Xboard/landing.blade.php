@php
  // 节点、地区、返佣等事实由 App\Support\LandingFacts 实时提供；旧缓存视图或其他入口没传时按「无数据」处理，只显示通用文案
  $lf = $landing ?? [];
  $lfNodeCount = (int) ($lf['node_count'] ?? 0);
  $lfRegions = $lf['regions'] ?? [];
  $lfResCount = (int) ($lf['residential_count'] ?? 0);
  $lfResRegions = $lf['residential_regions'] ?? [];
  $lfRegionNames = implode('、', array_column($lfRegions, 'name'));
  $lfResNames = implode('、', array_column($lfResRegions, 'name'));
  $lfRate = (int) ($lf['commission_rate'] ?? 0);
  $lfWithdraw = (bool) ($lf['withdraw_enabled'] ?? false);
  $lfMethods = implode(' / ', $lf['withdraw_methods'] ?? []);
  $lfWithdrawText = $lfWithdraw ? '，满 ¥' . ($lf['withdraw_limit'] ?? '') . ' 也可申请提现' . ($lfMethods !== '' ? '（' . $lfMethods . '）' : '') : '';
  // 没有节点数据时不判断有没有住宅 IP，只写通用说法
  $lfIpKinds = $lfResCount > 0 ? '住宅 IP · 机房 IP 节点' : ($lfNodeCount > 0 ? '机房 IP 节点' : '节点订阅');
  $lfCommissionText = $lfRate > 0 ? '，好友下单即得 ' . $lfRate . '% 返佣。返佣可直接划转到余额使用' . $lfWithdrawText : '';
  // 用户规模（App\Services\CapacityService::publicStatus）：人数没到公开阈值时没有具体数字，只说名额充足
  $lfCap = is_array($lf['capacity'] ?? null) ? $lf['capacity'] : ['enable' => false];
  $lfCapOn = !empty($lfCap['enable']);
  $lfCapFull = $lfCapOn && !empty($lfCap['full']);
  $lfCapLimit = (int) ($lfCap['limit'] ?? 0);
  $lfCapNums = $lfCapOn && !empty($lfCap['show_numbers']);
  $lfCapTotal = (int) ($lfCap['total'] ?? 0);
  $lfCapPct = $lfCapNums && $lfCapLimit > 0 ? min(100, round($lfCapTotal / $lfCapLimit * 100, 1)) : 0;
  $rawPalette = (string) ($theme_config['theme_color'] ?? 'tech_blue');
  $slPalette = match ($rawPalette) {
    'obsidian', 'black' => 'obsidian',
    'warm_ivory' => 'warm_ivory',
    default => 'tech_blue',
  };
@endphp
<!doctype html>
<html lang="zh-CN" data-sl-palette="{{$slPalette}}">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover" />
  <link rel="icon" href="/favicon.ico" sizes="any" />
  <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32.png" />
  <link rel="apple-touch-icon" href="/brand/apple-touch-icon.png" />
  <link rel="stylesheet" href="/brand/brand.css?v={{ urlencode($version ?? '') }}" />
  <meta name="description" content="{{$title}}：{{$lfIpKinds}}{{ $lfRegionNames !== '' ? '，当前节点地区：' . $lfRegionNames : '' }}。日常使用常用 AI 工具，具体可用节点以控制台实时列表为准。" />
  <title>{{$title}} - {{$lfIpKinds}}</title>
  <style>
    /* 星屿 StarLink · 访客落地页（三套后台可切换配色：清爽科技蓝 / 深黑极客 / 暖白轻奢） */
    :where(#sl-landing,#sl-landing *){box-sizing:border-box;margin:0;padding:0}

    /* 1. 清爽科技蓝（默认） */
    body.sl-landing-page{
      --bg:#f4f7fa;--bg-sub:#eaf0f6;--surface:#ffffff;--surface-2:#f7f9fc;--surface-hover:#edf2f7;
      --fill:rgba(15,36,56,.07);--fill-2:rgba(15,36,56,.045);--line:rgba(15,36,56,.09);--line-strong:rgba(15,36,56,.16);
      --text:#0f1b2a;--muted:#4e6075;--faint:#7d8ea3;
      --accent:#1d5fd6;--accent-hover:#174fb8;--accent-soft:rgba(29,95,214,.09);--accent-fg:#ffffff;
      --btn-bg:linear-gradient(180deg,#256be8 0%,#1a56c4 100%);--btn-bg-hover:linear-gradient(180deg,#2d74f2 0%,#1e5ed2 100%);
      --hero-card:linear-gradient(155deg,#153b6b 0%,#0d2749 68%,#0a1e38 100%);
      --hero-accent:#6cb2ff;--hero-gold:#ebc474;
      --gold:#a86f18;--gold-soft:#fdf5e6;--gold-line:rgba(168,111,24,.28);
      --ok:#16804d;--ok-soft:#e8f6ee;
      --nav-bg:rgba(244,247,250,.88);
      --shadow:0 2px 6px rgba(15,36,56,.04),0 10px 24px -10px rgba(15,36,56,.08),0 0 0 1px var(--line);
      --shadow-lg:0 18px 42px -12px rgba(13,39,73,.34),inset 0 1px 0 rgba(255,255,255,.15);
      margin:0;background:var(--bg);color:var(--text);
      font-family:-apple-system,BlinkMacSystemFont,"SF Pro Display","SF Pro Text","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif;
      line-height:1.58;-webkit-font-smoothing:antialiased;
    }
    html.dark body.sl-landing-page{
      --bg:#0c1118;--bg-sub:#111822;--surface:#151e2a;--surface-2:#1a2534;--surface-hover:#202d3f;
      --fill:rgba(255,255,255,.09);--fill-2:rgba(255,255,255,.05);--line:rgba(255,255,255,.085);--line-strong:rgba(255,255,255,.16);
      --text:#f0f4f8;--muted:#9fb0c4;--faint:#6b7e94;
      --accent:#4c9aff;--accent-hover:#6babff;--accent-soft:rgba(76,154,255,.14);--accent-fg:#091524;
      --btn-bg:linear-gradient(180deg,#529eff 0%,#3584ee 100%);--btn-bg-hover:linear-gradient(180deg,#64a9ff 0%,#428ff4 100%);
      --hero-card:linear-gradient(155deg,#183559 0%,#10243d 68%,#0c1b2e 100%);
      --hero-accent:#74b9ff;--hero-gold:#f0c97a;
      --gold:#e0af58;--gold-soft:rgba(224,175,88,.12);--gold-line:rgba(224,175,88,.3);
      --ok:#3fd08b;--ok-soft:rgba(63,208,139,.13);
      --nav-bg:rgba(12,17,24,.86);
      --shadow:0 8px 24px -8px rgba(0,0,0,.48),inset 0 1px 0 rgba(255,255,255,.05),0 0 0 1px var(--line);
      --shadow-lg:0 22px 48px -12px rgba(0,0,0,.7),inset 0 1px 0 rgba(255,255,255,.1),0 0 0 1px rgba(116,185,255,.22);
    }

    /* 2. 深黑极客 */
    html[data-sl-palette="obsidian"] body.sl-landing-page{
      --bg:#f3f4f6;--bg-sub:#e8eaee;--surface:#ffffff;--surface-2:#f7f8fa;--surface-hover:#eef0f3;
      --fill:rgba(17,20,24,.07);--fill-2:rgba(17,20,24,.045);--line:rgba(17,20,24,.095);--line-strong:rgba(17,20,24,.18);
      --text:#111317;--muted:#525866;--faint:#858d9c;
      --accent:#14171c;--accent-hover:#262b33;--accent-fg:#f7f8fa;
      --accent-soft:rgba(17,20,24,.08);
      --btn-bg:linear-gradient(180deg,#23272f 0%,#13161b 100%);--btn-bg-hover:linear-gradient(180deg,#2d323c 0%,#1b1f26 100%);
      --hero-card:linear-gradient(155deg,#1f232a 0%,#121519 68%,#0c0e11 100%);
      --hero-accent:#34d399;--hero-gold:#e6ba65;
      --gold:#9f6b17;--gold-soft:#faf3e4;--gold-line:rgba(159,107,23,.28);
      --ok:#0d8a5e;--ok-soft:#e7f7f1;
      --nav-bg:rgba(243,244,246,.88);
    }
    html.dark[data-sl-palette="obsidian"] body.sl-landing-page{
      --bg:#090b0d;--bg-sub:#101316;--surface:#14171c;--surface-2:#1a1e24;--surface-hover:#21262e;
      --fill:rgba(255,255,255,.09);--fill-2:rgba(255,255,255,.05);--line:rgba(255,255,255,.09);--line-strong:rgba(255,255,255,.17);
      --text:#f3f4f6;--muted:#9aa1ae;--faint:#68707e;
      --accent:#f3f4f6;--accent-hover:#ffffff;--accent-fg:#0c0e11;
      --accent-soft:rgba(243,244,246,.12);
      --btn-bg:linear-gradient(180deg,#f7f8fa 0%,#e2e5ea 100%);--btn-bg-hover:linear-gradient(180deg,#ffffff 0%,#eceef2 100%);
      --hero-card:linear-gradient(155deg,#1d2128 0%,#13161b 68%,#0d0f13 100%);
      --hero-accent:#34d399;--hero-gold:#eab960;
      --gold:#e2b25a;--gold-soft:rgba(226,178,90,.12);--gold-line:rgba(226,178,90,.3);
      --ok:#34d399;--ok-soft:rgba(52,211,153,.13);
      --nav-bg:rgba(9,11,13,.88);
    }

    /* 3. 暖白轻奢 */
    html[data-sl-palette="warm_ivory"] body.sl-landing-page{
      --bg:#f6f3ec;--bg-sub:#ece6da;--surface:#fffdf9;--surface-2:#f9f6ef;--surface-hover:#f1ebe0;
      --fill:rgba(42,35,28,.07);--fill-2:rgba(42,35,28,.045);--line:rgba(42,35,28,.1);--line-strong:rgba(42,35,28,.18);
      --text:#221d18;--muted:#655b50;--faint:#94887a;
      --accent:#9c6e26;--accent-hover:#855b1c;--accent-fg:#fffdf9;
      --accent-soft:rgba(156,110,38,.1);
      --btn-bg:linear-gradient(180deg,#342c24 0%,#231d17 100%);--btn-bg-hover:linear-gradient(180deg,#42382e 0%,#2d261f 100%);
      --hero-card:linear-gradient(155deg,#302720 0%,#211a15 68%,#18130f 100%);
      --hero-accent:#e6bd72;--hero-gold:#e6bd72;
      --gold:#9c6e26;--gold-soft:#faf2e2;--gold-line:rgba(156,110,38,.3);
      --ok:#2b7a52;--ok-soft:#ebf5ef;
      --nav-bg:rgba(246,243,236,.9);
    }
    html.dark[data-sl-palette="warm_ivory"] body.sl-landing-page{
      --bg:#12100e;--bg-sub:#181512;--surface:#1d1915;--surface-2:#24201b;--surface-hover:#2c2721;
      --fill:rgba(246,240,228,.09);--fill-2:rgba(246,240,228,.05);--line:rgba(246,240,228,.09);--line-strong:rgba(246,240,228,.17);
      --text:#f5f0e6;--muted:#afa495;--faint:#7d7366;
      --accent:#dbb061;--accent-hover:#e8c179;--accent-fg:#1a1510;
      --accent-soft:rgba(219,176,97,.14);
      --btn-bg:linear-gradient(180deg,#e0b565 0%,#c49442 100%);--btn-bg-hover:linear-gradient(180deg,#e8c076 0%,#ce9e4c 100%);
      --hero-card:linear-gradient(155deg,#2d241c 0%,#1f1914 68%,#17120e 100%);
      --hero-accent:#e8c179;--hero-gold:#e8c179;
      --gold:#e0b565;--gold-soft:rgba(224,181,101,.13);--gold-line:rgba(224,181,101,.32);
      --ok:#52c788;--ok-soft:rgba(82,199,136,.13);
      --nav-bg:rgba(18,16,14,.88);
    }

    body.sl-landing-page>div[style*="text-align:center"]{display:none!important}
    #sl-landing{overflow-x:clip}
    #sl-landing a{color:inherit;text-decoration:none}
    :where(#sl-landing) .wrap{max-width:1120px;margin:0 auto;padding:0 24px}
    :where(#sl-landing) section{padding:64px 0;scroll-margin-top:64px;border-top:1px solid var(--line)}

    /* Topbar */
    .sl-nav{position:sticky;top:0;z-index:50;background:var(--nav-bg);backdrop-filter:saturate(150%) blur(14px);-webkit-backdrop-filter:saturate(150%) blur(14px);border-bottom:1px solid var(--line)}
    .sl-nav .wrap{height:62px;display:flex;align-items:center;gap:28px}
    .sl-brand{display:flex;align-items:center;gap:10px;font-size:16px;font-weight:700;letter-spacing:-.02em}
    .sl-brand-mark{width:30px;height:30px;border-radius:9px;background:var(--hero-card);color:#f7f5f0;display:grid;place-items:center;box-shadow:0 2px 8px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.22);flex:none}
    .sl-nav nav{display:flex;gap:24px;font-size:13.5px;font-weight:500;color:var(--muted)}
    .sl-nav nav a:hover{color:var(--text)}
    .sl-nav-end{margin-left:auto;display:flex;align-items:center;gap:8px;font-size:13.5px}

    /* Buttons */
    .sl-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:40px;padding:0 18px;border-radius:9px;font-size:13.5px;font-weight:600;border:1px solid transparent;cursor:pointer;white-space:nowrap;transition:transform .12s,background .15s,border-color .15s,opacity .15s}
    .sl-btn:active{transform:translateY(1px)}
    .sl-btn-primary{background:var(--btn-bg);color:var(--accent-fg)!important;box-shadow:0 2px 6px rgba(0,0,0,.14),inset 0 1px 0 rgba(255,255,255,.2)}
    .sl-btn-primary:hover{background:var(--btn-bg-hover)}
    .sl-btn-gold{background:linear-gradient(180deg,#cf993e 0%,#aa7421 100%);color:#fffdf8!important;box-shadow:0 2px 8px rgba(170,116,33,.28),inset 0 1px 0 rgba(255,255,255,.28)}
    .sl-btn-gold:hover{opacity:.94}
    .sl-btn-tinted{background:var(--surface);color:var(--text)!important;border-color:var(--line-strong);box-shadow:0 1px 2px rgba(0,0,0,.04)}
    .sl-btn-tinted:hover{background:var(--surface-hover)}
    .sl-btn-gray{background:var(--surface);color:var(--text)!important;border-color:var(--line)}
    .sl-btn-gray:hover{background:var(--surface-hover)}
    .sl-btn-sm{height:33px;padding:0 13px;font-size:12.5px;border-radius:7px}
    .sl-btn-lg{height:44px;padding:0 22px;font-size:14.5px;border-radius:10px}
    .sl-theme-btn{width:33px;padding:0}
    .sl-theme-btn svg{width:15px;height:15px;stroke-width:2}

    /* Hero */
    .sl-hero{padding:56px 0 54px}
    .sl-hero-grid{display:grid;grid-template-columns:minmax(0,1.06fr) minmax(0,.94fr);align-items:center;gap:44px}
    .sl-kicker{display:inline-flex;align-items:center;gap:8px;font-size:12.5px;font-weight:600;color:var(--accent);letter-spacing:.01em}
    .sl-kicker svg{width:15px;height:15px;stroke-width:2;flex:none}
    .sl-hero h1{margin-top:14px;font-size:clamp(31px,3.6vw,44px);line-height:1.15;font-weight:750;letter-spacing:-.03em;color:var(--text)}
    .sl-hero-desc{margin-top:16px;max-width:520px;font-size:15px;color:var(--muted);line-height:1.72}
    .sl-hero-cta{display:flex;flex-wrap:wrap;gap:10px;margin-top:26px}
    .sl-stat-widgets{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:30px;padding-top:22px;border-top:1px solid var(--line);max-width:460px}
    .sl-widget-label{font-size:12px;color:var(--faint)}
    .sl-widget-val{font-size:24px;font-weight:750;letter-spacing:-.03em;margin-top:2px;font-variant-numeric:tabular-nums}
    .sl-widget-val small{font-size:12px;font-weight:500;color:var(--muted);margin-left:3px}

    /* Route Telemetry Board (replaces generic blue-purple Wallet card) */
    .sl-board{border-radius:18px;background:var(--hero-card);color:#f4f4f0;padding:20px;box-shadow:var(--shadow-lg);position:relative;overflow:hidden}
    .sl-board-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
    .sl-board-eyebrow{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;letter-spacing:.08em;color:var(--hero-gold);font-weight:700}
    .sl-board-title{font-size:16.5px;font-weight:700;margin-top:3px}
    .sl-board-status{font-size:11.5px;padding:3px 10px;border-radius:99px;background:rgba(63,208,139,.16);color:#82ebb8;font-weight:600;white-space:nowrap}
    .sl-map-box{margin:14px 0;padding:12px;border-radius:12px;background:rgba(0,0,0,.28);border:1px solid rgba(255,255,255,.09)}
    .sl-board-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
    .sl-board-tile{padding:11px 13px;border-radius:11px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.09)}
    .sl-board-tile small{display:block;font-size:11.5px;color:rgba(244,244,240,.66)}
    .sl-board-tile b{display:block;font-size:13.5px;font-weight:650;margin-top:3px}

    /* Section Head */
    .sl-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:24px}
    .sl-head h2{font-size:clamp(22px,2.8vw,28px);font-weight:750;letter-spacing:-.025em}
    .sl-head p{margin-top:5px;font-size:14px;color:var(--muted)}
    .sl-seg{display:inline-flex;padding:3px;border-radius:10px;background:var(--bg-sub);border:1px solid var(--line);gap:2px}
    .sl-seg button{border:0;background:transparent;padding:6px 14px;border-radius:7px;font-family:inherit;font-size:13px;font-weight:550;color:var(--muted);cursor:pointer;transition:all .15s}
    .sl-seg button.is-active{background:var(--surface);color:var(--text);font-weight:650;box-shadow:0 1px 3px rgba(0,0,0,.08)}

    /* Plans Grid */
    .sl-plans-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;align-items:stretch}
    .sl-plan-card{background:var(--surface);border-radius:16px;padding:24px 22px 22px;box-shadow:var(--shadow);display:flex;flex-direction:column;transition:transform .16s,box-shadow .16s}
    .sl-plan-card:hover{transform:translateY(-2px)}
    .sl-plan-card.is-hot{background:var(--hero-card);color:#f5f5f2;box-shadow:var(--shadow-lg)}
    .sl-plan-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
    .sl-plan-name{font-size:17px;font-weight:700;letter-spacing:-.015em}
    .sl-badge{padding:3px 9px;border-radius:6px;font-size:11.5px;font-weight:600;background:var(--bg-sub);color:var(--muted)}
    .sl-plan-card.is-hot .sl-badge{background:rgba(235,196,116,.18);color:var(--hero-gold);border:1px solid rgba(235,196,116,.32)}
    .sl-plan-price{margin-top:16px;font-size:34px;font-weight:750;letter-spacing:-.035em;line-height:1.1;font-variant-numeric:tabular-nums}
    .sl-plan-price small{font-size:13px;font-weight:500;color:var(--muted);margin-left:3px}
    .sl-plan-card.is-hot .sl-plan-price small{color:rgba(245,245,242,.7)}
    .sl-plan-note{margin-top:10px;font-size:13px;color:var(--muted);min-height:40px;line-height:1.58}
    .sl-plan-card.is-hot .sl-plan-note{color:rgba(245,245,242,.78)}
    .sl-plan-specs{margin:16px 0 22px;border-radius:10px;background:var(--surface-2);border:1px solid var(--line);display:grid;grid-template-columns:repeat(3,minmax(0,1fr));overflow:hidden;flex:none}
    .sl-plan-card.is-hot .sl-plan-specs{background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.12)}
    .sl-plan-specs div{padding:10px 8px;text-align:center;border-right:1px solid var(--line)}
    .sl-plan-specs div:last-child{border-right:0}
    .sl-plan-card.is-hot .sl-plan-specs div{border-color:rgba(255,255,255,.1)}
    .sl-plan-specs span{display:block;font-size:11px;color:var(--faint)}
    .sl-plan-card.is-hot .sl-plan-specs span{color:rgba(245,245,242,.64)}
    .sl-plan-specs b{display:block;font-size:12.5px;font-weight:700;margin-top:2px;font-variant-numeric:tabular-nums}
    .sl-plan-card .sl-btn{margin-top:auto}
    .sl-state-box{grid-column:1/-1;background:var(--surface);border-radius:14px;padding:36px 20px;text-align:center;color:var(--muted);box-shadow:var(--shadow)}

    /* Cards & Regions */
    .sl-grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
    .sl-card{background:var(--surface);border-radius:16px;padding:24px;box-shadow:var(--shadow)}
    .sl-card h3{font-size:16.5px;font-weight:700;margin-bottom:8px;letter-spacing:-.015em}
    .sl-card p{font-size:13.5px;color:var(--muted);line-height:1.72}
    .sl-regions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
    .sl-regions span{padding:5px 11px;border-radius:7px;background:var(--surface-2);border:1px solid var(--line);font-size:12.5px;font-weight:550}

    /* 用户规模 */
    .sl-cap{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:18px;align-items:stretch}
    .sl-cap-stat{display:flex;flex-direction:column}
    .sl-cap-label{font-size:12.5px;font-weight:600;color:var(--faint);letter-spacing:.02em}
    .sl-cap-num{margin-top:6px;font-size:46px;font-weight:780;letter-spacing:-.04em;line-height:1.05;font-variant-numeric:tabular-nums}
    .sl-cap-num small{font-size:20px;font-weight:600;color:var(--faint);letter-spacing:-.02em;margin-left:4px}
    .sl-cap-num.is-text{font-size:34px}
    .sl-cap-bar{margin-top:16px;height:8px;border-radius:99px;background:var(--fill);overflow:hidden}
    .sl-cap-bar i{display:block;height:100%;border-radius:inherit;background:var(--accent);min-width:6px}
    .sl-cap-split{margin-top:18px;display:grid;grid-template-columns:1fr 1fr;gap:10px}
    .sl-cap-split div{padding:11px 13px;border-radius:11px;background:var(--surface-2);border:1px solid var(--line)}
    .sl-cap-split span{display:block;font-size:12px;color:var(--faint)}
    .sl-cap-split b{display:block;margin-top:2px;font-size:18px;font-weight:720;font-variant-numeric:tabular-nums}
    .sl-cap-split b small{font-size:12px;font-weight:500;color:var(--muted);margin-left:2px}
    .sl-cap-state{margin-top:auto;padding-top:18px;display:flex;align-items:flex-start;gap:8px;font-size:13px;color:var(--muted);line-height:1.6}
    .sl-cap-dot{flex:none;width:8px;height:8px;border-radius:50%;margin-top:6px;background:#2fb873;box-shadow:0 0 0 4px rgba(47,184,115,.15)}
    .sl-cap-state.is-full .sl-cap-dot{background:#e2913a;box-shadow:0 0 0 4px rgba(226,145,58,.16)}
    .sl-cap-state b{color:var(--text);font-weight:650}
    .sl-cap-letter p{font-size:14px;color:var(--muted);line-height:1.85}
    .sl-cap-letter p + p{margin-top:12px}
    .sl-cap-letter strong{color:var(--text);font-weight:680}
    .sl-cap-letter .sl-cap-sign{margin-top:16px;font-size:13px;color:var(--faint)}

    /* Clients */
    .sl-clients{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
    .sl-client{background:var(--surface);border-radius:13px;padding:15px 16px;box-shadow:var(--shadow);display:flex;align-items:center;gap:13px;transition:transform .15s}
    .sl-client:hover{transform:translateY(-2px)}
    .sl-client-app{width:42px;height:42px;border-radius:11px;display:grid;place-items:center;color:#fff;flex:none;box-shadow:0 4px 10px -2px rgba(0,0,0,.22),inset 0 1px 0 rgba(255,255,255,.26)}
    .sl-client-app svg{width:20px;height:20px;stroke-width:1.95}
    .sl-client h3{font-size:14.5px;font-weight:700}
    .sl-client p{font-size:12px;color:var(--muted);margin-top:2px}

    /* Footer */
    .sl-footer{border-top:1px solid var(--line);padding:34px 0 40px;color:var(--faint);font-size:13px}
    .sl-footer .wrap{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:16px}
    .sl-footer-links{display:flex;flex-wrap:wrap;gap:20px}
    .sl-footer-links a:hover{color:var(--text)}

    @media (max-width:960px){
      .sl-nav nav{display:none}
      .sl-hero-grid,.sl-plans-grid,.sl-cap{grid-template-columns:1fr}
      .sl-clients{grid-template-columns:repeat(2,minmax(0,1fr))}
    }
    @media (max-width:680px){
      :where(#sl-landing) section{padding:44px 0}
      .sl-hero{padding:36px 0 38px}
      .sl-grid2,.sl-clients{grid-template-columns:1fr}
      .sl-stat-widgets{gap:10px}
      .sl-widget-val{font-size:21px}
    }
    /* 滚动条：预留位置防抖动；鼠标设备上用细圆角滚动条，深浅色自适应，手机不受影响 */
    html{scrollbar-gutter:stable;--sb-thumb:rgba(60,60,67,.24);--sb-thumb-hover:rgba(60,60,67,.42);--sb-thumb-active:rgba(60,60,67,.56)}
    html.dark{--sb-thumb:rgba(235,235,245,.2);--sb-thumb-hover:rgba(235,235,245,.36);--sb-thumb-active:rgba(235,235,245,.5)}
    @media (hover:hover) and (pointer:fine){
      ::-webkit-scrollbar{width:12px;height:12px}
      ::-webkit-scrollbar-track,::-webkit-scrollbar-corner{background:transparent}
      ::-webkit-scrollbar-button{display:none;width:0;height:0}
      ::-webkit-scrollbar-thumb{background-color:var(--sb-thumb);background-clip:padding-box;border:3px solid transparent;border-radius:999px;min-height:40px;min-width:40px}
      ::-webkit-scrollbar-thumb:hover{background-color:var(--sb-thumb-hover);border-width:2px}
      ::-webkit-scrollbar-thumb:active{background-color:var(--sb-thumb-active);border-width:2px}
    }
    @supports not selector(::-webkit-scrollbar){html{scrollbar-color:var(--sb-thumb) transparent}*{scrollbar-width:thin}}
  </style>
</head>

<body class="sl-landing-page">
  <div id="sl-landing">
    <header class="sl-nav">
      <div class="wrap">
        <a class="sl-brand" href="/">
          <span class="sl-brand-mark" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8">
              <circle cx="10" cy="10" r="7"/><path d="M3 10h14M10 3c2.4 2 2.4 12 0 14"/><circle cx="13.6" cy="6.4" r="1.4" fill="currentColor" stroke="none"/>
            </svg>
          </span>
          <span>{{$title}}</span>
        </a>
        <nav aria-label="页面导航">
          <a href="#plans">订阅套餐</a>
          <a href="#features">服务说明</a>
          @if($lfCapOn)<a href="#scale">用户规模</a>@endif
          <a href="#clients">客户端</a>
          <a href="#invite">邀请返佣</a>
        </nav>
        <div class="sl-nav-end">
          <button type="button" id="sl-landing-theme" class="sl-btn sl-btn-gray sl-btn-sm sl-theme-btn" aria-label="切换深浅模式"></button>
          <a class="sl-btn sl-btn-tinted sl-btn-sm" href="/#/login">登录</a>
          @if($lfCapFull)
          <a class="sl-btn sl-btn-primary sl-btn-sm" href="#scale">名额已满</a>
          @else
          <a class="sl-btn sl-btn-primary sl-btn-sm" href="/#/register">注册</a>
          @endif
        </div>
      </div>
    </header>

    <div class="sl-hero">
      <div class="wrap sl-hero-grid">
        <div>
          <div class="sl-kicker">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
            <span>{{$lfIpKinds}}@if(count($lfRegions)) · {{count($lfRegions)}} 个地区@endif · AI 日常可用</span>
          </div>
          <h1>{{$title}}<br />稳定连接，把线路实测讲在前面。</h1>
          <p class="sl-hero-desc">@if($lfRegionNames !== '')当前节点分布在{{$lfRegionNames}}@if($lfResNames !== '')，其中{{$lfResNames}}提供住宅 IP 节点@endif。@endif每个套餐包含哪些节点以套餐说明为准，节点会随线路调整增减。日常使用 ChatGPT、Claude 基本稳定，早晚高峰普通线路可能会波动；需要三网优化线路可选精品套餐或提工单定制。</p>
          <div class="sl-hero-cta">
            <a class="sl-btn sl-btn-primary sl-btn-lg" href="#plans">立即选购套餐</a>
            @if($lfCapFull)
            <a class="sl-btn sl-btn-tinted sl-btn-lg" href="#scale">名额已满 · 查看说明</a>
            @else
            <a class="sl-btn sl-btn-tinted sl-btn-lg" id="sl-trial-cta" href="/#/register">免费注册</a>
            @endif
          </div>
          @if($lfNodeCount > 0)
          <div class="sl-stat-widgets">
            <div class="sl-widget">
              <div class="sl-widget-label">当前节点</div>
              <div class="sl-widget-val">{{$lfNodeCount}}<small>个</small></div>
            </div>
            @if(count($lfRegions))
            <div class="sl-widget">
              <div class="sl-widget-label">覆盖地区</div>
              <div class="sl-widget-val">{{count($lfRegions)}}<small>个</small></div>
            </div>
            @endif
            @if($lfResCount > 0)
            <div class="sl-widget">
              <div class="sl-widget-label">住宅 IP</div>
              <div class="sl-widget-val">{{$lfResCount}}<small>个</small></div>
            </div>
            @endif
          </div>
          @endif
        </div>

        <div class="sl-board" aria-hidden="true">
          <div class="sl-board-head">
            <div>
              <div class="sl-board-eyebrow">NETWORK TELEMETRY</div>
              <div class="sl-board-title">全球节点航线与接入概览</div>
            </div>
            <span class="sl-board-status">● 按节点列表实时统计</span>
          </div>

          <div class="sl-map-box">
            <svg viewBox="0 0 420 152" width="100%" height="auto" style="display:block">
              <g stroke="rgba(255,255,255,0.06)" stroke-width="1">
                <line x1="0" y1="38" x2="420" y2="38"/>
                <line x1="0" y1="76" x2="420" y2="76"/>
                <line x1="0" y1="114" x2="420" y2="114"/>
                <line x1="105" y1="0" x2="105" y2="152"/>
                <line x1="210" y1="0" x2="210" y2="152"/>
                <line x1="315" y1="0" x2="315" y2="152"/>
              </g>
              {{-- 航线终点只画节点列表里真实存在的地区（LandingFacts 实时统计，最多 4 个），不写死地区和延迟 --}}
              @php
                // [x, y, 航线, 标签 y 偏移]：只有第 2 个位置的标签在点上方，其余在下方，避免和航线叠在一起
                $lfMapSlots = [[150, 92, 'M54 106 Q 100 70, 150 92', 20], [248, 40, 'M54 106 Q 140 20, 248 40', -12], [376, 62, 'M54 106 Q 230 8, 376 62', 20], [270, 112, 'M54 106 Q 170 146, 270 112', 20]];
                $lfResKeys = array_map(fn ($r) => $r['name'], $lfResRegions);
              @endphp
              @foreach(array_slice($lfRegions, 0, 4) as $i => $r)
                @php
                  [$lfX, $lfY, $lfPath, $lfDy] = $lfMapSlots[$i];
                  $lfIsRes = in_array($r['name'], $lfResKeys, true);
                  $lfColor = $lfIsRes ? 'var(--hero-gold)' : 'var(--hero-accent)';
                  $lfAnchor = $lfX > 330 ? 'end' : 'middle';  // 最右侧标签右对齐，防止超出画布
                  $lfLabelY = $lfY + $lfDy;
                @endphp
                <path d="{{$lfPath}}" fill="none" stroke="{{$lfColor}}" stroke-width="1.8" opacity=".85"@if(!$lfIsRes) stroke-dasharray="4 3"@endif/>
                <circle cx="{{$lfX}}" cy="{{$lfY}}" r="4.2" fill="{{$lfColor}}"/>
                <text x="{{$lfAnchor === 'end' ? $lfX + 4 : $lfX}}" y="{{$lfLabelY}}" text-anchor="{{$lfAnchor}}" fill="rgba(245,245,242,.92)" font-size="11.5" font-weight="700" stroke="rgba(10,20,30,.85)" stroke-width="3" paint-order="stroke">{{$r['flag']}} {{$r['name']}} · {{$r['count']}} 节点{{$lfIsRes ? ' · 住宅' : ''}}</text>
              @endforeach
              <circle cx="54" cy="106" r="4.8" fill="#f5f5f2"/>
              <circle cx="54" cy="106" r="9.5" fill="none" stroke="rgba(245,245,242,.28)" stroke-width="1.2"/>
              <text x="54" y="130" text-anchor="middle" fill="rgba(245,245,242,.78)" font-size="11" font-weight="600">本地接入</text>
              @if(!count($lfRegions))
                <text x="230" y="80" text-anchor="middle" fill="rgba(245,245,242,.6)" font-size="12">订阅后可在控制台查看完整节点列表</text>
              @endif
            </svg>
          </div>

          <div class="sl-board-grid">
            <div class="sl-board-tile">
              <small>全平台订阅导入</small>
              <b>Shadowrocket / Clash / YAML</b>
            </div>
            <div class="sl-board-tile">
              <small>ChatGPT / Claude</small>
              <b>日常稳定 · 精品低延迟</b>
            </div>
          </div>
        </div>
      </div>
    </div>

    <section id="plans">
      <div class="wrap">
        <div class="sl-head">
          <div>
            <h2>热门订阅计划</h2>
            <p>价格与流量以站内实时配置为准，下单前请先查看下方服务说明</p>
          </div>
          <div class="sl-seg" id="sl-plan-seg">
            <button type="button" data-filter="all" class="is-active">全部</button>
            <button type="button" data-filter="monthly">月付</button>
            <button type="button" data-filter="onetime">一次性</button>
          </div>
        </div>
        <div id="sl-plans-body" class="sl-plans-grid" aria-live="polite" aria-busy="true">
          <div class="sl-state-box">正在获取可用套餐…</div>
        </div>
      </div>
    </section>

    <section id="features">
      <div class="wrap">
        <div class="sl-head">
          <div>
            <h2>先说清楚，再决定</h2>
            <p>不夸大高峰表现，把线路覆盖与适用场景讲在前面</p>
          </div>
        </div>
        <div class="sl-grid2">
          <div class="sl-card">
            <h3>当前节点覆盖</h3>
            <p>@if(count($lfRegions))下面是现在线路列表里的地区，按节点数量自动统计，节点增减后会同步更新。@else节点会随线路调整增减。@endif{{ $lfResNames !== '' ? '住宅 IP 目前在' . $lfResNames . '。' : '' }}每个套餐能用哪些节点以套餐说明为准，订阅后可在控制台「节点状态」查看完整列表。</p>
            @if(count($lfRegions))
            <div class="sl-regions">
              @foreach($lfRegions as $r)<span>{{$r['flag']}} {{$r['name']}}</span>@endforeach
            </div>
            @endif
          </div>
          <div class="sl-card">
            <h3>日常 AI 稳定 · 支持定制优化</h3>
            <p>ChatGPT、Claude 等常用 AI 工具日常使用基本稳定；早晚高峰普通线路可能会有波动。如对延迟稳定性有更高要求，可直接选择精品线路或提工单定制三网优化线路（另收费）。</p>
          </div>
        </div>
      </div>
    </section>

    @if($lfCapOn)
    <section id="scale">
      <div class="wrap">
        <div class="sl-head">
          <div>
            <h2>用户规模</h2>
            <p>小团队只服务 {{$lfCapLimit}} 位付费用户，人数实时统计</p>
          </div>
        </div>
        <div class="sl-cap">
          <div class="sl-card sl-cap-stat">
            <div class="sl-cap-label">当前付费用户</div>
            @if($lfCapNums)
            <div class="sl-cap-num">{{$lfCapTotal}}<small>/ {{$lfCapLimit}}</small></div>
            <div class="sl-cap-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{$lfCapLimit}}" aria-valuenow="{{$lfCapTotal}}" aria-label="付费用户名额"><i style="width:{{$lfCapPct}}%"></i></div>
            <div class="sl-cap-split">
              <div><span>精品线路套餐</span><b>{{(int) ($lfCap['premium'] ?? 0)}}<small>人</small></b></div>
              <div><span>普通线路套餐</span><b>{{(int) ($lfCap['normal'] ?? 0)}}<small>人</small></b></div>
            </div>
            @else
            <div class="sl-cap-num is-text">名额充足</div>
            @endif
            @if($lfCapFull)
            <div class="sl-cap-state is-full"><span class="sl-cap-dot"></span><span><b>注册暂时关闭</b>　{{ ($lfCap['reason'] ?? '') === 'manual' ? '有空缺时会重新开放，老用户续费不受影响。' : '已满 ' . $lfCapLimit . ' 人，有空缺时会重新开放，老用户续费不受影响。' }}</span></div>
            @else
            <div class="sl-cap-state"><span class="sl-cap-dot"></span><span><b>开放注册中</b>@if($lfCapNums)　还剩 {{(int) ($lfCap['remaining'] ?? 0)}} 个名额@endif</span></div>
            @endif
          </div>
          <div class="sl-card sl-cap-letter">
            <h3>为什么只做到 {{$lfCapLimit}} 人</h3>
            <p>我们是个小团队。说实话，我们承担不了太多用户的使用：人一多，客服跟不上，线路也会挤，最后对谁都不好。</p>
            <p>所以{{$title}}只做到 <strong>{{$lfCapLimit}} 个付费用户</strong>。满了就自动关闭新用户注册；之后如果有用户到期不再续费、空出名额，会重新开放。</p>
            <p>已经在用的用户不用担心：<strong>续费永远不受影响</strong>，到期前我们也会留充足的时间提醒你续费。</p>
            <p>页面上的数字是实时统计的，多少就是多少。谢谢每一个信任{{$title}}的人。</p>
          </div>
        </div>
      </div>
    </section>
    @endif

    <section id="clients">
      <div class="wrap">
        <div class="sl-head">
          <div>
            <h2>全平台客户端</h2>
            <p>注册登录后，在控制台一键导入订阅或直接导出 Clash 配置文件</p>
          </div>
        </div>
        <div class="sl-clients">
          <a class="sl-client" href="https://apps.apple.com/us/app/shadowrocket/id932747118" target="_blank" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#25547a,#163652)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/></svg></div>
            <div><h3>Shadowrocket</h3><p>iOS / iPadOS · App Store</p></div>
          </a>
          <a class="sl-client" href="https://apps.apple.com/us/app/nextin/id6754002454" target="_blank" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#354b66,#1f3045)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg></div>
            <div><h3>Nextin</h3><p>iOS · 免费 · App Store</p></div>
          </a>
          <a class="sl-client" href="https://apps.apple.com/us/app/clash-mi/id6744321968" target="_blank" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#1d636e,#12414a)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg></div>
            <div><h3>Clash Mi</h3><p>iOS · 免费 · App Store</p></div>
          </a>
          <a class="sl-client" href="https://github.com/clash-verge-rev/clash-verge-rev/releases" data-dl="verge" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#235d49,#163d30)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="11" rx="1.5"/><path d="M2 19h20"/></svg></div>
            <div><h3>Clash Verge</h3><p>Windows / macOS · 点击直接下载</p></div>
          </a>
          <a class="sl-client" href="https://github.com/chen08209/FlClash/releases" data-dl="flclash" data-dl-os="pc" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#7d4f28,#543318)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="11" rx="1.5"/><path d="M2 19h20"/></svg></div>
            <div><h3>FlClash</h3><p>Windows / macOS · 点击直接下载</p></div>
          </a>
          <a class="sl-client" href="https://github.com/chen08209/FlClash/releases" data-dl="flclash" data-dl-os="android" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#7d4f28,#543318)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg></div>
            <div><h3>FlClash</h3><p>Android · 点击直接下载</p></div>
          </a>
          <a class="sl-client" href="https://github.com/2dust/v2rayNG/releases" data-dl="v2rayng" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#3b4554,#232a35)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9z"/></svg></div>
            <div><h3>v2rayNG</h3><p>Android · 点击直接下载</p></div>
          </a>
          <a class="sl-client" href="https://hk3.sp1128.top/dl/StarLinkSpeedTest-setup.exe" data-dl="speedtest" data-dl-os="pc" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#b5802b,#865b19)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 14l4-4"/><path d="M3.3 19a10 10 0 1 1 17.4 0"/></svg></div>
            <div><h3>星屿测速</h3><p>线路测速工具 · Windows / macOS</p></div>
          </a>
          <a class="sl-client" href="https://hk3.sp1128.top/dl/StarLinkSpeedTest.apk" data-dl="speedtest" data-dl-os="android" rel="noopener">
            <div class="sl-client-app" style="background:linear-gradient(155deg,#b5802b,#865b19)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 14l4-4"/><path d="M3.3 19a10 10 0 1 1 17.4 0"/></svg></div>
            <div><h3>星屿测速</h3><p>线路测速工具 · Android</p></div>
          </a>
        </div>
        <script>
        document.querySelectorAll('[data-dl]').forEach(function(a){
          a.addEventListener('click',function(e){
            e.preventDefault();
            var key=a.getAttribute('data-dl'),ua=navigator.userAgent;
            var os=a.getAttribute('data-dl-os')==='android'?'android':a.getAttribute('data-dl-os')==='pc'?(/Macintosh|Mac OS/i.test(ua)?'mac':'win'):/Android/i.test(ua)?'android':/Macintosh|Mac OS/i.test(ua)?'mac':'win';
            a.querySelector('p').textContent='正在获取最新版…';
            fetch('https://go.sp1128.top/dl.json').then(function(r){return r.json()}).then(function(d){
              var url=d[key]&&(d[key][os]||d[key].win||d[key].android);
              if(!url)throw 0;
              location.href=url;
            }).catch(function(){window.open(a.href,'_blank')});
          });
        });
        </script>
      </div>
    </section>

    <section id="invite">
      <div class="wrap">
        <div class="sl-grid2">
          <div class="sl-card">
            <h3>邀请好友@if($lfRate > 0)，得 {{$lfRate}}% 返佣@endif</h3>
            <p>注册后在「我的邀请」生成专属邀请链接{{$lfCommissionText}}。</p>
            <div style="margin-top:16px">@if($lfCapFull)<a class="sl-btn sl-btn-primary sl-btn-sm" href="/#/invite">登录后邀请好友</a>@else<a class="sl-btn sl-btn-primary sl-btn-sm" href="/#/register">注册后邀请好友</a>@endif</div>
          </div>
          <div class="sl-card">
            <h3>客服与工单</h3>
            <p>有任何问题可随时在站内提交工单联系客服，我们会尽快回复。</p>
            <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap">
              <a class="sl-btn sl-btn-tinted sl-btn-sm" href="/#/ticket">提交工单</a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <footer class="sl-footer">
      <div class="wrap">
        <span>© 2026 {{$title}} · 住宅 IP &amp; 机房 IP 服务</span>
        <div class="sl-footer-links">
          <a href="#plans">订阅套餐</a>
          <a href="#clients">客户端下载</a>
          <a href="https://blog.sp1128.top/tos/" target="_blank" rel="noopener">服务条款</a>
          <a href="/#/login">进入控制台</a>
        </div>
      </div>
    </footer>
  </div>

  <script>
    window.routerBase = "/";
    window.settings = {
      title: @json($title),
      assets_path: '/theme/{{$theme}}/assets',
      theme: { color: '{{ $theme_config['theme_color'] ?? "tech_blue" }}' },
      version: @json($version),
      background_url: @json($theme_config['background_url'] ?? ''),
      description: @json($description),
      i18n: ['zh-CN', 'en-US', 'ja-JP', 'vi-VN', 'ko-KR', 'zh-TW', 'fa-IR'],
      logo: @json($logo)
    };
    window.slLandingTrialPlanId = @json((int) ($lf['trial_plan_id'] ?? 0));
    window.slLandingCapacityFull = @json($lfCapFull);
  </script>
  <script>
  (function(){
    var TOKEN_KEY = 'VUE_NAIVE_ACCESS_TOKEN';
    var THEME_KEY = 'SL_IOS_THEME';
    var SUN_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>';
    var MOON_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/></svg>';

    function normalizePalette(raw){
      if(raw === 'obsidian' || raw === 'black') return 'obsidian';
      if(raw === 'warm_ivory') return 'warm_ivory';
      return 'tech_blue';
    }
    function applyLandingTheme(){
      try{
        var saved = localStorage.getItem(THEME_KEY) || 'auto';
        var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        var dark = saved === 'dark' || (saved === 'auto' && prefersDark);
        var palette = normalizePalette(window.settings && window.settings.theme && window.settings.theme.color);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.setAttribute('data-sl-theme', dark ? 'dark' : 'light');
        document.documentElement.setAttribute('data-sl-palette', palette);
        var btn = document.getElementById('sl-landing-theme');
        if(btn) btn.innerHTML = dark ? MOON_SVG : SUN_SVG;
      }catch(e){}
    }
    applyLandingTheme();
    var themeBtn = document.getElementById('sl-landing-theme');
    if(themeBtn){
      themeBtn.addEventListener('click', function(){
        var dark = document.documentElement.classList.contains('dark');
        try{ localStorage.setItem(THEME_KEY, dark ? 'light' : 'dark'); }catch(e){}
        applyLandingTheme();
      });
    }

    function getToken(){
      try{
        var raw = localStorage.getItem(TOKEN_KEY);
        if(!raw || raw === 'null' || raw === 'undefined') return null;
        var v = raw;
        try{ var o = JSON.parse(raw); if(o && typeof o === 'object' && o.value){ v = o.value; } else if(o === null){ return null; } }catch(e){}
        if(!v || v === 'null' || v === 'undefined') return null;
        return v;
      }catch(e){ return null; }
    }

    var spaBooted = false;
    function bootSPA(){
      if(spaBooted) return;
      spaBooted = true;
      if(getToken()){ try{ document.cookie = 'sl_logged_in=1;path=/;max-age=2592000'; }catch(e){} }
      var landing = document.getElementById('sl-landing');
      if(landing) landing.style.display = 'none';
      document.body.classList.remove('sl-landing-page');
      var ver = encodeURIComponent((window.settings && window.settings.version) || '1');
      var link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = '/theme/{{$theme}}/assets/ios-app.css?v=' + ver;
      document.head.appendChild(link);
      var app = document.createElement('div');
      app.id = 'app';
      if(landing) landing.parentNode.insertBefore(app, landing.nextSibling);
      else document.body.appendChild(app);
      var qr = document.createElement('script');
      qr.async = false;
      qr.src = '/theme/{{$theme}}/assets/ios-qr.js?v=' + ver;
      document.body.appendChild(qr);
      var s = document.createElement('script');
      s.async = false;
      s.src = '/theme/{{$theme}}/assets/ios-app.js?v=' + ver;
      document.body.appendChild(s);
    }
    function needsSPA(){ return !!getToken() || /^#\//.test(location.hash || ''); }
    window.addEventListener('hashchange', function(){ if(needsSPA()) bootSPA(); });
    if(needsSPA()){
      bootSPA();
      return;
    }

    var body = document.getElementById('sl-plans-body');
    var PERIODS = [['month_price','月'],['quarter_price','季'],['half_year_price','半年'],['year_price','年'],['two_year_price','两年'],['three_year_price','三年'],['onetime_price','一次性']];
    var allPlans = [];
    var activeFilter = 'all';

    function esc(s){
      return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function money(cents){
      var y = Number(cents) / 100;
      return Number.isInteger(y) ? String(y) : y.toFixed(2);
    }
    function stateBox(text){
      body.innerHTML = '<div class="sl-state-box">' + esc(text) + '</div>';
    }
    // 精品线路是主推：和商城里的判断一致（标签「精品线路」/「精品」或名称含「精品」）
    function isPremiumPlan(p){
      var tags = Array.isArray(p && p.tags) ? p.tags : [];
      return tags.indexOf('精品线路') !== -1 || tags.indexOf('精品') !== -1 || /精品/.test(String((p && p.name) || ''));
    }
    // 推荐卡：当前列表里第一个精品线路套餐；没有精品套餐时退回第二张
    function hotIndexOf(list){
      for(var i = 0; i < list.length; i++){ if(isPremiumPlan(list[i])) return i; }
      return list.length > 1 ? 1 : 0;
    }
    function cardHtml(p, idx, hotIdx){
      var period = PERIODS.filter(function(pair){ var v = p[pair[0]]; return v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) && Number(v) >= 0; })[0];
      var price = period ? '¥' + money(p[period[0]]) + '<small>/ ' + period[1] + '</small>' : '<small>暂无价格</small>';
      var doc = new DOMParser().parseFromString(String(p.content || ''), 'text/html').body;
      doc.querySelectorAll('script,style,iframe,object').forEach(function(el){ el.remove(); });
      var note = (doc.textContent || '').replace(/\s+/g, ' ').trim();
      var traffic = p.transfer_enable == null ? '以套餐为准' : esc(p.transfer_enable) + ' GB';
      var speed = p.speed_limit === null ? '不限速' : Number(p.speed_limit) > 0 ? esc(p.speed_limit) + ' Mbps' : '以套餐为准';
      var devices = p.device_limit === null ? '不限设备数量' : Number(p.device_limit) > 0 ? esc(p.device_limit) + ' 台' : '以套餐为准';
      var href = /^\d+$/.test(String(p.id)) ? '/#/plan/' + p.id : '/#/plan';
      var hot = idx === hotIdx;
      return '<article class="sl-plan-row sl-plan-card' + (hot ? ' is-hot' : '') + '">'
        + '<div class="sl-plan-head"><div class="sl-plan-name">' + esc(p.name || '订阅套餐') + '</div><span class="sl-badge">' + (hot ? '推荐' : '可用') + '</span></div>'
        + '<div class="sl-plan-price">' + price + '</div>'
        + '<div class="sl-plan-note">' + (note ? esc(note) : '适合日常连接与 AI 使用') + '</div>'
        + '<div class="sl-plan-specs">'
          + '<div><span>可用流量</span><b>' + traffic + '</b></div>'
          + '<div><span>网络速度</span><b>' + speed + '</b></div>'
          + '<div><span>设备数量</span><b>' + devices + '</b></div>'
        + '</div>'
        + '<a class="sl-btn ' + (hot ? 'sl-btn-gold' : 'sl-btn-tinted') + '" style="width:100%" href="' + href + '">' + (window.slLandingCapacityFull ? '老用户登录续费' : '立即购买') + '</a>'
        + '</article>';
    }
    // 体验包按钮：后台设置的体验包套餐在售时显示它的实际价格，否则只写「免费注册」
    function updateTrialCta(){
      var cta = document.getElementById('sl-trial-cta');
      var id = Number(window.slLandingTrialPlanId || 0);
      if(!cta || !id) return;
      var plan = allPlans.filter(function(p){ return Number(p.id) === id; })[0];
      if(!plan) return;
      var prices = PERIODS.map(function(pair){ return plan[pair[0]]; }).filter(function(v){ return v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) && Number(v) >= 0; }).map(Number);
      if(!prices.length) return;
      cta.textContent = '¥' + money(Math.min.apply(null, prices)) + ' 体验包 · 免费注册';
    }
    function renderPlans(){
      var list = allPlans.filter(function(p){
        if(activeFilter === 'monthly') return p.month_price != null;
        if(activeFilter === 'onetime') return p.onetime_price != null;
        return true;
      });
      if(!list.length){ stateBox('暂无在售套餐，请稍后再来或联系客服。'); return; }
      var hotIdx = hotIndexOf(list);
      body.innerHTML = list.map(function(p, idx){ return cardHtml(p, idx, hotIdx); }).join('');
    }
    document.querySelectorAll('#sl-plan-seg button').forEach(function(btn){
      btn.addEventListener('click', function(){
        document.querySelectorAll('#sl-plan-seg button').forEach(function(b){ b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        activeFilter = btn.getAttribute('data-filter') || 'all';
        renderPlans();
      });
    });

    fetch('/api/v1/guest/plan/fetch')
      .then(function(r){ if(!r.ok) throw new Error('Plan request failed'); return r.json(); })
      .then(function(j){
        allPlans = (j && Array.isArray(j.data)) ? j.data : [];
        body.setAttribute('aria-busy', 'false');
        renderPlans();
        updateTrialCta();
      })
      .catch(function(){
        body.setAttribute('aria-busy', 'false');
        stateBox('套餐加载失败，请刷新页面，或联系客服。');
      });
  })();
  </script>
  {!! $theme_config['custom_html'] ?? '' !!}
</body>

</html>
