import type { OrderCoupon } from '../../lib/types';

/** 优惠码来源的一行文字，如「好友邀请码 · alice@example.com」；公共码用在多处时用顿号连接 */
export function couponSourceText(c: OrderCoupon): string {
  return c.sources.map((s) => (s.detail ? `${s.label} · ${s.detail}` : s.label)).join('、');
}
