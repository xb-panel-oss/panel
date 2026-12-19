import { useState } from 'react';

/** 标签输入：回车或逗号添加，退格删除最后一个，失焦时把正在输入的内容也加上 */
export function TagInput({ value, onChange, placeholder, label = '标签' }: { value: string[]; onChange: (v: string[]) => void; placeholder?: string; label?: string }) {
  const [text, setText] = useState('');
  const add = () => {
    const t = text.trim();
    if (t && !value.includes(t)) onChange([...value, t]);
    setText('');
  };
  return (
    <div className="tag-input">
      {value.map((t) => (
        <span key={t} className="filter-pill">
          {t}
          <button type="button" aria-label={`删除${label} ${t}`} onClick={() => onChange(value.filter((x) => x !== t))}>×</button>
        </span>
      ))}
      <input
        value={text}
        aria-label={label}
        onChange={(e) => setText(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === 'Enter' || e.key === ',' || e.key === '，') {
            e.preventDefault();
            add();
          } else if (e.key === 'Backspace' && !text && value.length) onChange(value.slice(0, -1));
        }}
        onBlur={add}
        placeholder={value.length ? '' : placeholder}
      />
    </div>
  );
}
