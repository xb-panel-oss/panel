import { useEffect, useState } from 'react';
import { CalendarDays, Fuel, Pencil, Plus, Receipt, Save, Trash2, Users } from 'lucide-react';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { formatCents } from '../../lib/format';
import { Badge, Button, Card, CheckItem, Empty, Field, Input, PageHeader, Spinner, Switch } from '../../components/ui';
import { Modal, useFeedback } from '../../components/feedback';
import { DataTable, type Column } from '../../components/DataTable';

interface Pack { id: number; name: string; traffic_gb: number; price: number; plan_ids: number[]; show: boolean; sort: number; sold: number }
interface PlanLite { id: number; name: string; transfer_enable: number; monthly: number | null; show: boolean; tags: string[] }
interface Agg { count: number; gb: number; amount: number; users: number }
interface Settings { enable: boolean; threshold: number }
interface Payload { settings: Settings; packs: Pack[]; plans: PlanLite[]; stats: { month: Agg; total: Agg } }

const PREMIUM_TAG = '精品线路';
const perGb = (cents: number, gb: number) => (gb > 0 ? cents / 100 / gb : 0);
const yuan3 = (v: number) => `¥${v.toFixed(3)}`;

/** 可购买套餐里月付单价最高的那个：加油包单价低于它，买小套餐加油包就可能比升级划算 */
function priciestPlan(plans: PlanLite[], ids: number[]): { name: string; unit: number } | null {
  const units = plans
    .filter((p) => (ids.length ? ids.includes(p.id) : p.show) && p.monthly && p.transfer_enable > 0)
    .map((p) => ({ name: p.name, unit: perGb(p.monthly!, p.transfer_enable) }));
  return units.length ? units.reduce((a, b) => (b.unit > a.unit ? b : a)) : null;
}

function RulesCard({ settings, hasPacks, onSaved }: { settings: Settings; hasPacks: boolean; onSaved: () => void }) {
  const fb = useFeedback();
  const [enable, setEnable] = useState(settings.enable);
  const [threshold, setThreshold] = useState(String(settings.threshold));
  const [saving, setSaving] = useState(false);
  useEffect(() => { setEnable(settings.enable); setThreshold(String(settings.threshold)); }, [settings.enable, settings.threshold]);
  const value = Number(threshold);
  const valid = threshold !== '' && Number.isInteger(value) && value >= 0 && value <= 100;
  const dirty = enable !== settings.enable || value !== settings.threshold;
  const save = async () => {
    setSaving(true);
    try {
      await api.post('/traffic-pack/config/save', { enable, threshold: value });
      fb.success('购买规则已保存');
      onSaved();
    } catch (e) {
      fb.error(e);
    } finally {
      setSaving(false);
    }
  };
  return (
    <Card title="购买规则" extra={<Switch checked={enable} onChange={setEnable} label={enable ? '已开放' : '未开放'} />}>
      <Field label="已用流量达到多少才能买" hint="没到这个比例的用户看不到购买入口；填 0 表示随时能买">
        <span className="tp-threshold"><Input type="number" min={0} max={100} suffix="%" value={threshold} onChange={(e) => setThreshold(e.target.value)} aria-label="购买门槛百分比" /></span>
      </Field>
      <div className="ck-note">
        付款后立即加到账号上。先扣套餐流量，再扣加油包；没用完的在流量重置后保留，用完为止。套餐到期后停用，续费后恢复。
        体验套餐不能买，也不能用优惠码。
      </div>
      <div className="ck-save">
        {enable && !hasPacks && <span className="muted small">还没有上架的加油包，用户看不到入口</span>}
        {dirty && <span className="muted small">有未保存的修改</span>}
        <Button icon={<Save size={15} />} loading={saving} disabled={!dirty || !valid} onClick={save}>保存规则</Button>
      </div>
    </Card>
  );
}

