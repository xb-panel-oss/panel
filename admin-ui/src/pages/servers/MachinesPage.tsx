import { useMemo, useState } from 'react';
import { Copy, Cpu, KeyRound, Network, Pencil, Plus, RefreshCw, Search, Server, Terminal, Trash2 } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { copyText, formatBytes, formatDate, percent } from '../../lib/format';
import { NODE_TYPES, type Machine } from '../../lib/types';
import { DataTable, type Column } from '../../components/DataTable';
import { Badge, Button, Card, Empty, Field, Input, KV, Menu, PageHeader, Progress, Segmented, Spinner, Switch, Textarea, type Tone } from '../../components/ui';
import { Drawer, Modal, useFeedback } from '../../components/feedback';
import { LineChart } from '../../components/LineChart';

type MachineState = 'online' | 'offline' | 'never' | 'inactive';

// 与旧后台一致：停用优先；从未上报为 never；最近 5 分钟有心跳算在线
export function machineState(m: Machine): MachineState {
  if (!m.is_active) return 'inactive';
  if (!m.last_seen_at) return 'never';
  return Date.now() / 1000 - m.last_seen_at < 300 ? 'online' : 'offline';
}

const STATE: Record<MachineState, { label: string; tone: Tone }> = {
  online: { label: '在线', tone: 'success' },
  offline: { label: '离线', tone: 'danger' },
  never: { label: '未接入', tone: 'warning' },
  inactive: { label: '已停用', tone: 'neutral' },
};

function ago(ts: number | null): string {
  if (!ts) return '从未';
  const s = Math.max(0, Math.floor(Date.now() / 1000 - ts));
  if (s < 60) return `${s} 秒前`;
  if (s < 3600) return `${Math.floor(s / 60)} 分钟前`;
  if (s < 86400) return `${Math.floor(s / 3600)} 小时前`;
  return `${Math.floor(s / 86400)} 天前`;
}

function loadOf(m: Machine) {
  const l = m.load_status;
  if (!l) return null;
  return {
    cpu: Number(l.cpu ?? 0),
    mem: l.mem && l.mem.total > 0 ? percent(l.mem.used, l.mem.total) : 0,
    disk: l.disk && l.disk.total > 0 ? percent(l.disk.used, l.disk.total) : 0,
  };
}

function LoadBars({ m }: { m: Machine }) {
  const l = loadOf(m);
  if (!l) return <span className="muted small">暂无数据</span>;
  return (
    <div className="load-bars">
      {([['CPU', l.cpu], ['内存', l.mem], ['磁盘', l.disk]] as const).map(([k, v]) => (
        <div className="load-bar" key={k}>
          <span className="load-bar-label">{k}</span>
          <Progress value={v} />
          <span className="load-bar-value">{v.toFixed(0)}%</span>
        </div>
      ))}
    </div>
  );
}

/** 展示通信密钥和一键安装命令：新建机器后、或从菜单里查看时用 */
function InstallModal({ machine, created, onClose }: { machine: { id: number; name: string }; created?: { token: string; install_command: string }; onClose: () => void }) {
  const fb = useFeedback();
  const { data, loading } = useAsync(
    async (signal) => {
      if (created) return { token: created.token, command: created.install_command };
      const [t, c] = await Promise.all([
        api.get<{ data: { token: string } }>('/server/machine/getToken', { params: { id: machine.id }, signal }),
        api.get<{ data: { command: string } }>('/server/machine/installCommand', { params: { id: machine.id }, signal }),
      ]);
      return { token: t.data.token, command: c.data.command };
    },
    [machine.id],
  );
  const copy = async (text: string, label: string) => ((await copyText(text)) ? fb.success(`${label}已复制`) : fb.error('复制失败'));
  return (
    <Modal open title={created ? '服务器已添加' : '安装命令'} subtitle={`${machine.name}：在服务器上以 root 运行下面的命令即可接入`} onClose={onClose} width={620}
      footer={<Button variant="primary" onClick={onClose}>完成</Button>}
    >
      {loading || !data ? <Spinner /> : (
        <div className="stack" style={{ gap: 16 }}>
          <Field label="一键安装命令">
            <div className="code-block">
              <code>{data.command}</code>
              <Button size="sm" icon={<Copy size={14} />} onClick={() => copy(data.command, '安装命令')}>复制</Button>
            </div>
          </Field>
          <Field label="通信密钥" hint="密钥泄露后可在菜单里「重置密钥」，旧密钥会立即失效">
            <div className="code-block">
              <code>{data.token}</code>
              <Button size="sm" icon={<Copy size={14} />} onClick={() => copy(data.token, '密钥')}>复制</Button>
            </div>
          </Field>
        </div>
      )}
    </Modal>
  );
}

