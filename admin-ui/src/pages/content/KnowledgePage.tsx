import { useEffect, useMemo, useRef, useState } from 'react';
import { ArrowUpDown, BookOpen, FolderOpen, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatRelative } from '../../lib/format';
import { KNOWLEDGE_LANGUAGES, type Knowledge } from '../../lib/types';
import { DataTable, type Column } from '../../components/DataTable';
import { Badge, Button, Card, Empty, Field, Input, Menu, PageHeader, Select, Spinner, Switch } from '../../components/ui';
import { Drawer, useFeedback } from '../../components/feedback';
import { MarkdownEditor } from '../../components/Markdown';
import { SortList } from '../../components/SortList';

function KnowledgeForm({ id, categories, onClose, onSaved }: { id: number | null; categories: string[]; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [loaded, setLoaded] = useState(id == null);
  const [title, setTitle] = useState('');
  const [category, setCategory] = useState('');
  const [language, setLanguage] = useState('zh-CN');
  const [body, setBody] = useState('');
  const [show, setShow] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const closeRef = useRef(onClose);
  closeRef.current = onClose;

  useEffect(() => {
    if (id == null) return;
    const ctrl = new AbortController();
    // 列表接口不含正文，编辑前单独取一次
    api.get<{ data: Knowledge }>('/knowledge/fetch', { params: { id }, signal: ctrl.signal })
      .then(({ data: k }) => {
        setTitle(k.title ?? '');
        setCategory(k.category ?? '');
        setLanguage(k.language || 'zh-CN');
        setBody(k.body ?? '');
        setShow(!!k.show);
        setLoaded(true);
      })
      .catch((e) => { if (!ctrl.signal.aborted) { fb.error(e); closeRef.current(); } });
    return () => ctrl.abort();
  }, [id, fb]);

  const submit = async () => {
    if (!title.trim()) return setError('请填写标题');
    if (!category.trim()) return setError('请填写分类');
    if (!body.trim()) return setError('请填写内容');
    setBusy(true);
    setError('');
    try {
      await api.post('/knowledge/save', { ...(id != null ? { id } : {}), title: title.trim(), category: category.trim(), language, body, show });
      fb.success(id != null ? '已保存' : '已添加');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Drawer open title={id != null ? '编辑知识' : '添加知识'} subtitle={id != null ? `#${id}` : undefined} onClose={onClose} width={820}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} disabled={!loaded} onClick={submit}>{id != null ? '保存' : '添加'}</Button></>}
    >
      {!loaded ? <Spinner /> : (
        <form className="form-grid" onSubmit={(e) => { e.preventDefault(); submit(); }}>
          <Field label="标题" required full>
            <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder="例如：Windows 客户端使用教程" autoFocus />
          </Field>
          <Field label="分类" required hint="同名分类会自动归在一起">
            <Input value={category} onChange={(e) => setCategory(e.target.value)} list="knowledge-categories" placeholder="例如：使用教程" />
            <datalist id="knowledge-categories">{categories.map((c) => <option key={c} value={c} />)}</datalist>
          </Field>
          <Field label="语言" required hint="用户端按界面语言显示对应文章">
            <Select value={language} onChange={(e) => setLanguage(e.target.value)}>
              {KNOWLEDGE_LANGUAGES.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}
            </Select>
          </Field>
          <Field label="内容" required full group>
            <MarkdownEditor label="内容" value={body} onChange={setBody} rows={18} />
          </Field>
          <div className="field field-switch"><Switch checked={show} onChange={setShow} label="在用户端显示" /></div>
          {error && <div className="form-error field-full" role="alert">{error}</div>}
        </form>
      )}
    </Drawer>
  );
}

