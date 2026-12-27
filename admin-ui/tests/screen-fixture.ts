/** 数据大屏接口桩：结构与 App\Services\ScreenService::all() 一致 */
export function screenMock(now = Math.floor(Date.now() / 1000)) {
  const GB = 1024 ** 3;
  const offset = 8 * 3600;
  const hour = Math.floor(((now + offset) % 86400) / 3600);
  const up = Array.from({ length: 24 }, () => 1 as number | null);
  const shape = [5, 3, 2, 1, 1, 2, 4, 9, 14, 16, 17, 20, 24, 22, 19, 20, 22, 25, 29, 36, 43, 47, 38, 18];
  const nodes: Array<[string, string | null, number, number, string?]> = [
    ['🇭🇰 香港 01 精品', '香港', 14, 86], ['🇭🇰 香港 02 精品', '香港', 9, 61], ['🇭🇰 香港 03 普通', '香港', 6, 33], ['🇺🇸 洛杉矶 01 精品', '美国', 8, 42],
    ['🇺🇸 洛杉矶 02 直连', '美国', 3, 12], ['🇺🇸 洛杉矶 住宅', '美国', 2, 6], ['🇯🇵 东京 01', '日本', 5, 24], ['🇯🇵 大阪 02', '日本', 0, 0, 'offline'],
    ['🇸🇬 新加坡 01', '新加坡', 2, 7], ['🇹🇼 台湾 住宅', '台湾', 1, 3], ['🇰🇷 首尔 01', '韩国', 0, 0, 'untracked'],
  ];
  // 每个用户只算到主要使用的一个地区，依次是下面 to 里的地区
  const to = ['香港', '美国', '日本', '新加坡', '台湾'];
  const from: Array<[string, number, number[]]> = [
    ['广东', 21, [13, 4, 2, 1, 1]], ['江苏', 12, [7, 3, 2]], ['浙江', 11, [7, 3, 1]], ['上海', 8, [3, 3, 2]], ['四川', 7, [5, 2]],
    ['北京', 6, [2, 3, 1]], ['山东', 5, [3, 2]], ['福建', 4, [2, 0, 0, 1, 1]], ['日本', 3, [0, 1, 2]], ['湖北', 3, [2, 1]],
  ];
  return {
    now, utc_offset: offset,
    kpi: {
      today_income: 34620, yesterday_same_income: 28900, yesterday_income: 51200, today_orders: 11, today_registers: 9,
      month_income: 826450, last_month_same_income: 742100, last_month_income: 981300,
      online_users: 46, online_devices: 71, today_traffic: 274 * GB, month_traffic: 5.8 * 1024 * GB,
    },
    nodes: nodes.map(([name, region, users, gb, status = 'online'], i) => ({
      id: i + 1, name, region, status, last_check_at: status === 'untracked' ? null : now - 30, users, traffic_today: gb * GB,
      uptime_24h: status === 'untracked' ? up.map(() => null) : status === 'offline' ? up.map((_, h) => (h > 20 ? 0 : h === 20 ? 0.4 : 1)) : up.map((_, h) => (i === 3 && h === 9 ? 0.8 : 1)),
    })),
    feed: [
      { key: 'o9', type: 'order', at: now - 140, user: 'li***@qq.com', title: '续费 月付 100G 精品', amount: 2800 },
      { key: 'u8', type: 'register', at: now - 900, user: 'zh***@gmail.com', title: '新用户注册', amount: null },
      { key: 'r7', type: 'recharge', at: now - 1700, user: 'wa***@163.com', title: '余额充值', amount: 10000 },
      { key: 'o6', type: 'order', at: now - 3100, user: 'su***@qq.com', title: '新购 一元体验', amount: 100 },
      { key: 'o5', type: 'order', at: now - 5200, user: 'ch***@outlook.com', title: '升级 季付 300G 精品', amount: 7600 },
      { key: 'u4', type: 'register', at: now - 6400, user: 'xi***@qq.com', title: '新用户注册', amount: null },
      { key: 'o3', type: 'order', at: now - 9000, user: 'he***@qq.com', title: '流量重置 月付 50G', amount: 900 },
    ],
    system: {
      schedule: { running: true, last_at: now - 20 }, horizon: { running: true, jobs_per_minute: 38, failed: 2 },
      mail: { total: 64, failed: 0 }, backup: { enable: true, ok: true, last_at: now - 7 * 3600 },
    },
    income_daily: Array.from({ length: 30 }, (_, i) => ({
      date: new Date((now + offset - (29 - i) * 86400) * 1000).toISOString().slice(0, 10),
      amount: i === 29 ? 34620 : Math.round(18000 + 14000 * Math.abs(Math.sin(i * 1.7)) + i * 500),
    })),
    hourly: {
      today: shape.map((v, h) => (h > hour ? null : { traffic: Math.round(v * (h === hour ? 0.4 : 1) * 0.9 * GB), users: Math.round(v * (h === hour ? 0.7 : 1) * 1.15) })),
      yesterday: shape.map((v, h) => ({ traffic: Math.round(v * (0.75 + 0.2 * Math.sin(h)) * GB), users: Math.round(v * 0.95) })),
    },
    members: {
      total: 128, limit: 350, registered: 412, expiring_7d: 17,
      plans: [['月付 100G 精品', 46], ['月付 50G', 33], ['季付 300G 精品', 21], ['月付 200G', 14], ['年付 100G', 9], ['半年付 100G', 5]].map(([name, count], i) => ({ id: i + 1, name, count })),
    },
    machines: [] as unknown[],
    sources: {
      regions: from.map(([name, users]) => ({ name, users })), unknown: 2,
      flows: from.flatMap(([f, , list]) => list.map((users, i) => ({ from: f, to: to[i], users }))).filter((x) => x.users > 0),
    },
    alerts: [
      { key: 'server_offline', level: 'danger', title: '1 个节点掉线', detail: '启用中的主节点超过 10 分钟没有心跳。', count: 1, link: '/server-trend', items: ['大阪 02'] },
      { key: 'failed_jobs', level: 'warning', title: '最近有 2 个队列任务失败', detail: '', count: 2, link: '/system', items: [] },
      { key: 'ticket_waiting', level: 'warning', title: '1 个工单超过 24 小时未回复', detail: '', count: 1, link: '/tickets?view=overdue', items: [] },
    ],
  };
}
