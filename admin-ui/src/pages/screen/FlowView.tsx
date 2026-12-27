import { useMemo } from 'react';
import { formatBytes } from '../../lib/format';
import { useSize } from './hooks';
import type { ScreenData, ScreenNode } from './types';

/** 两侧各最多列几项，其余合并成「其他地区」 */
const MAX_LEFT = 9;
const MAX_RIGHT = 9;
/** 只给最粗的几条带子加流动的光点：太多会乱，常亮的大屏也费显卡 */
const MAX_DROPS = 18;
const OTHER = '其他地区';

interface Site { name: string; users: number; traffic: number; online: number; tracked: number; total: number }

/** 品牌 logo 里的四角星 */
function star(r: number): string {
  const c = r * 0.2;
  return `M0,${-r}C${c * 0.7},${-c * 1.6} ${c * 1.6},${-c * 0.7} ${r},0C${c * 1.6},${c * 0.7} ${c * 0.7},${c * 1.6} 0,${r}C${-c * 0.7},${c * 1.6} ${-c * 1.6},${c * 0.7} ${-r},0C${-c * 1.6},${-c * 0.7} ${-c * 0.7},${-c * 1.6} 0,${-r}Z`;
}

/** 前 max 名单独列出，其余归到「其他地区」 */
function topNames(names: string[], max: number): (name: string) => string {
  const top = new Set(names.filter((n) => n !== OTHER).slice(0, max));
  return (n) => (top.has(n) ? n : OTHER);
}

function build(nodes: ScreenNode[], { flows, regions }: ScreenData['sources']) {
  const rank = new Map<string, { users: number; traffic: number }>();
  for (const n of nodes) {
    const k = n.region ?? OTHER;
    const r = rank.get(k) ?? { users: 0, traffic: 0 };
    rank.set(k, { users: r.users + n.users, traffic: r.traffic + n.traffic_today });
  }
  const order = [...rank].sort((a, b) => b[1].users - a[1].users || b[1].traffic - a[1].traffic).map(([k]) => k);
  const to = topNames(order, MAX_RIGHT);
  const siteMap = new Map<string, Site>();
  for (const k of [...order.filter((n) => to(n) !== OTHER), OTHER]) siteMap.set(k, { name: k, users: 0, traffic: 0, online: 0, tracked: 0, total: 0 });
  for (const n of nodes) {
    const s = siteMap.get(to(n.region ?? OTHER))!;
    s.users += n.users;
    s.traffic += n.traffic_today;
    s.total += 1;
    if (n.status !== 'untracked') s.tracked += 1;
    if (n.status === 'online') s.online += 1;
  }
  const sites = [...siteMap.values()].filter((s) => s.total > 0);

  // 已停用的节点地区不在右侧，对应的流向也不画
  const usable = flows.filter((f) => rank.has(f.to));
  const connected = new Set(usable.map((f) => f.from));
  const listed = regions.filter((r) => connected.has(r.name));
  const from = topNames(listed.map((r) => r.name), MAX_LEFT);
  const leftMap = new Map<string, number>();
  for (const r of [...listed.filter((x) => from(x.name) !== OTHER), ...listed.filter((x) => from(x.name) === OTHER)]) {
    leftMap.set(from(r.name), (leftMap.get(from(r.name)) ?? 0) + r.users);
  }
  const link = new Map<string, Map<string, number>>();
  for (const f of usable) {
    const row = link.get(from(f.from)) ?? new Map<string, number>();
    row.set(to(f.to), (row.get(to(f.to)) ?? 0) + f.users);
    link.set(from(f.from), row);
  }
  return { sites, lefts: [...leftMap].map(([name, users]) => ({ name, users })), link };
}

/** 把一列色块竖着排满，高度按人数分，每块至少 min 高 */
function stack(items: Array<{ name: string; value: number }>, top: number, height: number, gap: number, min: number) {
  const total = items.reduce((s, i) => s + i.value, 0);
  const room = Math.max(0, height - gap * (items.length - 1) - min * items.length);
  let y = top;
  return new Map(items.map(({ name, value }) => {
    const h = min + (total ? value / total : 1 / items.length) * room;
    const box = { y, h, value, used: 0 };
    y += h + gap;
    return [name, box];
  }));
}

