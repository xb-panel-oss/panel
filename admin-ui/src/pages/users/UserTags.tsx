import { useState } from 'react';
import { Pencil, Tag, Trash2 } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { Button, Empty, Field, Input, Spinner } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { TagInput } from '../../components/TagInput';

export interface TagStat {
  tag: string;
  count: number;
}

/** 全部标签和人数；接口返回结构不对时按空列表处理 */
export function useUserTags() {
  return useAsync(
    (signal) =>
      api.get<{ data: unknown }>('/user/tags', { signal }).then((r) =>
        Array.isArray(r?.data) ? (r.data as TagStat[]).filter((t) => t && typeof t.tag === 'string') : [],
      ),
    [],
  );
}

/** 列表里的标签小圆角块，最多显示 3 个 */
export function TagChips({ tags, max = 3, onClick }: { tags?: string[]; max?: number; onClick?: (tag: string) => void }) {
  if (!tags?.length) return null;
  const shown = tags.slice(0, max);
  return (
    <span className="user-tags">
      {shown.map((t) =>
        onClick ? (
          <button key={t} type="button" className="user-tag" title={`只看「${t}」`} onClick={(e) => { e.stopPropagation(); onClick(t); }}>{t}</button>
        ) : (
          <span key={t} className="user-tag">{t}</span>
        ),
      )}
      {tags.length > max && <span className="user-tag is-more" title={tags.slice(max).join('、')}>+{tags.length - max}</span>}
    </span>
  );
}

