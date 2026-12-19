import { useMemo, useState } from 'react';
import { Network, Pencil, Plus, Search, Shield, Trash2, Users } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { loadGroups } from '../../lib/catalog';
import type { ServerGroup } from '../../lib/types';
import { DataTable, type Column } from '../../components/DataTable';
import { Button, Card, Empty, Field, Input, Menu, PageHeader } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';

function GroupModal({ group, onClose, onSaved }: { group: ServerGroup | null; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [name, setName] = useState(group?.name ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const submit = async () => {
    if (!name.trim()) return setError('请填写组名');
    setBusy(true);
    setError('');
    try {
      await api.post('/server/group/save', group ? { id: group.id, name: name.trim() } : { name: name.trim() });
      fb.success(group ? '已保存' : '已添加');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal open title={group ? '编辑权限组' : '添加权限组'} onClose={onClose} width={440}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>{group ? '保存' : '添加'}</Button></>}
    >
      <form className="stack" style={{ gap: 14 }} onSubmit={(e) => { e.preventDefault(); submit(); }}>
        <Field label="组名" required hint="套餐和节点通过权限组关联：用户只能使用与其套餐同组的节点">
          <Input value={name} onChange={(e) => setName(e.target.value)} autoFocus placeholder="例如：基础组" />
        </Field>
        {error && <div className="form-error" role="alert">{error}</div>}
      </form>
    </Modal>
  );
}

export default function GroupsPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: ServerGroup[] }>('/server/group/fetch', { signal }).then((r) => r.data), []);
  const [editing, setEditing] = useState<ServerGroup | 'new' | null>(null);
  const [q, setQ] = useState('');
  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    return (data ?? []).filter((g) => !kw || g.name.toLowerCase().includes(kw) || String(g.id) === kw);
  }, [data, q]);

  const refresh = () => {
    reload();
    loadGroups(true).catch(() => undefined);
  };

  const drop = async (g: ServerGroup) => {
    const ok = await fb.confirm({
      title: `删除权限组「${g.name}」？`,
      description: '被节点、套餐或用户使用中的权限组无法删除。',
      confirmText: '删除',
      danger: true,
    });
    if (!ok) return;
    try {
      await api.post('/server/group/drop', { id: g.id });
      fb.success('已删除');
      refresh();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<ServerGroup>[] = [
    {
      key: 'name',
      title: '权限组',
      primary: true,
      render: (g) => (
        <div className="cell-user">
          <span className="entity-icon"><Shield size={17} /></span>
          <div className="stack" style={{ gap: 2 }}>
            <span className="cell-main">{g.name}</span>
            <span className="cell-sub">#{g.id}</span>
          </div>
        </div>
      ),
    },
    { key: 'users', title: '用户数', align: 'right', render: (g) => <span className="row num" style={{ justifyContent: 'flex-end', gap: 6 }}><Users size={14} className="muted" />{g.users_count ?? 0}</span> },
    { key: 'servers', title: '节点数', align: 'right', render: (g) => <span className="row num" style={{ justifyContent: 'flex-end', gap: 6 }}><Network size={14} className="muted" />{g.server_count ?? 0}</span> },
    {
      key: 'actions',
      title: '',
      sticky: true,
      render: (g) => (
        <Menu
          items={[
            { label: '编辑', icon: <Pencil size={15} />, onClick: () => setEditing(g) },
            { divider: true, label: '' },
            { label: '删除', icon: <Trash2 size={15} />, danger: true, onClick: () => drop(g) },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="权限组"
        description="用户只能使用和自己套餐属于同一权限组的节点。"
        actions={<Button variant="primary" icon={<Plus size={16} />} onClick={() => setEditing('new')}>添加权限组</Button>}
      />
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="搜索组名" />
          </div>
          <span className="toolbar-spacer" />
          <span className="muted small">共 {data?.length ?? 0} 个</span>
        </div>
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(g) => g.id}
          loading={loading}
          onRowClick={(g) => setEditing(g)}
          empty={<Empty title={q ? '没有匹配的权限组' : '还没有权限组'} icon={<Shield size={22} />} />}
        />
      </Card>
      {editing && (
        <GroupModal
          group={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null);
            refresh();
          }}
        />
      )}
    </>
  );
}
