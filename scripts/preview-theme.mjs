// Local interactive preview server. Not a PHP server or production backend.
import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../theme/Xboard');
const port = Number(process.env.THEME_PREVIEW_PORT || 4186);
const values = { title: '星屿', theme: 'Xboard', version: 'local-preview', description: '星屿用户端本地样式预览', logo: '' };

async function render(name) {
  let html = await fs.readFile(path.join(root, `${name}.blade.php`), 'utf8');
  for (const match of [...html.matchAll(/@include\('theme::Xboard\.([\w-]+)'\)/g)]) {
    html = html.replace(match[0], await render(match[1]));
  }
  html = html.replace(/\{\{--[\s\S]*?--\}\}/g, '')
    .replace(/\{!![\s\S]*?!!\}/g, '')
    .replace(/@php\b[\s\S]*?@endphp/g, '')
    .replace(/@json\(\$theme_config\['background_url'\] \?\? ''\)/g, '""')
    .replace(/@json\(\$(\w+)\)/g, (_, key) => JSON.stringify(values[key] ?? ''))
    .replace(/\{\{\s*\$theme_config\['theme_color'\][\s\S]*?\}\}/g, 'blue')
    .replace(/\{\{\s*\$(\w+)\s*\}\}/g, (_, key) => values[key] ?? '');
  return html;
}

const examples = [
  {
    id: 1, name: '轻量连接 · 演示', transfer_enable: 50,
    month_price: 1888, quarter_price: 5200, year_price: 18800, onetime_price: null,
    tags: ['入门'],
    content: '适合日常 AI 与资料查阅\n普通线路住宅 IP 节点\n价格与配置仅用于样式演示'
  },
  {
    id: 2, name: '日常相伴 · 演示', transfer_enable: 200,
    month_price: 3888, quarter_price: 10800, year_price: null, onetime_price: null,
    tags: ['推荐'],
    content: '日本与美国原生住宅 IP + 10 个机房节点\n早晚高峰可能会卡顿\n价格与配置仅用于样式演示'
  },
  {
    id: 3, name: '从容探索 · 演示', transfer_enable: 500,
    month_price: 6888, quarter_price: null, year_price: null, onetime_price: null,
    tags: ['大流量'],
    content: '按需选择适合自己的订阅\n三网优化线路可提工单定制\n价格与配置仅用于样式演示'
  },
  {
    id: 4, name: '机房流量 150G · 演示', transfer_enable: 150,
    month_price: null, quarter_price: null, year_price: null, onetime_price: 2990,
    tags: ['长期有效'],
    content: '一次性购买长期有效\n36 个机房 IP 节点，不限设备\n价格与配置仅用于样式演示'
  },
  {
    id: 5, name: '精品香港 · 演示', transfer_enable: 100,
    month_price: 5888, quarter_price: 15800, year_price: null, onetime_price: null,
    tags: ['精品线路', '推荐'],
    content: '香港、洛杉矶精品线路\n晚高峰稳定低延迟\n价格与配置仅用于样式演示'
  },
  {
    id: 6, name: '精品畅享 · 演示', transfer_enable: 300,
    month_price: 9888, quarter_price: 26800, year_price: null, onetime_price: null,
    tags: ['精品线路'],
    content: '香港、洛杉矶精品线路\n适合游戏和视频通话\n价格与配置仅用于样式演示'
  }
];
for (const plan of examples) {
  Object.assign(plan, {
    half_year_price: null, two_year_price: null, three_year_price: null, reset_price: null,
    show: true, sell: true, renew: true, group_id: 1, speed_limit: null, device_limit: null,
    reset_traffic_method: 1, capacity_limit: null, sort: plan.id
  });
}

const now = Math.floor(Date.now() / 1000);
const gb = 1024 ** 3;
const user = {
  email: 'preview@example.test', uuid: '00000000-0000-4000-8000-000000000001',
  plan_id: 2, transfer_enable: 200 * gb, u: 2.4 * gb, d: 38.6 * gb,
  expired_at: now + 25 * 86400, created_at: now - 60 * 86400, last_login_at: now,
  balance: 0, commission_balance: 300, commission_rate: 10, discount: null,
  remind_expire: 1, remind_traffic: 1, banned: 0, telegram_id: null, avatar_url: ''
};

const alipaySvg = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" rx="6" fill="#1677ff"/><text x="12" y="16.5" text-anchor="middle" fill="#fff" font-size="13" font-family="sans-serif" font-weight="bold">支</text></svg>');
const paymentMethods = [
  { id: 1, name: '支付宝（演示扫码）', payment: 'AlipayF2f', icon: alipaySvg, handling_fee_fixed: 0, handling_fee_percent: 0, max_amount: 20000 },
  { id: 2, name: '微信支付（演示跳转）', payment: 'Epay', icon: '💚', handling_fee_fixed: 0, handling_fee_percent: 2 },
  { id: 3, name: '支付宝-备用（演示）', payment: 'Zhiyishou', icon: '💙', handling_fee_fixed: 100, handling_fee_percent: 0 }
];

