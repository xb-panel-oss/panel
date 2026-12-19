import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { Download, RotateCcw, Search, X } from 'lucide-react';
import { api, downloadBlob } from '../../lib/api';
import { useAsync, useDebounced, usePersistentState } from '../../lib/hooks';
import { formatBytes } from '../../lib/format';
import type { PagedWithMeta, TrafficResetLog } from '../../lib/types';
import { DataTable, Pagination, type Column } from '../../components/DataTable';
import { Badge, Button, Card, Empty, Input, PageHeader, Select } from '../../components/ui';
import { useFeedback } from '../../components/feedback';

const RESET_TYPES: Array<[string, string]> = [
  ['monthly', '按月重置'], ['first_day_month', '每月 1 号重置'], ['yearly', '按年重置'], ['first_day_year', '每年 1 月 1 日重置'], ['manual', '手动重置'], ['purchase', '购买重置包'],
];
// 接口只接受这几种来源筛选
const SOURCES: Array<[string, string]> = [['auto', '自动触发'], ['manual', '手动触发'], ['cron', '定时任务'], ['api', 'API 调用'], ['user_access', '用户访问']];
const SOURCE_TONE: Record<string, 'info' | 'accent' | 'neutral' | 'warning'> = { auto: 'info', cron: 'info', manual: 'accent', api: 'warning' };

