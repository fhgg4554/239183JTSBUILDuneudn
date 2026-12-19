<?php
/**
 * JTS Build Web —— 官网介绍首页（landing）
 * 白绿配色 · 展示核心特点与卖点 · 内嵌可交互的建筑预览演示
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
// 官网首页内嵌了 Hero 小画布与 #preview 演示预览，必须让 layout_footer 加载 assets/preview.js
// （此前遗漏该标志导致演示预览区域空白）
define('JTS_PAGE_PREVIEW', true);
$site = setting('site_name', 'JTS Build');
$p = price_config();
$base = base_path();
$on = worker_online();

/**
 * 生成落地页演示用的建筑预览数据（24×24 像素风小屋 + 水池 + 树 + 花径）
 * 结构与 Worker 回传的 preview 完全一致：{w,l,h,s,y0,y1,p:[{n,c}],c:[],y:[],t:[]}
 */
if (!function_exists('jts_landing_demo_preview')) {
    function jts_landing_demo_preview()
    {
        $w = 24;
        $l = 24;
        $pal = array(
            '',                 // 0 = 空
            '草方块|#5cb85c',
            '石砖|#9aa5b1',
            '白桦木板|#d8b27c',
            '红砖屋顶|#e2674f',
            '玻璃|#8fd3e8',
            '橡树树叶|#2f9e5f',
            '橡木原木|#8b6b4a',
            '水|#4aa8e0',
            '沙子|#e8d59a',
            '石径|#c9c2b4',
            '粉色郁金香|#f2a7c3',
            '深色屋脊|#b34a3a',
            '深绿树叶|#237a49',
            '门洞|#5d4037',
            '云杉木板|#b58a5e',
        );
        $colors = array();
        for ($i = 1; $i < count($pal); $i++) {
            $parts = explode('|', $pal[$i]);
            $colors[$i] = array('name' => $parts[0], 'hex' => $parts[1]);
        }
        $c = array_fill(0, $w * $l, 0);
        $y = array_fill(0, $w * $l, 0);
        $set = function ($x, $z, $idx, $hgt) use (&$c, &$y, $w, $l) {
            if ($x < 0 || $z < 0 || $x >= $w || $z >= $l) {
                return;
            }
            $k = $z * $w + $x;
            $c[$k] = $idx;
            $y[$k] = $hgt;
        };
        // 草地基底 + 轻微起伏
        for ($z = 0; $z < $l; $z++) {
            for ($x = 0; $x < $w; $x++) {
                $set($x, $z, 1, 1 + (($x + $z) % 5 === 0 ? 1 : 0));
            }
        }
        // 水池（椭圆）+ 沙岸
        for ($z = 0; $z < $l; $z++) {
            for ($x = 0; $x < $w; $x++) {
                $dx = ($x - 19) / 4.2;
                $dz = ($z - 18) / 3.4;
                $d = $dx * $dx + $dz * $dz;
                if ($d <= 1) {
                    $set($x, $z, 8, 1);
                } elseif ($d <= 1.55) {
                    $set($x, $z, 9, 1);
                }
            }
        }
        // 石板小路：从屋门延伸到下方
        for ($z = 15; $z <= 23; $z++) {
            $set(10, $z, 10, 1);
            $set(11, $z, 10, 1);
            if ($z % 2 === 0) {
                $set(9, $z, 10, 1);
            }
        }
        for ($x = 12; $x <= 16; $x++) {
            $set($x, 16, 10, 1);
        }
        // 小屋：地基石砖
        for ($z = 6; $z <= 15; $z++) {
            for ($x = 5; $x <= 16; $x++) {
                $edge = ($x === 5 || $x === 16 || $z === 6 || $z === 15);
                $set($x, $z, $edge ? 2 : 3, 4);
            }
        }
        // 正面墙：白桦木板 + 玻璃窗 + 门洞
        for ($x = 6; $x <= 15; $x++) {
            $set($x, 15, 3, 4);
        }
        foreach (array(7, 8, 13, 14) as $gx) {
            $set($gx, 15, 5, 4);
        }
        $set(10, 15, 14, 4);
        $set(11, 15, 14, 4);
        // 屋顶：红砖屋面 + 深色屋脊与檐口
        for ($z = 4; $z <= 16; $z++) {
            for ($x = 3; $x <= 18; $x++) {
                $roofEdge = ($x === 3 || $x === 18 || $z === 4 || $z === 16);
                $ridge = ($x === 10 || $x === 11);
                if ($roofEdge || $ridge) {
                    $set($x, $z, 12, 6);
                } else {
                    $set($x, $z, 4, 6);
                }
            }
        }
        // 烟囱
        $set(16, 8, 2, 8);
        $set(16, 9, 2, 8);
        // 树：树干 + 两层树冠
        $trees = array(array(3, 9), array(20, 7), array(21, 12), array(3, 19), array(6, 21));
        foreach ($trees as $tr) {
            list($tx, $tz) = $tr;
            for ($dz = -2; $dz <= 2; $dz++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $dd = $dx * $dx + $dz * $dz;
                    if ($dd <= 5) {
                        $leaf = ($dd >= 4 || ($dx + $dz) % 2 === 0) ? 13 : 6;
                        $set($tx + $dx, $tz + $dz, $leaf, 7);
                    }
                }
            }
            $set($tx, $tz, 7, 7);
            if ($tz + 2 < $l) {
                $set($tx, $tz + 2, 6, 2);
            }
        }
        // 花与草丛点缀
        $flowers = array(array(2, 2), array(7, 2), array(19, 2), array(22, 4), array(1, 13), array(8, 20), array(14, 21), array(22, 21), array(4, 14), array(18, 13), array(15, 19));
        foreach ($flowers as $fl) {
            $set($fl[0], $fl[1], 11, 2);
        }
        // 统计顶层方块数与高度范围
        $counts = array();
        $y0 = 0;
        $y1 = 0;
        $h = 0;
        for ($i = 0; $i < $w * $l; $i++) {
            if ($c[$i] > 0) {
                $idx = $c[$i];
                $counts[$idx] = isset($counts[$idx]) ? $counts[$idx] + 1 : 1;
                $topY = $y[$i] - 1;
                if ($y0 === 0 || $topY < $y0) {
                    $y0 = $topY;
                }
                if ($topY > $y1) {
                    $y1 = $topY;
                }
                if ($y[$i] > $h) {
                    $h = $y[$i];
                }
            }
        }
        arsort($counts);
        $top = array();
        $k = 0;
        foreach ($counts as $idx => $cnt) {
            if ($k >= 6) {
                break;
            }
            $top[] = array('n' => $colors[$idx]['name'], 'c' => $colors[$idx]['hex'], 'k' => $cnt);
            $k++;
        }
        $palOut = array();
        for ($i = 1; $i < count($pal); $i++) {
            $palOut[] = array('n' => $colors[$i]['name'], 'c' => $colors[$i]['hex']);
        }
        return array(
            'w' => $w, 'l' => $l, 'h' => $h, 's' => 1, 'y0' => $y0, 'y1' => $y1,
            'p' => $palOut, 'c' => $c, 'y' => $y, 't' => $top,
        );
    }
}

