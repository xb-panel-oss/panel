import { useFeedback } from '../../components/feedback';
import { api } from '../../lib/api';
import { formatCents } from '../../lib/format';
import type { Order } from '../../lib/types';

/** 订单的几个操作，列表和详情共用。参数与旧后台一致。 */
export function useOrderActions(onDone: () => void) {
  const fb = useFeedback();

  const markPaid = async (o: Order) => {
    const ok = await fb.confirm({
      title: '标记为已支付？',
      description: <>订单 {formatCents(o.total_amount)} 将被视为已收款，系统会自动为用户开通套餐。请确认已经实际收到款项。</>,
      confirmText: '标记已支付',
    });
    if (!ok) return;
    try {
      await api.post('/order/paid', { trade_no: o.trade_no });
      fb.success('已标记为已支付，系统正在开通');
      onDone();
    } catch (e) {
      fb.error(e);
    }
  };

  const cancel = async (o: Order) => {
    const ok = await fb.confirm({ title: '取消订单？', description: '取消后用户需要重新下单；如有余额抵扣会退回。', confirmText: '取消订单', danger: true });
    if (!ok) return;
    try {
      await api.post('/order/cancel', { trade_no: o.trade_no });
      fb.success('订单已取消');
      onDone();
    } catch (e) {
      fb.error(e);
    }
  };

  /** 1 = 确认发放（发放中），3 = 无效 */
  const setCommission = async (o: Order, status: 1 | 3) => {
    const ok = await fb.confirm({
      title: status === 1 ? '确认发放佣金？' : '将佣金标记为无效？',
      description: status === 1 ? <>佣金 {formatCents(o.commission_balance)} 将进入发放流程，由系统计入邀请人佣金余额。</> : '标记无效后邀请人不会获得这笔佣金。',
      confirmText: status === 1 ? '确认发放' : '标记无效',
      danger: status === 3,
    });
    if (!ok) return;
    try {
      await api.post('/order/update', { trade_no: o.trade_no, commission_status: status });
      fb.success('佣金状态已更新');
      onDone();
    } catch (e) {
      fb.error(e);
    }
  };

  return { markPaid, cancel, setCommission };
}
