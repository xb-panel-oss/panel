import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft, CircleAlert, CircleCheck, Eye, EyeOff, Info, Maximize, Minimize, TriangleAlert } from 'lucide-react';
import { getSettings } from '../../lib/api';
import { formatBytes } from '../../lib/format';
import { usePersistentState } from '../../lib/hooks';
import { Button, Empty, Spinner } from '../../components/ui';
import { DailyBars, DayCompare } from './charts';
import { useFullscreen, useIdle, useScreenData, useSize, useTween, useWakeLock } from './hooks';
import { FlowView } from './FlowView';
import type { AlertItem, FeedItem, ScreenData, ScreenNode } from './types';
import './screen.css';

const pad = (n: number) => String(n).padStart(2, '0');
const MASK = '¥ •••';

function money(cents: number, digits = 2): string {
  return `¥${(cents / 100).toLocaleString('zh-CN', { minimumFractionDigits: digits, maximumFractionDigits: digits })}`;
}

/** 按服务器时区拆时间，看屏的人在别的时区时「今天」也不会错 */
function serverParts(ms: number, offset: number) {
  const d = new Date(ms + offset * 1000);
  return {
    date: `${d.getUTCFullYear()}年${d.getUTCMonth() + 1}月${d.getUTCDate()}日`,
    md: `${d.getUTCMonth() + 1}/${d.getUTCDate()}`,
    week: '周' + '日一二三四五六'[d.getUTCDay()],
    hm: `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`,
    s: pad(d.getUTCSeconds()),
  };
}

function ago(seconds: number): string {
  if (seconds < 60) return '刚刚';
  if (seconds < 3600) return `${Math.floor(seconds / 60)} 分钟前`;
  if (seconds < 86400) return `${Math.floor(seconds / 3600)} 小时前`;
  return `${Math.floor(seconds / 86400)} 天前`;
}

function Num({ value, format = (v) => Math.round(v).toLocaleString('zh-CN') }: { value: number; format?: (v: number) => string }) {
  return <>{format(useTween(value))}</>;
}

/** 和上一期同一时刻比 */
function Delta({ now, before, label }: { now: number; before: number; label: string }) {
  if (before <= 0) return <span className="bs-delta">{label}没有收入</span>;
  const p = Math.round(((now - before) / before) * 100);
  return (
    <span className={`bs-delta ${p > 0 ? 'is-up' : p < 0 ? 'is-down' : ''}`}>
      比{label}<b>{p === 0 ? '持平' : `${p > 0 ? '+' : '−'}${Math.abs(p)}%`}</b>
    </span>
  );
}

function Section({ title, extra, className, children }: { title: string; extra?: ReactNode; className?: string; children: ReactNode }) {
  return (
    <section className={`bs-section ${className ?? ''}`}>
      <h2>{title}{extra != null && <span>{extra}</span>}</h2>
      {children}
    </section>
  );
}

function Clock({ skew, offset }: { skew: { current: number }; offset: number }) {
  const [ms, setMs] = useState(() => Date.now());
  useEffect(() => {
    const t = window.setInterval(() => setMs(Date.now()), 1000);
    return () => window.clearInterval(t);
  }, []);
  const p = serverParts(ms + skew.current, offset);
  return (
    <div className="bs-clock">
      <span>{p.date} {p.week}</span>
      <b>{p.hm}<i>:{p.s}</i></b>
    </div>
  );
}

function StatusLine({ d, failed }: { d: ScreenData; failed: boolean }) {
  if (failed) {
    return <div className="bs-status is-danger" role="status"><CircleAlert />连不上服务器，画面停在 {serverParts(d.now * 1000, d.utc_offset).hm}，正在重试</div>;
  }
  const urgent = d.alerts.filter((a) => a.level === 'danger').length;
  const warn = d.alerts.filter((a) => a.level === 'warning').length;
  if (urgent) return <div className="bs-status is-danger" role="status"><CircleAlert />{urgent} 项异常需要马上处理</div>;
  if (warn) return <div className="bs-status is-warning" role="status"><TriangleAlert />{warn} 项需要关注</div>;
  return <div className="bs-status is-ok" role="status"><CircleCheck />系统运行正常</div>;
}

