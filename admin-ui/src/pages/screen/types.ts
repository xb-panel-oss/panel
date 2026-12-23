export interface ScreenNode {
  id: number;
  name: string;
  region: string | null;
  /** untracked：从没有过心跳（转售、固定凭证节点），不算离线 */
  status: 'online' | 'offline' | 'untracked';
  last_check_at: number | null;
  users: number;
  traffic_today: number;
  /** 近 24 小时每小时的在线比例 0–1，没有采样为 null */
  uptime_24h: Array<number | null>;
}
export interface FeedItem { key: string; type: 'order' | 'recharge' | 'register'; at: number; user: string; title: string; amount: number | null }
export interface HourPoint { traffic: number; users: number }
export interface AlertItem { key: string; level: 'danger' | 'warning' | 'info'; title: string; detail: string; count: number; link: string | null; items: string[] }
export interface Flow { from: string; to: string; users: number }

export interface ScreenData {
  now: number;
  utc_offset: number;
  kpi: {
    today_income: number; yesterday_same_income: number; yesterday_income: number;
    today_orders: number; today_registers: number;
    month_income: number; last_month_same_income: number; last_month_income: number;
    online_users: number; online_devices: number | null;
    today_traffic: number; month_traffic: number;
  };
  nodes: ScreenNode[];
  feed: FeedItem[];
  system: {
    schedule: { running: boolean; last_at: number | null };
    horizon: { running: boolean; jobs_per_minute: number; failed: number } | null;
    mail: { total: number; failed: number };
    backup: { enable: boolean; ok: boolean | null; last_at: number | null };
  };
  income_daily: Array<{ date: string; amount: number }>;
  hourly: { today: Array<HourPoint | null>; yesterday: Array<HourPoint | null> };
  members: { total: number; limit: number | null; plans: Array<{ id: number; name: string; count: number }>; expiring_7d: number; registered: number };
  machines: Array<{ id: number; name: string; online: boolean; cpu: number | null; mem: number | null; disk: number | null }>;
  sources: { regions: Array<{ name: string; users: number }>; flows: Flow[]; unknown: number };
  alerts: AlertItem[];
}
