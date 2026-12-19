import { Shuffle, Wand2 } from 'lucide-react';
import { Button, Empty, Field, Input, Textarea } from '../../../components/ui';
import {
  ANYTLS_DEFAULT_PADDING, generateMieruPattern, getPath, randomPassword, SS_CIPHERS, SS_PLUGIN_HINTS, SS_PLUGINS, VLESS_FLOWS,
} from './protocols';
import { CheckItem, MultiplexBlock, NetworkBlock, NumF, RealityBlock, SelectF, SubPanel, TextF, TlsBlock, UtlsBlock, type Bind } from './fields';

function Section({ title }: { title: string }) {
  return <div className="form-section">{title}</div>;
}

function Shadowsocks({ b }: { b: Bind }) {
  const plugin = getPath(b.ps, 'plugin') ?? '';
  return (
    <>
      <Field label="加密算法" hint="可从列表选择，也可以直接输入自定义算法（如 aes-256-cfb）">
        <Input list="ss-ciphers" value={getPath(b.ps, 'cipher') ?? ''} onChange={(e) => b.set('cipher', e.target.value)} className="mono" />
        <datalist id="ss-ciphers">{SS_CIPHERS.map((c) => <option key={c} value={c} />)}</datalist>
      </Field>
      <SelectF b={b} path="plugin" label="插件" options={SS_PLUGINS} />
      {plugin && <TextF b={b} path="plugin_opts" label="插件选项" full mono hint={SS_PLUGIN_HINTS[plugin] ?? '按 key=value;key2=value2 格式填写'} />}
    </>
  );
}

function TlsSelect({ b, options }: { b: Bind; options: Array<{ value: number; label: string }> }) {
  return <SelectF b={b} path="tls" label="安全性" numeric options={options} />;
}

function Vmess({ b }: { b: Bind }) {
  const tls = Number(getPath(b.ps, 'tls'));
  return (
    <>
      <TlsSelect b={b} options={[{ value: 0, label: '无' }, { value: 1, label: 'TLS' }]} />
      <div className="field" />
      {tls === 1 && <TlsBlock b={b} prefix="tls_settings" />}
      <Section title="传输" />
      <NetworkBlock b={b} type="vmess" />
    </>
  );
}

function Vless({ b }: { b: Bind }) {
  const tls = Number(getPath(b.ps, 'tls'));
  return (
    <>
      <TlsSelect b={b} options={[{ value: 0, label: '无' }, { value: 1, label: 'TLS' }, { value: 2, label: 'Reality' }]} />
      <SelectF b={b} path="flow" label="流控（Flow）" options={VLESS_FLOWS.map((f) => ({ value: f, label: f || '无' }))} />
      {tls === 1 && <TlsBlock b={b} prefix="tls_settings" />}
      {tls === 2 && <RealityBlock b={b} withFingerprint />}
      <Section title="传输" />
      <NetworkBlock b={b} type="vless" />
      <div className="field-full">
        <SubPanel title="VLESS Encryption" desc="服务端用私钥（decryption）解密，客户端用公钥（encryption）加密" b={b} path="encryption.enabled">
          <TextF b={b} path="encryption.decryption" label="服务端（decryption）" full mono />
          <TextF b={b} path="encryption.encryption" label="客户端（encryption）" full mono hint="可用 xray vlessenc 生成一对" />
        </SubPanel>
      </div>
    </>
  );
}

function Trojan({ b }: { b: Bind }) {
  const tls = Number(getPath(b.ps, 'tls'));
  return (
    <>
      <TlsSelect b={b} options={[{ value: 1, label: 'TLS' }, { value: 2, label: 'Reality' }]} />
      <div className="field" />
      {tls === 1 && <TlsBlock b={b} prefix="tls_settings" />}
      {tls === 2 && <RealityBlock b={b} />}
      <Section title="传输" />
      <NetworkBlock b={b} type="trojan" />
    </>
  );
}

function Hysteria({ b }: { b: Bind }) {
  const v = Number(getPath(b.ps, 'version') ?? 2);
  return (
    <>
      <SelectF b={b} path="version" label="协议版本" numeric options={[{ value: 2, label: 'V2（Hysteria 2）' }, { value: 1, label: 'V1' }]} />
      {v === 1
        ? <SelectF b={b} path="alpn" label="ALPN" options={['hysteria', 'http/1.1', 'h2', 'h3'].map((x) => ({ value: x, label: x }))} />
        : <div className="field" />}
      <NumF b={b} path="bandwidth.up" label="上行带宽" suffix="Mbps" placeholder="留空使用 BBR" />
      <NumF b={b} path="bandwidth.down" label="下行带宽" suffix="Mbps" placeholder="留空使用 BBR" />
      <NumF b={b} path="hop_interval" label="端口跳跃间隔" suffix="秒" placeholder="例如 30" hint="连接端口填范围时生效" />
      <div className="field" />
      <div className="field-full">
        <SubPanel title="混淆" desc="Salamander 混淆，客户端需填写相同密码" b={b} path="obfs.open">
          {v === 2 && <SelectF b={b} path="obfs.type" label="混淆实现" options={[{ value: 'salamander', label: 'Salamander' }]} />}
          <TextF b={b} path="obfs.password" label="混淆密码" mono
            action={<Button size="sm" icon={<Shuffle size={14} />} onClick={() => b.set('obfs.password', randomPassword())}>生成</Button>} />
        </SubPanel>
      </div>
      <Section title="TLS" />
      <TlsBlock b={b} prefix="tls" />
    </>
  );
}

