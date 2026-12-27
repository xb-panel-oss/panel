import { useNavigate } from 'react-router-dom';
import { CheckCircle2, Copy, XCircle } from 'lucide-react';
import { Drawer, useFeedback } from '../../components/feedback';
import { Badge, Button, Empty, KV, Spinner } from '../../components/ui';
import { api } from '../../lib/api';
import { useAsync } from '../../lib/hooks';
import { copyText, formatCents, formatDate } from '../../lib/format';
import { COMMISSION_STATUS, ORDER_STATUS, ORDER_TYPE, periodLabel, type Order } from '../../lib/types';
import { couponSourceText } from './coupon';
import { useOrderActions } from './actions';

export function OrderDrawer({ id, onClose, onChanged }: { id: number; onClose: () => void; onChanged: () => void }) {
  const fb = useFeedback();
  const navigate = useNavigate();
  const { data, loading, reload } = useAsync((signal) => api.post<{ data: Order }>('/order/detail', { id }, { signal }).then((r) => r.data), [id]);
  const actions = useOrderActions(() => {
    reload();
    onChanged();
  });
  const o = data;

  return (
    <Drawer
      open
      onClose={onClose}
      width={600}
      title="订单详情"
      subtitle={o && <span className="mono">{o.trade_no}</span>}
      footer={
        o && (o.status === 0 || (o.status === 3 && o.commission_status === 0 && o.commission_balance > 0)) ? (
          <>
            {o.status === 0 && (
              <>
                <Button variant="danger-ghost" icon={<XCircle size={15} />} onClick={() => actions.cancel(o)}>取消订单</Button>
                <Button variant="primary" icon={<CheckCircle2 size={15} />} onClick={() => actions.markPaid(o)}>标记为已支付</Button>
              </>
            )}
            {o.status === 3 && o.commission_status === 0 && o.commission_balance > 0 && (
              <>
                <Button variant="danger-ghost" onClick={() => actions.setCommission(o, 3)}>佣金无效</Button>
                <Button variant="primary" onClick={() => actions.setCommission(o, 1)}>确认发放佣金</Button>
              </>
            )}
          </>
        ) : undefined
      }
    >
      {!o ? (
        loading ? <Spinner /> : <Empty title="订单不存在" />
      ) : (
        <>
          <div className="row" style={{ gap: 8, marginBottom: 8 }}>
            <Badge tone={ORDER_STATUS[o.status]?.tone} dot>{ORDER_STATUS[o.status]?.label}</Badge>
            <Badge>{ORDER_TYPE[o.type] ?? o.type}</Badge>
            <span className="grow" />
            <Button size="sm" variant="ghost" icon={<Copy size={14} />} onClick={async () => ((await copyText(o.trade_no)) ? fb.success('订单号已复制') : fb.error('复制失败'))}>复制订单号</Button>
          </div>
          <div className="section-title">基本信息</div>
          <KV
            items={[
              ['用户', o.user ? <a href="#" onClick={(e) => { e.preventDefault(); navigate(`/users?q=${encodeURIComponent(o.user!.email)}`); }}>{o.user.email}</a> : `#${o.user_id}`],
              ['套餐', o.plan?.name ?? '-'],
              o.pack_gb ? ['加油包', `${o.pack_gb} GB`] : ['周期', periodLabel(o.period)],
              ['回调单号', o.callback_no ? <span className="mono">{o.callback_no}</span> : '-'],
            ]}
          />
          <div className="section-title">金额</div>
          <KV
            items={[
              ['实付金额', <b>{formatCents(o.total_amount)}</b>],
              ['余额支付', formatCents(o.balance_amount ?? 0)],
              ['优惠金额', formatCents(o.discount_amount ?? 0)],
              ['折抵金额', formatCents(o.surplus_amount ?? 0)],
              ['退回金额', formatCents(o.refund_amount ?? 0)],
              ['手续费', formatCents(o.handling_amount ?? 0)],
            ]}
          />
          {o.coupon && (
            <>
              <div className="section-title">优惠码</div>
              <KV
                items={[
                  ['券码', o.coupon.code ? (
                    <span className="row" style={{ gap: 4 }}>
                      <code className="code-chip">{o.coupon.code}</code>
                      <button className="icon-btn icon-btn-xs" aria-label="复制券码" onClick={async () => ((await copyText(o.coupon!.code!)) ? fb.success('券码已复制') : fb.error('复制失败'))}><Copy size={13} /></button>
                    </span>
                  ) : `#${o.coupon.id}`],
                  ['来源', couponSourceText(o.coupon)],
                  !!o.coupon.name && ['名称', o.coupon.name],
                  o.coupon.value != null && ['优惠方式', o.coupon.type === 1 ? `减 ${formatCents(o.coupon.value)}` : `减 ${o.coupon.value}%`],
                ]}
              />
            </>
          )}
          <div className="section-title">时间</div>
          <KV items={[['创建时间', formatDate(o.created_at)], ['更新时间', formatDate(o.updated_at)], ['支付时间', formatDate(o.paid_at ?? null)]]} />
          {(o.commission_balance > 0 || o.invite_user_id) && (
            <>
              <div className="section-title">佣金</div>
              <KV
                items={[
                  ['邀请人', o.invite_user ? `${o.invite_user.email}（#${o.invite_user.id}）` : o.invite_user_id ? `#${o.invite_user_id}` : '-'],
                  ['佣金状态', <Badge tone={COMMISSION_STATUS[o.commission_status]?.tone}>{COMMISSION_STATUS[o.commission_status]?.label ?? o.commission_status}</Badge>],
                  ['佣金金额', formatCents(o.commission_balance)],
                  ['实际发放', formatCents(o.actual_commission_balance ?? 0)],
                ]}
              />
            </>
          )}
          {!!o.surplus_orders?.length && (
            <>
              <div className="section-title">被折抵的订单</div>
              <ul className="rank-list">
                {o.surplus_orders.map((s) => (
                  <li key={s.id} className="rank-item" style={{ gridTemplateColumns: 'minmax(0,1fr) auto auto' }}>
                    <span className="mono ellipsis">{s.trade_no}</span>
                    <span>{formatCents(s.total_amount)}</span>
                    <span className="muted small">{formatDate(s.created_at, false)}</span>
                  </li>
                ))}
              </ul>
            </>
          )}
          {o.status === 0 && <p className="small muted" style={{ marginTop: 16 }}>标记为已支付后，系统会自动完成开通。</p>}
        </>
      )}
    </Drawer>
  );
}
