// 生成后台第二轮第二档（管理员权限、工单增强、注册黑名单、Telegram 日报）截图（不参与 CI）：
// SHOTS_DIR=... npx playwright test tests/tier2-shots.spec.ts
import { test, type Page } from '@playwright/test';

const DIR = process.env.SHOTS_DIR;
test.skip(!DIR, '只在生成截图时运行');

const now = Math.floor(Date.now() / 1000);
const MODULES = [
  { key: 'dashboard', label: '仪表盘与经营分析', desc: '收入、订单、用户等经营数据' },
  { key: 'users', label: '用户与风控', desc: '用户管理、异常用户、注册黑名单、流量重置记录' },
  { key: 'orders', label: '订单', desc: '查看订单、标记支付、取消、分配订单' },
  { key: 'tickets', label: '工单', desc: '回复和关闭工单、快捷回复' },
  { key: 'finance', label: '财务', desc: '优惠券、礼品卡、邀请奖励、佣金、余额流水' },
  { key: 'servers', label: '套餐与节点', desc: '套餐、节点、服务器、VPS 资产、权限组、路由、节点趋势' },
  { key: 'content', label: '内容与活动', desc: '活动、签到、抽奖、公告、知识库' },
  { key: 'mail', label: '邮件', desc: '邮件模板、邮件记录、定时群发' },
  { key: 'system', label: '系统设置', desc: '系统配置、支付、主题、插件、系统状态和操作日志' },
];
const PRESETS = [
  { key: 'support', label: '客服', modules: ['users', 'orders', 'tickets', 'content'] },
  { key: 'finance', label: '财务', modules: ['dashboard', 'orders', 'finance', 'users'] },
  { key: 'ops', label: '运维', modules: ['servers', 'mail'] },
];
const admins = [
  { id: 1, email: 'admin@example.com', super: true, modules: [], two_factor: true, telegram_bound: true, banned: false, last_login_at: now - 120 },
  { id: 2, email: 'kefu-amy@example.com', super: false, modules: PRESETS[0].modules, two_factor: true, telegram_bound: false, banned: false, last_login_at: now - 1800 },
  { id: 3, email: 'finance@example.com', super: false, modules: PRESETS[1].modules, two_factor: false, telegram_bound: true, banned: false, last_login_at: now - 86400 * 2 },
  { id: 4, email: 'ops-ken@example.com', super: false, modules: ['servers', 'mail', 'system'], two_factor: true, telegram_bound: true, banned: false, last_login_at: null },
];
const u = (id: number, email: string, plan = 2) => ({ id, email, plan_id: plan, expired_at: now + 86400 * 20, transfer_enable: 200 * 1073741824, u: 1073741824, d: 30 * 1073741824, balance: 0, banned: false });
const tickets = [
  { id: 88, user_id: 21, subject: '晚上香港节点全部超时', level: 2, status: 0, reply_status: 0, category: '无法连接', user: u(21, 'lily@example.com'), created_at: now - 3600 * 30, updated_at: now - 3600 * 27, first_reply_at: null },
  { id: 87, user_id: 22, subject: '支付宝付款后套餐没开通', level: 1, status: 0, reply_status: 0, category: '支付问题', user: u(22, 'tom@example.com'), created_at: now - 3600 * 3, updated_at: now - 3600 * 2, first_reply_at: null },
  { id: 86, user_id: 23, subject: '想从月付换成年付', level: 0, status: 0, reply_status: 0, category: null, user: u(23, 'mia@example.com'), created_at: now - 1500, updated_at: now - 1500, first_reply_at: null },
  { id: 85, user_id: 24, subject: 'iPhone 上 Shadowrocket 导入失败', level: 1, status: 0, reply_status: 1, category: '账号问题', user: u(24, 'ken@example.com'), created_at: now - 86400, updated_at: now - 7200, first_reply_at: now - 86400 + 2400 },
  { id: 84, user_id: 25, subject: '晚高峰速度慢', level: 0, status: 1, reply_status: 1, category: '速度慢', user: u(25, 'zoe@example.com'), created_at: now - 86400 * 2, updated_at: now - 86400, first_reply_at: now - 86400 * 2 + 1200 },
];
const detail = {
  ...tickets[0],
  user_ticket_count: 3,
  messages: [
    { id: 1, ticket_id: 88, user_id: 21, message: '从昨晚 8 点开始，香港的几个节点全部超时，日本节点正常。客户端是 Clash Verge。', is_from_admin: false, is_from_user: true, admin_email: null, created_at: now - 3600 * 30 },
    { id: 2, ticket_id: 88, user_id: 2, message: '您好，问题已收到，我们正在排查，请稍候。', is_from_admin: true, is_from_user: false, admin_email: 'kefu-amy@example.com', created_at: now - 3600 * 29 },
    { id: 3, ticket_id: 88, user_id: 21, message: '今天还是不行，换了手机网络也一样。', is_from_admin: false, is_from_user: true, admin_email: null, created_at: now - 3600 * 27 },
  ],
};
const ticketConfig = {
  categories: ['无法连接', '速度慢', '支付问题', '套餐咨询', '账号问题', '其他'],
  overdue_hours: 24,
  quick_replies: [
    { title: '已收到', content: '您好，问题已收到，我们正在排查，请稍候。' },
    { title: '更新订阅', content: '您好，请在客户端里更新一次订阅（或删除后重新导入订阅链接），然后切换其他节点试试。' },
    { title: '支付未到账', content: '您好 {email}，请提供订单号和付款截图，我们核实后会为您处理。' },
    { title: '已处理', content: '您好，问题已处理，请再试一下。如还有问题随时回复这个工单。' },
  ],
};
const ticketStats = {
  days: 30, overdue_hours: 24, created: 146, closed: 131, waiting: 3, overdue: 1, responded: 140,
  avg_first_response: 3 * 3600 + 25 * 60, median_first_response: 48 * 60, within_target: 133,
  by_category: [{ category: '无法连接', count: 52 }, { category: '支付问题', count: 31 }, { category: '速度慢', count: 24 }, { category: '套餐咨询', count: 18 }, { category: '账号问题', count: 12 }, { category: '未分类', count: 9 }],
  by_admin: [{ admin_id: 2, email: 'kefu-amy@example.com', replies: 214, tickets: 97 }, { admin_id: 1, email: 'admin@example.com', replies: 88, tickets: 46 }, { admin_id: 3, email: 'finance@example.com', replies: 21, tickets: 17 }],
};
const blacklist = {
  email_domains: ['spam-mail.net', 'qq-temp.cc'],
  ips: ['203.0.113.0/24', '198.51.100.77'],
  disposable: true,
  disposable_domains: ['10minutemail.com', 'guerrillamail.com', 'mailinator.com', 'yopmail.com', 'temp-mail.org', 'maildrop.cc', 'getnada.com', 'mail.tm'],
  hits: [3, 0, 7, 12, 4, 21, 9].map((n, i) => ({ date: `12-${String(9 + i).padStart(2, '0')}`, ip: Math.floor(n / 3), email: n - Math.floor(n / 3) })),
  current_ip: '203.0.113.24',
};
const report = {
  enable: true, hour: 9, telegram_enabled: true, self_bound: true, timezone: 'Asia/Shanghai',
  recipients: ['admin@example.com', 'finance@example.com'],
  preview: [
    '📊 *Xboard 日报 2026-12-14*', '',
    '💰 收入 ¥3,286.00（较前一天 +18%）', '    近 7 天日均 ¥2,904.43',
    '🧾 付费订单 57 单，54 人付费', '  · 新购 21 单 ¥1,029.00', '  · 续费 33 单 ¥2,097.00', '  · 升级 3 单 ¥160.00',
    '👤 新注册 86 人', '⏳ 昨日到期 19 人，未来 3 天到期 64 人', '💬 新工单 6 个，待回复 3 个（1 个已超时）',
    '⚠️ 另有 2 条告警，见后台告警中心',
  ].join('\n'),
};
const audit = [
  { id: 9, admin_id: 2, admin: { id: 2, email: 'kefu-amy@example.com' }, action: 'ticket.reply', method: 'POST', uri: '/api/v2/admin/ticket/reply', request_data: '{"id":88,"message":"您好，问题已收到"}', ip: '203.0.113.90', created_at: now - 3600 * 29 },
  { id: 8, admin_id: 2, admin: { id: 2, email: 'kefu-amy@example.com' }, action: 'ticket.category', method: 'POST', uri: '/api/v2/admin/ticket/category', request_data: '{"id":88,"category":"无法连接"}', ip: '203.0.113.90', created_at: now - 3600 * 29 - 60 },
  { id: 7, admin_id: 2, admin: { id: 2, email: 'kefu-amy@example.com' }, action: 'user.update', method: 'POST', uri: '/api/v2/admin/user/update', request_data: '{"id":21,"remarks":"香港节点问题，已补偿 3 天"}', ip: '203.0.113.90', created_at: now - 86400 },
];