function PackForm({ pack, plans, onClose, onSaved }: { pack: Pack | null; plans: PlanLite[]; onClose: () => void; onSaved: () => void }) {
  const fb = useFeedback();
  const [name, setName] = useState(pack?.name ?? '');
  const [gb, setGb] = useState(pack ? String(pack.traffic_gb) : '');
  const [price, setPrice] = useState(pack ? String(pack.price / 100) : '');
  const [sort, setSort] = useState(String(pack?.sort ?? 0));
  const [show, setShow] = useState(pack?.show ?? true);
  const [ids, setIds] = useState<number[]>(pack?.plan_ids ?? []);
  const [saving, setSaving] = useState(false);
  const gbNum = Math.floor(Number(gb) || 0);
  const cents = Math.round((Number(price) || 0) * 100);
  const unit = perGb(cents, gbNum);
  const compare = priciestPlan(plans, ids);
  const premium = plans.filter((p) => p.show && p.tags.includes(PREMIUM_TAG)).map((p) => p.id);
  const normal = plans.filter((p) => p.show && !p.tags.includes(PREMIUM_TAG)).map((p) => p.id);
  const save = async () => {
    setSaving(true);
    try {
      await api.post('/traffic-pack/save', { id: pack?.id, name: name.trim(), traffic_gb: gbNum, price: cents, plan_ids: ids, show, sort: Math.max(0, Math.floor(Number(sort) || 0)) });
      fb.success(pack ? '加油包已保存' : '加油包已添加');
      onSaved();
    } catch (e) {
      fb.error(e);
      setSaving(false);
    }
  };
  return (
    <Modal open title={pack ? '编辑加油包' : '添加加油包'} onClose={onClose}
      footer={<>
        <Button variant="ghost" onClick={onClose}>取消</Button>
        <Button loading={saving} disabled={!name.trim() || gbNum < 1 || cents < 1} onClick={save}>保存</Button>
      </>}>
      <div className="form-grid">
        <Field label="名称" required full><Input value={name} maxLength={64} placeholder="如：应急小包" onChange={(e) => setName(e.target.value)} /></Field>
        <Field label="流量" required><Input type="number" min={1} suffix="GB" value={gb} onChange={(e) => setGb(e.target.value)} /></Field>
        <Field label="价格" required><Input type="number" min={0.01} step="0.01" suffix="元" value={price} onChange={(e) => setPrice(e.target.value)} /></Field>
        {unit > 0 && (
          <div className={`tp-unit${compare && unit <= compare.unit ? ' is-low' : ''}`}>
            每 GB {yuan3(unit)}
            {compare && (unit <= compare.unit
              ? `，不高于「${compare.name}」月付的 ${yuan3(compare.unit)}，用户可能买小套餐加油包代替升级`
              : `，高于可购买套餐里最贵的「${compare.name}」月付单价 ${yuan3(compare.unit)}`)}
          </div>
        )}
        <Field label="可购买的套餐" full group hint="不勾选表示全部套餐都能买（体验套餐除外）">
          <div className="tp-quick">
            <Button size="sm" variant="ghost" disabled={!premium.length} onClick={() => setIds(premium)}>只选精品线路</Button>
            <Button size="sm" variant="ghost" disabled={!normal.length} onClick={() => setIds(normal)}>只选其他线路</Button>
            <Button size="sm" variant="ghost" disabled={!ids.length} onClick={() => setIds([])}>清空</Button>
          </div>
          <div className="check-list">
            {plans.map((p) => (
              <CheckItem key={p.id} label={p.show ? p.name : `${p.name}（已下架）`} checked={ids.includes(p.id)}
                onChange={(on) => setIds(on ? [...ids, p.id] : ids.filter((x) => x !== p.id))} />
            ))}
          </div>
        </Field>
        <Field label="排序" hint="数字小的排前面"><Input type="number" min={0} value={sort} onChange={(e) => setSort(e.target.value)} /></Field>
        <Field label="上架" group><Switch checked={show} onChange={setShow} label={show ? '用户可以买' : '不显示'} /></Field>
      </div>
    </Modal>
  );
}