// 余额充值（演示：满 ¥100 送 ¥5，满 ¥200 送 ¥15）
const rechargeCfg = { enable: true, min: 1000, max: 100000, presets: [1000, 3000, 5000, 10000, 20000, 50000], bonus: [{ amount: 10000, bonus: 500 }, { amount: 20000, bonus: 1500 }, { amount: 50000, bonus: 5000 }] };
const recharges = [];
// 流量加油包：PACK_USED=百分比 模拟已用流量（默认 0 不改），PACK_DAILY=GB 模拟近期日均用量（默认 2）
const packUsed = Number(process.env.PACK_USED || 0);
const packs = [
  { id: 1, name: '应急小包', traffic_gb: 10, price: 488, original_price: 488 },
  { id: 2, name: '标准包', traffic_gb: 30, price: 1188, original_price: 1188 },
  { id: 3, name: '大流量包', traffic_gb: 80, price: 2488, original_price: 2488 }
];
let packBytes = 0;
if (packUsed) { user.u = 0; user.d = user.transfer_enable * packUsed / 100; }
const packInfo = () => {
  const used = user.u + user.d;
  return { enabled: true, can_buy: true, remaining: Math.max(0, Math.min(packBytes, user.transfer_enable - used)) };
};
const packForecast = () => {
  const daily = Number(process.env.PACK_DAILY || 2) * gb, left = Math.max(0, user.transfer_enable - user.u - user.d);
  const short = Math.max(0, daily * 25 - left), level = left <= 0 ? 'out' : short >= gb ? 'short' : 'ok';
  const pack = level === 'ok' ? null : packs.find(p => p.traffic_gb * gb >= short) || packs[packs.length - 1];
  return { level, daily, run_out_at: Math.round(now + left / daily * 86400), end_at: now + 25 * 86400, end_type: 'reset', shortfall: short, pack_id: pack?.id ?? null, pack_gb: pack?.traffic_gb ?? null, over_packs: !!pack && pack.traffic_gb * gb < short };
};
const payPack = (o) => { applyPlan(o);  if (o.period === 'traffic_pack') { packBytes += o.pack_gb * gb; user.transfer_enable += o.pack_gb * gb; } };
// 付款后换成新套餐，演示「开通成功」页的有效期
const MONTHS = { month_price: 1, quarter_price: 3, half_year_price: 6, year_price: 12 };
const applyPlan = (o) => {
  if (o.period === 'traffic_pack') return;
  const renew = o.plan_id === user.plan_id;
  const days = (MONTHS[o.period] || 0) * 30 * 86400;
  user.expired_at = days ? (renew ? user.expired_at : Math.floor(Date.now() / 1000)) + days : null;
  if (!renew) { user.plan_id = o.plan_id; user.transfer_enable = o.plan.transfer_enable * gb; user.u = 0; user.d = 0; }
};
const rechargeBonus = (cents) => rechargeCfg.bonus.reduce((b, t) => (cents >= t.amount ? Math.max(b, t.bonus) : b), 0);
const orders = [
  {
    id: 1, trade_no: 'PREVIEW202611200001', plan_id: 2, plan: examples[1], period: 'month_price',
    total_amount: 3888, balance_amount: 0, discount_amount: 0, surplus_amount: 0, refund_amount: 0,
    handling_amount: null, status: 3, type: 1, created_at: now - 5 * 86400, updated_at: now - 5 * 86400,
    paid_at: now - 5 * 86400, payment: null
  }
];

const ticket = {
  id: 1, subject: '[无法连接] 如何导入订阅？（演示工单）', level: 1, status: 0, reply_status: 1,
  created_at: now - 86400, updated_at: now,
  message: [
    { id: 1, is_me: true, message: '这是用于预览样式的演示工单。', created_at: now - 86400 },
    { id: 2, is_me: false, message: '请在仪表盘复制订阅链接，再导入客户端。', created_at: now }
  ]
};
const article = {
  id: 1, category: '开始使用', title: '安装客户端与导入订阅（演示）', updated_at: now,
  body: '## 开始使用\n\n> 演示优惠码：可输入 `DEMO80`（8折）或 `DEMO5`（立减¥5）测试下单。\n\n1. 安装适合设备的客户端。\n2. 在 **仪表盘** 点击一键导入或复制订阅链接。'
};
const extraArticles = [
  { id: 2, category: '常见问题', title: '节点连不上 / 超时怎么办（演示）', updated_at: now, body: '1. 先在客户端里更新订阅。\n2. 换一个节点测试延迟。\n3. 检查系统时间是否准确。' },
  { id: 3, category: '常见问题', title: '付款后订单没有开通（演示）', updated_at: now, body: '到「我的订单」点「刷新订单状态」；仍未开通请提交工单并附订单号。' },
  { id: 4, category: '常见问题', title: '三网优化线路定制说明（演示）', updated_at: now, body: '提交工单写明地区与运营商，我们会为你分配优化线路。' }
];
const config = {
  app_name: values.title, app_description: values.description, email_verify: 0, is_recaptcha: 0,
  is_register: 1, currency: 'CNY', currency_symbol: '¥', is_telegram: 0,
  withdraw_methods: ['支付宝'], withdraw_close: 0, commission_withdraw_limit: 100, commission_distribution_enable: 0,
  // 与 App\Support\OrderNotice::DEFAULT_TEXT 一致
  order_notice: [
    '不支持退款：套餐是虚拟商品，一经售出不支持退款，也不能以「无法使用」为由要求退款。',
    '禁止行为：严禁使用本服务进行 BT/PT 下载、共享或转售账号/订阅，以及其他滥用行为。首次发现将提醒警告，再次发现将直接取消订阅且不予退款。',
    '不放心可以先测试：可以先买最便宜的套餐试用，满意后再买合适的套餐。用来测试的套餐同样不支持退款。',
    '节点都经过充分测试：节点正常时，不会出现只有你一个人用不了的情况。',
    '如果只有你用不了：通常是网络环境、客户端配置或软件版本的问题，请先逐项检查，也可以提交工单，我们会协助排查。',
    '谢绝恶意下单：同行故意找茬、抹黑的，我们不予处理。'
  ].join('\n')
};

