/* ==========================================================================
   星屿 · iOS 26 Liquid Glass Console SPA
   Zero-build ES5/ES6 module speaking directly to Xboard /api/v1/*
   ========================================================================== */
(function () {
  'use strict';

  var TOKEN_KEY = 'VUE_NAIVE_ACCESS_TOKEN';
  var THEME_KEY = 'SL_IOS_THEME';
  var INVITE_KEY = 'SL_INVITE_CODE';
  var PAYING_KEY = 'SL_PAYING_TRADE_NO';
  var NOTICE_READ_KEY = 'SL_NOTICE_READ';

  var BRAND_MARK_SVG = '<svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M3 10h14M10 3c2.4 2 2.4 12 0 14"/><circle cx="13.6" cy="6.4" r="1.4" fill="currentColor" stroke="none"/></svg>';

  var PERIODS = [
    ['month_price', '月付', '月'],
    ['quarter_price', '季付', '季'],
    ['half_year_price', '半年付', '半年'],
    ['year_price', '年付', '年'],
    ['two_year_price', '两年付', '两年'],
    ['three_year_price', '三年付', '三年'],
    ['onetime_price', '一次性', '一次性'],
    ['reset_price', '重置流量包', '次']
  ];

  // 各周期对应的月数，用于结算页显示折合月价和优惠比例
  var PERIOD_MONTHS = { quarter_price: 3, half_year_price: 6, year_price: 12, two_year_price: 24, three_year_price: 36 };

  var ORDER_STATUS = {
    0: ['待支付', 'ios-pill-orange'],
    1: ['开通中', 'ios-pill-blue'],
    2: ['已取消', 'ios-pill-gray'],
    3: ['已完成', 'ios-pill-green'],
    4: ['已折抵', 'ios-pill-gray']
  };

  var ICONS = {
    home: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5V20a1.5 1.5 0 0 1-1.5 1.5h-4.5v-6h-6v6H4.5A1.5 1.5 0 0 1 3 20z"/></svg>',
    bag: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1.5 13h-15z"/><path d="M9 7V5.5a3 3 0 0 1 6 0V7"/></svg>',
    globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>',
    chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5c-1.4 0-2.7-.3-3.9-.9L3 21l1.9-5.2A8.5 8.5 0 1 1 21 11.5z"/></svg>',
    user: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/></svg>',
    receipt: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
    gift: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>',
    book: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
    activity: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
    bell: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
    download: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
    moon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/></svg>',
    link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>',
    check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
    shield: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
    spark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4c.7 4.6 2.4 6.3 7 7-4.6.7-6.3 2.4-7 7-.7-4.6-2.4-6.3-7-7 4.6-.7 6.3-2.4 7-7z"/><path d="M18.5 15.5c.3 1.8 1 2.5 2.8 2.8-1.8.3-2.5 1-2.8 2.8-.3-1.8-1-2.5-2.8-2.8 1.8-.3 2.5-1 2.8-2.8z"/></svg>',
    bolt: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9z"/></svg>',
    chart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg>',
    palette: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r="1.2"/><circle cx="17.5" cy="10.5" r="1.2"/><circle cx="8.5" cy="7.5" r="1.2"/><path d="M12 2a10 10 0 0 0 0 20c1 0 1.7-.8 1.7-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7H16a6 6 0 0 0 6-6C22 5.8 17.5 2 12 2z"/></svg>',
    gauge: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 14l4-4"/><path d="M3.3 19a10 10 0 1 1 17.4 0"/></svg>',
    key: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="M10.7 12.3 21 2M16 7l3 3M14 9l2 2"/></svg>',
    refresh: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.6-6.4L21 8"/><path d="M21 3v5h-5"/></svg>',
    logout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/></svg>',
    send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/></svg>',
    yuan: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8.5 7.5L12 12l3.5-4.5M12 12v5M9 12.5h6M9 15h6"/></svg>',
    wallet: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7H5a2 2 0 0 1 0-4h13v4"/><path d="M3 5v14a2 2 0 0 0 2 2h15V7"/><circle cx="16" cy="14" r="1.3"/></svg>',
    copy: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
    sparkle: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/></svg>',
    qr: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/></svg>',
    phone: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg>',
    tablet: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2.5" width="16" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg>',
    laptop: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="11" rx="1.5"/><path d="M2 19h20"/></svg>',
    android: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10a7 7 0 0 1 14 0v7H5z"/><path d="M8 3l1.5 2.5M16 3l-1.5 2.5M9 8h.01M15 8h.01M5 20v-3M19 20v-3"/></svg>',
    rocket: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.3-2 5-2 5s3.7-.5 5-2c.7-.8.7-2.1-.1-2.9a2.2 2.2 0 0 0-2.9-.1z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.9A12.9 12.9 0 0 1 22 2c0 2.7-.8 7.5-6 11a22.4 22.4 0 0 1-4 2z"/><path d="M9 12H4s.6-3 2-4c1.6-1.1 5 0 5 0M12 15v5s3-.6 4-2c1.1-1.6 0-5 0-5"/></svg>',
    megaphone: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11v2a1 1 0 0 0 1 1h3l6 4V6L7 10H4a1 1 0 0 0-1 1z"/><path d="M17 9a4 4 0 0 1 0 6M19.5 6.5a8 8 0 0 1 0 11"/></svg>',
    alert: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg>',
    cart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.6L21 7H6"/></svg>',
    star: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/></svg>',
    share: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>',
    clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
    calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M9 14.5l2 2 4-4"/></svg>',
    people: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></svg>',
    sun: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>',
    tgPlane: '<svg viewBox="0 0 24 24"><path fill="currentColor" d="M9.04 15.47l-.37 5.2c.53 0 .76-.23 1.04-.5l2.5-2.39 5.18 3.79c.95.53 1.62.25 1.88-.88l3.4-15.94c.3-1.4-.5-1.95-1.43-1.6L1.24 10.9c-1.36.53-1.34 1.3-.23 1.64l5.12 1.6 11.9-7.5c.56-.37 1.07-.17.65.2z"/></svg>',
    snow: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M3.3 7l17.4 10M3.3 17L20.7 7"/><path d="M9.5 3.5L12 6l2.5-2.5M9.5 20.5L12 18l2.5 2.5M3.6 10.4l3.4-.9-.9-3.4M20.4 13.6l-3.4.9.9 3.4M6.1 17.9l.9-3.4-3.4-.9M17.9 6.1l-.9 3.4 3.4.9"/></svg>',
    blossom: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="6.6" r="3.6"/><circle cx="17.1" cy="10.3" r="3.6"/><circle cx="15.2" cy="16.4" r="3.6"/><circle cx="8.8" cy="16.4" r="3.6"/><circle cx="6.9" cy="10.3" r="3.6"/></svg>',
    music: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l11-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/></svg>'
  };

  var DOCK_TABS = [
    { key: 'dashboard', label: '首页', icon: 'home', hash: '#/dashboard' },
    { key: 'plan', label: '套餐', icon: 'bag', hash: '#/plan' },
    { key: 'node', label: '节点', icon: 'globe', hash: '#/node' },
    { key: 'ticket', label: '工单', icon: 'chat', hash: '#/ticket' },
    { key: 'profile', label: '我的', icon: 'user', hash: '#/profile' }
  ];

  var state = {
    scrollPos: {},
    route: 'dashboard',
    param: null,
    sub: null,
    info: null,
    invite: null,
    inviteRewards: null,
    inviteRewardsPage: 1,
    inviteDetailsTotal: 0,
    inviteDetailsPage: 1,
    inviteTab: 'all',
    notices: [],
    plans: null,
    capacity: null,
    servers: null,
    orders: null,
    tickets: null,
    knowledge: null,
    trafficLogs: null,
    guestConfig: null,
    userConfig: null,
    paymentMethods: null,
    giftHistory: null,
    sessions: null,
    devicesExpanded: false,
    stat: null,
    planPeriod: null,
    planLine: null,
    nodeFilter: 'all',
    nodeSearch: '',
    knowledgeSearch: '',
    selectedNotice: 0,
    loadingRoute: false,
    routeError: null,
    dashLoadedAt: 0,
    pollTimer: null,
    noticeTotal: 0,
    noticePage: 1,
    noticeTickerIdx: 0,
    noticeTickerTimer: null,
    noticeTickerRestart: null,
    noticeTickerShow: null,
    sheetOpen: false,
    checkoutPeriod: null,
    // 从「套餐说明」进来时，下单弹窗里默认展开说明
    checkoutDetail: null
  };

  /* -------------------- Utilities -------------------- */
  function settings() { return window.settings || {}; }
  function siteTitle() { return settings().title || '星屿'; }
  function currencySymbol() { return (state.userConfig && state.userConfig.currency_symbol) || '¥'; }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  // 后台写的公告/知识库/套餐说明是 HTML，渲染前按白名单清洗：
  // 只保留排版类标签和少数安全属性，链接/图片地址只允许 http(s)、站内路径、锚点和 mailto。
  var SANITIZE_TAGS = {
    a: 1, abbr: 1, b: 1, blockquote: 1, br: 1, code: 1, del: 1, div: 1, em: 1, figcaption: 1, figure: 1,
    h1: 1, h2: 1, h3: 1, h4: 1, h5: 1, h6: 1, hr: 1, i: 1, img: 1, kbd: 1, li: 1, mark: 1, ol: 1, p: 1,
    pre: 1, s: 1, small: 1, span: 1, strong: 1, sub: 1, sup: 1, table: 1, tbody: 1, td: 1, tfoot: 1,
    th: 1, thead: 1, tr: 1, u: 1, ul: 1
  };
  var SANITIZE_DROP_WITH_CONTENT = { script: 1, style: 1, iframe: 1, object: 1, embed: 1, template: 1, noscript: 1, svg: 1, math: 1, form: 1, textarea: 1, select: 1, button: 1, link: 1, meta: 1, base: 1 };
  var SANITIZE_ATTRS = { title: 1, alt: 1, colspan: 1, rowspan: 1, align: 1, width: 1, height: 1, start: 1, 'class': 1, 'data-lang': 1 };

  function sanitizeHtml(raw) {
    try {
      var doc = new DOMParser().parseFromString(String(raw || ''), 'text/html');
      var walk = function (parent) {
        Array.from(parent.childNodes).forEach(function (node) {
          if (node.nodeType === 3) return; // 文本
          if (node.nodeType !== 1) { node.remove(); return; } // 注释等
          var tag = node.nodeName.toLowerCase();
          if (SANITIZE_DROP_WITH_CONTENT[tag]) { node.remove(); return; }
          if (!SANITIZE_TAGS[tag]) {
            // 不认识的标签：去掉标签本身，保留（清洗后的）子内容
            walk(node);
            while (node.firstChild) parent.insertBefore(node.firstChild, node);
            node.remove();
            return;
          }
          Array.from(node.attributes).forEach(function (attr) {
            var name = attr.name.toLowerCase();
            var keep = SANITIZE_ATTRS[name] ||
              (name === 'href' && tag === 'a' && isSafeUrl(attr.value)) ||
              (name === 'src' && tag === 'img' && isSafeUrl(attr.value) && !/^mailto:/i.test(String(attr.value).trim())) ||
              // 保留排版用的内联样式，但不允许加载外部资源或旧 IE 表达式
              (name === 'style' && !/url\s*\(|expression\s*\(|@import|behavior\s*:|javascript:/i.test(attr.value));
            if (!keep) node.removeAttribute(attr.name);
          });
          if (tag === 'a' && /^https?:\/\//i.test(node.getAttribute('href') || '')) {
            node.setAttribute('target', '_blank');
            node.setAttribute('rel', 'noopener noreferrer');
          }
          walk(node);
        });
      };
      walk(doc.body);
      return doc.body.innerHTML;
    } catch (e) {
      return esc(raw);
    }
  }

  function plainText(raw) {
    try {
      var doc = new DOMParser().parseFromString(String(raw || ''), 'text/html').body;
      doc.querySelectorAll('script,style,iframe,object').forEach(function (el) { el.remove(); });
      return (doc.textContent || '').replace(/\s+/g, ' ').trim();
    } catch (e) {
      return String(raw || '');
    }
  }

  function money(cents) {
    var n = (Number(cents) || 0) / 100;
    return currencySymbol() + (Number.isInteger(n) ? String(n) : n.toFixed(2));
  }

  function gb(bytes) {
    var n = Number(bytes) || 0;
    if (n >= 1073741824) return (n / 1073741824).toFixed(2) + ' GB';
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    return (n / 1024).toFixed(0) + ' KB';
  }

  function fmtDate(ts, withTime) {
    if (!ts) return '长期有效';
    var d;
    if (typeof ts === 'string' && !/^\d+(\.\d+)?$/.test(ts.trim())) {
      d = new Date(ts);
    } else {
      var ms = Number(ts) > 1e12 ? Number(ts) : Number(ts) * 1000;
      d = new Date(ms);
    }
    if (isNaN(d.getTime())) return '-';
    var p = function (v) { return ('0' + v).slice(-2); };
    var date = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
    return withTime ? date + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) : date;
  }

  function isSafeUrl(url) {
    var s = String(url || '').trim();
    if (!s) return false;
    if (/^(?:javascript|vbscript|data):/i.test(s)) return false;
    return /^(?:https?:\/\/|\/|#|mailto:)/i.test(s);
  }

  function normalizeCodeBlock(rawCode) {
    var lines = String(rawCode || '').split('\n');
    while (lines.length && /^\s*$/.test(lines[0])) lines.shift();
    while (lines.length && /^\s*$/.test(lines[lines.length - 1])) lines.pop();
    var minIndent = Infinity;
    lines.forEach(function (ln) {
      if (!/^\s*$/.test(ln)) {
        var m = ln.match(/^[ \t]*/);
        if (m && m[0].length < minIndent) minIndent = m[0].length;
      }
    });
    if (minIndent > 0 && minIndent < Infinity) {
      lines = lines.map(function (ln) { return ln.slice(minIndent); });
    }
    return lines.join('\n');
  }

  function renderMarkdown(raw) {
    var text = String(raw || '').replace(/\r\n?/g, '\n');
    if (/^\s*<(?:h[1-6]|p|div|ul|ol|table|blockquote)\b/i.test(text)) {
      return sanitizeHtml(text);
    }
    var codeBlocks = [];
    text = text.replace(/```([a-zA-Z0-9_-]*)[ \t]*\n([\s\S]*?)```/g, function (_, lang, code) {
      var idx = codeBlocks.length;
      var cleaned = normalizeCodeBlock(code);
      codeBlocks.push('<pre' + (lang ? ' data-lang="' + esc(lang) + '"' : '') + '><code>' + esc(cleaned) + '</code></pre>');
      return '\n\x00CODEBLOCK' + idx + '\x00\n';
    });

    function formatEmphasis(s) {
      return s
        .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
        .replace(/\*([^*\n]+)\*/g, '<em>$1</em>');
    }

    function inlineMd(s) {
      var tokens = [];
      function putToken(val) {
        var idx = tokens.length;
        tokens.push(val);
        return '\x00INL' + idx + '\x00';
      }

      var out = esc(s);
      out = out.replace(/`([^`\n]+)`/g, function (_, c) {
        return putToken('<code>' + c + '</code>');
      });
      out = out.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, function (_, alt, src) {
        var cleanSrc = src.replace(/&amp;/g, '&').trim();
        if (!isSafeUrl(cleanSrc)) return alt;
        return putToken('<img src="' + esc(cleanSrc) + '" alt="' + alt + '" loading="lazy" />');
      });
      out = out.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (_, label, href) {
        var cleanHref = href.replace(/&amp;/g, '&').trim();
        var renderedLabel = formatEmphasis(label);
        if (cleanHref === '#' || cleanHref === '') {
          return putToken('<a href="#/knowledge" data-dead-doc-link="1">' + renderedLabel + '</a>');
        }
        if (!isSafeUrl(cleanHref)) return renderedLabel;
        return putToken('<a href="' + esc(cleanHref) + '" target="_blank" rel="noopener">' + renderedLabel + '</a>');
      });
      out = out.replace(/(^|[\s(>（\[【：:])((?:https?:\/\/)[^\s<>"')\]）】》，。；：\x00]+)/gi, function (_, prefix, rawUrl) {
        var cleanEscaped = rawUrl;
        var trailing = '';
        var pMatch = cleanEscaped.match(/[.,;:!?。，；：！？]+$/);
        if (pMatch) {
          trailing = pMatch[0];
          cleanEscaped = cleanEscaped.slice(0, cleanEscaped.length - trailing.length);
        }
        var cleanHref = cleanEscaped.replace(/&amp;/g, '&');
        if (!isSafeUrl(cleanHref)) return prefix + rawUrl;
        return prefix + putToken('<a href="' + esc(cleanHref) + '" target="_blank" rel="noopener">' + esc(cleanHref) + '</a>') + trailing;
      });
      out = formatEmphasis(out);
      while (/\x00INL(\d+)\x00/.test(out)) {
        out = out.replace(/\x00INL(\d+)\x00/g, function (_, idx) { return tokens[Number(idx)]; });
      }
      return out;
    }

    function splitTableRow(rowLine) {
      var masked = String(rowLine || '').trim().replace(/\\\|/g, '\x00PIPE\x00');
      masked = masked.replace(/^\|/, '').replace(/\|$/, '');
      return masked.split('|').map(function (cell) {
        return cell.replace(/\x00PIPE\x00/g, '|').trim();
      });
    }

    function parseTableAligns(sepLine) {
      if (!sepLine || sepLine.indexOf('|') === -1) return null;
      var cells = splitTableRow(sepLine);
      if (!cells.length) return null;
      var aligns = [];
      for (var c = 0; c < cells.length; c++) {
        var cell = cells[c];
        if (!/^:?-{1,}:?$/.test(cell)) return null;
        if (/^:-+:$/.test(cell)) aligns.push('center');
        else if (/^-+:$/.test(cell)) aligns.push('right');
        else aligns.push('left');
      }
      return aligns;
    }

    var lines = text.split('\n');
    var html = [];
    var listType = null;
    function closeList() {
      if (listType) { html.push('</' + listType + '>'); listType = null; }
    }

    for (var i = 0; i < lines.length; i++) {
      var line = lines[i];
      var trim = line.trim();
      if (!trim) { closeList(); continue; }
      var cbMatch = trim.match(/^\x00CODEBLOCK(\d+)\x00$/);
      if (cbMatch) { closeList(); html.push(codeBlocks[Number(cbMatch[1])]); continue; }
      var hMatch = trim.match(/^(#{1,4})\s+(.+)$/);
      if (hMatch) {
        closeList();
        var lvl = hMatch[1].length;
        html.push('<h' + lvl + '>' + inlineMd(hMatch[2]) + '</h' + lvl + '>');
        continue;
      }
      if (/^---+$/.test(trim)) { closeList(); html.push('<hr />'); continue; }
      if (/^>\s?/.test(trim)) {
        closeList();
        html.push('<blockquote>' + inlineMd(trim.replace(/^>\s?/, '')) + '</blockquote>');
        continue;
      }
      if (trim.indexOf('|') !== -1 && i + 1 < lines.length) {
        var aligns = parseTableAligns(lines[i + 1].trim());
        if (aligns) {
          closeList();
          var headers = splitTableRow(trim);
          var tHtml = '<div class="sl-table-wrap"><table><thead><tr>';
          for (var hi = 0; hi < aligns.length; hi++) {
            var thStyle = aligns[hi] !== 'left' ? ' style="text-align:' + aligns[hi] + '"' : '';
            tHtml += '<th' + thStyle + '>' + inlineMd(headers[hi] || '') + '</th>';
          }
          tHtml += '</tr></thead><tbody>';
          var j = i + 2;
          while (j < lines.length) {
            var rTrim = lines[j].trim();
            if (!rTrim || rTrim.indexOf('|') === -1 || /^\x00CODEBLOCK\d+\x00$/.test(rTrim) || /^(#{1,4}\s+|---+$)/.test(rTrim)) break;
            var rowCells = splitTableRow(rTrim);
            tHtml += '<tr>';
            for (var ci = 0; ci < aligns.length; ci++) {
              var tdStyle = aligns[ci] !== 'left' ? ' style="text-align:' + aligns[ci] + '"' : '';
              tHtml += '<td' + tdStyle + '>' + inlineMd(rowCells[ci] || '') + '</td>';
            }
            tHtml += '</tr>';
            j++;
          }
          tHtml += '</tbody></table></div>';
          html.push(tHtml);
          i = j - 1;
          continue;
        }
      }
      var ulMatch = trim.match(/^[-*]\s+(.+)$/);
      if (ulMatch) {
        if (listType !== 'ul') { closeList(); listType = 'ul'; html.push('<ul>'); }
        html.push('<li>' + inlineMd(ulMatch[1]) + '</li>');
        continue;
      }
      var olMatch = trim.match(/^(\d+)\.\s+(.+)$/);
      if (olMatch) {
        var olStart = parseInt(olMatch[1], 10);
        if (listType !== 'ol') {
          closeList();
          listType = 'ol';
          html.push(olStart !== 1 ? '<ol start="' + olStart + '">' : '<ol>');
        }
        html.push('<li>' + inlineMd(olMatch[2]) + '</li>');
        continue;
      }
      closeList();
      html.push('<p>' + inlineMd(trim) + '</p>');
    }
    closeList();
    return html.join('');
  }

  // 公告正文：后台按 Markdown 写；早期直接写 HTML 的公告（正文里有真正的 HTML 标签）仍按 HTML 显示
  function noticeHtml(raw) {
    var text = String(raw || '');
    var tags = [];
    // 代码块、行内代码里举例写的标签不算
    text.replace(/```[\s\S]*?```|`[^`\n]+`/g, '').replace(/<\/?([a-z][a-z0-9]*)(?:\s[^<>]*)?\/?>/gi, function (m, tag) {
      tag = tag.toLowerCase();
      if (SANITIZE_TAGS[tag]) tags.push(tag);
      return m;
    });
    if (!tags.length) return renderMarkdown(text);
    // 只夹了加粗、链接这类行内标签时没有别的换行手段，把换行保留下来
    var inlineOnly = tags.every(function (tag) { return /^(?:a|b|code|del|em|font|i|kbd|mark|s|small|span|strong|sub|sup|u)$/.test(tag); });
    return sanitizeHtml(inlineOnly ? text.trim().replace(/\r\n?|\n/g, '<br>') : text);
  }
  // 公告摘要：去掉 Markdown / HTML 标记的一行纯文字，段落和列表项之间留空格
  function noticeSummary(raw) {
    return plainText(noticeHtml(raw).replace(/<(?:br|hr)\b[^>]*>|<\/(?:p|li|h[1-6]|div|blockquote|pre|td|th|tr)>/gi, '$& '));
  }

  // 节点名 → 国旗。节点名自带国旗 emoji 时直接用它（列表里再把名字中的国旗去掉，避免显示两个）；
  // 英文代码/城市按整词匹配，避免 "Node" 被识别成 DE、"Linode" 被识别成 IN 之类的误判
  var FLAG_RULES = [
    ['🇭🇰', /香港|港/, ['HK', 'HKG', 'Hong ?Kong']],
    ['🇹🇼', /台湾|台北|臺/, ['TW', 'TWN', 'Taiwan', 'Taipei']],
    ['🇯🇵', /日本|东京|大阪/, ['JP', 'JPN', 'Japan', 'Tokyo', 'Osaka']],
    ['🇸🇬', /新加坡|狮城/, ['SG', 'SGP', 'Singapore']],
    ['🇰🇷', /韩国|首尔/, ['KR', 'KOR', 'Korea', 'Seoul']],
    ['🇺🇸', /美国|洛杉矶|西雅图|圣何塞|纽约|硅谷/, ['US', 'USA', 'United ?States', 'Los ?Angeles', 'Seattle', 'San ?Jose', 'New ?York']],
    ['🇬🇧', /英国|伦敦/, ['UK', 'GB', 'GBR', 'London']],
    ['🇩🇪', /德国|法兰克福/, ['DE', 'DEU', 'Germany', 'Frankfurt']],
    ['🇨🇦', /加拿大|多伦多/, ['CA', 'CAN', 'Canada', 'Toronto']],
    ['🇮🇳', /印度|孟买/, ['IN', 'IND', 'India', 'Mumbai']],
    ['🇫🇷', /法国|巴黎/, ['FR', 'FRA', 'France', 'Paris']],
    ['🇳🇱', /荷兰|阿姆斯特丹/, ['NL', 'NLD', 'Netherlands', 'Amsterdam']],
    ['🇦🇺', /澳大利亚|澳洲|悉尼/, ['AU', 'AUS', 'Australia', 'Sydney']],
    ['🇷🇺', /俄罗斯|莫斯科/, ['RU', 'RUS', 'Russia', 'Moscow']],
    ['🇹🇷', /土耳其|伊斯坦布尔/, ['TR', 'TUR', 'Turkey', 'Istanbul']],
    ['🇲🇾', /马来西亚|吉隆坡/, ['MYS', 'Malaysia', 'Kuala ?Lumpur']],
    ['🇹🇭', /泰国|曼谷/, ['TH', 'THA', 'Thailand', 'Bangkok']],
    ['🇻🇳', /越南|胡志明|河内/, ['VN', 'VNM', 'Vietnam', 'Hanoi']],
    ['🇵🇭', /菲律宾|马尼拉/, ['PH', 'PHL', 'Philippines', 'Manila']]
  ].map(function (r) {
    // 整词：前后不能紧挨英文字母（数字、空格、符号、中文都算边界），如 "HK01"、"香港-HK"、"US 02" 都能识别
    return { flag: r[0], zh: r[1], en: new RegExp('(^|[^A-Za-z])(' + r[2].join('|') + ')(?=[^A-Za-z]|$)', 'i') };
  });
  var FLAG_EMOJI_RE = /[\uD83C][\uDDE6-\uDDFF][\uD83C][\uDDE6-\uDDFF]/;

  function flagOf(name) {
    var s = String(name || '');
    var m = s.match(FLAG_EMOJI_RE);
    if (m) return m[0];
    for (var i = 0; i < FLAG_RULES.length; i++) if (FLAG_RULES[i].zh.test(s)) return FLAG_RULES[i].flag;
    for (var k = 0; k < FLAG_RULES.length; k++) if (FLAG_RULES[k].en.test(s)) return FLAG_RULES[k].flag;
    return '🌐';
  }
  // 列表显示用的节点名：去掉名字里的国旗 emoji（已经单独显示在左侧）
  function nodeDisplayName(name) {
    var out = String(name || '').replace(new RegExp(FLAG_EMOJI_RE.source, 'g'), '').replace(/^[\s\-_|·]+/, '').trim();
    return out || String(name || '');
  }

  // 国旗 → 地区名，节点页按地区分组用；识别不出的归到「其他地区」
  var REGION_NAME = {
    '🇭🇰': '香港', '🇹🇼': '台湾', '🇯🇵': '日本', '🇸🇬': '新加坡', '🇰🇷': '韩国', '🇺🇸': '美国', '🇬🇧': '英国',
    '🇩🇪': '德国', '🇨🇦': '加拿大', '🇮🇳': '印度', '🇫🇷': '法国', '🇳🇱': '荷兰', '🇦🇺': '澳大利亚', '🇷🇺': '俄罗斯',
    '🇹🇷': '土耳其', '🇲🇾': '马来西亚', '🇹🇭': '泰国', '🇻🇳': '越南', '🇵🇭': '菲律宾'
  };
  function regionOf(name) {
    var f = flagOf(name);
    return { flag: f, name: REGION_NAME[f] || (f === '🌐' ? '其他地区' : f) };
  }

  // 节点收藏：只存在本机浏览器（节点 id 列表），首页「常用节点」优先显示收藏的
  var NODE_FAV_KEY = 'SL_NODE_FAV';
  function nodeFavs() {
    try {
      var v = JSON.parse(localStorage.getItem(NODE_FAV_KEY) || '[]');
      return Array.isArray(v) ? v.map(String) : [];
    } catch (e) { return []; }
  }
  function isNodeFav(id) { return nodeFavs().indexOf(String(id)) !== -1; }
  function toggleNodeFav(id) {
    var list = nodeFavs();
    var k = String(id);
    var i = list.indexOf(k);
    if (i === -1) list.push(k); else list.splice(i, 1);
    try { localStorage.setItem(NODE_FAV_KEY, JSON.stringify(list)); } catch (e) {}
    return i === -1;
  }
  // 首页常用节点：收藏的排前面，不足 4 个用其余节点补齐
  function dashboardNodes() {
    var all = Array.isArray(state.servers) ? state.servers : [];
    var favs = nodeFavs();
    var fav = all.filter(function (s) { return favs.indexOf(String(s.id)) !== -1; });
    var rest = all.filter(function (s) { return favs.indexOf(String(s.id)) === -1; });
    return { list: fav.concat(rest).slice(0, 4), hasFav: fav.length > 0 };
  }

  // 离线节点的「最后在线」：last_check_at 是节点最后一次上报的时间
  function lastSeenText(ts) {
    var t = Number(ts) || 0;
    if (!t) return '暂无在线记录';
    var sec = Math.max(0, Math.floor(Date.now() / 1000) - t);
    if (sec < 60) return '刚刚还在线';
    if (sec < 3600) return Math.floor(sec / 60) + ' 分钟前在线';
    if (sec < 86400) return Math.floor(sec / 3600) + ' 小时前在线';
    if (sec < 86400 * 30) return Math.floor(sec / 86400) + ' 天前在线';
    return '最后在线 ' + fmtDate(t);
  }

  // 手机/平板：触屏为主的设备或窄屏
  // 支付新标签页：点击事件里同步开占位页防弹窗拦截，拿到支付链接再赋值；被拦返回 null，调用方 fallback「前往支付页面」按钮
  function openPayPlaceholder() {
    var w = null;
    try { w = window.open('about:blank', '_blank'); } catch (e) {}
    if (w) {
      try { w.document.write('<title>正在打开支付页面…</title><p style="font-family:sans-serif;padding:24px">正在打开支付页面，请稍候…</p>'); w.document.close(); } catch (e) {}
    }
    return w;
  }
  function gotoPayWindow(w, url) {
    if (!w || w.closed) return false;
    try { w.opener = null; w.location.href = url; return true; } catch (e) { return false; }
  }
  function closePayPlaceholder(w) { try { if (w && !w.closed) w.close(); } catch (e) {} }

  function isMobileLike() {
    try {
      if (window.matchMedia && window.matchMedia('(pointer: coarse)').matches) return true;
    } catch (e) {}
    return /Android|iPhone|iPad|iPod|MicroMessenger|Mobile/i.test(navigator.userAgent || '');
  }

  /* -------------------- Token & Cookie -------------------- */
  function getToken() {
    try {
      var raw = localStorage.getItem(TOKEN_KEY);
      if (!raw || raw === 'null' || raw === 'undefined') return null;
      var val = raw;
      try {
        var o = JSON.parse(raw);
        if (o && typeof o === 'object') val = o.value || null;
        else if (o === null) return null;
      } catch (e) {}
      if (!val || val === 'null' || val === 'undefined') return null;
      return val;
    } catch (e) { return null; }
  }

  function setToken(authData) {
    try {
      localStorage.setItem(TOKEN_KEY, JSON.stringify({
        value: authData,
        time: Date.now(),
        expire: Date.now() + 86400000 * 30
      }));
      document.cookie = 'sl_logged_in=1;path=/;max-age=2592000';
      localStorage.removeItem(SSO_OPTOUT_KEY);
    } catch (e) {}
    markMainLogin(true);
  }

  function clearToken() {
    try {
      localStorage.removeItem(TOKEN_KEY);
      document.cookie = 'sl_logged_in=;path=/;max-age=0';
    } catch (e) {}
    markMainLogin(false);
  }

  function syncCookie() {
    var t = getToken();
    var has = document.cookie.indexOf('sl_logged_in=1') !== -1;
    try {
      if (t && !has) document.cookie = 'sl_logged_in=1;path=/;max-age=2592000';
      else if (!t && has) document.cookie = 'sl_logged_in=;path=/;max-age=0';
    } catch (e) {}
    if (!!t !== hasCookie('xingyu_main_login')) markMainLogin(!!t);
  }

  /* -------------------- 星屿AI 互通登录 --------------------
   * 两站各写一个「我这边已登录」的标记 cookie（只是标记，不含令牌），另一站看到就去换一次性票据自动登录。
   * 域名写死，只在主域名上生效；备用入口域名读不到共享 cookie，不参与自动登录，手动点入口照常可用。
   */
  var MAIN_HOST = 'xingyu350.com';
  var AI_ORIGIN = 'https://ai.xingyu350.com';
  var SSO_PENDING_KEY = 'SL_SSO_PENDING';   // sessionStorage：登录后要继续去的 AI 站路径，10 分钟有效
  var SSO_TRIED_KEY = 'SL_SSO_TRIED';       // sessionStorage：本标签页已试过自动登录，防循环
  var SSO_BACK_KEY = 'SL_SSO_BACK';         // sessionStorage：自动登录前想看的页面
  var SSO_OPTOUT_KEY = 'SL_SSO_OPTOUT';     // localStorage：主动退出或被下线后不自动登录，下次登录成功清除
  var SSO_ERRORS = {
    expired: '登录链接已过期，请重新从星屿AI进入，或直接登录',
    unverified: '你的星屿AI账号还没有验证邮箱，请先用密码登录主站',
    unlinked: '星屿AI绑定的主站账号已不存在，请用其他账号登录或联系客服',
    blocked: '当前网络环境受限，请稍后再试或联系客服',
    register: '暂时不能自动创建主站账号，已有账号请直接登录',
    banned: '你的主站账号已被停用，如有疑问请联系客服',
    admin: '管理员账号不支持互通登录，请用密码登录'
  };

  function hasCookie(name) {
    return ('; ' + document.cookie + ';').indexOf('; ' + name + '=1;') !== -1;
  }
  function markMainLogin(on) {
    if (location.hostname !== MAIN_HOST) return;
    try { document.cookie = 'xingyu_main_login=' + (on ? '1' : '') + '; domain=' + MAIN_HOST + '; path=/; max-age=' + (on ? 2592000 : 0) + '; SameSite=Lax; Secure'; } catch (e) {}
  }
  // 只接受以单个 / 开头的 AI 站内路径
  function safeAiPath(p) {
    p = String(p || '');
    return p.length <= 1024 && /^\/(?!\/)[^\\\x00-\x20]*$/.test(p) ? p : '/';
  }
  function withTimeout(promise, ms) {
    return Promise.race([promise, new Promise(function (_, reject) {
      setTimeout(function () { reject(new Error('请求超时')); }, ms);
    })]);
  }

  // 换一张票据，返回带票据的 AI 站地址；域名不对就当失败
  function fetchAiUrl(path) {
    return withTimeout(api('user/sso/aiUrl'), 6000).then(function (r) {
      var url = r && r.data && r.data.url;
      if (typeof url !== 'string' || url.indexOf(AI_ORIGIN + '/') !== 0) throw new Error('星屿AI暂时不可用');
      return url + (path && path !== '/' ? '&redirect=' + encodeURIComponent(path) : '');
    });
  }

  var API_ORIGIN = 'https://api.xingyu350.com';
  var apiOpening = false;
  // 星屿 API 入口：登录着就换票据一键登录；换票据失败也打开 API 站首页，自己登录
  function openApi() {
    if (apiOpening) return;
    apiOpening = true;
    renderSsoWait('正在进入星屿 API…', '留在主站', function () { apiOpening = false; onRouteChange(); });
    withTimeout(api('user/sso/apiUrl'), 6000).then(function (r) {
      var url = r && r.data && r.data.url;
      if (typeof url !== 'string' || url.indexOf(API_ORIGIN + '/') !== 0) throw new Error('星屿 API 暂时不可用');
      location.replace(url);
    }, function () {
      apiOpening = false;
      toast('星屿 API 暂时不可用，请稍后再试', true);
      onRouteChange();
    });
  }

  // 跳转途中的过渡页。始终留一个「不等了」的按钮，对方打不开时不会卡住
  function renderSsoWait(text, skipText, onSkip) {
    var root = document.getElementById('app');
    if (!root) return;
    document.body.classList.add('sl-ios-body', 'sl-auth-mode');
    root.innerHTML = '<div class="sl-auth"><div class="sl-auth-bg" aria-hidden="true"><i></i><i></i><i></i><i></i></div>' +
      '<div class="sl-auth-card sl-sso-wait" role="status">' +
        '<span class="sl-sso-spin" aria-hidden="true"></span>' +
        '<h1 class="sl-auth-title">' + esc(text) + '</h1>' +
        '<button type="button" class="sl-af-link" id="sl-sso-skip">' + esc(skipText) + '</button>' +
      '</div></div>';
    document.getElementById('sl-sso-skip').addEventListener('click', onSkip);
  }

  // 登录着，带票据去 AI 站的指定路径。silent 时无论成败都回到 AI 站，不打断那边的浏览
  function enterAi(path, silent) {
    var done = false;
    function stay(msg) {
      if (done) return;
      done = true;
      try { window.stop(); } catch (e) {}
      if (msg) toast(msg, true);
      if (isAuthRoute(parseHash().route)) navigate(getToken() ? 'dashboard' : 'login'); else onRouteChange();
    }
    renderSsoWait('正在进入星屿AI…', '留在主站', function () { stay(''); });
    fetchAiUrl(path).then(function (url) {
      if (done) return;
      location.replace(url);
      setTimeout(function () { stay('星屿AI暂时打不开，请稍后再试'); }, 10000);
    }, function (e) {
      if (done) return;
      if (silent) {
        // 清掉标记，AI 站不会马上又跳过来；下次正常打开主站时会重新写上
        markMainLogin(false);
        location.replace(AI_ORIGIN + path);
        setTimeout(function () { stay(''); }, 10000);
        return;
      }
      if (e.authExpired) { savePendingAi(path); stay(''); return; }
      stay('星屿AI暂时不可用，请稍后再试');
    });
  }

  function savePendingAi(path) {
    try { sessionStorage.setItem(SSO_PENDING_KEY, JSON.stringify({ path: path, at: Date.now() })); } catch (e) {}
  }
  function pendingAi() {
    try {
      var o = JSON.parse(sessionStorage.getItem(SSO_PENDING_KEY) || 'null');
      if (o && Date.now() - o.at < 600000) return safeAiPath(o.path);
      sessionStorage.removeItem(SSO_PENDING_KEY);
    } catch (e) {}
    return null;
  }

  // 登录/注册成功后：是从 AI 站过来登录的就接着去 AI 站，否则进 target
  function afterLogin(target) { navigateTo(target); }

  // 接入页 /?sso=ai&redirect=<AI 站路径>&silent=1。返回 true 表示已接管页面
  function takeSsoRequest() { return false; // 互跳已下线
    if (false) {
    var sp;
    try { sp = new URLSearchParams(location.search); } catch (e) { return false; }
    if (sp.get('sso') !== 'ai') return false;
    var path = safeAiPath(sp.get('redirect'));
    var silent = sp.get('silent') === '1';
    // 参数用完就清掉，刷新或返回时不会再跳一次
    try { history.replaceState(null, '', location.pathname + location.hash); } catch (e) {}
    if (getToken()) { enterAi(path, silent); return true; }
    if (silent) {
      markMainLogin(false);
      location.replace(AI_ORIGIN + path);
      return true;
    }
    savePendingAi(path);
    if (!isAuthRoute(parseHash().route)) { try { history.replaceState(null, '', location.pathname + '#/login'); } catch (e) {} }
    return false;
  }

  }
  // 没登录主站、但 AI 站登录着：去 AI 站换票据回来。每个标签页只试一次，返回 true 表示已接管页面
  function tryAutoLogin() { return false; // 互跳已下线
    if (false) {
    if (location.hostname !== MAIN_HOST || getToken() || !hasCookie('xingyu_ai_login')) return false;
    var parsed = parseHash();
    if (parsed.route === 'register' || parsed.route === 'reset-password') return false;
    try {
      var sp = new URLSearchParams(location.search);
      if (['verify', 'code', 'sso', 'trade_status', 'out_trade_no'].some(function (k) { return sp.has(k) || k in parsed.query; })) return false;
      if (parsed.query.sso_error || pendingAi() || localStorage.getItem(SSO_OPTOUT_KEY)) return false;
      if (sessionStorage.getItem(SSO_TRIED_KEY)) return false;
      sessionStorage.setItem(SSO_TRIED_KEY, '1');
      if (sessionStorage.getItem(SSO_TRIED_KEY) !== '1') return false;
      if (parsed.route !== 'login') sessionStorage.setItem(SSO_BACK_KEY, location.hash);
    } catch (e) { return false; } // 存不了「已试过」就不跳，避免循环
    var done = false;
    function giveUp() {
      if (done) return;
      done = true;
      try { window.stop(); } catch (e) {}
      onRouteChange();
    }
    renderSsoWait('正在用星屿AI账号登录…', '用其他方式登录', giveUp);
    // 先确认 AI 站活着再跳，它挂了时主站照常显示登录页
    withTimeout(fetch(AI_ORIGIN + '/auth/xingyu/ping', { mode: 'cors', credentials: 'omit', cache: 'no-store' }), 2500).then(function (res) {
      if (done) return;
      if (!res.ok) { giveUp(); return; }
      location.replace(AI_ORIGIN + '/auth/xingyu/start?silent=1');
      setTimeout(giveUp, 10000);
    }, giveUp);
    return true;
  }

  }
  // 星屿 API 引流横幅：点击走 data-api-go 一键登录（openApi 换票据直达）
  function renderHomeApi() {
    return (
      '<button type="button" class="sl-aib sl-apib" data-api-go>' +
        '<span class="sl-aib-icon" aria-hidden="true">' + ICONS.spark + '</span>' +
        '<span class="sl-aib-text"><b>星屿 API · GPT API</b>' +
          '<span>模型倍率0.1x，充值和订阅套餐都划算</span>' +
          '<span class="sl-apib-tags"><i>¥10起充</i><i>订阅套餐¥18.8起</i></span>' +
        '</span>' +
        '<span class="sl-aib-btn">一键登录直达</span>' +
      '</button>'
    );
  }

  /* -------------------- Theme & Palette -------------------- */
  function normalizePalette(raw) {
    var c = String(raw || '').trim();
    if (c === 'obsidian' || c === 'black') return 'obsidian';
    if (c === 'warm_ivory') return 'warm_ivory';
    return 'tech_blue';
  }

  function currentPalette() {
    return normalizePalette(settings().theme && settings().theme.color);
  }

  function applyAppearance() {
    var savedTheme = localStorage.getItem(THEME_KEY) || 'auto';
    var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    var isDark = savedTheme === 'dark' || (savedTheme === 'auto' && prefersDark);
    document.documentElement.setAttribute('data-sl-theme', isDark ? 'dark' : 'light');
    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.setAttribute('data-sl-palette', currentPalette());
    document.documentElement.removeAttribute('data-sl-accent');
  }

  // 外观模式：auto（跟随系统）/ light / dark。auto 时系统切换深浅色会实时跟随
  function themeMode() {
    var v = localStorage.getItem(THEME_KEY);
    return v === 'light' || v === 'dark' ? v : 'auto';
  }
  function setThemeMode(mode) {
    if (mode === 'auto') localStorage.removeItem(THEME_KEY);
    else localStorage.setItem(THEME_KEY, mode);
    applyAppearance();
    render();
  }
  function watchSystemTheme() {
    if (!window.matchMedia) return;
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    var onChange = function () {
      if (themeMode() !== 'auto') return;
      applyAppearance();
      render();
    };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
    else if (mq.addListener) mq.addListener(onChange);
  }

  function toggleDarkMode() {
    var cur = document.documentElement.getAttribute('data-sl-theme') === 'dark';
    localStorage.setItem(THEME_KEY, cur ? 'light' : 'dark');
    applyAppearance();
    render();
  }

  /* -------------------- Toast & Sheet -------------------- */
  function toast(msg, isError) {
    var wrap = document.getElementById('sl-toast-wrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'sl-toast-wrap';
      wrap.className = 'ios-toast-wrap';
      document.body.appendChild(wrap);
    }
    var item = document.createElement('div');
    item.className = 'ios-toast';
    item.innerHTML = '<span style="color:' + (isError ? 'var(--ios-red)' : 'var(--ios-green)') + '">' + (isError ? '●' : '✓') + '</span><span>' + esc(msg) + '</span>';
    wrap.appendChild(item);
    setTimeout(function () { item.remove(); }, 2800);
  }

  // 按钮提交中状态：禁用 + 换文案，fn 返回的 Promise 结束后恢复，防止重复点击重复提交。
  // fn 里要自己 catch 掉错误（toast），这里只负责按钮状态。按钮已被重渲染掉时不再恢复。
  function runBusy(btn, busyText, fn) {
    if (!btn || btn.disabled) return Promise.resolve();
    var orig = btn.innerHTML;
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    if (busyText) btn.textContent = busyText;
    var p;
    try { p = Promise.resolve(fn()); } catch (e) { p = Promise.reject(e); }
    return p.catch(function (e) { toast((e && e.message) || '操作失败', true); }).finally(function () {
      if (!document.body.contains(btn)) return;
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      btn.innerHTML = orig;
    });
  }

  // 危险操作二次确认：第一次点击把按钮变成「再点一次确认」，3 秒内再点才执行，超时自动复原
  function confirmTap(btn, confirmText, onConfirm) {
    if (btn.getAttribute('data-confirming') === '1') {
      clearTimeout(btn._confirmTimer);
      btn.removeAttribute('data-confirming');
      btn.classList.remove('is-confirming');
      if (btn._confirmOrig != null) btn.innerHTML = btn._confirmOrig;
      onConfirm();
      return;
    }
    btn._confirmOrig = btn.innerHTML;
    btn.setAttribute('data-confirming', '1');
    btn.classList.add('is-confirming');
    btn.textContent = confirmText;
    btn._confirmTimer = setTimeout(function () {
      if (btn.getAttribute('data-confirming') !== '1') return;
      btn.removeAttribute('data-confirming');
      btn.classList.remove('is-confirming');
      btn.innerHTML = btn._confirmOrig;
    }, 3000);
  }

  // 确认弹窗：说明 + 危险按钮，确认后执行 onOk（可返回 Promise，期间按钮显示处理中）
  function confirmSheet(title, message, okText, onOk, okClass) {
    openSheet(title,
      '<p class="sl-muted" style="font-size:13.5px;margin:0 0 16px;line-height:1.6">' + esc(message) + '</p>' +
      '<div style="display:flex;gap:10px">' +
        '<button type="button" id="sl-confirm-cancel" class="ios-btn ios-btn-gray" style="flex:1">取消</button>' +
        '<button type="button" id="sl-confirm-ok" class="ios-btn ' + (okClass || 'ios-btn-danger') + '" style="flex:1">' + esc(okText) + '</button>' +
      '</div>',
      function (root) {
        root.querySelector('#sl-confirm-cancel').addEventListener('click', closeSheet);
        var ok = root.querySelector('#sl-confirm-ok');
        ok.addEventListener('click', function () { runBusy(ok, '处理中...', onOk); });
      });
  }

  var sheetReturnFocus = null;
  var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';

  function onSheetKeydown(e) {
    if (e.key === 'Escape') { closeSheet(); return; }
    // Tab 焦点锁在弹窗内循环，不会跑到背后的页面上
    if (e.key !== 'Tab') return;
    var sheet = document.querySelector('#sl-sheet-backdrop .ios-sheet');
    if (!sheet) return;
    var items = Array.prototype.filter.call(sheet.querySelectorAll(FOCUSABLE), function (el) { return el.offsetParent !== null; });
    if (!items.length) { e.preventDefault(); sheet.focus(); return; }
    var first = items[0], last = items[items.length - 1];
    var inside = sheet.contains(document.activeElement);
    if (e.shiftKey && (document.activeElement === first || !inside)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && (document.activeElement === last || !inside)) { e.preventDefault(); first.focus(); }
  }

  // 手机底部弹窗：按住顶栏往下拖超过 90px（或快速下滑）关闭，拖得不够就弹回
  function bindSheetSwipe(backdrop) {
    var sheet = backdrop.querySelector('.ios-sheet');
    var head = backdrop.querySelector('.ios-sheet-head');
    if (!sheet || !head || !window.matchMedia || !window.matchMedia('(max-width: 767px)').matches) return;
    var startY = 0, startT = 0, dy = 0, dragging = false, pid = null;
    head.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse' || e.target.closest('button,a,input')) return;
      dragging = true; pid = e.pointerId; startY = e.clientY; startT = Date.now(); dy = 0;
      sheet.style.transition = 'none';
      try { head.setPointerCapture(pid); } catch (err) {}
    });
    head.addEventListener('pointermove', function (e) {
      if (!dragging || e.pointerId !== pid) return;
      dy = Math.max(0, e.clientY - startY);
      sheet.style.transform = 'translateY(' + dy + 'px)';
    });
    function end(e) {
      if (!dragging || (e && e.pointerId !== pid)) return;
      dragging = false;
      var fast = dy > 40 && dy / Math.max(1, Date.now() - startT) > 0.6;
      sheet.style.transition = 'transform .22s cubic-bezier(.22, 1, .36, 1)';
      if (dy > 90 || fast) {
        sheet.style.transform = 'translateY(100%)';
        setTimeout(closeSheet, 180);
      } else {
        sheet.style.transform = '';
      }
    }
    head.addEventListener('pointerup', end);
    head.addEventListener('pointercancel', end);

    // 内容已经滚到顶时，在内容区往下拉也能关闭（往上滑仍然是正常滚动）
    var body = backdrop.querySelector('.ios-sheet-body');
    if (!body) return;
    var tY = 0, tT = 0, pulling = false, tracking = false;
    body.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1 || body.scrollTop > 0) { tracking = false; return; }
      if (e.target.closest && e.target.closest('input,textarea,select,[contenteditable]')) { tracking = false; return; }
      tracking = true; pulling = false; tY = e.touches[0].clientY; tT = Date.now(); dy = 0;
    }, { passive: true });
    body.addEventListener('touchmove', function (e) {
      if (!tracking) return;
      var d = e.touches[0].clientY - tY;
      if (!pulling) {
        if (d <= 4 || body.scrollTop > 0) { if (d < -4) tracking = false; return; }
        pulling = true; startT = tT;
        sheet.style.transition = 'none';
      }
      if (e.cancelable) e.preventDefault();
      dy = Math.max(0, d);
      sheet.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: false });
    function tEnd() {
      if (!tracking) return;
      tracking = false;
      if (!pulling) return;
      pulling = false; dragging = true; pid = null;
      end();
    }
    body.addEventListener('touchend', tEnd);
    body.addEventListener('touchcancel', tEnd);
  }

  /* ---- 弹窗与返回键：打开弹窗时压一条历史记录，返回键 / 侧滑返回只关弹窗，不让背后页面跳走 ---- */
  var sheetHist = { backPending: false, pendingNav: null, pushAfterBack: false };
  function isSheetEntry() { return !!(window.history && history.state && history.state.slSheet); }
  function pushSheetHistory() {
    if (!window.history || !history.pushState) return;
    if (sheetHist.backPending) { sheetHist.pushAfterBack = true; return; }
    if (isSheetEntry()) return;
    try { history.pushState({ slSheet: 1 }, '', location.href); } catch (e) {}
  }
  function popSheetHistory() {
    if (!isSheetEntry() || sheetHist.backPending) return;
    sheetHist.backPending = true;
    history.back();
  }
  function onHistoryPop() {
    if (sheetHist.backPending) {
      // 关闭弹窗时自己发起的 back 完成了：补上期间被推迟的跳转 / 新弹窗的历史记录
      sheetHist.backPending = false;
      var nav = sheetHist.pendingNav;
      sheetHist.pendingNav = null;
      if (sheetHist.pushAfterBack) { sheetHist.pushAfterBack = false; if (state.sheetOpen) pushSheetHistory(); }
      if (nav) navigateTo(nav);
      return;
    }
    if (state.sheetOpen) { closeSheet(false, true); return; }
    // 前进 / 后退（站内点击跳转也会触发 popstate，靠 appNavAt 区分）：紧接着的 hashchange 恢复该页上次的滚动位置
    if (Date.now() - (state.appNavAt || 0) > 400) state.historyNavAt = Date.now();
    // 落到一条已经没有弹窗的旧记录上（比如弹窗里点链接跳走后再返回）：当普通记录处理
    if (isSheetEntry()) { try { history.replaceState(null, '', location.href); } catch (e) {} }
  }

  /* ---- 弹窗打开时锁住背后页面（iOS 上 body overflow:hidden 锁不住，用 position:fixed） ---- */
  var lockedScrollY = null;
  function lockPageScroll() {
    if (lockedScrollY !== null) return;
    lockedScrollY = window.pageYOffset || 0;
    var bs = document.body.style;
    bs.position = 'fixed'; bs.top = (-lockedScrollY) + 'px'; bs.left = '0'; bs.right = '0'; bs.width = '100%';
  }
  function unlockPageScroll() {
    if (lockedScrollY === null) return;
    var y = lockedScrollY;
    lockedScrollY = null;
    var bs = document.body.style;
    bs.position = ''; bs.top = ''; bs.left = ''; bs.right = ''; bs.width = '';
    if (window.scrollTo) window.scrollTo(0, y);
  }

  /* ---- 弹窗和软键盘 ----
     平时弹窗只靠 CSS 贴住屏幕四边：iOS 上工具栏收放后 visualViewport 可能还是旧值，用它定高会在底部空出一截。
     只有键盘真的弹出来时，才按可视区域把弹窗收到键盘上方，并让输入框留在可见位置 ---- */
  var sheetVV = null;
  function isTextField(el) {
    return !!el && (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && !/^(checkbox|radio|button|submit|range|file|color)$/i.test(el.type)));
  }
  function bindSheetViewport(backdrop) {
    unbindSheetViewport();
    var vv = window.visualViewport;
    var kb = false, full = 0, poll = null, timers = [];
    function showInput() {
      var t = document.activeElement;
      var box = t && t.closest && t.closest('.ios-sheet-body');
      if (!box) return;
      // 只滚弹窗里的内容，不用 scrollIntoView：它会连整个页面一起推走
      var a = t.getBoundingClientRect(), b = box.getBoundingClientRect();
      if (a.top < b.top + 12 || a.bottom > b.bottom - 12) box.scrollTop += a.top - b.top - Math.max(12, (b.height - a.height) / 3);
    }
    function fit() {
      if (!vv) return;
      var t = document.activeElement;
      var typing = isTextField(t) && backdrop.contains(t) && !(vv.scale > 1.05);
      if (!kb) full = Math.max(backdrop.offsetHeight, document.documentElement.clientHeight);
      var on = typing && full - vv.height > 120;
      if (on) {
        backdrop.style.top = vv.offsetTop + 'px';
        backdrop.style.bottom = 'auto';
        backdrop.style.height = vv.height + 'px';
      }
      if (on === kb) return;
      kb = on;
      backdrop.classList.toggle('is-kb', on);
      if (on) {
        showInput();
        // 有的 iOS 浏览器收键盘、收工具栏时不发 resize，键盘开着期间自己盯着
        poll = setInterval(fit, 250);
      } else {
        clearInterval(poll);
        backdrop.style.top = backdrop.style.bottom = backdrop.style.height = '';
        // 键盘把页面顶上去了，收起后不会自己回来
        if (lockedScrollY !== null && window.pageYOffset && window.scrollTo) window.scrollTo(0, 0);
      }
    }
    function later(list) { list.forEach(function (ms) { timers.push(setTimeout(function () { fit(); if (kb) showInput(); }, ms)); }); }
    function onFocus(e) { if (isTextField(e.target)) later([60, 200, 400, 700]); }
    function onBlur() { later([60, 350]); }
    backdrop.addEventListener('focusin', onFocus);
    backdrop.addEventListener('focusout', onBlur);
    if (vv) { vv.addEventListener('resize', fit); vv.addEventListener('scroll', fit); }
    sheetVV = function () {
      if (vv) { vv.removeEventListener('resize', fit); vv.removeEventListener('scroll', fit); }
      clearInterval(poll);
      timers.forEach(clearTimeout);
    };
  }
  function unbindSheetViewport() {
    if (sheetVV) sheetVV();
    sheetVV = null;
  }

  function openSheet(title, bodyHtml, onMount, opts) {
    opts = opts || {};
    // 连续开弹窗（如订单 → 支付）时保留最初触发的元素，关闭后焦点回到它
    var firstOpen = !state.sheetOpen;
    if (firstOpen) sheetReturnFocus = document.activeElement;
    closeSheet('chain');
    state.sheetOpen = true;
    if (firstOpen) { lockPageScroll(); pushSheetHistory(); }
    var backdrop = document.createElement('div');
    backdrop.id = 'sl-sheet-backdrop';
    backdrop.className = 'ios-sheet-backdrop';
    backdrop.innerHTML =
      '<div class="ios-sheet' + (opts.wide ? ' ios-sheet-wide' : '') + '" role="dialog" aria-modal="true" aria-labelledby="sl-sheet-title" tabindex="-1">' +
        '<div class="ios-sheet-head">' +
          '<span class="ios-sheet-grabber" aria-hidden="true"></span>' +
          '<strong id="sl-sheet-title" style="font-size:16px">' + esc(title) + '</strong>' +
          '<button type="button" id="sl-sheet-close" class="ios-btn ios-btn-gray ios-btn-sm">关闭</button>' +
        '</div>' +
        '<div class="ios-sheet-body">' + bodyHtml + '</div>' +
      '</div>';
    document.body.classList.add('sl-sheet-open');
    document.body.appendChild(backdrop);
    bindSheetViewport(backdrop);
    backdrop.addEventListener('click', function (e) {
      if (e.target === backdrop) closeSheet();
    });
    backdrop.querySelector('#sl-sheet-close').addEventListener('click', closeSheet);
    window.addEventListener('keydown', onSheetKeydown);
    bindSheetSwipe(backdrop);
    if (typeof onMount === 'function') onMount(backdrop);
    // 焦点移进弹窗（不自动聚焦输入框，免得手机上一打开就弹键盘）
    var sheetEl = backdrop.querySelector('.ios-sheet');
    if (sheetEl && !sheetEl.contains(document.activeElement)) { try { sheetEl.focus({ preventScroll: true }); } catch (e) { sheetEl.focus(); } }
  }

  // keepFocus === true：路由切换时关闭，不恢复焦点、不动历史记录；'chain'：openSheet 连续开弹窗，连滚动锁也保留。
  // fromHistory：由返回键触发，历史记录已经退回，不再 back。
  function closeSheet(keepFocus, fromHistory) {
    var chain = keepFocus === 'chain';
    if (chain) keepFocus = true;
    if (state.pollTimer) { clearInterval(state.pollTimer); state.pollTimer = null; }
    window.removeEventListener('keydown', onSheetKeydown);
    document.body.classList.remove('sl-sheet-open');
    var wasOpen = state.sheetOpen;
    state.sheetOpen = false;
    unbindSheetViewport();
    var el = document.getElementById('sl-sheet-backdrop');
    if (el) el.remove();
    // 连续开弹窗时 openSheet 会马上再锁一次，这里只在真正关闭时解锁
    if (wasOpen && !chain) unlockPageScroll();
    if (wasOpen && keepFocus !== true && fromHistory !== true) popSheetHistory();
    if (el && keepFocus !== true && sheetReturnFocus && document.body.contains(sheetReturnFocus)) {
      try { sheetReturnFocus.focus({ preventScroll: true }); } catch (e) {}
    }
    if (keepFocus !== true) sheetReturnFocus = null;
    // 关弹窗后把公告条的滚动倒计时重打满，避免刚关掉就立刻切走、用户还没看清当前这条
    if (el && state.noticeTickerRestart) state.noticeTickerRestart();
  }

  /* -------------------- API Client -------------------- */
  // 后端 User 中间件对无效/已注销的令牌返回 403「未登录或登陆已过期」（不是 401），两种都按登录失效处理；
  // 其它 403（如业务拒绝）带的是别的提示，不受影响
  function isAuthExpired(status, json) {
    if (status === 401) return true;
    if (status !== 403) return false;
    var msg = (json && json.message) || '';
    return /未登录|登[陆录]已过期/.test(msg);
  }

  function api(path, opts) {
    opts = opts || {};
    var base = (window.routerBase || '/').replace(/\/?$/, '/');
    var headers = { 'Accept': 'application/json' };
    var token = getToken();
    if (token && !opts.noAuth) headers['Authorization'] = token;
    var fetchOpts = { method: opts.method || 'GET', headers: headers };
    if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json';
      fetchOpts.body = JSON.stringify(opts.body);
    }
    return fetch(base + 'api/v1/' + path, fetchOpts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (json) {
        if (isAuthExpired(res.status, json) && !opts.noAuth) {
          // 登录态失效（被其它设备「登出其他设备」、会话被后台删除、令牌过期等）：清掉本地令牌并回到登录页，
          // 否则令牌一直留在本地，每个页面都报「未登录或登陆已过期」，连「退出登录」所在的个人页都打不开
          clearToken();
          // 被「登出其他设备」踢下线、改过密码等：不能靠 AI 站的登录又自动登回来
          try { localStorage.setItem(SSO_OPTOUT_KEY, '1'); } catch (e) {}
          state.sub = null; state.info = null;
          if (!isAuthRoute(state.route)) {
            if (!state.authExpiredToastAt || Date.now() - state.authExpiredToastAt > 3000) {
              state.authExpiredToastAt = Date.now();
              toast('登录已失效，请重新登录', true);
            }
            navigate('login');
          }
          var authErr = new Error((json && json.message) || '登录已过期，请重新登录');
          authErr.status = res.status;
          authErr.authExpired = true;
          throw authErr;
        }
        if (!res.ok) {
          var firstErr = json && json.errors && Object.values(json.errors)[0];
          var msg = (Array.isArray(firstErr) ? firstErr[0] : null) || (json && json.message) || ('请求失败 (' + res.status + ')');
          var err = new Error(msg);
          err.status = res.status;
          err.data = json && json.data;
          throw err;
        }
        return json;
      });
    });
  }

  function copyText(text, okMsg) {
    if (!text) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(function () {
        toast(okMsg || '已复制到剪贴板');
      }, function () {
        fallbackCopy(text, okMsg);
      });
    } else {
      fallbackCopy(text, okMsg);
    }
  }

  function fallbackCopy(text, okMsg) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); toast(okMsg || '已复制到剪贴板'); }
    catch (e) { toast('复制失败，请手动复制', true); }
    ta.remove();
  }

  /* -------------------- Routing -------------------- */
  function parseHash() {
    var h = location.hash || '';
    var qIdx = h.indexOf('?');
    var queryStr = qIdx !== -1 ? h.slice(qIdx + 1) : '';
    var clean = (qIdx !== -1 ? h.slice(0, qIdx) : h).replace(/^#\/?/, '');
    var parts = clean.split('/').filter(Boolean);
    var route = parts[0] || (getToken() ? 'dashboard' : 'login');
    var param = parts[1] || null;
    var query = {};
    if (queryStr) {
      queryStr.split('&').forEach(function (kv) {
        var pair = kv.split('=');
        if (pair[0]) query[decodeURIComponent(pair[0])] = decodeURIComponent(pair[1] || '');
      });
    }
    return { route: route, param: param, query: query };
  }

  function navigate(route, param) {
    navigateTo('#/' + route + (param ? '/' + encodeURIComponent(param) : ''));
  }

  function navigateTo(target) {
    // 刚关弹窗、历史记录还在退回中：等退回完成再跳，否则新页面会被这次 back 退掉
    if (sheetHist.backPending) { sheetHist.pendingNav = target; return; }
    if (location.hash === target) { onRouteChange(); return; }
    // 弹窗开着直接跳页：替换掉弹窗那条记录，免得返回时多停一下
    state.appNavAt = Date.now();
    if (state.sheetOpen && isSheetEntry()) { location.replace(target); return; }
    location.hash = target;
  }

  function isAuthRoute(r) {
    return r === 'login' || r === 'register' || r === 'reset-password';
  }

  function activeDockKey(route) {
    if (route === 'dashboard' || route === 'traffic' || route === 'activity' || route === 'lottery' || route === 'campaign') return 'dashboard';
    if (route === 'plan') return 'plan';
    if (route === 'node') return 'node';
    if (route === 'ticket') return 'ticket';
    return 'profile';
  }

  /* -------------------- Data Loaders -------------------- */
  var dashboardInFlight = null;
  function loadDashboardData(force) {
    if (!force && state.sub) return Promise.resolve();
    if (!force && dashboardInFlight) return dashboardInFlight;
    dashboardInFlight = Promise.all([
      api('user/getSubscribe').then(function (r) { state.sub = r.data; }),
      api('user/info').then(function (r) { state.info = r.data; }).catch(function () {}),
      api('user/invite/fetch').then(function (r) { state.invite = r.data; }).catch(function () {}),
      api('user/notice/fetch').then(function (r) {
        state.notices = Array.isArray(r.data) ? r.data : [];
        state.noticeTotal = Number(r.total) || state.notices.length;
        state.noticePage = 1;
        state.noticePopups = Array.isArray(r.popup) ? r.popup : [];
        if (state.noticeTickerIdx >= state.notices.length) state.noticeTickerIdx = 0;
      }).catch(function () {}),
      api('user/server/fetch').then(function (r) { state.servers = Array.isArray(r.data) ? r.data : []; }).catch(function () {}),
      api('user/activity/fetch').then(function (r) { state.activities = Array.isArray(r.data) ? r.data : []; }).catch(function () {}),
      api('user/checkin/status').then(function (r) { state.checkin = r.data || null; }).catch(function () {}),
      loadTgPromo(),
      loadCampaign(),
      api('user/speedNotice').then(function (r) { state.speedNotice = (r.data && r.data.active) ? r.data : null; }).catch(function () {}),
      api('user/shareNotice').then(function (r) { state.shareNotice = (r.data && r.data.active) ? r.data : null; }).catch(function () {}),
      api('user/lottery/status').then(function (r) { state.lottery = r.data || null; }).catch(function () {}),
      api('user/comm/config').then(function (r) { state.userConfig = r.data; }).catch(function () {}),
      loadCapacity(),
      api('user/getStat').then(function (r) { state.stat = r.data; }).catch(function () {}),
      api('user/stat/getTrafficLog').then(function (r) { state.trafficLogs = Array.isArray(r.data) ? r.data : []; }).catch(function () {})
    ]).then(function () {
      state.dashLoadedAt = Date.now();
    }).finally(function () {
      dashboardInFlight = null;
    });
    return dashboardInFlight;
  }

  // 用户规模：付费用户数/上限、是否满员、自己满员时能不能开通新订阅（功能关闭时 enable=false）
  function loadCapacity() {
    return api('user/capacity').then(function (r) { state.capacity = r.data || { enable: false }; }).catch(function () {});
  }
  function capacityOn() { return !!(state.capacity && state.capacity.enable); }
  // 满员时从没买过套餐的账号不能开通新订阅
  function capacityBuyBlocked() { return capacityOn() && !!state.capacity.new_buy_blocked; }

  // 该路由是否已有可直接显示的缓存数据：有就先渲染缓存、后台刷新，没有才显示骨架屏
  function hasRouteData(route) {
    if (route === 'dashboard') return !!state.sub;
    if (route === 'plan') return !!(state.sub && state.plans);
    if (route === 'node') return state.servers != null;
    if (route === 'order') return state.orders != null;
    if (route === 'ticket') return state.tickets != null;
    if (route === 'invite') return !!(state.sub && state.invite && state.inviteDetails);
    if (route === 'traffic') return !!(state.sub && state.trafficLogs);
    if (route === 'traffic-pack') return !!(state.sub && state.trafficPack);
    if (route === 'knowledge') return state.knowledge != null;
    if (route === 'activity') return state.activities != null;
    if (route === 'lottery') return state.lottery != null;
    if (route === 'campaign') return state.campaign != null;
    if (route === 'profile') return !!(state.sub && state.sessions);
    if (route === 'devices') return state.sessions != null;
    if (route === 'scale') return state.capacity != null;
    return false;
  }

  var DASH_STALE_MS = 60 * 1000;          // 切回首页时超过 1 分钟就后台刷新一次
  var DASH_AUTO_REFRESH_MS = 5 * 60 * 1000; // 停在页面上时每 5 分钟刷新一次（页面在后台时不刷）

  // 后台刷新完成后重渲染当前页；用户正在页面里的输入框打字时不打断，等下次再刷
  function softRender(route) {
    if (state.route !== route || state.loadingRoute) return;
    var ae = document.activeElement;
    var app = document.getElementById('app');
    if (ae && app && app.contains(ae) && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName)) return;
    var y = window.scrollY;
    render();
    if (y && window.scrollTo) window.scrollTo(0, y);
  }

  function refreshDashboardInBackground() {
    if (dashboardInFlight || !getToken()) return;
    loadDashboardData(true).then(function () { softRender(state.route); }).catch(function () {});
  }

  function loadRouteData(route) {
    if (route === 'dashboard') {
      // 未开通订阅时首页要展示推荐套餐和待支付订单，顺带拉一次
      return loadDashboardData(false).then(function () {
        if (planState() !== 'none') return;
        return Promise.all([
          state.plans ? null : api('user/plan/fetch').then(function (r) { state.plans = Array.isArray(r.data) ? r.data : []; }).catch(function () {}),
          api('user/order/fetch').then(function (r) { state.orders = Array.isArray(r.data) ? r.data : []; }).catch(function () {})
        ]);
      });
    }
    if (route === 'plan') {
      return Promise.all([
        loadDashboardData(false),
        api('user/plan/fetch').then(function (r) { state.plans = Array.isArray(r.data) ? r.data : []; }),
        // 顺带拉订单列表，套餐页顶部提示未支付订单
        api('user/order/fetch').then(function (r) { state.orders = Array.isArray(r.data) ? r.data : []; }).catch(function () {})
      ]);
    }
    if (route === 'node') {
      return api('user/server/fetch').then(function (r) { state.servers = Array.isArray(r.data) ? r.data : []; });
    }
    if (route === 'order') {
      return api('user/order/fetch').then(function (r) { state.orders = Array.isArray(r.data) ? r.data : []; });
    }
    if (route === 'ticket') {
      return api('user/ticket/fetch').then(function (r) { state.tickets = Array.isArray(r.data) ? r.data : []; });
    }
    if (route === 'invite') {
      return Promise.all([
        loadDashboardData(false),
        api('user/invite/fetch').then(function (r) { state.invite = r.data; }),
        api('user/invite/details').then(function (r) {
          state.inviteDetails = Array.isArray(r.data) ? r.data : [];
          state.inviteDetailsTotal = Number(r.total) || state.inviteDetails.length;
          state.inviteDetailsPage = 1;
        }).catch(function () {}),
        api('user/invite/rewards').then(function (r) { state.inviteRewards = r.data || null; state.inviteRewardsPage = 1; }).catch(function () {})
      ]);
    }
    if (route === 'traffic') {
      return Promise.all([
        loadDashboardData(false),
        api('user/stat/getTrafficLog').then(function (r) { state.trafficLogs = Array.isArray(r.data) ? r.data : []; })
      ]);
    }
    if (route === 'traffic-pack') {
      var tp = state.trafficPack || {};
      return loadTrafficPack(tp, true).then(function () { state.trafficPack = tp; });
    }
    if (route === 'activity') {
      return Promise.all([
        loadDashboardData(false),
        api('user/activity/fetch').then(function (r) { state.activities = Array.isArray(r.data) ? r.data : []; }),
        api('user/checkin/status').then(function (r) { state.checkin = r.data || null; }).catch(function () {}),
        api('user/lottery/status').then(function (r) { state.lottery = r.data || null; }).catch(function () {})
      ]);
    }
    if (route === 'lottery') {
      resetLotteryFx();
      return Promise.all([
        loadDashboardData(false),
        api('user/lottery/status').then(function (r) { state.lottery = r.data || null; })
      ]);
    }
    if (route === 'campaign') {
      return Promise.all([
        loadDashboardData(false),
        loadCampaign(),
        loadTgPromo(),
        api('user/checkin/status').then(function (r) { state.checkin = r.data || null; }).catch(function () {}),
        api('user/lottery/status').then(function (r) { state.lottery = r.data || null; }).catch(function () {}),
        api('user/recharge/config').then(function (r) { state.recharge = r.data || null; }).catch(function () { state.recharge = null; })
      ]);
    }
    if (route === 'knowledge') {
      return api('user/knowledge/fetch?language=zh-CN').then(function (r) { state.knowledge = r.data || {}; });
    }
    if (route === 'devices') return loadSessions();
    if (route === 'scale') return Promise.all([loadDashboardData(false), loadCapacity()]);
    if (route === 'profile') {
      return Promise.all([
        loadDashboardData(false),
        loadSessions().catch(function () {}),
        api('user/gift-card/history').then(function (r) { state.giftHistory = Array.isArray(r.data) ? r.data : []; }).catch(function () {}),
        api('user/recharge/config').then(function (r) { state.recharge = r.data || null; }).catch(function () { state.recharge = null; })
      ]);
    }
    return Promise.resolve();
  }

  /* -------------------- Actions & Sheets -------------------- */
  function resolveSubscribeFetchUrl(subUrl) {
    var baseUrl = String(subUrl || '').trim();
    if (!baseUrl) return '';
    try {
      var parsed = new URL(baseUrl, location.origin);
      // Avoid Mixed Content or cross-origin blocks when subscribe_url uses http:// or another origin
      if ((location.protocol === 'https:' && parsed.protocol === 'http:') || parsed.origin !== location.origin) {
        baseUrl = location.origin + parsed.pathname + parsed.search;
      }
    } catch (e) {}
    return baseUrl + (baseUrl.indexOf('?') === -1 ? '?flag=meta' : '&flag=meta');
  }

  function planState() {
    var s = state.sub || {};
    if (!s.plan_id || !s.plan) return 'none';
    if (s.expired_at && Number(s.expired_at) * 1000 <= Date.now()) return 'expired';
    return 'ok';
  }
  function needPlan() {
    if (planState() === 'expired') toast('订阅已到期，请先续费', true);
    else toast('请先订阅套餐', true);
    navigate('plan');
  }

  function exportClashConfig() {
    if (planState() !== 'ok') {
      if (!state.sub) {
        api('user/getSubscribe').then(function (r) { state.sub = r.data; exportClashConfig(); }).catch(function (e) { toast(e.message, true); });
        return;
      }
      needPlan();
      return;
    }
    var subUrl = state.sub && state.sub.subscribe_url;
    if (!subUrl) {
      api('user/getSubscribe').then(function (r) {
        state.sub = r.data;
        if (state.sub && state.sub.subscribe_url) exportClashConfig();
        else toast('暂无订阅链接', true);
      }).catch(function (e) { toast(e.message, true); });
      return;
    }
    var dlUrl = resolveSubscribeFetchUrl(subUrl);
    fetch(dlUrl).then(function (r) {
      if (!r.ok) throw new Error('配置文件获取失败');
      return r.text();
    }).then(function (text) {
      if (!text || text.indexOf('proxies') === -1) throw new Error('暂未获取到有效配置');
      var blob = new Blob([text], { type: 'text/yaml' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = '星屿.yaml';
      document.body.appendChild(a);
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
      toast('已导出 星屿.yaml');
    }).catch(function () {
      toast('导出失败，请复制订阅链接手动导入', true);
    });
  }

  function openSubscribeSheet() {
    if (planState() !== 'ok') {
      if (!state.sub) {
        api('user/getSubscribe').then(function (r) { state.sub = r.data; openSubscribeSheet(); }).catch(function (e) { toast(e.message, true); });
        return;
      }
      needPlan();
      return;
    }
    var url = (state.sub && state.sub.subscribe_url) || '';
    if (!url) { toast('当前暂无有效订阅链接', true); return; }
    var enc = encodeURIComponent(url);
    var b64 = btoa(unescape(encodeURIComponent(url)));
    var qrSvg = window.SLQR ? window.SLQR.toSvg(url, 176) : '';
    var nameEnc = encodeURIComponent(siteTitle());

    var html =
      '<div style="text-align:center;margin-bottom:16px">' +
        '<div style="display:inline-block;padding:10px;background:#fff;border-radius:16px;box-shadow:var(--ios-shadow)">' + qrSvg + '</div>' +
        '<div class="sl-muted" style="font-size:12px;margin-top:8px">使用 Shadowrocket / 客户端扫码导入</div>' +
      '</div>' +
      '<div class="ios-group" style="margin-bottom:14px">' +
        '<div class="ios-row ios-row-clickable" data-action="copy-sub">' +
          '<div class="ios-badge-icon" style="background:var(--ios-accent)">' + ICONS.copy + '</div>' +
          '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600">复制订阅链接</div><div class="sl-muted" style="font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(url) + '</div></div>' +
          '<span class="sl-faint">›</span>' +
        '</div>' +
        // 一键导入按当前系统排序：对应客户端放最前并标「推荐」
        (function () {
          var pf = userPlatform();
          var rows = [
            { best: ['ios'], html: '<a class="ios-row ios-row-clickable" href="shadowrocket://add/sub://' + esc(b64) + '?remark=' + nameEnc + '">' +
                '<div class="ios-badge-icon" style="background:var(--ios-indigo)">' + ICONS.rocket + '</div>' +
                '<div style="flex:1"><div style="font-size:14px;font-weight:600">导入到 Shadowrocket</div><div class="sl-muted" style="font-size:12px">iOS / iPadOS 一键拉起</div></div>' +
                '<span class="sl-faint">›</span>' +
              '</a>' },
            { best: ['windows', 'mac', 'android', 'linux'], html: '<a class="ios-row ios-row-clickable" href="clash://install-config?url=' + enc + '&name=' + nameEnc + '">' +
                '<div class="ios-badge-icon" style="background:var(--ios-green)">' + ICONS.laptop + '</div>' +
                '<div style="flex:1"><div style="font-size:14px;font-weight:600">导入到 Clash Verge / FlClash</div><div class="sl-muted" style="font-size:12px">Windows / macOS / Android</div></div>' +
                '<span class="sl-faint">›</span>' +
              '</a>' },
            { best: [], html: '<a class="ios-row ios-row-clickable" href="surge:///install-config?url=' + enc + '">' +
                '<div class="ios-badge-icon" style="background:var(--ios-orange)">' + ICONS.bolt + '</div>' +
                '<div style="flex:1"><div style="font-size:14px;font-weight:600">导入到 Surge / Loon</div><div class="sl-muted" style="font-size:12px">Apple 生态专业客户端</div></div>' +
                '<span class="sl-faint">›</span>' +
              '</a>' }
          ];
          rows.forEach(function (r, i) { r.i = i; r.rec = !!pf && r.best.indexOf(pf) !== -1; });
          rows.sort(function (a, b) { return (b.rec - a.rec) || (a.i - b.i); });
          return rows.map(function (r) { return r.rec ? r.html.replace('<span class="sl-faint">›</span>', '<span class="ios-pill ios-pill-blue" style="font-size:10.5px">推荐</span><span class="sl-faint">›</span>') : r.html; }).join('');
        })() +
        '<div class="ios-row ios-row-clickable" data-action="export-yaml">' +
          '<div class="ios-badge-icon" style="background:var(--ios-teal)">' + ICONS.download + '</div>' +
          '<div style="flex:1"><div style="font-size:14px;font-weight:600">导出配置文件 (星屿.yaml)</div><div class="sl-muted" style="font-size:12px">Clash Meta 标准 YAML 直接下载</div></div>' +
          '<span class="sl-faint">›</span>' +
        '</div>' +
      '</div>';

    openSheet('一键导入订阅', html, function (root) {
      root.querySelector('[data-action="copy-sub"]').addEventListener('click', function () {
        copyText(url, '订阅链接已复制');
      });
      root.querySelector('[data-action="export-yaml"]').addEventListener('click', exportClashConfig);
    });
  }

  /* -------------------- 公告：已读记录 / 公告中心 -------------------- */
  // 已读按 id + updated_at 记在本地：管理员改了公告内容会重新变成未读
  function noticeKey(n) { return String(n && n.id) + ':' + String((n && (n.updated_at || n.created_at)) || ''); }
  function readNoticeKeys() {
    try {
      var arr = JSON.parse(localStorage.getItem(NOTICE_READ_KEY) || '[]');
      return Array.isArray(arr) ? arr : [];
    } catch (e) { return []; }
  }
  function isNoticeRead(n) { return readNoticeKeys().indexOf(noticeKey(n)) !== -1; }
  function unreadNoticeCount() {
    var keys = readNoticeKeys();
    return (state.notices || []).filter(function (n) { return keys.indexOf(noticeKey(n)) === -1; }).length;
  }
  function markNoticesRead(list) {
    var keys = readNoticeKeys();
    var changed = false;
    (list || []).forEach(function (n) {
      var k = noticeKey(n);
      if (keys.indexOf(k) === -1) { keys.push(k); changed = true; }
    });
    if (!changed) return;
    if (keys.length > 200) keys = keys.slice(-200);
    try { localStorage.setItem(NOTICE_READ_KEY, JSON.stringify(keys)); } catch (e) {}
    syncNoticeUnreadUi();
  }
  // 只改未读标记，不整页重渲染（弹窗开着时首页还在背后）
  function syncNoticeUnreadUi() {
    var keys = readNoticeKeys();
    document.querySelectorAll('[data-notice-key]').forEach(function (el) {
      el.classList.toggle('is-unread', keys.indexOf(el.getAttribute('data-notice-key')) === -1);
    });
    var unread = unreadNoticeCount();
    document.querySelectorAll('[data-notice-unread-count]').forEach(function (el) {
      el.textContent = unread > 0 ? (unread + ' 条未读') : '';
      el.hidden = unread === 0;
    });
    var bar = document.getElementById('sl-notice-bar');
    if (bar) bar.classList.toggle('has-unread', unread > 0);
  }

  function noticeTags(n) {
    var t = n && n.tags;
    if (typeof t === 'string') {
      try { t = JSON.parse(t); } catch (e) { t = t ? [t] : []; }
    }
    return Array.isArray(t) ? t.filter(function (x) { return x != null && String(x).trim() !== ''; }).slice(0, 3) : [];
  }
  function noticeTagsHtml(n) {
    return noticeTags(n).map(function (t) { return '<span class="sl-notice-tag">' + esc(t) + '</span>'; }).join('');
  }
  // 公告时间：今天 / 昨天 / N 天前 / 具体日期
  function noticeTime(n) {
    var ts = n && (n.updated_at || n.created_at);
    if (!ts) return '';
    var ms = Number(ts) > 1e12 ? Number(ts) : Number(ts) * 1000;
    if (!Number.isFinite(ms)) return fmtDate(ts);
    var d0 = new Date(); d0.setHours(0, 0, 0, 0);
    var d1 = new Date(ms); d1.setHours(0, 0, 0, 0);
    var days = Math.round((d0 - d1) / 86400000);
    if (days <= 0) return '今天';
    if (days === 1) return '昨天';
    if (days < 7) return days + ' 天前';
    return fmtDate(ts);
  }
  function noticeIconHtml(n, cls) {
    return n.img_url
      ? '<img class="' + cls + '" src="' + esc(n.img_url) + '" alt="" loading="lazy" onerror="this.style.visibility=\'hidden\'">'
      : '<span class="' + cls + ' sl-notice-icon-fallback">📢</span>';
  }

  function loadMoreNotices() {
    var next = (state.noticePage || 1) + 1;
    return api('user/notice/fetch?current=' + next).then(function (r) {
      var list = Array.isArray(r.data) ? r.data : [];
      var seen = {};
      state.notices.forEach(function (n) { seen[n.id] = true; });
      list.forEach(function (n) { if (!seen[n.id]) state.notices.push(n); });
      state.noticePage = next;
      if (r.total != null) state.noticeTotal = Number(r.total) || state.noticeTotal;
      if (!list.length) state.noticeTotal = state.notices.length;
    });
  }

  // 公告中心：一个弹窗里两种视图——列表（全部公告、未读标记、加载更多）和详情（上一条/下一条）
  // 从首页公告条点进来直接看详情；从「全部」点进来先看列表
  function openNoticeSheet(idx, startInList) {
    var notices = state.notices || [];
    if (!notices.length) return;
    var view = startInList ? { mode: 'list' } : { mode: 'detail', idx: Math.max(0, Math.min(notices.length - 1, idx || 0)), fromList: false };
    var listScroll = 0;
    var root = null;
    var loadingMore = false;

    function body() { return root && root.querySelector('.ios-sheet-body'); }
    function setTitle(t) { var el = root && root.querySelector('.ios-sheet-head strong'); if (el) el.textContent = t; }

    function listHtml() {
      var keys = readNoticeKeys();
      var unread = unreadNoticeCount();
      var hasMore = state.noticeTotal > state.notices.length;
      return (
        '<div class="sl-notice-list-head">' +
          '<span class="sl-muted">共 ' + Math.max(state.noticeTotal, state.notices.length) + ' 条' + (unread ? ' · <b style="color:var(--ios-red)">' + unread + ' 条未读</b>' : '') + '</span>' +
          (unread ? '<button type="button" class="ios-btn ios-btn-tinted ios-btn-sm" data-notice-act="read-all">全部标为已读</button>' : '') +
        '</div>' +
        '<div class="ios-group sl-notice-list">' +
          state.notices.map(function (n, i) {
            var isUnread = keys.indexOf(noticeKey(n)) === -1;
            return '<button type="button" class="sl-notice-item' + (isUnread ? ' is-unread' : '') + '" data-notice-key="' + esc(noticeKey(n)) + '" data-notice-open="' + i + '">' +
              noticeIconHtml(n, 'sl-notice-item-icon') +
              '<span class="sl-notice-item-main">' +
                '<span class="sl-notice-item-title"><i class="sl-notice-dot-unread" aria-hidden="true"></i>' + esc(n.title) + '</span>' +
                '<span class="sl-notice-item-meta">' + noticeTagsHtml(n) + '<span>' + esc(noticeTime(n)) + '</span></span>' +
                '<span class="sl-notice-item-sum">' + esc(noticeSummary(n.content)) + '</span>' +
              '</span>' +
              '<span class="sl-faint" aria-hidden="true">›</span>' +
            '</button>';
          }).join('') +
        '</div>' +
        (hasMore ? '<button type="button" class="ios-btn ios-btn-gray ios-btn-block" style="margin-top:14px" data-notice-act="more">' + (loadingMore ? '加载中…' : '加载更多') + '</button>' : '')
      );
    }

    function detailHtml(i) {
      var n = state.notices[i];
      var total = state.notices.length;
      return (
        (view.fromList || total > 1 ? '<div class="sl-notice-detail-top">' +
          '<button type="button" class="sl-notice-link" data-notice-act="list">‹ 全部公告</button>' +
          (total > 1 ? '<span class="sl-faint sl-tabular">' + (i + 1) + ' / ' + Math.max(total, state.noticeTotal) + '</span>' : '') +
        '</div>' : '') +
        '<h2 class="sl-notice-detail-title">' + esc(n.title) + '</h2>' +
        '<div class="sl-notice-item-meta" style="margin-bottom:14px">' + noticeTagsHtml(n) + '<span>' + fmtDate(n.updated_at || n.created_at, true) + '</span></div>' +
        (n.img_url ? '<img src="' + esc(n.img_url) + '" alt="" class="sl-notice-detail-img">' : '') +
        '<div class="sl-prose">' + noticeHtml(n.content) + '</div>' +
        (total > 1 ?
          '<div class="sl-notice-pager">' +
            '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" data-notice-step="-1"' + (i === 0 ? ' disabled' : '') + '>‹ 上一条</button>' +
            '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" data-notice-step="1"' + (i >= total - 1 ? ' disabled' : '') + '>下一条 ›</button>' +
          '</div>' : '')
      );
    }

    function paint() {
      var b = body();
      if (!b) return;
      if (view.mode === 'list') {
        setTitle('公告中心');
        b.innerHTML = listHtml();
        b.scrollTop = listScroll;
      } else {
        setTitle('公告');
        var n = state.notices[view.idx];
        if (!n) { view = { mode: 'list' }; paint(); return; }
        b.innerHTML = detailHtml(view.idx);
        b.scrollTop = 0;
        markNoticesRead([n]);
        // 详情看到哪条，首页公告条就停在哪条（公告条只滚前 5 条，超出的不动）
        if (state.noticeTickerShow) state.noticeTickerShow(view.idx);
      }
    }

    function step(d) {
      if (view.mode !== 'detail') return;
      var target = view.idx + d;
      if (target < 0 || target >= state.notices.length) return;
      view.idx = target;
      paint();
    }

    function onKey(e) {
      // 弹窗关掉（或被别的弹窗替换）后自己解绑
      if (!root || !root.isConnected) { window.removeEventListener('keydown', onKey); return; }
      if (e.key === 'ArrowLeft') step(-1);
      else if (e.key === 'ArrowRight') step(1);
    }

    openSheet(view.mode === 'list' ? '公告中心' : '公告', '', function (r) {
      root = r;
      r.querySelector('.ios-sheet').classList.add('sl-notice-sheet');
      r.querySelector('.ios-sheet-body').addEventListener('click', function (e) {
        var t = e.target.closest('[data-notice-open],[data-notice-act],[data-notice-step]');
        if (!t || t.disabled) return;
        if (t.hasAttribute('data-notice-open')) {
          listScroll = body().scrollTop;
          view = { mode: 'detail', idx: Number(t.getAttribute('data-notice-open')), fromList: true };
          paint();
        } else if (t.hasAttribute('data-notice-step')) {
          step(Number(t.getAttribute('data-notice-step')));
        } else {
          var act = t.getAttribute('data-notice-act');
          if (act === 'list') { view = { mode: 'list' }; paint(); }
          else if (act === 'read-all') { markNoticesRead(state.notices); paint(); }
          else if (act === 'more' && !loadingMore) {
            loadingMore = true; listScroll = body().scrollTop; paint();
            loadMoreNotices().catch(function (err) { toast(err.message || '加载失败', true); })
              .then(function () { loadingMore = false; if (view.mode === 'list') { listScroll = body().scrollTop; paint(); } });
          }
        }
      });
      window.addEventListener('keydown', onKey);
      paint();
    });
  }

  function renderPaymentIcon(icon) {
    var raw = String(icon || '').trim();
    if (!raw) return '<span class="sl-pay-icon-emoji">💳</span>';
    if (/^(https?:\/\/|\/|data:image\/)/i.test(raw)) {
      return '<img class="sl-pay-icon-img" src="' + esc(raw) + '" alt="" onerror="this.style.display=\'none\'" />';
    }
    if (/^<svg[\s>]/i.test(raw)) {
      return '<span class="sl-pay-icon-emoji">' + sanitizeHtml(raw) + '</span>';
    }
    return '<span class="sl-pay-icon-emoji">' + esc(raw) + '</span>';
  }

  function planPeriods(plan) {
    return PERIODS.filter(function (p) {
      var v = plan[p[0]];
      return v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) && Number(v) >= 0;
    });
  }

  // 优惠码券面：8 折 / 立减 ¥5
  function couponFace(c) {
    var v = Number(c && c.value) || 0;
    if (Number(c && c.type) === 2) {
      var zhe = (100 - v) / 10;
      return { big: (Number.isInteger(zhe) ? String(zhe) : zhe.toFixed(1)) + '折', small: '折扣券' };
    }
    return { big: money(v), small: '立减券' };
  }

  // 按失败原因给一句「接下来怎么办」
  function couponErrHint(msg) {
    msg = String(msg || '');
    if (/无效|Invalid/i.test(msg)) return '请核对大小写，以及字母 O 和数字 0、字母 I 和数字 1 有没有输反。';
    if (/过期|expired/i.test(msg)) return '这个码的活动已经结束了，可以问问客服有没有新的码。';
    if (/未到|not yet/i.test(msg)) return '活动还没开始，到了开始时间再来用。';
    if (/无可用次数|no longer/i.test(msg)) return '这个码的名额已经被用完了。';
    if (/每人|per person/i.test(msg)) return '你已经用过这个码了，每个码有每人使用次数限制。';
    if (/自己/.test(msg)) return '你生成的邀请优惠码是给好友用的，自己下单不能用。';
    return '';
  }

  // 下单须知内容（后台可改，关闭时为空）；站点配置还没加载到就现取一次
  function loadOrderNotice() {
    if (state.userConfig) return Promise.resolve(state.userConfig.order_notice || '');
    return api('user/comm/config').then(function (r) {
      state.userConfig = r.data;
      return (r.data && r.data.order_notice) || '';
    });
  }

  // 购买须知全文：盖在下单弹窗上面，只负责看，确认靠弹窗底部的勾选。一行一条，第一个冒号前面加粗
  function openOrderNotice(backdrop, text, onAgree) {
    var opener = document.activeElement;
    var items = noticeLines(text).map(function (l) {
      return '<li>' + (l.head ? '<b>' + esc(l.head) + '</b><span>' + esc(l.text) + '</span>' : '<span>' + esc(l.text) + '</span>') + '</li>';
    }).join('');
    var layer = document.createElement('div');
    layer.className = 'sl-onotice';
    layer.innerHTML =
      '<div class="sl-onotice-card" role="dialog" aria-modal="true" aria-labelledby="sl-onotice-title" tabindex="-1">' +
        '<div class="sl-onotice-head"><span class="sl-onotice-ico" aria-hidden="true">' + ICONS.shield + '</span><strong id="sl-onotice-title">购买须知</strong></div>' +
        '<ol class="sl-onotice-list" id="sl-onotice-list">' + items + '</ol>' +
        '<div class="sl-onotice-acts">' +
          '<button type="button" class="ios-btn ios-btn-gray" id="sl-onotice-cancel">返回</button>' +
          '<button type="button" class="ios-btn ios-btn-primary" id="sl-onotice-ok">我已知晓</button>' +
        '</div>' +
      '</div>';
    var card = layer.firstChild;
    var ok = layer.querySelector('#sl-onotice-ok');
    var cancel = layer.querySelector('#sl-onotice-cancel');
    function close() {
      layer.remove();
      if (opener && document.body.contains(opener)) opener.focus({ preventScroll: true });
    }
    ok.addEventListener('click', function () { close(); onAgree(); });
    cancel.addEventListener('click', close);
    layer.addEventListener('click', function (e) { if (e.target === layer) close(); });
    // 拦住按键，不让下层弹窗的 Esc / Tab 处理接管
    layer.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' && e.key !== 'Tab') return;
      e.stopPropagation();
      if (e.key === 'Escape') { close(); return; }
      e.preventDefault();
      (document.activeElement === ok ? cancel : ok).focus();
    });
    backdrop.appendChild(layer);
    card.focus({ preventScroll: true });
  }

  function noticeLines(text) {
    return String(text || '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (l) {
      var m = l.match(/^([^：:]{1,20})[：:]\s*(.+)$/);
      return m ? { head: m[1], text: m[2] } : { head: '', text: l };
    });
  }

  // 付款前必须勾选的须知行。text 为空（后台关闭须知）时不显示
  function agreeRowHtml(text, agreed) {
    if (!text) return '';
    var first = noticeLines(text).find(function (l) { return l.head; });
    return '<div class="sl-agree" id="sl-agree-row">' +
        '<label class="sl-agree-l"><input type="checkbox" id="sl-agree"' + (agreed ? ' checked' : '') + ' />' +
          '<span class="sl-agree-box" aria-hidden="true">' + ICONS.check + '</span>' +
          '<span>我已知晓' + (first ? '「<b>' + esc(first.head) + '</b>」等' : '') + '购买须知</span></label>' +
        '<button type="button" class="sl-agree-more" id="sl-agree-more">查看须知</button>' +
      '</div>';
  }
  function bindAgreeRow(root, text, onChange, noticeHost) {
    var box = root.querySelector('#sl-agree');
    if (!box) return;
    box.addEventListener('change', function () {
      root.querySelector('#sl-agree-row').classList.remove('is-miss');
      onChange(box.checked);
    });
    root.querySelector('#sl-agree-more').addEventListener('click', function () {
      openOrderNotice(noticeHost || root, text, function () {
        var cur = root.querySelector('#sl-agree');
        if (cur) cur.checked = true;
        var row = root.querySelector('#sl-agree-row');
        if (row) row.classList.remove('is-miss');
        onChange(true);
      });
    });
  }
  function nudgeAgree(root) {
    var row = root.querySelector('#sl-agree-row');
    if (row) { row.classList.remove('is-miss'); void row.offsetWidth; row.classList.add('is-miss'); }
    var box = root.querySelector('#sl-agree');
    if (box) box.focus({ preventScroll: true });
    toast('请先勾选购买须知', true);
  }

  // 通道手续费（分），算法与后端 checkout 一致
  function payFee(m, cents) {
    if (!m || !(Number(m.handling_fee_fixed) || Number(m.handling_fee_percent))) return 0;
    return Math.round(cents * (Number(m.handling_fee_percent || 0) / 100) + Number(m.handling_fee_fixed || 0));
  }
  // 单笔限额按含手续费的实付金额算，与后端 Payment::exceedsLimit 一致
  function payOverLimit(m, cents) {
    return m.max_amount != null && cents + payFee(m, cents) > Number(m.max_amount);
  }
  // 返回二维码而不是跳转链接的通道：不用预先开空白标签页
  function isQrMethod(m) { return !!m && (m.payment === 'AlipayF2f' || m.payment === 'Zhiyishou'); }

  function payMethodsHtml(methods, selected, cents) {
    return '<div class="sl-pay-list" role="radiogroup" aria-label="支付方式">' + methods.map(function (m) {
      var over = payOverLimit(m, cents);
      var active = !over && m.id === selected;
      var fee = [];
      if (Number(m.handling_fee_percent) > 0) fee.push(Number(m.handling_fee_percent) + '%');
      if (Number(m.handling_fee_fixed) > 0) fee.push(money(m.handling_fee_fixed));
      var sub = over ? '限额 ' + money(m.max_amount) : fee.length ? '手续费 ' + fee.join(' + ') : '';
      return '<button type="button" role="radio" aria-checked="' + active + '" class="sl-pay-item' + (active ? ' is-on' : '') + '" data-mid="' + esc(m.id) + '"' + (over ? ' disabled' : '') + '>' +
          renderPaymentIcon(m.icon) +
          '<span class="sl-pay-name">' + esc(m.name) + '</span>' +
          (sub ? '<small>' + esc(sub) + '</small>' : '') +
        '</button>';
    }).join('') + '</div>';
  }

  function clearPayingKey() { try { sessionStorage.removeItem(PAYING_KEY); } catch (e) {} }

  // 发起支付。payWin 是点击时同步打开的占位标签页（防弹窗拦截）。余额全额抵扣时直接成功并返回 null
  function launchCheckout(tradeNo, methodId, payWin) {
    return api('user/order/checkout', { method: 'POST', body: { trade_no: tradeNo, method: methodId || undefined } }).then(function (res) {
      if (res.type === -1) {
        closePayPlaceholder(payWin);
        openPaySuccessSheet(tradeNo);
        return null;
      }
      if (res.type === 1 && res.data) {
        // 网关付完不回跳：支付页开新标签，本页留着轮询。占位页被拦截时用等待页上的按钮（真实点击不被拦）
        try { sessionStorage.setItem(PAYING_KEY, tradeNo); } catch (e) {}
        res.opened = gotoPayWindow(payWin, res.data);
      } else {
        closePayPlaceholder(payWin);
      }
      return res;
    }).catch(function (e) {
      closePayPlaceholder(payWin);
      throw e;
    });
  }

  // 未付款订单 2 小时后由后端自动取消（OrderHandleJob::PENDING_TIMEOUT）
  function orderTimeLeft(o) {
    var sec = Number(o.created_at) + 7200 - Math.floor(Date.now() / 1000);
    if (!(sec > 0)) return '';
    var min = Math.ceil(sec / 60);
    return min >= 60 ? Math.floor(min / 60) + ' 小时' + (min % 60 ? ' ' + (min % 60) + ' 分' : '') : min + ' 分钟';
  }

  function openPlanCheckoutSheet(plan) {
    var available = planPeriods(plan);
    if (!available.length) { toast('该套餐暂无可用购买周期', true); return; }
    var selectedPeriod = available[0][0];
    if (state.checkoutPeriod && available.some(function (p) { return p[0] === state.checkoutPeriod; })) selectedPeriod = state.checkoutPeriod;
    state.checkoutPeriod = null;
    // 从活动「去下单」进来时预填活动优惠码，打开后自动验证一次
    var couponInputVal = state.checkoutCoupon || '';
    state.checkoutCoupon = null;
    var couponInfo = null;
    // 验证失败：{ msg, alternatives（券有效但不适用当前套餐/周期时，后端给出的可用组合）, coupon }
    var couponErr = null;
    var couponBusy = false;
    var couponOpen = !!couponInputVal;
    var detailOpen = !!state.checkoutDetail;
    state.checkoutDetail = null;
    // 还没付款的旧订单：付新的之前会自动取消它
    var pendingOrder = pendingOrderList()[0] || null;
    var methods = null;       // null=加载中
    var methodsFailed = false;
    var selectedMethod = null;
    var noticeText = null;    // null=还没加载到，''=后台关闭了须知
    var agreed = false;
    var paying = false;
    // 服务端试算（user/order/preview）：含旧套餐折抵、会员折扣和余额抵扣；拿不到时退回本地只算优惠券
    var quote = null;
    var quoteErr = '';
    var quoteSeq = 0;
    var sheetRoot = null;

    // 验证优惠码。silent：换周期/换套餐后的自动重验，成功不打扰
    function verifyCoupon(code, silent) {
      var root = sheetRoot;
      couponInputVal = code;
      if (!code) { couponErr = { msg: '请先输入优惠码' }; renderCheckout(root); return Promise.resolve(false); }
      couponBusy = true;
      couponErr = null;
      renderCheckout(root);
      return api('user/coupon/check', {
        method: 'POST',
        body: { code: code, plan_id: plan.id, period: selectedPeriod }
      }).then(function (r) {
        couponBusy = false;
        couponInfo = r.data || {};
        couponInfo._code = code;
        couponErr = null;
        fetchQuote();
        renderCheckout(root);
        if (!silent && navigator.vibrate) { try { navigator.vibrate(12); } catch (err) { /* 不支持就算了 */ } }
        return true;
      }).catch(function (e) {
        couponBusy = false;
        couponInfo = null;
        var d = e && e.data && typeof e.data === 'object' ? e.data : null;
        couponErr = {
          msg: (e && e.message) || '验证失败',
          alternatives: d && d.reason === 'not_applicable' && Array.isArray(d.alternatives) ? d.alternatives : null,
          coupon: d && d.coupon
        };
        fetchQuote();
        renderCheckout(root);
        var box = root.querySelector('.sl-coupon-err');
        if (box && box.scrollIntoView) box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        return false;
      });
    }

    // 换到别的套餐/周期（来自「换这个」），带着优惠码重新验证
    function switchTo(nextPlan, period) {
      var code = couponInputVal;
      if (nextPlan && Number(nextPlan.id) !== Number(plan.id)) {
        plan = nextPlan;
        available = planPeriods(plan);
        loadMethods();
        var head = sheetRoot && sheetRoot.querySelector('.ios-sheet-body');
        if (head) head.scrollTop = 0;
      }
      if (available.some(function (p) { return p[0] === period; })) selectedPeriod = period;
      couponInfo = null;
      fetchQuote();
      return verifyCoupon(code, true);
    }

    function loadMethods() {
      var pid = plan.id;
      methods = null;
      methodsFailed = false;
      api('user/order/getPaymentMethod?plan_id=' + encodeURIComponent(pid)).then(function (r) {
        if (pid !== plan.id) return;
        methods = Array.isArray(r.data) ? r.data : [];
      }).catch(function () {
        if (pid !== plan.id) return;
        // 拿不到就先建单，到订单页再选支付方式
        methods = [];
        methodsFailed = true;
      }).then(function () { if (pid === plan.id && sheetRoot) renderCheckout(sheetRoot); });
    }

    function payable() {
      return quote ? Number(quote.payable_amount) || 0 : calcFinal(Number(plan[selectedPeriod]) || 0);
    }
    // 选中的支付方式；原来选的超出限额时换成第一个能用的
    function currentMethod() {
      var cents = payable();
      var usable = (methods || []).filter(function (m) { return !payOverLimit(m, cents); });
      return usable.find(function (m) { return m.id === selectedMethod; }) || usable[0] || null;
    }

    function fetchQuote() {
      var seq = ++quoteSeq;
      quote = null;
      quoteErr = '';
      return api('user/order/preview', {
        method: 'POST',
        body: { plan_id: plan.id, period: selectedPeriod, coupon_code: couponInfo ? couponInfo._code : undefined }
      }).then(function (r) {
        if (seq !== quoteSeq) return;
        quote = r && r.data && typeof r.data === 'object' ? r.data : null;
        if (quote) quote._code = couponInfo ? couponInfo._code : null;
        if (sheetRoot) renderCheckout(sheetRoot);
      }).catch(function (e) {
        if (seq !== quoteSeq) return;
        var msg = String((e && e.message) || '');
        // 网络失败或后端还没有这个接口（404）就静默退回本地估算，不挡下单
        if (!(e instanceof TypeError) && msg.indexOf('(404)') === -1) quoteErr = msg;
        if (sheetRoot) renderCheckout(sheetRoot);
      });
    }

    function quoteBreakdown(q) {
      var parts = [];
      if (Number(q.coupon_amount) > 0) parts.push('优惠券 -' + money(q.coupon_amount));
      if (Number(q.vip_amount) > 0) parts.push('会员折扣 -' + money(q.vip_amount));
      if (Number(q.surplus_amount) > 0) parts.push('旧套餐折抵 -' + money(q.surplus_amount));
      if (Number(q.balance_amount) > 0) parts.push('余额 -' + money(q.balance_amount));
      return parts.join(' · ');
    }

    function calcFinal(baseCents) {
      if (!couponInfo) return baseCents;
      if (Number(couponInfo.type) === 1) return Math.max(0, baseCents - Number(couponInfo.value || 0));
      if (Number(couponInfo.type) === 2) return Math.max(0, Math.round(baseCents * (100 - Number(couponInfo.value || 0)) / 100));
      return baseCents;
    }

    function couponSaving() {
      if (!couponInfo) return 0;
      if (quote && Number(quote.coupon_amount) >= 0 && quote._code === couponInfo._code) return Number(quote.coupon_amount) || 0;
      var base = Number(plan[selectedPeriod]) || 0;
      return base - calcFinal(base);
    }

    function couponTicketHtml() {
      var c = couponInfo;
      var face = couponFace(c);
      var meta = [];
      if (c.ended_at) meta.push('有效期至 ' + fmtDate(c.ended_at));
      if (c.limit_use_with_user) meta.push('每人限用 ' + Number(c.limit_use_with_user) + ' 次');
      if (Array.isArray(c.limit_period) && c.limit_period.length) {
        var names = c.limit_period.map(function (k) { var hit = PERIODS.find(function (p) { return p[0] === k; }); return hit ? hit[1] : null; }).filter(Boolean);
        if (names.length) meta.push('仅限' + names.join('/'));
      }
      if (Array.isArray(c.limit_plan_ids) && c.limit_plan_ids.length) meta.push('限指定套餐');
      var saving = couponSaving();
      return '<div class="sl-ticket" role="status">' +
          '<div class="sl-ticket-stub"><b class="sl-tabular">' + esc(face.big) + '</b><small>' + face.small + '</small></div>' +
          '<div class="sl-ticket-main">' +
            '<div class="sl-ticket-top"><div class="sl-ticket-name">' + esc(c.name || '优惠码') + '</div>' +
              '<button type="button" id="sl-coupon-change" class="sl-ticket-change">更换</button></div>' +
            '<span class="sl-ticket-code">' + esc(c._code) + '</span>' +
            (saving > 0 ? '<div class="sl-ticket-save sl-tabular">本单立省 ' + money(saving) + '</div>' : '') +
            (meta.length ? '<div class="sl-ticket-meta">' + esc(meta.join(' · ')) + '</div>' : '') +
          '</div>' +
        '</div>';
    }

    function couponErrHtml() {
      var e = couponErr;
      var alts = Array.isArray(e.alternatives) ? e.alternatives : null;
      var title = e.msg;
      var desc = '';
      if (alts) {
        var name = e.coupon && e.coupon.name ? '「' + e.coupon.name + '」' : '这个码';
        title = name + '不能用于当前' + (alts.some(function (a) { return Number(a.plan_id) === Number(plan.id); }) ? '周期' : '套餐');
        desc = alts.length ? '它可以用在下面这些套餐，点「换这个」直接切过去并带上优惠：' : '目前没有在售的套餐能用这个码。';
      } else {
        desc = couponErrHint(e.msg);
      }
      return '<div class="sl-coupon-err" role="alert">' +
          '<div class="sl-coupon-err-t">' + ICONS.alert + '<span>' + esc(title) + '</span></div>' +
          (desc ? '<div class="sl-coupon-err-d">' + esc(desc) + '</div>' : '') +
          (alts && alts.length ? '<div class="sl-coupon-alts">' + alts.map(function (a, idx) {
            var pname = (PERIODS.find(function (p) { return p[0] === a.period; }) || [a.period, a.period])[1];
            var same = Number(a.plan_id) === Number(plan.id);
            return '<div class="sl-coupon-alt">' +
                '<div class="sl-coupon-alt-info"><b>' + esc(same ? pname : a.plan_name) + '</b><small>' + esc(same ? '当前套餐' : pname) + ' · 原价 ' + money(a.price) + '</small></div>' +
                '<em class="sl-tabular">' + money(a.payable) + '</em>' +
                '<button type="button" class="sl-coupon-alt-go" data-coupon-alt="' + idx + '">' + (same ? '换周期' : '换这个') + '</button>' +
              '</div>';
          }).join('') + '</div>' : '') +
        '</div>';
    }

    function buildCouponHtml() {
      if (couponInfo) return '<div class="sl-co-sec">' + couponTicketHtml() + '</div>';
      if (!couponOpen) {
        return '<button type="button" class="sl-co-coupon" id="sl-coupon-open"><b>优惠码</b><span>有码点这里填 ›</span></button>';
      }
      return '<div class="sl-co-sec">' +
          '<div class="sl-coupon-row">' +
            '<input id="sl-coupon-input" class="ios-field-box sl-coupon-input' + (couponErr ? ' is-err' : '') + '" placeholder="输入优惠码" aria-label="优惠码" value="' + esc(couponInputVal) + '"' +
              ' autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="done" aria-invalid="' + (couponErr ? 'true' : 'false') + '" />' +
            '<button type="button" id="sl-coupon-btn" class="ios-btn ios-btn-tinted"' + (couponBusy ? ' disabled' : '') + '>' + (couponBusy ? '验证中' : '验证') + '</button>' +
          '</div>' +
          (couponErr ? couponErrHtml() : '') +
        '</div>';
    }

    function buildMethodsHtml() {
      var cents = payable();
      if (cents <= 0) return quote ? '<div class="sl-co-tip">余额和优惠已全额抵扣，这单不用再付钱。</div>' : '';
      if (!methods) return '<div class="ios-section-title">支付方式</div><div class="sl-co-tip">正在加载支付方式…</div>';
      if (methodsFailed) return '<div class="sl-co-tip">支付方式会在下一步选择。</div>';
      if (!methods.length) return '<div class="sl-co-tip is-warn">这个套餐暂时没有可用的支付方式，请提交工单联系客服。</div>';
      var m = currentMethod();
      return '<div class="ios-section-title">支付方式</div>' + payMethodsHtml(methods, m && m.id, cents) +
        (m ? '' : '<div class="sl-co-tip is-warn" style="margin-top:8px">金额超过了所有支付方式的单笔限额，可以换短一点的周期，或提交工单联系客服。</div>');
    }

    function buildBodyHtml() {
      var userBal = state.info ? Number(state.info.balance || 0) : 0;
      var specs = planTraffic(plan) + ' · ' + planSpeed(plan) + ' · ' + planDevices(plan);
      return (
        '<div class="ios-card sl-co-plan">' +
          '<div class="sl-co-plan-row">' +
            '<div><strong>' + esc(plan.name) + '</strong>' + (isPremiumPlan(plan) && plan.name.indexOf('精品') < 0 ? '<span class="ios-pill sl-pill-premium">精品线路</span>' : '') + '</div>' +
            '<button type="button" class="sl-co-link" id="sl-co-change">换套餐</button>' +
          '</div>' +
          (plan.content ?
            '<details id="sl-co-detail"' + (detailOpen ? ' open' : '') + '><summary><span>' + specs + '</span><b>套餐说明</b></summary><div class="sl-prose">' + renderMarkdown(plan.content) + '</div></details>' :
            '<small>' + specs + '</small>') +
        '</div>' +
        (pendingOrder ?
          '<div class="sl-co-pending" role="status">' +
            '<span>还有一笔未付款的订单：' + esc(orderTitle(pendingOrder)) + ' · ' + money(pendingOrder.total_amount) + '。付下面这单时会自动取消它；如果刚付过，请先等几秒到账。</span>' +
            '<button type="button" id="sl-go-pending" class="sl-co-link">去付那笔</button>' +
          '</div>' : '') +
        '<div class="sl-co-periods" role="radiogroup" aria-label="订阅周期">' +
          available.map(function (p) {
            var active = p[0] === selectedPeriod;
            // 多月周期显示折合月价和相对月付省了多少
            var months = PERIOD_MONTHS[p[0]];
            var save = periodSave(plan, p[0]);
            return '<button type="button" role="radio" aria-checked="' + active + '" class="sl-period-pill ' + (active ? 'is-active' : '') + '" data-period="' + esc(p[0]) + '">' +
              '<span>' + esc(p[1]) + (save >= 1 ? '<em>省 ' + save + '%</em>' : '') + '</span>' +
              '<b class="sl-tabular">' + money(plan[p[0]]) + '</b>' +
              (months ? '<small class="sl-tabular">' + money(Math.round(Number(plan[p[0]]) / months)) + '/月</small>' : '') +
            '</button>';
          }).join('') +
        '</div>' +
        (quote && Number(quote.type) === 3 ?
          '<div class="sl-co-tip">' + (Number(quote.surplus_amount) > 0 ? '旧套餐已抵 <b>' + money(quote.surplus_amount) + '</b>（最多抵一半）。' : '当前套餐没有可抵扣的剩余价值。') + '付款后马上换成新套餐，有效期从今天重新算。</div>' : '') +
        buildCouponHtml() +
        (userBal > 0 && !quote ? '<div class="sl-co-tip">账户余额 ' + money(userBal) + ' 会自动抵扣</div>' : '') +
        buildMethodsHtml()
      );
    }

    function buildFootHtml() {
      var base = Number(plan[selectedPeriod]) || 0;
      var cents = payable();
      var m = cents > 0 ? currentMethod() : null;
      var fee = payFee(m, cents);
      var detail = quote ? quoteBreakdown(quote) : (cents < base ? '已优惠 ' + money(base - cents) : '');
      var blocked = !!quoteErr || (cents > 0 && !!methods && !methodsFailed && !m);
      return (
        (quoteErr ? '<div class="sl-quote-warn">' + ICONS.alert + '<span>' + esc(quoteErr) + '</span></div>' : agreeRowHtml(noticeText, agreed)) +
        '<div class="sl-co-foot">' +
          '<div>' +
            '<div class="sl-co-total"><strong class="sl-tabular" aria-label="应付 ' + money(cents + fee) + '">' + money(cents + fee) + '</strong>' +
              (cents < base ? '<del class="sl-muted sl-tabular">' + money(base) + '</del>' : '') + '</div>' +
            '<div class="sl-quote-detail sl-tabular">' + (detail ? esc(detail) : '') + (detail && fee > 0 ? ' · ' : '') +
              (fee > 0 ? '<span class="sl-muted">含手续费 ' + money(fee) + '</span>' : detail ? '' : '<span class="sl-muted">' + (quote ? '应付金额' : '预估金额') + '</span>') + '</div>' +
          '</div>' +
          '<button type="button" id="sl-order-submit" class="ios-btn ios-btn-primary"' + (blocked || paying ? ' disabled' : '') + '>' +
            (paying ? '正在下单…' : blocked ? '暂不可购买' : quote && cents <= 0 ? '确认开通' : methodsFailed ? '下一步' : '立即付款') + '</button>' +
        '</div>'
      );
    }

    function renderCheckout(root) {
      sheetRoot = root;
      // 试算异步回来会重绘，先保住用户正在输入的优惠码
      var liveInp = root.querySelector('#sl-coupon-input');
      if (liveInp) couponInputVal = liveInp.value;
      var focusSel = checkoutFocusKey(root);
      var sheet = root.querySelector('.ios-sheet');
      root.querySelector('.ios-sheet-body').innerHTML = buildBodyHtml();
      var foot = sheet.querySelector('.ios-sheet-foot');
      if (!foot) {
        foot = document.createElement('div');
        foot.className = 'ios-sheet-foot';
        sheet.appendChild(foot);
      }
      foot.innerHTML = buildFootHtml();
      mountSheet(root);
      // 重绘会换掉所有元素，把焦点还给用户刚才停留的控件
      var back = focusSel && root.querySelector(focusSel);
      if (back && !back.disabled) back.focus({ preventScroll: true });
    }
    function checkoutFocusKey(root) {
      var el = document.activeElement;
      if (!el || !root.contains(el)) return '';
      if (el.id) return '#' + el.id;
      if (el.getAttribute('data-period')) return '[data-period="' + el.getAttribute('data-period') + '"]';
      if (el.getAttribute('data-mid')) return '[data-mid="' + el.getAttribute('data-mid') + '"]';
      return '';
    }

    function mountSheet(root) {
      root.querySelectorAll('[data-period]').forEach(function (el) {
        el.addEventListener('click', function () {
          var inp = root.querySelector('#sl-coupon-input');
          if (inp) couponInputVal = inp.value;
          selectedPeriod = el.getAttribute('data-period');
          var code = couponInfo ? couponInfo._code : (couponErr ? String(couponInputVal || '').trim() : '');
          couponInfo = null;
          couponErr = null;
          fetchQuote();
          if (code) verifyCoupon(code, true);
          else renderCheckout(root);
        });
      });
      root.querySelectorAll('[data-mid]').forEach(function (el) {
        el.addEventListener('click', function () {
          selectedMethod = Number(el.getAttribute('data-mid'));
          renderCheckout(root);
        });
      });
      root.querySelector('#sl-co-change').addEventListener('click', function () {
        closeSheet();
        if (state.route !== 'plan' || state.param) navigate('plan');
      });
      var detail = root.querySelector('#sl-co-detail');
      if (detail) detail.addEventListener('toggle', function () { detailOpen = detail.open; });
      bindAgreeRow(root, noticeText, function (v) { agreed = v; });
      var openCoupon = root.querySelector('#sl-coupon-open');
      if (openCoupon) {
        openCoupon.addEventListener('click', function () {
          couponOpen = true;
          renderCheckout(root);
          root.querySelector('#sl-coupon-input').focus();
        });
      }
      var changeCoupon = root.querySelector('#sl-coupon-change');
      if (changeCoupon) {
        changeCoupon.addEventListener('click', function () {
          couponInputVal = couponInfo ? couponInfo._code : couponInputVal;
          couponOpen = true;
          couponInfo = null;
          couponErr = null;
          fetchQuote();
          renderCheckout(root);
          var ci = root.querySelector('#sl-coupon-input');
          if (ci) { ci.focus(); ci.select(); }
        });
      }
      var couponInp = root.querySelector('#sl-coupon-input');
      if (couponInp) {
        couponInp.addEventListener('keydown', function (ev) {
          if (ev.key === 'Enter') { ev.preventDefault(); couponInp.blur(); verifyCoupon(couponInp.value.trim()); }
        });
        // 改了码就把上一次的失败提示收起来，免得红框一直挂着
        couponInp.addEventListener('input', function () {
          if (!couponErr) return;
          couponErr = null;
          couponInp.classList.remove('is-err');
          couponInp.setAttribute('aria-invalid', 'false');
          var box = root.querySelector('.sl-coupon-err');
          if (box) box.remove();
        });
      }
      var couponBtn = root.querySelector('#sl-coupon-btn');
      if (couponBtn) {
        couponBtn.addEventListener('click', function () {
          // 先收起键盘，让他看到验证结果和新价格
          var inp = root.querySelector('#sl-coupon-input');
          inp.blur();
          verifyCoupon(inp.value.trim());
        });
      }
      root.querySelectorAll('[data-coupon-alt]').forEach(function (b) {
        b.addEventListener('click', function () {
          var alts = couponErr && couponErr.alternatives;
          var a = alts && alts[Number(b.getAttribute('data-coupon-alt'))];
          if (!a) return;
          b.disabled = true;
          var known = (state.plans || []).find(function (x) { return Number(x.id) === Number(a.plan_id); });
          if (Number(a.plan_id) === Number(plan.id)) known = plan;
          var getPlan = known ? Promise.resolve(known) : api('user/plan/fetch?id=' + encodeURIComponent(a.plan_id)).then(function (r) { return r.data; });
          getPlan.then(function (np) {
            if (!np) throw new Error('套餐不存在');
            return switchTo(np, a.period);
          }).catch(function (e) {
            b.disabled = false;
            toast(e.message || '切换失败', true);
          });
        });
      });
      var goPend = root.querySelector('#sl-go-pending');
      if (goPend) goPend.addEventListener('click', function () { openOrderDetailSheet(pendingOrder.trade_no); });
      root.querySelector('#sl-order-submit').addEventListener('click', function () { submit(root); });
    }

    function submit(root) {
      if (paying) return;
      var inp = root.querySelector('#sl-coupon-input');
      var typed = inp ? inp.value.trim() : '';
      // 填了码却没点验证：先帮他验证，让他看清优惠后的金额再付款
      if (!couponInfo && typed) {
        verifyCoupon(typed).then(function (ok) {
          if (ok) toast('优惠码已用上，确认金额后再付款');
        });
        return;
      }
      if (noticeText === null) {
        // 须知还没拿到（打开时加载失败）：重新取，拿到后让用户勾选
        loadOrderNotice().then(function (text) {
          noticeText = text || '';
          if (!document.body.contains(root)) return;
          renderCheckout(root);
          if (noticeText) nudgeAgree(root); else submit(root);
        }).catch(function (e) { toast((e && e.message) || '购买须知加载失败，请重试', true); });
        return;
      }
      if (noticeText && !agreed) { nudgeAgree(root); return; }
      var cents = payable();
      var m = cents > 0 ? currentMethod() : null;
      if (cents > 0 && !methods) { toast('支付方式还在加载，请稍候'); return; }
      if (cents > 0 && !m && !methodsFailed) return;
      // 占位标签页必须在点击里同步打开，之后才去建单
      var payWin = m && !isQrMethod(m) ? openPayPlaceholder() : null;
      paying = true;
      renderCheckout(root);
      var tradeNo = null;
      cancelPending(cents).then(function (go) {
        if (!go || !document.body.contains(root)) return null;
        return api('user/order/save', {
          method: 'POST',
          body: { plan_id: plan.id, period: selectedPeriod, coupon_code: couponInfo ? couponInfo._code : undefined }
        }).then(function (r) { tradeNo = r.data; state.orders = null; return tradeNo; });
      }).then(function (no) {
        // 建单前被拦下（旧订单已付款、金额变了），或下单途中关掉了弹窗：不发起支付
        if (!no || !document.body.contains(root)) { closePayPlaceholder(payWin); return; }
        if (cents > 0 && !m) { openOrderDetailSheet(no); return; }
        return launchCheckout(no, m && m.id, payWin).then(function (res) {
          if (res) openOrderDetailSheet(no, { payResult: res, methodId: m && m.id });
        });
      }).catch(function (e) {
        closePayPlaceholder(payWin);
        toast(e.message, true);
        // 订单建好了但支付没拉起来：到订单页换一种支付方式接着付
        if (tradeNo) { if (document.body.contains(root)) openOrderDetailSheet(tradeNo); return; }
        return loadPending();
      }).then(function () {
        paying = false;
        if (document.body.contains(root)) renderCheckout(root);
      });
    }

    function loadPending() {
      return api('user/order/fetch?status=0').then(function (r) {
        pendingOrder = (Array.isArray(r.data) ? r.data : [])[0] || null;
      }).catch(function () {});
    }

    // 有旧的未付款订单就先取消它。取消前先查一次，别把刚付完款的订单取消掉。
    // 返回 false 表示不要继续建单
    function cancelPending(shownCents) {
      if (!pendingOrder) return Promise.resolve(true);
      var old = pendingOrder;
      return api('user/order/check?trade_no=' + encodeURIComponent(old.trade_no)).then(function (r) {
        if (r.data === 1 || r.data === 3) {
          toast('上一笔订单已经付款成功，没有重复下单');
          openPaySuccessSheet(old.trade_no);
          return false;
        }
        var cancelled = r.data === 0
          ? api('user/order/cancel', { method: 'POST', body: { trade_no: old.trade_no } })
          : Promise.resolve();
        return cancelled.then(function () {
          pendingOrder = null;
          state.orders = null;
          clearPayingKey();
          // 旧订单占用的余额、优惠码次数退回来了，金额可能变，变了就让用户看清再付
          return fetchQuote();
        }).then(function () {
          if (quoteErr) return false;
          if (payable() === shownCents) return true;
          toast('旧订单已取消，抵扣金额有变化，请确认后再付款');
          return false;
        });
      });
    }

    openSheet('确认并付款', '', function (root) {
      renderCheckout(root);
      fetchQuote();
      loadMethods();
      loadOrderNotice().then(function (text) { noticeText = text || ''; })
        .then(function () { if (document.body.contains(root)) renderCheckout(root); }, function () {});
      if (!pendingOrder) loadPending().then(function () { if (pendingOrder && document.body.contains(root)) renderCheckout(root); });
      if (couponInputVal) verifyCoupon(couponInputVal.trim(), true);
    });
  }

  // 网关 return_url 回跳（微信 V2 实测会带 trade_status/out_trade_no 回首页；新标签页没有原页 sessionStorage，只能从 URL 取单号）
  // out_trade_no 形如 <trade_no>-<时间戳随机后缀>，取 '-' 前段。验签不做：只拿单号查自己订单状态，伪造参数最多查到自己订单，无开通副作用（开通只认 notify 回调）。
  function paymentReturnTradeNo() {
    try {
      var sp = new URLSearchParams(location.search);
      if (!sp.get('trade_status') && !sp.get('out_trade_no')) return null;
      var out = sp.get('out_trade_no') || '';
      var tradeNo = out.split('-')[0];
      // 清掉回跳参数，避免刷新重复提示、参数留在地址栏
      try { history.replaceState(null, '', location.pathname + location.hash); } catch (e) {}
      return /^\d+$/.test(tradeNo) ? tradeNo : null;
    } catch (e) { return null; }
  }

  // 手机端跳去支付页后再回来（网关 return_url 是站点首页）：查一次订单，已付款就提示并刷新，没付就重新打开订单详情
  function resumePendingPayment() {
    var tradeNo = paymentReturnTradeNo();
    if (!tradeNo) {
      try { tradeNo = sessionStorage.getItem(PAYING_KEY); sessionStorage.removeItem(PAYING_KEY); } catch (e) {}
    } else {
      try { sessionStorage.removeItem(PAYING_KEY); } catch (e) {}
    }
    if (!tradeNo) return;
    // 余额充值单（单号前加 r: 区分）：到账就提示并刷新余额
    if (tradeNo.indexOf('r:') === 0) {
      api('user/recharge/check?trade_no=' + encodeURIComponent(tradeNo.slice(2))).then(function (chk) {
        if (chk.data && Number(chk.data.status) === 1) {
          toast('充值成功，余额已到账');
          state.info = null;
          loadDashboardData(true).then(render).catch(function () {});
        } else {
          toast('暂未收到充值结果，付款后会自动到账，可在「我的 › 余额充值 › 充值记录」查看');
        }
      }).catch(function () {});
      return;
    }
    // 回跳可能比 notify 回调先到：状态还是待支付就轮询几次再下结论
    var tries = 0;
    (function checkOrder() {
      api('user/order/check?trade_no=' + encodeURIComponent(tradeNo)).then(function (chk) {
        if (chk.data === 3 || chk.data === 1) {
          openPaySuccessSheet(tradeNo);
        } else if (chk.data === 0 && tries < 5) {
          tries++;
          setTimeout(checkOrder, 2000);
        } else if (chk.data === 0) {
          toast('暂未收到支付结果，如已付款请稍候点「刷新订单状态」');
          openOrderDetailSheet(tradeNo);
        } else {
          // 不是订单单号（可能是充值单）：再查一次充值状态
          api('user/recharge/check?trade_no=' + encodeURIComponent(tradeNo)).then(function (rchk) {
            if (rchk.data && Number(rchk.data.status) === 1) {
              toast('充值成功，余额已到账');
              state.info = null;
              loadDashboardData(true).then(render).catch(function () {});
            }
          }).catch(function () {});
        }
      }).catch(function () {
        api('user/recharge/check?trade_no=' + encodeURIComponent(tradeNo)).then(function (rchk) {
          if (rchk.data && Number(rchk.data.status) === 1) {
            toast('充值成功，余额已到账');
            state.info = null;
            loadDashboardData(true).then(render).catch(function () {});
          }
        }).catch(function () {});
      });
    })();
  }

  // 订单显示名：加油包订单挂在当时的套餐下，要显示成加油包，不然像是又买了一次套餐
  function orderTitle(o) {
    var plan = (o.plan && o.plan.name) || '';
    if (o.period === 'traffic_pack') return '流量加油包 ' + (Number(o.pack_gb) || 0) + ' GB';
    return plan || '订阅订单';
  }

  // 流量加油包：有效套餐随时可按 GB 买。下单后走和套餐一样的订单支付弹窗。
  // 左侧菜单的整页和各处「买加油包」弹窗共用下面这套，st 存数据和选择：{ data, picked, pending, noticeText, agreed }
  function loadTrafficPack(st, withPending) {
    loadOrderNotice().then(function (text) { st.noticeText = text || ''; if (st.onNotice) st.onNotice(); }).catch(function () {});
    return Promise.all([
      api('user/traffic-pack/fetch'),
      api('user/getSubscribe'),
      withPending ? api('user/order/fetch?status=0').catch(function () { return { data: [] }; }) : null
    ]).then(function (res) {
      state.sub = res[1].data;
      var data = res[0].data || {};
      data.packs = Array.isArray(data.packs) ? data.packs : [];
      st.data = data;
      if (res[2]) st.pending = (res[2].data || [])[0] || null;
      if (data.packs.some(function (p) { return p.id === st.picked; })) return;
      var f = trafficForecast();
      var best = f && data.packs.find(function (p) { return p.id === Number(f.pack_id); });
      st.picked = best ? best.id : data.packs.length ? data.packs[0].id : null;
    });
  }

  // ui.root 事件绑定范围；ui.alive() 是否还在页面上；ui.show(parts) 把各块内容摆进页面或弹窗；ui.reload 下单后刷新
  function trafficPackPicker(st, ui) {
    var root = ui.root;
    function pack() { return st.data.packs.find(function (p) { return p.id === st.picked; }); }

    function paint() {
      if (!ui.alive()) return;
      var data = st.data;
      var s = state.sub || {};
      var used = (Number(s.u) || 0) + (Number(s.d) || 0);
      var total = Number(s.transfer_enable) || 0;
      var pct = total > 0 ? Math.min(100, used / total * 100) : 0;
      var f = trafficForecast();
      var lacking = !!f && (f.level === 'short' || f.level === 'out');
      var suggest = lacking ? Number(f.pack_id) : 0;
      var ps = planState();
      var usage = ps !== 'ok' ? '' :
        '<div class="sl-tp-usage' + (pct >= 100 ? ' is-out' : lacking || pct >= 80 ? '' : ' is-ok') + '">' +
          '<div class="sl-tp-usage-row"><span>本期剩余流量</span><b class="sl-tabular">' + gb(Math.max(0, total - used)) + '</b></div>' +
          '<div class="sl-tp-bar"><i style="width:' + pct.toFixed(1) + '%"></i></div>' +
          '<div class="sl-tp-usage-sub sl-tabular"><span>已用 ' + gb(used) + ' / ' + gb(total) + '</span>' +
            (Number(data.remaining) > 0 ? '<span>其中加油包剩 ' + gb(data.remaining) + '</span>' : '') + '</div>' +
          (f && f.daily ? '<div class="sl-tp-forecast' + (lacking ? ' is-short' : '') + '">' + (lacking ? ICONS.alert : ICONS.check) + '<span>' +
            (f.level === 'short' ? esc(forecastShortText(f)) + (Number(f.shortfall) > 0 ? '，还差约 ' + Math.ceil(f.shortfall / 1073741824) + ' GB' : '')
              : f.level === 'out' ? (Number(f.shortfall) > 0 ? '按近期用量，用到' + (f.end_type === 'expire' ? '套餐到期' : '流量重置') + '大约还需要 ' + Math.ceil(f.shortfall / 1073741824) + ' GB' : '本期流量已用尽')
              : f.end_at ? '按近期用量，本期流量够用，可以先不买' : '按近期用量，约 ' + forecastDay(f.run_out_at) + '用完') + '</span></div>' : '') +
        '</div>';
      if (!data.can_buy || !data.packs.length) {
        ui.show({ usage: usage, empty: '<div class="sl-tp-empty">' + esc(data.reason || '当前套餐暂时没有可买的加油包') +
          (ps === 'expired' && Number(data.remaining) > 0 ? '<br>加油包还剩 ' + gb(data.remaining) + '，续费后可以接着用' : '') +
          (packOpen() ? '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" id="sl-tp-plans">' + (ps === 'expired' ? '去续费' : '去看套餐') + '</button>' : '') + '</div>' });
        var plans = root.querySelector('#sl-tp-plans');
        if (plans) plans.addEventListener('click', function () { navigate('plan'); });
        return;
      }
      var p = pack();
      var deduct = Math.min(Number(data.balance) || 0, Number(p.price));
      ui.show({
        usage: usage,
        list:
          (lacking && f.over_packs ? '<div class="sl-tp-upgrade"><span>按近期用量，最大的加油包也不够用到' + (f.end_type === 'expire' ? '套餐到期' : '流量重置') + '，升级套餐可能更划算</span><button type="button" class="ios-btn ios-btn-tinted ios-btn-sm" id="sl-tp-upgrade">看套餐</button></div>' : '') +
          '<div class="sl-tp-list" role="radiogroup" aria-label="选择加油包">' + data.packs.map(function (x) {
            var on = x.id === st.picked;
            return '<button type="button" role="radio" aria-checked="' + on + '" class="sl-tp-item' + (on ? ' is-on' : '') + '" data-tp="' + x.id + '">' +
              '<span class="sl-tp-gb sl-tabular">' + esc(x.traffic_gb) + '<small>GB</small></span>' +
              '<span class="sl-tp-info"><b>' + esc(x.name) + (x.id === suggest ? '<em class="sl-tp-tag">推荐</em>' : '') + '</b><small class="sl-tabular">约 ' + money2(Math.round(x.price / x.traffic_gb)) + ' / GB</small></span>' +
              '<span class="sl-tp-price sl-tabular">' + (Number(x.original_price) > Number(x.price) ? '<del>' + money2(x.original_price) + '</del>' : '') + money2(x.price) + '</span>' +
            '</button>';
          }).join('') + '</div>',
        notes:
          '<ul class="sl-tp-notes">' +
            '<li>付款后马上到账，不用重新导入订阅</li>' +
            '<li>先用套餐流量，再用加油包；没用完的下个周期接着用，用完为止</li>' +
            '<li>不延长套餐时间；套餐到期后暂停使用，续费后恢复</li>' +
          '</ul>',
        pending: st.pending ?
          '<div class="ios-card ios-card-pad sl-tp-pending">' +
            '<b>有一笔未付款的订单</b>' +
            '<span class="sl-muted">' + esc(orderTitle(st.pending)) + ' · ' + money(st.pending.total_amount) + '，付款或取消后才能买加油包</span>' +
            '<button type="button" id="sl-tp-pending" class="ios-btn ios-btn-tinted ios-btn-sm">去处理</button>' +
          '</div>' : '',
        foot: agreeRowHtml(st.noticeText, st.agreed) +
          '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px">' +
            '<div style="min-width:0"><div class="sl-muted" style="font-size:11.5px">' + (deduct > 0 ? '余额抵扣 ' + money2(deduct) + '，应付' : '应付金额') + '</div>' +
              '<strong class="sl-tabular" style="font-size:22px;color:var(--ios-accent)">' + money2(p.price - deduct) + '</strong></div>' +
            '<button type="button" id="sl-order-submit" class="ios-btn ios-btn-primary" style="flex:1;max-width:240px">购买 ' + esc(p.traffic_gb) + ' GB</button>' +
          '</div>'
      });

      root.querySelectorAll('[data-tp]').forEach(function (el) {
        el.addEventListener('click', function () {
          st.picked = Number(el.getAttribute('data-tp'));
          paint();
          var cur = root.querySelector('[data-tp="' + st.picked + '"]');
          if (cur) cur.focus({ preventScroll: true });
        });
      });
      var up = root.querySelector('#sl-tp-upgrade');
      if (up) up.addEventListener('click', function () { navigate('plan'); });
      var pend = root.querySelector('#sl-tp-pending');
      if (pend) pend.addEventListener('click', function () { openOrderDetailSheet(st.pending.trade_no); });
      bindAgreeRow(root, st.noticeText, function (v) { st.agreed = v; }, ui.noticeHost);
      var submit = root.querySelector('#sl-order-submit');
      submit.addEventListener('click', function () {
        if (st.noticeText == null) {
          submit.disabled = true;
          loadOrderNotice().then(function (text) {
            st.noticeText = text || '';
            if (!ui.alive()) return;
            paint();
            if (st.noticeText) nudgeAgree(root); else buy(root.querySelector('#sl-order-submit'));
          }).catch(function (e) {
            submit.disabled = false;
            toast((e && e.message) || '购买须知加载失败，请重试', true);
          });
          return;
        }
        if (st.noticeText && !st.agreed) { nudgeAgree(root); return; }
        buy(submit);
      });
    }

    function buy(btn) {
      btn.disabled = true;
      btn.textContent = '创建订单中...';
      api('user/traffic-pack/save', { method: 'POST', body: { pack_id: st.picked } }).then(function (r) {
        state.orders = null;
        st.agreed = false;
        if (ui.alive()) openOrderDetailSheet(r.data);
        if (ui.reload) ui.reload();
      }).catch(function (e) {
        toast(e.message, true);
        // 多半是有未付款订单挡住了，查出来给个入口
        api('user/order/fetch?status=0').then(function (ord) { st.pending = (ord.data || [])[0] || null; })
          .catch(function () {}).then(paint);
      });
    }

    st.onNotice = function () { if (st.data) paint(); };
    return paint;
  }

  function openTrafficPackSheet() {
    openSheet('流量加油包', '<div class="sl-muted" style="text-align:center;padding:24px">正在加载加油包...</div>');
    var root = document.getElementById('sl-sheet-backdrop');
    function alive() { return !!root && document.body.contains(root); }
    var st = {};
    var paint = trafficPackPicker(st, {
      root: root,
      alive: alive,
      show: function (h) {
        var sheet = root.querySelector('.ios-sheet');
        var foot = sheet.querySelector('.ios-sheet-foot');
        root.querySelector('.ios-sheet-body').innerHTML = h.usage + (h.empty || h.list + h.notes + h.pending);
        if (!h.foot) { if (foot) foot.remove(); return; }
        if (!foot) { foot = document.createElement('div'); foot.className = 'ios-sheet-foot'; sheet.appendChild(foot); }
        foot.innerHTML = h.foot;
      }
    });
    loadTrafficPack(st).then(paint).catch(function (e) {
      toast(e.message, true);
      if (alive()) closeSheet();
    });
  }

  // 左侧菜单「流量加油包」整页：电脑端左边选包、右边付款，手机端上下排
  function renderTrafficPack() {
    return '<div class="sl-stack-col">' +
        '<h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">流量加油包</h2>' +
        '<div id="sl-tp-page" class="sl-tp-page"></div>' +
      '</div>';
  }
  function bindTrafficPackPage() {
    var root = document.getElementById('sl-tp-page');
    var st = state.trafficPack;
    if (!root || !st || !st.data) return;
    trafficPackPicker(st, {
      root: root,
      noticeHost: document.body,
      alive: function () { return document.body.contains(root); },
      reload: function () { loadTrafficPack(st, true).then(function () { softRender('traffic-pack'); }).catch(function () {}); },
      show: function (h) {
        root.innerHTML = h.empty
          ? '<div class="sl-tp-main">' + h.usage + '<div class="ios-card">' + h.empty + '</div></div>'
          : '<div class="sl-tp-main">' + h.pending + h.usage + h.list + '</div>' +
            '<div class="sl-tp-side"><div class="ios-card ios-card-pad sl-tp-pay">' + h.foot + '</div>' + h.notes + '</div>';
      }
    })();
  }

  // 订单弹窗。未付款：选支付方式 → 等待付款；已结束的订单只看详情。
  // opts.payResult：收银台已经拉起支付，直接进等待付款
  function openOrderDetailSheet(tradeNo, opts) {
    opts = opts || {};
    openSheet(opts.payResult ? '等待付款' : '订单详情', '<div class="sl-muted" style="text-align:center;padding:24px">正在加载订单信息...</div>');
    var root = document.getElementById('sl-sheet-backdrop');
    var methodsErr = '';
    function alive() { return !!root && document.body.contains(root); }

    Promise.all([
      api('user/order/detail?trade_no=' + encodeURIComponent(tradeNo)),
      api('user/order/getPaymentMethod?trade_no=' + encodeURIComponent(tradeNo)).catch(function (e) { methodsErr = (e && e.message) || ''; return { data: [] }; })
    ]).then(function (res) {
      if (!alive()) return;
      var order = res[0].data;
      // 订单信息还没加载完就已经付好了：直接到成功页
      if (opts.payResult && (Number(order.status) === 1 || Number(order.status) === 3)) { openPaySuccessSheet(tradeNo); return; }
      var methods = Array.isArray(res[1].data) ? res[1].data : [];
      var st = ORDER_STATUS[order.status] || ['未知', 'ios-pill-gray'];
      var payResult = Number(order.status) === 0 && opts.payResult ? opts.payResult : null;
      var amount = Number(order.total_amount);
      var preferred = opts.methodId || order.payment_id;
      var selectedMethod = (methods.find(function (m) { return m.id === preferred; }) || methods[0] || {}).id || null;

      function method() { return methods.find(function (m) { return m.id === selectedMethod; }) || null; }
      function setTitle(t) { var el = root.querySelector('#sl-sheet-title'); if (el) el.textContent = t; }
      function periodName() {
        var p = PERIODS.find(function (x) { return x[0] === order.period; });
        return p ? p[1] : '';
      }

      function detailHtml() {
        // 已结束的订单手续费以下单时记录的为准，没付款的按当前选的方式算
        var fee = Number(order.status) === 0 ? payFee(method(), amount) : Number(order.handling_amount) || 0;
        var rows = [];
        if (Number(order.discount_amount) > 0) rows.push(['优惠抵扣', '-' + money(order.discount_amount)]);
        if (Number(order.surplus_amount) > 0) rows.push(['旧套餐折抵', '-' + money(order.surplus_amount)]);
        if (Number(order.balance_amount) > 0) rows.push(['余额抵扣', '-' + money(order.balance_amount)]);
        if (fee > 0) rows.push(['通道手续费', '+' + money(fee)]);
        return '<div class="ios-card ios-card-pad sl-od-card">' +
            '<div class="sl-od-top"><strong>' + esc(orderTitle(order)) + (periodName() ? '<small> · ' + esc(periodName()) + '</small>' : '') + '</strong>' +
              '<span class="ios-pill ' + st[1] + '">' + st[0] + '</span></div>' +
            '<div class="sl-od-no">订单号 ' + esc(order.trade_no) + '</div>' +
            '<div class="sl-od-no">创建于 ' + fmtDate(order.created_at, true) + '</div>' +
            (rows.length ? '<div class="sl-od-rows">' + rows.map(function (b) {
              return '<div><span>' + b[0] + '</span><span class="sl-tabular">' + b[1] + '</span></div>';
            }).join('') + '</div>' : '') +
            '<div class="sl-od-total"><span>' + (Number(order.status) === 0 ? '应付金额' : '实付金额') + '</span><strong class="sl-tabular">' + money(amount + fee) + '</strong></div>' +
          '</div>';
      }

      function leftHtml() {
        var left = orderTimeLeft(order);
        return left ? '<div class="sl-pw-left">订单保留 <b class="sl-tabular">' + left + '</b>，超时自动取消</div>' : '';
      }

      function waitingHtml() {
        var m = method();
        var data = String(payResult.data || '');
        var isLink = /^https?:\/\//i.test(data);
        var isQr = payResult.type === 0;
        var mobile = isMobileLike();
        var name = m ? m.name : '';
        var link = function (text, cls) { return '<a class="ios-btn ' + cls + ' ios-btn-block" id="sl-pay-open" href="' + esc(data) + '" target="_blank" rel="noopener">' + text + '</a>'; };
        var qr = isQr && window.SLQR ? '<div class="sl-pw-qr">' + window.SLQR.toSvg(data, 176) + '</div>' : '';
        var main;
        if (isQr && mobile && isLink) {
          // 手机扫不了自己屏幕上的码：先给能直接点开的付款链接
          main = link(/alipay/i.test(data) ? '打开支付宝付款' : '打开付款页面', 'ios-btn-primary') + '<div class="sl-pw-or">或用另一台手机扫码</div>' + qr;
        } else if (isQr) {
          main = qr + '<div class="sl-pw-or">用对应的 App 扫码付款</div>' + (isLink ? link('在浏览器打开付款链接', 'ios-btn-tinted') : '');
        } else {
          main = isLink ? link(payResult.opened ? '重新打开支付页面' : '前往支付页面', 'ios-btn-primary') : '';
        }
        return '<div class="ios-card ios-card-pad sl-pw">' +
            '<div class="sl-pw-state"><span class="sl-rc-spin" aria-hidden="true"></span>等待付款</div>' +
            '<div class="sl-pw-num sl-tabular">' + money(amount + payFee(m, amount)) + '</div>' +
            '<div class="sl-pw-sub">' + esc([orderTitle(order), periodName(), name].filter(Boolean).join(' · ')) + '</div>' +
            main +
            '<button type="button" id="sl-pay-refresh" class="ios-btn ios-btn-gray ios-btn-block">我已付款，查一下</button>' +
            '<div class="sl-pw-hint">付好后回到这里，会自动显示结果</div>' +
          '</div>' +
          '<div class="sl-pw-meta">' + leftHtml() +
            '<div>订单号 <span>' + esc(order.trade_no) + '</span><button type="button" class="sl-co-link" id="sl-pay-copy">复制</button></div></div>' +
          '<div class="sl-pw-links">' +
            '<button type="button" id="sl-pay-back" class="sl-co-link">换一种支付方式</button>' +
            '<button type="button" id="sl-pay-cancel" class="sl-co-link is-muted">取消订单</button>' +
          '</div>';
      }

      function stopPoll() { if (state.pollTimer) { clearInterval(state.pollTimer); state.pollTimer = null; } }

      // 查一次结果。返回 true 表示订单已经有结果、界面已切走
      function checkOnce() {
        return api('user/order/check?trade_no=' + encodeURIComponent(order.trade_no)).then(function (r) {
          if (!alive()) return true;
          if (r.data === 1 || r.data === 3) {
            stopPoll();
            openPaySuccessSheet(order.trade_no);
            return true;
          }
          if (r.data === 2) {
            stopPoll();
            clearPayingKey();
            state.orders = null;
            toast('订单已超时取消，请重新下单', true);
            openOrderDetailSheet(order.trade_no);
            return true;
          }
          return false;
        });
      }
      function startPoll() {
        stopPoll();
        state.pollTimer = setInterval(function () {
          if (document.hidden) return;
          checkOnce().catch(function () {});
        }, 3000);
      }
      // 从支付宝 / 微信切回来时马上查，不用等下一次轮询
      function onVisible() {
        if (!alive()) { document.removeEventListener('visibilitychange', onVisible); return; }
        if (!document.hidden && payResult) checkOnce().catch(function () {});
      }
      document.addEventListener('visibilitychange', onVisible);

      function paint() {
        var body = root.querySelector('.ios-sheet-body');
        var sheet = root.querySelector('.ios-sheet');
        var foot = sheet.querySelector('.ios-sheet-foot');
        var pending = Number(order.status) === 0;
        var footHtml = '';
        if (pending && payResult) {
          setTitle('等待付款');
          body.innerHTML = waitingHtml();
        } else if (pending) {
          setTitle('继续付款');
          body.innerHTML = detailHtml() + leftHtml() +
            (amount <= 0 ? '' : methods.length
              ? '<div class="ios-section-title">支付方式</div>' + payMethodsHtml(methods, selectedMethod, amount)
              : '<div class="sl-co-tip is-warn">' + esc(methodsErr || '暂无可用支付方式，请联系客服') + '</div>');
          footHtml = '<div style="display:flex;gap:10px">' +
              '<button type="button" id="sl-pay-cancel" class="ios-btn ios-btn-gray" style="flex:1">取消订单</button>' +
              '<button type="button" id="sl-pay-now" class="ios-btn ios-btn-primary" style="flex:2"' + (amount > 0 && !selectedMethod ? ' disabled' : '') + '>' +
                (amount > 0 ? '付款 ' + money(amount + payFee(method(), amount)) : '确认开通') + '</button>' +
            '</div>';
        } else {
          setTitle('订单详情');
          body.innerHTML = detailHtml();
        }
        if (footHtml) {
          if (!foot) { foot = document.createElement('div'); foot.className = 'ios-sheet-foot'; sheet.appendChild(foot); }
          foot.innerHTML = footHtml;
        } else if (foot) {
          foot.remove();
        }
        bind();
      }

      function on(sel, fn) { var el = root.querySelector(sel); if (el) el.addEventListener('click', function () { fn(el); }); }
      function bind() {
        root.querySelectorAll('[data-mid]').forEach(function (el) {
          el.addEventListener('click', function () {
            selectedMethod = Number(el.getAttribute('data-mid'));
            paint();
            var cur = root.querySelector('[data-mid="' + selectedMethod + '"]');
            if (cur) cur.focus({ preventScroll: true });
          });
        });
        on('#sl-pay-back', function () { stopPoll(); payResult = null; paint(); });
        on('#sl-pay-copy', function () { copyText(order.trade_no, '订单号已复制'); });
        on('#sl-pay-refresh', function (btn) {
          runBusy(btn, '正在查询...', function () {
            return checkOnce().then(function (done) { if (!done) toast('暂时没收到付款结果，刚付完的话请等几秒再试', true); });
          });
        });
        on('#sl-pay-cancel', function (btn) {
          if (btn.disabled) return;
          confirmTap(btn, '再点一次确认取消', function () {
            runBusy(btn, '取消中...', function () {
              return api('user/order/cancel', { method: 'POST', body: { trade_no: order.trade_no } }).then(function () {
                toast('订单已取消');
                clearPayingKey();
                state.orders = null;
                closeSheet();
                // 商店页、订单页和加油包页都会显示未付款订单
                if (state.route === 'order' || state.route === 'plan' || state.route === 'traffic-pack') loadRouteData(state.route).then(render);
              });
            });
          });
        });
        on('#sl-pay-now', function (btn) {
          var m = method();
          if (amount > 0 && !m) return;
          var payWin = amount > 0 && !isQrMethod(m) ? openPayPlaceholder() : null;
          runBusy(btn, '正在打开支付...', function () {
            return launchCheckout(order.trade_no, m && m.id, payWin).then(function (r) {
              if (!r || !alive()) return;
              payResult = r;
              paint();
              startPoll();
            });
          });
        });
      }

      paint();
      if (payResult) startPoll();
    }).catch(function (e) {
      toast(e.message, true);
      if (alive()) closeSheet();
    });
  }

  // 付款成功：告诉用户买到了什么、接下来怎么用
  function openPaySuccessSheet(tradeNo) {
    clearPayingKey();
    state.orders = null;
    openSheet('付款结果', '<div class="sl-muted" style="text-align:center;padding:24px">正在确认...</div>');
    var root = document.getElementById('sl-sheet-backdrop');
    var order = null;
    var ready = false;   // 套餐已开通、订阅信息已刷新
    var slow = false;
    var tries = 0;
    function alive() { return !!root && document.body.contains(root); }

    function importHtml() {
      var url = (state.sub && state.sub.subscribe_url) || '';
      if (!url || planState() !== 'ok') return '';
      var pf = userPlatform();
      var ios = pf === 'ios';
      var name = encodeURIComponent(siteTitle());
      var href = ios
        ? 'shadowrocket://add/sub://' + btoa(unescape(encodeURIComponent(url))) + '?remark=' + name
        : 'clash://install-config?url=' + encodeURIComponent(url) + '&name=' + name;
      return '<div class="ios-section-title">接下来，把线路装进客户端</div>' +
        '<div class="ios-group sl-ps-next">' +
          '<div class="ios-row no-inset"><div><b>导入到 ' + (ios ? 'Shadowrocket' : 'Clash Verge / FlClash') + '</b><small>' + (PLATFORM_NAME[pf] ? '你正在用 ' + PLATFORM_NAME[pf] : '点一下自动添加订阅') + '</small></div>' +
            '<a class="ios-btn ios-btn-primary ios-btn-sm" id="sl-ps-import" href="' + esc(href) + '">导入</a></div>' +
          '<div class="ios-row no-inset"><div><b>用别的客户端</b><small>扫码、复制链接、导出配置</small></div><button type="button" class="ios-btn ios-btn-gray ios-btn-sm" id="sl-ps-more">更多方式</button></div>' +
          '<div class="ios-row no-inset"><div><b>还没装客户端</b><small>按教程下载安装</small></div><button type="button" class="ios-btn ios-btn-gray ios-btn-sm" id="sl-ps-guide">看教程</button></div>' +
        '</div>';
    }

    function paint() {
      if (!alive()) return;
      var type = Number(order.type);
      var pack = order.period === 'traffic_pack';
      var reset = order.period === 'reset_price';
      var renew = type === 2;
      var title, sub, hint = '', next = '';
      if (!ready) {
        title = '付款成功，正在开通';
        sub = slow ? '开通比平时慢一点，可以先离开，稍后在「我的订单」里查看' : '一般几秒内完成';
      } else {
        title = pack ? '加油包已到账' : reset ? '流量已重置' : renew ? '续费成功' : '开通成功';
        sub = pack ? '已增加 ' + (Number(order.pack_gb) || 0) + ' GB 流量'
          : reset ? '本期已用流量已清零'
          : orderTitle(order) + ' · ' + (state.sub && state.sub.expired_at ? '有效期到 ' + fmtDate(state.sub.expired_at) : '长期有效');
        if (pack || reset || renew) hint = '客户端里的订阅继续用，不用重新导入。';
        else {
          if (type === 3) hint = '之前导入过的话，在客户端里更新一次订阅，就能看到新套餐的线路。';
          next = importHtml();
        }
      }
      root.querySelector('.ios-sheet-body').innerHTML =
        '<div class="sl-ps" role="status">' +
          (ready ? '<div class="sl-rc-done-ico" aria-hidden="true">' + ICONS.check + '</div>' : '<div class="sl-ps-spin"><span class="sl-rc-spin" aria-hidden="true"></span></div>') +
          '<h3>' + title + '</h3><p>' + esc(sub) + '</p>' + (hint ? '<p class="sl-ps-hint">' + hint + '</p>' : '') +
        '</div>' + next;
      var sheet = root.querySelector('.ios-sheet');
      var foot = sheet.querySelector('.ios-sheet-foot');
      if (!foot) { foot = document.createElement('div'); foot.className = 'ios-sheet-foot'; sheet.appendChild(foot); }
      foot.innerHTML = '<div style="display:flex;gap:10px">' +
          '<button type="button" id="sl-ps-order" class="ios-btn ios-btn-gray" style="flex:1">查看订单</button>' +
          '<button type="button" id="sl-ps-home" class="ios-btn ' + (next ? 'ios-btn-tinted' : 'ios-btn-primary') + '" style="flex:1">回到首页</button>' +
        '</div>';
      root.querySelector('#sl-ps-order').addEventListener('click', function () { openOrderDetailSheet(tradeNo); });
      root.querySelector('#sl-ps-home').addEventListener('click', function () { closeSheet(); if (state.route !== 'dashboard') navigate('dashboard'); });
      var more = root.querySelector('#sl-ps-more');
      if (more) more.addEventListener('click', openSubscribeSheet);
      var guide = root.querySelector('#sl-ps-guide');
      if (guide) guide.addEventListener('click', function () { closeSheet(); navigate('knowledge'); });
    }

    // 开通完成：刷新订阅和背后的页面。弹窗中途关掉也要刷新，免得页面还显示旧套餐
    function opened() {
      loadDashboardData(true).then(function () {
        return loadRouteData(state.route).then(render);
      }).catch(function () {}).then(function () { ready = true; paint(); });
    }
    function waitOpen() {
      if (Number(order.status) !== 1) { opened(); return; }
      paint();
      setTimeout(function () {
        api('user/order/check?trade_no=' + encodeURIComponent(tradeNo)).then(function (r) { order.status = r.data; }).catch(function () {}).then(function () {
          tries++;
          if (tries === 10) slow = true;
          if (tries < 40 && (alive() || tries < 10)) waitOpen();
        });
      }, 2000);
    }

    api('user/order/detail?trade_no=' + encodeURIComponent(tradeNo)).then(function (r) {
      order = r.data;
      waitOpen();
    }).catch(function () {
      // 详情拿不到也别让用户以为没付成
      toast('付款成功，订阅已更新');
      if (alive()) closeSheet();
      loadDashboardData(true).then(render).catch(function () {});
    });
  }

  // 工单问题分类：标题自动加前缀方便客服分拣，并给出「需要写清楚什么」的提示和匹配文档的关键词
  var TICKET_CATS = [
    { key: 'connect', label: '无法连接', icon: 'globe', color: 'var(--ios-red)', level: 1,
      hint: '请写明：使用的系统和客户端、哪个节点连不上（全部还是个别）、报错提示或截图。',
      placeholder: '例如：Windows + Clash Verge，日本节点都超时，香港正常',
      kw: ['连接', '连不上', '超时', '节点', '客户端', '导入', '订阅', '更新', '延迟', 'clash', 'shadowrocket', 'v2ray', '教程'] },
    { key: 'pay', label: '支付 / 订单', icon: 'wallet', color: 'var(--ios-orange)', level: 1,
      hint: '请写明：订单号（在「我的订单」里可复制）、支付方式、付款时间；已扣款未开通请附付款截图。',
      placeholder: '例如：订单 2026121400001 已用支付宝付款，套餐未开通',
      kw: ['支付', '付款', '订单', '开通', '续费', '退款', '优惠', '余额'] },
    { key: 'route', label: '线路定制', icon: 'rocket', color: 'var(--ios-indigo)', level: 0,
      hint: '请写明：所在地区和运营商（电信/联通/移动）、主要用途、想要的节点地区。',
      placeholder: '例如：上海电信，晚上看视频卡，想要日本住宅线路',
      kw: ['三网', '线路', '定制', '优化', '运营商', '电信', '联通', '移动', '住宅'] },
    { key: 'other', label: '账号 / 其他', icon: 'chat', color: 'var(--ios-teal)', level: 0,
      hint: '把遇到的情况和期望的结果写清楚，客服能更快处理。',
      placeholder: '请详细描述遇到的问题或需求...',
      kw: ['账号', '邮箱', '密码', '邀请', '佣金', '设备'] }
  ];
  // 关闭弹窗去看文档后再回来，已填内容不丢
  var ticketDraft = null;

  // 按分类关键词 + 标题里的词给文档打分，标题命中权重高于正文，取前 3 篇
  function matchTicketArticles(cat, subject) {
    var groups = state.knowledge && typeof state.knowledge === 'object' ? state.knowledge : {};
    var all = [];
    Object.keys(groups).forEach(function (k) { if (Array.isArray(groups[k])) all = all.concat(groups[k]); });
    if (!all.length) return [];
    var subj = normDocTitle(subject);
    var grams = [];
    for (var i = 0; i + 2 <= subj.length; i++) grams.push(subj.slice(i, i + 2));
    var kws = (cat ? cat.kw : []);
    return all.map(function (a) {
      var t = normDocTitle(a.title);
      var b = String(a.body || '').toLowerCase().slice(0, 2000);
      var score = 0;
      kws.forEach(function (w) { if (t.indexOf(w) !== -1) score += 3; else if (b.indexOf(w) !== -1) score += 1; });
      grams.forEach(function (g) { if (t.indexOf(g) !== -1) score += 2; else if (b.indexOf(g) !== -1) score += 0.5; });
      return { a: a, score: score };
    }).filter(function (x) { return x.score >= 3; })
      .sort(function (x, y) { return y.score - x.score; })
      .slice(0, 3)
      .map(function (x) { return x.a; });
  }

  function openNewTicketSheet() {
    var d = ticketDraft || { cat: null, subject: '', message: '', level: 0 };
    ticketDraft = null;
    var cat = TICKET_CATS.find(function (c) { return c.key === d.cat; }) || null;
    var lv = d.level;
    var html =
      '<div style="display:grid;gap:14px">' +
        '<div><div class="ios-section-title" style="padding-left:4px">遇到了什么问题</div>' +
          '<div class="sl-tk-cats" id="sl-tk-cats">' +
            TICKET_CATS.map(function (c) {
              return '<button type="button" class="sl-tk-cat' + (cat && cat.key === c.key ? ' is-active' : '') + '" data-tk-cat="' + c.key + '">' +
                '<span class="sl-tk-cat-ic" style="background:' + c.color + '">' + ICONS[c.icon] + '</span><span>' + esc(c.label) + '</span></button>';
            }).join('') +
          '</div>' +
        '</div>' +
        '<div id="sl-tk-kb"></div>' +
        '<div><div class="ios-section-title" style="padding-left:4px">工单标题</div><input id="sl-tk-subject" class="ios-field-box" placeholder="一句话说明问题，例如：日本节点全部超时" value="' + esc(d.subject) + '" /></div>' +
        '<div><div class="ios-section-title" style="padding-left:4px">优先级</div><div class="ios-seg" id="sl-tk-level">' +
          ['低', '中', '高'].map(function (t, i) { return '<button type="button" data-lv="' + i + '" class="' + (lv === i ? 'is-active' : '') + '">' + t + '</button>'; }).join('') +
        '</div></div>' +
        '<div><div class="ios-section-title" style="padding-left:4px">问题描述</div>' +
          '<div id="sl-tk-hint" class="sl-tk-hint"' + (cat ? '' : ' hidden') + '>' + ICONS.sparkle + '<span>' + esc(cat ? cat.hint : '') + '</span></div>' +
          '<textarea id="sl-tk-msg" class="ios-field-box" rows="5" placeholder="' + esc(cat ? cat.placeholder : '请详细描述遇到的问题或定制需求...') + '">' + esc(d.message) + '</textarea></div>' +
        '<button type="button" id="sl-tk-submit" class="ios-btn ios-btn-primary ios-btn-block">提交工单</button>' +
      '</div>';
    openSheet('发起工单', html, function (root) {
      var subjEl = root.querySelector('#sl-tk-subject');
      var msgEl = root.querySelector('#sl-tk-msg');
      var kbEl = root.querySelector('#sl-tk-kb');
      var kbTimer = null;

      function setLevel(v) {
        lv = v;
        root.querySelectorAll('#sl-tk-level button').forEach(function (x) { x.classList.toggle('is-active', Number(x.getAttribute('data-lv')) === v); });
      }
      function renderKb() {
        var list = (cat || subjEl.value.trim().length >= 2) ? matchTicketArticles(cat, subjEl.value) : [];
        if (!list.length) { kbEl.innerHTML = ''; return; }
        kbEl.innerHTML = '<div class="sl-tk-kb">' +
          '<div class="sl-tk-kb-head">' + ICONS.book + '<span>这些文档可能直接解决你的问题</span></div>' +
          list.map(function (a) {
            return '<button type="button" class="sl-tk-kb-item" data-tk-kb="' + esc(a.id) + '"><span>' + esc(a.title) + '</span><span class="sl-faint">›</span></button>';
          }).join('') +
        '</div>';
        kbEl.querySelectorAll('[data-tk-kb]').forEach(function (b) {
          b.addEventListener('click', function () {
            var id = String(b.getAttribute('data-tk-kb'));
            var art = list.find(function (a) { return String(a.id) === id; });
            if (!art) return;
            ticketDraft = { cat: cat ? cat.key : null, subject: subjEl.value, message: msgEl.value, level: lv };
            openKnowledgeSheet(art, { backToTicket: true });
          });
        });
      }

      root.querySelectorAll('[data-tk-cat]').forEach(function (b) {
        b.addEventListener('click', function () {
          cat = TICKET_CATS.find(function (c) { return c.key === b.getAttribute('data-tk-cat'); });
          root.querySelectorAll('[data-tk-cat]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
          var hint = root.querySelector('#sl-tk-hint');
          hint.hidden = false;
          hint.querySelector('span').textContent = cat.hint;
          msgEl.setAttribute('placeholder', cat.placeholder);
          setLevel(cat.level);
          renderKb();
        });
      });
      root.querySelectorAll('#sl-tk-level button').forEach(function (b) {
        b.addEventListener('click', function () { setLevel(Number(b.getAttribute('data-lv'))); });
      });
      subjEl.addEventListener('input', function () {
        clearTimeout(kbTimer);
        kbTimer = setTimeout(renderKb, 250);
      });
      // 文档列表没加载过就补拉一次，拿到后再匹配
      if (state.knowledge == null) {
        api('user/knowledge/fetch?language=zh-CN').then(function (r) { state.knowledge = r.data || {}; renderKb(); }).catch(function () {});
      } else {
        renderKb();
      }

      root.querySelector('#sl-tk-submit').addEventListener('click', function () {
        var subject = subjEl.value.trim();
        var message = msgEl.value.trim();
        if (!cat) { toast('请先选择问题类型', true); return; }
        if (!subject || !message) { toast('请填写标题和问题描述', true); return; }
        var fullSubject = '[' + cat.label.replace(/\s*\/\s*/g, '/') + '] ' + subject;
        runBusy(root.querySelector('#sl-tk-submit'), '提交中...', function () { return api('user/ticket/save', { method: 'POST', body: { subject: fullSubject, level: lv, message: message } }).then(function () {
          toast('工单已提交');
          closeSheet();
          loadRouteData('ticket').then(render);
        }); });
      });
    });
  }

  // 工单消息：纯文本转义后把 http(s) 链接变成可点链接（气泡本身 white-space: pre-wrap，换行原样保留）
  function linkifyText(raw) {
    var html = esc(raw == null ? '' : String(raw));
    return html.replace(/(^|[\s(（\[【：:])(https?:\/\/[^\s<>"'）】，。；]+)/g, function (_, pre, url) {
      var trail = '';
      var m = url.match(/[.,;:!?)\]]+$/);
      if (m) { trail = m[0]; url = url.slice(0, -trail.length); }
      return pre + '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + url + '</a>' + trail;
    });
  }

  function ticketBubbleHtml(m) {
    return '<div class="ios-msg-bubble ' + (m.is_me ? 'ios-msg-me' : 'ios-msg-staff') + '">' +
      '<div>' + linkifyText(m.message) + '</div>' +
      '<div style="font-size:11px;opacity:.7;margin-top:4px">' + fmtDate(m.created_at, true) + '</div>' +
    '</div>';
  }

  function openTicketChatSheet(ticketId) {
    openSheet('工单对话', '<div class="sl-muted" style="text-align:center;padding:24px">加载对话中...</div>');
    api('user/ticket/fetch?id=' + encodeURIComponent(ticketId)).then(function (r) {
      var t = r.data;
      var msgs = Array.isArray(t.message) ? t.message : [];
      var closed = Number(t.status) === 1;
      var isMac = /Mac|iPhone|iPad/i.test(navigator.platform || navigator.userAgent || '');
      var html =
        '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px">' +
          '<div style="font-size:15px;font-weight:700;min-width:0;overflow-wrap:anywhere">' + esc(t.subject) + '</div>' +
          (closed ? '<span class="ios-pill ios-pill-gray">已关闭</span>' : '<button type="button" id="sl-tk-close" class="ios-btn ios-btn-danger ios-btn-sm" style="flex:none">关闭工单</button>') +
        '</div>' +
        '<div class="ios-msg-list" id="sl-tk-msgs">' + msgs.map(ticketBubbleHtml).join('') + '</div>';
      var footHtml = closed ? '' :
        '<div class="sl-tk-compose">' +
          '<textarea id="sl-tk-reply" class="ios-field-box" rows="1" placeholder="输入回复内容…" aria-label="回复内容"></textarea>' +
          '<button type="button" id="sl-tk-send" class="ios-btn ios-btn-primary">发送</button>' +
        '</div>' +
        '<div class="sl-faint sl-tk-hint">' + (isMac ? '⌘' : 'Ctrl') + ' + Enter 发送，Enter 换行</div>';

      var backdrop = document.getElementById('sl-sheet-backdrop');
      if (!backdrop) return;
      var sheet = backdrop.querySelector('.ios-sheet');
      var body = backdrop.querySelector('.ios-sheet-body');
      body.innerHTML = html;
      // 输入框放在弹窗底栏，长对话滚动时一直可见
      if (footHtml) {
        var foot = document.createElement('div');
        foot.className = 'ios-sheet-foot';
        foot.innerHTML = footHtml;
        sheet.appendChild(foot);
      }
      function scrollToBottom() { body.scrollTop = body.scrollHeight; }
      scrollToBottom();

      var closeBtn = backdrop.querySelector('#sl-tk-close');
      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          if (closeBtn.disabled) return;
          confirmTap(closeBtn, '再点一次确认关闭', function () { runBusy(closeBtn, '关闭中...', function () { return api('user/ticket/close', { method: 'POST', body: { id: t.id } }).then(function () {
            toast('工单已关闭');
            closeSheet();
            loadRouteData('ticket').then(render);
          }); }); });
        });
      }
      var sendBtn = backdrop.querySelector('#sl-tk-send');
      var input = backdrop.querySelector('#sl-tk-reply');
      if (sendBtn && input) {
        var autoSize = function () {
          input.style.height = 'auto';
          input.style.height = Math.min(input.scrollHeight + 2, 160) + 'px';
        };
        input.addEventListener('input', autoSize);
        var send = function () {
          var msg = input.value.trim();
          if (!msg) { input.focus(); return; }
          runBusy(sendBtn, '发送中', function () {
            return api('user/ticket/reply', { method: 'POST', body: { id: t.id, message: msg } }).then(function () {
              // 发送成功直接把消息追加到对话里，不再整窗重载；失败时输入内容保留
              var list = backdrop.querySelector('#sl-tk-msgs');
              if (list) list.insertAdjacentHTML('beforeend', ticketBubbleHtml({ is_me: true, message: msg, created_at: Math.floor(Date.now() / 1000) }));
              input.value = '';
              autoSize();
              scrollToBottom();
              if (state.route === 'ticket') loadRouteData('ticket').then(function () { softRender('ticket'); }, function () {}); // 列表的「待回复」状态同步刷新
            });
          });
        };
        sendBtn.addEventListener('click', send);
        input.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' && (e.metaKey || e.ctrlKey) && !e.isComposing) { e.preventDefault(); send(); }
        });
      }
    }).catch(function (e) {
      toast(e.message, true);
      closeSheet();
    });
  }

  // 绑定 Telegram：后端机器人插件用「/bind 订阅链接」绑定，这里只负责引导（打开机器人 + 复制命令）
  function telegramEnabled() {
    return !!(state.userConfig && Number(state.userConfig.is_telegram) === 1);
  }
  function openTelegramSheet() {
    var bot = state.tgBot || null;
    var loading = !bot;
    var failed = false;

    function bodyHtml() {
      var info = state.info || {};
      var bound = !!info.telegram_id;
      var subUrl = (state.sub && state.sub.subscribe_url) || '';
      var cmd = '/bind ' + subUrl;
      var discuss = state.userConfig && state.userConfig.telegram_discuss_link;
      var botUrl = bot ? 'https://t.me/' + encodeURIComponent(bot) : '';
      if (loading) return '<div class="sl-muted" style="text-align:center;padding:40px 0">正在获取机器人信息…</div>';
      if (failed) return '<div class="sl-muted" style="text-align:center;padding:40px 0">机器人暂时不可用，请稍后再试或提交工单</div>';
      var benefits =
        '<div class="sl-tg-ben">' +
          '<div><i style="background:var(--ios-red)">' + ICONS.bell + '</i>到期提醒<small>提前几天和当天</small></div>' +
          '<div><i style="background:var(--ios-teal)">' + ICONS.chart + '</i>随时查流量<small>发送 /traffic</small></div>' +
          '<div><i style="background:var(--ios-indigo)">' + ICONS.link + '</i>找回订阅链接<small>发送 /getlatesturl</small></div>' +
          (discuss ? '<a href="' + esc(discuss) + '" target="_blank" rel="noopener"><i style="background:var(--ios-orange)">' + ICONS.chat + '</i>加入用户群<small>点这里加入</small></a>' : '') +
        '</div>';
      var head =
        '<div class="sl-tg-head">' +
          '<div class="sl-tg-logo" aria-hidden="true">' + ICONS.send + '</div>' +
          '<div class="sl-tg-bot">@' + esc(bot) + '</div>' +
          (bound
            ? '<span class="ios-pill ios-pill-green" style="margin-top:6px">已绑定</span>'
            : '<div class="sl-muted" style="font-size:13px;margin-top:4px">绑定后到期提醒会发到 Telegram，还能随时查流量</div>') +
        '</div>';
      if (bound) {
        return head + benefits +
          '<a class="ios-btn ios-btn-block sl-tg-open" href="' + esc(botUrl) + '" target="_blank" rel="noopener">在 Telegram 中打开</a>' +
          '<div class="sl-muted" style="font-size:12px;margin-top:10px;line-height:1.6;text-align:center">要解绑，在机器人里发送 /unbind</div>';
      }
      return head + benefits +
        '<div class="sl-tg-step">第 1 步 · 打开机器人</div>' +
        '<a class="ios-btn ios-btn-block sl-tg-open" href="' + esc(botUrl) + '" target="_blank" rel="noopener">在 Telegram 中打开</a>' +
        '<div class="sl-tg-step">第 2 步 · 复制下面这条命令发给它</div>' +
        (subUrl
          ? '<div class="sl-tg-cmd"><code>' + esc(cmd) + '</code><button type="button" class="ios-btn ios-btn-tinted ios-btn-sm" data-copy="' + esc(cmd) + '" data-copy-msg="绑定命令已复制，发给机器人即可">' + ICONS.copy + '复制</button></div>'
          : '<div class="sl-muted" style="font-size:13px">暂时拿不到订阅链接，请刷新页面后再试</div>') +
        '<div class="sl-muted" style="font-size:12px;margin:10px 4px 0;line-height:1.6">命令里有你的订阅链接，只发给上面这个机器人，不要发到群里。</div>' +
        '<button type="button" class="ios-btn ios-btn-gray ios-btn-block" id="sl-tg-refresh" style="margin-top:14px;min-height:44px">我已发送，刷新绑定状态</button>';
    }
    function mount(root) {
      root.querySelectorAll('[data-copy]').forEach(function (el) {
        el.addEventListener('click', function () { copyText(el.getAttribute('data-copy'), el.getAttribute('data-copy-msg') || undefined); });
      });
      var refresh = root.querySelector('#sl-tg-refresh');
      if (refresh) refresh.addEventListener('click', function () {
        runBusy(refresh, '刷新中...', function () {
          return api('user/info').then(function (r) {
            state.info = r.data;
            if (state.info && state.info.telegram_id) toast('绑定成功');
            else toast('还没有绑定成功，发送命令后稍等几秒再试', true);
            paint(root);
            if (state.route === 'profile') render();
          });
        });
      });
    }
    function paint(root) {
      var body = root.querySelector('.ios-sheet-body');
      if (!body) return;
      body.innerHTML = bodyHtml();
      mount(root);
    }
    openSheet('绑定 Telegram', bodyHtml(), function (root) {
      mount(root);
      if (!loading) return;
      api('user/telegram/getBotInfo').then(function (r) {
        bot = r && r.data && r.data.username;
        if (!bot) throw new Error('no bot');
        state.tgBot = bot;
      }).catch(function () { failed = true; }).then(function () {
        loading = false;
        if (document.body.contains(root)) paint(root);
      });
    });
  }

  function openGiftCardSheet() {
    var html =
      '<div style="display:grid;gap:12px">' +
        '<input id="sl-gc-code" class="ios-field-box" placeholder="输入礼品卡兑换码" />' +
        '<div id="sl-gc-preview"></div>' +
        '<div style="display:flex;gap:10px">' +
          '<button type="button" id="sl-gc-check" class="ios-btn ios-btn-tinted" style="flex:1">查询预览</button>' +
          '<button type="button" id="sl-gc-redeem" class="ios-btn ios-btn-primary" style="flex:1">立即兑换</button>' +
        '</div>' +
        '<div id="sl-gc-history"></div>' +
      '</div>';
    function historyHtml() {
      var list = Array.isArray(state.giftHistory) ? state.giftHistory : null;
      if (list === null) return '<div class="ios-section-title" style="margin-top:6px">兑换记录</div><div class="sl-muted" style="font-size:12.5px;padding:4px">加载中…</div>';
      if (!list.length) return '';
      return '<div class="ios-section-title" style="margin-top:6px">兑换记录</div><div class="ios-group">' +
        list.slice(0, 20).map(function (h) {
          return '<div class="ios-row no-inset"><div style="flex:1;min-width:0">' +
            '<div style="font-size:14px;font-weight:600">' + esc(h.template_name || '礼品卡') + (h.template_type_name ? ' <span class="ios-pill ios-pill-gray" style="font-size:10.5px">' + esc(h.template_type_name) + '</span>' : '') + '</div>' +
            '<div class="sl-muted sl-tabular" style="font-size:12px">' + esc(h.code || '') + ' · ' + fmtDate(h.created_at, true) + '</div>' +
          '</div></div>';
        }).join('') + '</div>';
    }
    function paintHistory(root) {
      var box = root.querySelector('#sl-gc-history');
      if (box) box.innerHTML = historyHtml();
    }
    openSheet('礼品卡兑换', html, function (root) {
      paintHistory(root);
      if (state.giftHistory == null) {
        api('user/gift-card/history').then(function (r) {
          state.giftHistory = Array.isArray(r.data) ? r.data : [];
        }).catch(function () { state.giftHistory = []; }).then(function () {
          if (document.body.contains(root)) paintHistory(root);
        });
      }
      root.querySelector('#sl-gc-check').addEventListener('click', function () {
        var code = root.querySelector('#sl-gc-code').value.trim();
        if (!code) { toast('请输入兑换码', true); return; }
        runBusy(root.querySelector('#sl-gc-check'), '查询中...', function () { return api('user/gift-card/check', { method: 'POST', body: { code: code } }).then(function (r) {
          var d = r.data || {};
          root.querySelector('#sl-gc-preview').innerHTML =
            '<div class="ios-card ios-card-pad" style="font-size:13px">' +
              '<div><strong>' + esc((d.code_info && d.code_info.template_name) || '礼品卡') + '</strong></div>' +
              '<div class="sl-muted" style="margin-top:4px">' + (d.can_redeem ? '✓ 当前账号满足兑换条件' : esc(d.reason || '暂不可兑换')) + '</div>' +
            '</div>';
        }); });
      });
      root.querySelector('#sl-gc-redeem').addEventListener('click', function () {
        var code = root.querySelector('#sl-gc-code').value.trim();
        if (!code) { toast('请输入兑换码', true); return; }
        runBusy(root.querySelector('#sl-gc-redeem'), '兑换中...', function () { return api('user/gift-card/redeem', { method: 'POST', body: { code: code } }).then(function (r) {
          toast((r.data && r.data.message) || '兑换成功');
          state.sub = null; state.info = null; state.giftHistory = null;
          closeSheet();
          loadRouteData(state.route).then(render);
        }); });
      });
    });
  }

  function openPasswordSheet() {
    var html =
      '<div style="display:grid;gap:12px">' +
        '<input id="sl-pw-old" type="password" class="ios-field-box" placeholder="当前密码" />' +
        '<input id="sl-pw-new" type="password" class="ios-field-box" placeholder="新密码（至少 8 位）" />' +
        '<button type="button" id="sl-pw-save" class="ios-btn ios-btn-primary ios-btn-block">更新密码</button>' +
      '</div>';
    openSheet('修改登录密码', html, function (root) {
      root.querySelector('#sl-pw-save').addEventListener('click', function () {
        var old_password = root.querySelector('#sl-pw-old').value;
        var new_password = root.querySelector('#sl-pw-new').value;
        if (!old_password || !new_password) { toast('请填写完整', true); return; }
        runBusy(root.querySelector('#sl-pw-save'), '保存中...', function () { return api('user/changePassword', { method: 'POST', body: { old_password: old_password, new_password: new_password } }).then(function () {
          toast('密码修改成功');
          closeSheet();
        }); });
      });
    });
  }

  function normDocTitle(s) {
    return String(s || '').trim().toLowerCase().replace(/[《》()（）\s·\-_:：]/g, '');
  }

  function findKnowledgeArticle(queryTitle, currentId) {
    var rawQ = String(queryTitle || '').trim();
    var normQ = normDocTitle(rawQ);
    if (!normQ) return null;
    var groups = state.knowledge || {};
    var all = [];
    Object.keys(groups).forEach(function (k) {
      if (Array.isArray(groups[k])) {
        groups[k].forEach(function (a) { if (a && a.id !== currentId) all.push(a); });
      }
    });
    for (var i = 0; i < all.length; i++) {
      if (String(all[i].title || '').trim() === rawQ) return all[i];
    }
    for (var j = 0; j < all.length; j++) {
      if (normDocTitle(all[j].title) === normQ) return all[j];
    }
    if (normQ.length >= 3) {
      for (var m = 0; m < all.length; m++) {
        var normT = normDocTitle(all[m].title);
        if (normT && (normT.indexOf(normQ) !== -1 || normQ.indexOf(normT) !== -1)) return all[m];
      }
    }
    return null;
  }

  function linkBookTitleRefs(node, currentId) {
    if (!node) return;
    if (node.nodeType === 3) {
      var val = node.nodeValue || '';
      var re = /《([^》\n]{2,40})》/g;
      if (!re.test(val)) return;
      re.lastIndex = 0;
      var frag = document.createDocumentFragment();
      var lastIdx = 0;
      var matchedAny = false;
      var m;
      while ((m = re.exec(val)) !== null) {
        if (m.index > lastIdx) frag.appendChild(document.createTextNode(val.slice(lastIdx, m.index)));
        var target = findKnowledgeArticle(m[1], currentId);
        if (target) {
          matchedAny = true;
          var link = document.createElement('a');
          link.href = '#/knowledge';
          link.setAttribute('data-kb-jump', String(target.id));
          link.textContent = m[0];
          (function (t) {
            link.addEventListener('click', function (ev) {
              ev.preventDefault();
              openKnowledgeSheet(t);
            });
          })(target);
          frag.appendChild(link);
        } else {
          frag.appendChild(document.createTextNode(m[0]));
        }
        lastIdx = m.index + m[0].length;
      }
      if (!matchedAny) return;
      if (lastIdx < val.length) frag.appendChild(document.createTextNode(val.slice(lastIdx)));
      if (node.parentNode) node.parentNode.replaceChild(frag, node);
      return;
    }
    if (node.nodeType === 1 && !/^(?:PRE|CODE|A|SCRIPT|STYLE)$/i.test(node.tagName)) {
      Array.prototype.slice.call(node.childNodes).forEach(function (child) {
        linkBookTitleRefs(child, currentId);
      });
    }
  }

  function openKnowledgeSheet(article, opts) {
    opts = opts || {};
    var html =
      '<div style="font-size:18px;font-weight:700;margin-bottom:6px">' + esc(article.title) + '</div>' +
      '<div class="sl-muted" style="font-size:12px;margin-bottom:14px">' + esc(article.category || '文档') + ' · 更新于 ' + fmtDate(article.updated_at, false) + '</div>' +
      '<div class="sl-prose">' + renderMarkdown(article.body || '') + '</div>' +
      // 从发工单弹窗点进来的：看完没解决可以直接回去接着填
      (opts.backToTicket ? '<div class="sl-tk-back"><div class="sl-muted" style="font-size:12.5px">按文档操作后还是不行？</div><button type="button" id="sl-tk-back" class="ios-btn ios-btn-tinted ios-btn-block">继续提交工单</button></div>' : '');
    openSheet('使用文档', html, function (root) {
      var back = root.querySelector('#sl-tk-back');
      if (back) back.addEventListener('click', openNewTicketSheet);
      var prose = root.querySelector('.sl-prose');
      linkBookTitleRefs(prose, article.id);
      root.querySelectorAll('[data-dead-doc-link]').forEach(function (a) {
        a.addEventListener('click', function (e) {
          e.preventDefault();
          var target = findKnowledgeArticle(a.textContent, article.id);
          if (target) {
            openKnowledgeSheet(target);
            return;
          }
          toast('请在文档列表中选择对应客户端教程');
          closeSheet();
        });
      });
    }, { wide: true });
  }

  /* -------------------- View Renderers -------------------- */
  var EYE_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  // 常见邮箱的网页版入口：发送验证码后给一个「打开邮箱」按钮，少一步找邮箱的麻烦
  var MAILBOX_LINKS = [
    { re: /^(gmail|googlemail)\.com$/, name: 'Gmail', url: 'https://mail.google.com/' },
    { re: /^(qq|foxmail|vip\.qq)\.com$/, name: 'QQ 邮箱', url: 'https://mail.qq.com/' },
    { re: /^163\.com$/, name: '163 邮箱', url: 'https://mail.163.com/' },
    { re: /^126\.com$/, name: '126 邮箱', url: 'https://mail.126.com/' },
    { re: /^yeah\.net$/, name: 'Yeah 邮箱', url: 'https://mail.yeah.net/' },
    { re: /^(outlook|hotmail|live|msn)\.(com|jp|cn)$/, name: 'Outlook', url: 'https://outlook.live.com/mail/' },
    { re: /^yahoo\.(com|co\.jp)$/, name: 'Yahoo 邮箱', url: 'https://mail.yahoo.com/' },
    { re: /^(icloud|me|mac)\.com$/, name: 'iCloud 邮件', url: 'https://www.icloud.com/mail/' },
    { re: /^sina\.(com|cn)$/, name: '新浪邮箱', url: 'https://mail.sina.com.cn/' },
    { re: /^139\.com$/, name: '139 邮箱', url: 'https://mail.10086.cn/' },
    { re: /^aliyun\.com$/, name: '阿里邮箱', url: 'https://mail.aliyun.com/' },
    { re: /^(proton\.me|protonmail\.com)$/, name: 'Proton Mail', url: 'https://mail.proton.me/' }
  ];
  function mailboxOf(email) {
    var domain = String(email).split('@')[1] || '';
    domain = domain.toLowerCase();
    for (var i = 0; i < MAILBOX_LINKS.length; i++) if (MAILBOX_LINKS[i].re.test(domain)) return MAILBOX_LINKS[i];
    return null;
  }
  function maskEmail(email) {
    var at = email.indexOf('@');
    if (at < 1) return email;
    var local = email.slice(0, at);
    var keep = local.length > 4 ? 3 : 1;
    return local.slice(0, keep) + '***' + email.slice(at);
  }
  function svgIcon(paths, size) {
    return '<svg viewBox="0 0 24 24" width="' + (size || 18) + '" height="' + (size || 18) + '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
  }
  var AUTH_ICONS = {
    moon: svgIcon('<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/>'),
    sun: svgIcon('<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>'),
    back: svgIcon('<path d="M15 18l-6-6 6-6"/>', 16),
    check: svgIcon('<path d="m5 12.5 4.5 4.5L19 7.5"/>', 14),
    mail: svgIcon('<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.5 7 8.5 6 8.5-6"/>', 30)
  };

  /* -------------------- 人机验证（发送邮箱验证码前） -------------------- */
  // 后台「系统配置 → 安全」开启人机验证后，发送邮箱验证码（注册 / 找回密码）前要先过验证；
  // 没开邮箱验证时改在注册提交时验证。只是页面里的一个组件，不影响支付回调等其它接口。
  // 首选 Cloudflare Turnstile（Managed 模式多数人自动通过，只有可疑时才需要点一下），
  // 也兼容 reCAPTCHA v2 / v3（走 recaptcha.net，大陆可访问）。令牌只能用一次，每次请求后都要重置。
  var captcha = { conf: null, el: null, id: null, token: '', waiters: [], failed: '' };
  var captchaScriptP = {};

  function captchaConf() {
    var cfg = state.guestConfig || {};
    if (!cfg.is_captcha) return null;
    var type = cfg.captcha_type || 'recaptcha';
    var key = type === 'turnstile' ? cfg.turnstile_site_key : (type === 'recaptcha-v3' ? cfg.recaptcha_v3_site_key : cfg.recaptcha_site_key);
    return key ? { type: type, key: key } : null;
  }

  function loadCaptchaScript(conf) {
    var id = conf.type === 'recaptcha-v3' ? 'v3:' + conf.key : conf.type;
    if (captchaScriptP[id]) return captchaScriptP[id];
    captchaScriptP[id] = new Promise(function (resolve, reject) {
      var cb = '__slCaptchaReady' + Object.keys(captchaScriptP).length;
      window[cb] = function () { resolve(); };
      var src = conf.type === 'turnstile'
        ? 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=' + cb
        : 'https://www.recaptcha.net/recaptcha/api.js?hl=zh-CN&onload=' + cb + '&render=' + (conf.type === 'recaptcha-v3' ? encodeURIComponent(conf.key) : 'explicit');
      var sc = document.createElement('script');
      sc.src = src; sc.async = true; sc.defer = true;
      sc.onerror = function () { delete captchaScriptP[id]; reject(new Error('人机验证加载失败，请检查网络后重试')); };
      document.head.appendChild(sc);
    });
    return captchaScriptP[id];
  }

  function captchaSettle(token, err) {
    var ws = captcha.waiters; captcha.waiters = [];
    ws.forEach(function (w) { if (token) w.resolve(token); else w.reject(err); });
  }

  function captchaStatus(text, isErr) {
    if (!captcha.el) return;
    var st = captcha.el.querySelector('.sl-captcha-status');
    if (st) { st.textContent = text || ''; st.classList.toggle('is-error', !!isErr); }
    captcha.el.classList.toggle('is-error', !!isErr);
  }

  // 拆掉上一个组件（页面重渲染、换步骤、切深浅色时都会重新挂载）
  function destroyCaptcha() {
    if (captcha.id != null && captcha.conf) {
      try {
        if (captcha.conf.type === 'turnstile' && window.turnstile) window.turnstile.remove(captcha.id);
      } catch (e) { /* 元素可能已不在页面上 */ }
    }
    captcha.id = null; captcha.el = null; captcha.token = ''; captcha.failed = '';
    captchaSettle('', new Error('人机验证已重置，请重试'));
  }

  function mountCaptcha(el) {
    destroyCaptcha();
    var conf = captchaConf();
    if (!el || !conf) return;
    captcha.conf = conf; captcha.el = el;
    el.hidden = false;
    if (conf.type === 'recaptcha-v3') { el.classList.add('is-invisible'); return; }
    var box = el.querySelector('.sl-captcha-box');
    captchaStatus('正在加载人机验证…');
    loadCaptchaScript(conf).then(function () {
      if (captcha.el !== el || !document.body.contains(el)) return;
      var dark = document.documentElement.getAttribute('data-sl-theme') === 'dark';
      var onToken = function (t) { captcha.token = t; captcha.failed = ''; el.classList.add('is-done'); captchaStatus(''); captchaSettle(t); };
      var onExpired = function () { captcha.token = ''; el.classList.remove('is-done'); };
      var onError = function () {
        captcha.token = ''; captcha.failed = '人机验证出错，请刷新页面重试';
        captchaStatus(captcha.failed, true);
        captchaSettle('', new Error(captcha.failed));
      };
      if (conf.type === 'turnstile') {
        captcha.id = window.turnstile.render(box, {
          sitekey: conf.key,
          theme: dark ? 'dark' : 'light',
          size: box.clientWidth >= 300 ? 'flexible' : 'compact',
          language: 'zh-cn',
          callback: onToken,
          'expired-callback': onExpired,
          'timeout-callback': onExpired,
          'error-callback': function () { onError(); return true; }
        });
      } else {
        captcha.id = window.grecaptcha.render(box, {
          sitekey: conf.key, theme: dark ? 'dark' : 'light',
          callback: onToken, 'expired-callback': onExpired, 'error-callback': onError
        });
      }
      el.classList.add('is-ready');
      captchaStatus('');
    }).catch(function (e) {
      if (captcha.el !== el) return;
      captcha.failed = e.message;
      captchaStatus(e.message, true);
      captchaSettle('', e);
    });
  }

  // 拿一次性令牌，返回要合并进请求体的字段；没开人机验证时返回空对象。
  // 组件还没出结果（加载中，或需要用户点一下）就等着，出结果后自动继续，按钮保持「请稍候」状态。
  function captchaPayload(action) {
    var conf = captcha.conf;
    if (!conf || !captcha.el) return Promise.resolve({});
    if (conf.type === 'recaptcha-v3') {
      return loadCaptchaScript(conf).then(function () {
        return new Promise(function (resolve, reject) {
          window.grecaptcha.ready(function () {
            window.grecaptcha.execute(conf.key, { action: action || 'submit' }).then(function (t) { resolve({ recaptcha_v3_token: t }); }, reject);
          });
        });
      });
    }
    var field = conf.type === 'turnstile' ? 'turnstile_token' : 'recaptcha_data';
    var wrap = function (t) { var o = {}; o[field] = t; return o; };
    if (captcha.token) return Promise.resolve(wrap(captcha.token));
    if (captcha.failed) return Promise.reject(new Error(captcha.failed));
    captchaStatus('请先完成上方的人机验证');
    return new Promise(function (resolve, reject) { captcha.waiters.push({ resolve: resolve, reject: reject }); }).then(wrap);
  }

  // 令牌用过一次就作废：请求结束后（不论成败）重置组件，下一次请求重新取
  function captchaReset() {
    if (!captcha.conf || captcha.id == null) { captcha.token = ''; return; }
    captcha.token = '';
    if (captcha.el) captcha.el.classList.remove('is-done');
    try {
      if (captcha.conf.type === 'turnstile') window.turnstile.reset(captcha.id);
      else if (captcha.conf.type === 'recaptcha') window.grecaptcha.reset(captcha.id);
    } catch (e) { /* 忽略 */ }
  }

  function captchaSlot(hidden) {
    return '<div id="sl-captcha" class="sl-captcha"' + (hidden ? ' hidden' : '') + '>' +
      '<div class="sl-captcha-box"></div><p class="sl-captcha-status" role="status" aria-live="polite"></p></div>';
  }

  // 注册 / 找回密码是分步流程：填邮箱 → 查收邮件填验证码 → 设置密码。登录只有一屏。
  // 流程状态放在内存里，切换深浅色等重渲染不会丢；换了页面（登录/注册/找回）就从第一步重新开始。
  var authFlow = { mode: '', step: 'email', email: '', code: '', invite: '', cooldownUntil: 0, codeError: '' };
  var authCooldownTimer = null;

  function registerFull() { var cfg = state.guestConfig || {}; return !!(cfg.capacity_enable && cfg.register_full); }

  function authSteps(mode) {
    var cfg = state.guestConfig || {};
    if (mode === 'login') return ['email'];
    if (mode === 'register' && registerFull()) return ['email'];
    if (mode === 'register' && !cfg.is_email_verify) return ['email', 'password'];
    return ['email', 'code', 'password'];
  }
  function authCooldownLeft() { return Math.max(0, Math.ceil((authFlow.cooldownUntil - Date.now()) / 1000)); }

  function authField(id, label, input, aside) {
    return '<div class="sl-af">' +
      '<div class="sl-af-head"><label for="' + id + '">' + label + '</label>' + (aside || '') + '</div>' + input +
    '</div>';
  }

  function renderAuthStep(mode, step) {
    var cfg = state.guestConfig || {};
    var isReset = mode === 'reset';
    var emailInput = '<input id="sl-auth-email" class="sl-af-input" type="email" required autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" placeholder="name@example.com" value="' + esc(authFlow.email) + '" />';
    var pwdInput = function (isNew) {
      return '<div class="sl-af-pwd"><input id="sl-auth-pwd" class="sl-af-input" type="password" required autocomplete="' + (isNew ? 'new-password' : 'current-password') + '"' + (isNew ? ' minlength="8"' : '') + ' placeholder="' + (isNew ? '至少 8 位' : '输入登录密码') + '" />' +
        '<button type="button" id="sl-pwd-eye" class="sl-pwd-eye" aria-label="显示密码" aria-pressed="false">' + EYE_ICON + '</button></div>';
    };

    if (mode === 'login') {
      return '<h1 class="sl-auth-title">欢迎回来</h1><p class="sl-auth-sub">登录后管理订阅、流量和账户</p>' +
        authField('sl-auth-email', '邮箱', emailInput) +
        authField('sl-auth-pwd', '密码', pwdInput(false), '<button type="button" class="sl-af-link" data-auth-nav="reset-password">忘记密码？</button>') +
        '<button type="submit" id="sl-auth-submit" class="sl-auth-submit">登录</button>';
    }

    // 用户规模满员：注册页直接说明，不让用户填完验证码才被拒
    if (mode === 'register' && registerFull()) {
      return '<div class="sl-auth-full-ic" aria-hidden="true">' + ICONS.people + '</div>' +
        '<h1 class="sl-auth-title">名额已满</h1>' +
        '<p class="sl-auth-sub">我们是小团队，只服务有限的付费用户。现在名额已满，新用户注册暂时关闭；有用户到期不再续费、空出名额时会重新开放。</p>' +
        '<p class="sl-auth-sub sl-auth-full-note">已经注册过的用户不受影响，登录后照常续费。</p>' +
        '<a class="sl-auth-submit sl-auth-submit-link" href="/#scale">查看用户规模</a>';
    }

    if (step === 'email') {
      var needCode = authSteps(mode).indexOf('code') >= 0;
      return '<h1 class="sl-auth-title">' + (isReset ? '找回密码' : '创建账号') + '</h1>' +
        '<p class="sl-auth-sub">' + (isReset ? '输入注册时用的邮箱，我们会发送验证码' : (needCode ? '先填写邮箱，我们会发送一个验证码' : '先填写你的邮箱')) + '</p>' +
        authField('sl-auth-email', '邮箱', emailInput) +
        (needCode && captchaConf() ? captchaSlot(false) : '') +
        '<button type="submit" id="sl-auth-submit" class="sl-auth-submit">' + (needCode ? '发送验证码' : '下一步') + '</button>';
    }

    if (step === 'code') {
      var box = mailboxOf(authFlow.email);
      var left = authCooldownLeft();
      var cells = '';
      for (var i = 0; i < 6; i++) {
        var ch = authFlow.code.charAt(i);
        cells += '<span class="sl-otp-cell' + (ch ? ' is-filled' : '') + (i === Math.min(authFlow.code.length, 5) ? ' is-cur' : '') + '">' + esc(ch) + '</span>';
      }
      return '<div class="sl-mail-badge">' + AUTH_ICONS.mail + '<i>' + AUTH_ICONS.check + '</i></div>' +
        '<h1 class="sl-auth-title">查收你的邮箱</h1>' +
        '<p class="sl-auth-sub">6 位验证码已发送至 <b>' + esc(authFlow.email) + '</b><span class="sl-auth-sub-line">5 分钟内有效，输入后自动进入下一步</span></p>' +
        '<div class="sl-otp' + (authFlow.codeError ? ' is-error' : '') + '">' +
          '<input id="sl-auth-code" class="sl-otp-input" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" aria-label="6 位邮箱验证码" value="' + esc(authFlow.code) + '" />' +
          '<div class="sl-otp-cells" aria-hidden="true">' + cells + '</div>' +
        '</div>' +
        (authFlow.codeError ? '<p class="sl-otp-err">' + esc(authFlow.codeError) + '</p>' : '') +
        (box ? '<a class="sl-open-mail" href="' + box.url + '" target="_blank" rel="noopener">打开 ' + esc(box.name) + ' ↗</a>' : '') +
        '<button type="submit" id="sl-auth-submit" class="sl-auth-submit"' + (authFlow.code.length === 6 ? '' : ' disabled') + '>下一步：' + (isReset ? '设置新密码' : '设置密码') + '</button>' +
        (captchaConf() ? captchaSlot(true) : '') +
        '<p class="sl-auth-hint">没收到？<button type="button" id="sl-resend" class="sl-af-link"' + (left ? ' disabled' : '') + '>' + (left ? left + ' 秒后可重新发送' : '重新发送') + '</button></p>' +
        '<p class="sl-auth-hint sl-auth-hint-sub">请检查垃圾邮件，或在邮箱里搜索「' + esc(siteTitle()) + '」</p>';
    }

    // step === 'password'
    var showInvite = mode === 'register';
    return '<h1 class="sl-auth-title">' + (isReset ? '设置新密码' : '设置密码') + '</h1>' +
      '<p class="sl-auth-sub">' + (isReset ? '为 <b>' + esc(authFlow.email) + '</b> 设置一个新密码' : '最后一步，设置登录密码就好') + '</p>' +
      authField('sl-auth-pwd', isReset ? '新密码' : '密码', pwdInput(true)) +
      (showInvite ? authField('sl-auth-invite', '邀请码' + (cfg.is_invite_force ? '' : '<span class="sl-af-opt">选填</span>'),
        '<input id="sl-auth-invite" class="sl-af-input" type="text" value="' + esc(authFlow.invite || localStorage.getItem(INVITE_KEY) || '') + '" placeholder="' + (cfg.is_invite_force ? '必填' : '有就填，没有可以留空') + '" />') : '') +
      (showInvite && authSteps(mode).indexOf('code') < 0 && captchaConf() ? captchaSlot(false) : '') +
      '<button type="submit" id="sl-auth-submit" class="sl-auth-submit">' + (isReset ? '重置密码' : '注册并登录') + '</button>';
  }

  function renderAuth(route) {
    var mode = route === 'register' ? 'register' : (route === 'reset-password' ? 'reset' : 'login');
    if (authFlow.mode !== mode) { authFlow.mode = mode; authFlow.step = 'email'; authFlow.code = ''; authFlow.codeError = ''; }
    var steps = authSteps(mode);
    if (steps.indexOf(authFlow.step) < 0) authFlow.step = 'email';
    var stepIdx = steps.indexOf(authFlow.step);
    var isDark = document.documentElement.getAttribute('data-sl-theme') === 'dark';

    var top;
    if (stepIdx > 0) {
      var prev = steps[stepIdx - 1];
      top = '<button type="button" class="sl-auth-back" data-auth-step="' + prev + '">' + AUTH_ICONS.back + (prev === 'email' ? '更换邮箱' : '上一步') + '</button>';
    } else if (mode === 'reset') {
      top = '<button type="button" class="sl-auth-back" data-auth-nav="login">' + AUTH_ICONS.back + '返回登录</button>';
    } else {
      top = '<div class="sl-auth-seg" role="tablist">' +
        '<button type="button" role="tab" data-auth-nav="login" aria-selected="' + (mode === 'login') + '" class="' + (mode === 'login' ? 'is-active' : '') + '">登录</button>' +
        '<button type="button" role="tab" data-auth-nav="register" aria-selected="' + (mode === 'register') + '" class="' + (mode === 'register' ? 'is-active' : '') + '">注册</button>' +
      '</div>';
    }
    var bar = '';
    if (steps.length > 1) {
      bar = '<div class="sl-auth-steps" aria-label="第 ' + (stepIdx + 1) + ' 步，共 ' + steps.length + ' 步">';
      for (var i = 0; i < steps.length; i++) bar += '<i class="' + (i <= stepIdx ? 'is-on' : '') + '"></i>';
      bar += '</div>';
    }

    return (
      '<div class="sl-auth">' +
        '<div class="sl-auth-bg" aria-hidden="true"><i></i><i></i><i></i><i></i></div>' +
        '<button type="button" id="sl-auth-theme" class="sl-auth-theme" aria-label="' + (isDark ? '切换到浅色模式' : '切换到深色模式') + '">' + (isDark ? AUTH_ICONS.sun : AUTH_ICONS.moon) + '</button>' +
        '<div class="sl-auth-card">' +
          '<div class="sl-auth-brand"><span class="sl-auth-logo">' + BRAND_MARK_SVG + '</span><span>' + esc(siteTitle()) + '</span></div>' +
          bar + top +
          (state.ssoNote ? '<p class="sl-sso-note is-warn" role="alert">' + esc(state.ssoNote) + '</p>'
            : (false && mode !== 'reset' ? '<p class="sl-sso-note">' + (mode === 'login' ? '登录' : '注册') + '后会自动进入星屿AI</p>' : '')) +
          '<form id="sl-auth-form" class="sl-auth-form sl-auth-step-' + authFlow.step + '" data-step="' + authFlow.step + '">' +
            renderAuthStep(mode, authFlow.step) +
          '</form>' +
          (mode === 'login' ? '<p class="sl-auth-foot">还没有账号？<button type="button" data-auth-nav="register">免费注册</button></p>'
            : (mode === 'register' && stepIdx === 0 ? '<p class="sl-auth-foot">已有账号？<button type="button" data-auth-nav="login">直接登录</button></p>' : '')) +
        '</div>' +
      '</div>'
    );
  }

  /* -------------------- 流量柱状图（单序列，强调色） -------------------- */
  function dayKey(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }

  // 流量预估（后端按最近两周用量算，见 TrafficForecastService）：level 为 short 表示撑不到流量重置或到期
  function trafficForecast() {
    var f = (state.sub || {}).traffic_forecast;
    return planState() === 'ok' && f && f.level ? f : null;
  }

  // 当前套餐有加油包可买：随时能买，入口一直显示
  function canBuyPack(s) { return !!(s && s.traffic_pack && s.traffic_pack.can_buy); }

  // 后台关掉加油包后，左侧菜单和「我的」里的入口一起隐藏
  function packOpen() { return ((state.sub || {}).traffic_pack || {}).enabled !== false; }

  // 预计用完的日子：今天 / 明天 / 1 月 5 日
  function forecastDay(ts) {
    var d = new Date(Number(ts) * 1000);
    var day = new Date(d.getTime()); day.setHours(0, 0, 0, 0);
    var today = new Date(); today.setHours(0, 0, 0, 0);
    var diff = Math.round((day.getTime() - today.getTime()) / 86400000);
    return diff <= 0 ? '今天' : diff === 1 ? '明天' : (d.getMonth() + 1) + ' 月 ' + d.getDate() + ' 日';
  }

  // 「流量预计 1 月 5 日用完，比流量重置早 8 天」
  function forecastShortText(f) {
    var early = f.end_at ? Math.max(1, Math.round((Number(f.end_at) - Number(f.run_out_at)) / 86400)) : 0;
    return '流量预计' + (/^\d/.test(forecastDay(f.run_out_at)) ? ' ' : '') + forecastDay(f.run_out_at) + '用完' + (early ? '，比' + (f.end_type === 'expire' ? '套餐到期' : '流量重置') + '早 ' + early + ' 天' : '');
  }

  function trafficForecastHtml() {
    var f = trafficForecast();
    if (!f || !f.daily || f.level === 'out') return '';
    var s = state.sub || {};
    var avgText = '按近期日均 ' + esc(gb(f.daily).replace(/\.0+ /, ' '));
    if (f.level !== 'short') {
      return '<div class="sl-forecast">' + ICONS.check + '<span>' + avgText + '，' + (f.end_at ? '本期流量够用' : '约 ' + forecastDay(f.run_out_at) + '用完') + '</span></div>';
    }
    // 有加油包时上方提醒条已经带了购买按钮，这里只补充差多少
    if (canBuyPack(s)) {
      return '<div class="sl-forecast is-short">' + ICONS.alert + '<span>' + avgText + (Number(f.shortfall) > 0 ? '，本期还差约 <b>' + Math.ceil(f.shortfall / 1073741824) + ' GB</b>' : '，流量快不够用了') + '</span></div>';
    }
    var hasReset = !!(s.plan && s.plan.reset_price != null && s.plan.reset_price !== '');
    var btn = hasReset
      ? '<button type="button" class="sl-forecast-btn" data-nav="plan" data-param="' + esc(s.plan_id) + '" data-checkout-period="reset_price">买重置包</button>'
      : '<button type="button" class="sl-forecast-btn" data-nav="plan">' + (subCanRenew(s) ? '升级套餐' : '看看套餐') + '</button>';
    return '<div class="sl-forecast is-short">' + ICONS.alert + '<span>' + avgText + '，' + forecastShortText(f) + '</span>' + btn + '</div>';
  }

  // 把流量记录按天汇总（同一天可能有多条不同倍率的记录），返回 [{ key, date, u, d, total }]。
  // 接口只返回本月数据，所以起点不早于本月 1 日；days 为空时取本月 1 日到今天
  function trafficByDay(logs, days) {
    var today = new Date(); today.setHours(0, 0, 0, 0);
    var monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
    var start = days ? new Date(today.getTime() - (days - 1) * 86400000) : monthStart;
    if (start < monthStart) start = monthStart;
    var map = {};
    (logs || []).forEach(function (l) {
      var ts = Number(l.record_at); if (!ts) return;
      var k = dayKey(new Date(ts > 1e12 ? ts : ts * 1000));
      var row = map[k] || (map[k] = { u: 0, d: 0 });
      row.u += Number(l.u) || 0; row.d += Number(l.d) || 0;
    });
    var out = [];
    for (var t = new Date(start); t <= today; t = new Date(t.getFullYear(), t.getMonth(), t.getDate() + 1)) {
      var key = dayKey(t); var r = map[key] || { u: 0, d: 0 };
      out.push({ key: key, date: new Date(t), u: r.u, d: r.d, total: r.u + r.d });
    }
    return out;
  }

  // 柱状图：柱顶圆角、柱间留缝，悬停/聚焦显示当天数值；只标注最高那天，其余靠悬停提示
  function trafficBarsHtml(rows, height, labelEvery) {
    if (!rows.length) return '';
    var max = 0, maxIdx = -1;
    rows.forEach(function (r, i) { if (r.total > max) { max = r.total; maxIdx = i; } });
    var todayKey = dayKey(new Date());
    return '<div class="sl-bars" style="height:' + height + 'px" role="list" aria-label="每日流量">' +
      rows.map(function (r, i) {
        // 按百分比画在柱区里，最高那根占 82%，上方留出峰值标注的位置
        var pctH = max > 0 ? (r.total > 0 ? Math.max(3, r.total / max * 82) : 0) : 0;
        var label = (r.date.getMonth() + 1) + '/' + r.date.getDate();
        var tip = label + ' · ' + gb(r.total) + '（↑' + gb(r.u) + ' ↓' + gb(r.d) + '）';
        var showLabel = !labelEvery || i === rows.length - 1 || i % labelEvery === 0;
        return '<div class="sl-bar' + (r.key === todayKey ? ' is-today' : '') + '" role="listitem" tabindex="0" data-tip="' + esc(tip) + '" aria-label="' + esc(tip) + '">' +
          '<div class="sl-bar-track">' +
            (i === maxIdx && max > 0 ? '<span class="sl-bar-peak sl-tabular" style="bottom:calc(' + pctH.toFixed(1) + '% + 2px)">' + esc(gb(r.total)) + '</span>' : '') +
            '<i style="height:' + pctH.toFixed(1) + '%"></i>' +
          '</div>' +
          '<span class="sl-bar-x' + (showLabel ? '' : ' is-hidden') + '">' + (r.key === todayKey ? '今天' : label) + '</span>' +
        '</div>';
      }).join('') +
    '</div>';
  }

  function renderDashboard() {
    var s = state.sub || {};
    var used = (Number(s.u) || 0) + (Number(s.d) || 0);
    var total = Number(s.transfer_enable) || 0;
    var pct = total > 0 ? Math.min(100, (used / total) * 100) : 0;
    var remain = Math.max(0, total - used);

    var expiryText = '暂未开通订阅';
    var daysLeft = null;
    if (s.plan_id && s.plan) {
      if (!s.expired_at) expiryText = '长期有效';
      else {
        var ms = Number(s.expired_at) * 1000;
        daysLeft = Math.ceil((ms - Date.now()) / 86400000);
        expiryText = ms > Date.now() ? ('于 ' + fmtDate(s.expired_at) + ' 到期 · 剩余 ' + daysLeft + ' 天') : ('已于 ' + fmtDate(s.expired_at) + ' 到期');
      }
      if (s.reset_day != null && s.reset_day !== '' && planState() !== 'expired') expiryText += ' · ' + s.reset_day + ' 天后重置流量';
    }

    // 订阅状态：未订阅 / 已过期 / 流量已用尽 / 生效中。过期优先于流量用尽（续费会一并恢复流量）
    var pst = planState();
    var exhausted = pst === 'ok' && total > 0 && used >= total;
    var subStatus = pst === 'none' ? 'none' : (pst === 'expired' ? 'expired' : (exhausted ? 'exhausted' : 'ok'));
    var STATUS_BADGE = {
      none: ['未订阅', 'rgba(255,255,255,.2)'],
      ok: ['生效中', 'rgba(255,255,255,.2)'],
      expired: ['已过期', 'rgba(255,59,48,.85)'],
      exhausted: ['流量已用尽', 'rgba(255,149,0,.9)']
    };
    var canRenew = subCanRenew(s);
    var hasReset = !!(s.plan && s.plan.reset_price != null && s.plan.reset_price !== '');
    var hasPack = canBuyPack(s);
    var packLeft = Number(s.traffic_pack && s.traffic_pack.remaining) || 0;
    var renewBtn = canRenew
      ? '<button type="button" class="ios-btn ios-btn-sm" style="background:#fff;color:var(--ios-accent)" data-nav="plan" data-param="' + esc(s.plan_id) + '">' + (subStatus === 'expired' ? '立即续费' : '续费订阅') + '</button>'
      : '<button type="button" class="ios-btn ios-btn-sm" style="background:#fff;color:var(--ios-accent)" data-nav="plan">' + (subStatus === 'expired' ? '重新选购' : '升级套餐') + '</button>';

    // 预警条：已过期 / 流量用尽 / 7 天内到期 / 预计撑不到重置 / 流量用到 90% 时显示在订阅卡上方
    var fc = trafficForecast();
    var packShort = hasPack && !!fc && fc.level === 'short';
    var alertHtml = '';
    var alertText = '';
    var alertBtn = '';
    if (subStatus === 'expired') {
      alertText = '订阅已过期，节点已暂停使用，续费后立即恢复';
      alertBtn = canRenew ? '立即续费' : '重新选购';
    } else if (subStatus === 'exhausted') {
      alertText = '本期流量已用尽' + (s.reset_day ? '，' + s.reset_day + ' 天后自动重置' : '') + (hasPack ? '，买个加油包马上恢复使用' : hasReset ? '，也可以购买流量重置包立即恢复' : '');
      alertBtn = hasPack ? '买加油包' : hasReset ? '购买重置包' : (canRenew ? '续费 / 升级' : '升级套餐');
    } else if (subStatus === 'ok' && daysLeft != null && daysLeft <= 7) {
      alertText = '订阅将在 ' + (daysLeft <= 1 ? '1 天内' : daysLeft + ' 天后') + '到期，续费后时长顺延，不影响使用';
      alertBtn = canRenew ? '去续费' : '升级套餐';
    } else if (subStatus === 'ok' && pct >= 90 && !packShort) {
      alertText = '本期流量已用 ' + Math.floor(pct) + '%，仅剩 ' + gb(remain);
      alertBtn = hasPack ? '买加油包' : hasReset ? '购买重置包' : '';
    }
    if (alertText) {
      alertHtml =
        '<div class="sl-sub-alert ' + (subStatus === 'expired' ? 'is-danger' : 'is-warn') + '" role="status">' +
          '<span class="sl-sub-alert-icon" aria-hidden="true">' + ICONS.alert + '</span>' +
          '<span class="sl-sub-alert-text">' + esc(alertText) + '</span>' +
          (alertBtn === '买加油包' ? '<button type="button" class="ios-btn ios-btn-sm sl-sub-alert-btn" data-traffic-pack>买加油包</button>' :
            alertBtn ? '<button type="button" class="ios-btn ios-btn-sm sl-sub-alert-btn" data-nav="plan"' + ((canRenew || hasReset) ? ' data-param="' + esc(s.plan_id) + '"' : '') + (alertBtn === '购买重置包' ? ' data-checkout-period="reset_price"' : '') + '>' + esc(alertBtn) + '</button>' : '') +
        '</div>';
    }

    // 预计撑不到流量重置或到期：提醒条一直在，直到加了流量或用量降下来；可以和「快到期」同时出现
    if (packShort && subStatus === 'ok') {
      alertHtml +=
        '<div class="sl-sub-alert is-warn" role="status" id="sl-pack-remind">' +
          '<span class="sl-sub-alert-icon" aria-hidden="true">' + ICONS.alert + '</span>' +
          '<span class="sl-sub-alert-text"><b>' + esc(forecastShortText(fc)) + '</b>' + (fc.pack_gb ? '<small>按近期用量估算，建议加 ' + esc(fc.pack_gb) + ' GB</small>' : '') + '</span>' +
          '<button type="button" class="ios-btn ios-btn-sm sl-sub-alert-btn" data-traffic-pack>买加油包</button>' +
        '</div>';
    }

    // 网速提示：只有被降速的用户才有，措辞由后台设置（不写「限速」）
    var speedHtml = '';
    if (pst !== 'none' && subStatus !== 'expired' && subStatus !== 'exhausted' && state.speedNotice && state.speedNotice.message) {
      speedHtml =
        '<div class="sl-sub-alert is-info" role="status" id="sl-speed-notice">' +
          '<span class="sl-sub-alert-icon" aria-hidden="true">' + ICONS.gauge + '</span>' +
          '<span class="sl-sub-alert-text">' + esc(state.speedNotice.message) + '</span>' +
        '</div>';
    }

    // 订阅多处同时使用的提示：提醒/限速时引导重置链接，已被重置时引导重新导入
    var shareHtml = '';
    if (pst !== 'none' && subStatus !== 'expired' && state.shareNotice && state.shareNotice.message) {
      var wasReset = state.shareNotice.action === 'reset';
      shareHtml =
        '<div class="sl-sub-alert is-warn" role="status" id="sl-share-notice">' +
          '<span class="sl-sub-alert-icon" aria-hidden="true">' + ICONS.alert + '</span>' +
          '<span class="sl-sub-alert-text">' + esc(state.shareNotice.message) + '</span>' +
          (wasReset ? '' : '<button type="button" class="ios-btn ios-btn-sm sl-sub-alert-btn" data-nav="profile">去重置</button>') +
        '</div>';
    }

    var inviteStat = (state.invite && Array.isArray(state.invite.stat)) ? state.invite.stat : null;
    var notices = Array.isArray(state.notices) ? state.notices : [];
    var dashNodes = dashboardNodes();
    var servers = dashNodes.list;

    // 首页公告条：一行高的紧凑横幅，多条公告时标题上下滚动（5s），点标题看这条详情，点「全部」进公告中心
    var noticeHtml = '';
    if (notices.length) {
      var tickList = notices.slice(0, 5);
      var tickIdx = state.noticeTickerIdx < tickList.length ? state.noticeTickerIdx : 0;
      state.noticeTickerIdx = tickIdx;
      var readKeys = readNoticeKeys();
      var unreadCount = unreadNoticeCount();
      noticeHtml =
        '<div class="ios-card sl-notice-bar' + (unreadCount ? ' has-unread' : '') + '" id="sl-notice-bar">' +
          '<button type="button" class="sl-notice-bar-main" data-action="open-notice" aria-label="查看公告详情">' +
            '<span class="sl-notice-bar-icon" aria-hidden="true">' + ICONS.megaphone + '<i></i></span>' +
            '<span class="sl-notice-ticker" id="sl-notice-ticker" aria-live="polite">' +
              tickList.map(function (n, i) {
                return '<span class="sl-notice-tick' + (readKeys.indexOf(noticeKey(n)) === -1 ? ' is-unread' : '') + (i === tickIdx ? ' is-active' : '') + '" data-notice-key="' + esc(noticeKey(n)) + '" data-index="' + i + '"' + (i === tickIdx ? '' : ' aria-hidden="true"') + '>' +
                  '<span class="sl-notice-tick-title">' + noticeTagsHtml(n) + '<b>' + esc(n.title) + '</b></span>' +
                  '<span class="sl-notice-tick-sub"><span class="sl-notice-tick-time">' + esc(noticeTime(n)) + '</span>' + esc(noticeSummary(n.content)) + '</span>' +
                '</span>';
              }).join('') +
            '</span>' +
          '</button>' +
          '<button type="button" class="sl-notice-bar-all" data-action="open-notice-list">' +
            '<span class="sl-notice-bar-unread" data-notice-unread-count' + (unreadCount ? '' : ' hidden') + '>' + (unreadCount ? unreadCount + ' 条未读' : '') + '</span>' +
            '<span>' + (Math.max(state.noticeTotal, notices.length) > 1 ? '全部 ' + Math.max(state.noticeTotal, notices.length) : '详情') + ' ›</span>' +
          '</button>' +
        '</div>';
    }

    var activityHtml = renderHomeApi() + renderHomeCampaign() + renderHomeTgPromo() + renderHomeActivities();
    if (pst === 'none') return renderOnboarding(noticeHtml + activityHtml);

    return (
      '<div class="sl-stack-col">' +
        noticeHtml +
        alertHtml +
        shareHtml +
        speedHtml +
        activityHtml +

        '<div class="sl-bento">' +
          // Subscription Pass Card
          '<div class="ios-wallet">' +
            '<svg class="sl-wallet-pattern" viewBox="0 0 500 240" preserveAspectRatio="none" aria-hidden="true">' +
              '<circle cx="420" cy="40" r="140" fill="none" stroke="currentColor" stroke-width="0.9" opacity="0.22"/>' +
              '<circle cx="420" cy="40" r="92" fill="none" stroke="currentColor" stroke-width="0.7" opacity="0.14"/>' +
              '<path d="M-20 198 Q 160 112, 320 166 T 520 96" fill="none" stroke="currentColor" stroke-width="1.1" opacity="0.2"/>' +
            '</svg>' +
            '<div class="ios-wallet-inner">' +
              '<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;opacity:.85">' +
                '<span>我的订阅</span>' +
                '<span style="padding:3px 10px;border-radius:9999px;background:' + STATUS_BADGE[subStatus][1] + '">' + STATUS_BADGE[subStatus][0] + '</span>' +
              '</div>' +
              '<div style="font-size:23px;font-weight:700;margin-top:8px">' + esc((s.plan && s.plan.name) || '暂无订阅套餐') + '</div>' +
              '<div style="font-size:12.5px;opacity:.84;margin-top:4px">' + esc(expiryText) + '</div>' +
              (s.plan ?
                '<div class="ios-wallet-bar"><i style="width:' + pct.toFixed(1) + '%"></i></div>' +
                '<div class="sl-tabular" style="display:flex;justify-content:space-between;font-size:12px;opacity:.9;margin-top:8px">' +
                  '<span>已用 ' + gb(used) + '（剩余 ' + gb(remain) + '）</span>' +
                  '<span>总计 ' + gb(total) + '</span>' +
                '</div>' +
                (packLeft > 0 ? '<div class="sl-tabular" style="font-size:12px;opacity:.9;margin-top:4px">含加油包剩余 ' + gb(packLeft) + '，用完为止</div>' : '') : '') +
              trafficForecastHtml() +
              '<div class="sl-wallet-btns' + (hasPack && subStatus !== 'expired' ? ' is-four' : '') + '" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px">' +
                (subStatus === 'none'
                  ? '<button type="button" class="ios-btn ios-btn-sm" style="background:#fff;color:var(--ios-accent)" data-nav="plan">选购套餐</button>'
                  : renewBtn +
                    (hasPack ? '<button type="button" class="ios-btn ios-btn-sm" style="background:rgba(255,255,255,.2);color:#fff" data-traffic-pack>买加油包</button>' : '') +
                    // 过期后订阅链接拉不到节点，复制/导入没意义，只留续费
                    (subStatus === 'expired' ? '' :
                      '<button type="button" class="ios-btn ios-btn-sm" style="background:rgba(255,255,255,.2);color:#fff" data-action="copy-sub">复制链接</button>' +
                      '<button type="button" class="ios-btn ios-btn-sm" style="background:rgba(255,255,255,.2);color:#fff" data-action="open-sub-sheet">一键导入</button>')) +
              '</div>' +
            '</div>' +
          '</div>' +

          // Traffic Breakdown
          '<div class="ios-card ios-card-pad" style="display:flex;flex-direction:column;justify-content:space-between">' +
            '<div style="display:flex;justify-content:space-between;align-items:center">' +
              '<strong style="font-size:15px">每日流量</strong>' +
              '<a href="#/traffic" class="sl-accent" style="font-size:12.5px;text-decoration:none">明细 ›</a>' +
            '</div>' +
            // 订阅卡已经有已用/剩余/总量，这里改为近 7 天每日用量，避免重复
            (function () {
              var week = trafficByDay(state.trafficLogs, 7);
              var weekTotal = week.reduce(function (a, r) { return a + r.total; }, 0);
              return '<div class="sl-muted" style="font-size:12px;margin-top:10px">近 ' + week.length + ' 天 · 共 <strong class="sl-tabular" style="color:var(--ios-text)">' + gb(weekTotal) + '</strong></div>' +
                (weekTotal > 0 ? '<div style="margin:12px 0 10px">' + trafficBarsHtml(week, 92) + '</div>'
                  : '<div class="sl-muted" style="font-size:12.5px;padding:26px 0;text-align:center">近几天还没有流量记录</div>');
            })() +
            '<div class="sl-muted sl-tabular" style="font-size:12px;display:flex;justify-content:space-between;gap:8px;padding:8px 12px;border-radius:12px;background:var(--ios-fill-2)"><span>本期 ↑ ' + gb(s.u) + '</span><span>↓ ' + gb(s.d) + '</span></div>' +
          '</div>' +

          // 邀请卡：邀请码 / 9 折码点一下复制，分享按钮与邀请页一致
          '<div class="ios-card sl-dinv">' +
            '<div style="display:flex;justify-content:space-between;align-items:center">' +
              '<strong style="font-size:15px">邀请好友</strong>' +
              '<a href="#/invite" class="sl-accent" style="font-size:12.5px;text-decoration:none">管理 ›</a>' +
            '</div>' +
            (function () {
              var inv = state.invite || {};
              var st = Array.isArray(inv.stat) ? inv.stat : null;
              var code = Array.isArray(inv.codes) && inv.codes.length ? inv.codes[0].code : '';
              var coupon = inv.coupon && inv.coupon.code ? inv.coupon : null;
              if (!st) return '<div class="sl-muted" style="font-size:13px;padding:20px 0">邀请数据暂不可用</div>';
              var rule = inviteRuleInfo();
              return '<div class="sl-dinv-line">' + (coupon ? '好友 9 折，' : '') + '你拿 ' + esc(rule.rate) + '% 返佣 + ' + esc(rule.rewardWord) + '</div>' +
                (code
                  ? '<div class="sl-dinv-chips">' +
                      '<button type="button" class="sl-dinv-chip" data-copy="' + esc(inviteLink(code)) + '" data-copy-msg="邀请链接已复制"><span>邀请码</span><b class="sl-tabular">' + esc(code) + '</b>' + ICONS.copy + '</button>' +
                      (coupon ? '<button type="button" class="sl-dinv-chip" data-copy="' + esc(coupon.code) + '" data-copy-msg="9 折码已复制"><span>9 折码</span><b class="sl-tabular">' + esc(coupon.code) + '</b>' + ICONS.copy + '</button>' : '') +
                    '</div>' +
                    '<button type="button" id="sl-inv-share" class="ios-btn ios-btn-tinted ios-btn-block sl-dinv-share">' + ICONS.share + '分享邀请链接</button>'
                  : '<button type="button" data-nav="invite" class="ios-btn ios-btn-tinted ios-btn-block sl-dinv-share">生成我的邀请链接</button>') +
                '<div class="sl-dinv-stats sl-tabular"><span>已邀请 <b>' + esc(st[0]) + '</b> 人</span><span>可用佣金 <b>' + money(st[4]) + '</b></span></div>';
            })() +
          '</div>' +
        '</div>' +

        '<div class="sl-grid-2">' +
          '<div>' +
            '<div class="ios-section-title">快捷操作</div>' +
            '<div class="ios-group">' +
              (planState() === 'ok'
                ? '<div class="ios-row ios-row-clickable" data-action="open-sub-sheet">' +
                  '<div class="ios-badge-icon" style="background:var(--ios-accent)">' + ICONS.qr + '</div>' +
                  '<div style="flex:1"><div style="font-size:14px;font-weight:600">一键导入 / 二维码订阅</div><div class="sl-muted" style="font-size:12px">Shadowrocket / Clash / Surge / Loon</div></div>' +
                  '<span class="sl-faint">›</span>' +
                '</div>' +
                '<div class="ios-row ios-row-clickable" data-action="export-yaml">' +
                  '<div class="ios-badge-icon" style="background:var(--ios-teal)">' + ICONS.download + '</div>' +
                  '<div style="flex:1"><div style="font-size:14px;font-weight:600">导出配置文件 (星屿.yaml)</div><div class="sl-muted" style="font-size:12px">Clash Meta 标准 YAML 直接下载</div></div>' +
                  '<span class="sl-faint">›</span>' +
                '</div>'
                : '<div class="ios-row ios-row-clickable" data-nav="plan">' +
                  '<div class="ios-badge-icon" style="background:var(--ios-accent)">' + ICONS.cart + '</div>' +
                  '<div style="flex:1"><div style="font-size:14px;font-weight:600">选购套餐，开始使用</div><div class="sl-muted" style="font-size:12px">订阅后可一键导入与导出配置</div></div>' +
                  '<span class="sl-faint">›</span>' +
                '</div>') +
              '<div class="ios-row ios-row-clickable" data-nav="knowledge">' +
                '<div class="ios-badge-icon" style="background:var(--ios-green)">' + ICONS.book + '</div>' +
                '<div style="flex:1"><div style="font-size:14px;font-weight:600">客户端配置教程</div><div class="sl-muted" style="font-size:12px">手把手图文使用指南</div></div>' +
                '<span class="sl-faint">›</span>' +
              '</div>' +
              '<div class="ios-row ios-row-clickable" data-nav="ticket">' +
                '<div class="ios-badge-icon" style="background:var(--ios-indigo)">' + ICONS.chat + '</div>' +
                '<div style="flex:1"><div style="font-size:14px;font-weight:600">工单支持 / 定制三网优化</div><div class="sl-muted" style="font-size:12px">需要更稳定线路可提交工单定制</div></div>' +
                '<span class="sl-faint">›</span>' +
              '</div>' +
            '</div>' +
          '</div>' +

          '<div>' +
            '<div style="display:flex;justify-content:space-between;align-items:center">' +
              '<div class="ios-section-title">' + (dashNodes.hasFav ? '收藏节点' : '常用节点状态') + '</div>' +
              '<a href="#/node" class="sl-accent" style="font-size:12px;padding:0 10px 7px;text-decoration:none">全部 ›</a>' +
            '</div>' +
            '<div class="ios-group">' +
              (servers.length ? servers.map(function (srv) {
                return '<div class="ios-row">' +
                  '<span style="font-size:20px">' + flagOf(srv.name) + '</span>' +
                  '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + (isNodeFav(srv.id) ? '<span class="sl-node-fav-mark">' + ICONS.star + '</span>' : '') + esc(nodeDisplayName(srv.name)) + '</div>' +
                  '<div class="sl-muted" style="font-size:12px">' + (srv.is_online ? esc(String(srv.type || '').toUpperCase()) + ' · ' + esc(srv.rate || '1.0') + 'x 倍率' : esc(lastSeenText(srv.last_check_at))) + '</div></div>' +
                  '<span class="ios-pill ' + (srv.is_online ? 'ios-pill-green' : 'ios-pill-red') + '">' + (srv.is_online ? '● 在线' : '● 离线') + '</span>' +
                '</div>';
              }).join('') : '<div class="ios-row no-inset"><span class="sl-muted" style="font-size:13px">开通订阅后即可查看可用节点列表</span></div>') +
            '</div>' +
          '</div>' +
        '</div>' +

        '<div>' +
          '<div class="ios-section-title">客户端下载' + (PLATFORM_NAME[userPlatform()] ? ' · 已为你的 ' + PLATFORM_NAME[userPlatform()] + ' 推荐' : '') + '</div>' +
          '<div class="sl-grid-4">' +
            sortedClients().map(function (c) { return clientCard(c.name, c.sub, c.url, c.emoji, c.grad, c.recommended, c.dl, c.dlOs); }).join('') +
          '</div>' +
        '</div>' +
      '</div>'
    );
  }

  // 新用户（从未开通订阅）首页：三步上手引导，替代空的订阅卡/流量图/邀请卡
  function renderOnboarding(noticeHtml) {
    var pend = pendingOrderList();
    var plans = Array.isArray(state.plans) ? state.plans.filter(function (p) { return !planSoldOut(p); }) : [];
    var reco = plans.find(function (p) { return Array.isArray(p.tags) && p.tags.indexOf('推荐') !== -1; }) || plans[0];
    var client = sortedClients()[0];
    var pf = userPlatform();
    var recoHtml = '';
    if (reco) {
      var k = PLAN_TAB_PERIODS.find(function (x) { return hasPrice(reco, x); });
      var unit = k === 'month_price' ? '/ 月' : (k === 'onetime_price' ? '/ 一次性' : '/ ' + periodLabel(k).replace('付', ''));
      var feat = planFeatureLines(reco.content)[0] || '';
      recoHtml = '<div><div class="ios-section-title">' + (plans.length > 1 ? '大家都在用' : '可选套餐') + '</div>' +
        '<button type="button" class="ios-card sl-onb-reco" data-buy-plan="' + esc(reco.id) + '">' +
          '<span class="sl-onb-reco-ic" aria-hidden="true">' + ICONS.sparkle + '</span>' +
          '<span class="sl-onb-reco-t"><b>' + esc(reco.name) + '</b><span>' + esc([planTraffic(reco).replace(/&[^;]+;/g, ''), feat].filter(Boolean).join(' · ')) + '</span></span>' +
          '<span class="sl-onb-reco-p sl-tabular"><b>' + (k ? money(reco[k]) : '') + '</b><span>' + esc(unit) + '</span></span>' +
        '</button></div>';
    }
    return (
      '<div class="sl-stack-col sl-onb">' +
        noticeHtml +
        '<div class="sl-onb-hero">' +
          '<h2>欢迎来到' + esc(siteTitle()) + '</h2>' +
          '<p>' + (pend.length ? '还差一步：完成支付就能开始使用' : '3 步就能开始使用，大约 3 分钟') + '</p>' +
          '<div class="sl-onb-prog" aria-hidden="true"><i class="is-on"></i><i></i><i></i></div>' +
        '</div>' +
        '<ol class="ios-card sl-onb-steps">' +
          '<li class="is-cur"><span class="sl-onb-num">1</span><div class="sl-onb-b">' +
            (pend.length
              ? '<b>完成支付</b><div>你有 1 笔待支付订单：' + esc((pend[0].plan && pend[0].plan.name) || '订阅订单') + ' · ' + money(pend[0].total_amount) + '</div>' +
                '<div class="sl-onb-act"><button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-order="' + esc(pend[0].trade_no) + '">去支付</button><button type="button" class="ios-btn ios-btn-gray ios-btn-sm" data-nav="plan">换个套餐</button></div>'
              : '<b>选一个套餐</b><div>付款后自动开通，下单时可以填优惠码。</div>' +
                '<div class="sl-onb-act"><button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-nav="plan">去选套餐</button>' +
                (plans.length > 1 ? '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" id="sl-onb-compare">对比套餐</button>' : '') + '</div>') +
          '</div></li>' +
          '<li><span class="sl-onb-num">2</span><div class="sl-onb-b"><b>安装客户端</b><div>' +
            (pf && client.recommended ? '已为你的 ' + esc(PLATFORM_NAME[pf]) + ' 推荐 ' + esc(client.name) + '，可以先装好' : '先装好客户端，推荐 ' + esc(client.name)) + '</div>' +
            '<div class="sl-onb-act"><a class="ios-btn ios-btn-gray ios-btn-sm" href="' + esc(client.url) + '" target="_blank" rel="noopener">下载 ' + esc(client.name) + '</a></div>' +
          '</div></li>' +
          '<li class="is-dim"><span class="sl-onb-num">3</span><div class="sl-onb-b"><b>一键导入订阅</b><div>开通后在首页点「一键导入」，也可以扫码</div></div></li>' +
        '</ol>' +
        recoHtml +
        '<div><div class="ios-section-title">遇到问题</div><div class="ios-group">' +
          '<div class="ios-row ios-row-clickable" data-nav="knowledge"><div class="ios-badge-icon" style="background:var(--ios-green)">' + ICONS.book + '</div><span style="flex:1;font-size:14.5px;font-weight:500">新手教程</span><span class="sl-faint">›</span></div>' +
          '<div class="ios-row ios-row-clickable" data-nav="ticket"><div class="ios-badge-icon" style="background:var(--ios-indigo)">' + ICONS.chat + '</div><span style="flex:1;font-size:14.5px;font-weight:500">联系客服 / 提交工单</span><span class="sl-faint">›</span></div>' +
        '</div></div>' +
      '</div>'
    );
  }

  // 用户当前系统：ios / android / windows / mac / linux / ''（识别不出）
  function userPlatform() {
    var ua = navigator.userAgent || '';
    if (/iPhone|iPad|iPod/i.test(ua) || (/Macintosh/i.test(ua) && navigator.maxTouchPoints > 1)) return 'ios';
    if (/Android/i.test(ua)) return 'android';
    if (/Windows/i.test(ua)) return 'windows';
    if (/Macintosh|Mac OS X/i.test(ua)) return 'mac';
    if (/Linux|X11/i.test(ua)) return 'linux';
    return '';
  }
  var PLATFORM_NAME = { ios: 'iPhone / iPad', android: 'Android', windows: 'Windows', mac: 'Mac', linux: 'Linux' };
  var CLIENTS = [
    { name: 'Shadowrocket', sub: 'iOS / iPadOS', url: 'https://apps.apple.com/us/app/shadowrocket/id932747118', emoji: ICONS.rocket, grad: 'linear-gradient(155deg,#25547a,#163652)', best: ['ios'] },
    { name: 'Nextin', sub: 'iOS · 免费', url: 'https://apps.apple.com/us/app/nextin/id6754002454', emoji: ICONS.send, grad: 'linear-gradient(155deg,#354b66,#1f3045)', best: ['ios'] },
    { name: 'Clash Mi', sub: 'iOS · 免费', url: 'https://apps.apple.com/us/app/clash-mi/id6744321968', emoji: ICONS.phone, grad: 'linear-gradient(155deg,#1d636e,#12414a)', best: ['ios'] },
    { name: 'Clash Verge', sub: 'Windows / macOS · 直接下载', url: 'https://github.com/clash-verge-rev/clash-verge-rev/releases', dl: 'verge', emoji: ICONS.laptop, grad: 'linear-gradient(155deg,#235d49,#163d30)', best: ['windows', 'mac', 'linux'] },
    { name: 'FlClash', sub: 'Windows / macOS · 直接下载', url: 'https://github.com/chen08209/FlClash/releases', dl: 'flclash', dlOs: 'pc', emoji: ICONS.laptop, grad: 'linear-gradient(155deg,#7d4f28,#543318)', best: ['windows', 'mac'] },
    { name: 'FlClash', sub: 'Android · 直接下载', url: 'https://github.com/chen08209/FlClash/releases', dl: 'flclash', dlOs: 'android', emoji: ICONS.phone, grad: 'linear-gradient(155deg,#7d4f28,#543318)', best: ['android'] },
    { name: 'v2rayNG', sub: 'Android 轻量 · 直接下载', url: 'https://github.com/2dust/v2rayNG/releases', dl: 'v2rayng', emoji: ICONS.bolt, grad: 'linear-gradient(155deg,#3b4554,#232a35)', best: [] }
  ];
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-dl]');
    if (!a) return;
    e.preventDefault();
    var ua = navigator.userAgent;
    var os = a.getAttribute('data-dl-os') === 'android' ? 'android' : a.getAttribute('data-dl-os') === 'pc' ? (/Macintosh|Mac OS/i.test(ua) ? 'mac' : 'win') : /Android/i.test(ua) ? 'android' : /Macintosh|Mac OS/i.test(ua) ? 'mac' : 'win';
    fetch('https://go.sp1128.top/dl.json').then(function (r) { return r.json(); }).then(function (d) {
      var url = d[a.getAttribute('data-dl')] && (d[a.getAttribute('data-dl')][os] || d[a.getAttribute('data-dl')].win || d[a.getAttribute('data-dl')].android);
      if (!url) throw 0;
      location.href = url;
    }).catch(function () { window.open(a.href, '_blank'); });
  });
  // 当前系统对应的客户端排第一并标「推荐」，其余保持原顺序
  function sortedClients() {
    var pf = userPlatform();
    var list = CLIENTS.map(function (c, i) { return { c: c, i: i, rec: !!pf && c.best.indexOf(pf) !== -1 }; });
    list.sort(function (a, b) { return (b.rec - a.rec) || (a.i - b.i); });
    return list.map(function (x) { var o = {}; for (var k in x.c) o[k] = x.c[k]; o.recommended = x.rec; return o; });
  }

  function clientCard(name, sub, url, emoji, grad, recommended, dl, dlOs) {
    return '<a class="ios-card ios-card-pad sl-client-card' + (recommended ? ' is-recommended' : '') + '" href="' + esc(url) + '"' + (dl ? ' data-dl="' + dl + '"' + (dlOs ? ' data-dl-os="' + dlOs + '"' : '') : ' target="_blank"') + ' rel="noopener">' +
      '<div class="sl-client-icon" style="background:' + grad + '">' + emoji + '</div>' +
      '<div style="min-width:0;flex:1"><div class="sl-client-name">' + esc(name) + '</div>' +
        '<div class="sl-muted" style="font-size:11.5px;display:flex;align-items:center;gap:6px;flex-wrap:wrap">' + esc(sub) + (recommended ? '<span class="ios-pill ios-pill-blue sl-client-rec">推荐</span>' : '') + '</div></div>' +
    '</a>';
  }

  // 套餐说明 → 要点列表：按换行、<br>、段落、列表项拆行，去掉行首的 - * • ✓ 等符号
  function planFeatureLines(raw) {
    var html = String(raw || '')
      .replace(/<\s*br\s*\/?>/gi, '\n')
      .replace(/<\/\s*(p|li|div|h[1-6]|tr)\s*>/gi, '\n');
    var text = plainTextKeepLines(html);
    return text.split(/\n+/).map(function (l) {
      return l.replace(/^\s*(?:[-*•·●▪✓✔☑√]|\d+[.、)]|[（(]\d+[)）])\s*/, '').trim();
    }).filter(function (l) { return l.length > 0; });
  }
  function plainTextKeepLines(raw) {
    try {
      var doc = new DOMParser().parseFromString(String(raw || ''), 'text/html').body;
      doc.querySelectorAll('script,style,iframe,object').forEach(function (el) { el.remove(); });
      return (doc.textContent || '').replace(/[ \t ]+/g, ' ');
    } catch (e) {
      return String(raw || '');
    }
  }

  // 套餐页可选的周期：只列出至少一个套餐卖的周期（重置包不算）
  var PLAN_TAB_PERIODS = ['month_price', 'quarter_price', 'half_year_price', 'year_price', 'two_year_price', 'three_year_price', 'onetime_price'];
  function hasPrice(p, key) {
    var v = p[key];
    return v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) && Number(v) >= 0;
  }
  function periodLabel(key) {
    var p = PERIODS.find(function (x) { return x[0] === key; });
    return p ? p[1] : key;
  }
  function periodSave(p, key) {
    var months = PERIOD_MONTHS[key];
    var monthly = Number(p.month_price);
    if (!months || !hasPrice(p, 'month_price') || !(monthly > 0) || !hasPrice(p, key)) return 0;
    return Math.round((1 - Number(p[key]) / months / monthly) * 100);
  }
  function planTabs(list) {
    return PLAN_TAB_PERIODS.filter(function (k) {
      return list.some(function (p) { return hasPrice(p, k); });
    }).map(function (k) {
      var best = 0;
      list.forEach(function (p) { best = Math.max(best, periodSave(p, k)); });
      return { key: k, label: periodLabel(k), save: best };
    });
  }
  function currentPlanPeriod(list) {
    var tabs = planTabs(list);
    if (!tabs.length) return null;
    if (state.planPeriod && tabs.some(function (t) { return t.key === state.planPeriod; })) return state.planPeriod;
    // 默认选月付；没有月付时选第一个
    return tabs.some(function (t) { return t.key === 'month_price'; }) ? 'month_price' : tabs[0].key;
  }
  // 当前套餐能否续费：套餐关了续费，或是买过一次就不能再买的体验套餐（后端 plan_renewable=false）
  function subCanRenew(s) {
    if (!s) return true;
    if (s.plan && s.plan.renew === false) return false;
    return s.plan_renewable !== false;
  }

  function planSoldOut(p) {
    return p.capacity_limit === 0 || p.capacity_limit === '0' || p.capacity_limit === 'Sold out' || p.capacity_limit === '已售罄';
  }
  function planTraffic(p) { return p.transfer_enable == null ? '不限流量' : esc(p.transfer_enable) + ' GB'; }
  function planSpeed(p) { return p.speed_limit ? esc(p.speed_limit) + ' Mbps' : '不限速'; }
  function planDevices(p) { return p.device_limit ? esc(p.device_limit) + ' 台设备' : '不限设备'; }
  // 当前套餐没到期时后端不让换到流量更小的同类套餐（OrderService::setOrderType），卡片上直接说明，免得点进去才知道
  function planIsDowngrade(p, period) {
    var s = state.sub || {};
    if (planState() !== 'ok' || !s.plan || String(s.plan_id) === String(p.id)) return false;
    if (!s.expired_at !== (period === 'onetime_price')) return false;
    return Number(p.transfer_enable) < Number(s.plan.transfer_enable);
  }
  function isCurrentPlan(p) {
    var s = state.sub || {};
    return planState() !== 'none' && String(s.plan_id) === String(p.id);
  }

  // 线路类型：后台套餐「线路类型」选精品时带「精品线路」标签；兼容手动打「精品」标签或名称含「精品」
  var PREMIUM_TAG = '精品线路';
  function isPremiumPlan(p) {
    var tags = Array.isArray(p && p.tags) ? p.tags : [];
    return tags.indexOf(PREMIUM_TAG) !== -1 || tags.indexOf('精品') !== -1 || /精品/.test(String((p && p.name) || ''));
  }
  function planLineOf(p) { return isPremiumPlan(p) ? 'premium' : 'normal'; }
  function planHasBothLines(list) {
    return list.some(isPremiumPlan) && list.some(function (p) { return !isPremiumPlan(p); });
  }
  // 当前查看的线路：用户本次手动切过的 > 精品线路（主推，默认选中）
  function currentPlanLine(list) {
    if (!planHasBothLines(list)) return null;
    if (state.planLine === 'normal' || state.planLine === 'premium') return state.planLine;
    return 'premium';
  }
  function plansOfCurrentLine(list) {
    var line = currentPlanLine(list);
    return line ? list.filter(function (p) { return planLineOf(p) === line; }) : list;
  }
  // 卡片角标里不重复显示线路标签
  function planDisplayTags(p) {
    return (Array.isArray(p.tags) ? p.tags : []).filter(function (t) { return t !== '推荐' && t !== PREMIUM_TAG && t !== '精品'; });
  }

  // 精品线路实测延迟（ITDOG 在线 Ping，全国 324 个监测点）
  var LINE_PING = [
    { key: 'hk', name: '香港精品线路', avg: 46, fast: '广东广州联通 10ms', file: 'hk.jpg' },
    { key: 'la', name: '美国洛杉矶精品线路', avg: 190, fast: '江苏苏州联通 141ms', file: 'la.jpg' }
  ];
  function linePingUrl(file) {
    var base = (window.settings && window.settings.assets_path) || '/theme/Xboard/assets';
    return base + '/line-ping/' + file;
  }
  // 线路切换：单行紧凑分段，和付费周期并排在同一行；精品线路是主推，放在前面
  function planLineBarHtml(line) {
    var on = function (k) { return k === line; };
    return '<div class="sl-line-seg" role="radiogroup" aria-label="线路类型">' +
      '<button type="button" role="radio" aria-checked="' + on('premium') + '" data-plan-line="premium" class="is-premium' + (on('premium') ? ' is-active' : '') + '">' + ICONS.star + '精品线路</button>' +
      '<button type="button" role="radio" aria-checked="' + on('normal') + '" data-plan-line="normal" class="' + (on('normal') ? 'is-active' : '') + '">普通线路</button>' +
    '</div>';
  }
  // 线路说明：工具栏下方一行实测背书卡片，点击看两种线路的区别
  function planLineNoteHtml(line) {
    var text = line === 'premium'
      ? '实测延迟 香港 <b>46ms</b> · 洛杉矶 <b>190ms</b>'
      : '价格更实惠，高峰期会出现明显卡顿';
    return '<div class="sl-line-note' + (line === 'premium' ? ' is-premium' : '') + '">' +
      '<span class="sl-line-note-ic" aria-hidden="true">' + ICONS.star + '</span>' +
      '<span class="sl-line-note-t">' + text + '</span>' +
      '<button type="button" class="sl-line-note-go" data-line-diff aria-label="查看精品线路与普通线路的区别">区别 ›</button></div>';
  }

  // 精品线路 vs 普通线路：对比要点 + 两张实测延迟图（点图看大图）
  function openLineDiffSheet() {
    var rows = [
      ['线路', '常规国际线路', '优化线路，绕路少'],
      ['延迟', '随时段和运营商波动', '香港全国平均 46ms，洛杉矶平均 190ms（实测）'],
      ['晚高峰', '高峰期会出现明显卡顿', '高峰期稳定流畅'],
      ['适合', '日常浏览、刷视频', '游戏、视频通话、AI 工具等对延迟敏感的场景'],
      ['价格', '更实惠', '略高']
    ];
    var table = '<div class="sl-ld-table" role="table" aria-label="精品线路和普通线路对比">' +
      '<div class="sl-ld-row is-head" role="row"><span role="columnheader"></span><span role="columnheader">普通线路</span><span role="columnheader" class="is-premium">' + ICONS.star + '精品线路</span></div>' +
      rows.map(function (r) {
        return '<div class="sl-ld-row" role="row"><span role="rowheader">' + esc(r[0]) + '</span><span role="cell">' + esc(r[1]) + '</span><span role="cell" class="is-premium">' + esc(r[2]) + '</span></div>';
      }).join('') +
    '</div>';
    var pings = LINE_PING.map(function (x) {
      var url = linePingUrl(x.file);
      return '<figure class="sl-ld-fig">' +
        '<figcaption><strong>' + esc(x.name) + '</strong><span>全国平均 <b class="sl-tabular">' + x.avg + 'ms</b> · 最快 ' + esc(x.fast) + '</span></figcaption>' +
        '<a href="' + esc(url) + '" target="_blank" rel="noopener" class="sl-ld-img" aria-label="查看' + esc(x.name) + '延迟检测大图">' +
          '<img src="' + esc(url) + '" alt="' + esc(x.name) + '全国延迟检测：平均 ' + x.avg + 'ms" loading="lazy" decoding="async"></a>' +
      '</figure>';
    }).join('');
    var body = '<div class="sl-ld">' +
      '<p class="sl-ld-lead">两种线路用同样的客户端和订阅方式，区别在于网络线路的质量。</p>' +
      table +
      '<div class="sl-ld-sec">实测延迟<span>ITDOG 在线 Ping · 全国 324 个监测点 · 点图看大图</span></div>' +
      pings +
      '<button type="button" class="ios-btn ios-btn-primary ios-btn-block" id="sl-ld-go">查看精品线路套餐</button>' +
    '</div>';
    openSheet('精品线路和普通线路的区别', body, function (root) {
      var go = root.querySelector('#sl-ld-go');
      if (go) go.addEventListener('click', function () {
        state.planLine = 'premium';
        closeSheet();
        if (state.route === 'plan') render(); else navigate('plan');
      });
    }, { wide: true });
  }

  function renderPlans() {
    var all = Array.isArray(state.plans) ? state.plans : [];
    var line = currentPlanLine(all);
    var list = plansOfCurrentLine(all);
    var tabs = planTabs(list);
    var period = currentPlanPeriod(list);
    var shown = list.filter(function (p) { return period && hasPrice(p, period); });
    var hidden = list.length - shown.length;
    var s = state.sub || {};
    var pst = planState();
    var curPlan = pst !== 'none' ? all.find(function (p) { return String(p.id) === String(s.plan_id); }) : null;
    var curRenewable = !!curPlan && subCanRenew(s) && !planSoldOut(curPlan);

    // 名额充足时规模条放到套餐下面，把第一屏让给套餐；满员时仍放最上面
    var capacityFull = capacityOn() && !!state.capacity.full;

    // 顶部：当前在用的套餐
    var curHtml = '';
    if (pst !== 'none' && s.plan) {
      var used = (Number(s.u) || 0) + (Number(s.d) || 0);
      var total = Number(s.transfer_enable) || 0;
      var sub;
      if (pst === 'expired') sub = '已于 ' + fmtDate(s.expired_at) + ' 到期';
      else if (!s.expired_at) sub = '长期有效';
      else sub = '剩 ' + Math.max(0, Math.ceil((Number(s.expired_at) * 1000 - Date.now()) / 86400000)) + ' 天到期';
      if (total > 0) sub += ' · 已用 ' + gb(used).replace(/\.0+ /, ' ') + ' / ' + gb(total).replace(/\.0+ /, ' ');
      curHtml = '<div class="sl-plan-cur' + (pst === 'expired' ? ' is-expired' : '') + '">' +
        '<span class="sl-plan-cur-ic" aria-hidden="true">' + ICONS.bolt + '</span>' +
        '<div class="sl-plan-cur-t"><strong>' + (pst === 'expired' ? '已过期：' : '你正在使用：') + esc(s.plan.name) + '</strong><div>' + esc(sub) + '</div></div>' +
        (curRenewable ? '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-buy-plan="' + esc(curPlan.id) + '">续费</button>' : '') +
      '</div>';
    }

    var cards = shown.map(function (p) {
      var tags = Array.isArray(p.tags) ? p.tags : [];
      var hot = tags.indexOf('推荐') !== -1;
      var cur = isCurrentPlan(p);
      var soldOut = planSoldOut(p);
      var otherTag = planDisplayTags(p)[0] || '';
      var premium = isPremiumPlan(p);
      var months = PERIOD_MONTHS[period];
      var price = Number(p[period]);
      var bigPrice, unit, strike = '', bill = '';
      if (period === 'onetime_price') {
        bigPrice = money(price); unit = '/ 一次性'; bill = '一次付款，无需续费';
      } else if (months) {
        bigPrice = money(Math.round(price / months)); unit = '/ 月';
        var save = periodSave(p, period);
        if (save >= 1) {
          strike = '<s>' + money(p.month_price) + '</s>';
          bill = periodLabel(period) + ' ' + money(price) + '，比月付省 ' + money(Number(p.month_price) * months - price);
        } else {
          bill = periodLabel(period) + ' ' + money(price) + '，一次付清';
        }
      } else {
        bigPrice = money(price); unit = '/ 月';
      }
      var feats = planFeatureLines(p.content);
      var more = feats.length > 4;
      feats = feats.slice(0, more ? 3 : 4);
      var btnText, btnCls;
      var capBlocked = !cur && capacityBuyBlocked();
      var downgrade = planIsDowngrade(p, period);
      if (soldOut) { btnText = '已售罄'; btnCls = 'ios-btn-gray'; }
      else if (capBlocked) { btnText = '名额已满'; btnCls = 'sl-plan-btn-full'; }
      else if (downgrade) { btnText = '到期后可换'; btnCls = 'sl-plan-btn-full'; }
      else if (cur && subCanRenew(s)) { btnText = '续费'; btnCls = hot ? 'sl-plan-btn-hero' : 'ios-btn-primary'; }
      else { btnText = '购买'; btnCls = hot ? 'sl-plan-btn-hero' : 'ios-btn-tinted'; }
      return '<div class="ios-card sl-plan-card' + (cur ? ' is-current' : '') + (hot ? ' is-hot' : '') + (premium ? ' is-premium' : '') + '">' +
        '<div class="sl-plan-top"><strong class="sl-plan-name">' + esc(p.name) + '</strong>' +
          (hot ? '<span class="ios-pill sl-plan-badge-hot">主推</span>' : '') +
          (premium && !line ? '<span class="ios-pill sl-pill-premium">精品线路</span>' : '') +
          (cur ? '<span class="ios-pill ios-pill-green">使用中</span>' : (otherTag ? '<span class="ios-pill ios-pill-gray">' + esc(otherTag) + '</span>' : '')) +
        '</div>' +
        '<div class="sl-plan-price sl-tabular"><b>' + bigPrice + '</b><span>' + unit + '</span>' + strike + '</div>' +
        (bill ? '<div class="sl-plan-bill sl-tabular">' + esc(bill) + '</div>' : '') +
        '<div class="sl-plan-chips">' +
          '<span><small>流量</small><b class="sl-tabular">' + planTraffic(p) + '</b></span>' +
          '<span><small>速率</small><b class="sl-tabular">' + planSpeed(p) + '</b></span>' +
          '<span><small>设备</small><b class="sl-tabular">' + planDevices(p) + '</b></span>' +
        '</div>' +
        '<div class="sl-plan-mini"><span>' + planTraffic(p) + ' · ' + planSpeed(p) + ' · ' + planDevices(p) + '</span>' +
          (feats.length ? '<button type="button" data-plan-detail="' + esc(p.id) + '">套餐说明 ›</button>' : '') + '</div>' +
        (feats.length ? '<ul class="sl-plan-feat">' + feats.map(function (f) {
          return '<li><i aria-hidden="true">' + ICONS.check + '</i><span>' + esc(f) + '</span></li>';
        }).join('') + (more ? '<li class="is-more"><button type="button" data-plan-detail="' + esc(p.id) + '">查看完整说明 ›</button></li>' : '') + '</ul>' : '') +
        '<button type="button" data-buy-plan="' + esc(p.id) + '" class="ios-btn ' + btnCls + ' ios-btn-block sl-plan-buy"' + (soldOut || capBlocked || downgrade ? ' disabled' : '') + '>' + btnText + '</button>' +
      '</div>';
    }).join('');

    return (
      '<div class="sl-stack-col">' +
        '<div class="sl-plan-head"><h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">订阅商店</h2><div class="sl-muted" style="font-size:13px">付款后自动开通，可使用优惠码</div></div>' +
        pendingOrderBannerHtml() +
        (capacityFull ? capacityStoreBannerHtml() : '') +
        curHtml +
        ((line || tabs.length > 1) ? '<div class="sl-plan-filters">' +
          (line ? planLineBarHtml(line) : '') +
          (tabs.length > 1 ? '<div class="sl-plan-toolbar"><div class="sl-plan-seg" role="radiogroup" aria-label="付费周期">' + tabs.map(function (t) {
            var on = t.key === period;
            return '<button type="button" role="radio" aria-checked="' + on + '" data-plan-period="' + t.key + '" class="' + (on ? 'is-active' : '') + '">' +
              esc(t.label) + (t.save >= 1 ? '<small>省' + t.save + '%</small>' : '') + '</button>';
          }).join('') + '</div></div>' : '') +
        '</div>' : '') +
        (line ? planLineNoteHtml(line) : (all.some(isPremiumPlan) ? planLineNoteHtml('premium') : '')) +
        (shown.length ? '<div class="sl-grid-3 sl-plan-grid">' + cards + '</div>' : '<div class="ios-card ios-card-pad sl-muted" style="text-align:center">' + (line ? '暂无' + (line === 'premium' ? '精品' : '普通') + '线路套餐' : '暂无可用订阅套餐') + '</div>') +
        (hidden > 0 && shown.length ? '<div class="sl-muted" style="text-align:center;font-size:12.5px">另有 ' + hidden + ' 个套餐没有' + esc(periodLabel(period)) + '，切换上方周期查看</div>' : '') +
        (list.length > 1 ? '<button type="button" class="sl-plan-compare-btn" id="sl-plan-compare">' + (line ? '对比全部' + (line === 'premium' ? '精品' : '普通') + '线路套餐' : '对比全部套餐') + ' ›</button>' : '') +
        (capacityFull ? '' : capacityStoreBannerHtml()) +
        '<div class="sl-plan-trust"><span>' + ICONS.shield + '付款后自动开通</span><span>' + ICONS.shield + '支持优惠码</span><span>' + ICONS.shield + '有问题提工单</span></div>' +
      '</div>'
    );
  }

  // 对比全部套餐：套餐为列，各周期价格、流量、速度、设备、套餐说明为行；首列固定，横向滑动
  function openPlanCompareSheet() {
    var list = plansOfCurrentLine(Array.isArray(state.plans) ? state.plans : []).filter(function (p) { return !planSoldOut(p); });
    if (!list.length) return;
    var periods = PLAN_TAB_PERIODS.concat(['reset_price']).filter(function (k) { return list.some(function (p) { return hasPrice(p, k); }); });
    var curIdx = list.findIndex(function (p) { return isCurrentPlan(p); });
    var hotIdx = list.findIndex(function (p) { return Array.isArray(p.tags) && p.tags.indexOf('推荐') !== -1; });
    var sel = curIdx >= 0 ? curIdx : (hotIdx >= 0 ? hotIdx : 0);
    var selPeriod = state.planPeriod && hasPrice(list[sel], state.planPeriod) ? state.planPeriod : null;

    function cell(i, html) { return '<td class="' + (i === sel ? 'is-sel' : '') + '">' + html + '</td>'; }
    function tableHtml() {
      var head = '<tr><th scope="col"><span class="sl-visually-hidden">项目</span></th>' + list.map(function (p, i) {
        var tags = Array.isArray(p.tags) ? p.tags : [];
        return '<th scope="col" class="' + (i === sel ? 'is-sel' : '') + '"><button type="button" class="sl-cmp-pick" data-cmp-pick="' + i + '" aria-pressed="' + (i === sel) + '">' +
          '<span class="sl-cmp-radio" aria-hidden="true"></span><span class="sl-cmp-name">' + esc(p.name) + '</span>' +
          (isCurrentPlan(p) ? '<span class="ios-pill ios-pill-green">使用中</span>' : (tags.indexOf('推荐') !== -1 ? '<span class="ios-pill ios-pill-blue">推荐</span>' : '')) +
        '</button></th>';
      }).join('') + '</tr>';
      var rows = periods.map(function (k) {
        return '<tr><th scope="row">' + esc(periodLabel(k)) + '</th>' + list.map(function (p, i) {
          if (!hasPrice(p, k)) return cell(i, '<span class="sl-cmp-no">—</span>');
          var m = PERIOD_MONTHS[k];
          return cell(i, '<b class="sl-tabular">' + money(p[k]) + '</b>' + (m ? '<div class="sl-cmp-sub sl-tabular">折合 ' + money(Math.round(Number(p[k]) / m)) + '/月</div>' : ''));
        }).join('') + '</tr>';
      }).join('');
      rows += '<tr><th scope="row">流量</th>' + list.map(function (p, i) { return cell(i, '<b>' + planTraffic(p) + '</b>'); }).join('') + '</tr>';
      rows += '<tr><th scope="row">速度</th>' + list.map(function (p, i) { return cell(i, planSpeed(p)); }).join('') + '</tr>';
      rows += '<tr><th scope="row">设备</th>' + list.map(function (p, i) { return cell(i, planDevices(p)); }).join('') + '</tr>';
      rows += '<tr class="is-feat"><th scope="row">套餐说明</th>' + list.map(function (p, i) {
        var f = planFeatureLines(p.content);
        return cell(i, f.length ? '<ul>' + f.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul>' : '<span class="sl-cmp-no">—</span>');
      }).join('') + '</tr>';
      return '<div class="sl-cmp-wrap"><table class="sl-cmp"><thead>' + head + '</thead><tbody>' + rows + '</tbody></table></div>';
    }
    function barHtml() {
      var p = list[sel];
      var k = selPeriod && hasPrice(p, selPeriod) ? selPeriod : PLAN_TAB_PERIODS.find(function (x) { return hasPrice(p, x); });
      return '<div class="sl-cmp-bar"><div><div class="sl-muted" style="font-size:12px">已选 ' + esc(p.name) + (k ? ' · ' + esc(periodLabel(k)) : '') + '</div>' +
        '<strong class="sl-tabular" style="font-size:18px">' + (k ? money(p[k]) : '—') + '</strong></div>' +
        '<button type="button" class="ios-btn ios-btn-primary" id="sl-cmp-go"' + (k ? '' : ' disabled') + '>去下单</button></div>';
    }
    function mount(root) {
      root.querySelectorAll('[data-cmp-pick]').forEach(function (b) {
        b.addEventListener('click', function () {
          sel = Number(b.getAttribute('data-cmp-pick'));
          var body = root.querySelector('.sl-cmp-root');
          var sx = body.querySelector('.sl-cmp-wrap').scrollLeft;
          body.innerHTML = tableHtml() + barHtml();
          body.querySelector('.sl-cmp-wrap').scrollLeft = sx;
          mount(root);
        });
      });
      var go = root.querySelector('#sl-cmp-go');
      if (go) go.addEventListener('click', function () {
        var p = list[sel];
        state.checkoutPeriod = selPeriod && hasPrice(p, selPeriod) ? selPeriod : null;
        openPlanCheckoutSheet(p);
      });
    }
    var cmpLine = currentPlanLine(Array.isArray(state.plans) ? state.plans : []);
    openSheet(cmpLine ? '对比' + (cmpLine === 'premium' ? '精品' : '普通') + '线路套餐' : '对比全部套餐', '<div class="sl-cmp-root">' + tableHtml() + barHtml() + '</div>', mount, { wide: true });
  }

  function nodeRowHtml(s) {
    var tags = Array.isArray(s.tags) && s.tags.length ? ' · ' + s.tags.join(' / ') : '';
    var fav = isNodeFav(s.id);
    return '<div class="ios-row sl-node-row' + (s.is_online ? '' : ' is-off') + '">' +
      '<span style="font-size:22px">' + flagOf(s.name) + '</span>' +
      '<div style="flex:1;min-width:0">' +
        '<div style="font-size:14.5px;font-weight:600">' + esc(nodeDisplayName(s.name)) + '</div>' +
        '<div class="sl-muted" style="font-size:12px">' + esc(String(s.type || '').toUpperCase()) + ' · ' + esc(s.rate || '1.0') + 'x 倍率' + esc(tags) + '</div>' +
      '</div>' +
      '<div class="sl-node-status">' +
        '<span class="ios-pill ' + (s.is_online ? 'ios-pill-green' : 'ios-pill-red') + '">' + (s.is_online ? '● 在线' : '● 离线') + '</span>' +
        (s.is_online ? '' : '<span class="sl-node-seen">' + esc(lastSeenText(s.last_check_at)) + '</span>') +
      '</div>' +
      '<button type="button" class="sl-node-fav' + (fav ? ' is-on' : '') + '" data-node-fav="' + esc(s.id) + '" aria-pressed="' + (fav ? 'true' : 'false') + '" aria-label="' + (fav ? '取消收藏' : '收藏') + '">' + ICONS.star + '</button>' +
    '</div>';
  }

  // 节点列表：收藏的单独一组置顶，其余按地区分组（组内在线的排前面），搜索时也能搜地区名
  function renderNodeListItems() {
    var list = Array.isArray(state.servers) ? state.servers : [];
    var q = state.nodeSearch.trim().toLowerCase();
    var filtered = list.filter(function (s) {
      if (state.nodeFilter === 'online' && !s.is_online) return false;
      if (state.nodeFilter === 'residential' && String(s.name || '').indexOf('住宅') === -1) return false;
      if (q && (String(s.name || '') + ' ' + regionOf(s.name).name).toLowerCase().indexOf(q) === -1) return false;
      return true;
    });
    if (!filtered.length) {
      return '<div class="ios-group"><div class="ios-row no-inset"><span class="sl-muted">暂无匹配的节点（未订阅或订阅已过期时节点列表为空）</span></div></div>';
    }
    var favs = nodeFavs();
    var groups = [];
    var byName = {};
    var favList = filtered.filter(function (s) { return favs.indexOf(String(s.id)) !== -1; });
    filtered.forEach(function (s) {
      var r = regionOf(s.name);
      if (!byName[r.name]) { byName[r.name] = { flag: r.flag, name: r.name, items: [] }; groups.push(byName[r.name]); }
      byName[r.name].items.push(s);
    });
    // 「其他地区」放最后，其余保持接口顺序（即后台排序）
    groups.sort(function (a, b) { return (a.name === '其他地区') - (b.name === '其他地区'); });
    function section(title, items, extra) {
      var on = items.filter(function (s) { return s.is_online; }).length;
      var sorted = items.filter(function (s) { return s.is_online; }).concat(items.filter(function (s) { return !s.is_online; }));
      return '<div class="sl-node-sec">' +
        '<div class="sl-node-sec-head">' + title + '<span class="sl-node-sec-count">' + on + '/' + items.length + ' 在线</span>' + (extra || '') + '</div>' +
        '<div class="ios-group">' + sorted.map(nodeRowHtml).join('') + '</div>' +
      '</div>';
    }
    var html = '';
    if (favList.length) html += section('<span class="sl-node-sec-ic is-fav">' + ICONS.star + '</span>我的收藏', favList);
    // 只有一个地区时不分组标题，避免多余层级
    if (groups.length === 1 && !favList.length) return '<div class="ios-group">' + filtered.map(nodeRowHtml).join('') + '</div>';
    html += groups.map(function (g) { return section('<span class="sl-node-sec-flag">' + g.flag + '</span>' + esc(g.name), g.items); }).join('');
    return html;
  }

  function renderNodes() {
    var list = Array.isArray(state.servers) ? state.servers : [];
    var onlineCount = list.filter(function (s) { return s.is_online; }).length;
    return (
      '<div class="sl-stack-col">' +
        '<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">' +
          '<div><h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">节点状态</h2><div class="sl-muted" style="font-size:13px">共 ' + list.length + ' 个节点 · ' + onlineCount + ' 个在线</div></div>' +
          '<div class="ios-seg">' +
            '<button type="button" data-node-filter="all" class="' + (state.nodeFilter === 'all' ? 'is-active' : '') + '">全部</button>' +
            '<button type="button" data-node-filter="online" class="' + (state.nodeFilter === 'online' ? 'is-active' : '') + '">在线</button>' +
            '<button type="button" data-node-filter="residential" class="' + (state.nodeFilter === 'residential' ? 'is-active' : '') + '">住宅 IP</button>' +
          '</div>' +
        '</div>' +
        '<input id="sl-node-search" class="ios-field-box" placeholder="搜索节点地区或名称..." value="' + esc(state.nodeSearch) + '" />' +
        (nodeFavs().length ? '' : '<div class="sl-muted sl-node-tip">' + ICONS.star + '<span>点节点右侧的星标收藏，首页会优先显示收藏的节点</span></div>') +
        '<div id="sl-node-list" class="sl-node-list">' + renderNodeListItems() + '</div>' +
      '</div>'
    );
  }

  function pendingOrderList() {
    return (Array.isArray(state.orders) ? state.orders : []).filter(function (o) { return Number(o.status) === 0; });
  }

  // 未付款订单卡片：套餐页顶部
  function pendingOrderBannerHtml() {
    var pend = pendingOrderList();
    if (!pend.length) return '';
    var o = pend[0];
    var left = orderTimeLeft(o);
    return '<div class="ios-card sl-pend" role="status">' +
      '<div class="sl-pend-top"><b>有一笔订单还没付款</b>' + (left ? '<span class="ios-pill ios-pill-orange sl-tabular">还剩 ' + left + '</span>' : '') + '</div>' +
      '<div class="sl-muted sl-tabular">' + esc(orderTitle(o)) + ' · ' + money(o.total_amount) + '</div>' +
      '<div class="sl-pend-acts">' +
        '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" data-order-cancel="' + esc(o.trade_no) + '">不要了</button>' +
        '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-order-pay="' + esc(o.trade_no) + '">继续付款</button>' +
      '</div>' +
    '</div>';
  }

  function renderOrders() {
    // 待支付订单置顶，其余保持接口原顺序（按时间倒序）
    var all = Array.isArray(state.orders) ? state.orders : [];
    var list = all.filter(function (o) { return Number(o.status) === 0; }).concat(all.filter(function (o) { return Number(o.status) !== 0; }));
    return (
      '<div class="sl-stack-col">' +
        '<div style="display:flex;justify-content:space-between;align-items:center">' +
          '<h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">我的订单</h2>' +
          '<button type="button" data-action="go-back" class="ios-btn ios-btn-gray ios-btn-sm">返回</button>' +
        '</div>' +
        '<div class="ios-group">' +
          (list.length ? list.map(function (o) {
            var st = ORDER_STATUS[o.status] || ['未知', 'ios-pill-gray'];
            var pending = Number(o.status) === 0;
            return '<div class="ios-row ios-row-clickable no-inset' + (pending ? ' sl-order-pending' : '') + '" data-order="' + esc(o.trade_no) + '">' +
              '<div style="flex:1;min-width:0">' +
                '<div style="font-size:14.5px;font-weight:600">' + esc(orderTitle(o)) + '</div>' +
                '<div class="sl-muted" style="font-size:12px">' + esc(o.trade_no) + ' · ' + fmtDate(o.created_at, true) + '</div>' +
                (pending ?
                  '<div style="display:flex;gap:8px;margin-top:8px">' +
                    '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-order-pay="' + esc(o.trade_no) + '">去支付</button>' +
                    '<button type="button" class="ios-btn ios-btn-danger ios-btn-sm" data-order-cancel="' + esc(o.trade_no) + '">取消订单</button>' +
                  '</div>' : '') +
              '</div>' +
              '<div style="text-align:right;margin-right:4px">' +
                '<div class="sl-tabular" style="font-size:14.5px;font-weight:700">' + money(o.total_amount) + '</div>' +
                '<span class="ios-pill ' + st[1] + '" style="margin-top:2px">' + st[0] + '</span>' +
              '</div>' +
              '<span class="sl-faint">›</span>' +
            '</div>';
          }).join('') : '<div class="ios-row no-inset"><span class="sl-muted">暂无历史订单</span></div>') +
        '</div>' +
      '</div>'
    );
  }

  // 标题开头的「[分类]」显示成小标签
  function ticketSubjectHtml(subject) {
    var m = String(subject || '').match(/^\[([^\]]{1,12})\]\s*/);
    if (!m) return esc(subject);
    return '<span class="sl-tk-tag">' + esc(m[1]) + '</span>' + esc(String(subject).slice(m[0].length));
  }

  function renderTickets() {
    var list = Array.isArray(state.tickets) ? state.tickets : [];
    return (
      '<div class="sl-stack-col">' +
        '<div style="display:flex;justify-content:space-between;align-items:center">' +
          '<div><h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">我的工单</h2><div class="sl-muted" style="font-size:13px">技术支持与三网优化线路定制</div></div>' +
          '<button type="button" id="sl-new-ticket" class="ios-btn ios-btn-primary ios-btn-sm">＋ 新建工单</button>' +
        '</div>' +
        '<div class="ios-group">' +
          (list.length ? list.map(function (t) {
            var closed = Number(t.status) === 1;
            var replied = Number(t.reply_status) === 1;
            return '<div class="ios-row ios-row-clickable no-inset" data-ticket="' + esc(t.id) + '">' +
              '<div style="flex:1;min-width:0">' +
                '<div style="font-size:14.5px;font-weight:600">' + ticketSubjectHtml(t.subject) + '</div>' +
                '<div class="sl-muted" style="font-size:12px">更新于 ' + fmtDate(t.updated_at || t.created_at, true) + '</div>' +
              '</div>' +
              '<span class="ios-pill ' + (closed ? 'ios-pill-gray' : (replied ? 'ios-pill-green' : 'ios-pill-orange')) + '">' + (closed ? '已关闭' : (replied ? '已回复' : '待回复')) + '</span>' +
              '<span class="sl-faint">›</span>' +
            '</div>';
          }).join('') : '<div class="ios-row no-inset"><span class="sl-muted">暂无工单记录，点击右上角即可发起咨询</span></div>') +
        '</div>' +
      '</div>'
    );
  }

  /* -------------------- 我的邀请 -------------------- */
  // 金额固定两位小数（¥3.00），邀请页的钱都用这个，避免「¥3」看着像整数积分
  function money2(cents) {
    return currencySymbol() + ((Number(cents) || 0) / 100).toFixed(2);
  }

  function inviteLink(code) {
    return (location.origin || '') + '/#/register?code=' + encodeURIComponent(code);
  }

  // 剩余天数文案：3 天内过期标红
  function inviteExpiryHtml(ts) {
    var days = Math.ceil(((Number(ts) || 0) * 1000 - Date.now()) / 86400000);
    var text = days <= 0 ? '今天过期' : (days === 1 ? '明天过期' : days + ' 天后过期');
    return '<span class="sl-inv-exp' + (days <= 3 ? ' is-soon' : '') + '">' + text + '</span>';
  }

  function inviteShortDate(ts, withTime) {
    var s = fmtDate(ts, withTime);
    return /^\d{4}-/.test(s) ? s.slice(5) : s;
  }

  var INV_ICON_QR = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/></svg>';
  var INV_ICON_COPY = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2.5"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>';
  var INV_ICON_RESET = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>';

  // 规则相关的数字：奖励接口给了就用接口的，接口没回来时用保守的通用说法
  function inviteRuleInfo() {
    var inv = state.invite || {};
    var stat = Array.isArray(inv.stat) ? inv.stat : [0, 0, 0, 10, 0];
    var sum = (state.inviteRewards && state.inviteRewards.summary) || {};
    var nextType = sum.next_reward_type === 'topup' ? 'topup' : 'reset';
    var minPaid = sum.min_paid_amount != null ? Number(sum.min_paid_amount) : null;
    return {
      rate: stat[3],
      nextType: nextType,
      rewardWord: nextType === 'topup' ? '流量加油包' : '重置卡',
      threshold: minPaid ? '首单实付满 ' + money(minPaid) : '完成首单',
      sum: sum
    };
  }

  function inviteTicketHtml(r, sum) {
    var isTopup = r.type === 'topup';
    var left = isTopup
      ? '<div class="sl-inv-ticket-big sl-tabular">' + esc(r.amount_gb) + '<small>GB</small></div><div class="sl-inv-ticket-kind">流量加油包</div>'
      : '<div class="sl-inv-ticket-icon">' + INV_ICON_RESET + '</div><div class="sl-inv-ticket-kind">重置卡</div>';
    var sub, btn;
    if (isTopup) {
      sub = (r.invitee_email ? '来自 ' + esc(r.invitee_email) + ' · ' : '') + inviteExpiryHtml(r.expires_at);
      btn = '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-use-reward="' + esc(r.id) + '" data-reward-type="topup">使用</button>';
    } else {
      var limit = sum.reset_monthly_limit != null ? Number(sum.reset_monthly_limit) : 1;
      var remain = Math.max(0, limit - (Number(sum.reset_used_this_month) || 0));
      sub = '本月还可用 ' + remain + ' 张 · ' + inviteExpiryHtml(r.expires_at);
      btn = remain > 0
        ? '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-use-reward="' + esc(r.id) + '" data-reward-type="reset">使用</button>'
        : '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" disabled>本月已用完</button>';
    }
    return '<div class="sl-inv-ticket is-' + (isTopup ? 'topup' : 'reset') + '">' +
      '<div class="sl-inv-ticket-l">' + left + '</div>' +
      '<div class="sl-inv-ticket-r">' +
        '<div style="flex:1;min-width:0"><div class="sl-inv-ticket-title">' + (isTopup ? '直接加到当前套餐' : '已用流量清零') + '</div><div class="sl-inv-ticket-sub">' + sub + '</div></div>' +
        btn +
      '</div>' +
    '</div>';
  }

  function inviteRecordsHtml() {
    var tab = state.inviteTab || 'all';
    var details = Array.isArray(state.inviteDetails) ? state.inviteDetails : [];
    var rewards = (state.inviteRewards && Array.isArray(state.inviteRewards.list)) ? state.inviteRewards.list : [];
    var items = [];
    if (tab !== 'reward') {
      details.forEach(function (d) {
        var tn = String(d.trade_no || d.id || '');
        items.push({ ts: Number(d.created_at) || 0, html:
          '<div class="sl-inv-rec">' +
            '<div class="sl-inv-rec-ico is-money" aria-hidden="true">¥</div>' +
            '<div style="flex:1;min-width:0"><div class="sl-inv-rec-title">好友下单 <span class="sl-tabular">' + money2(d.order_amount) + '</span></div>' +
            '<div class="sl-inv-rec-sub sl-tabular">' + inviteShortDate(d.created_at, true) + (tn ? ' · 订单尾号 ' + esc(tn.slice(-4)) : '') + '</div></div>' +
            '<strong class="sl-tabular" style="color:var(--ios-green)">+' + money2(d.get_amount) + '</strong>' +
          '</div>' });
      });
    }
    if (tab !== 'commission') {
      rewards.forEach(function (r) {
        var st = Number(r.status);
        var name = r.type === 'topup' ? esc(r.amount_gb) + 'GB 加油包' : '重置卡';
        items.push({ ts: Number(r.created_at) || 0, html:
          '<div class="sl-inv-rec' + (st === 0 ? '' : ' is-done') + '">' +
            '<div class="sl-inv-rec-ico is-gift" aria-hidden="true">' + ICONS.gift + '</div>' +
            '<div style="flex:1;min-width:0"><div class="sl-inv-rec-title">获得 ' + name + '</div>' +
            '<div class="sl-inv-rec-sub">' + inviteShortDate(r.created_at) + (r.invitee_email ? ' · 好友 ' + esc(r.invitee_email) + ' 首单' : '') + '</div></div>' +
            '<span class="sl-inv-tag' + (st === 0 ? ' is-on' : '') + '">' + esc(r.status_name || (st === 0 ? '未使用' : '已失效')) + '</span>' +
          '</div>' });
      });
    }
    items.sort(function (a, b) { return b.ts - a.ts; });
    var more = (tab !== 'reward' && (Number(state.inviteDetailsTotal) || 0) > details.length) ||
      (tab !== 'commission' && state.inviteRewards && (Number(state.inviteRewards.total) || 0) > rewards.length);
    var empty = { all: '还没有记录。分享给好友后，返佣和奖励都会出现在这里', commission: '还没有返佣。好友通过你的链接或 9 折码下单后到账', reward: '还没有奖励。好友首单完成后发放' }[tab];
    return '<div class="ios-card sl-inv-recs">' +
      (items.length ? items.map(function (i) { return i.html; }).join('') : '<div class="sl-inv-empty">' + empty + '</div>') +
      (more ? '<button type="button" id="sl-inv-more" class="ios-btn ios-btn-gray ios-btn-sm ios-btn-block" style="margin:6px 0 10px">加载更多</button>' : '') +
    '</div>';
  }

  function renderInvite() {
    var inv = state.invite || {};
    var stat = Array.isArray(inv.stat) ? inv.stat : [0, 0, 0, 10, 0];
    var codes = Array.isArray(inv.codes) ? inv.codes : [];
    var code = codes.length ? codes[0].code : '';
    var coupon = inv.coupon && inv.coupon.code ? inv.coupon : null;
    var rule = inviteRuleInfo();
    var rw = state.inviteRewards;
    var unused = rw && Array.isArray(rw.list) ? rw.list.filter(function (r) { return Number(r.status) === 0; }) : [];
    unused.sort(function (a, b) { return (Number(a.expires_at) || 0) - (Number(b.expires_at) || 0); });
    var tab = state.inviteTab || 'all';

    var hero =
      '<section class="sl-inv-hero">' +
        '<div class="sl-inv-eyebrow">邀请好友 · 一起用</div>' +
        '<h2 class="sl-inv-headline">' + (coupon ? '好友立享 9 折' : '邀请好友一起用') + '<br>你拿 ' + esc(rule.rate) + '% 返佣 + ' + rule.rewardWord + '</h2>' +
        '<div class="sl-inv-sub">好友' + rule.threshold + ' 即发奖励，体验包不算</div>' +
        '<div class="sl-inv-actions">' +
          (code
            ? '<button type="button" id="sl-inv-share" class="ios-btn sl-inv-share">分享邀请链接</button>' +
              '<button type="button" id="sl-inv-qr" class="ios-btn sl-inv-qr" aria-label="邀请二维码">' + INV_ICON_QR + '</button>'
            : '<button type="button" id="sl-gen-invite" class="ios-btn sl-inv-share">生成我的邀请链接</button>') +
        '</div>' +
        '<div class="sl-inv-chips">' +
          (code ? '<button type="button" class="sl-inv-chip" data-copy="' + esc(inviteLink(code)) + '" data-copy-msg="邀请链接已复制"><span>邀请码</span><b class="sl-tabular">' + esc(code) + '</b>' + INV_ICON_COPY + '</button>' : '') +
          (coupon
            ? '<button type="button" class="sl-inv-chip" data-copy="' + esc(coupon.code) + '" data-copy-msg="9 折码已复制"><span>9 折码</span><b class="sl-tabular">' + esc(coupon.code) + '</b>' + INV_ICON_COPY + '</button>'
            : '<button type="button" id="sl-gen-coupon" class="sl-inv-chip"><span>9 折码</span><b>点此生成</b></button>') +
        '</div>' +
      '</section>';

    var steps =
      '<div class="ios-card sl-inv-steps">' +
        '<div class="sl-inv-step"><b>1</b><strong>发给好友</strong><div>' + (coupon ? '链接注册，或下单用 9 折码' : '用你的链接注册') + '</div></div>' +
        '<div class="sl-inv-step"><b>2</b><strong>好友下单</strong><div>' + rule.threshold + '</div></div>' +
        '<div class="sl-inv-step"><b>3</b><strong>你拿奖励</strong><div>' + esc(rule.rate) + '% 返佣 + ' + rule.rewardWord + '</div></div>' +
      '</div>';

    var stats =
      '<div class="ios-card sl-inv-stats">' +
        '<div class="sl-inv-stat"><strong class="sl-tabular">' + esc(stat[0]) + '</strong><span>已邀请</span></div>' +
        '<div class="sl-inv-stat"><strong class="sl-tabular" style="color:var(--ios-green)">' + money2(stat[1]) + '</strong><span>累计返佣</span></div>' +
        '<button type="button" id="sl-inv-wallet" class="sl-inv-stat"><strong class="sl-tabular" style="color:var(--ios-accent)">' + money2(stat[4]) + '</strong><span>可用佣金 ›</span></button>' +
      '</div>' +
      (Number(stat[2]) > 0 ? '<div class="sl-faint sl-tabular" style="font-size:12px;margin:-6px 4px 0">另有 ' + money2(stat[2]) + ' 确认中，好友订单确认后到账</div>' : '');

    var rewards =
      '<div>' +
        '<div class="sl-inv-sec"><span>我的奖励' + (unused.length ? ' · ' + unused.length + ' 张可用' : '') + '</span><button type="button" id="sl-inv-rules" class="sl-inv-link">奖励规则</button></div>' +
        (rw == null
          ? '<div class="ios-card ios-card-pad sl-muted" style="font-size:13px">奖励暂时没加载出来，稍后刷新再看</div>'
          : (unused.length
            ? '<div class="sl-inv-tickets">' + unused.map(function (r) { return inviteTicketHtml(r, rule.sum); }).join('') + '</div>'
            : '<div class="sl-inv-ticket is-empty"><div class="sl-inv-ticket-l">' + (rule.nextType === 'topup' ? '<div class="sl-inv-ticket-big">GB</div>' : '<div class="sl-inv-ticket-icon">' + INV_ICON_RESET + '</div>') + '<div class="sl-inv-ticket-kind">' + rule.rewardWord + '</div></div>' +
              '<div class="sl-inv-ticket-r"><div><div class="sl-inv-ticket-title">还没有可用奖励</div><div class="sl-inv-ticket-sub">好友' + rule.threshold + ' 后，这里会出现一张' + rule.rewardWord + '</div></div></div></div>')) +
      '</div>';

    var records =
      '<div>' +
        '<div class="ios-seg sl-inv-tabs" role="tablist">' +
          [['all', '全部记录'], ['commission', '返佣'], ['reward', '奖励']].map(function (t) {
            return '<button type="button" role="tab" aria-selected="' + (tab === t[0]) + '" data-inv-tab="' + t[0] + '" class="' + (tab === t[0] ? 'is-active' : '') + '">' + t[1] + '</button>';
          }).join('') +
        '</div>' +
        '<div id="sl-inv-recs">' + inviteRecordsHtml() + '</div>' +
      '</div>';

    return (
      '<div class="sl-inv-layout">' +
        '<div class="sl-stack-col">' +
          '<h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">我的邀请</h2>' +
          hero + steps + stats +
        '</div>' +
        '<div class="sl-stack-col">' + rewards + records + '</div>' +
      '</div>'
    );
  }

  function inviteShareText(link) {
    var coupon = state.invite && state.invite.coupon && state.invite.coupon.code;
    return '我在用' + siteTitle() + '，用我的链接注册' + (coupon ? '，下单时填 9 折码 ' + coupon + ' 立减' : '') + '：' + link;
  }

  function openInviteQrSheet(code) {
    var link = inviteLink(code);
    var coupon = state.invite && state.invite.coupon && state.invite.coupon.code;
    var qrSvg = window.SLQR ? window.SLQR.toSvg(link, 196) : '';
    openSheet('邀请二维码',
      '<div style="text-align:center">' +
        '<div style="display:inline-block;padding:12px;background:#fff;border-radius:18px;box-shadow:var(--ios-shadow);line-height:0">' + qrSvg + '</div>' +
        '<div class="sl-muted" style="font-size:12.5px;margin-top:10px">好友用手机相机扫码注册，自动绑定为你的邀请用户</div>' +
        '<div class="sl-inv-qr-codes">' +
          '<div><span class="sl-muted">邀请码</span><b class="sl-tabular">' + esc(code) + '</b></div>' +
          (coupon ? '<div><span class="sl-muted">9 折码</span><b class="sl-tabular">' + esc(coupon) + '</b></div>' : '') +
        '</div>' +
        '<button type="button" id="sl-inv-qr-copy" class="ios-btn ios-btn-tinted ios-btn-block">复制邀请链接</button>' +
        '<div class="sl-faint" style="font-size:11.5px;margin-top:8px">想发到群里，可以直接截图这张二维码</div>' +
      '</div>',
      function (root) {
        root.querySelector('#sl-inv-qr-copy').addEventListener('click', function () { copyText(link, '邀请链接已复制'); });
      });
  }

  function openInviteRulesSheet() {
    var rule = inviteRuleInfo();
    var s = rule.sum;
    var coupon = state.invite && state.invite.coupon;
    var validDays = s.valid_days || 30;
    var item = function (title, body) {
      return '<div class="sl-inv-rule"><strong>' + title + '</strong><div>' + body + '</div></div>';
    };
    openSheet('邀请奖励规则',
      '<div class="sl-inv-rules">' +
        item('怎么邀请', '把邀请链接发给好友，好友通过链接注册就会绑定为你的邀请用户。也可以把 9 折码发给好友，好友首单用了这个码也会自动绑定。') +
        item('好友得到', '用你的 9 折码下单立享 9 折，每位好友限用 1 次，体验包不能用。' + (coupon ? '你的码已被用 ' + (Number(coupon.used_count) || 0) + ' 次。' : '')) +
        item('你得到：返佣', '好友下单后你拿 ' + esc(rule.rate) + '% 返佣，订单确认后到账，可以转入余额买套餐，或申请提现。') +
        item('你得到：奖励', '好友' + rule.threshold + '（体验包、流量重置包不算），再送你一份奖励：' +
          '<ul>' +
            '<li><b>月付套餐或还没套餐</b>：重置卡。套餐有效期内把已用流量清零，每月限用 ' + (s.reset_monthly_limit != null ? esc(s.reset_monthly_limit) : 1) + ' 张。</li>' +
            '<li><b>流量包套餐</b>：流量加油包。额度是好友所买套餐流量的 ' + esc(s.topup_rate_percent != null ? s.topup_rate_percent : 10) + '%，最多 ' + esc(s.topup_cap_gb != null ? s.topup_cap_gb : 100) + 'GB，直接加到你的套餐。</li>' +
          '</ul>' +
          '你现在的套餐会拿到<b>' + rule.rewardWord + '</b>。') +
        item('有效期和上限', '奖励发放后 ' + esc(validDays) + ' 天内有效，过期作废。每种奖励最多同时持有 ' + esc(s.max_hold || 3) + ' 张，满了要先用掉才会发新的。') +
      '</div>');
  }

  function openInviteWalletSheet() {
    var stat = (state.invite && Array.isArray(state.invite.stat)) ? state.invite.stat : [0, 0, 0, 10, 0];
    var cfg = state.userConfig || {};
    var avail = Number(stat[4]) || 0;
    var limit = cfg.commission_withdraw_limit != null ? Number(cfg.commission_withdraw_limit) : null;
    var canWithdraw = limit == null || avail / 100 >= limit;
    openSheet('我的佣金',
      '<div class="sl-inv-wallet-head">' +
        '<div class="sl-muted" style="font-size:12.5px">可用佣金</div>' +
        '<div class="sl-tabular" style="font-size:32px;font-weight:800;letter-spacing:-.5px">' + money2(avail) + '</div>' +
        '<div class="sl-muted sl-tabular" style="font-size:12px">累计返佣 ' + money2(stat[1]) + (Number(stat[2]) > 0 ? ' · 确认中 ' + money2(stat[2]) : '') + '</div>' +
      '</div>' +
      '<div class="ios-section-title" style="padding-left:2px">转入账户余额</div>' +
      '<div style="margin-bottom:10px">' +
        '<label class="sl-money-field"><span class="sl-money-cur">¥</span><input id="sl-tr-amt" type="text" inputmode="decimal" autocomplete="off" class="sl-money-input sl-tabular" placeholder="0.00" aria-label="转入金额（元）" />' +
        '<button type="button" id="sl-tr-all" class="sl-money-all"' + (avail > 0 ? '' : ' disabled') + '>全部</button></label>' +
      '</div>' +
      '<button type="button" id="sl-tr-ok" class="ios-btn ios-btn-primary ios-btn-block"' + (avail > 0 ? '' : ' disabled') + '>转入余额</button>' +
      '<div class="sl-faint" style="font-size:12px;margin:8px 2px 0">转入后可以直接用来买套餐、续费</div>' +
      (!cfg.withdraw_close
        ? '<div class="sl-inv-wallet-wd">' +
            '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600">提现到你的收款账户</div><div class="sl-muted" style="font-size:12px">' +
              (limit != null ? (canWithdraw ? '满 ' + money(limit * 100) + ' 可提现，提交后客服处理' : '满 ' + money(limit * 100) + ' 可提现，还差 ' + money2(Math.round(limit * 100) - avail)) : '提交后客服处理') +
            '</div></div>' +
            '<button type="button" id="sl-wd-open" class="ios-btn ios-btn-tinted ios-btn-sm"' + (canWithdraw ? '' : ' disabled') + '>申请提现</button>' +
          '</div>'
        : ''),
      function (root) {
        var amt = root.querySelector('#sl-tr-amt');
        root.querySelector('#sl-tr-all').addEventListener('click', function () { amt.value = (avail / 100).toFixed(2); });
        var ok = root.querySelector('#sl-tr-ok');
        ok.addEventListener('click', function () {
          var cents = Math.round(Number(amt.value) * 100);
          if (!cents || cents <= 0) { toast('请输入转入金额', true); return; }
          if (cents > avail) { toast('最多可转入 ' + money2(avail), true); return; }
          runBusy(ok, '转入中...', function () { return api('user/transfer', { method: 'POST', body: { transfer_amount: cents } }).then(function () {
            toast('已转入余额 ' + money2(cents));
            state.info = null;
            closeSheet();
            loadRouteData('invite').then(render);
          }); });
        });
        var wd = root.querySelector('#sl-wd-open');
        if (wd) wd.addEventListener('click', function () { openWithdrawSheet(avail); });
      });
  }

  /* -------------------- 余额充值 -------------------- */
  // 充值配置（user/recharge/config）：enable/min/max/presets/bonus/methods/balance，金额都是分
  function rechargeOn() { return !!(state.recharge && state.recharge.enable && (state.recharge.methods || []).length); }
  function rechargeBonusOf(cfg, cents) {
    var b = 0;
    (cfg.bonus || []).forEach(function (t) { if (cents >= Number(t.amount)) b = Math.max(b, Number(t.bonus) || 0); });
    return b;
  }
  // 「满 ¥100 送 ¥5」这类短文案；最多列三档
  function rechargeBonusText(cfg) {
    var tiers = (cfg && cfg.bonus) || [];
    return tiers.slice(0, 3).map(function (t) { return '满 ' + money(t.amount) + ' 送 ' + money(t.bonus); }).join(' · ');
  }

  function openRechargeSheet() {
    var cfg = state.recharge;
    if (!cfg || !cfg.enable) { toast('余额充值暂未开放', true); return; }
    var methods = cfg.methods || [];
    var presets = cfg.presets || [];
    var selected = presets.length ? Number(presets[Math.min(1, presets.length - 1)]) : 0;
    var custom = '';
    var method = methods[0] ? methods[0].id : null;
    var view = 'form';   // form → paying → done
    var trade = null;    // { trade_no, amount, bonus_amount }
    var payResult = null;
    var doneBalance = null;

    function amountCents() {
      if (custom !== '') return Math.round(Number(custom) * 100) || 0;
      return selected;
    }
    function feeOf(cents) {
      var m = methods.filter(function (x) { return x.id === method; })[0];
      if (!m || !(Number(m.handling_fee_fixed) || Number(m.handling_fee_percent))) return 0;
      return Math.round(cents * (Number(m.handling_fee_percent || 0) / 100) + Number(m.handling_fee_fixed || 0));
    }
    function stopPoll() { if (state.pollTimer) { clearInterval(state.pollTimer); state.pollTimer = null; } }
    function finish(balance) {
      stopPoll();
      doneBalance = balance;
      view = 'done';
      state.info = null;
      loadDashboardData(true).catch(function () {});
      paint();
    }
    function checkOnce(silent) {
      return api('user/recharge/check?trade_no=' + encodeURIComponent(trade.trade_no)).then(function (r) {
        var d = r.data || {};
        if (Number(d.status) === 1) { finish(d.balance); return true; }
        if (!silent) toast('暂未收到支付结果，如已付款请稍候再试');
        return false;
      });
    }

    function formHtml() {
      var cents = amountCents();
      var bonus = cents > 0 ? rechargeBonusOf(cfg, cents) : 0;
      var fee = cents > 0 ? feeOf(cents) : 0;
      var valid = cents >= Number(cfg.min) && cents <= Number(cfg.max);
      var bonusText = rechargeBonusText(cfg);
      return '' +
        '<div class="sl-rc-hero">' +
          '<div class="sl-rc-hero-label">当前余额</div>' +
          '<div class="sl-rc-hero-num sl-tabular">' + money2(cfg.balance) + '</div>' +
          (bonusText ? '<div class="sl-rc-hero-promo">' + ICONS.gift + '<span>' + esc(bonusText) + '</span></div>' : '<div class="sl-rc-hero-sub">充值后下单自动抵扣，买套餐、续费都能用</div>') +
        '</div>' +
        (presets.length ? '<div class="ios-section-title" style="padding-left:2px">选择金额</div>' +
        '<div class="sl-rc-grid" role="radiogroup" aria-label="充值金额">' + presets.map(function (p) {
          p = Number(p);
          var b = rechargeBonusOf(cfg, p);
          var on = custom === '' && p === selected;
          return '<button type="button" role="radio" aria-checked="' + on + '" class="sl-rc-amt' + (on ? ' is-on' : '') + (b ? ' has-bonus' : '') + '" data-rc-amt="' + p + '">' +
            (b ? '<i class="sl-rc-tag">送 ' + esc(money(b)) + '</i>' : '') +
            '<b class="sl-tabular">' + esc(money(p)) + '</b>' +
            '<span>' + (b ? '到账 ' + esc(money(p + b)) : '到账 ' + esc(money(p))) + '</span>' +
          '</button>';
        }).join('') + '</div>' : '') +
        '<label class="sl-money-field sl-rc-custom' + (custom !== '' ? ' is-on' : '') + '"><span class="sl-money-cur">¥</span>' +
          '<input id="sl-rc-custom" type="text" inputmode="decimal" autocomplete="off" class="sl-money-input sl-tabular" value="' + esc(custom) + '" placeholder="其他金额" aria-label="自定义充值金额（元）" />' +
          '<span class="sl-rc-range">' + esc(money(cfg.min)) + ' – ' + esc(money(cfg.max)) + '</span>' +
        '</label>' +
        (methods.length > 1 ? '<div class="ios-section-title" style="padding-left:2px;margin-top:14px">支付方式</div><div class="ios-group">' +
          methods.map(function (m) {
            var on = m.id === method;
            var ft = [];
            if (Number(m.handling_fee_percent) > 0) ft.push(Number(m.handling_fee_percent) + '%');
            if (Number(m.handling_fee_fixed) > 0) ft.push(money(m.handling_fee_fixed));
            return '<div class="ios-row ios-row-clickable no-inset' + (on ? ' sl-pay-row-active' : '') + '" data-rc-mid="' + m.id + '" role="radio" aria-checked="' + on + '" tabindex="0">' +
              renderPaymentIcon(m.icon) +
              '<div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + esc(m.name) + '</div>' +
              (ft.length ? '<div class="sl-muted" style="font-size:11.5px">手续费 +' + esc(ft.join(' + ')) + '</div>' : '') + '</div>' +
              '<span style="width:22px;text-align:right;color:var(--ios-accent);font-weight:700">' + (on ? '✓' : '') + '</span>' +
            '</div>';
          }).join('') + '</div>' : '') +
        '<div class="sl-rc-sum">' +
          '<div><span class="sl-muted">到账金额</span><b class="sl-tabular">' + (valid ? esc(money(cents + bonus)) : '—') + '</b></div>' +
          (valid && bonus ? '<div class="sl-rc-sum-sub"><span>含赠送</span><span class="sl-tabular is-bonus">+' + esc(money(bonus)) + '</span></div>' : '') +
          (valid && fee ? '<div class="sl-rc-sum-sub"><span>通道手续费</span><span class="sl-tabular">+' + esc(money(fee)) + '</span></div>' : '') +
        '</div>' +
        '<div class="sl-rc-note">充值余额只能用于购买和续费套餐，<b>不支持退款或提现</b>，请按需充值。</div>' +
        '<button type="button" id="sl-rc-history" class="sl-rc-link">充值记录 ›</button>';
    }

    function payingHtml() {
      var html = '<div class="sl-rc-paying">' +
        '<div class="sl-muted" style="font-size:12.5px">应付金额</div>' +
        '<div class="sl-tabular" style="font-size:30px;font-weight:800;letter-spacing:-.5px">' + money2(trade.amount + feeOf(trade.amount)) + '</div>' +
        '<div class="sl-muted" style="font-size:12px">到账 ' + money2(trade.amount + trade.bonus_amount) + (trade.bonus_amount ? '（含赠送 ' + money2(trade.bonus_amount) + '）' : '') + '</div>' +
      '</div>';
      if (payResult && payResult.type === 0) {
        var qr = window.SLQR ? window.SLQR.toSvg(payResult.data, 188) : '';
        html += '<div class="ios-card ios-card-pad" style="text-align:center;margin-bottom:14px">' +
          '<div style="display:inline-block;padding:10px;background:#fff;border-radius:16px;box-shadow:var(--ios-shadow)">' + qr + '</div>' +
          '<div style="font-size:13.5px;font-weight:700;margin-top:10px">请使用对应 App 扫码完成支付</div>' +
          '<div class="sl-muted" style="font-size:12px;margin-top:4px">付款后自动确认到账，一般几秒内完成</div>' +
          (String(payResult.data).indexOf('http') === 0 ? '<a class="ios-btn ios-btn-tinted ios-btn-sm" style="margin-top:10px" href="' + esc(payResult.data) + '" target="_blank" rel="noopener">直接打开支付链接</a>' : '') +
        '</div>';
      } else {
        html += '<div class="ios-card ios-card-pad" style="text-align:center;margin-bottom:14px">' +
          '<div style="font-size:14.5px;font-weight:700">已生成支付页面</div>' +
          '<div class="sl-muted" style="font-size:12.5px;margin-top:6px">若没有自动打开，请点下方按钮前往支付；付款后会自动确认到账。</div>' +
          (payResult && payResult.data ? '<a class="ios-btn ios-btn-primary ios-btn-block" style="margin-top:12px" href="' + esc(payResult.data) + '" target="_blank" rel="noopener">前往支付页面 ↗</a>' : '') +
        '</div>';
      }
      html += '<div class="sl-rc-wait"><span class="sl-rc-spin" aria-hidden="true"></span>等待支付结果…</div>';
      return html;
    }

    function doneHtml() {
      return '<div class="sl-rc-done">' +
        '<div class="sl-rc-done-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>' +
        '<div style="font-size:18px;font-weight:800;margin-top:12px">充值成功</div>' +
        '<div class="sl-muted" style="font-size:13px;margin-top:4px">已到账 ' + money2(trade.amount + trade.bonus_amount) + (trade.bonus_amount ? '（含赠送 ' + money2(trade.bonus_amount) + '）' : '') + '</div>' +
        (doneBalance != null ? '<div class="sl-rc-done-bal"><span class="sl-muted">当前余额</span><b class="sl-tabular">' + money2(doneBalance) + '</b></div>' : '') +
        '<div class="sl-faint" style="font-size:12px;margin-top:10px">下单时余额会自动抵扣</div>' +
      '</div>';
    }

    function footHtml() {
      if (view === 'form') {
        var cents = amountCents();
        var valid = cents >= Number(cfg.min) && cents <= Number(cfg.max);
        var label = !cents ? '请选择充值金额' : (!valid ? '金额需在 ' + money(cfg.min) + ' – ' + money(cfg.max) + ' 之间' : '立即支付 ' + money2(cents + feeOf(cents)));
        return '<button type="button" id="sl-rc-pay" class="ios-btn ios-btn-primary ios-btn-block"' + (valid && method ? '' : ' disabled') + '>' + esc(label) + '</button>';
      }
      if (view === 'paying') {
        return '<div style="display:flex;gap:10px">' +
          '<button type="button" id="sl-rc-back" class="ios-btn ios-btn-gray" style="flex:1">← 重新选择</button>' +
          '<button type="button" id="sl-rc-paid" class="ios-btn ios-btn-tinted" style="flex:2">我已完成支付</button>' +
        '</div>';
      }
      return '<div style="display:flex;gap:10px">' +
        '<button type="button" id="sl-rc-close" class="ios-btn ios-btn-gray" style="flex:1">完成</button>' +
        '<button type="button" id="sl-rc-shop" class="ios-btn ios-btn-primary" style="flex:2">去选套餐</button>' +
      '</div>';
    }

    var root = null;
    var paintedView = null;
    function paint(keepFocusId) {
      if (!root || !document.body.contains(root)) return;
      var body = root.querySelector('.ios-sheet-body');
      body.innerHTML = view === 'form' ? formHtml() : view === 'paying' ? payingHtml() : doneHtml();
      // 切换步骤（选金额 → 付款 → 成功）时回到顶部，免得应付金额被滚出视野
      if (view !== paintedView) { body.scrollTop = 0; paintedView = view; }
      var sheet = root.querySelector('.ios-sheet');
      var foot = sheet.querySelector('.ios-sheet-foot');
      if (!foot) { foot = document.createElement('div'); foot.className = 'ios-sheet-foot'; sheet.appendChild(foot); }
      foot.innerHTML = footHtml();
      bind();
      if (keepFocusId) {
        var f = root.querySelector('#' + keepFocusId);
        if (f) { f.focus(); try { f.setSelectionRange(f.value.length, f.value.length); } catch (e) {} }
      }
    }
    // 只重画金额汇总和底部按钮，输入时不重建输入框（避免手机键盘收起）
    function paintSummary() {
      var tmp = document.createElement('div');
      tmp.innerHTML = formHtml();
      ['.sl-rc-sum', '.sl-rc-grid'].forEach(function (sel) {
        var cur = root.querySelector(sel), next = tmp.querySelector(sel);
        if (cur && next) cur.innerHTML = next.innerHTML;
      });
      var field = root.querySelector('.sl-rc-custom');
      if (field) field.classList.toggle('is-on', custom !== '');
      root.querySelector('.ios-sheet-foot').innerHTML = footHtml();
      bindAmounts();
      bindFoot();
    }
    function bindAmounts() {
      root.querySelectorAll('[data-rc-amt]').forEach(function (el) {
        el.addEventListener('click', function () {
          selected = Number(el.getAttribute('data-rc-amt'));
          custom = '';
          var inp = root.querySelector('#sl-rc-custom');
          if (inp) inp.value = '';
          paintSummary();
        });
      });
    }
    function bindFoot() {
      var pay = root.querySelector('#sl-rc-pay');
      if (pay) pay.addEventListener('click', function () { startPay(pay); });
      var back = root.querySelector('#sl-rc-back');
      if (back) back.addEventListener('click', function () { stopPoll(); view = 'form'; payResult = null; paint(); });
      var paid = root.querySelector('#sl-rc-paid');
      if (paid) paid.addEventListener('click', function () { runBusy(paid, '正在查询...', function () { return checkOnce(false); }); });
      var close = root.querySelector('#sl-rc-close');
      if (close) close.addEventListener('click', function () { closeSheet(); if (state.route === 'profile') render(); });
      var shop = root.querySelector('#sl-rc-shop');
      if (shop) shop.addEventListener('click', function () { closeSheet(); navigate('plan'); });
    }
    function bind() {
      bindAmounts();
      bindFoot();
      var inp = root.querySelector('#sl-rc-custom');
      if (inp) inp.addEventListener('input', function () {
        var v = inp.value.replace(/[^\d.]/g, '');
        var dot = v.indexOf('.');
        if (dot >= 0) v = v.slice(0, dot + 1) + v.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        if (v !== inp.value) inp.value = v;
        custom = v;
        paintSummary();
      });
      root.querySelectorAll('[data-rc-mid]').forEach(function (el) {
        function pick() { method = Number(el.getAttribute('data-rc-mid')); paint(); }
        el.addEventListener('click', pick);
        el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
      });
      var hist = root.querySelector('#sl-rc-history');
      if (hist) hist.addEventListener('click', openRechargeHistorySheet);
    }

    function startPay(btn) {
      var payWin = openPayPlaceholder();
      var cents = amountCents();
      runBusy(btn, '拉起支付中...', function () {
        // 同一金额重复点「支付」时复用刚建的充值单，不重复建单
        var ready = (trade && trade.amount === cents && view === 'form')
          ? Promise.resolve(trade)
          : api('user/recharge/save', { method: 'POST', body: { amount: cents } }).then(function (r) { trade = r.data; return trade; });
        return ready.then(function () {
          return api('user/recharge/checkout', { method: 'POST', body: { trade_no: trade.trade_no, method: method } });
        }).then(function (res) {
          payResult = res;
          if (res.type === 1 && res.data) {
            try { sessionStorage.setItem(PAYING_KEY, 'r:' + trade.trade_no); } catch (e) {}
            var opened = gotoPayWindow(payWin, res.data);
            toast(opened ? '已打开支付页面，付款后本页自动确认到账' : '如未自动打开支付页面，请点击「前往支付页面」');
          } else {
            closePayPlaceholder(payWin);
          }
          view = 'paying';
          paint();
          stopPoll();
          state.pollTimer = setInterval(function () { checkOnce(true).catch(function () {}); }, 3000);
        }).catch(function (e) { closePayPlaceholder(payWin); throw e; });
      });
    }

    openSheet('余额充值', '', function (r) {
      root = r;
      paint();
    });
  }

  function openRechargeHistorySheet() {
    openSheet('充值记录', '<div class="sl-muted" style="text-align:center;padding:24px">正在加载...</div>', function (root) {
      api('user/recharge/fetch').then(function (r) {
        var rows = Array.isArray(r.data) ? r.data : [];
        var body = root.querySelector('.ios-sheet-body');
        if (!body) return;
        body.innerHTML = rows.length ? '<div class="ios-group">' + rows.map(function (x) {
          var paid = Number(x.status) === 1;
          return '<div class="ios-row no-inset">' +
            '<div style="flex:1;min-width:0"><div class="sl-tabular" style="font-size:14.5px;font-weight:600">' + money2(x.amount) +
              (Number(x.bonus_amount) > 0 ? ' <span class="sl-rc-mini-bonus">送 ' + money2(x.bonus_amount) + '</span>' : '') + '</div>' +
            '<div class="sl-muted sl-tabular" style="font-size:11.5px">' + fmtDate(x.paid_at || x.created_at, true) + '</div></div>' +
            '<span class="ios-pill ' + (paid ? 'ios-pill-green' : 'ios-pill-orange') + '">' + (paid ? '已到账' : '待支付') + '</span>' +
          '</div>';
        }).join('') + '</div>' +
        '<div class="sl-faint" style="font-size:12px;margin:10px 2px 0">待支付的充值单付款后仍会自动到账；只显示最近 30 条</div>'
        : '<div class="sl-muted" style="text-align:center;padding:32px 0">还没有充值记录</div>';
      }).catch(function (e) { toast(e.message, true); closeSheet(); });
    });
  }

  /* 单选卡片组：替代原生 select。选项少时平铺，多于 maxInline 个时折成一行，点开底部列表 */
  function choiceGroup(name, options, value) {
    return '<div class="sl-choice" role="radiogroup" data-choice="' + esc(name) + '">' + options.map(function (o) {
      var on = o.value === value;
      return '<button type="button" role="radio" aria-checked="' + on + '" data-value="' + esc(o.value) + '" class="sl-choice-item' + (on ? ' is-on' : '') + '">' +
        (o.icon || '') + '<span class="sl-choice-text">' + esc(o.label) + '</span><span class="sl-choice-dot" aria-hidden="true"></span></button>';
    }).join('') + '</div>';
  }
  function choiceValue(root, name) {
    var on = root.querySelector('[data-choice="' + name + '"] .is-on');
    return on ? on.getAttribute('data-value') : '';
  }
  function payIcon(m) {
    var c = /支付宝|alipay/i.test(m) ? ['#1677ff', '支'] : /微信|wechat/i.test(m) ? ['#07c160', '微'] : /usdt|trc|erc/i.test(m) ? ['#26a17b', '₮'] : /银行|bank/i.test(m) ? ['#c2410c', '银'] : ['var(--ios-accent)', String(m).charAt(0)];
    return '<span class="sl-choice-ico" style="background:' + c[0] + '">' + esc(c[1]) + '</span>';
  }
  document.addEventListener('click', function (e) {
    var it = e.target.closest && e.target.closest('.sl-choice-item');
    if (!it) return;
    var g = it.parentElement;
    Array.prototype.forEach.call(g.children, function (b) { var on = b === it; b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
  });

  function openWithdrawSheet(avail) {
    var methods = (state.userConfig && state.userConfig.withdraw_methods) || ['支付宝'];
    openSheet('申请佣金提现',
      '<div style="display:grid;gap:12px">' +
        '<div class="sl-muted sl-tabular" style="font-size:13px">本次提现 ' + money2(avail) + '（全部可用佣金），提交后会生成一张工单，客服处理后打款</div>' +
        '<div class="sl-label">收款方式</div>' + choiceGroup('sl-wd-method', methods.map(function (m) { return { value: m, label: m, icon: payIcon(m) }; }), methods[0]) +
        '<input id="sl-wd-acc" class="ios-field-box" placeholder="收款账号" />' +
        '<button type="button" id="sl-wd-ok" class="ios-btn ios-btn-primary ios-btn-block">提交提现申请</button>' +
      '</div>',
      function (root) {
        root.querySelector('#sl-wd-ok').addEventListener('click', function () {
          var m = choiceValue(root, 'sl-wd-method');
          var acc = root.querySelector('#sl-wd-acc').value.trim();
          if (!acc) { toast('请输入收款账号', true); return; }
          runBusy(root.querySelector('#sl-wd-ok'), '提交中...', function () { return api('user/ticket/withdraw', { method: 'POST', body: { withdraw_method: m, withdraw_account: acc } }).then(function () {
            toast('提现申请已提交，可在工单里查看进度');
            state.tickets = null;
            closeSheet();
          }); });
        });
      });
  }

  function useInviteReward(id, type) {
    var isTopup = type === 'topup';
    confirmSheet(isTopup ? '使用流量加油包' : '使用重置卡',
      isTopup ? '加油包的流量会直接加到你当前的套餐里，用掉后不能退回。' : '你当前已用的流量会清零，套餐到期时间不变。本月可用张数减 1，用掉后不能退回。',
      isTopup ? '确认使用' : '确认清零',
      function () {
        return api('user/invite/rewards/' + (isTopup ? 'use-topup' : 'use-reset'), { method: 'POST', body: { id: Number(id) } }).then(function (r) {
          toast((r && r.data && r.data.message) || '使用成功');
          state.sub = null;
          closeSheet();
          loadRouteData('invite').then(render);
        });
      }, 'ios-btn-primary');
  }

  function loadMoreInviteRecords(btn) {
    var tab = state.inviteTab || 'all';
    var jobs = [];
    var details = state.inviteDetails || [];
    if (tab !== 'reward' && (Number(state.inviteDetailsTotal) || 0) > details.length) {
      var dp = (state.inviteDetailsPage || 1) + 1;
      jobs.push(api('user/invite/details?current=' + dp).then(function (r) {
        state.inviteDetails = details.concat(Array.isArray(r.data) ? r.data : []);
        state.inviteDetailsPage = dp;
      }));
    }
    var rw = state.inviteRewards;
    if (tab !== 'commission' && rw && (Number(rw.total) || 0) > (rw.list || []).length) {
      var rp = (state.inviteRewardsPage || 1) + 1;
      jobs.push(api('user/invite/rewards?current=' + rp).then(function (r) {
        var d = r.data || {};
        rw.list = (rw.list || []).concat(Array.isArray(d.list) ? d.list : []);
        state.inviteRewardsPage = rp;
      }));
    }
    runBusy(btn, '加载中...', function () { return Promise.all(jobs).then(function () { softRender('invite'); }); });
  }

  function renderTraffic() {
    var list = Array.isArray(state.trafficLogs) ? state.trafficLogs : [];
    return (
      '<div class="sl-stack-col">' +
        '<div style="display:flex;justify-content:space-between;align-items:center">' +
          '<h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">本月流量明细</h2>' +
          '<button type="button" data-action="go-back" class="ios-btn ios-btn-gray ios-btn-sm">返回</button>' +
        '</div>' +
        (canBuyPack(state.sub) ? (function () {
          var s = state.sub;
          var left = Math.max(0, (Number(s.transfer_enable) || 0) - (Number(s.u) || 0) - (Number(s.d) || 0));
          var f = trafficForecast();
          return '<div class="ios-card ios-card-pad sl-tp-entry">' +
            '<div style="flex:1;min-width:0"><div class="sl-muted" style="font-size:12.5px">本期剩余流量</div>' +
              '<strong class="sl-tabular" style="font-size:20px">' + gb(left) + '</strong>' +
              '<div class="sl-muted" style="font-size:12px;margin-top:2px">' + (f && f.level === 'short' ? esc(forecastShortText(f)) : f && f.level === 'ok' && f.end_at ? '按近期用量，本期够用' : '不够用可以随时加') + '</div></div>' +
            '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-traffic-pack>买加油包</button>' +
          '</div>';
        })() : '') +
        (list.length ? (function () {
          var month = trafficByDay(list);
          var sum = month.reduce(function (a, r) { return a + r.total; }, 0);
          return '<div class="ios-card ios-card-pad">' +
            '<div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px"><strong style="font-size:15px">本月每日流量</strong><span class="sl-muted sl-tabular" style="font-size:12.5px">合计 ' + gb(sum) + '</span></div>' +
            '<div style="margin-top:14px">' + trafficBarsHtml(month, 120, month.length > 10 ? 5 : 0) + '</div>' +
            '<div class="sl-faint" style="font-size:11.5px;margin-top:8px">已按节点倍率计算；悬停或点按柱子查看当天数值</div>' +
          '</div>';
        })() : '') +
        '<div class="ios-group">' +
          (list.length ? list.map(function (l) {
            var totalDay = (Number(l.u) || 0) + (Number(l.d) || 0);
            return '<div class="ios-row no-inset">' +
              '<div style="flex:1"><div style="font-size:14px;font-weight:600">' + fmtDate(l.record_at, false) + '</div><div class="sl-muted" style="font-size:12px">↑ ' + gb(l.u) + ' · ↓ ' + gb(l.d) + ' · 倍率 ' + esc(l.server_rate || 1) + 'x</div></div>' +
              '<strong class="sl-tabular">' + gb(totalDay) + '</strong>' +
            '</div>';
          }).join('') : '<div class="ios-row no-inset"><span class="sl-muted">本月暂无流量消耗记录</span></div>') +
        '</div>' +
      '</div>'
    );
  }

  function renderKnowledgeListItems() {
    var groups = state.knowledge && typeof state.knowledge === 'object' ? state.knowledge : {};
    var q = state.knowledgeSearch.trim().toLowerCase();
    var cats = Object.keys(groups);
    var blocks = cats.map(function (cat) {
      var items = (groups[cat] || []).filter(function (a) {
        return !q || String(a.title || '').toLowerCase().indexOf(q) !== -1;
      });
      if (!items.length) return '';
      return '<div><div class="ios-section-title">' + esc(cat) + '</div><div class="ios-group">' +
        items.map(function (a) {
          return '<div class="ios-row ios-row-clickable no-inset" data-kb-id="' + esc(a.id) + '">' +
            '<div style="flex:1;min-width:0"><div style="font-size:14.5px;font-weight:600">' + esc(a.title) + '</div><div class="sl-muted" style="font-size:12px">更新于 ' + fmtDate(a.updated_at, false) + '</div></div>' +
            '<span class="sl-faint">›</span>' +
          '</div>';
        }).join('') +
      '</div></div>';
    }).filter(Boolean);
    return blocks.length ? blocks.join('') : '<div class="ios-card ios-card-pad sl-muted" style="text-align:center">暂无匹配的使用文档</div>';
  }

  function renderKnowledge() {
    return (
      '<div class="sl-stack-col">' +
        '<div><h2 class="sl-view-title" style="margin:0;font-size:22px;font-weight:700">使用文档</h2><div class="sl-muted" style="font-size:13px">客户端下载、导入步骤与常见问题</div></div>' +
        '<input id="sl-kb-search" class="ios-field-box" placeholder="搜索文档关键字..." value="' + esc(state.knowledgeSearch) + '" />' +
        '<div id="sl-kb-list" class="sl-stack-col">' + renderKnowledgeListItems() + '</div>' +
      '</div>'
    );
  }

  function loadSessions() {
    return api('user/getActiveSession').then(function (r) { state.sessions = Array.isArray(r.data) ? r.data : []; });
  }

  // 接口已按最近使用倒序；老接口没有 is_current 时退回「最近使用的就是本机」
  function sortedSessions(list) {
    function ts(v) { if (!v) return 0; var n = Number(v); if (!isNaN(n)) return n > 1e12 ? n : n * 1000; var d = Date.parse(v); return isNaN(d) ? 0 : d; }
    var out = list.slice().sort(function (a, b) { return ts(b.last_used_at || b.created_at) - ts(a.last_used_at || a.created_at); });
    if (out.length && !out.some(function (x) { return x.is_current; })) out[0] = Object.assign({}, out[0], { is_current: true });
    return out;
  }

  function profileRow(attr, bg, icon, label, valueHtml) {
    return '<div class="ios-row ios-row-clickable" ' + attr + ' role="button" tabindex="0"><div class="ios-badge-icon" style="background:' + bg + '">' + icon + '</div>' +
      '<span style="flex:1;font-size:14.5px;font-weight:500">' + label + '</span>' + (valueHtml || '') + '<span class="sl-faint">›</span></div>';
  }
  function accountPlanPill() {
    var s = state.sub || {};
    var pst = planState();
    if (pst === 'none') return '<span class="ios-pill ios-pill-gray">未订阅</span>';
    if (pst === 'expired') return '<span class="ios-pill ios-pill-red">' + esc(s.plan.name) + ' · 已过期</span>';
    var left = s.expired_at ? Math.max(0, Math.ceil((Number(s.expired_at) * 1000 - Date.now()) / 86400000)) : null;
    return '<span class="ios-pill ios-pill-green">' + esc(s.plan.name) + (left != null ? ' · 剩 ' + left + ' 天' : ' · 长期有效') + '</span>';
  }

  function renderProfile() {
    var info = state.info || {};
    var isDark = document.documentElement.getAttribute('data-sl-theme') === 'dark';
    var sessions = Array.isArray(state.sessions) ? state.sessions : [];
    var pendingCount = Array.isArray(state.stat) ? Number(state.stat[0]) || 0 : 0;
    var inviteCount = (state.invite && Array.isArray(state.invite.stat)) ? state.invite.stat[0] : (Array.isArray(state.stat) ? state.stat[2] : 0);
    // 「余额充值」行右侧只放最低一档赠送，长了会挤掉标题
    var packLeft = Number(((state.sub || {}).traffic_pack || {}).remaining) || 0;
    var rcPromo = rechargeOn() ? rechargeBonusText({ bonus: (state.recharge.bonus || []).slice(0, 1) }) : '';

    return (
      '<div class="sl-stack-col">' +
        // 账户卡：头像、邮箱、套餐状态，余额 / 可用佣金 / 已邀请三格
        '<div class="ios-card sl-acc">' +
          '<div class="sl-acc-top">' +
            '<div class="sl-acc-av" aria-hidden="true">' + esc((info.email || 'S').charAt(0).toUpperCase()) + '</div>' +
            '<div style="flex:1;min-width:0">' +
              '<div class="sl-acc-mail">' + esc(info.email || '已登录用户') + '</div>' +
              '<div style="margin-top:4px">' + accountPlanPill() + '</div>' +
            '</div>' +
          '</div>' +
          '<div class="sl-acc-stats sl-tabular">' +
            (rechargeOn()
              ? '<button type="button" data-recharge><b>' + money(info.balance) + '</b><span>账户余额 <em class="sl-acc-cta">充值</em></span></button>'
              : '<div><b>' + money(info.balance) + '</b><span>账户余额</span></div>') +
            '<button type="button" data-nav="invite"><b>' + money(info.commission_balance) + '</b><span>可用佣金</span></button>' +
            '<button type="button" data-nav="invite"><b>' + esc(inviteCount) + '</b><span>已邀请</span></button>' +
          '</div>' +
        '</div>' +

        '<div><div class="ios-section-title">常用</div><div class="ios-group">' +
          profileRow('data-api-go', 'var(--ios-accent)', ICONS.spark, '星屿 API', '<span class="sl-row-val">一键登录</span>') +
          profileRow('data-nav="order"', 'var(--ios-accent)', ICONS.receipt, '我的订单', pendingCount ? '<span class="sl-row-val is-warn">' + pendingCount + ' 笔待支付</span>' : '') +
          (packOpen() ? profileRow('data-nav="traffic-pack"', 'var(--ios-orange)', ICONS.bolt, '流量加油包', packLeft > 0 ? '<span class="sl-row-val sl-tabular">剩 ' + gb(packLeft) + '</span>' : '') : '') +
          profileRow('data-nav="activity"', '#b8533b', ICONS.star, '活动中心', activityList().some(function (a) { return activityStatus(a) === 'ongoing'; }) ? '<span class="sl-row-val">' + activityList().filter(function (a) { return activityStatus(a) === 'ongoing'; }).length + ' 个进行中</span>' : '') +
          profileRow('data-nav="invite"', 'var(--ios-green)', ICONS.gift, '邀请返佣与提现') +
          (rechargeOn() ? profileRow('data-recharge', '#0f9d58', ICONS.yuan, '余额充值', rcPromo ? '<span class="sl-row-val is-ok">' + esc(rcPromo) + '</span>' : '') : '') +
          profileRow('id="sl-gift-btn"', 'var(--ios-orange)', ICONS.wallet, '礼品卡兑换') +
          profileRow('data-nav="traffic"', 'var(--ios-teal)', ICONS.chart, '本月流量明细') +
          profileRow('data-nav="knowledge"', 'var(--ios-indigo)', ICONS.book, '使用文档与教程') +
          (capacityOn() ? profileRow('data-nav="scale"', 'var(--ios-teal)', ICONS.people, '用户规模', '<span class="sl-row-val' + (state.capacity.full ? ' is-warn' : '') + '">' + esc(capacityShort()) + '</span>') : '') +
        '</div></div>' +

        // 通知
        '<div><div class="ios-section-title">通知</div><div class="ios-group">' +
          (telegramEnabled() ? profileRow('id="sl-tg-btn"', '#229ed9', ICONS.send, '绑定 Telegram', info.telegram_id ? '<span class="sl-row-val is-ok">已绑定</span>' : '<span class="sl-row-val"><i class="sl-dot-red" aria-hidden="true"></i>未绑定</span>') : '') +
          '<div class="ios-row">' +
            '<div class="ios-badge-icon" style="background:var(--ios-orange)">' + ICONS.bell + '</div>' +
            '<div style="flex:1"><div style="font-size:14.5px;font-weight:500">到期提醒</div><div class="sl-muted" style="font-size:12px">' + (info.telegram_id ? '邮件 + Telegram' : '邮件') + '</div></div>' +
            '<button type="button" data-pref="remind_expire" role="switch" aria-checked="' + !!info.remind_expire + '" aria-label="到期提醒" class="ios-switch ' + (info.remind_expire ? 'is-on' : '') + '"></button>' +
          '</div>' +
          '<div class="ios-row">' +
            '<div class="ios-badge-icon" style="background:var(--ios-orange)">' + ICONS.gauge + '</div>' +
            '<div style="flex:1"><div style="font-size:14.5px;font-weight:500">流量耗尽邮件提醒</div></div>' +
            '<button type="button" data-pref="remind_traffic" role="switch" aria-checked="' + !!info.remind_traffic + '" aria-label="流量耗尽邮件提醒" class="ios-switch ' + (info.remind_traffic ? 'is-on' : '') + '"></button>' +
          '</div>' +
        '</div></div>' +

        // Appearance Group
        '<div><div class="ios-section-title">外观</div><div class="ios-group">' +
          '<div class="ios-row" style="flex-wrap:wrap;row-gap:8px">' +
            '<div class="ios-badge-icon" style="background:var(--ios-accent)">' + (isDark ? ICONS.moon : ICONS.sun) + '</div>' +
            '<div style="flex:1;min-width:120px"><div style="font-size:14.5px;font-weight:500">深浅模式</div><div class="sl-muted" style="font-size:12px">' + (themeMode() === 'auto' ? '跟随系统，当前为' + (isDark ? '深色' : '浅色') : '已固定为' + (isDark ? '深色' : '浅色')) + '</div></div>' +
            '<div class="ios-seg" role="radiogroup" aria-label="外观模式">' +
              [['auto', '跟随系统'], ['light', '浅色'], ['dark', '深色']].map(function (m) {
                var on = themeMode() === m[0];
                return '<button type="button" role="radio" aria-checked="' + on + '" data-theme-mode="' + m[0] + '" class="' + (on ? 'is-active' : '') + '">' + m[1] + '</button>';
              }).join('') +
            '</div>' +
          '</div>' +
        '</div></div>' +

        // Security Group
        '<div><div class="ios-section-title">安全与账号</div><div class="ios-group">' +
          profileRow('data-nav="devices"', 'var(--ios-teal)', ICONS.laptop, '登录设备', sessions.length ? '<span class="sl-row-val">' + sessions.length + ' 台</span>' : '') +
          '<div class="ios-row ios-row-clickable" id="sl-pwd-btn"><div class="ios-badge-icon" style="background:var(--ios-indigo)">' + ICONS.key + '</div><span style="flex:1;font-size:14.5px;font-weight:500">修改登录密码</span><span class="sl-faint">›</span></div>' +
          '<div class="ios-row ios-row-clickable" id="sl-reset-sub"><div class="ios-badge-icon" style="background:var(--ios-red)">' + ICONS.refresh + '</div><div style="flex:1"><div style="font-size:14.5px;font-weight:500">重置订阅链接与 UUID</div><div class="sl-muted" style="font-size:12px">订阅链接泄露时使用</div></div><span class="sl-faint">›</span></div>' +
          '<div class="ios-row ios-row-clickable" id="sl-logout-btn"><div class="ios-badge-icon" style="background:#8e8e93">' + ICONS.logout + '</div><span style="flex:1;font-size:14.5px;font-weight:600;color:var(--ios-red)">退出登录</span></div>' +
        '</div></div>' +

      '</div>'
    );
  }

  /* -------------------- 用户规模 -------------------- */
  // 人数没到后台设的公开阈值时接口不给具体数字（show_numbers=false），只说名额充足
  function capacityShort() {
    var c = state.capacity || {};
    if (c.full) return '已满员';
    if (c.show_numbers) return c.total + ' / ' + c.limit;
    return '名额充足';
  }

  function capacityStoreBannerHtml() {
    if (!capacityOn()) return '';
    var c = state.capacity;
    if (c.full) {
      var text = capacityBuyBlocked()
        ? (c.reason === 'manual' ? '名额暂时关闭' : '付费用户已满 ' + c.limit + ' 人') + '，暂时不能开通新订阅。有用户到期不续、空出名额时会重新开放。'
        : (c.reason === 'manual' ? '新用户注册暂时关闭' : '付费用户已满 ' + c.limit + ' 人，新用户注册已关闭') + '。你是老用户，续费、升级都不受影响。';
      return '<div class="sl-sub-alert is-warn" role="status">' +
        '<span class="sl-sub-alert-icon" aria-hidden="true">' + ICONS.people + '</span>' +
        '<span class="sl-sub-alert-text">' + esc(text) + '</span>' +
        '<button type="button" class="ios-btn ios-btn-sm sl-sub-alert-btn" data-nav="scale">查看</button>' +
      '</div>';
    }
    return '<button type="button" class="sl-cap-strip" data-nav="scale">' +
      '<span class="sl-cap-strip-ic" aria-hidden="true">' + ICONS.people + '</span>' +
      '<span class="sl-cap-strip-t">' + (c.show_numbers
        ? '付费用户 <b class="sl-tabular">' + esc(c.total) + ' / ' + esc(c.limit) + '</b>，还剩 ' + esc(c.remaining) + ' 个名额'
        : '小团队只服务 ' + esc(c.limit) + ' 位付费用户，<b>名额充足</b>') + '</span>' +
      '<span class="sl-cap-strip-more">了解 ›</span>' +
    '</button>';
  }

  function capacityLetterHtml(limit) {
    var name = esc(siteTitle());
    return '<p>我们是个小团队。说实话，我们承担不了太多用户的使用：人一多，客服跟不上，线路也会挤，最后对谁都不好。</p>' +
      '<p>所以' + name + '只做到 <strong>' + esc(limit) + ' 个付费用户</strong>。满了就自动关闭新用户注册；之后如果有用户到期不再续费、空出名额，会重新开放。</p>' +
      '<p>已经在用的用户不用担心：<strong>续费永远不受影响</strong>，到期前我们也会留充足的时间提醒你续费。</p>' +
      '<p>页面上的数字是实时统计的，多少就是多少。谢谢每一个信任' + name + '的人。</p>';
  }

  function renderScale() {
    var c = state.capacity || {};
    if (!c.enable) {
      return '<div class="ios-card ios-card-pad sl-muted" style="text-align:center">这个页面暂未开放</div>';
    }
    var pct = c.show_numbers && c.limit ? Math.min(100, Math.round(c.total / c.limit * 1000) / 10) : 0;
    var stat = c.show_numbers
      ? '<div class="sl-scale-num sl-tabular">' + esc(c.total) + '<small>/ ' + esc(c.limit) + '</small></div>' +
        '<div class="sl-scale-bar" role="progressbar" aria-label="付费用户名额" aria-valuemin="0" aria-valuemax="' + esc(c.limit) + '" aria-valuenow="' + esc(c.total) + '"><i style="width:' + pct + '%"></i></div>' +
        '<div class="sl-scale-split">' +
          '<div><span>精品线路套餐</span><b class="sl-tabular">' + esc(c.premium) + '<small>人</small></b></div>' +
          '<div><span>普通线路套餐</span><b class="sl-tabular">' + esc(c.normal) + '<small>人</small></b></div>' +
        '</div>'
      : '<div class="sl-scale-num is-text">名额充足</div>';
    var stateHtml = c.full
      ? '<div class="sl-scale-state is-full"><i aria-hidden="true"></i><span><b>注册暂时关闭</b>' +
          esc(c.reason === 'manual' ? '有空缺时会重新开放。' : '已满 ' + c.limit + ' 人，有空缺时会重新开放。') +
          (c.returning ? '你是老用户，续费、升级不受影响。' : '') + '</span></div>'
      : '<div class="sl-scale-state"><i aria-hidden="true"></i><span><b>开放注册中</b>' + (c.show_numbers ? '还剩 ' + esc(c.remaining) + ' 个名额' : '') + '</span></div>';
    return '<div class="sl-stack-col sl-scale">' +
      '<div class="sl-dev-intro">' +
        '<h2 class="sl-view-title">用户规模</h2>' +
        '<p class="sl-muted">小团队只服务 ' + esc(c.limit) + ' 位付费用户，人数实时统计。</p>' +
      '</div>' +
      '<div class="ios-card sl-scale-card">' +
        '<div class="sl-scale-label">当前付费用户</div>' + stat + stateHtml +
      '</div>' +
      '<div class="ios-card sl-scale-letter">' + capacityLetterHtml(c.limit) + '</div>' +
      '<p class="sl-scale-foot">只统计在订的付费用户，一人算一个；到期没续费、测试账号不算。数字每分钟更新。</p>' +
    '</div>';
  }

  /* -------------------- 登录设备 -------------------- */
  var DEVICE_LIST_LIMIT = 8;

  function deviceIcon(sess) {
    var d = sess.device || {};
    if (d.type === 'phone') return /android|鸿蒙/i.test(d.os || '') || (d.os && !/iPhone/.test(d.os)) ? ICONS.android : ICONS.phone;
    if (d.type === 'tablet') return ICONS.tablet;
    if (d.type === 'desktop') return ICONS.laptop;
    if (d.type === 'app') return ICONS.bolt;
    return ICONS.globe;
  }
  function deviceName(sess) {
    var d = sess.device || {};
    if (d.label) return d.label;
    return '登录设备 #' + sess.id;
  }
  function deviceAgo(ts) {
    var ms = Number(ts) > 1e12 ? Number(ts) : Number(ts) * 1000;
    if (!ms) return '';
    var diff = (Date.now() - ms) / 1000;
    if (diff < 120) return '刚刚活跃';
    if (diff < 3600) return Math.floor(diff / 60) + ' 分钟前活跃';
    if (diff < 86400) return Math.floor(diff / 3600) + ' 小时前活跃';
    if (diff < 30 * 86400) return Math.floor(diff / 86400) + ' 天前活跃';
    if (diff < 365 * 86400) return Math.floor(diff / (30 * 86400)) + ' 个月前活跃';
    return '一年多没用过';
  }
  function deviceIsStale(sess) {
    var ts = Number(sess.last_used_at || sess.created_at);
    return ts > 0 && (Date.now() / 1000 - ts) > 30 * 86400;
  }
  function deviceWhere(sess) {
    var bits = [];
    if (sess.region) bits.push(esc(sess.region));
    if (sess.ip) bits.push('<span class="sl-tabular">' + esc(sess.ip) + '</span>');
    return bits.join('<i class="sl-dev-sep" aria-hidden="true">·</i>');
  }

  function renderDeviceRow(sess) {
    var known = sess.has_device_info !== false && !!(sess.device || sess.ip);
    var where = deviceWhere(sess);
    return '<div class="sl-dev-row">' +
      '<div class="sl-dev-ico' + (known ? '' : ' is-unknown') + '" aria-hidden="true">' + deviceIcon(sess) + '</div>' +
      '<div class="sl-dev-body">' +
        '<div class="sl-dev-name">' + esc(known ? deviceName(sess) : '未知设备') +
          (deviceIsStale(sess) ? ' <span class="ios-pill ios-pill-gray sl-dev-pill">长期未用</span>' : '') + '</div>' +
        (known
          ? (where ? '<div class="sl-dev-meta">' + where + '</div>' : '')
          : '<div class="sl-dev-meta">升级前登录的，没有记录设备信息</div>') +
        '<div class="sl-dev-meta is-faint">' + esc(deviceAgo(sess.last_used_at || sess.created_at)) + '<i class="sl-dev-sep" aria-hidden="true">·</i>' + esc(fmtDate(sess.created_at)) + ' 登录</div>' +
      '</div>' +
      '<button type="button" class="ios-btn ios-btn-danger ios-btn-sm sl-dev-kick" data-kick-session="' + esc(sess.id) + '" aria-label="下线 ' + esc(known ? deviceName(sess) : '未知设备') + '">下线</button>' +
    '</div>';
  }

  function renderDevices() {
    var list = sortedSessions(Array.isArray(state.sessions) ? state.sessions : []);
    var current = list.filter(function (x) { return x.is_current; })[0] || null;
    var others = list.filter(function (x) { return !x.is_current; });
    var shown = state.devicesExpanded ? others : others.slice(0, DEVICE_LIST_LIMIT);
    var currentWhere = current ? deviceWhere(current) : '';

    var html = '<div class="sl-stack-col sl-dev">' +
      '<div class="sl-dev-intro">' +
        '<h2 class="sl-view-title">登录设备</h2>' +
        '<p class="sl-muted">这些设备正登录着你的账号。认不出来的，直接下线。</p>' +
      '</div>';

    if (current) {
      html += '<div class="ios-card sl-dev-current">' +
        '<div class="sl-dev-ico is-current" aria-hidden="true">' + deviceIcon(current) + '</div>' +
        '<div class="sl-dev-body">' +
          '<div class="sl-dev-kicker"><i class="sl-dev-live" aria-hidden="true"></i>当前设备</div>' +
          '<div class="sl-dev-name is-lg">' + esc(current.device ? deviceName(current) : '这台设备') + '</div>' +
          (currentWhere ? '<div class="sl-dev-meta">' + currentWhere + '</div>' : '') +
          '<div class="sl-dev-meta is-faint">' + esc(fmtDate(current.created_at, true)) + ' 登录</div>' +
        '</div>' +
      '</div>';
    }

    if (others.length) {
      html += '<div>' +
        '<div class="ios-section-title sl-dev-head"><span>其他设备 · ' + others.length + '</span></div>' +
        '<div class="ios-group sl-dev-list">' + shown.map(renderDeviceRow).join('') + '</div>' +
        (others.length > shown.length
          ? '<button type="button" class="sl-dev-more" id="sl-dev-more">还有 ' + (others.length - shown.length) + ' 台，全部显示</button>'
          : '') +
      '</div>' +
      '<button type="button" class="ios-btn ios-btn-danger ios-btn-block sl-dev-kickall" id="sl-dev-kickall">' + ICONS.logout + '下线其他所有设备</button>';
    } else {
      html += '<div class="ios-card sl-dev-empty">' +
        '<div class="sl-dev-empty-ico" aria-hidden="true">' + ICONS.shield + '</div>' +
        '<div class="sl-dev-empty-t">只有这台设备在登录</div>' +
        '<div class="sl-muted">在别的手机或电脑登录后，会出现在这里</div>' +
      '</div>';
    }

    html += '<div class="sl-dev-tip">' +
        '<div class="sl-dev-tip-ico" aria-hidden="true">' + ICONS.key + '</div>' +
        '<div class="sl-dev-tip-body"><b>看到陌生设备？</b><p>先把它下线，再修改登录密码。改密码后，除本机以外的设备都会自动退出。</p></div>' +
        '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" id="sl-dev-pwd">改密码</button>' +
      '</div>' +
    '</div>';
    return html;
  }

  function bindDevicesEvents() {
    var more = document.getElementById('sl-dev-more');
    if (more) more.addEventListener('click', function () { state.devicesExpanded = true; softRender('devices'); });
    var pwd = document.getElementById('sl-dev-pwd');
    if (pwd) pwd.addEventListener('click', openPasswordSheet);
    var all = document.getElementById('sl-dev-kickall');
    if (all) {
      all.addEventListener('click', function () {
        var n = (state.sessions || []).filter(function (x) { return !x.is_current; }).length;
        confirmSheet('下线其他所有设备', '除了这台设备，其余 ' + n + ' 台设备都会立即退出登录，需要重新输入密码才能登录。', '全部下线', function () {
          return api('user/removeOtherSessions', { method: 'POST', body: {} }).then(function () {
            closeSheet();
            toast('其他设备已全部下线');
            return loadSessions().then(function () { softRender(state.route); });
          });
        });
      });
    }
  }

  /* -------------------- 活动（首页「限时活动」票券、活动中心、活动详情） -------------------- */
  // 配色键与后台 admin-ui/src/pages/content/activityShared.tsx 的 ACTIVITY_COLORS 一致
  var ACTIVITY_COLORS = {
    sunset: ['linear-gradient(150deg,#b85136 0%,#8f3526 100%)', '#a9442c'],
    ocean: ['linear-gradient(150deg,#1d4e7a 0%,#123152 100%)', '#1c4f7c'],
    mint: ['linear-gradient(150deg,#1c6b5a 0%,#12473d 100%)', '#1a6656'],
    amber: ['linear-gradient(150deg,#b57824 0%,#875615 100%)', '#a66d1e'],
    violet: ['linear-gradient(150deg,#3d365c 0%,#26213d 100%)', '#48406b'],
    rose: ['linear-gradient(150deg,#9c3e55 0%,#72293c 100%)', '#943a50'],
    slate: ['linear-gradient(150deg,#3a4654 0%,#232b35 100%)', '#3c4857']
  };
  var ACTIVITY_TYPES = { coupon: '优惠', invite: '邀请', giftcard: '礼品卡', node: '新节点', general: '活动' };
  var ACTIVITY_POPUP_KEY = 'SL_ACTIVITY_POPUP';

  function activityColor(a) { return ACTIVITY_COLORS[a && a.color] || ACTIVITY_COLORS.sunset; }

  // 状态以本地时间实时计算（接口给的是加载那一刻的状态，页面开久了会过时）
  function activityStatus(a) {
    var now = Date.now() / 1000;
    if (Number(a.start_at) > now) return 'upcoming';
    if (a.end_at && Number(a.end_at) <= now) return 'ended';
    return 'ongoing';
  }

  function activityLeftText(a) {
    var st = activityStatus(a);
    if (st === 'upcoming') {
      var d = new Date(Number(a.start_at) * 1000);
      return (d.getMonth() + 1) + ' 月 ' + d.getDate() + ' 日开始';
    }
    if (st === 'ended') return '已结束';
    if (!a.end_at) return '长期有效';
    var s = Math.max(0, Number(a.end_at) - Date.now() / 1000);
    var days = Math.floor(s / 86400);
    var hours = Math.floor((s % 86400) / 3600);
    if (days >= 3) return '剩 ' + days + ' 天';
    if (days >= 1) return '剩 ' + days + ' 天 ' + hours + ' 时';
    if (hours >= 1) return '剩 ' + hours + ' 小时';
    return '剩 ' + Math.max(1, Math.floor(s / 60)) + ' 分钟';
  }

  function activityList() { return Array.isArray(state.activities) ? state.activities : []; }
  function findActivity(id) { return activityList().find(function (a) { return String(a.id) === String(id); }) || null; }

  function activityHasCta(a) { return activityStatus(a) === 'ongoing' && a.action_type && a.action_type !== 'none' && !!a.action_text; }

  function activityTicketHtml(a, opts) {
    opts = opts || {};
    var c = activityColor(a);
    var st = activityStatus(a);
    return (
      '<button type="button" class="sl-act-ticket' + (st === 'ended' ? ' is-ended' : '') + (opts.wide ? ' is-wide' : '') + '" data-action="open-activity" data-activity-id="' + esc(a.id) + '">' +
        '<span class="sl-act-stub" style="background:' + c[0] + '"><b>' + esc(a.badge_value || '惠') + '</b>' + (a.badge_unit ? '<span>' + esc(a.badge_unit) + '</span>' : '') + '</span>' +
        '<span class="sl-act-main">' +
          '<span class="sl-act-info">' +
            '<span class="sl-act-type" style="color:' + c[1] + ';background:' + c[1] + '1f">' + esc(ACTIVITY_TYPES[a.type] || '活动') + '</span>' +
            '<span class="sl-act-title">' + esc(a.title) + '</span>' +
            (opts.sub && a.subtitle ? '<span class="sl-act-sub">' + esc(a.subtitle) + '</span>' : '') +
          '</span>' +
          '<span class="sl-act-row">' +
            '<span class="sl-act-left is-' + st + '">' + ICONS.clock + esc(activityLeftText(a)) + '</span>' +
            (activityHasCta(a) ? '<span class="sl-act-btn" style="background:' + c[1] + '">' + esc(a.action_text) + '</span>' : '') +
          '</span>' +
        '</span>' +
      '</button>'
    );
  }

  // 首页「限时活动」：进行中且勾了「首页展示」的活动，一排横滑票券；没有就整块不显示
  function renderHomeActivities() {
    var list = activityList().filter(function (a) { return a.home && activityStatus(a) === 'ongoing'; }).slice(0, 8);
    var checkinRow = renderHomeCheckin();
    var lotteryTicket = lotteryVisible() && state.lottery.running ? lotteryTicketHtml({}) : '';
    if (!list.length && !checkinRow && !lotteryTicket) return '';
    var cnt = list.length + (lotteryTicket ? 1 : 0);
    var total = activityList().filter(function (a) { return activityStatus(a) !== 'ended'; }).length;
    return (
      '<section class="sl-act-home" aria-label="限时活动">' +
        '<div class="sl-act-sec"><b>' + (cnt ? '限时活动' : '每日签到') + '</b><button type="button" data-nav="activity">活动中心' + (total > list.length ? ' ' + total : '') + ' ›</button></div>' +
        checkinRow +
        (cnt ?
          '<div class="sl-act-scroll' + (cnt === 1 ? ' is-single' : '') + '">' +
            (lotteryTicket ? lotteryTicketHtml({ wide: cnt === 1 }) : '') +
            list.map(function (a) { return activityTicketHtml(a, { wide: cnt === 1 }); }).join('') +
          '</div>' : '') +
      '</section>'
    );
  }

  /* ---- 幸运抽奖 ---- */
  function lotteryVisible() {
    var l = state.lottery;
    if (!l || !l.enable || !(l.prizes || []).length) return false;
    var now = Date.now() / 1000;
    return !(l.end_at && l.end_at <= now);
  }

  function lotteryTimeText(l) {
    var now = Date.now() / 1000;
    if (l.start_at && l.start_at > now) return activityLeftText({ start_at: l.start_at, end_at: l.end_at });
    if (!l.end_at) return '长期有效';
    var d = new Date(l.end_at * 1000);
    return (d.getMonth() + 1) + ' 月 ' + d.getDate() + ' 日 ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()) + ' 结束';
  }
  function pad2(n) { return n < 10 ? '0' + n : String(n); }

  function lotteryTicketHtml(opts) {
    var l = state.lottery;
    var c = ACTIVITY_COLORS.violet;
    var left = l.chance ? l.chance.left : 0;
    var upcoming = l.start_at && l.start_at > Date.now() / 1000;
    var sub = (l.free_per_day ? '每天 ' + l.free_per_day + ' 次免费' : '签到、下单可得抽奖机会') + '，' + lotteryTopPrize(l);
    return (
      '<button type="button" class="sl-act-ticket' + (opts.wide ? ' is-wide' : '') + '" data-nav="lottery">' +
        '<span class="sl-act-stub" style="background:' + c[0] + '"><b>×' + esc(upcoming ? 0 : left) + '</b><span>次机会</span></span>' +
        '<span class="sl-act-main">' +
          '<span class="sl-act-info">' +
            '<span class="sl-act-type" style="color:' + c[1] + ';background:' + c[1] + '1f">抽奖</span>' +
            '<span class="sl-act-title">' + esc(l.title || '幸运抽奖') + '</span>' +
            (opts.sub ? '<span class="sl-act-sub">' + esc(sub) + '</span>' : '') +
          '</span>' +
          '<span class="sl-act-row">' +
            '<span class="sl-act-left is-' + (upcoming ? 'upcoming' : 'ongoing') + '">' + ICONS.clock + esc(l.end_at || upcoming ? activityLeftText({ start_at: l.start_at || 0, end_at: l.end_at }) : '长期有效') + '</span>' +
            (upcoming ? '' : '<span class="sl-act-btn" style="background:' + c[1] + '">去抽奖</span>') +
          '</span>' +
        '</span>' +
      '</button>'
    );
  }

  // 抽奖格子的线性图标（流量、会员时长、优惠券、余额、谢谢参与）
  var LOTTERY_ICONS = {
    traffic: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 4v14M3.5 14.5 7 18l3.5-3.5M17 20V6M13.5 9.5 17 6l3.5 3.5"/></svg>',
    days: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5z"/></svg>',
    coupon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z"/><path d="M14 6v12" stroke-dasharray="2 2"/></svg>',
    balance: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="13" rx="3"/><path d="M3 10h18M16 15h2"/></svg>',
    none: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M8.5 14.5c1 1.2 2.1 1.8 3.5 1.8s2.5-.6 3.5-1.8M9 9.5h.01M15 9.5h.01"/></svg>'
  };
  var LOTTERY_LABELS = { traffic: '抵扣流量', days: '会员时长', coupon: '优惠券', balance: '余额' };

  // 格子主文字：「10 GB」「7 天」「8 折」「¥5」
  function lotteryValueText(p) {
    var big = lotteryPrizeBig(p);
    return big[0] + (big[1] ? ' ' + big[1] : '');
  }

  function lotteryPrizeBig(p) {
    if (!p) return ['谢谢', '', '参与'];
    var v = Number(p.value) || 0;
    if (p.type === 'traffic') return v >= 1024 ? [String(Math.round(v / 102.4) / 10), 'GB', '抵扣流量'] : [String(v), 'MB', '抵扣流量'];
    if (p.type === 'days') return [String(v), '天', '会员'];
    if (p.type === 'balance') return ['¥' + (Math.round(v) / 100), '', '余额'];
    if (p.type === 'coupon') {
      if (Number(p.coupon_type) === 1) return ['¥' + (Math.round(v) / 100), '', '优惠券'];
      var z = (100 - v) / 10;
      return [String(z).replace(/\.0$/, ''), '折', '优惠券'];
    }
    return [p.name, '', ''];
  }

  function lotteryTopPrize(l) {
    var ps = (l.prizes || []).filter(function (p) { return !p.sold_out; }).sort(function (a, b) {
      var rank = { days: 3, traffic: 2, coupon: 1, balance: 0 };
      return (rank[b.type] || 0) - (rank[a.type] || 0) || b.value - a.value;
    });
    if (!ps.length) return '好礼等你拿';
    var big = lotteryPrizeBig(ps[0]);
    return '最高 ' + big[0] + big[1] + big[2];
  }

  // 稀有度（后端按中奖概率自动分档）
  var LOTTERY_RARITY = { common: '普通', rare: '稀有', epic: '史诗', legendary: '传说' };
  function lotteryPrizeById(id) {
    if (!id) return null;
    return (state.lottery && state.lottery.prizes || []).find(function (x) { return x.id === id; }) || null;
  }
  function lotteryRarity(p) { return p && LOTTERY_RARITY[p.rarity] ? p.rarity : ''; }
  function lotteryTagHtml(p) {
    var r = lotteryRarity(p);
    return r ? '<em class="sl-lt-tag r-' + r + '">' + LOTTERY_RARITY[r] + '</em>' : '';
  }

  // 两种玩法：翻牌 / 九宫格，共用次数和奖池；记住用户上次选的
  var LOTTERY_MODE_KEY = 'SL_LOTTERY_MODE';
  function lotteryMode() {
    try { return localStorage.getItem(LOTTERY_MODE_KEY) === 'grid' ? 'grid' : 'flip'; } catch (e) { return 'flip'; }
  }
  // 本次进入抽奖页后的揭晓状态（重新渲染时保持翻开的牌 / 中奖格子和结果卡片）
  var lotteryFx = { phase: 'idle', rec: null, traffic: null, others: null, picked: -1, win: -1 };
  function resetLotteryFx() { lotteryFx = { phase: 'idle', rec: null, traffic: null, others: null, picked: -1, win: -1 }; }
  var lotteryBusy = false;
  function lotteryReduce() { return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); }
  function lotteryVibrate(rarity) {
    if (!navigator.vibrate) return;
    var pat = { legendary: [20, 50, 30, 50, 40], epic: [18, 40, 28], rare: [16, 40, 16], common: [14] }[rarity] || [10];
    try { navigator.vibrate(pat); } catch (e) { /* 不支持就算了 */ }
  }

  // 8 格奖品：后台配的奖品按顺序排，不足 8 个用「谢谢参与」补齐
  function lotteryCells(l) {
    var cells = (l.prizes || []).slice(0, 8);
    var i = 0;
    while (cells.length < 8) cells.splice(Math.min(cells.length, 1 + i++ * 3), 0, null);
    return cells;
  }
  // 九宫格外圈顺时针对应的格子位置（中间 4 是按钮）
  var LOTTERY_RING = [0, 1, 2, 5, 8, 7, 6, 3];

  function lotteryCanDraw(l) { return !l.reason && l.chance && l.chance.left > 0; }

  function renderLottery() {
    var l = state.lottery;
    if (!l || !l.enable) {
      return '<div class="ios-card ios-card-pad sl-act-empty"><div class="sl-act-empty-icon" aria-hidden="true">' + ICONS.gift + '</div>' +
        '<div style="font-weight:600">抽奖活动暂未开启</div><div class="sl-muted" style="font-size:13px;margin-top:4px">去活动中心看看其他活动吧。</div>' +
        '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" style="margin-top:14px" data-nav="activity">活动中心</button></div>';
    }
    var mode = lotteryMode();
    var left = l.chance ? l.chance.left : 0;
    var canDraw = lotteryCanDraw(l);
    var pill = l.reason ? l.reason : (left > 0 ? '剩余 ' + left + ' 次机会' : '今天的机会用完了，明天再来');
    var src = l.sources || {};
    var tasks = [];
    if (src.checkin > 0) tasks.push(['每日签到', src.checkin, 'activity']);
    if (src.order > 0) tasks.push(['下单任意套餐', src.order, 'plan']);
    if (src.invite > 0) tasks.push(['邀请好友首单', src.invite, 'invite']);
    var records = (l.records || []);
    var recHtml = records.length ? records.map(function (r) {
      var code = r.type === 'coupon' && r.detail ? r.detail.replace(/^优惠码\s*/, '') : '';
      return '<div class="sl-lt-rec' + (r.type === 'none' ? ' is-none' : '') + '">' +
        '<div class="sl-lt-rec-main"><b>' + esc(r.name) + lotteryTagHtml(lotteryPrizeById(r.prize_id)) + '</b>' + (r.detail ? '<span>' + esc(r.detail) + '</span>' : '') + '</div>' +
        (code ? '<button type="button" class="ios-btn ios-btn-sm sl-act-copy" data-action="lottery-copy" data-code="' + esc(code) + '">' + ICONS.copy + '复制</button>' : '<time>' + esc(formatRelTime(r.created_at)) + '</time>') +
      '</div>';
    }).join('') : '<div class="sl-lt-empty">还没有抽过，试试手气吧</div>';
    return (
      '<div class="sl-stack-col sl-lt-stage">' +
        '<section class="sl-lt-hero is-' + mode + '" aria-label="' + esc(l.title) + '">' +
          '<div class="sl-lt-top">' +
            '<div><h2 class="sl-lt-title">' + esc(l.title) + '</h2>' +
            '<div class="sl-lt-sub">' + (l.free_per_day ? '每天免费 ' + esc(l.free_per_day) + ' 次 · ' : '') + esc(lotteryTimeText(l)) + '</div>' +
            '<div class="sl-lt-status' + (canDraw ? '' : ' is-off') + '">' + esc(pill) + '</div></div>' +
          '</div>' +
          '<div class="sl-lt-seg" role="tablist" aria-label="抽奖玩法">' +
            '<button type="button" role="tab" data-lt-mode="flip" aria-selected="' + (mode === 'flip') + '">' + lotteryFlipWords().tab + '</button>' +
            '<button type="button" role="tab" data-lt-mode="grid" aria-selected="' + (mode === 'grid') + '">九宫格</button>' +
          '</div>' +
          renderLotteryTicker(l) +
          (mode === 'flip' ? renderLotteryDeck(l) : renderLotteryGrid(l)) +
          (lotteryFx.phase === 'revealed' && lotteryFx.rec ? lotteryResultHtml(lotteryFx.rec, lotteryFx.traffic) : '') +
          (mode === 'flip' ? renderLotteryFlipBtn(l) : '') +
        '</section>' +
        renderLotteryPool(l) +
        (tasks.length ? '<div><div class="sl-lt-sec">获得更多机会</div><div class="sl-lt-list">' + tasks.map(function (t) {
          return '<button type="button" class="sl-lt-task" data-nav="' + t[2] + '"><span>' + esc(t[0]) + '</span><b>+' + esc(t[1]) + ' 次</b><i aria-hidden="true">›</i></button>';
        }).join('') + '</div></div>' : '') +
        renderLotteryRules(l) +
        '<div><div class="sl-lt-sec">我的抽奖记录<small>最近 10 次</small></div><section class="sl-lt-list sl-lt-records">' + recHtml + '</section></div>' +
      '</div>'
    );
  }

  // 最近中奖播报（邮箱已在后端打码），一条一条往上滚
  function renderLotteryTicker(l) {
    var wins = l.recent_wins || [];
    if (!wins.length) return '';
    return '<div class="sl-lt-ticker" aria-label="最近中奖"><span class="sl-lt-ticker-dot" aria-hidden="true"></span>' +
      '<div class="sl-lt-ticker-win"><div class="sl-lt-ticker-list" id="sl-lt-ticker">' + wins.map(function (w) {
        return '<div>' + esc(w.user) + ' 抽中 <b>' + esc(w.name) + '</b><time>' + esc(formatRelTime(w.created_at)) + '</time></div>';
      }).join('') + '</div></div></div>';
  }
  var lotteryTickerTimer = null;
  function bindLotteryTicker() {
    if (lotteryTickerTimer) { clearInterval(lotteryTickerTimer); lotteryTickerTimer = null; }
    var list = document.getElementById('sl-lt-ticker');
    if (!list || list.children.length < 2 || lotteryReduce()) return;
    var i = 0;
    lotteryTickerTimer = setInterval(function () {
      var el = document.getElementById('sl-lt-ticker');
      if (!el || el !== list) { clearInterval(lotteryTickerTimer); lotteryTickerTimer = null; return; }
      i = (i + 1) % el.children.length;
      el.style.transform = 'translateY(' + (-i * 100 / el.children.length) + '%)';
    }, 3200);
  }

  // 奖池：按稀有度从高到低列出，翻牌模式看不到格子，靠这里知道能抽到什么
  function renderLotteryPool(l) {
    var order = { legendary: 0, epic: 1, rare: 2, common: 3 };
    var ps = (l.prizes || []).slice().sort(function (a, b) { return (order[a.rarity] || 0) - (order[b.rarity] || 0); });
    if (!ps.length) return '';
    return '<div><div class="sl-lt-sec">奖池<small>稀有度按中奖概率划分</small></div><div class="sl-lt-pool">' + ps.map(function (p) {
      var r = lotteryRarity(p);
      return '<div class="sl-lt-pz r-' + (r || 'common') + (p.sold_out ? ' is-out' : '') + '" title="' + esc(p.name) + '">' +
        '<i aria-hidden="true">' + (LOTTERY_ICONS[p.type] || LOTTERY_ICONS.none) + '</i>' +
        '<b>' + esc(lotteryValueText(p)) + '</b>' +
        '<span>' + (p.sold_out ? '已抽完' : esc(LOTTERY_LABELS[p.type] || '')) + '</span>' + lotteryTagHtml(p) +
      '</div>';
    }).join('') + '</div></div>';
  }

  // 牌面（翻开后那一面）
  // 新春活动期间翻牌换成「拆红包」：只换外观和文案，次数、奖池、概率都不变
  var CP_SHEEP_SEAL = '<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M19.5 10c3-5.5 10-3.5 10 3 0 6-7 7.5-8 3-.5-2.6 2.7-3.6 3.7-1.7M12.5 10c-3-5.5-10-3.5-10 3 0 6 7 7.5 8 3 .5-2.6-2.7-3.6-3.7-1.7"/>' +
    '<path d="M12.5 10c1.5-2 5.5-2 7 0M12.3 17.5c0 5.5 1.5 9.5 3.7 9.5s3.7-4 3.7-9.5"/><path d="M14.5 23.6l1.5 1 1.5-1"/>' +
    '<path d="M13.8 16v.1M18.2 16v.1" stroke-width="2.8"/></svg>';
  function lotteryFlipWords() {
    return cpSpring()
      ? { tab: '拆红包', idle: '拿出三个红包，选一个拆开', open: '其余两个也拆开给你看看', start: '拿红包', again: '再拆一个', busy: '挑红包中…', pick: '凭感觉，选一个', pickBtn: '选一个红包拆开', item: '个红包', mark: cpZodiac().animal === '羊' ? CP_SHEEP_SEAL : '福', use: '去拆红包', unit: '拆红包', rule: '拆红包时另外两个红包' }
      : { tab: '翻牌', idle: '洗牌后选一张翻开', open: '其余两张也给你翻开看看', start: '洗牌开抽', again: '再翻一次', busy: '洗牌中…', pick: '凭感觉，选一张', pickBtn: '选一张牌翻开', item: '张牌', mark: '?', use: '去翻牌', unit: '翻牌', rule: '翻牌时另外两张牌' };
  }
  function lotteryFaceHtml(p) {
    var ty = p ? p.type : 'none';
    return '<i aria-hidden="true">' + (LOTTERY_ICONS[ty] || LOTTERY_ICONS.none) + '</i>' +
      (p ? '<b>' + esc(lotteryValueText(p)) + '</b><span>' + esc(LOTTERY_LABELS[ty] || '') + '</span>' + lotteryTagHtml(p) : '<b>谢谢参与</b>');
  }

  /* ---- 翻牌 ---- */
  function renderLotteryDeck(l) {
    var revealed = lotteryFx.phase === 'revealed' && lotteryFx.rec;
    var w = lotteryFlipWords();
    var faces = [null, null, null];
    if (revealed) {
      var o = (lotteryFx.others || []).slice();
      for (var k = 0; k < 3; k++) faces[k] = k === lotteryFx.picked ? lotteryPrizeById(lotteryFx.rec.prize_id) : (o.shift() || null);
    }
    var cards = '';
    for (var i = 0; i < 3; i++) {
      var cls = 'sl-fc';
      if (revealed) {
        cls += ' is-flipped' + (i === lotteryFx.picked ? ' is-win r-' + (lotteryRarity(faces[i]) || 'none') : ' is-dim');
      }
      cards += '<button type="button" class="' + cls + '" data-card="' + i + '" aria-label="第 ' + (i + 1) + ' ' + w.item + '"' + (revealed ? ' disabled' : '') + '>' +
        '<span class="sl-fc-in">' +
          '<span class="sl-fc-back" aria-hidden="true"><span class="sl-fc-mark">' + w.mark + '</span></span>' +
          '<span class="sl-fc-front">' + (revealed ? lotteryFaceHtml(faces[i]) : '') + '</span>' +
        '</span></button>';
    }
    var hint = revealed ? w.open : (lotteryCanDraw(l) ? w.idle : '');
    return '<div class="sl-fc-deck' + (cpSpring() ? ' is-packet' : '') + (revealed ? ' is-revealed' : '') + (lotteryCanDraw(l) || revealed ? '' : ' is-off') + '" id="sl-fc-deck">' + cards + '</div>' +
      '<div class="sl-fc-hint" id="sl-fc-hint">' + esc(hint) + '</div>';
  }
  function renderLotteryFlipBtn(l) {
    var left = l.chance ? l.chance.left : 0;
    var can = lotteryCanDraw(l);
    var w = lotteryFlipWords();
    var text = l.reason ? l.reason : !can ? '今天的机会用完了' : lotteryFx.phase === 'revealed' ? w.again + '（剩 ' + left + ' 次）' : w.start + '（剩 ' + left + ' 次）';
    return '<button type="button" class="sl-lt-btn' + (can ? '' : ' is-off') + '" data-action="lottery-shuffle"' + (can ? '' : ' aria-disabled="true"') + '>' + esc(text) + '</button>';
  }

  function lotteryDrawGuard() {
    var l = state.lottery;
    if (lotteryBusy || !l) return false;
    if (l.reason) { toast(l.reason, true); return false; }
    if (!l.chance || l.chance.left <= 0) { toast('今天的抽奖机会用完了，签到或下单可以获得更多机会', true); return false; }
    return true;
  }

  // 第一拍：洗牌。牌收拢到中间再摊开，然后等用户选
  function doLotteryShuffle() {
    if (!lotteryDrawGuard()) return;
    if (lotteryFx.phase === 'revealed') { resetLotteryFx(); render(); }
    var deck = document.getElementById('sl-fc-deck');
    if (!deck) return;
    lotteryBusy = true;
    var btn = document.querySelector('[data-action="lottery-shuffle"]');
    if (btn) { btn.classList.add('is-busy'); btn.textContent = lotteryFlipWords().busy; }
    var done = function () {
      lotteryBusy = false;
      lotteryFx.phase = 'pick';
      deck.classList.remove('is-shuffling');
      deck.classList.add('is-pick');
      var hint = document.getElementById('sl-fc-hint');
      if (hint) hint.textContent = lotteryFlipWords().pick;
      if (btn) { btn.classList.remove('is-busy'); btn.classList.add('is-off'); btn.textContent = lotteryFlipWords().pickBtn; }
    };
    if (lotteryReduce()) { done(); return; }
    deck.classList.remove('is-pick');
    void deck.offsetWidth;
    deck.classList.add('is-shuffling');
    setTimeout(done, 900);
  }

  // 第二拍：选中的牌抬起、轻晃等结果；第三拍：翻开，稀有度亮边，再翻开另外两张
  function doLotteryPick(idx) {
    if (lotteryFx.phase !== 'pick') { doLotteryShuffle(); return; }
    if (!lotteryDrawGuard()) return;
    var deck = document.getElementById('sl-fc-deck');
    if (!deck) return;
    lotteryBusy = true;
    var cards = deck.querySelectorAll('.sl-fc');
    var reduce = lotteryReduce();
    deck.classList.remove('is-pick');
    deck.classList.add('is-drawing');
    cards.forEach(function (c, i) { c.classList.add(i === idx ? 'is-picked' : 'is-dim'); c.disabled = true; });
    var hint = document.getElementById('sl-fc-hint');
    if (hint) hint.textContent = '揭晓中…';
    var btn = document.querySelector('[data-action="lottery-shuffle"]');
    if (btn) btn.textContent = '揭晓中…';
    var started = Date.now();
    api('user/lottery/draw', { method: 'POST', body: {} }).then(function (r) {
      var res = r.data || {};
      var wait = reduce ? 0 : Math.max(0, 700 - (Date.now() - started));
      setTimeout(function () { revealCards(res); }, wait);
    }).catch(function (e) {
      lotteryBusy = false;
      resetLotteryFx();
      toast((e && e.message) || '抽奖失败，请稍后再试', true);
      api('user/lottery/status').then(function (r) { state.lottery = r.data || null; render(); }).catch(function () { render(); });
    });
    function revealCards(res) {
      var rec = res.record || {};
      var won = lotteryPrizeById(rec.prize_id) || (res.status && (res.status.prizes || []).find(function (x) { return x.id === rec.prize_id; })) || null;
      var others = (res.others || [null, null]).slice();
      var rarity = lotteryRarity(won) || 'none';
      var faces = [];
      cards.forEach(function (c, i) {
        faces[i] = i === idx ? won : (others.shift() || null);
        c.querySelector('.sl-fc-front').innerHTML = lotteryFaceHtml(faces[i]);
      });
      var finish = function () {
        lotteryBusy = false;
        lotteryFx = { phase: 'revealed', rec: rec, traffic: res.traffic || null, others: res.others || [], picked: idx, win: -1 };
        state.lottery = res.status || state.lottery;
        render();
        scrollLotteryResult();
        if (rec.type === 'traffic' || rec.type === 'days' || rec.type === 'balance') loadDashboardData(true).catch(function () {});
      };
      var picked = cards[idx];
      picked.classList.remove('is-picked');
      picked.classList.add('is-flipped', 'is-win', 'r-' + rarity);
      lotteryVibrate(rarity);
      if (reduce) { finish(); return; }
      setTimeout(function () {
        cards.forEach(function (c, i) { if (i !== idx) c.classList.add('is-flipped'); });
      }, 900);
      setTimeout(finish, 1700);
    }
  }

  /* ---- 九宫格 ---- */
  // 中间按钮的星芒图标（一大一小两颗四角星）
  var LOTTERY_GO_ICON = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M10 3.5c.4 3.6 2.4 5.6 6 6-3.6.4-5.6 2.4-6 6-.4-3.6-2.4-5.6-6-6 3.6-.4 5.6-2.4 6-6z"/><path d="M18 13.5c.2 1.8 1.2 2.8 3 3-1.8.2-2.8 1.2-3 3-.2-1.8-1.2-2.8-3-3 1.8-.2 2.8-1.2 3-3z" opacity=".7"/></svg>';
  function renderLotteryGrid(l) {
    var cells = lotteryCells(l);
    var byPos = {};
    LOTTERY_RING.forEach(function (pos, idx) { byPos[pos] = idx; });
    var left = l.chance ? l.chance.left : 0;
    var canDraw = lotteryCanDraw(l);
    var revealed = lotteryFx.phase === 'revealed' && lotteryFx.win >= 0;
    var grid = '';
    for (var pos = 0; pos < 9; pos++) {
      if (pos === 4) {
        var btnSub = l.reason ? (l.reason.length > 8 ? '暂不可抽' : l.reason) : (left > 0 ? '剩余 ' + left + ' 次' : '明天再来');
        grid += '<button type="button" class="sl-lt-go' + (canDraw ? '' : ' is-off') + '" data-action="lottery-draw"' + (canDraw ? '' : ' aria-disabled="true"') + '><i class="sl-lt-go-ic" aria-hidden="true">' + LOTTERY_GO_ICON + '</i><b>' + (revealed && canDraw ? '再抽' : '抽奖') + '</b><span>' + esc(btnSub) + '</span></button>';
        continue;
      }
      var ri = byPos[pos];
      var p = cells[ri];
      var ty = p ? p.type : 'none';
      var r = lotteryRarity(p);
      var win = revealed && ri === lotteryFx.win;
      grid += '<div class="sl-lt-cell is-' + ty + (r ? ' r-' + r : '') + (p && p.sold_out ? ' is-out' : '') + (win ? ' is-win' : revealed ? ' is-dim' : '') + '" data-ring="' + ri + '"' + (p ? ' title="' + esc(p.name) + '"' : '') + '>' +
        '<i aria-hidden="true">' + (LOTTERY_ICONS[ty] || LOTTERY_ICONS.none) + '</i>' +
        (p ? '<b>' + esc(lotteryValueText(p)) + '</b><span>' + (p.sold_out ? '已抽完' : (r ? '<em>' + LOTTERY_RARITY[r] + '</em> · ' : '') + esc(LOTTERY_LABELS[ty] || '')) + '</span>' : '<b>谢谢参与</b>') +
      '</div>';
    }
    return '<div class="sl-lt-grid" id="sl-lt-grid">' + grid + '</div>';
  }

  function doLotteryDraw() {
    if (!lotteryDrawGuard()) return;
    if (lotteryFx.phase === 'revealed') { resetLotteryFx(); render(); }
    var gridEl = document.getElementById('sl-lt-grid');
    if (!gridEl) return;
    lotteryBusy = true;
    var cellsEl = {};
    gridEl.querySelectorAll('[data-ring]').forEach(function (el) { cellsEl[el.getAttribute('data-ring')] = el; });
    var go = gridEl.querySelector('.sl-lt-go');
    if (go) {
      go.classList.add('is-spinning');
      var goLabel = go.querySelector('b');
      if (goLabel) goLabel.textContent = '抽奖中';
    }
    gridEl.classList.add('is-spinning');
    var reduce = lotteryReduce();
    var idx = 0;
    var result = null;
    var failed = null;
    var steps = 0;
    var target = -1;
    var total = -1;
    // 亮当前格，前两格留一道渐隐的拖尾
    function light(i) {
      Object.keys(cellsEl).forEach(function (k) {
        var n = Number(k);
        var back = (i - n + 8) % 8;
        cellsEl[k].classList.toggle('is-lit', i >= 0 && back === 0);
        cellsEl[k].classList.toggle('is-trail1', i >= 0 && back === 1);
        cellsEl[k].classList.toggle('is-trail2', i >= 0 && back === 2);
      });
    }
    function finish() {
      if (go) go.classList.remove('is-spinning');
      gridEl.classList.remove('is-spinning');
      if (failed) {
        lotteryBusy = false;
        light(-1);
        toast((failed && failed.message) || '抽奖失败，请稍后再试', true);
        api('user/lottery/status').then(function (r) { state.lottery = r.data || null; render(); }).catch(function () {});
        return;
      }
      var rec = result.record || {};
      var rarity = lotteryRarity(lotteryPrizeById(rec.prize_id)) || 'none';
      // 停下：中奖格按稀有度亮边，其余变暗
      light(-1);
      Object.keys(cellsEl).forEach(function (k) {
        var on = Number(k) === target;
        cellsEl[k].classList.toggle('is-win', on);
        cellsEl[k].classList.toggle('is-dim', !on);
      });
      lotteryVibrate(rarity);
      setTimeout(function () {
        lotteryBusy = false;
        lotteryFx = { phase: 'revealed', rec: rec, traffic: result.traffic || null, others: null, picked: -1, win: target };
        state.lottery = result.status || state.lottery;
        render();
        scrollLotteryResult();
        if (rec.type === 'traffic' || rec.type === 'days' || rec.type === 'balance') loadDashboardData(true).catch(function () {});
      }, reduce ? 0 : 650);
    }
    function pickTarget(rec) {
      var cells = lotteryCells(state.lottery);
      var match = [];
      cells.forEach(function (p, i) {
        if (rec.prize_id ? (p && p.id === rec.prize_id) : !p) match.push(i);
      });
      if (!match.length && !rec.prize_id) cells.forEach(function (p, i) { if (p && p.sold_out) match.push(i); });
      return match.length ? match[Math.floor(Math.random() * match.length)] : 0;
    }
    function tick() {
      if (result && target < 0) {
        target = pickTarget(result.record);
        // 至少再转 2 圈后停在目标格
        total = steps + 16 + ((target - idx + 8) % 8);
      }
      if (failed) { finish(); return; }
      idx = (idx + 1) % 8;
      steps++;
      light(idx);
      if (total >= 0 && steps >= total) { finish(); return; }
      var remain = total >= 0 ? total - steps : 99;
      // 匀速转，最后 8 格逐格减速
      var delay = remain > 8 ? 65 : 65 + Math.pow(8 - remain, 2) * 9;
      setTimeout(tick, delay);
    }
    api('user/lottery/draw', { method: 'POST', body: {} }).then(function (r) {
      result = r.data || {};
      if (reduce) { target = pickTarget(result.record); finish(); }
    }).catch(function (e) {
      failed = e || {};
      if (reduce) finish();
    });
    if (!reduce) { light(0); setTimeout(tick, 65); }
  }

  /* ---- 结果卡片（两种玩法共用，嵌在页面里，不再弹窗） ---- */
  function lotteryResultHtml(rec, traffic) {
    var none = rec.type === 'none';
    var p = lotteryPrizeById(rec.prize_id);
    var r = lotteryRarity(p);
    var code = rec.type === 'coupon' && rec.detail ? rec.detail.replace(/^优惠码\s*/, '') : '';
    return '<div class="sl-lt-res' + (none ? ' is-none' : '') + (r ? ' r-' + r : '') + '" id="sl-lt-res" aria-live="polite">' +
      '<div class="sl-lt-res-name">' + (none ? '差一点点，下次好运' : '抽中 ' + esc(rec.name)) + lotteryTagHtml(p) + '</div>' +
      (rec.detail && !code ? '<div class="sl-lt-res-detail">' + esc(rec.detail) + '</div>' : '') +
      (none ? '<div class="sl-lt-res-detail">签到、下单都能拿到更多机会</div>' : '') +
      (rec.type === 'traffic' ? lotteryTrafficBox(traffic) : '') +
      (code ? '<div class="sl-act-code sl-lt-code"><div><small>你的专属优惠码，下单时填写</small><b>' + esc(code) + '</b></div>' +
        '<button type="button" class="ios-btn ios-btn-sm sl-act-copy" data-action="lottery-copy" data-code="' + esc(code) + '">' + ICONS.copy + '复制</button></div>' +
        '<button type="button" class="sl-act-cta sl-lt-cta" data-action="lottery-use-coupon" data-code="' + esc(code) + '">用这个码去下单</button>' : '') +
    '</div>';
  }
  function scrollLotteryResult() {
    var el = document.getElementById('sl-lt-res');
    if (!el || !el.getBoundingClientRect) return;
    var rect = el.getBoundingClientRect();
    if (rect.bottom > window.innerHeight - 16) {
      try { el.scrollIntoView({ block: 'nearest', behavior: lotteryReduce() ? 'auto' : 'smooth' }); } catch (e) { el.scrollIntoView(false); }
    }
  }

  // 抽奖页的交互绑定（render 之后调用）
  function bindLotteryPage() {
    bindLotteryTicker();
    document.querySelectorAll('[data-lt-mode]').forEach(function (el) {
      el.addEventListener('click', function () {
        var m = el.getAttribute('data-lt-mode');
        if (lotteryBusy || m === lotteryMode()) return;
        try { localStorage.setItem(LOTTERY_MODE_KEY, m); } catch (e) { /* 存不了就只本次生效 */ }
        resetLotteryFx();
        render();
      });
    });
    document.querySelectorAll('[data-action="lottery-draw"]').forEach(function (el) {
      el.addEventListener('click', function () { doLotteryDraw(); });
    });
    document.querySelectorAll('[data-action="lottery-shuffle"]').forEach(function (el) {
      el.addEventListener('click', function () { if (lotteryFx.phase !== 'pick') doLotteryShuffle(); });
    });
    document.querySelectorAll('#sl-fc-deck .sl-fc').forEach(function (el) {
      el.addEventListener('click', function () { doLotteryPick(Number(el.getAttribute('data-card'))); });
    });
    document.querySelectorAll('.sl-lt-stage [data-action="lottery-copy"]').forEach(function (el) {
      el.addEventListener('click', function () { copyText(el.getAttribute('data-code'), '优惠码已复制'); });
    });
    document.querySelectorAll('[data-action="lottery-use-coupon"]').forEach(function (el) {
      el.addEventListener('click', function () {
        state.checkoutCoupon = el.getAttribute('data-code');
        navigate('plan');
      });
    });
  }

  // 抽奖规则：按实际配置的奖品类型列出怎么发放，流量奖品必须讲清是抵扣已用
  function renderLotteryRules(l) {
    var types = {};
    (l.prizes || []).forEach(function (p) { types[p.type] = true; });
    var items = [];
    if (l.free_per_day) items.push('每天免费抽 ' + esc(l.free_per_day) + ' 次' + (l.daily_max ? '，每天最多抽 ' + esc(l.daily_max) + ' 次' : '') + '；免费次数当天有效。');
    items.push(lotteryFlipWords().tab + '和九宫格共用抽奖次数和奖池，中奖概率完全一样，结果都由服务器决定。');
    items.push('稀有度按中奖概率划分：概率 20% 及以上为普通，5% 及以上为稀有，1% 及以上为史诗，低于 1% 为传说。');
    if (types.traffic) items.push('<strong>流量奖品用来抵扣本期已用流量，不会增加套餐流量上限</strong>；已用不足时只抵扣到 0。');
    if (types.days) items.push('会员天数奖品直接延长当前套餐的到期时间。');
    if (types.balance) items.push('余额奖品直接到账，可用于购买或续费。');
    if (types.coupon) items.push('优惠券奖品会生成一个只能用 1 次的专属优惠码，见下方记录。');
    items.push('奖品库存抽完后会变成「谢谢参与」。' + lotteryFlipWords().rule + '只用来展示奖池里还有什么。');
    return '<div><div class="sl-lt-sec">活动规则</div><ul class="sl-lt-rules">' +
      items.map(function (t) { return '<li>' + t + '</li>'; }).join('') + '</ul></div>';
  }

  function formatRelTime(ts) {
    var d = new Date(ts * 1000);
    var now = new Date();
    var diff = (now - d) / 1000;
    if (diff < 60) return '刚刚';
    if (diff < 3600) return Math.floor(diff / 60) + ' 分钟前';
    if (d.toDateString() === now.toDateString()) return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
    return (d.getMonth() + 1) + '-' + pad2(d.getDate());
  }

  function lotteryTrafficBox(t) {
    var html = '<div class="sl-ac-tipbox is-inline"><b>' + ICONS.alert + '这份流量怎么用</b>' +
      '<p>流量奖励会抵扣你本期<strong>已用流量</strong>，不会增加套餐流量上限，相当于把用掉的流量还给你。</p></div>';
    if (t && t.used_before_mb != null) {
      html += '<div class="sl-ac-flow3">' +
        '<div><span>已用流量</span><b>' + esc(checkinMbText(Math.round(t.used_before_mb), true)) + '</b></div>' +
        '<i aria-hidden="true">→</i>' +
        '<div><span>抵扣后</span><b class="is-good">' + esc(checkinMbText(Math.round(t.used_after_mb), true)) + '</b></div>' +
        (t.limit_mb ? '<div><span>套餐上限</span><b>' + esc(checkinMbText(Math.round(t.limit_mb), true)) + '</b><small>不变</small></div>' : '') +
      '</div>';
    }
    return html;
  }

  /* ---- 每日签到 ---- */
  function checkinMbText(mb, spaced) {
    mb = Number(mb) || 0;
    var sp = spaced ? ' ' : '';
    if (mb >= 1024) return (Math.round(mb / 102.4) / 10) + sp + 'G' + (spaced ? 'B' : '');
    return mb + sp + 'M' + (spaced ? 'B' : '');
  }

  // 首页：今天还能签到时显示一条，签完就收起
  /* ---- 首页引流：加入 Telegram 频道 + 群，群里发「优惠码」领专属折扣码（机器人发码，只限本人账号用） ---- */
  function loadTgPromo() {
    return api('user/telegram/couponPromo').then(function (r) { state.tgPromo = r.data || null; }).catch(function () {});
  }
  // 码已用过/过期后首页不再占位；没领过或领了还没用时显示
  function tgPromoVisible() {
    var p = state.tgPromo;
    return !!(p && p.enable && !(p.claim && p.claim.state !== 'unused'));
  }
  function tgPromoUntil(c) {
    return c && c.ended_at ? fmtDate(c.ended_at, true) + ' 前有效' : '长期有效';
  }
  function renderHomeTgPromo() {
    if (!tgPromoVisible()) return '';
    var p = state.tgPromo;
    var c = p.claim;
    if (c) {
      return (
        '<div class="sl-tgp is-claimed" role="group" aria-label="我的专属优惠码">' +
          '<span class="sl-tgp-icon" aria-hidden="true">' + ICONS.send + '</span>' +
          '<span class="sl-tgp-text"><b>我的专属 ' + esc(c.discount) + '码</b>' +
            '<span><code class="sl-tabular">' + esc(c.code) + '</code></span></span>' +
          '<button type="button" class="sl-tgp-btn is-ghost" data-action="tgp-copy" data-code="' + esc(c.code) + '" aria-label="复制优惠码">' + ICONS.copy + '</button>' +
          '<button type="button" class="sl-tgp-btn" data-action="tgp-use" data-code="' + esc(c.code) + '">去使用</button>' +
        '</div>'
      );
    }
    return (
      '<button type="button" class="sl-tgp" data-action="open-tg-promo">' +
        '<span class="sl-tgp-icon" aria-hidden="true">' + ICONS.send + '</span>' +
        '<span class="sl-tgp-text"><b>领专属 ' + esc(p.discount) + '优惠码</b>' +
          '<span>加入 TG 群发「' + esc(p.keyword) + '」就送</span></span>' +
        '<span class="sl-tgp-btn">去领取</span>' +
      '</button>'
    );
  }

  function openTgPromoSheet() {
    var p = state.tgPromo;
    if (!p || !p.enable) return;

    function stepHtml(n, done, title, desc, action) {
      return '<li class="' + (done ? 'is-done' : '') + '">' +
        '<span class="sl-tgp-num" aria-hidden="true">' + (done ? ICONS.check : n) + '</span>' +
        '<div class="sl-tgp-sb"><b>' + title + '</b>' + (desc ? '<div>' + desc + '</div>' : '') + '</div>' +
        (action || '') +
      '</li>';
    }
    function bodyHtml() {
      p = state.tgPromo || p;
      var c = p.claim;
      var head =
        '<div class="sl-tgp-ticket">' +
          '<div class="sl-tgp-ticket-l"><b>' + esc(p.discount) + '</b><span>专属优惠码</span></div>' +
          '<div class="sl-tgp-ticket-r">' +
            (c
              ? '<code class="sl-tabular">' + esc(c.code) + '</code><span>' + esc(tgPromoUntil(c)) + ' · 限用 1 次</span>'
              : '<strong>只限你本人账号使用</strong><span>群里其他人看得到也用不了 · 领取后 ' + esc(p.days) + ' 天内有效</span>') +
          '</div>' +
        '</div>';
      var plans = (p.plan_names || []).length ? '<div class="sl-muted sl-tgp-note">适用套餐：' + esc(p.plan_names.join('、')) + '</div>' : '';
      if (c) {
        if (c.state !== 'unused') {
          return head + '<div class="sl-muted sl-tgp-note" style="text-align:center">' + (c.state === 'used' ? '这张码已经用过了，感谢支持！' : '这张码已过期。') + '</div>';
        }
        return head + plans +
          '<div class="sl-tgp-actions">' +
            '<button type="button" class="ios-btn ios-btn-gray" data-action="tgp-copy" data-code="' + esc(c.code) + '">' + ICONS.copy + '复制</button>' +
            '<button type="button" class="ios-btn ios-btn-primary" data-action="tgp-use" data-code="' + esc(c.code) + '">去选套餐使用</button>' +
          '</div>';
      }
      var open = function (url, label) {
        return url ? '<a class="ios-btn ios-btn-tinted ios-btn-sm" href="' + esc(url) + '" target="_blank" rel="noopener">' + label + '</a>' : '';
      };
      return head +
        '<ol class="sl-tgp-steps">' +
          stepHtml(1, p.bound, '绑定 Telegram 账号',
            p.bound ? '已绑定，机器人能认出你的账号' : '机器人靠绑定认出是你，码只发给本人',
            p.bound ? '' : '<button type="button" class="ios-btn ios-btn-tinted ios-btn-sm" data-action="tgp-bind">去绑定</button>') +
          stepHtml(2, false, '关注官方频道', '线路维护、活动消息第一时间通知', open(p.channel_url, '打开频道')) +
          stepHtml(3, false, '加入用户群', p.group_url ? '有问题群里随时问，福利活动不错过' : '在频道置顶里可以找到用户群入口', open(p.group_url, '加入群组')) +
          stepHtml(4, false, '发送「' + esc(p.keyword) + '」领码',
            '能在群里发言就直接在群里发；刚进群还在验证、发不了言的，点右边私聊机器人领',
            p.bot_claim_url
              ? '<a class="ios-btn ios-btn-tinted ios-btn-sm" href="' + esc(p.bot_claim_url) + '" target="_blank" rel="noopener">私聊领取</a>'
              : '<button type="button" class="ios-btn ios-btn-gray ios-btn-sm" data-action="tgp-copy-kw">' + ICONS.copy + '复制</button>') +
        '</ol>' +
        plans +
        '<div class="sl-muted sl-tgp-note">每个账号限领一次。领到后回到这里刷新，就能直接复制使用。</div>' +
        '<button type="button" class="ios-btn ios-btn-gray ios-btn-block" id="sl-tgp-refresh" style="min-height:44px">我已领取，刷新</button>';
    }
    function mount(root) {
      bindTgPromoActions(root);
      var kw = root.querySelector('[data-action="tgp-copy-kw"]');
      if (kw) kw.addEventListener('click', function () { copyText(p.keyword, '已复制，到群里粘贴发送即可'); });
      var bind = root.querySelector('[data-action="tgp-bind"]');
      if (bind) bind.addEventListener('click', function () { openTelegramSheet(); });
      var refresh = root.querySelector('#sl-tgp-refresh');
      if (refresh) refresh.addEventListener('click', function () {
        runBusy(refresh, '刷新中...', function () {
          return Promise.all([loadTgPromo(), api('user/info').then(function (r) { state.info = r.data; }).catch(function () {})]).then(function () {
            if (state.tgPromo && state.tgPromo.claim) toast('领取成功');
            else toast('还没有领到，在群里发送「' + p.keyword + '」后稍等几秒再试', true);
            var body = root.querySelector('.ios-sheet-body');
            if (body) { body.innerHTML = bodyHtml(); mount(root); }
            if (state.route === 'dashboard') render();
          });
        });
      });
    }
    openSheet('领专属 ' + p.discount + '码', bodyHtml(), mount);
  }

  function bindTgPromoActions(root) {
    root.querySelectorAll('[data-action="tgp-copy"]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.stopPropagation(); copyText(el.getAttribute('data-code'), '优惠码已复制，下单时填入即可'); });
    });
    root.querySelectorAll('[data-action="tgp-use"]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        ev.stopPropagation();
        state.checkoutCoupon = el.getAttribute('data-code');
        if (state.sheetOpen) closeSheet();
        navigate('plan');
        toast('选好套餐后会自动填入优惠码');
      });
    });
  }

  function renderHomeCheckin() {
    var c = state.checkin;
    if (!c || !c.enable || !c.can_checkin) return '';
    return (
      '<div class="sl-ck-home">' +
        '<span class="sl-ck-home-icon" aria-hidden="true">' + ICONS.calendar + '<i class="sl-ck-dot"></i></span>' +
        '<span class="sl-ck-home-text"><b>今日签到可领 ' + esc(checkinMbText(c.today_reward_mb, true)) + '</b>' +
          '<span>抵扣已用流量 · ' + (c.streak > 0 ? '已连续 ' + esc(c.streak) + ' 天，别断哦' : '连续签到奖励递增') + '</span></span>' +
        '<button type="button" class="sl-ck-home-btn" data-action="do-checkin">签到</button>' +
      '</div>'
    );
  }

  function checkinNextHint(c) {
    var days = c.days || [];
    if (!days.length) return '';
    var max = days.reduce(function (m, d) { return d.mb > m.mb ? d : m; }, days[0]);
    if (c.streak > 0) return '已连续签到 <b>' + esc(c.streak) + '</b> 天，第 ' + esc(max.day) + ' 天领 ' + esc(checkinMbText(max.mb, true));
    return '连续签到奖励递增，第 ' + esc(max.day) + ' 天领 ' + esc(checkinMbText(max.mb, true));
  }

  var checkinBusy = false;
  function doCheckin(btn) {
    if (checkinBusy) return;
    checkinBusy = true;
    if (btn) { btn.disabled = true; btn.classList.add('is-loading'); }
    api('user/checkin', { method: 'POST', body: {} }).then(function (r) {
      var d = r.data || {};
      if (d.status) state.checkin = d.status;
      toast(d.message || '签到成功');
      if (navigator.vibrate) { try { navigator.vibrate(15); } catch (err) { /* 不支持就算了 */ } }
      render();
      // 已用流量变了，后台刷新首页数据
      loadDashboardData(true).then(function () { render(); }).catch(function () {});
    }).catch(function (e) {
      toast((e && e.message) || '签到失败，请稍后再试', true);
      api('user/checkin/status').then(function (r) { state.checkin = r.data || null; render(); }).catch(function () {});
      if (btn) { btn.disabled = false; btn.classList.remove('is-loading'); }
    }).finally(function () { checkinBusy = false; });
  }

  // 流量奖励（签到、抽奖）都是抵扣已用流量，不加流量上限：统一一句话，到处复用
  var TRAFFIC_REWARD_TIP = '流量奖励用来抵扣本期已用流量，不会增加套餐流量上限';

  function openTrafficRewardTip() {
    var c = state.checkin || {};
    var used = c.used_mb != null ? Number(c.used_mb) : null;
    openSheet('流量奖励怎么用', (
      '<div class="sl-ac-tipsheet">' +
        '<div class="sl-ac-tipbox"><b>' + ICONS.alert + '是「抵扣已用」，不是「加上限」</b>' +
          '<p>签到和抽奖得到的流量，会从你本期<strong>已用流量</strong>里扣掉，相当于把用掉的流量还给你；套餐的流量上限不变。</p></div>' +
        '<ul class="sl-ac-tiplist">' +
          '<li>例：已用 38.6 GB、上限 100 GB，领 1 GB 后已用变成 37.6 GB，上限还是 100 GB。</li>' +
          '<li>本期已用不足时，只抵扣到 0，多出的部分不保留。</li>' +
          '<li>下次流量重置时，已用流量本来就会清零。</li>' +
        '</ul>' +
        (used != null ? '<div class="sl-ac-tipnow">你本期已用 <b>' + esc(checkinMbText(Math.round(used), true)) + '</b></div>' : '') +
        '<button type="button" class="ios-btn ios-btn-gray sl-act-later" data-action="close-sheet">知道了</button>' +
      '</div>'
    ), function (root) {
      var ok = root.querySelector('[data-action="close-sheet"]');
      if (ok) ok.addEventListener('click', function () { closeSheet(); });
    });
  }

  /* ---- 活动中心：福利概览 + 每日福利 + 活动流 ---- */
  var ACTIVITY_REMIND_KEY = 'SL_ACTIVITY_REMIND';
  function remindList() {
    try { return (JSON.parse(localStorage.getItem(ACTIVITY_REMIND_KEY) || '[]') || []).map(String); } catch (e) { return []; }
  }
  function saveRemindList(list) {
    try { localStorage.setItem(ACTIVITY_REMIND_KEY, JSON.stringify(list.slice(-30))); } catch (e) {}
  }
  function toggleActivityRemind(id) {
    var list = remindList();
    var i = list.indexOf(String(id));
    if (i === -1) { list.push(String(id)); toast('活动开始后，打开首页时会提醒你'); }
    else { list.splice(i, 1); toast('已取消提醒'); }
    saveRemindList(list);
    render();
  }

  function mbBig(mb) {
    mb = Number(mb) || 0;
    if (mb >= 1024) return [String(Math.round(mb / 102.4) / 10), 'GB'];
    return [String(Math.round(mb * 10) / 10), 'MB'];
  }

  function renderActivityHero(ck, lt, ongoing) {
    var todo = 0;
    var stats = [];
    if (ck) {
      if (ck.can_checkin) todo++;
      var t = mbBig(ck.today_reward_mb);
      stats.push(ck.can_checkin ? [t[0], t[1], '今日签到可领'] : (ck.checked_today ? ['✓', '', '今日已签到'] : ['—', '', '暂不可签到']));
    }
    if (lt) {
      var left = lt.running && lt.chance ? lt.chance.left : 0;
      if (left > 0 && !lt.reason) todo++;
      stats.push([String(left), '次', '抽奖机会']);
    }
    if (ck) {
      var m = mbBig(ck.month_granted_mb);
      stats.push([m[0], m[1], '本月已抵扣流量']);
    }
    if (stats.length < 3) stats.push([String(ongoing), '个', '进行中活动']);
    var title = todo > 0 ? '今天还有 ' + todo + ' 份福利没领' : (ck || lt ? '今天的福利都领完了' : '限时活动');
    var sub = todo > 0 ? '签到领流量、抽奖赢好礼，限时优惠别错过' : (ck || lt ? '明天 0 点刷新，记得再来' : (ongoing ? '站内正在进行的优惠和活动都在这里' : '暂时没有进行中的活动'));
    return (
      '<section class="sl-ac-hero">' +
        '<div class="sl-ac-hero-t">' + esc(title) + '</div>' +
        '<div class="sl-ac-hero-s">' + esc(sub) + '</div>' +
        '<div class="sl-ac-stats">' + stats.slice(0, 3).map(function (s) {
          return '<div class="sl-ac-stat"><b>' + esc(s[0]) + (s[1] ? '<small>' + esc(s[1]) + '</small>' : '') + '</b><span>' + esc(s[2]) + '</span></div>';
        }).join('') + '</div>' +
      '</section>'
    );
  }

  // 每日福利：签到卡
  function renderCheckinTile(c) {
    var days = c.days || [];
    var max = days.length ? days.reduce(function (m, d) { return d.mb > m.mb ? d : m; }, days[0]) : null;
    var sub = c.streak > 0 ? '连续 ' + c.streak + ' 天' : '连续签到递增';
    if (max) sub += ' · 第 ' + max.day + ' 天 ' + checkinMbText(max.mb, true);
    var dots = days.map(function (d) {
      var cls = d.state === 'done' || d.state === 'done_today' ? 'is-done' : (d.state === 'today' ? 'is-today' : '');
      if (d === max && d.state === 'todo') cls = 'is-max';
      return '<span class="' + cls + '" title="第 ' + d.day + ' 天 ' + esc(checkinMbText(d.mb, true)) + '">' + (d.state === 'done' || d.state === 'done_today' ? '✓' : d.day) + '</span>';
    }).join('');
    var big;
    var btn;
    if (c.can_checkin) {
      big = '今天可领 <b>' + esc(mbBig(c.today_reward_mb)[0]) + '</b> ' + esc(mbBig(c.today_reward_mb)[1]);
      btn = '<button type="button" class="sl-ac-go is-orange" data-action="do-checkin">签到领取</button>';
    } else if (c.checked_today) {
      var idx = days.findIndex(function (d) { return d.state === 'done_today'; });
      var next = days.length ? days[(idx + 1) % days.length] : null;
      var g = c.today_granted_mb != null ? Number(c.today_granted_mb) : Number(c.today_reward_mb);
      big = '今天已抵扣 <b>' + esc(mbBig(g)[0]) + '</b> ' + esc(mbBig(g)[1]);
      btn = '<button type="button" class="sl-ac-go is-done" disabled>' + (next ? '明天可领 ' + esc(checkinMbText(next.mb, true)) : '今日已签到') + '</button>';
    } else if (c.reason === 'no_plan') {
      big = '<span class="sl-ac-dim">' + esc(c.reason_text || '开通订阅后即可签到') + '</span>';
      btn = '<button type="button" class="sl-ac-go is-soft" data-nav="plan">去开通 ›</button>';
    } else {
      big = '<span class="sl-ac-dim">' + esc(c.reason_text || '暂不可签到') + '</span>';
      btn = '<button type="button" class="sl-ac-go is-done" disabled>暂不可签到</button>';
    }
    var short = c.checked_today && c.today_granted_mb != null && c.today_granted_mb < c.today_reward_mb;
    return (
      '<section class="sl-ac-tile" aria-label="每日签到">' +
        '<div class="sl-ac-tile-h"><i style="background:linear-gradient(135deg,#ffb340,#ff6b35)">' + ICONS.calendar + '</i>每日签到</div>' +
        '<div class="sl-ac-tile-sub">' + esc(sub) + '</div>' +
        '<div class="sl-ac-dots" style="--n:' + days.length + '">' + dots + '</div>' +
        '<div class="sl-ac-big">' + big + '</div>' +
        '<button type="button" class="sl-ac-tip" data-action="traffic-tip">' + ICONS.alert + (short ? '已用流量不足，只抵扣到 0' : '抵扣已用流量，不加上限') + '</button>' +
        btn +
      '</section>'
    );
  }

  // 每日福利：抽奖卡
  function renderLotteryTile(l) {
    var upcoming = l.start_at && l.start_at > Date.now() / 1000;
    var left = l.chance ? l.chance.left : 0;
    var mini = '';
    for (var i = 0; i < 9; i++) mini += '<span></span>';
    var big = upcoming ? '<span class="sl-ac-dim">' + esc(activityLeftText({ start_at: l.start_at, end_at: l.end_at })) + '</span>' :
      (l.reason ? '<span class="sl-ac-dim">' + esc(l.reason) + '</span>' : '剩余 <b>' + esc(left) + '</b> 次');
    var src = l.sources || {};
    var hint = left > 0 || upcoming ? (l.free_per_day ? '每天免费 ' + l.free_per_day + ' 次' : '') :
      (src.checkin > 0 ? '签到可再得 ' + src.checkin + ' 次' : (src.order > 0 ? '下单可得 ' + src.order + ' 次' : '明天再来'));
    return (
      '<section class="sl-ac-tile is-lottery" aria-label="' + esc(l.title || '幸运抽奖') + '">' +
        '<div class="sl-ac-mini9" aria-hidden="true">' + mini + '</div>' +
        '<div class="sl-ac-tile-h"><i style="background:' + ACTIVITY_COLORS.violet[0] + '">' + ICONS.star + '</i>' + esc(l.title || '幸运抽奖') + '</div>' +
        '<div class="sl-ac-tile-sub">' + esc(lotteryTopPrize(l)) + '</div>' +
        '<div class="sl-ac-big is-lt">' + big + '</div>' +
        '<div class="sl-ac-tile-hint">' + esc(hint) + '</div>' +
        '<button type="button" class="sl-ac-go is-violet" data-nav="lottery">' + (upcoming ? '看看奖品' : (left > 0 ? '去抽奖' : '查看记录')) + '</button>' +
      '</section>'
    );
  }

  function activityCtaHtml(a, extraCls) {
    var c = activityColor(a);
    return activityHasCta(a) ? '<span class="sl-ac-btn' + (extraCls || '') + '" style="background:' + c[1] + '">' + esc(a.action_text) + '</span>' :
      '<span class="sl-ac-btn is-ghost' + (extraCls || '') + '">详情</span>';
  }

  // 精选：进行中活动里排第一的，大横幅 + 倒计时
  function renderActivityFeature(a) {
    var c = activityColor(a);
    var cover = a.img_url && isSafeUrl(a.img_url) ? 'center / cover no-repeat url(&quot;' + esc(a.img_url) + '&quot;), ' + c[0] : c[0];
    var timer;
    if (a.end_at) {
      var s = Math.max(0, Number(a.end_at) - Date.now() / 1000);
      timer = '<span class="sl-ac-timer">距结束 <b>' + pad2(Math.floor(s / 86400)) + '</b>天<b>' + pad2(Math.floor(s % 86400 / 3600)) + '</b>时<b>' + pad2(Math.floor(s % 3600 / 60)) + '</b>分</span>';
    } else {
      timer = '<span class="sl-ac-timer">长期有效</span>';
    }
    return (
      '<button type="button" class="sl-ac-feature" data-action="open-activity" data-activity-id="' + esc(a.id) + '">' +
        '<span class="sl-ac-feature-top" style="background:' + cover + '">' +
          '<span class="sl-ac-feature-tag">' + esc(ACTIVITY_TYPES[a.type] || '活动') + ' · 精选</span>' +
          (a.img_url ? '' : '<span class="sl-ac-feature-k">' + esc(a.badge_value || '惠') + (a.badge_unit ? '<small>' + esc(a.badge_unit) + '</small>' : '') + '</span>') +
          '<span class="sl-ac-feature-t">' + esc(a.title) + '</span>' +
          (a.subtitle ? '<span class="sl-ac-feature-s">' + esc(a.subtitle) + '</span>' : '') +
        '</span>' +
        '<span class="sl-ac-feature-bot">' + timer + activityCtaHtml(a, ' is-lg') + '</span>' +
      '</button>'
    );
  }

  function activityRowHtml(a) {
    var c = activityColor(a);
    var st = activityStatus(a);
    return (
      '<button type="button" class="sl-ac-row' + (st === 'ended' ? ' is-ended' : '') + '" data-action="open-activity" data-activity-id="' + esc(a.id) + '">' +
        '<span class="sl-ac-ico" style="background:' + c[0] + '"><b>' + esc(a.badge_value || '惠') + '</b>' + (a.badge_unit ? '<span>' + esc(a.badge_unit) + '</span>' : '') + '</span>' +
        '<span class="sl-ac-row-m">' +
          '<b>' + esc(a.title) + '</b>' +
          (a.subtitle ? '<span class="sl-ac-row-sub">' + esc(a.subtitle) + '</span>' : '') +
          '<span class="sl-act-left is-' + st + '">' + ICONS.clock + esc(activityLeftText(a)) + '</span>' +
        '</span>' +
        (st === 'ongoing' ? activityCtaHtml(a) : '') +
      '</button>'
    );
  }

  function activitySoonHtml(a, reminded) {
    var c = activityColor(a);
    return (
      '<div class="sl-ac-soon">' +
        '<button type="button" class="sl-ac-soon-main" data-action="open-activity" data-activity-id="' + esc(a.id) + '">' +
          '<span class="sl-ac-ico" style="background:' + c[0] + '"><b>' + esc(a.badge_value || '新') + '</b>' + (a.badge_unit ? '<span>' + esc(a.badge_unit) + '</span>' : '') + '</span>' +
          '<span class="sl-ac-row-m"><b>' + esc(a.title) + '</b><span class="sl-ac-soon-when">' + esc(activityLeftText(a)) + '</span></span>' +
        '</button>' +
        '<button type="button" class="sl-ac-bell' + (reminded ? ' is-on' : '') + '" data-action="activity-remind" data-activity-id="' + esc(a.id) + '" aria-pressed="' + reminded + '">' +
          (reminded ? ICONS.check + '已提醒' : ICONS.bell + '提醒我') + '</button>' +
      '</div>'
    );
  }

  function renderActivities() {
    var all = activityList();
    var ck = state.checkin && state.checkin.enable ? state.checkin : null;
    var lt = lotteryVisible() ? state.lottery : null;
    var ongoing = all.filter(function (a) { return activityStatus(a) === 'ongoing'; });
    var upcoming = all.filter(function (a) { return activityStatus(a) === 'upcoming'; });
    var ended = all.filter(function (a) { return activityStatus(a) === 'ended'; });
    if (!ck && !lt && !all.length) {
      return '<div class="ios-card ios-card-pad sl-act-empty">' +
        '<div class="sl-act-empty-icon" aria-hidden="true">' + ICONS.sparkle + '</div>' +
        '<div style="font-weight:600">暂时没有活动</div>' +
        '<div class="sl-muted" style="font-size:13px;margin-top:4px">有新活动时会出现在这里和首页，记得常来看看。</div>' +
      '</div>';
    }
    // 精选：优先勾了「首页展示」的，其次第一个进行中的
    var feature = ongoing.find(function (a) { return a.home; }) || ongoing[0] || null;
    var rest = ongoing.filter(function (a) { return a !== feature; });
    var reminds = remindList();
    var daily = (ck ? renderCheckinTile(ck) : '') + (lt ? renderLotteryTile(lt) : '');
    var endedOpen = !!state.activityEndedOpen;
    return (
      '<div class="sl-stack-col sl-ac">' +
        renderActivityHero(ck, lt, ongoing.length) +
        (daily ? '<div class="sl-ac-sec"><b>每日福利</b><small>每天 0 点刷新</small></div>' +
          '<div class="sl-ac-daily' + (ck && lt ? '' : ' is-single') + '">' + daily + '</div>' : '') +
        (ongoing.length ? '<div class="sl-ac-sec"><b>限时活动</b><small>' + ongoing.length + ' 个进行中</small></div>' +
          '<div class="sl-ac-flow">' + renderActivityFeature(feature) +
            (rest.length ? '<div class="sl-ac-list">' + rest.map(activityRowHtml).join('') + '</div>' : '') +
          '</div>' : '') +
        (upcoming.length ? '<div class="sl-ac-sec"><b>即将开始</b><small>设提醒，开始时首页告诉你</small></div>' +
          '<div class="sl-ac-soons">' + upcoming.map(function (a) { return activitySoonHtml(a, reminds.indexOf(String(a.id)) !== -1); }).join('') + '</div>' : '') +
        (ended.length ? '<button type="button" class="sl-ac-ended" data-action="toggle-ended" aria-expanded="' + endedOpen + '"><span>已结束的活动 · ' + ended.length + '</span><span>' + (endedOpen ? '收起' : '展开') + ' ›</span></button>' +
          (endedOpen ? '<div class="sl-ac-list">' + ended.map(activityRowHtml).join('') + '</div>' : '') : '') +
      '</div>'
    );
  }

  function activityTrack(a, ev) {
    api('user/activity/track', { method: 'POST', body: { id: a.id, event: ev } }).catch(function () {});
  }

  function activityCountdownHtml(a) {
    var st = activityStatus(a);
    if (st === 'ongoing' && a.end_at) {
      return '<div class="sl-act-cd" data-act-countdown="' + esc(a.end_at) + '" aria-label="距结束"><span>距结束</span>' +
        '<b data-cd="d">00</b><i>天</i><b data-cd="h">00</b><i>时</i><b data-cd="m">00</b><i>分</i><b data-cd="s">00</b><i>秒</i></div>';
    }
    return '<div class="sl-act-cd is-text"><span class="sl-act-left is-' + st + '">' + ICONS.clock + esc(activityLeftText(a)) + '</span></div>';
  }

  function tickActivityCountdown() {
    var el = document.querySelector('[data-act-countdown]');
    if (!el) return false;
    var s = Math.max(0, Math.floor(Number(el.getAttribute('data-act-countdown')) - Date.now() / 1000));
    var parts = { d: Math.floor(s / 86400), h: Math.floor(s % 86400 / 3600), m: Math.floor(s % 3600 / 60), s: s % 60 };
    Object.keys(parts).forEach(function (k) {
      var b = el.querySelector('[data-cd="' + k + '"]');
      if (b) b.textContent = (parts[k] < 10 ? '0' : '') + parts[k];
    });
    return s > 0;
  }

  function openActivitySheet(a, fromPopup) {
    var c = activityColor(a);
    var st = activityStatus(a);
    var cover = a.img_url && isSafeUrl(a.img_url) ? 'center / cover no-repeat url(&quot;' + esc(a.img_url) + '&quot;), ' + c[0] : c[0];
    var ctaText = a.action_text || '';
    if (a.action_type === 'plan' && a.coupon_code) ctaText += '，自动填入优惠码';
    var html =
      '<div class="sl-act-detail">' +
        '<div class="sl-act-cover" style="background:' + cover + '">' +
          '<span class="sl-act-cover-big">' + esc(a.badge_value || '') + '<small>' + esc(a.badge_unit || '') + '</small></span>' +
          '<span class="sl-act-chip">' + esc(ACTIVITY_TYPES[a.type] || '活动') + '</span>' +
          '<span class="sl-act-cover-title">' + esc(a.title) + '</span>' +
          (a.subtitle ? '<span class="sl-act-cover-sub">' + esc(a.subtitle) + '</span>' : '') +
        '</div>' +
        activityCountdownHtml(a) +
        (a.coupon_code ?
          '<div class="sl-act-code" style="border-color:' + c[1] + '73;background:' + c[1] + '0f">' +
            '<div><small>活动优惠码</small><b style="color:' + c[1] + '">' + esc(a.coupon_code) + '</b></div>' +
            '<button type="button" class="ios-btn ios-btn-sm sl-act-copy" style="color:' + c[1] + '" data-copy="' + esc(a.coupon_code) + '" data-copy-msg="优惠码已复制">' + ICONS.copy + '复制</button>' +
          '</div>' : '') +
        (a.content ? '<div class="sl-act-rules"><div class="sl-act-rules-h">活动规则</div><div class="sl-prose">' + renderMarkdown(a.content) + '</div></div>' : '') +
        (activityHasCta(a) ? '<button type="button" class="sl-act-cta" style="background:' + c[0] + '" data-action="activity-cta">' + esc(ctaText) + '</button>' : '') +
        (st === 'upcoming' ? '<div class="sl-act-note">活动还没开始，开始后这里会出现参加按钮</div>' : '') +
        (st === 'ended' ? '<div class="sl-act-note">活动已结束，感谢参与</div>' : '') +
        (a.joined ? '<div class="sl-act-note">已有 ' + esc(a.joined) + ' 人参与</div>' : '') +
        (fromPopup ? '<button type="button" class="ios-btn ios-btn-gray sl-act-later" data-action="activity-later">稍后再看</button>' : '') +
      '</div>';
    openSheet(fromPopup ? '限时活动' : '活动详情', html, function (root) {
      activityTrack(a, 'view');
      if (root.querySelector('[data-act-countdown]')) {
        tickActivityCountdown();
        // 复用弹窗的轮询计时器：closeSheet 会统一清掉
        state.pollTimer = setInterval(function () { if (!tickActivityCountdown()) { clearInterval(state.pollTimer); state.pollTimer = null; } }, 1000);
      }
      root.querySelectorAll('[data-copy]').forEach(function (el) {
        el.addEventListener('click', function () { copyText(el.getAttribute('data-copy'), el.getAttribute('data-copy-msg') || undefined); });
      });
      var later = root.querySelector('[data-action="activity-later"]');
      if (later) later.addEventListener('click', function () { closeSheet(); });
      var cta = root.querySelector('[data-action="activity-cta"]');
      if (cta) cta.addEventListener('click', function () { runActivityAction(a); });
    });
  }

  function runActivityAction(a) {
    activityTrack(a, 'click');
    var t = a.action_type;
    if (t === 'url') {
      if (a.action_value && isSafeUrl(a.action_value)) window.open(a.action_value, '_blank', 'noopener');
      return;
    }
    if (t === 'giftcard') { openGiftCardSheet(); return; }
    closeSheet();
    if (t === 'invite') { navigate('invite'); return; }
    if (t === 'plan') {
      // 下单弹窗打开时预填优惠码并自动验证、预选周期（openPlanCheckoutSheet 用完即清周期，码保留到刷新页面）
      if (a.coupon_code) state.checkoutCoupon = a.coupon_code;
      state.checkoutPeriod = a.action_period || null;
      // 去套餐列表时把列表也切到这个周期，用户点哪个套餐都默认选它
      if (a.action_period && !a.action_value) state.planPeriod = a.action_period;
      navigate('plan', a.action_value || undefined);
    }
  }

  // 首次进入首页时弹出的公告：后台勾了「首次进入首页时弹窗」的公告，每条每人（按浏览器、按账号）只弹一次；
  // 一次只弹一条，弹了公告这次就不再弹活动，免得连环弹窗
  var NOTICE_POPUP_KEY = 'SL_NOTICE_POPUP';
  function noticePopupSeenKey() {
    var who = (state.info && (state.info.uuid || state.info.email)) || '';
    return NOTICE_POPUP_KEY + (who ? ':' + who : '');
  }
  function maybePopupNotice() {
    if (state.route !== 'dashboard' || state.sheetOpen || state.noticePopupDone) return false;
    var list = state.noticePopups || [];
    if (!list.length) return false;
    var seen = [];
    try { seen = JSON.parse(localStorage.getItem(noticePopupSeenKey()) || '[]') || []; } catch (e) { seen = []; }
    var n = list.find(function (x) { return seen.indexOf(String(x.id)) === -1; });
    if (!n) return false;
    state.noticePopupDone = true;
    state.activityPopupDone = true;
    seen.push(String(n.id));
    try { localStorage.setItem(noticePopupSeenKey(), JSON.stringify(seen.slice(-100))); } catch (e) {}
    setTimeout(function () {
      if (state.route === 'dashboard' && !state.sheetOpen) openNoticePopupSheet(n);
    }, 600);
    return true;
  }
  function openNoticePopupSheet(n) {
    var html =
      '<div class="sl-notice-popup">' +
        (n.img_url && isSafeUrl(n.img_url) ? '<img src="' + esc(n.img_url) + '" alt="" class="sl-notice-detail-img" onerror="this.remove()">' : '') +
        '<h2 class="sl-notice-detail-title">' + esc(n.title) + '</h2>' +
        '<div class="sl-notice-item-meta" style="margin-bottom:14px">' + noticeTagsHtml(n) + '<span>' + fmtDate(n.updated_at || n.created_at, true) + '</span></div>' +
        '<div class="sl-prose">' + noticeHtml(n.content) + '</div>' +
        '<div class="sl-notice-popup-actions">' +
          '<button type="button" class="ios-btn ios-btn-primary ios-btn-block" data-action="notice-popup-ok">我知道了</button>' +
          ((state.noticeTotal || 0) > 1 ? '<button type="button" class="ios-btn ios-btn-gray ios-btn-block" data-action="notice-popup-all">查看全部公告</button>' : '') +
        '</div>' +
      '</div>';
    openSheet('公告', html, function (root) {
      markNoticesRead([n]);
      var ok = root.querySelector('[data-action="notice-popup-ok"]');
      if (ok) ok.addEventListener('click', function () { closeSheet(); });
      var all = root.querySelector('[data-action="notice-popup-all"]');
      if (all) all.addEventListener('click', function () { openNoticeSheet(0, true); });
    });
  }

  // 首页打开时弹一次重点活动：每个活动（按 id + 更新时间）每人只弹一次，弹窗、引导开着时不弹
  function maybePopupActivity() {
    if (state.route !== 'dashboard' || state.sheetOpen || state.activityPopupDone) return;
    var seen = [];
    try { seen = JSON.parse(localStorage.getItem(ACTIVITY_POPUP_KEY) || '[]') || []; } catch (e) { seen = []; }
    // 用户在「即将开始」点过「提醒我」的活动，开始后优先弹一次
    var reminds = remindList();
    var a = activityList().find(function (x) { return reminds.indexOf(String(x.id)) !== -1 && activityStatus(x) === 'ongoing'; });
    if (a) {
      saveRemindList(reminds.filter(function (id) { return id !== String(a.id); }));
    } else {
      a = activityList().find(function (x) {
        return x.popup && activityStatus(x) === 'ongoing' && seen.indexOf(x.id + ':' + x.updated_at) === -1;
      });
    }
    if (!a) return;
    state.activityPopupDone = true;
    seen.push(a.id + ':' + a.updated_at);
    try { localStorage.setItem(ACTIVITY_POPUP_KEY, JSON.stringify(seen.slice(-50))); } catch (e) {}
    setTimeout(function () {
      if (state.route === 'dashboard' && !state.sheetOpen) openActivitySheet(a, true);
    }, 700);
  }

  /* -------------------- 节日活动（冬日雪夜 / 新春灯夜两个主题，后台选）：专属页 #/campaign、首页横幅、打开时弹窗、下雪、圣诞音乐 -------------------- */
  function loadCampaign() {
    return api('user/campaign/fetch').then(function (r) {
      var d = r.data || null;
      if (d && d.enable) d.clockOffset = (Number(d.now) || 0) - Math.floor(Date.now() / 1000);
      state.campaign = d;
    }).catch(function () { state.campaign = null; });
  }
  function campaignOn() { return !!(state.campaign && state.campaign.enable); }
  function cpSpring() { return campaignOn() && state.campaign.theme === 'spring'; }
  function cpCls() { return cpSpring() ? ' is-spring' : ''; }
  // 农历年的干支和生肖：活动跨年，按结束时间所在的年份算（2027 → 丁未羊年）
  function cpZodiac() {
    var y = new Date(((state.campaign && state.campaign.end_at) || Date.now() / 1000) * 1000).getFullYear() - 4;
    var animal = '鼠牛虎兔龙蛇马羊猴鸡狗猪'.charAt(y % 12);
    return { animal: animal, text: '甲乙丙丁戊己庚辛壬癸'.charAt(y % 10) + '子丑寅卯辰巳午未申酉戌亥'.charAt(y % 12) + animal + '年' };
  }
  function cpWords() {
    return cpSpring()
      ? { eyebrow: cpZodiac().text, music: '新春音乐', fx: '烟花花瓣', fxOn: '烟花花瓣', pop: '来点新春音乐' }
      : { eyebrow: 'Winter', music: '圣诞音乐', fx: '下雪', fxOn: '下雪中', pop: '来点圣诞音乐' };
  }
  function campaignNow() {
    var off = state.campaign && state.campaign.clockOffset ? state.campaign.clockOffset : 0;
    return Math.floor(Date.now() / 1000) + off;
  }
  function cpMd(ts) {
    var d = new Date(ts * 1000);
    return pad2(d.getMonth() + 1) + '.' + pad2(d.getDate());
  }
  function cpHm(ts) {
    var d = new Date(ts * 1000);
    return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
  }
  function pad2(n) { return (n < 10 ? '0' : '') + n; }

  // 倒计时目标：下一场还没开始的闪购 → 正在进行的闪购结束 → 活动结束
  function campaignCountdown() {
    var c = state.campaign;
    var now = campaignNow();
    var fl = (c.flashes || []);
    var next = fl.filter(function (f) { return f.status === 'upcoming'; })[0];
    if (next) return { label: '距' + (next.title.split(/[·\s]/)[0] || '下一场') + '开场', at: next.start_at };
    var live = fl.filter(function (f) { return f.status === 'ongoing' && f.end_at > now; })[0];
    if (live) return { label: '距本场结束', at: live.end_at };
    return { label: '距活动结束', at: c.end_at };
  }
  function cpCountdownHtml(at) {
    var left = Math.max(0, at - campaignNow());
    var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
    return (d > 0 ? '<b>' + d + '</b><i>天</i>' : '') + '<b>' + pad2(h) + '</b><i>:</i><b>' + pad2(m) + '</b><i>:</i><b>' + pad2(s) + '</b>';
  }
  var campaignTimer = null;
  function startCampaignTicker() {
    if (campaignTimer) { clearInterval(campaignTimer); campaignTimer = null; }
    if (!campaignOn() || (state.route !== 'campaign' && state.route !== 'dashboard')) return;
    var started = state.route;
    campaignTimer = setInterval(function () {
      if (state.route !== started || !campaignOn()) { clearInterval(campaignTimer); campaignTimer = null; return; }
      var cd = campaignCountdown();
      document.querySelectorAll('[data-cp-countdown]').forEach(function (el) { el.innerHTML = cpCountdownHtml(cd.at); });
      document.querySelectorAll('[data-cp-countdown-label]').forEach(function (el) { el.textContent = cd.label; });
      // 到点（闪购开场、结束）重新拉一次数据，开场后才拿得到码
      if (cd.at - campaignNow() <= 0 && !state.campaignRefreshing) {
        state.campaignRefreshing = true;
        setTimeout(function () {
          loadCampaign().then(function () { state.campaignRefreshing = false; if (state.route === started) render(); });
        }, 1500);
      }
    }, 1000);
  }

  // 雪夜插画：星点 + 月亮 + 松林剪影（固定种子，每次渲染一样）
  function cpSceneSvg(h) {
    if (cpSpring()) return cpSpringSceneSvg(h);
    var seed = 7;
    function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }
    var dots = '';
    for (var i = 0; i < 46; i++) {
      dots += '<circle cx="' + (rnd() * 390).toFixed(1) + '" cy="' + (rnd() * (h - 40)).toFixed(1) + '" r="' + (0.5 + rnd() * 1.2).toFixed(1) + '" opacity="' + (0.2 + rnd() * 0.55).toFixed(2) + '"/>';
    }
    function pine(x, hh) {
      var w = hh * 0.62, p = '';
      for (var k = 0; k < 3; k++) {
        var top = h - hh + k * hh * 0.26, bw = w * (0.55 + k * 0.22);
        p += '<path d="M' + x + ' ' + top.toFixed(1) + 'L' + (x - bw / 2).toFixed(1) + ' ' + (top + hh * 0.42).toFixed(1) + 'L' + (x + bw / 2).toFixed(1) + ' ' + (top + hh * 0.42).toFixed(1) + 'Z"/>';
      }
      return p + '<rect x="' + (x - 1) + '" y="' + (h - hh * 0.1).toFixed(1) + '" width="2" height="' + (hh * 0.1 + 2).toFixed(1) + '"/>';
    }
    return '<svg class="sl-cp-scene" viewBox="0 0 390 ' + h + '" preserveAspectRatio="xMaxYMax slice" aria-hidden="true">' +
      '<g fill="#fff">' + dots + '</g>' +
      '<circle cx="330" cy="50" r="20" fill="#F2E9D4" opacity=".92"/><circle cx="338" cy="44" r="18.5" fill="var(--cp-moon-cut)"/>' +
      '<g fill="var(--cp-pine)">' + pine(252, 66) + pine(294, 92) + pine(338, 60) + pine(372, 82) + '</g>' +
    '</svg>';
  }

  // 羊灯：朝左站，(x, y) 是脚底中点，w 是身宽。蓬松的身子像点着的灯，所以整只带暖光
  function cpSheepSvg(x, y, w, delay) {
    var k = (w / 100).toFixed(3);
    var wool = [[34, 40, 17], [50, 30, 18], [68, 32, 17], [80, 44, 15], [70, 56, 16], [50, 58, 17], [34, 54, 14], [57, 44, 22]].map(function (c) {
      return '<circle cx="' + c[0] + '" cy="' + c[1] + '" r="' + c[2] + '"/>';
    }).join('');
    return '<g transform="translate(' + (x - w / 2).toFixed(1) + ' ' + (y - w * 0.88).toFixed(1) + ') scale(' + k + ')">' +
      '<circle cx="54" cy="44" r="78" fill="url(#slCpGlow)"/>' +
      '<g class="sl-cp-sheep" style="animation-delay:' + delay + 's">' +
        '<g stroke="#c9795c" stroke-width="6.5" stroke-linecap="round"><path d="M40 66V85M52 68V85M66 68V85M78 62V85"/></g>' +
        '<g fill="var(--cp-wool)">' + wool + '</g>' +
        '<ellipse cx="58" cy="46" rx="26" ry="20" fill="url(#slCpLit)"/>' +
        '<path d="M52 36c-7 0-9 8-3 9 4 .5 6-4 3-6M74 50c-7 0-9 8-3 9 4 .5 6-4 3-6" fill="none" stroke="#c9745a" stroke-opacity=".5" stroke-width="2.4" stroke-linecap="round"/>' +
        // 头、耳朵、弯角、眼睛
        '<path d="M32 22C22 20 12 27 8 38c-3 8 2 14 9 14 10 0 19-8 21-18 1-6-1-11-6-12z" fill="#f0b48f"/>' +
        '<path d="M31 23c-3-10 12-15 19-6 6 8 0 19-9 18-7-1-8-10-2-11 4-.5 5 4 2 5" fill="none" stroke="#b8402e" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"/>' +
        '<circle cx="20" cy="35" r="2.8" fill="#4a1a14"/>' +
      '</g></g>';
  }

  // 灯夜插画：星点 + 三盏灯笼（轻轻摇）+ 飞檐剪影和亮着的窗。除夕、初一没有月亮，所以不画
  function cpSpringSceneSvg(h) {
    var seed = 11;
    function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }
    function f(n) { return n.toFixed(1); }
    var dots = '';
    for (var i = 0; i < 30; i++) {
      dots += '<circle cx="' + f(rnd() * 390) + '" cy="' + f(rnd() * (h - 70)) + '" r="' + f(0.5 + rnd() * 0.9) + '" opacity="' + (0.15 + rnd() * 0.4).toFixed(2) + '"/>';
    }
    function lantern(x, len, r, delay) {
      var cy = len + r * 0.86, rib = '';
      [0.34, 0.7].forEach(function (k) {
        rib += '<ellipse cx="' + x + '" cy="' + f(cy) + '" rx="' + f(r * k) + '" ry="' + f(r * 0.84) + '"/>';
      });
      return '<circle cx="' + x + '" cy="' + f(cy) + '" r="' + f(r * 2.5) + '" fill="url(#slCpGlow)"/>' +
        '<g class="sl-cp-lan" style="transform-origin:' + x + 'px 0;animation-delay:' + delay + 's">' +
        '<path d="M' + x + ' 0V' + len + '" stroke="var(--cp-line-2)" stroke-width="1"/>' +
        '<ellipse cx="' + x + '" cy="' + f(cy) + '" rx="' + r + '" ry="' + f(r * 0.84) + '" fill="var(--cp-lantern)"/>' +
        '<ellipse cx="' + x + '" cy="' + f(cy + r * 0.1) + '" rx="' + f(r * 0.62) + '" ry="' + f(r * 0.56) + '" fill="url(#slCpLit)"/>' +
        '<g fill="none" stroke="#7d1f1b" stroke-opacity=".45" stroke-width=".9">' + rib + '<path d="M' + x + ' ' + f(cy - r * 0.84) + 'v' + f(r * 1.68) + '"/></g>' +
        '<rect x="' + f(x - r * 0.36) + '" y="' + f(len - 1.5) + '" width="' + f(r * 0.72) + '" height="3.4" rx="1" fill="var(--cp-cap)"/>' +
        '<rect x="' + f(x - r * 0.36) + '" y="' + f(cy + r * 0.84 - 1.8) + '" width="' + f(r * 0.72) + '" height="3.4" rx="1" fill="var(--cp-cap)"/>' +
        '<path d="M' + x + ' ' + f(cy + r * 0.84 + 1.6) + 'v' + f(r * 0.8) + 'M' + f(x - 2.4) + ' ' + f(cy + r * 0.84 + 1.6) + 'v' + f(r * 0.6) + 'M' + f(x + 2.4) + ' ' + f(cy + r * 0.84 + 1.6) + 'v' + f(r * 0.6) + '" stroke="var(--cp-lantern)" stroke-width="1"/>' +
      '</g>';
    }
    // 飞檐：中间平、两头往上翘；下面是墙，w 是屋檐宽
    function house(x, y, w, lit) {
      var a = w / 2, top = y - w * 0.2;
      var out = '<path d="M' + f(x - a) + ' ' + f(y - 7) + 'Q' + f(x - a * 0.78) + ' ' + f(y - 2) + ' ' + f(x - a * 0.52) + ' ' + f(top) +
        'H' + f(x + a * 0.52) + 'Q' + f(x + a * 0.78) + ' ' + f(y - 2) + ' ' + f(x + a) + ' ' + f(y - 7) +
        'Q' + f(x + a * 0.86) + ' ' + f(y + 3) + ' ' + f(x + a * 0.7) + ' ' + f(y + 3) + 'H' + f(x - a * 0.7) + 'Q' + f(x - a * 0.86) + ' ' + f(y + 3) + ' ' + f(x - a) + ' ' + f(y - 7) + 'Z"/>' +
        '<rect x="' + f(x - a * 0.62) + '" y="' + f(y + 2) + '" width="' + f(a * 1.24) + '" height="' + f(h - y) + '"/>';
      lit.forEach(function (k) {
        out += '<rect x="' + f(x + k * a - 3.5) + '" y="' + f(y + 11) + '" width="7" height="9" rx="1" fill="#f3b27a" opacity=".62"/>';
      });
      return out;
    }
    return '<svg class="sl-cp-scene" viewBox="0 0 390 ' + h + '" preserveAspectRatio="xMaxYMax slice" aria-hidden="true">' +
      '<defs><radialGradient id="slCpGlow"><stop offset="0" stop-color="#ff7a5c" stop-opacity=".3"/><stop offset="1" stop-color="#ff7a5c" stop-opacity="0"/></radialGradient>' +
      '<radialGradient id="slCpLit"><stop offset="0" stop-color="#ffd2a6" stop-opacity=".85"/><stop offset="1" stop-color="#ffd2a6" stop-opacity="0"/></radialGradient></defs>' +
      '<g fill="#fff">' + dots + '</g>' +
      '<g fill="var(--cp-roof-far)">' + house(214, h - 20, 84, []) + house(352, h - 44, 96, []) + '</g>' +
      '<g fill="var(--cp-roof)">' + house(280, h - 32, 104, [-0.3, 0.3]) + house(374, h - 22, 82, [-0.2]) + '</g>' +
      // 羊年：屋脊上站一大一小、远处再站一只，凑成「三羊开泰」；首页横幅矮，远处那只会撞上箭头，不画
      (cpZodiac().animal === '羊' ? (h > 160 ? cpSheepSvg(357, h - 62, 26, -2.4) : '') + cpSheepSvg(272, h - 52, 42, 0) + cpSheepSvg(302, h - 52, 21, -1.2) : '') +
      lantern(352, Math.round(h * 0.16), 17, 0) + lantern(306, Math.round(h * 0.07), 12, -1.6) + lantern(262, Math.round(h * 0.13), 9, -3) +
    '</svg>';
  }

  function cpMusicBtnHtml(extra) {
    var c = state.campaign;
    if (!c || !c.music || !c.music.enable) return '';
    var on = campaignMusic.playing;
    return '<button type="button" class="sl-cp-chip' + (on ? ' is-on' : '') + (extra || '') + '" data-action="cp-music" aria-pressed="' + on + '">' +
      '<span class="sl-cp-eq" aria-hidden="true"><i></i><i></i><i></i></span>' + (on ? '音乐播放中' : cpWords().music) + '</button>';
  }
  function cpSnowBtnHtml() {
    if (!state.campaign || !state.campaign.snow) return '';
    var on = snowWanted();
    return '<button type="button" class="sl-cp-chip' + (on ? ' is-on' : '') + '" data-action="cp-snow" aria-pressed="' + on + '">' + (cpSpring() ? ICONS.blossom : ICONS.snow) + (on ? cpWords().fxOn : cpWords().fx) + '</button>';
  }

  // 首页：活动期间在活动区最上面放一张雪夜横幅
  function renderHomeCampaign() {
    if (!campaignOn() || !state.campaign.home) return '';
    var c = state.campaign;
    var cd = campaignCountdown();
    var lead = c.main ? (c.main.periods.length ? c.main.periods.join('、') + ' ' : '') + c.main.discount : (c.subtitle || '');
    return (
      '<div class="sl-cp-home' + cpCls() + '" role="button" tabindex="0" data-nav="campaign" aria-label="' + esc(c.title) + '">' +
        cpSceneSvg(150) +
        '<div class="sl-cp-home-body">' +
          '<span class="sl-cp-eyebrow">' + esc(cpMd(c.start_at)) + ' — ' + esc(cpMd(c.end_at)) + '</span>' +
          '<b>' + esc(c.title) + '</b>' +
          '<span class="sl-cp-home-sub">' + esc(lead) + '</span>' +
          '<span class="sl-cp-cd is-sm"><span data-cp-countdown-label>' + esc(cd.label) + '</span><span class="sl-cp-cd-n" data-cp-countdown>' + cpCountdownHtml(cd.at) + '</span></span>' +
        '</div>' +
        '<span class="sl-cp-home-go" aria-hidden="true">›</span>' +
        (c.music && c.music.enable ? '<div class="sl-cp-home-music">' + cpMusicBtnHtml(' is-sm') + '</div>' : '') +
      '</div>'
    );
  }

  function cpFlashRow(f) {
    var tagMap = { upcoming: '即将开始', ongoing: '进行中', soldout: '已抢完', ended: '已结束' };
    var pct = f.total && f.remaining != null ? Math.max(0, Math.min(100, Math.round((f.total - f.remaining) / f.total * 100))) : 0;
    var right = f.status === 'ongoing' && f.code
      ? '<div class="sl-cp-flash-code"><code>' + esc(f.code) + '</code><button type="button" class="sl-cp-btn is-sm" data-action="cp-use" data-code="' + esc(f.code) + '">去抢</button></div>'
      : '<span class="sl-cp-tag' + (f.status === 'ongoing' ? ' is-on' : '') + '">' + tagMap[f.status] + '</span>';
    var sub = f.status === 'ongoing' && f.remaining != null ? '剩余 ' + f.remaining + (f.total ? ' / ' + f.total : '') + ' 个' : (f.note || '');
    if (f.status === 'ongoing' && f.plan_names && f.plan_names.length) sub += ' · ' + f.plan_names.join('、');
    return (
      '<div class="sl-cp-flash is-' + f.status + '">' +
        '<div class="sl-cp-flash-dt"><b>' + esc(cpMd(f.start_at)) + '</b><span>' + esc(cpHm(f.start_at)) + '</span></div>' +
        '<div class="sl-cp-flash-m"><b>' + esc(f.title) + (f.discount && f.title.indexOf(f.discount.replace(' ', '')) === -1 && f.title.indexOf(f.discount) === -1 ? ' · ' + esc(f.discount) : '') + '</b>' +
          '<span>' + esc(sub) + '</span>' +
          (f.total ? '<div class="sl-cp-bar"><i style="width:' + pct + '%"></i></div>' : '') +
        '</div>' + right +
      '</div>'
    );
  }

  function cpStep(done, n, title, desc, action) {
    return '<div class="sl-cp-step' + (done ? ' is-done' : '') + '">' +
      '<span class="sl-cp-ck" aria-hidden="true">' + (done ? ICONS.check : n) + '</span>' +
      '<div class="sl-cp-step-m"><b>' + title + '</b>' + (desc ? '<span>' + desc + '</span>' : '') + '</div>' + (action || '') +
    '</div>';
  }

  function cpTelegramCard(t) {
    if (!t || !t.enable) return '';
    var link = function (url, label) {
      return url && isSafeUrl(url) ? '<a class="sl-cp-btn is-ghost is-sm" href="' + esc(url) + '" target="_blank" rel="noopener">' + label + '</a>' : '';
    };
    var steps = [
      cpStep(t.bound, 1, '绑定 Telegram 机器人', t.bound ? '已绑定' : '绑定后机器人才认得你', t.bound ? '' : '<button type="button" class="sl-cp-btn is-sm" data-action="cp-tg-bind">去绑定</button>'),
      cpStep(t.rewarded, 2, '关注星屿频道', '礼品卡只在频道掉落，记得打开通知', link(t.channel_url, '打开频道'))
    ];
    if (t.promo) {
      steps.push(cpStep(t.claimed, 3, '进群发「' + esc(t.keyword) + '」', t.claimed ? '已领到专属 ' + esc(t.promo_discount) + '码' : '领一张只属于你的 ' + esc(t.promo_discount) + '码',
        t.claimed ? '<button type="button" class="sl-cp-btn is-ghost is-sm" data-action="open-tg-promo">查看</button>' : '<button type="button" class="sl-cp-btn is-sm" data-action="open-tg-promo">去领取</button>'));
    } else if (t.group_url) {
      steps.push(cpStep(false, 3, '加入交流群', '闪购口令群里先发', link(t.group_url, '加入群组')));
    }
    var done = (t.bound ? 1 : 0) + (t.rewarded ? 1 : 0) + (t.promo && t.claimed ? 1 : 0);
    var reward = '';
    if (t.reward_chances > 0) {
      reward = t.rewarded
        ? '<div class="sl-cp-reward is-done">' + ICONS.check + '已领 ' + esc(t.reward_chances) + ' 次' + lotteryFlipWords().unit + '机会</div>'
        : '<button type="button" class="sl-cp-reward" data-action="cp-tg-reward"' + (t.bound ? '' : ' disabled') + '>' +
            '<span>绑定并关注频道后，领 <b>' + esc(t.reward_chances) + '</b> 次' + lotteryFlipWords().unit + '机会</span><em>领取</em></button>';
    }
    return (
      '<div class="sl-cp-sec"><span>Telegram 专属福利</span><span>已完成 ' + done + '/' + steps.length + '</span></div>' +
      '<div class="sl-cp-card">' +
        '<div class="sl-cp-tg-h"><span class="sl-cp-tg-ic" aria-hidden="true">' + ICONS.tgPlane + '</span>' +
          '<div><b>加入星屿频道和交流群</b><span>礼品卡只在频道掉落，闪购口令群里先发</span></div></div>' +
        '<div class="sl-cp-steps">' + steps.join('') + '</div>' + reward +
        (state.campaign.giftcard_note ? '<div class="sl-cp-drop">' + ICONS.gift + '<span>' + esc(state.campaign.giftcard_note) + '</span></div>' : '') +
      '</div>'
    );
  }

  function cpCheckinTile() {
    var k = state.checkin;
    if (!k || !k.enable) return '';
    var days = k.days || [];
    var streak = Number(k.streak) || 0;
    var dots = days.map(function (d, i) { return '<i' + (i < streak % (days.length || 1) || (streak && streak % days.length === 0) ? ' class="on"' : '') + '></i>'; }).join('');
    var btn = k.can_checkin
      ? '<button type="button" class="sl-cp-btn is-sm is-block" data-action="do-checkin">签到领 ' + esc(checkinMbText(k.today_reward_mb, true)) + '</button>'
      : '<span class="sl-cp-done">' + ICONS.check + '今天已签到</span>';
    return '<div class="sl-cp-card sl-cp-mini">' +
      '<span class="sl-cp-mini-k">连续签到' + (streak ? ' · 第 ' + streak + ' 天' : '') + '</span>' +
      '<b class="sl-cp-mini-v">+' + esc(checkinMbText(k.today_reward_mb || (days[0] && days[0].mb) || 0, true)) + '</b>' +
      (dots ? '<div class="sl-cp-dots" aria-hidden="true">' + dots + '</div>' : '') +
      '<span class="sl-cp-mini-x">抵扣已用流量，不增加套餐上限</span>' + btn +
    '</div>';
  }
  function cpLotteryTile() {
    var l = state.lottery;
    if (!l || !l.enable) return '';
    var left = l.chance ? l.chance.left : 0;
    var oc = (state.campaign.order_chances || []).map(function (x) { return x.label + ' ' + x.chances + ' 次'; });
    return '<div class="sl-cp-card sl-cp-mini">' +
      '<span class="sl-cp-mini-k">' + esc(l.title || '幸运抽奖') + '</span>' +
      '<b class="sl-cp-mini-v">' + (l.reason ? '<small>' + esc(l.reason) + '</small>' : '剩余 ' + esc(left) + ' 次') + '</b>' +
      '<span class="sl-cp-mini-x">' + (oc.length ? '下单送：' + esc(oc.join('，')) : '签到、下单都送次数') + '</span>' +
      '<button type="button" class="sl-cp-btn is-sm is-block' + (left > 0 ? '' : ' is-ghost') + '" data-nav="lottery">' + (left > 0 ? lotteryFlipWords().use : '看看奖品') + '</button>' +
    '</div>';
  }
  function cpRechargeCard() {
    var r = state.recharge;
    if (!r || !r.enable || !(r.bonus || []).length) return '';
    return '<div class="sl-cp-sec"><span>余额充值赠送</span><span>赠送部分不参与返佣</span></div>' +
      '<div class="sl-cp-card sl-cp-chips">' + r.bonus.slice(0, 4).map(function (b) {
        return '<button type="button" data-action="cp-recharge"><b>' + money2(b.amount) + '</b>送 <em>' + money2(b.bonus) + '</em></button>';
      }).join('') + '</div>';
  }

  function renderCampaign() {
    var c = state.campaign;
    if (!campaignOn()) {
      return '<div class="ios-card ios-card-pad" style="text-align:center;padding:40px 20px">' +
        '<div style="font-size:15px;font-weight:600">活动已结束</div>' +
        '<div class="sl-muted" style="font-size:12.5px;margin-top:6px">感谢参与，更多活动请看活动中心</div>' +
        '<button type="button" class="ios-btn ios-btn-primary ios-btn-sm" data-nav="activity" style="margin-top:14px">去活动中心</button></div>';
    }
    var cd = campaignCountdown();
    var m = c.main;
    var main = m ? (
      '<div class="sl-cp-sec"><span>长周期专享</span><span>' + esc(m.note || '') + '</span></div>' +
      '<div class="sl-cp-card sl-cp-ticket">' +
        '<div class="sl-cp-ticket-l"><b class="sl-cp-big">' + esc(m.discount.replace(' 折', '')) + (m.discount.indexOf('折') !== -1 ? '<small>折</small>' : '') + '</b>' +
          '<span class="sl-cp-ticket-t">' + esc(m.title || (m.periods.length ? m.periods.join('、') + '通用' : '全部套餐通用')) + '</span>' +
          '<span class="sl-cp-ticket-s">有效至 ' + esc(cpMd(m.ended_at)) + (m.plan_names.length ? ' · ' + esc(m.plan_names.join('、')) : '') + '</span></div>' +
        '<div class="sl-cp-ticket-r"><code>' + esc(m.code) + '</code>' +
          (m.soldout ? '<span class="sl-cp-tag">已用完</span>' : '<button type="button" class="sl-cp-btn is-sm" data-action="cp-use" data-code="' + esc(m.code) + '">去选套餐</button>') +
          '<button type="button" class="sl-cp-link" data-action="cp-copy" data-code="' + esc(m.code) + '">复制</button></div>' +
      '</div>'
    ) : '';
    var flashes = (c.flashes || []).length ? (
      '<div class="sl-cp-sec"><span>限时闪购</span><span>' + ((c.flashes[0] && c.flashes[0].total) ? '每场限量 ' + c.flashes[0].total : '开场后才显示口令') + '</span></div>' +
      '<div class="sl-cp-card sl-cp-flashes">' + c.flashes.map(cpFlashRow).join('') + '</div>'
    ) : '';
    var tiles = cpCheckinTile() + cpLotteryTile();
    var rech = cpRechargeCard();
    return (
      '<div class="sl-cp' + cpCls() + '">' +
        '<div class="sl-cp-hero">' + cpSceneSvg(240) +
          '<div class="sl-cp-hero-body">' +
            '<span class="sl-cp-eyebrow">' + cpWords().eyebrow + ' · ' + esc(cpMd(c.start_at)) + ' — ' + esc(cpMd(c.end_at)) + '</span>' +
            '<h2>' + esc(c.title) + '</h2>' +
            (c.subtitle ? '<p>' + esc(c.subtitle) + '</p>' : '') +
            '<div class="sl-cp-ctrls">' + cpMusicBtnHtml() + cpSnowBtnHtml() + '</div>' +
          '</div>' +
          '<div class="sl-cp-cd"><span data-cp-countdown-label>' + esc(cd.label) + '</span><span class="sl-cp-cd-n" data-cp-countdown>' + cpCountdownHtml(cd.at) + '</span></div>' +
        '</div>' +
        // 电脑端两栏：左栏优惠码 + 闪购 + 充值，右栏 Telegram + 签到/抽奖；手机端 .sl-cp-col 用 display:contents 摊平，充值靠 order 排回最后，顺序不变
        '<div class="sl-cp-cols">' +
          '<div class="sl-cp-col">' + main + flashes + (rech ? '<div class="sl-cp-rc">' + rech + '</div>' : '') + '</div>' +
          '<div class="sl-cp-col">' + cpTelegramCard(c.telegram) + (tiles ? '<div class="sl-cp-grid">' + tiles + '</div>' : '') + '</div>' +
        '</div>' +
        '<p class="sl-cp-foot">活动时间 ' + esc(fmtDate(c.start_at, true)) + ' 至 ' + esc(fmtDate(c.end_at, true)) + '。一张订单只能用一个优惠码；流量奖励用来抵扣已用流量。</p>' +
      '</div>'
    );
  }

  function bindCampaign(root) {
    root.querySelectorAll('[data-action="cp-use"]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        ev.stopPropagation();
        state.checkoutCoupon = el.getAttribute('data-code');
        if (state.sheetOpen) closeSheet();
        navigate('plan');
        toast('选好套餐后会自动填入优惠码');
      });
    });
    root.querySelectorAll('[data-action="cp-copy"]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.stopPropagation(); copyText(el.getAttribute('data-code'), '优惠码已复制，下单时填入即可'); });
    });
    root.querySelectorAll('[data-action="cp-music"]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.stopPropagation(); toggleCampaignMusic(); });
    });
    root.querySelectorAll('[data-action="cp-snow"]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        ev.stopPropagation();
        try { localStorage.setItem(fxPrefKey(), snowWanted() ? 'off' : 'on'); } catch (e) {}
        syncSnow();
        render();
      });
    });
    root.querySelectorAll('[data-action="cp-tg-bind"]').forEach(function (el) {
      el.addEventListener('click', function () { openTelegramSheet(); });
    });
    root.querySelectorAll('[data-action="cp-recharge"]').forEach(function (el) {
      el.addEventListener('click', function () {
        if (state.recharge) openRechargeSheet();
      });
    });
    root.querySelectorAll('[data-action="cp-tg-reward"]').forEach(function (el) {
      el.addEventListener('click', function () {
        runBusy(el, '确认中...', function () {
          return api('user/campaign/telegramReward', { method: 'POST', body: {} }).then(function (r) {
            toast('已领取 ' + ((r.data && r.data.chances) || '') + ' 次' + lotteryFlipWords().unit + '机会');
            return Promise.all([loadCampaign(), api('user/lottery/status').then(function (x) { state.lottery = x.data || null; }).catch(function () {})]).then(render);
          }).catch(function (e) {
            toast((e && e.message) || '领取失败，请稍后再试', true);
            if (/关注/.test((e && e.message) || '') && state.campaign && state.campaign.telegram && state.campaign.telegram.channel_url) {
              setTimeout(function () { toast('先点「打开频道」关注，回来再领', true); }, 1800);
            }
          });
        });
      });
    });
    root.querySelectorAll('.sl-cp-home').forEach(function (el) {
      el.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); navigate('campaign'); } });
    });
  }

  // 首页打开时弹一次（每个活动配置版本每人一次）。优先级：公告 > 节日活动 > 普通活动
  var CAMPAIGN_POPUP_KEY = 'SL_CAMPAIGN_POPUP';
  function maybePopupCampaign() {
    if (state.route !== 'dashboard' || state.sheetOpen || state.activityPopupDone || !campaignOn() || !state.campaign.popup) return false;
    var c = state.campaign;
    var key = c.start_at + ':' + c.version;
    var seen = '';
    try { seen = localStorage.getItem(CAMPAIGN_POPUP_KEY) || ''; } catch (e) {}
    if (seen === key) return false;
    state.activityPopupDone = true;
    try { localStorage.setItem(CAMPAIGN_POPUP_KEY, key); } catch (e) {}
    setTimeout(function () {
      if (state.route === 'dashboard' && !state.sheetOpen) openCampaignPopup();
    }, 700);
    return true;
  }
  function openCampaignPopup() {
    var c = state.campaign;
    var items = [];
    if (c.main) items.push((c.main.periods.length ? c.main.periods.join('、') : '全部套餐') + ' ' + c.main.discount + (c.main.note ? '，' + c.main.note.split('·')[0].trim() : ''));
    (c.flashes || []).filter(function (f) { return f.status === 'upcoming' || f.status === 'ongoing'; }).slice(0, 2).forEach(function (f) {
      items.push(cpMd(f.start_at) + ' ' + cpHm(f.start_at) + ' ' + f.title + (f.total ? '，限量 ' + f.total + ' 个' : ''));
    });
    if (c.telegram && c.telegram.enable && c.giftcard_note) items.push('礼品卡只在 Telegram 频道掉落');
    var tg = c.telegram && c.telegram.enable && c.telegram.channel_url && isSafeUrl(c.telegram.channel_url) ? c.telegram.channel_url : '';
    var html =
      '<div class="sl-cp-pop' + cpCls() + '">' +
        '<div class="sl-cp-hero is-pop">' + cpSceneSvg(190) +
          '<div class="sl-cp-hero-body"><span class="sl-cp-eyebrow">' + cpWords().eyebrow + ' · ' + esc(cpMd(c.start_at)) + ' — ' + esc(cpMd(c.end_at)) + '</span>' +
          '<h2>' + esc(c.title) + '</h2>' + (c.subtitle ? '<p>' + esc(c.subtitle) + '</p>' : '') + '</div></div>' +
        (items.length ? '<ul class="sl-cp-pop-list">' + items.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>' : '') +
        '<div class="sl-cp-pop-acts">' +
          '<button type="button" class="ios-btn ios-btn-primary ios-btn-block" data-action="cp-pop-go">查看活动</button>' +
          (tg ? '<a class="ios-btn ios-btn-gray ios-btn-block" href="' + esc(tg) + '" target="_blank" rel="noopener">' + ICONS.send + '关注 Telegram 频道</a>' : '') +
          (c.music && c.music.enable ? '<button type="button" class="ios-btn ios-btn-gray ios-btn-block" data-action="cp-pop-music">' + ICONS.music + cpWords().pop + '</button>' : '') +
        '</div>' +
      '</div>';
    openSheet(c.title, html, function (root) {
      var go = root.querySelector('[data-action="cp-pop-go"]');
      if (go) go.addEventListener('click', function () { closeSheet(); navigate('campaign'); });
      var mu = root.querySelector('[data-action="cp-pop-music"]');
      if (mu) mu.addEventListener('click', function () { if (!campaignMusic.playing) toggleCampaignMusic(); closeSheet(); });
    });
  }

  /* ---- 下雪：一层不挡点击的 canvas，只在活动期的首页和活动页飘；系统开了「减少动态效果」或用户关掉就不飘 ---- */
  // 新春主题同一层 canvas 改飘梅花瓣，活动页头图上再放几朵小烟花；开关单独记，关过下雪的人不受影响
  var SNOW_KEY = 'SL_CP_SNOW';
  function fxPrefKey() { return cpSpring() ? 'SL_CP_PETAL' : SNOW_KEY; }
  var snowFx = { canvas: null, raf: 0, flakes: [], sparks: [], nextBurst: 0, theme: '', w: 0, h: 0, last: 0 };
  function snowWanted() {
    if (!campaignOn() || !state.campaign.snow) return false;
    var pref = '';
    try { pref = localStorage.getItem(fxPrefKey()) || ''; } catch (e) {}
    if (pref === 'off') return false;
    if (pref !== 'on' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return false;
    return true;
  }
  function syncSnow() {
    var want = snowWanted() && (state.route === 'campaign' || state.route === 'dashboard') && !isAuthRoute(state.route);
    if (want) startSnow(); else stopSnow();
  }
  function startSnow() {
    if (snowFx.canvas && snowFx.theme !== cpCls()) stopSnow();
    if (snowFx.canvas) return;
    snowFx.theme = cpCls();
    var cv = document.createElement('canvas');
    cv.className = 'sl-snow';
    cv.setAttribute('aria-hidden', 'true');
    document.body.appendChild(cv);
    snowFx.canvas = cv;
    resizeSnow();
    window.addEventListener('resize', resizeSnow);
    document.addEventListener('visibilitychange', onSnowVisibility);
    snowFx.last = 0;
    snowFx.raf = requestAnimationFrame(snowFrame);
  }
  function stopSnow() {
    if (!snowFx.canvas) return;
    cancelAnimationFrame(snowFx.raf);
    window.removeEventListener('resize', resizeSnow);
    document.removeEventListener('visibilitychange', onSnowVisibility);
    snowFx.canvas.remove();
    snowFx.canvas = null;
    snowFx.flakes = [];
    snowFx.sparks = [];
    snowFx.nextBurst = 0;
  }
  function onSnowVisibility() {
    if (!snowFx.canvas) return;
    cancelAnimationFrame(snowFx.raf);
    if (!document.hidden) { snowFx.last = 0; snowFx.raf = requestAnimationFrame(snowFrame); }
  }
  function resizeSnow() {
    var cv = snowFx.canvas;
    if (!cv) return;
    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    snowFx.w = window.innerWidth;
    snowFx.h = window.innerHeight;
    cv.width = Math.round(snowFx.w * dpr);
    cv.height = Math.round(snowFx.h * dpr);
    cv.getContext('2d').setTransform(dpr, 0, 0, dpr, 0, 0);
    var n = Math.round(Math.min(130, Math.max(45, snowFx.w * snowFx.h / 8000)));
    if (cpSpring()) n = Math.round(n * 0.26);
    snowFx.flakes = [];
    for (var i = 0; i < n; i++) snowFx.flakes.push(newFlake(true));
  }
  // 雪花贴图：先画到离屏小画布上，每帧只 drawImage，手机上也不费电。
  // soft = 柔和的圆形雪团（中心实、边缘虚）；crystal = 近处少量六角冰晶
  var snowSprites = {};
  function snowSprite(kind, rgb) {
    var key = kind + rgb;
    if (snowSprites[key]) return snowSprites[key];
    var S = 64, c = document.createElement('canvas');
    c.width = c.height = S;
    var g = c.getContext('2d'), m = S / 2;
    if (kind === 'soft') {
      var grd = g.createRadialGradient(m, m, 0, m, m, m);
      grd.addColorStop(0, 'rgba(' + rgb + ',1)');
      grd.addColorStop(0.35, 'rgba(' + rgb + ',0.85)');
      grd.addColorStop(0.7, 'rgba(' + rgb + ',0.25)');
      grd.addColorStop(1, 'rgba(' + rgb + ',0)');
      g.fillStyle = grd;
      g.fillRect(0, 0, S, S);
    } else if (kind === 'petal') {
      // 一片梅花瓣：上圆下尖、顶端微微内凹，从瓣尖往根部变深
      var pg = g.createLinearGradient(m, 6, m, S - 6);
      pg.addColorStop(0, 'rgba(' + rgb + ',0.95)');
      pg.addColorStop(1, 'rgba(' + rgb + ',0.45)');
      g.fillStyle = pg;
      g.beginPath();
      g.moveTo(m, S - 6);
      g.bezierCurveTo(4, S * 0.66, 6, 8, m - 5, 8);
      g.quadraticCurveTo(m, 8, m, 14);
      g.quadraticCurveTo(m, 8, m + 5, 8);
      g.bezierCurveTo(S - 6, 8, S - 4, S * 0.66, m, S - 6);
      g.fill();
    } else {
      var glow = g.createRadialGradient(m, m, 0, m, m, m);
      glow.addColorStop(0, 'rgba(' + rgb + ',0.35)');
      glow.addColorStop(1, 'rgba(' + rgb + ',0)');
      g.fillStyle = glow;
      g.fillRect(0, 0, S, S);
      g.strokeStyle = 'rgba(' + rgb + ',0.95)';
      g.lineCap = 'round';
      g.translate(m, m);
      for (var k = 0; k < 6; k++) {
        g.rotate(Math.PI / 3);
        g.lineWidth = 2.6;
        g.beginPath(); g.moveTo(0, 0); g.lineTo(0, -m * 0.78); g.stroke();
        g.lineWidth = 2;
        g.beginPath();
        g.moveTo(0, -m * 0.38); g.lineTo(-m * 0.16, -m * 0.52);
        g.moveTo(0, -m * 0.38); g.lineTo(m * 0.16, -m * 0.52);
        g.moveTo(0, -m * 0.58); g.lineTo(-m * 0.11, -m * 0.68);
        g.moveTo(0, -m * 0.58); g.lineTo(m * 0.11, -m * 0.68);
        g.stroke();
      }
    }
    snowSprites[key] = c;
    return c;
  }
  function newFlake(anywhere) {
    // z 是远近：0 最远（小、慢、淡），1 最近（大、快、晃得多）。远处的多、近处的少
    var z = Math.pow(Math.random(), 1.6);
    var near = z > 0.68;
    if (cpSpring()) {
      var ps = 4 + z * 7;
      return {
        x: Math.random() * snowFx.w, y: anywhere ? Math.random() * snowFx.h : -ps, z: z, size: ps, kind: 'petal',
        vy: 14 + z * 26 + Math.random() * 8, sway: 14 + z * 26, phase: Math.random() * Math.PI * 2, freq: 0.5 + Math.random() * 0.5,
        rot: Math.random() * Math.PI * 2, spin: (Math.random() - 0.5) * 1.6, a: 0.35 + z * 0.5
      };
    }
    var crystal = near && Math.random() < 0.5;
    var size = crystal ? 9 + Math.random() * 7 : 1.6 + z * 7 + (near ? Math.random() * 4 : 0);
    return {
      x: Math.random() * snowFx.w,
      y: anywhere ? Math.random() * snowFx.h : -size,
      z: z,
      size: size,
      kind: crystal ? 'crystal' : 'soft',
      vy: 16 + z * 52 + Math.random() * 10,       // px/s，近的落得快
      sway: 5 + z * 24 + Math.random() * 8,
      phase: Math.random() * Math.PI * 2,
      freq: 0.35 + Math.random() * 0.6,
      rot: Math.random() * Math.PI,
      spin: (Math.random() - 0.5) * 1.2,
      a: crystal ? 0.75 : 0.3 + z * 0.55 + Math.random() * 0.1
    };
  }
  function snowFrame(t) {
    if (!snowFx.canvas) return;
    var dt = snowFx.last ? Math.min(0.05, (t - snowFx.last) / 1000) : 0;
    snowFx.last = t;
    var ctx = snowFx.canvas.getContext('2d');
    ctx.clearRect(0, 0, snowFx.w, snowFx.h);
    var dark = document.documentElement.classList.contains('dark') || state.route === 'campaign';
    var rgb = dark ? '255,255,255' : '150,175,205';
    var spring = cpSpring();
    var soft = spring ? null : snowSprite('soft', rgb), crystal = spring ? null : snowSprite('crystal', rgb);
    var petal = spring ? snowSprite('petal', dark ? '246,178,172' : '221,122,118') : null;
    if (spring && state.route === 'campaign') fireworksFrame(ctx, t, dt);
    // 缓慢变化的风，偶尔来一阵
    var sec = t / 1000;
    var wind = Math.sin(sec * 0.11) * 10 + Math.sin(sec * 0.37 + 1.3) * 5 + Math.max(0, Math.sin(sec * 0.05)) * 14;
    for (var i = 0; i < snowFx.flakes.length; i++) {
      var f = snowFx.flakes[i];
      f.y += f.vy * dt;
      f.x += wind * (0.35 + f.z) * dt;
      f.phase += f.freq * dt;
      f.rot += f.spin * dt;
      if (f.y - f.size > snowFx.h) { snowFx.flakes[i] = newFlake(false); continue; }
      if (f.x < -30) f.x += snowFx.w + 60; else if (f.x > snowFx.w + 30) f.x -= snowFx.w + 60;
      var x = f.x + Math.sin(f.phase) * f.sway;
      var d = f.size * 2;
      ctx.globalAlpha = f.a;
      if (f.kind === 'petal') {
        // 横向按正弦压扁，看起来像在空中翻面
        ctx.save();
        ctx.translate(x, f.y);
        ctx.rotate(f.rot);
        ctx.scale(0.35 + 0.65 * Math.abs(Math.cos(f.phase * 1.7)), 1);
        ctx.drawImage(petal, -f.size, -f.size, d, d);
        ctx.restore();
      } else if (f.kind === 'crystal') {
        ctx.save();
        ctx.translate(x, f.y);
        ctx.rotate(f.rot);
        ctx.drawImage(crystal, -f.size, -f.size, d, d);
        ctx.restore();
      } else {
        ctx.drawImage(soft, x - f.size, f.y - f.size, d, d);
      }
    }
    ctx.globalAlpha = 1;
    snowFx.raf = requestAnimationFrame(snowFrame);
  }

  // 头图右上方的小烟花：隔两三秒放一朵，头图滚出屏幕就不放
  var FIREWORK_RGB = ['255,138,110', '255,214,186', '240,96,88', '255,176,150'];
  function fireworksFrame(ctx, t, dt) {
    if (!snowFx.nextBurst) snowFx.nextBurst = t + 700;
    if (t > snowFx.nextBurst) {
      snowFx.nextBurst = t + 1900 + Math.random() * 1800;
      var hero = document.querySelector('.sl-cp > .sl-cp-hero');
      var box = hero && !state.sheetOpen ? hero.getBoundingClientRect() : null;
      if (box && box.top > -40) {
        var cx = box.left + box.width * (0.64 + Math.random() * 0.26), cy = box.top + box.height * (0.34 + Math.random() * 0.2);
        var rgb = FIREWORK_RGB[Math.floor(Math.random() * FIREWORK_RGB.length)];
        var n = 34 + Math.floor(Math.random() * 14), speed = 40 + Math.random() * 24;
        for (var i = 0; i < n; i++) {
          var ang = i / n * Math.PI * 2 + Math.random() * 0.12, v = speed * (i % 2 ? 1 : 0.6) * (0.92 + Math.random() * 0.16);
          snowFx.sparks.push({ x: cx, y: cy, vx: Math.cos(ang) * v, vy: Math.sin(ang) * v, age: 0, life: 1.15 + Math.random() * 0.5, rgb: rgb });
        }
      }
    }
    ctx.lineCap = 'round';
    snowFx.sparks = snowFx.sparks.filter(function (p) {
      p.age += dt;
      if (p.age >= p.life) return false;
      var drag = Math.pow(0.22, dt);
      p.vx *= drag;
      p.vy = p.vy * drag + 16 * dt;
      p.x += p.vx * dt;
      p.y += p.vy * dt;
      var k = 1 - p.age / p.life;
      ctx.globalAlpha = k * 0.9;
      ctx.strokeStyle = 'rgb(' + p.rgb + ')';
      ctx.lineWidth = 0.7 + k * 0.9;
      ctx.beginPath();
      ctx.moveTo(p.x, p.y);
      ctx.lineTo(p.x - p.vx * 0.13, p.y - p.vy * 0.13);
      ctx.stroke();
      return true;
    });
    ctx.globalAlpha = 1;
  }

  /* ---- 节日音乐：浏览器不允许自动出声，只在用户点按钮后播放。
     默认用 Web Audio 合成八音盒版《Jingle Bells》（曲子是公版，声音是代码现合成的，没有录音版权问题）；
     后台填了音频链接就循环播放那个文件。 ---- */
  var campaignMusic = { playing: false, ctx: null, gain: null, timer: null, next: 0, idx: 0, audio: null };
  // [音名, 拍数]；R 是休止。副歌两遍，结尾留一拍再循环
  var JINGLE = [
    ['E5', 1], ['E5', 1], ['E5', 2], ['E5', 1], ['E5', 1], ['E5', 2], ['E5', 1], ['G5', 1], ['C5', 1.5], ['D5', 0.5], ['E5', 4],
    ['F5', 1], ['F5', 1], ['F5', 1.5], ['F5', 0.5], ['F5', 1], ['E5', 1], ['E5', 1], ['E5', 0.5], ['E5', 0.5], ['E5', 1], ['D5', 1], ['D5', 1], ['E5', 1], ['D5', 2], ['G5', 2],
    ['E5', 1], ['E5', 1], ['E5', 2], ['E5', 1], ['E5', 1], ['E5', 2], ['E5', 1], ['G5', 1], ['C5', 1.5], ['D5', 0.5], ['E5', 4],
    ['F5', 1], ['F5', 1], ['F5', 1], ['F5', 1], ['F5', 1], ['E5', 1], ['E5', 1], ['E5', 0.5], ['E5', 0.5], ['G5', 1], ['G5', 1], ['F5', 1], ['D5', 1], ['C5', 4], ['R', 2]
  ];
  var NOTE_HZ = { C4: 261.63, G4: 392.0, C5: 523.25, D5: 587.33, E5: 659.25, F5: 698.46, G5: 783.99 };
  var BEAT = 0.36;   // 秒/拍，约 166 BPM
  function toggleCampaignMusic() {
    if (campaignMusic.playing) stopCampaignMusic(); else startCampaignMusic();
    document.querySelectorAll('[data-action="cp-music"]').forEach(function (el) {
      el.classList.toggle('is-on', campaignMusic.playing);
      el.setAttribute('aria-pressed', String(campaignMusic.playing));
      var label = el.lastChild;
      if (label && label.nodeType === 3) label.textContent = campaignMusic.playing ? '音乐播放中' : cpWords().music;
    });
  }
  function startCampaignMusic() {
    var c = state.campaign;
    if (!c || !c.music || !c.music.enable) return;
    if (c.music.url && isSafeUrl(c.music.url)) {
      if (!campaignMusic.audio) {
        campaignMusic.audio = new Audio(c.music.url);
        campaignMusic.audio.loop = true;
        campaignMusic.audio.volume = 0.55;
      }
      campaignMusic.audio.play().then(function () { campaignMusic.playing = true; }).catch(function () { toast('音乐加载失败', true); campaignMusic.playing = false; });
      campaignMusic.playing = true;
      return;
    }
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) { toast('当前浏览器不支持播放', true); return; }
    if (!campaignMusic.ctx) {
      campaignMusic.ctx = new AC();
      campaignMusic.gain = campaignMusic.ctx.createGain();
      campaignMusic.gain.gain.value = 0.5;
      campaignMusic.gain.connect(campaignMusic.ctx.destination);
    }
    var ctx = campaignMusic.ctx;
    if (ctx.state === 'suspended') ctx.resume();
    campaignMusic.gain.gain.cancelScheduledValues(ctx.currentTime);
    campaignMusic.gain.gain.setValueAtTime(0.5, ctx.currentTime);
    campaignMusic.playing = true;
    campaignMusic.idx = 0;
    campaignMusic.next = ctx.currentTime + 0.08;
    scheduleJingle();
    campaignMusic.timer = setInterval(scheduleJingle, 120);
  }
  function stopCampaignMusic() {
    campaignMusic.playing = false;
    if (campaignMusic.timer) { clearInterval(campaignMusic.timer); campaignMusic.timer = null; }
    if (campaignMusic.audio) campaignMusic.audio.pause();
    if (campaignMusic.ctx && campaignMusic.gain) {
      var now = campaignMusic.ctx.currentTime;
      campaignMusic.gain.gain.cancelScheduledValues(now);
      campaignMusic.gain.gain.setValueAtTime(campaignMusic.gain.gain.value, now);
      campaignMusic.gain.gain.linearRampToValueAtTime(0, now + 0.25);
    }
  }
  // 往前排 0.5 秒的音符（标准的 lookahead 调度，切后台也不会乱拍）
  function scheduleJingle() {
    var ctx = campaignMusic.ctx;
    if (!ctx || !campaignMusic.playing) return;
    while (campaignMusic.next < ctx.currentTime + 0.5) {
      var n = JINGLE[campaignMusic.idx];
      var dur = n[1] * BEAT;
      if (n[0] !== 'R') {
        musicBoxNote(NOTE_HZ[n[0]], campaignMusic.next, dur, 0.22);
        // 每小节第一拍垫一个低音
        if (campaignMusic.beatPos % 4 === 0) musicBoxNote(campaignMusic.idx >= 11 && campaignMusic.idx < 26 ? NOTE_HZ.G4 : NOTE_HZ.C4, campaignMusic.next, BEAT * 2, 0.08);
      }
      campaignMusic.beatPos = ((campaignMusic.beatPos || 0) + n[1]) % 4;
      campaignMusic.next += dur;
      campaignMusic.idx = (campaignMusic.idx + 1) % JINGLE.length;
      if (campaignMusic.idx === 0) campaignMusic.beatPos = 0;
    }
  }
  function musicBoxNote(hz, at, dur, vol) {
    var ctx = campaignMusic.ctx;
    var env = ctx.createGain();
    env.gain.setValueAtTime(0.0001, at);
    env.gain.exponentialRampToValueAtTime(vol, at + 0.008);
    env.gain.exponentialRampToValueAtTime(0.0001, at + Math.max(0.5, dur * 1.6));
    env.connect(campaignMusic.gain);
    [[1, 'sine', 1], [2, 'sine', 0.3], [4, 'triangle', 0.08]].forEach(function (p) {
      var o = ctx.createOscillator();
      var g = ctx.createGain();
      o.type = p[1];
      o.frequency.value = hz * p[0];
      g.gain.value = p[2];
      o.connect(g);
      g.connect(env);
      o.start(at);
      o.stop(at + Math.max(0.55, dur * 1.7));
    });
  }

  /* -------------------- Shell & Liquid Glass Draggable Dock -------------------- */
  // 二级页 → 返回目标（手机端顶栏显示「‹ 目标页名」，没有站内历史时直接跳过去）
  var SUB_ROUTES = { scale: 'profile', devices: 'profile', order: 'profile', invite: 'profile', traffic: 'dashboard', 'traffic-pack': 'profile', knowledge: 'profile', activity: 'dashboard', lottery: 'activity', campaign: 'dashboard' };

  function pageTitle(route) {
    var map = {
      dashboard: '仪表盘',
      plan: '订阅商店',
      node: '节点状态',
      order: '我的订单',
      ticket: '我的工单',
      invite: '我的邀请',
      traffic: '流量明细',
      'traffic-pack': '流量加油包',
      knowledge: '使用文档',
      devices: '登录设备',
      scale: '用户规模',
      activity: '活动中心',
      campaign: (state.campaign && state.campaign.title) || '节日活动',
      lottery: (state.lottery && state.lottery.title) || '幸运抽奖',
      profile: '我的'
    };
    return map[route] || siteTitle();
  }

  function renderShell(mainHtml) {
    var r = state.route;
    var activeDock = activeDockKey(r);
    var activeIdx = Math.max(0, DOCK_TABS.findIndex(function (t) { return t.key === activeDock; }));
    var isDark = document.documentElement.getAttribute('data-sl-theme') === 'dark';
    var hasEmail = !!((state.info && state.info.email) || (state.sub && state.sub.email));
    var email = (state.info && state.info.email) || (state.sub && state.sub.email) || '控制台';
    var bal = state.info ? money(state.info.balance) : '';
    var onlineNodes = Array.isArray(state.servers) ? state.servers.filter(function (s) { return s.is_online; }).length : null;

    var navItem = function (key, label, icon, badge) {
      return '<button type="button" class="sl-nav-item ' + (r === key ? 'is-active' : '') + '" data-nav="' + key + '">' +
        ICONS[icon] + '<span>' + label + '</span>' +
        (badge != null ? '<span class="ios-pill ios-pill-green" style="margin-left:auto;font-size:11px">' + badge + '</span>' : '') +
      '</button>';
    };

    return (
      '<div class="sl-shell">' +
        '<aside class="sl-sidebar">' +
          '<div>' +
            '<a class="sl-brand" href="#/dashboard"><span class="sl-brand-mark">' + BRAND_MARK_SVG + '</span><span>' + esc(siteTitle()) + '</span></a>' +
            '<div class="sl-nav-group">概览</div>' +
            navItem('dashboard', '仪表盘', 'home') +
            navItem('activity', '活动中心', 'star') +
            navItem('knowledge', '使用文档', 'book') +
            '<div class="sl-nav-group">订阅与节点</div>' +
            navItem('plan', '购买订阅', 'bag') +
            (packOpen() ? navItem('traffic-pack', '流量加油包', 'bolt') : '') +
            navItem('node', '节点状态', 'globe', onlineNodes != null ? onlineNodes + ' 在线' : null) +
            navItem('order', '我的订单', 'receipt') +
            '<div class="sl-nav-group">账户与支持</div>' +
            navItem('invite', '我的邀请', 'gift') +
            navItem('ticket', '我的工单', 'chat') +
            navItem('traffic', '流量明细', 'activity') +
            (capacityOn() ? navItem('scale', '用户规模', 'people') : '') +
          '</div>' +
          '<div class="ios-card ios-row-clickable sl-sidebar-user" data-nav="profile">' +
            '<div class="sl-sidebar-av">' + esc(email.charAt(0).toUpperCase()) + '</div>' +
            '<div style="flex:1;min-width:0"><div style="font-size:12.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(email) + '</div>' +
            (bal ? '<div class="sl-muted sl-tabular" style="font-size:11px">余额 ' + bal + '</div>' : '') + '</div>' +
            '<span class="sl-faint">›</span>' +
          '</div>' +
        '</aside>' +

        '<div class="sl-main">' +
          '<header class="sl-topbar">' +
            '<strong style="font-size:15.5px">' + esc(pageTitle(r)) + '</strong>' +
            '<div style="display:flex;align-items:center;gap:8px">' +
              '<button type="button" id="sl-top-theme" class="ios-btn ios-btn-gray ios-btn-sm" title="切换深浅模式">' + (isDark ? ICONS.moon + '深色' : ICONS.sun + '浅色') + '</button>' +
              '<button type="button" data-action="open-sub-sheet" class="ios-btn ios-btn-primary ios-btn-sm">一键导入订阅</button>' +
            '</div>' +
          '</header>' +

          // 手机端：一级页（底栏五项）用大标题 + 头像；二级页用吸顶导航栏（左上返回、标题居中）。
          // 深浅模式切换放在「我的 → 外观」，顶栏不再放按钮。
          (SUB_ROUTES[r]
            ? '<div class="sl-mobile-header is-sub">' +
                '<button type="button" data-action="go-back" class="sl-navbar-back" aria-label="返回">' +
                  '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
                  '<span>' + esc(pageTitle(SUB_ROUTES[r])) + '</span>' +
                '</button>' +
                '<h1 class="sl-mobile-title">' + esc(pageTitle(r)) + '</h1>' +
                '<span aria-hidden="true"></span>' +
              '</div>'
            : '<div class="sl-mobile-header">' +
                '<h1 class="sl-mobile-title">' + esc(pageTitle(r)) + '</h1>' +
                '<button type="button" data-nav="profile" class="sl-mobile-avatar' + (hasEmail ? '' : ' is-empty') + '" aria-label="我的">' + (hasEmail ? esc(email.charAt(0).toUpperCase()) : '') + '</button>' +
              '</div>') +

          '<main class="sl-content">' + mainHtml + '</main>' +
        '</div>' +
      '</div>'
    );
  }

  var dockApi = null;

  function ensureLiquidDock(activeIdx) {
    var host = document.getElementById('sl-dock-host');
    if (!host) {
      host = document.createElement('div');
      host.id = 'sl-dock-host';
      host.innerHTML =
        '<div class="sl-dock-fade" aria-hidden="true"></div>' +
        '<div class="sl-dock-wrap">' +
          '<nav id="sl-liquid-dock" class="liquid-dock" data-active="' + activeIdx + '" aria-label="底部导航">' +
            '<div class="liquid-lens"></div>' +
            DOCK_TABS.map(function (t, i) {
              return '<div class="liquid-tab ' + (i === activeIdx ? 'is-active' : '') + '" data-index="' + i + '" data-route="' + t.key + '">' +
                ICONS[t.icon] + '<span>' + t.label + '</span>' +
              '</div>';
            }).join('') +
          '</nav>' +
        '</div>';
      document.body.appendChild(host);
      dockApi = bindLiquidDock(host.querySelector('#sl-liquid-dock'), activeIdx);
    }
    host.style.display = '';
    if (dockApi) dockApi.sync(activeIdx);
  }

  function hideLiquidDock() {
    var host = document.getElementById('sl-dock-host');
    if (host) host.style.display = 'none';
  }

  function bindLiquidDock(dock, initialIdx) {
    var lens = dock.querySelector('.liquid-lens');
    var tabs = Array.from(dock.querySelectorAll('.liquid-tab'));
    var activeIdx = Math.max(0, Math.min(tabs.length - 1, Number(initialIdx || 0)));
    var dragging = false;
    var hasDragged = false;
    var startX = 0;

    function slotWidth() {
      var inner = dock.clientWidth - 8;
      return inner > 0 ? inner / tabs.length : 60;
    }

    function applyImmediate(idx) {
      var w = slotWidth();
      lens.style.transition = 'none';
      lens.style.width = w > 0 ? w + 'px' : 'calc((100% - 8px) / ' + tabs.length + ')';
      lens.style.transform = w > 0
        ? 'translate3d(' + (idx * w) + 'px, 0, 0) scale(1)'
        : 'translate3d(' + (idx * 100) + '%, 0, 0) scale(1)';
      tabs.forEach(function (t, i) { t.classList.toggle('is-active', i === idx); });
      void lens.offsetWidth;
      lens.style.transition = '';
    }

    function setVisual(x, scale, previewIdx) {
      var w = slotWidth();
      lens.style.width = w + 'px';
      lens.style.transform = 'translate3d(' + x + 'px, 0, 0) scale(' + scale + ')';
      tabs.forEach(function (t, i) { t.classList.toggle('is-active', i === previewIdx); });
    }

    function snapTo(idx, shouldNav) {
      activeIdx = Math.max(0, Math.min(tabs.length - 1, idx));
      dock.dataset.active = String(activeIdx);
      setVisual(activeIdx * slotWidth(), 1, activeIdx);
      if (shouldNav) {
        var target = tabs[activeIdx] && tabs[activeIdx].dataset.route;
        if (target && target !== state.route) navigate(target);
      }
    }

    function locate(clientX) {
      var rect = dock.getBoundingClientRect();
      var w = slotWidth();
      var rel = clientX - rect.left - 4;
      var maxX = (tabs.length - 1) * w;
      var clampedCenter = Math.max(w / 2, Math.min(rect.width - 8 - w / 2, rel));
      var idx = Math.max(0, Math.min(tabs.length - 1, Math.floor(rel / w)));
      var rawX = Math.max(-4, Math.min(maxX + 4, clampedCenter - w / 2));
      return { idx: idx, rawX: rawX };
    }

    dock.addEventListener('pointerdown', function (e) {
      dragging = true;
      hasDragged = false;
      startX = e.clientX;
      if (dock.setPointerCapture && e.pointerId != null) {
        try { dock.setPointerCapture(e.pointerId); } catch (err) {}
      }
    });

    dock.addEventListener('pointermove', function (e) {
      if (!dragging) return;
      if (!hasDragged && Math.abs(e.clientX - startX) > 6) {
        hasDragged = true;
        dock.classList.add('is-dragging');
      }
      if (!hasDragged) return;
      var pos = locate(e.clientX);
      setVisual(pos.rawX, 1.08, pos.idx);
    });

    function finish(e) {
      if (!dragging) return;
      dragging = false;
      dock.classList.remove('is-dragging');
      var pos = locate(e.clientX);
      snapTo(pos.idx, true);
    }

    dock.addEventListener('pointerup', finish);
    dock.addEventListener('pointercancel', finish);
    window.addEventListener('resize', function () {
      if (!dragging) applyImmediate(activeIdx);
    });

    // Position synchronously without transition on initial mount so it never flies in from the left
    applyImmediate(activeIdx);

    return {
      sync: function (idx) {
        var next = Math.max(0, Math.min(tabs.length - 1, idx));
        if (dragging) return;
        if (next === activeIdx && dock.dataset.active === String(next)) return;
        snapTo(next, false);
      }
    };
  }

  /* -------------------- Render & Event Binding -------------------- */
  // 首次进入某页时的骨架屏：大致还原页面结构，避免整页「正在加载...」白闪
  function renderSkeleton(route) {
    function bar(w, h) { return '<i class="sl-skel" style="width:' + w + ';height:' + (h || 12) + 'px"></i>'; }
    function rows(n) {
      var out = '';
      for (var i = 0; i < n; i++) {
        out += '<div class="ios-row no-inset" style="gap:12px"><i class="sl-skel" style="width:34px;height:34px;border-radius:10px;flex:none"></i>' +
          '<div style="flex:1;display:grid;gap:7px">' + bar((55 + (i * 17) % 35) + '%', 13) + bar((30 + (i * 23) % 30) + '%', 10) + '</div></div>';
      }
      return '<div class="ios-group">' + out + '</div>';
    }
    var head = route === 'dashboard' ? '' : '<div style="display:grid;gap:8px">' + bar('38%', 22) + bar('56%', 12) + '</div>';
    var body;
    if (route === 'dashboard') {
      body = '<div class="sl-bento">' +
        '<div class="ios-card ios-card-pad sl-skel-card" style="min-height:190px"></div>' +
        '<div class="ios-card ios-card-pad" style="display:grid;gap:14px">' + bar('40%', 15) + bar('100%') + bar('100%') + bar('100%') + '</div>' +
        '<div class="ios-card ios-card-pad" style="display:grid;gap:14px">' + bar('40%', 15) + bar('100%') + bar('100%') + bar('100%') + '</div>' +
      '</div>' + rows(3);
    } else if (route === 'plan') {
      var cards = '';
      for (var j = 0; j < 3; j++) cards += '<div class="ios-card ios-card-pad" style="display:grid;gap:12px">' + bar('50%', 16) + bar('40%', 26) + bar('100%') + bar('80%') + bar('100%', 34) + '</div>';
      body = '<div class="sl-grid-3">' + cards + '</div>';
    } else {
      body = rows(route === 'profile' ? 4 : 5);
    }
    return '<div class="sl-stack-col" aria-busy="true" aria-label="正在加载">' + head + body + '</div>';
  }

  function render() {
    var root = document.getElementById('app');
    if (!root) return;
    // 首页公告条的滚动计时器随 DOM 一起销毁，重渲染前先清掉，避免泄漏/多计时器叠加
    if (state.noticeTickerTimer) { clearInterval(state.noticeTickerTimer); state.noticeTickerTimer = null; }
    state.noticeTickerRestart = null;
    state.noticeTickerShow = null;
    document.body.classList.add('sl-ios-body');
    // 登录/注册页没有侧栏：后台「自定义 HTML」页脚要居中并叠在光斑背景上（样式见 ios-app.css 登录段）
    document.body.classList.toggle('sl-auth-mode', isAuthRoute(state.route));

    if (isAuthRoute(state.route)) {
      hideLiquidDock();
      stopSnow();
      if (campaignMusic.playing) stopCampaignMusic();
      root.innerHTML = renderAuth(state.route);
      bindAuthEvents();
      return;
    }

    var bodyHtml = '';
    if (state.loadingRoute) {
      bodyHtml = renderSkeleton(state.route);
    } else if (state.routeError) {
      bodyHtml =
        '<div class="ios-card ios-card-pad" style="text-align:center;padding:40px 20px">' +
          '<div style="font-size:30px">⚠️</div>' +
          '<div style="font-size:15px;font-weight:600;margin-top:8px">页面加载失败</div>' +
          '<div class="sl-muted" style="font-size:12.5px;margin-top:4px">' + esc(state.routeError) + '</div>' +
          '<button type="button" id="sl-route-retry" class="ios-btn ios-btn-primary ios-btn-sm" style="margin-top:14px">重新加载</button>' +
          // 兜底：任何原因卡在加载失败时都能退出重新登录，不必先打开个人页
          '<div style="margin-top:12px"><button type="button" id="sl-route-relogin" class="sl-link-btn" style="background:none;border:0;padding:4px 8px;font-size:12.5px;color:var(--ios-muted);text-decoration:underline;cursor:pointer">退出并重新登录</button></div>' +
        '</div>';
    } else if (state.route === 'dashboard') bodyHtml = renderDashboard();
    else if (state.route === 'plan') bodyHtml = renderPlans();
    else if (state.route === 'node') bodyHtml = renderNodes();
    else if (state.route === 'order') bodyHtml = renderOrders();
    else if (state.route === 'ticket') bodyHtml = renderTickets();
    else if (state.route === 'invite') bodyHtml = renderInvite();
    else if (state.route === 'traffic') bodyHtml = renderTraffic();
    else if (state.route === 'traffic-pack') bodyHtml = renderTrafficPack();
    else if (state.route === 'knowledge') bodyHtml = renderKnowledge();
    else if (state.route === 'activity') bodyHtml = renderActivities();
    else if (state.route === 'lottery') bodyHtml = renderLottery();
    else if (state.route === 'campaign') bodyHtml = renderCampaign();
    else if (state.route === 'profile') bodyHtml = renderProfile();
    else if (state.route === 'devices') bodyHtml = renderDevices();
    else if (state.route === 'scale') bodyHtml = renderScale();
    else bodyHtml = renderDashboard();

    root.innerHTML = renderShell(bodyHtml);
    // 换页时内容区轻量淡入；同一页面的重渲染（筛选、加载完成、刷新）不播放
    if (state.animatedRoute !== state.route) {
      state.animatedRoute = state.route;
      var mainEl = root.querySelector('.sl-content');
      if (mainEl) mainEl.classList.add('sl-page-enter');
    }
    var activeDock = activeDockKey(state.route);
    var activeIdx = Math.max(0, DOCK_TABS.findIndex(function (t) { return t.key === activeDock; }));
    ensureLiquidDock(activeIdx);
    bindShellEvents();
  }

  function bindAuthEvents() {
    var mode = authFlow.mode;
    var steps = authSteps(mode);
    var finePointer = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    // 人机验证组件：当前这一步要发受保护的请求时直接显示；验证码页的组件等点「重新发送」才出现
    var capEl = document.getElementById('sl-captcha');
    if (capEl && !capEl.hidden) mountCaptcha(capEl);
    else destroyCaptcha();
    function withCaptcha(body, action, btn, busyText) {
      // 组件还没出结果时按钮写明在等什么，出结果后换回原来的「发送中」
      if (btn && captcha.el && !captcha.token && captcha.conf && captcha.conf.type !== 'recaptcha-v3') btn.textContent = '等待人机验证…';
      return captchaPayload(action).then(function (extra) {
        if (btn && busyText && document.body.contains(btn)) btn.textContent = busyText;
        for (var k in extra) if (Object.prototype.hasOwnProperty.call(extra, k)) body[k] = extra[k];
        return body;
      });
    }

    document.querySelectorAll('[data-auth-nav]').forEach(function (b) {
      b.addEventListener('click', function () { navigate(b.getAttribute('data-auth-nav')); });
    });
    document.querySelectorAll('[data-auth-step]').forEach(function (b) {
      b.addEventListener('click', function () { authFlow.step = b.getAttribute('data-auth-step'); authFlow.codeError = ''; render(); });
    });
    var themeBtn = document.getElementById('sl-auth-theme');
    if (themeBtn) themeBtn.addEventListener('click', function () {
      // 重渲染前先记下输入中的内容
      var e = document.getElementById('sl-auth-email'); if (e) authFlow.email = e.value.trim();
      var inv = document.getElementById('sl-auth-invite'); if (inv) authFlow.invite = inv.value.trim();
      toggleDarkMode();
    });

    var eye = document.getElementById('sl-pwd-eye');
    if (eye) {
      eye.addEventListener('click', function () {
        var pwd = document.getElementById('sl-auth-pwd');
        var show = pwd.type === 'password';
        pwd.type = show ? 'text' : 'password';
        eye.innerHTML = show ? EYE_OFF_ICON : EYE_ICON;
        eye.setAttribute('aria-pressed', String(show));
        eye.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
      });
    }

    function goStep(step) { authFlow.step = step; render(); }
    function nextOf(step) { return steps[steps.indexOf(step) + 1]; }

    function tickCooldown() {
      if (authCooldownTimer) clearInterval(authCooldownTimer);
      authCooldownTimer = setInterval(function () {
        var btn = document.getElementById('sl-resend');
        var left = authCooldownLeft();
        if (!btn) { if (!left) { clearInterval(authCooldownTimer); authCooldownTimer = null; } return; }
        btn.disabled = left > 0;
        btn.textContent = left ? left + ' 秒后可重新发送' : '重新发送';
        if (!left) { clearInterval(authCooldownTimer); authCooldownTimer = null; }
      }, 1000);
    }

    function sendCode(btn, busyText, isResend) {
      return runBusy(btn, busyText, function () {
        return withCaptcha({ email: authFlow.email }, 'email_verify', btn, busyText).then(function (body) {
          return api('passport/comm/sendEmailVerify', { method: 'POST', noAuth: true, body: body });
        }).then(function () {
          authFlow.cooldownUntil = Date.now() + 60000;
          authFlow.code = '';
          authFlow.codeError = '';
          goStep('code');
          tickCooldown();
          if (isResend) toast('已重新发送验证码');
        }, function (err) { captchaReset(); throw err; });
      });
    }

    var resend = document.getElementById('sl-resend');
    if (resend) {
      if (authCooldownLeft()) tickCooldown();
      resend.addEventListener('click', function () {
        // 重新发送也要过人机验证：先在按钮上方展开组件，验证通过后自动发送
        if (capEl && capEl.hidden) mountCaptcha(capEl);
        sendCode(resend, '发送中…', true);
      });
    }

    // 验证码：一个真实输入框盖在 6 个格子上，粘贴、系统自动填充都能用；填满 6 位自动进入下一步
    var codeEl = document.getElementById('sl-auth-code');
    if (codeEl) {
      var cellsEl = document.querySelectorAll('.sl-otp-cell');
      var paint = function () {
        var v = codeEl.value;
        cellsEl.forEach(function (c, i) {
          c.textContent = v.charAt(i);
          c.classList.toggle('is-filled', !!v.charAt(i));
          c.classList.toggle('is-cur', document.activeElement === codeEl && i === Math.min(v.length, 5));
        });
      };
      codeEl.addEventListener('input', function () {
        codeEl.value = codeEl.value.replace(/\D/g, '').slice(0, 6);
        authFlow.code = codeEl.value;
        if (authFlow.codeError) { authFlow.codeError = ''; var otp = codeEl.closest('.sl-otp'); if (otp) otp.classList.remove('is-error'); var er = document.querySelector('.sl-otp-err'); if (er) er.remove(); }
        var sub = document.getElementById('sl-auth-submit');
        if (sub) sub.disabled = codeEl.value.length !== 6;
        paint();
        if (codeEl.value.length === 6) setTimeout(function () { if (authFlow.step === 'code' && authFlow.code.length === 6) goStep(nextOf('code')); }, 250);
      });
      codeEl.addEventListener('focus', paint);
      codeEl.addEventListener('blur', paint);
      if (finePointer) codeEl.focus();
    }

    var first = document.querySelector('#sl-auth-form .sl-af-input');
    if (first && finePointer && !first.value) first.focus();

    var form = document.getElementById('sl-auth-form');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = document.getElementById('sl-auth-submit');
      var step = authFlow.step;
      var emailEl = document.getElementById('sl-auth-email');
      if (emailEl) {
        var email = emailEl.value.trim();
        if (!EMAIL_RE.test(email)) { toast('邮箱格式不正确', true); emailEl.focus(); return; }
        authFlow.email = email;
      }

      if (mode !== 'login' && step === 'email') {
        if (nextOf('email') === 'code') sendCode(btn, '正在发送…');
        else goStep(nextOf('email'));
        return;
      }
      if (step === 'code') {
        if (authFlow.code.length !== 6) { toast('请输入 6 位验证码', true); return; }
        goStep(nextOf('code'));
        return;
      }

      var password = document.getElementById('sl-auth-pwd').value;
      if (mode !== 'login' && password.length < 8) { toast('密码至少需要 8 位', true); document.getElementById('sl-auth-pwd').focus(); return; }
      var invEl = document.getElementById('sl-auth-invite');
      if (invEl) authFlow.invite = invEl.value.trim();

      var endpoint = 'passport/auth/login';
      var payload = { email: authFlow.email, password: password };
      if (mode === 'register') {
        endpoint = 'passport/auth/register';
        if (steps.indexOf('code') >= 0) payload.email_code = authFlow.code;
        if (authFlow.invite) payload.invite_code = authFlow.invite;
      } else if (mode === 'reset') {
        endpoint = 'passport/auth/forget';
        payload.email_code = authFlow.code;
      }

      var needCaptcha = mode === 'register' && steps.indexOf('code') < 0;
      runBusy(btn, mode === 'login' ? '登录中…' : '请稍候…', function () {
        return (needCaptcha ? withCaptcha(payload, 'register', btn, '请稍候…') : Promise.resolve(payload)).then(function (body) {
          return api(endpoint, { method: 'POST', noAuth: true, body: body });
        }).then(function (r) {
          if (mode === 'reset') {
            authFlow.step = 'email'; authFlow.code = '';
            toast('密码已重置，请登录');
            navigate('login');
            return;
          }
          var authData = r.data && r.data.auth_data;
          if (!authData) throw new Error('登录响应异常');
          authFlow.step = 'email'; authFlow.code = ''; authFlow.invite = '';
          setToken(authData);
          toast(mode === 'register' ? '注册成功，欢迎加入' : '欢迎回来');
          afterLogin('#/dashboard');
        }).catch(function (err) {
          if (needCaptcha) captchaReset();
          // 验证码错误/过期：回到验证码那一步并标红，而不是停在密码页让人摸不着头脑
          if (steps.indexOf('code') >= 0 && /验证码/.test(err.message || '')) {
            authFlow.code = '';
            authFlow.codeError = err.message;
            goStep('code');
            return;
          }
          throw err;
        });
      });
    });
  }

  // 首页公告条滚动：≥2 条时每 5s 换下一条标题（上滑淡入）。悬停/键盘聚焦/弹窗打开/页面切到后台时暂停；
  // 系统开启「减少动态效果」时不自动滚动。没有箭头和圆点，想挑着看就点「全部」进公告中心。
  function bindNoticeTicker() {
    if (state.noticeTickerTimer) { clearInterval(state.noticeTickerTimer); state.noticeTickerTimer = null; }
    state.noticeTickerRestart = null;
    state.noticeTickerShow = null;
    var bar = document.getElementById('sl-notice-bar');
    var ticker = document.getElementById('sl-notice-ticker');
    if (!bar || !ticker) return;
    var items = Array.prototype.slice.call(ticker.children);
    if (items.length < 2) return;
    var hovering = false;
    var focused = false;
    function show(i) {
      var prev = state.noticeTickerIdx;
      var idx = ((i % items.length) + items.length) % items.length;
      if (idx === prev || !document.body.contains(ticker)) return;
      items.forEach(function (el, j) {
        el.classList.toggle('is-active', j === idx);
        el.classList.toggle('is-leaving', j === prev);
        if (j === idx) el.removeAttribute('aria-hidden'); else el.setAttribute('aria-hidden', 'true');
      });
      state.noticeTickerIdx = idx;
    }
    function start() {
      if (state.noticeTickerTimer) clearInterval(state.noticeTickerTimer);
      state.noticeTickerTimer = setInterval(function () {
        if (hovering || focused || state.sheetOpen || document.hidden) return;
        if (!document.body.contains(ticker)) { clearInterval(state.noticeTickerTimer); state.noticeTickerTimer = null; return; }
        show(state.noticeTickerIdx + 1);
      }, 5000);
    }
    state.noticeTickerShow = function (i) { if (i >= 0 && i < items.length) show(i); };
    // 系统开启「减少动态效果」时不自动滚动，但详情翻页时仍同步停在对应那条
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    state.noticeTickerRestart = start;
    bar.addEventListener('mouseenter', function () { hovering = true; });
    bar.addEventListener('mouseleave', function () { hovering = false; start(); });
    bar.addEventListener('focusin', function () { focused = true; });
    bar.addEventListener('focusout', function () { focused = false; });
    start();
  }

  function bindShellEvents() {
    document.querySelectorAll('[data-nav]').forEach(function (el) {
      el.addEventListener('click', function () {
        // 预选结算周期（如流量预警条的「购买重置包」），openPlanCheckoutSheet 用完即清
        state.checkoutPeriod = el.getAttribute('data-checkout-period') || null;
        navigate(el.getAttribute('data-nav'), el.getAttribute('data-param') || undefined);
      });
    });

    var retryBtn = document.getElementById('sl-route-retry');
    if (retryBtn) retryBtn.addEventListener('click', onRouteChange);
    var reloginBtn = document.getElementById('sl-route-relogin');
    if (reloginBtn) reloginBtn.addEventListener('click', function () {
      clearToken();
      state.sub = null; state.info = null;
      navigate('login');
    });

    var topTheme = document.getElementById('sl-top-theme');
    if (topTheme) topTheme.addEventListener('click', toggleDarkMode);
    var mobTheme = document.getElementById('sl-mob-theme');
    if (mobTheme) mobTheme.addEventListener('click', toggleDarkMode);

    document.querySelectorAll('[data-action="open-sub-sheet"]').forEach(function (el) {
      el.addEventListener('click', openSubscribeSheet);
    });
    document.querySelectorAll('[data-action="export-yaml"]').forEach(function (el) {
      el.addEventListener('click', exportClashConfig);
    });
    document.querySelectorAll('[data-action="copy-sub"]').forEach(function (el) {
      el.addEventListener('click', function () {
        copyText(state.sub && state.sub.subscribe_url, '订阅链接已复制');
      });
    });
    document.querySelectorAll('[data-action="open-notice"]').forEach(function (el) {
      el.addEventListener('click', function () {
        var idx = parseInt(el.getAttribute('data-index') || String(state.noticeTickerIdx || 0), 10);
        openNoticeSheet(isNaN(idx) ? 0 : idx);
      });
    });
    document.querySelectorAll('[data-action="open-activity"]').forEach(function (el) {
      el.addEventListener('click', function () {
        var a = findActivity(el.getAttribute('data-activity-id'));
        if (a) openActivitySheet(a);
      });
    });
    bindLotteryPage();
    document.querySelectorAll('[data-action="do-checkin"]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.stopPropagation(); doCheckin(el); });
    });
    document.querySelectorAll('[data-action="open-tg-promo"]').forEach(function (el) {
      el.addEventListener('click', function () { openTgPromoSheet(); });
    });
    var tgpMain = document.querySelector('.sl-content');
    if (tgpMain) bindTgPromoActions(tgpMain);
    document.querySelectorAll('[data-action="activity-remind"]').forEach(function (el) {
      el.addEventListener('click', function () { toggleActivityRemind(el.getAttribute('data-activity-id')); });
    });
    document.querySelectorAll('[data-action="toggle-ended"]').forEach(function (el) {
      el.addEventListener('click', function () { state.activityEndedOpen = !state.activityEndedOpen; render(); });
    });
    document.querySelectorAll('[data-action="traffic-tip"]').forEach(function (el) {
      el.addEventListener('click', function (ev) { ev.stopPropagation(); openTrafficRewardTip(); });
    });
    if (state.route === 'dashboard' && !state.loadingRoute && !maybePopupNotice() && !maybePopupCampaign()) maybePopupActivity();
    var cpMain = document.querySelector('.sl-content');
    if (cpMain) bindCampaign(cpMain);
    syncSnow();
    startCampaignTicker();
    document.querySelectorAll('[data-action="open-notice-list"]').forEach(function (el) {
      el.addEventListener('click', function () {
        // 只有 1 条公告时「详情」直接打开这条，不多绕一层列表
        if ((state.notices || []).length <= 1 && state.noticeTotal <= 1) openNoticeSheet(0);
        else openNoticeSheet(0, true);
      });
    });
    document.querySelectorAll('[data-copy]').forEach(function (el) {
      el.addEventListener('click', function () { copyText(el.getAttribute('data-copy'), el.getAttribute('data-copy-msg') || undefined); });
    });

    document.querySelectorAll('[data-action="go-back"]').forEach(function (el) {
      el.addEventListener('click', function () {
        // 只有在站内跳转过才 back，否则（从外部链接直接打开二级页）back 会离开网站
        if (state.routeCount > 1 && history.length > 1) history.back();
        else navigate(SUB_ROUTES[state.route] || 'dashboard');
      });
    });

    // Plans
    document.querySelectorAll('[data-plan-line]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (b.classList.contains('is-active')) return;
        state.planLine = b.getAttribute('data-plan-line');
        render();
      });
    });
    document.querySelectorAll('[data-line-diff]').forEach(function (b) {
      b.addEventListener('click', function () { openLineDiffSheet(); });
    });
    document.querySelectorAll('[data-plan-period]').forEach(function (b) {
      b.addEventListener('click', function () { state.planPeriod = b.getAttribute('data-plan-period'); render(); });
    });
    document.querySelectorAll('[data-buy-plan]').forEach(function (b) {
      b.addEventListener('click', function () {
        var pid = Number(b.getAttribute('data-buy-plan'));
        var p = (state.plans || []).find(function (x) { return Number(x.id) === pid; });
        // 结算弹窗默认选中套餐页当前的周期
        if (p) { state.checkoutPeriod = state.planPeriod || null; openPlanCheckoutSheet(p); }
      });
    });
    document.querySelectorAll('[data-plan-detail]').forEach(function (b) {
      b.addEventListener('click', function () {
        var pid = Number(b.getAttribute('data-plan-detail'));
        var p = (state.plans || []).find(function (x) { return Number(x.id) === pid; });
        if (p) { state.checkoutPeriod = state.planPeriod || null; state.checkoutDetail = true; openPlanCheckoutSheet(p); }
      });
    });
    // 首页活动横滑条：右边还有没露出来的票券时加 has-more（电脑端淡出提示）
    document.querySelectorAll('.sl-act-scroll').forEach(function (el) {
      var sync = function () { el.classList.toggle('has-more', el.scrollLeft + el.clientWidth < el.scrollWidth - 2); };
      sync();
      el.addEventListener('scroll', sync, { passive: true });
    });
    var onbCmp = document.getElementById('sl-onb-compare');
    if (onbCmp) onbCmp.addEventListener('click', openPlanCompareSheet);
    var cmpBtn = document.getElementById('sl-plan-compare');
    if (cmpBtn) cmpBtn.addEventListener('click', openPlanCompareSheet);

    // Nodes
    document.querySelectorAll('[data-node-filter]').forEach(function (b) {
      b.addEventListener('click', function () { state.nodeFilter = b.getAttribute('data-node-filter'); render(); });
    });
    var nodeListEl = document.getElementById('sl-node-list');
    if (nodeListEl) {
      // 列表会因搜索局部重绘，收藏按钮用事件委托
      nodeListEl.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-node-fav]') : null;
        if (!btn) return;
        var added = toggleNodeFav(btn.getAttribute('data-node-fav'));
        toast(added ? '已收藏，首页会优先显示' : '已取消收藏');
        render();
      });
    }
    var nodeSearch = document.getElementById('sl-node-search');
    if (nodeSearch) {
      nodeSearch.addEventListener('input', function () {
        state.nodeSearch = nodeSearch.value;
        var listEl = document.getElementById('sl-node-list');
        if (listEl) listEl.innerHTML = renderNodeListItems();
      });
    }

    // Orders
    document.querySelectorAll('[data-order]').forEach(function (el) {
      el.addEventListener('click', function () { openOrderDetailSheet(el.getAttribute('data-order')); });
    });
    document.querySelectorAll('[data-order-pay]').forEach(function (b) {
      b.addEventListener('click', function (e) { e.stopPropagation(); openOrderDetailSheet(b.getAttribute('data-order-pay')); });
    });
    document.querySelectorAll('[data-order-cancel]').forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.stopPropagation();
        if (b.disabled) return;
        confirmTap(b, '再点一次确认', function () {
          runBusy(b, '取消中...', function () {
            return api('user/order/cancel', { method: 'POST', body: { trade_no: b.getAttribute('data-order-cancel') } }).then(function () {
              toast('订单已取消');
              return loadRouteData(state.route).then(render);
            });
          });
        });
      });
    });

    // Tickets
    var newTk = document.getElementById('sl-new-ticket');
    if (newTk) newTk.addEventListener('click', openNewTicketSheet);
    document.querySelectorAll('[data-ticket]').forEach(function (el) {
      el.addEventListener('click', function () { openTicketChatSheet(el.getAttribute('data-ticket')); });
    });

    // Invite
    var genInv = document.getElementById('sl-gen-invite');
    if (genInv) {
      genInv.addEventListener('click', function () {
        runBusy(genInv, '生成中...', function () { return api('user/invite/save').then(function () {
          toast('邀请链接已生成');
          loadRouteData('invite').then(render);
        }); });
      });
    }
    var genCoupon = document.getElementById('sl-gen-coupon');
    if (genCoupon) {
      genCoupon.addEventListener('click', function () {
        runBusy(genCoupon, '生成中...', function () { return api('user/invite/coupon').then(function () {
          toast('9 折码已生成，点它就能复制');
          loadRouteData('invite').then(render);
        }); });
      });
    }
    var invShare = document.getElementById('sl-inv-share');
    if (invShare) {
      invShare.addEventListener('click', function () {
        var codes = (state.invite && state.invite.codes) || [];
        if (!codes.length) return;
        var link = inviteLink(codes[0].code);
        var text = inviteShareText(link);
        // 手机上优先调系统分享面板；电脑或不支持时复制整段文案
        if (navigator.share && isMobileLike()) {
          navigator.share({ title: siteTitle(), text: text }).catch(function (e) {
            if (e && e.name === 'AbortError') return;
            copyText(text, '邀请文案已复制，粘贴发给好友即可');
          });
        } else {
          copyText(text, '邀请文案已复制，粘贴发给好友即可');
        }
      });
    }
    var invQr = document.getElementById('sl-inv-qr');
    if (invQr) {
      invQr.addEventListener('click', function () {
        var codes = (state.invite && state.invite.codes) || [];
        if (codes.length) openInviteQrSheet(codes[0].code);
      });
    }
    var invRules = document.getElementById('sl-inv-rules');
    if (invRules) invRules.addEventListener('click', openInviteRulesSheet);
    var invWallet = document.getElementById('sl-inv-wallet');
    if (invWallet) invWallet.addEventListener('click', openInviteWalletSheet);
    document.querySelectorAll('[data-use-reward]').forEach(function (el) {
      el.addEventListener('click', function () { useInviteReward(el.getAttribute('data-use-reward'), el.getAttribute('data-reward-type')); });
    });
    document.querySelectorAll('[data-inv-tab]').forEach(function (el) {
      el.addEventListener('click', function () {
        state.inviteTab = el.getAttribute('data-inv-tab');
        document.querySelectorAll('[data-inv-tab]').forEach(function (b) {
          var on = b === el;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        var box = document.getElementById('sl-inv-recs');
        if (box) { box.innerHTML = inviteRecordsHtml(); bindInviteMore(); }
      });
    });
    function bindInviteMore() {
      var more = document.getElementById('sl-inv-more');
      if (more) more.addEventListener('click', function () { loadMoreInviteRecords(more); });
    }
    bindInviteMore();

    // Knowledge
    function bindKnowledgeItems() {
      document.querySelectorAll('[data-kb-id]').forEach(function (el) {
        el.addEventListener('click', function () {
          var id = Number(el.getAttribute('data-kb-id'));
          var groups = state.knowledge || {};
          var found = null;
          Object.keys(groups).some(function (k) {
            found = (groups[k] || []).find(function (a) { return Number(a.id) === id; });
            return !!found;
          });
          if (found) openKnowledgeSheet(found);
        });
      });
    }
    var kbSearch = document.getElementById('sl-kb-search');
    if (kbSearch) {
      kbSearch.addEventListener('input', function () {
        state.knowledgeSearch = kbSearch.value;
        var listEl = document.getElementById('sl-kb-list');
        if (listEl) {
          listEl.innerHTML = renderKnowledgeListItems();
          bindKnowledgeItems();
        }
      });
    }
    bindKnowledgeItems();

    document.querySelectorAll('[data-traffic-pack]').forEach(function (el) {
      el.addEventListener('click', openTrafficPackSheet);
    });
    bindTrafficPackPage();

    // Profile
    document.querySelectorAll('[data-recharge]').forEach(function (el) {
      el.addEventListener('click', openRechargeSheet);
    });
    var giftBtn = document.getElementById('sl-gift-btn');
    if (giftBtn) giftBtn.addEventListener('click', openGiftCardSheet);
    document.querySelectorAll('[data-api-go]').forEach(function (el) { el.addEventListener('click', openApi); });
    var tgBtn = document.getElementById('sl-tg-btn');
    if (tgBtn) tgBtn.addEventListener('click', openTelegramSheet);
    document.querySelectorAll('[data-theme-mode]').forEach(function (b) {
      b.addEventListener('click', function () { setThemeMode(b.getAttribute('data-theme-mode')); });
    });
    document.querySelectorAll('[data-pref]').forEach(function (sw) {
      sw.addEventListener('click', function () {
        var key = sw.getAttribute('data-pref');
        var next = sw.classList.contains('is-on') ? 0 : 1;
        var body = {};
        body[key] = next;
        runBusy(sw, '', function () { return api('user/update', { method: 'POST', body: body }).then(function () {
          if (state.info) state.info[key] = next;
          toast('设置已保存');
          render();
        }); });
      });
    });
    bindDevicesEvents();
    document.querySelectorAll('[data-kick-session]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (b.disabled) return;
        confirmTap(b, '确认下线', function () {
          runBusy(b, '下线中', function () {
            return api('user/removeActiveSession', { method: 'POST', body: { session_id: b.getAttribute('data-kick-session') } }).then(function () {
              toast('该设备已下线');
              return loadSessions().then(function () { softRender(state.route); });
            });
          });
        });
      });
    });
    var pwdBtn = document.getElementById('sl-pwd-btn');
    if (pwdBtn) pwdBtn.addEventListener('click', openPasswordSheet);
    var resetBtn = document.getElementById('sl-reset-sub');
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        openSheet('重置订阅安全信息',
          '<p class="sl-muted" style="font-size:13.5px;margin:0 0 16px">重置后，原订阅链接和节点 UUID 将立即失效，需要在客户端重新导入新订阅链接。</p>' +
          '<button type="button" id="sl-reset-confirm" class="ios-btn ios-btn-danger ios-btn-block">确认重置订阅链接</button>',
          function (root) {
            root.querySelector('#sl-reset-confirm').addEventListener('click', function () {
              runBusy(root.querySelector('#sl-reset-confirm'), '重置中...', function () { return api('user/resetSecurity').then(function (r) {
                if (state.sub && r.data) state.sub.subscribe_url = r.data;
                state.shareNotice = null;
                toast('订阅链接已重置');
                closeSheet();
                render();
              }); });
            });
          });
      });
    }
    var logoutBtn = document.getElementById('sl-logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function () {
        confirmSheet('退出登录', '退出后需要重新输入邮箱和密码登录。已导入客户端的订阅不受影响，可以继续使用。', '确认退出', function () {
          clearToken();
          try { localStorage.setItem(SSO_OPTOUT_KEY, '1'); } catch (e) {}
          state.sub = null; state.info = null;
          location.href = '/';
        });
      });
    }
    bindNoticeTicker();
  }

  /* -------------------- Lifecycle -------------------- */
  function onRouteChange() {
    // 换页时关掉还开着的弹窗（返回键、弹窗里的链接、外部改 hash 都走这里）
    if (state.sheetOpen) closeSheet(true);
    state.routeCount = (state.routeCount || 0) + 1;
    // 记住离开页面的滚动位置；返回键回来时恢复，点击跳转则回到顶部
    if (state.lastHash != null && state.lastHash !== location.hash) state.scrollPos[state.lastHash] = window.pageYOffset || 0;
    var restoreY = (Date.now() - (state.historyNavAt || 0) < 400) ? (state.scrollPos[location.hash] || 0) : 0;
    state.historyNavAt = 0;
    state.lastHash = location.hash;
    var parsed = parseHash();
    if (parsed.query && parsed.query.code) {
      try { localStorage.setItem(INVITE_KEY, parsed.query.code); } catch (e) {}
      api('passport/comm/pv', { method: 'POST', noAuth: true, body: { invite_code: parsed.query.code } }).catch(function () {});
    }
    if (parsed.route === 'login' && parsed.query && parsed.query.sso_error) {
      state.ssoNote = SSO_ERRORS[parsed.query.sso_error] || SSO_ERRORS.expired;
      if (getToken()) toast(state.ssoNote, true);
      navigate(getToken() ? 'dashboard' : 'login');
      return;
    }
    // 从 AI 站跳回来、但主站已经登录着：保持现在的账号，不被链接换成别人的
    if (parsed.route === 'login' && parsed.query && parsed.query.verify && parsed.query.from === 'ai' && getToken()) {
      navigate('dashboard');
      return;
    }
    if (parsed.route === 'login' && parsed.query && parsed.query.verify) {
      api('passport/auth/token2Login?verify=' + encodeURIComponent(parsed.query.verify), { noAuth: true }).then(function (r) {
        if (r.data && r.data.auth_data) {
          setToken(r.data.auth_data);
          var back = null;
          if (parsed.query.from === 'ai') {
            try { back = sessionStorage.getItem(SSO_BACK_KEY); sessionStorage.removeItem(SSO_BACK_KEY); } catch (e) {}
          }
          afterLogin(back && back.indexOf('#/') === 0 ? back : '#/' + (parsed.query.redirect || 'dashboard'));
          return;
        }
        throw new Error('登录响应异常');
      }).catch(function (e) {
        // 链接失效时回到登录页（或仍登录着的首页），不停在空白页
        toast(e.message, true);
        navigate(getToken() ? 'dashboard' : 'login');
      });
      return;
    }

    var token = getToken();
    if (!token && !isAuthRoute(parsed.route)) {
      state.route = 'login';
      state.param = null;
      api('guest/comm/config', { noAuth: true }).then(function (r) { state.guestConfig = r.data; render(); }).catch(render);
      return;
    }
    if (token && isAuthRoute(parsed.route)) {
      navigate('dashboard');
      return;
    }

    state.route = parsed.route;
    state.param = parsed.param;
    syncCookie();
    if (window.scrollTo) window.scrollTo(0, 0);
    var restoreScroll = function () { if (restoreY && window.scrollTo) window.scrollTo(0, restoreY); };

    if (isAuthRoute(state.route)) {
      if (!state.guestConfig) {
        api('guest/comm/config', { noAuth: true }).then(function (r) { state.guestConfig = r.data; render(); }).catch(render);
      } else render();
      return;
    }

    var route = state.route;
    var cached = hasRouteData(route);
    state.routeError = null;
    state.loadingRoute = !cached;
    render();
    if (cached) restoreScroll();
    if (cached && route !== 'dashboard') {
      // 有缓存：先显示缓存，后台静默刷新（首页数据另按时间判断，避免每次切回首页都打 7 个接口）
      var dashStale = Date.now() - state.dashLoadedAt > DASH_STALE_MS;
      Promise.all([loadRouteData(route), dashStale ? loadDashboardData(true) : null])
        .then(function () { softRender(route); }, function () {});
      afterRouteLoaded();
      return;
    }
    if (cached) {
      if (Date.now() - state.dashLoadedAt > DASH_STALE_MS) refreshDashboardInBackground();
      afterRouteLoaded();
      return;
    }
    loadRouteData(route).then(function () {
      if (state.route !== route) return;
      state.loadingRoute = false;
      render();
      restoreScroll();
      afterRouteLoaded();
    }).catch(function (e) {
      if (state.route !== route) return;
      state.loadingRoute = false;
      state.routeError = (e && e.message) || '加载失败';
      render();
    });
  }

  function afterRouteLoaded() {
    // 路由数据就绪后：带参数的套餐/订单路由自动打开对应弹窗；其它页面检查是否有从支付页回来的待确认订单
    if (state.route === 'plan' && state.param) {
      var target = (state.plans || []).find(function (p) { return String(p.id) === String(state.param); });
      if (target) {
        if (planHasBothLines(state.plans || []) && planLineOf(target) !== currentPlanLine(state.plans || [])) { state.planLine = planLineOf(target); render(); }
        openPlanCheckoutSheet(target);
      }
    } else if (state.route === 'order' && state.param) {
      openOrderDetailSheet(state.param);
    } else {
      resumePendingPayment();
    }
  }

  function boot() {
    applyAppearance();
    watchSystemTheme();
    try {
      var sp = new URLSearchParams(location.search);
      var code = sp.get('code');
      if (code) localStorage.setItem(INVITE_KEY, code);
    } catch (e) {}
    syncCookie();
    window.addEventListener('hashchange', onRouteChange);
    window.addEventListener('popstate', onHistoryPop);
    // 页面里的 <a href="#/..."> 也算站内点击跳转（回到顶部，不恢复滚动位置）
    document.addEventListener('click', function (e) {
      var a = e.target && e.target.closest && e.target.closest('a[href^="#/"]');
      if (a) state.appNavAt = Date.now();
    }, true);
    // 首页数据（流量、到期、余额）：页面切回前台时超过 1 分钟就刷新，停留时每 5 分钟刷新一次
    document.addEventListener('visibilitychange', function () {
      if (document.hidden || isAuthRoute(state.route) || !state.sub) return;
      if (Date.now() - state.dashLoadedAt > DASH_STALE_MS) refreshDashboardInBackground();
    });
    setInterval(function () {
      if (document.hidden || isAuthRoute(state.route) || !state.sub || state.sheetOpen) return;
      if (Date.now() - state.dashLoadedAt >= DASH_AUTO_REFRESH_MS) refreshDashboardInBackground();
    }, 30000);
    setInterval(syncCookie, 5000);
    if (!takeSsoRequest() && !tryAutoLogin()) onRouteChange();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
