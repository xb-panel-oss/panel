// 生成后台第二轮第一档（账号安全、余额流水、退款、订阅拉取）截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/security-shots.spec.ts
import { test, type Page } from '@playwright/test';
import qr from './qr-fixture.json' with { type: 'json' };

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const UA_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
const UA_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

const loginLogs = [
  { id: 9, user_id: 1, email: 'admin@example.com', ip: '203.0.113.24', region: '日本 东京都', ua: UA_MAC, method: '2fa', method_name: '后台两步验证', success: true, is_admin: true, created_at: now - 120 },
  { id: 8, user_id: 1, email: 'admin@example.com', ip: '203.0.113.24', region: '日本 东京都', ua: UA_MAC, method: 'password', method_name: '密码登录', success: true, is_admin: true, created_at: now - 130 },
  { id: 7, user_id: 1, email: 'admin@example.com', ip: '198.51.100.77', region: '中国 广东省 深圳市', ua: UA_IOS, method: 'password', method_name: '密码登录', success: false, is_admin: true, created_at: now - 3600 * 5 },
  { id: 6, user_id: 1, email: 'admin@example.com', ip: '198.51.100.77', region: '中国 广东省 深圳市', ua: UA_IOS, method: 'password', method_name: '密码登录', success: false, is_admin: true, created_at: now - 3600 * 5 - 40 },
  { id: 5, user_id: 2, email: 'ops@example.com', ip: '203.0.113.90', region: '新加坡', ua: UA_MAC, method: 'password', method_name: '密码登录', success: true, is_admin: true, created_at: now - 86400 * 2 },
];
const balanceLogs = [
  { id: 30, user_id: 11, email: 'lily@example.com', type: 'gift_card', type_name: '礼品卡', amount: 6000, balance_before: 0, balance_after: 6000, trade_no: null, operator_id: null, operator_email: null, remark: '兑换礼品卡 GC-8K2M', created_at: now - 300 },
  { id: 29, user_id: 12, email: 'tom@example.com', type: 'order_deduct', type_name: '下单抵扣', amount: -1500, balance_before: 1500, balance_after: 0, trade_no: '2026121611000023', operator_id: null, operator_email: null, remark: '下单时用余额抵扣', created_at: now - 1800 },
  { id: 28, user_id: 13, email: 'mia@example.com', type: 'commission', type_name: '佣金入账', amount: 480, balance_before: 1200, balance_after: 1680, trade_no: '2026121610000045', operator_id: null, operator_email: null, remark: '邀请佣金（已关闭提现，直接入余额）', created_at: now - 3600 * 3 },
  { id: 27, user_id: 14, email: 'jack@example.com', type: 'admin', type_name: '后台调整', amount: 1000, balance_before: 0, balance_after: 1000, trade_no: null, operator_id: 1, operator_email: 'admin@example.com', remark: '节点故障补偿', created_at: now - 3600 * 7 },
  { id: 26, user_id: 15, email: 'ann@example.com', type: 'gift_card', type_name: '礼品卡', amount: 2000, balance_before: 300, balance_after: 2300, trade_no: null, operator_id: null, operator_email: null, remark: '兑换礼品卡 GIFT-8K2D-QX7P', created_at: now - 86400 },
  { id: 25, user_id: 16, email: 'leo@example.com', type: 'lottery', type_name: '抽奖奖品', amount: 500, balance_before: 0, balance_after: 500, trade_no: null, operator_id: null, operator_email: null, remark: '抽中奖品：5 元余额', created_at: now - 86400 * 2 },
  { id: 24, user_id: 17, email: 'zoe@example.com', type: 'commission_transfer', type_name: '佣金转余额', amount: 3600, balance_before: 0, balance_after: 3600, trade_no: null, operator_id: null, operator_email: null, remark: '佣金转入余额', created_at: now - 86400 * 3 },
  { id: 23, user_id: 12, email: 'tom@example.com', type: 'order_cancel', type_name: '取消订单退回', amount: 1500, balance_before: 0, balance_after: 1500, trade_no: '2026121309000011', operator_id: null, operator_email: null, remark: '取消订单，退回下单时抵扣的余额', created_at: now - 86400 * 4 },
];
const balanceStats = {
  income: 1508000, expense: -623000, count: 412, total_balance: 3862000,
  type_names: { admin: '后台调整', order_deduct: '下单抵扣', order_cancel: '取消订单退回', surplus: '升级折抵返还', commission: '佣金入账', commission_transfer: '佣金转余额', gift_card: '礼品卡', lottery: '抽奖奖品', other: '其他' },
  types: [
    { type: 'commission', type_name: '佣金入账', count: 120, income: 520000, expense: 0 },
    { type: 'gift_card', type_name: '礼品卡', count: 64, income: 380000, expense: 0 },
    { type: 'order_deduct', type_name: '下单抵扣', count: 142, income: 0, expense: -598000 },
    { type: 'commission_transfer', type_name: '佣金转余额', count: 31, income: 260000, expense: 0 },
    { type: 'admin', type_name: '后台调整', count: 22, income: 210000, expense: -25000 },
    { type: 'lottery', type_name: '抽奖奖品', count: 28, income: 14000, expense: 0 },
    { type: 'gift_card', type_name: '礼品卡', count: 5, income: 124000, expense: 0 },
  ],
};
const subs = [
  { user_id: 21, email: 'share-king@example.com', banned: false, device_limit: 3, ip_count: 37, pulls: 52, last_at: now - 240, sample_ips: ['203.0.113.11', '198.51.100.3', '192.0.2.44', '203.0.113.90', '198.51.100.120', '192.0.2.8', '203.0.113.200', '198.51.100.9'], regions: ['中国 广东省 广州市', '中国 浙江省 杭州市', '中国 四川省 成都市', '美国 Cloudflare'] },
  { user_id: 22, email: 'reseller88@example.com', banned: false, device_limit: 2, ip_count: 14, pulls: 19, last_at: now - 3600, sample_ips: ['203.0.113.21', '198.51.100.31', '192.0.2.61'], regions: ['中国 江苏省 南京市', '中国 上海 上海市'] },
  { user_id: 23, email: 'travel@example.com', banned: false, device_limit: null, ip_count: 6, pulls: 7, last_at: now - 7200, sample_ips: ['203.0.113.5', '198.51.100.6'], regions: ['日本 东京都', '中国 香港'] },
];
const userSubs = {
  ips_24h: 7, ips_7d: 12,
  list: [
    { id: 1, ip: '203.0.113.11', region: '中国 广东省 广州市', client: 'Clash Verge', ua: 'clash-verge/v2.0.3', created_at: now - 240 },
    { id: 2, ip: '198.51.100.3', region: '中国 浙江省 杭州市', client: 'Shadowrocket', ua: 'Shadowrocket/2070 CFNetwork/1568 Darwin/24.1.0', created_at: now - 1800 },
    { id: 3, ip: '192.0.2.44', region: '中国 四川省 成都市', client: 'v2rayNG', ua: 'v2rayNG/1.9.30', created_at: now - 3600 * 2 },
    { id: 4, ip: '203.0.113.90', region: '中国 北京 北京市', client: 'FlClash', ua: 'FlClash/v0.8.70 clash-verge Platform/android', created_at: now - 3600 * 4 },
    { id: 5, ip: '198.51.100.120', region: '美国 Cloudflare', client: 'sing-box', ua: 'SFA/1.10.1 (sing-box 1.10.1)', created_at: now - 3600 * 9 },
  ],
};
const user = {
  id: 21, email: 'share-king@example.com', balance: 15, commission_balance: 0, commission_type: 0, commission_rate: null, discount: null, plan_id: 2, plan: { id: 2, name: '标准套餐' }, group: { id: 1, name: '默认' },
  expired_at: now + 86400 * 40, transfer_enable: 200 * 1073741824, u: 3 * 1073741824, d: 41 * 1073741824, device_limit: 3, speed_limit: null, online_count: 2, t: now - 60, banned: false,
  uuid: '7f3c1a2e-5d0b-4c11-9b77-2a1d3e4f5a6b', token: 'a1b2c3d4e5f6', created_at: now - 86400 * 90, last_login_at: now - 3600, invite_user: null, remarks: null, is_admin: false, is_staff: false,
};