function Feed({ d, hideMoney }: { d: ScreenData; hideMoney: boolean }) {
  const { ref, h } = useSize<HTMLDivElement>();
  const row = Math.max(36, 48 * unit());
  const count = h ? Math.max(3, Math.floor(h / row)) : 5;
  const today = serverParts(d.now * 1000, d.utc_offset).md;
  const time = (f: FeedItem) => {
    const p = serverParts(f.at * 1000, d.utc_offset);
    return p.md === today ? p.hm : p.md;
  };
  return (
    <div ref={ref} className="bs-fill">
      {d.feed.length === 0 ? <p className="bs-none">还没有付款或注册记录</p> : (
        <ul className="bs-feed">
          {d.feed.slice(0, count).map((f) => (
            <li key={f.key} style={{ height: h ? Math.min(h / count, row * 1.3) : undefined }} className={d.now - f.at < 600 ? 'is-new' : undefined}>
              <time>{time(f)}</time>
              <div><b>{f.title}</b><span>{f.user}</span></div>
              {f.amount !== null && <em>{hideMoney ? MASK : money(f.amount)}</em>}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/** 当前 1 个设计单位等于多少像素，和 screen.css 里的 --u 一致 */
function unit(): number {
  return window.innerWidth <= 1000 ? 1 : Math.min(window.innerWidth / 1920, window.innerHeight / 1080);
}

const STATUS_TEXT = { online: '在线', offline: '离线', untracked: '没有心跳' } as const;

function NodeList({ nodes }: { nodes: ScreenNode[] }) {
  const { ref, h } = useSize<HTMLDivElement>();
  const narrow = window.innerWidth <= 1000;
  const per = narrow ? nodes.length || 1 : Math.max(3, Math.floor(h / Math.max(24, 34 * unit())));
  const rank = { offline: 0, online: 1, untracked: 2 };
  const sorted = useMemo(
    () => [...nodes].sort((a, b) => rank[a.status] - rank[b.status] || b.users - a.users || b.traffic_today - a.traffic_today),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [nodes],
  );
  const pages = Math.max(1, Math.ceil(sorted.length / per));
  // 节点少时把行距拉开，填满这一栏
  const rowH = narrow || !h || pages > 1 ? undefined : Math.min(h / Math.max(1, sorted.length), 46 * unit());
  const [page, setPage] = useState(0);
  // 一屏放不下时每 10 秒翻一页
  useEffect(() => {
    if (pages < 2) return;
    const t = window.setInterval(() => setPage((p) => p + 1), 10_000);
    return () => window.clearInterval(t);
  }, [pages]);
  const cur = page % pages;
  const tracked = nodes.filter((n) => n.status !== 'untracked');
  const online = tracked.filter((n) => n.status === 'online').length;

  return (
    <Section
      title="节点"
      className="is-grow"
      extra={<>{online}/{tracked.length} 在线{pages > 1 && <i className="bs-page">第 {cur + 1}/{pages} 页</i>}</>}
    >
      <div className="bs-node bs-node-head" aria-hidden="true"><span>名称</span><span>近 24 小时</span><span>在用</span><span>今日流量</span></div>
      <div ref={ref} className="bs-fill">
        {nodes.length === 0 ? <p className="bs-none">还没有启用的节点</p> : (
          <ul key={cur} className="bs-nodes">
            {sorted.slice(cur * per, cur * per + per).map((n) => (
              <li key={n.id} style={{ height: rowH }} className={`bs-node is-${n.status}`} title={`${n.name}：${STATUS_TEXT[n.status]}`}>
                <span className="bs-node-name">
                  <i className="bs-dot" />
                  <span>{n.name}</span>
                  {n.status !== 'online' && <small>{STATUS_TEXT[n.status]}</small>}
                </span>
                <span className="bs-uptime" aria-label="近 24 小时在线情况">
                  {n.uptime_24h.map((v, i) => <i key={i} className={v === null ? 'is-na' : v >= 0.99 ? '' : v > 0 ? 'is-part' : 'is-off'} />)}
                </span>
                <span className="bs-r">{n.users}</span>
                <span className="bs-r">{formatBytes(n.traffic_today, 1)}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    </Section>
  );
}

function SystemRow({ tone, name, value }: { tone: 'ok' | 'warning' | 'danger' | 'muted'; name: string; value: string }) {
  const icon = tone === 'ok' ? <CircleCheck /> : tone === 'danger' ? <CircleAlert /> : tone === 'warning' ? <TriangleAlert /> : <Info />;
  return <li className={`is-${tone}`}>{icon}<span>{name}</span><b>{value}</b></li>;
}

function SystemStatus({ d }: { d: ScreenData }) {
  const { schedule, horizon, mail, backup } = d.system;
  const failRate = mail.total ? mail.failed / mail.total : 0;
  return (
    <Section title="系统">
      <ul className="bs-system">
        <SystemRow tone={schedule.running ? 'ok' : 'danger'} name="定时任务" value={schedule.running ? '运行中' : schedule.last_at ? `停在 ${ago(d.now - schedule.last_at)}` : '没有运行'} />
        {horizon ? (
          <>
            <SystemRow tone={horizon.running ? 'ok' : 'danger'} name="队列" value={horizon.running ? `每分钟 ${horizon.jobs_per_minute} 个任务` : '没有运行'} />
            <SystemRow tone={horizon.failed ? 'warning' : 'ok'} name="失败任务" value={horizon.failed ? `${horizon.failed} 个` : '无'} />
          </>
        ) : <SystemRow tone="danger" name="队列" value="无法获取" />}
        <SystemRow tone={mail.failed ? (failRate >= 0.5 ? 'danger' : 'warning') : mail.total ? 'ok' : 'muted'} name="邮件（24 小时）" value={mail.failed ? `${mail.total} 封，失败 ${mail.failed}` : `${mail.total} 封`} />
        <SystemRow
          tone={backup.ok === false ? 'danger' : backup.last_at ? 'ok' : 'muted'}
          name="数据库备份"
          value={backup.ok === false ? '上次失败' : backup.last_at ? ago(d.now - backup.last_at) : backup.enable ? '还没有备份' : '未开启'}
        />
      </ul>
    </Section>
  );
}

function Machines({ d }: { d: ScreenData }) {
  if (!d.machines.length) return null;
  const cell = (v: number | null) => <span className={`bs-r ${v !== null && v >= 90 ? 'is-hot' : v !== null && v >= 75 ? 'is-warm' : ''}`}>{v === null ? '—' : `${Math.round(v)}%`}</span>;
  const top = [...d.machines].sort((a, b) => Math.max(b.cpu ?? 0, b.mem ?? 0, b.disk ?? 0) - Math.max(a.cpu ?? 0, a.mem ?? 0, a.disk ?? 0)).slice(0, 4);
  return (
    <Section title="服务器负载" extra={d.machines.length > top.length ? `最高的 ${top.length} 台` : undefined}>
      <div className="bs-machine bs-node-head" aria-hidden="true"><span>名称</span><span>CPU</span><span>内存</span><span>硬盘</span></div>
      <ul className="bs-nodes">
        {top.map((m) => (
          <li key={m.id} className="bs-machine"><span className="bs-node-name"><i className={`bs-dot ${m.online ? '' : 'is-off'}`} /><span>{m.name}</span></span>{cell(m.cpu)}{cell(m.mem)}{cell(m.disk)}</li>
        ))}
      </ul>
    </Section>
  );
}

function Alerts({ alerts }: { alerts: AlertItem[] }) {
  const shown = alerts.slice(0, 4);
  return (
    <Section title="待处理" extra={alerts.length ? `${alerts.length} 项` : undefined}>
      {alerts.length === 0 ? <p className="bs-none"><CircleCheck />没有需要处理的事项</p> : (
        <ul className="bs-alerts">
          {shown.map((a) => {
            const body = <>{a.level === 'danger' ? <CircleAlert /> : a.level === 'warning' ? <TriangleAlert /> : <Info />}<span>{a.title}</span></>;
            return <li key={a.key} className={`is-${a.level}`} title={a.detail}>{a.link ? <Link to={a.link}>{body}</Link> : <div>{body}</div>}</li>;
          })}
          {alerts.length > shown.length && <li className="bs-more"><Link to="/alerts">还有 {alerts.length - shown.length} 项</Link></li>}
        </ul>
      )}
    </Section>
  );
}

export default function ScreenPage() {
  const { data: d, failed, skew, reload } = useScreenData();
  const fs = useFullscreen();
  const idle = useIdle(fs.active);
  const [hideMoney, setHideMoney] = usePersistentState('XBOARD_SCREEN_HIDE_MONEY', false);
  useWakeLock();
  const { title, logo } = getSettings();

  useEffect(() => {
    const before = document.title;
    document.title = `数据大屏 · ${title}`;
    return () => { document.title = before; };
  }, [title]);

  if (!d) {
    return (
      <div className="bs is-empty">
        {failed ? <Empty title="大屏数据加载失败" description="请检查网络或服务器状态" action={<Button onClick={reload}>重试</Button>} /> : <Spinner />}
      </div>
    );
  }

  const k = d.kpi;
  const yen = (v: number) => (hideMoney ? MASK : money(v));
  const tracked = d.nodes.filter((n) => n.status !== 'untracked');
  const onlineNodes = tracked.filter((n) => n.status === 'online').length;
  const m = d.members;
  const topPlans = m.plans.slice(0, 4);
  const restPlans = m.plans.slice(4).reduce((s, p) => s + p.count, 0);
  const planRows = restPlans ? [...topPlans, { id: 0, name: '其他套餐', count: restPlans }] : topPlans;
  const planMax = Math.max(1, ...planRows.map((p) => p.count));
  const series = (rows: ScreenData['hourly']['today'], key: 'traffic' | 'users') => rows.map((r) => (r ? r[key] : null));

  return (
    <div className={`bs${idle ? ' is-idle' : ''}`}>
      <header className="bs-head">
        <div className="bs-brand">{logo && <img src={logo} alt="" />}<h1>{title} 数据大屏</h1></div>
        <StatusLine d={d} failed={failed} />
        <div className="bs-tools">
          <button type="button" onClick={() => setHideMoney(!hideMoney)} aria-pressed={hideMoney}>{hideMoney ? <Eye /> : <EyeOff />}{hideMoney ? '显示金额' : '隐藏金额'}</button>
          {fs.supported && <button type="button" onClick={fs.toggle}>{fs.active ? <Minimize /> : <Maximize />}{fs.active ? '退出全屏' : '全屏'}</button>}
          <Link to="/"><ArrowLeft />返回后台</Link>
        </div>
        <Clock skew={skew} offset={d.utc_offset} />
      </header>

      <div className="bs-body">
        <div className="bs-col">
          <Section title="今日收入">
            <div className="bs-hero">{hideMoney ? MASK : <Num value={k.today_income} format={(v) => money(Math.round(v))} />}</div>
            <div className="bs-line-row">
              <Delta now={k.today_income} before={k.yesterday_same_income} label="昨天此时" />
              <span>付款 <b>{k.today_orders}</b> 笔</span>
              <span>注册 <b>{k.today_registers}</b> 人</span>
            </div>
          </Section>
          <Section title="本月收入">
            <div className="bs-second">
              <b>{hideMoney ? MASK : <Num value={k.month_income} format={(v) => money(Math.round(v))} />}</b>
              <Delta now={k.month_income} before={k.last_month_same_income} label="上月同期" />
            </div>
            <DailyBars rows={d.income_daily} format={yen} />
          </Section>
          <Section title="在订付费用户" extra={m.expiring_7d ? `7 天内到期 ${m.expiring_7d} 人` : undefined}>
            <div className="bs-second">
              <b><Num value={m.total} />{m.limit !== null && <small> / {m.limit}</small>}</b>
              <span className="bs-delta">累计注册 {m.registered.toLocaleString('zh-CN')}</span>
            </div>
            <ul className="bs-plans">
              {planRows.map((p) => (
                <li key={p.id}><span title={p.name}>{p.name}</span><i><i style={{ width: `${(p.count / planMax) * 100}%` }} /></i><b>{p.count}</b></li>
              ))}
            </ul>
          </Section>
          <Section title="最新动态" className="is-grow"><Feed d={d} hideMoney={hideMoney} /></Section>
        </div>

        <div className="bs-center">
          <dl className="bs-kpis">
            <div><dt>在线用户</dt><dd><Num value={k.online_users} /></dd></div>
            <div><dt>在线设备</dt><dd>{k.online_devices === null ? <small>节点未上报</small> : <Num value={k.online_devices} />}</dd></div>
            <div><dt>今日流量</dt><dd><Num value={k.today_traffic} format={(v) => formatBytes(v, 1)} /></dd></div>
            <div><dt>本月流量</dt><dd><Num value={k.month_traffic} format={(v) => formatBytes(v, 1)} /></dd></div>
            <div className={onlineNodes < tracked.length ? 'is-danger' : undefined}><dt>在线节点</dt><dd>{onlineNodes}<small> / {tracked.length}</small></dd></div>
          </dl>
          <div className="bs-flow-wrap">
            <FlowView nodes={d.nodes} sources={d.sources} />
          </div>
          <div className="bs-charts">
            <Section title="每小时流量" extra={<><i className="bs-key" />今天<i className="bs-key is-prev" />昨天</>}>
              <DayCompare label="每小时流量" today={series(d.hourly.today, 'traffic')} yesterday={series(d.hourly.yesterday, 'traffic')} format={(v) => formatBytes(v, 0)} bytes />
            </Section>
            <Section title="每小时使用人数" extra={<><i className="bs-key" />今天<i className="bs-key is-prev" />昨天</>}>
              <DayCompare label="每小时使用人数" today={series(d.hourly.today, 'users')} yesterday={series(d.hourly.yesterday, 'users')} format={(v) => `${Math.round(v)} 人`} />
            </Section>
          </div>
        </div>

        <div className="bs-col">
          <Alerts alerts={d.alerts} />
          <SystemStatus d={d} />
          <Machines d={d} />
          <NodeList nodes={d.nodes} />
        </div>
      </div>
    </div>
  );
}