type Role = 'super' | 'support';

async function setup(page: Page, theme: string, role: Role = 'super') {
  await page.addInitScript((t) => {
    localStorage.setItem('XBOARD_ACCESS_TOKEN', JSON.stringify({ value: 'Bearer x', time: Date.now(), expire: Date.now() + 86400000 }));
    localStorage.setItem('XBOARD_ADMIN_NEXT_THEME', t);
  }, theme);
  await page.route('**/api/v2/**', (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname.replace('/api/v2', '').replace(/^\/admin/, '');
    const ok = (data: unknown) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(data) });
    const me = role === 'super'
      ? { id: 1, email: 'admin@example.com', super: true, modules: MODULES.map((m) => m.key) }
      : { id: 2, email: 'kefu-amy@example.com', super: false, modules: PRESETS[0].modules };
    if (path === '/ticket/fetch' && url.searchParams.get('id')) return ok({ data: detail });
    if (path === '/ticket/fetch') {
      const body = route.request().postDataJSON() ?? {};
      if (body.overdue) return ok({ data: [tickets[0]], total: 1 });
      const waiting = JSON.stringify(body.filter ?? []).includes('reply_status');
      const rows = waiting ? tickets.filter((t) => t.status === 0 && t.reply_status === 0) : tickets;
      return ok({ data: rows, total: rows.length });
    }
    if (path === '/system/getAuditLog') return ok({ data: audit, total: audit.length, admins: admins.map(({ id, email }) => ({ id, email })) });
    const map: Record<string, unknown> = {
      '/user/info': { email: me.email, is_admin: true },
      '/security/me': me,
      '/admin/fetch': { admins, modules: MODULES, presets: PRESETS },
      '/ticket/config': ticketConfig,
      '/ticket/stats': ticketStats,
      '/risk/blacklist': blacklist,
      '/risk/shared': [], '/risk/traffic': [], '/risk/invite': [], '/risk/register-ip': [], '/risk/subscribe': [],
      '/report/config': report,
      '/alert/fetch': [{ key: 'ticket_waiting', level: 'warning', title: '1 个工单超过 24 小时未回复', detail: '可在工单页「超时」筛选里查看，超时时长在工单页「设置」里改。', count: 1, link: '/tickets?view=overdue', items: [] }],
      '/plan/fetch': [{ id: 2, name: '标准套餐', prices: {} }],
      '/server/group/fetch': [{ id: 1, name: '默认' }],
      '/security/2fa/status': { enabled: true, enabled_at: now - 86400, email: me.email },
    };
    return ok({ data: path in map ? map[path] : true });
  });
}