function Tuic({ b }: { b: Bind }) {
  const alpn: string[] = getPath(b.ps, 'alpn') ?? [];
  return (
    <>
      <SelectF b={b} path="version" label="协议版本" numeric options={[{ value: 5, label: 'V5' }, { value: 4, label: 'V4' }]} />
      <SelectF b={b} path="congestion_control" label="拥塞控制" options={['bbr', 'cubic', 'new_reno'].map((x) => ({ value: x, label: x }))} />
      <SelectF b={b} path="udp_relay_mode" label="UDP 转发模式" options={[{ value: 'native', label: 'Native' }, { value: 'quic', label: 'QUIC' }]} />
      <div className="field" role="group" aria-label="ALPN">
        <span className="field-label">ALPN</span>
        <div className="check-list">
          {[['h3', 'HTTP/3'], ['h2', 'HTTP/2'], ['http/1.1', 'HTTP/1.1']].map(([v, l]) => (
            <CheckItem key={v} label={l} checked={alpn.includes(v)} onChange={(on) => b.set('alpn', on ? [...alpn, v] : alpn.filter((x) => x !== v))} />
          ))}
        </div>
      </div>
      <Section title="TLS" />
      <TlsBlock b={b} prefix="tls" />
    </>
  );
}

function AnyTls({ b }: { b: Bind }) {
  const scheme: string[] = getPath(b.ps, 'padding_scheme') ?? [];
  return (
    <>
      <TlsBlock b={b} prefix="tls" />
      <div className="field field-full">
        <div className="row" style={{ gap: 8 }}>
          <span className="field-label">填充方案</span>
          <span className="grow" />
          <Button size="sm" variant="ghost" icon={<Wand2 size={13} />} onClick={() => b.set('padding_scheme', [...ANYTLS_DEFAULT_PADDING])}>使用默认方案</Button>
        </div>
        <Textarea
          aria-label="填充方案"
          value={scheme.join('\n')}
          onChange={(e) => b.set('padding_scheme', e.target.value.split('\n').map((s) => s.trim()).filter(Boolean))}
          rows={6}
          className="mono"
          placeholder="留空表示不配置"
        />
        <span className="field-hint">用于混淆流量特征，每行一条规则；当前 {scheme.length} 条</span>
      </div>
    </>
  );
}

function SimpleTls({ b }: { b: Bind }) {
  const tls = Number(getPath(b.ps, 'tls'));
  return (
    <>
      <TlsSelect b={b} options={[{ value: 0, label: '不启用' }, { value: 1, label: '启用 TLS' }]} />
      <div className="field" />
      {tls === 1 && <TlsBlock b={b} prefix="tls_settings" />}
    </>
  );
}

function Mieru({ b }: { b: Bind }) {
  return (
    <>
      <SelectF b={b} path="transport" label="传输方式" options={[{ value: 'TCP', label: 'TCP' }, { value: 'UDP', label: 'UDP' }]} />
      <TextF b={b} path="traffic_pattern" label="流量模式（Traffic Pattern）" mono
        action={<Button size="sm" icon={<Shuffle size={14} />} onClick={() => b.set('traffic_pattern', generateMieruPattern())}>随机</Button>} />
    </>
  );
}

const FORMS: Record<string, (p: { b: Bind }) => React.ReactNode> = {
  shadowsocks: Shadowsocks, vmess: Vmess, vless: Vless, trojan: Trojan, hysteria: Hysteria, tuic: Tuic, anytls: AnyTls,
  http: SimpleTls, naive: SimpleTls, mieru: Mieru,
};

export function ProtocolFields({ type, b, multiplex, utls }: { type: string; b: Bind; multiplex: boolean; utls: boolean }) {
  const Form = FORMS[type];
  if (!Form) return <Empty title="这个协议没有额外配置" description="SOCKS 节点只需要填写基本信息" />;
  return (
    <div className="form-grid">
      <Form b={b} />
      {(utls || multiplex) && <Section title="其他" />}
      {utls && <div className="field-full"><UtlsBlock b={b} /></div>}
      {multiplex && <div className="field-full"><MultiplexBlock b={b} /></div>}
    </div>
  );
}

