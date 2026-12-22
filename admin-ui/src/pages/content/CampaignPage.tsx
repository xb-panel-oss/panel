import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, Music, Plus, Save, Send, Snowflake, Ticket, Trash2, Zap } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatDate, localInputToTs, tsToLocalInput } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, PageHeader, Select, Spinner, Switch, Textarea } from '../../components/ui';
import { useFeedback } from '../../components/feedback';

interface Flash { title: string; note: string; start_at: number; end_at: number; coupon_id: number | null; total: number }
type Theme = 'winter' | 'spring';
interface CampaignConfig {
  enable: boolean; theme: Theme; title: string; subtitle: string; start_at: number; end_at: number;
  popup: boolean; home: boolean; snow: boolean; music: boolean; music_url: string; music_start_at: number; music_end_at: number;
  main: { coupon_id: number | null; title: string; note: string };
  flashes: Flash[];
  giftcard_note: string;
  tg_enable: boolean; tg_chances: number;
  order_chances: Record<string, number>;
  running?: boolean; tg_rewarded?: number;
}
interface CouponOption { id: number; name: string; code: string; type: number; value: number; show: boolean; started_at: number; ended_at: number }

const PERIODS: Array<[string, string]> = [
  ['monthly', '月付'], ['quarterly', '季付'], ['half_yearly', '半年付'], ['yearly', '年付'],
  ['two_yearly', '两年付'], ['three_yearly', '三年付'], ['onetime', '一次性'],
];
const MAX_FLASHES = 6;
/** 两个页面主题的说明和示例文案 */
const THEMES: Record<Theme, { label: string; desc: string; subtitle: string; home: string; flash: string; gift: string; fx: string; musicEnd: string; musicUrl: string }> = {
  winter: {
    label: '冬日雪夜（圣诞、元旦）', desc: '深蓝夜空、松林和下雪', subtitle: '圣诞与新年，一起过', home: '首页显示雪夜横幅', flash: '圣诞场 · 精品 8 折',
    gift: '礼品卡掉落：12.24、12.25、12.31、01.01 晚 8 点，每次 20 张，先到先得', fx: '首页和活动页下雪', musicEnd: '例如只在圣诞节 12-24 到 12-26 放',
    musicUrl: '留空用内置的八音盒版《Jingle Bells》（代码合成，没有版权问题）。填的话要 https 链接，并且确认有授权。',
  },
  spring: {
    label: '新春灯夜（农历新年）', desc: '灯笼、飞檐、烟花和梅花瓣，羊年会出现羊灯，抽奖的「翻牌」换成「拆红包」', subtitle: '羊年顺意，网一直在', home: '首页显示灯夜横幅', flash: '除夕场 · 精品 8 折',
    gift: '红包卡掉落：除夕、初一、初五、元宵晚 8 点，每次 20 张，先到先得', fx: '首页和活动页飘梅花瓣，活动页头图放烟花', musicEnd: '例如只在除夕到初七放',
    musicUrl: '新春主题没有内置曲子，留空就不显示音乐按钮。要 https 链接，并且确认有授权。',
  },
};

function discountText(c: CouponOption) {
  return c.type === 2 ? `${(100 - c.value) / 10} 折` : `立减 ${c.value / 100} 元`;
}

function DateTimeInput({ value, onChange, label }: { value: number; onChange: (v: number) => void; label: string }) {
  return <Input type="datetime-local" aria-label={label} value={tsToLocalInput(value)} onChange={(e) => onChange(localInputToTs(e.target.value) ?? 0)} />;
}

function CouponSelect({ value, coupons, onChange, label }: { value: number | null; coupons: CouponOption[]; onChange: (v: number | null) => void; label: string }) {
  return (
    <Select aria-label={label} value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)}>
      <option value="">不关联优惠码</option>
      {coupons.map((c) => <option key={c.id} value={c.id}>{c.name} · {c.code} · {discountText(c)}{c.show ? '' : '（已停用）'}</option>)}
    </Select>
  );
}