export default function KnowledgePage() {
  const fb = useFeedback();
  const { data, loading, reload, setData } = useAsync((signal) => api.get<{ data: Knowledge[] }>('/knowledge/fetch', { signal }).then((r) => r.data), []);
  const list = useMemo(() => data ?? [], [data]);
  const [q, setQ] = useState('');
  const [category, setCategory] = useState('');
  const [editing, setEditing] = useState<number | 'new' | null>(null);
  const [sorting, setSorting] = useState(false);

  const categories = useMemo(() => {
    const m = new Map<string, number>();
    list.forEach((k) => m.set(k.category, (m.get(k.category) ?? 0) + 1));
    return [...m.entries()];
  }, [list]);

  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    return list.filter((k) => (!category || k.category === category) && (!kw || k.title.toLowerCase().includes(kw) || String(k.id) === kw));
  }, [list, q, category]);

  const toggleShow = async (k: Knowledge) => {
    setData(list.map((x) => (x.id === k.id ? { ...x, show: !x.show } : x)));
    try {
      await api.post('/knowledge/show', { id: k.id });
      fb.success(k.show ? '已隐藏' : '已显示');
    } catch (e) {
      fb.error(e);
    }
    reload();
  };

  const drop = async (k: Knowledge) => {
    const ok = await fb.confirm({ title: `删除「${k.title}」？`, description: '删除后无法恢复。', confirmText: '删除', danger: true });
    if (!ok) return;
    try {
      await api.post('/knowledge/drop', { id: k.id });
      fb.success('已删除');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  const columns: Column<Knowledge>[] = [
    {
      key: 'title',
      title: '标题',
      primary: true,
      render: (k) => (
        <div className="cell-user">
          <span className="entity-icon"><BookOpen size={17} /></span>
          <div className="stack" style={{ gap: 2, minWidth: 0 }}>
            <span className="cell-main ellipsis">{k.title}</span>
            <span className="cell-sub">#{k.id}</span>
          </div>
        </div>
      ),
    },
    { key: 'category', title: '分类', render: (k) => <Badge tone="info">{k.category}</Badge> },
    { key: 'updated_at', title: '最后更新', hideOnMobile: true, render: (k) => <span className="muted">{formatRelative(k.updated_at)}</span> },
    { key: 'show', title: '显示', render: (k) => <Switch checked={!!k.show} onChange={() => toggleShow(k)} label={<span className="sr-only">{k.title} 显示</span>} /> },
    {
      key: 'actions',
      title: '',
      sticky: true,
      render: (k) => (
        <Menu items={[
          { label: '编辑', icon: <Pencil size={15} />, onClick: () => setEditing(k.id) },
          { divider: true, label: '' },
          { label: '删除', icon: <Trash2 size={15} />, danger: true, onClick: () => drop(k) },
        ]} />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="知识库"
        description="用户端「使用文档」里的文章，按分类展示。"
        actions={<>
          <Button icon={<ArrowUpDown size={16} />} onClick={() => setSorting(true)} disabled={list.length < 2}>调整顺序</Button>
          <Button variant="primary" icon={<Plus size={16} />} onClick={() => setEditing('new')}>添加知识</Button>
        </>}
      />
      {sorting ? (
        <SortList
          title="调整文章顺序"
          items={list}
          rowKey={(k) => k.id}
          render={(k) => <><span className="cell-main">{k.title}</span><Badge tone="info">{k.category}</Badge></>}
          onClose={() => setSorting(false)}
          onSave={async (next) => {
            try {
              await api.post('/knowledge/sort', { ids: next.map((k) => k.id) });
              fb.success('排序已保存');
              setSorting(false);
              reload();
            } catch (e) {
              fb.error(e);
            }
          }}
        />
      ) : (
        <div className="split-layout">
          <Card padded={false} className="category-panel">
            <div className="category-head">分类</div>
            <ul className="category-list">
              <li><button type="button" className={category === '' ? 'is-active' : ''} onClick={() => setCategory('')}><FolderOpen size={15} /><span>全部</span><b>{list.length}</b></button></li>
              {categories.map(([c, n]) => (
                <li key={c}><button type="button" className={category === c ? 'is-active' : ''} onClick={() => setCategory(c)}><FolderOpen size={15} /><span className="ellipsis">{c}</span><b>{n}</b></button></li>
              ))}
            </ul>
          </Card>
          <Card padded={false}>
            <div className="toolbar">
              <div className="search">
                <Search size={15} />
                <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="搜索标题或 ID" />
              </div>
              <span className="toolbar-spacer" />
              <span className="muted small">共 {rows.length} 篇</span>
            </div>
            <DataTable
              columns={columns}
              rows={rows}
              rowKey={(k) => k.id}
              loading={loading}
              onRowClick={(k) => setEditing(k.id)}
              empty={<Empty title={q || category ? '没有匹配的文章' : '还没有文章'} icon={<BookOpen size={22} />} />}
            />
          </Card>
        </div>
      )}
      {editing != null && (
        <KnowledgeForm
          id={editing === 'new' ? null : editing}
          categories={categories.map(([c]) => c)}
          onClose={() => setEditing(null)}
          onSaved={() => { setEditing(null); reload(); }}
        />
      )}
    </>
  );
}
