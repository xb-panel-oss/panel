import { useEffect, useMemo, useRef, useState } from 'react';
import { Gift, Music, Send, Snowflake } from 'lucide-react';
import { Segmented } from '../../components/ui';
import { PERIODS, discountText, hm, md, type CampaignConfig, type CouponOption, type Flash, type TabKey, type Theme } from './campaignShared';
import { sceneSvg, zodiac } from './campaignScene';

export type PreviewView = 'home' | 'popup' | 'page';

export function Scene({ theme, h, endAt }: { theme: Theme; h: number; endAt: number }) {
  const html = useMemo(() => sceneSvg(theme, h, endAt), [theme, h, endAt]);
  return <span className="cpv-scene" dangerouslySetInnerHTML={{ __html: html }} />;
}

function Countdown({ at, base }: { at: number; base: number | null }) {
  // base 有值时停在那一刻（预览未开始或已结束的活动），否则按当前时间走秒
  const [now, setNow] = useState(() => Date.now() / 1000);
  useEffect(() => {
    if (base != null) return;
    const t = setInterval(() => setNow(Date.now() / 1000), 1000);
    return () => clearInterval(t);
  }, [base]);
  const left = Math.max(0, Math.floor(at - (base ?? now)));
  const p = (n: number) => String(n).padStart(2, '0');
  const days = Math.floor(left / 86400);
  return <span className="cpv-cd-n">{days > 0 && <><b>{days}</b><i>天</i></>}<b>{p(Math.floor((left % 86400) / 3600))}</b><i>:</i><b>{p(Math.floor((left % 3600) / 60))}</b><i>:</i><b>{p(left % 60)}</b></span>;
}

type FlashState = 'upcoming' | 'ongoing' | 'soldout' | 'ended';
const TAG: Record<FlashState, string> = { upcoming: '即将开始', ongoing: '进行中', soldout: '已抢完', ended: '已结束' };

