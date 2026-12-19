// 生成「测速客户端」后台截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/speedtest-app-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const cfg = {
  enable: true, probe_enable: false, test_url: 'http://cp.cloudflare.com/generate_204', timeout_ms: 5000,
  notice: '晚高峰 20–23 点测更有参考价值',
  downloads: { windows: { url: 'https://dl.example.com/StarLinkSpeedTest-1.0.0-windows-x64-setup.exe', version: '1.0.0' } },
  probe_user: { id: 512, email: 'speedtest@example.com', uuid: '6f1c2e0a-8d3b-4c55-9a7e-1b2c3d4e5f60', group_id: 9, banned: false, used: 21474836, transfer_enable: 1073741824, expired_at: null },
  coverage: [
    { id: 101, name: '🇭🇰 香港 01', type: 'vless', lines: ['normal'], covered: true, fixed_credential: false },
    { id: 103, name: '🇭🇰 香港 优化 HY2', type: 'hysteria', lines: ['premium'], covered: true, fixed_credential: false },
    { id: 106, name: '精品线路（香港）· 日本', type: 'vless', lines: ['premium'], covered: true, fixed_credential: false },
    { id: 121, name: '精品线路（香港 B）· 洛杉矶', type: 'vless', lines: ['premium'], covered: false, fixed_credential: false },
    { id: 97, name: '防失联', type: 'vless', lines: ['normal'], covered: false, fixed_credential: true },
  ],
};

async function setup(page: Page, theme: string) {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const path = new URL(route.request().url()).pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const data = path.startsWith('/speedtest-app/') ? cfg : path === '/user/info' ? { email: 'admin@example.com', is_admin: true } : true;
    return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) });
  });
}

for (const [theme, label] of [['soft', '活泼柔和'], ['dark', '暗色科技']] as const) {
  test(`测速客户端 ${label} @mobile`, async ({ page, isMobile }) => {
    if (isMobile && theme === 'dark') return;
    await setup(page, theme);
    await page.goto('/assets/admin-next/#/speedtest-app');
    await page.getByText('测速专用通道').first().waitFor();
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${DIR}/后台-${isMobile ? '手机-' : ''}${label}.png`, fullPage: true });
  });
}
