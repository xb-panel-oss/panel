import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import { api, clearToken, getToken, onTwoFactorRequired, onUnauthorized, setToken } from './api';
import type { AdminPerm } from './permissions';

export interface AdminProfile {
  email: string;
  avatar_url?: string;
}

interface AuthState {
  token: string | null;
  profile: AdminProfile | null;
  /** 当前管理员的权限；还没加载完时为 null（按全部可见处理） */
  perm: AdminPerm | null;
  /** 权限加载中（登录后的第一次） */
  permLoading: boolean;
  /** 已登录但还没输两步验证码 */
  twoFactorPending: boolean;
  login: (email: string, password: string) => Promise<void>;
  verifyTwoFactor: (code: string) => Promise<void>;
  logout: () => void;
}

const AuthContext = createContext<AuthState | null>(null);

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth 必须在 AuthProvider 内使用');
  return ctx;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setTokenState] = useState<string | null>(() => getToken());
  const [profile, setProfile] = useState<AdminProfile | null>(null);
  const [twoFactorPending, setTwoFactorPending] = useState(false);
  const [perm, setPerm] = useState<AdminPerm | null>(null);
  const [permLoading, setPermLoading] = useState(() => !!getToken());

  useEffect(() => onUnauthorized(() => setTokenState(getToken())), []);
  useEffect(() => onTwoFactorRequired(() => setTwoFactorPending(true)), []);

  useEffect(() => {
    if (!token) {
      setProfile(null);
      return;
    }
    let alive = true;
    api
      .get<{ data: AdminProfile }>('/user/info', { raw: true })
      .then((r) => alive && setProfile(r.data))
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, [token]);

  // 两步验证通过后再取权限（没通过时后台接口都会被拦）
  useEffect(() => {
    if (!token || twoFactorPending) {
      setPerm(null);
      setPermLoading(false);
      return;
    }
    let alive = true;
    setPermLoading(true);
    api
      .get<{ data: AdminPerm }>('/security/me')
      // 老后端或异常返回时按全部可见处理，接口本身仍会做权限校验
      .then((r) => alive && setPerm(r?.data && typeof r.data === 'object' && Array.isArray(r.data.modules) ? r.data : null))
      .catch(() => undefined)
      .finally(() => alive && setPermLoading(false));
    return () => {
      alive = false;
    };
  }, [token, twoFactorPending]);

  const login = useCallback(async (email: string, password: string) => {
    const r = await api.post<{ data: { auth_data: string; is_admin: number | boolean; two_factor_required?: boolean } }>(
      '/passport/auth/login',
      { email, password },
      { raw: true },
    );
    if (!r.data?.is_admin) {
      throw new Error('该账号不是管理员，无法登录后台');
    }
    setToken(r.data.auth_data);
    setTwoFactorPending(!!r.data.two_factor_required);
    setTokenState(r.data.auth_data);
  }, []);

  const verifyTwoFactor = useCallback(async (code: string) => {
    await api.post('/security/2fa/verify', { code });
    setTwoFactorPending(false);
  }, []);

  const logout = useCallback(() => {
    clearToken();
    setTwoFactorPending(false);
    setTokenState(null);
  }, []);

  return <AuthContext.Provider value={{ token, profile, perm, permLoading, twoFactorPending, login, verifyTwoFactor, logout }}>{children}</AuthContext.Provider>;
}
