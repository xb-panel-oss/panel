// 生成后台第二轮第三档（数据库备份、用户标签）截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/tier3-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const GB = 1073741824;
const day = 86400;
const name = (ts: number, rnd: string) => {
  // 截图浏览器用 Asia/Shanghai 时区，文件名也按北京时间拼
  const d = new Date((ts + 8 * 3600) * 1000);
  const p = (n: number) => String(n).padStart(2, '0');
  return `xboard_${d.getUTCFullYear()}${p(d.getUTCMonth() + 1)}${p(d.getUTCDate())}_${p(d.getUTCHours())}${p(d.getUTCMinutes())}00_${rnd}_mysql.sql.gz`;
};
const at4 = Math.floor((now + 8 * 3600) / day) * day + 4 * 3600 - 8 * 3600;
const today4 = at4 > now - 1800 ? at4 - day : at4;
const backups = [
  { id: 12, status: 'success', trigger: 'manual', operator: 'admin@example.com', created_at: now - 600, size: 48.6 * 1048576, duration_ms: 9300, remote_status: 'uploaded', local_available: true, error: null },
  { id: 11, status: 'success', trigger: 'schedule', operator: null, created_at: today4, size: 48.2 * 1048576, duration_ms: 8800, remote_status: 'uploaded', local_available: true, error: null },
  { id: 10, status: 'failed', trigger: 'schedule', operator: null, created_at: today4 - day, size: 0, duration_ms: 1200, remote_status: null, local_available: false, error: 'mysqldump: Got error: 2013: Lost connection to server during query when dumping table `v2_stat_user`' },
  { id: 9, status: 'success', trigger: 'schedule', operator: null, created_at: today4 - 2 * day, size: 47.9 * 1048576, duration_ms: 8700, remote_status: 'uploaded', local_available: true, error: null },
  { id: 8, status: 'success', trigger: 'schedule', operator: null, created_at: today4 - 3 * day, size: 47.5 * 1048576, duration_ms: 8500, remote_status: 'uploaded', local_available: true, error: null },
  { id: 7, status: 'success', trigger: 'schedule', operator: null, created_at: today4 - 9 * day, size: 45.1 * 1048576, duration_ms: 8100, remote_status: 'uploaded', local_available: false, error: null },
  { id: 6, status: 'success', trigger: 'schedule', operator: null, created_at: today4 - 40 * day, size: 39.8 * 1048576, duration_ms: 7200, remote_status: 'deleted', local_available: false, error: null },
].map((b, i) => ({ ...b, filename: name(b.created_at, ['a3f9c1', '0b7e22', 'c41d90', '77ae03', 'e9152b', '5d0c8f', '1f2a3b'][i]), finished_at: b.created_at + 10 }));
const backupData = {
  list: backups,
  settings: { enable: true, hour: 4, keep: 7, s3_enable: true, s3_endpoint: 'https://8f3c0e7d1a.r2.cloudflarestorage.com', s3_region: 'auto', s3_bucket: 'xboard-backup', s3_prefix: 'xboard-backup', s3_access_key: '5e1b9c0f2a7d4c3e', s3_secret_set: true, s3_keep: 30 },
  driver: 'mysql',
  dir: '/www/xboard/storage/backup',
  disk_free: 31.4 * GB,
  local_total: (48.6 + 48.2 + 47.9 + 47.5) * 1048576,
  schedule_ok: true,
  problem: null,
};

const plan = { id: 2, name: '标准套餐' };
const mk = (id: number, email: string, tags: string[], extra: Record<string, unknown> = {}) => ({
  id, email, tags, uuid: `5c1d${id}a0e-77b3-4c8d-9a41-0e2f6b8c1d${id}`, token: `t0k${id}e9a1c7b2d4f6`, invite_user_id: null, invite_user: null,
  plan_id: 2, plan, group_id: 1, group: { id: 1, name: '默认' }, transfer_enable: 200 * GB, u: 3 * GB, d: (id % 7) * 12 * GB,
  expired_at: now + ((id * 7) % 40) * day, banned: 0, is_admin: 0, is_staff: 0, balance: 0, commission_balance: 0, commission_type: 0, commission_rate: null, discount: null,
  t: id % 3 ? now - 200 : now - day, online_count: id % 3 ? 2 : 0, device_limit: 3, speed_limit: null, remarks: null, created_at: now - id * 9 * day,
  last_login_at: now - 3600, last_login_ip: '203.0.113.9', subscribe_url: `https://sub.example.com/s/t0k${id}`, next_reset_at: null, last_reset_at: null, telegram_id: null,
  ...extra,
});
const users = [
  mk(1086, 'lily.chen@example.com', ['大客户', '年付']),
  mk(1085, 'tom@example.com', ['需回访']),
  mk(1079, 'mia.w@example.com', ['大客户', '工作室', '年付', '推广渠道A']),
  mk(1071, 'ken.zhang@example.com', []),
  mk(1066, 'zoe@example.com', ['老用户回流'], { remarks: '12 月活动召回' }),
  mk(1060, 'oliver@example.com', ['需回访', '投诉过']),
  mk(1052, 'sakura@example.jp', ['日本用户']),
  mk(1047, 'jack.li@example.com', []),
];
const tagStats = [
  { tag: '大客户', count: 37 }, { tag: '年付', count: 128 }, { tag: '需回访', count: 21 }, { tag: '工作室', count: 9 },
  { tag: '推广渠道A', count: 64 }, { tag: '老用户回流', count: 45 }, { tag: '投诉过', count: 6 }, { tag: '日本用户', count: 18 },
];

