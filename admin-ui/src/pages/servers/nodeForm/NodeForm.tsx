import { useCallback, useMemo, useRef, useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { api } from '../../../lib/api';
import { useAsync } from '../../../lib/hooks';
import { useGroups } from '../../../lib/catalog';
import { NODE_TYPES, type Machine, type ServerNode, type ServerRoute } from '../../../lib/types';
import { Button, Field, Input, Segmented, Select, Switch, Tabs, Textarea } from '../../../components/ui';
import { Drawer, useFeedback } from '../../../components/feedback';
import { TagInput } from '../../../components/TagInput';
import { ProtocolFields } from './ProtocolFields';
import { CheckItem, JsonF, type Bind } from './fields';
import {
  CERT_DEFAULTS, CERT_MODES, HAS_CERT, HAS_FIXED_UUID, HAS_MULTIPLEX, HAS_UTLS, PROTOCOL_DEFAULTS, setPath, withDefaults, type Settings,
} from './protocols';

type Tab = 'basic' | 'protocol' | 'cert' | 'advanced';
interface RateRange { start: string; end: string; rate: string }

const GB = 1024 ** 3;
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));
const ids = (v: Array<number | string> | null | undefined) => (v ?? []).map(String);
const TIME_RE = /^([01]\d|2[0-3]):[0-5]\d$/;

/**
 * 新增 / 编辑节点，提交 server/manage/save。
 * 字段与旧后台一致：基本信息 + protocol_settings（按协议）+ cert_config、custom_outbounds、custom_routes、动态倍率。
 * 编辑时 protocol_settings 从节点现有配置出发，只改表单里动过的项，其余原样带回。
 */
