import { formatDate } from '../../lib/format';

export interface Flash { title: string; note: string; start_at: number; end_at: number; coupon_id: number | null; total: number }
export type Theme = 'winter' | 'spring';
export interface CampaignConfig {
  enable: boolean; theme: Theme; title: string; subtitle: string; start_at: number; end_at: number;
  popup: boolean; home: boolean; snow: boolean; music: boolean; music_url: string; music_start_at: number; music_end_at: number;
  main: { coupon_id: number | null; title: string; note: string };
  flashes: Flash[];
  giftcard_note: string;
  tg_enable: boolean; tg_chances: number;
  order_chances: Record<string, number>;
  running?: boolean; tg_rewarded?: number;
}
export interface CouponOption { id: number; name: string; code: string; type: number; value: number; show: boolean; started_at: number; ended_at: number; limit_period?: string[] | null }

export const DAY = 86400;
export const MAX_FLASHES = 6;
export const PERIODS: Array<[string, string]> = [
  ['monthly', '月付'], ['quarterly', '季付'], ['half_yearly', '半年付'], ['yearly', '年付'],
  ['two_yearly', '两年付'], ['three_yearly', '三年付'], ['onetime', '一次性'],
];

/** 两个页面主题的说明和示例文案 */
export const THEMES: Record<Theme, { label: string; when: string; desc: string; subtitle: string; home: string; flash: string; gift: string; fx: string; musicEnd: string; musicUrl: string }> = {
  winter: {
    label: '冬日雪夜', when: '圣诞、元旦', desc: '深蓝夜空、松林和下雪', subtitle: '圣诞与新年，一起过', home: '首页显示雪夜横幅', flash: '圣诞场 · 精品 8 折',
    gift: '礼品卡掉落：12.24、12.25、12.31、01.01 晚 8 点，每次 20 张，先到先得', fx: '首页和活动页下雪', musicEnd: '例如只在圣诞节 12-24 到 12-26 放',
    musicUrl: '留空用内置的八音盒版《Jingle Bells》（代码合成，没有版权问题）。填的话要 https 链接，并且确认有授权。',
  },
  spring: {
    label: '新春灯夜', when: '农历新年', desc: '灯笼、飞檐、烟花和梅花瓣；羊年有羊灯，「翻牌」换成「拆红包」', subtitle: '羊年顺意，网一直在', home: '首页显示灯夜横幅', flash: '除夕场 · 精品 8 折',
    gift: '红包卡掉落：除夕、初一、初五、元宵晚 8 点，每次 20 张，先到先得', fx: '首页和活动页飘梅花瓣，活动页头图放烟花', musicEnd: '例如只在除夕到初七放',
    musicUrl: '新春主题没有内置曲子，留空就不显示音乐按钮。要 https 链接，并且确认有授权。',
  },
};

/** 去掉只读字段，剩下的就是要提交的配置 */
export function strip(c: CampaignConfig): Omit<CampaignConfig, 'running' | 'tg_rewarded'> {
  const { running: _r, tg_rewarded: _t, ...rest } = c;
  void _r; void _t;
  return rest;
}

export function discountText(c: CouponOption): string {
  return c.type === 2 ? `${(100 - c.value) / 10} 折` : `立减 ${c.value / 100} 元`;
}

const pad = (n: number) => String(n).padStart(2, '0');
/** 12.24 */
export function md(ts: number): string { const d = new Date(ts * 1000); return `${pad(d.getMonth() + 1)}.${pad(d.getDate())}`; }
/** 20:00 */
export function hm(ts: number): string { const d = new Date(ts * 1000); return `${pad(d.getHours())}:${pad(d.getMinutes())}`; }

/** 「12 天 3 小时」「5 小时」「8 分钟」 */
export function spanText(sec: number): string {
  const s = Math.max(0, sec);
  const days = Math.floor(s / DAY);
  const hours = Math.floor((s % DAY) / 3600);
  if (days) return hours && days < 10 ? `${days} 天 ${hours} 小时` : `${days} 天`;
  return hours ? `${hours} 小时` : `${Math.max(1, Math.floor(s / 60))} 分钟`;
}

