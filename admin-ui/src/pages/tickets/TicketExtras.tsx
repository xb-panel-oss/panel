import { useState } from 'react';
import { ArrowDown, ArrowUp, Plus, Trash2, Zap } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatDate } from '../../lib/format';
import { getSettings } from '../../lib/api';
import type { Ticket, TicketConfig, User } from '../../lib/types';
import { Button, Card, Empty, Field, Input, Menu, Segmented, Spinner, Textarea } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { TagInput } from '../../components/TagInput';

interface TicketStats {
  days: number;
  overdue_hours: number;
  created: number;
  closed: number;
  waiting: number;
  overdue: number;
  responded: number;
  avg_first_response: number | null;
  median_first_response: number | null;
  within_target: number;
  by_category: Array<{ category: string; count: number }>;
  by_admin: Array<{ admin_id: number; email: string; replies: number; tickets: number }>;
}

/** 秒数 → 「2 小时 5 分」这种 */
export function formatWait(sec: number | null | undefined): string {
  if (sec == null) return '-';
  if (sec < 60) return '不到 1 分钟';
  const m = Math.round(sec / 60);
  if (m < 60) return `${m} 分钟`;
  const h = Math.floor(m / 60);
  if (h < 48) return m % 60 ? `${h} 小时 ${m % 60} 分` : `${h} 小时`;
  return `${Math.floor(h / 24)} 天 ${h % 24} 小时`;
}

/** 待回复且最后一条消息超过 N 小时 */
export function overdueSeconds(t: Ticket, hours: number): number {
  if (t.status !== 0 || t.reply_status !== 0) return 0;
  const waited = Math.floor(Date.now() / 1000) - t.updated_at;
  return waited > hours * 3600 ? waited : 0;
}

/** 快捷回复里的变量 */
export const QUICK_VARS: Array<[string, string]> = [
  ['{email}', '用户邮箱'],
  ['{plan}', '套餐名'],
  ['{expired_at}', '到期时间'],
  ['{site}', '站点名称'],
];

export function fillVars(text: string, user: User | null | undefined, planName: string): string {
  return text
    .split('{email}').join(user?.email ?? '')
    .split('{plan}').join(planName)
    .split('{expired_at}').join(user?.expired_at ? formatDate(user.expired_at, false) : '长期有效')
    .split('{site}').join(getSettings().title ?? '');
}

export function QuickReplyMenu({ config, onPick }: { config: TicketConfig | null; onPick: (content: string) => void }) {
  const items = config?.quick_replies ?? [];
  return (
    <Menu
      align="start"
      label="快捷回复"
      triggerClassName="btn btn-ghost btn-sm"
      trigger={<><Zap size={14} />快捷回复</>}
      items={items.length ? items.map((q) => ({ label: q.title, onClick: () => onPick(q.content) })) : [{ label: '还没有快捷回复，在「工单设置」里添加', disabled: true }]}
    />
  );
}

