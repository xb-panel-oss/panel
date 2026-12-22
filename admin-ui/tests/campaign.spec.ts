import { expect, test, type Page } from '@playwright/test';

// 节日活动设置页的交互：保存、撤销、校验跳转、排期条、离开提醒（接口桩，不需要后端）
const DAY = 86400;
const T0 = Math.floor(new Date('2026-12-22T00:00:00+08:00').getTime() / 1000);
const coupons = [
  { id: 11, name: '冬日主码', code: 'WINTER26', type: 2, value: 15, show: true, started_at: T0, ended_at: T0 + 13 * DAY, limit_period: ['quarterly', 'yearly'] },
  { id: 12, name: '圣诞闪购', code: 'XMAS80', type: 2, value: 20, show: true, started_at: T0, ended_at: T0 + 5 * DAY, limit_period: null },
];
const base = {
  enable: true, theme: 'winter', title: '冬日福利季', subtitle: '一起过', start_at: T0, end_at: T0 + 13 * DAY - 60,
  popup: true, home: true, snow: true, music: true, music_url: '', music_start_at: 0, music_end_at: 0,
  main: { coupon_id: 11, title: '长周期通用', note: '每人 1 次' },
  flashes: [{ title: '圣诞场 · 8 折', note: '群里先公布', start_at: T0 + 2 * DAY + 20 * 3600, end_at: T0 + 5 * DAY - 60, coupon_id: 12, total: 50 }],
  giftcard_note: '', tg_enable: true, tg_chances: 2, order_chances: { yearly: 10 }, running: true, tg_rewarded: 3,
};

async function open(page: Page, cfg: object = base) {
  const saves: any[] = [];
  const errors: string[] = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.clock.setFixedTime(new Date('2026-12-23T12:00:00+08:00'));
  await page.addInitScript(() => localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 })));
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname;
    let data: unknown = [];
    if (path.endsWith('/campaign/config')) data = cfg;
    else if (path.endsWith('/activity/coupons')) data = coupons;
    else if (path.endsWith('/user/info')) data = { email: 'admin@example.com', is_admin: true };
    else if (path.endsWith('/campaign/save')) { const body = route.request().postDataJSON(); saves.push(body); data = { ...body, running: body.enable, tg_rewarded: 3 }; }
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
  await page.goto('/assets/admin-next/#/campaign');
  await page.locator('.cp-admin').waitFor();
  return { saves, errors };
}
const save = (page: Page) => page.getByRole('button', { name: '保存', exact: true });

test('节日活动：改动实时预览，撤销恢复，保存提交完整配置', async ({ page }) => {
  const { saves, errors } = await open(page);
  await expect(page.locator('.cp-admin-head')).toContainText('进行中');
  await expect(page.locator('.cp-admin-head')).toContainText('还剩 11 天');
  await expect(page.locator('.cpv-home')).toContainText('季付、年付 8.5 折');
  await expect(save(page)).toBeDisabled();

  await page.getByLabel('活动名称').fill('新名字');
  await expect(page.locator('.cpv-home')).toContainText('新名字');
  await expect(page.locator('.save-bar')).toContainText('有 1 项修改尚未保存');
  await expect(page.locator('.save-bar')).toContainText('再弹一次');
  await page.getByRole('button', { name: '撤销修改' }).click();
  await expect(page.getByLabel('活动名称')).toHaveValue('冬日福利季');

  await page.getByLabel('活动名称').fill('新名字');
  await page.keyboard.press('Control+s');
  await expect(page.locator('.save-bar')).toContainText('所有修改都已保存');
  const { running: _r, tg_rewarded: _t, ...rest } = base;
  void _r; void _t;
  expect(saves).toEqual([{ ...rest, title: '新名字' }]);
  expect(errors).toEqual([]);
});

test('节日活动：闪购复制、校验挡住保存并跳到出错的场次', async ({ page }) => {
  const { saves } = await open(page);
  await page.getByRole('button', { name: /^编辑 圣诞场/ }).click();
  await expect(page.locator('.cp-admin-flash.is-open')).toHaveCount(1);
  await page.getByRole('button', { name: '第 2 天 23:59' }).click();
  await expect(page.locator('.cp-admin-flash-h').first()).toContainText('到 12.25 23:59');
  await page.getByRole('button', { name: '复制到下一周' }).click();
  await expect(page.locator('.cp-admin-flash')).toHaveCount(2);
  await expect(page.locator('.cp-admin-flash.is-open .cp-admin-flash-h')).toContainText('12.31');
  await expect(page.locator('.cp-admin-issues')).toContainText('第 2 场闪购：优惠码 XMAS80');

  await page.getByLabel('标题').fill('');
  await page.getByRole('tab', { name: '氛围' }).click();
  await save(page).click();
  await expect(page.locator('.cp-admin-flash.is-open')).toContainText('第 2 场闪购还没填标题');
  expect(saves).toEqual([]);

  await page.getByRole('button', { name: '删除' }).click();
  await page.getByRole('dialog').getByRole('button', { name: '删除' }).click();
  await expect(page.locator('.cp-admin-flash')).toHaveCount(1);
  await save(page).click();
  await expect.poll(() => saves.length).toBe(1);
  expect(saves[0].flashes).toHaveLength(1);
});

test('节日活动：关闭进行中的活动要确认', async ({ page }) => {
  const { saves } = await open(page);
  await page.locator('.cp-admin-toggle .switch').click();
  await expect(page.locator('.cp-admin-toggle')).toContainText('保存后生效');
  await save(page).click();
  await page.getByRole('dialog').getByRole('button', { name: '取消' }).click();
  expect(saves).toEqual([]);
  await save(page).click();
  await page.getByRole('dialog').getByRole('button', { name: '关闭活动' }).click();
  await expect.poll(() => saves.length).toBe(1);
  expect(saves[0].enable).toBe(false);
  await expect(page.locator('.cp-admin-head')).toContainText('已关闭');
});

test('节日活动：有未保存修改时离开要确认', async ({ page }) => {
  await open(page);
  await page.getByLabel('活动名称').fill('改了没存');
  await page.getByRole('link', { name: '优惠券', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: '取消' }).click();
  await expect(page).toHaveURL(/#\/campaign$/);
  await expect(page.getByLabel('活动名称')).toHaveValue('改了没存');
  await page.getByRole('link', { name: '优惠券', exact: true }).click();
  await page.getByRole('dialog').getByRole('button', { name: '不保存，离开' }).click();
  await expect(page).toHaveURL(/#\/coupons$/);
});

test('节日活动：手机上没有横向滚动，预览从按钮打开 @mobile', async ({ page, isMobile }) => {
  test.skip(!isMobile, '只测手机');
  await open(page);
  for (const t of ['基本信息', '优惠与闪购', '引流与抽奖', '氛围']) {
    await page.getByRole('tab', { name: t }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
  }
  await page.getByRole('button', { name: '预览' }).click();
  await expect(page.getByRole('dialog').locator('.cpv-page')).toBeVisible();
});
