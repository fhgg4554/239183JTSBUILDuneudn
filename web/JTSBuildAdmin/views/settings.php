<?php
/**
 * JTS Build Admin —— 系统设置（站点计费 / 注册安全 / 邮件服务 / Worker / GitHub Actions）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('系统设置', 'admin_settings');

$p = price_config();
$mailOn = (int)setting('mail_enabled', 1) === 1;
$capOn = jts_captcha_required();
$mailReady = mail_configured();
$hasPass = trim((string)setting('smtp_pass', '')) !== '';
$hasGhTok = trim((string)setting('gh_token', '')) !== '';
$on = worker_online();
$lastSeen = workers_last_seen();
$ghLast = gh_dispatch_last();
$key = (string)setting('worker_key', '');
?>
<div class="admin-page-head">
  <div>
    <h1>系统设置</h1>
    <p class="muted">站点信息与计费规则、注册与登录安全、邮箱验证码 SMTP 邮件服务、Worker Key 与云端唤醒配置。</p>
  </div>
  <div class="admin-anchors">
    <a href="#site">站点与计费</a>
    <a href="#security">注册与安全</a>
    <a href="#mail">邮件服务</a>
    <a href="#worker">Worker</a>
    <a href="#gh">GitHub 唤醒</a>
  </div>
</div>

<!-- ========== 站点与计费 ========== -->
<div class="card settings-card" id="site" data-reveal>
  <div class="card-head">
    <h2>站点信息与计费规则</h2>
    <span class="muted small">保存后立即生效</span>
  </div>
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_settings_save">
    <div class="form-row">
      <label class="field">
        <span>站点名称</span>
        <input type="text" name="site_name" maxlength="40" value="<?php echo h(setting('site_name', 'JTS Build')); ?>">
      </label>
      <label class="field">
        <span>站点副标题</span>
        <input type="text" name="site_sub" maxlength="80" value="<?php echo h(setting('site_sub', '')); ?>">
      </label>
    </div>
    <label class="field">
      <span>官网域名（对外规范地址，用于 canonical / OG / 分享链接，不带末尾斜杠）</span>
      <input type="url" name="site_url" maxlength="120" value="<?php echo h(setting('site_url', JTS_DEFAULT_SITE_URL)); ?>" placeholder="https://build.bilibil.eu.cc">
    </label>
    <label class="field">
      <span>全站公告（留空不显示，显示在用户首页顶部）</span>
      <textarea name="announcement" rows="2" maxlength="500" placeholder="例如：本周六凌晨 2:00-3:00 服务器维护"><?php echo h(setting('announcement', '')); ?></textarea>
    </label>

    <h3 class="settings-sub">计费标准（积分）</h3>
    <div class="form-row form-row-4">
      <label class="field"><span>第一档上限（方块）</span><input type="number" name="t1_max" min="0" value="<?php echo (int)$p['t1_max']; ?>"></label>
      <label class="field"><span>第一档积分</span><input type="number" name="t1_points" min="0" value="<?php echo (int)$p['t1_points']; ?>"></label>
      <label class="field"><span>第二档上限（方块）</span><input type="number" name="t2_max" min="0" value="<?php echo (int)$p['t2_max']; ?>"></label>
      <label class="field"><span>第二档积分</span><input type="number" name="t2_points" min="0" value="<?php echo (int)$p['t2_points']; ?>"></label>
    </div>
    <div class="form-row form-row-4">
      <label class="field"><span>第三档起步积分</span><input type="number" name="t3_base" min="0" value="<?php echo (int)$p['t3_base']; ?>"></label>
      <label class="field"><span>每份方块数</span><input type="number" name="step_blocks" min="1" value="<?php echo (int)$p['step_blocks']; ?>"></label>
      <label class="field"><span>每份加收积分</span><input type="number" name="step_points" min="0" value="<?php echo (int)$p['step_points']; ?>"></label>
      <label class="field"><span>注册赠送积分</span><input type="number" name="register_points" min="0" max="100000" value="<?php echo (int)setting('register_points', 0); ?>"></label>
    </div>
    <div class="note-box">
      <b>当前计费规则：</b><?php echo h(price_rule_text($p)); ?> 例：8,000 方块 → <?php echo calc_points(8000); ?> 积分；12,000 方块 → <?php echo calc_points(12000); ?> 积分。
    </div>

    <h3 class="settings-sub">上传与执行器</h3>
    <div class="form-row form-row-3">
      <label class="field">
        <span>单文件最大（MB）</span>
        <input type="number" name="max_upload_mb" min="1" max="2048" value="<?php echo (int)setting('max_upload_mb', 200); ?>">
      </label>
      <label class="field">
        <span>执行器在线判定（秒，≥ 最近心跳间隔）</span>
        <input type="number" name="worker_online_seconds" min="10" max="3600" value="<?php echo (int)setting('worker_online_seconds', 45); ?>">
      </label>
      <label class="field">
        <span>允许上传的扩展名（逗号分隔）</span>
        <input type="text" name="allowed_ext" maxlength="200" value="<?php echo h(setting('allowed_ext', '')); ?>">
      </label>
    </div>
    <p class="muted small">实际可上传大小还受服务器 php.ini 的 <code>upload_max_filesize</code>（当前 <?php echo h((string)ini_get('upload_max_filesize')); ?>）与 <code>post_max_size</code>（当前 <?php echo h((string)ini_get('post_max_size')); ?>）限制。</p>
    <button class="btn btn-primary" type="submit">保存站点与计费设置</button>
  </form>
</div>

<!-- ========== 注册与安全 ========== -->
<div class="card settings-card" id="security" data-reveal>
  <div class="card-head">
    <h2>注册与安全</h2>
    <span class="muted small">邮箱验证注册 · 图形人机验证（Gregwar/Captcha）· 登录保护</span>
  </div>
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_security_save">
    <div class="toggle-grid">
      <label class="toggle-card<?php echo $mailOn ? ' on' : ''; ?>">
        <input type="checkbox" name="mail_enabled" value="1" <?php echo $mailOn ? 'checked' : ''; ?>>
        <span class="toggle-ui"></span>
        <span class="toggle-text">
          <b>强制邮箱验证码注册</b>
          <small>开启后：注册必须填写邮箱并输入 6 位邮箱验证码（依赖下方 SMTP 邮件服务）；关闭后仅需图形验证码。</small>
        </span>
      </label>
      <label class="toggle-card<?php echo $capOn ? ' on' : ''; ?>">
        <input type="checkbox" name="captcha_enabled" value="1" <?php echo $capOn ? 'checked' : ''; ?>>
        <span class="toggle-ui"></span>
        <span class="toggle-text">
          <b>图形人机验证（Gregwar/Captcha）</b>
          <small>发送邮箱验证码前需要完成图形验证码；连续登录失败达到阈值后登录也需要图形验证码。服务器 GD 扩展：<?php echo jts_captcha_available() ? '可用' : '不可用'; ?>。</small>
        </span>
      </label>
    </div>
    <div class="form-row form-row-4">
      <label class="field">
        <span>验证码有效期（秒，120~3600）</span>
        <input type="number" name="mail_code_ttl" min="120" max="3600" value="<?php echo (int)setting('mail_code_ttl', 600); ?>">
      </label>
      <label class="field">
        <span>同一邮箱重发间隔（秒，10~600）</span>
        <input type="number" name="mail_code_cooldown" min="10" max="600" value="<?php echo (int)setting('mail_code_cooldown', 60); ?>">
      </label>
      <label class="field">
        <span>登录失败锁定阈值（15 分钟内，3~50）</span>
        <input type="number" name="login_max_fails" min="3" max="50" value="<?php echo (int)setting('login_max_fails', 10); ?>">
      </label>
      <label class="field">
        <span>失败几次后登录需图形验证码（1~20）</span>
        <input type="number" name="login_captcha_after" min="1" max="20" value="<?php echo (int)setting('login_captcha_after', 3); ?>">
      </label>
    </div>
    <p class="muted small">安全机制始终生效（不可关闭）：全站 CSRF 校验、每个表单的一次性令牌（防重复提交 / 重放）、登录失败限流、注册与上传接口限流、会话指纹绑定与 2 小时空闲超时、一次性邮箱验证码（错 5 次作废）。</p>
    <button class="btn btn-primary" type="submit">保存注册与安全设置</button>
  </form>
</div>

<!-- ========== 邮件服务 ========== -->
<div class="card settings-card" id="mail" data-reveal>
  <div class="card-head">
    <h2>邮件服务（SMTP · PHPMailer）</h2>
    <span class="badge badge-<?php echo $mailReady ? 'green' : 'amber'; ?>"><?php echo $mailReady ? '已配置，可发送验证码' : '未配置 / 配置不完整'; ?></span>
  </div>
  <?php if (private_smtp_active()) { ?>
  <div class="note-box"><b>已接入私有配置：</b>检测到 <code>data/smtp.json</code>，SMTP 实际使用该文件中的配置（优先级高于下方表单）；授权码不会显示在本页面，也不会写入 <code>data/settings.json</code>。下方表单修改仅在删除该文件后生效。</div>
  <?php } ?>
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_mail_save">
    <div class="form-row form-row-4">
      <label class="field field-span2">
        <span>SMTP 服务器主机 <em class="req">*</em></span>
        <input type="text" name="smtp_host" maxlength="120" value="<?php echo h(setting('smtp_host', '')); ?>" placeholder="例如 smtp.qq.com / smtp.163.com">
      </label>
      <label class="field">
        <span>端口</span>
        <input type="number" name="smtp_port" min="1" max="65535" value="<?php echo (int)setting('smtp_port', 465); ?>">
      </label>
      <label class="field">
        <span>加密方式</span>
        <select name="smtp_secure">
          <option value="ssl"<?php echo setting('smtp_secure', 'ssl') === 'ssl' ? ' selected' : ''; ?>>SSL（通常 465）</option>
          <option value="tls"<?php echo setting('smtp_secure', 'ssl') === 'tls' ? ' selected' : ''; ?>>STARTTLS（通常 587）</option>
          <option value="none"<?php echo setting('smtp_secure', 'ssl') === 'none' ? ' selected' : ''; ?>>不加密（通常 25）</option>
        </select>
      </label>
    </div>
    <div class="form-row form-row-4">
      <label class="field field-span2">
        <span>SMTP 账号（通常与发件邮箱相同）</span>
        <input type="text" name="smtp_user" maxlength="120" autocomplete="off" value="<?php echo h(setting('smtp_user', '')); ?>" placeholder="you@example.com">
      </label>
      <label class="field">
        <span>SMTP 授权码 / 密码 <?php echo $hasPass ? '<small class="muted">（留空保持不变）</small>' : ''; ?></span>
        <input type="password" name="smtp_pass" maxlength="200" autocomplete="new-password" value="" placeholder="<?php echo $hasPass ? '已设置，留空则不变' : '邮箱 SMTP 授权码'; ?>">
      </label>
      <label class="field">
        <span>连接超时（秒，3~60）</span>
        <input type="number" name="smtp_timeout" min="3" max="60" value="<?php echo (int)setting('smtp_timeout', 12); ?>">
      </label>
    </div>
    <div class="form-row form-row-4">
      <label class="field field-span2">
        <span>发件邮箱地址 <em class="req">*</em></span>
        <input type="email" name="smtp_from" maxlength="120" value="<?php echo h(setting('smtp_from', '')); ?>" placeholder="建议与 SMTP 账号一致，例如 you@qq.com">
      </label>
      <label class="field field-span2">
        <span>发件人显示名称</span>
        <input type="text" name="smtp_from_name" maxlength="60" value="<?php echo h(setting('smtp_from_name', '')); ?>" placeholder="留空使用站点名称">
      </label>
    </div>
    <label class="check-row"><input type="checkbox" name="smtp_pass_clear" value="1"> 清除已保存的 SMTP 授权码</label>
    <div class="note-box">
      <b>常用配置：</b>QQ 邮箱：<code>smtp.qq.com</code> / 端口 <code>465</code> / <code>SSL</code>，密码填 QQ 邮箱「授权码」；163 邮箱：<code>smtp.163.com</code> / <code>465</code> / <code>SSL</code>。发件邮箱必须与 SMTP 账号一致，否则服务商会拒发。服务器 OpenSSL：<?php echo extension_loaded('openssl') ? '可用' : '不可用'; ?>。
    </div>
    <button class="btn btn-primary" type="submit">保存邮件服务配置</button>
  </form>

  <hr class="sep">
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="admin-inline-form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_mail_test">
    <label class="mini-field"><span>发送测试邮件到</span><input type="email" name="test_to" class="w-260" value="<?php echo h((string)(current_user()['email'] !== '' ? current_user()['email'] : '')); ?>" placeholder="留空则发到当前管理员邮箱"></label>
    <button class="btn btn-soft" type="submit">发送测试邮件</button>
    <span class="muted small">测试邮件会使用当前已保存的 SMTP 配置实际发信（每 10 分钟最多 5 次）。</span>
  </form>
</div>

<!-- ========== Worker ========== -->
<div class="card settings-card" id="worker" data-reveal>
  <div class="card-head">
    <h2>Worker 执行器</h2>
    <span class="status-pill <?php echo $on ? 'on' : 'off'; ?>"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span><?php echo $on ? '在线' : '离线'; ?><?php echo $lastSeen > 0 ? ' · 最近心跳 ' . fmt_time($lastSeen, 'm-d H:i:s') : ''; ?></span>
  </div>
  <label class="field">
    <span>Worker Key（启动 Worker 时的 <code>-key</code> 参数 / GitHub Secret <code>JTS_WORKER_KEY</code>）</span>
    <div class="code-row">
      <input type="text" id="worker-key-input" readonly value="<?php echo h($key); ?>" class="mono" autocomplete="off">
      <button type="button" class="btn btn-soft" data-copy-target="#worker-key-input">复制</button>
    </div>
  </label>
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="inline-form mt-16" data-confirm="确定重置 Worker Key 吗？重置后旧 Key 立即失效，需要同步更新本机 Worker 与 GitHub Secret。" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_worker_key_reset">
    <button class="btn btn-danger" type="submit">重置 Worker Key</button>
    <span class="muted small">本机 Worker：<code>jtsworker.exe -api 站点地址 -key WorkerKey -jts jtsbuild.exe</code>；云端 Worker 通过 GitHub Actions 运行，见下方唤醒设置。</span>
  </form>
</div>

<!-- ========== GitHub Actions ========== -->
<div class="card settings-card" id="gh" data-reveal>
  <div class="card-head">
    <h2>GitHub Actions 自动唤醒（云端 Worker）</h2>
    <span class="badge badge-<?php echo (int)setting('gh_dispatch', 0) === 1 ? 'green' : 'gray'; ?>"><?php echo (int)setting('gh_dispatch', 0) === 1 ? '已启用' : '未启用'; ?></span>
  </div>
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_github_save">
    <label class="toggle-card<?php echo (int)setting('gh_dispatch', 0) === 1 ? ' on' : ''; ?>">
      <input type="checkbox" name="gh_dispatch" value="1" <?php echo (int)setting('gh_dispatch', 0) === 1 ? 'checked' : ''; ?>>
      <span class="toggle-ui"></span>
      <span class="toggle-text">
        <b>启用 GitHub Actions 自动唤醒</b>
        <small>用户上传文件、确认导入或管理员重新排队时，平台调用 GitHub API 触发 <code>workflow_dispatch</code> 唤醒云端 Worker；空闲后 Worker 自动退出。</small>
      </span>
    </label>
    <div class="form-row form-row-4">
      <label class="field field-span2">
        <span>仓库（用户名/仓库名）</span>
        <input type="text" name="gh_repo" maxlength="120" value="<?php echo h(setting('gh_repo', '')); ?>" placeholder="例如 fhgg4554/239183JTSBUILDuneudn">
      </label>
      <label class="field">
        <span>工作流文件</span>
        <input type="text" name="gh_workflow" maxlength="80" value="<?php echo h(setting('gh_workflow', 'worker.yml')); ?>" placeholder="worker.yml">
      </label>
      <label class="field">
        <span>分支（ref）</span>
        <input type="text" name="gh_ref" maxlength="80" value="<?php echo h(setting('gh_ref', 'main')); ?>" placeholder="main">
      </label>
    </div>
    <div class="form-row form-row-4">
      <label class="field field-span2">
        <span>GitHub Token（需对仓库有 Actions 写权限）<?php echo $hasGhTok ? ' <small class="muted">（留空保持不变）</small>' : ''; ?></span>
        <input type="password" name="gh_token" maxlength="300" autocomplete="new-password" value="" placeholder="<?php echo $hasGhTok ? '已设置，留空则不变' : 'github_pat_… 或 ghp_…'; ?>">
      </label>
      <label class="field field-span2">
        <span>API 地址（留默认 api.github.com）</span>
        <input type="text" name="gh_api_base" maxlength="120" value="<?php echo h(setting('gh_api_base', 'https://api.github.com')); ?>" disabled>
        <small class="hint">当前值：<?php echo h(setting('gh_api_base', 'https://api.github.com')); ?></small>
      </label>
    </div>
    <label class="check-row"><input type="checkbox" name="gh_token_clear" value="1"> 清除已保存的 GitHub Token</label>
    <div class="note-box">
      <b>最近一次触发：</b>
      <?php if (!empty($ghLast['time'])) { ?>
        <?php echo fmt_time($ghLast['time'], 'Y-m-d H:i:s'); ?> · <?php echo !empty($ghLast['ok']) ? '<span class="badge badge-green">成功</span>' : '<span class="badge badge-red">失败</span>'; ?>
        <?php echo h(isset($ghLast['reason']) ? $ghLast['reason'] : ''); ?><?php echo !empty($ghLast['error']) ? ' · ' . h($ghLast['error']) : ''; ?>
      <?php } else { ?><span class="muted">暂无记录</span><?php } ?>
    </div>
    <button class="btn btn-primary" type="submit">保存 GitHub 唤醒设置</button>
  </form>

  <hr class="sep">
  <form method="post" action="<?php echo h(admin_url('admin_settings')); ?>" class="inline-form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_github_test">
    <button class="btn btn-soft" type="submit">立即测试触发一次</button>
    <span class="muted small">会真实调用一次 workflow_dispatch（每 5 分钟最多 5 次），返回 204 即表示触发成功。</span>
  </form>
  <p class="muted small">云端 Worker 工作流需要配置：仓库 Variable <code>JTS_API</code> = 本平台地址，Secret <code>JTS_WORKER_KEY</code> = 上方 Worker Key。</p>
</div>
<?php admin_layout_footer(); ?>
