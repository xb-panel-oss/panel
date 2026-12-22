import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Link, useBlocker, useNavigate } from 'react-router-dom';
import { AlertTriangle, ChevronDown, Copy, ExternalLink, Eye, Gift, Music, Plus, RotateCcw, Save, Send, Settings2, Snowflake, Ticket, Trash2, Zap } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatDate, localInputToTs, tsToLocalInput } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, PageHeader, Select, Spinner, Switch, Tabs, Textarea, type Tone } from '../../components/ui';
import { Drawer, useFeedback } from '../../components/feedback';
import { CampaignPreview, Scene, type PreviewView } from './CampaignPreview';
import { CampaignTimeline } from './CampaignTimeline';
import {
  DAY, MAX_FLASHES, PERIODS, THEMES, checkConfig, discountText, endOfDay, hm, md, phaseOf, spanText, strip,
  type CampaignConfig, type CouponOption, type Flash, type Issue, type Phase, type TabKey, type Theme,
} from './campaignShared';

const PHASE: Record<Phase, { label: string; tone: Tone }> = {
  off: { label: '已关闭', tone: 'neutral' },
  unset: { label: '没填时间', tone: 'warning' },
  upcoming: { label: '未开始', tone: 'info' },
  running: { label: '进行中', tone: 'success' },
  ended: { label: '已结束', tone: 'neutral' },
};
const TABS: Array<{ value: TabKey; label: string; icon: ReactNode; view: PreviewView }> = [
  { value: 'basic', label: '基本信息', icon: <Settings2 size={15} />, view: 'home' },
  { value: 'offer', label: '优惠与闪购', icon: <Ticket size={15} />, view: 'page' },
  { value: 'promo', label: '引流与抽奖', icon: <Send size={15} />, view: 'page' },
  { value: 'mood', label: '氛围', icon: <Snowflake size={15} />, view: 'page' },
];
const clampInt = (v: string, max: number) => Math.max(0, Math.min(max, Math.floor(Number(v) || 0)));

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

/** 带说明的开关行 */
function SwitchRow({ checked, onChange, title, desc }: { checked: boolean; onChange: (v: boolean) => void; title: string; desc?: ReactNode }) {
  return (
    <div className="setting-switch">
      <div className="setting-switch-text"><b className="cp-admin-sw">{title}</b>{desc && <span className="field-hint">{desc}</span>}</div>
      <Switch checked={checked} onChange={onChange} label={<span className="sr-only">{title}</span>} />
    </div>
  );
}

/** 有未保存修改时，离开页面先问一句 */
function useLeaveGuard(dirty: boolean) {
  const fb = useFeedback();
  const navigate = useNavigate();
  const pass = useRef(false);
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && !pass.current && currentLocation.pathname !== nextLocation.pathname);
  useEffect(() => {
    if (blocker.state !== 'blocked') return;
    const to = blocker.location;
    // 确认框自己会压一条历史记录，所以先放弃这次跳转，确认后重新跳
    blocker.reset();
    fb.confirm({ title: '离开节日活动？', description: '有修改还没保存，离开后会丢失。', confirmText: '不保存，离开', danger: true }).then((ok) => {
      if (!ok) return;
      pass.current = true;
      navigate(to);
    });
  }, [blocker, fb, navigate]);
  useEffect(() => {
    if (!dirty) return;
    const h = (e: BeforeUnloadEvent) => e.preventDefault();
    window.addEventListener('beforeunload', h);
    return () => window.removeEventListener('beforeunload', h);
  }, [dirty]);
}

