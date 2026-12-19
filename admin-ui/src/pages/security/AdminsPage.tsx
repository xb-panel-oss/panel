import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Check, Crown, KeyRound, Pencil, ShieldCheck, Trash2, UserCog, UserPlus } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatRelative } from '../../lib/format';
import { useAuth } from '../../lib/auth';
import { Avatar, Badge, Button, Card, Empty, Field, Input, Menu, PageHeader, Spinner } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { DataTable, type Column } from '../../components/DataTable';

interface ModuleDef { key: string; label: string; desc: string }
interface Preset { key: string; label: string; modules: string[] }
interface AdminRow { id: number; email: string; super: boolean; modules: string[]; two_factor: boolean; telegram_bound: boolean; banned: boolean; last_login_at: number | null }
interface AdminData { admins: AdminRow[]; modules: ModuleDef[]; presets: Preset[] }

function roleLabel(row: { super: boolean; modules: string[] }, presets: Preset[]): string {
  if (row.super) return '超级管理员';
  const hit = presets.find((p) => p.modules.length === row.modules.length && p.modules.every((m) => row.modules.includes(m)));
  return hit ? hit.label : '自定义';
}

function EditModal({ data, target, onClose, onSaved }: { data: AdminData; target: AdminRow | null; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [email, setEmail] = useState(target?.email ?? '');
  const [isSuper, setSuper] = useState(target?.super ?? false);
  const [modules, setModules] = useState<string[]>(target && !target.super ? target.modules : data.presets[0]?.modules ?? []);
  const [busy, setBusy] = useState(false);
  const toggle = (k: string) => setModules((m) => (m.includes(k) ? m.filter((x) => x !== k) : [...m, k]));
  const save = async () => {
    setBusy(true);
    try {
      await api.post('/admin/save', { email: email.trim(), super: isSuper, modules: isSuper ? [] : modules });
      fb.success(target ? '权限已更新，对方刷新页面后生效' : '已添加管理员，对方用自己的账号密码登录后台即可');
      onSaved();
      onClose();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal open title={target ? '修改权限' : '添加管理员'} subtitle={target ? target.email : '对方需要先在前台注册账号'} onClose={onClose} width={640}
      footer={<><Button onClick={onClose}>取消</Button><Button variant="primary" loading={busy} disabled={!email.trim() || (!isSuper && modules.length === 0)} onClick={save}>保存</Button></>}>
      <div className="stack" style={{ gap: 16 }}>
        {!target && (
          <Field label="账号邮箱" required>
            <Input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="已注册用户的邮箱" autoFocus />
          </Field>
        )}
        <div>
          <div className="field-label">角色</div>
          <div className="admin-roles">
            <button type="button" className={`admin-role${isSuper ? ' is-active' : ''}`} onClick={() => setSuper(true)}>
              <Crown size={16} /><b>超级管理员</b><span>全部功能，可以管理其他管理员</span>
            </button>
            {data.presets.map((p) => {
              const active = !isSuper && p.modules.length === modules.length && p.modules.every((m) => modules.includes(m));
              return (
                <button type="button" key={p.key} className={`admin-role${active ? ' is-active' : ''}`} onClick={() => { setSuper(false); setModules(p.modules); }}>
                  <UserCog size={16} /><b>{p.label}</b><span>{p.modules.map((m) => data.modules.find((d) => d.key === m)?.label).join('、')}</span>
                </button>
              );
            })}
          </div>
        </div>
        {!isSuper && (
          <div>
            <div className="field-label">可以使用的功能（可在预设基础上增减）</div>
            <div className="admin-modules">
              {data.modules.map((m) => {
                const on = modules.includes(m.key);
                return (
                  <button type="button" key={m.key} className={`admin-module${on ? ' is-on' : ''}`} onClick={() => toggle(m.key)} aria-pressed={on}>
                    <span className="admin-module-check">{on && <Check size={13} />}</span>
                    <span><b>{m.label}</b><small>{m.desc}</small></span>
                  </button>
                );
              })}
            </div>
            <p className="muted small" style={{ margin: '10px 0 0' }}>所有管理员都能看告警中心、设置自己的两步验证。管理员管理、后台安全设置和日报设置只有超级管理员能用。</p>
          </div>
        )}
      </div>
    </Modal>
  );
}

export default function AdminsPage() {
  const fb = useFeedback();
  const { perm } = useAuth();
  const navigate = useNavigate();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: AdminData }>('/admin/fetch', { signal }).then((r) => r.data), []);
  const [editing, setEditing] = useState<AdminRow | 'new' | null>(null);

  const remove = async (row: AdminRow) => {
    const ok = await fb.confirm({ title: `移除 ${row.email} 的管理员身份？`, description: '对方会立即退出后台，账号本身保留，以后可以再添加回来。', confirmText: '移除', danger: true });
    if (!ok) return;
    try {
      await api.post('/admin/remove', { id: row.id });
      fb.success('已移除');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<AdminRow>[] = [
    {
      key: 'email', title: '管理员', primary: true,
      render: (r) => (
        <span className="row" style={{ gap: 10 }}>
          <Avatar text={r.email} size={30} />
          <span className="stack" style={{ gap: 2, minWidth: 0 }}>
            <span className="cell-main ellipsis">{r.email}{r.id === perm?.id && <span className="muted small">（我）</span>}</span>
            <span className="cell-sub">#{r.id}</span>
          </span>
        </span>
      ),
    },
    { key: 'role', title: '角色', render: (r) => (r.super ? <Badge tone="accent"><Crown size={12} /> 超级管理员</Badge> : <Badge tone="info">{roleLabel(r, data?.presets ?? [])}</Badge>) },
    {
      key: 'modules', title: '可用功能', hideOnMobile: true,
      render: (r) => r.super ? <span className="muted small">全部</span> : (
        <span className="admin-chips">{r.modules.map((m) => <span key={m} className="chip">{data?.modules.find((d) => d.key === m)?.label ?? m}</span>)}</span>
      ),
    },
    { key: '2fa', title: '两步验证', render: (r) => (r.two_factor ? <Badge tone="success" dot>已开启</Badge> : <Badge tone="warning" dot>未开启</Badge>) },
    { key: 'last', title: '最近登录', hideOnMobile: true, render: (r) => (r.last_login_at ? formatRelative(r.last_login_at) : <span className="muted">-</span>) },
    {
      key: 'ops', title: '', sticky: true, align: 'right',
      render: (r) => (
        <Menu items={[
          { label: '修改权限', icon: <Pencil size={15} />, onClick: () => setEditing(r), disabled: r.id === perm?.id },
          { label: '查看操作日志', icon: <KeyRound size={15} />, onClick: () => navigate(`/system?tab=audit&admin_id=${r.id}`) },
          { label: '移除管理员', icon: <Trash2 size={15} />, danger: true, onClick: () => remove(r), disabled: r.id === perm?.id },
        ]} />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="管理员与权限"
        description="给客服、财务、运维开独立的后台账号，只开放他们需要的功能。每个人的操作都会记在操作日志里。"
        actions={<Button variant="primary" icon={<UserPlus size={15} />} onClick={() => setEditing('new')} disabled={!data}>添加管理员</Button>}
      />
      {!data ? (
        <Card>{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>
      ) : (
        <>
          <Card padded={false}>
            <DataTable columns={columns} rows={data.admins} rowKey={(r) => r.id} loading={loading} empty={<Empty title="还没有管理员" />} />
          </Card>
          {data.admins.some((a) => !a.two_factor) && (
            <p className="muted small admin-tip"><ShieldCheck size={14} /> 建议每位管理员都在 <Link to="/security">账号安全</Link> 里开启两步验证。</p>
          )}
        </>
      )}
      {data && editing && <EditModal data={data} target={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </>
  );
}
