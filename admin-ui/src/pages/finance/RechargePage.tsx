import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Banknote, CalendarDays, Gift, Minus, Plus, Save, Search, Users, Wallet, X } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { formatCents, formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, PageHeader, Segmented, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';

interface BonusTier { amount: number; bonus: number }
interface RechargeConfig {
  enable: boolean; min: number; max: number; presets: number[]; bonus: BonusTier[]; payment_ids: number[];
  payments: Array<{ id: number; name: string; payment: string; enable: boolean }>;
}
interface RechargeStats {
  today_amount: number; today_count: number; month_amount: number; month_bonus: number; month_count: number; month_users: number; pending_count: number;
  series: Array<{ date: string; amount: number }>;
}
interface RechargeRow {
  id: number; user_id: number; email: string | null; trade_no: string; amount: number; bonus_amount: number; handling_amount: number | null;
  payment: string | null; status: number; callback_no: string | null; paid_at: number | null; created_at: number;
}

const MAX_PRESETS = 8;
const MAX_BONUS = 6;
/** 表单里金额用「元」编辑，提交时转成分 */
const toYuan = (c: number) => Math.round(c) / 100;
const toCents = (y: number) => Math.round((Number(y) || 0) * 100);
const yuanText = (c: number) => `¥${(c / 100).toLocaleString('zh-CN', { maximumFractionDigits: 2 })}`;

function YuanInput({ cents, onChange, label, min = 1 }: { cents: number; onChange: (c: number) => void; label: string; min?: number }) {
  const [text, setText] = useState(String(toYuan(cents)));
  useEffect(() => { if (toCents(Number(text)) !== cents) setText(String(toYuan(cents))); }, [cents]); // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <span className="rc-yuan">
      <i>¥</i>
      <Input type="number" min={min} step="1" inputMode="decimal" aria-label={label} value={text}
        onChange={(e) => { setText(e.target.value); onChange(Math.max(0, toCents(Number(e.target.value)))); }} />
    </span>
  );
}