/** 用户流向：左边是用户来源，右边是节点地区，带子粗细是近 24 小时主要用这个地区的人数 */
export function FlowView({ nodes, sources }: { nodes: ScreenNode[]; sources: ScreenData['sources'] }) {
  const { ref, w, h } = useSize<HTMLDivElement>();
  const { sites, lefts, link } = useMemo(() => build(nodes, sources), [nodes, sources]);

  const u = Math.min(w / 940, h / 640);
  const narrow = w < 600;
  const fs = Math.max(12, 17 * u);
  const small = Math.max(11, 14 * u);
  const edge = narrow ? 8 : 20 * u;
  const bar = Math.max(3, 5 * u);
  const x1 = edge + fs * 6.6;
  const x2 = w - edge - (narrow ? fs * 8.2 : fs * 13);
  const xt = x2 + bar + (narrow ? 8 : 44 * u);
  const top = small * 2.4;
  const room = h - top - 8 * u;

  const rows = lefts.map((l) => ({ name: l.name, value: [...(link.get(l.name)?.values() ?? [])].reduce((a, b) => a + b, 0) }));
  const cols = sites.map((s) => ({ name: s.name, value: lefts.reduce((a, l) => a + (link.get(l.name)?.get(s.name) ?? 0), 0) }));
  const L = stack(rows, top, room, 14 * u, Math.max(14 * u, fs * 0.8));
  const R = stack(cols, top, room, 14 * u, Math.max(40 * u, fs + small + 6));

  const ribbons = lefts.flatMap((l) => sites.flatMap((s) => {
    const v = link.get(l.name)?.get(s.name);
    if (!v) return [];
    const a = L.get(l.name)!;
    const b = R.get(s.name)!;
    const ha = (v / a.value) * a.h;
    const hb = (v / b.value) * b.h;
    const ya = a.y + a.used;
    const yb = b.y + b.used;
    a.used += ha;
    b.used += hb;
    const m = (x1 + x2) / 2;
    return [{
      key: `${l.name} → ${s.name}`,
      v,
      area: `M${x1},${ya}C${m},${ya} ${m},${yb} ${x2},${yb}V${yb + hb}C${m},${yb + hb} ${m},${ya + ha} ${x1},${ya + ha}Z`,
      mid: `M${x1},${ya + ha / 2}C${m},${ya + ha / 2} ${m},${yb + hb / 2} ${x2},${yb + hb / 2}`,
    }];
  }));
  const drops = [...ribbons].sort((a, b) => b.v - a.v).slice(0, MAX_DROPS);

  return (
    <div ref={ref} className="bs-flow">
      {w > 0 && h > 0 && (
        <svg width={w} height={h} role="img" aria-label="近 24 小时用户从哪里连到哪个地区的节点">
          <text x={edge} y={small} fontSize={small} className="bs-flow-head">用户来源{narrow ? '' : '（近 24 小时）'}</text>
          <text x={x2} y={small} fontSize={small} className="bs-flow-head">节点地区{narrow ? '' : '（正在使用）'}</text>
          {ribbons.map((r) => <path key={r.key} d={r.area} className="bs-ribbon"><title>{`${r.key}：${r.v} 人`}</title></path>)}
          {drops.map((r, i) => (
            <path key={r.key} d={r.mid} pathLength={100} className="bs-drop" strokeWidth={Math.max(1.5, 2.4 * u)} style={{ animationDuration: `${4 + (i % 5) * 0.6}s`, animationDelay: `${-i * 0.83}s` }} />
          ))}
          {lefts.length === 0 && (
            <text x={(edge + x2) / 2} y={top + room / 2} textAnchor="middle" fontSize={fs} className="bs-flow-head">近 24 小时没有连接记录</text>
          )}
          {lefts.map((l) => {
            const o = L.get(l.name)!;
            const y = o.y + o.h / 2;
            return (
              <g key={l.name} className="bs-flow-from">
                <rect x={x1 - bar} y={o.y} width={bar} height={o.h} />
                <text x={edge} y={y} dominantBaseline="central" fontSize={fs}>{l.name}</text>
                <text x={x1 - bar - fs * 0.6} y={y} dominantBaseline="central" textAnchor="end" fontSize={fs} className="bs-flow-num">{l.users}</text>
              </g>
            );
          })}
          {sites.map((s) => {
            const o = R.get(s.name)!;
            const y = o.y + o.h / 2;
            const down = s.tracked > 0 && s.online === 0;
            const part = !down && s.online < s.tracked;
            const traffic = formatBytes(s.traffic, 1);
            return (
              <g key={s.name} className={`bs-flow-to ${down ? 'is-down' : part ? 'is-part' : s.tracked === 0 ? 'is-unknown' : ''}`}>
                <rect x={x2} y={o.y} width={bar} height={o.h} />
                {!narrow && <path d={star(13 * u)} transform={`translate(${x2 + bar + 22 * u},${y})`} />}
                <text x={xt} y={y - small * 0.68} dominantBaseline="central" fontSize={fs * (narrow ? 1 : 1.12)}>{s.name} <tspan className="bs-flow-num">{s.users} 人</tspan></text>
                <text x={xt} y={y + fs * 0.75} dominantBaseline="central" fontSize={small} className="bs-flow-note">
                  {down ? '全部离线' : part ? `${s.tracked - s.online} 个节点离线` : s.tracked === 0 ? '没有心跳' : narrow ? `今日 ${traffic}` : `${s.total} 个节点，今日 ${traffic}`}
                </text>
              </g>
            );
          })}
        </svg>
      )}
    </div>
  );
}
