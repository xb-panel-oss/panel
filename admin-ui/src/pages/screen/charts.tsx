import { useState } from 'react';
import { smoothPath } from '../../components/LineChart';
import { useSize } from './hooks';

/** 坐标轴上限取整到 1/2/3/5/8 × 10ⁿ（base 为 1024 进位时先换到对应单位再取整） */
function niceMax(v: number, bytes: boolean): number {
  if (v <= 0) return bytes ? 1024 ** 3 : 4;
  const unit = bytes ? Math.pow(1024, Math.floor(Math.log(v) / Math.log(1024))) : 1;
  const x = v / unit;
  const exp = Math.pow(10, Math.floor(Math.log10(x)));
  const n = [1, 2, 3, 5, 8, 10].find((m) => x <= m * exp) ?? 10;
  return Math.max(n * exp * unit, bytes ? 1 : 4);
}

/** 今天（实线面积）对比昨天（灰线）的 24 小时曲线。正在进行的这个小时数据不全，不画进曲线，只在提示里显示 */
export function DayCompare({ today, yesterday, format, bytes = false, label }: {
  today: Array<number | null>;
  yesterday: Array<number | null>;
  format: (v: number) => string;
  bytes?: boolean;
  label: string;
}) {
  const { ref, w, h } = useSize<HTMLDivElement>();
  const [hover, setHover] = useState<number | null>(null);
  const fs = Math.max(11, h * 0.085);
  const pad = { t: fs * 0.9, b: fs * 1.9, l: 0, r: 0 };
  const max = niceMax(Math.max(0, ...today.map((v) => v ?? 0), ...yesterday.map((v) => v ?? 0)), bytes);
  const x = (i: number) => pad.l + (i / 23) * (w - pad.l - pad.r);
  const y = (v: number) => pad.t + (1 - v / max) * (h - pad.t - pad.b);
  const pts = (vs: Array<number | null>) => vs.flatMap((v, i) => (v === null ? [] : [[x(i), y(v)] as [number, number]]));
  const current = today.filter((v) => v !== null).length - 1;
  const solid = pts(today.slice(0, Math.max(0, current)));
  const last = solid.length - 1;
  const solidPath = smoothPath(solid);
  const ready = w > 0 && h > 0;

  return (
    <div
      ref={ref}
      className="bs-plot"
      role="img"
      aria-label={`${label}，今天与昨天每小时对比`}
      onPointerMove={(e) => {
        const r = e.currentTarget.getBoundingClientRect();
        setHover(Math.max(0, Math.min(23, Math.round(((e.clientX - r.left) / r.width) * 23))));
      }}
      onPointerLeave={() => setHover(null)}
    >
      {ready && (
        <svg width={w} height={h}>
          {[0.5, 1].map((p) => (
            <g key={p}>
              <line x1={0} x2={w} y1={y(max * p)} y2={y(max * p)} className="bs-grid" />
              <text x={0} y={y(max * p) - fs * 0.35} fontSize={fs} className="bs-tick">{format(max * p)}</text>
            </g>
          ))}
          <line x1={0} x2={w} y1={y(0)} y2={y(0)} className="bs-axis" />
          {[0, 6, 12, 18, 23].map((i) => (
            <text key={i} x={x(i)} y={h - fs * 0.35} fontSize={fs} textAnchor={i === 0 ? 'start' : i === 23 ? 'end' : 'middle'} className="bs-tick">{i}:00</text>
          ))}
          <path d={smoothPath(pts(yesterday))} className="bs-line-prev" />
          {solid.length > 1 && <path d={`${solidPath} L${solid[solid.length - 1][0]},${y(0)} L${solid[0][0]},${y(0)} Z`} className="bs-area" />}
          <path d={solidPath} className="bs-line" />
          {last >= 0 && hover === null && <circle cx={solid[last][0]} cy={solid[last][1]} r={fs * 0.32} className="bs-end" />}
          {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={pad.t} y2={y(0)} className="bs-cross" />}
          {hover !== null && today[hover] != null && <circle cx={x(hover)} cy={y(today[hover]!)} r={fs * 0.35} className="bs-end" />}
        </svg>
      )}
      {hover !== null && (
        <div className="bs-tip" style={{ left: x(hover), transform: `translateX(${hover > 12 ? 'calc(-100% - 12px)' : '12px'})` }}>
          <b>{hover}:00–{hover + 1}:00{hover === current ? '（进行中）' : ''}</b>
          <span><i className="bs-key" />今天 {today[hover] == null ? '还没到' : format(today[hover]!)}</span>
          <span><i className="bs-key is-prev" />昨天 {format(yesterday[hover] ?? 0)}</span>
        </div>
      )}
    </div>
  );
}

/** 近 30 天每日收入柱状图，今天高亮 */
export function DailyBars({ rows, format }: { rows: Array<{ date: string; amount: number }>; format: (v: number) => string }) {
  const [hover, setHover] = useState<number | null>(null);
  const max = Math.max(1, ...rows.map((r) => r.amount));
  const short = (d: string) => `${Number(d.slice(5, 7))}/${Number(d.slice(8))}`;
  const shown = hover === null ? null : rows[hover];
  return (
    <div className="bs-bars-wrap">
      <div className="bs-bars" role="img" aria-label="近 30 天每日收入" onPointerLeave={() => setHover(null)}>
        {rows.map((r, i) => (
          <div key={r.date} className={`bs-bar${i === rows.length - 1 ? ' is-today' : ''}${hover === i ? ' is-hover' : ''}`} onPointerEnter={() => setHover(i)}>
            <i style={{ height: `${(r.amount / max) * 100}%` }} />
          </div>
        ))}
      </div>
      <div className="bs-bars-axis">
        {shown ? <span>{short(shown.date)} 收入 {format(shown.amount)}</span> : <><span>{rows.length ? short(rows[0].date) : ''}</span><span>今天</span></>}
      </div>
    </div>
  );
}
