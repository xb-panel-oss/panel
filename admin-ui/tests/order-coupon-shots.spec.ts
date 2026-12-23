// 生成「订单优惠码和来源」截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/order-coupon-shots.spec.ts
import { test, expect } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const src = (key: string, label: string, detail: string | null = null) => ({ key, label, detail });
const coupon = (id: number, code: string | null, name: string | null, type: number | null, value: number | null, sources: ReturnType<typeof src>[]) => ({ id, code, name, type, value, sources });
const coupons = [
  coupon(1, 'K7QW2MZX', '好友9折邀请码', 2, 10, [src('invite', '好友邀请码', 'alice@example.com')]),
  coupon(2, 'TG8H3KPA', 'TG 群专属 9 折 · 用户 12', 2, 10, [src('telegram', 'Telegram 群领取')]),
  coupon(3, 'LTB5N8XQ2C', '抽奖 · 8 折优惠券 · 用户 13', 2, 20, [src('lottery', '抽奖中奖', '8 折优惠券')]),
  null,
  coupon(5, 'NY2027', '元旦主会场', 2, 15, [src('campaign', '节日活动', '季付、半年付、年付通用'), src('activity', '活动中心', '元旦限时 85 折')]),
  coupon(6, 'TRIALUP8', '体验升级 8 折', 2, 20, [src('trial_mail', '体验升级邮件')]),
  coupon(7, 'VIP5', '老客立减', 1, 500, [src('admin', '后台创建')]),
  coupon(8, null, null, null, null, [src('deleted', '优惠码已删除')]),
];
const orders = coupons.map((c, i) => ({
  id: i + 1, user_id: 10 + i, plan_id: 1, plan: { id: 1, name: i % 2 ? '精品 100G' : '标准套餐' }, trade_no: `20261223${String(i).repeat(8)}a1b2`, period: ['month_price', 'quarter_price'][i % 2],
  type: 1 + (i % 2), status: i === 1 ? 0 : 3, total_amount: 2250 + i * 900, discount_amount: c ? 250 + i * 100 : 0, commission_balance: i % 3 ? 0 : 450, commission_status: 0, invite_user_id: null,
  coupon_id: c?.id ?? null, coupon: c, created_at: now - i * 5400, updated_at: now, paid_at: now,
}));
const users = orders.map((o) => ({ id: o.user_id, email: `user${o.user_id}@example.com` }));

for (const [name, theme, width] of [['电脑-soft', 'soft', 1440], ['电脑-classic', 'classic', 1440], ['电脑-dark', 'dark', 1440], ['手机-soft', 'soft', 390]] as const) {
  test(name, async ({ browser }) => {
    const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 2, baseURL: 'http://127.0.0.1:4173', locale: 'zh-CN' });
    await page.addInitScript((t) => {
      localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
      localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
    }, theme);
    await page.route('**/api/v2/**', (route) => {
      const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
      const map: Record<string, unknown> = {
        '/user/info': { data: { email: 'admin@example.com', is_admin: true } },
        '/security/me': { data: { id: 1, email: 'admin@example.com', super: true, modules: [] } },
        '/order/fetch': { data: orders, total: orders.length },
        '/order/detail': { data: { ...orders[0], user: users[0] } },
        '/user/fetch': { data: users, total: users.length },
      };
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(map[path] ?? { data: [] }) });
    });
    await page.goto('/assets/admin-next/#/orders');
    await expect(page.getByText('K7QW2MZX')).toBeVisible();
    await page.waitForTimeout(400);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
    const wrap = await page.locator('.table-wrap').evaluate((e) => e.scrollWidth - e.clientWidth);
    console.log(name, '表格横向溢出', wrap);
    await page.screenshot({ path: `${DIR}/列表-${name}.png`, fullPage: true });
    await page.locator('tbody tr').first().locator('.plan-chip').click();
    await expect(page.getByRole('dialog')).toContainText('好友邀请码');
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${DIR}/详情-${name}.png` });
    await page.close();
  });
}
