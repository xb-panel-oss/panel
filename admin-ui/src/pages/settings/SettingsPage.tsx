import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  AppWindow, Bot, Coins, FileCode2, Globe, Mail, RotateCcw, Save, Send, Server, ShieldCheck, Webhook, Wifi,
} from 'lucide-react';
import { api, getSettings } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { usePlans } from '../../lib/catalog';
import { Badge, Button, Card, Empty, KV, PageHeader, Spinner } from '../../components/ui';
import { useFeedback } from '../../components/feedback';
import { allFields, diffValues, SECRET_MASK, SECTIONS, type SectionDef, type Values } from './schema';
import { SettingField } from './SettingField';
import { SubscribeTemplates } from './SubscribeTemplates';

const ICONS: Record<string, React.ReactNode> = {
  site: <Globe size={16} />,
  safe: <ShieldCheck size={16} />,
  subscribe: <Wifi size={16} />,
  invite: <Coins size={16} />,
  server: <Server size={16} />,
  email: <Mail size={16} />,
  telegram: <Bot size={16} />,
  app: <AppWindow size={16} />,
  subscribe_template: <FileCode2 size={16} />,
};

const NAV = [
  ...SECTIONS.map((s) => ({ key: s.key, title: s.title })),
  { key: 'subscribe_template', title: '订阅模板' },
];

/** 提交前把数字字段转回数字（输入框里是字符串），空值保持空字符串 */
function normalize(section: SectionDef, patch: Values): Values {
  const out: Values = { ...patch };
  for (const f of allFields(section)) {
    if (!(f.key in out)) continue;
    if (f.type === 'number' && out[f.key] !== '') out[f.key] = Number(out[f.key]);
    // 敏感字段没改（还是掩码）就不提交；后端对掩码本来也是保持原值
    if (f.type === 'secret' && out[f.key] === SECRET_MASK) delete out[f.key];
  }
  return out;
}

