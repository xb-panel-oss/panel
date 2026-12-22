import { DAY, hm, md, type CampaignConfig, type CouponOption } from './campaignShared';

interface Bar { start: number; end: number; label: string; tip: string; onClick?: () => void; bad?: boolean }

/** 活动排期：主码、各场闪购、音乐在活动时间里各占哪一段，竖线是现在。点闪购直接编辑 */
export function CampaignTimeline({ d, coupons, now, badFlashes, onFlash }: { d: CampaignConfig; coupons: CouponOption[]; now: number; badFlashes: Set<number>; onFlash: (i: number) => void }) {
  const { start_at: s, end_at: e } = d;
  if (!s || e <= s) return <div className="cpt-empty">填好开始和结束时间后，这里显示主码、闪购和音乐的排期。</div>;
  const pct = (t: number) => ((Math.min(e, Math.max(s, t)) - s) / (e - s)) * 100;
  const tip = (a: number, b: number) => `${md(a)} ${hm(a)} 到 ${md(b)} ${hm(b)}`;

  const mc = coupons.find((c) => c.id === d.main.coupon_id);
  // 时间重叠的闪购排到下一行，不互相盖住
  const flashRows: Bar[][] = [];
  d.flashes.map((f, i): Bar => ({ start: f.start_at, end: f.end_at, label: f.title.split(/[·\s]/)[0] || `第 ${i + 1} 场`, tip: `${f.title || `第 ${i + 1} 场`}，${tip(f.start_at, f.end_at)}`, onClick: () => onFlash(i), bad: badFlashes.has(i) }))
    .sort((a, b) => a.start - b.start)
    .forEach((b) => {
      const row = flashRows.find((r) => r[r.length - 1].end <= b.start);
      if (row) row.push(b); else flashRows.push([b]);
    });
  const lanes: Array<{ key: string; name: string; rows: Bar[][] }> = [];
  if (mc) lanes.push({ key: 'main', name: '主码', rows: [[{ start: mc.started_at, end: mc.ended_at, label: mc.code, tip: `主码 ${mc.code}，${tip(mc.started_at, mc.ended_at)}` }]] });
  if (flashRows.length) lanes.push({ key: 'flash', name: '闪购', rows: flashRows });
  if (d.music && (d.theme === 'winter' || d.music_url)) {
    const a = d.music_start_at || s;
    const b = d.music_end_at || e;
    lanes.push({ key: 'music', name: '音乐', rows: [[{ start: a, end: b, label: '音乐', tip: `音乐，${tip(a, b)}` }]] });
  }

  // 刻度落在每天零点，最多 7 格左右
  const days = Math.max(1, Math.round((e - s) / DAY));
  const step = Math.max(1, Math.ceil(days / 7));
  const ticks: number[] = [];
  const first = new Date(s * 1000);
  first.setHours(0, 0, 0, 0);
  for (let k = 0; ; k += step) {
    const t = new Date(first);
    t.setDate(first.getDate() + k);
    const ts = t.getTime() / 1000;
    if (ts >= e) break;
    if (ts >= s) ticks.push(ts);
  }

  return (
    <div className="cpt">
      {lanes.map((l) => (
        <div key={l.key} className={`cpt-lane is-${l.key}`}>
          <span className="cpt-name">{l.name}</span>
          <div className="cpt-rows">
            {l.rows.map((row, ri) => (
              <div key={ri} className="cpt-track">
                {row.filter((b) => b.end > s && b.start < e && b.end > b.start).map((b, i) => {
                  const style = { left: `${pct(b.start)}%`, width: `${pct(b.end) - pct(b.start)}%` };
                  return b.onClick
                    ? <button key={i} type="button" className={`cpt-bar${b.bad ? ' is-bad' : ''}`} style={style} title={b.tip} aria-label={`编辑 ${b.tip}`} onClick={b.onClick}><span>{b.label}</span></button>
                    : <span key={i} className="cpt-bar" style={style} title={b.tip}><span>{b.label}</span></span>;
                })}
              </div>
            ))}
          </div>
        </div>
      ))}
      <div className="cpt-axis" aria-hidden="true">
        {ticks.map((t) => <span key={t} className={pct(t) > 88 ? 'is-end' : undefined} style={{ left: `${pct(t)}%` }}>{md(t)}</span>)}
      </div>
      {now > s && now < e && <div className="cpt-over" aria-hidden="true"><i style={{ left: `${pct(now)}%` }}><b>现在</b></i></div>}
    </div>
  );
}
