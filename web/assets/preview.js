/* ==========================================================================
   JTS Build Web · 建筑预览渲染器 preview.js（v1.1.3）
   - 顶视平面图（按列最高非空气方块着色）+ 2.5D 等距柱状立体图
   - 支持朝向旋转 90°、高度层滑块、悬停查看方块（平面模式）、配色图例与统计
   - 数据来源：data-src（preview.php?id=任务ID，JSON）或 data-json（页面内 JSON <script>）
   ========================================================================== */
(function () {
  'use strict';

  var doc = document;

  function $(sel, ctx) { return (ctx || doc).querySelector(sel); }
  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || doc).querySelectorAll(sel)); }

  /* ---------- 颜色工具 ---------- */
  function hexToRgb(hex) {
    var h = String(hex || '#8d9aa5').replace('#', '');
    if (h.length === 3) { h = h.charAt(0) + h.charAt(0) + h.charAt(1) + h.charAt(1) + h.charAt(2) + h.charAt(2); }
    var n = parseInt(h, 16);
    if (isNaN(n)) { n = 0x8d9aa5; }
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function shade(hex, f) {
    var c = hexToRgb(hex);
    var r, g, b;
    if (f >= 0) {
      r = Math.round(c[0] + (255 - c[0]) * f);
      g = Math.round(c[1] + (255 - c[1]) * f);
      b = Math.round(c[2] + (255 - c[2]) * f);
    } else {
      r = Math.round(c[0] * (1 + f));
      g = Math.round(c[1] * (1 + f));
      b = Math.round(c[2] * (1 + f));
    }
    return 'rgb(' + r + ',' + g + ',' + b + ')';
  }
  function mixWhite(hex, t) {
    var c = hexToRgb(hex);
    return 'rgb(' + Math.round(c[0] + (255 - c[0]) * t) + ',' + Math.round(c[1] + (255 - c[1]) * t) + ',' + Math.round(c[2] + (255 - c[2]) * t) + ')';
  }
  /** 当前是否为深色主题（与 style.css 的 html[data-theme="dark"] 对应） */
  function isDarkTheme() {
    return doc.documentElement.getAttribute('data-theme') === 'dark';
  }
  /** 向深色画布背景混合（深色主题下表示「当前高度层以上被隐藏」的部分） */
  function mixDark(hex, t) {
    var c = hexToRgb(hex);
    var bg = [12, 24, 19];
    return 'rgb(' + Math.round(c[0] + (bg[0] - c[0]) * t) + ',' + Math.round(c[1] + (bg[1] - c[1]) * t) + ',' + Math.round(c[2] + (bg[2] - c[2]) * t) + ')';
  }
  function aboveFill(hex) {
    return isDarkTheme() ? mixDark(hex, 0.62) : mixWhite(hex, 0.84);
  }

  /* ---------- 数据校验 / 格式适配 ---------- */
  /**
   * 兼容 proloader（github.com/adfawrgvaegw/proloader）Web 3D 预览的 blocks_payload 数据：
   *   {size:[sx,sy,sz], block_count, palette:[{color:[r,g,b(,a)], name}], blocks:[[x,y,z,palIdx],...]}
   * 转换为平台统一网格格式 {w,l,h,s,y0,y1,p,c,y,t}（y 轴向上，c 存调色板 1 起始下标，y 存列高）。
   * 原数据坐标可为任意整数（含负偏移），这里按实际方块包围盒归一化。
   */
  function fromBlocksPayload(raw) {
    var pal = raw.palette;
    var blocks = raw.blocks;
    if (!blocks || !blocks.length || !pal || !pal.length) { return null; }
    var i, b, x, y, z;
    var minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity, minZ = Infinity, maxZ = -Infinity;
    for (i = 0; i < blocks.length; i++) {
      b = blocks[i];
      if (!b || b.length < 4) { continue; }
      x = parseInt(b[0], 10); y = parseInt(b[1], 10); z = parseInt(b[2], 10);
      if (isNaN(x) || isNaN(y) || isNaN(z)) { continue; }
      if (x < minX) { minX = x; }
      if (x > maxX) { maxX = x; }
      if (y < minY) { minY = y; }
      if (y > maxY) { maxY = y; }
      if (z < minZ) { minZ = z; }
      if (z > maxZ) { maxZ = z; }
    }
    if (!isFinite(minX) || !isFinite(minY) || !isFinite(minZ)) { return null; }
    var w = maxX - minX + 1;
    var l = maxZ - minZ + 1;
    if (w < 1 || l < 1 || w * l > 262144) { return null; } // 512×512 上限，防止异常/超大坐标拖垮页面
    var h = Math.max(1, maxY - minY + 1);
    // 调色板：[r,g,b(,a)]（0-255）→ #rrggbb；也兼容已是 #hex / rgb() 字符串
    var p = [];
    for (i = 0; i < pal.length; i++) {
      var pe = pal[i] || {};
      var col = pe.color;
      var hex = '#8d9aa5';
      if (typeof col === 'string' && col) {
        hex = col.charAt(0) === '#' ? col : (/^rgba?\(/i.test(col) ? col : '#' + col);
      } else if (col && col.length >= 3) {
        var rr = Math.max(0, Math.min(255, parseInt(col[0], 10) || 0));
        var gg = Math.max(0, Math.min(255, parseInt(col[1], 10) || 0));
        var bb = Math.max(0, Math.min(255, parseInt(col[2], 10) || 0));
        hex = '#' + ('0' + rr.toString(16)).slice(-2) + ('0' + gg.toString(16)).slice(-2) + ('0' + bb.toString(16)).slice(-2);
      }
      p.push({ n: String(pe.name || pe.n || ('方块 ' + (i + 1))), c: hex });
    }
    var n = w * l;
    var cells = new Array(n);
    var heights = new Array(n);
    for (i = 0; i < n; i++) { cells[i] = 0; heights[i] = 0; }
    for (i = 0; i < blocks.length; i++) {
      b = blocks[i];
      if (!b || b.length < 4) { continue; }
      var bx = parseInt(b[0], 10) - minX;
      var by = parseInt(b[1], 10) - minY + 1;
      var bz = parseInt(b[2], 10) - minZ;
      var pi = parseInt(b[3], 10);
      if (isNaN(bx) || isNaN(by) || isNaN(bz) || bx < 0 || bz < 0 || bx >= w || bz >= l) { continue; }
      if (isNaN(pi) || pi < 0 || pi >= p.length) { continue; }
      var k = bz * w + bx;
      // 同一列可能有多层方块：c/y 只记录「柱」，保留最高层方块的种类与高度
      if (by >= heights[k]) { heights[k] = by; cells[k] = pi + 1; }
    }
    return { w: w, l: l, h: h, s: 1, p: p, c: cells, y: heights, t: null };
  }

  function normalize(raw) {
    if (!raw || typeof raw !== 'object') { return null; }
    if (!raw.w && raw.blocks && raw.palette) {
      var conv = fromBlocksPayload(raw);
      if (!conv) { return null; }
      raw = conv;
    }
    var w = parseInt(raw.w, 10) || 0;
    var l = parseInt(raw.l, 10) || 0;
    var n = w * l;
    if (w < 1 || l < 1 || !raw.p || !raw.p.length || !raw.c || raw.c.length !== n) { return null; }
    var h = Math.max(1, parseInt(raw.h, 10) || 1);
    var pal = [];
    for (var i = 0; i < raw.p.length; i++) {
      pal.push({ n: String(raw.p[i].n || 'unknown'), c: String(raw.p[i].c || '#8d9aa5') });
    }
    var cells = new Array(n);
    var heights = new Array(n);
    var srcY = raw.y && raw.y.length ? raw.y : null;
    for (var k = 0; k < n; k++) {
      var ci = parseInt(raw.c[k], 10) || 0;
      if (ci < 0 || ci > pal.length) { ci = 0; }
      cells[k] = ci;
      var yv = srcY ? (parseInt(srcY[k], 10) || 0) : (ci > 0 ? 1 : 0);
      if (yv < 0) { yv = 0; }
      heights[k] = yv;
    }
    var y0 = 0, y1 = 0, minH = 0, maxH = 0;
    for (var j = 0; j < n; j++) {
      if (cells[j] > 0) {
        var top = heights[j] - 1;
        if (y0 === 0 || top < y0) { y0 = top; }
        if (top > y1) { y1 = top; }
        if (minH === 0 || heights[j] < minH) { minH = heights[j]; }
        if (heights[j] > maxH) { maxH = heights[j]; }
      }
    }
    if (minH < 1) { minH = 1; }
    if (maxH < 1) { maxH = 1; }
    return { w: w, l: l, h: h, y0: y0, y1: y1, p: pal, c: cells, y: heights, minH: minH, maxH: maxH, top: raw.t && raw.t.length ? raw.t : null };
  }

  /* ---------- 旋转映射：返回旋转后的尺寸 ---------- */
  function rotDims(d, rot) {
    return (rot % 2 === 1) ? { rw: d.l, rl: d.w } : { rw: d.w, rl: d.l };
  }
  /** 旋转后网格坐标 (gx,gz) → 原始索引 */
  function rotIndex(d, rot, gx, gz) {
    var x, z;
    if (rot === 0) { x = gx; z = gz; }
    else if (rot === 1) { x = gz; z = d.l - 1 - gx; }
    else if (rot === 2) { x = d.w - 1 - gx; z = d.l - 1 - gz; }
    else { x = d.w - 1 - gz; z = gx; }
    return z * d.w + x;
  }

  /* ---------- 场景绘制：顶视平面 ---------- */
  function renderPlane(scene, d, state, W, H, hover) {
    scene.width = W;
    scene.height = H;
    var ctx = scene.getContext('2d');
    ctx.clearRect(0, 0, W, H);
    var dm = rotDims(d, state.rot);
    var rw = dm.rw, rl = dm.rl;
    var pad = 18;
    var cell = Math.max(2, Math.floor(Math.min((W - pad * 2) / rw, (H - pad * 2) / rl)));
    var ox = Math.round((W - cell * rw) / 2);
    var oy = Math.round((H - cell * rl) / 2);
    var layer = state.layer;
    for (var gz = 0; gz < rl; gz++) {
      for (var gx = 0; gx < rw; gx++) {
        var idx = rotIndex(d, state.rot, gx, gz);
        var ci = d.c[idx];
        if (ci <= 0) { continue; }
        var hex = d.p[ci - 1] ? d.p[ci - 1].c : '#8d9aa5';
        var above = d.y[idx] > layer;
        ctx.fillStyle = above ? aboveFill(hex) : hex;
        ctx.fillRect(ox + gx * cell, oy + gz * cell, cell + 0.6, cell + 0.6);
      }
    }
    if (cell >= 6) {
      ctx.strokeStyle = isDarkTheme() ? 'rgba(255,255,255,.06)' : 'rgba(15,60,40,.06)';
      ctx.lineWidth = 1;
      ctx.beginPath();
      for (var gx2 = 0; gx2 <= rw; gx2++) { ctx.moveTo(ox + gx2 * cell + 0.5, oy); ctx.lineTo(ox + gx2 * cell + 0.5, oy + rl * cell); }
      for (var gz2 = 0; gz2 <= rl; gz2++) { ctx.moveTo(ox, oy + gz2 * cell + 0.5); ctx.lineTo(ox + rw * cell, oy + gz2 * cell + 0.5); }
      ctx.stroke();
    }
    ctx.strokeStyle = isDarkTheme() ? 'rgba(74,222,128,.45)' : 'rgba(22,163,74,.35)';
    ctx.lineWidth = 1.5;
    ctx.strokeRect(ox - 0.5, oy - 0.5, rw * cell + 1, rl * cell + 1);
    if (hover && hover.x >= 0) {
      var hgx = Math.floor((hover.x - ox) / cell);
      var hgz = Math.floor((hover.y - oy) / cell);
      if (hgx >= 0 && hgz >= 0 && hgx < rw && hgz < rl) {
        ctx.strokeStyle = isDarkTheme() ? '#bbf7d0' : '#0b3d24';
        ctx.lineWidth = 2;
        ctx.strokeRect(ox + hgx * cell, oy + hgz * cell, cell, cell);
        ctx.fillStyle = isDarkTheme() ? 'rgba(255,255,255,.12)' : 'rgba(255,255,255,.22)';
        ctx.fillRect(ox + hgx * cell, oy + hgz * cell, cell, cell);
      }
    }
    return { ox: ox, oy: oy, cell: cell, rw: rw, rl: rl };
  }

  /** 平面模式：屏幕坐标 → 方块信息 */
  function planeHit(d, state, geo, x, y) {
    if (!geo) { return null; }
    var gx = Math.floor((x - geo.ox) / geo.cell);
    var gz = Math.floor((y - geo.oy) / geo.cell);
    if (gx < 0 || gz < 0 || gx >= geo.rw || gz >= geo.rl) { return null; }
    var idx = rotIndex(d, state.rot, gx, gz);
    var ci = d.c[idx];
    if (ci <= 0) { return null; }
    var pal = d.p[ci - 1] || { n: '未知方块', c: '#8d9aa5' };
    return { idx: idx, name: pal.n, color: pal.c, height: d.y[idx], column: d.y[idx], cs: ci };
  }

  /* ---------- 场景绘制：2.5D 等距立体 ---------- */
  function renderIso(scene, d, state, W, H) {
    scene.width = W;
    scene.height = H;
    var ctx = scene.getContext('2d');
    ctx.clearRect(0, 0, W, H);
    var dm = rotDims(d, state.rot);
    var rw = dm.rw, rl = dm.rl;
    var pad = 16;
    var maxH = Math.max(1, state.layer);
    var gridSpan = rw + rl;
    // 根据可用宽高求最大瓦片尺寸（2:1 菱形，单位高 = 0.62 * halfW）
    var tileByW = (W - pad * 2) * 2 / Math.max(1, gridSpan);
    var tileByH = (H - pad * 2) / ((gridSpan) / 4 + maxH * 0.36 + 1.2);
    var tile = Math.max(4, Math.min(tileByW, tileByH, 46));
    var halfW = tile / 2;
    var halfH = tile / 4;
    var vUnit = tile * 0.36;
    var gridW = (rw + rl - 2) * halfW + tile;
    var gridH = (rw + rl - 2) * halfH + maxH * vUnit + tile / 2;
    var ox = Math.round((W - gridW) / 2 + (rl - 1) * halfW + halfW);
    var oy = Math.round((H - gridH) / 2 + maxH * vUnit + halfH);
    var layer = state.layer;

    // 由远及近绘制：按 (gx+gz) 升序；同层按 gx 升序
    var cells = [];
    for (var gz = 0; gz < rl; gz++) {
      for (var gx = 0; gx < rw; gx++) {
        var idx = rotIndex(d, state.rot, gx, gz);
        var ci = d.c[idx];
        if (ci <= 0) { continue; }
        var hv = d.y[idx];
        if (hv < 1) { hv = 1; }
        cells.push({ x: gx, z: gz, s: gx + gz, ci: ci, h: Math.min(hv, layer), over: hv > layer });
      }
    }
    cells.sort(function (a, b) { return a.s === b.s ? a.x - b.x : a.s - b.s; });

    var drawEdge = tile >= 9;
    for (var i = 0; i < cells.length; i++) {
      var c = cells[i];
      var hex = d.p[c.ci - 1] ? d.p[c.ci - 1].c : '#8d9aa5';
      var cx = ox + (c.x - c.z) * halfW;
      var baseY = oy + (c.x + c.z) * halfH;
      var topY = baseY - c.h * vUnit;
      // 左侧面（较暗）
      ctx.beginPath();
      ctx.moveTo(cx - halfW, topY);
      ctx.lineTo(cx - halfW, baseY);
      ctx.lineTo(cx, baseY + halfH);
      ctx.lineTo(cx, topY + halfH);
      ctx.closePath();
      ctx.fillStyle = shade(hex, -0.30);
      ctx.fill();
      // 右侧面（中间亮度）
      ctx.beginPath();
      ctx.moveTo(cx, topY + halfH);
      ctx.lineTo(cx, baseY + halfH);
      ctx.lineTo(cx + halfW, baseY);
      ctx.lineTo(cx + halfW, topY);
      ctx.closePath();
      ctx.fillStyle = shade(hex, -0.14);
      ctx.fill();
      // 顶面（最亮）
      ctx.beginPath();
      ctx.moveTo(cx, topY - halfH);
      ctx.lineTo(cx + halfW, topY);
      ctx.lineTo(cx, topY + halfH);
      ctx.lineTo(cx - halfW, topY);
      ctx.closePath();
      ctx.fillStyle = c.over ? (isDarkTheme() ? mixDark(hex, 0.55) : mixWhite(hex, 0.45)) : shade(hex, 0.10);
      ctx.fill();
      if (drawEdge) {
        ctx.strokeStyle = isDarkTheme() ? 'rgba(0,0,0,.32)' : 'rgba(8,40,26,.12)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(cx, topY - halfH);
        ctx.lineTo(cx + halfW, topY);
        ctx.lineTo(cx, topY + halfH);
        ctx.lineTo(cx - halfW, topY);
        ctx.closePath();
        ctx.stroke();
      }
    }
    // 底部柔光阴影
    var g = ctx.createRadialGradient(W / 2, H - 24, 4, W / 2, H - 24, W * 0.42);
    if (isDarkTheme()) {
      g.addColorStop(0, 'rgba(0,0,0,.34)');
      g.addColorStop(1, 'rgba(0,0,0,0)');
    } else {
      g.addColorStop(0, 'rgba(15,90,50,.10)');
      g.addColorStop(1, 'rgba(15,90,50,0)');
    }
    ctx.fillStyle = g;
    ctx.fillRect(0, H - 70, W, 70);
    return { ox: ox, oy: oy, halfW: halfW, halfH: halfH, vUnit: vUnit };
  }

  /* ---------- 构建一个预览实例 ---------- */
  function createPreview(mount, raw) {
    var d = normalize(raw);
    if (!d) {
      mount.innerHTML = '<div class="pv-err"><b>预览数据无效</b><span>无法渲染该建筑的预览，不影响导入。</span></div>';
      return;
    }
    var state = { mode: mount.getAttribute('data-mode') || 'iso', rot: 0, layer: d.maxH };
    var fixedH = parseInt(mount.getAttribute('data-height') || '0', 10) || 0;
    var isDemo = mount.getAttribute('data-demo') === '1';

    var stats = [];
    stats.push({ k: '占地尺寸', v: d.w + ' × ' + d.l });
    stats.push({ k: '建筑高度', v: d.minH + ' ~ ' + d.maxH + ' 层' });
    stats.push({ k: '方块种类', v: d.p.length + ' 种' });

    var top = d.top;
    if (!top) {
      var counts = [];
      var seen = {};
      for (var i = 0; i < d.c.length; i++) {
        var ci = d.c[i];
        if (ci > 0) { counts[ci] = (counts[ci] || 0) + 1; }
      }
      top = [];
      for (var k = 1; k < counts.length; k++) {
        if (counts[k] && d.p[k - 1]) { top.push({ n: d.p[k - 1].n, c: d.p[k - 1].c, k: counts[k] }); }
      }
      top.sort(function (a, b) { return b.k - a.k; });
      top = top.slice(0, 6);
    }
    var topSum = 0;
    for (var t = 0; t < top.length; t++) { topSum += parseInt(top[t].k, 10) || 0; }
    stats.push({ k: '顶层方块', v: topSum.toLocaleString('en-US') });

    var html = '';
    html += '<div class="preview-shell">';
    html += '<div class="preview-toolbar">';
    html += '<div class="pv-tabs" role="tablist">';
    html += '<button type="button" class="pv-tab' + (state.mode === 'plane' ? ' active' : '') + '" data-pv-mode="plane">顶视平面</button>';
    html += '<button type="button" class="pv-tab' + (state.mode === 'iso' ? ' active' : '') + '" data-pv-mode="iso">2.5D 立体</button>';
    html += '</div>';
    html += '<div class="pv-actions">';
    html += '<button type="button" class="pv-btn" data-pv-rot title="将建筑旋转 90° 查看">旋转 90°</button>';
    html += '<button type="button" class="pv-btn" data-pv-reset title="恢复默认视角与高度层">重置</button>';
    html += '<label class="pv-slider" title="只显示该高度以下的方块">高度层 <input type="range" class="pv-range" data-pv-layer min="' + d.minH + '" max="' + d.maxH + '" step="1" value="' + d.maxH + '"><span class="pv-layer-val" data-pv-layer-val>≤ ' + d.maxH + '</span></label>';
    html += '</div></div>';
    html += '<div class="preview-stage mode-' + state.mode + '" data-pv-stage>';
    html += '<div class="preview-canvas-wrap" data-pv-wrap><canvas data-pv-canvas></canvas><div class="pv-tip" data-pv-tip></div></div>';
    html += '</div>';
    html += '<div class="preview-stats">';
    for (var s = 0; s < stats.length; s++) {
      html += '<div class="pv-stat"><b>' + escapeHtml(stats[s].v) + '</b><span>' + escapeHtml(stats[s].k) + '</span></div>';
    }
    html += '</div>';
    if (top.length) {
      html += '<div class="preview-legend">';
      for (var q = 0; q < top.length; q++) {
        html += '<span class="pv-legend-item"><i class="pv-swatch" style="background:' + escapeAttr(top[q].c) + '"></i>' + escapeHtml(top[q].n) + ' <em>' + (parseInt(top[q].k, 10) || 0).toLocaleString('en-US') + '</em></span>';
      }
      html += '</div>';
    }
    html += '</div>';
    mount.innerHTML = html;

    var stage = $('[data-pv-stage]', mount);
    var wrap = $('[data-pv-wrap]', mount);
    var canvas = $('[data-pv-canvas]', mount);
    var tip = $('[data-pv-tip]', mount);
    var layerInput = $('[data-pv-layer]', mount);
    var layerVal = $('[data-pv-layer-val]', mount);
    var scene = doc.createElement('canvas');
    var ctx = canvas.getContext('2d');
    var geo = null;
    var hover = null;
    var W = 0, H = 0, dpr = 1;
    var rafId = 0;

    function escapeHtml(str) {
      return String(str).replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
      });
    }
    function escapeAttr(str) { return escapeHtml(str).replace(/[^A-Za-z0-9#(),.%\s-]/g, ''); }

    function sizeCanvas() {
      W = Math.max(260, Math.floor(wrap.clientWidth || mount.clientWidth || 640));
      H = fixedH || Math.round(Math.max(300, Math.min(560, W * (state.mode === 'iso' ? 0.56 : 0.62))));
      if (!fixedH) {
        // 自动高度：立体图偏高于平面图
        H = Math.round(Math.max(280, Math.min(540, W * (state.mode === 'iso' ? 0.60 : 0.56))));
      }
      dpr = Math.min(2, window.devicePixelRatio || 1);
      canvas.width = Math.round(W * dpr);
      canvas.height = Math.round(H * dpr);
      canvas.style.width = '100%';
      canvas.style.height = H + 'px';
    }

    function blit() {
      if (!W) { return; }
      ctx.setTransform(1, 0, 0, 1, 0, 0);
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      if (state.mode === 'plane') {
        geo = renderPlane(scene, d, state, W, H, hover);
      } else {
        geo = renderIso(scene, d, state, W, H);
      }
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.drawImage(scene, 0, 0);
    }

    function fullRedraw() {
      sizeCanvas();
      hover = null;
      if (tip) { tip.classList.remove('show'); }
      blit();
    }

    function setMode(mode) {
      if (state.mode === mode) { return; }
      state.mode = mode;
      stage.className = 'preview-stage mode-' + mode;
      $all('[data-pv-mode]', mount).forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-pv-mode') === mode);
      });
      if (tip) { tip.classList.remove('show'); }
      fullRedraw();
    }

    function rotate() {
      state.rot = (state.rot + 1) % 4;
      fullRedraw();
    }

    function reset() {
      state.rot = 0;
      state.layer = d.maxH;
      if (layerInput) { layerInput.value = String(d.maxH); }
      if (layerVal) { layerVal.textContent = '≤ ' + d.maxH; }
      fullRedraw();
    }

    function applyLayer() {
      var v = parseInt(layerInput.value, 10) || d.maxH;
      v = Math.max(d.minH, Math.min(d.maxH, v));
      state.layer = v;
      if (layerVal) { layerVal.textContent = '≤ ' + v; }
      blit();
    }

    function updateTip(hit) {
      if (!tip) { return; }
      if (!hit) { tip.classList.remove('show'); return; }
      var shownH = Math.min(hit.height, state.layer);
      tip.innerHTML = '<b>' + escapeHtml(hit.name) + '</b><small>高度 ' + hit.height + ' 层' + (hit.height > state.layer ? '（当前显示 ≤ ' + shownH + '）' : '') + '</small>';
      tip.style.left = hit.sx + 'px';
      tip.style.top = Math.max(30, hit.sy) + 'px';
      tip.classList.add('show');
    }

    mount.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) { return; }
      var modeBtn = t.closest('[data-pv-mode]');
      if (modeBtn) { setMode(modeBtn.getAttribute('data-pv-mode')); return; }
      if (t.closest('[data-pv-rot]')) { rotate(); return; }
      if (t.closest('[data-pv-reset]')) { reset(); }
    });
    if (layerInput) {
      layerInput.addEventListener('input', applyLayer);
      layerInput.addEventListener('change', applyLayer);
    }

    canvas.addEventListener('mousemove', function (e) {
      if (state.mode !== 'plane') { return; }
      var rect = canvas.getBoundingClientRect();
      var x = e.clientX - rect.left;
      var y = e.clientY - rect.top;
      if (rafId) { return; }
      rafId = window.requestAnimationFrame(function () {
        rafId = 0;
        var hit = planeHit(d, state, geo, x, y);
        if (!hit) {
          if (hover) { hover = null; blit(); updateTip(null); }
          return;
        }
        hover = { x: x, y: y };
        hit.sx = x;
        hit.sy = y;
        blit();
        updateTip(hit);
      });
    });
    canvas.addEventListener('mouseleave', function () {
      if (hover) { hover = null; blit(); }
      updateTip(null);
    });

    var resizeTimer = 0;
    var onResize = function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () { fullRedraw(); }, 160);
    };
    if ('ResizeObserver' in window) {
      try { new ResizeObserver(onResize).observe(wrap); } catch (err) { window.addEventListener('resize', onResize); }
    } else {
      window.addEventListener('resize', onResize);
    }

    // 首帧（数据为静态时）稍作延迟以让布局稳定
    setTimeout(fullRedraw, isDemo ? 60 : 0);

    // 主题切换后按新配色重绘（深色主题下隐藏层与网格线使用深色混合）
    doc.addEventListener('jts:themechange', function () {
      try { fullRedraw(); } catch (err) {}
    });

    return { destroy: function () {} };
  }

  /* ---------- 挂载所有预览容器 ---------- */
  function bootMounts() {
    $all('[data-preview]').forEach(function (mount) {
      if (mount.getAttribute('data-pv-ready') === '1') { return; }
      mount.setAttribute('data-pv-ready', '1');

      var jsonSel = mount.getAttribute('data-json');
      if (jsonSel) {
        var holder = $(jsonSel);
        if (!holder) { showErr(mount, '预览数据缺失'); return; }
        try {
          var raw = JSON.parse(holder.textContent || holder.innerHTML || '');
          createPreview(mount, raw);
        } catch (err) {
          showErr(mount, '预览数据解析失败');
        }
        return;
      }
      var src = mount.getAttribute('data-src');
      if (!src) { showErr(mount, '未指定预览数据源'); return; }
      if (!window.fetch) { showErr(mount, '当前浏览器不支持加载预览'); return; }
      fetch(src, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: '预览接口返回异常' }; }); })
        .then(function (j) {
          if (!j || !j.ok || !j.preview) {
            showErr(mount, (j && j.error) ? j.error : '暂无建筑预览');
            return;
          }
          createPreview(mount, j.preview);
        })
        .catch(function () { showErr(mount, '加载预览失败，请刷新页面重试'); });
    });
  }
  function showErr(mount, msg) {
    mount.innerHTML = '<div class="preview-skeleton"><div class="pv-err"><b>' + String(msg).replace(/[<>&]/g, '') + '</b><span>不影响文件解析与导入，可继续操作。</span></div></div>';
  }

  /* ---------- 首页 Hero 小画布 ---------- */
  function bootHero() {
    var hero = doc.getElementById('hero-canvas');
    var holder = doc.getElementById('jts-demo-preview');
    if (!hero || !holder || !hero.getContext) { return; }
    var raw;
    try { raw = JSON.parse(holder.textContent || holder.innerHTML || ''); } catch (err) { return; }
    var d = normalize(raw);
    if (!d) { return; }
    var W = 360, H = 300, dpr = Math.min(2, window.devicePixelRatio || 1);
    hero.width = Math.round(W * dpr);
    hero.height = Math.round(H * dpr);
    var scene = doc.createElement('canvas');
    renderIso(scene, d, { rot: 0, layer: d.maxH }, W, H);
    var ctx = hero.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.drawImage(scene, 0, 0);
  }

  function boot() {
    bootHero();
    bootMounts();
    doc.addEventListener('jts:themechange', function () {
      try { bootHero(); } catch (err) {}
    });
  }
  if (doc.readyState === 'loading') {
    doc.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
