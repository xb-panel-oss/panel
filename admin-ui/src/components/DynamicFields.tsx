import { Field, Input, Select, Switch, Textarea } from './ui';
import { SecretInput } from '../pages/settings/SettingField';
import { SECRET_MASK } from '../pages/settings/schema';

/**
 * 插件 / 支付方式声明的配置项（PluginConfigService::getConfig、PaymentService::form 的返回）：
 * { key: { type, label, placeholder, description, value, options } }
 * 类型与旧后台的动态表单一致：string / text / number / percentage / select / boolean / yaml / json，另加 password。
 */
export interface DynamicFieldDef {
  type: string;
  label?: string;
  placeholder?: string;
  description?: string;
  value?: unknown;
  required?: boolean;
  options?: Array<{ value: string; label: string }> | Record<string, string>;
}

export type DynamicSchema = Record<string, DynamicFieldDef>;

/** 取初始值：yaml/json 转成格式化文本，与旧后台一致 */
export function initialDynamicValues(schema: DynamicSchema): Record<string, any> {
  const out: Record<string, any> = {};
  for (const [k, f] of Object.entries(schema)) {
    let v = f.value;
    if ((f.type === 'yaml' || f.type === 'json') && v != null && typeof v !== 'string') {
      try {
        v = JSON.stringify(v, null, 2);
      } catch {
        v = String(v);
      }
    }
    out[k] = v ?? (f.type === 'boolean' ? false : '');
  }
  return out;
}

function normalizeOptions(opts: DynamicFieldDef['options']): Array<{ value: string; label: string }> {
  if (!opts) return [];
  if (Array.isArray(opts)) return opts.map((o) => (typeof o === 'object' ? { value: String(o.value), label: String(o.label ?? o.value) } : { value: String(o), label: String(o) }));
  return Object.entries(opts).map(([value, label]) => ({ value, label: String(label) }));
}

/** 密钥类字段：后端返回掩码，或声明为 password */
export function isSecretDef(f: DynamicFieldDef, original: unknown): boolean {
  return f.type === 'password' || original === SECRET_MASK;
}

export function DynamicFields({ schema, values, original, onChange }: {
  schema: DynamicSchema;
  values: Record<string, any>;
  /** 加载时的值，用来判断密钥是否已设置 */
  original: Record<string, any>;
  onChange: (key: string, value: any) => void;
}) {
  return (
    <div className="form-grid">
      {Object.entries(schema).map(([key, f]) => {
        const label = f.label || f.description || key;
        const hint = f.label ? f.description || undefined : undefined;
        const v = values[key];
        if (f.type === 'boolean') {
          return (
            <div key={key} className="setting-switch field-full">
              <div className="setting-switch-text">
                <span className="field-label">{label}{f.required && <span className="req">*</span>}</span>
                {hint && <span className="field-hint">{hint}</span>}
              </div>
              <Switch checked={!!v && v !== '0'} onChange={(x) => onChange(key, x)} label={<span className="sr-only">{label}</span>} />
            </div>
          );
        }
        if (isSecretDef(f, original[key])) {
          return (
            <Field key={key} label={label} hint={hint} required={f.required} full group>
              <SecretInput label={label} value={String(v ?? '')} original={String(original[key] ?? '')} placeholder={f.placeholder} onChange={(x) => onChange(key, x)} />
            </Field>
          );
        }
        let control;
        switch (f.type) {
          case 'select':
            control = (
              <Select value={String(v ?? '')} onChange={(e) => onChange(key, e.target.value)}>
                {!v && <option value="">{f.placeholder || '请选择'}</option>}
                {normalizeOptions(f.options).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
              </Select>
            );
            break;
          case 'number':
          case 'percentage':
            control = (
              <Input type="number" value={v ?? ''} placeholder={f.placeholder} suffix={f.type === 'percentage' ? '%' : undefined}
                onChange={(e) => {
                  if (e.target.value === '') return onChange(key, '');
                  const n = Number(e.target.value);
                  onChange(key, f.type === 'percentage' ? Math.min(100, Math.max(0, n)) : n);
                }}
              />
            );
            break;
          case 'text':
          case 'yaml':
          case 'json':
            control = <Textarea className={f.type === 'text' ? undefined : 'mono'} rows={f.type === 'text' ? 4 : 8} spellCheck={f.type === 'text'} value={String(v ?? '')} placeholder={f.placeholder} onChange={(e) => onChange(key, e.target.value)} />;
            break;
          default:
            control = <Input value={String(v ?? '')} placeholder={f.placeholder} onChange={(e) => onChange(key, e.target.value)} />;
        }
        const full = ['text', 'yaml', 'json'].includes(f.type);
        return (
          <Field key={key} label={label} hint={hint} required={f.required} full={full || undefined}>
            {control}
          </Field>
        );
      })}
    </div>
  );
}