function MachineModal({ machine, onClose, onSaved }: { machine: Machine | null; onClose: () => void; onSaved: (created?: { id: number; name: string; token: string; install_command: string }) => void }) {
  const fb = useFeedback();
  const [name, setName] = useState(machine?.name ?? '');
  const [notes, setNotes] = useState(machine?.notes ?? '');
  const [active, setActive] = useState(machine?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const submit = async () => {
    if (!name.trim()) return setError('请填写名称');
    setBusy(true);
    setError('');
    try {
      const body = { ...(machine ? { id: machine.id } : {}), name: name.trim(), notes: notes.trim() || null, is_active: active };
      const res = await api.post<{ data: { id: number; token: string; install_command: string } | true }>('/server/machine/save', body);
      fb.success(machine ? '已保存' : '已添加');
      onSaved(machine || res.data === true ? undefined : { ...res.data, name: body.name });
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal open title={machine ? '编辑服务器' : '添加服务器'} subtitle="一台服务器上可以运行多个节点，由节点程序统一上报负载" onClose={onClose} width={480}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>{machine ? '保存' : '添加'}</Button></>}
    >
      <form className="stack" style={{ gap: 14 }} onSubmit={(e) => { e.preventDefault(); submit(); }}>
        <Field label="名称" required>
          <Input value={name} onChange={(e) => setName(e.target.value)} autoFocus placeholder="例如：香港 01" />
        </Field>
        <Field label="备注">
          <Textarea value={notes} onChange={(e) => setNotes(e.target.value)} rows={3} placeholder="机房、到期时间等" />
        </Field>
        <Switch checked={active} onChange={setActive} label="启用（停用后不再接受这台服务器的上报）" />
        {error && <div className="form-error" role="alert">{error}</div>}
      </form>
    </Modal>
  );
}

interface HistoryPoint { cpu: number; mem_total: number; mem_used: number; disk_total: number; disk_used: number; net_in_speed: number | null; net_out_speed: number | null; recorded_at: number }

function MachineDrawer({ machine, onClose }: { machine: Machine; onClose: () => void }) {
  const [hours, setHours] = useState(1);
  const nodes = useAsync(
    (signal) => api.get<{ data: Array<{ id: number; name: string; type: string; host: string; port: string | number; show: boolean | number; enabled: boolean }> }>('/server/machine/nodes', { params: { machine_id: machine.id }, signal }).then((r) => r.data),
    [machine.id],
  );
  const history = useAsync(
    (signal) => api.get<{ data: HistoryPoint[] }>('/server/machine/history', { params: { machine_id: machine.id, range_hours: hours, limit: Math.min(1440, hours * 60) }, signal }).then((r) => r.data),
    [machine.id, hours],
  );
  const pts = history.data ?? [];
  const labels = pts.map((p) => formatDate(p.recorded_at).slice(11, 16));
  const st = STATE[machineState(machine)];
  const l = machine.load_status;
  const series = [
    { name: 'CPU', color: 'var(--accent)', values: pts.map((p) => Number(p.cpu)) },
    { name: '内存', color: 'var(--info)', values: pts.map((p) => (p.mem_total > 0 ? percent(p.mem_used, p.mem_total) : 0)) },
    { name: '磁盘', color: 'var(--warning)', values: pts.map((p) => (p.disk_total > 0 ? percent(p.disk_used, p.disk_total) : 0)) },
  ];
  return (
    <Drawer open title={machine.name} subtitle={`#${machine.id} · 最后心跳 ${ago(machine.last_seen_at)}`} onClose={onClose} width={720}>
      <div className="stack" style={{ gap: 18 }}>
        <KV items={[
          ['状态', <Badge tone={st.tone} dot>{st.label}</Badge>],
          ['内存', l?.mem ? `${formatBytes(l.mem.used)} / ${formatBytes(l.mem.total)}` : '-'],
          ['磁盘', l?.disk ? `${formatBytes(l.disk.used)} / ${formatBytes(l.disk.total)}` : '-'],
          ['添加时间', formatDate(machine.created_at)],
          machine.notes ? ['备注', machine.notes] : null,
        ]} />
        <Card title="负载趋势" extra={<Segmented size="sm" value={hours} onChange={setHours} options={[{ value: 1, label: '1 小时' }, { value: 6, label: '6 小时' }, { value: 24, label: '24 小时' }]} />}>
          {history.loading ? <Spinner /> : pts.length < 2 ? <Empty title="暂无负载记录" description="服务器接入后会每分钟上报一次" /> : (
            <>
              <div className="chart-legend">
                {series.map((s) => <span key={s.name}><span className="legend-dot" style={{ background: s.color }} />{s.name}</span>)}
              </div>
              <LineChart height={220} labels={labels} format={(v) => `${v.toFixed(0)}%`} series={series} />
            </>
          )}
        </Card>
        <Card title={`运行的节点（${nodes.data?.length ?? 0}）`} padded={false}>
          {nodes.loading ? <Spinner /> : !nodes.data?.length ? <Empty title="还没有节点" description="在节点管理里把节点绑定到这台服务器" icon={<Network size={22} />} /> : (
            <ul className="plain-list">
              {nodes.data.map((n) => {
                const t = NODE_TYPES.find((x) => x.value === n.type);
                return (
                  <li key={n.id}>
                    <span className="type-dot" style={{ background: t?.color }} />
                    <span className="cell-main">{n.name}</span>
                    <span className="muted small">{t?.label ?? n.type}</span>
                    <span className="toolbar-spacer" />
                    <code className="small">{n.host}:{n.port}</code>
                    {!n.enabled && <Badge>已停用</Badge>}
                  </li>
                );
              })}
            </ul>
          )}
        </Card>
      </div>
    </Drawer>
  );
}

export default function MachinesPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: Machine[] }>('/server/machine/fetch', { signal }).then((r) => r.data), []);
  const [editing, setEditing] = useState<Machine | 'new' | null>(null);
  const [install, setInstall] = useState<{ machine: { id: number; name: string }; created?: { token: string; install_command: string } } | null>(null);
  const [detail, setDetail] = useState<Machine | null>(null);
  const [q, setQ] = useState('');
  const [state, setState] = useState<MachineState | 'all'>('all');

  const counts = useMemo(() => {
    const c: Record<string, number> = { all: 0, online: 0, offline: 0, never: 0, inactive: 0 };
    (data ?? []).forEach((m) => { c.all++; c[machineState(m)]++; });
    return c;
  }, [data]);
  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    return (data ?? []).filter((m) => (state === 'all' || machineState(m) === state) && (!kw || m.name.toLowerCase().includes(kw) || (m.notes ?? '').toLowerCase().includes(kw)));
  }, [data, q, state]);

  const resetToken = async (m: Machine) => {
    const ok = await fb.confirm({ title: `重置「${m.name}」的密钥？`, description: '旧密钥立即失效，需要在服务器上用新密钥重新安装或修改配置，否则会断开。', confirmText: '重置', danger: true });
    if (!ok) return;
    try {
      await api.post('/server/machine/resetToken', { id: m.id });
      fb.success('密钥已重置');
      setInstall({ machine: m });
    } catch (e) {
      fb.error(e);
    }
  };
  const drop = async (m: Machine) => {
    const ok = await fb.confirm({
      title: `删除服务器「${m.name}」？`,
      description: m.servers_count ? `上面的 ${m.servers_count} 个节点不会被删除，只会解除与这台服务器的绑定。` : '负载历史记录会一并删除。',
      confirmText: '删除',
      danger: true,
    });
    if (!ok) return;
    try {
      await api.post('/server/machine/drop', { id: m.id });
      fb.success('已删除');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<Machine>[] = [
    {
      key: 'name',
      title: '服务器',
      primary: true,
      render: (m) => {
        const st = STATE[machineState(m)];
        return (
          <div className="cell-user">
            <span className={`entity-icon state-${machineState(m)}`}><Server size={17} /></span>
            <div className="stack" style={{ gap: 2 }}>
              <span className="cell-main">{m.name} <Badge tone={st.tone} dot>{st.label}</Badge></span>
              <span className="cell-sub">{m.notes || `#${m.id}`}</span>
            </div>
          </div>
        );
      },
    },
    { key: 'load', title: '负载', width: 240, render: (m) => <LoadBars m={m} /> },
    { key: 'nodes', title: '节点', align: 'right', render: (m) => <span className="num">{m.servers_count}</span> },
    { key: 'seen', title: '最后心跳', hideOnMobile: true, render: (m) => <span className="muted">{ago(m.last_seen_at)}</span> },
    {
      key: 'actions',
      title: '',
      sticky: true,
      render: (m) => (
        <Menu items={[
          { label: '查看详情', icon: <Cpu size={15} />, onClick: () => setDetail(m) },
          { label: '编辑', icon: <Pencil size={15} />, onClick: () => setEditing(m) },
          { label: '安装命令', icon: <Terminal size={15} />, onClick: () => setInstall({ machine: m }) },
          { label: '重置密钥', icon: <KeyRound size={15} />, onClick: () => resetToken(m) },
          { divider: true, label: '' },
          { label: '删除', icon: <Trash2 size={15} />, danger: true, onClick: () => drop(m) },
        ]} />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="服务器管理"
        description="接入服务器后，上面的节点由节点程序统一管理，并上报 CPU、内存、磁盘负载。"
        actions={<>
          <Button icon={<RefreshCw size={16} />} onClick={reload}>刷新</Button>
          <Button variant="primary" icon={<Plus size={16} />} onClick={() => setEditing('new')}>添加服务器</Button>
        </>}
      />
      <Card padded={false}>
        <div className="toolbar">
          <Segmented
            value={state}
            onChange={setState}
            options={(['all', 'online', 'offline', 'never', 'inactive'] as const).map((k) => ({ value: k, label: `${k === 'all' ? '全部' : STATE[k].label} ${counts[k]}` }))}
          />
          <div className="search">
            <Search size={15} />
            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="搜索名称或备注" />
          </div>
        </div>
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(m) => m.id}
          loading={loading}
          onRowClick={setDetail}
          empty={<Empty title={q || state !== 'all' ? '没有符合条件的服务器' : '还没有接入服务器'} description={q || state !== 'all' ? undefined : '也可以不接入服务器，单独对接每个节点'} icon={<Server size={22} />} />}
        />
      </Card>
      {editing && (
        <MachineModal
          machine={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={(created) => {
            setEditing(null);
            reload();
            if (created) setInstall({ machine: created, created });
          }}
        />
      )}
      {install && <InstallModal machine={install.machine} created={install.created} onClose={() => setInstall(null)} />}
      {detail && <MachineDrawer machine={detail} onClose={() => setDetail(null)} />}
    </>
  );
}
