import { useEffect, useState } from 'react';
import { Download, MonitorSmartphone, Save, ShieldCheck } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatBytes } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, PageHeader, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, type Column } from '../../components/DataTable';

type Line = 'normal' | 'premium';
type Platform = 'windows' | 'macos' | 'android';
interface CoverNode { id: number; name: string; type: string; lines: Line[]; covered: boolean; fixed_credential: boolean }
interface ProbeUser { id: number; email: string; uuid: string; group_id: number | null; banned: boolean; used: number; transfer_enable: number; expired_at: number | null }
interface AppConfig {
  enable: boolean; probe_enable: boolean; test_url: string; timeout_ms: number; notice: string;
  downloads: Partial<Record<Platform, { url: string; version: string }>>;
  probe_user: ProbeUser | null; coverage: CoverNode[];
}
interface Form {
  enable: boolean; probe_enable: boolean; probe_user: string; test_url: string; timeout_ms: number; notice: string;
  downloads: Record<Platform, { url: string; version: string }>;
}

const PLATFORMS: { key: Platform; label: string }[] = [
  { key: 'windows', label: 'Windows' },
  { key: 'macos', label: 'macOS' },
  { key: 'android', label: '安卓' },
];
const LINE_LABEL: Record<Line, string> = { normal: '普通线路', premium: '精品线路' };

const toForm = (c: AppConfig): Form => ({
  enable: c.enable, probe_enable: c.probe_enable, probe_user: c.probe_user ? String(c.probe_user.id) : '',
  test_url: c.test_url, timeout_ms: c.timeout_ms, notice: c.notice,
  downloads: Object.fromEntries(PLATFORMS.map((p) => [p.key, { url: c.downloads[p.key]?.url ?? '', version: c.downloads[p.key]?.version ?? '' }])) as Form['downloads'],
});

