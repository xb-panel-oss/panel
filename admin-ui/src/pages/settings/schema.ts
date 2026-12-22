// 系统配置的字段定义。分组键与 config/fetch?key= 一致，字段键与 ConfigSave 的校验规则一致。
// 文案沿用旧后台 zh-CN 语言包；旧后台没渲染、后端也没用到的字段（device_limit_mode 等）不列出。

export type FieldType =
  | 'text'
  | 'textarea'
  | 'url'
  | 'number'
  | 'switch'
  | 'select'
  | 'secret' // 敏感字段：接口返回掩码，原样发回或留空 = 保持原值
  | 'list' // 字符串数组，一行一个
  | 'plan'; // 套餐下拉，0 = 关闭

export type Values = Record<string, any>;

export interface FieldDef {
  key: string;
  label: string;
  hint?: string;
  type: FieldType;
  placeholder?: string;
  suffix?: string;
  options?: Array<{ value: string | number; label: string }>;
  /** 只在条件满足时显示（如开启验证码后才显示密钥） */
  when?: (v: Values) => boolean;
  /** 列表字段的分隔方式：旧后台提现方式用逗号，邮箱后缀一行一个 */
  separator?: 'comma' | 'line';
  /** 占满整行 */
  full?: boolean;
  /** 数字字段允许小数 */
  step?: string;
}

export interface SectionDef {
  key: string;
  title: string;
  description: string;
  groups: Array<{ title?: string; fields: FieldDef[] }>;
}

const EVENT_OPTIONS = [
  { value: 0, label: '不执行任何动作' },
  { value: 1, label: '重置用户流量' },
];

