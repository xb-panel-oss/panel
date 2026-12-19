// 后台接口请求封装。
// 约定与旧后台（public/assets/admin，上游预编译产物）保持一致：
// - 管理接口前缀：/api/v2/{secure_path}/...；通用接口（登录、user/info）前缀：/api/v2/...
// - token 存在 localStorage['XBOARD_ACCESS_TOKEN']，值为 JSON {value, time, expire}，
//   value 是登录接口返回的 auth_data（形如 "Bearer xxx"），直接作为 Authorization 头。
//   两个后台共用这一份登录态，可以来回切换。
// - 响应：成功时 HTTP 200，body 为 {data, ...}；失败时 HTTP 4xx/5xx，body 带 message。

export const TOKEN_KEY = 'XBOARD_ACCESS_TOKEN';
const TOKEN_TTL_SECONDS = 259200; // 与旧后台一致：3 天

export interface AppSettings {
  title: string;
  secure_path: string;
  version?: string;
  logo?: string;
}

export function getSettings(): AppSettings {
  const s = (window as any).settings ?? {};
  return {
    title: s.title || 'Xboard',
    secure_path: s.secure_path || '',
    version: s.version,
    logo: s.logo,
  };
}

export function getToken(): string | null {
  const raw = localStorage.getItem(TOKEN_KEY);
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw) as { value?: string; expire?: number | null };
    if (parsed.expire != null && parsed.expire <= Date.now()) {
      localStorage.removeItem(TOKEN_KEY);
      return null;
    }
    return parsed.value || null;
  } catch {
    localStorage.removeItem(TOKEN_KEY);
    return null;
  }
}

export function setToken(authData: string): void {
  localStorage.setItem(
    TOKEN_KEY,
    JSON.stringify({ value: authData, time: Date.now(), expire: Date.now() + TOKEN_TTL_SECONDS * 1000 }),
  );
}

export function clearToken(): void {
  localStorage.removeItem(TOKEN_KEY);
}

export class ApiError extends Error {
  status: number;
  body: any;
  constructor(message: string, status: number, body: any) {
    super(message);
    this.status = status;
    this.body = body;
  }
}

type Listener = () => void;
const unauthorizedListeners = new Set<Listener>();
export function onUnauthorized(fn: Listener): () => void {
  unauthorizedListeners.add(fn);
  return () => unauthorizedListeners.delete(fn);
}

/** 管理员开了两步验证、当前登录还没输验证码时，后台接口返回 403 + two_factor_required */
const twoFactorListeners = new Set<Listener>();
export function onTwoFactorRequired(fn: Listener): () => void {
  twoFactorListeners.add(fn);
  return () => twoFactorListeners.delete(fn);
}

const STATUS_MESSAGES: Record<number, string> = {
  401: '登录已过期，请重新登录',
  403: '没有权限，请用管理员账号登录',
  404: '接口不存在',
  422: '提交的数据有误',
  429: '请求太频繁，请稍后再试',
  500: '服务器出错了',
};

function firstValidationError(body: any): string | null {
  const errors = body?.errors;
  if (errors && typeof errors === 'object') {
    for (const v of Object.values(errors)) {
      if (Array.isArray(v) && v.length) return String(v[0]);
    }
  }
  return null;
}

export interface RequestOptions {
  /** 不加 secure_path 前缀（登录、user/info 等通用接口） */
  raw?: boolean;
  params?: Record<string, unknown>;
  /** 期望拿到文件下载（CSV 导出） */
  blob?: boolean;
  /** 成功时允许空响应体（如 coupon/update 成功时不返回内容） */
  allowEmpty?: boolean;
  signal?: AbortSignal;
}

function buildQuery(params?: Record<string, unknown>): string {
  if (!params) return '';
  const qs = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null || v === '') continue;
    qs.append(k, String(v));
  }
  const s = qs.toString();
  return s ? `?${s}` : '';
}

export function apiUrl(path: string, raw = false): string {
  const prefix = raw ? '/api/v2' : `/api/v2/${getSettings().secure_path}`;
  return prefix + path;
}

async function request<T>(method: 'GET' | 'POST', path: string, body?: unknown, opts: RequestOptions = {}): Promise<T> {
  const isForm = body instanceof FormData;
  const headers: Record<string, string> = { 'Content-Language': 'zh-CN' };
  // 上传文件时让浏览器自己带 multipart 边界
  if (!isForm) headers['Content-Type'] = 'application/json';
  else headers.Accept = 'application/json'; // 校验失败时让 Laravel 返回 JSON 而不是重定向
  const token = getToken();
  if (token) headers.Authorization = token;

  const res = await fetch(apiUrl(path, opts.raw) + buildQuery(opts.params), {
    method,
    headers,
    body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    signal: opts.signal,
  });

  if (opts.blob && res.ok) {
    const type = res.headers.get('Content-Type') || '';
    if (!type.includes('application/json')) return (await res.blob()) as unknown as T;
  }

  let json: any = null;
  try {
    json = await res.json();
  } catch {
    json = null;
  }

  if (!res.ok) {
    if (res.status === 403 && json?.two_factor_required) {
      twoFactorListeners.forEach((fn) => fn());
    } else if (res.status === 401 || (res.status === 403 && !json?.forbidden)) {
      if (res.status === 401) clearToken();
      unauthorizedListeners.forEach((fn) => fn());
    }
    const msg = firstValidationError(json) || json?.message || STATUS_MESSAGES[res.status] || `请求失败（${res.status}）`;
    throw new ApiError(msg, res.status, json);
  }
  if (json === null && opts.allowEmpty) return {} as T;
  if (json === null) throw new ApiError('服务器返回了无法解析的内容', res.status, null);
  // ApiResponse::fail 的部分错误码（如 200002）会以 HTTP 200 返回，靠 status 字段区分
  if (json && json.status === 'fail') {
    throw new ApiError(json.message || '操作失败', res.status, json);
  }
  return json as T;
}

export const api = {
  get: <T = any>(path: string, opts?: RequestOptions) => request<T>('GET', path, undefined, opts),
  post: <T = any>(path: string, body?: unknown, opts?: RequestOptions) => request<T>('POST', path, body ?? {}, opts),
  /** 上传单个文件（主题包、插件包），字段名与旧后台一致为 file */
  upload: <T = any>(path: string, file: File, opts?: RequestOptions) => {
    const form = new FormData();
    form.append('file', file);
    return request<T>('POST', path, form, opts);
  },
};

/** 分页接口的返回：{ data: [...], total } */
export interface Paged<T> {
  data: T[];
  total: number;
}

/** 普通接口的返回：{ data } */
export interface Wrapped<T> {
  data: T;
}

export function downloadBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
