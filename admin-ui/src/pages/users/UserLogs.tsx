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
  devices?: Array<{ client: string | null; ua: string | null; last_ip: string | null; region: string | null; last_at: number; first_at: number; pulls: number; ips: number }>;
  list: Array<{ id: number; ip: string | null; region: string | null; client: string | null; ua: string | null; created_at: number }>;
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
          {warn ? '24 小时内有 5 个以上不同 IP 拉取订阅，订阅链接可能被分享或泄露。可以在「概览」里重置订阅链接。' : '同一 IP 和客户端 10 分钟内只记一次，记录保留 90 天。'}
        </p>
      </div>
      <div className="section-title" style={{ marginTop: 4 }}>近 7 天使用的设备（{data.devices?.length ?? 0} 台）</div>
      <DataTable
        rows={data.devices ?? []}
        rowKey={(r) => `${r.client}|${r.ua}|${r.first_at}`}
        empty={<Empty title="近 7 天没有设备拉取订阅" icon={<Download size={22} />} />}
        columns={[
          { key: 'client', title: '客户端', primary: true, render: (r) => <span className="stack" style={{ gap: 2 }}><span>{r.client ?? '未知'}</span><span className="cell-sub ellipsis" style={{ maxWidth: 200 }} title={r.ua ?? ''}>{r.ua ?? ''}</span></span> },
          { key: 'ip', title: '最近 IP', render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.last_ip ?? '-'}</span><span className="cell-sub">{[r.region, r.ips > 1 ? `共 ${r.ips >= 10 ? '10+' : r.ips} 个 IP` : null].filter(Boolean).join(' · ')}</span></span> },
          { key: 'time', title: '最后使用', render: (r) => <span className="nowrap muted" title={`首次 ${formatDate(r.first_at)}，拉取 ${r.pulls} 次`}>{formatRelative(r.last_at)}</span> },
        ]}
      />
      <div className="section-title" style={{ marginTop: 16 }}>拉取记录</div>
      <DataTable
        rows={data.list}
        rowKey={(r) => r.id}
        empty={<Empty title="还没有拉取记录" description="用户的客户端更新订阅后会出现在这里" icon={<Download size={22} />} />}
        columns={[
          { key: 'ip', title: 'IP', primary: true, render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.ip ?? '-'}</span>{r.region && <span className="cell-sub">{r.region}</span>}</span> },
          { key: 'client', title: '客户端', render: (r) => <span className="stack" style={{ gap: 2 }}><span>{r.client ?? '未知'}</span><span className="cell-sub ellipsis" style={{ maxWidth: 200 }} title={r.ua ?? ''}>{r.ua ?? ''}</span></span> },
          { key: 'time', title: '时间', render: (r) => <span className="nowrap muted" title={formatDate(r.created_at)}>{formatRelative(r.created_at)}</span> },
        ]}
      />
    </>
  );
}

function UserLogins({ userId }: { userId: number }) {
  const [page, setPage] = useState(1);
  const { data, loading } = useAsync(
    (signal) => api.get<{ data: LoginLogRow[]; total: number }>('/user/loginLog', { params: { id: userId, current: page, pageSize: 10 }, signal }),
    [userId, page],
  );
  return (
    <>
      <DataTable columns={loginLogColumns(false)} rows={data?.data ?? []} rowKey={(r) => r.id} loading={loading} rowClassName={(r) => (r.success ? undefined : 'is-alert')}
        empty={<Empty title="还没有登录记录" icon={<LogIn size={22} />} />} />
      {(data?.total ?? 0) > 10 && <Pagination page={page} pageSize={10} total={data!.total} onChange={(p) => setPage(p)} pageSizes={[10]} />}
    </>
  );
}

export function UserAccessLogs({ userId }: { userId: number }) {
  const [view, setView] = useState<'subscribe' | 'login'>('subscribe');
  return (
    <>
      <div style={{ marginBottom: 12 }}>
        <Segmented size="sm" value={view} onChange={setView} options={[{ value: 'subscribe', label: '订阅拉取' }, { value: 'login', label: '登录记录' }]} />
      </div>
      {view === 'subscribe' ? <SubscribePulls userId={userId} /> : <UserLogins userId={userId} />}
    </>
  );
}

