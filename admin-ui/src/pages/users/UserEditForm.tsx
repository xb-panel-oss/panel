import { useMemo, useState } from 'react';
import { useFeedback } from '../../components/feedback';
import { Button, Field, Input, Select, Switch, Textarea } from '../../components/ui';
import { api } from '../../lib/api';
import { usePlans } from '../../lib/catalog';
import { localInputToTs, tsToLocalInput } from '../../lib/format';
import type { User } from '../../lib/types';
import { useAuth } from '../../lib/auth';

const GB = 1024 ** 3;

// 表单值全部用字符串保存，提交时再换算
interface FormState {
  email: string;
  invite_user_email: string;
  password: string;
  balance: string;
  /** 改余额时的原因，记进余额流水 */
  balance_remark: string;
  commission_balance: string;
  u: string; // GB
  d: string; // GB
  transfer_enable: string; // GB
  expired_at: string; // datetime-local，空为长期有效
  plan_id: string;
  banned: boolean;
  commission_type: string;
  commission_rate: string;
  discount: string;
  speed_limit: string;
  device_limit: string;
  is_admin: boolean;
  is_staff: boolean;
  remarks: string;
}

function toForm(u: User): FormState {
  const gb = (b: number) => (b ? String(Math.round((b / GB) * 1000) / 1000) : '0');
  return {
    email: u.email,
    invite_user_email: u.invite_user?.email ?? '',
    password: '',
    balance: String(u.balance ?? 0),
    balance_remark: '',
    commission_balance: String(u.commission_balance ?? 0),
    u: gb(u.u),
    d: gb(u.d),
    transfer_enable: gb(u.transfer_enable),
    expired_at: tsToLocalInput(u.expired_at),
    plan_id: u.plan_id == null ? '' : String(u.plan_id),
    banned: !!u.banned,
    commission_type: String(u.commission_type ?? 0),
    commission_rate: u.commission_rate == null ? '' : String(u.commission_rate),
    discount: u.discount == null ? '' : String(u.discount),
    speed_limit: u.speed_limit == null ? '' : String(u.speed_limit),
    device_limit: u.device_limit == null ? '' : String(u.device_limit),
    is_admin: !!u.is_admin,
    is_staff: !!u.is_staff,
    remarks: u.remarks ?? '',
  };
}

const intOrNull = (v: string) => (v.trim() === '' ? null : parseInt(v, 10));

/**
 * 生成提交给 user/update 的参数。
 * 与旧后台一致只提交改动过的字段（避免把未改动的流量因换算精度改掉），但有一处刻意不同：
 * 后端在请求里没有 invite_user_email 时会把邀请人清空，旧后台因此每次编辑都会丢失邀请关系；
 * 这里始终带上当前填写的邀请人邮箱。
 */
export function buildUpdatePayload(user: User, init: FormState, f: FormState): Record<string, unknown> {
  const p: Record<string, unknown> = { id: user.id };
  const changed = (k: keyof FormState) => init[k] !== f[k];
  if (changed('email')) p.email = f.email.trim();
  p.invite_user_email = f.invite_user_email.trim() || null;
  if (f.password) p.password = f.password;
  if (changed('balance')) {
    p.balance = Number(f.balance || 0);
    if (f.balance_remark.trim()) p.balance_remark = f.balance_remark.trim();
  }
  if (changed('commission_balance')) p.commission_balance = Number(f.commission_balance || 0);
  if (changed('u')) p.u = Math.round(parseFloat(f.u || '0') * GB);
  if (changed('d')) p.d = Math.round(parseFloat(f.d || '0') * GB);
  if (changed('transfer_enable')) p.transfer_enable = Math.round(parseFloat(f.transfer_enable || '0') * GB);
  if (changed('expired_at')) p.expired_at = localInputToTs(f.expired_at);
  if (changed('plan_id')) p.plan_id = f.plan_id === '' ? null : Number(f.plan_id);
  if (changed('banned')) p.banned = f.banned;
  if (changed('commission_type')) p.commission_type = Number(f.commission_type);
  if (changed('commission_rate')) p.commission_rate = intOrNull(f.commission_rate);
  if (changed('discount')) p.discount = intOrNull(f.discount);
  if (changed('speed_limit')) p.speed_limit = intOrNull(f.speed_limit);
  if (changed('device_limit')) p.device_limit = intOrNull(f.device_limit);
  if (changed('is_admin')) p.is_admin = f.is_admin;
  if (changed('is_staff')) p.is_staff = f.is_staff;
  if (changed('remarks')) p.remarks = f.remarks === '' ? null : f.remarks;
  return p;
}

