import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { AlarmClock, ArrowLeft, ChartColumn, CheckCircle2, MessageSquare, Receipt, RefreshCw, Search, Send, Settings2, ShieldCheck, Ticket as TicketIcon, User as UserIcon } from 'lucide-react';
import { api, type Paged } from '../../lib/api';
import { useAsync, useDebounced } from '../../lib/hooks';
import { usePlans } from '../../lib/catalog';
import { formatBytes, formatDate, formatRelative, formatYuan } from '../../lib/format';
import { TICKET_LEVEL, type Filter, type Ticket, type TicketConfig } from '../../lib/types';
import { Avatar, Badge, Button, Card, Empty, Input, KV, PageHeader, Segmented, Select, Spinner, Textarea } from '../../components/ui';
import { QuickReplyMenu, TicketSettingsModal, TicketStatsModal, fillVars, formatWait, overdueSeconds } from './TicketExtras';
import { useFeedback } from '../../components/feedback';
import { Pagination } from '../../components/DataTable';
import { isTouchDevice } from '../../lib/overlay';

type View = 'waiting' | 'overdue' | 'open' | 'closed' | 'all';

function statusBadge(t: Ticket) {
  if (t.status === 1) return <Badge tone="neutral">已关闭</Badge>;
  if (t.reply_status === 0) return <Badge tone="warning" dot>待回复</Badge>;
  return <Badge tone="success" dot>已回复</Badge>;
}

function levelBadge(level: Ticket['level']) {
  const l = TICKET_LEVEL[Number(level)];
  if (!l) return null;
  return <Badge tone={l.tone}>{l.label}优先</Badge>;
}

