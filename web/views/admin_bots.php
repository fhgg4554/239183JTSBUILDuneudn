<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '机器人管理';
layout_header('机器人管理', 'admin');
echo admin_nav('admin_bots');

$bots = bots_all();
$editId = (int)get_val('edit', '0');
$edit = null;
if ($editId > 0) {
    $edit = find_bot($editId);
}
if (!$edit) {
    $edit = array('id' => 0, 'name' => '', 'method' => 'cookie', 'remark' => '', 'uid' => '', 'token' => '', 'account' => '', 'password' => '', 'cookie' => '');
}
$on = worker_online();
?>
<?php if (!$on) { ?>
<div class="flash flash-warn">执行器（jtsworker）当前离线：即使机器人状态正常，也要等 Worker 启动后才会接单。</div>
<?php } ?>

<div class="detail-grid">
  <div class="card">
    <div class="card-head">
      <h2><?php echo $edit['id'] > 0 ? '编辑机器人 #' . (int)$edit['id'] : '添加机器人'; ?></h2>
      <?php if ($edit['id'] > 0) { ?><a class="more" href="<?php echo h(page_url('admin_bots')); ?>">+ 改为新增</a><?php } ?>
    </div>
    <form method="post" action="index.php?p=admin_bots" class="form" id="bot-form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_bot_save">
      <input type="hidden" name="id" value="<?php echo (int)$edit['id']; ?>">
      <div class="form-row">
        <label class="field">
          <span>机器人名称 <em class="req">*</em></span>
          <input type="text" name="name" required value="<?php echo h($edit['name']); ?>" placeholder="例如：建筑号A">
        </label>
        <label class="field">
          <span>凭据方式 <em class="req">*</em></span>
          <select name="method" id="bot-method">
            <option value="cookie"<?php echo $edit['method'] === 'cookie' ? ' selected' : ''; ?>>Cookie（官方启动器 sauth_json）</option>
            <option value="token"<?php echo $edit['method'] === 'token' ? ' selected' : ''; ?>>user-token（UID + Token）</option>
            <option value="password"<?php echo $edit['method'] === 'password' ? ' selected' : ''; ?>>账号密码</option>
          </select>
        </label>
      </div>

      <div class="cred-group" data-method="cookie">
        <label class="field">
          <span>官方启动器 Cookie（sauth_json） <em class="req">*</em></span>
          <textarea name="cookie" rows="6" placeholder='把官方启动器 / 抓包工具导出的 sauth_json 整段粘进来，例如 {"sdkuid":"...","sessionid":"...","deviceid":"...","udid":"..."}；也支持 key=value; key=value 形式'><?php echo h($edit['cookie']); ?></textarea>
          <small class="hint">需要包含 <code>sdkuid</code>、<code>sessionid</code>、<code>deviceid</code>、<code>udid</code> 四项。导入器会用它与网易换取 uid + user-token，不需要账号密码。若已拿到 UID + user-token，用「user-token」方式更稳妥。</small>
        </label>
      </div>

      <div class="cred-group" data-method="token">
        <div class="form-row">
          <label class="field">
            <span>UID（网易数字 uid）</span>
            <input type="text" name="uid" value="<?php echo h($edit['uid']); ?>" placeholder="例如 1234567890" autocomplete="off">
          </label>
          <label class="field">
            <span>user-token</span>
            <input type="text" name="token" value="<?php echo h($edit['token']); ?>" placeholder="user-token" autocomplete="off">
          </label>
        </div>
        <small class="hint">对应导入器 <code>-uid</code> / <code>-token</code>。若把整段 sauth_json 粘到 user-token 框里，平台会自动识别为 Cookie 方式。</small>
      </div>

      <div class="cred-group" data-method="password">
        <div class="form-row">
          <label class="field">
            <span>账号（手机号 / 邮箱）</span>
            <input type="text" name="account" value="<?php echo h($edit['account']); ?>" autocomplete="off">
          </label>
          <label class="field">
            <span>密码</span>
            <input type="text" name="password" value="<?php echo h($edit['password']); ?>" autocomplete="off">
          </label>
        </div>
        <small class="hint">对应导入器 <code>-u</code> / <code>-P</code>。网易风控要求验证时登录会失败，推荐用 Cookie 或 user-token。</small>
      </div>

      <label class="field">
        <span>备注（用户选机器人时可见）</span>
        <input type="text" name="remark" value="<?php echo h($edit['remark']); ?>" placeholder="例如：专导大建筑 / 只进联机大厅">
      </label>
      <button class="btn btn-primary" type="submit"><?php echo $edit['id'] > 0 ? '保存修改' : '添加机器人'; ?></button>
    </form>
  </div>

  <div class="card">
    <h2>凭据怎么导入？</h2>
    <ol class="steps">
      <li><b>Cookie 方式：</b>在官方启动器已登录的电脑上导出 <code>sauth_json</code>（或抓包得到的 cookie JSON），整段粘贴到上面的 Cookie 输入框；平台校验四要素齐全后保存。</li>
      <li><b>user-token 方式：</b>先在本机用导入器正常登录一次（<code>jtsbuild -u 邮箱 -P 密码</code>），再从凭据里取出 UID 与 user-token 填入。连接更稳定，不会触发风控。</li>
      <li><b>账号密码方式：</b>直接填账号密码，Worker 执行时会调用 <code>jtsbuild -u -P</code> 登录；遇到网易安全验证会失败。</li>
    </ol>
    <div class="flash flash-warn small">凭据保存在站点 <code>data/bots.json</code>（已通过 <code>data/.htaccess</code> 禁止外网访问）。请确保服务器目录权限与备份安全；不要把管理员账号借给他人。</div>
    <p class="muted small">Worker 启动命令：<code>jtsworker -api <?php echo h(site_base()); ?> -key &lt;Worker Key&gt;</code>（Worker Key 见「系统设置」）。</p>
  </div>