export default function SpeedtestAppPage() {
  const fb = useFeedback();
  const { data, loading } = useAsync((signal) => api.get<{ data: AppConfig }>('/speedtest-app/config', { signal }).then((r) => r.data), []);
  const [cfg, setCfg] = useState<AppConfig | null>(null);
  const [f, setF] = useState<Form | null>(null);
  const [saving, setSaving] = useState(false);
  useEffect(() => { if (data) { setCfg(data); setF(toForm(data)); } }, [data]);

  if (!f || !cfg) return <><PageHeader title="测速客户端" /><Card>{loading ? <Spinner /> : <Empty title="加载失败" />}</Card></>;

  const dirty = JSON.stringify(f) !== JSON.stringify(toForm(cfg));
  const save = async () => {
    setSaving(true);
    try {
      const r = await api.post<{ data: AppConfig }>('/speedtest-app/save', f);
      setCfg(r.data);
      setF(toForm(r.data));
      fb.success('测速客户端设置已保存');
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };

  const pu = cfg.probe_user;
  const covered = cfg.coverage.filter((n) => n.covered).length;
  const columns: Column<CoverNode>[] = [
    { key: 'name', title: '节点', primary: true, render: (n) => <span className="stack" style={{ gap: 2 }}><span className="ellipsis" style={{ maxWidth: 260 }}>{n.name}</span><span className="cell-sub">#{n.id} · {n.type}</span></span> },
    {
      key: 'lines', title: '线路', render: (n) => n.lines.length
        ? <span className="row" style={{ gap: 4 }}>{n.lines.map((l) => <Badge key={l} tone={l === 'premium' ? 'accent' : 'neutral'}>{LINE_LABEL[l]}</Badge>)}</span>
        : <span className="muted small">无在售套餐</span>,
    },
    {
      key: 'covered', title: '测速专用通道', render: (n) => n.fixed_credential
        ? <Badge tone="neutral">固定凭证，不下发</Badge>
        : n.covered ? <Badge tone="success">已覆盖</Badge> : <Badge tone="warning">未覆盖（节点没加测速账号的权限组）</Badge>,
    },
  ];

  return (
    <>
      <PageHeader
        title="测速客户端"
        description="星屿测速客户端（Windows / macOS / 安卓）内置代理内核，对每个节点真实建立连接访问测速地址，测的是用户网络经入口、中转、出口到外网的完整延迟，和 Clash 里的延迟测试是同一种。"
      />
      <div className="stack" style={{ gap: 16 }}>
        <Card
          title={<span className="row" style={{ gap: 6, alignItems: 'center' }}><MonitorSmartphone size={16} />基本设置</span>}
          extra={<Switch checked={f.enable} onChange={(v) => setF({ ...f, enable: v })} label={f.enable ? '已开启' : '已关闭'} />}
        >
          <div className="form-grid">
            <Field label="测速地址" hint="客户端经每个节点请求这个地址，返回 204 即算通。用 http 能只算链路往返，不含 TLS 握手">
              <Input value={f.test_url} onChange={(e) => setF({ ...f, test_url: e.target.value })} aria-label="测速地址" />
            </Field>
            <Field label="超时（毫秒）" hint="超过这个时间算超时">
              <Input type="number" min={1000} max={15000} value={String(f.timeout_ms)} onChange={(e) => setF({ ...f, timeout_ms: Math.floor(Number(e.target.value) || 0) })} aria-label="超时" />
            </Field>
            <Field label="客户端顶部提示" hint="可留空，例如「晚高峰 20–23 点测更有参考价值」">
              <Input value={f.notice} maxLength={500} onChange={(e) => setF({ ...f, notice: e.target.value })} aria-label="客户端顶部提示" />
            </Field>
          </div>
          <p className="muted small" style={{ marginTop: 10 }}>已购用户在客户端登录后，用自己的套餐节点测速，不需要额外配置。</p>
        </Card>

        <Card
          title={<span className="row" style={{ gap: 6, alignItems: 'center' }}><ShieldCheck size={16} />测速专用通道</span>}
          extra={<Switch checked={f.probe_enable} onChange={(v) => setF({ ...f, probe_enable: v })} label={f.probe_enable ? '已开启' : '已关闭'} />}
        >
          <p className="muted small">
            让没登录、没买套餐、或想对比普通和精品线路的用户也能测全部线路。客户端会公开拿到「测速专用账号」的凭证，
            <b>开启前必须先在每台节点上把这个账号限制为只能访问测速地址</b>（Xray/sing-box 按用户路由，其他流量丢弃），否则等于公开一个免费代理。
            固定凭证节点无法按用户限制，不会下发。账号流量用到 80% 会自动清零。
          </p>
          <div className="form-grid" style={{ marginTop: 10 }}>
            <Field label="测速专用账号" hint="填用户 ID 或邮箱。建议新建一个账号，挂一个隐藏的 0 元套餐（节点同步只认有套餐、未过期、未封禁的账号），套餐的权限组单独建一个「测速专用」并加到所有要测的节点上">
              <Input value={f.probe_user} onChange={(e) => setF({ ...f, probe_user: e.target.value })} placeholder="例如 speedtest@你的域名" aria-label="测速专用账号" />
            </Field>
          </div>
          {pu ? (
            <div className="ck-note" style={{ marginTop: 10 }}>
              当前账号：#{pu.id} {pu.email} · UUID <code>{pu.uuid}</code> · 权限组 {pu.group_id ?? '未设置'} ·
              已用 {formatBytes(pu.used)} / {formatBytes(pu.transfer_enable)}
              {pu.banned ? ' · 已封禁（通道不可用）' : ''}
              {pu.expired_at && pu.expired_at * 1000 < Date.now() ? ' · 已过期（通道不可用）' : ''}
              <br />覆盖 {covered} / {cfg.coverage.length} 个前台可见节点。
            </div>
          ) : <div className="ck-note" style={{ marginTop: 10 }}>还没指定测速专用账号。</div>}
        </Card>

        {pu && (
          <Card padded={false} title={<span style={{ padding: '0 4px' }}>节点覆盖情况</span>}>
            <DataTable columns={columns} rows={cfg.coverage} rowKey={(n) => n.id} empty={<Empty title="没有前台可见的节点" />} />
          </Card>
        )}

        <Card title={<span className="row" style={{ gap: 6, alignItems: 'center' }}><Download size={16} />下载链接</span>}>
          <p className="muted small">商城前台的下载按钮用这里的链接，留空的平台不显示。</p>
          <div className="stack" style={{ gap: 10, marginTop: 10 }}>
            {PLATFORMS.map((p) => (
              <div key={p.key} className="form-grid">
                <Field label={`${p.label} 下载地址`}>
                  <Input value={f.downloads[p.key].url} placeholder="https://" onChange={(e) => setF({ ...f, downloads: { ...f.downloads, [p.key]: { ...f.downloads[p.key], url: e.target.value } } })} aria-label={`${p.label} 下载地址`} />
                </Field>
                <Field label="版本号">
                  <Input value={f.downloads[p.key].version} maxLength={32} placeholder="例如 1.0.0" onChange={(e) => setF({ ...f, downloads: { ...f.downloads, [p.key]: { ...f.downloads[p.key], version: e.target.value } } })} aria-label={`${p.label} 版本号`} />
                </Field>
              </div>
            ))}
          </div>
        </Card>
      </div>
      <div className="ck-save mk-save">
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty} onClick={save}>保存设置</Button>
      </div>
    </>
  );
}
