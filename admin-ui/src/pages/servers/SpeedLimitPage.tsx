import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Activity, Gauge, ListChecks, MoreHorizontal, Pencil, Plus, Save, Search, ShieldCheck, Trash2, UserMinus, Users, X, Zap } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { usePlans } from '../../lib/catalog';
import { formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, Menu, PageHeader, Segmented, Select, Spinner, Switch, Textarea } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';
import { ManualLimitModal, SourceBadge, endText, type SpeedRecord, type SpeedSource } from './speedShared';

interface Settings { auto_enable: boolean; notice_enable: boolean; notice_temp: string; notice_long: string }
interface BurstParams { window_minutes: number; threshold_gb: number; duration_minutes: number }
interface UsageParams { percent: number }
interface SpeedRule {
  id: number;
  name: string;
  type: 'burst' | 'usage';
  type_name: string;
  enabled: boolean;
  plan_ids: number[];
  speed_limit: number;
  params: Partial<BurstParams & UsageParams>;
  active_count: number;
  updated_at: number;
}
interface Overview {
  settings: Settings;
  rules: SpeedRule[];
  stats: { limited_users: number; plan_capped_users: number; manual: number; burst: number; usage: number; triggered_24h: number; exempt_users: number };
}
interface EffectiveRow { id: number; uuid: string; email: string | null; speed_limit: number; source: SpeedSource | 'plan'; expires_at: number | null }

/** 规则条件的一句话描述 */
export function ruleSummary(r: Pick<SpeedRule, 'type' | 'params' | 'speed_limit'>): string {
  if (r.type === 'burst') {
    const p = r.params as BurstParams;
    return `最近 ${p.window_minutes} 分钟用量超过 ${p.threshold_gb} GB，降到 ${r.speed_limit} Mbps，持续 ${p.duration_minutes} 分钟`;
  }
  return `本周期已用流量达到 ${(r.params as UsageParams).percent}%，降到 ${r.speed_limit} Mbps，直到流量重置`;
}