/** reset_time 是 ISO 时间字符串 */
function fmtTime(iso: string | null | undefined): string {
  if (!iso) return '-';
  const d = new Date(iso);
  if (isNaN(d.getTime())) return iso;
  const p = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`;
}

export default function TrafficResetPage() {
  const fb = useFeedback();
  const [pageSize, setPageSize] = usePersistentState('XBOARD_NEXT_RESETLOG_PAGESIZE', 20);
  const [page, setPage] = useState(1);
  const [email, setEmail] = useState('');
  const q = useDebounced(email);
  const [type, setType] = useState('');
  const [source, setSource] = useState('');
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [exporting, setExporting] = useState(false);

  const filters = useMemo(() => ({ user_email: q.trim(), reset_type: type, trigger_source: source, start_date: start, end_date: end }), [q, type, source, start, end]);
  const params = { ...filters, page, per_page: pageSize };
  const { data, loading } = useAsync((signal) => api.get<PagedWithMeta<TrafficResetLog>>('/traffic-reset/logs', { params, signal }), [JSON.stringify(params)]);
  const stats = useAsync((signal) => api.get<{ data: { total_resets: number; auto_resets: number; manual_resets: number; cron_resets: number } }>('/traffic-reset/stats', { params: { days: 30 }, signal }).then((r) => r.data), []);
  const rows = data?.data ?? [];

  const exportCsv = async () => {
    setExporting(true);
    try {
      // 与旧后台一致：按当前筛选条件取最多 10000 条，在浏览器里生成 CSV
      const res = await api.get<PagedWithMeta<TrafficResetLog>>('/traffic-reset/logs', { params: { ...filters, page: 1, per_page: 10000 } });
      const head = ['ID', '用户邮箱', '用户ID', '重置类型', '触发源', '清零流量', '上传流量(GB)', '下载流量(GB)', '重置时间', '原因'];
      const esc = (v: unknown) => {
        const s = String(v ?? '');
        return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
      };
      const lines = res.data.map((r) => [
        r.id, r.user_email, r.user_id, r.reset_type_name, r.trigger_source_name, r.old_traffic.formatted,
        (r.old_traffic.upload / 1024 ** 3).toFixed(2), (r.old_traffic.download / 1024 ** 3).toFixed(2), fmtTime(r.reset_time), (r.metadata?.reason as string) ?? '',
      ].map(esc).join(','));
      downloadBlob(new Blob(['﻿' + [head.join(','), ...lines].join('\n')], { type: 'text/csv;charset=utf-8;' }), `traffic-reset-logs-${new Date().toISOString().slice(0, 10)}.csv`);
      fb.success(`已导出 ${res.data.length} 条记录`);
    } catch (e) {
      fb.error(e);
    } finally {
      setExporting(false);
    }
  };

  const columns: Column<TrafficResetLog>[] = [
    {
      key: 'user',
      title: '用户',
      primary: true,
      render: (r) => (
        <div className="stack" style={{ gap: 2, minWidth: 0 }}>
          <Link to={`/users?q=${encodeURIComponent(r.user_email)}`} className="ellipsis" style={{ maxWidth: 240 }}>{r.user_email}</Link>
          <span className="cell-sub">#{r.user_id}</span>
        </div>
      ),
    },
    { key: 'type', title: '重置类型', render: (r) => <span>{r.reset_type_name}</span> },
    { key: 'source', title: '触发方式', render: (r) => <Badge tone={SOURCE_TONE[r.trigger_source] ?? 'neutral'}>{r.trigger_source_name}</Badge> },
    {
      key: 'traffic',
      title: '清零的流量',
      align: 'right',
      render: (r) => (
        <div className="stack" style={{ gap: 2, alignItems: 'flex-end' }}>
          <b className="num">{formatBytes(r.old_traffic.total)}</b>
          <span className="cell-sub nowrap">↑ {formatBytes(r.old_traffic.upload)} · ↓ {formatBytes(r.old_traffic.download)}</span>
        </div>
      ),
    },
    { key: 'reason', title: '备注', hideOnMobile: true, render: (r) => <span className="muted small">{(r.metadata?.reason as string) || '-'}</span> },
    { key: 'time', title: '重置时间', render: (r) => <span className="nowrap">{fmtTime(r.reset_time)}</span> },
  ];

  const filtered = !!(q || type || source || start || end);
  const s = stats.data;

  return (
    <>
      <PageHeader
        title="流量重置记录"
        description="套餐到期重置、手动重置和购买重置包时清零流量的记录。给单个用户重置流量请到「用户管理」里操作。"
        actions={<Button icon={<Download size={16} />} loading={exporting} onClick={exportCsv}>导出 CSV</Button>}
      />
      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini"><span>近 30 天重置</span><b>{s?.total_resets ?? '-'}</b></div>
        <div className="kpi-mini"><span>自动触发</span><b>{s?.auto_resets ?? '-'}</b></div>
        <div className="kpi-mini"><span>定时任务</span><b>{s?.cron_resets ?? '-'}</b></div>
        <div className="kpi-mini"><span>手动重置</span><b>{s?.manual_resets ?? '-'}</b></div>
      </div>
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={email} onChange={(e) => { setEmail(e.target.value); setPage(1); }} placeholder="按用户邮箱搜索" />
          </div>
          <Select value={type} onChange={(e) => { setType(e.target.value); setPage(1); }} aria-label="重置类型" style={{ width: 160 }}>
            <option value="">全部类型</option>
            {RESET_TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </Select>
          <Select value={source} onChange={(e) => { setSource(e.target.value); setPage(1); }} aria-label="触发方式" style={{ width: 130 }}>
            <option value="">全部方式</option>
            {SOURCES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </Select>
          <div className="row date-range" style={{ gap: 6 }}>
            <Input type="date" value={start} max={end || undefined} onChange={(e) => { setStart(e.target.value); setPage(1); }} aria-label="开始日期" />
            <span className="muted">至</span>
            <Input type="date" value={end} min={start || undefined} onChange={(e) => { setEnd(e.target.value); setPage(1); }} aria-label="结束日期" />
          </div>
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setEmail(''); setType(''); setSource(''); setStart(''); setEnd(''); setPage(1); }}>清除筛选</Button>}
        </div>
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(r) => r.id}
          loading={loading}
          empty={<Empty title={filtered ? '没有匹配的记录' : '还没有重置记录'} icon={<RotateCcw size={22} />} />}
        />
        <Pagination page={page} pageSize={pageSize} total={data?.pagination.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
    </>
  );
}
