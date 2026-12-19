/* ==========================================================================
   JTS Build Web · 交互脚本 app.js（v1.1.6）
   无第三方依赖；所有增强都在服务端渲染可用之后叠加，不阻塞关键操作。
   ========================================================================== */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  root.classList.add('js');

  function $(sel, ctx) { return (ctx || doc).querySelector(sel); }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || doc).querySelectorAll(sel)); }
  function on(el, ev, fn, opts) { if (el) el.addEventListener(ev, fn, opts || false); }

  /* ---------- 浅色 / 深色主题切换（持久化到 localStorage，未选择时跟随系统） ---------- */
  var THEME_KEY = 'jts-theme';
  var themeMeta = doc.getElementById('jts-theme-color');
  function getTheme() { return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'; }
  function syncThemeUI() {
    var t = getTheme();
    root.style.colorScheme = t;
    if (themeMeta) themeMeta.setAttribute('content', t === 'dark' ? '#0a1410' : '#f6fbf8');
    $all('[data-theme-toggle]').forEach(function (b) {
      var label = t === 'dark' ? '切换到浅色主题' : '切换到深色主题';
      b.setAttribute('aria-label', label);
      b.setAttribute('title', label);
      b.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
    });
  }
  function notifyTheme(t) {
    try {
      if (typeof window.CustomEvent === 'function') {
        doc.dispatchEvent(new CustomEvent('jts:themechange', { detail: { theme: t } }));
      }
    } catch (err) { /* 忽略旧浏览器 */ }
  }
  function applyTheme(t, persist) {
    t = t === 'dark' ? 'dark' : 'light';
    root.setAttribute('data-theme', t);
    if (persist) {
      try { localStorage.setItem(THEME_KEY, t); } catch (err) { /* 隐私模式忽略 */ }
    }
    syncThemeUI();
    notifyTheme(t);
  }
  doc.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-theme-toggle]') : null;
    if (!btn) return;
    applyTheme(getTheme() === 'dark' ? 'light' : 'dark', true);
  });
  syncThemeUI();
  if (window.matchMedia) {
    try {
      var themeMq = window.matchMedia('(prefers-color-scheme: dark)');
      var onSystemTheme = function (ev) {
        var saved = null;
        try { saved = localStorage.getItem(THEME_KEY); } catch (err) {}
        if (saved !== 'dark' && saved !== 'light') applyTheme(ev.matches ? 'dark' : 'light', false);
      };
      if (themeMq.addEventListener) themeMq.addEventListener('change', onSystemTheme);
      else if (themeMq.addListener) themeMq.addListener(onSystemTheme);
    } catch (err) { /* 忽略 */ }
  }

  /* ---------- 顶栏滚动阴影 ---------- */
  var header = $('#site-header');
  if (header) {
    var onScroll = function () {
      if (window.scrollY > 8) header.classList.add('scrolled');
      else header.classList.remove('scrolled');
    };
    on(window, 'scroll', onScroll, { passive: true });
    onScroll();
  }

  /* ---------- 导航切换进度条（跳转时约 0.85s 的流畅进度反馈） ---------- */
  var navBar = $('#nav-progress');
  function startNavProgress() {
    if (navBar) {
      navBar.classList.remove('run');
      void navBar.offsetWidth;
      navBar.classList.add('run');
      navBar.style.opacity = '1';
    }
    var pg = $('#page-progress');
    var pgb = $('#page-progress-bar');
    if (pg && pgb) {
      pg.hidden = false;
      pgb.style.width = '12%';
      setTimeout(function () { pgb.style.width = '68%'; }, 80);
      setTimeout(function () { pgb.style.width = '88%'; }, 420);
    }
  }
  doc.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;
    if (a.target === '_blank' || a.hasAttribute('download')) return;
    var href = a.getAttribute('href') || '';
    if (href === '' || href.charAt(0) === '#') {
      if (href.length > 1) startNavProgress();
      return;
    }
    if (/^(mailto:|tel:|javascript:)/i.test(href)) return;
    if (a.origin && a.origin !== window.location.origin) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    startNavProgress();
  });
  // 浏览器后退缓存页面恢复时清理进度条
  on(window, 'pageshow', function (ev) {
    if (ev.persisted) {
      var pg = $('#page-progress');
      if (pg) pg.hidden = true;
      if (navBar) { navBar.classList.remove('run'); navBar.style.opacity = '0'; }
    }
  });

  /* ---------- 滚动揭示动画 ---------- */
  var revealEls = $all('[data-reveal]');
  if (revealEls.length) {
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting) {
            en.target.classList.add('reveal-in');
            io.unobserve(en.target);
          }
        });
      }, { threshold: 0.08, rootMargin: '0px 0px -36px 0px' });
      revealEls.forEach(function (el) { io.observe(el); });
    } else {
      revealEls.forEach(function (el) { el.classList.add('reveal-in'); });
    }
  }

  /* ---------- Flash 提示：统一固定在页面顶部，显示 10 秒后自动消失 ---------- */
  var FLASH_TTL = 10000;
  function dismissFlash(el) {
    if (!el || el.classList.contains('is-hiding')) return;
    el.classList.add('is-hiding');
    setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 280);
  }
  function flashStack() {
    var stack = doc.getElementById('flash-stack');
    if (!stack) {
      stack = doc.createElement('div');
      stack.className = 'flash-stack';
      stack.id = 'flash-stack';
      stack.setAttribute('role', 'status');
      stack.setAttribute('aria-live', 'polite');
      (doc.body || doc.documentElement).appendChild(stack);
    }
    return stack;
  }
  $all('.flash').forEach(function (el, i) {
    // 隐藏的校验错误占位不参与页面提示管理
    if (el.hasAttribute('hidden')) return;
    // 页内提示（.inline-flash 等）统一收拢到顶部固定容器，位置一致且不会相互重叠
    var stack = flashStack();
    if (el.parentNode !== stack) stack.appendChild(el);
    setTimeout(function () { dismissFlash(el); }, FLASH_TTL + i * 300);
  });
  doc.addEventListener('click', function (e) {
    var x = e.target && e.target.closest ? e.target.closest('.flash-x') : null;
    if (x) dismissFlash(x.closest('.flash'));
  });

  /* ---------- 列表批量勾选（导入任务 / 工单 批量删除） ---------- */
  $all('form[data-bulk-form]').forEach(function (form) {
    var allBox = form.querySelector('[data-check-all]');
    var items = $all('[data-check-item]', form);
    var countEl = form.querySelector('[data-check-count]');
    var submitBtn = form.querySelector('[data-bulk-submit]');
    function checkedItems() {
      return items.filter(function (c) { return c.checked; });
    }
    function syncBulk() {
      var n = checkedItems().length;
      if (countEl) countEl.textContent = '已选 ' + n + ' 项';
      if (submitBtn) submitBtn.disabled = n === 0;
      if (allBox) {
        allBox.checked = n > 0 && n === items.length;
        allBox.indeterminate = n > 0 && n < items.length;
      }
      items.forEach(function (c) {
        var tr = c.closest ? c.closest('tr') : null;
        if (tr) tr.classList.toggle('row-selected', c.checked);
      });
    }
    if (allBox) {
      on(allBox, 'change', function () {
        items.forEach(function (c) { c.checked = allBox.checked; });
        syncBulk();
      });
    }
    items.forEach(function (c) {
      on(c, 'change', syncBulk);
      var tr = c.closest ? c.closest('tr') : null;
      if (tr) on(tr, 'click', function (e) {
        if (e.target === c) return;
        if (e.target && e.target.closest && e.target.closest('a, button, input, label, select, textarea')) return;
        c.checked = !c.checked;
        syncBulk();
      });
    });
    on(form, 'submit', function (e) {
      var n = checkedItems().length;
      if (n === 0) {
        e.preventDefault();
        window.alert('请先勾选要删除的记录');
        return false;
      }
      var tpl = form.getAttribute('data-bulk-confirm') || '确定删除选中的 {n} 条记录吗？';
      if (!window.confirm(tpl.replace(/\{n\}/g, String(n)))) {
        e.preventDefault();
        return false;
      }
      return true;
    });
    syncBulk();
  });

  /* ---------- 表单：防重复提交（视觉锁定，不禁用按钮以保留其 name=value） ---------- */
  $all('form[data-single-submit]').forEach(function (form) {
    on(form, 'submit', function (e) {
      if (form.getAttribute('data-submitted') === '1') {
        e.preventDefault();
        return false;
      }
      form.setAttribute('data-submitted', '1');
      var btn = e.submitter || doc.activeElement;
      if (btn && btn.tagName === 'BUTTON' && btn.type === 'submit') {
        btn.classList.add('is-busy');
      }
      setTimeout(function () {
        form.removeAttribute('data-submitted');
        $all('button.is-busy', form).forEach(function (b) { b.classList.remove('is-busy'); });
      }, 9000);
    });
  });

  /* ---------- 危险操作确认 ---------- */
  $all('form[data-confirm]').forEach(function (form) {
    on(form, 'submit', function (e) {
      var msg = form.getAttribute('data-confirm') || '确定执行该操作吗？';
      if (!window.confirm(msg)) {
        e.preventDefault();
        return false;
      }
    });
  });

  /* ---------- 密码显示 / 隐藏 ---------- */
  $all('[data-toggle-pass]').forEach(function (btn) {
    on(btn, 'click', function () {
      var wrap = btn.closest('.pass-wrap');
      var input = wrap ? wrap.querySelector('[data-pass-input]') : null;
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? '隐藏' : '显示';
      input.focus();
    });
  });

  /* ---------- 图形验证码刷新 ---------- */
  $all('[data-captcha-refresh]').forEach(function (box) {
    on(box, 'click', function () {
      var img = box.querySelector('[data-captcha-img]');
      if (!img) return;
      var src = img.getAttribute('data-base-src');
      if (!src) {
        src = img.getAttribute('src') || '';
        src = src.replace(/([?&])r=[^&]*/g, '$1').replace(/[?&]+$/, '');
        img.setAttribute('data-base-src', src);
      }
      box.classList.add('refreshing');
      img.setAttribute('src', src + (src.indexOf('?') === -1 ? '?' : '&') + 'r=' + Date.now());
      var done = function () { box.classList.remove('refreshing'); img.removeEventListener('load', done); };
      img.addEventListener('load', done);
      setTimeout(done, 2500);
    });
  });

  /* ---------- 邮箱验证码：发送冷却倒计时 + 有效期倒计时 ---------- */
  function fmtSec(s) {
    s = Math.max(0, Math.floor(s));
    var m = Math.floor(s / 60);
    var ss = s % 60;
    return m + ' 分 ' + (ss < 10 ? '0' : '') + ss + ' 秒';
  }
  $all('[data-send-code]').forEach(function (btn) {
    var left = parseInt(btn.getAttribute('data-left') || '0', 10) || 0;
    var label = btn.getAttribute('data-label') || '发送验证码';
    if (left <= 0) return;
    var tick = function () {
      if (left > 0) {
        btn.disabled = true;
        btn.textContent = '重新发送 (' + left + 's)';
        left--;
        setTimeout(tick, 1000);
      } else {
        btn.disabled = false;
        btn.textContent = label;
      }
    };
    tick();
  });
  $all('[data-email-state] [data-exp]').forEach(function (el) {
    var exp = parseInt(el.getAttribute('data-exp') || '0', 10) || 0;
    if (exp <= 0) { el.textContent = '已失效，请重新发送'; return; }
    var deadline = Date.now() + exp * 1000;
    var tickE = function () {
      var remain = Math.round((deadline - Date.now()) / 1000);
      if (remain <= 0) { el.textContent = '已过期，请重新发送'; return; }
      if (remain > 90) el.textContent = Math.ceil(remain / 60) + ' 分钟';
      else el.textContent = fmtSec(remain);
      setTimeout(tickE, 1000);
    };
    tickE();
  });

  /* ---------- 任务进行中自动刷新 ---------- */
  var auto = $('[data-auto-refresh]');
  if (auto) {
    var ms = parseInt(auto.getAttribute('data-auto-refresh'), 10) || 5000;
    setTimeout(function () { window.location.reload(); }, Math.max(2000, ms));
  }

  /* ---------- 文件拖拽上传 ---------- */
  $all('[data-file-drop]').forEach(function (drop) {
    var input = drop.querySelector('[data-file-input]');
    var nameEl = drop.querySelector('[data-file-name]');
    if (!input) return;
    var show = function () {
      if (input.files && input.files.length) {
        var f = input.files[0];
        var size = f.size >= 1048576 ? (f.size / 1048576).toFixed(2) + ' MB' : (f.size / 1024).toFixed(1) + ' KB';
        if (nameEl) nameEl.textContent = f.name + '（' + size + '）';
        drop.classList.add('has-file');
      } else {
        if (nameEl) nameEl.textContent = '点击选择文件，或把文件拖到这里';
        drop.classList.remove('has-file');
      }
    };
    on(input, 'change', show);
    ['dragenter', 'dragover'].forEach(function (ev) {
      on(drop, ev, function (e) { e.preventDefault(); e.stopPropagation(); drop.classList.add('dragging'); });
    });
    ['dragleave', 'dragend'].forEach(function (ev) {
      on(drop, ev, function (e) { e.preventDefault(); drop.classList.remove('dragging'); });
    });
    on(drop, 'drop', function (e) {
      e.preventDefault();
      drop.classList.remove('dragging');
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        try { input.files = e.dataTransfer.files; } catch (err) { /* 老浏览器忽略，仍可点击选择 */ }
        show();
      }
    });
    show();
  });

  /* ---------- 机器人选择高亮 ---------- */
  $all('.bot-pick').forEach(function (pick) {
    var opts = $all('.bot-option', pick);
    var sync = function () {
      opts.forEach(function (o) {
        var inp = o.querySelector('input[type="radio"], input[type="checkbox"]');
        o.classList.toggle('checked', !!(inp && inp.checked));
      });
    };
    on(pick, 'change', sync);
    sync();
  });

  /* ---------- 开关卡片（管理后台） ---------- */
  $all('.toggle-card input[type="checkbox"]').forEach(function (cb) {
    on(cb, 'change', function () {
      var card = cb.closest('.toggle-card');
      if (card) card.classList.toggle('on', cb.checked);
    });
  });

  /* ---------- 复制到剪贴板 ---------- */
  function copyText(text, okCb, failCb) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(okCb).catch(function () { legacyCopy(text, okCb, failCb); });
      return;
    }
    legacyCopy(text, okCb, failCb);
  }
  function legacyCopy(text, okCb, failCb) {
    try {
      var ta = doc.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', 'readonly');
      ta.style.position = 'fixed';
      ta.style.left = '-9999px';
      doc.body.appendChild(ta);
      ta.select();
      var ok = doc.execCommand('copy');
      doc.body.removeChild(ta);
      if (ok) { if (okCb) okCb(); } else if (failCb) failCb();
    } catch (err) { if (failCb) failCb(); }
  }
  $all('[data-copy-target]').forEach(function (btn) {
    on(btn, 'click', function () {
      var target = $(btn.getAttribute('data-copy-target'));
      if (!target) return;
      var text = ('value' in target) ? target.value : (target.textContent || '');
      var old = btn.textContent;
      var finish = function (msg) {
        btn.textContent = msg;
        setTimeout(function () { btn.textContent = old; }, 1600);
      };
      copyText(text, function () { finish('已复制 ✓'); }, function () { finish('请手动复制'); });
    });
  });

  /* ---------- 移动端菜单 / 账户下拉：点击外部或按 ESC 关闭 ---------- */
  doc.addEventListener('click', function (e) {
    $all('details.mobile-menu[open], details.account-menu[open]').forEach(function (d) {
      if (!d.contains(e.target)) d.removeAttribute('open');
    });
  });
  doc.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' || e.key === 'Esc') {
      $all('details.mobile-menu[open], details.account-menu[open]').forEach(function (d) { d.removeAttribute('open'); });
    }
  });

  /* ---------- 建筑预览兜底：preview.js 未加载/执行失败时给出提示与重试，避免出现空白区域 ---------- */
  function previewFallback() {
    var mounts = $all('[data-preview]');
    if (!mounts.length) { return; }
    mounts.forEach(function (m) {
      if (m.getAttribute('data-pv-ready') === '1') { return; }
      m.innerHTML = '<div class="preview-skeleton"><div class="pv-err"><b>建筑预览加载失败</b><span>预览组件未能加载（可能是网络波动或浏览器缓存了旧文件）。<br><button type="button" class="pv-retry" data-pv-retry>重新加载页面</button></span></div></div>';
    });
  }
  if (doc.readyState === 'complete') {
    setTimeout(previewFallback, 1200);
  } else {
    window.addEventListener('load', function () { setTimeout(previewFallback, 1200); });
  }
  doc.addEventListener('click', function (e) {
    var t = e.target;
    if (t && t.closest && t.closest('[data-pv-retry]')) { location.reload(); }
  });

  /* ---------- 管理后台侧边栏（小屏抽屉） ---------- */
  var menuBtn = $('[data-admin-menu]');
  if (menuBtn) {
    on(menuBtn, 'click', function () { doc.body.classList.toggle('admin-side-open'); });
    $all('[data-admin-close]').forEach(function (m) {
      on(m, 'click', function () { doc.body.classList.remove('admin-side-open'); });
    });
  }
})();
