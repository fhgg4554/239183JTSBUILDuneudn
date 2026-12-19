<?php
/**
 * JTS Build Web —— 登录页
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$p = price_config();
$oldName = isset($_SESSION['login_old']) ? (string)$_SESSION['login_old'] : '';
$needCaptcha = $oldName !== '' && login_need_captcha($oldName);
$capOn = jts_captcha_required();
$capAvail = jts_captcha_available();
$pageTitle = '登录';
layout_header('登录', 'login');
?>
<div class="auth-wrap">
  <div class="card auth-card anim-up">
    <div class="auth-head">
      <span class="eyebrow">欢迎回来</span>
      <h1>登录 <?php echo h(setting('site_name', 'JTS Build')); ?></h1>
      <p class="muted">网易我的世界建筑导入云平台：上传建筑文件、解析方块数并查看预览，选择机器人自动导入租赁服或联机大厅。</p>
    </div>
    <?php if ($capOn && !$capAvail && $needCaptcha) { ?>
      <div class="flash flash-err inline-flash"><span class="flash-ico">×</span><span class="flash-msg">当前登录需要图形验证码，但服务器缺少 GD 扩展，请联系管理员。</span></div>
    <?php } ?>
    <form method="post" action="<?php echo h(page_url('login')); ?>" class="form" data-single-submit autocomplete="on">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="login">
      <label class="field">
        <span>用户名</span>
        <input type="text" name="username" value="<?php echo h($oldName); ?>" required autofocus autocomplete="username" maxlength="40" placeholder="输入用户名">
      </label>
      <label class="field">
        <span>密码</span>
        <span class="pass-wrap">
          <input type="password" name="password" required autocomplete="current-password" maxlength="72" placeholder="输入密码" data-pass-input>
          <button type="button" class="pass-eye" data-toggle-pass aria-label="显示或隐藏密码">显示</button>
        </span>
      </label>
      <?php if ($needCaptcha) { ?>
      <div class="field">
        <span>图形验证码 <small class="muted">（登录失败次数较多，需完成人机验证）</small></span>
        <div class="captcha-row">
          <input type="text" name="captcha" required maxlength="5" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="输入图中字符">
          <?php if ($capAvail) { ?>
          <button type="button" class="captcha-box" data-captcha-refresh data-scope="login" title="点击换一张">
            <img src="captcha.php?scope=login&amp;r=<?php echo h(bin2hex(random_bytes(4))); ?>" alt="图形验证码" width="150" height="48" data-captcha-img>
          </button>
          <?php } ?>
        </div>
      </div>
      <?php } ?>
      <button class="btn btn-primary btn-block btn-lg btn-glow" type="submit">登录 <span class="arrow">→</span></button>
    </form>
    <p class="auth-foot">还没有账号？<a href="<?php echo h(page_url('register')); ?>">立即注册</a> <span class="dot-sep">·</span> <a href="<?php echo h(page_url('landing')); ?>">返回官网首页</a></p>
  </div>

  <aside class="auth-side anim-up" style="--d:100ms">
    <div class="auth-side-card">
      <span class="eyebrow light">怎么收费？</span>
      <h2>按方块数阶梯计费</h2>
      <ul class="price-list">
        <li><b>≤ <?php echo fmt_num($p['t1_max']); ?> 方块</b><span><?php echo (int)$p['t1_points']; ?> 积分 / 次</span></li>
        <li><b><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t2_points']; ?> 积分 / 次</span></li>
        <li><b>&gt; <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t3_base']; ?> 积分起，其后每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分</span></li>
      </ul>
      <h3>导入流程</h3>
      <ol class="steps">
        <li>上传建筑文件（.bdx / .schematic / .schem / .mcworld 等）</li>
        <li>平台解析方块数并生成建筑预览</li>
        <li>选择机器人与目标服务器，确认后扣除积分</li>
        <li>机器人自动进服完成导入，失败自动退款</li>
      </ol>
      <div class="auth-side-foot">联机大厅房间号为 <b>3～10 位数字</b>（如 <code>@12345</code>、<code>@123456</code>），租赁服为 <code>#</code> + 8 位服号。</div>
    </div>
  </aside>
</div>
<?php layout_footer(); ?>
