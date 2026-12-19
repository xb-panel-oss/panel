import { useEffect, useState, type ReactNode } from 'react';
import { KeyRound, Loader2, Shuffle, Wand2 } from 'lucide-react';
import { api } from '../../../lib/api';
import { Button, Field, Input, Select, Switch, Textarea } from '../../../components/ui';
import { useFeedback } from '../../../components/feedback';
import { FINGERPRINTS, generateRealityKeyPair, generateShortId, getPath, NETWORK_TEMPLATES, networkOptions, type Settings } from './protocols';

/** 绑定到 protocol_settings 某个路径的读写 */
export interface Bind {
  ps: Settings;
  set: (path: string, value: unknown) => void;
  /** JSON 文本框解析失败时登记错误，提交前检查 */
  setJsonError: (key: string, msg: string | null) => void;
}

interface Common { b: Bind; path: string; label: ReactNode; hint?: ReactNode; full?: boolean }

export function TextF({ b, path, label, hint, full, placeholder, mono, action }: Common & { placeholder?: string; mono?: boolean; action?: ReactNode }) {
  const input = <Input value={getPath(b.ps, path) ?? ''} onChange={(e) => b.set(path, e.target.value)} placeholder={placeholder} className={mono ? 'mono' : undefined} />;
  return (
    <Field label={label} hint={hint} full={full}>
      {action ? <div className="input-action">{input}{action}</div> : input}
    </Field>
  );
}

export function NumF({ b, path, label, hint, full, placeholder, suffix }: Common & { placeholder?: string; suffix?: string }) {
  const v = getPath(b.ps, path);
  return (
    <Field label={label} hint={hint} full={full}>
      <Input
        value={v === null || v === undefined ? '' : String(v)}
        onChange={(e) => {
          const t = e.target.value.trim();
          b.set(path, t === '' ? null : Number.isNaN(Number(t)) ? t : Number(t));
        }}
        inputMode="numeric"
        placeholder={placeholder}
        suffix={suffix}
      />
    </Field>
  );
}

export function SwitchF({ b, path, label, hint }: Common) {
  return (
    <div className="field">
      <Switch checked={Boolean(getPath(b.ps, path))} onChange={(v) => b.set(path, v)} label={label} />
      {hint && <span className="field-hint">{hint}</span>}
    </div>
  );
}

export function SelectF({ b, path, label, hint, full, options, numeric }: Common & { options: Array<{ value: string | number; label: string }>; numeric?: boolean }) {
  const v = getPath(b.ps, path);
  return (
    <Field label={label} hint={hint} full={full}>
      <Select value={v === null || v === undefined ? '' : String(v)} onChange={(e) => b.set(path, numeric ? Number(e.target.value) : e.target.value)}>
        {options.map((o) => <option key={String(o.value)} value={o.value}>{o.label}</option>)}
      </Select>
    </Field>
  );
}

/** 对象/数组的 JSON 编辑框：输入合法 JSON 才写回，否则登记错误 */
export function JsonF({ label, hint, value, onChange, errorKey, setJsonError, rows = 6, expect = 'object', templates, placeholder }: {
  label: ReactNode; hint?: ReactNode; value: unknown; onChange: (v: unknown) => void; errorKey: string; setJsonError: Bind['setJsonError'];
  rows?: number; expect?: 'object' | 'array'; templates?: Array<{ label: string; content: unknown }>; placeholder?: string;
}) {
  const toText = (v: unknown) => (v == null || (typeof v === 'object' && Object.keys(v as object).length === 0) ? '' : JSON.stringify(v, null, 2));
  const [text, setText] = useState(() => toText(value));
  const [error, setError] = useState<string | null>(null);
  useEffect(() => () => setJsonError(errorKey, null), [errorKey, setJsonError]);
  const apply = (t: string) => {
    setText(t);
    if (!t.trim()) {
      setError(null);
      setJsonError(errorKey, null);
      onChange(expect === 'array' ? [] : {});
      return;
    }
    try {
      const v = JSON.parse(t);
      const ok = expect === 'array' ? Array.isArray(v) : typeof v === 'object' && v !== null && !Array.isArray(v);
      if (!ok) throw new Error(expect === 'array' ? '需要是 JSON 数组 [ ... ]' : '需要是 JSON 对象 { ... }');
      setError(null);
      setJsonError(errorKey, null);
      onChange(v);
    } catch (e) {
      const msg = e instanceof SyntaxError ? 'JSON 格式不对' : (e as Error).message;
      setError(msg);
      setJsonError(errorKey, `${typeof label === 'string' ? label : errorKey}：${msg}`);
    }
  };
  return (
    <div className="field field-full">
      <div className="row" style={{ gap: 8, flexWrap: 'wrap' }}>
        <span className="field-label">{label}</span>
        <span className="grow" />
        {templates?.map((t) => (
          <Button key={t.label} size="sm" variant="ghost" icon={<Wand2 size={13} />} onClick={() => apply(JSON.stringify(t.content, null, 2))}>{t.label} 模板</Button>
        ))}
      </div>
      <Textarea value={text} onChange={(e) => apply(e.target.value)} rows={rows} className={`mono${error ? ' is-invalid' : ''}`} placeholder={placeholder ?? (expect === 'array' ? '[]' : '{}')} aria-label={typeof label === 'string' ? label : undefined} />
      {error ? <span className="field-error">{error}</span> : hint ? <span className="field-hint">{hint}</span> : null}
    </div>
  );
}

