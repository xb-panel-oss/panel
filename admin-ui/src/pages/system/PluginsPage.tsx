import { useEffect, useMemo, useRef, useState } from 'react';
import { ArrowUpCircle, BookOpen, Download, ExternalLink, Plug, Power, PowerOff, Search, Settings2, ShieldCheck, Trash2, Upload, XCircle } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import type { PluginInfo } from '../../lib/types';
import { legacyUrl } from '../../nav';
import { Badge, Button, Card, Empty, Input, Menu, PageHeader, Segmented, Spinner } from '../../components/ui';
import { Drawer, useFeedback } from '../../components/feedback';
import { MarkdownView } from '../../components/Markdown';
import { DynamicFields, initialDynamicValues, type DynamicSchema } from '../../components/DynamicFields';

type TypeFilter = 'all' | 'feature' | 'payment';
type StatusFilter = 'all' | 'enabled' | 'installed' | 'available';

function PluginConfigDrawer({ plugin, onClose, onSaved }: { plugin: PluginInfo; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [schema, setSchema] = useState<DynamicSchema | null>(null);
  const [loaded, setLoaded] = useState<Record<string, any>>({});
  const [values, setValues] = useState<Record<string, any>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    api.get<{ data: DynamicSchema }>('/plugin/config', { params: { code: plugin.code } })
      .then((r) => {
        const s = r.data ?? {};
        const init = initialDynamicValues(s);
        setSchema(s);
        setLoaded(init);
        setValues(init);
      })
      .catch((e) => { setSchema({}); setError(e instanceof Error ? e.message : '配置加载失败'); });
  }, [plugin.code]);

  const submit = async () => {
    setBusy(true);
    setError('');
    try {
      await api.post('/plugin/config', { code: plugin.code, config: values });
      fb.success('插件配置已保存');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Drawer open title={`${plugin.name} 配置`} subtitle={`${plugin.code} · v${plugin.version}`} onClose={onClose} width={680}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} disabled={!schema || !Object.keys(schema).length} onClick={submit}>保存</Button></>}
    >
      {!schema ? <Spinner /> : Object.keys(schema).length === 0 ? <Empty title="这个插件没有可配置的项目" /> : (
        <form onSubmit={(e) => { e.preventDefault(); submit(); }}>
          <DynamicFields schema={schema} values={values} original={loaded} onChange={(k, v) => setValues((s) => ({ ...s, [k]: v }))} />
        </form>
      )}
      {error && <div className="form-error" role="alert" style={{ marginTop: 14 }}>{error}</div>}
    </Drawer>
  );
}

