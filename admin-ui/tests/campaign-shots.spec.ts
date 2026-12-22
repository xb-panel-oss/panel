// 生成节日活动设置页截图（不参与 CI）：SHOTS_DIR=... npx playwright test tests/campaign-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const day = 86400;
const start = Math.floor(new Date('2026-12-22T00:00:00+08:00').getTime() / 1000);
const config = {
  enable: true, theme: 'winter', title: '星屿冬日福利季', subtitle: '圣诞与新年，一起过', start_at: start, end_at: start + 13 * day - 1,
  popup: true, home: true, snow: true, music: true, music_url: '', music_start_at: start + 2 * day, music_end_at: start + 5 * day - 1,
  main: { coupon_id: 11, title: '季付、半年付、年付通用', note: '每人 1 次 · 月付不参与' },
  flashes: [
    { title: '圣诞场 · 精品 8 折', note: '群里提前 10 分钟公布口令', start_at: start + 2 * day + 20 * 3600, end_at: start + 5 * day - 1, coupon_id: 12, total: 50 },
    { title: '元旦场 · 精品 8 折', note: '跨年夜开场，到 01.02 结束', start_at: start + 9 * day + 20 * 3600, end_at: start + 12 * day - 1, coupon_id: 13, total: 50 },
  ],
  giftcard_note: '礼品卡掉落：12.24、12.25、12.31、01.01 晚 8 点，每次 20 张，先到先得',
  tg_enable: true, tg_chances: 2, order_chances: { monthly: 1, quarterly: 3, half_yearly: 5, yearly: 10 }, running: false, tg_rewarded: 0,
};
const eve = Math.floor(new Date('2027-02-05T20:00:00+08:00').getTime() / 1000);
const spring = {
  ...config, theme: 'spring', title: '星屿新春灯会', subtitle: '羊年顺意，网一直在',
  start_at: Math.floor(new Date('2027-01-30T00:00:00+08:00').getTime() / 1000), end_at: Math.floor(new Date('2027-02-20T23:59:00+08:00').getTime() / 1000),
  music_start_at: 0, music_end_at: 0, main: { coupon_id: 21, title: '季付、半年付、年付通用', note: '每人 1 次 · 月付不参与' },
  flashes: [
    { title: '除夕场 · 精品 8 折', note: '群里提前 10 分钟公布口令', start_at: eve, end_at: eve + 2 * day + 4 * 3600 - 60, coupon_id: 22, total: 50 },
    { title: '元宵场 · 精品 8 折', note: '收官场，到元宵当晚结束', start_at: eve + 14 * day, end_at: eve + 15 * day + 4 * 3600 - 60, coupon_id: 23, total: 50 },
  ],
  giftcard_note: '红包卡掉落：除夕、初一、初五、元宵晚 8 点，每次 20 张，先到先得',
};
const coupons = [
  { id: 21, name: '新春主码', code: 'SPRING27', type: 2, value: 12, show: true, started_at: spring.start_at, ended_at: spring.end_at, limit_period: ['quarterly', 'half_yearly', 'yearly'] },
  { id: 22, name: '除夕闪购', code: 'CHUXI80', type: 2, value: 20, show: true, started_at: eve, ended_at: eve + 3 * day },
  { id: 23, name: '元宵闪购', code: 'YUANXIAO80', type: 2, value: 20, show: true, started_at: eve + 14 * day, ended_at: eve + 16 * day },
  { id: 11, name: '冬日主码', code: 'WINTER26', type: 2, value: 15, show: true, started_at: start, ended_at: start + 13 * day, limit_period: ['quarterly', 'half_yearly', 'yearly'] },
  { id: 12, name: '圣诞闪购', code: 'XMAS80', type: 2, value: 20, show: true, started_at: start, ended_at: start + 5 * day },
  { id: 13, name: '元旦闪购', code: 'NY80', type: 2, value: 20, show: true, started_at: start, ended_at: start + 13 * day },
];

async function setup(page: Page, theme: string, cfg: object = config, now = '2026-12-25T15:00:00+08:00') {
  await page.clock.setFixedTime(new Date(now));
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const data = path === '/campaign/config' ? cfg : path === '/activity/coupons' ? coupons : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
  await page.goto('/assets/admin-next/#/campaign');
  await page.locator('.cp-admin').waitFor();
  await page.waitForTimeout(500);
}

test.use({ deviceScaleFactor: 2 });
const TABS = ['基本信息', '优惠与闪购', '引流与抽奖', '氛围'];

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`节日活动 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme !== 'soft') return;
    await setup(page, theme);
    const pre = `${DIR}/${isMobile ? '手机' : '电脑'}-${label}`;
    for (const [i, t] of TABS.entries()) {
      if (theme !== 'soft' && i > 1) break;
      await page.getByRole('tab', { name: t }).click();
      if (i === 1) await page.locator('.cp-admin-flash-h').nth(1).click();
      await page.waitForTimeout(400);
      if (!isMobile) await page.evaluate(() => window.scrollTo(0, 0));
      await page.screenshot({ path: `${pre}-${i + 1}-${t}.png`, fullPage: isMobile });
    }
    if (isMobile) {
      await page.evaluate(() => window.scrollTo(0, 0));
      await page.getByRole('button', { name: '预览' }).click();
      await page.waitForTimeout(400);
      await page.screenshot({ path: `${pre}-5-预览.png` });
    }
  });
}

test('节日活动 新春主题和问题清单', async ({ page }) => {
  const bad = { ...spring, flashes: [spring.flashes[0], { ...spring.flashes[1], title: '', coupon_id: null }] };
  await setup(page, 'soft', bad, '2027-01-20T12:00:00+08:00');
  await page.getByLabel('副标题').fill('羊年顺意');
  await page.waitForTimeout(300);
  await page.screenshot({ path: `${DIR}/电脑-新春主题-问题清单.png` });
  await page.getByRole('radio', { name: '打开弹窗' }).click();
  await page.locator('.cp-admin-aside').screenshot({ path: `${DIR}/预览-新春-打开弹窗.png` });
  await page.getByRole('radio', { name: '活动页' }).click();
  await page.locator('.cp-admin-aside').screenshot({ path: `${DIR}/预览-新春-活动页.png` });
});