/** 详情抽屉里编辑单个用户的标签 */
export function UserTagEditor({ userId, tags, onSaved }: { userId: number; tags: string[]; onSaved: () => void }) {
  const fb = useFeedback();
  const { data: all } = useUserTags();
  const [value, setValue] = useState(tags);
  const [busy, setBusy] = useState(false);
  const dirty = value.join('\u0000') !== tags.join('\u0000');
  const suggestions = (all ?? []).filter((t) => !value.includes(t.tag)).slice(0, 8);
  const save = async () => {
    setBusy(true);
    try {
      await api.post('/user/tag/set', { user_id: userId, tags: value });
      fb.success('标签已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="stack" style={{ gap: 8 }}>
      <TagInput value={value} onChange={setValue} placeholder="输入标签后回车，如：大客户、需回访" />
      {suggestions.length > 0 && (
        <div className="chips">
          {suggestions.map((t) => (
            <button key={t.tag} type="button" className="chip-btn" onClick={() => setValue([...value, t.tag])}>+ {t.tag}</button>
          ))}
        </div>
      )}
      {dirty && (
        <div className="row" style={{ gap: 8 }}>
          <Button size="sm" variant="primary" loading={busy} onClick={save}>保存标签</Button>
          <Button size="sm" variant="ghost" onClick={() => setValue(tags)}>撤销</Button>
        </div>
      )}
    </div>
  );
}

/** 批量加 / 去标签，范围同其它批量操作 */
export function BatchTagModal({ action, scopeText, body, onClose, onDone }: {
  action: 'add' | 'remove'; scopeText: string; body: Record<string, unknown>; onClose: () => void; onDone: () => void;
}) {
  const fb = useFeedback();
  const { data: all } = useUserTags();
  const [tags, setTags] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const title = action === 'add' ? '批量加标签' : '批量去标签';
  const submit = async () => {
    if (!tags.length) return fb.error('请填写标签');
    if (body.scope === 'all') {
      const ok = await fb.confirm({ title: `确认${title.replace('批量', '')}？`, description: <>将对<b>全部用户</b>{action === 'add' ? '加上' : '去掉'}标签「{tags.join('、')}」。</>, confirmText: '确认执行' });
      if (!ok) return;
    }
    setBusy(true);
    try {
      const res = await api.post<{ data: { matched: number; changed: number } }>('/user/tag/batch', { ...body, action, tags });
      fb.success(action === 'add' ? `已给 ${res.data.changed} 个用户加上标签` : `已从 ${res.data.changed} 条记录去掉标签`);
      onDone();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal open title={title} subtitle={`范围：${scopeText}`} onClose={onClose} width={480}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy} onClick={submit}>执行</Button>
        </>
      }
    >
      <div className="stack" style={{ gap: 12 }}>
        <Field label="标签" required hint={action === 'add' ? '已有该标签的用户会跳过。打好标签后可以在列表按标签筛选，再群发邮件或批量延期。' : '只去掉这些标签，用户的其它标签保留。'}>
          <TagInput value={tags} onChange={setTags} placeholder="输入后回车，可填多个" />
        </Field>
        {(all ?? []).length > 0 && (
          <div className="chips">
            {(all ?? []).filter((t) => !tags.includes(t.tag)).slice(0, 12).map((t) => (
              <button key={t.tag} type="button" className="chip-btn" onClick={() => setTags([...tags, t.tag])}>{t.tag} · {t.count}</button>
            ))}
          </div>
        )}
      </div>
    </Modal>
  );
}

/** 标签管理：人数、按标签筛选、重命名（同名即合并）、删除 */
export function TagManageModal({ onClose, onPick, onChanged }: { onClose: () => void; onPick: (tag: string) => void; onChanged: () => void }) {
  const fb = useFeedback();
  const { data, loading, reload } = useUserTags();
  const [editing, setEditing] = useState<{ tag: string; to: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const rename = async () => {
    if (!editing) return;
    const to = editing.to.trim();
    if (!to || to === editing.tag) return setEditing(null);
    const merge = (data ?? []).some((t) => t.tag === to);
    if (merge) {
      const ok = await fb.confirm({ title: '合并标签？', description: <>已经有「{to}」标签，「{editing.tag}」的用户会并入「{to}」。</>, confirmText: '合并' });
      if (!ok) return;
    }
    setBusy(true);
    try {
      await api.post('/user/tag/manage', { tag: editing.tag, action: 'rename', to });
      fb.success(merge ? '已合并' : '已重命名');
      setEditing(null);
      reload();
      onChanged();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  const remove = async (t: TagStat) => {
    const ok = await fb.confirm({ title: `删除标签「${t.tag}」？`, description: `会从 ${t.count} 个用户身上去掉这个标签，用户本身不受影响。`, confirmText: '删除', danger: true });
    if (!ok) return;
    try {
      await api.post('/user/tag/manage', { tag: t.tag, action: 'delete' });
      fb.success('已删除');
      reload();
      onChanged();
    } catch (e) {
      fb.error(e);
    }
  };

  return (
    <Modal open title="用户标签" subtitle="点标签名查看这些用户；可在列表里批量加标签" onClose={onClose} width={520}>
      {!data ? (
        loading ? <Spinner /> : <Empty title="加载失败" />
      ) : data.length === 0 ? (
        <Empty icon={<Tag size={22} />} title="还没有标签" description="在用户详情里加标签，或在列表里勾选用户后用「批量操作 → 加标签」。" />
      ) : (
        <div className="tag-manage">
          {data.map((t) => (
            <div key={t.tag} className="tag-manage-row">
              {editing?.tag === t.tag ? (
                <>
                  <Input autoFocus value={editing.to} onChange={(e) => setEditing({ ...editing, to: e.target.value })} onKeyDown={(e) => e.key === 'Enter' && rename()} aria-label="新标签名" maxLength={32} />
                  <Button size="sm" variant="primary" loading={busy} onClick={rename}>保存</Button>
                  <Button size="sm" variant="ghost" onClick={() => setEditing(null)}>取消</Button>
                </>
              ) : (
                <>
                  <button type="button" className="tag-manage-name" onClick={() => onPick(t.tag)}>
                    <span className="user-tag">{t.tag}</span>
                    <span className="muted small">{t.count} 人</span>
                  </button>
                  <Button size="sm" variant="ghost" icon={<Pencil size={14} />} aria-label={`重命名 ${t.tag}`} onClick={() => setEditing({ tag: t.tag, to: t.tag })} />
                  <Button size="sm" variant="ghost" icon={<Trash2 size={14} />} aria-label={`删除 ${t.tag}`} onClick={() => remove(t)} />
                </>
              )}
            </div>
          ))}
        </div>
      )}
    </Modal>
  );
}
