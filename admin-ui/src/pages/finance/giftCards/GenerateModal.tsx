import { useState } from 'react';
import { api, downloadBlob } from '../../../lib/api';
import type { GiftCardTemplate } from '../../../lib/types';
import { Button, Checkbox, Field, Input, Select } from '../../../components/ui';
import { Modal, useFeedback } from '../../../components/feedback';

export function GenerateModal({ templates, templateId, onClose, onDone }: { templates: GiftCardTemplate[]; templateId?: number; onClose: () => void; onDone: (batchId?: string) => void }) {
  const fb = useFeedback();
  const usable = templates.filter((t) => t.status);
  const [tid, setTid] = useState(String(templateId ?? usable[0]?.id ?? ''));
  const [count, setCount] = useState('10');
  const [prefix, setPrefix] = useState('GC');
  const [hours, setHours] = useState('');
  const [maxUsage, setMaxUsage] = useState('1');
  const [csv, setCsv] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const submit = async () => {
    const n = Math.floor(Number(count));
    if (!tid) return setError('请选择模板');
    if (!(n >= 1 && n <= 10000)) return setError('生成数量为 1–10000');
    if (!/^[A-Z0-9]*$/.test(prefix)) return setError('前缀只能包含大写字母和数字');
    if (prefix.length > 10) return setError('前缀最多 10 个字符');
    const mu = Math.floor(Number(maxUsage));
    if (!(mu >= 1 && mu <= 1000)) return setError('最大使用次数为 1–1000');
    const payload: Record<string, unknown> = { template_id: Number(tid), count: n, prefix, max_usage: mu };
    if (hours.trim()) payload.expires_hours = Math.max(1, Math.floor(Number(hours)));
    if (csv) payload.download_csv = true;
    setBusy(true);
    setError('');
    try {
      if (csv) {
        const blob = await api.post<Blob>('/gift-card/generate-codes', payload, { blob: true });
        if (blob instanceof Blob) downloadBlob(blob, 'gift_codes.csv');
        fb.success(`已生成 ${n} 个兑换码，CSV 已下载`);
        onDone();
      } else {
        const res = await api.post<{ data: { batch_id: string } }>('/gift-card/generate-codes', payload);
        fb.success(`已生成 ${n} 个兑换码`);
        onDone(res.data?.batch_id);
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : '生成失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open title="生成兑换码" onClose={onClose} width={520}
      footer={<><Button variant="ghost" onClick={onClose}>取消</Button><Button variant="primary" loading={busy} onClick={submit}>生成</Button></>}
    >
      <form className="form-grid" onSubmit={(e) => { e.preventDefault(); submit(); }}>
        <Field label="模板" required full hint={usable.length < templates.length ? '已停用的模板不能生成兑换码' : undefined}>
          <Select value={tid} onChange={(e) => setTid(e.target.value)}>
            {!usable.length && <option value="">没有可用的模板</option>}
            {usable.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </Select>
        </Field>
        <Field label="生成数量" required hint="单次最多 10000 个"><Input type="number" min={1} max={10000} step={1} value={count} onChange={(e) => setCount(e.target.value)} suffix="个" /></Field>
        <Field label="前缀" hint="大写字母和数字，最多 10 位"><Input value={prefix} onChange={(e) => setPrefix(e.target.value.toUpperCase())} className="mono" maxLength={10} /></Field>
        <Field label="有效期" hint="留空长期有效"><Input type="number" min={1} step={1} value={hours} onChange={(e) => setHours(e.target.value)} suffix="小时" placeholder="长期有效" /></Field>
        <Field label="每个码可用次数" required><Input type="number" min={1} max={1000} step={1} value={maxUsage} onChange={(e) => setMaxUsage(e.target.value)} suffix="次" /></Field>
        <label className="check-item field-full" style={{ justifySelf: 'start' }}>
          <Checkbox checked={csv} onChange={setCsv} aria-label="生成后下载 CSV" />
          <span>生成后下载 CSV</span>
        </label>
        {error && <div className="form-error field-full" role="alert">{error}</div>}
      </form>
    </Modal>
  );
}
