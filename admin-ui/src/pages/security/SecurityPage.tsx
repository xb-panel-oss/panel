import { useState } from 'react';
import { Link } from 'react-router-dom';
import { BellRing, Globe, KeyRound, LogIn, ShieldCheck, ShieldOff, Smartphone } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatDate, formatRelative } from '../../lib/format';
import { Badge, Button, Card, Empty, Field, Input, PageHeader, Segmented, Spinner, Switch, Textarea } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { DataTable, Pagination, type Column } from '../../components/DataTable';
import { useAuth } from '../../lib/auth';

interface TwoFactorStatus { enabled: boolean; enabled_at: number | null; email: string }
interface SetupData { secret: string; otpauth_url: string; qr_svg: string; expires_in: number }
interface SecuritySettings { admin_ip_whitelist: string; admin_login_alert: boolean; telegram_enabled: boolean; telegram_bound: boolean; current_ip: string }
export interface LoginLogRow { id: number; user_id: number; email: string | null; ip: string | null; region: string | null; ua: string | null; method: string; method_name: string; success: boolean; is_admin: boolean; created_at: number }

/** 从 UA 里猜一个简短的设备描述 */
export function describeUa(ua: string | null): string {
  if (!ua) return '未知设备';
  const os = /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Mac OS X|Macintosh/.test(ua) ? 'macOS' : /Windows/.test(ua) ? 'Windows' : /Linux/.test(ua) ? 'Linux' : '';
  const browser = /Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : '';
  const s = [browser, os].filter(Boolean).join(' · ');
  return s || ua.slice(0, 40);
}

