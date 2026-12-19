import { useState } from 'react';
import { Wand2 } from 'lucide-react';
import { Drawer, useFeedback } from '../../components/feedback';
import { Button, Checkbox, Field, Input, Select, Textarea } from '../../components/ui';
import { api } from '../../lib/api';
import { useGroups } from '../../lib/catalog';
import { RESET_METHODS, type Plan } from '../../lib/types';
import { TagInput } from '../../components/TagInput';

/** 价格周期：新版键（套餐 prices 里的键）、名称、月数、自动填充时的默认折扣（与旧后台一致） */
export const PRICE_PERIODS: Array<{ key: string; label: string; months: number; discount: number }> = [
  { key: 'monthly', label: '月付', months: 1, discount: 1 },
  { key: 'quarterly', label: '季付', months: 3, discount: 0.95 },
  { key: 'half_yearly', label: '半年付', months: 6, discount: 0.9 },
  { key: 'yearly', label: '年付', months: 12, discount: 0.85 },
  { key: 'two_yearly', label: '两年付', months: 24, discount: 0.8 },
  { key: 'three_yearly', label: '三年付', months: 36, discount: 0.75 },
  { key: 'onetime', label: '流量包', months: 1, discount: 1 },
  { key: 'reset_traffic', label: '重置包', months: 1, discount: 1 },
];

const TEMPLATE = (transfer: string, speed: string, devices: string, reset: string) =>
  `## 套餐详情\n\n- 流量：${transfer} GB\n- 速度限制：${speed} Mbps\n- 同时在线设备：${devices} 台\n\n## 服务说明\n\n1. 流量${reset}重置\n2. 支持多平台使用\n3. 7×24小时技术支持`;

/** 套餐线路类型存成这个标签，用户端订阅商店据此分开普通/精品线路 */
export const PREMIUM_TAG = '精品线路';
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));
const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));

interface Props {
  plan: Plan | null;
  onClose: () => void;
  onSaved: () => void;
}

/**
 * 新增 / 编辑套餐，提交 plan/save。字段与旧后台表单一致：
 * id、name、group_id、tags、content、transfer_enable（GB）、prices（元，空表示不售卖该周期）、
 * speed_limit、capacity_limit、device_limit、reset_traffic_method、force_update。
 */