const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';
const userLogins = [
  ['token', '自动登录', true, 3600, '203.0.113.11', '中国 广东省 广州市', PHONE],
  ['token', '自动登录', true, 3600 * 26, '203.0.113.11', '中国 广东省 广州市', PHONE],
  ['password', '密码登录', true, 3600 * 50, '198.51.100.3', '中国 浙江省 杭州市', PC],
  ['password', '密码登录', false, 3600 * 50 + 40, '198.51.100.3', '中国 浙江省 杭州市', PC],
  ['token', '自动登录', true, 3600 * 75, '203.0.113.11', '中国 广东省 广州市', PHONE],
  ['mail_link', '邮件链接登录', true, 86400 * 5, '203.0.113.11', '中国 广东省 广州市', PHONE],
].map(([method, method_name, success, ago, ip, region, ua], i) => ({ id: 100 - i, user_id: 21, email: 'share-king@example.com', method, method_name, success, ip, region, ua, is_admin: false, created_at: now - Number(ago) }));

async function setup(page: Page, theme: string, opts: { twoFactor?: 'off' | 'on' | 'pending' } = {}) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    if (opts.twoFactor === 'pending' && path !== '/user/info') {
      return route.fulfill({ status: 403, contentType: 'application/json', body: JSON.stringify({ message: '请先完成两步验证', two_factor_required: true }) });
    }
    const map: Record<string, unknown> = {
      '/user/info': { email: 'admin@example.com', is_admin: true },
      '/security/2fa/status': { enabled: opts.twoFactor === 'on', enabled_at: now - 86400 * 3, email: 'admin@example.com' },
      '/security/2fa/setup': { secret: qr.secret, otpauth_url: 'otpauth://totp/x', qr_svg: qr.svg, expires_in: 600 },
      '/security/settings': { admin_ip_whitelist: '203.0.113.0/24\n198.51.100.7', admin_login_alert: true, telegram_enabled: true, telegram_bound: true, current_ip: '203.0.113.24' },
      '/balance/stats': balanceStats,
      '/risk/subscribe': subs,
      '/risk/shared': [], '/risk/traffic': [], '/risk/invite': [], '/risk/register-ip': [],
      '/user/getUserInfoById': user,
      '/user/subscribeLog': userSubs,
      '/user/nodeConnectionLog': { ips_24h: 0, ips_7d: 0, list: [] },
      '/alert/fetch': [],
      '/plan/fetch': [{ id: 2, name: '标准套餐', prices: {} }],
      '/server/group/fetch': [{ id: 1, name: '默认' }],
      '/user/timeline': [],
    };
    if (path === '/security/login-log') {
      const rows = url.searchParams.get('user_id') ? loginLogs.slice(1, 4) : loginLogs;
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: rows, total: rows.length }) });
    }
    if (path === '/user/loginLog') {
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: userLogins, total: 23 }) });
    }
    if (path === '/balance/logs') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: balanceLogs, total: 412 }) });
    if (path === '/user/fetch') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [user], total: 1 }) });
    const data = path in map ? map[path] : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