const activities = [
  { id: 1, title: '年付限时 8 折 · 演示', subtitle: '全部套餐年付可用，每人限 1 次', type: 'coupon', badge_value: '8', badge_unit: '折', color: 'sunset', img_url: null,
    content: '- 任意套餐选「年付」下单立享 8 折\n- 新购、续费都可以用，每个账号限 1 次\n- 演示环境用优惠码 **DEMO80**', start_at: now - 86400, end_at: now + 2 * 86400 + 14 * 3600,
    status: 'ongoing', home: true, popup: true, action_type: 'plan', action_text: '领券购买', action_value: null, action_period: 'year_price', coupon_code: 'DEMO80', joined: 128, updated_at: now },
  { id: 2, title: '邀请返佣翻倍 · 演示', subtitle: '本月邀请好友首单，返佣 10% → 20%', type: 'invite', badge_value: '×2', badge_unit: '返佣', color: 'ocean', img_url: null,
    content: '好友通过你的链接注册并完成首单后，返佣按 20% 计算。', start_at: now - 3 * 86400, end_at: now + 16 * 86400,
    status: 'ongoing', home: true, popup: false, action_type: 'invite', action_text: '去邀请', action_value: null, action_period: null, coupon_code: null, joined: null, updated_at: now },
  { id: 3, title: '礼品卡兑换加赠 50% · 演示', subtitle: '活动期间兑换任意礼品卡，流量和时长 1.5 倍', type: 'giftcard', badge_value: '1.5', badge_unit: '倍', color: 'mint', img_url: null,
    content: null, start_at: now - 86400, end_at: now + 6 * 86400,
    status: 'ongoing', home: true, popup: false, action_type: 'giftcard', action_text: '去兑换', action_value: null, action_period: null, coupon_code: null, joined: null, updated_at: now },
  { id: 4, title: '日本住宅新节点免费体验 · 演示', subtitle: '上线首周所有套餐可用，不计流量', type: 'node', badge_value: '新', badge_unit: '节点', color: 'amber', img_url: null,
    content: null, start_at: now + 5 * 86400, end_at: now + 12 * 86400,
    status: 'upcoming', home: true, popup: false, action_type: 'none', action_text: null, action_value: null, action_period: null, coupon_code: null, joined: null, updated_at: now },
  { id: 5, title: '双十二季付立减 12 元 · 演示', subtitle: '共 318 人参与', type: 'coupon', badge_value: '12', badge_unit: '元', color: 'rose', img_url: null,
    content: null, start_at: now - 10 * 86400, end_at: now - 2 * 86400,
    status: 'ended', home: true, popup: false, action_type: 'plan', action_text: '去购买', action_value: null, action_period: null, coupon_code: null, joined: 318, updated_at: now }
];

function readJsonBody(req) {
  return new Promise(resolve => {
    let raw = '';
    req.on('data', chunk => { raw += chunk; });
    req.on('end', () => {
      try { resolve(raw ? JSON.parse(raw) : {}); }
      catch { resolve({}); }
    });
  });
}

function checkCoupon(code) {
  const c = String(code || '').trim().toUpperCase();
  const end = Math.floor(Date.UTC(2026, 11, 31, 15, 59, 59) / 1000);
  if (c === 'DEMO80') return { id: 1, name: '演示 8 折优惠', type: 2, value: 20, ended_at: end, limit_use_with_user: 1, limit_plan_ids: null, limit_period: null };
  if (c === 'DEMO5') return { id: 2, name: '演示立减 ¥5', type: 1, value: 500, ended_at: end, limit_use_with_user: null, limit_plan_ids: null, limit_period: null };
  // 只限 1 号季付、3 号月付：用来演示「不适用当前套餐时列出可用套餐」
  if (c === 'SUMMER') return { id: 3, name: '夏日 7 折', type: 2, value: 30, ended_at: end, limit_use_with_user: 1, limit_plan_ids: ['1', '3'], limit_period: ['quarter_price', 'month_price'], _only: [[1, 'quarter_price'], [3, 'month_price']] };
  // 抽奖中出的专属码（LT 开头）：演示时当作 8 折券
  if (/^LT[A-Z0-9]{8}$/.test(c)) return { id: 4, name: '抽奖 · 8 折年付券', type: 2, value: 20, ended_at: end, limit_use_with_user: 1, limit_plan_ids: null, limit_period: null };
  return null;
}

