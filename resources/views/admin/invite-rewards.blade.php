<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>邀请奖励管理 - {{ $title }}</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, "PingFang SC", "Microsoft YaHei", sans-serif; background: #f6f7f9; color: #0f172a; font-size: 14px; line-height: 1.6; }
  .wrap { max-width: 1080px; margin: 0 auto; padding: 24px 16px 48px; }
  h1 { font-size: 20px; margin: 0 0 4px; }
  .sub { color: #64748b; margin-bottom: 20px; }
  .sub a { color: #8a6d00; }
  .cards { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
  .card { flex: 1; min-width: 150px; background: #fff; border: 1px solid #e8ecef; border-radius: 14px; padding: 14px 16px; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
  .card .num { font-size: 26px; font-weight: 700; color: #0f172a; }
  .card .lbl { color: #64748b; font-size: 13px; }
  .panel { background: #fff; border: 1px solid #e8ecef; border-radius: 14px; padding: 16px; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(15,23,42,.05); }
  .panel h2 { font-size: 16px; margin: 0 0 12px; }
  .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
  .field { display: flex; flex-direction: column; gap: 4px; }
  .field label { font-size: 12px; color: #64748b; }
  input, select { padding: 8px 10px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 14px; background: #fff; color: #0f172a; min-width: 0; }
  input:focus, select:focus { outline: none; border-color: #C9A227; }
  button { padding: 8px 16px; border: none; border-radius: 8px; font-size: 14px; cursor: pointer; }
  .btn-gold { background: #C9A227; color: #fff; }
  .btn-gold:hover { background: #b3921f; }
  .btn-ghost { background: #f1f5f9; color: #0f172a; }
  .btn-danger { background: #fff; color: #dc2626; border: 1px solid #fecaca; padding: 4px 10px; font-size: 13px; }
  .btn-danger:hover { background: #fef2f2; }
  button:disabled { opacity: .5; cursor: not-allowed; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 8px 6px; text-align: left; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
  th { color: #64748b; font-weight: 600; white-space: nowrap; }
  .tag { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; }
  .tag-unused { background: #ecfdf5; color: #047857; }
  .tag-used { background: #f1f5f9; color: #475569; }
  .tag-expired { background: #fef2f2; color: #b91c1c; }
  .tag-reset { background: #eff6ff; color: #1d4ed8; }
  .tag-topup { background: #fdf6e3; color: #8a6d00; }
  .msg { margin-top: 10px; color: #b45309; min-height: 20px; }
  .msg.err { color: #dc2626; }
  .msg.ok { color: #047857; }
  .pager { display: flex; gap: 10px; align-items: center; margin-top: 12px; color: #64748b; }
  .muted { color: #94a3b8; }
  #no-token { display: none; }
</style>
</head>
<body>
<div class="wrap">
  <h1>邀请奖励管理</h1>
  <div class="sub">重置卡 / 流量加油包的发放与作废 · <a href="/{{ $secure_path }}">← 返回后台</a></div>

  <div id="no-token" class="panel">
    <h2>未登录后台</h2>
    <p>本页需要后台登录态（与后台同一浏览器）。请先在新标签页打开 <a href="/{{ $secure_path }}" target="_blank">后台</a> 登录，然后回来刷新本页。</p>
  </div>

  <div id="app" style="display:none">
    <div class="cards">
      <div class="card"><div class="num" id="st-total">-</div><div class="lbl">全部奖励</div></div>
      <div class="card"><div class="num" id="st-reset">-</div><div class="lbl">未用重置卡</div></div>
      <div class="card"><div class="num" id="st-topup">-</div><div class="lbl">未用加油包</div></div>
      <div class="card"><div class="num" id="st-used">-</div><div class="lbl">已使用</div></div>
      <div class="card"><div class="num" id="st-expired">-</div><div class="lbl">已过期 / 已作废</div></div>
    </div>

    <div class="panel">
      <h2>手动发放</h2>
      <div class="row">
        <div class="field" style="flex:2;min-width:220px">
          <label>用户邮箱</label>
          <input id="g-email" type="text" placeholder="例如 user@example.com" />
        </div>
        <div class="field">
          <label>奖励类型</label>
          <select id="g-type">
            <option value="reset">重置卡</option>
            <option value="topup">流量加油包</option>
          </select>
        </div>
        <div class="field" id="g-amount-wrap" style="display:none">
          <label>加油包额度（GB，上限 <span class="cfg-cap">100</span>）</label>
          <input id="g-amount" type="number" min="1" max="100" step="1" value="10" style="width:140px" />
        </div>
        <button class="btn-gold" id="g-btn">发放</button>
      </div>
      <div class="msg" id="g-msg"></div>
      <div class="muted" style="font-size:12px;margin-top:6px">手动发放有效期 <span class="cfg-days">30</span> 天；每人每种未使用奖励最多持有 <span class="cfg-hold">3</span> 个；加油包额度在下次购买/续费时会被系统清掉（与自动发放一致）。</div>
    </div>

    <div class="panel">
      <h2>奖励规则设置</h2>
      <div class="row">
        <div class="field"><label>每种奖励最多持有（个）</label><input id="c-max_hold" type="number" min="1" step="1" style="width:150px" /></div>
        <div class="field"><label>奖励有效期（天）</label><input id="c-valid_days" type="number" min="1" step="1" style="width:150px" /></div>
        <div class="field"><label>每月最多用重置卡（张）</label><input id="c-monthly_reset_limit" type="number" min="0" step="1" style="width:150px" /></div>
        <div class="field"><label>加油包比例（% 套餐流量）</label><input id="c-topup_rate_percent" type="number" min="0" max="100" step="0.1" style="width:150px" /></div>
        <div class="field"><label>加油包上限（GB）</label><input id="c-topup_cap_gb" type="number" min="0" step="1" style="width:150px" /></div>
      </div>
      <div class="row" style="margin-top:10px">
        <div class="field"><label>被邀请人首单实付门槛（元）</label><input id="c-min_paid_amount_yuan" type="number" min="0" step="0.01" style="width:180px" /></div>
        <div class="field"><label>体验包套餐 ID（0 = 无）</label><input id="c-trial_plan_id" type="number" min="0" step="1" style="width:180px" /></div>
        <div class="field" style="flex:1;min-width:220px"><label>不下发固定凭证节点的套餐 ID（逗号分隔，可留空）</label><input id="c-fixed_credential_excluded_plan_ids" type="text" placeholder="例如 1,5" /></div>
        <button class="btn-gold" id="c-btn">保存</button>
      </div>
      <div class="msg" id="c-msg"></div>
      <div class="muted" style="font-size:12px;margin-top:6px">体验包订单不触发邀请奖励。修改后立即生效，只影响之后发放和使用的奖励，已发放的奖励到期日不变。</div>
    </div>

    <div class="panel">
      <h2>奖励列表</h2>
      <div class="row" style="margin-bottom:12px">
        <div class="field" style="flex:2;min-width:200px">
          <label>按用户邮箱筛选</label>
          <input id="f-email" type="text" placeholder="邮箱关键字" />
        </div>
        <div class="field">
          <label>类型</label>
          <select id="f-type">
            <option value="">全部</option>
            <option value="reset">重置卡</option>
            <option value="topup">流量加油包</option>
          </select>
        </div>
        <div class="field">
          <label>状态</label>
          <select id="f-status">
            <option value="">全部</option>
            <option value="0">未使用</option>
            <option value="1">已使用</option>
            <option value="2">已过期 / 已作废</option>
          </select>
        </div>
        <button class="btn-ghost" id="f-btn">查询</button>
      </div>
      <div style="overflow-x:auto">
      <table>
        <thead>
          <tr><th>ID</th><th>用户</th><th>类型</th><th>额度</th><th>来源</th><th>状态</th><th>发放时间</th><th>到期日</th><th>使用日</th><th>操作</th></tr>
        </thead>
        <tbody id="tbody">
          <tr><td colspan="10" class="muted">加载中…</td></tr>
        </tbody>
      </table>
      </div>
      <div class="pager">
        <button class="btn-ghost" id="prev-btn">上一页</button>
        <span id="page-info"></span>
        <button class="btn-ghost" id="next-btn">下一页</button>
      </div>
      <div class="msg" id="l-msg"></div>
    </div>
  </div>
</div>
<script>
(function () {
  'use strict';
  // 注意：后台 V2 接口挂在 /api/v2 前缀下（RouteServiceProvider），完整路径是 /api/v2/{secure_path}/invite-reward/…
  var API = '/api/v2/{{ $secure_path }}/invite-reward';

  function getToken() {
    // 注意（2026-12-01 实测踩坑）：SPA 的 storage helper 会把 key 转大写，
    // 后台 token 实际存在 localStorage['VUE_NAIVE_ACCESS_TOKEN']，
    // 不是 'Xboard_access_token'（umi.js 里根本没有这个键）。之前只试后两个
    // 导致已登录后台仍显示“未登录”。两个 key 都试，localStorage 优先、
    // sessionStorage 兜底。
    var keys = ['VUE_NAIVE_ACCESS_TOKEN', 'Vue_Naive_access_token', 'Xboard_access_token', 'access_token', 'ACCESS_TOKEN'];
    var stores = [localStorage, sessionStorage];
    for (var s = 0; s < stores.length; s++) {
      for (var k = 0; k < keys.length; k++) {
        try {
          var v = stores[s].getItem(keys[k]);
          if (!v) continue;
          try { var p = JSON.parse(v); if (p && typeof p === 'object' && p.value) v = p.value; } catch (e) {}
          if (!v) continue;
          if (v.indexOf('Bearer ') !== 0) v = 'Bearer ' + v;
          return v;
        } catch (e) {}
      }
    }
    return null;
  }

  var token = getToken();
  if (!token) {
    document.getElementById('no-token').style.display = 'block';
    return;
  }
  document.getElementById('app').style.display = 'block';

  function fmtDate(ts) {
    if (!ts) return '-';
    var d = new Date(ts * 1000);
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + ' ' + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function api(path, method, body) {
    var opts = { method: method || 'GET', headers: { 'Authorization': token, 'Content-Type': 'application/json' } };
    if (body) opts.body = JSON.stringify(body);
    return fetch(API + path, opts).then(function (res) {
      return res.json().then(function (json) {
        if (res.ok) return json;
        throw new Error((json && json.message) || ('请求失败(' + res.status + ')'));
      });
    });
  }

  var currentPage = 1, lastPage = 1;

  function loadStats() {
    api('/stats').then(function (json) {
      var d = json.data || {};
      document.getElementById('st-total').textContent = d.total != null ? d.total : '-';
      document.getElementById('st-reset').textContent = d.unused_reset != null ? d.unused_reset : '-';
      document.getElementById('st-topup').textContent = d.unused_topup != null ? d.unused_topup : '-';
      document.getElementById('st-used').textContent = d.used != null ? d.used : '-';
      document.getElementById('st-expired').textContent = d.expired != null ? d.expired : '-';
    }).catch(function (err) {
      document.getElementById('l-msg').textContent = '统计加载失败：' + err.message;
      document.getElementById('l-msg').className = 'msg err';
    });
  }

  function loadList(page) {
    currentPage = page || 1;
    var q = new URLSearchParams();
    q.set('page', currentPage);
    q.set('per_page', 20);
    var em = document.getElementById('f-email').value.trim();
    var ty = document.getElementById('f-type').value;
    var st = document.getElementById('f-status').value;
    if (em) q.set('user_email', em);
    if (ty) q.set('type', ty);
    if (st !== '') q.set('status', st);
    var tb = document.getElementById('tbody');
    tb.innerHTML = '<tr><td colspan="10" class="muted">加载中…</td></tr>';
    api('/fetch?' + q.toString()).then(function (json) {
      var rows = json.data || [];
      var pg = json.pagination || {};
      lastPage = pg.last_page || 1;
      document.getElementById('page-info').textContent = '第 ' + (pg.current_page || 1) + ' / ' + lastPage + ' 页，共 ' + (pg.total || 0) + ' 条';
      if (!rows.length) {
        tb.innerHTML = '<tr><td colspan="10" class="muted">暂无记录</td></tr>';
        return;
      }
      tb.innerHTML = rows.map(function (r) {
        var tagCls = r.status === 0 ? 'tag-unused' : (r.status === 1 ? 'tag-used' : 'tag-expired');
        var typeCls = r.type === 'reset' ? 'tag-reset' : 'tag-topup';
        var src = r.invitee_email ? esc(r.invitee_email) : '<span class="muted">手动发放</span>';
        if (r.order_id) src += ' <span class="muted">#' + r.order_id + '</span>';
        var btn = r.status === 0 ? '<button class="btn-danger" data-void="' + r.id + '">作废</button>' : '';
        return '<tr><td>' + r.id + '</td><td>' + esc(r.user_email) + '<br><span class="muted">#' + r.user_id + '</span></td>' +
          '<td><span class="tag ' + typeCls + '">' + esc(r.type_name) + '</span></td>' +
          '<td>' + (r.type === 'topup' ? esc(r.amount_gb) + ' GB' : '-') + '</td>' +
          '<td>' + src + '</td>' +
          '<td><span class="tag ' + tagCls + '">' + esc(r.status_name) + '</span></td>' +
          '<td>' + fmtDate(r.created_at) + '</td><td>' + fmtDate(r.expires_at) + '</td><td>' + fmtDate(r.used_at) + '</td><td>' + btn + '</td></tr>';
      }).join('');
    }).catch(function (err) {
      tb.innerHTML = '<tr><td colspan="10" class="muted">加载失败：' + esc(err.message) + '</td></tr>';
    });
  }

  document.getElementById('tbody').addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest ? ev.target.closest('[data-void]') : null;
    if (!btn) return;
    var id = btn.getAttribute('data-void');
    if (!window.confirm('确定作废这张奖励吗？作废后用户无法再使用。')) return;
    btn.disabled = true;
    var msg = document.getElementById('l-msg');
    api('/void', 'POST', { id: parseInt(id, 10) }).then(function (json) {
      msg.textContent = json.message || '已作废';
      msg.className = 'msg ok';
      loadStats();
      loadList(currentPage);
    }).catch(function (err) {
      msg.textContent = '作废失败：' + err.message;
      msg.className = 'msg err';
      btn.disabled = false;
    });
  });

  document.getElementById('g-type').addEventListener('change', function () {
    document.getElementById('g-amount-wrap').style.display = this.value === 'topup' ? 'flex' : 'none';
  });

  document.getElementById('g-btn').addEventListener('click', function () {
    var btn = this;
    var email = document.getElementById('g-email').value.trim();
    var type = document.getElementById('g-type').value;
    var amount = parseFloat(document.getElementById('g-amount').value);
    var msg = document.getElementById('g-msg');
    if (!email) { msg.textContent = '请填写用户邮箱'; msg.className = 'msg err'; return; }
    if (type === 'topup' && !(amount > 0)) { msg.textContent = '请填写加油包额度（GB）'; msg.className = 'msg err'; return; }
    if (!window.confirm('确定给 ' + email + ' 发放一张' + (type === 'reset' ? '重置卡' : amount + ' GB 流量加油包') + '吗？')) return;
    btn.disabled = true;
    msg.textContent = '发放中…';
    msg.className = 'msg';
    var body = { user_email: email, type: type };
    if (type === 'topup') body.amount_gb = amount;
    api('/grant', 'POST', body).then(function (json) {
      msg.textContent = (json.message || '发放成功') + '（奖励 ID：' + (json.data && json.data.id) + '）';
      msg.className = 'msg ok';
      document.getElementById('g-email').value = '';
      loadStats();
      loadList(1);
    }).catch(function (err) {
      msg.textContent = '发放失败：' + err.message;
      msg.className = 'msg err';
    }).finally(function () { btn.disabled = false; });
  });

  var CFG_FIELDS = ['max_hold', 'valid_days', 'monthly_reset_limit', 'topup_rate_percent', 'topup_cap_gb', 'min_paid_amount_yuan', 'trial_plan_id'];

  function applyConfig(d) {
    CFG_FIELDS.forEach(function (k) {
      if (d[k] != null) document.getElementById('c-' + k).value = d[k];
    });
    document.getElementById('c-fixed_credential_excluded_plan_ids').value = (d.fixed_credential_excluded_plan_ids || []).join(',');
    var setText = function (cls, v) {
      Array.prototype.forEach.call(document.querySelectorAll('.' + cls), function (el) { el.textContent = v; });
    };
    setText('cfg-cap', d.topup_cap_gb);
    setText('cfg-days', d.valid_days);
    setText('cfg-hold', d.max_hold);
    document.getElementById('g-amount').max = d.topup_cap_gb;
  }

  function loadConfig() {
    api('/config').then(function (json) { applyConfig(json.data || {}); }).catch(function (err) {
      var msg = document.getElementById('c-msg');
      msg.textContent = '设置加载失败：' + err.message;
      msg.className = 'msg err';
    });
  }

  document.getElementById('c-btn').addEventListener('click', function () {
    var btn = this;
    var msg = document.getElementById('c-msg');
    var body = {};
    CFG_FIELDS.forEach(function (k) { body[k] = parseFloat(document.getElementById('c-' + k).value); });
    body.fixed_credential_excluded_plan_ids = document.getElementById('c-fixed_credential_excluded_plan_ids').value
      .split(/[,，\s]+/).map(function (v) { return parseInt(v, 10); }).filter(function (v) { return v > 0; });
    btn.disabled = true;
    msg.textContent = '保存中…';
    msg.className = 'msg';
    api('/config', 'POST', body).then(function (json) {
      applyConfig(json.data || {});
      msg.textContent = json.message || '保存成功';
      msg.className = 'msg ok';
    }).catch(function (err) {
      msg.textContent = '保存失败：' + err.message;
      msg.className = 'msg err';
    }).finally(function () { btn.disabled = false; });
  });

  document.getElementById('f-btn').addEventListener('click', function () { loadList(1); });
  document.getElementById('prev-btn').addEventListener('click', function () { if (currentPage > 1) loadList(currentPage - 1); });
  document.getElementById('next-btn').addEventListener('click', function () { if (currentPage < lastPage) loadList(currentPage + 1); });

  loadStats();
  loadList(1);
  loadConfig();
})();
</script>
</body>
</html>