export function TicketStatsModal({ onClose }: { onClose: () => void }) {
  const [days, setDays] = useState(30);
  const { data, loading } = useAsync((signal) => api.get<{ data: TicketStats }>('/ticket/stats', { params: { days }, signal }).then((r) => r.data), [days]);
  const maxCat = Math.max(1, ...(data?.by_category.map((c) => c.count) ?? [1]));
  return (
    <Modal open title="工单统计" subtitle="首次响应时间 = 用户提交工单到管理员第一次回复" onClose={onClose} width={760}>
      <div className="row" style={{ marginBottom: 14 }}>
        <Segmented size="sm" value={days} onChange={setDays} options={[{ value: 7, label: '近 7 天' }, { value: 30, label: '近 30 天' }, { value: 90, label: '近 90 天' }]} />
      </div>
      {!data ? (loading ? <Spinner /> : <Empty title="加载失败" />) : (
        <div className="stack" style={{ gap: 16 }}>
          <div className="kpi-strip ticket-kpis">
            <div className="kpi-mini"><span>新工单</span><b>{data.created}</b><small className="kpi-mini-sub">已关闭 {data.closed}</small></div>
            <div className="kpi-mini"><span>平均首响</span><b>{formatWait(data.avg_first_response)}</b><small className="kpi-mini-sub">中位数 {formatWait(data.median_first_response)}</small></div>
            <div className="kpi-mini"><span>{data.overdue_hours} 小时内首响</span><b>{data.responded ? Math.round((data.within_target / data.responded) * 100) : 0}%</b><small className="kpi-mini-sub">{data.within_target} / {data.responded} 个已回复工单</small></div>
            <div className="kpi-mini"><span>当前待回复</span><b>{data.waiting}</b><small className={`kpi-mini-sub${data.overdue ? ' text-danger' : ''}`}>{data.overdue ? `${data.overdue} 个已超时` : '没有超时'}</small></div>
          </div>
          <div className="ticket-stats-grid">
            <Card title="按分类">
              {data.by_category.length === 0 ? <Empty title="这段时间没有新工单" /> : (
                <ul className="bar-list">
                  {data.by_category.map((c) => (
                    <li key={c.category}>
                      <span className="ellipsis">{c.category}</span>
                      <span className="bar-track"><span className="bar-fill" style={{ width: `${(c.count / maxCat) * 100}%` }} /></span>
                      <b className="num">{c.count}</b>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
            <Card title="按管理员">
              {data.by_admin.length === 0 ? <Empty title="这段时间没有回复" /> : (
                <table className="mini-table">
                  <thead><tr><th>管理员</th><th className="num">回复</th><th className="num">工单</th></tr></thead>
                  <tbody>{data.by_admin.map((a) => <tr key={a.admin_id}><td className="ellipsis">{a.email}</td><td className="num">{a.replies}</td><td className="num">{a.tickets}</td></tr>)}</tbody>
                </table>
              )}
            </Card>
          </div>
        </div>
      )}
    </Modal>
  );
}

export function TicketSettingsModal({ config, onClose, onSaved }: { config: TicketConfig; onClose: () => void; onSaved: (c: TicketConfig) => void }) {
  const fb = useFeedback();
  const [categories, setCategories] = useState(config.categories);
  const [hours, setHours] = useState(String(config.overdue_hours));
  const [replies, setReplies] = useState(config.quick_replies.length ? config.quick_replies : [{ title: '', content: '' }]);
  const [busy, setBusy] = useState(false);
  const update = (i: number, patch: Partial<{ title: string; content: string }>) => setReplies((r) => r.map((x, j) => (j === i ? { ...x, ...patch } : x)));
  const move = (i: number, d: number) => setReplies((r) => {
    const n = [...r];
    const [x] = n.splice(i, 1);
    n.splice(i + d, 0, x);
    return n;
  });
  const save = async () => {
    setBusy(true);
    try {
      const r = await api.post<{ data: TicketConfig }>('/ticket/config', {
        categories,
        overdue_hours: Number(hours) || 24,
        quick_replies: replies.filter((q) => q.title.trim() && q.content.trim()),
      });
      fb.success('工单设置已保存');
      onSaved(r.data);
      onClose();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal open title="工单设置" onClose={onClose} width={720}
      footer={<><Button onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={save}>保存</Button></>}>
      <div className="stack" style={{ gap: 18 }}>
        <div className="form-grid">
          <Field label="工单分类" hint="回车添加。在对话顶部给工单选分类，列表可按分类筛选，统计里按分类汇总。" full>
            <TagInput value={categories} onChange={setCategories} placeholder="如：无法连接" label="分类" />
          </Field>
          <Field label="超时提醒（小时）" hint="用户最后一条消息超过这个时长还没回复，算超时：列表标红、告警中心提醒、日报里汇总。">
            <Input type="number" min={1} max={168} value={hours} onChange={(e) => setHours(e.target.value)} />
          </Field>
        </div>
        <div>
          <div className="row" style={{ justifyContent: 'space-between', marginBottom: 8 }}>
            <span className="field-label">快捷回复</span>
            <span className="muted small">可用变量：{QUICK_VARS.map(([k, v]) => <code key={k} className="code-chip" title={v}>{k}</code>)}</span>
          </div>
          <div className="stack" style={{ gap: 10 }}>
            {replies.map((q, i) => (
              <div key={i} className="quick-reply-row">
                <div className="stack" style={{ gap: 6, minWidth: 0 }}>
                  <Input value={q.title} onChange={(e) => update(i, { title: e.target.value })} placeholder="标题，如：更新订阅" aria-label={`第 ${i + 1} 条快捷回复标题`} />
                  <Textarea rows={2} value={q.content} onChange={(e) => update(i, { content: e.target.value })} placeholder="回复内容" aria-label={`第 ${i + 1} 条快捷回复内容`} />
                </div>
                <div className="quick-reply-ops">
                  <button type="button" className="icon-btn" aria-label="上移" disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp size={15} /></button>
                  <button type="button" className="icon-btn" aria-label="下移" disabled={i === replies.length - 1} onClick={() => move(i, 1)}><ArrowDown size={15} /></button>
                  <button type="button" className="icon-btn" aria-label="删除" onClick={() => setReplies((r) => r.filter((_, j) => j !== i))}><Trash2 size={15} /></button>
                </div>
              </div>
            ))}
            <Button size="sm" variant="ghost" icon={<Plus size={14} />} onClick={() => setReplies((r) => [...r, { title: '', content: '' }])}>添加一条</Button>
          </div>
        </div>
      </div>
    </Modal>
  );
}
