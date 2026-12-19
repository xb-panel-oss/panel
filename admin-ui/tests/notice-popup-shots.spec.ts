// 生成「公告首次进入弹窗」截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/notice-popup-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const notices = [
  { id: 7, title: '12 月 20 日凌晨线路维护通知', content: '为提升香港与洛杉矶线路的稳定性，我们将在 **12 月 20 日 02:00–04:00** 进行维护。', img_url: null, tags: ['维护'], show: true, popup: true, publish_at: null, sort: 1, created_at: now - 3600, updated_at: now - 3600 },
  { id: 6, title: '圣诞限时 8 折', content: '全场套餐 8 折。', img_url: null, tags: ['活动'], show: true, popup: false, publish_at: null, sort: 2, created_at: now - 86400, updated_at: now - 86400 },
  { id: 5, title: '客户端使用教程更新', content: '新增 iOS 教程。', img_url: null, tags: [], show: false, popup: false, publish_at: null, sort: 3, created_at: now - 5 * 86400, updated_at: now - 5 * 86400 },
];

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const map: Record<string, unknown> = {
      '/user/info': { email: 'admin@example.com', is_admin: true },
      '/security/me': { id: 1, email: 'admin@example.com', super: true, modules: [] },
      '/notice/fetch': notices,
      '/alert/fetch': [],
    };
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: path in map ? map[path] : true }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`公告弹窗截图 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme !== 'soft') return;
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/notices');
    await page.getByText('12 月 20 日凌晨线路维护通知').first().waitFor();
    await page.waitForTimeout(400);
    const pre = isMobile ? '手机-' : '';
    await page.screenshot({ path: `${DIR}/${pre}公告列表-${label}.png` });
    await page.getByRole('button', { name: '编辑' }).first().click();
    await page.getByText('首次进入首页时弹窗').first().waitFor();
    await page.waitForTimeout(400);
    await page.getByText('打开后，用户进入首页时会自动弹出', { exact: false }).or(page.getByText('每人只弹一次', { exact: false })).first().scrollIntoViewIfNeeded();
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${DIR}/${pre}编辑公告-${label}.png` });
  });
}
