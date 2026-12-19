<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$pageTitle = '注册';
layout_header('注册', 'register');
$bonus = (int)setting('register_points', 0);
?>
<div class="auth-wrap single">
  <div class="card auth-card">
    <h1>注册账号</h1>
    <p class="muted">注册后即可在导入大厅上传建筑文件并使用机器人导入<?php echo $bonus > 0 ? '，新用户赠送 ' . $bonus . ' 积分' : ''; ?>。</p>
    <form method="post" action="index.php?p=register" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="register">
      <label class="field">
        <span>用户名</span>
        <input type="text" name="username" required autofocus autocomplete="username" placeholder="2~20 位中文、字母、数字或下划线">
      </label>
      <label class="field">
        <span>邮箱（选填，找回密码用）</span>
        <input type="email" name="email" autocomplete="email" placeholder="you@example.com">
      </label>
      <label class="field">
        <span>密码</span>
        <input type="password" name="password" required autocomplete="new-password" placeholder="至少 6 位">
      </label>
      <label class="field">
        <span>确认密码</span>
        <input type="password" name="password2" required autocomplete="new-password" placeholder="再输一遍">
      </label>
      <button class="btn btn-primary btn-block" type="submit">注册并登录</button>
    </form>
    <p class="auth-foot">已有账号？<a href="<?php echo h(page_url('login')); ?>">去登录</a></p>
  </div>
</div>
<?php layout_footer(); ?>
