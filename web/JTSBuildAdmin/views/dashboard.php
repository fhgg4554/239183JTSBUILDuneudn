<?php
/**
 * JTS Build Admin —— 控制台概览
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('控制台', 'admin');

$users = users_all();
$tasks = tasks_visible_on('admin');
$tickets = tickets_visible_on('admin');
$bots = bots_all();
$botVerifyCount = 0;
$botPendingCheck = 0;
foreach ($bots as $b) {
    if (isset($b['status']) && $b['status'] === 'disabled') {
        continue;
    }
    $vs = bot_verify_state($b);
    if ($vs === 'need_verify') {
        $botVerifyCount++;
    } elseif ($vs === 'pending' || $vs === 'checking') {
        $botPendingCheck++;
    }
}
$codes = store_read('codes', array());
$totalPoints = 0;
$banned = 0;
foreach ($users as $x) {
    $totalPoints += (int)$x['points'];
    if ($x['status'] !== 'active') {
        $banned++;
    }
}
$st = array('pending' => 0, 'awaiting' => 0, 'active' => 0, 'success' => 0, 'failed' => 0);
foreach ($tasks as $t) {
    if (in_array($t['status'], array('pending_parse', 'parsing'), true)) { $st['pending']++; }
    elseif ($t['status'] === 'awaiting_confirm') { $st['awaiting']++; }
    elseif (in_array($t['status'], array('queued', 'running'), true)) { $st['active']++; }
    elseif ($t['status'] === 'success') { $st['success']++; }
    elseif (in_array($t['status'], array('failed', 'cancelled', 'parse_failed'), true)) { $st['failed']++; }
}
$openTickets = 0;
foreach ($tickets as $t) {
    if ($t['status'] !== 'closed') {
        $openTickets++;
    }
}
$unusedCodes = 0;
foreach ($codes as $c) {
    if ($c['status'] === 'unused') {
        $unusedCodes++;
    }
}
$on = worker_online();
$lastSeen = workers_last_seen();
$ghLast = gh_dispatch_last();
$recentTasks = array_slice(array_reverse($tasks), 0, 8);
$recentTickets = array_slice(array_reverse($tickets), 0, 6);
$mailOn = (int)setting('mail_enabled', 1) === 1;
$capOn = jts_captcha_required();
$dataDir = data_dir();

// 运行环境检查
$checks = array(
    array('PHP 版本', PHP_VERSION, version_compare(PHP_VERSION, '7.0.0', '>='), '需 7.0 及以上'),
    array('GD 扩展（图形验证码）', jts_captcha_available() ? '可用' : '不可用', jts_captcha_available(), 'Gregwar/Captcha 依赖 GD + FreeType'),
    array('OpenSSL 扩展（SMTP SSL）', extension_loaded('openssl') ? '可用' : '不可用', extension_loaded('openssl'), 'PHPMailer 的 ssl / tls 发信依赖'),
    array('邮件服务 SMTP', mail_configured() ? '已配置' : '未配置', mail_configured(), '未配置时无法发送注册邮箱验证码'),
    array('data 目录可写', is_writable($dataDir) ? '可写' : '不可写', is_writable($dataDir), '用户、任务、预览等 JSON 数据存储'),
    array('上传限制 upload_max_filesize', (string)ini_get('upload_max_filesize'), true, 'post_max_size = ' . ini_get('post_max_size')),
);
?>
<div class="admin-page-head">
  <div>
    <h1>控制台</h1>
    <p class="muted">平台运行概况与常用入口。当前 Web V<?php echo h(JTS_WEB_VERSION); ?> · PHP <?php echo h(PHP_VERSION); ?></p>
  </div>
  <div class="admin-head-actions">
    <a class="btn btn-primary btn-glow" href="<?php echo h(admin_url('admin_settings')); ?>">系统设置</a>
    <a class="btn btn-ghost" href="<?php echo h(admin_url('admin_codes')); ?>">生成激活码</a>
  </div>
</div>

<div class="admin-stats">
  <div class="card astat" data-reveal>
    <div class="astat-label">注册用户</div>
    <div class="astat-value"><?php echo count($users); ?></div>
    <div class="astat-sub">禁用 <?php echo $banned; ?> · 积分总量 <?php echo fmt_num($totalPoints); ?></div>
  </div>
  <div class="card astat" data-reveal style="--d:60ms">
    <div class="astat-label">导入任务</div>
    <div class="astat-value"><?php echo count($tasks); ?></div>
    <div class="astat-sub">待解析/解析中 <?php echo $st['pending']; ?> · 待确认 <?php echo $st['awaiting']; ?> · 进行中 <?php echo $st['active']; ?> · 成功 <?php echo $st['success']; ?></div>
  </div>
  <div class="card astat" data-reveal style="--d:120ms">
    <div class="astat-label">待处理工单</div>
    <div class="astat-value"><?php echo $openTickets; ?></div>
    <div class="astat-sub">全部工单 <?php echo count($tickets); ?> · <a href="<?php echo h(admin_url('admin_tickets')); ?>">去处理 →</a></div>
  </div>
  <div class="card astat" data-reveal style="--d:180ms">
    <div class="astat-label">机器人与执行器</div>
    <div class="astat-value"><?php echo count($bots); ?> <small class="astat-unit">台</small></div>
    <div class="astat-sub"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span>Worker <?php echo $on ? '在线' : '离线'; ?><?php echo $lastSeen > 0 ? ' · 最近心跳 ' . fmt_time($lastSeen, 'm-d H:i:s') : ''; ?><?php if ($botVerifyCount > 0) { ?> · <a href="<?php echo h(admin_url('admin_bots')); ?>"><?php echo (int)$botVerifyCount; ?> 台需安全验证</a><?php } elseif ($botPendingCheck > 0) { ?> · 检查中 <?php echo (int)$botPendingCheck; ?> 台<?php } ?></div>
  </div>
</div>

<div class="admin-grid-2">
  <div class="card" data-reveal>
    <div class="card-head"><h2>最近的导入任务</h2><a class="more" href="<?php echo h(admin_url('admin_tasks')); ?>">全部 →</a></div>
    <?php if (count($recentTasks) === 0) { ?>
      <div class="empty"><div class="empty-ico">◫</div><b>暂无任务</b><p>用户上传建筑文件后会显示在这里。</p></div>
    <?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>用户</th><th>文件</th><th>方块数</th><th>状态</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recentTasks as $t) { $sm = task_status_meta($t['status']); ?>
          <tr>
            <td>#<?php echo (int)$t['id']; ?></td>
            <td><?php echo h($t['username']); ?></td>
            <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
            <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_task', array('id' => (int)$t['id']))); ?>">处理</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>

  <div class="card" data-reveal style="--d:80ms">
    <div class="card-head"><h2>最近的工单</h2><a class="more" href="<?php echo h(admin_url('admin_tickets')); ?>">全部 →</a></div>
    <?php if (count($recentTickets) === 0) { ?>
      <div class="empty"><div class="empty-ico">✉</div><b>暂无工单</b><p>用户提交的工单会显示在这里。</p></div>
    <?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>用户</th><th>标题</th><th>状态</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recentTickets as $t) { $sm = ticket_status_meta($t['status']); ?>
          <tr>
            <td>#<?php echo (int)$t['id']; ?></td>
            <td><?php echo h($t['username']); ?></td>
            <td class="ellipsis" title="<?php echo h($t['title']); ?>"><?php echo h($t['title']); ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_ticket', array('id' => (int)$t['id']))); ?>">查看</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>
</div>

<div class="admin-grid-2">
  <div class="card" data-reveal>
    <div class="card-head"><h2>运行环境检查</h2><a class="more" href="<?php echo h(admin_url('admin_settings')); ?>#site">设置 →</a></div>
    <table class="kv">
      <?php foreach ($checks as $ck) { ?>
      <tr>
        <th><?php echo h($ck[0]); ?></th>
        <td><span class="badge badge-<?php echo $ck[2] ? 'green' : 'red'; ?>"><?php echo h($ck[1]); ?></span> <span class="muted small"><?php echo h($ck[3]); ?></span></td>
      </tr>
      <?php } ?>
      <tr><th>注册设置</th><td>
        <span class="badge badge-<?php echo $mailOn ? 'green' : 'amber'; ?>">邮箱验证 <?php echo $mailOn ? '开启' : '关闭'; ?></span>
        <span class="badge badge-<?php echo $capOn ? 'green' : 'amber'; ?>">人机验证 <?php echo $capOn ? '开启' : '关闭'; ?></span>
        <span class="badge badge-blue">未使用激活码 <?php echo $unusedCodes; ?> 张</span>
      </td></tr>
    </table>
  </div>

  <div class="card" data-reveal style="--d:80ms">
    <div class="card-head"><h2>云端 Worker 唤醒（GitHub Actions）</h2><a class="more" href="<?php echo h(admin_url('admin_settings')); ?>#gh">配置 →</a></div>
    <table class="kv">
      <tr><th>自动唤醒</th><td><?php echo (int)setting('gh_dispatch', 0) === 1 ? '<span class="badge badge-green">已启用</span>' : '<span class="badge badge-gray">未启用</span>'; ?></td></tr>
      <tr><th>仓库 / 工作流</th><td><?php echo setting('gh_repo', '') !== '' ? '<code>' . h(setting('gh_repo', '')) . '</code> · ' . h(setting('gh_workflow', 'worker.yml')) . ' @ ' . h(setting('gh_ref', 'main')) : '<span class="muted">未填写</span>'; ?></td></tr>
      <tr><th>最近触发</th><td>
        <?php if (!empty($ghLast['time'])) { ?>
          <?php echo fmt_time($ghLast['time'], 'm-d H:i:s'); ?> · <?php echo !empty($ghLast['ok']) ? '<span class="badge badge-green">成功</span>' : '<span class="badge badge-red">失败</span>'; ?>
          <span class="muted small"><?php echo h(isset($ghLast['reason']) ? $ghLast['reason'] : ''); ?><?php echo !empty($ghLast['error']) ? ' · ' . h($ghLast['error']) : ''; ?></span>
        <?php } else { ?><span class="muted">暂无记录</span><?php } ?>
      </td></tr>
    </table>
    <p class="muted small">启用后，用户上传文件或确认导入时平台会自动触发 Actions 工作流唤醒云端 Worker；空闲时 Worker 自动退出，不占资源。</p>
  </div>
</div>
<?php admin_layout_footer(); ?>