function MailTest() {
  const fb = useFeedback();
  const [busy, setBusy] = useState(false);
  const [log, setLog] = useState<any>(null);
  const send = async () => {
    setBusy(true);
    try {
      const r = await api.post<{ data: any }>('/config/testSendMail');
      setLog(r.data);
      if (r.data?.error) fb.toast(`发送失败：${r.data.error}`, 'error');
      else fb.success('测试邮件已发送到当前管理员邮箱');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="setting-action">
      <div className="setting-action-text">
        <b>发送测试邮件</b>
        <span>用已保存的配置给当前管理员邮箱发一封测试邮件。修改配置后请先保存再测试。</span>
      </div>
      <div className="row" style={{ gap: 8 }}>
        <Link to="/mail-templates" className="btn btn-ghost btn-sm">邮件模板</Link>
        <Button size="sm" icon={<Send size={14} />} loading={busy} onClick={send}>发送测试</Button>
      </div>
      {log && (
        <div className="setting-action-result field-full">
          <KV items={[
            ['收件人', log.email],
            ['主题', log.subject],
            ['模板', log.template_name],
            ['结果', log.error ? <span className="text-danger">{String(log.error)}</span> : <Badge tone="success">发送成功</Badge>],
          ]} />
        </div>
      )}
    </div>
  );
}

function TelegramWebhook() {
  const fb = useFeedback();
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<{ webhook_url?: string; webhook_base_url?: string } | null>(null);
  const run = async () => {
    setBusy(true);
    try {
      // 与旧后台一致：不带参数，后端用已保存的令牌和地址
      const r = await api.post<{ data: any }>('/config/setTelegramWebhook');
      setResult(r.data ?? {});
      fb.success('Webhook 设置成功');
    } catch (e) {
      fb.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="setting-action">
      <div className="setting-action-text">
        <b>设置 Webhook</b>
        <span>不设置将收不到 Telegram 消息。修改令牌或地址后请先保存再设置。</span>
      </div>
      <Button size="sm" icon={<Webhook size={14} />} loading={busy} onClick={run}>一键设置</Button>
      {result && (
        <div className="setting-action-result field-full">
          <KV items={[
            ['Webhook 地址', <span className="mono small" key="u">{result.webhook_url ?? '-'}</span>],
            ['基础地址', result.webhook_base_url ?? '-'],
          ]} />
        </div>
      )}
    </div>
  );
}

function SectionForm({ section, original, onSaved, onDirty }: { section: SectionDef; original: Values; onSaved: (patch: Values) => void; onDirty: (n: number) => void }) {
  const fb = useFeedback();
  const plans = usePlans();
  const [values, setValues] = useState<Values>(original);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const keys = useMemo(() => allFields(section).map((f) => f.key), [section]);
  const patch = useMemo(() => normalize(section, diffValues(original, values, keys)), [section, original, values, keys]);
  const dirtyCount = Object.keys(patch).length;

  useEffect(() => { onDirty(dirtyCount); }, [dirtyCount, onDirty]);
  useEffect(() => () => onDirty(0), [onDirty]);

  useEffect(() => {
    if (!dirtyCount) return;
    const warn = (e: BeforeUnloadEvent) => { e.preventDefault(); };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirtyCount]);

  const save = async () => {
    if (!dirtyCount) return;
    const newPath = 'secure_path' in patch ? String(patch.secure_path) : null;
    if (newPath) {
      const ok = await fb.confirm({
        title: '修改后台路径？',
        description: <>保存后后台地址会变成 <span className="code-chip">/{newPath}</span>，旧地址立即失效，页面会自动跳转到新地址。请记好新地址。</>,
        confirmText: '保存并跳转',
        danger: true,
      });
      if (!ok) return;
    }
    setBusy(true);
    setError('');
    try {
      await api.post('/config/save', patch);
      if (newPath && newPath !== getSettings().secure_path) {
        fb.success('已保存，正在跳转到新的后台地址…');
        setTimeout(() => { window.location.href = `/${newPath}#/settings/safe`; }, 800);
        return;
      }
      fb.success(`已保存 ${dirtyCount} 项设置`);
      // 刚保存的密钥在后端已变成「已设置」，界面上也换成掩码，避免明文一直留在输入框里
      const saved = { ...patch };
      for (const f of allFields(section)) {
        if (f.type === 'secret' && f.key in saved && saved[f.key] !== '') saved[f.key] = SECRET_MASK;
      }
      setValues((v) => {
        const next = { ...v };
        for (const k of Object.keys(saved)) if (saved[k] === SECRET_MASK) next[k] = SECRET_MASK;
        return next;
      });
      onSaved(saved);
    } catch (e) {
      setError(e instanceof Error ? e.message : '保存失败');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form onSubmit={(e) => { e.preventDefault(); save(); }} className="settings-form">
      {section.groups.map((g, gi) => {
        const visible = g.fields.filter((f) => !f.when || f.when(values));
        if (!visible.length) return null;
        return (
          <section key={gi} className="settings-group">
            {g.title && <h3 className="settings-group-title">{g.title}</h3>}
            <div className="form-grid">
              {visible.map((f) => (
                <SettingField
                  key={f.key}
                  def={f}
                  value={values[f.key]}
                  original={original[f.key]}
                  plans={plans}
                  onChange={(v) => setValues((s) => ({ ...s, [f.key]: v }))}
                />
              ))}
            </div>
          </section>
        );
      })}
      {section.key === 'email' && <section className="settings-group"><MailTest /></section>}
      {section.key === 'telegram' && <section className="settings-group"><TelegramWebhook /></section>}
      {error && <div className="form-error" role="alert" style={{ margin: '0 20px 16px' }}>{error}</div>}
      <div className={`save-bar${dirtyCount ? ' is-dirty' : ''}`}>
        <span className="save-bar-text">{dirtyCount ? `有 ${dirtyCount} 项修改尚未保存` : '所有修改都已保存'}</span>
        <Button variant="ghost" icon={<RotateCcw size={15} />} disabled={!dirtyCount || busy} onClick={() => { setValues(original); setError(''); }}>撤销修改</Button>
        <Button type="submit" variant="primary" icon={<Save size={15} />} loading={busy} disabled={!dirtyCount}>保存</Button>
      </div>
    </form>
  );
}

export default function SettingsPage() {
  const { section: sectionKey = 'site' } = useParams();
  const navigate = useNavigate();
  const { data, loading, error, reload, setData } = useAsync(
    (signal) => api.get<{ data: Record<string, Values> }>('/config/fetch', { signal }).then((r) => r.data),
    [],
  );
  const fb = useFeedback();
  const [dirty, setDirty] = useState(0);
  const go = async (key: string) => {
    if (key === sectionKey) return;
    if (dirty && !(await fb.confirm({ title: '放弃未保存的修改？', description: `当前分组有 ${dirty} 项修改还没保存，切换后会丢失。`, confirmText: '放弃并切换', danger: true }))) return;
    navigate(`/settings/${key}`);
  };
  const section = SECTIONS.find((s) => s.key === sectionKey);
  const navItem = NAV.find((n) => n.key === sectionKey);

  return (
    <>
      <PageHeader
        title="系统配置"
        description="站点、安全、订阅、佣金、节点通信、邮件和 Telegram 等全局设置。每个分组单独保存。"
      />
      <div className="split-layout settings-layout">
        <Card padded={false} className="settings-nav-card">
          <ul className="category-list settings-nav" role="tablist" aria-label="配置分组">
            {NAV.map((n) => (
              <li key={n.key}>
                <button
                  type="button"
                  role="tab"
                  aria-selected={n.key === sectionKey}
                  className={n.key === sectionKey ? 'is-active' : undefined}
                  onClick={() => go(n.key)}
                >
                  {ICONS[n.key]}
                  <span>{n.title}</span>
                </button>
              </li>
            ))}
          </ul>
        </Card>
        <Card padded={false} className="settings-card">
          {!navItem ? (
            <Empty title="没有这个分组" description="请从左侧选择" />
          ) : (
            <>
              <div className="settings-head">
                <h2 className="card-title">{navItem.title}</h2>
                <p className="page-desc">{section?.description ?? '各客户端订阅下发时使用的配置模板，节点会按模板里的规则填进去。'}</p>
              </div>
              {loading && !data ? <Spinner /> : error && !data ? (
                <Empty title="配置加载失败" description={error instanceof Error ? error.message : undefined} action={<Button onClick={reload}>重试</Button>} />
              ) : !data ? null : section ? (
                <SectionForm
                  // 切换分组时重新挂载；保存后只更新「已保存值」，正在输入的内容不受影响
                  key={section.key}
                  section={section}
                  onDirty={setDirty}
                  original={data[section.key] ?? {}}
                  onSaved={(patch) => setData({ ...data, [section.key]: { ...data[section.key], ...patch } })}
                />
              ) : (
                <SubscribeTemplates
                  original={data.subscribe_template ?? {}}
                  onDirty={setDirty}
                  onSaved={(patch) => setData({ ...data, subscribe_template: { ...data.subscribe_template, ...patch } })}
                />
              )}
            </>
          )}
        </Card>
      </div>
    </>
  );
}

