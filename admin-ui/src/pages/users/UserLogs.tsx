import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Download, LogIn, Wallet } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatCents, formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Empty, Segmented, Spinner } from '../../components/ui';
import { DataTable, Pagination } from '../../components/DataTable';
import { AmountText } from '../finance/BalanceLogPage';
import { loginLogColumns, type LoginLogRow } from '../security/SecurityPage';

interface UserBalanceRow { id: number; type: string; type_name: string; amount: number; balance_after: number; trade_no: string | null; operator_email: string | null; remark: string | null; created_at: number }

export function UserBalanceLog({ userId, email }: { userId: number; email: string }) {
  const { data, loading } = useAsync((signal) => api.get<{ data: UserBalanceRow[] }>('/user/balanceLog', { params: { id: userId }, signal }).then((r) => r.data), [userId]);
  if (!data) return loading ? <Spinner /> : <Empty title="加载失败" />;
  return (
    <>
      <DataTable
        rows={data}
        rowKey={(r) => r.id}
        empty={<Empty title="还没有余额流水" description="本功能上线后，这个用户余额的每次变化都会记在这里" icon={<Wallet size={22} />} />}
        columns={[
          { key: 'type', title: '类型', primary: true, render: (r) => <Badge tone={r.amount >= 0 ? 'success' : 'warning'}>{r.type_name}</Badge> },
          { key: 'amount', title: '变动', align: 'right', render: (r) => <AmountText cents={r.amount} /> },
          { key: 'after', title: '余额', align: 'right', render: (r) => <span className="muted">{formatCents(r.balance_after)}</span> },
          { key: 'remark', title: '说明', render: (r) => <span className="stack" style={{ gap: 2 }}><span className="ellipsis" style={{ maxWidth: 200 }} title={r.remark ?? ''}>{r.remark || '-'}</span>{r.operator_email && <span className="cell-sub">操作人 {r.operator_email}</span>}</span> },
          { key: 'time', title: '时间', render: (r) => <span className="nowrap muted" title={formatDate(r.created_at)}>{formatRelative(r.created_at)}</span> },
        ]}
      />
      {data.length >= 20 && (
        <div style={{ marginTop: 12 }}>
          <Link to={`/balance-logs?email=${encodeURIComponent(email)}`}><Button size="sm" icon={<Wallet size={14} />}>在余额流水中查看全部</Button></Link>
        </div>
      )}
    </>
  );
}

interface SubscribeData {
  ips_24h: number;
  ips_7d: number;
  devices?: Array<{ client: string | null; ua: string | null; last_ip: string | null; via_node?: boolean; region: string | null; last_at: number; first_at: number; pulls: number; ips: number }>;
  list: Array<{ id: number; ip: string | null; via_node?: boolean; region: string | null; client: string | null; ua: string | null; created_at: number }>;
}

interface NodeConnectionData {
  ips_24h: number;
  ips_7d: number;
  list: Array<{ id: number; node_id: number; node_name: string; ip: string; region: string | null; first_seen_at: number; last_seen_at: number; seen_count: number }>;
}

function NodeConnections({ userId }: { userId: number }) {
  const { data, loading } = useAsync((signal) => api.get<{ data: NodeConnectionData }>('/user/nodeConnectionLog', { params: { id: userId }, signal }).then((r) => r.data), [userId]);
  if (!data) return loading ? <Spinner /> : <Empty title="加载失败" />;
  return (
    <>
      <div className="sub-ip-summary">
        <div><b>{data.ips_24h}</b><span>24 小时内不同连接 IP</span></div>
        <div><b>{data.ips_7d}</b><span>7 天内不同连接 IP</span></div>
        <p className="small">节点上报的真实连接源 IP，按节点和 IP 合并，记录保留 90 天。</p>
      </div>
      <DataTable
        rows={data.list}
        rowKey={(r) => r.id}
        empty={<Empty title="还没有节点连接记录" description="用户连接节点后会出现在这里（功能上线后开始记录）" icon={<Download size={22} />} />}
        columns={[
          { key: 'ip', title: '连接源 IP', primary: true, render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.ip}</span>{r.region && <span className="cell-sub">{r.region}</span>}</span> },
          { key: 'node', title: '节点', render: (r) => <span>{r.node_name}</span> },
          { key: 'time', title: '最后连接', render: (r) => <span className="nowrap muted" title={`首次 ${formatDate(r.first_seen_at)}，上报 ${r.seen_count} 次`}>{formatRelative(r.last_seen_at)}</span> },
        ]}
      />
    </>
  );
}

