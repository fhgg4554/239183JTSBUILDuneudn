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

  ready(function () {
    try { initMethodToggle(); } catch (e) {}
    try { initAnchors(); } catch (e) {}
    try { initSidebar(); } catch (e) {}
  });
})();