export function PlanForm({ plan, onClose, onSaved }: Props) {
  const fb = useFeedback();
  const groups = useGroups();
  const [name, setName] = useState(plan?.name ?? '');
  const [groupId, setGroupId] = useState(str(plan?.group_id));
  const [transfer, setTransfer] = useState(str(plan?.transfer_enable));
  const [speed, setSpeed] = useState(str(plan?.speed_limit));
  const [devices, setDevices] = useState(str(plan?.device_limit));
  const [capacity, setCapacity] = useState(str(plan?.capacity_limit));
  const [reset, setReset] = useState(plan?.reset_traffic_method == null ? '' : String(plan.reset_traffic_method));
  const [tags, setTags] = useState<string[]>((plan?.tags ?? []).filter((t) => t !== PREMIUM_TAG));
  const [line, setLine] = useState<'normal' | 'premium'>((plan?.tags ?? []).includes(PREMIUM_TAG) ? 'premium' : 'normal');
  const [content, setContent] = useState(plan?.content ?? '');
  const [prices, setPrices] = useState<Record<string, string>>(() =>
    Object.fromEntries(PRICE_PERIODS.map((p) => [p.key, str(plan?.prices?.[p.key])])),
  );
  const [forceUpdate, setForceUpdate] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const autoFill = () => {
    const base = Number(prices.monthly);
    if (!base || base <= 0) {
      setError('先填写月付价格，再按折扣自动计算其他周期');
      return;
    }
    setError('');
    const next = { ...prices };
    for (const p of PRICE_PERIODS) {
      if (p.key === 'monthly' || p.key === 'onetime' || p.key === 'reset_traffic') continue;
      next[p.key] = (Math.round(base * p.months * p.discount * 100) / 100).toString();
    }
    setPrices(next);
  };

  const useTemplate = () => {
    const resetLabel = RESET_METHODS.find((m) => String(m.value) === reset || (m.value === null && reset === ''))?.label ?? '';
    setContent(TEMPLATE(transfer || '0', speed || '不限', devices || '不限', resetLabel === '不重置' ? '不' : `按${resetLabel}`));
  };

  const submit = async () => {
    setError('');
    if (!name.trim()) return setError('请填写套餐名称');
    if (!transfer || isNaN(Number(transfer)) || Number(transfer) < 1 || !Number.isInteger(Number(transfer))) return setError('流量必须是大于 0 的整数（GB）');
    for (const [k, v] of Object.entries(prices)) {
      if (v.trim() !== '' && (isNaN(Number(v)) || Number(v) < 0)) return setError(`${PRICE_PERIODS.find((p) => p.key === k)?.label}价格格式不对`);
    }
    for (const [label, v] of [['限速', speed], ['设备数', devices], ['最大用户数', capacity]] as const) {
      if (v.trim() !== '' && (!Number.isInteger(Number(v)) || Number(v) < 0)) return setError(`${label}必须是不小于 0 的整数`);
    }
    if (forceUpdate) {
      const ok = await fb.confirm({
        title: '同时更新已购用户？',
        description: `所有正在使用「${plan?.name}」的用户，权限组、流量额度、限速和设备数都会改成新设置。该操作无法撤销。`,
        confirmText: '保存并更新用户',
        danger: true,
      });
      if (!ok) return;
    }
    setBusy(true);
    try {
      await api.post('/plan/save', {
        id: plan?.id ?? null,
        name: name.trim(),
        group_id: groupId ? Number(groupId) : null,
        tags: line === 'premium' ? [PREMIUM_TAG, ...tags.filter((t) => t !== PREMIUM_TAG)] : tags.filter((t) => t !== PREMIUM_TAG),
        content,
        transfer_enable: Number(transfer),
        prices: Object.fromEntries(Object.entries(prices).map(([k, v]) => [k, v.trim() === '' ? null : Number(v)])),
        speed_limit: numOrNull(speed),
        capacity_limit: numOrNull(capacity),
        device_limit: numOrNull(devices),
        reset_traffic_method: reset === '' ? null : Number(reset),
        force_update: forceUpdate,
      });
      fb.success(plan ? '套餐已更新' : '套餐已添加');
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Drawer
      open
      title={plan ? `编辑套餐：${plan.name}` : '添加套餐'}
      subtitle={plan ? `#${plan.id} · ${plan.users_count ?? 0} 个用户在用` : '价格留空表示不售卖该周期'}
      onClose={onClose}
      width={680}
      footer={
        <>
          {plan && (
            <label className="row grow" style={{ gap: 8, cursor: 'pointer' }}>
              <Checkbox checked={forceUpdate} onChange={setForceUpdate} />
              <span className="small">同时更新已购用户的权限组、流量、限速和设备数</span>
            </label>
          )}
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy} onClick={submit}>{plan ? '保存' : '添加'}</Button>
        </>
      }
    >
      <div className="form-grid">
        <div className="form-section">基本信息</div>
        <Field label="套餐名称" required full>
          <Input value={name} onChange={(e) => setName(e.target.value)} maxLength={250} placeholder="例如：标准套餐" />
        </Field>
        <Field label="权限组" hint="用户能使用哪些节点由权限组决定">
          <Select value={groupId} onChange={(e) => setGroupId(e.target.value)}>
            <option value="">不指定</option>
            {groups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
          </Select>
        </Field>
        <Field label="流量重置方式">
          <Select value={reset} onChange={(e) => setReset(e.target.value)}>
            {RESET_METHODS.map((m) => <option key={String(m.value)} value={m.value === null ? '' : m.value}>{m.label}</option>)}
          </Select>
        </Field>
        <Field label="线路类型" hint="用户端订阅商店按线路分开展示，可切换查看">
          <Select value={line} onChange={(e) => setLine(e.target.value === 'premium' ? 'premium' : 'normal')}>
            <option value="normal">普通线路</option>
            <option value="premium">精品线路</option>
          </Select>
        </Field>
        <Field label="标签" full hint="回车添加，会显示在用户端套餐卡片上">
          <TagInput value={tags} onChange={setTags} placeholder="例如：热门、推荐" />
        </Field>

        <div className="form-section">额度与限制</div>
        <Field label="流量" required>
          <Input value={transfer} onChange={(e) => setTransfer(e.target.value)} inputMode="numeric" suffix="GB" />
        </Field>
        <Field label="限速" hint="留空不限速">
          <Input value={speed} onChange={(e) => setSpeed(e.target.value)} inputMode="numeric" suffix="Mbps" placeholder="不限" />
        </Field>
        <Field label="设备数限制" hint="留空不限制">
          <Input value={devices} onChange={(e) => setDevices(e.target.value)} inputMode="numeric" suffix="台" placeholder="不限" />
        </Field>
        <Field label="最大用户数" hint="售出上限，留空不限制">
          <Input value={capacity} onChange={(e) => setCapacity(e.target.value)} inputMode="numeric" suffix="人" placeholder="不限" />
        </Field>

        <div className="form-section">
          价格
          <span className="grow" />
          <Button size="sm" variant="ghost" icon={<Wand2 size={14} />} onClick={autoFill}>按月付价自动计算</Button>
        </div>
        <div className="field-full price-grid">
          {PRICE_PERIODS.map((p) => (
            <label key={p.key} className="price-cell">
              <span className="price-label">{p.label}</span>
              <Input value={prices[p.key]} onChange={(e) => setPrices({ ...prices, [p.key]: e.target.value })} inputMode="decimal" suffix="元" placeholder="不售卖" />
            </label>
          ))}
        </div>

        <div className="form-section">
          套餐说明
          <span className="grow" />
          <Button size="sm" variant="ghost" onClick={useTemplate}>使用模板</Button>
        </div>
        <Field label="说明内容" full hint="支持 Markdown，会显示在用户端购买页">
          <Textarea value={content} onChange={(e) => setContent(e.target.value)} rows={8} className="mono" />
        </Field>
        {error && <div className="form-error field-full" role="alert">{error}</div>}
      </div>
    </Drawer>
  );
}
