import { useState } from 'react';
import { MailX, ServerOff } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { Button, Empty, Field, Spinner, Switch, Textarea } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';

interface BlacklistData {
  email_domains: string[];
  ips: string[];
  disposable: boolean;
  disposable_domains: string[];
  hits: Array<{ date: string; ip: number; email: number }>;
  current_ip: string;
}

const lines = (s: string) => s.split(/[\n,，\s]+/).map((x) => x.trim()).filter(Boolean);

/** 注册/登录黑名单：邮箱域名、IP / IP 段，以及内置的临时邮箱列表 */
export function BlacklistModal({ onClose }: { onClose: () => void }) {
  const fb = useFeedback();
  const { data, loading } = useAsync((signal) => api.get<{ data: BlacklistData }>('/risk/blacklist', { signal }).then((r) => r.data), []);
  return (
    <Modal open title="注册与登录黑名单" subtitle="拦住临时邮箱批量注册、恶意 IP 撞库" onClose={onClose} width={680}>
      {!data ? (loading ? <Spinner /> : <Empty title="加载失败" />) : <BlacklistForm data={data} onClose={onClose} onSaved={() => fb.success('黑名单已保存，立即生效')} />}
    </Modal>
  );
}

function BlacklistForm({ data, onClose, onSaved }: { data: BlacklistData; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [domains, setDomains] = useState(data.email_domains.join('\n'));
  const [ips, setIps] = useState(data.ips.join('\n'));
  const [disposable, setDisposable] = useState(data.disposable);
  const [showList, setShowList] = useState(false);
  const [busy, setBusy] = useState(false);
  const total7 = data.hits.reduce((n, h) => n + h.ip + h.email, 0);
  const today = data.hits[data.hits.length - 1];
  const selfBlocked = lines(ips).some((x) => x === data.current_ip);

  const save = async () => {
    setBusy(true);
    try {
      await api.post('/risk/blacklist/save', { email_domains: lines(domains), ips: lines(ips), disposable });
      onSaved();
      onClose();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="stack" style={{ gap: 16 }}>
      <div className="bl-hits">
        <div><span>今天拦截</span><b>{today ? today.ip + today.email : 0}</b></div>
        <div><span>近 7 天</span><b>{total7}</b></div>
        <div className="bl-spark" aria-label="近 7 天每天拦截次数">
          {data.hits.map((h) => {
            const max = Math.max(1, ...data.hits.map((x) => x.ip + x.email));
            const n = h.ip + h.email;
            return <span key={h.date} title={`${h.date}：IP ${h.ip} 次，邮箱 ${h.email} 次`} style={{ height: `${Math.max(6, (n / max) * 100)}%` }} className={n ? 'is-on' : ''} />;
          })}
        </div>
      </div>

      <div className="sec-switch-row">
        <div>
          <b className="row" style={{ gap: 6 }}><MailX size={15} />拦截临时邮箱</b>
          <p className="muted small">内置 {data.disposable_domains.length} 个常见一次性邮箱域名（如 mailinator.com、10minutemail.com）。<button type="button" className="link-btn" onClick={() => setShowList((v) => !v)}>{showList ? '收起' : '查看列表'}</button></p>
          {showList && <p className="bl-list small">{data.disposable_domains.join('、')}</p>}
        </div>
        <Switch checked={disposable} onChange={setDisposable} />
      </div>

      <Field label="禁止注册的邮箱域名" hint="一行一个，子域名也会拦截（填 example.com 会拦 mail.example.com）。只影响新注册和发验证码，已注册用户不受影响。" full>
        <Textarea rows={4} value={domains} onChange={(e) => setDomains(e.target.value)} placeholder={'example.com\nspam-mail.net'} className="mono" />
      </Field>

      <Field label={<span className="row" style={{ gap: 6 }}><ServerOff size={14} />禁止的 IP / IP 段</span>} hint={`一行一个，支持 IPv4/IPv6 和 CIDR 段（如 203.0.113.0/24）。会拦截注册、发验证码、密码登录和邮件链接登录；管理员账号不受影响。你当前的 IP：${data.current_ip}`} full>
        <Textarea rows={4} value={ips} onChange={(e) => setIps(e.target.value)} placeholder={'203.0.113.7\n198.51.100.0/24'} className="mono" />
      </Field>
      {selfBlocked && <p className="sec-warn small" style={{ margin: 0 }}>列表里包含你当前的 IP。管理员登录不受影响，但用这个 IP 注册新账号会被拦。</p>}

      <div className="row" style={{ justifyContent: 'flex-end', gap: 8 }}>
        <Button onClick={onClose}>取消</Button>
        <Button variant="primary" loading={busy} onClick={save}>保存</Button>
      </div>
    </div>
  );
}
