import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Activity, CalendarClock, Cpu, Layers, RefreshCw, Search, Timer, TriangleAlert, Zap } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { formatDate, formatMinutes, formatRelative } from '../../lib/format';
import type { AuditLog } from '../../lib/types';
import { Badge, Button, Card, Empty, Input, PageHeader, Select, Spinner, Tabs } from '../../components/ui';
import { DataTable, Pagination, type Column } from '../../components/DataTable';

type Tab = 'status' | 'failed' | 'audit';

function toTs(v: unknown): number | null {
  if (v == null || v === '') return null;
  const n = typeof v === 'number' ? v : parseFloat(String(v));
  if (Number.isNaN(n)) return null;
  return n > 1e12 ? Math.floor(n / 1000) : Math.floor(n);
}

function StatusTab() {
  const status = useAsync((signal) => api.get<{ data: { schedule: boolean; horizon: boolean; schedule_last_runtime: number | null } }>('/system/getSystemStatus', { signal }).then((r) => r.data), []);
  const stats = useAsync((signal) => api.get<{ data: any }>('/system/getQueueStats', { signal }).then((r) => r.data), []);
  const workload = useAsync((signal) => api.get<{ data: Array<{ name: string; length: number; wait: number; processes: number }> }>('/system/getQueueWorkload', { signal }).then((r) => r.data ?? []), []);
  const masters = useAsync((signal) => api.get<any>('/system/getQueueMasters', { signal }).then((r) => (Array.isArray(r) ? r : Object.values(r?.data ?? r ?? {})) as any[]), []);
  const reloadAll = () => { status.reload(); stats.reload(); workload.reload(); masters.reload(); };
  const s = status.data;
  const q = stats.data;
  const anyLoading = status.loading || stats.loading || workload.loading || masters.loading;

  return (
    <>
      <div className="row" style={{ justifyContent: 'flex-end', marginBottom: 12 }}>
        <Button size="sm" variant="ghost" icon={<RefreshCw size={14} />} loading={anyLoading} onClick={reloadAll}>刷新</Button>
      </div>
      <div className="status-grid">
        <Card>
          <div className="status-tile">
            <span className={`status-icon ${s?.schedule ? 'is-ok' : 'is-bad'}`}><CalendarClock size={20} /></span>
            <div className="grow">
              <div className="status-title">定时任务</div>
              <div className="small muted">{s?.schedule_last_runtime ? `上次运行 ${formatRelative(s.schedule_last_runtime)}` : '还没有运行记录'}</div>
            </div>
            {s ? <Badge tone={s.schedule ? 'success' : 'danger'} dot>{s.schedule ? '运行中' : '未运行'}</Badge> : <Spinner label="" />}
          </div>
          {s && !s.schedule && <p className="status-help">两分钟内没有检测到定时任务。请确认服务器上已配置 <span className="code-chip">php artisan schedule:run</span> 每分钟执行。</p>}
        </Card>
        <Card>
          <div className="status-tile">
            <span className={`status-icon ${s?.horizon ? 'is-ok' : 'is-bad'}`}><Activity size={20} /></span>
            <div className="grow">
              <div className="status-title">队列服务（Horizon）</div>
              <div className="small muted">负责发送邮件、统计流量等后台任务</div>
            </div>
            {s ? <Badge tone={s.horizon ? 'success' : 'danger'} dot>{s.horizon ? '运行中' : '未运行'}</Badge> : <Spinner label="" />}
          </div>
          {s && !s.horizon && <p className="status-help">没有检测到运行中的 Horizon。请确认 <span className="code-chip">php artisan horizon</span> 进程在运行。</p>}
        </Card>
      </div>

      <div className="kpi-strip kpi-strip-4" style={{ marginTop: 16 }}>
        <div className="kpi-mini"><span><Zap size={13} /> 每分钟处理</span><b>{q?.jobsPerMinute ?? '-'}</b></div>
        <div className="kpi-mini"><span><Timer size={13} /> 近期任务（{formatMinutes(q?.periods?.recentJobs)}）</span><b>{q?.recentJobs ?? '-'}</b></div>
        <div className={`kpi-mini${q?.failedJobs > 0 ? ' is-danger' : ''}`}><span><TriangleAlert size={13} /> 失败任务（{formatMinutes(q?.periods?.failedJobs)}）</span><b>{q?.failedJobs ?? '-'}</b></div>
        <div className="kpi-mini"><span><Cpu size={13} /> 进程数</span><b>{q?.processes ?? '-'}</b></div>
      </div>

      <div className="status-grid" style={{ marginTop: 16 }}>
        <Card title="队列负载">
          {workload.loading && !workload.data ? <Spinner /> : !workload.data?.length ? <Empty title="没有队列数据" description="Horizon 未运行时这里为空" icon={<Layers size={22} />} /> : (
            <table className="mini-table">
              <thead><tr><th>队列</th><th className="num">待处理</th><th className="num">进程</th><th className="num">预计等待</th></tr></thead>
              <tbody>
                {workload.data.map((w) => (
                  <tr key={w.name}><td><span className="code-chip">{w.name}</span></td><td className="num">{w.length}</td><td className="num">{w.processes}</td><td className="num">{w.wait ? `${w.wait} 秒` : '-'}</td></tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
        <Card title="主进程">
          {masters.loading && !masters.data ? <Spinner /> : !masters.data?.length ? <Empty title="没有运行中的主进程" icon={<Cpu size={22} />} /> : (
            <ul className="master-list">
              {masters.data.map((m: any) => (
                <li key={m.name}>
                  <div className="row" style={{ gap: 8, justifyContent: 'space-between' }}>
                    <span className="mono small">{m.name}</span>
                    <Badge tone={m.status === 'running' ? 'success' : 'warning'} dot>{m.status === 'running' ? '运行中' : m.status === 'paused' ? '已暂停' : m.status}</Badge>
                  </div>
                  <div className="small muted">PID {m.pid} · {(m.supervisors ?? []).length} 个监督进程</div>
                  {(m.supervisors ?? []).map((sv: any) => (
                    <div key={sv.name} className="small master-sup">
                      <span className="mono">{String(sv.name).split(':').pop()}</span>
                      <span className="muted">{Object.entries(sv.processes ?? {}).map(([k, v]) => `${String(k).split(':').pop()} × ${v}`).join('，') || '-'}</span>
                    </div>
                  ))}
                </li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </>
  );
}

function FailedTab() {
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [open, setOpen] = useState<string | null>(null);
  const { data, loading, reload } = useAsync(
    (signal) => api.get<{ data: any[]; total: number }>('/system/getHorizonFailedJobs', { params: { current: page, page_size: pageSize }, signal }),
    [page, pageSize],
  );
  const rows = data?.data ?? [];
  const columns: Column<any>[] = [
    { key: 'time', title: '失败时间', primary: true, render: (j) => formatDate(toTs(j.failed_at)) },
    { key: 'queue', title: '队列', render: (j) => <span className="code-chip">{j.queue}</span> },
    { key: 'name', title: '任务', render: (j) => <span className="mono small">{String(j.name ?? '').split('\\').pop()}</span> },
    { key: 'err', title: '错误', hideOnMobile: true, render: (j) => <span className="small text-danger clamp-1" title={j.exception}>{String(j.exception ?? '').split('\n')[0]}</span> },
    { key: 'op', title: '', align: 'right', render: (j) => <Button size="sm" variant="ghost" onClick={(e) => { e.stopPropagation(); setOpen(open === j.id ? null : j.id); }}>{open === j.id ? '收起' : '详情'}</Button> },
  ];
  const detail = rows.find((j) => j.id === open);
  return (
    <Card padded={false}>
      <div className="toolbar">
        <span className="small muted">Horizon 记录的失败任务，按时间倒序。共 {data?.total ?? 0} 条。</span>
        <span className="grow" />
        <Button size="sm" variant="ghost" icon={<RefreshCw size={14} />} loading={loading} onClick={reload}>刷新</Button>
      </div>
      <DataTable columns={columns} rows={rows} rowKey={(j) => j.id} loading={loading} onRowClick={(j) => setOpen(open === j.id ? null : j.id)}
        empty={<Empty title="没有失败的任务" description="队列任务都执行成功了" icon={<TriangleAlert size={22} />} />}
      />
      {detail && (
        <div className="job-detail">
          <div className="section-title">异常信息</div>
          <pre className="pre-block">{detail.exception}</pre>
          <div className="section-title">任务数据</div>
          <pre className="pre-block">{(() => { try { return JSON.stringify(JSON.parse(detail.payload), null, 2); } catch { return String(detail.payload ?? ''); } })()}</pre>
        </div>
      )}
      <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, s) => { setPage(p); setPageSize(s); }} pageSizes={[20, 50, 100]} />
    </Card>
  );
}

function AuditTab() {
  const [params] = useSearchParams();
  const [adminId, setAdminId] = useState(params.get('admin_id') ?? '');
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [keyword, setKeyword] = useState('');
  const [action, setAction] = useState('');
  const kw = useDebounced(keyword.trim());
  const act = useDebounced(action.trim());
  const [open, setOpen] = useState<number | null>(null);
  const { data, loading, reload } = useAsync(
    (signal) => api.get<{ data: AuditLog[]; total: number; admins?: Array<{ id: number; email: string }> }>('/system/getAuditLog', { params: { current: page, page_size: pageSize, keyword: kw, action: act, admin_id: adminId || undefined }, signal }),
    [page, pageSize, kw, act, adminId],
  );
  const rows = data?.data ?? [];
  const pretty = (s: string | null) => {
    if (!s) return '';
    try { return JSON.stringify(JSON.parse(s), null, 2); } catch { return s; }
  };
  const columns: Column<AuditLog>[] = [
    { key: 'time', title: '时间', primary: true, render: (l) => formatDate(l.created_at) },
    { key: 'admin', title: '管理员', render: (l) => l.admin?.email ?? `#${l.admin_id}` },
    { key: 'action', title: '操作', render: (l) => <button type="button" className="link-btn code-chip" onClick={(e) => { e.stopPropagation(); setAction(l.action); setPage(1); }} title="只看这个操作">{l.action}</button> },
    { key: 'ip', title: 'IP', hideOnMobile: true, render: (l) => <span className="mono small">{l.ip ?? '-'}</span> },
    { key: 'data', title: '请求内容', hideOnMobile: true, render: (l) => <span className="small muted clamp-1" title={l.request_data ?? ''}>{l.request_data && l.request_data !== '[]' ? l.request_data : '-'}</span> },
  ];
  return (
    <Card padded={false}>
      <div className="toolbar">
        <div className="search">
          <Search size={15} />
          <Input value={keyword} onChange={(e) => { setKeyword(e.target.value); setPage(1); }} placeholder="搜索请求地址或内容" />
        </div>
        {(data?.admins?.length ?? 0) > 1 && (
          <Select className="audit-admin" value={adminId} onChange={(e) => { setAdminId(e.target.value); setPage(1); }} aria-label="按管理员筛选">
            <option value="">全部管理员</option>
            {data!.admins!.map((a) => <option key={a.id} value={String(a.id)}>{a.email}</option>)}
          </Select>
        )}
        <Input className="audit-action" value={action} onChange={(e) => { setAction(e.target.value); setPage(1); }} placeholder="操作，如 user.update" aria-label="按操作筛选" />
        <span className="grow" />
        <Button size="sm" variant="ghost" icon={<RefreshCw size={14} />} loading={loading} onClick={reload}>刷新</Button>
      </div>
      <DataTable columns={columns} rows={rows} rowKey={(l) => l.id} loading={loading} onRowClick={(l) => setOpen(open === l.id ? null : l.id)}
        empty={<Empty title={kw || act || adminId ? '没有匹配的记录' : '还没有操作记录'} description="后台的所有修改操作（POST 请求）都会记在这里，保留 3 个月" />}
      />
      {open != null && rows.find((l) => l.id === open) && (() => {
        const l = rows.find((x) => x.id === open)!;
        return (
          <div className="job-detail">
            <div className="section-title">{l.method} {l.uri}</div>
            <pre className="pre-block">{pretty(l.request_data) || '（无请求内容）'}</pre>
          </div>
        );
      })()}
      <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, s) => { setPage(p); setPageSize(s); }} pageSizes={[20, 50, 100]} />
    </Card>
  );
}

export default function SystemPage() {
  const [params, setParams] = useSearchParams();
  const tab = (['status', 'failed', 'audit'].includes(params.get('tab') ?? '') ? params.get('tab') : 'status') as Tab;
  return (
    <>
      <PageHeader title="系统状态" description="定时任务、队列服务的运行情况，以及失败任务和后台操作记录。" />
      <Tabs value={tab} onChange={(t) => setParams(t === 'status' ? {} : { tab: t })} items={[
        { value: 'status', label: '运行状态' },
        { value: 'failed', label: '失败任务' },
        { value: 'audit', label: '操作日志' },
      ]} />
      {tab === 'status' ? <StatusTab /> : tab === 'failed' ? <FailedTab /> : <AuditTab />}
    </>
  );
}
