import { useState } from 'react';
import { Eye, EyeOff, KeyRound, Wand2 } from 'lucide-react';
import type { Plan } from '../../lib/types';
import { Field, Input, Select, Switch, Textarea } from '../../components/ui';
import { SECRET_MASK, type FieldDef } from './schema';

function randomToken(len = 32): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  const buf = new Uint32Array(len);
  crypto.getRandomValues(buf);
  return Array.from(buf, (n) => chars[n % chars.length]).join('');
}

/** 敏感字段：接口返回掩码时显示「已设置」，不输入就保持原值 */
export function SecretInput({ value, original, onChange, placeholder, generate, label }: {
  value: string;
  original: string;
  onChange: (v: string) => void;
  placeholder?: string;
  generate?: boolean;
  label: string;
}) {
  const [visible, setVisible] = useState(false);
  const isSet = original === SECRET_MASK;
  const untouched = value === SECRET_MASK;
  return (
    <span className="secret-input">
      <span className="input-group">
        <input
          className="input mono"
          type={visible ? 'text' : 'password'}
          autoComplete="new-password"
          aria-label={label}
          value={untouched ? '' : value ?? ''}
          placeholder={isSet ? '已设置，留空则不修改' : placeholder || '未设置'}
          // 清空输入 = 不修改：回到掩码，提交时不会发送这个字段
          onChange={(e) => onChange(e.target.value === '' && isSet ? SECRET_MASK : e.target.value)}
        />
        <button type="button" className="input-suffix input-suffix-btn" onClick={() => setVisible(!visible)} aria-label={visible ? '隐藏' : '显示'}>
          {visible ? <EyeOff size={15} /> : <Eye size={15} />}
        </button>
      </span>
      {isSet && untouched && <span className="secret-set"><KeyRound size={12} />已设置</span>}
      {generate && (
        <button type="button" className="chip-btn" onClick={() => { onChange(randomToken()); setVisible(true); }}>
          <Wand2 size={12} style={{ verticalAlign: -1, marginRight: 4 }} />随机生成
        </button>
      )}
    </span>
  );
}

function listToText(v: unknown, sep: 'comma' | 'line'): string {
  const arr = Array.isArray(v) ? v : typeof v === 'string' && v ? v.split(/[\n,]/) : [];
  return arr.join(sep === 'comma' ? ',' : '\n');
}

function textToList(s: string, sep: 'comma' | 'line'): string[] {
  return s.split(sep === 'comma' ? ',' : '\n').map((x) => x.trim()).filter(Boolean);
}

/** 列表字段：编辑时保留用户正在输入的原文，离开输入框时再整理 */
function ListInput({ value, onChange, sep, placeholder, label }: { value: unknown; onChange: (v: string[]) => void; sep: 'comma' | 'line'; placeholder?: string; label: string }) {
  const [text, setText] = useState(() => listToText(value, sep));
  const [lastValue, setLastValue] = useState(value);
  if (value !== lastValue) {
    // 外部重置（撤销、重新加载）时同步
    setLastValue(value);
    if (JSON.stringify(textToList(text, sep)) !== JSON.stringify(value)) setText(listToText(value, sep));
  }
  const change = (s: string) => {
    setText(s);
    const next = textToList(s, sep);
    setLastValue(next);
    onChange(next);
  };
  if (sep === 'comma') return <Input aria-label={label} value={text} placeholder={placeholder} onChange={(e) => change(e.target.value)} />;
  return <Textarea aria-label={label} value={text} rows={5} placeholder={placeholder} onChange={(e) => change(e.target.value)} />;
}

export function SettingField({ def, value, original, onChange, plans }: {
  def: FieldDef;
  value: any;
  original: any;
  onChange: (v: any) => void;
  plans: Plan[];
}) {
  const dirty = (Array.isArray(value) || Array.isArray(original)) ? JSON.stringify(value ?? []) !== JSON.stringify(original ?? []) : String(value ?? '') !== String(original ?? '');
  const label = <>{def.label}{dirty && <span className="dirty-dot" title="已修改，尚未保存" />}</>;

  if (def.type === 'switch') {
    return (
      <div className={`setting-switch${def.full ? ' field-full' : ''}`}>
        <div className="setting-switch-text">
          <span className="field-label">{label}</span>
          {def.hint && <span className="field-hint">{def.hint}</span>}
        </div>
        {/* 接口里有的开关是 0/1 数字（force_https、stop_register），保持原类型提交 */}
        <Switch
          checked={!!Number(value) || value === true}
          onChange={(v) => onChange(typeof original === 'number' ? (v ? 1 : 0) : v)}
          label={<span className="sr-only">{def.label}</span>}
        />
      </div>
    );
  }

  let control;
  switch (def.type) {
    case 'select':
      control = (
        <Select value={String(value ?? '')} onChange={(e) => {
          const opt = def.options!.find((o) => String(o.value) === e.target.value);
          onChange(opt ? opt.value : e.target.value);
        }}>
          {def.options!.map((o) => <option key={String(o.value)} value={String(o.value)}>{o.label}</option>)}
        </Select>
      );
      break;
    case 'plan':
      control = (
        <Select value={String(value ?? 0)} onChange={(e) => onChange(Number(e.target.value))}>
          <option value="0">关闭</option>
          {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
      );
      break;
    case 'secret':
      control = <SecretInput label={def.label} value={value ?? ''} original={original ?? ''} onChange={onChange} placeholder={def.placeholder} generate={def.key === 'server_token'} />;
      break;
    case 'list':
      control = <ListInput label={def.label} value={value} onChange={onChange} sep={def.separator ?? 'line'} placeholder={def.placeholder} />;
      break;
    case 'textarea':
      control = <Textarea value={value ?? ''} rows={8} placeholder={def.placeholder} onChange={(e) => onChange(e.target.value)} />;
      break;
    case 'number':
      control = <Input type="number" inputMode="decimal" step={def.step ?? '1'} value={value ?? ''} placeholder={def.placeholder} suffix={def.suffix} onChange={(e) => onChange(e.target.value)} />;
      break;
    default:
      control = <Input type={def.type === 'url' ? 'url' : 'text'} value={value ?? ''} placeholder={def.placeholder} suffix={def.suffix} onChange={(e) => onChange(e.target.value)} />;
  }
  return (
    <Field label={label} hint={def.hint} full={def.full} group={def.type === 'secret'}>
      {control}
    </Field>
  );
}
