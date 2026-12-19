import { Badge, Progress } from '../../components/ui';
import { daysUntil, formatBytes, formatDate, percent } from '../../lib/format';
import type { User } from '../../lib/types';

export function ExpireCell({ ts }: { ts: number | null }) {
  if (!ts) return <Badge tone="accent">长期有效</Badge>;
  const d = daysUntil(ts)!;
  return (
    <div className="stack" style={{ gap: 2 }}>
      <span className="nowrap">{formatDate(ts, false)}</span>
      {d < 0 ? <span className="small text-danger">已过期 {-d} 天</span> : d <= 7 ? <span className="small text-warning">剩 {d} 天</span> : <span className="small muted">剩 {d} 天</span>}
    </div>
  );
}

export function TrafficCell({ u }: { u: Pick<User, 'u' | 'd' | 'transfer_enable'> }) {
  const used = (u.u || 0) + (u.d || 0);
  const p = percent(used, u.transfer_enable || 0);
  return (
    <div className="traffic-cell">
      <div className="row small" style={{ justifyContent: 'space-between' }}>
        <span>{formatBytes(used)}</span>
        <span className="muted">/ {u.transfer_enable ? formatBytes(u.transfer_enable, 0) : '0'}</span>
      </div>
      <Progress value={p} />
    </div>
  );
}
