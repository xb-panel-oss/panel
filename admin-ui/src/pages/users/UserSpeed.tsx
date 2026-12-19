import { useState } from 'react';
import { Link } from 'react-router-dom';
import { X } from 'lucide-react';
import { Badge, Button, Empty, KV, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { DataTable, Pagination } from '../../components/DataTable';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatDate } from '../../lib/format';
import { ManualLimitForm, SourceBadge, endText, type SpeedRecord, type SpeedSource } from '../servers/speedShared';

interface SpeedStatus {
  exempt: boolean;
  base: number | null;
  effective: number | null;
  effective_source: SpeedSource | 'plan' | null;
  auto_enable: boolean;
  active: SpeedRecord[];
}

/** 用户详情里的「网速」：当前生效速度、白名单、手动限速和历史 */
export function UserSpeed({ userId }: { userId: number }) {
  const fb = useFeedback();
  const status = useAsync((signal) => api.get<{ data: SpeedStatus }>('/speed-limit/user', { params: { user_id: userId }, signal }).then((r) => r.data), [userId]);
  const [page, setPage] = useState(1);
  const history = useAsync(
    (signal) => api.get<{ data: SpeedRecord[]; total: number }>('/speed-limit/records', { params: { user_id: userId, page, page_size: 10 }, signal }),
    [userId, page, status.data],
  );
  const s = status.data;
  const reload = () => status.reload();

  const setExempt = async (v: boolean) => {
    if (v && s?.active.length) {
      const ok = await fb.confirm({ title: '加入白名单？', description: '正在生效的限速会全部解除，之后不受手动限速和自动降速影响，只保留套餐上限。', confirmText: '加入' });
      if (!ok) return;
    }
    try {
      await api.post('/speed-limit/exempt', { user_id: userId, exempt: v });
      fb.success(v ? '已加入限速白名单' : '已移出限速白名单');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };
  const release = async (id: number) => {
    try {
      await api.post('/speed-limit/release', { id });
      fb.success('已解除，节点约 2 分钟内恢复');
      reload();
    } catch (e) {
      fb.error(e);
    }
  };

  if (!s) return status.loading ? <Spinner /> : <Empty title="加载失败" />;

  return (
    <>
      <KV
        items={[
          ['当前生效速度', s.effective ? <span className="row" style={{ gap: 8 }}><b>{s.effective} Mbps</b>{s.effective_source && <SourceBadge source={s.effective_source} />}</span> : <Badge tone="success">不限速</Badge>],
          ['套餐上限', s.base ? `${s.base} Mbps` : '不限'],
          ['限速白名单', <Switch checked={s.exempt} onChange={setExempt} label={s.exempt ? '在白名单里' : '不在'} />],
        ]}
      />
      {s.active.length > 0 && (
        <>
          <div className="section-title">正在生效</div>
          <ul className="sl-active-list">
            {s.active.map((r) => (
              <li key={r.id}>
                <SourceBadge source={r.source} />
                <b>{r.speed_limit} Mbps</b>
                <span className="muted small ellipsis">{r.rule_name ?? r.reason ?? ''}</span>
                <span className="muted small nowrap">{endText(r)}</span>
                <Button size="sm" variant="ghost" icon={<X size={14} />} onClick={() => release(r.id)}>解除</Button>
              </li>
            ))}
          </ul>
          {!s.auto_enable && s.active.some((r) => r.source !== 'manual') && <div className="muted small">自动降速总开关已关闭，自动降速记录暂不生效。</div>}
        </>
      )}
      {!s.exempt && (
        <>
          <div className="section-title">手动限速</div>
          <ManualLimitForm userId={userId} onDone={reload} compact />
        </>
      )}
      <div className="section-title">限速历史 <Link to="/speed-limit" className="small" style={{ fontWeight: 400, marginLeft: 6 }}>去限速规则页</Link></div>
      <DataTable
        rows={history.data?.data ?? []}
        rowKey={(r) => r.id}
        loading={history.loading}
        empty={<Empty title="这个用户没有被限速过" />}
        columns={[
          { key: 'source', title: '来源', primary: true, render: (r) => <SourceBadge source={r.source} /> },
          { key: 'speed', title: '速度', render: (r) => <span className="nowrap">{r.speed_limit} Mbps</span> },
          { key: 'reason', title: '原因', render: (r) => <span className="ellipsis muted" style={{ maxWidth: 200 }} title={r.reason ?? ''}>{r.rule_name ? `${r.rule_name} · ` : ''}{r.reason || '—'}</span> },
          { key: 'start', title: '开始', render: (r) => <span className="nowrap muted">{formatDate(r.started_at)}</span> },
          { key: 'end', title: '结束', render: (r) => <span className="nowrap small">{endText(r)}</span> },
        ]}
      />
      <Pagination page={page} pageSize={10} total={history.data?.total ?? 0} onChange={(p) => setPage(p)} pageSizes={[10]} />
    </>
  );
}
