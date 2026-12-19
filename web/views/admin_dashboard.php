<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '管理后台';
layout_header('管理后台', 'admin');
echo admin_nav('admin');

$users = users_all();
$tasks = tasks_all();
$bots = bots_all();
$tickets = tickets_all();
$codes = codes_all();

$tStat = array('total' => count($tasks), 'pending' => 0, 'awaiting' => 0, 'active' => 0, 'success' => 0, 'failed' => 0);
foreach ($tasks as $t) {
    $s = $t['status'];
    if (in_array($s, array('pending_parse', 'parsing', 'parse_failed'), true)) { $tStat['pending']++; }
    elseif ($s === 'awaiting_confirm') { $tStat['awaiting']++; }
    elseif (in_array($s, array('queued', 'running'), true)) { $tStat['active']++; }
    elseif ($s === 'success') { $tStat['success']++; }
    elseif (in_array($s, array('failed', 'cancelled'), true)) { $tStat['failed']++; }
}
$paidPoints = 0;
foreach ($tasks as $t) {
    if ((int)$t['points_paid'] > 0 && empty($t['refunded'])) {
        $paidPoints += (int)$t['points_paid'];
    }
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
$recentTasks = array_slice(array_reverse($tasks), 0, 8);
$recentTickets = array_slice(array_reverse($tickets), 0, 5);
?>
<div class="grid-4">
  <div class="card stat-card">
    <div class="stat-label">注册用户</div>
    <div class="stat-value"><?php echo count($users); ?></div>
    <a class="stat-link" href="<?php echo h(page_url('admin_users')); ?>">用户管理 →</a>
  </div>
  <div class="card stat-card">
    <div class="stat-label">机器人 / 执行器</div>
    <div class="stat-value"><?php echo count($bots); ?> <small>/ <?php echo $on ? '在线' : '离线'; ?></small></div>
    <div class="stat-sub"><?php echo $on ? '最近心跳：' . fmt_time($lastSeen, 'H:i:s') : '执行器离线：解析与导入会排队'; ?></div>
    <a class="stat-link" href="<?php echo h(page_url('admin_bots')); ?>">机器人管理 →</a>
  </div>
  <div class="card stat-card">
    <div class="stat-label">累计消耗积分</div>
    <div class="stat-value"><?php echo fmt_num($paidPoints); ?></div>
    <div class="stat-sub">来自 <?php echo $tStat['success']; ?> 个成功导入</div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">待处理工单</div>
    <div class="stat-value"><?php echo $openTickets; ?></div>
    <a class="stat-link" href="<?php echo h(page_url('admin_tickets')); ?>">工单管理 →</a>
  </div>
</div>

<div class="grid-4">
  <div class="card mini-card"><span>待解析</span><b><?php echo $tStat['pending']; ?></b></div>
  <div class="card mini-card"><span>待用户确认</span><b><?php echo $tStat['awaiting']; ?></b></div>
  <div class="card mini-card"><span>排队 / 导入中</span><b><?php echo $tStat['active']; ?></b></div>
  <div class="card mini-card"><span>未使用激活码</span><b><?php echo $unusedCodes; ?></b></div>
</div>

<?php if (!$on) { ?>
<div class="flash flash-warn">机器人执行器（jtsworker）当前离线：用户上传的文件和已确认的任务都会排队，启动 Worker 后会自动处理。启动命令示例：<code>jtsworker -api <?php echo h(site_base()); ?> -key &lt;Worker Key&gt;</code>（Worker Key 在「系统设置」里查看）</div>
<?php } ?>

<div class="grid-2">
  <div class="card">
    <div class="card-head"><h2>最近任务</h2><a class="more" href="<?php echo h(page_url('admin_tasks')); ?>">全部 →</a></div>
    <?php if (count($recentTasks) === 0) { ?><div class="empty">暂无任务</div><?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>用户</th><th>文件</th><th>方块数</th><th>积分</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($recentTasks as $t) { $sm = task_status_meta($t['status']); ?>
          <tr>
            <td><a href="<?php echo h(page_url('admin_task', array('id' => $t['id']))); ?>">#<?php echo (int)$t['id']; ?></a></td>
            <td><?php echo h($t['username']); ?></td>
            <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
            <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
            <td><?php echo $t['points_cost'] > 0 ? (int)$t['points_cost'] : '-'; ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>最新工单</h2><a class="more" href="<?php echo h(page_url('admin_tickets')); ?>">全部 →</a></div>
    <?php if (count($recentTickets) === 0) { ?><div class="empty">暂无工单</div><?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>用户</th><th>标题</th><th>状态</th></tr></thead>
        <tbody>
        <?php foreach ($recentTickets as $t) { $sm = ticket_status_meta($t['status']); ?>
          <tr>
            <td><a href="<?php echo h(page_url('admin_ticket', array('id' => $t['id']))); ?>">#<?php echo (int)$t['id']; ?></a></td>
            <td><?php echo h($t['username']); ?></td>
            <td class="ellipsis"><a href="<?php echo h(page_url('admin_ticket', array('id' => $t['id']))); ?>"><?php echo h($t['title']); ?></a></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>
</div>
<?php layout_footer(); ?>
