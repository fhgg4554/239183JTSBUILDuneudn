<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '系统设置';
layout_header('系统设置', 'admin');
echo admin_nav('admin_settings');
$p = price_config();
$wk = (string)setting('worker_key', '');
$on = worker_online();
?>
<div class="detail-grid">
  <div class="card">
    <h2>站点与计费设置</h2>
    <form method="post" action="index.php?p=admin_settings" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_settings_save">
      <div class="form-row">
        <label class="field">
          <span>站点名称</span>
          <input type="text" name="site_name" value="<?php echo h(setting('site_name', 'JTS Build')); ?>" required>
        </label>
        <label class="field">
          <span>副标题</span>
          <input type="text" name="site_sub" value="<?php echo h(setting('site_sub', '')); ?>">
        </label>
      </div>
      <label class="field">
        <span>首页公告（留空不显示）</span>
        <textarea name="announcement" rows="2"><?php echo h(setting('announcement', '')); ?></textarea>
      </label>

      <h3>计费标准（积分）</h3>
      <div class="form-row form-row-3">
        <label class="field"><span>首档上限（方块）</span><input type="number" name="t1_max" min="0" value="<?php echo (int)$p['t1_max']; ?>"></label>
        <label class="field"><span>首档积分（≤上限）</span><input type="number" name="t1_points" min="0" value="<?php echo (int)$p['t1_points']; ?>"></label>
        <label class="field"><span>首档说明</span><input type="text" value="默认 5000 方块 = 1 积分" disabled></label>
      </div>
      <div class="form-row form-row-3">
        <label class="field"><span>第二档上限（方块）</span><input type="number" name="t2_max" min="0" value="<?php echo (int)$p['t2_max']; ?>"></label>
        <label class="field"><span>第二档积分</span><input type="number" name="t2_points" min="0" value="<?php echo (int)$p['t2_points']; ?>"></label>
        <label class="field"><span>第二档说明</span><input type="text" value="默认 5001~10000 方块 = 3 积分" disabled></label>
      </div>
      <div class="form-row form-row-3">
        <label class="field"><span>超过第二档的起步积分</span><input type="number" name="t3_base" min="0" value="<?php echo (int)$p['t3_base']; ?>"></label>
        <label class="field"><span>之后每份方块数</span><input type="number" name="step_blocks" min="1" value="<?php echo (int)$p['step_blocks']; ?>"></label>
        <label class="field"><span>每份加收积分</span><input type="number" name="step_points" min="0" value="<?php echo (int)$p['step_points']; ?>"></label>
      </div>
      <p class="muted small">当前规则：<?php echo h(price_rule_text($p)); ?><br>超过第二档上限后：起步积分 + ceil((方块数 − 第二档上限) / 每份方块数) × 每份积分。</p>

      <h3>用户与上传</h3>
      <div class="form-row form-row-3">
        <label class="field"><span>新用户注册赠送积分</span><input type="number" name="register_points" min="0" value="<?php echo (int)setting('register_points', 0); ?>"></label>
        <label class="field"><span>单文件大小上限（MB）</span><input type="number" name="max_upload_mb" min="1" value="<?php echo (int)setting('max_upload_mb', 200); ?>"></label>
        <label class="field"><span>执行器离线判定（秒）</span><input type="number" name="worker_online_seconds" min="10" value="<?php echo (int)setting('worker_online_seconds', 45); ?>"></label>
      </div>
      <label class="field">
        <span>允许上传的扩展名（英文逗号分隔）</span>
        <input type="text" name="allowed_ext" value="<?php echo h(setting('allowed_ext', '')); ?>">
      </label>
      <button class="btn btn-primary" type="submit">保存设置</button>
    </form>
  </div>

  <div class="side-col">
    <div class="card">
      <h2>Worker 执行器</h2>
      <div class="worker-state">
        <span class="stat-indicator <?php echo $on ? 'dot-green' : 'dot-gray'; ?>"></span>
        <b><?php echo $on ? '执行器在线' : '执行器离线'; ?></b>
        <span class="muted small"><?php echo workers_last_seen() > 0 ? '最近心跳 ' . fmt_time(workers_last_seen(), 'Y-m-d H:i:s') : '尚未收到心跳'; ?></span>
      </div>
      <label class="field">
        <span>Worker Key（等同于执行器密码，请勿公开）</span>
        <div class="copy-row">
          <input type="text" id="worker-key" readonly value="<?php echo h($wk); ?>" onclick="this.select()">
        </div>
      </label>
      <form method="post" action="index.php?p=admin_settings" onsubmit="return confirm('重置后旧 Worker 需要换新 Key 才能继续接单，确定重置？');">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_worker_key_reset">
        <button class="btn btn-ghost btn-sm" type="submit">重置 Worker Key</button>
      </form>
      <h3>启动 Worker</h3>
      <pre class="code-box">jtsworker -api <?php echo h(site_base()); ?> -key <?php echo h($wk); ?></pre>
      <p class="muted small">Worker 需要和 <code>jtsbuild.exe</code> 放在同一台 Windows 电脑的同一目录，或加 <code>-jts 路径</code> 指定。Worker 会轮询本平台：领取解析任务（调用 <code>jtsbuild count</code>）与导入任务（调用 <code>jtsbuild -load</code>），并回传结果。</p>
      <pre class="code-box">jtsworker -api <?php echo h(site_base()); ?> -key &lt;上面的 Key&gt; -jts C:\jts\jtsbuild.exe</pre>
      <p class="muted small">没有常开的 Windows 电脑？改用 <b>GitHub Actions 云端 Worker</b>（见下方卡片）：工作流 <code>.github/workflows/worker.yml</code> 在 GitHub 的免费 Linux 机器上编译并运行 <code>jtsworker</code>，处理完队列自动退出，不需要电脑开机也不需要 SSH。</p>
    </div>

    <div class="card" id="gh">
      <h2>GitHub Actions 自动唤醒（云端 Worker）</h2>
      <?php
      $ghOn = (int)setting('gh_dispatch', 0) === 1;
      $ghRepo = (string)setting('gh_repo', '');
      $ghWf = (string)setting('gh_workflow', 'worker.yml');
      $ghRef = (string)setting('gh_ref', 'main');
      $ghHasTok = trim((string)setting('gh_token', '')) !== '';
      $ghLast = gh_dispatch_last();
      ?>
      <p class="muted small">上传文件、确认导入、重新解析时，平台会调用 GitHub API 触发 <code>workflow_dispatch</code>，让 GitHub Actions 立刻启动一次 Worker；没有触发时还有定时任务（每 10 分钟）兜底。</p>
      <form method="post" action="index.php?p=admin_settings" class="form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_github_save">
        <label class="field-check">
          <input type="checkbox" name="gh_dispatch" value="1" <?php echo $ghOn ? 'checked' : ''; ?>>
          <span>启用自动唤醒</span>
        </label>
        <label class="field">
          <span>GitHub 仓库（用户名/仓库名）</span>
          <input type="text" name="gh_repo" value="<?php echo h($ghRepo); ?>" placeholder="fhgg4554/JTSBuild">
        </label>
        <div class="form-row">
          <label class="field">
            <span>工作流文件</span>
            <input type="text" name="gh_workflow" value="<?php echo h($ghWf); ?>" placeholder="worker.yml">
          </label>
          <label class="field">
            <span>分支</span>
            <input type="text" name="gh_ref" value="<?php echo h($ghRef); ?>" placeholder="main">
          </label>
        </div>
        <label class="field">
          <span>GitHub 令牌（需 Actions 读写权限）</span>
          <input type="password" name="gh_token" value="" autocomplete="off" placeholder="<?php echo $ghHasTok ? '已保存（留空保持不变，填入新值可替换）' : '粘贴令牌，例如 github_pat_... 或 ghp_...'; ?>">
        </label>
        <?php if ($ghHasTok) { ?>
        <label class="field-check">
          <input type="checkbox" name="gh_token_clear" value="1">
          <span>清除已保存的令牌</span>
        </label>
        <?php } ?>
        <button class="btn btn-primary btn-sm" type="submit">保存自动唤醒设置</button>
      </form>
      <?php if ($ghOn) { ?>
      <form method="post" action="index.php?p=admin_settings" style="margin-top:8px">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_github_test">
        <button class="btn btn-ghost btn-sm" type="submit">立即触发一次（测试）</button>
      </form>
      <?php } ?>
      <?php if (!empty($ghLast)) { ?>
      <p class="muted small" style="margin-top:10px">
        最近一次触发：<?php echo h(fmt_time((int)$ghLast['time'], 'Y-m-d H:i:s')); ?> · <?php echo h(isset($ghLast['reason']) ? $ghLast['reason'] : ''); ?> ·
        <?php if (!empty($ghLast['ok'])) { ?><span class="badge badge-green">成功</span><?php } else { ?><span class="badge badge-red">失败</span> <?php echo h(isset($ghLast['error']) ? $ghLast['error'] : ''); ?><?php } ?>
      </p>
      <?php } ?>
      <p class="muted small">令牌生成：GitHub → Settings → Developer settings → Personal access tokens → Fine-grained tokens，只授权本仓库，权限给 <b>Actions: Read and write</b>（Classic 令牌勾 <code>repo</code> + <code>workflow</code>）。令牌只保存在本站 <code>data/settings.json</code>。</p>
    </div>

    <div class="card">
      <h2>部署检查</h2>
      <table class="kv">
        <tr><th>PHP 版本</th><td><?php echo h(PHP_VERSION); ?><?php echo version_compare(PHP_VERSION, '7.0.0', '>=') ? ' <span class="badge badge-green">可用</span>' : ' <span class="badge badge-red">需 7.0+</span>'; ?></td></tr>
        <tr><th>data 目录可写</th><td><?php echo is_writable(data_dir()) ? '<span class="badge badge-green">可写</span>' : '<span class="badge badge-red">不可写</span>'; ?></td></tr>
        <tr><th>上传限制（php.ini）</th><td class="small">upload_max_filesize = <?php echo h(ini_get('upload_max_filesize')); ?> · post_max_size = <?php echo h(ini_get('post_max_size')); ?></td></tr>
        <tr><th>站点根地址</th><td class="small"><code><?php echo h(site_base()); ?></code></td></tr>
        <tr><th>管理员密码</th><td><a href="<?php echo h(page_url('profile')); ?>">去用户中心修改 →</a></td></tr>
      </table>
    </div>
  </div>
</div>
<?php layout_footer(); ?>