function Conversation({ id, config, onBack, onChanged }: { id: number; config: TicketConfig | null; onBack: () => void; onChanged: () => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const { data: ticket, loading, reload } = useAsync((signal) => api.get<{ data: Ticket }>('/ticket/fetch', { params: { id }, signal }).then((r) => r.data), [id]);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const scroller = useRef<HTMLDivElement>(null);
  const count = ticket?.messages?.length ?? 0;

  // 与旧后台一致：打开时每 5 秒刷新一次对话，及时看到用户的新消息（页面在后台时暂停）
  useEffect(() => {
    const t = setInterval(() => {
      if (document.visibilityState === 'visible') reload();
    }, 5000);
    return () => clearInterval(t);
  }, [reload]);

  useEffect(() => {
    const el = scroller.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [count, id]);

  const send = async () => {
    const msg = text.trim();
    if (!msg || sending) return;
    setSending(true);
    try {
      await api.post('/ticket/reply', { id, message: msg });
      setText('');
      reload();
      onChanged();
    } catch (e) {
      fb.error(e);
    } finally {
      setSending(false);
    }
  };

  const touch = useMemo(() => isTouchDevice(), []);
  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    // 回车发送，Shift+回车换行；输入法选词时的回车不算。手机键盘没有 Shift，回车只换行，点按钮发送
    if (touch) return;
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      send();
    }
  };

  const close = async () => {
    const ok = await fb.confirm({ title: '关闭这个工单？', description: '关闭后会移到「已关闭」，之后仍然可以继续回复。', confirmText: '关闭工单' });
    if (!ok) return;
    try {
      await api.post('/ticket/close', { id });
      fb.success('工单已关闭');
      reload();
      onChanged();
    } catch (e) {
      fb.error(e);
    }
  };

  const setCategory = async (category: string) => {
    try {
      await api.post('/ticket/category', { id, category });
      reload();
      onChanged();
    } catch (e) {
      fb.error(e);
    }
  };

  const pickQuick = (content: string) => {
    const filled = fillVars(content, ticket?.user, planNameOf(ticket?.user?.plan_id));
    setText((t) => (t.trim() ? `${t.replace(/\s+$/, '')}\n${filled}` : filled));
  };
  const planNameOf = (pid: number | null | undefined) => (pid ? plans.find((p) => p.id === pid)?.name ?? `#${pid}` : '无套餐');

  if (!ticket) return <Card className="ticket-thread">{loading ? <Spinner /> : <Empty title="工单不存在" />}</Card>;
  const u = ticket.user;
  const planName = planNameOf(u?.plan_id);
  const categories = config?.categories ?? [];

  return (
    <Card padded={false} className="ticket-thread">
      <div className="ticket-thread-head">
        <button className="icon-btn ticket-back" aria-label="返回工单列表" onClick={onBack}><ArrowLeft size={18} /></button>
        <div className="stack grow" style={{ gap: 4, minWidth: 0 }}>
          <div className="row wrap" style={{ gap: 8 }}>
            <h2 className="ticket-subject">{ticket.subject}</h2>
            {statusBadge(ticket)}
            {levelBadge(ticket.level)}
          </div>
          <span className="cell-sub">#{ticket.id} · 创建于 {formatDate(ticket.created_at)} · 最后更新 {formatRelative(ticket.updated_at)}{ticket.first_reply_at ? ` · 首次回复用时 ${formatWait(ticket.first_reply_at - ticket.created_at)}` : ''}</span>
        </div>
        {(categories.length > 0 || ticket.category) && (
          <Select className="ticket-category" value={ticket.category ?? ''} onChange={(e) => setCategory(e.target.value)} aria-label="工单分类">
            <option value="">未分类</option>
            {[...new Set([...categories, ...(ticket.category ? [ticket.category] : [])])].map((c) => <option key={c} value={c}>{c}</option>)}
          </Select>
        )}
        <Button size="sm" variant="ghost" icon={<RefreshCw size={14} />} onClick={reload} aria-label="刷新对话" />
        {ticket.status !== 1 && <Button size="sm" icon={<CheckCircle2 size={14} />} onClick={close}>关闭工单</Button>}
      </div>
      <div className="ticket-body">
        <div className="ticket-messages" ref={scroller}>
          {count === 0 && <Empty title="暂无消息" icon={<MessageSquare size={22} />} />}
          {ticket.messages?.map((m) => (
            <div key={m.id} className={`bubble-row ${m.is_from_admin ? 'from-admin' : 'from-user'}`}>
              {!m.is_from_admin && <Avatar text={u?.email ?? 'U'} size={28} />}
              <div className="bubble-wrap">
                <div className="bubble">{m.message}</div>
                <span className="bubble-meta">{m.is_from_admin ? (m.admin_email ?? '管理员') : '用户'} · {formatDate(m.created_at)}</span>
              </div>
              {m.is_from_admin && <span className="bubble-admin" aria-hidden="true"><ShieldCheck size={15} /></span>}
            </div>
          ))}
        </div>
        {u && (
          <aside className="ticket-user">
            <div className="row" style={{ gap: 10 }}>
              <Avatar text={u.email} size={36} />
              <div className="stack" style={{ gap: 2, minWidth: 0 }}>
                <span className="cell-main ellipsis">{u.email}</span>
                <span className="cell-sub">用户 #{u.id}</span>
              </div>
            </div>
            <KV items={[
              ['套餐', <span className="plan-chip">{planName}</span>],
              ['到期', u.expired_at ? formatDate(u.expired_at, false) : '长期有效'],
              ['流量', `${formatBytes((u.u ?? 0) + (u.d ?? 0))} / ${formatBytes(u.transfer_enable)}`],
              ['余额', formatYuan(u.balance)],
              ['状态', u.banned ? <Badge tone="danger">已封禁</Badge> : <Badge tone="success">正常</Badge>],
              ticket.user_ticket_count && ticket.user_ticket_count > 1 ? ['工单', `共 ${ticket.user_ticket_count} 个`] : null,
            ]} />
            <div className="stack" style={{ gap: 6 }}>
              <Link className="btn btn-secondary btn-sm" to={`/users?q=${encodeURIComponent(u.email)}`}><UserIcon size={14} />查看用户</Link>
              <Link className="btn btn-ghost btn-sm" to={`/orders?user_id=${u.id}`}><Receipt size={14} />查看订单</Link>
            </div>
          </aside>
        )}
      </div>
      <div className="ticket-composer">
        <div className="ticket-composer-tools">
          <QuickReplyMenu config={config} onPick={pickQuick} />
          {ticket.status === 1 && <span className="muted small">工单已关闭，仍可继续回复，新消息会追加到这个工单。</span>}
        </div>
        <div className="row" style={{ gap: 10, alignItems: 'flex-end' }}>
          <Textarea aria-label="回复内容" className="grow" rows={2} value={text} onChange={(e) => setText(e.target.value)} onKeyDown={onKey} placeholder={touch ? '输入回复内容' : '输入回复内容，回车发送，Shift + 回车换行'} disabled={sending} />
          <Button variant="primary" icon={<Send size={15} />} loading={sending} disabled={!text.trim()} onClick={send}>发送</Button>
        </div>
      </div>
    </Card>
  );
}

