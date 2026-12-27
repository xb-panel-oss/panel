/**
 * 多管理员权限：后端按模块授权（App\Support\AdminPermission），前端据此隐藏菜单、拦截页面。
 * 超级管理员 super=true，拥有全部模块，并且能进「管理员与权限」等仅限超级管理员的页面。
 */
export type ModuleKey = 'dashboard' | 'users' | 'orders' | 'tickets' | 'finance' | 'servers' | 'content' | 'mail' | 'system';

export interface AdminPerm {
  id: number;
  email: string;
  super: boolean;
  modules: string[];
}

/** 页面路径 → 所需模块；'super' 表示只有超级管理员；null 表示所有管理员都能进 */
const PATH_RULES: Array<[string, ModuleKey | 'super' | null]> = [
  ['/screen', 'dashboard'],
  ['/analytics', 'dashboard'],
  ['/alerts', null],
  ['/security', null],
  ['/users', 'users'],
  ['/capacity', 'users'],
  ['/risk', 'users'],
  ['/share-guard', 'users'],
  ['/traffic-reset-logs', 'users'],
  ['/orders', 'orders'],
  ['/tickets', 'tickets'],
  ['/coupons', 'finance'],
  ['/gift-cards', 'finance'],
  ['/invite-rewards', 'finance'],
  ['/commission', 'finance'],
  ['/balance-logs', 'finance'],
  ['/recharge', 'finance'],
  ['/traffic-packs', 'finance'],
  ['/plans', 'servers'],
  ['/nodes', 'servers'],
  ['/server-trend', 'servers'],
  ['/speed-limit', 'servers'],
  ['/speedtest-app', 'servers'],
  ['/machines', 'servers'],
  ['/vps', 'servers'],
  ['/server-groups', 'servers'],
  ['/routes', 'servers'],
  ['/activities', 'content'],
  ['/checkin', 'content'],
  ['/lottery', 'content'],
  ['/marketing', 'content'],
  ['/campaign', 'content'],
  ['/notices', 'content'],
  ['/knowledge', 'content'],
  ['/mail-templates', 'mail'],
  ['/mail-log', 'mail'],
  ['/settings', 'system'],
  ['/payments', 'system'],
  ['/themes', 'system'],
  ['/plugins', 'system'],
  ['/system', 'system'],
  ['/admins', 'super'],
  ['/backups', 'super'],
];

export function ruleForPath(path: string): ModuleKey | 'super' | null {
  if (path === '/' || path === '') return 'dashboard';
  for (const [prefix, rule] of PATH_RULES) {
    if (path === prefix || path.startsWith(prefix + '/') || path.startsWith(prefix + '?')) return rule;
  }
  return null;
}

export function canAccessPath(perm: AdminPerm | null, path: string): boolean {
  if (!perm || perm.super) return true;
  const rule = ruleForPath(path);
  if (rule === null) return true;
  if (rule === 'super') return false;
  return perm.modules.includes(rule);
}

export function hasModule(perm: AdminPerm | null, module: ModuleKey): boolean {
  return !perm || perm.super || perm.modules.includes(module);
}

/** 没有仪表盘权限的管理员登录后先去的页面 */
export const HOME_CANDIDATES = ['/', '/tickets', '/users', '/orders', '/nodes', '/coupons', '/notices', '/mail-log', '/settings', '/alerts'];

export function homePath(perm: AdminPerm | null): string {
  return HOME_CANDIDATES.find((p) => canAccessPath(perm, p)) ?? '/alerts';
}