function endOfToday(): string {
  const d = new Date();
  d.setHours(23, 59, 0, 0);
  return tsToLocalInput(Math.floor(d.getTime() / 1000));
}

function addMonths(fromLocal: string, months: number): string {
  const base = fromLocal ? new Date(fromLocal) : new Date();
  const start = base.getTime() < Date.now() ? new Date() : base;
  start.setMonth(start.getMonth() + months);
  return tsToLocalInput(Math.floor(start.getTime() / 1000));
}

export function UserEditForm({ user, onSaved, onCancel }: { user: User; onSaved: () => void; onCancel: () => void }) {
  const fb = useFeedback();
  const { perm } = useAuth();
  const isSuper = !perm || perm.super;
  const plans = usePlans();
  const init = useMemo(() => toForm(user), [user]);
  const [f, setF] = useState<FormState>(init);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const set = <K extends keyof FormState>(k: K, v: FormState[K]) => setF((x) => ({ ...x, [k]: v }));
  const dirty = (Object.keys(init) as Array<keyof FormState>).some((k) => init[k] !== f[k]);
  const planChanged = init.plan_id !== f.plan_id;

  const save = async () => {
    setError('');
    if (!/^\S+@\S+\.\S+$/.test(f.email.trim())) return setError('邮箱格式不正确');
    if (f.password && f.password.length < 8) return setError('密码至少 8 位');
    for (const [k, label] of [['commission_rate', '推荐返利比例'], ['discount', '专享折扣']] as const) {
      const v = intOrNull(f[k]);
      if (v != null && (v < 0 || v > 100)) return setError(`${label}需在 0–100 之间`);
    }
    const payload = buildUpdatePayload(user, init, f);
    // 后端找不到邀请人邮箱时会静默清空邀请关系，这里先确认邮箱存在
    const inviter = f.invite_user_email.trim();
    if (inviter && inviter !== init.invite_user_email) {
      try {
        const r = await api.post<{ data: User[] }>('/user/fetch', { pageSize: 1, current: 1, filter: [{ id: 'email', value: `eq:${inviter}` }], sort: [] });
        if (!r.data.length) return setError(`邀请人邮箱 ${inviter} 不存在`);
        if (r.data[0].id === user.id) return setError('邀请人不能是自己');
      } catch (e) {
        return setError(e instanceof Error ? e.message : '无法校验邀请人邮箱');
      }
    }
    if (f.is_admin !== init.is_admin) {
      const ok = await fb.confirm({
        title: f.is_admin ? '设为管理员？' : '取消管理员？',
        description: f.is_admin ? '这样设置的是超级管理员，可以修改所有数据。只开放部分功能请到「管理员与权限」里添加。' : '该用户将无法再登录后台。',
        confirmText: '确定',
        danger: f.is_admin,
      });
      if (!ok) return;
    }
    if (f.banned && !init.banned) {
      const ok = await fb.confirm({ title: '封禁该用户？', description: '封禁后用户的所有登录会话会立即失效，节点也不再下发给该用户。', confirmText: '封禁', danger: true });
      if (!ok) return;
    }
    setBusy(true);
    try {
      await api.post('/user/update', payload);
      fb.success('保存成功');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div>
      <div className="form-grid">
        <div className="form-section">账号</div>
        <Field label="邮箱" required>
          <Input value={f.email} onChange={(e) => set('email', e.target.value)} autoComplete="off" />
        </Field>
        <Field label="新密码" hint="不改请留空，至少 8 位">
          <Input type="password" value={f.password} onChange={(e) => set('password', e.target.value)} autoComplete="new-password" placeholder="不修改" />
        </Field>
        <Field label="邀请人邮箱" hint="清空即解除邀请关系">
          <Input value={f.invite_user_email} onChange={(e) => set('invite_user_email', e.target.value)} placeholder="无" autoComplete="off" />
        </Field>
        <Field label="账户状态">
          <Select value={f.banned ? '1' : '0'} onChange={(e) => set('banned', e.target.value === '1')}>
            <option value="0">正常</option>
            <option value="1">封禁</option>
          </Select>
        </Field>

        <div className="form-section">订阅与流量</div>
        <Field label="订阅套餐" hint={planChanged ? '保存后权限组会自动改为该套餐的权限组' : undefined}>
          <Select value={f.plan_id} onChange={(e) => set('plan_id', e.target.value)}>
            <option value="">无</option>
            {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </Select>
        </Field>
        <Field label="到期时间" hint={f.expired_at ? undefined : '当前为长期有效'}>
          <Input type="datetime-local" value={f.expired_at} onChange={(e) => set('expired_at', e.target.value)} />
          <div className="chips" style={{ marginTop: 4 }}>
            <button type="button" className="chip-btn" onClick={() => set('expired_at', addMonths(f.expired_at, 1))}>+1 个月</button>
            <button type="button" className="chip-btn" onClick={() => set('expired_at', addMonths(f.expired_at, 3))}>+3 个月</button>
            <button type="button" className="chip-btn" onClick={() => set('expired_at', addMonths(f.expired_at, 12))}>+1 年</button>
            <button type="button" className="chip-btn" onClick={() => set('expired_at', endOfToday())}>今天结束</button>
            <button type="button" className="chip-btn" onClick={() => set('expired_at', '')}>长期有效</button>
          </div>
        </Field>
        <Field label="总流量">
          <Input type="number" min={0} step="any" value={f.transfer_enable} onChange={(e) => set('transfer_enable', e.target.value)} suffix="GB" />
        </Field>
        <Field label="已用上行 / 下行">
          <div className="row" style={{ gap: 6 }}>
            <Input type="number" min={0} step="any" value={f.u} onChange={(e) => set('u', e.target.value)} suffix="GB" aria-label="已用上行" />
            <Input type="number" min={0} step="any" value={f.d} onChange={(e) => set('d', e.target.value)} suffix="GB" aria-label="已用下行" />
          </div>
        </Field>
        <Field label="设备限制" hint="留空不限制">
          <Input type="number" min={0} value={f.device_limit} onChange={(e) => set('device_limit', e.target.value)} suffix="台" />
        </Field>
        <Field label="限速" hint="留空不限速">
          <Input type="number" min={0} value={f.speed_limit} onChange={(e) => set('speed_limit', e.target.value)} suffix="Mbps" />
        </Field>

        <div className="form-section">财务</div>
        <Field label="余额">
          <Input type="number" step="0.01" value={f.balance} onChange={(e) => set('balance', e.target.value)} suffix="元" />
        </Field>
        {f.balance !== init.balance && (
          <Field label="余额调整原因" hint="选填，会记进余额流水，方便以后对账" full>
            <Input value={f.balance_remark} maxLength={200} placeholder="例如：节点故障补偿、线下充值" onChange={(e) => set('balance_remark', e.target.value)} />
          </Field>
        )}
        <Field label="佣金余额">
          <Input type="number" step="0.01" value={f.commission_balance} onChange={(e) => set('commission_balance', e.target.value)} suffix="元" />
        </Field>
        <Field label="佣金类型">
          <Select value={f.commission_type} onChange={(e) => set('commission_type', e.target.value)}>
            <option value="0">跟随系统设置</option>
            <option value="1">循环返利</option>
            <option value="2">首次返利</option>
          </Select>
        </Field>
        <Field label="推荐返利比例" hint="留空跟随站点设置">
          <Input type="number" min={0} max={100} value={f.commission_rate} onChange={(e) => set('commission_rate', e.target.value)} suffix="%" />
        </Field>
        <Field label="专享折扣比例" hint="留空不享受专享折扣">
          <Input type="number" min={0} max={100} value={f.discount} onChange={(e) => set('discount', e.target.value)} suffix="%" />
        </Field>

        <div className="form-section">权限与备注</div>
        {isSuper ? (
          <div className="row field-full" style={{ gap: 24 }}>
            <Switch checked={f.is_admin} onChange={(v) => set('is_admin', v)} label="管理员" />
            <Switch checked={f.is_staff} onChange={(v) => set('is_staff', v)} label="员工" />
          </div>
        ) : (
          <p className="muted small field-full" style={{ margin: 0 }}>管理员身份只有超级管理员可以修改。</p>
        )}
        <Field label="备注" full>
          <Textarea value={f.remarks} onChange={(e) => set('remarks', e.target.value)} placeholder="仅管理员可见" />
        </Field>
        {error && <div className="form-error field-full" role="alert">{error}</div>}
      </div>
      <div className="row" style={{ justifyContent: 'flex-end', marginTop: 16, position: 'sticky', bottom: -16, background: 'var(--surface)', padding: '12px 0', borderTop: '1px solid var(--border)' }}>
        {dirty && <span className="small muted grow">有未保存的修改</span>}
        <Button variant="ghost" onClick={onCancel}>取消</Button>
        <Button variant="primary" loading={busy} onClick={save} disabled={!dirty}>保存</Button>
      </div>
    </div>
  );
}
