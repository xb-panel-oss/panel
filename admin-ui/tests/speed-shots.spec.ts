// 生成「限速规则」截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/speed-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const GB = 1073741824;

const rules = [
  { id: 1, name: '防单人打满香港入口', type: 'burst', type_name: '突发高流量', enabled: true, plan_ids: [], speed_limit: 20, params: { window_minutes: 10, threshold_gb: 5, duration_minutes: 30 }, active_count: 2, updated_at: now - 3600 },
  { id: 2, name: '用量超 80% 降一档', type: 'usage', type_name: '周期用量', enabled: true, plan_ids: [2], speed_limit: 30, params: { percent: 80 }, active_count: 3, updated_at: now - 7200 },
];
const overview = {
  settings: { auto_enable: true, notice_enable: true, notice_temp: '当前线路繁忙，已为你启用智能调度，预计 {time} 后恢复正常速度。', notice_long: '本周期流量已使用较多，已为你切换为均衡调度，流量重置或续费后恢复。' },
  rules,
  stats: { limited_users: 6, plan_capped_users: 0, manual: 1, burst: 2, usage: 3, triggered_24h: 9, exempt_users: 2 },
};
const rec = (id: number, email: string, source: string, speed: number, reason: string, started: number, expires: number | null, extra: Record<string, unknown> = {}) => ({
  id, user_id: 1000 + id, email, source, source_name: '', rule_id: source === 'manual' ? null : source === 'burst' ? 1 : 2,
  rule_name: source === 'manual' ? null : source === 'burst' ? '防单人打满香港入口' : '用量超 80% 降一档', speed_limit: speed, reason,
  admin_email: source === 'manual' ? 'admin@example.com' : null, started_at: started, expires_at: expires, ended_at: null, end_reason: null, active: true, ...extra,
});
const records = [
  rec(41, 'lily.chen@example.com', 'burst', 20, '最近 10 分钟用了 7.42 GB（阈值 5 GB）', now - 540, now - 540 + 1800),
  rec(40, 'mia.w@example.com', 'burst', 20, '最近 10 分钟用了 5.8 GB（阈值 5 GB）', now - 1260, now - 1260 + 1800),
  rec(39, 'tom@example.com', 'manual', 10, '晚高峰持续跑满入口，先限 6 小时', now - 3 * 3600, now + 3 * 3600),
  rec(38, 'ken.zhang@example.com', 'usage', 30, '本周期已用 86%（阈值 80%）', now - 26 * 3600, null),
  rec(37, 'zoe@example.com', 'usage', 30, '本周期已用 81%（阈值 80%）', now - 50 * 3600, null),
  rec(36, 'oliver@example.com', 'usage', 30, '本周期已用 93%（阈值 80%）', now - 4 * 86400, null),
];
const ended = [
  rec(35, 'sakura@example.jp', 'burst', 20, '最近 10 分钟用了 6.1 GB（阈值 5 GB）', now - 9 * 3600, now - 9 * 3600 + 1800, { active: false, ended_at: now - 9 * 3600 + 1800, end_reason: 'expired' }),
  rec(34, 'jack.li@example.com', 'manual', 5, '测试', now - 30 * 3600, null, { active: false, ended_at: now - 28 * 3600, end_reason: 'released' }),
];
const effective = [
  { id: 1041, uuid: 'a', email: 'lily.chen@example.com', speed_limit: 20, source: 'burst', expires_at: now + 1260 },
  { id: 1040, uuid: 'b', email: 'mia.w@example.com', speed_limit: 20, source: 'burst', expires_at: now + 540 },
  { id: 1039, uuid: 'c', email: 'tom@example.com', speed_limit: 10, source: 'manual', expires_at: now + 3 * 3600 },
  { id: 1038, uuid: 'd', email: 'ken.zhang@example.com', speed_limit: 30, source: 'usage', expires_at: null },
  { id: 1037, uuid: 'e', email: 'zoe@example.com', speed_limit: 30, source: 'usage', expires_at: null },
  { id: 1036, uuid: 'f', email: 'oliver@example.com', speed_limit: 30, source: 'usage', expires_at: null },
];
const plan = { id: 2, name: '50G 月付' };
const user = {
  id: 1039, email: 'tom@example.com', tags: [], uuid: '5c1d39a0e-77b3', token: 't0k', invite_user_id: null, invite_user: null,
  plan_id: 2, plan, group_id: 1, group: { id: 1, name: '默认' }, transfer_enable: 50 * GB, u: 2 * GB, d: 31 * GB,
  expired_at: now + 20 * 86400, banned: 0, is_admin: 0, is_staff: 0, balance: 0, commission_balance: 0, commission_type: 0, commission_rate: null, discount: null,
  t: now - 200, online_count: 2, device_limit: 3, speed_limit: null, remarks: null, created_at: now - 90 * 86400,
  last_login_at: now - 3600, last_login_ip: '203.0.113.9', subscribe_url: 'https://sub.example.com/s/t0k', next_reset_at: null, last_reset_at: null, telegram_id: null,
};

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const ok = (data: unknown) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(data) });
    if (path === '/speed-limit/records') {
      const st = url.searchParams.get('status');
      const uid = url.searchParams.get('user_id');
      const rows = uid ? [records[2], { ...ended[1], email: 'tom@example.com' }] : st === 'active' ? records : st === 'ended' ? ended : [...records, ...ended];
      return ok({ data: rows, total: rows.length });
    }
    if (path === '/user/fetch') return ok({ data: [user], total: 1 });
    const map: Record<string, unknown> = {
      '/user/info': { email: 'admin@example.com', is_admin: true },
      '/security/me': { id: 1, email: 'admin@example.com', super: true, modules: [] },
      '/speed-limit/overview': overview,
      '/speed-limit/exempts': [{ id: 1001, email: 'vip.wang@example.com' }, { id: 1002, email: 'test-account@example.com' }],
      '/speed-limit/effective': effective,
      '/speed-limit/rule/preview': { count: 2, users: [{ id: 1041, email: 'lily.chen@example.com', value: '7.42 GB' }, { id: 1040, email: 'mia.w@example.com', value: '5.8 GB' }] },
      '/speed-limit/user': { exempt: false, base: null, effective: 10, effective_source: 'manual', auto_enable: true, active: [records[2]] },
      '/alert/fetch': [],
      '/plan/fetch': [{ id: 1, name: '体验包', prices: {} }, plan, { id: 3, name: '100G 月付', prices: {} }],
      '/server/group/fetch': [{ id: 1, name: '默认' }],
    };
    return ok({ data: path in map ? map[path] : true });
  });
}

