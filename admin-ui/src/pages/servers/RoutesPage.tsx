import { useMemo, useState } from 'react';
import { Ban, Globe, Pencil, Plus, Route as RouteIcon, Search, Send, Server, Trash2 } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import type { ServerRoute } from '../../lib/types';
import { DataTable, type Column } from '../../components/DataTable';
import { Badge, Button, Card, Empty, Field, Input, Menu, PageHeader, Segmented, Textarea } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';

const ACTIONS: Record<ServerRoute['action'], { label: string; desc: string; tone: 'danger' | 'success' | 'info' | 'accent'; icon: React.ReactNode }> = {
  block: { label: '禁止访问', desc: '匹配的请求直接拒绝', tone: 'danger', icon: <Ban size={13} /> },
  direct: { label: '直连', desc: '不经过代理，直接访问', tone: 'success', icon: <Globe size={13} /> },
  dns: { label: '指定 DNS', desc: '用指定的 DNS 服务器解析', tone: 'info', icon: <Server size={13} /> },
  proxy: { label: '转发', desc: '转发到指定出站（Outbound Tag）', tone: 'accent', icon: <Send size={13} /> },
};

function RouteModal({ route, onClose, onSaved }: { route: ServerRoute | null; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [remarks, setRemarks] = useState(route?.remarks ?? '');
  const [match, setMatch] = useState((route?.match ?? []).join('\n'));
  const [action, setAction] = useState<ServerRoute['action']>(route?.action ?? 'block');
  const [value, setValue] = useState(route?.action_value ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const needsValue = action === 'dns' || action === 'proxy';
  const lines = match.split('\n').map((s) => s.trim()).filter(Boolean);

  const submit = async () => {
    setError('');
    if (!remarks.trim()) return setError('请填写备注');
    if (!lines.length) return setError('请至少填写一条匹配规则');
    if (needsValue && !value.trim()) return setError(action === 'dns' ? '请填写 DNS 服务器' : '请填写转发标签');
    setBusy(true);
    try {
      // 与旧后台一致：match 按行拆成数组并去掉空行；非 dns / proxy 动作清空 action_value
      await api.post('/server/route/save', {
        ...(route ? { id: route.id } : {}),
        remarks: remarks.trim(),
        match: lines,
        action,
        action_value: needsValue ? value.trim() : '',
      });
      fb.success(route ? '已保存' : '已添加');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open title={route ? '编辑路由' : '添加路由'} subtitle="在节点上按域名或 IP 规则分流" onClose={onClose} width={560}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>{route ? '保存' : '添加'}</Button></>}
    >
      <div className="stack" style={{ gap: 16 }}>
        <Field label="备注" required>
          <Input value={remarks} onChange={(e) => setRemarks(e.target.value)} placeholder="例如：屏蔽广告域名" />
        </Field>
        <Field label="匹配规则" required hint={`每行一条，例如 example.com、domain:google.com、geosite:cn。当前 ${lines.length} 条`}>
          <Textarea value={match} onChange={(e) => setMatch(e.target.value)} rows={6} className="mono" placeholder={'example.com\n*.example.com'} />
        </Field>
        <Field label="动作" required group hint={ACTIONS[action].desc}>
          <Segmented value={action} onChange={setAction} options={(Object.keys(ACTIONS) as ServerRoute['action'][]).map((k) => ({ value: k, label: ACTIONS[k].label }))} />
        </Field>
        {needsValue && (
          <Field label={action === 'dns' ? 'DNS 服务器' : '转发标签（Outbound Tag）'} required>
            <Input value={value} onChange={(e) => setValue(e.target.value)} placeholder={action === 'dns' ? '例如 1.1.1.1' : '例如 proxy-hk'} className="mono" />
          </Field>
        )}
        {error && <div className="form-error" role="alert">{error}</div>}
      </div>
    </Modal>
  );
}

export default function RoutesPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: ServerRoute[] }>('/server/route/fetch', { signal }).then((r) => r.data), []);
  const [editing, setEditing] = useState<ServerRoute | 'new' | null>(null);
  const [q, setQ] = useState('');
  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    return (data ?? []).filter((r) => !kw || r.remarks.toLowerCase().includes(kw) || r.match.some((m) => m.toLowerCase().includes(kw)));
  }, [data, q]);

  const drop = async (r: ServerRoute) => {
    const ok = await fb.confirm({ title: `删除路由「${r.remarks}」？`, description: '已引用该路由的节点会在下次同步后不再使用它。', confirmText: '删除', danger: true });
    if (!ok) return;
    try {
      await api.post('/server/route/drop', { id: r.id });
      fb.success('已删除');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<ServerRoute>[] = [
    {
      key: 'remarks',
      title: '路由',
      primary: true,
      render: (r) => (
        <div className="cell-user">
          <span className="entity-icon"><RouteIcon size={17} /></span>
          <div className="stack" style={{ gap: 2 }}>
            <span className="cell-main">{r.remarks}</span>
            <span className="cell-sub">#{r.id} · 匹配 {r.match.length} 条规则</span>
          </div>
        </div>
      ),
    },
    {
      key: 'match',
      title: '匹配规则',
      render: (r) => (
        <div className="match-preview">
          {r.match.slice(0, 3).map((m, i) => <code key={i}>{m}</code>)}
          {r.match.length > 3 && <span className="muted small">等 {r.match.length} 条</span>}
        </div>
      ),
    },
    {
      key: 'action',
      title: '动作',
      render: (r) => {
        const a = ACTIONS[r.action];
        return (
          <div className="row" style={{ gap: 6 }}>
            <Badge tone={a?.tone ?? 'neutral'}>{a?.icon}{a?.label ?? r.action}</Badge>
            {r.action_value ? <code>{r.action_value}</code> : null}
          </div>
        );
      },
    },
    {
      key: 'actions',
      title: '',
      sticky: true,
      render: (r) => (
        <Menu items={[
          { label: '编辑', icon: <Pencil size={15} />, onClick: () => setEditing(r) },
          { divider: true, label: '' },
          { label: '删除', icon: <Trash2 size={15} />, danger: true, onClick: () => drop(r) },
        ]} />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="路由管理"
        description="定义分流规则，再在节点里选择要使用的路由。"
        actions={<Button variant="primary" icon={<Plus size={16} />} onClick={() => setEditing('new')}>添加路由</Button>}
      />
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="搜索备注或规则" />
          </div>
          <span className="toolbar-spacer" />
          <span className="muted small">共 {data?.length ?? 0} 条</span>
        </div>
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(r) => r.id}
          loading={loading}
          onRowClick={(r) => setEditing(r)}
          empty={<Empty title={q ? '没有匹配的路由' : '还没有路由'} description={q ? undefined : '不配置路由时，节点按默认规则直连出站'} icon={<RouteIcon size={22} />} />}
        />
      </Card>
      {editing && (
        <RouteModal
          route={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null);
            reload();
          }}
        />
      )}
    </>
  );
}
