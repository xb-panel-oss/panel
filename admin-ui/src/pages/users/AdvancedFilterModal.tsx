import { useState } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { Modal } from '../../components/feedback';
import { Button, Input, Select } from '../../components/ui';
import type { Plan } from '../../lib/types';
import { ADV_FIELDS, OP_LABEL, type AdvCondition } from './filters';

export function AdvancedFilterModal({ initial, plans, onClose, onApply }: { initial: AdvCondition[]; plans: Plan[]; onClose: () => void; onApply: (c: AdvCondition[]) => void }) {
  const [rows, setRows] = useState<AdvCondition[]>(initial.length ? initial : [{ field: 'email', op: 'contains', value: '' }]);

  const update = (i: number, patch: Partial<AdvCondition>) => {
    setRows((rs) =>
      rs.map((r, j) => {
        if (j !== i) return r;
        const next = { ...r, ...patch };
        if (patch.field && patch.field !== r.field) {
          const f = ADV_FIELDS.find((x) => x.id === patch.field)!;
          next.op = f.ops[0];
          next.value = f.type === 'boolean' || f.type === 'banned' ? '1' : '';
        }
        return next;
      }),
    );
  };

  const valueInput = (r: AdvCondition, i: number) => {
    const f = ADV_FIELDS.find((x) => x.id === r.field)!;
    switch (f.type) {
      case 'plan':
        return (
          <Select value={r.value} onChange={(e) => update(i, { value: e.target.value })} aria-label="值">
            <option value="">选择套餐</option>
            {plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </Select>
        );
      case 'banned':
        return (
          <Select value={r.value} onChange={(e) => update(i, { value: e.target.value })} aria-label="值">
            <option value="0">正常</option>
            <option value="1">封禁</option>
          </Select>
        );
      case 'boolean':
        return (
          <Select value={r.value} onChange={(e) => update(i, { value: e.target.value })} aria-label="值">
            <option value="1">是</option>
            <option value="0">否</option>
          </Select>
        );
      case 'date':
        return <Input type="date" value={r.value} onChange={(e) => update(i, { value: e.target.value })} aria-label="值" />;
      case 'gb':
        return <Input type="number" min={0} step="any" value={r.value} suffix="GB" onChange={(e) => update(i, { value: e.target.value })} aria-label="值" />;
      case 'number':
        return <Input type="number" value={r.value} onChange={(e) => update(i, { value: e.target.value })} aria-label="值" />;
      default:
        return <Input value={r.value} onChange={(e) => update(i, { value: e.target.value })} placeholder="输入值" aria-label="值" />;
    }
  };

  return (
    <Modal
      open
      title="高级筛选"
      subtitle="多个条件同时满足（且）"
      onClose={onClose}
      width={640}
      footer={
        <>
          <Button variant="ghost" onClick={() => onApply([])}>清除全部条件</Button>
          <span className="grow" />
          <Button onClick={onClose}>取消</Button>
          <Button variant="primary" onClick={() => onApply(rows.filter((r) => r.value !== ''))}>应用筛选</Button>
        </>
      }
    >
      <div className="stack" style={{ gap: 10 }}>
        {rows.map((r, i) => {
          const f = ADV_FIELDS.find((x) => x.id === r.field)!;
          return (
            <div key={i} className="row" style={{ alignItems: 'stretch', flexWrap: 'wrap' }}>
              <Select value={r.field} onChange={(e) => update(i, { field: e.target.value })} style={{ width: 140 }} aria-label="字段">
                {ADV_FIELDS.map((x) => <option key={x.id} value={x.id}>{x.label}</option>)}
              </Select>
              <Select value={r.op} onChange={(e) => update(i, { op: e.target.value })} style={{ width: 90 }} aria-label="条件">
                {f.ops.map((o) => <option key={o} value={o}>{OP_LABEL[o]}</option>)}
              </Select>
              <div className="grow" style={{ minWidth: 160 }}>{valueInput(r, i)}</div>
              <button className="icon-btn" aria-label="删除条件" onClick={() => setRows((rs) => rs.filter((_, j) => j !== i))}>
                <Trash2 size={16} />
              </button>
            </div>
          );
        })}
        <div>
          <Button size="sm" variant="ghost" icon={<Plus size={14} />} onClick={() => setRows((rs) => [...rs, { field: 'email', op: 'contains', value: '' }])}>
            添加条件
          </Button>
        </div>
      </div>
    </Modal>
  );
}