export const SECTIONS: SectionDef[] = [
  {
    key: 'site',
    title: '站点设置',
    description: '站点名称、网址、注册与试用、货币单位等基础信息。',
    groups: [
      {
        title: '基本信息',
        fields: [
          { key: 'app_name', label: '站点名称', type: 'text', placeholder: '请输入站点名称', hint: '用于显示需要站点名称的地方。' },
          { key: 'app_description', label: '站点描述', type: 'text', placeholder: '请输入站点描述', hint: '用于显示需要站点描述的地方。' },
          { key: 'app_url', label: '站点网址', type: 'url', placeholder: 'https://example.com', hint: '当前网站最新网址，会在邮件等需要网址的地方使用，末尾不要 /。' },
          { key: 'logo', label: 'LOGO', type: 'url', placeholder: 'https://example.com/logo.png', hint: '用于显示需要 LOGO 的地方。' },
          { key: 'subscribe_url', label: '订阅 URL', type: 'text', placeholder: '留空则使用站点网址', hint: '用于订阅，多个地址用英文逗号隔开，留空则为站点网址。' },
          { key: 'tos_url', label: '用户条款 (TOS) URL', type: 'url', placeholder: 'https://example.com/tos', hint: '用于跳转到用户条款。' },
          { key: 'force_https', label: '强制 HTTPS', type: 'switch', hint: '站点没有使用 HTTPS，但 CDN 或反代开启了强制 HTTPS 时需要开启。' },
        ],
      },
      {
        title: '注册与工单',
        fields: [
          { key: 'stop_register', label: '停止新用户注册', type: 'switch', hint: '开启后任何人都将无法注册。' },
          { key: 'ticket_must_wait_reply', label: '工单等待回复限制', type: 'switch', hint: '开启后，用户在管理员回复前无法在同一工单内连续发送消息。' },
          { key: 'try_out_plan_id', label: '注册试用', type: 'plan', hint: '选择注册后赠送试用的套餐，没有选项请先到套餐管理添加。' },
          { key: 'try_out_hour', label: '注册试用时长', type: 'number', suffix: '小时', when: (v) => Number(v.try_out_plan_id) > 0 },
        ],
      },
      {
        title: '下单须知',
        fields: [
          { key: 'order_notice_enable', label: '下单前弹出须知', type: 'switch', full: true, hint: '开启后，用户点「提交订单并支付」时先弹出须知，点「我已知晓，继续下单」才会创建订单。新购、续费和购买重置包都会弹出。' },
          { key: 'order_notice_text', label: '须知内容', type: 'textarea', full: true, when: (v) => !!v.order_notice_enable, hint: '一行一条，每行第一个冒号前面的文字会加粗当小标题。清空后保存会恢复默认内容。' },
        ],
      },
      {
        title: '货币',
        fields: [
          { key: 'currency', label: '货币单位', type: 'text', placeholder: 'CNY', hint: '仅用于展示，修改后系统中所有货币单位都会变更。' },
          { key: 'currency_symbol', label: '货币符号', type: 'text', placeholder: '¥', hint: '仅用于展示。' },
        ],
      },
    ],
  },
  {
    key: 'safe',
    title: '安全设置',
    description: '邮箱验证、后台路径、注册限制、人机验证和密码尝试限制。',
    groups: [
      {
        title: '访问与验证',
        fields: [
          { key: 'email_verify', label: '邮箱验证', type: 'switch', hint: '开启后强制要求用户进行邮箱验证。' },
          { key: 'email_gmail_limit_enable', label: '禁止使用 Gmail 多别名', type: 'switch', hint: '开启后 Gmail 多别名将无法注册。' },
          { key: 'safe_mode_enable', label: '安全模式', type: 'switch', hint: '开启后，除站点网址外绑定到本站的其他域名访问都会返回 403。请先确认站点网址填写正确。' },
          { key: 'secure_path', label: '后台路径', type: 'text', placeholder: 'admin', hint: '至少 8 位，只能是字母、数字、下划线或中划线。修改后后台地址会随之改变，保存后会自动跳到新地址。' },
        ],
      },
      {
        title: '邮箱后缀白名单',
        fields: [
          { key: 'email_whitelist_enable', label: '邮箱后缀白名单', type: 'switch', hint: '开启后只有名单内的邮箱后缀才允许注册。' },
          { key: 'email_whitelist_suffix', label: '允许的邮箱后缀', type: 'list', separator: 'line', placeholder: 'gmail.com\nqq.com', hint: '一行一个。', when: (v) => !!v.email_whitelist_enable, full: true },
        ],
      },
      {
        title: '人机验证',
        fields: [
          { key: 'captcha_enable', label: '启用验证码', type: 'switch', hint: '开启后用户注册时需要通过验证码验证。' },
          {
            key: 'captcha_type', label: '验证码类型', type: 'select', when: (v) => !!v.captcha_enable,
            options: [
              { value: 'recaptcha', label: 'Google reCAPTCHA v2' },
              { value: 'recaptcha-v3', label: 'Google reCAPTCHA v3' },
              { value: 'turnstile', label: 'Cloudflare Turnstile' },
            ],
          },
          { key: 'recaptcha_site_key', label: 'reCAPTCHA 站点密钥', type: 'text', when: (v) => !!v.captcha_enable && v.captcha_type === 'recaptcha' },
          { key: 'recaptcha_key', label: 'reCAPTCHA 密钥', type: 'secret', when: (v) => !!v.captcha_enable && v.captcha_type === 'recaptcha' },
          { key: 'recaptcha_v3_site_key', label: 'reCAPTCHA v3 站点密钥', type: 'text', when: (v) => !!v.captcha_enable && v.captcha_type === 'recaptcha-v3' },
          { key: 'recaptcha_v3_secret_key', label: 'reCAPTCHA v3 密钥', type: 'secret', when: (v) => !!v.captcha_enable && v.captcha_type === 'recaptcha-v3' },
          { key: 'recaptcha_v3_score_threshold', label: '分数阈值', type: 'number', step: '0.1', placeholder: '0.5', hint: '0 到 1 之间，分数越高越可能是真人。', when: (v) => !!v.captcha_enable && v.captcha_type === 'recaptcha-v3' },
          { key: 'turnstile_site_key', label: 'Turnstile 站点密钥', type: 'text', when: (v) => !!v.captcha_enable && v.captcha_type === 'turnstile' },
          { key: 'turnstile_secret_key', label: 'Turnstile 密钥', type: 'secret', when: (v) => !!v.captcha_enable && v.captcha_type === 'turnstile' },
        ],
      },
      {
        title: '频率限制',
        fields: [
          { key: 'register_limit_by_ip_enable', label: 'IP 注册限制', type: 'switch', hint: '开启后限制同一 IP 的注册次数。' },
          { key: 'register_limit_count', label: '注册次数', type: 'number', suffix: '次', when: (v) => !!v.register_limit_by_ip_enable },
          { key: 'register_limit_expire', label: '限制时长', type: 'number', suffix: '分钟', when: (v) => !!v.register_limit_by_ip_enable },
          { key: 'password_limit_enable', label: '密码尝试限制', type: 'switch', hint: '开启后限制密码尝试次数。' },
          { key: 'password_limit_count', label: '尝试次数', type: 'number', suffix: '次', when: (v) => !!v.password_limit_enable },
          { key: 'password_limit_expire', label: '锁定时长', type: 'number', suffix: '分钟', when: (v) => !!v.password_limit_enable },
        ],
      },
    ],
  },
  {
    key: 'subscribe',
    title: '订阅设置',
    description: '更换套餐、流量重置方式、订单事件和订阅路径。',
    groups: [
      {
        title: '套餐与流量',
        fields: [
          { key: 'plan_change_enable', label: '允许用户更改订阅', type: 'switch', hint: '开启后用户可以变更订阅套餐。' },
          { key: 'surplus_enable', label: '开启折抵方案', type: 'switch', hint: '开启后用户更换订阅时，系统会对原有订阅进行折抵。' },
          {
            key: 'reset_traffic_method', label: '月流量重置方式', type: 'select', hint: '全局流量重置方式，也可以在套餐里单独设置。',
            options: [
              { value: 0, label: '每月 1 号' },
              { value: 1, label: '按月重置' },
              { value: 2, label: '不重置' },
              { value: 3, label: '每年 1 月 1 号' },
              { value: 4, label: '按年重置' },
            ],
          },
          { key: 'default_remind_expire', label: '新用户默认开启到期提醒', type: 'switch', hint: '新注册用户的「到期邮件提醒」默认开启。' },
        ],
      },
      {
        title: '订单完成时',
        fields: [
          { key: 'new_order_event_id', label: '新购订阅时', type: 'select', options: EVENT_OPTIONS },
          { key: 'renew_order_event_id', label: '续费订阅时', type: 'select', options: EVENT_OPTIONS },
          { key: 'change_order_event_id', label: '变更订阅时', type: 'select', options: EVENT_OPTIONS },
        ],
      },
      {
        title: '订阅输出',
        fields: [
          { key: 'subscribe_path', label: '订阅路径', type: 'text', placeholder: 's', hint: '订阅地址格式为 /{路径}/xxxxxxxx，修改后可能需要重启服务才能生效。' },
          { key: 'show_info_to_server_enable', label: '在订阅中展示订阅信息', type: 'switch', hint: '开启后用户订阅节点时会输出剩余流量、到期时间等信息。' },
          { key: 'show_protocol_to_server_enable', label: '线路名称中显示协议', type: 'switch', hint: '开启后订阅线路会附带协议名称，例如 [Hy2]香港。' },
        ],
      },
    ],
  },
  {
    key: 'invite',
    title: '邀请与佣金',
    description: '邀请注册、佣金比例、提现和三级分销。',
    groups: [
      {
        title: '邀请',
        fields: [
          { key: 'invite_force', label: '开启强制邀请', type: 'switch', hint: '开启后只有被邀请的用户才可以注册。' },
          { key: 'invite_never_expire', label: '邀请码永不失效', type: 'switch', hint: '关闭时邀请码使用一次后即失效。' },
          { key: 'invite_gen_limit', label: '用户可创建邀请码上限', type: 'number', suffix: '个' },
        ],
      },
      {
        title: '佣金',
        fields: [
          { key: 'invite_commission', label: '邀请佣金比例', type: 'number', suffix: '%', hint: '全局默认比例，可以在用户管理里给单个用户设置。' },
          { key: 'commission_first_time_enable', label: '佣金仅首次发放', type: 'switch', hint: '开启后被邀请人首次支付时才会产生佣金。' },
          { key: 'commission_auto_check_enable', label: '佣金自动确认', type: 'switch', hint: '开启后佣金会在订单完成 3 天后自动确认。' },
        ],
      },
      {
        title: '提现',
        fields: [
          { key: 'withdraw_close_enable', label: '关闭提现', type: 'switch', hint: '关闭后禁止用户申请提现，邀请佣金直接进入用户余额。' },
          { key: 'commission_withdraw_limit', label: '提现申请门槛', type: 'number', suffix: '元', step: '0.01', hint: '小于门槛金额的提现单不会被提交。', when: (v) => !v.withdraw_close_enable },
          { key: 'commission_withdraw_method', label: '提现方式', type: 'list', separator: 'comma', placeholder: '支付宝,USDT,Paypal', hint: '多个用英文逗号分隔。', when: (v) => !v.withdraw_close_enable },
        ],
      },
      {
        title: '三级分销',
        fields: [
          { key: 'commission_distribution_enable', label: '三级分销', type: 'switch', hint: '开启后佣金按下面三级比例分成，三级合计请不要超过 100%。', full: true },
          { key: 'commission_distribution_l1', label: '一级邀请人比例', type: 'number', suffix: '%', when: (v) => !!v.commission_distribution_enable },
          { key: 'commission_distribution_l2', label: '二级邀请人比例', type: 'number', suffix: '%', when: (v) => !!v.commission_distribution_enable },
          { key: 'commission_distribution_l3', label: '三级邀请人比例', type: 'number', suffix: '%', when: (v) => !!v.commission_distribution_enable },
        ],
      },
    ],
  },
  {
    key: 'server',
    title: '节点通信',
    description: '面板与节点之间的通信密钥、轮询间隔和 WebSocket。',
    groups: [
      {
        fields: [
          { key: 'server_token', label: '通讯密钥', type: 'secret', hint: '面板与节点通信的密钥，至少 16 位。可以点右侧按钮随机生成。', full: true },
          { key: 'server_pull_interval', label: '节点拉取间隔', type: 'number', suffix: '秒', hint: '节点从面板获取数据的间隔。' },
          { key: 'server_push_interval', label: '节点推送间隔', type: 'number', suffix: '秒', hint: '节点向面板推送数据的间隔。' },
          { key: 'server_ws_enable', label: '启用 WebSocket 通信', type: 'switch', hint: '开启后节点通过 WebSocket 与面板实时通信。目前支持的节点端：Xboard Node。' },
          { key: 'server_ws_url', label: 'WebSocket 地址', type: 'url', placeholder: '留空则使用站点网址', when: (v) => !!v.server_ws_enable },
        ],
      },
    ],
  },
  {
    key: 'email',
    title: '邮件',
    description: 'SMTP 发信服务，用于验证码、通知和到期提醒等邮件。',
    groups: [
      {
        title: 'SMTP',
        fields: [
          { key: 'email_host', label: 'SMTP 主机', type: 'text', placeholder: 'smtp.gmail.com' },
          { key: 'email_port', label: 'SMTP 端口', type: 'text', placeholder: '465', hint: '常用端口：25、465、587。' },
          {
            key: 'email_encryption', label: '加密方式', type: 'select',
            options: [
              { value: '', label: '无' },
              { value: 'ssl', label: 'SSL/TLS' },
              { value: 'tls', label: 'STARTTLS' },
            ],
          },
          { key: 'email_from_address', label: '发件人地址', type: 'text', placeholder: 'noreply@example.com' },
          { key: 'email_username', label: 'SMTP 用户名', type: 'text' },
          { key: 'email_password', label: 'SMTP 密码', type: 'secret', hint: 'SMTP 认证密码或应用专用密码。' },
        ],
      },
      {
        title: '提醒',
        fields: [
          { key: 'remind_mail_enable', label: '邮件提醒', type: 'switch', hint: '开启后用户订阅即将到期或流量不足时会收到邮件。' },
        ],
      },
    ],
  },
  {
    key: 'telegram',
    title: 'Telegram',
    description: 'Telegram 机器人：通知、账号绑定和指令交互。',
    groups: [
      {
        fields: [
          { key: 'telegram_bot_token', label: '机器人令牌', type: 'secret', placeholder: '0000000000:xxxxxxxxx_xxxxxxxxxxxxxxx', hint: '从 @BotFather 获取的令牌。', full: true },
          { key: 'telegram_webhook_url', label: 'Webhook 基础地址', type: 'url', placeholder: 'https://example.com', hint: '只填基础地址，系统会自动拼接完整回调路径；留空时使用站点网址。', full: true },
          { key: 'telegram_bot_enable', label: '启用 Telegram 绑定引导', type: 'switch', hint: '开启后在用户端显示 Telegram 绑定引导。' },
          { key: 'telegram_discuss_link', label: '群组链接', type: 'url', placeholder: 'https://t.me/xxxxxx', hint: '填写后会在用户端显示。' },
        ],
      },
    ],
  },
  {
    key: 'app',
    title: '客户端',
    description: '用户端展示的客户端版本号和下载地址。',
    groups: [
      { title: 'Windows', fields: [
        { key: 'windows_version', label: '版本号', type: 'text', placeholder: '1.0.0' },
        { key: 'windows_download_url', label: '下载地址', type: 'text', placeholder: 'https://' },
      ] },
      { title: 'macOS', fields: [
        { key: 'macos_version', label: '版本号', type: 'text', placeholder: '1.0.0' },
        { key: 'macos_download_url', label: '下载地址', type: 'text', placeholder: 'https://' },
      ] },
      { title: 'Android', fields: [
        { key: 'android_version', label: '版本号', type: 'text', placeholder: '1.0.0' },
        { key: 'android_download_url', label: '下载地址', type: 'text', placeholder: 'https://' },
      ] },
    ],
  },
];