export default function TicketsPage() {
  const [sp, setSp] = useSearchParams();
  const id = Number(sp.get('id')) || null;
  const [view, setView] = useState<View>(() => (['waiting', 'overdue', 'open', 'closed', 'all'].includes(sp.get('view') ?? '') ? (sp.get('view') as View) : 'waiting'));
  const [search, setSearch] = useState('');
  const q = useDebounced(search);
  const [page, setPage] = useState(1);
  const [category, setCategory] = useState('');
  const [modal, setModal] = useState<'stats' | 'settings' | null>(null);
  const pageSize = 20;
  const cfg = useAsync((signal) => api.get<{ data: TicketConfig }>('/ticket/config', { signal }).then((r) => r.data), []);
  // 老后端没有这个接口时按没有分类/快捷回复处理
  const config = cfg.data && Array.isArray(cfg.data.categories) && Array.isArray(cfg.data.quick_replies) ? cfg.data : null;
  const hours = config?.overdue_hours ?? 24;

  const query = useMemo(() => {
    const filter: Filter[] = [];
    if (view === 'waiting') filter.push({ id: 'status', value: [0] }, { id: 'reply_status', value: [0] });
    if (view === 'open') filter.push({ id: 'status', value: [0] });
    if (view === 'closed') filter.push({ id: 'status', value: [1] });
    const kw = q.trim();
    // 带 @ 的按用户邮箱精确查，否则按主题模糊查
    if (kw && !kw.includes('@')) filter.push({ id: 'subject', value: kw });
    return { pageSize, current: page, filter, sort: [], ...(kw.includes('@') ? { email: kw } : {}), ...(view === 'overdue' ? { overdue: 1 } : {}), ...(category ? { category } : {}) };
  }, [view, q, page, category]);

  const { data, loading, reload } = useAsync((signal) => api.post<Paged<Ticket>>('/ticket/fetch', query, { signal }), [JSON.stringify(query)]);
  const waiting = useAsync((signal) => api.post<Paged<Ticket>>('/ticket/fetch', { pageSize: 1, current: 1, filter: [{ id: 'status', value: [0] }, { id: 'reply_status', value: [0] }] }, { signal }).then((r) => r.total), []);
  const overdue = useAsync((signal) => api.post<Paged<Ticket>>('/ticket/fetch', { pageSize: 1, current: 1, overdue: 1 }, { signal }).then((r) => r.total), [hours]);
  const rows = data?.data ?? [];

  const open = (tid: number | null) => {
    const next = new URLSearchParams(sp);
    if (tid) next.set('id', String(tid));
    else next.delete('id');
    setSp(next, { replace: !tid });
  };

  const refreshAll = () => {
    reload();
    waiting.reload();
    overdue.reload();
  };

  return (
    <>
      {/* 手机上打开对话时收起页头，把空间留给对话 */}
      <div className={id ? 'ticket-page-head has-thread' : 'ticket-page-head'}>
        <PageHeader title="工单管理" description="回复用户的工单。待回复的工单排在最前，用户有新消息时会自动刷新。"
          actions={<>
            <Button icon={<ChartColumn size={15} />} onClick={() => setModal('stats')}>统计</Button>
            <Button icon={<Settings2 size={15} />} onClick={() => setModal('settings')} disabled={!config}>工单设置</Button>
          </>} />
      </div>
      <div className={`ticket-layout${id ? ' has-thread' : ''}`}>
        <Card padded={false} className="ticket-list-card">
          <div className="ticket-list-tools">
            <Segmented size="sm" value={view} onChange={(v) => { setView(v); setPage(1); }} options={[
              { value: 'waiting', label: <>待回复{waiting.data ? <span className="count-pill">{waiting.data}</span> : null}</> },
              { value: 'overdue', label: <>超时{overdue.data ? <span className="count-pill is-danger">{overdue.data}</span> : null}</> },
              { value: 'open', label: '处理中' },
              { value: 'closed', label: '已关闭' },
              { value: 'all', label: '全部' },
            ]} />
            <div className="ticket-search-row">
            <div className="search">
              <Search size={15} />
              <Input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="搜索主题或完整邮箱" />
            </div>
            {(config?.categories.length ?? 0) > 0 && (
              <Select className="ticket-cat-filter" value={category} onChange={(e) => { setCategory(e.target.value); setPage(1); }} aria-label="按分类筛选">
                <option value="">全部分类</option>
                {config!.categories.map((c) => <option key={c} value={c}>{c}</option>)}
                <option value="__none__">未分类</option>
              </Select>
            )}
            </div>
          </div>
          {loading && !data ? <Spinner /> : rows.length === 0 ? (
            <Empty title={q || category ? '没有匹配的工单' : view === 'waiting' ? '没有待回复的工单' : view === 'overdue' ? '没有超时的工单' : '暂无工单'} description={view === 'waiting' && !q ? '所有工单都处理完了' : undefined} icon={<TicketIcon size={22} />} />
          ) : (
            <ul className="ticket-list">
              {rows.map((t) => (
                <li key={t.id}>
                  <button type="button" className={`ticket-item${t.id === id ? ' is-active' : ''}${t.status === 0 && t.reply_status === 0 ? ' is-waiting' : ''}`} onClick={() => open(t.id)}>
                    <Avatar text={t.user?.email ?? String(t.user_id)} size={32} />
                    <span className="stack grow" style={{ gap: 3, minWidth: 0 }}>
                      <span className="row" style={{ gap: 6 }}>
                        <span className="ticket-item-subject ellipsis">{t.subject}</span>
                        {t.category && <span className="ticket-cat">{t.category}</span>}
                        <span className="toolbar-spacer" />
                        <span className="cell-sub nowrap">{formatRelative(t.updated_at)}</span>
                      </span>
                      <span className="row" style={{ gap: 6 }}>
                        <span className="cell-sub ellipsis">{t.user?.email ?? `#${t.user_id}`}</span>
                        <span className="toolbar-spacer" />
                        {levelBadge(t.level)}
                        {/* 超时的待回复工单直接显示已等待多久 */}
                        {overdueSeconds(t, hours) > 0 ? <span className="ticket-overdue" title={`待回复，已超过 ${hours} 小时`}><AlarmClock size={12} />{formatWait(overdueSeconds(t, hours))}</span> : statusBadge(t)}
                      </span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
          {(data?.total ?? 0) > pageSize && <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} pageSizes={[pageSize]} onChange={(p) => setPage(p)} />}
        </Card>
        {id ? (
          <Conversation key={id} id={id} config={config} onBack={() => open(null)} onChanged={refreshAll} />
        ) : (
          <Card className="ticket-thread ticket-placeholder">
            <Empty title="选择一个工单查看对话" description="左侧列表点开任意工单" icon={<MessageSquare size={22} />} />
          </Card>
        )}
      </div>
      {modal === 'stats' && <TicketStatsModal onClose={() => setModal(null)} />}
      {modal === 'settings' && config && <TicketSettingsModal config={config} onClose={() => setModal(null)} onSaved={(c) => { cfg.setData(c); refreshAll(); }} />}
    </>
  );
}