const settle = (page: Page) => page.waitForTimeout(450);
// 关浮层会触发 history.back()，等它完成再跳下一个页面，免得被退回来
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
      await page.goto('/assets/admin-next/#/tickets?view=all');
      await page.getByText('晚上香港节点全部超时').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-工单列表-${label}.png`, fullPage: true });
      await page.goto('/assets/admin-next/#/admins');
      await page.getByText('kefu-amy@example.com').first().waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/手机-管理员与权限-${label}.png`, fullPage: true });
      return;
    }
    await setup(page, theme);

    await page.goto('/assets/admin-next/#/admins');
    await page.getByText('kefu-amy@example.com').first().waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/管理员与权限-${label}.png`, fullPage: true });
    await page.getByRole('button', { name: '添加管理员' }).click();
    await page.getByText('可以使用的功能').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/添加管理员-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/tickets?view=all&id=88');
    await page.getByText('今天还是不行').waitFor();
    await page.getByRole('button', { name: '快捷回复' }).click();
    await page.getByRole('menuitem', { name: '更新订阅' }).waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/工单-分类超时快捷回复-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/tickets');
    await page.getByRole('button', { name: '统计' }).click();
    await page.getByText('kefu-amy@example.com').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/工单统计-${label}.png` });
    await closeOverlay(page);
    await page.getByRole('button', { name: '工单设置' }).click();
    await page.getByText('超时提醒（小时）').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/工单设置-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/risk');
    await page.getByRole('button', { name: '注册黑名单' }).click();
    await page.getByText('拦截临时邮箱').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/注册黑名单-${label}.png` });
    await closeOverlay(page);

    await page.goto('/assets/admin-next/#/alerts');
    await page.getByRole('button', { name: 'Telegram 日报' }).click();
    await page.getByText('预览（昨天的数据）').waitFor();
    await settle(page);
    await page.screenshot({ path: `${DIR}/Telegram日报-${label}.png` });
    await closeOverlay(page);

    if (theme === 'soft') {
      await page.goto('/assets/admin-next/#/system?tab=audit&admin_id=2');
      await page.getByText('ticket.category').waitFor();
      await settle(page);
      await page.screenshot({ path: `${DIR}/操作日志按管理员筛选-${label}.png` });
    }
  });
}

test('截图 客服账号视角', async ({ page, isMobile }) => {
  if (isMobile) return;
  await setup(page, 'soft', 'support');
  await page.goto('/assets/admin-next/#/');
  await page.getByText('晚上香港节点全部超时').first().waitFor();
  await settle(page);
  await page.screenshot({ path: `${DIR}/客服账号-只显示有权限的菜单.png` });
  await page.goto('/assets/admin-next/#/payments');
  await page.getByText('没有权限访问这个页面').waitFor();
  await settle(page);
  await page.screenshot({ path: `${DIR}/客服账号-无权限页面.png` });
});
