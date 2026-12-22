import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Eye, Gauge, KeyRound, Mail, Save, Search, Share2, ShieldCheck, UserCheck, X } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, Menu, PageHeader, Segmented, Select, Spinner, Switch, type Tone } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';

type Mode = 'off' | 'observe' | 'enforce';
type Action = 'observe' | 'remind' | 'limit' | 'reset';
type NumKey = 'default_limit' | 'sustain_minutes' | 'cooldown_hours' | 'window_days' | 'limit_at' | 'limit_speed' | 'limit_hours' | 'reset_at';
type Settings = { mode: Mode; limit_enable: boolean; reset_enable: boolean } & Record<NumKey, number>;
interface LiveRow { user_id: number; email: string; plan_name: string | null; networks: number; allowed: number; ips: string[]; since: number }
interface Overview { settings: Settings; live: LiveRow[]; counts: Record<Action, number>; exempt_users: number }
interface EventRow {
  id: number; user_id: number; email: string | null; plan_name: string | null; banned: boolean; exempt: boolean;
  action: Action; networks: number; allowed: number; ips: string[]; duration_minutes: number; manual: boolean; ignored: boolean; created_at: number;
}

const ACTION: Record<Action, { label: string; tone: Tone }> = {
  observe: { label: '只记录', tone: 'neutral' },
  remind: { label: '已提醒', tone: 'info' },
  limit: { label: '已限速', tone: 'warning' },
  reset: { label: '已重置订阅', tone: 'danger' },
};
const MODE_HINT: Record<Mode, string> = {
  off: '不检查，也不记录。',
  observe: '只记录超限的用户，不通知也不处罚。建议先观察几天，确认名单准确再开自动处理。',
  enforce: '按累计次数自动处理：第 1 次一定先提醒，之后再限速、重置订阅。不会自动封号。',
};
const NUM_KEYS: NumKey[] = ['default_limit', 'sustain_minutes', 'cooldown_hours', 'window_days', 'limit_at', 'limit_speed', 'limit_hours', 'reset_at'];

