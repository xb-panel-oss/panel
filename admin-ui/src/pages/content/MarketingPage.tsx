import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowUpCircle, Eye, FileText, HeartHandshake, Save, Search, Send, TrendingUp, X } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { usePlans } from '../../lib/catalog';
import { formatCents, formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, PageHeader, Segmented, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';

type Kind = 'upgrade' | 'winback';
interface CouponState { valid: boolean; problem: string | null; desc: string | null; expire: number | null }
interface MarketingConfig {
  upgrade: { enable: boolean; threshold: number; coupon: string; plan_ids: number[] };
  winback: { enable: boolean; days: number; lookback: number; coupon: string };
  coupon_status?: Record<Kind, CouponState>;
}
type KindStats = { sent: number; converted: number; revenue: number };
interface PreviewKind { enabled: boolean; blocked: string | null; sent: number; samples: Array<{ user_id: number; email: string; text: string }> }
interface LogRow {
  id: number; user_id: number; email: string | null; kind: Kind; plan_name: string | null; target_plan_name: string | null;
  coupon_code: string | null; amount: number | null; converted: boolean; revenue: number; created_at: number;
}

const KIND_LABEL: Record<Kind, string> = { upgrade: '用量升级推荐', winback: '流失召回' };

function rate(s?: KindStats) {
  if (!s || !s.sent) return '—';
  return `${Math.round((s.converted / s.sent) * 1000) / 10}%`;
}

function CouponBadge({ code, state, optional }: { code: string; state?: CouponState; optional?: boolean }) {
  if (!state) return null;
  if (!code.trim()) return optional ? <Badge tone="neutral">不带码</Badge> : <Badge tone="warning">没填码，召回不会发</Badge>;
  if (!state.valid) return <Badge tone="warning">{state.problem}{optional ? '，邮件不带码' : '，召回已暂停'}</Badge>;
  return <Badge tone="success">码可用 · {state.desc}{state.expire ? ` · 到期 ${formatDate(state.expire, false)}` : ' · 长期有效'}</Badge>;
}

function SettingsCards({ onSaved }: { onSaved: () => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const { data, loading } = useAsync((signal) => api.get<{ data: MarketingConfig }>('/marketing/config', { signal }).then((r) => r.data), []);
  const [saved, setSaved] = useState<MarketingConfig | null>(null);
  const [d, setD] = useState<MarketingConfig | null>(null);
  const [saving, setSaving] = useState(false);
  useEffect(() => { if (data) { setSaved(data); setD(data); } }, [data]);

  if (!d || !saved) return <Card>{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>;

  const strip = (c: MarketingConfig) => ({ upgrade: c.upgrade, winback: c.winback });
  const dirty = JSON.stringify(strip(d)) !== JSON.stringify(strip(saved));
  const up = d.upgrade;
  const wb = d.winback;
  const setUp = (p: Partial<MarketingConfig['upgrade']>) => setD({ ...d, upgrade: { ...up, ...p } });
  const setWb = (p: Partial<MarketingConfig['winback']>) => setD({ ...d, winback: { ...wb, ...p } });
  const num = (v: string) => Math.floor(Number(v) || 0);
  const save = async () => {
    setSaving(true);
    try {
      const r = await api.post<{ data: MarketingConfig }>('/marketing/save', strip(d));
      setSaved(r.data);
      setD(r.data);
      fb.success('自动营销设置已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <div className="mk-grid">
        <Card
          title={<span className="mk-title"><ArrowUpCircle size={16} />用量升级推荐</span>}
          extra={<Switch checked={up.enable} onChange={(v) => setUp({ enable: v })} label={up.enable ? '已开启' : '已关闭'} />}
          className="mk-card"
        >
          <p className="mk-desc">周期订阅用户本期流量用到阈值时，发一封邮件推荐升级到下一档更大流量的套餐，写明要补多少差价（已扣当前套餐剩余价值，和下单页算法一致）。</p>
          <div className="form-grid">
            <Field label="提醒阈值" hint="本期已用流量达到套餐流量的百分比，50–99">
              <Input type="number" min={50} max={99} value={String(up.threshold)} onChange={(e) => setUp({ threshold: num(e.target.value) })} aria-label="提醒阈值" />
            </Field>
            <Field label="升级优惠码（可选）" hint="填了且对该用户可用时，补差价按用码后计算">
              <Input value={up.coupon} onChange={(e) => setUp({ coupon: e.target.value })} placeholder="不填则不带码" aria-label="升级优惠码" />
            </Field>
          </div>
          <div className="mk-badge-row"><CouponBadge code={saved.upgrade.coupon} state={saved.coupon_status?.upgrade} optional /></div>
          <Field label="对哪些套餐的用户发" full group hint="不勾选表示全部周期套餐；已是最大流量的套餐会自动跳过">
            <div className="check-list">
              {plans.map((p) => <CheckItem key={p.id} label={p.name} checked={up.plan_ids.includes(p.id)} onChange={(on) => setUp({ plan_ids: on ? [...up.plan_ids, p.id] : up.plan_ids.filter((x) => x !== p.id) })} />)}
            </div>
          </Field>
          <div className="ck-note">升级目标：同付费周期、流量更大的套餐里最小的一档（不可购买的自动换下一档）。每个流量周期最多一封，20 天内不重复；有待支付订单的、关了「流量耗尽邮件提醒」的用户不发。</div>
        </Card>

        <Card
          title={<span className="mk-title"><HeartHandshake size={16} />流失召回</span>}
          extra={<Switch checked={wb.enable} onChange={(v) => setWb({ enable: v })} label={wb.enable ? '已开启' : '已关闭'} />}
          className="mk-card"
        >
          <p className="mk-desc">付过款的老用户到期 N 天还没续费，发一封带回归优惠码的邮件，写明原套餐用码后的价格。</p>
          <div className="form-grid">
            <Field label="到期多少天后发" hint="1–90 天">
              <Input type="number" min={1} max={90} value={String(wb.days)} onChange={(e) => setWb({ days: num(e.target.value) })} aria-label="到期天数" />
            </Field>
            <Field label="最多回溯多少天" hint="只召回这几天内到期的，避免第一次开启就给很久以前的用户群发">
              <Input type="number" min={2} max={365} value={String(wb.lookback)} onChange={(e) => setWb({ lookback: num(e.target.value) })} aria-label="最多回溯天数" />
            </Field>
            <Field label="回归优惠码" hint="必填；码不存在、停用、过期或次数用完时召回自动暂停">
              <Input value={wb.coupon} onChange={(e) => setWb({ coupon: e.target.value })} placeholder="例如 BACK20" aria-label="回归优惠码" />
            </Field>
          </div>
          <div className="mk-badge-row"><CouponBadge code={saved.winback.coupon} state={saved.coupon_status?.winback} /></div>
          <div className="ck-note">每个到期周期最多一封；码对该用户用不了（如每人限用次数已用完）就不发。有待支付订单的、关了「到期提醒」的用户不发。建议在「优惠券」里给回归码设「每人限用 1 次」。</div>
        </Card>
      </div>
      <div className="ck-save mk-save">
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存设置</Button>
      </div>
    </>
  );
}

function PreviewCard({ nonce }: { nonce: number }) {
  const fb = useFeedback();
  const [data, setData] = useState<Record<Kind, PreviewKind> | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { setData(null); }, [nonce]);
  const load = async () => {
    setBusy(true);
    try {
      const r = await api.get<{ data: Record<Kind, PreviewKind> }>('/marketing/preview');
      setData(r.data);
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Card
      title={<span className="mk-title"><Eye size={16} />预览名单</span>}
      extra={<Button size="sm" variant="ghost" icon={<Eye size={14} />} loading={busy} onClick={load}>{data ? '重新计算' : '看看会发给谁'}</Button>}
      className="mk-preview"
    >
      {!data ? (
        <p className="muted small">按已保存的设置算一遍下一轮会发给哪些用户（开关关着也能算），只看不发。定时任务每小时第 20 分钟跑一次。</p>
      ) : (
        <div className="mk-preview-grid">
          {(['upgrade', 'winback'] as Kind[]).map((k) => (
            <div key={k} className="mk-preview-col">
              <div className="mk-preview-head">
                <b>{KIND_LABEL[k]}</b>
                {data[k].blocked ? <Badge tone="warning">暂停：{data[k].blocked}</Badge> : <Badge tone={data[k].enabled ? 'success' : 'neutral'}>{data[k].enabled ? '已开启' : '未开启'} · {data[k].sent} 人</Badge>}
              </div>
              {data[k].samples.length === 0 ? <p className="muted small">{data[k].blocked ? '先配好可用的回归码' : '当前没有符合条件的用户'}</p> : (
                <ul className="mk-sample">
                  {data[k].samples.map((s) => (
                    <li key={s.user_id}><Link to={`/users?q=${encodeURIComponent(s.email)}`} className="ellipsis">{s.email}</Link><span>{s.text}</span></li>
                  ))}
                  {data[k].sent > data[k].samples.length && <li className="muted small">…还有 {data[k].sent - data[k].samples.length} 人</li>}
                </ul>
              )}
            </div>
          ))}
        </div>
      )}
    </Card>
  );
}

export default function MarketingPage() {
  const stats = useAsync((signal) => api.get<{ data: Record<Kind, KindStats> }>('/marketing/stats', { signal }).then((r) => r.data), []);
  const s = stats.data;
  const [nonce, setNonce] = useState(0);
  const [kind, setKind] = useState<'' | Kind>('');
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [kw, setKw] = useState('');
  const q = useDebounced(kw);
  const params = { kind: kind || undefined, keyword: q.trim() || undefined, page, page_size: pageSize };
  const { data, loading } = useAsync((signal) => api.get<{ data: LogRow[]; total: number }>('/marketing/logs', { params, signal }), [JSON.stringify(params)]);

  const columns: Column<LogRow>[] = [
    { key: 'user', title: '用户', primary: true, render: (r) => <Link to={`/users?q=${encodeURIComponent(r.email ?? String(r.user_id))}`} className="ellipsis" style={{ maxWidth: 240 }}>{r.email ?? `#${r.user_id}`}</Link> },
    { key: 'kind', title: '类型', render: (r) => <Badge tone={r.kind === 'upgrade' ? 'accent' : 'info'}>{KIND_LABEL[r.kind]}</Badge> },
    {
      key: 'offer', title: '内容', render: (r) => (
        <span className="stack" style={{ gap: 2 }}>
          <span className="nowrap">{r.kind === 'upgrade' ? `${r.plan_name ?? '-'} → ${r.target_plan_name ?? '-'}` : (r.plan_name ?? '-')}</span>
          <span className="cell-sub">{r.amount != null ? `${r.kind === 'upgrade' ? '补差价' : '用码后'} ${formatCents(r.amount)}` : '未写价格'}{r.coupon_code ? ` · 码 ${r.coupon_code}` : ''}</span>
        </span>
      ),
    },
    { key: 'conv', title: '7 天内付款', render: (r) => r.converted ? <Badge tone="success">{formatCents(r.revenue)}</Badge> : <span className="muted">—</span> },
    { key: 'time', title: '发送时间', hideOnMobile: true, render: (r) => <span className="nowrap" title={formatDate(r.created_at)}>{formatRelative(r.created_at)}</span> },
  ];
  const filtered = !!(q || kind);

  return (
    <>
      <PageHeader
        title="自动营销"
        description="按用户行为自动发邮件：流量快用完时推荐补差价升级，到期没续费时发回归优惠码。两项默认关闭，每小时跑一次。"
        actions={<Link to="/mail-templates"><Button variant="ghost" icon={<FileText size={15} />}>编辑邮件内容</Button></Link>}
      />
      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini"><span><Send size={14} />升级推荐 · 近 30 天</span><b>{s?.upgrade.sent ?? '…'}</b><small className="kpi-mini-sub">已发邮件</small></div>
        <div className="kpi-mini"><span><TrendingUp size={14} />升级推荐转化</span><b>{s ? rate(s.upgrade) : '…'}</b><small className="kpi-mini-sub">{s ? `${s.upgrade.converted} 人付款 · ${formatCents(s.upgrade.revenue)}` : '…'}</small></div>
        <div className="kpi-mini"><span><Send size={14} />流失召回 · 近 30 天</span><b>{s?.winback.sent ?? '…'}</b><small className="kpi-mini-sub">已发邮件</small></div>
        <div className="kpi-mini"><span><TrendingUp size={14} />召回转化</span><b>{s ? rate(s.winback) : '…'}</b><small className="kpi-mini-sub">{s ? `${s.winback.converted} 人付款 · ${formatCents(s.winback.revenue)}` : '…'}</small></div>
      </div>
      <SettingsCards onSaved={() => { stats.reload(); setNonce((n) => n + 1); }} />
      <PreviewCard nonce={nonce} />
      <Card padded={false} title={<span style={{ padding: '0 4px' }}>发送记录</span>}>
        <div className="toolbar">
          <Segmented value={kind} onChange={(v) => { setKind(v); setPage(1); }} size="sm" options={[{ value: '', label: '全部' }, { value: 'upgrade', label: '升级推荐' }, { value: 'winback', label: '流失召回' }]} />
          <div className="search">
            <Search size={15} />
            <Input value={kw} onChange={(e) => { setKw(e.target.value); setPage(1); }} placeholder="按邮箱或用户 ID 搜索" />
          </div>
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setKw(''); setKind(''); setPage(1); }}>清除筛选</Button>}
        </div>
        <DataTable columns={columns} rows={data?.data ?? []} rowKey={(r) => r.id} loading={loading}
          empty={<Empty title={filtered ? '没有匹配的记录' : '还没有发过营销邮件'} icon={<Send size={22} />} />} />
        <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
    </>
  );
}
