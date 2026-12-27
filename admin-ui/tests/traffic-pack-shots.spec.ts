// 生成流量加油包页截图（不参与 CI）：SHOTS_DIR=... npx playwright test tests/traffic-pack-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const plan = (id: number, name: string, gb: number, monthly: number, premium = false) => ({ id, name, transfer_enable: gb, monthly, show: true, tags: premium ? ['精品线路'] : [] });
const pack = (id: number, name: string, traffic_gb: number, price: number, plan_ids: number[], sold: number) => ({ id, name, traffic_gb, price, plan_ids, show: true, sort: id, sold });
const payload = {
  settings: { enable: true, threshold: 80 },
  plans: [plan(1, '普通 80G', 80, 1888), plan(2, '普通 150G', 150, 2999), plan(3, '普通 300G', 300, 4900), plan(4, '精品 80G', 80, 2888, true), plan(5, '精品 150G', 150, 3999, true), plan(6, '精品 300G', 300, 5900, true)],
  packs: [
    pack(1, '普通 · 应急小包', 10, 488, [1, 2, 3], 4), pack(2, '普通 · 标准包', 30, 1188, [1, 2, 3], 7), pack(3, '普通 · 大流量包', 80, 2488, [1, 2, 3], 1),
    pack(4, '精品 · 应急小包', 10, 688, [4, 5, 6], 6), pack(5, '精品 · 标准包', 30, 1688, [4, 5, 6], 9), pack(6, '精品 · 大流量包', 80, 3488, [4, 5, 6], 2),
  ],
  stats: { month: { count: 12, gb: 380, amount: 16856, users: 10 }, total: { count: 29, gb: 850, amount: 40352, users: 21 } },
};

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const data = path === '/traffic-pack/fetch' ? payload : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`流量加油包 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme !== 'soft') return;
    await setup(page, theme);
    if (!isMobile) await page.setViewportSize({ width: 1440, height: 1100 });
    await page.goto('/assets/admin-next/#/traffic-packs');
    await page.locator('.tp-list').waitFor();
    await page.waitForTimeout(500);
    const pre = `${DIR}/后台-${isMobile ? '手机-' : ''}`;
    await page.screenshot({ path: `${pre}流量加油包-${label}.png`, fullPage: isMobile });
    await page.getByRole('button', { name: '编辑' }).first().click();
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${pre}编辑加油包-${label}.png` });
  });
}