const settle = (page: Page) => page.waitForTimeout(400);

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`截图 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile) {
      if (theme !== 'soft') return;
      await setup(page, theme);
      await page.goto('/assets/admin-next/#/security');
      await page.getByText('开启两步验证').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-账号安全-${label}.png`, fullPage: true });
      await page.goto('/assets/admin-next/#/balance-logs');
      await page.getByText('lily@example.com').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-余额流水-${label}.png`, fullPage: true });
      await page.goto('/assets/admin-next/#/risk?tab=subscribe');
      await page.getByText('share-king@example.com').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-订阅泄露-${label}.png`, fullPage: true });
      await page.goto('/assets/admin-next/#/users');
      await page.getByText('share-king@example.com').first().click();
      await page.getByRole('tab', { name: '登录日志' }).click();
      await page.getByText('邮件链接登录').waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-用户详情-登录日志-${label}.png` });
      return;
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/security');
    await page.getByRole('button', { name: '开启两步验证' }).click();
    await page.locator('.sec-qr svg').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/账号安全-开启两步验证-${label}.png`, fullPage: true });

    await page.goto('/assets/admin-next/#/balance-logs');
    await page.getByText('lily@example.com').first().waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/余额流水-${label}.png`, fullPage: true });

    await page.goto('/assets/admin-next/#/risk?tab=subscribe');
    await page.getByText('share-king@example.com').first().waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/异常用户-订阅泄露-${label}.png`, fullPage: true });

    await page.goto('/assets/admin-next/#/users');
    await page.getByText('share-king@example.com').first().click();
    await page.getByRole('tab', { name: '登录日志' }).click();
    await page.getByText('邮件链接登录').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/用户详情-登录日志-${label}.png` });

    if (theme === 'soft') {
      await page.goto('about:blank');
      await page.goto('/assets/admin-next/#/users');
      await page.getByText('share-king@example.com').first().click();
      await page.getByRole('tab', { name: '订阅与连接' }).click();
      await page.getByText('订阅拉取', { exact: true }).click();
      await page.getByText('7 天内不同 IP').waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/用户详情-订阅拉取-${label}.png` });
    }
  });
}

test('截图 两步验证登录页', async ({ page, isMobile }) => {
  if (isMobile) return;
  await page.setViewportSize({ width: 1440, height: 900 });
  await setup(page, 'soft', { twoFactor: 'pending' });
  await page.goto('/assets/admin-next/#/');
  await page.getByText('两步验证').first().waitFor();
  await settle(page);
  await page.screenshot({ path: `${DIR}/登录-两步验证.png` });
  await page.unroute('**/api/v2/**');
  await setup(page, 'soft', { twoFactor: 'on' });
  await page.goto('about:blank');
  await page.goto('/assets/admin-next/#/security');
  await page.getByText('已开启两步验证').first().waitFor();
  await settle(page);
  await page.screenshot({ path: `${DIR}/账号安全-已开启.png`, fullPage: true });
});