export default function PluginsPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: PluginInfo[] }>('/plugin/getPlugins', { signal }).then((r) => r.data ?? []), []);
  const plugins = useMemo(() => data ?? [], [data]);
  const [type, setType] = useState<TypeFilter>('all');
  const [status, setStatus] = useState<StatusFilter>('all');
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [configuring, setConfiguring] = useState<PluginInfo | null>(null);
  const [readme, setReadme] = useState<PluginInfo | null>(null);
  const [uploading, setUploading] = useState(false);
  const fileRef = useRef<HTMLInputElement>(null);

  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    return plugins.filter((p) => {
      if (type !== 'all' && p.type !== type) return false;
      if (status === 'enabled' && !p.is_enabled) return false;
      if (status === 'installed' && !p.is_installed) return false;
      if (status === 'available' && p.is_installed) return false;
      return !kw || [p.name, p.code, p.description, p.author].some((x) => String(x ?? '').toLowerCase().includes(kw));
    });
  }, [plugins, type, status, q]);

  const act = async (p: PluginInfo, action: 'install' | 'uninstall' | 'enable' | 'disable' | 'upgrade' | 'delete', confirm?: { title: string; description: string; confirmText: string; danger?: boolean }) => {
    if (confirm && !(await fb.confirm(confirm))) return;
    setBusy(`${p.code}:${action}`);
    try {
      const r = await api.post<{ message?: string }>(`/plugin/${action}`, { code: p.code });
      fb.success(r.message || '操作成功');
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(null);
    }
  };

  const upload = async (file: File) => {
    if (!/\.zip$/i.test(file.name)) return fb.toast('插件包必须是 zip 文件', 'error');
    if (file.size > 10 * 1024 * 1024) return fb.toast('插件包不能超过 10MB', 'error');
    setUploading(true);
    try {
      const r = await api.upload<{ message?: string }>('/plugin/upload', file);
      fb.success(r.message || '插件已上传');
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setUploading(false);
      if (fileRef.current) fileRef.current.value = '';
    }
  };

  const count = (f: (p: PluginInfo) => boolean) => plugins.filter(f).length;
  const isBusy = (p: PluginInfo, a: string) => busy === `${p.code}:${a}`;

  return (
    <>
      <PageHeader
        title="插件管理"
        description="安装、启用和配置功能插件与支付插件。启用后的支付插件会出现在「支付配置」的接口列表里。"
        actions={<>
          <input ref={fileRef} type="file" accept=".zip,application/zip" hidden onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
          <Button variant="primary" icon={<Upload size={16} />} loading={uploading} onClick={() => fileRef.current?.click()}>上传插件</Button>
        </>}
      />
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="搜索名称、代码或作者" />
          </div>
          <Segmented size="sm" value={type} onChange={setType} options={[
            { value: 'all', label: '全部类型' },
            { value: 'feature', label: `功能 ${count((p) => p.type === 'feature')}` },
            { value: 'payment', label: `支付 ${count((p) => p.type === 'payment')}` },
          ]} />
          <Segmented size="sm" value={status} onChange={setStatus} options={[
            { value: 'all', label: `全部 ${plugins.length}` },
            { value: 'enabled', label: `已启用 ${count((p) => p.is_enabled)}` },
            { value: 'installed', label: `已安装 ${count((p) => p.is_installed)}` },
            { value: 'available', label: `未安装 ${count((p) => !p.is_installed)}` },
          ]} />
        </div>
        {loading && !data ? <Spinner /> : rows.length === 0 ? (
          <Empty title={plugins.length ? '没有匹配的插件' : '还没有插件'} icon={<Plug size={22} />} />
        ) : (
          <ul className="plugin-list">
            {rows.map((p) => {
              const menu = [
                { label: '查看说明', icon: <BookOpen size={15} />, onClick: () => setReadme(p), hidden: !p.readme },
                { label: '插件页面（旧版）', icon: <ExternalLink size={15} />, onClick: () => { window.location.href = legacyUrl('/config/plugin'); }, hidden: !(p.is_enabled && (p.admin_menus || p.admin_crud)) },
                { label: p.is_enabled ? '卸载（需先停用）' : '卸载', icon: <XCircle size={15} />, danger: true, hidden: !p.is_installed, disabled: p.is_enabled,
                  onClick: () => act(p, 'uninstall', { title: `卸载插件「${p.name}」？`, description: '卸载会清除这个插件的配置和数据表，插件文件保留，可以重新安装。', confirmText: '卸载', danger: true }) },
                { label: '删除插件文件', icon: <Trash2 size={15} />, danger: true, hidden: !p.can_be_deleted || p.is_installed,
                  onClick: () => act(p, 'delete', { title: `删除插件「${p.name}」？`, description: '会从服务器上删除插件文件，无法恢复。', confirmText: '删除', danger: true }) },
              ].filter((m) => !m.hidden);
              return (
                <li key={p.code} className={p.is_installed ? '' : 'is-muted'}>
                  <span className={`plugin-icon plugin-${p.type}`}>{p.type === 'payment' ? '¥' : <Plug size={18} />}</span>
                  <div className="plugin-main">
                    <div className="row" style={{ gap: 8, flexWrap: 'wrap' }}>
                      <b>{p.name}</b>
                      <span className="code-chip">v{p.version}</span>
                      <Badge tone={p.type === 'payment' ? 'accent' : 'info'}>{p.type === 'payment' ? '支付' : '功能'}</Badge>
                      {p.is_enabled ? <Badge tone="success" dot>已启用</Badge> : p.is_installed ? <Badge tone="warning" dot>已停用</Badge> : <Badge>未安装</Badge>}
                      {p.is_protected && <span className="row small muted" style={{ gap: 3 }} title="系统核心插件，不能删除"><ShieldCheck size={13} />核心</span>}
                      {p.need_upgrade && <Badge tone="danger">有新版本</Badge>}
                    </div>
                    <p className="plugin-desc">{p.description}</p>
                    <span className="small muted">{p.code} · 作者 {p.author || '未知'}</span>
                  </div>
                  <div className="plugin-actions">
                    {!p.is_installed ? (
                      <Button size="sm" variant="primary" icon={<Download size={14} />} loading={isBusy(p, 'install')} onClick={() => act(p, 'install')}>安装</Button>
                    ) : (
                      <>
                        {p.need_upgrade && <Button size="sm" variant="primary" icon={<ArrowUpCircle size={14} />} loading={isBusy(p, 'upgrade')} onClick={() => act(p, 'upgrade')}>升级</Button>}
                        <Button size="sm" variant="ghost" icon={<Settings2 size={14} />} onClick={() => setConfiguring(p)}>配置</Button>
                        {p.is_enabled ? (
                          <Button size="sm" icon={<PowerOff size={14} />} loading={isBusy(p, 'disable')} onClick={() => act(p, 'disable')}>停用</Button>
                        ) : (
                          <Button size="sm" icon={<Power size={14} />} loading={isBusy(p, 'enable')} onClick={() => act(p, 'enable')}>启用</Button>
                        )}
                      </>
                    )}
                    {menu.length > 0 && <Menu items={menu} label={`${p.name} 更多操作`} />}
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </Card>
      {configuring && <PluginConfigDrawer plugin={configuring} onClose={() => setConfiguring(null)} onSaved={() => { setConfiguring(null); reload(); }} />}
      {readme && (
        <Drawer open title={`${readme.name} 说明`} subtitle={readme.code} onClose={() => setReadme(null)} width={720}>
          <MarkdownView source={readme.readme} />
        </Drawer>
      )}
    </>
  );
}