$demo = jts_landing_demo_preview();
$demoJson = json_encode($demo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$pageTitle = '网易我的世界建筑导入云平台';
layout_header($pageTitle, 'landing', array('landing' => true));
?>

<!-- ===================== Hero ===================== -->
<section class="hero" id="top">
  <div class="hero-bg" aria-hidden="true"><span class="blob blob-1"></span><span class="blob blob-2"></span><span class="blob blob-3"></span><span class="grid-fade"></span></div>
  <div class="hero-inner">
    <div class="hero-copy">
      <div class="hero-badge anim-up"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span>网易我的世界 · 建筑导入云平台 <b>web V<?php echo h(JTS_WEB_VERSION); ?></b></div>
      <h1 class="hero-title anim-up" style="--d:60ms">把你的建筑作品<br><span class="grad-text">一键导入</span>我的世界</h1>
      <p class="hero-sub anim-up" style="--d:120ms">上传 <code>.bdx</code> / <code>.schematic</code> / <code>.mcworld</code> 等建筑文件，平台自动解析方块数、生成可交互的建筑预览，再由机器人自动进服完成导入——租赁服与联机大厅（<b>@ 加 3～10 位房间号</b>）都支持。</p>
      <div class="hero-cta anim-up" style="--d:180ms">
        <a class="btn btn-primary btn-lg btn-glow" href="<?php echo h(page_url('register')); ?>">免费注册，开始导入 <span class="arrow">→</span></a>
        <a class="btn btn-ghost btn-lg" href="#preview">查看建筑预览演示</a>
      </div>
      <div class="hero-trust anim-up" style="--d:240ms">
        <span class="trust-item"><i>✓</i>邮箱验证注册</span>
        <span class="trust-item"><i>✓</i>确认后才扣积分</span>
        <span class="trust-item"><i>✓</i>失败自动退款</span>
        <span class="trust-item"><i>✓</i>云端 Worker 唤醒</span>
      </div>
    </div>

    <div class="hero-visual anim-up" style="--d:200ms">
      <div class="hero-glow" aria-hidden="true"></div>
      <div class="mock-window">
        <div class="mock-bar"><span class="dots"><i></i><i></i><i></i></span><span class="mock-title">JTS Build · 建筑预览</span><span class="mock-pill">实时解析</span></div>
        <div class="mock-body">
          <div class="mock-preview">
            <canvas id="hero-canvas" width="360" height="300" aria-label="建筑预览演示"></canvas>
            <div class="mock-float mf-1"><b>34 × 28</b><small>占地尺寸</small></div>
            <div class="mock-float mf-2"><b>12,860</b><small>非空气方块</small></div>
          </div>
          <div class="mock-steps">
            <div class="mock-step done"><span class="ms-dot"></span><div><b>上传建筑文件</b><small>map.bdx · 2.4 MB</small></div></div>
            <div class="mock-step done"><span class="ms-dot"></span><div><b>解析方块数 & 生成预览</b><small>2.5D 立体缩略图已就绪</small></div></div>
            <div class="mock-step active"><span class="ms-dot"></span><div><b>确认导入并扣除积分</b><small>按方块数阶梯计费</small></div></div>
            <div class="mock-step"><span class="ms-dot"></span><div><b>机器人自动进服导入</b><small>租赁服 #服号 / 联机大厅 @房间号</small></div></div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="hero-stats anim-up" style="--d:300ms">
    <div class="hstat"><b>8+</b><span>种建筑格式</span></div>
    <div class="hstat"><b>3～10 位</b><span>联机大厅房间号</span></div>
    <div class="hstat"><b>2.5D</b><span>建筑立体预览</span></div>
    <div class="hstat"><b>≤ 1s</b><span>页面丝滑切换</span></div>
  </div>
</section>

<!-- ===================== 功能特点 ===================== -->
<section class="section" id="features">
  <div class="section-head" data-reveal>
    <span class="eyebrow">核心特点</span>
    <h2>为建筑玩家打造的<span class="grad-text">导入工作台</span></h2>
    <p>从文件解析、费用预估、建筑预览到机器人进服导入，一条链路全部在网页里完成。</p>
  </div>
  <div class="feature-grid">
    <article class="feature-card" data-reveal style="--d:0ms">
      <div class="fc-ico ico-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/></svg></div>
      <h3>多格式自动解析</h3>
      <p>支持 <code>.bdx</code>、<code>.schematic</code>、<code>.schem</code>、<code>.mcworld</code>、<code>.mcstructure</code>、<code>.litematic</code>、<code>.nbt</code>、<code>.zip</code>，上传后自动统计非空气方块数、尺寸与格式。</p>
    </article>
    <article class="feature-card" data-reveal style="--d:60ms">
      <div class="fc-ico ico-2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="8" height="8" rx="1.6"/><rect x="13" y="3" width="8" height="8" rx="1.6"/><rect x="3" y="13" width="8" height="8" rx="1.6"/><rect x="13" y="13" width="8" height="8" rx="1.6"/></svg></div>
      <h3>建筑缩略预览</h3>
      <p>解析完成后立即生成顶视平面图与 2.5D 立体柱状预览，可切换视角、旋转朝向、拖动高度层，还能看到方块配色图例与数量统计。</p>
    </article>
    <article class="feature-card" data-reveal style="--d:120ms">
      <div class="fc-ico ico-3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg></div>
      <h3>透明阶梯计费</h3>
      <p>按方块数分档计积分：<?php echo fmt_num($p['t1_max']); ?> 以内 <?php echo (int)$p['t1_points']; ?> 积分，<?php echo fmt_num($p['t1_max']); ?>～<?php echo fmt_num($p['t2_max']); ?> 为 <?php echo (int)$p['t2_points']; ?> 积分，更大建筑 <?php echo (int)$p['t3_base']; ?> 积分起步、每 <?php echo fmt_num($p['step_blocks']); ?> 方块加 <?php echo (int)$p['step_points']; ?> 积分。确认导入前不扣费，失败或取消自动退回。</p>
    </article>
    <article class="feature-card" data-reveal style="--d:180ms">
      <div class="fc-ico ico-4"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="8" width="16" height="12" rx="2.5"/><path d="M9 8V6a3 3 0 016 0v2M9 13h.01M15 13h.01M9 17h6"/></svg></div>
      <h3>机器人自动进服</h3>
      <p>多台机器人可选，支持 user-token、Cookie（<code>sauth_json</code>）、账号密码三种凭据；空闲机器人一键接单，自动换链、进服并把建筑放到指定坐标。</p>
    </article>
    <article class="feature-card" data-reveal style="--d:240ms">
      <div class="fc-ico ico-5"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v5c0 4.6-2.9 8.2-7 10-4.1-1.8-7-5.4-7-10V6l7-3z"/><path d="M9 12l2 2 4-4.5"/></svg></div>
      <h3>安全与防刷</h3>
      <p>注册强制邮箱验证码 + 图形人机验证（Gregwar/Captcha），登录失败自动升级验证；全站 CSRF、一次性表单令牌防重复提交、接口限流与敏感操作留痕。</p>
    </article>
    <article class="feature-card" data-reveal style="--d:300ms">
      <div class="fc-ico ico-6"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h10"/><circle cx="18" cy="17" r="2.2"/></svg></div>
      <h3>云端 Worker 唤醒</h3>
      <p>对接 GitHub Actions：上传或确认任务时自动触发云端执行器，空闲时休眠、有任务秒级唤醒；也支持本机 / 自有服务器常驻 Worker。</p>
    </article>
  </div>
</section>

<!-- ===================== 导入流程 ===================== -->
<section class="section section-alt" id="flow">
  <div class="section-head" data-reveal>
    <span class="eyebrow">导入流程</span>
    <h2>四步完成，<span class="grad-text">全程可视</span></h2>
    <p>每一步都有明确的进度与提示，页面在任务进行中自动刷新状态，不需要守着电脑。</p>
  </div>
  <div class="flow">
    <div class="flow-step" data-reveal style="--d:0ms">
      <div class="fs-num">01</div>
      <div class="fs-body">
        <h3>上传建筑文件</h3>
        <p>在导入大厅选择文件，填写服务器标识与放置坐标，选择一台机器人后提交。</p>
        <div class="fs-tags"><span>拖拽上传</span><span>格式校验</span><span>大小限制</span></div>
      </div>
    </div>
    <div class="flow-step" data-reveal style="--d:80ms">
      <div class="fs-num">02</div>
      <div class="fs-body">
        <h3>自动解析 + 生成预览</h3>
        <p>Worker 执行 <code>jtsbuild count</code> 统计方块数，并生成顶视平面图与 2.5D 立体预览回传平台。</p>
        <div class="fs-tags"><span>方块数</span><span>尺寸</span><span>配色图例</span></div>
      </div>
    </div>
    <div class="flow-step" data-reveal style="--d:160ms">
      <div class="fs-num">03</div>
      <div class="fs-body">
        <h3>确认导入并扣积分</h3>
        <p>核对预览、计费明细、目标服务器与坐标；点击确认后才扣除积分并进入导入队列。</p>
        <div class="fs-tags"><span>费用明细</span><span>防重复提交</span><span>余额校验</span></div>
      </div>
    </div>
    <div class="flow-step" data-reveal style="--d:240ms">
      <div class="fs-num">04</div>
      <div class="fs-body">
        <h3>机器人进服完成导入</h3>
        <p>实时进度条与运行日志可查；失败或取消自动退还积分，完成后可继续导入下一个建筑。</p>
        <div class="fs-tags"><span>实时进度</span><span>失败退款</span><span>运行日志</span></div>
      </div>
    </div>
  </div>
</section>

<!-- ===================== 建筑预览演示 ===================== -->
<section class="section" id="preview">
  <div class="section-head" data-reveal>
    <span class="eyebrow">建筑预览</span>
    <h2>导入前，先<span class="grad-text">看一眼成品</span></h2>
    <p>下面是用平台同一套预览引擎渲染的演示建筑：切换「平面 / 2.5D」、旋转朝向、拖动高度层，感受一下。</p>
  </div>
  <div class="preview-showcase">
    <div class="preview-mount preview-mount-demo" data-preview data-json="#jts-demo-preview" data-height="440" data-demo="1" data-reveal>
      <div class="preview-skeleton"><span class="sk-shimmer" aria-hidden="true"></span><span class="sk-text">正在加载建筑预览演示…</span></div>
    </div>
    <aside class="preview-points" data-reveal style="--d:120ms">
      <h3>预览里能看到什么？</h3>
      <ul class="check-list">
        <li><b>顶视平面图</b>：按列取最高非空气方块着色，还原建筑俯视轮廓</li>
        <li><b>2.5D 柱状立体图</b>：按列高挤出立体柱，直观看出高低起伏与屋顶层次</li>
        <li><b>朝向旋转与高度层</b>：四个方向查看，拖动滑块可只看某一高度以下的部分</li>
        <li><b>方块图例与统计</b>：出现最多的方块配色与数量，主色调一眼可见</li>
        <li><b>自动适配大建筑</b>：预览网格最大边 96 格，超大建筑按比例聚合采样</li>
      </ul>
      <a class="btn btn-primary btn-glow" href="<?php echo h(page_url('register')); ?>">上传我的建筑试试 <span class="arrow">→</span></a>
    </aside>
  </div>
</section>

<!-- ===================== 计费标准 ===================== -->
<section class="section section-alt" id="pricing">
  <div class="section-head" data-reveal>
    <span class="eyebrow">计费标准</span>
    <h2>按方块数计费，<span class="grad-text">确认才扣</span></h2>
    <p>积分通过激活码兑换，每个激活码只能使用一次；导入失败或取消会自动退回积分。</p>
  </div>
  <div class="price-grid">
    <div class="price-card" data-reveal style="--d:0ms">
      <div class="pc-name">小建筑</div>
      <div class="pc-amount"><b><?php echo (int)$p['t1_points']; ?></b><span>积分 / 次</span></div>
      <div class="pc-cond">≤ <?php echo fmt_num($p['t1_max']); ?> 个方块</div>
      <ul>
        <li>适合小屋、装饰、红石装置</li>
        <li>示例：3,000 方块 → <?php echo calc_points(3000); ?> 积分</li>
        <li>示例：5,000 方块 → <?php echo calc_points(5000); ?> 积分</li>
      </ul>
    </div>
    <div class="price-card featured" data-reveal style="--d:80ms">
      <div class="pc-badge">最常用</div>
      <div class="pc-name">中型建筑</div>
      <div class="pc-amount"><b><?php echo (int)$p['t2_points']; ?></b><span>积分 / 次</span></div>
      <div class="pc-cond"><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 个方块</div>
      <ul>
        <li>适合庭院、别墅、小型景观</li>
        <li>示例：8,000 方块 → <?php echo calc_points(8000); ?> 积分</li>
        <li>示例：10,000 方块 → <?php echo calc_points(10000); ?> 积分</li>
      </ul>
    </div>
    <div class="price-card" data-reveal style="--d:160ms">
      <div class="pc-name">大型建筑</div>
      <div class="pc-amount"><b><?php echo (int)$p['t3_base']; ?></b><span>积分起</span></div>
      <div class="pc-cond">&gt; <?php echo fmt_num($p['t2_max']); ?> 个方块</div>
      <ul>
        <li>超出部分每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分（不足按一份计）</li>
        <li>示例：12,000 方块 → <?php echo calc_points(12000); ?> 积分</li>
        <li>示例：25,000 方块 → <?php echo calc_points(25000); ?> 积分</li>
      </ul>
    </div>
  </div>
  <p class="price-note" data-reveal>完整计费规则：<?php echo h(price_rule_text($p)); ?></p>
</section>

<!-- ===================== 常见问题 ===================== -->
<section class="section" id="faq">
  <div class="section-head" data-reveal>
    <span class="eyebrow">常见问题</span>
    <h2>你可能想了解</h2>
    <p>还有疑问？注册后可在「工单中心」提交工单，管理员会在后台回复。</p>
  </div>
  <div class="faq-list">
    <details class="faq-item" data-reveal open>
      <summary>支持哪些建筑文件格式？<span class="faq-ico"></span></summary>
      <div class="faq-body">支持 <?php echo h(implode(' / ', allowed_exts())); ?>。其中 <code>.mcworld</code> 的文件名需要保留区域标记（形如 <code>地图@[0,-64,0]~[133,-58,54].mcworld</code>），否则导入器无法确定裁剪范围。</div>
    </details>
    <details class="faq-item" data-reveal>
      <summary>联机大厅的房间号怎么填？<span class="faq-ico"></span></summary>
      <div class="faq-body">联机大厅房间号由网易分配，<b>长度不固定（3～10 位数字，常见 5～6 位），每次重新建房可能变化</b>；填写时在前面加 <code>@</code>，例如 <code>@12345</code> 或 <code>@123456</code>，提交时按当时游戏里显示的房间号填写即可。租赁服写 <code>#</code> 加 8 位服号，例如 <code>#10000000</code>。少于 3 位、超过 10 位或含非数字字符会在提交前被拦截并提示。</div>
    </details>
    <details class="faq-item" data-reveal>
      <summary>积分怎么获得？怎么扣费？<span class="faq-ico"></span></summary>
      <div class="faq-body">积分通过激活码兑换（积分中心 → 输入激活码），也可以由管理员在后台调整。上传文件并解析出方块数后，平台会展示本次所需积分；只有点击「确认导入」时才会扣除积分，导入失败或任务取消会自动退回。</div>
    </details>
    <details class="faq-item" data-reveal>
      <summary>建筑预览是什么时候生成的？<span class="faq-ico"></span></summary>
      <div class="faq-body">解析阶段由云端 Worker 调用 <code>jtsbuild count -json -preview 96</code> 生成，随解析结果一起回传并保存在平台。任务详情页会自动加载预览，支持平面图、2.5D 立体图、朝向旋转与高度层筛选。</div>
    </details>
    <details class="faq-item" data-reveal>
      <summary>为什么要邮箱验证？<span class="faq-ico"></span></summary>
      <div class="faq-body">为了防止批量注册和滥用，注册必须绑定邮箱并填写 6 位邮箱验证码；发送验证码前还需要完成图形人机验证。邮箱验证码 10 分钟内有效且只能使用一次。邮件服务由管理员在后台配置。</div>
    </details>
    <details class="faq-item" data-reveal>
      <summary>执行器离线时怎么办？<span class="faq-ico"></span></summary>
      <div class="faq-body">仍然可以正常上传与排队，页面会提示「执行器离线」。管理员开启 GitHub Actions 自动唤醒后，上传或确认任务会自动触发云端 Worker；执行器上线后队列中的任务会自动继续解析与导入。</div>
    </details>
  </div>
</section>

<!-- ===================== CTA ===================== -->
<section class="cta-band" data-reveal>
  <div class="cta-inner">
    <div>
      <h2>准备好把建筑放进服务器了吗？</h2>
      <p>注册只需一个邮箱，几分钟内就能完成第一次导入。</p>
    </div>
    <div class="cta-actions">
      <a class="btn btn-light btn-lg btn-glow" href="<?php echo h(page_url('register')); ?>">免费注册 <span class="arrow">→</span></a>
      <a class="btn btn-outline-light btn-lg" href="<?php echo h(page_url('login')); ?>">已有账号，登录</a>
    </div>
  </div>
</section>

<script type="application/json" id="jts-demo-preview"><?php echo $demoJson; ?></script>
<?php layout_footer(); ?>
