import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { Clock, ExternalLink, RefreshCw, Search, Users } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatBytes, formatDate, formatRelative } from '../../lib/format';
import { DataTable, type Column } from '../../components/DataTable';
import { Badge, Button, Card, Empty, Input, Select, Spinner } from '../../components/ui';
import { Drawer } from '../../components/feedback';
import type { ServerNode } from '../../lib/types';

interface NodeUse { id: number; name: string; type?: string | null; last_at?: number; today?: number; d3?: number; d7?: number; hours?: number }

export interface OnlineUser {
  id: number;
  email: string;
  plan: string | null;
  expired_at: number | null;
  banned: boolean;
  devices: number;
  used: number;
  transfer_enable: number;
  last_at: number;
  nodes_now: NodeUse[];
  nodes_7d: NodeUse[];
  today: number;
  d3: number;
  d7: number;
  hours: number[];
  first_today: number | null;
}

export interface OnlineList {
  users: OnlineUser[];
  total: number;
  truncated: boolean;
  tracked_since: number | null;
  window: number;
}

interface UserDetail {
  user: { id: number; email: string; plan: string | null; expired_at: number | null; devices: number; last_at: number } | null;
  days: Array<{ date: string; total: number; hours: number[] }>;
  nodes: Array<NodeUse & { today: number; d3: number; d7: number; last_at: number; hours: number }>;
  tracked_since: number | null;
}

/** 把 24 小时流量归纳成「常用时段」：取不低于峰值 25% 的小时，相邻的合并，按流量从大到小最多列 2 段 */
export function activePeriods(hours: number[]): string {
  const max = Math.max(0, ...hours);
  if (!max) return '';
  const on = hours.map((v) => v >= max * 0.25);
  const ranges: Array<{ s: number; e: number; sum: number }> = [];
  for (let h = 0; h < 24; h++) {
    if (!on[h]) continue;
    const last = ranges[ranges.length - 1];
    if (last && last.e === h - 1) {
      last.e = h;
      last.sum += hours[h];
    } else ranges.push({ s: h, e: h, sum: hours[h] });
  }
  // 23 点和 0 点相连（跨午夜）
  if (ranges.length > 1 && ranges[0].s === 0 && ranges[ranges.length - 1].e === 23) {
    const first = ranges.shift()!;
    const last = ranges[ranges.length - 1];
    last.e = first.e + 24;
    last.sum += first.sum;
  }
  return ranges
    .sort((a, b) => b.sum - a.sum)
    .slice(0, 2)
    .map((r) => `${r.s}–${(r.e + 1) % 24 || 24} 点`)
    .join('、');
}

function HourStrip({ hours }: { hours: number[] }) {
  const max = Math.max(0, ...hours);
  return (
    <div className="hour-strip" aria-hidden>
      {hours.map((v, h) => (
        <i key={h} title={`${h}:00–${h + 1}:00 · ${formatBytes(v, 1)}`} style={{ ['--p' as string]: max ? `${Math.round(10 + (v / max) * 90)}%` : '0%' }} className={v ? 'has' : undefined} />
      ))}
    </div>
  );
}

function trackedNote(since: number | null) {
  if (!since) return '按节点和时段的统计从这次更新上线后开始记录，现在还没有数据；总流量不受影响。';
  if (Date.now() / 1000 - since < 7 * 86400) return `按节点和时段的统计从 ${formatDate(since)} 开始记录，不满 7 天；总流量不受影响。`;
  return null;
}