function demoGet(url) {
  const endpoint = url.pathname.replace('/api/v1/', '');
  switch (endpoint) {
    case 'guest/comm/config': case 'user/comm/config': return config;
    case 'guest/plan/fetch': case 'user/plan/fetch':
      return url.searchParams.get('id') ? examples.find(plan => plan.id === Number(url.searchParams.get('id'))) ?? examples[0] : examples;
    case 'user/info': return user;
    // 用户规模：其他状态（满员、人数未公开）在走查脚本里拦截接口模拟
    case 'guest/capacity': case 'user/capacity':
      return { enable: true, full: false, reason: null, limit: 350, show_numbers: true, total: 186, premium: 151, normal: 35, remaining: 164, updated_at: Math.floor(Date.now() / 1000), returning: true, new_buy_blocked: false };
    case 'user/checkLogin': return { is_login: true, is_admin: false };
    case 'user/getSubscribe':
      return { ...user, token: 'preview-only', subscribe_url: 'http://127.0.0.1:' + port + '/preview-subscription-disabled', reset_day: 25, next_reset_at: now + 25 * 86400, plan: examples.find(p => p.id === user.plan_id), traffic_pack: packInfo(), traffic_forecast: packForecast() };
    case 'user/traffic-pack/fetch': {
      const p = packInfo();
      return { ...p, reason: null, balance: Number(user.balance || 0), packs };
    }
    case 'user/getStat': return [orders.filter(o => o.status === 0).length, 1, 3];
    case 'user/notice/fetch':
      return [{ id: 1, title: '欢迎体验新版 iOS 风格界面', content: '<p>当前为本地演示环境，购买订阅支持优惠码（<code>DEMO80</code> / <code>DEMO5</code>）、下单、选择支付方式及扫码模拟确认。</p>', tags: [], show: 1, created_at: now, updated_at: now }];
    case 'user/server/fetch':
      // 演示：多个地区，新加坡 3 小时前掉线、台湾 2 天前掉线（看「最后在线」）
      return [
        ['日本住宅 IP 01 · 演示', 0], ['日本住宅 IP 02 · 演示', 0], ['美国住宅 IP · 演示', 0], ['香港机房节点 · 演示', 0],
        ['新加坡优化节点 · 演示', 3 * 3600], ['台湾家宽节点 · 演示', 2 * 86400], ['日本机房 · 演示', 0]
      ].map(([name, off], index) => ({
        id: index + 1, type: 'vless', name, rate: '1.0', tags: ['演示'], is_online: !off, cache_key: 'preview-' + index, last_check_at: now - (off || 30)
      }));
    case 'user/order/fetch': {
      const st = url.searchParams.get('status');
      return st !== null && st !== '' ? orders.filter(o => o.status === Number(st)) : orders;
    }
    case 'user/order/detail': {
      const no = url.searchParams.get('trade_no');
      const found = orders.find(o => o.trade_no === no) || orders[0];
      return { ...found, try_out_plan_id: 0 };
    }
    case 'user/order/check': {
      const no = url.searchParams.get('trade_no');
      const found = orders.find(o => o.trade_no === no);
      return found ? found.status : 0;
    }
    case 'user/order/getPaymentMethod': return paymentMethods.map(m => ({ max_amount: null, ...m }));
    case 'user/recharge/config': return { ...rechargeCfg, balance: user.balance, methods: paymentMethods };
    case 'user/recharge/check': {
      const r = recharges.find(x => x.trade_no === url.searchParams.get('trade_no'));
      return { status: r ? r.status : 0, balance: user.balance };
    }
    case 'user/recharge/fetch': return recharges.filter(r => r.status === 1 || r.payment_id);
    case 'user/invite/fetch': return { codes: [{ id: 1, code: 'DEMOONLY', status: 0, created_at: now, updated_at: now }], stat: [3, 800, 200, 10, 300], coupon: { code: 'DEMO9OFF', used_count: 1 } };
    case 'user/invite/details': return [
      { id: 2, trade_no: '2026121312345678901', order_amount: 3888, get_amount: 389, created_at: now - 86400 },
      { id: 1, trade_no: '2026120998765432101', order_amount: 6888, get_amount: 689, created_at: now - 5 * 86400 }
    ];
    case 'user/invite/rewards': return {
      summary: { reset_count: 1, reset_nearest_expires_at: now + 20 * 86400, reset_used_this_month: 0, reset_monthly_limit: 1, valid_days: 30,
        topup_count: 1, topup_total_amount: 20 * gb, topup_nearest_expires_at: now + 2 * 86400,
        next_reward_type: 'reset', max_hold: 3, min_paid_amount: 1000, topup_rate_percent: 10, topup_cap_gb: 100 },
      list: [
        { id: 3, type: 'topup', type_name: '流量加油包', amount: 20 * gb, amount_gb: 20, status: 0, status_name: '未使用', invitee_email: 'abc***@***', created_at: now - 28 * 86400, expires_at: now + 2 * 86400, used_at: null },
        { id: 2, type: 'reset', type_name: '重置卡', amount: 0, amount_gb: 0, status: 0, status_name: '未使用', invitee_email: 'zha***@***', created_at: now - 10 * 86400, expires_at: now + 20 * 86400, used_at: null },
        { id: 1, type: 'topup', type_name: '流量加油包', amount: 10 * gb, amount_gb: 10, status: 1, status_name: '已使用', invitee_email: 'lee***@***', created_at: now - 40 * 86400, expires_at: now - 10 * 86400, used_at: now - 35 * 86400 }
      ],
      total: 3
    };
    case 'user/ticket/fetch': return url.searchParams.get('id') ? ticket : [ticket];
    case 'user/knowledge/fetch': {
      const id = Number(url.searchParams.get('id'));
      if (id) return [article, ...extraArticles].find(a => a.id === id) ?? article;
      return { '开始使用': [article], '常见问题': extraArticles };
    }
    case 'user/stat/getTrafficLog':
      return Array.from({ length: 7 }, (_, index) => ({ d: (index + 1) * .4 * gb, u: .1 * gb, record_at: now - index * 86400, server_rate: 1 }));
    case 'user/getActiveSession': return demoSessions();
    case 'user/activity/fetch': return activities;
    case 'user/checkin/status': return checkinStatus();
    case 'user/speedNotice': return { active: false };
    // 首页引流：PREVIEW_TG_PROMO=claimed 预览已领取状态，=bound 预览已绑定未领取
    case 'user/telegram/couponPromo': {
      const mode = process.env.PREVIEW_TG_PROMO || '';
      return {
        enable: mode !== 'off', keyword: '优惠码', discount: '8 折', days: 7, plan_names: [],
        channel_url: 'https://t.me/starLink2817', group_url: 'https://t.me/demo_group', bot_username: 'StarLinkShopBot', bot_claim_url: 'https://t.me/StarLinkShopBot?start=coupon',
        bound: mode === 'bound' || mode === 'claimed',
        claim: mode === 'claimed' ? { code: 'TGK7QW3XRA', ended_at: now + 7 * 86400, state: 'unused', discount: '8 折' } : null
      };
    }
    case 'user/lottery/status': return lotteryStatus();
    // 节日活动：PREVIEW_CAMPAIGN=off 关闭；=live 圣诞闪购进行中；=spring / spring-live 新春主题
    case 'user/campaign/fetch': return campaignStatus();
    case 'user/lottery/records': return demoLottery.records.filter(r => r.prize_id);
    default: return undefined;
  }
}

// 演示登录设备：本机 + 几台其他设备（含一条升级前登录、没有设备信息的旧会话）
const demoNow = Math.floor(Date.now() / 1000);
let demoSessionList = [
  { id: 41, is_current: true, has_device_info: true, device: { type: 'phone', os: 'iPhone', browser: 'Safari', label: 'iPhone · Safari' }, ip: '203.0.113.24', login_ip: '203.0.113.24', region: '日本 东京都 东京', created_at: demoNow - 3 * 86400, last_used_at: demoNow },
  { id: 39, is_current: false, has_device_info: true, device: { type: 'desktop', os: 'Windows', browser: 'Chrome', label: 'Windows · Chrome' }, ip: '198.51.100.7', login_ip: '198.51.100.7', region: '中国 广东 深圳', created_at: demoNow - 9 * 86400, last_used_at: demoNow - 2 * 3600 },
  { id: 36, is_current: false, has_device_info: true, device: { type: 'desktop', os: 'Mac', browser: 'Edge', label: 'Mac · Edge' }, ip: '192.0.2.88', login_ip: '192.0.2.88', region: '日本 大阪府 大阪', created_at: demoNow - 20 * 86400, last_used_at: demoNow - 4 * 86400 },
  { id: 30, is_current: false, has_device_info: true, device: { type: 'phone', os: 'Pixel 8', browser: 'Chrome', label: 'Pixel 8 · Chrome' }, ip: '198.51.100.201', login_ip: '198.51.100.201', region: '美国 加利福尼亚 洛杉矶', created_at: demoNow - 60 * 86400, last_used_at: demoNow - 45 * 86400 },
  { id: 12, is_current: false, has_device_info: false, device: { type: 'unknown', os: null, browser: null, label: '未知设备' }, ip: null, login_ip: null, region: null, created_at: demoNow - 120 * 86400, last_used_at: demoNow - 100 * 86400 },
];
function demoSessions() { return demoSessionList; }

