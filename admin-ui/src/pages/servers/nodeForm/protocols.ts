/**
 * 节点协议配置：默认值、选项和工具函数。
 * 默认值与旧后台表单（zod schema 的 default）一致，新建节点时 protocol_settings 从这里开始。
 */

export type Settings = Record<string, any>;

const ECH = { enabled: false, config: '', query_server_name: '', key: '' };
const TLS_SETTINGS = { server_name: '', allow_insecure: false, ech: ECH };
const UTLS = { enabled: false, fingerprint: 'chrome' };
const MULTIPLEX = { enabled: false, protocol: 'smux', max_connections: 4, padding: false, brutal: { enabled: false, up_mbps: 100, down_mbps: 100 } };
const REALITY = { server_port: 443, server_name: '', allow_insecure: false, public_key: '', private_key: '', short_id: '' };

export const PROTOCOL_DEFAULTS: Record<string, Settings> = {
  shadowsocks: { cipher: 'aes-128-gcm', plugin: '', plugin_opts: '' },
  vmess: { tls: 0, tls_settings: TLS_SETTINGS, utls: UTLS, network: 'tcp', network_settings: {}, multiplex: MULTIPLEX },
  vless: {
    tls: 0, tls_settings: TLS_SETTINGS, utls: UTLS, reality_settings: { ...REALITY, fingerprint: 'chrome' }, network: 'tcp', network_settings: {},
    flow: '', multiplex: MULTIPLEX, encryption: { enabled: false, encryption: '', decryption: '' },
  },
  trojan: { tls: 1, tls_settings: TLS_SETTINGS, server_name: '', allow_insecure: false, reality_settings: REALITY, utls: UTLS, network: 'tcp', network_settings: {}, multiplex: MULTIPLEX },
  hysteria: { version: 2, alpn: 'h2', obfs: { open: false, type: 'salamander', password: '' }, tls: TLS_SETTINGS, bandwidth: { up: null, down: null } },
  tuic: { version: 5, congestion_control: 'bbr', alpn: ['h3'], udp_relay_mode: 'native', tls: TLS_SETTINGS },
  anytls: { padding_scheme: [], tls: TLS_SETTINGS },
  socks: {},
  http: { tls: 0, tls_settings: TLS_SETTINGS },
  naive: { tls: 0, tls_settings: TLS_SETTINGS },
  mieru: { transport: 'TCP', traffic_pattern: '' },
};

/** 哪些协议有 TLS 证书配置（cert_config）、多路复用、uTLS，与旧后台一致 */
export const HAS_CERT = new Set(['vmess', 'vless', 'trojan', 'hysteria', 'tuic', 'anytls', 'http', 'naive']);
export const HAS_MULTIPLEX = new Set(['vmess', 'vless', 'trojan']);
export const HAS_UTLS = new Set(['vmess', 'vless', 'trojan']);
/** 后端支持固定凭证（转售上游节点）的协议 */
export const HAS_FIXED_UUID = new Set(['vmess', 'vless', 'trojan', 'hysteria', 'tuic']);

export const SS_CIPHERS = ['aes-128-gcm', 'aes-192-gcm', 'aes-256-gcm', 'chacha20-ietf-poly1305', '2022-blake3-aes-128-gcm', '2022-blake3-aes-256-gcm', '2022-blake3-chacha20-poly1305'];
export const SS_PLUGINS = [
  { value: '', label: '不使用' }, { value: 'obfs', label: 'Simple Obfs' }, { value: 'v2ray-plugin', label: 'V2Ray Plugin' }, { value: 'gost-plugin', label: 'Gost Plugin' },
  { value: 'shadow-tls', label: 'Shadow TLS' }, { value: 'restls', label: 'ResTLS' }, { value: 'kcptun', label: 'KCPTun' },
];
export const SS_PLUGIN_HINTS: Record<string, string> = {
  obfs: '例如 obfs=http;obfs-host=www.bing.com;path=/',
  'v2ray-plugin': 'WebSocket：mode=websocket;host=mydomain.me;path=/;tls=true；QUIC：mode=quic;host=mydomain.me',
  'gost-plugin': '例如 mode=websocket;host=mydomain.me;path=/;tls=true',
  'shadow-tls': '例如 host=cloud.tencent.com;password=auth_password;version=3',
  restls: '例如 host=www.microsoft.com;password=auth_password;version-hint=tls13;restls-script=300?100<1,400~100',
  kcptun: '例如 key=psk;crypt=aes-128-gcm;mode=fast;mtu=1350',
};
export const FINGERPRINTS = ['chrome', 'firefox', 'safari', 'ios', 'edge', 'random'];
export const VLESS_FLOWS = ['', 'xtls-rprx-direct', 'xtls-rprx-splice', 'xtls-rprx-vision'];

const NETWORKS_BASE = [
  { value: 'tcp', label: 'TCP' }, { value: 'ws', label: 'WebSocket' }, { value: 'grpc', label: 'gRPC' }, { value: 'h2', label: 'HTTP/2' },
  { value: 'httpupgrade', label: 'HttpUpgrade' }, { value: 'xhttp', label: 'XHTTP' },
];
export function networkOptions(type: string) {
  return type === 'vless' ? [...NETWORKS_BASE.slice(0, 4), { value: 'kcp', label: 'mKCP' }, ...NETWORKS_BASE.slice(4)] : NETWORKS_BASE;
}