export function OnlineUsersPanel({ nodes, nodeId, onNodeChange, list, loading, reload }: {
  nodes: ServerNode[];
  nodeId: string;
  onNodeChange: (v: string) => void;
  list: OnlineList | null;
  loading: boolean;
  reload: () => void;
}) {
  const [q, setQ] = useState('');
  const [viewing, setViewing] = useState<OnlineUser | null>(null);

  // 每分钟自动刷新一次
  useEffect(() => {
    const t = window.setInterval(reload, 60_000);
    return () => window.clearInterval(t);
  }, [reload]);

  const rows = useMemo(() => {
    const kw = q.trim().toLowerCase();
    const users = list?.users ?? [];
    return kw ? users.filter((u) => u.email.toLowerCase().includes(kw) || String(u.id) === kw) : users;
  }, [list, q]);

  const columns: Column<OnlineUser>[] = [
    {
      key: 'user',
      title: '用户',
      primary: true,
      render: (u) => (
        <div className="stack" style={{ gap: 3, minWidth: 0 }}>
          <span className="cell-main ellipsis" style={{ maxWidth: 240 }}>{u.email}</span>
          <span className="cell-sub">#{u.id}{u.plan ? ` · ${u.plan}` : ' · 无套餐'}{u.devices ? ` · ${u.devices} 台设备` : ''}{u.banned ? ' · 已封禁' : ''}</span>
        </div>
      ),
    },
    {
      key: 'nodes',
      title: '正在使用',
      render: (u) => (u.nodes_now.length ? (
        <div className="price-tags">
          {u.nodes_now.map((n) => <span className="price-tag" key={n.id} title={`最后上报 ${formatRelative(n.last_at)}`}>{n.name}</span>)}
        </div>
      ) : <span className="muted small">暂无节点记录</span>),
    },
    { key: 'today', title: '今天', align: 'right', render: (u) => <span className="num nowrap">{formatBytes(u.today, 1)}</span> },
    { key: 'd3', title: '近 3 天', align: 'right', render: (u) => <span className="num nowrap">{formatBytes(u.d3, 1)}</span> },
    { key: 'd7', title: '近 7 天', align: 'right', render: (u) => <span className="num nowrap">{formatBytes(u.d7, 1)}</span> },
    {
      key: 'hours',
      title: '使用时段（近 7 天）',
      width: 190,
      render: (u) => {
        const label = activePeriods(u.hours);
        return (
          <div className="stack" style={{ gap: 4 }}>
            <HourStrip hours={u.hours} />
            <span className="cell-sub nowrap">{label ? `常用 ${label}` : '暂无时段数据'}{u.first_today ? ` · 今天 ${formatDate(u.first_today).slice(11)} 起` : ''}</span>
          </div>
        );
      },
    },
    { key: 'last', title: '最后活跃', align: 'right', hideOnMobile: true, render: (u) => <span className="muted small nowrap">{formatRelative(u.last_at)}</span> },
  ];

  const note = trackedNote(list?.tracked_since ?? null);

  return (
    <Card padded={false}>
      <div className="toolbar">
        <div className="search">
          <Search size={15} />
          <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="邮箱或用户 ID" />
        </div>
        <Select value={nodeId} onChange={(e) => onNodeChange(e.target.value)} aria-label="节点" style={{ width: 180 }}>
          <option value="">全部节点</option>
          {nodes.map((n) => <option key={n.id} value={n.id}>{n.name}</option>)}
        </Select>
        <Button size="sm" variant="ghost" icon={<RefreshCw size={14} />} onClick={reload} loading={loading}>刷新</Button>
        <span className="toolbar-spacer" />
        <span className="muted small">最近 {Math.round((list?.window ?? 600) / 60)} 分钟有流量算在线 · {rows.length} 人</span>
      </div>
      {note && <div className="online-note"><Clock size={14} />{note}</div>}
      {list?.truncated && <div className="online-note">在线人数较多，只显示最近活跃的 {list.users.length} 人。</div>}
      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(u) => u.id}
        loading={loading && !list}
        onRowClick={setViewing}
        empty={<Empty title={q || nodeId ? '没有符合条件的在线用户' : '当前没有在线用户'} description="节点上报流量后，用户会出现在这里" icon={<Users size={22} />} />}
      />
      {viewing && <OnlineUserDrawer user={viewing} onClose={() => setViewing(null)} />}
    </Card>
  );
}