// 演示节日活动（冬日福利季）：主码 + 两场闪购 + Telegram 任务
const demoCampaign = { rewarded: false };
function campaignStatus() {
  const mode = process.env.PREVIEW_CAMPAIGN || '';
  if (mode === 'off') return { enable: false };
  const t = Math.floor(Date.now() / 1000);
  const live = mode === 'live';
  const xmasStart = live ? t - 3600 : t + 4 * 86400 + 17 * 3600 + 5 * 60 + 42;
  if (mode.startsWith('spring')) return springCampaign(t, mode === 'spring-live');
  return {
    enable: true, theme: 'winter', title: '星屿冬日福利季', subtitle: '圣诞与新年，一起过',
    start_at: t - 86400, end_at: t + 13 * 86400, now: t, popup: true, home: true, snow: true,
    music: { enable: true, url: '', start_at: 0, end_at: 0 },
    main: { code: 'WINTER26', discount: '8.5 折', title: '季付、半年付、年付通用', note: '每人 1 次 · 月付不参与', ended_at: t + 13 * 86400, periods: ['季付', '半年付', '年付'], plan_names: [], soldout: false },
    flashes: [
      { title: '圣诞场 · 精品 8 折', note: '群里提前 10 分钟公布口令', start_at: xmasStart, end_at: xmasStart + 2 * 86400, status: live ? 'ongoing' : 'upcoming', discount: '8 折', code: live ? 'XMAS80' : null, total: 50, remaining: live ? 32 : null, plan_names: live ? ['精品香港', '精品畅享'] : [] },
      { title: '元旦场 · 精品 8 折', note: '跨年夜开场，到 01.02 结束', start_at: xmasStart + 7 * 86400, end_at: xmasStart + 9 * 86400, status: 'upcoming', discount: '8 折', code: null, total: 50, remaining: null, plan_names: [] }
    ],
    giftcard_note: '礼品卡掉落：12.24、12.25、12.31、01.01 晚 8 点，每次 20 张，先到先得',
    telegram: { enable: true, bound: true, channel_url: 'https://t.me/starLink2817', group_url: 'https://t.me/demo_group', promo: true, promo_discount: '9 折', keyword: '优惠码', claimed: false, reward_chances: 2, rewarded: demoCampaign.rewarded },
    order_chances: [{ period: 'monthly', label: '月付', chances: 1 }, { period: 'quarterly', label: '季付', chances: 3 }, { period: 'yearly', label: '年付', chances: 10 }],
    version: 'demo1'
  };
}

// 新春主题：PREVIEW_CAMPAIGN=spring；spring-live 除夕场进行中
function springCampaign(t, live) {
  const eve = live ? t - 3600 : t + 6 * 86400 + 7 * 3600 + 28 * 60 + 9;
  return {
    enable: true, theme: 'spring', title: '星屿新春灯会', subtitle: '羊年顺意，网一直在', start_at: eve - 6 * 86400 - 20 * 3600, end_at: eve + 15 * 86400 + 4 * 3600 - 1, now: t,
    popup: true, home: true, snow: true, music: { enable: true, url: 'https://example.com/spring.mp3', start_at: 0, end_at: 0 },
    main: { code: 'SPRING27', discount: '8.8 折', title: '季付、半年付、年付通用', note: '每人 1 次 · 月付不参与', ended_at: eve + 15 * 86400, periods: ['季付', '半年付', '年付'], plan_names: [], soldout: false },
    flashes: [
      { title: '除夕场 · 精品 8 折', note: '群里提前 10 分钟公布口令', start_at: eve, end_at: eve + 2 * 86400, status: live ? 'ongoing' : 'upcoming', discount: '8 折', code: live ? 'CHUXI80' : null, total: 50, remaining: live ? 32 : null, plan_names: live ? ['精品香港', '精品畅享'] : [] },
      { title: '元宵场 · 精品 8 折', note: '收官场，到元宵当晚结束', start_at: eve + 14 * 86400, end_at: eve + 15 * 86400, status: 'upcoming', discount: '8 折', code: null, total: 50, remaining: null, plan_names: [] }
    ],
    giftcard_note: '红包卡掉落：除夕、初一、初五、元宵晚 8 点，每次 20 张，先到先得',
    telegram: { enable: true, bound: true, channel_url: 'https://t.me/starLink2817', group_url: 'https://t.me/demo_group', promo: true, promo_discount: '9 折', keyword: '优惠码', claimed: false, reward_chances: 2, rewarded: demoCampaign.rewarded },
    order_chances: [{ period: 'monthly', label: '月付', chances: 1 }, { period: 'quarterly', label: '季付', chances: 3 }, { period: 'yearly', label: '年付', chances: 10 }],
    version: 'spring1'
  };
}

// 演示抽奖：每天 1 次免费 + 2 次额外机会
const demoLottery = {
  used: 0,
  prizes: [
    { id: 1, name: '10 GB 抵扣流量', type: 'traffic', value: 10240, coupon_type: null, rarity: 'legendary', sold_out: false },
    { id: 2, name: '7 天会员', type: 'days', value: 7, coupon_type: null, rarity: 'epic', sold_out: false },
    { id: 3, name: '8 折年付券', type: 'coupon', value: 20, coupon_type: 2, rarity: 'rare', sold_out: false },
    { id: 4, name: '¥5 余额', type: 'balance', value: 500, coupon_type: null, rarity: 'rare', sold_out: false },
    { id: 5, name: '1 GB 抵扣流量', type: 'traffic', value: 1024, coupon_type: null, rarity: 'common', sold_out: false },
    { id: 6, name: '30 天会员', type: 'days', value: 30, coupon_type: null, rarity: 'legendary', sold_out: true },
    { id: 7, name: '500 MB 抵扣流量', type: 'traffic', value: 500, coupon_type: null, rarity: 'common', sold_out: false }
  ],
  records: [
    { id: 2, prize_id: 5, name: '1 GB 流量', type: 'traffic', detail: '已抵扣 1024 MB 已用流量（流量上限不变）', created_at: Math.floor(Date.now() / 1000) - 86400 },
    { id: 1, prize_id: null, name: '谢谢参与', type: 'none', detail: null, created_at: Math.floor(Date.now() / 1000) - 2 * 86400 }
  ]
};
function lotteryStatus() {
  const left = Math.max(0, 3 - demoLottery.used);
  return {
    enable: true, title: '幸运抽奖', start_at: null, end_at: Math.floor(Date.now() / 1000) + 9 * 86400 + 3600, running: true, reason: null,
    free_per_day: 1, daily_max: 10,
    chance: { free_left: demoLottery.used ? 0 : 1, extra_left: Math.max(0, 2 - Math.max(0, demoLottery.used - 1)), today_used: demoLottery.used, left },
    sources: { checkin: 1, order: 3, invite: 2 },
    prizes: demoLottery.prizes,
    records: demoLottery.records.slice(0, 10),
    recent_wins: [
      { user: 'j***@gmail.com', name: '7 天会员', created_at: Math.floor(Date.now() / 1000) - 120 },
      { user: 'l***@qq.com', name: '8 折年付券', created_at: Math.floor(Date.now() / 1000) - 600 },
      { user: 'm***@outlook.com', name: '1 GB 抵扣流量', created_at: Math.floor(Date.now() / 1000) - 1800 }
    ]
  };
}

