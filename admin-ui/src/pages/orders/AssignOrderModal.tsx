import { useEffect, useState } from 'react';
import { Modal, useFeedback } from '../../components/feedback';
import { Button, Field, Input, Select } from '../../components/ui';
import { api } from '../../lib/api';
import { usePlans } from '../../lib/catalog';
import { PERIODS } from '../../lib/types';

/**
 * 手动分配订单（order/assign）。参数与旧后台一致：
 * email、plan_id、period（旧版周期键，如 month_price）、total_amount（分）。
 * 生成的是「待支付」订单，需要再标记为已支付才会开通。
 */
export function AssignOrderModal({ email: initialEmail, onClose, onDone }: { email?: string; onClose: () => void; onDone: (tradeNo: string) => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const [email, setEmail] = useState(initialEmail ?? '');
  const [planId, setPlanId] = useState('');
  const [period, setPeriod] = useState('');
  const [amount, setAmount] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const plan = plans.find((p) => String(p.id) === planId);
  // 选了套餐和周期后，按套餐定价预填金额（仍可修改）
  useEffect(() => {
    if (!plan || !period) return;
    const key = PERIODS.find((p) => p.legacy === period)?.key;
    const price = key ? plan.prices?.[key] : null;
    if (price != null) setAmount(String(price));
  }, [plan, period]);

  const submit = async () => {
    setError('');
    if (!email.trim()) return setError('请填写用户邮箱');
    if (!planId) return setError('请选择套餐');
    if (!period) return setError('请选择周期');
    if (amount === '' || isNaN(Number(amount)) || Number(amount) < 0) return setError('请填写正确的金额');
    setBusy(true);
    try {
      const r = await api.post<{ data: string }>('/order/assign', {
        email: email.trim(),
        plan_id: Number(planId),
        period,
        total_amount: Math.round(Number(amount) * 100),
      });
      fb.success('订单已创建（待支付），可在订单列表中标记为已支付');
      onDone(r.data);
    } catch (e) {
      setError(e instanceof Error ? e.message : '创建失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open title="分配订单" subtitle="为用户创建一笔待支付订单" onClose={onClose} width={480}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy} onClick={submit}>创建订单</Button>
        </>
      }
    >
      <div className="stack" style={{ gap: 14 }}>
        <Field label="用户邮箱" required>
          <Input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="user@example.com" autoFocus={!initialEmail} />
        </Field>
        <Field label="套餐" required>
          <Select value={planId} onChange={(e) => setPlanId(e.target.value)}>
            <option value="">请选择</option>
            {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </Select>
        </Field>
        <Field label="周期" required>
          <Select value={period} onChange={(e) => setPeriod(e.target.value)}>
            <option value="">请选择</option>
            {PERIODS.map((p) => {
              const price = plan?.prices?.[p.key];
              return <option key={p.legacy} value={p.legacy}>{p.label}{price != null ? `（¥${price}）` : ''}</option>;
            })}
          </Select>
        </Field>
        <Field label="支付金额" required hint="选择套餐和周期后会按定价自动填入">
          <Input type="number" min={0} step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} suffix="元" />
        </Field>
        {error && <div className="form-error" role="alert">{error}</div>}
      </div>
    </Modal>
  );
}