export const SUBSCRIBE_TEMPLATES = [
  { key: 'subscribe_template_clash', label: 'Clash', lang: 'YAML' },
  { key: 'subscribe_template_clashmeta', label: 'Clash Meta', lang: 'YAML' },
  { key: 'subscribe_template_stash', label: 'Stash', lang: 'YAML' },
  { key: 'subscribe_template_singbox', label: 'Sing-box', lang: 'JSON' },
  { key: 'subscribe_template_surge', label: 'Surge', lang: 'INI' },
  { key: 'subscribe_template_surfboard', label: 'Surfboard', lang: 'INI' },
] as const;

/** 与后端 SENSITIVE_MASK 一致（16 个星号） */
export const SECRET_MASK = '****************';

export function allFields(section: SectionDef): FieldDef[] {
  return section.groups.flatMap((g) => g.fields);
}

/** 比较两个值是否相同（数组按内容比较） */
export function sameValue(a: unknown, b: unknown): boolean {
  if (Array.isArray(a) || Array.isArray(b)) return JSON.stringify(a ?? []) === JSON.stringify(b ?? []);
  // 接口里数字有时是字符串（如 "10"），输入框里一律是字符串，按文本比较
  return String(a ?? '') === String(b ?? '');
}

/**
 * 只提交改动过的字段：旧后台每次提交整个分组，会把没动过的默认值也写进库；
 * 这里只发改动的键，效果相同但不会顺带改别的设置。null 转成空字符串，与旧后台一致。
 */
export function diffValues(original: Values, current: Values, keys: string[]): Values {
  const out: Values = {};
  for (const k of keys) {
    if (!sameValue(original[k], current[k])) out[k] = current[k] === null ? '' : current[k];
  }
  return out;
}