// 演示签到：昨天签到后连续 3 天，今天还没签；签到后变成第 4 天
const demoCheckin = { streak: 3, checked: false, rewards: [100, 100, 200, 200, 300, 300, 1024] };
function checkinStatus() {
  const { streak, checked, rewards } = demoCheckin;
  const n = rewards.length;
  const pos = checked ? (streak - 1) % n : streak % n;
  return {
    enable: true, can_checkin: !checked, reason: null, reason_text: null, checked_today: checked, streak,
    today_reward_mb: rewards[pos], today_granted_mb: checked ? rewards[pos] : null,
    days: rewards.map((mb, i) => ({ day: i + 1, mb, state: i < pos ? 'done' : i === pos ? (checked ? 'done_today' : 'today') : 'todo' })),
    month_days: checked ? 9 : 8, month_granted_mb: 1500, used_mb: 41 * 1024
  };
}

async function handleApiPost(url, req, res) {
  const endpoint = url.pathname.replace('/api/v1/', '');
  const body = await readJsonBody(req);
  const ts = Math.floor(Date.now() / 1000);

  if (endpoint === 'user/removeActiveSession') {
    demoSessionList = demoSessionList.filter(x => String(x.id) !== String(body.session_id));
    res.end(JSON.stringify({ data: true }));
    return;
  }
  if (endpoint === 'user/removeOtherSessions') {
    const n = demoSessionList.filter(x => !x.is_current).length;
    demoSessionList = demoSessionList.filter(x => x.is_current);
    res.end(JSON.stringify({ data: n }));
    return;
  }

  if (endpoint === 'user/activity/track') {
    res.end(JSON.stringify({ data: true }));
    return;
  }

  if (endpoint === 'user/lottery/draw') {
    const st = lotteryStatus();
    if (st.chance.left <= 0) {
      res.statusCode = 400;
      res.end(JSON.stringify({ status: 'fail', message: '没有抽奖机会了' }));
      return;
    }
    demoLottery.used += 1;
    // 演示：第一次中 8 折券，第二次中 1 GB 流量，之后随机
    const pool = [...demoLottery.prizes, null, null];
    const prize = demoLottery.used === 1 ? demoLottery.prizes[1] : demoLottery.used === 2 ? demoLottery.prizes[4] : pool[Math.floor(Math.random() * pool.length)];
    const detail = !prize ? null : prize.type === 'coupon' ? 'LT' + Math.random().toString(36).slice(2, 10).toUpperCase()
      : prize.type === 'traffic' ? `已抵扣 ${prize.value} MB 已用流量（流量上限不变）` : prize.type === 'days' ? `到期时间已延长 ${prize.value} 天` : `余额 +¥${prize.value / 100}`;
    const record = { id: Date.now(), prize_id: prize ? prize.id : null, name: prize ? prize.name : '谢谢参与', type: prize ? prize.type : 'none',
      detail: prize && prize.type === 'coupon' ? '优惠码 ' + detail : detail, created_at: Math.floor(Date.now() / 1000) };
    demoLottery.records.unshift(record);
    const traffic = prize && prize.type === 'traffic' ? { used_before_mb: 41 * 1024, used_after_mb: 41 * 1024 - prize.value, limit_mb: 100 * 1024 } : null;
    const others = [...demoLottery.prizes.filter(p => !p.sold_out && (!prize || p.id !== prize.id)), ...(prize ? [null] : [])].sort(() => Math.random() - 0.5).slice(0, 2);
    res.end(JSON.stringify({ data: { record, traffic, others, message: prize ? `恭喜抽中 ${prize.name}` : '差一点点，下次好运', status: lotteryStatus() } }));
    return;
  }

  if (endpoint === 'user/campaign/telegramReward') {
    demoCampaign.rewarded = true;
    res.end(JSON.stringify({ data: { chances: 2 } }));
    return;
  }
  if (endpoint === 'user/checkin') {
    if (demoCheckin.checked) {
      res.statusCode = 400;
      res.end(JSON.stringify({ status: 'fail', message: '今天已经签到过了' }));
      return;
    }
    demoCheckin.checked = true;
    demoCheckin.streak += 1;
    const st = checkinStatus();
    res.end(JSON.stringify({ data: { message: `签到成功，已抵扣 ${st.today_reward_mb} MB 已用流量（流量上限不变）`, streak: st.streak, reward_mb: st.today_reward_mb, granted_mb: st.today_reward_mb, status: st } }));
    return;
  }

  if (endpoint === 'user/coupon/check') {
    const c = checkCoupon(body.code);
    if (!c) {
      res.statusCode = 400;
      res.end(JSON.stringify({ status: 'fail', message: '优惠券无效（可输入 DEMO80、DEMO5 或 SUMMER 测试）' }));
      return;
    }
    if (c._only && !c._only.some(([pid, per]) => pid === Number(body.plan_id) && per === body.period)) {
      const alternatives = c._only
        .filter(([pid, per]) => !(pid === Number(body.plan_id) && per === body.period))
        .map(([pid, per]) => {
          const p = examples.find(x => x.id === pid);
          const price = Number(p[per]);
          return { plan_id: pid, plan_name: p.name, period: per, price, payable: price - Math.round(price * c.value / 100) };
        });
      res.statusCode = 400;
      res.end(JSON.stringify({ status: 'fail', message: c._only.some(([pid]) => pid === Number(body.plan_id)) ? '此优惠券无法用于该付款周期' : '该订阅无法使用此优惠码',
        data: { reason: 'not_applicable', coupon: { name: c.name, type: c.type, value: c.value }, alternatives } }));
      return;
    }
    const { _only, ...pub } = c;
    res.end(JSON.stringify({ data: pub }));
    return;
  }

  if (endpoint === 'user/order/preview') {
    // 演示：当前是 2 号套餐（200G 月付），换小流量月付算降级被拒，换大套餐按剩余价值折抵（封顶一半）
    const plan = examples.find(p => p.id === Number(body.plan_id));
    if (!plan || plan[body.period] == null) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '套餐或周期无效' }));
      return;
    }
    const original = Number(plan[body.period]);
    const isReset = body.period === 'reset_price';
    const isOneTime = body.period === 'onetime_price';
    if (!isReset && !isOneTime && plan.id !== user.plan_id && plan.transfer_enable * gb < user.transfer_enable) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '当前订阅未到期，不支持降级更换套餐，请到期后再购买或联系客服' }));
      return;
    }
    let coupon = 0;
    if (body.coupon_code) {
      const c = checkCoupon(body.coupon_code);
      if (c) coupon = c.type === 1 ? Math.min(original, c.value) : Math.round(original * (c.value / 100));
    }
    const type = isReset ? 4 : plan.id === user.plan_id ? 2 : 3;
    const afterCoupon = original - coupon;
    const surplus = type === 3 ? Math.min(1200, Math.floor(afterCoupon / 2)) : 0;
    const total = afterCoupon - surplus;
    const balance = Math.min(Number(user.balance || 0), total);
    res.end(JSON.stringify({ data: {
      type, original_amount: original, coupon_amount: coupon, vip_amount: 0,
      surplus_amount: surplus, balance_amount: balance, payable_amount: total - balance
    } }));
    return;
  }

  if (endpoint === 'user/order/save') {
    const pending = orders.find(o => o.status === 0);
    if (pending) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '您有未付款或开通中的订单，请稍后再试或将其取消' }));
      return;
    }
    const plan = examples.find(p => p.id === Number(body.plan_id));
    if (!plan || plan[body.period] == null) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '套餐或周期无效' }));
      return;
    }
    const base = Number(plan[body.period]);
    let discountAmount = 0;
    if (body.coupon_code) {
      const c = checkCoupon(body.coupon_code);
      if (!c) {
        res.statusCode = 400;
        res.end(JSON.stringify({ message: '优惠券无效（可输入 DEMO80 或 DEMO5 测试）' }));
        return;
      }
      discountAmount = c.type === 1 ? Math.min(base, c.value) : Math.round(base * (c.value / 100));
    }
    const surplusAmount = plan.id === user.plan_id ? 0 : Math.min(1200, Math.floor((base - discountAmount) / 2)); // 与 user/order/preview 一致
    const totalAmount = Math.max(0, base - discountAmount - surplusAmount);
    const tradeNo = 'DEMO' + Date.now();
    orders.unshift({
      id: orders.length + 1, trade_no: tradeNo, plan_id: plan.id, plan, period: body.period,
      total_amount: totalAmount, balance_amount: 0, discount_amount: discountAmount, surplus_amount: surplusAmount,
      refund_amount: 0, handling_amount: null, status: 0, type: plan.id === user.plan_id ? 2 : 3, created_at: ts, updated_at: ts, paid_at: null, payment: null
    });
    res.end(JSON.stringify({ data: tradeNo }));
    return;
  }

  if (endpoint === 'user/traffic-pack/save') {
    const pack = packs.find(p => p.id === Number(body.pack_id));
    const blocked = orders.some(o => o.status === 0) ? '您有未付款或开通中的订单，请稍后再试或将其取消' : !pack ? '该加油包已下架或不适用于当前套餐' : null;
    if (blocked) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: blocked }));
      return;
    }
    const tradeNo = 'DEMO' + Date.now();
    orders.unshift({
      id: orders.length + 1, trade_no: tradeNo, plan_id: 2, plan: examples[1], period: 'traffic_pack', pack_id: pack.id, pack_gb: pack.traffic_gb,
      total_amount: pack.price, balance_amount: 0, discount_amount: null, surplus_amount: null,
      handling_amount: null, status: 0, type: 5, created_at: ts, updated_at: ts, paid_at: null, payment: null
    });
    res.end(JSON.stringify({ data: tradeNo }));
    return;
  }

  if (endpoint === 'user/order/checkout') {
    const order = orders.find(o => o.trade_no === body.trade_no && o.status === 0);
    if (!order) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '订单不存在或已支付' }));
      return;
    }
    if (order.total_amount <= 0) {
      payPack(order);
      order.status = 3;
      order.paid_at = ts;
      res.end(JSON.stringify({ type: -1, data: true }));
      return;
    }
    const m = paymentMethods.find(x => x.id === Number(body.method));
    if (!m) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '支付方式不可用' }));
      return;
    }
    order.payment_id = m.id;
    order.payment = m;
    const payUrl = `http://127.0.0.1:${port}/demo-pay?trade_no=${encodeURIComponent(order.trade_no)}`;
    res.end(JSON.stringify({ type: m.id === 2 ? 1 : 0, data: payUrl }));
    return;
  }

  if (endpoint === 'user/recharge/save') {
    const amount = Number(body.amount);
    if (!(amount >= rechargeCfg.min && amount <= rechargeCfg.max)) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '充值金额需在 ¥10 到 ¥1000 之间' }));
      return;
    }
    const r = { trade_no: 'R' + Date.now(), amount, bonus_amount: rechargeBonus(amount), status: 0, payment_id: null, created_at: ts, paid_at: null };
    recharges.unshift(r);
    res.end(JSON.stringify({ data: { trade_no: r.trade_no, amount: r.amount, bonus_amount: r.bonus_amount } }));
    return;
  }

  if (endpoint === 'user/recharge/checkout') {
    const r = recharges.find(x => x.trade_no === body.trade_no && x.status === 0);
    const m = paymentMethods.find(x => x.id === Number(body.method));
    if (!r || !m) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: r ? '支付方式不可用' : '充值单不存在' }));
      return;
    }
    r.payment_id = m.id;
    const payUrl = `http://127.0.0.1:${port}/demo-pay?trade_no=${encodeURIComponent(r.trade_no)}`;
    res.end(JSON.stringify({ type: m.id === 2 ? 1 : 0, data: payUrl }));
    return;
  }

  if (endpoint === 'user/order/cancel') {
    const order = orders.find(o => o.trade_no === body.trade_no && o.status === 0);
    if (!order) {
      res.statusCode = 400;
      res.end(JSON.stringify({ message: '只可以取消待支付订单' }));
      return;
    }
    order.status = 2;
    order.updated_at = ts;
    res.end(JSON.stringify({ data: true }));
    return;
  }

  res.statusCode = 403;
  res.end(JSON.stringify({ code: 403, message: '本地演示支持订阅下单/优惠券/支付交互，暂不支持该操作。' }));
}

