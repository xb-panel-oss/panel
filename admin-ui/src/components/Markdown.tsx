import { useMemo, useState } from 'react';
import { Marked } from 'marked';
import { Segmented, Textarea } from './ui';

const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);

// 预览只用于后台自己看效果：原始 HTML 一律转义显示，链接只放行 http(s)/mailto/相对地址
const md = new Marked({
  gfm: true,
  breaks: true,
  renderer: {
    html({ text }) {
      return escapeHtml(text);
    },
    link({ href, text }) {
      const safe = /^(https?:|mailto:|\/|#)/i.test(href) ? href : '#';
      return `<a href="${escapeHtml(safe)}" target="_blank" rel="noreferrer noopener">${text}</a>`;
    },
    image({ href, text }) {
      const safe = /^(https?:|\/)/i.test(href) ? href : '';
      return safe ? `<img src="${escapeHtml(safe)}" alt="${escapeHtml(text)}" />` : escapeHtml(text);
    },
  },
});

export function renderMarkdown(src: string): string {
  return md.parse(src ?? '', { async: false }) as string;
}

export function MarkdownView({ source, className }: { source: string; className?: string }) {
  const html = useMemo(() => renderMarkdown(source), [source]);
  // renderMarkdown 已转义原始 HTML
  return <div className={`markdown ${className ?? ''}`} dangerouslySetInnerHTML={{ __html: html }} />;
}

/** 带「编辑 / 预览 / 分栏」切换的 Markdown 输入框 */
export function MarkdownEditor({ value, onChange, rows = 14, placeholder, label }: { value: string; onChange: (v: string) => void; rows?: number; placeholder?: string; label: string }) {
  const [mode, setMode] = useState<'edit' | 'split' | 'preview'>('edit');
  return (
    <div className="md-editor">
      <div className="md-editor-bar">
        <span className="muted small">支持 Markdown</span>
        <Segmented size="sm" value={mode} onChange={setMode} options={[{ value: 'edit', label: '编辑' }, { value: 'split', label: '分栏' }, { value: 'preview', label: '预览' }]} />
      </div>
      <div className={`md-editor-body md-${mode}`}>
        {mode !== 'preview' && (
          <Textarea aria-label={label} value={value} onChange={(e) => onChange(e.target.value)} rows={rows} placeholder={placeholder} className="mono md-input" />
        )}
        {mode !== 'edit' && (value.trim() ? <MarkdownView source={value} className="md-preview" /> : <div className="md-preview muted small">还没有内容</div>)}
      </div>
    </div>
  );
}
