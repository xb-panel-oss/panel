import { useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowDownLeft, ArrowUpRight, Download, Landmark, ReceiptText, Search, Wallet, X } from 'lucide-react';
import { api, downloadBlob } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { formatCents, formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, Empty, Input, PageHeader, Segmented, Select } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';

export interface BalanceLogRow {
  id: number; user_id: number; email: string | null; type: string; type_name: string; amount: number;
  balance_before: number; balance_after: number; trade_no: string | null; operator_id: number | null; operator_email: string | null; remark: string | null; created_at: number;
}
interface Stats {
  income: number; expense: number; count: number; total_balance: number;
  types: Array<{ type: string; type_name: string; count: number; income: number; expense: number }>;
  type_names: Record<string, string>;
}

type RangeKey = '7' | '30' | 'month' | 'last_month' | 'all';
function rangeOf(k: RangeKey): { start?: number; end?: number } {
  const now = new Date();
  const ts = (d: Date) => Math.floor(d.getTime() / 1000);
  if (k === 'all') return {};
  if (k === 'month') return { start: ts(new Date(now.getFullYear(), now.getMonth(), 1)) };
  if (k === 'last_month') return { start: ts(new Date(now.getFullYear(), now.getMonth() - 1, 1)), end: ts(new Date(now.getFullYear(), now.getMonth(), 1)) };
  const s = new Date(now.getFullYear(), now.getMonth(), now.getDate() - Number(k) + 1);
  return { start: ts(s) };
}

export function AmountText({ cents }: { cents: number }) {
  return <b className={cents >= 0 ? 'amt-in' : 'amt-out'}>{cents >= 0 ? '+' : '−'}{formatCents(Math.abs(cents))}</b>;
}