function OnlineUserDrawer({ user, onClose }: { user: OnlineUser; onClose: () => void }) {
  const { data, loading } = useAsync(
    (signal) => api.get<{ data: UserDetail }>('/server/online/user', { params: { user_id: user.id }, signal }).then((r) => r.data),
    [user.id],
  );
  const days = data?.days ?? [];
  const max = Math.max(0, ...days.flatMap((d) => d.hours));
  const sum = (key: 'today' | 'd3' | 'd7') => user[key];
  const note = trackedNote(data?.tracked_since ?? null);
  const allHours = Array.from({ length: 24 }, (_, h) => days.reduce((s, d) => s + d.hours[h], 0));
  const label = activePeriods(allHours);

  return (
    <Drawer open title={user.email} subtitle={`#${user.id}${user.plan ? ` · ${user.plan}` : ''} · 最后活跃 ${formatRelative(user.last_at)}`} onClose={onClose} width={720}>
      <div className="kpi-strip online-kpis">
        <div className="kpi-mini"><span>今天</span><b>{formatBytes(sum('today'), 1)}</b></div>
        <div className="kpi-mini"><span>近 3 天</span><b>{formatBytes(sum('d3'), 1)}</b></div>
        <div className="kpi-mini"><span>近 7 天</span><b>{formatBytes(sum('d7'), 1)}</b></div>
      </div>
      {loading && !data ? <Spinner /> : (
        <>
          <div className="section-title">使用时段<span className="muted small">{label ? ` · 常用 ${label}` : ''}</span></div>
          {note && <div className="online-note is-inline"><Clock size={14} />{note}</div>}
          <div className="hm-wrap">
            <div className="hm">
              <span />
              {Array.from({ length: 24 }, (_, h) => <span key={h} className="hm-h">{h % 3 === 0 ? <span className={h % 6 ? 'hm-h3' : undefined}>{h}</span> : ''}</span>)}
              <span className="hm-h hm-total">合计</span>
              {days.map((d) => (
                <FragmentRow key={d.date} date={d.date} hours={d.hours} total={d.total} max={max} />
              ))}
            </div>
          </div>
          <div className="hm-legend muted small">颜色越深这一小时用得越多（按节点上报的计费流量，按面板时区）</div>

          <div className="section-title">使用的节点（近 7 天）</div>
          {data?.nodes.length ? (
            <div className="hm-wrap">
              <table className="mini-table">
                <thead>
                  <tr><th>节点</th><th className="ta-right">今天</th><th className="ta-right">近 3 天</th><th className="ta-right">近 7 天</th><th className="ta-right">最后使用</th></tr>
                </thead>
                <tbody>
                  {data.nodes.map((n) => {
                    const isNow = user.nodes_now.some((x) => x.id === n.id);
                    return (
                      <tr key={n.id}>
                        <td><span className="row nowrap" style={{ gap: 6 }}>{n.name}{isNow && <Badge tone="success" dot>在用</Badge>}</span></td>
                        <td className="ta-right num nowrap">{formatBytes(n.today, 1)}</td>
                        <td className="ta-right num nowrap">{formatBytes(n.d3, 1)}</td>
                        <td className="ta-right num nowrap">{formatBytes(n.d7, 1)}</td>
                        <td className="ta-right muted small nowrap">{formatRelative(n.last_at)}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          ) : <Empty title="还没有按节点的记录" />}
          <div style={{ marginTop: 16 }}>
            <Link to={`/users?q=${user.id}`} className="row small" style={{ gap: 4 }}><ExternalLink size={14} />在用户管理里查看</Link>
          </div>
        </>
      )}
    </Drawer>
  );
}

function FragmentRow({ date, hours, total, max }: { date: string; hours: number[]; total: number; max: number }) {
  const d = new Date(`${date}T00:00:00`);
  const week = '日一二三四五六'[d.getDay()];
  return (
    <>
      <span className="hm-day">{date.slice(5)}<span className="hm-week"> 周{week}</span></span>
      {hours.map((v, h) => (
        <i key={h} className={v ? 'has' : undefined} title={`${date} ${h}:00–${h + 1}:00 · ${formatBytes(v, 1)}`}
          style={{ ['--p' as string]: max && v ? `${Math.round(12 + (v / max) * 88)}%` : '0%' }} />
      ))}
      <span className="hm-total num">{formatBytes(total, 1)}</span>
    </>
  );
}