http.createServer(async (req, res) => {
  try {
    const url = new URL(req.url, 'http://localhost');
    res.setHeader('Cache-Control', 'no-store');
    if (url.pathname.startsWith('/api/')) {
      res.setHeader('Content-Type', 'application/json; charset=utf-8');
      if (req.method === 'POST') {
        await handleApiPost(url, req, res);
        return;
      }
      const data = req.method === 'GET' ? demoGet(url) : undefined;
      if (data !== undefined) {
        res.end(JSON.stringify({ data, total: Array.isArray(data) ? data.length : undefined }));
      } else {
        res.statusCode = 403;
        res.end(JSON.stringify({ code: 403, message: '本地演示暂不支持该接口。' }));
      }
      return;
    }
    if (url.pathname === '/demo-pay') {
      const no = url.searchParams.get('trade_no');
      const order = orders.find(o => o.trade_no === no);
      if (order && order.status === 0) {
        payPack(order);
        order.status = 3;
        order.paid_at = Math.floor(Date.now() / 1000);
      }
      const recharge = recharges.find(r => r.trade_no === no);
      if (recharge && recharge.status === 0) {
        recharge.status = 1;
        recharge.paid_at = Math.floor(Date.now() / 1000);
        user.balance = Number(user.balance || 0) + recharge.amount + recharge.bonus_amount;
      }
      res.setHeader('Content-Type', 'text/html; charset=utf-8');
      res.end('<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>模拟支付完成</title></head><body style="font-family:system-ui;background:#f2f2f7;display:grid;place-items:center;min-height:100vh;margin:0"><div style="background:#fff;padding:28px 32px;border-radius:20px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.08)"><div style="font-size:36px">✅</div><h2 style="margin:10px 0 6px">模拟支付已确认</h2><p style="color:#666;font-size:14px">原页面将在 3 秒内自动更新订单状态，你可以关闭此标签页。</p></div></body></html>');
      return;
    }
    if (url.pathname.startsWith('/theme/Xboard/assets/')) {
      const asset = path.resolve(root, url.pathname.slice('/theme/Xboard/'.length));
      if (!asset.startsWith(root + path.sep)) { res.writeHead(403).end(); return; }
      const ctype = asset.endsWith('.js')
        ? 'application/javascript; charset=utf-8'
        : asset.endsWith('.css')
          ? 'text/css; charset=utf-8'
          : asset.endsWith('.svg')
            ? 'image/svg+xml'
            : 'application/octet-stream';
      res.setHeader('Content-Type', ctype);
      res.end(await fs.readFile(asset));
      return;
    }
    // 品牌 logo / favicon 放在 public/ 下，线上由 Web 服务器直接返回
    if (url.pathname === '/favicon.ico' || url.pathname.startsWith('/brand/')) {
      const pub = path.resolve(root, '../../public');
      const asset = path.resolve(pub, url.pathname.slice(1));
      if (!asset.startsWith(pub + path.sep)) { res.writeHead(403).end(); return; }
      const ext = path.extname(asset);
      res.setHeader('Content-Type', ext === '.css' ? 'text/css; charset=utf-8' : ext === '.png' ? 'image/png' : ext === '.ico' ? 'image/x-icon' : 'application/octet-stream');
      res.end(await fs.readFile(asset));
      return;
    }
    if (url.pathname !== '/') { res.writeHead(404).end('Not found'); return; }
    const demo = url.searchParams.has('demo');
    const html = await render(demo ? 'dashboard' : 'landing');
    const state = demo
      ? '<script>localStorage.setItem("VUE_NAIVE_ACCESS_TOKEN",JSON.stringify({value:"local-preview-only",time:Date.now(),expire:Date.now()+86400000}));</script>'
      : '<script>localStorage.removeItem("VUE_NAIVE_ACCESS_TOKEN");document.cookie="sl_logged_in=;path=/;max-age=0";</script>';
    const notice = '<aside style="position:relative;z-index:10000;background:#e8edf3;color:#636970;padding:9px 20px;text-align:center;font:13px/1.6 system-ui">本地演示预览 · 订阅下单支持优惠码 <code>DEMO80</code> / <code>DEMO5</code> 与支付/取消交互　<a href="/" style="color:#0066cc">首页</a>　<a href="/#/login" style="color:#0066cc">登录页</a>　<a href="/?demo=1#/dashboard" style="color:#0066cc">控制台</a>　<a href="/?demo=1#/plan" style="color:#0066cc">订阅商店</a></aside>';
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    const locale = '<script>if(!localStorage.getItem("VUE_NAIVE_LOCALE"))localStorage.setItem("VUE_NAIVE_LOCALE",JSON.stringify({value:"zh-CN",time:Date.now(),expire:null}));</script>';
    res.end(html.replace(/<body[^>]*>/, tag => tag + locale + state + notice));
  } catch (error) {
    res.writeHead(500, { 'Content-Type': 'text/plain; charset=utf-8' }).end(error.message);
  }
}).listen(port, '127.0.0.1', () => console.log(`Local: http://127.0.0.1:${port}`));
