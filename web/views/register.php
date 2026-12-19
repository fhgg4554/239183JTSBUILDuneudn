<?php
/**
 * JTS Build Web —— 注册页（强制邮箱验证码 + 图形人机验证）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$bonus = (int)setting('register_points', 0);
$mailOn = (int)setting('mail_enabled', 1) === 1;
$mailReady = mail_configured();
$capOn = jts_captcha_required();
$capAvail = jts_captcha_available();
$old = isset($_SESSION['reg_old']) && is_array($_SESSION['reg_old']) ? $_SESSION['reg_old'] : array();
unset($_SESSION['reg_old']);
$oldName = isset($old['username']) ? (string)$old['username'] : '';
$oldEmail = isset($old['email']) ? (string)$old['email'] : '';
$sentTo = isset($_SESSION['reg_email_sent']['email']) ? (string)$_SESSION['reg_email_sent']['email'] : '';
$mailState = email_code_state($oldEmail !== '' ? $oldEmail : $sentTo);
$sentEmail = $mailState['sent'] ? ($oldEmail !== '' ? $oldEmail : $sentTo) : '';
$pageTitle = '注册';
layout_header('注册', 'register');
?>
<div class="auth-wrap">
  <div class="card auth-card anim-up">
    <div class="auth-head">
      <span class="eyebrow">加入 JTS Build</span>
      <h1>注册账号</h1>
      <p class="muted">注册必须绑定邮箱并完成邮箱验证码校验<?php echo $bonus > 0 ? '，新用户赠送 <b>' . $bonus . ' 积分</b>' : ''; ?>。验证通过后即可在导入大厅上传建筑并查看预览。</p>
    </div>

    <ol class="reg-steps" aria-label="注册步骤">
      <li class="active"><i>1</i>填写邮箱并获取验证码</li>
      <li><i>2</i>输入邮箱验证码</li>
      <li><i>3</i>设置用户名与密码</li>
    </ol>

    <?php if ($mailOn && !$mailReady) { ?>
      <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">管理员尚未配置邮件服务（SMTP），暂时无法发送邮箱验证码。请联系站长在后台「系统设置 → 邮件服务」完成配置。</span></div>
    <?php } ?>
    <?php if ($capOn && !$capAvail) { ?>
      <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">服务器缺少 GD 扩展，图形验证码不可用，请联系管理员开启。</span></div>
    <?php } ?>

    <form method="post" action="<?php echo h(page_url('register')); ?>" class="form" id="register-form" data-single-submit autocomplete="on">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="register">

      <label class="field">
        <span>用户名 <em class="req">*</em></span>
        <input type="text" name="username" value="<?php echo h($oldName); ?>" required autofocus autocomplete="username" minlength="2" maxlength="20" placeholder="2~20 位：中文、字母、数字、下划线">
      </label>

      <label class="field">
        <span>邮箱地址 <em class="req">*</em> <small class="muted">（用于接收验证码，注册后不可修改）</small></span>
        <input type="email" name="email" value="<?php echo h($oldEmail !== '' ? $oldEmail : $sentEmail); ?>" required autocomplete="email" maxlength="120" placeholder="you@example.com">
      </label>

      <?php if ($capOn) { ?>
      <div class="field">
        <span>图形验证码 <em class="req">*</em> <small class="muted">（发送邮箱验证码前填写）</small></span>
        <div class="captcha-row">
          <input type="text" name="captcha" maxlength="5" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="输入图中字符（不区分大小写）">
          <?php if ($capAvail) { ?>
          <button type="button" class="captcha-box" data-captcha-refresh data-scope="register" title="看不清？点击换一张">
            <img src="captcha.php?scope=register&amp;r=<?php echo h(bin2hex(random_bytes(4))); ?>" alt="图形验证码" width="150" height="48" data-captcha-img>
          </button>
          <?php } ?>
        </div>
        <small class="hint">点击图片可换一张；验证码 5 分钟内有效。</small>
      </div>
      <?php } ?>

      <div class="field">
        <span>邮箱验证码 <em class="req">*</em> <small class="muted">（6 位数字）</small></span>
        <div class="code-row">
          <input type="text" name="email_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="输入邮件中的 6 位验证码">
          <?php if ($mailOn) { ?>
          <button type="submit" name="act" value="send_email_code" formnovalidate class="btn btn-soft code-send" data-send-code data-left="<?php echo (int)$mailState['left']; ?>" data-label="发送验证码"><?php echo $mailState['left'] > 0 ? '重新发送 (' . (int)$mailState['left'] . 's)' : '发送验证码'; ?></button>
          <?php } ?>
        </div>
        <?php if ($sentEmail !== '') { ?>
        <div class="mail-sent" data-email-state>
          <span class="ms-ok">✓</span>验证码已发送至 <b><?php echo h($sentEmail); ?></b>，有效期剩余 <b data-exp="<?php echo (int)$mailState['exp_left']; ?>"><?php echo max(1, (int)ceil($mailState['exp_left'] / 60)); ?> 分钟</b>。没收到请检查垃圾邮件，或稍后重新发送。
        </div>
        <?php } else { ?>
        <small class="hint">先填写邮箱与图形验证码，点击「发送验证码」；验证码 10 分钟内有效，仅可使用一次。</small>
        <?php } ?>
      </div>

      <div class="form-row">
        <label class="field">
          <span>密码 <em class="req">*</em></span>
          <span class="pass-wrap">
            <input type="password" name="password" required autocomplete="new-password" minlength="8" maxlength="64" placeholder="8~64 位，含字母和数字" data-pass-input>
            <button type="button" class="pass-eye" data-toggle-pass aria-label="显示或隐藏密码">显示</button>
          </span>
        </label>
        <label class="field">
          <span>确认密码 <em class="req">*</em></span>
          <span class="pass-wrap">
            <input type="password" name="password2" required autocomplete="new-password" minlength="8" maxlength="64" placeholder="再输入一遍密码" data-pass-input>
            <button type="button" class="pass-eye" data-toggle-pass aria-label="显示或隐藏密码">显示</button>
          </span>
        </label>
      </div>

      <button class="btn btn-primary btn-block btn-lg btn-glow" type="submit">完成注册并登录 <span class="arrow">→</span></button>
      <p class="form-tip">点击注册即表示同意平台仅将邮箱用于账号验证与必要的安全通知。提交按钮带一次性表单令牌，重复点击不会重复提交。</p>
    </form>
    <p class="auth-foot">已有账号？<a href="<?php echo h(page_url('login')); ?>">去登录</a> <span class="dot-sep">·</span> <a href="<?php echo h(page_url('landing')); ?>">返回官网首页</a></p>
  </div>

  <aside class="auth-side anim-up" style="--d:100ms">
    <div class="auth-side-card">
      <span class="eyebrow light">为什么需要邮箱验证？</span>
      <h2>更安全的账号体系</h2>
      <ul class="check-list light-list">
        <li><b>邮箱验证码</b>：6 位数字验证码发送到你的邮箱，10 分钟内有效且只能使用一次，连续输错 5 次自动作废。</li>
        <li><b>图形人机验证</b>：由 Gregwar/Captcha 生成，发送验证码前必须正确输入，有效拦截批量注册脚本。</li>
        <li><b>防重复提交</b>：表单带一次性令牌，重复点击或重放请求会被直接拦截。</li>
        <li><b>登录保护</b>：连续登录失败会自动要求图形验证码，失败次数过多将临时锁定。</li>
        <li><b>注册赠送</b>：<?php echo $bonus > 0 ? '新账号立即到账 ' . $bonus . ' 积分，可直接体验导入。' : '注册后可通过激活码兑换积分。'; ?></li>
      </ul>
      <div class="auth-side-foot">遇到问题？注册后可在「工单中心」提交工单。</div>
    </div>
  </aside>
</div>
<?php layout_footer(); ?>
