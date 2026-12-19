<?php
/**
 * JTS Build Web —— 用户中心（账号信息 + 修改密码）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$pageTitle = '用户中心';
layout_header('用户中心', 'profile');
$emailVerified = !empty($u['email_verified']);
?>
<div class="page-head anim-up">
  <div>
    <span class="eyebrow">账号</span>
    <h1>用户中心</h1>
    <p class="muted">查看账号资料、邮箱验证状态，并修改登录密码。</p>
  </div>
</div>

<div class="grid-2">
  <div class="card anim-up" data-reveal>
    <div class="card-head"><h2>账号信息</h2><span class="badge badge-<?php echo $u['role'] === 'admin' ? 'green' : 'gray'; ?>"><?php echo $u['role'] === 'admin' ? '管理员' : '普通用户'; ?></span></div>
    <table class="kv">
      <tr><th>用户名</th><td><b><?php echo h($u['username']); ?></b></td></tr>
      <tr><th>绑定邮箱</th><td>
        <?php if (!empty($u['email'])) { ?><b><?php echo h($u['email']); ?></b> <?php echo $emailVerified ? '<span class="badge badge-green">已验证</span>' : '<span class="badge badge-amber">未验证</span>'; ?>
        <?php } else { ?><span class="muted">未绑定（历史账号）</span><?php } ?>
      </td></tr>
      <tr><th>积分余额</th><td><b class="big-num"><?php echo fmt_num($u['points']); ?></b> 积分　<a class="link-arrow" href="<?php echo h(page_url('redeem')); ?>">去兑换 →</a></td></tr>
      <tr><th>注册时间</th><td><?php echo fmt_time(isset($u['created_at']) ? $u['created_at'] : 0); ?></td></tr>
      <tr><th>上次登录</th><td><?php echo fmt_time($u['last_login']); ?></td></tr>
    </table>
    <p class="muted small">邮箱在注册时通过验证码校验后绑定，作为账号归属凭证，不支持自行修改；如需变更请联系管理员。</p>

    <h3 class="mt-24">常用入口</h3>
    <div class="quick-links">
      <a class="quick" href="<?php echo h(page_url('lobby')); ?>"><b>导入大厅</b><span>上传建筑文件并提交导入</span></a>
      <a class="quick" href="<?php echo h(page_url('tasks')); ?>"><b>我的导入</b><span>查看任务进度与结果</span></a>
      <a class="quick" href="<?php echo h(page_url('redeem')); ?>"><b>积分中心</b><span>兑换激活码、查看流水</span></a>
      <a class="quick" href="<?php echo h(page_url('tickets')); ?>"><b>工单中心</b><span>遇到问题提交工单</span></a>
    </div>
  </div>

  <div class="card anim-up" style="--d:80ms" data-reveal>
    <div class="card-head"><h2>修改密码</h2><span class="muted small">修改后请使用新密码重新登录</span></div>
    <form method="post" action="<?php echo h(page_url('profile')); ?>" class="form" data-single-submit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="profile_password">
      <label class="field">
        <span>原密码 <em class="req">*</em></span>
        <span class="pass-wrap">
          <input type="password" name="old_password" required autocomplete="current-password" maxlength="72" data-pass-input>
          <button type="button" class="pass-eye" data-toggle-pass aria-label="显示或隐藏密码">显示</button>
        </span>
      </label>
      <label class="field">
        <span>新密码 <em class="req">*</em></span>
        <input type="password" name="new_password" required autocomplete="new-password" minlength="8" maxlength="64" placeholder="8~64 位，需同时包含字母和数字">
      </label>
      <label class="field">
        <span>确认新密码 <em class="req">*</em></span>
        <input type="password" name="new_password2" required autocomplete="new-password" minlength="8" maxlength="64" placeholder="再输入一遍新密码">
      </label>
      <button class="btn btn-primary" type="submit">保存新密码</button>
    </form>
    <?php if ($u['role'] === 'admin' && $u['username'] === 'admin') { ?>
      <div class="flash flash-warn inline-flash mt-16"><span class="flash-ico">!</span><span class="flash-msg">当前仍是默认管理员账号 admin，请尽快修改密码（建议同时修改后台入口凭据）。</span></div>
    <?php } ?>
  </div>
</div>
<?php layout_footer(); ?>
