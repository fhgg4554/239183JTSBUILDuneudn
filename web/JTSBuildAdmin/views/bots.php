<?php
/**
 * JTS Build Admin —— 机器人管理
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('机器人管理', 'admin_bots');

$bots = bots_all();
$editId = (int)get_val('edit', '0');
$edit = $editId > 0 ? find_bot($editId) : null;
$on = worker_online();
$method = $edit ? $edit['method'] : 'token';

// v1.1.7：账号可用性检查（需安全验证 / 待检查 / 检查中 / 检查失败）汇总提醒
$needVerifyBots = 0;
$pendingCheckBots = 0;
foreach ($bots as $b) {
    if (isset($b['status']) && $b['status'] === 'disabled') {
        continue;
    }
    $vs = bot_verify_state($b);
    if ($vs === 'need_verify') {
        $needVerifyBots++;
    } elseif ($vs === 'pending' || $vs === 'checking') {
        $pendingCheckBots++;
    }
}
?>
<div class="admin-page-head">
  <div>
    <h1>机器人管理</h1>
    <p class="muted">导入机器人凭据（user-token / 官方启动器 sauth_json Cookie / 账号密码）。空闲机器人可接单导入，凭据仅保存在服务器 data/ 目录。</p>
  </div>
  <div class="admin-head-actions">
    <span class="status-pill <?php echo $on ? 'on' : 'off'; ?>"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span><?php echo $on ? 'Worker 在线' : 'Worker 离线'; ?></span>
  </div>
</div>

<?php if ($needVerifyBots > 0) { ?>
<div class="bot-verify-summary" role="alert">
  <div class="bot-verify-summary-ico">!</div>
  <div class="bot-verify-summary-main">
    <b><?php echo (int)$needVerifyBots; ?> 个机器人账号需要完成安全验证</b>
    <span>网易提示「账号存在安全风险，请进行安全验证」：请管理员在官方客户端或网页登录一次对应账号完成验证，然后点击该机器人右侧的「检查」按钮（等同于在导入器里按回车继续）。检查通过前该机器人不会接单。</span>
  </div>
</div>
<?php } ?>

<div class="admin-grid-2 admin-grid-bots">
  <div class="admin-list">
    <?php if (count($bots) === 0) { ?>
      <div class="card"><div class="empty"><div class="empty-ico">◫</div><b>还没有机器人</b><p>在右侧表单添加第一台机器人。</p></div></div>
    <?php } else { ?>
      <?php foreach ($bots as $b) {
          $bst = bot_state($b);
          $bsm = bot_state_meta($bst);
          $vs = bot_verify_state($b);
          $vsm = bot_verify_meta($vs);
          $vmsg = isset($b['verify_msg']) ? (string)$b['verify_msg'] : '';
          $vat = isset($b['verify_at']) ? (int)$b['verify_at'] : 0;
          $vBusy = ($vs === 'pending' || $vs === 'checking');
          $vShow = ($vs === 'need_verify' || $vs === 'pending' || $vs === 'checking' || $vs === 'error');
          $vTone = ($vs === 'need_verify' || $vs === 'error') ? 'danger' : 'warn';
          ?>
      <div class="card admin-item<?php echo $edit && (int)$edit['id'] === (int)$b['id'] ? ' editing' : ''; ?><?php echo $vShow ? ' has-verify' : ''; ?>" data-reveal>
        <div class="ai-main">
          <div class="ai-avatar bot"><?php echo h(u_sub($b['name'], 0, 1)); ?></div>
          <div class="ai-info">
            <div class="ai-title">
              <b><?php echo h($b['name']); ?></b>
              <span class="badge badge-<?php echo h($bsm[1]); ?>"><?php echo h($bsm[0]); ?></span>
              <span class="badge badge-gray"><?php echo h(bot_method_label($b['method'])); ?></span>
              <?php if ($vs !== '' && $vs !== 'ok') { ?><span class="badge badge-<?php echo h($vsm[1]); ?>"><?php echo h($vsm[0]); ?></span><?php } ?>
              <?php if ($b['status'] === 'disabled') { ?><span class="badge badge-red">已停用</span><?php } ?>
            </div>
            <div class="ai-meta">
              <span>ID #<?php echo (int)$b['id']; ?></span>
              <?php if ($b['remark'] !== '') { ?><span>备注：<?php echo h($b['remark']); ?></span><?php } ?>
              <span>当前任务：<?php echo (int)$b['current_task'] > 0 ? '#' . (int)$b['current_task'] : '<span class="muted">无</span>'; ?></span>
              <span>最近使用：<?php echo fmt_time($b['last_used']); ?></span>
              <?php if ($vs === 'ok') { ?><span class="bot-verify-ok">账号检查通过<?php echo $vat > 0 ? '（' . fmt_time($vat) . '）' : ''; ?></span><?php } ?>
            </div>
          </div>
        </div>

        <?php if ($vShow) { ?>
        <div class="bot-verify bot-verify-<?php echo h($vTone); ?>">
          <div class="bot-verify-main">
            <?php if ($vs === 'need_verify') { ?>
              <b class="bot-verify-title">该账号需要完成安全验证</b>
              <span class="bot-verify-desc">网易要求先完成安全验证：请在官方客户端或网页登录一次该账号，完成验证后再回来点击右侧「检查」（等同于在导入器里按回车继续）。</span>
            <?php } elseif ($vs === 'pending') { ?>
              <b class="bot-verify-title">已提交检查，等待 Worker 执行…</b>
              <span class="bot-verify-desc">执行器（Worker）领取后会自动用该账号实际登录一次，结果会显示在这里。</span>
            <?php } elseif ($vs === 'checking') { ?>
              <b class="bot-verify-title">正在检查账号可用性…</b>
              <span class="bot-verify-desc">Worker 正在用该账号实际登录一次，请稍候刷新查看结果。</span>
            <?php } else { ?>
              <b class="bot-verify-title">账号检查未通过</b>
              <span class="bot-verify-desc"><?php echo $vmsg !== '' ? h($vmsg) : '检查失败，请确认账号密码 / Cookie 后重新检查。'; ?></span>
            <?php } ?>
            <span class="bot-verify-meta">
              <?php if ($vmsg !== '' && $vs !== 'error') { ?><span>原因：<?php echo h($vmsg); ?></span><?php } ?>
              <?php if ($vat > 0) { ?><span>上次检查：<?php echo fmt_time($vat); ?></span><?php } ?>
              <?php if ($vs === 'need_verify') { ?><span>检查通过前该机器人不会接单。</span><?php } ?>
            </span>
          </div>
          <div class="bot-verify-side">
            <form method="post" action="<?php echo h(admin_url('admin_bots')); ?>" data-single-submit>
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_bot_check">
              <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
              <?php if ($vBusy) { ?>
                <button class="btn btn-ghost btn-sm" type="submit" disabled>检查中…</button>
              <?php } else { ?>
                <button class="btn btn-primary btn-sm" type="submit" title="等同于在导入器里按回车：重新用该账号登录一次">检查</button>
              <?php } ?>
            </form>
          </div>
        </div>
        <?php } ?>

        <div class="ai-actions">
          <a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_bots', array('edit' => (int)$b['id']))); ?>#bot-form">编辑</a>
          <?php if (!$vShow) { ?>
          <form method="post" action="<?php echo h(admin_url('admin_bots')); ?>" data-single-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="act" value="admin_bot_check">
            <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
            <button class="btn btn-soft btn-sm" type="submit" title="重新用该账号登录一次，检查是否可用">检查</button>
          </form>
          <?php } ?>
          <form method="post" action="<?php echo h(admin_url('admin_bots')); ?>" data-single-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="act" value="admin_bot_toggle">
            <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
            <button class="btn btn-soft btn-sm" type="submit"><?php echo $b['status'] === 'disabled' ? '启用' : '停用'; ?></button>
          </form>
          <form method="post" action="<?php echo h(admin_url('admin_bots')); ?>" data-confirm="确定删除机器人「<?php echo h($b['name']); ?>」吗？" data-single-submit>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="act" value="admin_bot_delete">
            <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
            <button class="btn btn-danger btn-sm" type="submit">删除</button>
          </form>
        </div>
      </div>
      <?php } ?>
    <?php } ?>
  </div>

  <div class="card" id="bot-form" data-reveal>
    <div class="card-head">
      <h2><?php echo $edit ? '编辑机器人 #' . (int)$edit['id'] : '添加机器人'; ?></h2>
      <?php if ($edit) { ?><a class="more" href="<?php echo h(admin_url('admin_bots')); ?>">+ 改为新增</a><?php } ?>
    </div>
    <form method="post" action="<?php echo h(admin_url('admin_bots')); ?>" class="form" data-single-submit data-bot-form>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_bot_save">
      <input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
      <div class="form-row">
        <label class="field">
          <span>机器人名称 <em class="req">*</em></span>
          <input type="text" name="name" required maxlength="40" value="<?php echo $edit ? h($edit['name']) : ''; ?>" placeholder="例如：主号机器人">
        </label>
        <label class="field">
          <span>备注</span>
          <input type="text" name="remark" maxlength="80" value="<?php echo $edit ? h($edit['remark']) : ''; ?>" placeholder="选填，如区服/用途">
        </label>
      </div>
      <label class="field">
        <span>登录方式 <em class="req">*</em></span>
        <select name="method" data-method-select>
          <option value="token"<?php echo $method === 'token' ? ' selected' : ''; ?>>user-token（UID + token）</option>
          <option value="cookie"<?php echo $method === 'cookie' ? ' selected' : ''; ?>>Cookie（官方启动器 sauth_json）</option>
          <option value="password"<?php echo $method === 'password' ? ' selected' : ''; ?>>账号密码</option>
        </select>
        <small class="hint">编辑时，凭据字段留空表示保持原值不变。</small>
      </label>

      <div class="method-group" data-method-group="token">
        <div class="form-row">
          <label class="field">
            <span>UID <em class="req">*</em></span>
            <input type="text" name="uid" maxlength="64" autocomplete="off" value="<?php echo $edit && $edit['method'] === 'token' ? h($edit['uid']) : ''; ?>" placeholder="网易 uid">
          </label>
          <label class="field">
            <span>user-token <em class="req">*</em></span>
            <input type="text" name="token" maxlength="512" autocomplete="off" value="<?php echo $edit && $edit['method'] === 'token' ? h($edit['token']) : ''; ?>" placeholder="user-token">
          </label>
        </div>
      </div>

      <div class="method-group" data-method-group="cookie">
        <label class="field">
          <span>Cookie / sauth_json <em class="req">*</em></span>
          <textarea name="cookie" rows="4" autocomplete="off" spellcheck="false" data-cookie-input data-cookie-edit="<?php echo $edit && $edit['method'] === 'cookie' ? '1' : '0'; ?>" placeholder='粘贴官方启动器 sauth_json（JSON 或 key=value; 文本，需包含 sdkuid / sessionid / deviceid / udid）'><?php echo $edit && $edit['method'] === 'cookie' ? h($edit['cookie']) : ''; ?></textarea>
          <small class="hint">格式不正确时会阻止创建并给出具体原因；编辑时留空表示保持原 Cookie 不变。</small>
        </label>
      </div>

      <div class="method-group" data-method-group="password">
        <div class="form-row">
          <label class="field">
            <span>账号 <em class="req">*</em></span>
            <input type="text" name="account" maxlength="80" autocomplete="off" value="<?php echo $edit && $edit['method'] === 'password' ? h($edit['account']) : ''; ?>" placeholder="手机号 / 邮箱账号">
          </label>
          <label class="field">
            <span>密码 <em class="req">*</em></span>
            <input type="password" name="password" maxlength="120" autocomplete="new-password" value="<?php echo $edit && $edit['method'] === 'password' ? h($edit['password']) : ''; ?>" placeholder="账号密码">
          </label>
        </div>
      </div>

      <div class="field-error" data-cookie-error hidden></div>
      <button class="btn btn-primary btn-block" type="submit"><?php echo $edit ? '保存修改' : '添加机器人'; ?></button>
    </form>
    <div class="note-box mt-16">
      <b>凭据格式说明</b>
      <ul class="tips">
        <li><b>user-token：</b>同时填写 UID 与 user-token。</li>
        <li><b>Cookie：</b>需要官方启动器 sauth_json 四要素：sdkuid / sessionid / deviceid / udid；支持完整 JSON、<code>{"sauth_json": {...}}</code> 包装或 <code>key=value; ...</code> 文本。格式不正确时会被阻止创建并提示缺少的字段；把整段 JSON 粘进 user-token 框也会被自动识别为 Cookie 并校验。</li>
        <li><b>账号密码：</b>同时填写账号与密码，由机器人自动登录。</li>
        <li><b>创建后自动检查：</b>保存后系统会用该账号实际登录一次检验是否可用；若网易提示「账号存在安全风险，请进行安全验证」，机器人卡片上会出现「需要完成安全验证」提示和右侧「检查」按钮——先去官方客户端/网页登录该账号完成验证，再点「检查」（等同于在导入器里按回车继续）。</li>
      </ul>
    </div>
  </div>
</div>
<?php admin_layout_footer(); ?>
