import { useState } from 'react';
import { api, downloadBlob } from '../../lib/api';
import { usePlans } from '../../lib/catalog';
import { localInputToTs, tsToLocalInput } from '../../lib/format';
import { PERIODS, type Coupon } from '../../lib/types';
import { Button, CheckItem, Field, Input, Segmented } from '../../components/ui';
import { Drawer, useFeedback } from '../../components/feedback';

const PRESETS: Array<[string, number]> = [['1 周', 7], ['2 周', 14], ['1 个月', 30], ['3 个月', 90], ['6 个月', 180], ['1 年', 365]];

const numOrNull = (v: string): number | null => (v.trim() === '' ? null : Math.max(0, Math.floor(Number(v))));

export function CouponForm({ coupon, onClose, onSaved }: { coupon: Coupon | null; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const now = Math.floor(Date.now() / 1000);
  const [name, setName] = useState(coupon?.name ?? '');
  const [type, setType] = useState<1 | 2>((coupon?.type as 1 | 2) ?? 1);
  // 金额类在界面上用「元」，提交时换成「分」；比例类就是百分比
  const [value, setValue] = useState(coupon ? String(coupon.type === 1 ? coupon.value / 100 : coupon.value) : '');
  const [startedAt, setStartedAt] = useState<number | null>(coupon?.started_at ?? now);
  const [endedAt, setEndedAt] = useState<number | null>(coupon?.ended_at ?? now + 7 * 86400);
  const [limitUse, setLimitUse] = useState(coupon?.limit_use != null ? String(coupon.limit_use) : '');
  const [limitUseWithUser, setLimitUseWithUser] = useState(coupon?.limit_use_with_user != null ? String(coupon.limit_use_with_user) : '');
  const [planIds, setPlanIds] = useState<number[]>((coupon?.limit_plan_ids ?? []).map(Number));
  const [periods, setPeriods] = useState<string[]>(coupon?.limit_period ?? []);
  const [code, setCode] = useState(coupon?.code ?? '');
  const [count, setCount] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const toggle = <T,>(list: T[], set: (v: T[]) => void, v: T, on: boolean) => set(on ? [...list, v] : list.filter((x) => x !== v));

  const submit = async () => {
    const n = Number(value);
    if (!name.trim()) return setError('请填写优惠券名称');
    if (value.trim() === '' || isNaN(n) || n <= 0) return setError(type === 1 ? '请填写优惠金额' : '请填写优惠比例');
    if (type === 2 && n > 100) return setError('优惠比例不能超过 100%');
    if (type === 2 && !Number.isInteger(n)) return setError('优惠比例只能是整数');
    if (!startedAt || !endedAt) return setError('请填写有效期');
    if (endedAt <= startedAt) return setError('结束时间必须晚于开始时间');
    const batch = !coupon && count.trim() !== '' ? Math.floor(Number(count)) : 0;
    if (batch && (batch < 1 || batch > 500)) return setError('批量生成数量为 1–500');
    setBusy(true);
    setError('');
    const payload = {
      ...(coupon ? { id: coupon.id } : {}),
      name: name.trim(),
      type,
      value: type === 1 ? Math.round(n * 100) : n,
      started_at: startedAt,
      ended_at: endedAt,
      limit_use: numOrNull(limitUse),
      limit_use_with_user: numOrNull(limitUseWithUser),
      limit_plan_ids: planIds,
      limit_period: periods,
      code: code.trim() || null,
      ...(batch ? { generate_count: batch } : {}),
    };
    try {
      if (batch) {
        // 批量生成时接口直接返回 CSV 文本
        const res = await api.post<Blob>('/coupon/generate', payload, { blob: true });
        if (res instanceof Blob) downloadBlob(res, `coupons_${Date.now()}.csv`);
        fb.success(`已生成 ${batch} 张优惠券，CSV 已下载`);
      } else {
        await api.post('/coupon/generate', payload);
        // 单张创建时接口不设置 show，数据库默认停用（与旧后台一致），提醒去列表里启用
        fb.success(coupon ? '已保存' : '已创建，默认停用，在列表里打开「启用」后用户才能使用');
      }
      onSaved();
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Drawer open title={coupon ? '编辑优惠券' : '添加优惠券'} subtitle={coupon ? coupon.code : '支持按金额或按比例优惠，可限制套餐、周期和次数'} onClose={onClose} width={680}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>{coupon ? '保存' : count.trim() ? '批量生成' : '创建'}</Button></>}
    >
      <form className="form-grid" onSubmit={(e) => { e.preventDefault(); submit(); }}>
        <div className="form-section">基本信息</div>
        <Field label="优惠券名称" required full>
          <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="例如：新年八折券" autoFocus />
        </Field>
        <Field label="优惠方式" required group>
          <Segmented value={type} onChange={(v) => { setType(v); setValue(''); }} options={[{ value: 1, label: '按金额' }, { value: 2, label: '按比例' }]} />
        </Field>
        <Field label={type === 1 ? '优惠金额' : '优惠比例'} required hint={type === 1 ? '下单时直接减去这个金额' : '例如 20 表示减免 20%（相当于八折）'}>
          <Input type="number" min={0} step={type === 1 ? '0.01' : '1'} value={value} onChange={(e) => setValue(e.target.value)} suffix={type === 1 ? '元' : '%'} placeholder="0" />
        </Field>

        <div className="form-section">有效期</div>
        <Field label="开始时间" required>
          <Input type="datetime-local" value={tsToLocalInput(startedAt)} onChange={(e) => setStartedAt(localInputToTs(e.target.value))} />
        </Field>
        <Field label="结束时间" required>
          <Input type="datetime-local" value={tsToLocalInput(endedAt)} onChange={(e) => setEndedAt(localInputToTs(e.target.value))} />
        </Field>
        <div className="field-full row wrap" style={{ gap: 6 }}>
          <span className="muted small">从开始时间起：</span>
          {PRESETS.map(([label, days]) => (
            <button key={label} type="button" className="chip-btn" onClick={() => setEndedAt((startedAt ?? now) + days * 86400)}>{label}</button>
          ))}
        </div>

        <div className="form-section">使用限制</div>
        <Field label="最大使用次数" hint="所有用户合计，留空不限制">
          <Input type="number" min={0} step={1} value={limitUse} onChange={(e) => setLimitUse(e.target.value)} placeholder="不限制" suffix="次" />
        </Field>
        <Field label="每个用户可用次数" hint="留空不限制">
          <Input type="number" min={0} step={1} value={limitUseWithUser} onChange={(e) => setLimitUseWithUser(e.target.value)} placeholder="不限制" suffix="次" />
        </Field>
        <Field label="指定套餐" full group hint={planIds.length ? `仅限勾选的 ${planIds.length} 个套餐使用` : '都不勾选表示所有套餐可用'}>
          <div className="check-list">
            {plans.map((p) => <CheckItem key={p.id} label={p.name} checked={planIds.includes(p.id)} onChange={(on) => toggle(planIds, setPlanIds, p.id, on)} />)}
            {planIds.filter((id) => !plans.some((p) => p.id === id)).map((id) => <CheckItem key={id} label={`#${id}（已删除）`} checked onChange={(on) => toggle(planIds, setPlanIds, id, on)} />)}
            {!plans.length && <span className="muted small">还没有套餐</span>}
          </div>
        </Field>
        <Field label="指定周期" full group hint={periods.length ? `仅限勾选的周期使用` : '都不勾选表示所有周期可用'}>
          <div className="check-list">
            {PERIODS.map((p) => <CheckItem key={p.key} label={p.label} checked={periods.includes(p.key)} onChange={(on) => toggle(periods, setPeriods, p.key, on)} />)}
          </div>
        </Field>

        <div className="form-section">券码</div>
        <Field label="自定义券码" hint={coupon ? '修改后旧券码失效' : '留空自动生成 8 位券码'}>
          <Input value={code} onChange={(e) => setCode(e.target.value)} className="mono" placeholder="自动生成" disabled={!coupon && count.trim() !== ''} />
        </Field>
        {!coupon && (
          <Field label="批量生成数量" hint="填写后一次生成多张随机券码，并下载 CSV（最多 500）">
            <Input type="number" min={1} max={500} step={1} value={count} onChange={(e) => setCount(e.target.value)} placeholder="只生成一张" suffix="张" />
          </Field>
        )}
        {error && <div className="form-error field-full" role="alert">{error}</div>}
      </form>
    </Drawer>
  );
}
