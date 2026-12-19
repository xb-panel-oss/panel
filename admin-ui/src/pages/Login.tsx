import { useState, type FormEvent } from 'react';
import { BarChart3, Eye, EyeOff, Keyboard, KeyRound, ShieldCheck, Smartphone } from 'lucide-react';
import { Button, Field, Input } from '../components/ui';
import { errorMessage } from '../components/feedback';
import { getSettings } from '../lib/api';
import { useAuth } from '../lib/auth';
import { legacyUrl } from '../nav';

export function LoginPage() {
  const { login } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [show, setShow] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const settings = getSettings();

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (!email.trim() || !password) {
      setError('请输入邮箱和密码');
      return;
    }
    setBusy(true);
    setError('');
    try {
      await login(email.trim(), password);
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="login-page">
      <LoginAside />
      <div className="login-main">
      <form className="login-card" onSubmit={submit} noValidate>
        <div className="login-brand">
          {settings.logo ? <img src={settings.logo} alt="" className="brand-logo" /> : <div className="brand-mark brand-mark-lg">{settings.title.slice(0, 1)}</div>}
          <h1>欢迎回来</h1>
          <p>登录 {settings.title} 管理后台</p>
        </div>
        <Field label="邮箱">
          <Input type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} autoFocus placeholder="admin@example.com" />
        </Field>
        <Field label="密码">
          <span className="input-group">
            <Input type={show ? 'text' : 'password'} autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} />
            <button type="button" className="input-suffix input-suffix-btn" onClick={() => setShow((v) => !v)} aria-label={show ? '隐藏密码' : '显示密码'}>
              {show ? <EyeOff size={16} /> : <Eye size={16} />}
            </button>
          </span>
        </Field>
        {error && <div className="form-error" role="alert">{error}</div>}
        <Button type="submit" variant="primary" loading={busy} className="btn-block">
          登录
        </Button>
        <a className="login-legacy" href={legacyUrl('/sign-in')}>使用旧版后台登录</a>
      </form>
      </div>
    </div>
  );
}

function LoginAside() {
  const settings = getSettings();
  return (
    <aside className="login-aside" aria-hidden="true">
      <div className="login-aside-brand">
        {settings.logo ? <img src={settings.logo} alt="" className="brand-logo" /> : <div className="brand-mark">{settings.title.slice(0, 1)}</div>}
        <span>{settings.title}</span>
      </div>
      <div className="login-aside-copy">
        <h2>用户、订单和收入，<br />一处看清。</h2>
        <p>新版管理后台，和旧版共用同一套数据与登录状态。</p>
        <ul className="login-features">
          <li><BarChart3 />仪表盘实时汇总收入、在线和流量</li>
          <li><Keyboard />Ctrl / ⌘ + K 快速跳转到任意页面</li>
          <li><Smartphone />手机上也能顺手处理用户和订单</li>
          <li><ShieldCheck />危险操作都有二次确认</li>
        </ul>
      </div>
      <div className="login-aside-foot">© {new Date().getFullYear()} {settings.title}</div>
    </aside>
  );
}

/** 管理员开了两步验证：密码登录后再输一次手机上的 6 位验证码 */
export function TwoFactorPage() {
  const { verifyTwoFactor, logout, profile } = useAuth();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const settings = getSettings();

  const submit = async (e?: FormEvent) => {
    e?.preventDefault();
    const c = code.replace(/\s+/g, '');
    if (!/^\d{6}$/.test(c)) {
      setError('请输入 6 位数字验证码');
      return;
    }
    setBusy(true);
    setError('');
    try {
      await verifyTwoFactor(c);
    } catch (err) {
      setError(errorMessage(err));
      setCode('');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="login-page">
      <LoginAside />
      <div className="login-main">
        <form className="login-card" onSubmit={submit} noValidate>
          <div className="login-brand">
            <div className="brand-mark brand-mark-lg"><KeyRound size={26} /></div>
            <h1>两步验证</h1>
            <p>{profile?.email ? <>{profile.email}<br /></> : null}打开手机上的验证器 App，输入 {settings.title} 的 6 位验证码</p>
          </div>
          <Field label="验证码">
            <Input
              className="otp-input"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={7}
              value={code}
              autoFocus
              placeholder="000000"
              onChange={(e) => {
                const v = e.target.value.replace(/[^\d]/g, '').slice(0, 6);
                setCode(v);
                if (v.length === 6 && !busy) setTimeout(() => document.getElementById('otp-submit')?.click(), 0);
              }}
            />
          </Field>
          {error && <div className="form-error" role="alert">{error}</div>}
          <Button id="otp-submit" type="submit" variant="primary" loading={busy} className="btn-block">验证</Button>
          <button type="button" className="login-legacy link-btn" onClick={logout}>换个账号登录</button>
          <p className="small muted" style={{ marginTop: 12, textAlign: 'center' }}>手机丢了？在服务器上运行 <code>php artisan admin:security-reset --2fa=你的邮箱</code> 关闭两步验证。</p>
        </form>
      </div>
    </div>
  );
}