</div>

<div class="card">
  <h2>机器人列表（<?php echo count($bots); ?>）</h2>
  <?php if (count($bots) === 0) { ?>
    <div class="empty">还没有机器人。用上面的表单添加一个（推荐 Cookie 或 user-token 方式）。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>名称</th><th>凭据方式</th><th>凭据</th><th>状态</th><th>当前任务</th><th>备注</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($bots as $b) {
          $st = bot_state($b);
          $sm = bot_state_meta($st);
          if ($b['method'] === 'cookie') {
              $credShow = 'Cookie（' . strlen($b['cookie']) . ' 字节）';
          } elseif ($b['method'] === 'password') {
              $credShow = $b['account'] . ' / ******';
          } else {
              $uidShow = strlen($b['uid']) > 4 ? substr($b['uid'], 0, 2) . '***' . substr($b['uid'], -2) : $b['uid'];
              $credShow = 'UID ' . $uidShow . ' / token ******';
          }
          ?>
        <tr>
          <td>#<?php echo (int)$b['id']; ?></td>
          <td><b><?php echo h($b['name']); ?></b></td>
          <td><?php echo h(bot_method_label($b['method'])); ?></td>
          <td class="small"><?php echo h($credShow); ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td><?php echo (int)$b['current_task'] > 0 ? '<a href="' . h(page_url('admin_task', array('id' => $b['current_task']))) . '">#' . (int)$b['current_task'] . '</a>' : '-'; ?></td>
          <td class="small"><?php echo h($b['remark']); ?></td>
          <td class="nowrap">
            <a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('admin_bots', array('edit' => $b['id']))); ?>">编辑</a>
            <form method="post" action="index.php?p=admin_bots" class="inline-form">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_bot_toggle">
              <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
              <button class="btn btn-ghost btn-sm" type="submit"><?php echo $b['status'] === 'disabled' ? '启用' : '停用'; ?></button>
            </form>
            <form method="post" action="index.php?p=admin_bots" class="inline-form" onsubmit="return confirm('确定删除机器人「<?php echo h($b['name']); ?>」？');">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_bot_delete">
              <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
              <button class="btn btn-danger btn-sm" type="submit">删除</button>
            </form>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php } ?>
</div>
<script>
(function () {
  var sel = document.getElementById('bot-method');
  if (!sel) return;
  var groups = document.querySelectorAll('.cred-group');
  function sync() {
    for (var i = 0; i < groups.length; i++) {
      groups[i].style.display = (groups[i].getAttribute('data-method') === sel.value) ? '' : 'none';
    }
  }
  sel.addEventListener('change', sync);
  sync();
})();
</script>
<?php layout_footer(); ?>