/** 优惠码和活动时间对不上时给提醒 */
function couponWarn(c: CouponOption | undefined, start: number, end: number): string {
  if (!c) return '';
  if (!c.show) return `优惠码 ${c.code} 已停用，用户下单会提示不可用。`;
  if (end && c.ended_at < end) return `优惠码 ${c.code} 在 ${formatDate(c.ended_at)} 过期，比这里早结束。`;
  if (start && c.started_at > start) return `优惠码 ${c.code} 在 ${formatDate(c.started_at)} 才生效，比这里晚开始。`;
  return '';
}

export default function CampaignPage() {
  const fb = useFeedback();
  const { data, loading } = useAsync((signal) => api.get<{ data: CampaignConfig }>('/campaign/config', { signal }).then((r) => r.data), []);
  const { data: coupons } = useAsync((signal) => api.get<{ data: CouponOption[] }>('/activity/coupons', { signal }).then((r) => r.data), []);
  const [saved, setSaved] = useState<CampaignConfig | null>(null);
  const [d, setD] = useState<CampaignConfig | null>(null);
  const [saving, setSaving] = useState(false);
  useEffect(() => { if (data) { setSaved(data); setD(data); } }, [data]);

  if (!d || !saved) {
    return (
      <>
        <PageHeader title="节日活动" />
        <Card>{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>
      </>
    );
  }

  const list = coupons ?? [];
  const byId = (id: number | null) => list.find((c) => c.id === id);
  const strip = (c: CampaignConfig) => {
    const { running: _r, tg_rewarded: _t, ...rest } = c;
    void _r; void _t;
    return rest;
  };
  const dirty = JSON.stringify(strip(d)) !== JSON.stringify(strip(saved));
  const set = <K extends keyof CampaignConfig>(k: K, v: CampaignConfig[K]) => setD({ ...d, [k]: v });
  const setFlash = (i: number, p: Partial<Flash>) => set('flashes', d.flashes.map((f, j) => (j === i ? { ...f, ...p } : f)));
  const addFlash = () => {
    const last = d.flashes[d.flashes.length - 1];
    const start = last ? last.start_at + 7 * 86400 : (d.start_at || Math.floor(Date.now() / 1000));
    set('flashes', [...d.flashes, { title: '', note: '', start_at: start, end_at: start + 2 * 86400, coupon_id: null, total: 50 }]);
  };
  const save = async () => {
    setSaving(true);
    try {
      const r = await api.post<{ data: CampaignConfig }>('/campaign/save', strip(d));
      setSaved(r.data);
      setD(r.data);
      fb.success('节日活动已保存');
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  const th = THEMES[d.theme] ?? THEMES.winter;
  const mainWarn = couponWarn(byId(d.main.coupon_id), d.start_at, d.end_at);
  const now = Date.now() / 1000;
  const status = !d.enable ? <Badge>已关闭</Badge>
    : saved.running ? <Badge tone="success" dot>进行中</Badge>
      : d.start_at > now ? <Badge tone="info">未开始</Badge> : <Badge tone="warning">不在活动时间内</Badge>;

  return (
    <>
      <PageHeader
        title="节日活动"
        description={<>圣诞、元旦、农历新年这类大活动的专属页面：首页横幅、打开时弹窗、动效和节日音乐，把优惠码、签到、<Link to="/lottery">抽奖</Link>、<Link to="/recharge">充值赠送</Link>和 Telegram 引流串在一起。优惠本身在各自模块里配，这里只管展示和编排。</>}
        actions={<Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存</Button>}
      />
      <div className="cp-admin">
        <Card title="基本设置" extra={<span className="cp-admin-status">{status}<Switch checked={d.enable} onChange={(v) => set('enable', v)} label={d.enable ? '已开启' : '已关闭'} /></span>}>
          <div className="form-grid">
            <Field label="页面主题" full hint={th.desc}>
              <Select aria-label="页面主题" value={d.theme} onChange={(e) => set('theme', e.target.value as Theme)}>
                {(Object.keys(THEMES) as Theme[]).map((k) => <option key={k} value={k}>{THEMES[k].label}</option>)}
              </Select>
            </Field>
            <Field label="活动名称" required><Input value={d.title} maxLength={32} onChange={(e) => set('title', e.target.value)} /></Field>
            <Field label="副标题"><Input value={d.subtitle} maxLength={64} onChange={(e) => set('subtitle', e.target.value)} placeholder={th.subtitle} /></Field>
            <Field label="开始时间" required><DateTimeInput label="开始时间" value={d.start_at} onChange={(v) => set('start_at', v)} /></Field>
            <Field label="结束时间" required hint="到点自动下线，不用手动关"><DateTimeInput label="结束时间" value={d.end_at} onChange={(v) => set('end_at', v)} /></Field>
          </div>
          <div className="cp-admin-switches">
            <Switch checked={d.home} onChange={(v) => set('home', v)} label={th.home} />
            <Switch checked={d.popup} onChange={(v) => set('popup', v)} label="打开时弹窗（每人一次，改了配置会再弹一次）" />
          </div>
        </Card>

        <Card title={<span className="cp-admin-title"><Ticket size={16} />长周期主码</span>}>
          <div className="form-grid">
            <Field label="优惠码" full hint="在「优惠券」里先建好，建议限制周期为季付及以上、每人限用 1 次">
              <CouponSelect label="主码" value={d.main.coupon_id} coupons={list} onChange={(v) => set('main', { ...d.main, coupon_id: v })} />
            </Field>
            <Field label="说明"><Input value={d.main.title} maxLength={32} onChange={(e) => set('main', { ...d.main, title: e.target.value })} placeholder="季付、半年付、年付通用" /></Field>
            <Field label="小字"><Input value={d.main.note} maxLength={64} onChange={(e) => set('main', { ...d.main, note: e.target.value })} placeholder="每人 1 次 · 月付不参与" /></Field>
          </div>
          {mainWarn && <div className="cp-admin-warn" role="status"><AlertTriangle size={15} />{mainWarn}</div>}
        </Card>

        <Card
          title={<span className="cp-admin-title"><Zap size={16} />限时闪购</span>}
          extra={<Button size="sm" variant="ghost" icon={<Plus size={14} />} disabled={d.flashes.length >= MAX_FLASHES} onClick={addFlash}>加一场</Button>}
        >
          {!d.flashes.length && <div className="muted small">还没有闪购场次。开场前用户只看到时间，到点才显示优惠码；码用完显示「已抢完」。</div>}
          {d.flashes.map((f, i) => {
            const warn = couponWarn(byId(f.coupon_id), f.start_at, f.end_at);
            return (
              <div key={i} className="cp-admin-flash">
                <div className="cp-admin-flash-h">
                  <b>第 {i + 1} 场</b>
                  <Button size="sm" variant="ghost" icon={<Trash2 size={14} />} onClick={() => set('flashes', d.flashes.filter((_, j) => j !== i))}>删除</Button>
                </div>
                <div className="form-grid">
                  <Field label="标题" required><Input value={f.title} maxLength={32} onChange={(e) => setFlash(i, { title: e.target.value })} placeholder={th.flash} /></Field>
                  <Field label="开场前的小字"><Input value={f.note} maxLength={64} onChange={(e) => setFlash(i, { note: e.target.value })} placeholder="群里提前 10 分钟公布口令" /></Field>
                  <Field label="开场时间" required><DateTimeInput label="开场时间" value={f.start_at} onChange={(v) => setFlash(i, { start_at: v })} /></Field>
                  <Field label="结束时间" required><DateTimeInput label="结束时间" value={f.end_at} onChange={(v) => setFlash(i, { end_at: v })} /></Field>
                  <Field label="优惠码"><CouponSelect label={`第 ${i + 1} 场优惠码`} value={f.coupon_id} coupons={list} onChange={(v) => setFlash(i, { coupon_id: v })} /></Field>
                  <Field label="限量（个）" hint="只用来画进度条；真正的限量在优惠码的「最大使用次数」"><Input type="number" min={0} value={String(f.total)} onChange={(e) => setFlash(i, { total: Math.max(0, Math.floor(Number(e.target.value) || 0)) })} /></Field>
                </div>
                {warn && <div className="cp-admin-warn" role="status"><AlertTriangle size={15} />{warn}</div>}
              </div>
            );
          })}
        </Card>

        <Card title={<span className="cp-admin-title"><Send size={16} />Telegram 引流</span>} extra={<Switch checked={d.tg_enable} onChange={(v) => set('tg_enable', v)} label={d.tg_enable ? '显示' : '不显示'} />}>
          <div className="form-grid">
            <Field label="绑定并关注频道送抽奖次数" hint={`每次活动每人一次，填 0 不送；抽奖要在进行中才发。已领 ${saved.tg_rewarded ?? 0} 人`}>
              <Input type="number" min={0} max={20} value={String(d.tg_chances)} onChange={(e) => set('tg_chances', Math.max(0, Math.min(20, Math.floor(Number(e.target.value) || 0))))} />
            </Field>
            <Field label="礼品卡掉落说明" hint="显示在活动页 Telegram 卡片里，留空不显示">
              <Textarea rows={2} maxLength={200} value={d.giftcard_note} onChange={(e) => set('giftcard_note', e.target.value)} placeholder={th.gift} />
            </Field>
          </div>
          <div className="ck-note">频道、群链接和群里领码的折扣沿用「插件 → Telegram」里「群领专属码」的配置；查频道关注要求机器人是频道管理员。</div>
        </Card>

        <Card title="活动期下单送抽奖次数">
          <div className="cp-admin-periods">
            {PERIODS.map(([k, label]) => (
              <label key={k} className="cp-admin-period">
                <span>{label}</span>
                <Input type="number" min={0} max={100} aria-label={`${label}送几次`} value={d.order_chances[k] ? String(d.order_chances[k]) : ''} placeholder="默认"
                  onChange={(e) => {
                    const v = Math.max(0, Math.min(100, Math.floor(Number(e.target.value) || 0)));
                    const next = { ...d.order_chances };
                    if (v) next[k] = v; else delete next[k];
                    set('order_chances', next);
                  }} />
              </label>
            ))}
          </div>
          <div className="ck-note">只在活动时间内生效；留空的周期沿用「幸运抽奖」里的「下单送 N 次」。周期越长送得越多，能把用户往长周期推。</div>
        </Card>

        <Card title={<span className="cp-admin-title"><Snowflake size={16} />氛围</span>}>
          <div className="cp-admin-switches">
            <Switch checked={d.snow} onChange={(v) => set('snow', v)} label={`${th.fx}（用户可自己关；系统开了「减少动态效果」默认不飘）`} />
            <Switch checked={d.music} onChange={(v) => set('music', v)} label="节日音乐按钮（用户点了才播放，浏览器不允许自动出声）" />
          </div>
          {d.music && (
            <div className="form-grid" style={{ marginTop: 16 }}>
              <Field label="音乐开始" hint="留空跟随活动"><DateTimeInput label="音乐开始" value={d.music_start_at} onChange={(v) => set('music_start_at', v)} /></Field>
              <Field label="音乐结束" hint={th.musicEnd}><DateTimeInput label="音乐结束" value={d.music_end_at} onChange={(v) => set('music_end_at', v)} /></Field>
              <Field label={<span className="cp-admin-title"><Music size={14} />自定义音频链接</span>} full hint={th.musicUrl}>
                <Input value={d.music_url} maxLength={500} onChange={(e) => set('music_url', e.target.value.trim())} placeholder="https://..." />
              </Field>
            </div>
          )}
        </Card>

        <div className="ck-save">
          {dirty && <span className="muted small">有未保存的修改</span>}
          <Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存</Button>
        </div>
      </div>
    </>
  );
}