function TwoFactorCard() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: TwoFactorStatus }>('/security/2fa/status', { signal }).then((r) => r.data), []);
  const [setup, setSetup] = useState<SetupData | null>(null);
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [disableOpen, setDisableOpen] = useState(false);

  const start = async () => {
    setBusy(true);
    try {
      const r = await api.post<{ data: SetupData }>('/security/2fa/setup');
      setSetup(r.data);
      setCode('');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  const enable = async () => {
    setBusy(true);
    try {
      await api.post('/security/2fa/enable', { code });
      fb.success('两步验证已开启，其他设备上的后台登录需要重新输入验证码');
      setSetup(null);
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  const disable = async () => {
    setBusy(true);
    try {
      await api.post('/security/2fa/disable', { code });
      fb.success('两步验证已关闭');
      setDisableOpen(false);
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };

  if (!data) return <Card title="两步验证">{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>;

  return (
    <Card
      title={<span className="row" style={{ gap: 8 }}><KeyRound size={17} />两步验证</span>}
      extra={data.enabled ? <Badge tone="success" dot>已开启</Badge> : <Badge tone="warning" dot>未开启</Badge>}
    >
      {data.enabled ? (
        <div className="sec-state">
          <ShieldCheck size={34} className="sec-state-icon is-on" />
          <div className="grow">
            <b>{data.email} 已开启两步验证</b>
            <p className="muted small">开启于 {formatDate(data.enabled_at)}。每次在新设备登录后台都要输入手机验证器里的 6 位验证码，密码泄露也进不来。</p>
          </div>
          <Button variant="danger-ghost" onClick={() => { setCode(''); setDisableOpen(true); }}>关闭</Button>
        </div>
      ) : setup ? (
        <div className="sec-setup">
          <div className="sec-qr" dangerouslySetInnerHTML={{ __html: setup.qr_svg }} aria-label="两步验证二维码" />
          <ol className="sec-steps">
            <li>手机上打开验证器 App（Google Authenticator、Microsoft Authenticator、1Password 等都可以），扫描左边的二维码。</li>
            <li>扫不了就手动输入密钥：<code className="sec-secret">{setup.secret}</code></li>
            <li>
              输入 App 显示的 6 位验证码完成开启：
              <div className="row" style={{ gap: 8, marginTop: 8 }}>
                <Input className="otp-input otp-input-sm" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} placeholder="000000"
                  onChange={(e) => setCode(e.target.value.replace(/[^\d]/g, '').slice(0, 6))} aria-label="验证码" />
                <Button variant="primary" loading={busy} disabled={code.length !== 6} onClick={enable}>开启</Button>
                <Button variant="ghost" onClick={() => setSetup(null)}>取消</Button>
              </div>
            </li>
          </ol>
        </div>
      ) : (
        <div className="sec-state">
          <ShieldOff size={34} className="sec-state-icon" />
          <div className="grow">
            <b>还没有开启</b>
            <p className="muted small">后台现在只靠密码保护。开启后，即使密码泄露，没有你的手机也登录不了后台。前台（用户中心）登录不受影响。</p>
          </div>
          <Button variant="primary" icon={<Smartphone size={15} />} loading={busy} onClick={start}>开启两步验证</Button>
        </div>
      )}
      <Modal
        open={disableOpen}
        onClose={() => setDisableOpen(false)}
        title="关闭两步验证"
        width={420}
        footer={<><Button variant="ghost" onClick={() => setDisableOpen(false)}>取消</Button><Button variant="danger" loading={busy} disabled={code.length !== 6} onClick={disable}>确认关闭</Button></>}
      >
        <p className="muted small" style={{ marginTop: 0 }}>输入验证器 App 当前显示的 6 位验证码确认是你本人。</p>
        <Input className="otp-input" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={code} autoFocus placeholder="000000"
          onChange={(e) => setCode(e.target.value.replace(/[^\d]/g, '').slice(0, 6))} aria-label="验证码" />
      </Modal>
    </Card>
  );
}

function AccessCard() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: SecuritySettings }>('/security/settings', { signal }).then((r) => r.data), []);
  const [draft, setDraft] = useState<{ list: string; alert: boolean } | null>(null);
  const [busy, setBusy] = useState(false);
  if (!data) return <Card title="访问控制">{loading ? <Spinner /> : <Empty title="加载失败" />}</Card>;
  const list = draft?.list ?? data.admin_ip_whitelist;
  const alert = draft?.alert ?? data.admin_login_alert;
  const dirty = !!draft && (draft.list !== data.admin_ip_whitelist || draft.alert !== data.admin_login_alert);

  const save = async () => {
    setBusy(true);
    try {
      await api.post('/security/settings/save', { admin_ip_whitelist: list, admin_login_alert: alert });
      fb.success('已保存');
      setDraft(null);
      reload();
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  const addCurrent = () => {
    const lines = list.split(/\s+/).filter(Boolean);
    if (!lines.includes(data.current_ip)) lines.push(data.current_ip);
    setDraft({ list: lines.join('\n'), alert });
  };

  return (
    <Card title={<span className="row" style={{ gap: 8 }}><Globe size={17} />访问控制</span>}>
      <div className="stack" style={{ gap: 16 }}>
        <Field
          label="后台 IP 白名单"
          hint={<>每行一个 IP 或网段（如 <code>203.0.113.8</code>、<code>10.0.0.0/8</code>）。留空表示不限制。你现在的 IP 是 <b>{data.current_ip}</b>{' '}<button type="button" className="link-btn" onClick={addCurrent}>加进去</button>。被挡在外面时，在服务器上运行 <code>php artisan admin:security-reset --whitelist</code>。</>}
        >
          <Textarea rows={4} value={list} placeholder="留空 = 任何 IP 都能访问后台" onChange={(e) => setDraft({ list: e.target.value, alert })} />
        </Field>
        <div className="sec-switch-row">
          <div>
            <b className="row" style={{ gap: 6 }}><BellRing size={15} />新 IP 登录提醒</b>
            <p className="muted small">管理员从没用过的 IP 登录后台时，推一条 Telegram 消息给所有绑定了 Telegram 的管理员。</p>
            {!data.telegram_enabled && <p className="small sec-warn">Telegram 机器人还没开启，提醒发不出去。去 <Link to="/settings/telegram">系统配置 → Telegram</Link> 开启。</p>}
            {data.telegram_enabled && !data.telegram_bound && <p className="small sec-warn">你的账号还没绑定 Telegram，收不到提醒。在用户中心绑定后即可。</p>}
          </div>
          <Switch checked={alert} onChange={(v) => setDraft({ list, alert: v })} />
        </div>
        <div className="row" style={{ justifyContent: 'flex-end', gap: 8 }}>
          {dirty && <Button variant="ghost" onClick={() => setDraft(null)}>还原</Button>}
          <Button variant="primary" disabled={!dirty} loading={busy} onClick={save}>保存</Button>
        </div>
      </div>
    </Card>
  );
}

export function loginLogColumns(showUser: boolean): Column<LoginLogRow>[] {
  return [
    ...(showUser ? [{ key: 'email', title: '账号', primary: true, render: (r: LoginLogRow) => r.email ? <Link to={`/users?q=${encodeURIComponent(r.email)}`} className="ellipsis" style={{ maxWidth: 220 }}>{r.email}</Link> : <span className="muted">#{r.user_id}</span> }] : []),
    { key: 'result', title: '结果', render: (r) => (r.success ? <Badge tone={r.method === 'token' ? 'neutral' : 'success'}>{r.method_name}</Badge> : <Badge tone="danger">{r.method === 'password' ? '密码错误' : `${r.method_name}失败`}</Badge>) },
    { key: 'ip', title: 'IP', render: (r) => <span className="stack" style={{ gap: 2 }}><span className="mono">{r.ip ?? '-'}</span>{r.region && <span className="cell-sub">{r.region}</span>}</span> },
    { key: 'ua', title: '设备', hideOnMobile: true, render: (r) => <span className="ellipsis" style={{ maxWidth: 200 }} title={r.ua ?? ''}>{describeUa(r.ua)}</span> },
    { key: 'time', title: '时间', render: (r) => <span className="stack nowrap" style={{ gap: 2 }}><span>{formatRelative(r.created_at)}</span><span className="cell-sub">{formatDate(r.created_at)}</span></span> },
  ];
}

function LoginLogCard() {
  const [scope, setScope] = useState<'admin' | 'all'>('admin');
  const [failedOnly, setFailedOnly] = useState(false);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(20);
  const params = { scope, success: failedOnly ? 0 : undefined, current: page, pageSize };
  const { data, loading } = useAsync((signal) => api.get<{ data: LoginLogRow[]; total: number }>('/security/login-log', { params, signal }), [JSON.stringify(params)]);
  return (
    <Card padded={false} title={<span className="row" style={{ gap: 8 }}><LogIn size={17} />登录记录</span>}
      extra={<Segmented size="sm" value={scope} onChange={(v) => { setScope(v); setPage(1); }} options={[{ value: 'admin', label: '管理员' }, { value: 'all', label: '全部用户' }]} />}
    >
      <div className="toolbar">
        <Switch checked={failedOnly} onChange={(v) => { setFailedOnly(v); setPage(1); }} label="只看失败" />
        <span className="muted small">保持登录状态的账号，每天第一次访问记一条「自动登录」。记录保留 6 个月。</span>
      </div>
      <DataTable columns={loginLogColumns(true)} rows={data?.data ?? []} rowKey={(r) => r.id} loading={loading} rowClassName={(r) => (r.success ? undefined : 'is-alert')}
        empty={<Empty title="还没有登录记录" icon={<LogIn size={22} />} />} />
      <Pagination page={page} pageSize={pageSize} total={data?.total ?? 0} onChange={(p, sz) => { setPage(p); setPageSize(sz); }} />
    </Card>
  );
}

export default function SecurityPage() {
  const { perm } = useAuth();
  // 白名单、登录提醒、登录记录只有超级管理员能看和改，其他管理员只管自己的两步验证
  const isSuper = !perm || perm.super;
  return (
    <>
      <PageHeader title="账号安全" description={isSuper ? '后台两步验证、IP 白名单、新 IP 登录提醒，以及管理员和用户的登录记录。' : '为你的后台账号开启两步验证。'} />
      <div className="sec-grid">
        <TwoFactorCard />
        {isSuper && <AccessCard />}
      </div>
      {isSuper && <LoginLogCard />}
    </>
  );
}