/** 一组可开关的设置（ECH、uTLS、多路复用等），关闭时只显示标题行 */
export function SubPanel({ title, desc, b, path, children }: { title: string; desc?: string; b: Bind; path: string; children: ReactNode }) {
  const on = Boolean(getPath(b.ps, path));
  return (
    <div className={`sub-panel${on ? ' is-on' : ''}`}>
      <div className="sub-panel-head">
        <div className="stack" style={{ gap: 2 }}>
          <span className="sub-panel-title">{title}</span>
          {desc && <span className="field-hint">{desc}</span>}
        </div>
        <Switch checked={on} onChange={(v) => b.set(path, v)} label={<span className="sr-only">{title}</span>} />
      </div>
      {on && <div className="form-grid sub-panel-body">{children}</div>}
    </div>
  );
}

export function EchBlock({ b, prefix }: { b: Bind; prefix: string }) {
  const fb = useFeedback();
  const [busy, setBusy] = useState(false);
  const generate = async () => {
    setBusy(true);
    try {
      const r = await api.get<{ data: { key: string; config: string } }>('/server/manage/generateEchKey');
      b.set(`${prefix}.key`, r.data.key);
      b.set(`${prefix}.config`, r.data.config);
      fb.success('ECH 密钥已生成');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <SubPanel title="ECH" desc="为支持的客户端启用 Encrypted Client Hello，留空配置时会尝试通过 DNS 查询" b={b} path={`${prefix}.enabled`}>
      <div className="field-full">
        <Button size="sm" icon={busy ? <Loader2 size={14} className="spin" /> : <KeyRound size={14} />} onClick={generate} disabled={busy}>自动生成 ECH 密钥对</Button>
      </div>
      <Field label="ECH 配置（PEM）" full hint="留空时，sing-box 会尝试通过 DNS 加载 ECH 配置">
        <Textarea value={getPath(b.ps, `${prefix}.config`) ?? ''} onChange={(e) => b.set(`${prefix}.config`, e.target.value)} rows={3} className="mono" />
      </Field>
      <TextF b={b} path={`${prefix}.query_server_name`} label="ECH 查询域名" hint="留空时默认使用 SNI" placeholder="可选" />
      <Field label="ECH Key" hint="后端需要时填写">
        <Textarea value={getPath(b.ps, `${prefix}.key`) ?? ''} onChange={(e) => b.set(`${prefix}.key`, e.target.value)} rows={2} className="mono" />
      </Field>
    </SubPanel>
  );
}

/** TLS 参数：tls_settings（vmess/vless/trojan/http/naive）或 tls（hysteria/tuic/anytls） */
export function TlsBlock({ b, prefix }: { b: Bind; prefix: 'tls_settings' | 'tls' }) {
  return (
    <>
      <TextF b={b} path={`${prefix}.server_name`} label="SNI（服务器名称指示）" hint="节点地址与证书不一致时用于证书验证" placeholder="不使用请留空" />
      <div className="field field-switch"><SwitchF b={b} path={`${prefix}.allow_insecure`} label="允许不安全连接（跳过证书校验）" /></div>
      <div className="field-full"><EchBlock b={b} prefix={`${prefix}.ech`} /></div>
    </>
  );
}

export function RealityBlock({ b, withFingerprint }: { b: Bind; withFingerprint?: boolean }) {
  const fb = useFeedback();
  const genKeys = async () => {
    try {
      const k = await generateRealityKeyPair();
      b.set('reality_settings.private_key', k.privateKey);
      b.set('reality_settings.public_key', k.publicKey);
      fb.success('密钥对已生成');
    } catch {
      fb.error('当前浏览器不支持生成 X25519 密钥，请升级浏览器或用 xray x25519 生成后粘贴');
    }
  };
  return (
    <>
      <TextF b={b} path="reality_settings.server_name" label="伪装站点（dest）" placeholder="例如 example.com" />
      <NumF b={b} path="reality_settings.server_port" label="伪装站点端口" placeholder="443" />
      <TextF b={b} path="reality_settings.private_key" label="私钥（Private key）" mono full
        action={<Button size="sm" icon={<KeyRound size={14} />} onClick={genKeys}>生成密钥对</Button>} />
      <TextF b={b} path="reality_settings.public_key" label="公钥（Public key）" mono full />
      <TextF b={b} path="reality_settings.short_id" label="Short ID" mono hint="可留空；十六进制，长度为 2 的倍数，最长 16 位"
        action={<Button size="sm" icon={<Shuffle size={14} />} onClick={() => b.set('reality_settings.short_id', generateShortId())}>生成</Button>} />
      {withFingerprint && <SelectF b={b} path="reality_settings.fingerprint" label="客户端指纹" options={FINGERPRINTS.map((f) => ({ value: f, label: f }))} />}
      <div className="field field-switch"><SwitchF b={b} path="reality_settings.allow_insecure" label="允许不安全连接" /></div>
    </>
  );
}

export function NetworkBlock({ b, type }: { b: Bind; type: string }) {
  const network = getPath(b.ps, 'network') ?? 'tcp';
  return (
    <>
      <SelectF b={b} path="network" label="传输协议" options={networkOptions(type)} />
      <div className="field" />
      <JsonF
        key={network}
        label="传输配置（network_settings）"
        hint="JSON 对象；可点右上角按钮填入模板"
        value={getPath(b.ps, 'network_settings')}
        onChange={(v) => b.set('network_settings', v)}
        errorKey="network_settings"
        setJsonError={b.setJsonError}
        templates={NETWORK_TEMPLATES[network]}
        rows={7}
      />
    </>
  );
}

export function UtlsBlock({ b }: { b: Bind }) {
  return (
    <SubPanel title="uTLS" desc="模拟常见浏览器的 TLS 指纹" b={b} path="utls.enabled">
      <SelectF b={b} path="utls.fingerprint" label="指纹" options={FINGERPRINTS.map((f) => ({ value: f, label: f }))} />
    </SubPanel>
  );
}

export function MultiplexBlock({ b }: { b: Bind }) {
  return (
    <SubPanel title="多路复用（Multiplex）" desc="通过单条连接传输多个流，降低握手延迟" b={b} path="multiplex.enabled">
      <SelectF b={b} path="multiplex.protocol" label="复用协议" options={['smux', 'yamux', 'h2mux'].map((v) => ({ value: v, label: v }))} />
      <NumF b={b} path="multiplex.max_connections" label="最大连接数" />
      <div className="field field-switch"><SwitchF b={b} path="multiplex.padding" label="启用填充" /></div>
      <div className="field-full">
        <SubPanel title="TCP Brutal" desc="双边加速，建议带宽设为机器实际带宽的 80%~90%，开启后 BBR 失效" b={b} path="multiplex.brutal.enabled">
          <NumF b={b} path="multiplex.brutal.up_mbps" label="上行带宽" suffix="Mbps" />
          <NumF b={b} path="multiplex.brutal.down_mbps" label="下行带宽" suffix="Mbps" />
        </SubPanel>
      </div>
    </SubPanel>
  );
}

/** 带文字的复选框（权限组、路由、ALPN 多选用） */
export { CheckItem } from '../../../components/ui';
