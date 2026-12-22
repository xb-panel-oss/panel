import { useState } from 'react';
import { Gauge } from 'lucide-react';
import { Modal, useFeedback } from '../../components/feedback';
import { Badge, Button, Field, Input, Segmented, Textarea, type Tone } from '../../components/ui';
import { api } from '../../lib/api';
import { formatDate } from '../../lib/format';

export type SpeedSource = 'manual' | 'burst' | 'usage' | 'share';

export interface SpeedRecord {
  id: number;
  user_id: number;
  email: string | null;
  source: SpeedSource;
  source_name: string;
  rule_id: number | null;
  rule_name: string | null;
  speed_limit: number;
  reason: string | null;
  admin_email: string | null;
  started_at: number;
  expires_at: number | null;
  ended_at: number | null;
  end_reason: 'expired' | 'released' | 'cleared' | null;
  active: boolean;
}

export const SOURCE_LABEL: Record<SpeedSource, { label: string; tone: Tone }> = {
  manual: { label: '手动限速', tone: 'accent' },
  burst: { label: '突发高流量', tone: 'warning' },
  usage: { label: '周期用量', tone: 'info' },
  share: { label: '多处同时使用', tone: 'danger' },
};

export const END_REASON: Record<string, string> = {
  expired: '到期结束',
  released: '人工解除',
  cleared: '条件不再满足',
};

export function SourceBadge({ source }: { source: SpeedSource | 'plan' }) {
  if (source === 'plan') return <Badge tone="neutral">套餐上限</Badge>;
  const s = SOURCE_LABEL[source];
  return <Badge tone={s?.tone ?? 'neutral'}>{s?.label ?? source}</Badge>;
}

/** 剩余时间的简短描述 */
export function remainText(expiresAt: number | null): string {
  if (expiresAt == null) return '长期（直到解除）';
  const sec = expiresAt - Math.floor(Date.now() / 1000);
  if (sec <= 0) return '即将结束';
  if (sec < 3600) return `还剩 ${Math.max(1, Math.round(sec / 60))} 分钟`;
  if (sec < 86400 * 2) return `还剩 ${Math.round(sec / 360) / 10} 小时`;
  return `还剩 ${Math.round(sec / 8640) / 10} 天`;
}

export function endText(r: SpeedRecord): string {
  if (r.active) return remainText(r.expires_at);
  return `${END_REASON[r.end_reason ?? 'expired'] ?? '已结束'} · ${formatDate(r.ended_at ?? r.expires_at)}`;
}

const DURATIONS: Array<{ value: string; label: string }> = [
  { value: '1', label: '1 小时' },
  { value: '6', label: '6 小时' },
  { value: '24', label: '1 天' },
  { value: '72', label: '3 天' },
  { value: '168', label: '7 天' },
  { value: '0', label: '长期' },
];

/** 手动限速表单（用户详情和限速规则页共用） */
export function ManualLimitForm({ userId, onDone, compact }: { userId: number | null; onDone: () => void; compact?: boolean }) {
  const fb = useFeedback();
  const [speed, setSpeed] = useState('10');
  const [hours, setHours] = useState('6');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const n = Math.floor(Number(speed));
  const valid = userId != null && n >= 1;

  const submit = async () => {
    if (!valid) return;
    setBusy(true);
    try {
      await api.post('/speed-limit/manual', { user_id: userId, speed_limit: n, hours: Number(hours), reason: reason.trim() || undefined });
      fb.success(`已限速到 ${n} Mbps，节点约 2 分钟内生效`);
      setReason('');
      onDone();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className={compact ? 'sl-manual is-compact' : 'sl-manual'}>
      <div className="form-grid">
        <Field label="限到多少" hint="上下行共用，单位 Mbps">
          <Input type="number" min={1} value={speed} onChange={(e) => setSpeed(e.target.value)} aria-label="限速 Mbps" suffix="Mbps" />
        </Field>
        <Field label="持续多久">
          <Segmented value={hours} onChange={setHours} options={DURATIONS} size="sm" />
        </Field>
        <Field label="原因（只有管理员能看到）" full>
          <Textarea rows={2} value={reason} maxLength={200} onChange={(e) => setReason(e.target.value)} placeholder="例如：晚高峰持续跑满香港入口" />
        </Field>
      </div>
      <div className="sl-manual-foot">
        <span className="muted small">同一用户只保留一条手动限速，新的会替换旧的</span>
        <Button icon={<Gauge size={15} />} loading={busy} disabled={!valid} onClick={submit}>限速</Button>
      </div>
    </div>
  );
}

/** 先按邮箱或 ID 找到用户，再手动限速 */
export function ManualLimitModal({ open, onClose, onDone }: { open: boolean; onClose: () => void; onDone: () => void }) {
  const fb = useFeedback();
  const [q, setQ] = useState('');
  const [user, setUser] = useState<{ id: number; email: string } | null>(null);
  const [finding, setFinding] = useState(false);

  const find = async () => {
    const kw = q.trim();
    if (!kw) return;
    setFinding(true);
    try {
      const filter = /^\d+$/.test(kw) ? [{ id: 'id', value: `eq:${kw}` }] : [{ id: 'email', value: kw }];
      const r = await api.post<{ data: Array<{ id: number; email: string }> }>('/user/fetch', { pageSize: 1, current: 1, filter, sort: [] });
      const u = r.data[0];
      if (!u) fb.error('没找到这个用户');
      setUser(u ? { id: u.id, email: u.email } : null);
    } catch (e) {
      fb.error(e);
    } finally {
      setFinding(false);
    }
  };

  const close = () => { setQ(''); setUser(null); onClose(); };

  return (
    <Modal open={open} onClose={close} title="手动限速" subtitle="对个别跑满带宽的用户临时降速，到期自动恢复" width={600}>
      <Field label="用户" full hint={user ? <>已选择 <b>{user.email}</b>（#{user.id}）</> : '输入邮箱或用户 ID 后按回车'}>
        <div className="row">
          <Input value={q} onChange={(e) => { setQ(e.target.value); setUser(null); }} onKeyDown={(e) => e.key === 'Enter' && find()} placeholder="邮箱或用户 ID" />
          <Button variant="ghost" loading={finding} onClick={find}>查找</Button>
        </div>
      </Field>
      <div style={{ marginTop: 16 }}>
        <ManualLimitForm userId={user?.id ?? null} onDone={() => { onDone(); close(); }} />
      </div>
    </Modal>
  );
}