function SettingsCard({ value, onSaved }: { value: Settings; onSaved: () => void }) {
  const fb = useFeedback();
  const [d, setD] = useState(value);
  const [saving, setSaving] = useState(false);
  useEffect(() => setD(value), [value]);
  const dirty = JSON.stringify(d) !== JSON.stringify(value);
  const save = async () => {
    setSaving(true);
    try {
      await api.post('/speed-limit/settings/save', d);
      fb.success('设置已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  return (
    <Card title="基本设置" className="sl-settings">
      <div className="sl-switch-row">
        <div>
          <b>自动降速</b>
          <span className="muted small">总开关。关闭后所有自动降速立即结束，手动限速不受影响</span>
        </div>
        <Switch checked={d.auto_enable} onChange={(v) => setD({ ...d, auto_enable: v })} label={d.auto_enable ? '已开启' : '已关闭'} />
      </div>
      <div className="sl-switch-row">
        <div>
          <b>用户端提示</b>
          <span className="muted small">只给正在被降速的用户在首页显示一条提示，其他人看不到</span>
        </div>
        <Switch checked={d.notice_enable} onChange={(v) => setD({ ...d, notice_enable: v })} label={d.notice_enable ? '显示' : '不显示'} />
      </div>
      <Field label="临时降速提示" full hint="有结束时间时显示（突发高流量、限时手动限速）。{time} 会换成恢复时间">
        <Textarea rows={2} maxLength={200} value={d.notice_temp} onChange={(e) => setD({ ...d, notice_temp: e.target.value })} />
      </Field>
      <Field label="长期降速提示" full hint="没有结束时间时显示（周期用量、长期手动限速）">
        <Textarea rows={2} maxLength={200} value={d.notice_long} onChange={(e) => setD({ ...d, notice_long: e.target.value })} />
      </Field>
      <div className="ck-save">
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存设置</Button>
      </div>
    </Card>
  );
}

function RuleList({ rules, autoOn, onEdit, onChanged }: { rules: SpeedRule[]; autoOn: boolean; onEdit: (r: SpeedRule | null) => void; onChanged: () => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const planNames = (ids: number[]) => (ids.length ? ids.map((id) => plans.find((p) => p.id === id)?.name ?? `#${id}`).join('、') : '全部套餐');
  const toggle = async (r: SpeedRule, v: boolean) => {
    try {
      await api.post('/speed-limit/rule/toggle', { id: r.id, enabled: v });
      fb.success(v ? '规则已启用' : '规则已停用，相关降速已结束');
      onChanged();
    } catch (e) {
      fb.error(e);
    }
  };
  const drop = async (r: SpeedRule) => {
    const ok = await fb.confirm({ title: `删除规则「${r.name}」？`, description: r.active_count ? `正在被它降速的 ${r.active_count} 个用户会立即恢复。` : undefined, confirmText: '删除', danger: true });
    if (!ok) return;
    try {
      await api.post('/speed-limit/rule/drop', { id: r.id });
      fb.success('规则已删除');
      onChanged();
    } catch (e) {
      fb.error(e);
    }
  };
  return (
    <Card title="自动降速规则" extra={<Button size="sm" icon={<Plus size={14} />} onClick={() => onEdit(null)}>新建规则</Button>} className="sl-rules" padded={false}>
      {!autoOn && rules.length > 0 && <div className="sl-banner">自动降速总开关已关闭，下面的规则暂不生效</div>}
      {rules.length === 0 ? (
        <Empty title="还没有自动降速规则" description="建议先建一条「突发高流量」：比如最近 10 分钟用量超过 5 GB，降到 20 Mbps 持续 30 分钟。" icon={<Zap size={22} />} action={<Button size="sm" icon={<Plus size={14} />} onClick={() => onEdit(null)}>新建规则</Button>} />
      ) : (
        <ul className="sl-rule-list">
          {rules.map((r) => (
            <li key={r.id} className={r.enabled && autoOn ? '' : 'is-off'}>
              <span className={`sl-rule-icon is-${r.type}`}>{r.type === 'burst' ? <Zap size={16} /> : <Gauge size={16} />}</span>
              <div className="sl-rule-main">
                <div className="row" style={{ gap: 8, flexWrap: 'wrap' }}>
                  <b>{r.name}</b>
                  <Badge tone={r.type === 'burst' ? 'warning' : 'info'}>{r.type_name}</Badge>
                  {r.active_count > 0 && <Badge tone="accent" dot>{r.active_count} 人降速中</Badge>}
                </div>
                <div className="sl-rule-desc">{ruleSummary(r)}</div>
                <div className="cell-sub">适用：{planNames(r.plan_ids)}</div>
              </div>
              <Switch checked={r.enabled} onChange={(v) => toggle(r, v)} />
              <Menu
                trigger={<MoreHorizontal size={16} />}
                items={[
                  { label: '编辑', icon: <Pencil size={14} />, onClick: () => onEdit(r) },
                  { label: '删除', icon: <Trash2 size={14} />, danger: true, onClick: () => drop(r) },
                ]}
              />
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

const EMPTY_BURST: BurstParams = { window_minutes: 10, threshold_gb: 5, duration_minutes: 30 };

function RuleModal({ rule, open, onClose, onSaved }: { rule: SpeedRule | null; open: boolean; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const init = () => ({
    name: rule?.name ?? '',
    type: rule?.type ?? ('burst' as const),
    enabled: rule?.enabled ?? true,
    plan_ids: rule?.plan_ids ?? [],
    speed_limit: String(rule?.speed_limit ?? 20),
    burst: { ...EMPTY_BURST, ...(rule?.type === 'burst' ? rule.params : {}) } as BurstParams,
    percent: String(rule?.type === 'usage' ? rule.params.percent : 80),
  });
  const [d, setD] = useState(init);
  const [saving, setSaving] = useState(false);
  useEffect(() => { if (open) setD(init()); }, [open, rule?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const payload = {
    id: rule?.id,
    name: d.name.trim(),
    type: d.type,
    enabled: d.enabled,
    plan_ids: d.plan_ids,
    speed_limit: Math.floor(Number(d.speed_limit)) || 0,
    params: d.type === 'burst' ? d.burst : { percent: Number(d.percent) || 0 },
  };
  const previewKey = useDebounced(JSON.stringify({ type: payload.type, plan_ids: payload.plan_ids, params: payload.params }), 400);
  const preview = useAsync(
    (signal) => (open
      ? api.post<{ data: { count: number; users: Array<{ id: number; email: string; value: string }> } }>('/speed-limit/rule/preview', JSON.parse(previewKey), { signal }).then((r) => r.data)
      : Promise.resolve(null)),
    [previewKey, open],
  );

  const save = async () => {
    setSaving(true);
    try {
      await api.post('/speed-limit/rule/save', { ...payload, name: payload.name || (d.type === 'burst' ? '突发高流量' : '周期用量') });
      fb.success(rule ? '规则已更新' : '规则已创建，下一分钟开始生效');
      onSaved();
      onClose();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  const setBurst = (k: keyof BurstParams, v: string) => setD({ ...d, burst: { ...d.burst, [k]: Number(v) } });

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={rule ? '编辑规则' : '新建自动降速规则'}
      width={640}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button icon={<Save size={15} />} loading={saving} onClick={save}>保存规则</Button>
        </>
      }
    >
      <div className="stack" style={{ gap: 16 }}>
        {!rule && (
          <Segmented
            value={d.type}
            onChange={(v) => setD({ ...d, type: v })}
            options={[
              { value: 'burst', label: <span className="row" style={{ gap: 6 }}><Zap size={14} />突发高流量</span> },
              { value: 'usage', label: <span className="row" style={{ gap: 6 }}><Gauge size={14} />周期用量</span> },
            ]}
          />
        )}
        <div className="form-grid">
          <Field label="规则名称" full>
            <Input value={d.name} maxLength={64} onChange={(e) => setD({ ...d, name: e.target.value })} placeholder={d.type === 'burst' ? '例如：防单人打满入口' : '例如：用量超 80% 降速'} />
          </Field>
          {d.type === 'burst' ? (
            <>
              <Field label="统计最近" hint="1–60 分钟">
                <Input type="number" min={1} max={60} value={String(d.burst.window_minutes)} onChange={(e) => setBurst('window_minutes', e.target.value)} suffix="分钟" />
              </Field>
              <Field label="用量超过" hint="上行 + 下行，所有节点合计">
                <Input type="number" min={0.1} step={0.5} value={String(d.burst.threshold_gb)} onChange={(e) => setBurst('threshold_gb', e.target.value)} suffix="GB" />
              </Field>
              <Field label="降到">
                <Input type="number" min={1} value={d.speed_limit} onChange={(e) => setD({ ...d, speed_limit: e.target.value })} suffix="Mbps" />
              </Field>
              <Field label="持续" hint="到时间自动恢复，最多 1440 分钟">
                <Input type="number" min={1} max={1440} value={String(d.burst.duration_minutes)} onChange={(e) => setBurst('duration_minutes', e.target.value)} suffix="分钟" />
              </Field>
            </>
          ) : (
            <>
              <Field label="本周期已用达到" hint="按套餐总流量计算">
                <Input type="number" min={1} max={100} value={d.percent} onChange={(e) => setD({ ...d, percent: e.target.value })} suffix="%" />
              </Field>
              <Field label="降到" hint="流量重置、续费加流量后自动恢复">
                <Input type="number" min={1} value={d.speed_limit} onChange={(e) => setD({ ...d, speed_limit: e.target.value })} suffix="Mbps" />
              </Field>
            </>
          )}
          <Field label="适用套餐" full group hint="不勾选表示全部套餐">
            <div className="check-list">
              {plans.map((p) => <CheckItem key={p.id} label={p.name} checked={d.plan_ids.includes(p.id)} onChange={(on) => setD({ ...d, plan_ids: on ? [...d.plan_ids, p.id] : d.plan_ids.filter((x) => x !== p.id) })} />)}
            </div>
          </Field>
        </div>
        <div className="sl-preview">
          <div className="row" style={{ gap: 8 }}>
            <Users size={15} />
            {preview.loading || !preview.data ? <span className="muted">正在按当前数据估算…</span> : (
              <span>按当前数据，现在会命中 <b>{preview.data.count}</b> 个用户{payload.speed_limit > 0 && <>，降到 <b>{payload.speed_limit} Mbps</b></>}</span>
            )}
          </div>
          {preview.data && preview.data.users.length > 0 && (
            <div className="sl-preview-users">
              {preview.data.users.map((u) => <span key={u.id}>{u.email}<em>{u.value}</em></span>)}
              {preview.data.count > preview.data.users.length && <span className="muted">等 {preview.data.count} 人</span>}
            </div>
          )}
          <div className="cell-sub">白名单用户不会被命中。{d.type === 'burst' ? '突发用量按节点上报的实际流量统计，不乘节点倍率。' : ''}</div>
        </div>
        <Switch checked={d.enabled} onChange={(v) => setD({ ...d, enabled: v })} label={d.enabled ? '保存后启用' : '保存后先停用'} />
      </div>
    </Modal>
  );
}

function WhitelistCard({ count, onChanged }: { count: number; onChanged: () => void }) {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: Array<{ id: number; email: string }> }>('/speed-limit/exempts', { signal }).then((r) => r.data), [count]);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const set = async (userId: number, exempt: boolean) => {
    await api.post('/speed-limit/exempt', { user_id: userId, exempt });
    reload();
    onChanged();
  };
  const add = async () => {
    const kw = q.trim();
    if (!kw) return;
    setBusy(true);
    try {
      const filter = /^\d+$/.test(kw) ? [{ id: 'id', value: `eq:${kw}` }] : [{ id: 'email', value: `eq:${kw}` }];
      const r = await api.post<{ data: Array<{ id: number; email: string }> }>('/user/fetch', { pageSize: 1, current: 1, filter, sort: [] });
      const u = r.data[0];
      if (!u) { fb.error('没找到这个用户，邮箱要完整'); return; }
      await set(u.id, true);
      fb.success(`${u.email} 已加入白名单`);
      setQ('');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Card title="白名单" extra={<span className="muted small">不受手动限速和自动降速影响，只保留套餐上限</span>} className="sl-white">
      <div className="row">
        <Input value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && add()} placeholder="完整邮箱或用户 ID" />
        <Button variant="ghost" icon={<ShieldCheck size={15} />} loading={busy} onClick={add}>加入</Button>
      </div>
      {loading && !data ? <Spinner /> : !data?.length ? (
        <div className="muted small" style={{ marginTop: 12 }}>还没有白名单用户。VIP、测试账号可以放这里。</div>
      ) : (
        <ul className="sl-white-list">
          {data.map((u) => (
            <li key={u.id}>
              <Link to={`/users?q=${encodeURIComponent(u.email)}`} className="ellipsis">{u.email}</Link>
              <Button size="sm" variant="ghost" icon={<UserMinus size={14} />} onClick={async () => { try { await set(u.id, false); fb.success('已移出白名单'); } catch (e) { fb.error(e); } }}>移出</Button>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function EffectiveModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  const { data, loading } = useAsync((signal) => (open ? api.get<{ data: EffectiveRow[] }>('/speed-limit/effective', { signal }).then((r) => r.data) : Promise.resolve(null)), [open]);
  return (
    <Modal open={open} onClose={onClose} title="节点读取的限速名单" subtitle="节点侧同步脚本每 2 分钟读取一次；不在名单里的用户不限速" width={720}>
      <DataTable
        rows={data ?? []}
        rowKey={(r) => r.id}
        loading={loading}
        empty={<Empty title="当前没有需要限速的用户" />}
        columns={[
          { key: 'user', title: '用户', primary: true, render: (r) => <span className="ellipsis" style={{ maxWidth: 240 }}>{r.email ?? `#${r.id}`}</span> },
          { key: 'speed', title: '速度', render: (r) => <b className="nowrap">{r.speed_limit} Mbps</b> },
          { key: 'source', title: '来源', render: (r) => <SourceBadge source={r.source} /> },
          { key: 'until', title: '到期', render: (r) => <span className="muted nowrap">{r.expires_at ? formatDate(r.expires_at) : '—'}</span> },
        ]}
      />
      <div className="sl-api-note">
        接口：<code>GET /api/v1/server/SpeedLimit/list</code>，请求头 <code>Authorization: Bearer 通讯密钥</code>，返回 <code>users[]</code>（id、uuid、speed_limit、source、expires_at、scope）和 <code>ttl_seconds</code>，支持 ETag。
      </div>
    </Modal>
  );
}

export default function SpeedLimitPage() {
  const fb = useFeedback();
  const overview = useAsync((signal) => api.get<{ data: Overview }>('/speed-limit/overview', { signal }).then((r) => r.data), []);
  const o = overview.data;
  const [editing, setEditing] = useState<{ rule: SpeedRule | null } | null>(null);
  const [manualOpen, setManualOpen] = useState(false);
  const [listOpen, setListOpen] = useState(false);

  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [kw, setKw] = useState('');
  const q = useDebounced(kw);
  const [status, setStatus] = useState<'active' | 'all' | 'ended'>('active');
  const [source, setSource] = useState('');
  const params = { keyword: q.trim() || undefined, status: status === 'all' ? undefined : status, source: source || undefined, page, page_size: pageSize };
  const records = useAsync((signal) => api.get<{ data: SpeedRecord[]; total: number }>('/speed-limit/records', { params, signal }), [JSON.stringify(params), o]);

  const refresh = () => overview.reload();
  const release = async (r: SpeedRecord) => {
    const ok = await fb.confirm({ title: '解除这条限速？', description: <>{r.email} 会在节点下次同步时（约 2 分钟内）恢复速度。{r.source !== 'manual' && ' 如果仍满足规则条件，下一分钟可能再次触发。'}</>, confirmText: '解除' });
    if (!ok) return;
    try {
      await api.post('/speed-limit/release', { id: r.id });
      fb.success('已解除');
      refresh();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<SpeedRecord>[] = [
    { key: 'user', title: '用户', primary: true, render: (r) => <Link to={`/users?q=${encodeURIComponent(r.email ?? String(r.user_id))}`} className="ellipsis" style={{ maxWidth: 220 }}>{r.email ?? `#${r.user_id}`}</Link> },
    { key: 'speed', title: '速度', render: (r) => <b className="nowrap">{r.speed_limit} Mbps</b> },
    {
      key: 'source', title: '来源', render: (r) => (
        <span className="stack" style={{ gap: 2 }}>
          <SourceBadge source={r.source} />
          {(r.rule_name || r.admin_email) && <span className="cell-sub ellipsis" style={{ maxWidth: 160 }}>{r.rule_name ?? r.admin_email}</span>}
        </span>
      ),
    },
    { key: 'reason', title: '原因', hideOnMobile: true, render: (r) => <span className="ellipsis muted" style={{ maxWidth: 260 }} title={r.reason ?? ''}>{r.reason || '—'}</span> },
    { key: 'start', title: '开始', hideOnMobile: true, render: (r) => <span className="nowrap" title={formatDate(r.started_at)}>{formatRelative(r.started_at)}</span> },
    { key: 'end', title: '结束', render: (r) => (r.active ? <Badge tone="warning" dot>{endText(r)}</Badge> : <span className="muted small nowrap">{endText(r)}</span>) },
    { key: 'op', title: '', render: (r) => (r.active ? <Button size="sm" variant="ghost" icon={<X size={14} />} onClick={() => release(r)}>解除</Button> : null) },
  ];
  const filtered = !!(q || source || status !== 'active');

  return (
    <>
      <PageHeader
        title="限速规则"
        description="面板按规则算出谁该降速、降到多少，节点侧同步脚本约每 2 分钟读取名单执行。多个来源同时生效时取最低速度；套餐自带的上限在「套餐管理」的限速里设置。"
        actions={
          <>
            <Button variant="ghost" icon={<ListChecks size={15} />} onClick={() => setListOpen(true)}>节点名单</Button>
            <Button icon={<Gauge size={15} />} onClick={() => setManualOpen(true)}>手动限速</Button>
          </>
        }
      />
      <div className="kpi-strip">
        <div className="kpi-mini"><span><Gauge size={14} />正在降速</span><b>{o?.stats.limited_users ?? '…'}</b><small className="kpi-mini-sub">不含只有套餐上限的用户</small></div>
        <div className="kpi-mini"><span><Pencil size={14} />手动限速</span><b>{o?.stats.manual ?? '…'}</b><small className="kpi-mini-sub">生效中</small></div>
        <div className="kpi-mini"><span><Zap size={14} />自动降速</span><b>{o ? o.stats.burst + o.stats.usage : '…'}</b><small className="kpi-mini-sub">突发 {o?.stats.burst ?? '…'} · 用量 {o?.stats.usage ?? '…'}</small></div>
        <div className="kpi-mini"><span><Activity size={14} />近 24 小时触发</span><b>{o?.stats.triggered_24h ?? '…'}</b><small className="kpi-mini-sub">手动和自动合计</small></div>
        <div className="kpi-mini"><span><ShieldCheck size={14} />白名单</span><b>{o?.stats.exempt_users ?? '…'}</b><small className="kpi-mini-sub">不受规则影响</small></div>
      </div>
      {!o ? <Card><Spinner /></Card> : (
        <div className="sl-grid">
          <div className="stack" style={{ gap: 16 }}>
            <RuleList rules={o.rules} autoOn={o.settings.auto_enable} onEdit={(rule) => setEditing({ rule })} onChanged={refresh} />
            <WhitelistCard count={o.stats.exempt_users} onChanged={refresh} />
          </div>
          <SettingsCard value={o.settings} onSaved={refresh} />
        </div>
      )}
      <Card padded={false} title={<span style={{ padding: '0 4px' }}>限速记录</span>}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={kw} onChange={(e) => { setKw(e.target.value); setPage(1); }} placeholder="按邮箱或用户 ID 搜索" />
          </div>
          <Segmented size="sm" value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: 'active', label: '生效中' }, { value: 'ended', label: '已结束' }, { value: 'all', label: '全部' }]} />
          <Select value={source} onChange={(e) => { setSource(e.target.value); setPage(1); }} aria-label="来源" style={{ width: 140 }}>
            <option value="">全部来源</option>
            <option value="manual">手动限速</option>
            <option value="burst">突发高流量</option>
            <option value="usage">周期用量</option>
            <option value="share">多处同时使用</option>
          </Select>
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setKw(''); setSource(''); setStatus('active'); setPage(1); }}>清除筛选</Button>}
        </div>
        <DataTable columns={columns} rows={records.data?.data ?? []} rowKey={(r) => r.id} loading={records.loading}
          empty={<Empty title={status === 'active' && !q && !source ? '现在没有人被降速' : '没有匹配的记录'} icon={<Gauge size={22} />} />} />
        <Pagination page={page} pageSize={pageSize} total={records.data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
      <RuleModal open={!!editing} rule={editing?.rule ?? null} onClose={() => setEditing(null)} onSaved={refresh} />
      <ManualLimitModal open={manualOpen} onClose={() => setManualOpen(false)} onDone={refresh} />
      <EffectiveModal open={listOpen} onClose={() => setListOpen(false)} />
    </>
  );
}