export default function BalanceLogPage() {
  const fb = useFeedback();
  const [sp] = useSearchParams();
  const [range, setRange] = useState<RangeKey>('30');
  const [email, setEmail] = useState(sp.get('email') ?? '');
  const q = useDebounced(email);
  const [type, setType] = useState('');
  const [direction, setDirection] = useState<'' | 'in' | 'out'>('');
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const [exporting, setExporting] = useState(false);
  const r = useMemo(() => rangeOf(range), [range]);
  const filters = { ...r, email: q.trim() || undefined, type: type || undefined, direction: direction || undefined };
  const params = { ...filters, current: page, pageSize };
  const { data, loading } = useAsync((signal) => api.get<{ data: BalanceLogRow[]; total: number }>('/balance/logs', { params, signal }), [JSON.stringify(params)]);
  const stats = useAsync((signal) => api.get<{ data: Stats }>('/balance/stats', { params: filters, signal }).then((x) => x.data), [JSON.stringify(filters)]);
  const s = stats.data;

  const doExport = async () => {
    setExporting(true);
    try {
      const blob = await api.get<Blob>('/balance/export', { params: filters, blob: true });
      downloadBlob(blob, `余额流水-${new Date().toISOString().slice(0, 10)}.csv`);
    } catch (e) {
      fb.error(e);
    } finally {
      setExporting(false);
    }
  };

  const columns: Column<BalanceLogRow>[] = [
    { key: 'user', title: '用户', primary: true, render: (x) => x.email ? <Link to={`/users?q=${encodeURIComponent(x.email)}`} className="ellipsis" style={{ maxWidth: 220 }}>{x.email}</Link> : <span className="muted">#{x.user_id}</span> },
    { key: 'type', title: '类型', render: (x) => <Badge tone={x.amount >= 0 ? 'success' : 'warning'}>{x.type_name}</Badge> },
    { key: 'amount', title: '变动', align: 'right', render: (x) => <AmountText cents={x.amount} /> },
    { key: 'after', title: '变动后余额', align: 'right', hideOnMobile: true, render: (x) => <span className="muted">{formatCents(x.balance_after)}</span> },
    {
      key: 'remark', title: '说明', render: (x) => (
        <span className="stack" style={{ gap: 2, minWidth: 0 }}>
          <span className="ellipsis" style={{ maxWidth: 280 }} title={x.remark ?? ''}>{x.remark || '-'}</span>
          {(x.trade_no || x.operator_email) && <span className="cell-sub">{x.trade_no && <Link to={`/orders?trade_no=${x.trade_no}`} className="mono">{x.trade_no}</Link>}{x.trade_no && x.operator_email ? ' · ' : ''}{x.operator_email && `操作人 ${x.operator_email}`}</span>}
        </span>
      ),
    },
    { key: 'time', title: '时间', render: (x) => <span className="nowrap" title={formatDate(x.created_at)}>{formatRelative(x.created_at)}</span> },
  ];
  const filtered = !!(q || type || direction);

  return (
    <>
      <PageHeader
        title="余额流水"
        description="用户余额的每一次变化：后台调整、下单抵扣、佣金入账、礼品卡、抽奖、退款等。只记录本功能上线后的变化。"
        actions={<Segmented value={range} onChange={(v) => { setRange(v); setPage(1); }} options={[{ value: '7', label: '7 天' }, { value: '30', label: '30 天' }, { value: 'month', label: '本月' }, { value: 'last_month', label: '上月' }, { value: 'all', label: '全部' }]} />}
      />
      <div className="kpi-strip kpi-strip-4">
        <button type="button" className={`kpi-mini${direction === 'in' ? ' is-active' : ''}`} onClick={() => { setDirection(direction === 'in' ? '' : 'in'); setPage(1); }}>
          <span><ArrowDownLeft size={14} />余额增加</span><b className="amt-in">{s ? formatCents(s.income) : '…'}</b><small className="kpi-mini-sub">点一下只看增加</small>
        </button>
        <button type="button" className={`kpi-mini${direction === 'out' ? ' is-active' : ''}`} onClick={() => { setDirection(direction === 'out' ? '' : 'out'); setPage(1); }}>
          <span><ArrowUpRight size={14} />余额减少</span><b className="amt-out">{s ? formatCents(Math.abs(s.expense)) : '…'}</b><small className="kpi-mini-sub">点一下只看减少</small>
        </button>
        <div className="kpi-mini"><span><ReceiptText size={14} />流水笔数</span><b>{s?.count ?? '…'}</b><small className="kpi-mini-sub">当前筛选条件下</small></div>
        <div className="kpi-mini"><span><Landmark size={14} />全站余额合计</span><b>{s ? formatCents(s.total_balance) : '…'}</b><small className="kpi-mini-sub">用户可用来抵扣的钱</small></div>
      </div>
      {!!s?.types.length && (
        <div className="tpl-chips">
          {s.types.map((t) => (
            <button key={t.type} type="button" className={`tpl-chip${type === t.type ? ' is-active' : ''}`} onClick={() => { setType(type === t.type ? '' : t.type); setPage(1); }}>
              {t.type_name}<b>{t.count}</b>
              {t.income > 0 && <em className="chip-in">+{formatCents(t.income)}</em>}
              {t.expense < 0 && <em>−{formatCents(Math.abs(t.expense))}</em>}
            </button>
          ))}
        </div>
      )}
      <Card padded={false}>
        <div className="toolbar">
          <div className="search">
            <Search size={15} />
            <Input value={email} onChange={(e) => { setEmail(e.target.value); setPage(1); }} placeholder="按用户邮箱搜索" />
          </div>
          <Select value={type} onChange={(e) => { setType(e.target.value); setPage(1); }} aria-label="类型" style={{ width: 150 }}>
            <option value="">全部类型</option>
            {Object.entries(s?.type_names ?? {}).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
          </Select>
          {filtered && <Button variant="ghost" size="sm" icon={<X size={14} />} onClick={() => { setEmail(''); setType(''); setDirection(''); setPage(1); }}>清除筛选</Button>}
          <span className="grow" />
          <Button size="sm" variant="ghost" icon={<Download size={14} />} loading={exporting} onClick={doExport}>导出 CSV</Button>
        </div>
        <DataTable columns={columns} rows={data?.data ?? []} rowKey={(x) => x.id} loading={loading}
          empty={<Empty title={filtered ? '没有匹配的流水' : '还没有余额流水'} description={filtered ? undefined : '用户余额发生变化后会出现在这里'} icon={<Wallet size={22} />} />} />
        <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
      </Card>
    </>
  );
}