/** 从 ts 当天算起第 n 天的 23:59 */
export function endOfDay(ts: number, n: number): number {
  const d = new Date(ts * 1000);
  d.setDate(d.getDate() + n - 1);
  d.setHours(23, 59, 0, 0);
  return Math.floor(d.getTime() / 1000);
}

export type Phase = 'off' | 'unset' | 'upcoming' | 'running' | 'ended';
export function phaseOf(c: CampaignConfig, now: number): Phase {
  if (!c.enable) return 'off';
  if (!c.start_at || c.end_at <= c.start_at) return 'unset';
  return now < c.start_at ? 'upcoming' : now < c.end_at ? 'running' : 'ended';
}

export type TabKey = 'basic' | 'offer' | 'promo' | 'mood';
export interface Issue { level: 'error' | 'warn'; tab: TabKey; field: string; flash?: number; text: string }

/** 优惠码和活动时间对不上时给提醒 */
function couponWarn(c: CouponOption, start: number, end: number): string {
  if (!c.show) return `优惠码 ${c.code} 已停用，用户看不到也用不了`;
  if (end && c.ended_at < end) return `优惠码 ${c.code} 在 ${formatDate(c.ended_at)} 过期，比这里早结束`;
  if (start && c.started_at > start) return `优惠码 ${c.code} 在 ${formatDate(c.started_at)} 才生效，比这里晚开始`;
  return '';
}

/** 检查整份配置。error 与后端的校验一致，会挡住保存；warn 只提醒 */
export function checkConfig(d: CampaignConfig, coupons: CouponOption[] | null): Issue[] {
  const out: Issue[] = [];
  const add = (level: Issue['level'], tab: TabKey, field: string, text: string, flash?: number) => out.push({ level, tab, field, text, flash });
  const missing = '关联的优惠码不在可选列表里，可能已经删除，请重新选';

  if (!d.title.trim()) add('error', 'basic', 'title', '活动名称还没填');
  if (d.enable && !d.start_at) add('error', 'basic', 'start_at', '开启活动前要填开始时间');
  if (d.enable && !d.end_at) add('error', 'basic', 'end_at', '开启活动前要填结束时间');
  else if (d.start_at && d.end_at && d.end_at <= d.start_at) add(d.enable ? 'error' : 'warn', 'basic', 'end_at', '结束时间要晚于开始时间');

  if (coupons && d.main.coupon_id) {
    const c = coupons.find((x) => x.id === d.main.coupon_id);
    const w = c ? couponWarn(c, d.start_at, d.end_at) : missing;
    if (w) add('warn', 'offer', 'main', `主码：${w}`);
  }
  d.flashes.forEach((f, i) => {
    const name = `第 ${i + 1} 场闪购`;
    if (!f.title.trim()) add('error', 'offer', 'title', `${name}还没填标题`, i);
    if (!f.start_at) add('error', 'offer', 'start_at', `${name}还没填开场时间`, i);
    if (!f.end_at) add('error', 'offer', 'end_at', `${name}还没填结束时间`, i);
    else if (f.start_at && f.end_at <= f.start_at) add('error', 'offer', 'end_at', `${name}的结束时间要晚于开场时间`, i);
    else if (d.start_at && d.end_at > d.start_at && f.start_at && (f.start_at < d.start_at || f.end_at > d.end_at)) add('warn', 'offer', 'time', `${name}有一段在活动时间之外，那段时间用户看不到`, i);
    if (!f.coupon_id) add('warn', 'offer', 'coupon', `${name}没关联优惠码，开场后会直接显示「已结束」`, i);
    else if (coupons) {
      const c = coupons.find((x) => x.id === f.coupon_id);
      const w = c ? couponWarn(c, f.start_at, f.end_at) : missing;
      if (w) add('warn', 'offer', 'coupon', `${name}：${w}`, i);
    }
  });

  if (d.music_url && !/^https:\/\//i.test(d.music_url)) add('error', 'mood', 'music_url', '音频链接要以 https:// 开头');
  if (d.music_start_at && d.music_end_at && d.music_end_at <= d.music_start_at) add('error', 'mood', 'music_end_at', '音乐的结束时间要晚于开始时间');
  if (d.music && d.theme === 'spring' && !d.music_url) add('warn', 'mood', 'music_url', '新春主题没有内置曲子，填了音频链接才会显示音乐按钮');
  return out;
}
