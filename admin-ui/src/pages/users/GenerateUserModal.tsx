import { useState } from 'react';
import { Copy } from 'lucide-react';
import { Modal, useFeedback } from '../../components/feedback';
import { Button, Field, Input, Segmented, Select, Switch } from '../../components/ui';
import { api, downloadBlob } from '../../lib/api';
import { copyText, localInputToTs } from '../../lib/format';
import type { Plan } from '../../lib/types';

interface Generated { email: string; password: string; expired_at: string; subscribe_url: string }

export function GenerateUserModal({ plans, onClose, onDone }: { plans: Plan[]; onClose: () => void; onDone: () => void }) {
  const fb = useFeedback();
  const [mode, setMode] = useState<'single' | 'batch'>('single');
  const [prefix, setPrefix] = useState('');
  const [suffix, setSuffix] = useState('');
  const [password, setPassword] = useState('');
  const [expire, setExpire] = useState('');
  const [planId, setPlanId] = useState('');
  const [count, setCount] = useState('10');
  const [csv, setCsv] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [result, setResult] = useState<Generated[] | null>(null);

  const submit = async () => {
    setError('');
    if (!suffix.trim()) return setError('请填写邮箱域名（@ 后面的部分）');
    if (mode === 'single' && !prefix.trim()) return setError('请填写邮箱账号（@ 前面的部分）');
    const n = Number(count);
    if (mode === 'batch' && (!Number.isInteger(n) || n < 1 || n > 500)) return setError('生成数量需为 1–500 的整数');

    const body: Record<string, unknown> = {
      email_suffix: suffix.trim(),
      expired_at: localInputToTs(expire),
      plan_id: planId ? Number(planId) : null,
    };
    if (prefix.trim()) body.email_prefix = prefix.trim();
    if (password) body.password = password;
    if (mode === 'batch') {
      body.generate_count = n;
      if (csv) body.download_csv = true;
    }
    setBusy(true);
    try {
      if (mode === 'batch' && csv) {
        const blob = await api.post<Blob>('/user/generate', body, { blob: true });
        downloadBlob(blob, `users_${Date.now()}.csv`);
        fb.success(`已生成 ${n} 个用户并下载 CSV`);
        onDone();
      } else {
        const r = await api.post<{ data: Generated[] | boolean }>('/user/generate', body);
        if (Array.isArray(r.data)) {
          fb.success(`已生成 ${r.data.length} 个用户`);
          setResult(r.data);
        } else {
          fb.success('用户已创建');
          onDone();
        }
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : '生成失败');
    } finally {
      setBusy(false);
    }
  };

  if (result) {
    const text = result.map((u) => `${u.email}\t${u.password}\t${u.expired_at}\t${u.subscribe_url}`).join('\n');
    return (
      <Modal open title={`已生成 ${result.length} 个用户`} onClose={onDone} width={720}
        footer={
          <>
            <Button icon={<Copy size={15} />} onClick={async () => (await copyText(text)) ? fb.success('已复制（制表符分隔，可直接粘贴到表格）') : fb.error('复制失败')}>复制全部</Button>
            <Button variant="primary" onClick={onDone}>完成</Button>
          </>
        }
      >
        <div className="table-wrap" style={{ maxHeight: 420 }}>
          <table className="table">
            <thead><tr><th>邮箱</th><th>密码</th><th>到期</th></tr></thead>
            <tbody>
              {result.map((u) => (
                <tr key={u.email}><td className="mono">{u.email}</td><td className="mono">{u.password}</td><td>{u.expired_at}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      </Modal>
    );
  }

  return (
    <Modal open title="创建用户" onClose={onClose} width={560}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>取消</Button>
          <Button variant="primary" loading={busy} onClick={submit}>{mode === 'batch' ? `批量生成 ${count || 0} 个` : '创建'}</Button>
        </>
      }
    >
      <div className="form-grid">
        <div className="field-full">
          <Segmented value={mode} onChange={setMode} options={[{ value: 'single', label: '单个创建' }, { value: 'batch', label: '批量生成' }]} />
        </div>
        <Field label="邮箱" required full hint={mode === 'batch' ? (prefix ? `将生成 ${prefix}_1@${suffix || '域名'} … ${prefix}_${count || 'N'}@${suffix || '域名'}` : '账号留空则随机生成 6 位字符') : undefined}>
          <div className="row" style={{ gap: 6 }}>
            <Input placeholder={mode === 'batch' ? '账号前缀（可留空）' : '账号'} value={prefix} onChange={(e) => setPrefix(e.target.value)} autoFocus />
            <span className="muted">@</span>
            <Input placeholder="example.com" value={suffix} onChange={(e) => setSuffix(e.target.value)} />
          </div>
        </Field>
        {mode === 'batch' && (
          <Field label="生成数量" required hint="最多 500 个">
            <Input type="number" min={1} max={500} value={count} onChange={(e) => setCount(e.target.value)} />
          </Field>
        )}
        <Field label="密码" hint="留空则密码与邮箱相同" full={mode === 'single'}>
          <Input value={password} onChange={(e) => setPassword(e.target.value)} placeholder="留空则与邮箱相同" autoComplete="new-password" />
        </Field>
        <Field label="订阅套餐">
          <Select value={planId} onChange={(e) => setPlanId(e.target.value)}>
            <option value="">无</option>
            {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </Select>
        </Field>
        <Field label="到期时间" hint="留空为长期有效">
          <Input type="datetime-local" value={expire} onChange={(e) => setExpire(e.target.value)} />
        </Field>
        {mode === 'batch' && (
          <div className="field-full">
            <Switch checked={csv} onChange={setCsv} label="生成后直接下载 CSV（含密码和订阅地址）" />
          </div>
        )}
        {error && <div className="form-error field-full" role="alert">{error}</div>}
      </div>
    </Modal>
  );
}