const settle = (page: Page) => page.waitForTimeout(500);
const closeOverlay = async (page: Page) => {
  await page.keyboard.press('Escape');
  await page.locator('.overlay').first().waitFor({ state: 'detached' }).catch(() => undefined);
  await page.waitForTimeout(300);
};

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`限速截图 ${label} @mobile`, async ({ page, isMobile }) => {
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/speed-limit');
    await page.getByText('防单人打满香港入口').first().waitFor();
    await settle(page);
    if (isMobile) {
      if (theme !== 'soft') return;
      await page.screenshot({ path: `${DIR}/手机-限速规则-${label}.png`, fullPage: true });
      return;
    }
    await page.screenshot({ path: `${DIR}/限速规则-${label}.png`, fullPage: true });
    if (theme !== 'soft' && theme !== 'dark') return;

    await page.getByRole('button', { name: '新建规则' }).first().click();
    await page.getByText('现在会命中').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/新建规则-突发高流量-${label}.png` });
    await closeOverlay(page);

    if (theme !== 'soft') return;
    await page.getByRole('button', { name: '手动限速' }).click();
    await page.getByPlaceholder('邮箱或用户 ID', { exact: true }).fill('tom@example.com');
    await page.getByRole('button', { name: '查找' }).click();
    await page.getByText('已选择').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/手动限速-${label}.png` });
    await closeOverlay(page);

    await page.getByRole('button', { name: '节点名单' }).click();
    await page.getByText('节点读取的限速名单').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/节点名单-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/users');
    await page.getByText('tom@example.com').first().click();
    await page.getByRole('tab', { name: '网速' }).or(page.getByRole('button', { name: '网速' })).first().click();
    await page.getByText('当前生效速度').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/用户详情-网速-${label}.png` });
  });
}
