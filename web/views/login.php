<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$pageTitle = '登录';
layout_header('登录', 'login');
$p = price_config();
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <h1>登录 <?php echo h(setting('site_name', 'JTS Build')); ?></h1>
    <p class="muted">网易我的世界建筑导入云平台 · 上传建筑文件、解析方块数、选择机器人自动导入租赁服或联机大厅。</p>
    <form method="post" action="index.php?p=login" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="login">
      <label class="field">
        <span>用户名</span>
        <input type="text" name="username" required autofocus autocomplete="username" placeholder="用户名">
      </label>
      <label class="field">
        <span>密码</span>
        <input type="password" name="password" required autocomplete="current-password" placeholder="密码">
      </label>
      <button class="btn btn-primary btn-block" type="submit">登录</button>
    </form>
    <p class="auth-foot">还没有账号？<a href="<?php echo h(page_url('register')); ?>">立即注册</a></p>
  </div>
  <div class="card auth-side">
    <h2>怎么收费？</h2>
    <p>按上传文件解析出的<b>方块数</b>扣除积分：</p>
    <ul class="price-list">
      <li><b>≤ <?php echo fmt_num($p['t1_max']); ?> 方块</b><span><?php echo (int)$p['t1_points']; ?> 积分 / 次</span></li>
      <li><b><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t2_points']; ?> 积分 / 次</span></li>
      <li><b>&gt; <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t3_base']; ?> 积分起，其后每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分</span></li>
    </ul>
    <h2>导入流程</h2>
    <ol class="steps">
      <li>上传建筑文件（.bdx / .schematic / .schem / .mcworld 等）</li>
      <li>平台解析方块数并显示本次所需积分</li>
      <li>选择机器人、确认服务器与坐标，扣除积分</li>
      <li>机器人自动进服完成导入，进度与结果实时可见</li>
    </ol>
  </div>
</div>
<?php layout_footer(); ?>
