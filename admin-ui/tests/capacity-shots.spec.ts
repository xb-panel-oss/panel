// 生成用户规模页截图（不参与 CI）：SHOTS_DIR=... npx playwright test tests/capacity-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const overview = {
  settings: { enable: true, limit: 350, reopen_at: 340, mode: 'auto', public_threshold: 150, block_new_buyer: true, exclude_user_ids: [1, 2, 122, 123, 147, 180, 181], exclude_tags: ['不计名额'], exclude_plan_ids: [] },
  status: { full: false, reason: null, total: 53, premium: 48, normal: 5, updated_at: now - 20, public: { enable: true, full: false, show_numbers: false, limit: 350 } },
  breakdown: {
    plans: [
      { id: 3, name: '精品 80G', premium: true, show: true, sell: true, active: 33, counted: 31, excluded_reason: null },
      { id: 4, name: '精品 200G', premium: true, show: true, sell: true, active: 17, counted: 17, excluded_reason: null },
      { id: 1, name: '普通 80G', premium: false, show: true, sell: true, active: 4, counted: 4, excluded_reason: null },
      { id: 6, name: '机房流量包 150G', premium: false, show: false, sell: false, active: 1, counted: 1, excluded_reason: null },
      { id: 9, name: '测速专用', premium: false, show: false, sell: false, active: 1, counted: 0, excluded_reason: '免费套餐' },
    ],
    excluded: { staff: 2, user_ids: 5, tags: 0, probe: 1, plans: 1 },
  },
  exclude_users: [1, 2, 122, 123, 147, 180, 181].map((id) => ({ id, email: `test${id}@example.com`, plan_id: 3, expired_at: now + 86400 * 20 })),
  plans: [
    { id: 1, name: '普通 80G', premium: false, show: true, sell: true }, { id: 3, name: '精品 80G', premium: true, show: true, sell: true },
    { id: 4, name: '精品 200G', premium: true, show: true, sell: true }, { id: 6, name: '机房流量包 150G', premium: false, show: false, sell: false },
    { id: 9, name: '测速专用', premium: false, show: false, sell: false },
  ],
  tags: [{ tag: 'VIP', count: 6 }, { tag: '代理商', count: 2 }],
  try_out_plan_id: 0,
  probe_user_id: 214,
};

async function setup(page: Page, theme: string, ov = overview) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const data = path === '/capacity/overview' ? ov : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : path === '/alert/fetch' ? [] : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`截图 ${label} @mobile`, async ({ page, isMobile }) => {
    await setup(page, theme);
    if (isMobile) {
      if (theme !== 'soft') return;
      await page.goto('/assets/admin-next/#/capacity');
      await page.locator('.cap-rules').waitFor();
      await page.waitForTimeout(300);
      await page.screenshot({ path: `${DIR}/后台-手机-用户规模-${label}.png`, fullPage: true });
      return;
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/assets/admin-next/#/capacity');
    await page.locator('.cap-rules').waitFor();
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${DIR}/后台-用户规模-${label}.png`, fullPage: true });
  });
}

test('截图 满员', async ({ page, isMobile }) => {
  if (isMobile) return;
  await setup(page, 'soft', { ...overview, status: { ...overview.status, full: true, reason: 'full', total: 351, premium: 290, normal: 61, public: { enable: true, full: true, show_numbers: true, limit: 350 } } } as typeof overview);
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/assets/admin-next/#/capacity');
  await page.locator('.cap-rules').waitFor();
  await page.waitForTimeout(300);
  await page.screenshot({ path: `${DIR}/后台-用户规模-满员.png` });
});