export default function TrafficPacksPage() {
  const fb = useFeedback();
  const { data, loading, reload } = useAsync((signal) => api.get<{ data: Payload }>('/traffic-pack/fetch', { signal }).then((r) => r.data), []);
  const [editing, setEditing] = useState<Pack | 'new' | null>(null);
  if (!data) return <><PageHeader title="流量加油包" />{loading ? <Spinner /> : <Empty title="加载失败" action={<Button onClick={reload}>重试</Button>} />}</>;

  const planName = new Map(data.plans.map((p) => [p.id, p.name]));
  const toggle = async (p: Pack, show: boolean) => {
    try {
      await api.post('/traffic-pack/save', { id: p.id, name: p.name, traffic_gb: p.traffic_gb, price: p.price, plan_ids: p.plan_ids, sort: p.sort, show });
      reload();
    } catch (e) { fb.error(e); }
  };
  const remove = async (p: Pack) => {
    const ok = await fb.confirm({ title: `删除「${p.name}」？`, description: '已经卖出的加油包不受影响，用户账号上的流量会保留。', confirmText: '删除', danger: true });
    if (!ok) return;
    try {
      await api.post('/traffic-pack/drop', { id: p.id });
      fb.success('已删除');
      reload();
    } catch (e) { fb.error(e); }
  };
  const columns: Column<Pack>[] = [
    { key: 'name', title: '名称', primary: true, render: (p) => <b>{p.name}</b> },
    { key: 'gb', title: '流量', render: (p) => <span className="nowrap">{p.traffic_gb} GB</span> },
    { key: 'price', title: '价格', render: (p) => <span className="stack" style={{ gap: 2 }}><b className="nowrap">{formatCents(p.price)}</b><span className="cell-sub">每 GB {yuan3(perGb(p.price, p.traffic_gb))}</span></span> },
    {
      key: 'plans', title: '可购买的套餐', render: (p) => p.plan_ids.length === 0 ? <Badge>全部套餐</Badge> : (
        <span className="tp-plans">{p.plan_ids.map((id) => <Badge key={id} tone="accent">{planName.get(id) ?? `#${id}`}</Badge>)}</span>
      ),
    },
    { key: 'sold', title: '已售', render: (p) => `${p.sold} 单` },
    { key: 'show', title: '上架', render: (p) => <Switch checked={p.show} onChange={(v) => toggle(p, v)} /> },
    {
      key: 'actions', title: '操作', render: (p) => (
        <span className="row" style={{ gap: 4 }}>
          <Button size="sm" variant="ghost" icon={<Pencil size={14} />} onClick={() => setEditing(p)}>编辑</Button>
          <Button size="sm" variant="ghost" icon={<Trash2 size={14} />} aria-label={`删除 ${p.name}`} onClick={() => remove(p)} />
        </span>
      ),
    },
  ];
  const { month, total } = data.stats;

  return (
    <>
      <PageHeader title="流量加油包" description="卖给本期流量快用完或已用完的用户，按 GB 购买，不改套餐和到期时间。"
        actions={<Button icon={<Plus size={15} />} onClick={() => setEditing('new')}>添加加油包</Button>} />
      <div className="kpi-strip kpi-strip-4">
        <div className="kpi-mini"><span><CalendarDays size={14} />近 30 天销售额</span><b>{formatCents(month.amount)}</b><small className="kpi-mini-sub">含余额支付</small></div>
        <div className="kpi-mini"><span><Receipt size={14} />近 30 天订单</span><b>{month.count}</b><small className="kpi-mini-sub">共 {month.gb} GB</small></div>
        <div className="kpi-mini"><span><Users size={14} />近 30 天购买人数</span><b>{month.users}</b><small className="kpi-mini-sub">按用户去重</small></div>
        <div className="kpi-mini"><span><Fuel size={14} />累计</span><b>{formatCents(total.amount)}</b><small className="kpi-mini-sub">{total.count} 单，{total.gb} GB</small></div>
      </div>
      <RulesCard settings={data.settings} hasPacks={data.packs.some((p) => p.show)} onSaved={reload} />
      <Card padded={false} title={<span style={{ padding: '0 4px' }}>加油包</span>} className="tp-list">
        <DataTable columns={columns} rows={data.packs} rowKey={(p) => p.id} loading={loading}
          empty={<Empty title="还没有加油包" description="添加后用户在首页就能看到购买入口" icon={<Fuel size={22} />} />} />
      </Card>
      {editing && <PackForm key={editing === 'new' ? 'new' : editing.id} pack={editing === 'new' ? null : editing} plans={data.plans}
        onClose={() => setEditing(null)} onSaved={() => { setEditing(null); reload(); }} />}
    </>
  );
}