function RulesCard({ onSaved }: { onSaved: () => void }) {
  const fb = useFeedback();
  const { data, loading } = useAsync((signal) => api.get<{ data: RechargeConfig }>('/recharge/config', { signal }).then((r) => r.data), []);
  const [base, setBase] = useState<RechargeConfig | null>(null);
  const [d, setD] = useState<RechargeConfig | null>(null);
  const [saving, setSaving] = useState(false);
  useEffect(() => { if (data) { setBase(data); setD(data); } }, [data]);

  if (!d || !base) return <Card title="充值规则">{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>;

  const pick = (c: RechargeConfig) => JSON.stringify([c.enable, c.min, c.max, c.presets, c.bonus, c.payment_ids]);
  const dirty = pick(d) !== pick(base);
  const enabledPayments = d.payments.filter((p) => p.enable);
  const save = async () => {
    setSaving(true);
    try {
      const body = {
        enable: d.enable, min: d.min, max: d.max,
        presets: d.presets.filter((v) => v > 0),
        bonus: d.bonus.filter((t) => t.amount > 0 && t.bonus > 0),
        payment_ids: d.payment_ids,
      };
      const r = await api.post<{ data: RechargeConfig }>('/recharge/config/save', body);
      setBase(r.data); setD(r.data);
      fb.success('充值规则已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  const setPreset = (i: number, c: number) => setD({ ...d, presets: d.presets.map((x, j) => (j === i ? c : x)) });
  const setTier = (i: number, patch: Partial<BonusTier>) => setD({ ...d, bonus: d.bonus.map((t, j) => (j === i ? { ...t, ...patch } : t)) });
  const bestPreset = d.bonus.length ? Math.max(...d.bonus.map((t) => t.bonus / Math.max(t.amount, 1))) : 0;

  return (
    <Card title="充值规则" className="rc-rules"
      extra={<Switch checked={d.enable} onChange={(v) => setD({ ...d, enable: v })} label={d.enable ? '已开放' : '未开放'} />}>
      <div className="rc-range">
        <Field label="最低充值">
          <YuanInput label="最低充值金额" cents={d.min} onChange={(c) => setD({ ...d, min: c })} />
        </Field>
        <span className="rc-range-sep">—</span>
        <Field label="最高充值">
          <YuanInput label="最高充值金额" cents={d.max} onChange={(c) => setD({ ...d, max: c })} />
        </Field>
      </div>

      <Field label="快捷金额" full group hint={`用户充值弹窗里的金额按钮，最多 ${MAX_PRESETS} 个，要在最低和最高金额之间；用户也可以手动输入`}>
        <div className="rc-presets">
          {d.presets.map((v, i) => (
            <span key={i} className="rc-preset">
              <YuanInput label={`快捷金额 ${i + 1}`} cents={v} onChange={(c) => setPreset(i, c)} />
              <button type="button" className="rc-x" aria-label="删除这个金额" onClick={() => setD({ ...d, presets: d.presets.filter((_, j) => j !== i) })}><X size={13} /></button>
            </span>
          ))}
          <Button size="sm" variant="ghost" icon={<Plus size={14} />} disabled={d.presets.length >= MAX_PRESETS}
            onClick={() => setD({ ...d, presets: [...d.presets, Math.min(d.max, (d.presets[d.presets.length - 1] ?? 5000) * 2)] })}>加一个</Button>
        </div>
      </Field>

      <Field label="充值赠送" full group hint="满门槛送对应金额，按能达到的最高一档送一次；赠送部分直接进余额，但不算返佣和邀请奖励。不设置表示不送">
        <div className="rc-bonus">
          {d.bonus.length === 0 && <div className="muted small">暂无赠送规则</div>}
          {d.bonus.map((t, i) => (
            <div key={i} className="rc-tier">
              <span>满</span>
              <YuanInput label={`第 ${i + 1} 档门槛`} cents={t.amount} onChange={(c) => setTier(i, { amount: c })} />
              <span>送</span>
              <YuanInput label={`第 ${i + 1} 档赠送`} cents={t.bonus} onChange={(c) => setTier(i, { bonus: c })} />
              <small className={t.bonus / Math.max(t.amount, 1) === bestPreset ? 'is-best' : ''}>
                {t.amount > 0 ? `相当于 ${((t.bonus / t.amount) * 100).toFixed(1)}%` : ''}
              </small>
              <button type="button" className="rc-x" aria-label="删除这一档" onClick={() => setD({ ...d, bonus: d.bonus.filter((_, j) => j !== i) })}><Minus size={13} /></button>
            </div>
          ))}
          <Button size="sm" variant="ghost" icon={<Plus size={14} />} disabled={d.bonus.length >= MAX_BONUS}
            onClick={() => {
              const last = d.bonus[d.bonus.length - 1];
              setD({ ...d, bonus: [...d.bonus, last ? { amount: last.amount * 2, bonus: last.bonus * 2 } : { amount: 10000, bonus: 500 }] });
            }}>加一档</Button>
        </div>
      </Field>

      <Field label="可用的支付方式" full group hint="不勾选表示全部已启用的支付方式；有随机立减的通道（如易彩）建议不勾">
        <div className="check-list">
          {enabledPayments.length === 0 && <span className="muted small">还没有启用的支付方式</span>}
          {enabledPayments.map((p) => (
            <CheckItem key={p.id} label={p.name} checked={d.payment_ids.includes(p.id)}
              onChange={(on) => setD({ ...d, payment_ids: on ? [...d.payment_ids, p.id] : d.payment_ids.filter((x) => x !== p.id) })} />
          ))}
        </div>
      </Field>

      <div className="ck-note">
        充值成功后金额直接进账户余额，用户下单时自动抵扣。充值余额<b>不退款、不提现</b>，前台充值弹窗里会写明。
        用充值余额买套餐时，充值那部分照实付算返佣和首单邀请奖励；赠送部分不算。
      </div>
      <div className="ck-save">
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存规则</Button>
      </div>
    </Card>
  );
}

function TrendCard({ stats }: { stats: RechargeStats | null }) {
  const series = (stats?.series ?? []).slice(-14);
  const max = Math.max(1, ...series.map((s) => s.amount));
  return (
    <Card title="近 14 天充值到账" className="ck-trend">
      {!stats ? <Spinner /> : (
        <div className="ck-bars rc-bars">
          {series.map((s, i) => (
            <div key={s.date} className={`ck-bar${i === series.length - 1 ? ' is-today' : ''}`} title={`${s.date}：${yuanText(s.amount)}`}>
              <b>{s.amount ? Math.round(s.amount / 100) : ''}</b>
              <span style={{ height: `${Math.max(3, (s.amount / max) * 100)}%` }} />
              <small>{i === series.length - 1 ? '今天' : s.date.slice(8)}</small>
            </div>
          ))}
        </div>
      )}
    </Card>
  );
}

export default function RechargePage() {
  const stats = useAsync((signal) => api.get<{ data: RechargeStats }>('/recharge/stats', { signal }).then((r) => r.data), []);
  const s = stats.data;
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [kw, setKw] = useState('');
  const q = useDebounced(kw);
  const [status, setStatus] = useState<'' | '1' | '0'>('1');
  const params = { keyword: q.trim() || undefined, status: status === '' ? undefined : status, page, page_size: pageSize };
  const { data, loading } = useAsync((signal) => api.get<{ data: RechargeRow[]; total: number }>('/recharge/fetch', { params, signal }), [JSON.stringify(params)]);

  const columns: Column<RechargeRow>[] = [
    { key: 'user', title: '用户', primary: true, render: (r) => <Link to={`/users?q=${encodeURIComponent(r.email ?? String(r.user_id))}`} className="ellipsis" style={{ maxWidth: 220 }}>{r.email ?? `#${r.user_id}`}</Link> },
    {
      key: 'amount', title: '充值金额', render: (r) => (
        <span className="stack" style={{ gap: 2 }}>
          <b className="nowrap">{formatCents(r.amount)}</b>
          {r.bonus_amount > 0 && <span className="cell-sub">另送 {formatCents(r.bonus_amount)}</span>}
        </span>
      ),
    },
    { key: 'status', title: '状态', render: (r) => r.status === 1 ? <Badge tone="success" dot>已到账</Badge> : <Badge tone="warning" dot>待支付</Badge> },
    {
      key: 'payment', title: '支付方式', hideOnMobile: true, render: (r) => (
        <span className="stack" style={{ gap: 2 }}>
          <span className="nowrap">{r.payment ?? '—'}</span>
          {!!r.handling_amount && <span className="cell-sub">手续费 {formatCents(r.handling_amount)}</span>}
        </span>
      ),
    },
    { key: 'trade_no', title: '充值单号', hideOnMobile: true, render: (r) => <span className="mono small" title={r.callback_no ? `网关流水 ${r.callback_no}` : undefined}>{r.trade_no}</span> },
    { key: 'time', title: '时间', render: (r) => <span className="nowrap" title={formatDate(r.paid_at ?? r.created_at)}>{formatRelative(r.paid_at ?? r.created_at)}</span> },
  ];
  const filtered = !!q || status !== '1';

  return (
    <>
      <PageHeader
        title="余额充值"
        description="用户在「我的」页先充值到余额，下单时自动用余额抵扣。充值走现有支付方式，回调核对金额后到账。"
      />
      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini"><span><Banknote size={14} />今天到账</span><b>{s ? yuanText(s.today_amount) : '…'}</b><small className="kpi-mini-sub">{s ? `${s.today_count} 笔` : '…'}</small></div>
        <div className="kpi-mini"><span><CalendarDays size={14} />近 30 天到账</span><b>{s ? yuanText(s.month_amount) : '…'}</b><small className="kpi-mini-sub">{s ? `${s.month_count} 笔` : '…'}</small></div>
        <div className="kpi-mini"><span><Gift size={14} />近 30 天赠送</span><b>{s ? yuanText(s.month_bonus) : '…'}</b><small className="kpi-mini-sub">不计入实收</small></div>
        <div className="kpi-mini"><span><Users size={14} />近 30 天充值人数</span><b>{s?.month_users ?? '…'}</b><small className="kpi-mini-sub">{s ? `24 小时内待支付 ${s.pending_count} 笔` : '…'}</small></div>
      </div>
      <div className="ck-grid">
        <RulesCard onSaved={() => stats.reload()} />
        <TrendCard stats={s ?? null} />
      </div>
      <Card padded={false} title={<span style={{ padding: '0 4px' }}>充值记录</span>}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={kw} onChange={(e) => { setKw(e.target.value); setPage(1); }} placeholder="按邮箱、用户 ID 或充值单号搜索" />
          </div>
          <Segmented size="sm" value={status} onChange={(v) => { setStatus(v); setPage(1); }}
            options={[{ value: '1', label: '已到账' }, { value: '0', label: '待支付' }, { value: '', label: '全部' }]} />
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setKw(''); setStatus('1'); setPage(1); }}>清除筛选</Button>}
        </div>
        <DataTable columns={columns} rows={data?.data ?? []} rowKey={(r) => r.id} loading={loading}
          empty={<Empty title={filtered ? '没有匹配的记录' : '还没有人充值'} icon={<Wallet size={22} />} />} />
        <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
    </>
  );
}