function SettingsCard({ value, onSaved }: { value: Settings; onSaved: () => void }) {
  const fb = useFeedback();
  const init = () => ({ mode: value.mode, limit_enable: value.limit_enable, reset_enable: value.reset_enable, ...Object.fromEntries(NUM_KEYS.map((k) => [k, String(value[k])])) as Record<NumKey, string> });
  const [d, setD] = useState(init);
  const [saving, setSaving] = useState(false);
  useEffect(() => setD(init()), [value]); // eslint-disable-line react-hooks/exhaustive-deps
  const dirty = JSON.stringify(d) !== JSON.stringify(init());
  const num = (key: NumKey, suffix: string) => <Input type="number" min={1} step={1} value={d[key]} onChange={(e) => setD({ ...d, [key]: e.target.value })} suffix={suffix} />;

  const save = async () => {
    if (d.mode === 'enforce' && value.mode !== 'enforce') {
      const ok = await fb.confirm({ title: '开启自动处理？', description: '之后持续超限的用户会自动收到邮件，再犯会被限速或重置订阅链接。', confirmText: '开启' });
      if (!ok) return;
    }
    setSaving(true);
    try {
      await api.post('/risk/share/settings', { ...d, ...Object.fromEntries(NUM_KEYS.map((k) => [k, Number(d[k])])) });
      fb.success('设置已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card
      title="设置"
      extra={
        <span className="row" style={{ gap: 10 }}>
          {dirty && <span className="muted small">有未保存的修改</span>}
          <Button size="sm" icon={<Save size={14} />} loading={saving} disabled={!dirty} onClick={save}>保存设置</Button>
        </span>
      }
    >
      <div className="sg-mode">
        <Segmented value={d.mode} onChange={(mode) => setD({ ...d, mode })} options={[{ value: 'off', label: '关闭' }, { value: 'observe', label: '只观察' }, { value: 'enforce', label: '自动处理' }]} />
        <span className="muted small">{MODE_HINT[d.mode]}</span>
      </div>
      {d.mode !== 'off' && (
        <div className="sg-fields">
          <Field label="默认允许的网络数" hint="套餐设了设备数的，按设备数算">{num('default_limit', '个')}</Field>
          <Field label="持续多久算超限" hint="至少 10 分钟，避免误判切换网络">{num('sustain_minutes', '分钟')}</Field>
          <Field label="两次处理的间隔" hint="给用户时间调整">{num('cooldown_hours', '小时')}</Field>
          <Field label="累计次数统计范围" hint="超过这个时间重新算第 1 次">{num('window_days', '天')}</Field>
        </div>
      )}
      {d.mode === 'enforce' && (
        <div className="sg-steps">
          <section>
            <header><b><Mail size={15} />提醒</b><Badge tone="info">第 1 次</Badge></header>
            <p>发邮件，并在用户首页提示 3 天。第 1 次固定是提醒，不会直接处罚。</p>
          </section>
          <section className={d.limit_enable ? undefined : 'is-off'}>
            <header><b><Gauge size={15} />限速</b><Switch checked={d.limit_enable} onChange={(v) => setD({ ...d, limit_enable: v })} label={d.limit_enable ? '已开启' : '已关闭'} /></header>
            <p>临时降低网速，到时自动恢复。</p>
            {d.limit_enable && (
              <div className="sg-step-fields">
                <Field label="从第几次开始">{num('limit_at', '次')}</Field>
                <Field label="降到">{num('limit_speed', 'Mbps')}</Field>
                <Field label="持续">{num('limit_hours', '小时')}</Field>
              </div>
            )}
          </section>
          <section className={d.reset_enable ? undefined : 'is-off'}>
            <header><b><KeyRound size={15} />重置订阅</b><Switch checked={d.reset_enable} onChange={(v) => setD({ ...d, reset_enable: v })} label={d.reset_enable ? '已开启' : '已关闭'} /></header>
            <p>旧链接失效，用户要重新导入。</p>
            {d.reset_enable && <div className="sg-step-fields"><Field label="从第几次开始">{num('reset_at', '次')}</Field></div>}
          </section>
        </div>
      )}
    </Card>
  );
}

function UserLink({ id, email, sub }: { id: number; email: string | null; sub?: string | null }) {
  return (
    <span className="stack" style={{ gap: 2, minWidth: 0 }}>
      <Link to={`/users?q=${encodeURIComponent(email ?? String(id))}`} className="ellipsis" style={{ maxWidth: 220 }}>{email ?? `#${id}`}</Link>
      <span className="cell-sub">{sub ?? '无套餐'}</span>
    </span>
  );
}

function Networks({ n, allowed }: { n: number; allowed: number }) {
  return <span className="nowrap"><b className="risk-num is-danger">{n}</b><span className="muted small"> / 允许 {allowed}</span></span>;
}

function Ips({ ips }: { ips: string[] }) {
  return (
    <span className="ip-list" title={ips.join('\n')}>
      {ips.slice(0, 3).map((ip) => <code key={ip}>{ip}</code>)}
      {ips.length > 3 && <span className="muted small">+{ips.length - 3}</span>}
    </span>
  );
}

export default function ShareGuardPage() {
  const fb = useFeedback();
  const overview = useAsync((signal) => api.get<{ data: Overview }>('/risk/share/overview', { signal }).then((r) => r.data), []);
  const o = overview.data;
  const [picked, setTab] = useState<'live' | 'events' | null>(null);
  // 有人正在超限时先看名单，否则直接看记录
  const tab = picked ?? (o?.live.length ? 'live' : 'events');
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [kw, setKw] = useState('');
  const q = useDebounced(kw);
  const [action, setAction] = useState('');
  const params = { keyword: q.trim() || undefined, action: action || undefined, page, page_size: pageSize };
  const events = useAsync((signal) => api.get<{ data: EventRow[]; total: number }>('/risk/share/events', { params, signal }), [JSON.stringify(params), o]);

  const post = async (path: string, body: Record<string, unknown>, done: string) => {
    try {
      await api.post(path, body);
      fb.success(done);
      overview.reload();
    } catch (e) {
      fb.error(e);
    }
  };
  const handle = async (r: EventRow, act: 'remind' | 'limit' | 'reset') => {
    const s = o!.settings;
    const text = {
      remind: { title: '发送提醒？', description: `会给 ${r.email} 发邮件，并在用户端首页显示提示。`, confirmText: '发送' },
      limit: { title: '限速？', description: `${r.email} 的网速会降到 ${s.limit_speed} Mbps，持续 ${s.limit_hours} 小时，并收到邮件说明。`, confirmText: '限速' },
      reset: { title: '重置订阅链接？', description: `${r.email} 的旧链接会立即失效，所有设备都要重新导入，用户会收到邮件说明。`, confirmText: '重置', danger: true },
    }[act];
    if (await fb.confirm(text)) await post('/risk/share/handle', { id: r.id, action: act }, '已处理');
  };
  const ignore = async (r: EventRow, exempt: boolean) => {
    const ok = await fb.confirm({
      title: exempt ? '标记误判并加入白名单？' : '标记为误判？',
      description: exempt ? `${r.email} 以后不再检查共享，也不受限速规则影响。` : '这条记录不计入累计次数，由它产生的限速会立即解除。',
      confirmText: '确定',
    });
    if (ok) await post('/risk/share/ignore', { id: r.id, exempt }, exempt ? '已加入白名单' : '已标记为误判');
  };

  const liveCols: Column<LiveRow>[] = [
    { key: 'user', title: '用户', primary: true, render: (r) => <UserLink id={r.user_id} email={r.email} sub={r.plan_name} /> },
    { key: 'n', title: '同时使用的网络', render: (r) => <Networks n={r.networks} allowed={r.allowed} /> },
    { key: 'ips', title: 'IP', hideOnMobile: true, render: (r) => <Ips ips={r.ips} /> },
    { key: 'since', title: '开始', render: (r) => <span className="nowrap" title={formatDate(r.since)}>{formatRelative(r.since)}</span> },
  ];
  const columns: Column<EventRow>[] = [
    { key: 'user', title: '用户', primary: true, render: (r) => <UserLink id={r.user_id} email={r.email} sub={r.plan_name} /> },
    { key: 'n', title: '同时使用的网络', render: (r) => <Networks n={r.networks} allowed={r.allowed} /> },
    { key: 'dur', title: '持续', render: (r) => <span className="nowrap">{r.duration_minutes} 分钟</span> },
    {
      key: 'action', title: '处理', render: (r) => (
        <span className="row" style={{ gap: 6, flexWrap: 'wrap' }}>
          <Badge tone={ACTION[r.action].tone}>{ACTION[r.action].label}</Badge>
          {r.manual && <Badge tone="neutral">手动</Badge>}
          {r.ignored && <Badge tone="success">误判</Badge>}
          {r.exempt && <Badge tone="success">白名单</Badge>}
        </span>
      ),
    },
    { key: 'ips', title: 'IP', hideOnMobile: true, render: (r) => <Ips ips={r.ips} /> },
    { key: 'at', title: '时间', render: (r) => <span className="nowrap" title={formatDate(r.created_at)}>{formatRelative(r.created_at)}</span> },
    {
      key: 'op', title: '', sticky: true, render: (r) => (
        <Menu items={[
          { label: '发送提醒', icon: <Mail size={15} />, disabled: !r.email, onClick: () => handle(r, 'remind') },
          { label: '限速', icon: <Gauge size={15} />, disabled: !r.email || r.exempt, onClick: () => handle(r, 'limit') },
          { label: '重置订阅链接', icon: <KeyRound size={15} />, danger: true, disabled: !r.email, onClick: () => handle(r, 'reset') },
          { divider: true, label: '' },
          { label: '标记为误判', icon: <X size={15} />, disabled: r.ignored, onClick: () => ignore(r, false) },
          { label: '误判并加入白名单', icon: <UserCheck size={15} />, disabled: r.exempt || !r.email, onClick: () => ignore(r, true) },
        ]} />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="防共享"
        description="找出多个网络持续同时使用同一订阅的用户。系统只看得到 IP，同一网络里的多台设备算 1 个，所以数字是「至少几处在用」。"
      />
      <div className="kpi-strip">
        <div className={`kpi-mini${o?.live.length ? ' is-danger' : ''}`}><span><Share2 size={14} />正在超限</span><b>{o?.live.length ?? '…'}</b><small className="kpi-mini-sub">每分钟检查</small></div>
        <div className="kpi-mini"><span><Eye size={14} />只记录</span><b>{o?.counts.observe ?? '…'}</b><small className="kpi-mini-sub">近 30 天</small></div>
        <div className="kpi-mini"><span><Mail size={14} />提醒</span><b>{o?.counts.remind ?? '…'}</b><small className="kpi-mini-sub">近 30 天</small></div>
        <div className="kpi-mini"><span><Gauge size={14} />限速</span><b>{o?.counts.limit ?? '…'}</b><small className="kpi-mini-sub">近 30 天</small></div>
        <div className="kpi-mini"><span><KeyRound size={14} />重置订阅</span><b>{o?.counts.reset ?? '…'}</b><small className="kpi-mini-sub">近 30 天</small></div>
      </div>
      {!o ? <Card>{overview.error ? <Empty title="加载失败" action={<Button onClick={overview.reload}>重试</Button>} /> : <Spinner />}</Card> : (
        <SettingsCard value={o.settings} onSaved={overview.reload} />
      )}
      <Card padded={false} className="sg-list">
        <div className="toolbar">
          <Segmented size="sm" value={tab} onChange={setTab} options={[{ value: 'live', label: `正在超限 ${o?.live.length ?? ''}`.trim() }, { value: 'events', label: '处理记录' }]} />
          {tab === 'events' && (
            <>
              <div className="search">
                <Search size={15} />
                <Input value={kw} onChange={(e) => { setKw(e.target.value); setPage(1); }} placeholder="按邮箱搜索" />
              </div>
              <Select value={action} onChange={(e) => { setAction(e.target.value); setPage(1); }} aria-label="处理方式" style={{ width: 140 }}>
                <option value="">全部处理</option>
                {(Object.keys(ACTION) as Action[]).map((k) => <option key={k} value={k}>{ACTION[k].label}</option>)}
              </Select>
            </>
          )}
          <Link to="/speed-limit" className="small sg-exempt">白名单 {o?.exempt_users ?? '…'} 人</Link>
        </div>
        {tab === 'live' ? (
          <DataTable columns={liveCols} rows={o?.live ?? []} rowKey={(r) => r.user_id} loading={overview.loading}
            empty={<Empty title={o?.settings.mode === 'off' ? '检查已关闭' : '现在没有人超限'} description={!o || o.settings.mode === 'off' ? undefined : `连续超限 ${o.settings.sustain_minutes} 分钟才会记录和处理`} icon={<ShieldCheck size={22} />} />} />
        ) : (
          <>
            <DataTable columns={columns} rows={events.data?.data ?? []} rowKey={(r) => r.id} loading={events.loading} rowClassName={(r) => (r.ignored ? 'is-muted' : undefined)}
              empty={<Empty title={q || action ? '没有匹配的记录' : '还没有记录'} icon={<ShieldCheck size={22} />} />} />
            <Pagination page={page} pageSize={pageSize} total={events.data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
          </>
        )}
      </Card>
    </>
  );
}
