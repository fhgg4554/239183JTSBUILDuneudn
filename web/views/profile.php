<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '用户中心';
layout_header('用户中心', 'profile');
?>
<div class="grid-2">
  <div class="card">
    <h2>账号信息</h2>
    <table class="kv">
      <tr><th>用户名</th><td><b><?php echo h($u['username']); ?></b></td></tr>
      <tr><th>身份</th><td><?php echo $u['role'] === 'admin' ? '管理员' : '普通用户'; ?></td></tr>
      <tr><th>积分余额</th><td><b><?php echo fmt_num($u['points']); ?></b> 积分　<a href="<?php echo h(page_url('redeem')); ?>">去兑换 →</a></td></tr>
      <tr><th>注册时间</th><td><?php echo fmt_time($u['created_at']); ?></td></tr>
      <tr><th>上次登录</th><td><?php echo fmt_time($u['last_login']); ?></td></tr>
    </table>
    <h3>邮箱（选填）</h3>
    <form method="post" action="index.php?p=profile" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="profile_email">
      <div class="form-row">
        <label class="field">
          <span>邮箱地址</span>
          <input type="email" name="email" value="<?php echo h($u['email']); ?>" placeholder="you@example.com">
        </label>
        <label class="field field-btn">
          <span>&nbsp;</span>
          <button class="btn btn-primary" type="submit">保存邮箱</button>
        </label>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>修改密码</h2>
    <form method="post" action="index.php?p=profile" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="profile_password">
      <label class="field">
        <span>原密码</span>
        <input type="password" name="old_password" required autocomplete="current-password">
      </label>
      <label class="field">
        <span>新密码</span>
        <input type="password" name="new_password" required autocomplete="new-password" placeholder="至少 6 位">
      </label>
      <label class="field">
        <span>确认新密码</span>
        <input type="password" name="new_password2" required autocomplete="new-password">
      </label>
      <button class="btn btn-primary" type="submit">修改密码</button>
    </form>
    <?php if ($u['role'] === 'admin' && $u['username'] === 'admin') { ?>
      <div class="flash flash-warn" style="margin-top:16px;">当前仍是默认管理员账号，请尽快修改密码。</div>
    <?php } ?>
  </div>
</div>

<div class="card">
  <h2>常用入口</h2>
  <div class="quick-links">
    <a class="quick" href="<?php echo h(page_url('lobby')); ?>"><b>导入大厅</b><span>上传建筑文件并提交导入</span></a>
    <a class="quick" href="<?php echo h(page_url('tasks')); ?>"><b>我的导入</b><span>查看任务进度与结果</span></a>
    <a class="quick" href="<?php echo h(page_url('redeem')); ?>"><b>积分中心</b><span>兑换激活码、查看流水</span></a>
    <a class="quick" href="<?php echo h(page_url('tickets')); ?>"><b>工单中心</b><span>遇到问题提交工单</span></a>
  </div>
</div>
<?php layout_footer(); ?>