export function NodeForm({ node, nodes, machines, onClose, onSaved }: {
  node: ServerNode | null; nodes: ServerNode[]; machines: Machine[]; onClose: () => void; onSaved: () => void;
}) {
  const fb = useFeedback();
  const groups = useGroups();
  const routes = useAsync((signal) => api.get<{ data: ServerRoute[] }>('/server/route/fetch', { signal }).then((r) => r.data), []);
  const raw = node as (ServerNode & Settings) | null;

  const [tab, setTab] = useState<Tab>('basic');
  const [type, setType] = useState(node?.type ?? 'vless');
  const [name, setName] = useState(node?.name ?? '');
  const [code, setCode] = useState(str(node?.code));
  const [host, setHost] = useState(node?.host ?? '');
  const [port, setPort] = useState(str(node?.port));
  const [serverPort, setServerPort] = useState(str(node?.server_port));
  const [rate, setRate] = useState(str(node?.rate ?? '1'));
  const [groupIds, setGroupIds] = useState<string[]>(ids(node?.group_ids));
  const [routeIds, setRouteIds] = useState<string[]>(ids(node?.route_ids));
  const [tags, setTags] = useState<string[]>(node?.tags ?? []);
  const [parentId, setParentId] = useState(node?.parent_id ? String(node.parent_id) : '');
  const [machineId, setMachineId] = useState(node?.machine_id ? String(node.machine_id) : '');
  const [show, setShow] = useState(node ? Boolean(Number(node.show)) : false);
  const [enabled, setEnabled] = useState(node ? node.enabled !== false : true);
  const [transferGb, setTransferGb] = useState(node?.transfer_enable ? String(Math.round((node.transfer_enable / GB) * 100) / 100) : '');
  const [rateTimeEnable, setRateTimeEnable] = useState(Boolean(raw?.rate_time_enable));
  const [ranges, setRanges] = useState<RateRange[]>(() => ((raw?.rate_time_ranges as RateRange[] | null) ?? []).map((r) => ({ start: r.start, end: r.end, rate: str(r.rate) })));
  const [outbounds, setOutbounds] = useState<unknown>(raw?.custom_outbounds ?? []);
  const [customRoutes, setCustomRoutes] = useState<unknown>(raw?.custom_routes ?? []);
  const [cert, setCert] = useState<Settings>(() => withDefaults(raw?.cert_config, CERT_DEFAULTS));

  // 切换协议时各协议的配置分别保留，切回来不丢（与旧后台一致）
  const cache = useRef(new Map<string, Settings>());
  const [ps, setPs] = useState<Settings>(() => withDefaults(raw?.protocol_settings, PROTOCOL_DEFAULTS[node?.type ?? 'vless'] ?? {}));
  const [jsonErrors, setJsonErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const setJsonError = useCallback((key: string, msg: string | null) => {
    setJsonErrors((prev) => {
      if (!msg && !(key in prev)) return prev;
      const next = { ...prev };
      if (msg) next[key] = msg;
      else delete next[key];
      return next;
    });
  }, []);
  const bind: Bind = useMemo(() => ({ ps, set: (path, value) => setPs((p) => setPath(p, path, value)), setJsonError }), [ps, setJsonError]);

  const changeType = (t: string) => {
    cache.current.set(type, ps);
    setPs(withDefaults(cache.current.get(t), PROTOCOL_DEFAULTS[t] ?? {}));
    setType(t);
    setParentId('');
  };

  const parents = nodes.filter((n) => n.type === type && !n.parent_id && n.id !== node?.id);
  const hasCert = HAS_CERT.has(type);

  const validate = (): [Tab, string] | null => {
    if (!name.trim()) return ['basic', '请填写节点名称'];
    if (!host.trim()) return ['basic', '请填写节点地址'];
    if (!port.trim()) return ['basic', '请填写连接端口'];
    if (!serverPort.trim()) return ['basic', '请填写服务端口'];
    if (rate.trim() === '' || isNaN(Number(rate)) || Number(rate) < 0) return ['basic', '倍率必须是不小于 0 的数字'];
    if (transferGb.trim() && (isNaN(Number(transferGb)) || Number(transferGb) < 0)) return ['basic', '流量上限必须是不小于 0 的数字'];
    if (type === 'shadowsocks' && !String(ps.cipher ?? '').trim()) return ['protocol', '请选择加密算法'];
    if (type === 'mieru' && !ps.transport) return ['protocol', '请选择传输方式'];
    if (type === 'mieru' && !String(ps.traffic_pattern ?? '').trim()) return ['protocol', '请填写流量模式，可点「随机」生成'];
    for (const [i, r] of ranges.entries()) {
      if (!TIME_RE.test(r.start) || !TIME_RE.test(r.end)) return ['advanced', `动态倍率第 ${i + 1} 条：时间格式应为 HH:mm`];
      if (r.rate.trim() === '' || isNaN(Number(r.rate)) || Number(r.rate) < 0) return ['advanced', `动态倍率第 ${i + 1} 条：倍率必须是不小于 0 的数字`];
    }
    const jsonErr = Object.values(jsonErrors)[0];
    if (jsonErr) return [jsonErr.startsWith('传输配置') ? 'protocol' : 'advanced', jsonErr];
    return null;
  };

  const submit = async () => {
    setError('');
    const invalid = validate();
    if (invalid) {
      setTab(invalid[0]);
      setError(invalid[1]);
      return;
    }
    const gb = Number(transferGb || 0);
    const body = {
      ...(node ? { id: node.id } : {}),
      type,
      name: name.trim(),
      code: code.trim() || null,
      show,
      enabled,
      rate: rate.trim(),
      rate_time_enable: rateTimeEnable,
      rate_time_ranges: ranges.map((r) => ({ start: r.start, end: r.end, rate: r.rate.trim() })),
      tags,
      group_ids: groupIds,
      route_ids: routeIds,
      host: host.trim(),
      port: port.trim(),
      server_port: serverPort.trim(),
      parent_id: parentId ? Number(parentId) : null,
      machine_id: machineId ? Number(machineId) : null,
      transfer_enable: gb > 0 ? Math.round(gb * GB) : 0,
      custom_outbounds: outbounds,
      custom_routes: customRoutes,
      cert_config: hasCert ? cert : (raw?.cert_config ?? null),
      protocol_settings: ps,
    };
    setBusy(true);
    try {
      await api.post('/server/manage/save', body);
      fb.success(node ? '节点已保存' : '节点已添加');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  const toggleIn = (list: string[], set: (v: string[]) => void, id: string, on: boolean) => set(on ? [...list, id] : list.filter((x) => x !== id));
  const typeInfo = NODE_TYPES.find((t) => t.value === type);

  const tabs: Array<{ value: Tab; label: string }> = [
    { value: 'basic', label: '基本信息' },
    { value: 'protocol', label: `${typeInfo?.label ?? type} 配置` },
    ...(hasCert ? [{ value: 'cert' as Tab, label: 'TLS 证书' }] : []),
    { value: 'advanced', label: '高级' },
  ];

  return (
    <Drawer
      open
      title={node ? `编辑节点：${node.name}` : '添加节点'}
      subtitle={node ? `ID ${node.id}${node.parent_id ? ` · 父节点 ${node.parent_id}` : ''}` : '选好协议，填写地址端口，再按需调整协议配置'}
      onClose={onClose}
      width={780}
      footer={
        <>
          {error && <span className="form-error grow" role="alert">{error}</span>}
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy} onClick={submit}>{node ? '保存' : '添加'}</Button>
        </>
      }
    >
      <div className="stack" style={{ gap: 18 }}>
        <div className="type-picker" role="radiogroup" aria-label="协议类型">
          {NODE_TYPES.map((t) => (
            <button
              key={t.value}
              type="button"
              role="radio"
              aria-checked={t.value === type}
              className={`type-option${t.value === type ? ' is-active' : ''}`}
              style={{ ['--type-color' as string]: t.color }}
              onClick={() => t.value !== type && changeType(t.value)}
            >
              <span className="type-dot" />
              {t.label}
            </button>
          ))}
        </div>
        <Tabs value={tab} onChange={setTab} items={tabs} />

        {tab === 'basic' && (
          <div className="form-grid">
            <Field label="节点名称" required full>
              <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="例如：香港 01" />
            </Field>
            <Field label="节点地址" required hint="用户订阅里连接的域名或 IP">
              <Input value={host} onChange={(e) => setHost(e.target.value)} placeholder="hk1.example.com" className="mono" />
            </Field>
            <Field label="倍率" required hint="用户流量按「实际用量 × 倍率」扣除">
              <Input value={rate} onChange={(e) => setRate(e.target.value)} inputMode="decimal" suffix="倍" />
            </Field>
            <Field label="连接端口" required hint="用户连接的端口，可填范围如 20000-30000">
              <Input value={port} onChange={(e) => setPort(e.target.value)} className="mono" placeholder="443" />
            </Field>
            <Field label="服务端口" required hint="节点程序实际监听的端口，有中转时可能不同">
              <Input value={serverPort} onChange={(e) => setServerPort(e.target.value)} className="mono" placeholder="443" />
            </Field>
            <Field label="权限组" full group hint="套餐权限组包含在内的用户才能使用这个节点">
              <div className="check-list">
                {groups.map((g) => (
                  <CheckItem key={g.id} label={g.name} checked={groupIds.includes(String(g.id))} onChange={(on) => toggleIn(groupIds, setGroupIds, String(g.id), on)} />
                ))}
                {!groups.length && <span className="muted small">还没有权限组</span>}
              </div>
            </Field>
            <Field label="标签" full hint="显示在用户端节点列表，回车添加">
              <TagInput value={tags} onChange={setTags} placeholder="例如：IPLC、流媒体" />
            </Field>
            <Field label="父节点" hint="选了父节点后，状态和流量跟随父节点（用于中转）">
              <Select value={parentId} onChange={(e) => setParentId(e.target.value)}>
                <option value="">无</option>
                {parents.map((p) => <option key={p.id} value={p.id}>#{p.id} {p.name}</option>)}
              </Select>
            </Field>
            <Field label="流量上限" hint="节点总流量上限，留空或 0 不限制">
              <Input value={transferGb} onChange={(e) => setTransferGb(e.target.value)} inputMode="decimal" suffix="GB" placeholder="不限" />
            </Field>
            <Field label="绑定服务器" hint="绑定后由该服务器上的节点程序统一管理">
              <Select value={machineId} onChange={(e) => setMachineId(e.target.value)}>
                <option value="">不绑定（单独对接）</option>
                {machines.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
              </Select>
            </Field>
            <Field label="自定义节点 ID" hint="对接时用来代替数字 ID，可留空">
              <Input value={code} onChange={(e) => setCode(e.target.value)} className="mono" placeholder="可选" />
            </Field>
            <div className="field field-full">
              <div className="row" style={{ gap: 28, flexWrap: 'wrap' }}>
                <Switch checked={show} onChange={setShow} label="对用户显示" />
                <Switch checked={enabled} onChange={setEnabled} label="启用节点" />
              </div>
            </div>
          </div>
        )}

        {tab === 'protocol' && (
          <ProtocolFields type={type} b={bind} multiplex={HAS_MULTIPLEX.has(type)} utls={HAS_UTLS.has(type)} />
        )}

        {tab === 'cert' && hasCert && (
          <div className="form-grid">
            <Field label="证书模式" full group hint={CERT_MODES.find((m) => m.value === cert.cert_mode)?.desc + '（仅部分节点后端支持）'}>
              <Segmented value={String(cert.cert_mode ?? 'none')} onChange={(v) => setCert({ ...cert, cert_mode: v })} options={CERT_MODES.map((m) => ({ value: m.value, label: m.label }))} />
            </Field>
            {cert.cert_mode !== 'none' && cert.cert_mode !== 'file' && (
              <Field label="证书域名" full={cert.cert_mode === 'self'}>
                <Input value={cert.domain ?? ''} onChange={(e) => setCert({ ...cert, domain: e.target.value })} placeholder="example.com" className="mono" />
              </Field>
            )}
            {(cert.cert_mode === 'http' || cert.cert_mode === 'dns') && (
              <Field label="通知邮箱">
                <Input value={cert.email ?? ''} onChange={(e) => setCert({ ...cert, email: e.target.value })} placeholder="admin@example.com" />
              </Field>
            )}
            {cert.cert_mode === 'http' && (
              <Field label="认证端口" hint="ACME 认证端口，默认 80">
                <Input value={str(cert.http_port)} onChange={(e) => setCert({ ...cert, http_port: e.target.value === '' ? 80 : Number(e.target.value) })} inputMode="numeric" />
              </Field>
            )}
            {cert.cert_mode === 'dns' && (
              <>
                <Field label="DNS 提供商" hint="例如 cloudflare、alidns">
                  <Input value={cert.dns_provider ?? ''} onChange={(e) => setCert({ ...cert, dns_provider: e.target.value })} className="mono" />
                </Field>
                <Field label="环境变量（API 密钥）" full hint="每行一个 KEY=VALUE">
                  <Textarea
                    rows={4}
                    className="mono"
                    value={Object.entries((cert.dns_env ?? {}) as Record<string, string>).map(([k, v]) => `${k}=${v}`).join('\n')}
                    onChange={(e) => setCert({
                      ...cert,
                      dns_env: Object.fromEntries(e.target.value.split('\n').map((l) => l.trim()).filter((l) => l.includes('=')).map((l) => [l.slice(0, l.indexOf('=')).trim(), l.slice(l.indexOf('=') + 1).trim()])),
                    })}
                    placeholder={'CF_DNS_API_TOKEN=xxxx'}
                  />
                </Field>
              </>
            )}
            {cert.cert_mode === 'file' && (
              <>
                <Field label="证书内容（Public Key）" full>
                  <Textarea rows={5} className="mono" value={cert.cert_content ?? ''} onChange={(e) => setCert({ ...cert, cert_content: e.target.value })} placeholder="-----BEGIN CERTIFICATE-----" />
                </Field>
                <Field label="密钥内容（Private Key）" full>
                  <Textarea rows={5} className="mono" value={cert.key_content ?? ''} onChange={(e) => setCert({ ...cert, key_content: e.target.value })} placeholder="-----BEGIN PRIVATE KEY-----" />
                </Field>
              </>
            )}
          </div>
        )}

        {tab === 'advanced' && (
          <div className="form-grid">
            <div className="form-section">动态倍率</div>
            <div className="field field-full">
              <Switch checked={rateTimeEnable} onChange={setRateTimeEnable} label="按时段使用不同倍率" />
              <span className="field-hint">命中时段时使用该时段的倍率，其余时间使用基本倍率</span>
            </div>
            {rateTimeEnable && (
              <div className="field-full stack" style={{ gap: 8 }}>
                {ranges.map((r, i) => (
                  <div className="range-row" key={i}>
                    <Input type="time" value={r.start} aria-label={`第 ${i + 1} 条开始时间`} onChange={(e) => setRanges(ranges.map((x, j) => (j === i ? { ...x, start: e.target.value } : x)))} />
                    <span className="muted">至</span>
                    <Input type="time" value={r.end} aria-label={`第 ${i + 1} 条结束时间`} onChange={(e) => setRanges(ranges.map((x, j) => (j === i ? { ...x, end: e.target.value } : x)))} />
                    <Input value={r.rate} aria-label={`第 ${i + 1} 条倍率`} onChange={(e) => setRanges(ranges.map((x, j) => (j === i ? { ...x, rate: e.target.value } : x)))} inputMode="decimal" suffix="倍" />
                    <button type="button" className="icon-btn" aria-label={`删除第 ${i + 1} 条`} onClick={() => setRanges(ranges.filter((_, j) => j !== i))}><Trash2 size={15} /></button>
                  </div>
                ))}
                <div><Button size="sm" icon={<Plus size={14} />} onClick={() => setRanges([...ranges, { start: '00:00', end: '23:59', rate: '1' }])}>添加时段</Button></div>
              </div>
            )}

            {HAS_FIXED_UUID.has(type) && (
              <>
                <div className="form-section">固定凭证（转售上游节点）</div>
                <Field label="固定 UUID" full hint="填写后所有用户的订阅都用这个 UUID 连接，体验包用户不会拿到该节点。普通节点留空">
                  <Input value={ps.fixed_uuid ?? ''} onChange={(e) => bind.set('fixed_uuid', e.target.value)} className="mono" placeholder="留空表示使用各用户自己的 UUID" />
                </Field>
                {type === 'tuic' && (
                  <Field label="固定密码" full>
                    <Input value={ps.fixed_password ?? ''} onChange={(e) => bind.set('fixed_password', e.target.value)} className="mono" />
                  </Field>
                )}
                <Field label="派生代码 derived_code" full hint="单 443 入口用：填写稳定的出口代码（如 us38-us）后，每位用户的订阅 UUID 按用户×出口派生。普通节点留空；与固定 UUID 同时填写时固定 UUID 优先">
                  <Input value={ps.derived_code ?? ''} onChange={(e) => bind.set('derived_code', e.target.value)} className="mono" placeholder="留空表示不派生" />
                </Field>
              </>
            )}

            <div className="form-section">路由</div>
            <Field label="使用的路由规则" full group hint="在「路由管理」里维护规则">
              <div className="check-list">
                {(routes.data ?? []).map((r) => (
                  <CheckItem key={r.id} label={r.remarks} checked={routeIds.includes(String(r.id))} onChange={(on) => toggleIn(routeIds, setRouteIds, String(r.id), on)} />
                ))}
                {!routes.loading && !routes.data?.length && <span className="muted small">还没有路由规则</span>}
              </div>
            </Field>

            <div className="form-section">自定义配置</div>
            <JsonF label="自定义出站（custom_outbounds）" hint="JSON 数组，按节点后端的出站格式填写，不需要请留空" value={outbounds} onChange={setOutbounds} errorKey="custom_outbounds" setJsonError={setJsonError} expect="array" rows={5} />
            <JsonF label="自定义路由（custom_routes）" hint="JSON 数组，按节点后端的路由规则格式填写，不需要请留空" value={customRoutes} onChange={setCustomRoutes} errorKey="custom_routes" setJsonError={setJsonError} expect="array" rows={5} />
          </div>
        )}
      </div>
    </Drawer>
  );
}
