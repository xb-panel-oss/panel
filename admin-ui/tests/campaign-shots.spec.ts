// 生成节日活动设置页截图（不参与 CI）：SHOTS_DIR=... npx playwright test tests/campaign-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const day = 86400;
const start = Math.floor(new Date('2026-12-22T00:00:00+08:00').getTime() / 1000);
const config = {
  enable: true, title: '星屿冬日福利季', subtitle: '圣诞与新年，一起过', start_at: start, end_at: start + 13 * day - 1,
  popup: true, home: true, snow: true, music: true, music_url: '', music_start_at: start + 2 * day, music_end_at: start + 5 * day - 1,
  main: { coupon_id: 11, title: '季付、半年付、年付通用', note: '每人 1 次 · 月付不参与' },
  flashes: [
    { title: '圣诞场 · 精品 8 折', note: '群里提前 10 分钟公布口令', start_at: start + 2 * day + 20 * 3600, end_at: start + 5 * day - 1, coupon_id: 12, total: 50 },
    { title: '元旦场 · 精品 8 折', note: '跨年夜开场，到 01.02 结束', start_at: start + 9 * day + 20 * 3600, end_at: start + 12 * day - 1, coupon_id: 13, total: 50 },
  ],
  giftcard_note: '礼品卡掉落：12.24、12.25、12.31、01.01 晚 8 点，每次 20 张，先到先得',
  tg_enable: true, tg_chances: 2, order_chances: { monthly: 1, quarterly: 3, half_yearly: 5, yearly: 10 }, running: false, tg_rewarded: 0,
};
const coupons = [
  { id: 11, name: '冬日主码', code: 'WINTER26', type: 2, value: 15, show: true, started_at: start, ended_at: start + 13 * day },
  { id: 12, name: '圣诞闪购', code: 'XMAS80', type: 2, value: 20, show: true, started_at: start, ended_at: start + 5 * day },
  { id: 13, name: '元旦闪购', code: 'NY80', type: 2, value: 20, show: true, started_at: start, ended_at: start + 13 * day },
];

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const data = path === '/campaign/config' ? config : path === '/activity/coupons' ? coupons : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['dark', '暗色科技']] as const) {
  test(`节日活动 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme !== 'soft') return;
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/campaign');
    await page.locator('.cp-admin').waitFor();
    await page.waitForTimeout(500);
    await page.screenshot({ path: `${DIR}/后台-${isMobile ? '手机-' : ''}节日活动-${label}.png`, fullPage: true });
  });
}
