/* JTS Build Admin — 后台交互增强（表单联动 / 锚点滚动 / 侧栏态） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
    else fn();
  }

  /* 1) 机器人凭据方式联动：token / cookie / password 三组字段按选择显示 */
  function initMethodToggle() {
    var sel = document.querySelector('[data-method-select]');
    if (!sel) return;
    document.body.classList.add('has-method-js');
    var groups = document.querySelectorAll('[data-method-group]');
    function sync() {
      var v = sel.value;
      var matched = false;
      for (var i = 0; i < groups.length; i++) {
        var on = groups[i].getAttribute('data-method-group') === v;
        groups[i].classList.toggle('show', on);
        if (on) matched = true;
      }
      if (!matched) {
        /* 未知方式时全部显示，避免字段不可见 */
        document.body.classList.remove('has-method-js');
      } else {
        document.body.classList.add('has-method-js');
      }
    }
    sel.addEventListener('change', sync);
    sync();
  }

  /* 2) 设置页锚点：平滑滚动并短暂高亮目标卡片 */
  function initAnchors() {
    var links = document.querySelectorAll('.admin-anchors a[href^="#"]');
    for (var i = 0; i < links.length; i++) {
      links[i].addEventListener('click', function (e) {
        var id = this.getAttribute('href').slice(1);
        var el = document.getElementById(id);
        if (!el) return;
        e.preventDefault();
        var top = el.getBoundingClientRect().top + window.pageYOffset - 76;
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: top, behavior: reduce ? 'auto' : 'smooth' });
        if (history.replaceState) history.replaceState(null, '', '#' + id);
        el.classList.remove('anchor-pulse');
        void el.offsetWidth;
        el.classList.add('anchor-pulse');
      });
    }
  }

  /* 3) 侧栏打开时锁定滚动 & 点击遮罩/ESC 关闭 */
  function initSidebar() {
    var body = document.body;
    var open = document.querySelector('[data-admin-menu]');
    var closeEls = document.querySelectorAll('[data-admin-close]');
    function close() { body.classList.remove('admin-side-open'); }
    if (open) open.addEventListener('click', function () {
      body.classList.toggle('admin-side-open');
    });
    for (var i = 0; i < closeEls.length; i++) closeEls[i].addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') close();
    });
  }

  /* 4) 机器人表单：Cookie / sauth_json 前端格式预校验（与服务端 validate_cookie_text 一致） */
  function validateCookieClient(raw) {
    var s = String(raw == null ? '' : raw).trim();
    if (s === '') return '请粘贴官方启动器 cookie（sauth_json）';
    var kv = {};
    var first = s.charAt(0);
    if (first === '{' || first === '[') {
      var m;
      try { m = JSON.parse(s); } catch (err) { return '不是合法 JSON，请完整复制官方启动器 sauth_json（不要截断或多加引号）'; }
      if (!m || typeof m !== 'object') return '不是合法 JSON 对象，请粘贴官方启动器 sauth_json';
      if (Object.prototype.hasOwnProperty.call(m, 'sauth_json')) {
        var inner = m.sauth_json;
        if (typeof inner === 'string') {
          if (!inner.trim()) return 'sauth_json 字段为空';
          try { inner = JSON.parse(inner); } catch (err2) { return 'sauth_json 字段不是合法 JSON'; }
        }
        if (!inner || typeof inner !== 'object' || Array.isArray(inner)) return 'sauth_json 字段格式不正确（应为对象或 JSON 字符串）';
        m = inner;
      }
      for (var k in m) {
        if (Object.prototype.hasOwnProperty.call(m, k) && m[k] != null && typeof m[k] !== 'object') {
          kv[String(k).toLowerCase().trim()] = String(m[k]).trim();
        }
      }
      var hasAny = false;
      for (var kk in kv) { if (Object.prototype.hasOwnProperty.call(kv, kk)) { hasAny = true; break; } }
      if (!hasAny) return 'JSON 中没有可用的字段（需要 sdkuid、sessionid、deviceid、udid）';
    } else {
      var parts = s.split(/[;&\r\n]+/);
      for (var i = 0; i < parts.length; i++) {
        var p = parts[i];
        var eq = p.indexOf('=');
        if (eq <= 0) continue;
        var key = p.slice(0, eq).toLowerCase().trim();
        if (!key) continue;
        var val = p.slice(eq + 1).trim();
        try { val = decodeURIComponent(val.replace(/\+/g, ' ')); } catch (e) {}
        kv[key] = val;
      }
      var hasKV = false;
      for (var k2 in kv) { if (Object.prototype.hasOwnProperty.call(kv, k2)) { hasKV = true; break; } }
      if (!hasKV) return '格式无法识别：需要官方启动器 sauth_json（JSON），或形如 sdkuid=...; sessionid=...; deviceid=...; udid=... 的文本';
    }
    function pick(keys) {
      for (var j = 0; j < keys.length; j++) {
        if (Object.prototype.hasOwnProperty.call(kv, keys[j]) && String(kv[keys[j]]).trim() !== '') return String(kv[keys[j]]).trim();
      }
      return '';
    }
    var need = [
      ['sdkuid', ['sdkuid', 'sdk_uid', 'uid']],
      ['sessionid', ['sessionid', 'session_id', 'mpay_token']],
      ['deviceid', ['deviceid', 'device_id']],
      ['udid', ['udid', 'device_udid']]
    ];
    var miss = [];
    var have = [];
    for (var n = 0; n < need.length; n++) {
      var v = pick(need[n][1]);
      if (!v) miss.push(need[n][0]); else have.push(need[n][0]);
    }
    if (miss.length) {
      return '缺少字段 ' + miss.join('、') + '（需要官方启动器 sauth_json 的 sdkuid / sessionid / deviceid / udid）' + (have.length ? '；已识别到：' + have.join('、') : '');
    }
    return '';
  }
  function looksLikeCookie(raw) {
    var s = String(raw || '').replace(/^\s+/, '');
    if (!s) return false;
    if (s.charAt(0) === '{') return true;
    if (/sauth_json/i.test(s)) return true;
    return /(^|[;&\s"'{])(sdkuid|sdk_uid|sessionid|session_id|deviceid|device_id|udid|device_udid)\s*[=:]/i.test(s);
  }
  function initBotCookieCheck() {
    var form = document.querySelector('form[data-bot-form]');
    if (!form) return;
    var sel = form.querySelector('[data-method-select]');
    var ta = form.querySelector('[data-cookie-input]');
    var errBox = form.querySelector('[data-cookie-error]');
    var tokenInput = form.querySelector('input[name="token"]');
    function showErr(msg) {
      if (!errBox) return;
      var msgEl = errBox.querySelector('.flash-msg') || errBox;
      msgEl.textContent = msg;
      errBox.hidden = false;
    }
    function clearErr() { if (errBox) { errBox.hidden = true; } }
    form.addEventListener('submit', function (e) {
      clearErr();
      var method = sel ? sel.value : 'token';
      var msg = '';
      if (method === 'cookie' && ta) {
        var raw = ta.value.trim();
        if (raw !== '') {
          msg = validateCookieClient(raw);
        } else if (ta.getAttribute('data-cookie-edit') !== '1') {
          msg = '请粘贴官方启动器 cookie（sauth_json）';
        }
      } else if (method === 'token' && tokenInput) {
        var tv = tokenInput.value.trim();
        if (tv !== '' && looksLikeCookie(tv)) {
          msg = validateCookieClient(tv);
        }
      }
      if (msg) {
        e.preventDefault();
        e.stopPropagation();
        /* 撤销 app.js 的防重复提交锁定，修正后可立即再次提交 */
        form.removeAttribute('data-submitted');
        var busyBtns = form.querySelectorAll('button.is-busy');
        for (var b = 0; b < busyBtns.length; b++) busyBtns[b].classList.remove('is-busy');
        showErr('Cookie 格式不正确，已阻止提交：' + msg);
        if (ta && method === 'cookie') ta.focus();
        else if (tokenInput) tokenInput.focus();
        return false;
      }
      return true;
    });
    if (ta) ta.addEventListener('input', clearErr);
    if (sel) sel.addEventListener('change', clearErr);
  }

  ready(function () {
    try { initMethodToggle(); } catch (e) {}
    try { initAnchors(); } catch (e) {}
    try { initSidebar(); } catch (e) {}
    try { initBotCookieCheck(); } catch (e) {}
  });
})();
