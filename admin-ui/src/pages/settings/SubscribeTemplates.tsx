import { useEffect, useMemo, useState } from 'react';
import { RotateCcw, Save, TriangleAlert } from 'lucide-react';
import { api } from '../../lib/api';
import { Button, Tabs } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { SUBSCRIBE_TEMPLATES, type Values } from './schema';

type TplKey = (typeof SUBSCRIBE_TEMPLATES)[number]['key'];

/** 订阅模板：每个客户端一个大文本框，只提交改动过的模板 */
export function SubscribeTemplates({ original, onSaved, onDirty }: { original: Values; onSaved: (patch: Values) => void; onDirty: (n: number) => void }) {
  const fb = useFeedback();
  const [active, setActive] = useState<TplKey>('subscribe_template_clash');
  const [values, setValues] = useState<Values>(original);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const patch = useMemo(() => {
    const out: Values = {};
    for (const t of SUBSCRIBE_TEMPLATES) if ((values[t.key] ?? '') !== (original[t.key] ?? '')) out[t.key] = values[t.key] ?? '';
    return out;
  }, [values, original]);
  const dirtyCount = Object.keys(patch).length;
  useEffect(() => { onDirty(dirtyCount); }, [dirtyCount, onDirty]);
  useEffect(() => () => onDirty(0), [onDirty]);

  const tpl = SUBSCRIBE_TEMPLATES.find((t) => t.key === active)!;
  const text: string = values[active] ?? '';
  const lines = text ? text.split('\n').length : 0;
  const jsonError = useMemo(() => {
    if (tpl.lang !== 'JSON' || !text.trim()) return '';
    try {
      JSON.parse(text);
      return '';
    } catch (e) {
      return e instanceof Error ? e.message : 'JSON 格式有误';
    }
  }, [tpl.lang, text]);

  const save = async () => {
    setBusy(true);
    setError('');
    try {
      await api.post('/config/save', patch);
      fb.success(`已保存 ${dirtyCount} 个模板`);
      onSaved(patch);
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="settings-form" onSubmit={(e) => { e.preventDefault(); save(); }}>
      <div className="settings-group">
        <Tabs
          value={active}
          onChange={setActive}
          items={SUBSCRIBE_TEMPLATES.map((t) => ({
            value: t.key,
            label: <>{t.label}{(values[t.key] ?? '') !== (original[t.key] ?? '') && <span className="dirty-dot" title="已修改，尚未保存" />}</>,
          }))}
        />
        <div className="tpl-meta">
          <span className="code-chip">{tpl.lang}</span>
          <span>{lines} 行</span>
          {/* 后端没有内置兜底：模板为空时这个客户端的订阅会解析失败 */}
          {!text.trim() && <span className="text-danger row" style={{ gap: 4 }}><TriangleAlert size={13} />模板为空，该客户端的订阅将无法生成</span>}
          {jsonError && <span className="text-danger row" style={{ gap: 4 }}><TriangleAlert size={13} />JSON 格式有误：{jsonError}</span>}
        </div>
        <textarea
          className="input textarea mono tpl-editor"
          aria-label={`${tpl.label} 订阅模板`}
          spellCheck={false}
          value={text}
          onChange={(e) => setValues((s) => ({ ...s, [active]: e.target.value }))}
          onKeyDown={(e) => {
            // Tab 键插入两个空格，而不是跳出编辑框
            if (e.key !== 'Tab' || e.shiftKey) return;
            e.preventDefault();
            const el = e.currentTarget;
            const { selectionStart: a, selectionEnd: b } = el;
            const next = text.slice(0, a) + '  ' + text.slice(b);
            setValues((s) => ({ ...s, [active]: next }));
            requestAnimationFrame(() => { el.selectionStart = el.selectionEnd = a + 2; });
          }}
        />
      </div>
      {error && <div className="form-error" role="alert" style={{ margin: '0 20px 16px' }}>{error}</div>}
      <div className={`save-bar${dirtyCount ? ' is-dirty' : ''}`}>
        <span className="save-bar-text">{dirtyCount ? `有 ${dirtyCount} 个模板尚未保存` : '所有修改都已保存'}</span>
        <Button variant="ghost" icon={<RotateCcw size={15} />} disabled={!dirtyCount || busy} onClick={() => { setValues(original); setError(''); }}>撤销修改</Button>
        <Button type="submit" variant="primary" icon={<Save size={15} />} loading={busy} disabled={!dirtyCount}>保存</Button>
      </div>
    </form>
  );
}
