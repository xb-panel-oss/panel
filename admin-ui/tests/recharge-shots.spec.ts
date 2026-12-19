// 生成余额充值页截图（不参与 CI）：SHOTS_DIR=... npx playwright test tests/recharge-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const config = {
  enable: true, min: 1000, max: 100000, presets: [1000, 3000, 5000, 10000, 20000, 50000],
  bonus: [{ amount: 10000, bonus: 500 }, { amount: 20000, bonus: 1500 }, { amount: 50000, bonus: 5000 }],
  payment_ids: [1, 3],
  payments: [
    { id: 1, name: '支付宝', payment: 'Zhiyishou', enable: true },
    { id: 2, name: '易彩（随机立减）', payment: 'EPay', enable: true },
    { id: 3, name: 'USDT', payment: 'CoinRemitter', enable: true },
    { id: 4, name: '旧通道', payment: 'EPay', enable: false },
  ],
};
const amounts = [3000, 12000, 0, 4500, 8000, 0, 15000, 9000, 26000, 5000, 0, 7000, 31000, 11000];
const stats = {
  today_amount: 11000, today_count: 3, month_amount: 486000, month_bonus: 18500, month_count: 61, month_users: 38, pending_count: 4,
  series: Array.from({ length: 30 }, (_, i) => ({ date: new Date((now - (29 - i) * 86400) * 1000).toISOString().slice(0, 10), amount: amounts[i % amounts.length] })),
};
const emails = ['lily@example.com', 'tom.w@example.com', 'k9@example.com', 'mika@example.com', 'zhang.san@example.com'];
const rows = Array.from({ length: 10 }, (_, i) => {
  const amount = [10000, 5000, 20000, 3000, 50000][i % 5];
  return {
    id: 100 - i, user_id: 2000 + i, email: emails[i % emails.length], trade_no: `20261218${String(103045 + i * 77).padStart(6, '0')}88123${i}`,
    amount, bonus_amount: amount >= 50000 ? 5000 : amount >= 20000 ? 1500 : amount >= 10000 ? 500 : 0,
    handling_amount: i % 3 === 2 ? 150 : null, payment: i % 3 === 2 ? 'USDT' : '支付宝', status: 1, callback_no: `2026121822001${i}`,
    paid_at: now - i * 3700, created_at: now - i * 3700 - 40,
  };
});

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    if (path === '/recharge/fetch') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: rows, total: 61 }) });
    const data = path === '/recharge/config' ? config : path === '/recharge/stats' ? stats : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`余额充值 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme !== 'soft') return;
    await setup(page, theme);
    if (!isMobile) await page.setViewportSize({ width: 1440, height: 1500 });
    await page.goto('/assets/admin-next/#/recharge');
    await page.locator('.rc-rules').waitFor();
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${DIR}/后台-${isMobile ? '手机-' : ''}余额充值-${label}.png`, fullPage: isMobile });
  });
}
