import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Crown, DoorClosed, DoorOpen, Save, UserMinus, Users } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatRelative } from '../../lib/format';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, PageHeader, Progress, Segmented, Spinner, Switch } from '../../components/ui';
import { useFeedback } from '../../components/feedback';

type Mode = 'auto' | 'open' | 'closed';
interface CapacitySettings {
  enable: boolean; limit: number; reopen_at: number; mode: Mode; public_threshold: number; block_new_buyer: boolean;
  exclude_user_ids: number[]; exclude_tags: string[]; exclude_plan_ids: number[];
}
interface PublicStatus { enable: boolean; full?: boolean; show_numbers?: boolean; total?: number; limit?: number }
interface PlanRow { id: number; name: string; premium: boolean; show: boolean; sell: boolean; active: number; counted: number; excluded_reason: string | null }
interface Overview {
  settings: CapacitySettings;
  status: { full: boolean; reason: 'full' | 'manual' | null; total: number; premium: number; normal: number; updated_at: number; public: PublicStatus };
  breakdown: { plans: PlanRow[]; excluded: { staff: number; user_ids: number; tags: number; probe: number; plans: number } };
  exclude_users: Array<{ id: number; email: string; plan_id: number | null; expired_at: number | null }>;
  plans: Array<{ id: number; name: string; premium: boolean; show: boolean; sell: boolean }>;
  tags: Array<{ tag: string; count: number }>;
  try_out_plan_id: number;
  probe_user_id: number;
}

const idsText = (ids: number[]) => ids.join(', ');
const parseIds = (t: string) => Array.from(new Set(t.split(/[\s,，;；]+/).map((x) => parseInt(x, 10)).filter((n) => n > 0))).sort((a, b) => a - b);