function SubscribePulls({ userId }: { userId: number }) {
  const { data, loading } = useAsync((signal) => api.get<{ data: SubscribeData }>('/user/subscribeLog', { params: { id: userId }, signal }).then((r) => r.data), [userId]);
  if (!data) return loading ? <Spinner /> : <Empty title="加载失败" />;
  const warn = data.ips_24h >= 5;
  return (
    <>
      <div className={`sub-ip-summary${warn ? ' is-warn' : ''}`}>
        <div><b>{data.ips_24h}</b><span>24 小时内不同 IP</span></div>
        <div><b>{data.ips_7d}</b><span>7 天内不同 IP</span></div>
        <p className="small">
          {warn ? '24 小时内有 5 个以上不同 IP 拉取订阅（已排除经节点拉取），订阅链接可能被分享或泄露。可以在「概览」里重置订阅链接。' : '拉取来源 IP：开着代理更新订阅时看到的是节点出口，会标注「经节点拉取」且不计入不同 IP 数。同一 IP 和客户端 10 分钟内只记一次，记录保留 90 天。'}
        </p>
      </div>
      <div className="section-title" style={{ marginTop: 4 }}>近 7 天使用的设备（{data.devices?.length ?? 0} 台）</div>
      <DataTable
        rows={data.devices ?? []}
        rowKey={(r) => `${r.client}|${r.ua}|${r.first_at}`}
        empty={<Empty title="近 7 天没有设备拉取订阅" icon={<Download size={22} />} />}
        columns={[
          { key: 'client', title: '客户端', primary: true, render: (r) => <span className="stack" style={{ gap: 2 }}><span>{r.client ?? '未知'}</span><span className="cell-sub ellipsis" style={{ maxWidth: 200 }} title={r.ua ?? ''}>{r.ua ?? ''}</span></span> },
          { key: 'ip', title: '最近拉取来源 IP', render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.last_ip ?? '-'}{r.via_node ? ' ' : ''}{r.via_node && <Badge tone="warning">经节点拉取</Badge>}</span><span className="cell-sub">{[r.region, r.ips > 1 ? `共 ${r.ips >= 10 ? '10+' : r.ips} 个 IP` : null].filter(Boolean).join(' · ')}</span></span> },
          { key: 'time', title: '最后使用', render: (r) => <span className="nowrap muted" title={`首次 ${formatDate(r.first_at)}，拉取 ${r.pulls} 次`}>{formatRelative(r.last_at)}</span> },
        ]}
      />
      <div className="section-title" style={{ marginTop: 16 }}>拉取记录</div>
      <DataTable
        rows={data.list}
        rowKey={(r) => r.id}
        empty={<Empty title="还没有拉取记录" description="用户的客户端更新订阅后会出现在这里" icon={<Download size={22} />} />}
        columns={[
          { key: 'ip', title: '拉取来源 IP', primary: true, render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.ip ?? '-'}{r.via_node ? ' ' : ''}{r.via_node && <Badge tone="warning">经节点拉取</Badge>}</span>{r.region && <span className="cell-sub">{r.region}</span>}</span> },
          { key: 'client', title: '客户端', render: (r) => <span className="stack" style={{ gap: 2 }}><span>{r.client ?? '未知'}</span><span className="cell-sub ellipsis" style={{ maxWidth: 200 }} title={r.ua ?? ''}>{r.ua ?? ''}</span></span> },
          { key: 'time', title: '时间', render: (r) => <span className="nowrap muted" title={formatDate(r.created_at)}>{formatRelative(r.created_at)}</span> },
        ]}
      />
    </>
  );
}

export function UserLogins({ userId }: { userId: number }) {
  const [page, setPage] = useState(1);
  const { data, loading } = useAsync(
    (signal) => api.get<{ data: LoginLogRow[]; total: number }>('/user/loginLog', { params: { id: userId, current: page, pageSize: 10 }, signal }),
    [userId, page],
  );
  return (
    <>
      <p className="muted small" style={{ margin: '0 0 12px' }}>保持登录状态打开网站，每天第一次会记一条「自动登录」。记录保留 6 个月。</p>
      <DataTable columns={loginLogColumns(false)} rows={data?.data ?? []} rowKey={(r) => r.id} loading={loading} rowClassName={(r) => (r.success ? undefined : 'is-alert')}
        empty={<Empty title="还没有登录记录" icon={<LogIn size={22} />} />} />
      {(data?.total ?? 0) > 10 && <Pagination page={page} pageSize={10} total={data!.total} onChange={(p) => setPage(p)} pageSizes={[10]} />}
    </>
  );
}

export function UserAccessLogs({ userId }: { userId: number }) {
  const [view, setView] = useState<'node' | 'subscribe'>('node');
  return (
    <>
      <div style={{ marginBottom: 12 }}>
        <Segmented size="sm" value={view} onChange={setView} options={[{ value: 'node', label: '节点连接' }, { value: 'subscribe', label: '订阅拉取' }]} />
      </div>
      {view === 'node' ? <NodeConnections userId={userId} /> : <SubscribePulls userId={userId} />}
    </>
  );
}

