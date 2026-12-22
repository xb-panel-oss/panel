// 生成「防共享」截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/share-guard-shots.spec.ts
import { test, expect } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const ips = ['36.112.8.20', '120.231.5.9', '183.6.44.71', '223.104.63.8', '2409:8a00:1::9'];
const ev = (id: number, email: string, action: string, networks: number, ago: number, extra: Record<string, unknown> = {}) => ({
  id, user_id: 100 + id, email, plan_name: '50G 月付', banned: false, exempt: false, action, networks, allowed: 3, ips: ips.slice(0, networks),
  duration_minutes: 15 + id, manual: false, ignored: false, created_at: now - ago, ...extra,
});
const events = [
  ev(6, 'lily@example.com', 'reset', 5, 1800), ev(5, 'tom@example.com', 'limit', 4, 7200), ev(4, 'mia@example.com', 'remind', 4, 20000),
  ev(3, 'lily@example.com', 'limit', 5, 90000), ev(2, 'ken@example.com', 'remind', 4, 180000, { ignored: true, exempt: true }), ev(1, 'zoe@example.com', 'observe', 4, 400000),
];
const overview = {
  settings: { mode: 'enforce', limit_enable: true, reset_enable: true, default_limit: 3, sustain_minutes: 15, cooldown_hours: 24, window_days: 30, limit_at: 2, limit_speed: 40, limit_hours: 24, reset_at: 3 },
  live: [{ user_id: 1, email: 'jack@example.com', plan_name: '50G 月付', networks: 5, allowed: 3, ips, since: now - 420 }],
  counts: { observe: 1, remind: 2, limit: 2, reset: 1 }, exempt_users: 7,
};

const CASES = [
  ['后台-电脑-soft', 'soft', 1440, 'enforce'], ['后台-电脑-classic', 'classic', 1440, 'enforce'], ['后台-电脑-dark', 'dark', 1440, 'enforce'],
  ['后台-电脑-只观察', 'soft', 1440, 'observe'], ['后台-宽屏-soft', 'soft', 1920, 'enforce'], ['后台-平板-soft', 'soft', 1024, 'enforce'], ['后台-手机-soft', 'soft', 390, 'enforce'],
] as const;
for (const [name, theme, width, mode] of CASES) {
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
        '/risk/share/overview': { data: { ...overview, settings: { ...overview.settings, mode }, live: mode === 'observe' ? [] : overview.live } },
        '/risk/share/events': { data: events, total: events.length },
      };
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(map[path] ?? { data: [] }) });
    });
    await page.goto('/assets/admin-next/#/share-guard');
    if (mode === 'enforce') {
      await expect(page.getByText('jack@example.com')).toBeVisible();
      await page.getByRole('radio', { name: '处理记录' }).click();
    }
    await expect(page.getByText('tom@example.com')).toBeVisible();
    await page.waitForTimeout(400);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    await page.screenshot({ path: `${DIR}/${name}.png`, fullPage: true });
    await page.close();
  });
}