function SettingsCard({ ov, onSaved }: { ov: Overview; onSaved: (o: Overview) => void }) {
  const fb = useFeedback();
  const [d, setD] = useState<CapacitySettings>(ov.settings);
  const [idText, setIdText] = useState(idsText(ov.settings.exclude_user_ids));
  const [newTag, setNewTag] = useState('');
  const [saving, setSaving] = useState(false);
  useEffect(() => { setD(ov.settings); setIdText(idsText(ov.settings.exclude_user_ids)); }, [ov.settings]);

  const cur = { ...d, exclude_user_ids: parseIds(idText) };
  const pick = (c: CapacitySettings) => JSON.stringify([c.enable, c.limit, c.reopen_at, c.mode, c.public_threshold, c.block_new_buyer, c.exclude_user_ids, [...c.exclude_tags].sort(), [...c.exclude_plan_ids].sort()]);
  const dirty = pick(cur) !== pick(ov.settings);
  const badReopen = d.reopen_at >= d.limit;

  const save = async () => {
    setSaving(true);
    try {
      const r = await api.post<{ data: Overview }>('/capacity/save', cur);
      onSaved(r.data);
      fb.success('用户规模设置已保存');
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  const tagOptions = Array.from(new Set([...ov.tags.map((t) => t.tag), ...d.exclude_tags]));
  const tagCount = (t: string) => ov.tags.find((x) => x.tag === t)?.count ?? 0;
  const autoPlan = (id: number) => (id === ov.try_out_plan_id ? '注册试用' : ov.breakdown.plans.find((p) => p.id === id && p.excluded_reason === '免费套餐') ? '免费' : null);

  return (
    <Card title="名额规则" className="cap-rules"
      extra={<Switch checked={d.enable} onChange={(v) => setD({ ...d, enable: v })} label={d.enable ? '已开启' : '未开启'} />}>
      {!d.enable && <div className="ck-note" style={{ marginTop: 0, marginBottom: 16 }}>没开启时前台不显示「用户规模」，也不会自动关注册。下面的人数统计照常可以先核对。</div>}
      <div className="form-grid">
        <Field label="付费用户上限" hint="在订付费用户到这个数就自动关闭新用户注册">
          <Input type="number" min={1} value={String(d.limit)} onChange={(e) => setD({ ...d, limit: Math.max(1, parseInt(e.target.value, 10) || 0) })} suffix="人" />
        </Field>
        <Field label="重新开放的人数" hint={badReopen ? '要小于上限' : `掉到 ${d.reopen_at} 人及以下才重新开放，留 ${Math.max(0, d.limit - d.reopen_at)} 人缓冲，避免在边界上反复开关`}>
          <Input type="number" min={0} value={String(d.reopen_at)} onChange={(e) => setD({ ...d, reopen_at: Math.max(0, parseInt(e.target.value, 10) || 0) })} suffix="人" />
        </Field>
        <Field label="公开具体人数" hint="人数没到这个数时，前台只写「名额充足」，不显示具体人数；填 0 表示一直显示">
          <Input type="number" min={0} value={String(d.public_threshold)} onChange={(e) => setD({ ...d, public_threshold: Math.max(0, parseInt(e.target.value, 10) || 0) })} suffix="人起" />
        </Field>
        <Field label="注册开关" group hint={d.mode === 'auto' ? '按人数自动开关' : d.mode === 'open' ? '不管人数多少，一直开放注册' : '不管人数多少，一直关闭注册（老用户续费不受影响）'}>
          <Segmented value={d.mode} onChange={(v) => setD({ ...d, mode: v })}
            options={[{ value: 'auto', label: '自动' }, { value: 'open', label: '强制开放' }, { value: 'closed', label: '强制关闭' }]} />
        </Field>
      </div>

      <Field label="满员时，没买过套餐的账号" full group hint="满员前注册了但一直没买的账号，满员后如果还能下单，就会绕过上限。老用户（买过套餐的）续费、升级、到期后回来重新买都不受影响">
        <Switch checked={d.block_new_buyer} onChange={(v) => setD({ ...d, block_new_buyer: v })} label={d.block_new_buyer ? '不能开通新订阅' : '也能开通（只关注册）'} />
      </Field>

      <Field label="不计名额的用户 ID" full hint="测试号、自己人等，逗号或空格分隔。管理员/客服账号和测速专用账号会自动排除，不用填">
        <Input value={idText} onChange={(e) => setIdText(e.target.value)} placeholder="例如 1, 2, 122" />
      </Field>
      {ov.exclude_users.length > 0 && (
        <div className="cap-users">
          {ov.exclude_users.map((u) => (
            <Link key={u.id} to={`/users?q=${u.id}`} className="cap-user"><b>#{u.id}</b><span className="ellipsis">{u.email}</span></Link>
          ))}
        </div>
      )}

      <Field label="带这些标签的用户不计名额" full group hint="在用户管理里给账号打上标签即可，以后加测试号不用改这里">
        <div className="check-list">
          {tagOptions.map((t) => (
            <CheckItem key={t} label={`${t}${tagCount(t) ? `（${tagCount(t)}）` : ''}`} checked={d.exclude_tags.includes(t)}
              onChange={(on) => setD({ ...d, exclude_tags: on ? [...d.exclude_tags, t] : d.exclude_tags.filter((x) => x !== t) })} />
          ))}
          <span className="cap-newtag">
            <Input value={newTag} onChange={(e) => setNewTag(e.target.value)} placeholder="新标签名" aria-label="新标签名" maxLength={32} />
            <Button size="sm" variant="ghost" disabled={!newTag.trim() || d.exclude_tags.includes(newTag.trim())}
              onClick={() => { setD({ ...d, exclude_tags: [...d.exclude_tags, newTag.trim()] }); setNewTag(''); }}>添加</Button>
          </span>
        </div>
      </Field>

      <Field label="不计名额的套餐" full group hint="免费套餐（所有周期都没有正价）和注册试用套餐自动排除；已下架但还有人在用的套餐照常计入">
        <div className="check-list">
          {ov.plans.map((p) => {
            const auto = autoPlan(p.id);
            return auto
              ? <span key={p.id} className="cap-auto-plan">{p.name}<Badge>{auto}·自动排除</Badge></span>
              : <CheckItem key={p.id} label={p.name} checked={d.exclude_plan_ids.includes(p.id)}
                onChange={(on) => setD({ ...d, exclude_plan_ids: on ? [...d.exclude_plan_ids, p.id] : d.exclude_plan_ids.filter((x) => x !== p.id) })} />;
          })}
        </div>
      </Field>

      <div className="ck-save">
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty || badReopen} onClick={save}>保存规则</Button>
      </div>
    </Card>
  );
}

function BreakdownCard({ ov }: { ov: Overview }) {
  const ex = ov.breakdown.excluded;
  const exItems = [
    ['管理员/客服', ex.staff], ['白名单 ID', ex.user_ids], ['排除标签', ex.tags], ['测速专用账号', ex.probe], ['免费/排除套餐', ex.plans],
  ].filter(([, n]) => (n as number) > 0) as Array<[string, number]>;
  const pub = ov.status.public;
  return (
    <Card title="各套餐在订人数" className="cap-break">
      {ov.breakdown.plans.length === 0 ? <Empty title="现在没有在订用户" icon={<Users size={22} />} /> : (
        <div className="cap-plans">
          {ov.breakdown.plans.map((p) => (
            <div key={p.id} className={`cap-plan${p.excluded_reason ? ' is-out' : ''}`}>
              <span className="cap-plan-name">
                <span className="ellipsis">{p.name}</span>
                {p.premium ? <Badge tone="accent">精品</Badge> : <Badge>普通</Badge>}
                {!p.sell && <Badge tone="warning">已下架</Badge>}
              </span>
              <span className="cap-plan-n">
                {p.excluded_reason ? <span className="muted small">{p.excluded_reason}，不计</span> : <b>{p.counted}</b>}
                {p.active !== p.counted && !p.excluded_reason && <span className="muted small">（共 {p.active}）</span>}
                {p.excluded_reason && <span className="muted small">{p.active} 人</span>}
              </span>
            </div>
          ))}
        </div>
      )}
      <div className="ck-note">
        {exItems.length ? <>没计入名额的在订账号：{exItems.map(([k, n]) => `${k} ${n}`).join('、')}。</> : '没有被排除的在订账号。'}
        统计每分钟刷新，{formatRelative(ov.status.updated_at)}更新。
      </div>
      <div className="cap-preview">
        <span className="muted small">访客现在看到：</span>
        {!pub.enable ? <b>不显示（未开启）</b>
          : pub.full ? <b>已满员，注册关闭</b>
            : pub.show_numbers ? <b>{pub.total} / {pub.limit}</b>
              : <b>名额充足（不显示具体人数）</b>}
      </div>
    </Card>
  );
}

export default function CapacityPage() {
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: Overview }>('/capacity/overview', { signal }).then((r) => r.data), []);
  const [ov, setOv] = useState<Overview | null>(null);
  useEffect(() => { if (data) setOv(data); }, [data]);

  if (!ov) return <>{loading ? <Spinner /> : <Empty title="加载失败" action={<Button onClick={reload}>重试</Button>} />}</>;
  const st = ov.status;
  const s = ov.settings;
  const pct = s.limit ? (st.total / s.limit) * 100 : 0;
  const stateLabel = !s.enable ? '未开启' : st.full ? (st.reason === 'manual' ? '已手动关闭注册' : '已满员，注册关闭') : s.mode === 'open' ? '强制开放注册' : '开放注册中';

  return (
    <>
      <PageHeader
        title="用户规模"
        description="小团队只服务有限的付费用户：在订付费用户到上限自动关闭新用户注册，掉到重开线再开放。老用户续费、升级永远不受影响。"
      />
      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini cap-kpi-main">
          <span><Users size={14} />在订付费用户</span>
          <b>{st.total}<small className="cap-of"> / {s.limit}</small></b>
          <Progress value={pct} tone={st.full ? 'warning' : 'accent'} />
        </div>
        <div className="kpi-mini"><span><Crown size={14} />精品线路</span><b>{st.premium}</b><small className="kpi-mini-sub">按套餐线路类型</small></div>
        <div className="kpi-mini"><span><UserMinus size={14} />普通线路</span><b>{st.normal}</b><small className="kpi-mini-sub">含已下架的老套餐</small></div>
        <div className="kpi-mini">
          <span>{st.full ? <DoorClosed size={14} /> : <DoorOpen size={14} />}注册状态</span>
          <b className="cap-state">{st.full ? <Badge tone="warning" dot>{stateLabel}</Badge> : <Badge tone={s.enable ? 'success' : 'neutral'} dot>{stateLabel}</Badge>}</b>
          <small className="kpi-mini-sub">{s.enable && !st.full && s.mode === 'auto' ? `还剩 ${Math.max(0, s.limit - st.total)} 个名额` : `重开线 ${s.reopen_at} 人`}</small>
        </div>
      </div>
      <div className="ck-grid">
        <SettingsCard ov={ov} onSaved={setOv} />
        <BreakdownCard ov={ov} />
      </div>
    </>
  );
}