/** 右侧手机预览：首页横幅、打开时弹窗、活动页，跟着没保存的修改实时变 */
export function CampaignPreview({ d, coupons, now, view, onView, focus }: { d: CampaignConfig; coupons: CouponOption[]; now: number; view: PreviewView; onView: (v: PreviewView) => void; focus?: TabKey }) {
  const inWindow = d.start_at > 0 && d.start_at <= now && now < d.end_at;
  const at = inWindow ? now : d.start_at || now;
  const base = inWindow ? null : at;
  const byId = (id: number | null) => coupons.find((c) => c.id === id);
  const spring = d.theme === 'spring';
  const cls = `cpv-scope${spring ? ' is-spring' : ''}`;
  const range = d.start_at && d.end_at ? `${md(d.start_at)} — ${md(d.end_at)}` : '还没填时间';
  const eyebrow = `${spring ? zodiac(d.end_at).text : 'WINTER'} · ${range}`;
  const title = d.title || '活动名称';

  const mc = byId(d.main.coupon_id);
  const main = mc && mc.show && mc.ended_at > at ? mc : null;
  const periods = main ? PERIODS.filter(([k]) => (main.limit_period ?? []).includes(k)).map(([, l]) => l).join('、') : '';
  // 与后端 CampaignService::statusFor 一致：没关联优惠码显示已结束，优惠码停用显示已抢完
  const stateOf = (f: Flash): FlashState => {
    if (at < f.start_at) return 'upcoming';
    const c = byId(f.coupon_id);
    if (at >= f.end_at || !c) return 'ended';
    return c.show ? 'ongoing' : 'soldout';
  };
  const flashes = [...d.flashes].sort((a, b) => a.start_at - b.start_at).map((f) => ({ ...f, state: stateOf(f), coupon: byId(f.coupon_id) }));
  const musicOn = d.music && (!spring || !!d.music_url) && (!d.music_start_at || d.music_start_at <= at) && (!d.music_end_at || d.music_end_at > at);
  const next = flashes.find((f) => f.state === 'upcoming');
  const live = flashes.find((f) => f.state === 'ongoing');
  const cd = next ? { label: `距${next.title.split(/[·\s]/)[0] || '下一场'}开场`, at: next.start_at } : live ? { label: '距本场结束', at: live.end_at } : { label: '距活动结束', at: d.end_at };
  const countdown = <span className="cpv-cd"><span>{cd.label}</span><Countdown at={cd.at} base={base} /></span>;
  const unit = spring ? '拆红包' : '翻牌';
  const chances = PERIODS.filter(([k]) => d.order_chances[k]).map(([k, l]) => `${l} ${d.order_chances[k]} 次`).join('，');

  // 编辑「引流与抽奖」时，活动页自动滚到 Telegram 那一段
  const screen = useRef<HTMLDivElement>(null);
  const tgRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!screen.current) return;
    screen.current.scrollTop = view === 'page' && focus === 'promo' && tgRef.current ? tgRef.current.offsetTop - 12 : 0;
  }, [view, focus]);

  const off = view === 'home' ? !d.home : view === 'popup' ? !d.popup : false;
  return (
    <div className="cpv">
      <Segmented size="sm" value={view} onChange={onView} options={[{ value: 'home', label: '首页横幅' }, { value: 'popup', label: '打开弹窗' }, { value: 'page', label: '活动页' }]} />
      <div className="cpv-phone">
        <div ref={screen} className={`cpv-screen is-${view}${off ? ' is-off' : ''}`}>
          {view === 'home' && (
            <>
              <div className="cpv-h1">仪表盘</div>
              <div className={`${cls} cpv-home`}>
                <Scene theme={d.theme} h={150} endAt={d.end_at} />
                <div className="cpv-body">
                  <span className="cpv-eyebrow">{range}</span>
                  <b>{title}</b>
                  <span className="cpv-sub">{main ? `${periods ? `${periods} ` : ''}${discountText(main)}` : d.subtitle}</span>
                  {countdown}
                </div>
                {musicOn && <span className="cpv-chip is-corner"><Music size={12} /></span>}
              </div>
              <div className="cpv-ghost" /><div className="cpv-ghost is-tall" /><div className="cpv-ghost" />
            </>
          )}
          {view === 'popup' && (
            <div className="cpv-sheet">
              <div className="cpv-sheet-h"><b>{title}</b><span>关闭</span></div>
              <div className={`${cls} cpv-hero is-pop`}>
                <Scene theme={d.theme} h={190} endAt={d.end_at} />
                <div className="cpv-body"><span className="cpv-eyebrow">{eyebrow}</span><h4>{title}</h4>{d.subtitle && <span className="cpv-sub">{d.subtitle}</span>}</div>
              </div>
              <ul>
                {main && <li>{periods || '全部套餐'} {discountText(main)}{d.main.note ? `，${d.main.note.split('·')[0].trim()}` : ''}</li>}
                {flashes.filter((f) => f.state === 'upcoming' || f.state === 'ongoing').slice(0, 2).map((f, i) => <li key={i}>{md(f.start_at)} {hm(f.start_at)} {f.title || '闪购标题'}{f.total ? `，限量 ${f.total} 个` : ''}</li>)}
                {d.tg_enable && d.giftcard_note && <li>礼品卡只在 Telegram 频道掉落</li>}
              </ul>
              <div className="cpv-btn is-primary">查看活动</div>
              {d.tg_enable && <div className="cpv-btn"><Send size={13} />关注 Telegram 频道</div>}
              {musicOn && <div className="cpv-btn"><Music size={13} />{spring ? '来点新春音乐' : '来点圣诞音乐'}</div>}
            </div>
          )}
          {view === 'page' && (
            <div className={`${cls} cpv-page`}>
              <div className="cpv-hero">
                <Scene theme={d.theme} h={240} endAt={d.end_at} />
                <div className="cpv-body">
                  <span className="cpv-eyebrow">{eyebrow}</span><h4>{title}</h4>{d.subtitle && <span className="cpv-sub">{d.subtitle}</span>}
                  <span className="cpv-chips">
                    {musicOn && <span className="cpv-chip"><Music size={11} />{spring ? '新春音乐' : '圣诞音乐'}</span>}
                    {d.snow && <span className="cpv-chip is-on"><Snowflake size={11} />{spring ? '烟花花瓣' : '下雪中'}</span>}
                  </span>
                </div>
                {countdown}
              </div>
              {main && (
                <>
                  <div className="cpv-sec"><span>长周期专享</span><span>{d.main.note}</span></div>
                  <div className="cpv-card cpv-ticket">
                    <div><b className="cpv-big">{discountText(main)}</b><strong>{d.main.title || (periods ? `${periods}通用` : '全部套餐通用')}</strong><small>有效至 {md(main.ended_at)}</small></div>
                    <div><code>{main.code}</code><span className="cpv-pill">去选套餐</span></div>
                  </div>
                </>
              )}
              {flashes.length > 0 && (
                <>
                  <div className="cpv-sec"><span>限时闪购</span><span>{flashes[0].total ? `每场限量 ${flashes[0].total}` : '开场后才显示口令'}</span></div>
                  <div className="cpv-card">
                    {flashes.map((f, i) => (
                      <div key={i} className={`cpv-flash is-${f.state}`}>
                        <div className="cpv-flash-dt"><b>{f.start_at ? md(f.start_at) : '--'}</b><small>{f.start_at ? hm(f.start_at) : ''}</small></div>
                        <div className="cpv-flash-m"><strong>{f.title || '闪购标题'}</strong><small>{f.state === 'ongoing' ? (f.total ? `限量 ${f.total} 个` : '') : f.note}</small>{f.total > 0 && <i />}</div>
                        {f.state === 'ongoing' && f.coupon ? <code>{f.coupon.code}</code> : <span className="cpv-tag">{TAG[f.state]}</span>}
                      </div>
                    ))}
                  </div>
                </>
              )}
              <div ref={tgRef} />
              {d.tg_enable && (
                <>
                  <div className="cpv-sec"><span>Telegram 专属福利</span></div>
                  <div className="cpv-card">
                    {['绑定 Telegram 机器人', '关注频道', '进群领专属码'].map((t, i) => <div key={t} className="cpv-step"><i>{i + 1}</i>{t}</div>)}
                    {d.tg_chances > 0 && <div className="cpv-reward"><span>绑定并关注频道后，领 <b>{d.tg_chances}</b> 次{unit}机会</span><b>领取</b></div>}
                    {d.giftcard_note && <div className="cpv-drop"><Gift size={13} />{d.giftcard_note}</div>}
                  </div>
                </>
              )}
              {chances && <div className="cpv-card cpv-lot"><small>幸运抽奖</small><span>下单送：{chances}</span></div>}
            </div>
          )}
        </div>
        {off && <div className="cpv-off">{view === 'home' ? '首页横幅已关闭，用户看不到' : '打开时弹窗已关闭，用户看不到'}</div>}
      </div>
      <p className="cpv-note">{inWindow ? '按现在的时间预览，包含还没保存的修改。' : '按活动开始那一刻预览，包含还没保存的修改。'}{view === 'page' && '签到、抽奖和充值赠送按各自模块的设置显示。'}</p>
    </div>
  );
}