async function setup(page: Page, theme: string, opts: { scheduleOk?: boolean } = {}) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const ok = (data: unknown) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(data) });
    if (path === '/user/fetch') {
      const body = route.request().postDataJSON() ?? {};
      const f = (body.filter ?? []) as Array<{ id: string; value: unknown }>;
      const idf = f.find((x) => x.id === 'id');
      if (idf) {
        const id = Number(String(idf.value).replace('eq:', ''));
        return ok({ data: users.filter((x) => x.id === id), total: 1 });
      }
      const tf = f.find((x) => x.id === 'tag');
      const rows = tf && Array.isArray(tf.value) ? users.filter((x) => x.tags.includes(String((tf.value as string[])[0]))) : users;
      return ok({ data: rows, total: tf ? 37 : 1086 });
    }
    const map: Record<string, unknown> = {
      '/user/info': { email: 'admin@example.com', is_admin: true },
      '/security/me': { id: 1, email: 'admin@example.com', super: true, modules: [] },
      '/user/tags': tagStats,
      '/backup/fetch': opts.scheduleOk === false ? { ...backupData, schedule_ok: false, problem: { level: 'danger', title: '最近一次数据库备份失败', detail: backups[2].error } } : backupData,
      '/alert/fetch': [],
      '/plan/fetch': [{ id: 2, name: '标准套餐', prices: {} }],
      '/server/group/fetch': [{ id: 1, name: '默认' }],
    };
    return ok({ data: path in map ? map[path] : true });
  });
}

const settle = (page: Page) => page.waitForTimeout(450);
const closeOverlay = async (page: Page) => {
  await page.keyboard.press('Escape');
  await page.locator('.overlay, .menu-sheet').first().waitFor({ state: 'detached' }).catch(() => undefined);
  await page.waitForTimeout(300);
};

for (const [theme, label] of [['soft', '活泼柔和'], ['classic', '企业经典'], ['dark', '暗色科技']] as const) {
  test(`截图 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile) {
      if (theme !== 'soft') return;
      await setup(page, theme);
      await page.goto('/assets/admin-next/#/backups');
      await page.getByText('每日自动备份').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-数据库备份-${label}.png`, fullPage: true });
      await page.goto('/assets/admin-next/#/users');
      await page.getByText('lily.chen@example.com').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-用户列表标签-${label}.png`, fullPage: true });
      return;
    }
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/backups');
    await page.getByText('每日自动备份').first().waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/数据库备份-${label}.png`, fullPage: true });

    await page.goto('/assets/admin-next/#/users');
    await page.getByText('lily.chen@example.com').first().waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/用户列表-标签-${label}.png` });

    if (theme !== 'soft') return;
    await page.goto('/assets/admin-next/#/users?tag=大客户');
    await page.getByText('标签：大客户').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/按标签筛选-${label}.png` });

    await page.getByRole('button', { name: '标签', exact: true }).click();
    await page.getByText('128 人').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/标签管理-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/users');
    await page.getByText('lily.chen@example.com').first().waitFor();
    await page.locator('tbody .pk-box').nth(1).click();
    await page.locator('tbody .pk-box').nth(3).click();
    await page.locator('.bulk-bar').getByRole('button', { name: '加标签' }).click();
    await page.getByRole('textbox', { name: '标签' }).fill('双十二活动');
    await page.keyboard.press('Enter');
    await settle(page);
    await page.screenshot({ path: `${DIR}/批量加标签-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/users');
    await page.getByText('mia.w@example.com').first().click();
    await page.getByRole('button', { name: /\+ 需回访/ }).waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/用户详情-编辑标签-${label}.png` });
  });
}

test('截图 备份异常提示', async ({ page, isMobile }) => {
  if (isMobile) return;
  await setup(page, 'soft', { scheduleOk: false });
  await page.goto('/assets/admin-next/#/backups');
  await page.getByText('两分钟内没有检测到定时任务运行').waitFor();
  await settle(page);
  await page.screenshot({ path: `${DIR}/数据库备份-异常提示.png` });
});