export default function CampaignPage() {
  const fb = useFeedback();
  const { data, loading, error, reload } = useAsync((signal) => api.get<{ data: CampaignConfig }>('/campaign/config', { signal }).then((r) => r.data), []);
  const { data: coupons, reload: reloadCoupons } = useAsync((signal) => api.get<{ data: CouponOption[] }>('/activity/coupons', { signal }).then((r) => r.data), []);
  const [saved, setSaved] = useState<CampaignConfig | null>(null);
  const [d, setD] = useState<CampaignConfig | null>(null);
  const [saving, setSaving] = useState(false);
  const [tab, setTab] = useState<TabKey>('basic');
  const [view, setView] = useState<PreviewView>('home');
  const [openFlash, setOpenFlash] = useState<number | null>(null);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [now, setNow] = useState(() => Date.now() / 1000);
  const panel = useRef<HTMLDivElement>(null);

  useEffect(() => { if (data) { setSaved(data); setD(data); } }, [data]);
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now() / 1000), 30_000);
    return () => clearInterval(t);
  }, []);
  // 在新标签页改完优惠券回来，自动更新优惠码列表
  useEffect(() => {
    window.addEventListener('focus', reloadCoupons);
    return () => window.removeEventListener('focus', reloadCoupons);
  }, [reloadCoupons]);

  const changed = useMemo(() => {
    if (!d || !saved) return 0;
    const a = strip(d);
    const b = strip(saved);
    return (Object.keys(a) as Array<keyof typeof a>).filter((k) => JSON.stringify(a[k]) !== JSON.stringify(b[k])).length;
  }, [d, saved]);
  const issues = useMemo(() => (d ? checkConfig(d, coupons) : []), [d, coupons]);
  useLeaveGuard(changed > 0);

  // Ctrl/⌘ + S 保存
  const saveRef = useRef<() => void>(() => {});
  useEffect(() => {
    const h = (e: KeyboardEvent) => {
      if (!(e.ctrlKey || e.metaKey) || e.shiftKey || e.altKey || e.key.toLowerCase() !== 's') return;
      e.preventDefault();
      if (!document.querySelector('.overlay')) saveRef.current();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, []);

  if (!d || !saved) {
    return (
      <>
        <PageHeader title="节日活动" />
        <Card>{loading || !error ? <Spinner /> : <Empty title="加载失败" action={<Button onClick={reload}>重试</Button>} />}</Card>
      </>
    );
  }

  const list = coupons ?? [];
  const byId = (id: number | null) => list.find((c) => c.id === id);
  const th = THEMES[d.theme] ?? THEMES.winter;
  const phase = phaseOf(saved, now);
  const errors = issues.filter((x) => x.level === 'error');

  const set = <K extends keyof CampaignConfig>(k: K, v: CampaignConfig[K]) => setD({ ...d, [k]: v });
  const setMain = (p: Partial<CampaignConfig['main']>) => set('main', { ...d.main, ...p });
  const setFlash = (i: number, p: Partial<Flash>) => set('flashes', d.flashes.map((f, j) => (j === i ? { ...f, ...p } : f)));
  const pickTab = (t: TabKey) => { setTab(t); setView(TABS.find((x) => x.value === t)!.view); };
  const goFlash = (i: number) => {
    pickTab('offer');
    setOpenFlash(i);
    window.setTimeout(() => document.getElementById(`cp-flash-${i}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60);
  };
  const goIssue = (x: Issue) => {
    if (x.flash != null) { goFlash(x.flash); return; }
    pickTab(x.tab);
    window.setTimeout(() => panel.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 60);
  };
  const addFlash = (from?: Flash) => {
    const base = from ?? d.flashes[d.flashes.length - 1];
    const start = base ? base.start_at + 7 * DAY : d.start_at || Math.floor(now);
    const len = base && base.end_at > base.start_at ? base.end_at - base.start_at : 2 * DAY;
    set('flashes', [...d.flashes, from ? { ...from, start_at: start, end_at: start + len } : { title: '', note: '', start_at: start, end_at: start + len, coupon_id: null, total: base?.total ?? 50 }]);
    goFlash(d.flashes.length);
  };
  const removeFlash = async (i: number) => {
    const f = d.flashes[i];
    if ((f.title || f.coupon_id) && !(await fb.confirm({ title: `删除「${f.title || `第 ${i + 1} 场`}」？`, description: '保存后才会对用户生效。', confirmText: '删除', danger: true }))) return;
    setD((x) => (x ? { ...x, flashes: x.flashes.filter((_, j) => j !== i) } : x));
    setOpenFlash(null);
  };
  const undo = () => { setD(saved); setOpenFlash(null); };
  const save = async () => {
    if (!changed || saving) return;
    if (errors.length) {
      fb.toast(errors[0].text, 'error');
      goIssue(errors[0]);
      return;
    }
    if (phase === 'running' && !d.enable && !(await fb.confirm({ title: '关闭进行中的活动？', description: '保存后，首页横幅、弹窗和活动页会马上从用户端消失，活动期下单也不再按这里的次数送抽奖。', confirmText: '关闭活动', danger: true }))) return;
    setSaving(true);
    try {
      const r = await api.post<{ data: CampaignConfig }>('/campaign/save', strip(d));
      setSaved(r.data);
      setD(r.data);
      setNow(Date.now() / 1000);
      // 后端会按开场时间重新排序，展开的序号可能对不上了
      setOpenFlash(null);
      fb.success('节日活动已保存');
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  saveRef.current = save;

  const issueText = (field: string, flash?: number) => {
    const x = issues.find((i) => i.field === field && i.flash === flash);
    return x ? <span className={x.level === 'error' ? 'field-error' : 'cp-admin-warntext'}>{x.text}</span> : null;
  };
  const phaseNote: Record<Phase, string> = {
    off: '开启并保存后，到开始时间自动上线',
    unset: '填好开始和结束时间才会上线',
    upcoming: `${spanText(saved.start_at - now)}后自动上线`,
    running: `还剩 ${spanText(saved.end_at - now)}，到点自动下线`,
    ended: '已经自动下线，用户看不到了',
  };
  const willPopup = changed > 0 && d.popup && phaseOf(d, now) === 'running';
  const flashState = (f: Flash): [string, Tone] => (now < f.start_at ? ['未开场', 'info'] : now < f.end_at ? ['进行中', 'success'] : ['已结束', 'neutral']);
  const preview = <CampaignPreview d={d} coupons={list} now={now} view={view} onView={setView} focus={tab} />;

  return (
    <>
      <PageHeader
        title="节日活动"
        description="圣诞、元旦、农历新年这类大活动的专属页面。优惠和奖品在各自模块里配，这里管展示和排期。"
      />
      <div className="cp-admin">
        <Card className="cp-admin-top">
          <div className="cp-admin-head">
            <span className={`cpv-scope cp-admin-thumb${saved.theme === 'spring' ? ' is-spring' : ''}`}><Scene theme={saved.theme} h={150} endAt={saved.end_at} /></span>
            <div className="cp-admin-head-main">
              <div className="cp-admin-name"><b>{saved.title}</b><Badge tone={PHASE[phase].tone} dot={phase === 'running'}>{PHASE[phase].label}</Badge></div>
              <div className="cp-admin-when">
                {saved.start_at > 0 && saved.end_at > 0 && <span>{formatDate(saved.start_at)} 到 {formatDate(saved.end_at)}</span>}
                <span>{phaseNote[phase]}</span>
              </div>
            </div>
            <div className="cp-admin-toggle">
              <Switch checked={d.enable} onChange={(v) => set('enable', v)} label={d.enable ? '已开启' : '已关闭'} />
              {d.enable !== saved.enable && <span className="cp-admin-warntext">保存后生效</span>}
              <Button size="sm" className="cp-admin-preview-btn" icon={<Eye size={14} />} onClick={() => setPreviewOpen(true)}>预览</Button>
            </div>
          </div>
          <CampaignTimeline d={d} coupons={list} now={now} badFlashes={new Set(issues.flatMap((x) => (x.flash != null ? [x.flash] : [])))} onFlash={goFlash} />
          {issues.length > 0 && (
            <ul className="cp-admin-issues" aria-label="需要处理的问题">
              {issues.map((x, i) => (
                <li key={i} className={x.level === 'error' ? 'is-error' : undefined}>
                  <AlertTriangle size={14} /><span>{x.text}</span>
                  <button type="button" onClick={() => goIssue(x)}>去处理</button>
                </li>
              ))}
            </ul>
          )}
        </Card>

        <div className="cp-admin-grid">
          <div className="cp-admin-form" ref={panel}>
            <Card padded={false} className="cp-admin-panel">
              <Tabs value={tab} onChange={pickTab} items={TABS.map((t) => {
                const own = issues.filter((x) => x.tab === t.value);
                return { value: t.value, label: <span className="cp-admin-title">{t.icon}{t.label}{own.length > 0 && <i className={`cp-admin-count${own.some((x) => x.level === 'error') ? ' is-error' : ''}`}>{own.length}</i>}</span> };
              })} />

              {tab === 'basic' && (
                <div className="cp-admin-pane">
                  <div className="form-grid">
                    <Field label="页面主题" full group>
                      <div className="cp-admin-themes" role="radiogroup" aria-label="页面主题">
                        {(Object.keys(THEMES) as Theme[]).map((k) => (
                          <button key={k} type="button" role="radio" aria-checked={d.theme === k} className={`cp-admin-theme${d.theme === k ? ' is-active' : ''}`} onClick={() => set('theme', k)}>
                            <span className={`cpv-scope cp-admin-theme-img${k === 'spring' ? ' is-spring' : ''}`}><Scene theme={k} h={150} endAt={d.end_at} /></span>
                            <span className="cp-admin-theme-text"><b>{THEMES[k].label}<small>{THEMES[k].when}</small></b><span>{THEMES[k].desc}</span></span>
                          </button>
                        ))}
                      </div>
                    </Field>
                    <Field label="活动名称" required hint={issueText('title')}><Input value={d.title} maxLength={32} onChange={(e) => set('title', e.target.value)} /></Field>
                    <Field label="副标题"><Input value={d.subtitle} maxLength={64} onChange={(e) => set('subtitle', e.target.value)} placeholder={th.subtitle} /></Field>
                    <Field label="开始时间" required hint={issueText('start_at')}><DateTimeInput label="开始时间" value={d.start_at} onChange={(v) => set('start_at', v)} /></Field>
                    <Field label="结束时间" required hint={issueText('end_at') ?? (d.end_at > d.start_at && d.start_at ? `共 ${spanText(d.end_at - d.start_at + 60)}，到点自动下线` : '到点自动下线，不用手动关')}><DateTimeInput label="结束时间" value={d.end_at} onChange={(v) => set('end_at', v)} /></Field>
                  </div>
                  <div className="cp-admin-switches">
                    <SwitchRow checked={d.home} onChange={(v) => { set('home', v); setView('home'); }} title={th.home} desc="点横幅进入活动页" />
                    <SwitchRow checked={d.popup} onChange={(v) => { set('popup', v); setView('popup'); }} title="打开时弹窗" desc="每人弹一次；活动期间改了配置会再弹一次" />
                  </div>
                </div>
              )}

              {tab === 'offer' && (
                <div className="cp-admin-pane">
                  <div className="cp-admin-sec"><h4><Ticket size={15} />长周期主码</h4><a className="cp-admin-link" href="#/coupons" target="_blank" rel="noopener">管理优惠券<ExternalLink size={12} /></a></div>
                  <div className="form-grid">
                    <Field label="优惠码" full hint={issueText('main') ?? '建议限制为季付及以上、每人限用 1 次'}>
                      <CouponSelect label="主码" value={d.main.coupon_id} coupons={list} onChange={(v) => setMain({ coupon_id: v })} />
                    </Field>
                    <Field label="说明"><Input value={d.main.title} maxLength={32} onChange={(e) => setMain({ title: e.target.value })} placeholder="季付、半年付、年付通用" /></Field>
                    <Field label="小字"><Input value={d.main.note} maxLength={64} onChange={(e) => setMain({ note: e.target.value })} placeholder="每人 1 次 · 月付不参与" /></Field>
                  </div>

                  <div className="cp-admin-sec is-next">
                    <h4><Zap size={15} />限时闪购<small>{d.flashes.length} / {MAX_FLASHES} 场</small></h4>
                    <Button size="sm" icon={<Plus size={14} />} disabled={d.flashes.length >= MAX_FLASHES} onClick={() => addFlash()}>加一场</Button>
                  </div>
                  {!d.flashes.length && <div className="cpt-empty">还没有闪购场次。开场前用户只看到时间，到点才显示优惠码，码用完显示「已抢完」。</div>}
                  <div className="cp-admin-flashes">
                    {d.flashes.map((f, i) => {
                      const open = openFlash === i;
                      const c = byId(f.coupon_id);
                      const own = issues.filter((x) => x.flash === i);
                      const [label, tone] = flashState(f);
                      return (
                        <div key={i} id={`cp-flash-${i}`} className={`cp-admin-flash${open ? ' is-open' : ''}`}>
                          <button type="button" className="cp-admin-flash-h" aria-expanded={open} onClick={() => setOpenFlash(open ? null : i)}>
                            <span className="cp-admin-flash-dt"><b>{f.start_at ? md(f.start_at) : '--'}</b><small>{f.start_at ? hm(f.start_at) : ''}</small></span>
                            <span className="cp-admin-flash-t">
                              <b>{f.title || `第 ${i + 1} 场（没填标题）`}</b>
                              <small>{f.end_at ? `到 ${md(f.end_at)} ${hm(f.end_at)}` : '没填结束时间'} · {c ? `${c.code} ${discountText(c)}` : '没关联优惠码'}{f.total ? ` · 限量 ${f.total}` : ''}</small>
                            </span>
                            {own.length > 0 && <AlertTriangle size={15} className={own.some((x) => x.level === 'error') ? 'cp-admin-ico-error' : 'cp-admin-ico-warn'} aria-label="有问题要处理" />}
                            {f.start_at > 0 && f.end_at > f.start_at && <Badge tone={tone}>{label}</Badge>}
                            <ChevronDown size={16} className="cp-admin-chev" />
                          </button>
                          {open && (
                            <div className="cp-admin-flash-b">
                              <div className="form-grid">
                                <Field label="标题" required hint={issueText('title', i)}><Input value={f.title} maxLength={32} onChange={(e) => setFlash(i, { title: e.target.value })} placeholder={th.flash} /></Field>
                                <Field label="开场前的小字"><Input value={f.note} maxLength={64} onChange={(e) => setFlash(i, { note: e.target.value })} placeholder="群里提前 10 分钟公布口令" /></Field>
                                <Field label="开场时间" required hint={issueText('start_at', i)}><DateTimeInput label="开场时间" value={f.start_at} onChange={(v) => setFlash(i, { start_at: v })} /></Field>
                                <Field label="结束时间" required hint={issueText('end_at', i) ?? issueText('time', i)}><DateTimeInput label="闪购结束时间" value={f.end_at} onChange={(v) => setFlash(i, { end_at: v })} /></Field>
                                {f.start_at > 0 && (
                                  <div className="field-full cp-admin-quick">
                                    <span className="muted small">快速设结束时间：</span>
                                    {([['当天 23:59', 1], ['第 2 天 23:59', 2], ['第 3 天 23:59', 3]] as const).map(([l, n]) => <button key={n} type="button" className="chip-btn" onClick={() => setFlash(i, { end_at: endOfDay(f.start_at, n) })}>{l}</button>)}
                                  </div>
                                )}
                                <Field label="优惠码" hint={issueText('coupon', i)}><CouponSelect label={`第 ${i + 1} 场优惠码`} value={f.coupon_id} coupons={list} onChange={(v) => setFlash(i, { coupon_id: v })} /></Field>
                                <Field label="限量（个）" hint="只用来画进度条；真正的限量在优惠码的「最大使用次数」"><Input type="number" min={0} value={String(f.total)} onChange={(e) => setFlash(i, { total: clampInt(e.target.value, 100000) })} /></Field>
                              </div>
                              <div className="cp-admin-flash-f">
                                <Button size="sm" variant="ghost" icon={<Copy size={14} />} disabled={d.flashes.length >= MAX_FLASHES} onClick={() => addFlash(f)}>复制到下一周</Button>
                                <Button size="sm" variant="danger-ghost" icon={<Trash2 size={14} />} onClick={() => removeFlash(i)}>删除</Button>
                              </div>
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}

              {tab === 'promo' && (
                <div className="cp-admin-pane">
                  <SwitchRow checked={d.tg_enable} onChange={(v) => set('tg_enable', v)} title="显示 Telegram 专属福利" desc={<>频道、群链接和群里领码的折扣沿用<Link to="/plugins">插件管理</Link>里 Telegram 的「群领专属码」；查频道关注要求机器人是频道管理员</>} />
                  {d.tg_enable && (
                    <div className="form-grid cp-admin-gap">
                      <Field label="绑定并关注频道送抽奖次数" hint={`每次活动每人一次，填 0 不送；抽奖进行中才发。已领 ${saved.tg_rewarded ?? 0} 人`}>
                        <Input type="number" min={0} max={20} suffix="次" value={String(d.tg_chances)} onChange={(e) => set('tg_chances', clampInt(e.target.value, 20))} />
                      </Field>
                      <Field label="礼品卡掉落说明" full hint="显示在活动页 Telegram 卡片里，留空不显示">
                        <Textarea rows={2} maxLength={200} value={d.giftcard_note} onChange={(e) => set('giftcard_note', e.target.value)} placeholder={th.gift} />
                      </Field>
                    </div>
                  )}
                  <div className="cp-admin-sec is-next"><h4><Gift size={15} />活动期下单送抽奖次数</h4><Link className="cp-admin-link" to="/lottery">幸运抽奖设置</Link></div>
                  <div className="cp-admin-periods">
                    {PERIODS.map(([k, label]) => (
                      <label key={k} className="cp-admin-period">
                        <span>{label}</span>
                        <Input type="number" min={0} max={100} aria-label={`${label}送几次`} value={d.order_chances[k] ? String(d.order_chances[k]) : ''} placeholder="默认"
                          onChange={(e) => {
                            const v = clampInt(e.target.value, 100);
                            const next = { ...d.order_chances };
                            if (v) next[k] = v; else delete next[k];
                            set('order_chances', next);
                          }} />
                      </label>
                    ))}
                  </div>
                  <p className="field-hint cp-admin-tip">只在活动时间内生效，留空的周期沿用「下单送 N 次」。周期越长送得越多，能把用户往长周期推。</p>
                </div>
              )}

              {tab === 'mood' && (
                <div className="cp-admin-pane">
                  <div className="cp-admin-switches">
                    <SwitchRow checked={d.snow} onChange={(v) => set('snow', v)} title={th.fx} desc="用户可以自己关；系统开了「减少动态效果」默认不飘" />
                    <SwitchRow checked={d.music} onChange={(v) => set('music', v)} title="节日音乐按钮" desc="用户点了才播放，浏览器不允许自动出声" />
                  </div>
                  {d.music && (
                    <div className="form-grid cp-admin-gap">
                      <Field label={<span className="cp-admin-title"><Music size={14} />自定义音频链接</span>} full hint={<>{issueText('music_url')}{issueText('music_url') && <br />}{th.musicUrl}</>}>
                        <Input value={d.music_url} maxLength={500} onChange={(e) => set('music_url', e.target.value.trim())} placeholder="https://..." />
                      </Field>
                      <Field label="音乐开始" hint="留空跟随活动"><DateTimeInput label="音乐开始" value={d.music_start_at} onChange={(v) => set('music_start_at', v)} /></Field>
                      <Field label="音乐结束" hint={issueText('music_end_at') ?? th.musicEnd}><DateTimeInput label="音乐结束" value={d.music_end_at} onChange={(v) => set('music_end_at', v)} /></Field>
                    </div>
                  )}
                </div>
              )}
            </Card>
          </div>
          <aside className="cp-admin-aside" aria-label="用户端预览">{preview}</aside>
        </div>

        <div className={`save-bar cp-admin-save${changed ? ' is-dirty' : ''}`}>
          <span className="save-bar-text">
            {changed ? `有 ${changed} 项修改尚未保存` : '所有修改都已保存'}
            {willPopup && <small>活动进行中，保存后弹窗会对所有用户再弹一次</small>}
          </span>
          <Button variant="ghost" icon={<RotateCcw size={15} />} disabled={!changed || saving} onClick={undo}>撤销修改</Button>
          <Button variant="primary" icon={<Save size={15} />} loading={saving} disabled={!changed} onClick={save}>保存</Button>
        </div>
      </div>
      <Drawer open={previewOpen} title="用户端预览" onClose={() => setPreviewOpen(false)} width={420}>{preview}</Drawer>
    </>
  );
}
