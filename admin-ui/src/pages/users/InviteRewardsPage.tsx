import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { Award, Ban, Gift, Search, Settings2, X } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { usePlans } from '../../lib/catalog';
import { formatDate } from '../../lib/format';
import type { InviteRewardConfig, InviteRewardRow, PagedWithMeta } from '../../lib/types';
import { DataTable, Pagination, type Column } from '../../components/DataTable';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, PageHeader, Segmented, Select, Spinner } from '../../components/ui';
import { Drawer, Modal, useFeedback } from '../../components/feedback';

const STATUS: Record<number, { label: string; tone: 'success' | 'neutral' | 'warning' }> = {
  0: { label: '未使用', tone: 'success' },
  1: { label: '已使用', tone: 'neutral' },
  2: { label: '已过期 / 已作废', tone: 'warning' },
};

function GrantModal({ config, onClose, onDone }: { config: InviteRewardConfig | null; onClose: () => void; onDone: () => void }) {
  const fb = useFeedback();
  const [email, setEmail] = useState('');
  const [type, setType] = useState<'reset' | 'topup'>('reset');
  const [gb, setGb] = useState('10');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const cap = config?.topup_cap_gb ?? 100;

  const submit = async () => {
    const amount = Number(gb);
    if (!email.trim()) return setError('请填写用户邮箱');
    if (type === 'topup' && !(amount > 0)) return setError('请填写加油包额度');
    if (type === 'topup' && amount > Math.max(1, cap)) return setError(`加油包额度不能超过 ${Math.max(1, cap)} GB`);
    setBusy(true);
    setError('');
    try {
      const res = await api.post<{ message?: string; data?: { id: number } }>('/invite-reward/grant', { user_email: email.trim(), type, ...(type === 'topup' ? { amount_gb: amount } : {}) });
      fb.success(`${res.message ?? '发放成功'}（奖励 #${res.data?.id ?? '-'}）`);
      onDone();
    } catch (e) {
      setError(e instanceof Error ? e.message : '发放失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open title="手动发放奖励" subtitle="用于补发或补偿，不关联订单和被邀请人" onClose={onClose} width={480}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>确认发放</Button></>}
    >
      <form className="stack" style={{ gap: 14 }} onSubmit={(e) => { e.preventDefault(); submit(); }}>
        <Field label="用户邮箱" required>
          <Input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="user@example.com" autoFocus />
        </Field>
        <Field label="奖励类型" required group>
          <Segmented value={type} onChange={setType} options={[{ value: 'reset', label: '重置卡' }, { value: 'topup', label: '流量加油包' }]} />
        </Field>
        {type === 'topup' && (
          <Field label="加油包额度" required hint={`上限 ${cap} GB；用户下次购买或续费时会被清掉（与自动发放一致）`}>
            <Input type="number" min={1} max={cap} step={1} value={gb} onChange={(e) => setGb(e.target.value)} suffix="GB" />
          </Field>
        )}
        <div className="muted small">有效期 {config?.valid_days ?? 30} 天；每人每种未使用的奖励最多持有 {config?.max_hold ?? 3} 个。</div>
        {error && <div className="form-error" role="alert">{error}</div>}
      </form>
    </Modal>
  );
}

function ConfigDrawer({ onClose, onSaved }: { onClose: () => void; onSaved: (c: InviteRewardConfig) => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const [form, setForm] = useState<Record<string, string> | null>(null);
  const [excluded, setExcluded] = useState<number[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const ctrl = new AbortController();
    api.get<{ data: InviteRewardConfig }>('/invite-reward/config', { signal: ctrl.signal }).then(({ data }) => {
      const { fixed_credential_excluded_plan_ids, ...rest } = data;
      setForm(Object.fromEntries(Object.entries(rest).map(([k, v]) => [k, String(v)])));
      setExcluded(fixed_credential_excluded_plan_ids ?? []);
    }).catch((e) => { if (!ctrl.signal.aborted) setError(e instanceof Error ? e.message : '加载失败'); });
    return () => ctrl.abort();
  }, []);

  const set = (k: string) => (e: { target: { value: string } }) => setForm((f) => ({ ...f!, [k]: e.target.value }));

  const submit = async () => {
    if (!form) return;
    const body: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(form)) {
      if (v.trim() === '' || isNaN(Number(v))) return setError('请把每一项都填成数字');
      body[k] = Number(v);
    }
    body.fixed_credential_excluded_plan_ids = excluded;
    setBusy(true);
    setError('');
    try {
      const res = await api.post<{ message?: string; data: InviteRewardConfig }>('/invite-reward/config', body);
      fb.success(res.message ?? '保存成功');
      onSaved(res.data);
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  const num = (k: string, label: string, hint: string, suffix: string, step = '1') => (
    <Field label={label} required hint={hint}>
      <Input type="number" min={0} step={step} value={form?.[k] ?? ''} onChange={set(k)} suffix={suffix} />
    </Field>
  );

  return (
    <Drawer open title="奖励规则设置" subtitle="修改后立即生效，只影响之后发放和使用的奖励，已发放奖励的到期日不变" onClose={onClose} width={640}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} disabled={!form} onClick={submit}>保存</Button></>}
    >
      {!form ? (error ? <div className="form-error" role="alert">{error}</div> : <Spinner />) : (
        <form className="form-grid" onSubmit={(e) => { e.preventDefault(); submit(); }}>
          <div className="form-section">奖励发放</div>
          {num('max_hold', '每种奖励最多持有', '同一用户未使用的同类奖励上限', '个')}
          {num('valid_days', '奖励有效期', '从发放时算起', '天')}
          {num('topup_rate_percent', '加油包比例', '按被邀请人套餐流量的百分比计算', '%', '0.1')}
          {num('topup_cap_gb', '加油包上限', '单个加油包最多多少流量', 'GB')}
          {num('min_paid_amount_yuan', '首单实付门槛', '被邀请人首单实付达到这个金额才发奖励', '元', '0.01')}
          {num('monthly_reset_limit', '每月最多用重置卡', '每个用户每月可使用的重置卡数量', '张')}
          <div className="form-section">体验包与固定凭证</div>
          <Field label="体验包套餐" required hint="体验包订单不触发邀请奖励">
            <Select value={form.trial_plan_id} onChange={set('trial_plan_id')}>
              <option value="0">不设置</option>
              {plans.map((p) => <option key={p.id} value={p.id}>{p.name}（#{p.id}）</option>)}
              {form.trial_plan_id !== '0' && !plans.some((p) => String(p.id) === form.trial_plan_id) && <option value={form.trial_plan_id}>#{form.trial_plan_id}</option>}
            </Select>
          </Field>
          <Field label="不下发固定凭证节点的套餐" full group hint="勾选的套餐的用户拿不到配置了固定凭证的节点；都不勾选表示不限制">
            <div className="check-list">
              {plans.map((p) => <CheckItem key={p.id} label={p.name} checked={excluded.includes(p.id)} onChange={(on) => setExcluded(on ? [...excluded, p.id] : excluded.filter((x) => x !== p.id))} />)}
              {excluded.filter((id) => !plans.some((p) => p.id === id)).map((id) => <CheckItem key={id} label={`#${id}（套餐不存在）`} checked onChange={() => setExcluded(excluded.filter((x) => x !== id))} />)}
            </div>
          </Field>
          {error && <div className="form-error field-full" role="alert">{error}</div>}
        </form>
      )}
    </Drawer>
  );
}

export default function InviteRewardsPage() {
  const fb = useFeedback();
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [email, setEmail] = useState('');
  const q = useDebounced(email);
  const [type, setType] = useState('');
  const [status, setStatus] = useState('');
  const [granting, setGranting] = useState(false);
  const [configuring, setConfiguring] = useState(false);

  const params = useMemo(() => ({ page, per_page: pageSize, user_email: q.trim(), type, status }), [page, pageSize, q, type, status]);
  const { data, loading, reload } = useAsync((signal) => api.get<PagedWithMeta<InviteRewardRow>>('/invite-reward/fetch', { params, signal }), [JSON.stringify(params)]);
  const stats = useAsync((signal) => api.get<{ data: { total: number; unused_reset: number; unused_topup: number; used: number; expired: number } }>('/invite-reward/stats', { signal }).then((r) => r.data), []);
  const config = useAsync((signal) => api.get<{ data: InviteRewardConfig }>('/invite-reward/config', { signal }).then((r) => r.data), []);
  const rows = data?.data ?? [];

  const refresh = () => {
    reload();
    stats.reload();
  };

  const voidReward = async (r: InviteRewardRow) => {
    const ok = await fb.confirm({ title: `作废奖励 #${r.id}？`, description: `${r.user_email} 的这张${r.type_name}作废后无法再使用。`, confirmText: '作废', danger: true });
    if (!ok) return;
    try {
      const res = await api.post<{ message?: string }>('/invite-reward/void', { id: r.id });
      fb.success(res.message ?? '已作废');
      refresh();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<InviteRewardRow>[] = [
    {
      key: 'user',
      title: '用户',
      primary: true,
      render: (r) => (
        <div className="stack" style={{ gap: 2, minWidth: 0 }}>
          <Link to={`/users?q=${encodeURIComponent(r.user_email)}`} className="ellipsis" style={{ maxWidth: 220 }}>{r.user_email}</Link>
          <span className="cell-sub">#{r.user_id} · 奖励 #{r.id}</span>
        </div>
      ),
    },
    { key: 'type', title: '类型', render: (r) => <Badge tone={r.type === 'reset' ? 'accent' : 'info'}>{r.type_name}</Badge> },
    { key: 'amount', title: '额度', align: 'right', render: (r) => (r.type === 'topup' ? <b className="num">{r.amount_gb} GB</b> : <span className="muted">-</span>) },
    {
      key: 'source',
      title: '来源',
      render: (r) => (
        <div className="stack" style={{ gap: 2, minWidth: 0 }}>
          {r.invitee_email ? <span className="ellipsis" style={{ maxWidth: 200 }}>邀请 {r.invitee_email}</span> : <span className="muted">手动发放</span>}
          {r.order_id && <Link className="cell-sub" to={`/orders?user_id=${r.user_id}`}>订单 #{r.order_id}</Link>}
        </div>
      ),
    },
    { key: 'status', title: '状态', render: (r) => <Badge tone={STATUS[r.status]?.tone ?? 'neutral'} dot>{r.status_name || STATUS[r.status]?.label}</Badge> },
    {
      key: 'time',
      title: '发放 / 到期',
      hideOnMobile: true,
      render: (r) => (
        <div className="stack small" style={{ gap: 2 }}>
          <span>{formatDate(r.created_at)}</span>
          <span className="muted">{r.used_at ? `已于 ${formatDate(r.used_at)} 使用` : `到期 ${formatDate(r.expires_at)}`}</span>
        </div>
      ),
    },
    {
      key: 'actions',
      title: '',
      sticky: true,
      render: (r) => (r.status === 0 ? <Button size="sm" variant="danger-ghost" icon={<Ban size={14} />} onClick={() => voidReward(r)}>作废</Button> : null),
    },
  ];

  const s = stats.data;
  const filtered = !!(q || type || status);

  return (
    <>
      <PageHeader
        title="邀请奖励"
        description="邀请人在被邀请人首单完成后获得重置卡或流量加油包。这里可以查看、手动发放、作废奖励，并调整奖励规则。"
        actions={<>
          <Button icon={<Settings2 size={16} />} onClick={() => setConfiguring(true)}>奖励规则</Button>
          <Button variant="primary" icon={<Gift size={16} />} onClick={() => setGranting(true)}>手动发放</Button>
        </>}
      />
      <div className="kpi-strip">
        <button type="button" className={`kpi-mini${!status && !type ? ' is-active' : ''}`} onClick={() => { setStatus(''); setType(''); setPage(1); }}><span>奖励总数</span><b>{s?.total ?? '-'}</b></button>
        <button type="button" className={`kpi-mini${status === '0' && type === 'reset' ? ' is-active' : ''}`} onClick={() => { setStatus('0'); setType('reset'); setPage(1); }}><span>未用重置卡</span><b>{s?.unused_reset ?? '-'}</b></button>
        <button type="button" className={`kpi-mini${status === '0' && type === 'topup' ? ' is-active' : ''}`} onClick={() => { setStatus('0'); setType('topup'); setPage(1); }}><span>未用加油包</span><b>{s?.unused_topup ?? '-'}</b></button>
        <button type="button" className={`kpi-mini${status === '1' && !type ? ' is-active' : ''}`} onClick={() => { setStatus('1'); setType(''); setPage(1); }}><span>已使用</span><b>{s?.used ?? '-'}</b></button>
        <button type="button" className={`kpi-mini${status === '2' && !type ? ' is-active' : ''}`} onClick={() => { setStatus('2'); setType(''); setPage(1); }}><span>已过期 / 已作废</span><b>{s?.expired ?? '-'}</b></button>
      </div>
      {config.data && (
        <div className="rule-summary">
          <Award size={16} />
          <span>当前规则：首单实付满 <b>¥{config.data.min_paid_amount_yuan}</b> 发奖励，有效期 <b>{config.data.valid_days}</b> 天，每种最多持有 <b>{config.data.max_hold}</b> 个，加油包按套餐流量 <b>{config.data.topup_rate_percent}%</b>（上限 {config.data.topup_cap_gb} GB），每月最多用 <b>{config.data.monthly_reset_limit}</b> 张重置卡。</span>
          <button type="button" className="chip-btn" onClick={() => setConfiguring(true)}>修改</button>
        </div>
      )}
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={email} onChange={(e) => { setEmail(e.target.value); setPage(1); }} placeholder="按用户邮箱搜索" />
          </div>
          <Select value={type} onChange={(e) => { setType(e.target.value); setPage(1); }} aria-label="奖励类型" style={{ width: 140 }}>
            <option value="">全部类型</option>
            <option value="reset">重置卡</option>
            <option value="topup">流量加油包</option>
          </Select>
          <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} aria-label="奖励状态" style={{ width: 160 }}>
            <option value="">全部状态</option>
            <option value="0">未使用</option>
            <option value="1">已使用</option>
            <option value="2">已过期 / 已作废</option>
          </Select>
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setEmail(''); setType(''); setStatus(''); setPage(1); }}>清除筛选</Button>}
        </div>
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(r) => r.id}
          loading={loading}
          empty={<Empty title={filtered ? '没有匹配的奖励' : '还没有邀请奖励'} icon={<Award size={22} />} />}
        />
        <Pagination page={page} pageSize={pageSize} total={data?.pagination.total ?? 0} pageSizes={[20, 50, 100]} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
      {granting && <GrantModal config={config.data} onClose={() => setGranting(false)} onDone={() => { setGranting(false); setPage(1); refresh(); }} />}
      {configuring && <ConfigDrawer onClose={() => setConfiguring(false)} onSaved={(c) => { setConfiguring(false); config.setData(c); }} />}
    </>
  );
}