/** 传输配置模板（与旧后台「使用模板」按钮一致） */
export const NETWORK_TEMPLATES: Record<string, Array<{ label: string; content: unknown }>> = {
  tcp: [
    { label: 'TCP', content: { acceptProxyProtocol: false, header: { type: 'none' } } },
    { label: 'TCP + HTTP', content: { acceptProxyProtocol: false, header: { type: 'http', request: { version: '1.1', method: 'GET', path: ['/'], headers: { Host: ['www.example.com'] } }, response: { version: '1.1', status: '200', reason: 'OK' } } } },
  ],
  grpc: [{ label: 'gRPC', content: { serviceName: 'GunService' } }],
  ws: [{ label: 'WebSocket', content: { path: '/', headers: { Host: 'v2ray.com' } } }],
  h2: [{ label: 'HTTP/2', content: { path: '/', host: ['www.google.com'] } }],
  httpupgrade: [{ label: 'HttpUpgrade', content: { acceptProxyProtocol: false, path: '/', host: 'xray.com', headers: { key: 'value' } } }],
  xhttp: [{
    label: 'XHTTP',
    content: {
      host: 'example.com', path: '/yourpath', mode: 'auto',
      extra: {
        headers: {}, xPaddingBytes: '100-1000', noGRPCHeader: false, noSSEHeader: false, scMaxEachPostBytes: 1000000, scMinPostsIntervalMs: 30, scMaxBufferedPosts: 30,
        xmux: { maxConcurrency: '16-32', maxConnections: 0, cMaxReuseTimes: '64-128', cMaxLifetimeMs: 0, hMaxRequestTimes: '800-900', hKeepAlivePeriod: 0 },
        downloadSettings: { address: '', port: 443, network: 'xhttp', security: 'tls', tlsSettings: {}, xhttpSettings: { path: '/yourpath' }, sockopt: {} },
      },
    },
  }],
};

export const ANYTLS_DEFAULT_PADDING = ['stop=8', '0=30-30', '1=100-400', '2=400-500,c,500-1000,c,500-1000,c,500-1000,c,500-1000', '3=9-9,500-1000', '4=500-1000', '5=500-1000', '6=500-1000', '7=500-1000'];

export const CERT_MODES = [
  { value: 'none', label: '不配置', desc: '未启用 TLS 证书配置' },
  { value: 'self', label: '自签名', desc: '仅需填写域名，证书由节点后端自动生成（10 年有效期）' },
  { value: 'http', label: 'HTTP-01', desc: '需要 80 端口可正常访问以完成认证' },
  { value: 'dns', label: 'DNS-01', desc: '通过 DNS 解析记录认证，支持申请泛域名证书' },
  { value: 'file', label: '推送内容', desc: '直接把证书内容下发到节点' },
];
export const CERT_DEFAULTS = { cert_mode: 'none', domain: '', email: '', dns_provider: '', dns_env: {}, http_port: 80, cert_content: '', key_content: '' };

const isObj = (v: unknown): v is Settings => typeof v === 'object' && v !== null && !Array.isArray(v);

/** 用默认值补齐缺的键（已有值不覆盖），对象逐层合并 */
export function withDefaults(value: unknown, defaults: Settings): Settings {
  const out: Settings = isObj(value) ? { ...value } : {};
  for (const [k, d] of Object.entries(defaults)) {
    if (isObj(d)) out[k] = withDefaults(out[k], d);
    else if (out[k] === undefined || out[k] === null) out[k] = Array.isArray(d) ? [...d] : d;
  }
  return out;
}

export function getPath(obj: Settings, path: string): any {
  return path.split('.').reduce<any>((o, k) => (o == null ? undefined : o[k]), obj);
}

export function setPath(obj: Settings, path: string, value: unknown): Settings {
  const [head, ...rest] = path.split('.');
  if (!rest.length) return { ...obj, [head]: value };
  return { ...obj, [head]: setPath(isObj(obj[head]) ? obj[head] : {}, rest.join('.'), value) };
}

const b64url = (bytes: Uint8Array) => btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

/** 生成 Reality 用的 X25519 密钥对（base64url，无填充，与旧后台 / xray x25519 格式一致） */
export async function generateRealityKeyPair(): Promise<{ privateKey: string; publicKey: string }> {
  const pair = (await crypto.subtle.generateKey({ name: 'X25519' }, true, ['deriveBits'])) as CryptoKeyPair;
  const pub = new Uint8Array(await crypto.subtle.exportKey('raw', pair.publicKey));
  const pkcs8 = new Uint8Array(await crypto.subtle.exportKey('pkcs8', pair.privateKey));
  return { privateKey: b64url(pkcs8.slice(pkcs8.length - 32)), publicKey: b64url(pub) };
}

/** Short ID：2~16 位十六进制，长度为偶数（与旧后台一致） */
export function generateShortId(): string {
  const len = 2 * Math.floor(8 * Math.random()) + 2;
  const bytes = crypto.getRandomValues(new Uint8Array(len / 2));
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('').slice(0, len);
}

export function randomPassword(len = 16): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  return Array.from(crypto.getRandomValues(new Uint8Array(len)), (b) => chars[b % chars.length]).join('');
}

/** Mieru 流量模式：随机生成（算法与旧后台一致：protobuf 编码后 base64） */
export function generateMieruPattern(): string {
  const a = Math.floor(101 * Math.random()) + 100;
  const b = Math.floor(201 * Math.random()) + 400;
  const varint = (n: number) => {
    const out: number[] = [];
    while (n >= 128) {
      out.push((n & 127) | 128);
      n >>>= 7;
    }
    out.push(n);
    return out;
  };
  const inner = [8, ...varint(a), 16, ...varint(b)];
  const bytes = [10, ...varint(inner.length), ...inner];
  return btoa(String.fromCharCode(...bytes));
}
