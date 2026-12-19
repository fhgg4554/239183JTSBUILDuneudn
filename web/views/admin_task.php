<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$id = (int)get_val('id', '0');
$t = find_task($id);
$pageTitle = '任务详情 #' . $id;
layout_header($pageTitle, 'admin');
echo admin_nav('admin_tasks');
if (!$t) {
    echo '<div class="card center-card"><h1>任务不存在</h1><p><a class="btn btn-primary" href="' . h(page_url('admin_tasks')) . '">返回任务列表</a></p></div>';
    layout_footer();
    exit;
}
$sm = task_status_meta($t['status']);
$owner = find_user($t['user_id']);
$isOwner = ((int)$t['user_id'] === (int)$u['id']);
$canReq = in_array($t['status'], array('pending_parse', 'parsing', 'queued', 'running'), true);
$canCancel = in_array($t['status'], array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued'), true);
?>
<div class="page-head">
  <div>
    <a class="back" href="<?php echo h(page_url('admin_tasks')); ?>">← 任务管理</a>
    <h1>导入任务 #<?php echo (int)$t['id']; ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted"><?php echo h($t['orig_name']); ?> · 用户 <?php echo h($t['username']); ?></p>
  </div>
</div>

<div class="detail-grid">
  <div class="card">
    <h2>任务信息</h2>
    <table class="kv">
      <tr><th>文件</th><td><?php echo h($t['orig_name']); ?>（<?php echo fmt_size($t['size']); ?>）<br><small class="muted">存储名：<?php echo h($t['file']); ?></small></td></tr>
      <tr><th>方块数</th><td><b><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></b><?php if ($t['blocks'] > 0) { ?>（<?php echo (int)$t['width']; ?>×<?php echo (int)$t['height']; ?>×<?php echo (int)$t['length']; ?>）<?php } ?></td></tr>
      <tr><th>计费</th><td>应付 <?php echo (int)$t['points_cost']; ?> · 已扣 <?php echo (int)$t['points_paid']; ?><?php echo !empty($t['refunded']) ? ' · <span class="text-green">已退款</span>' : ''; ?></td></tr>
      <tr><th>目标</th><td><?php echo h(target_mode_label($t['target_mode'])); ?> <code><?php echo h($t['target']); ?></code> @ (<?php echo (int)$t['x']; ?>, <?php echo (int)$t['y']; ?>, <?php echo (int)$t['z']; ?>)<?php echo $t['password'] !== '' ? ' · 有密码' : ''; ?></td></tr>
      <tr><th>机器人</th><td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '-'; ?></td></tr>
      <tr><th>进度</th><td><?php echo (int)$t['progress']; ?>% · <?php echo h($t['message']); ?></td></tr>
      <tr><th>用户余额</th><td><?php echo $owner ? fmt_num($owner['points']) . ' 积分' : '-'; ?></td></tr>
      <tr><th>时间线</th><td class="small">创建 <?php echo fmt_time($t['created_at'], 'm-d H:i:s'); ?> · 解析 <?php echo fmt_time($t['parsed_at'], 'm-d H:i:s'); ?> · 开始 <?php echo fmt_time($t['started_at'], 'm-d H:i:s'); ?> · 结束 <?php echo fmt_time($t['finished_at'], 'm-d H:i:s'); ?></td></tr>
      <?php if ($t['parse_error'] !== '') { ?><tr><th>解析错误</th><td><div class="error-box"><?php echo h($t['parse_error']); ?></div></td></tr><?php } ?>
    </table>
    <div class="action-row">
      <?php if ($canReq) { ?>
      <form method="post" action="index.php?p=admin_task&id=<?php echo (int)$t['id']; ?>" class="inline-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_task_requeue">
        <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
        <button class="btn btn-primary" type="submit">重新排队</button>
      </form>
      <?php } ?>
      <?php if ($canCancel) { ?>
      <form method="post" action="index.php?p=admin_task&id=<?php echo (int)$t['id']; ?>" class="inline-form" onsubmit="return confirm('确定取消该任务？已扣积分会退回用户。');">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_task_cancel">
        <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
        <button class="btn btn-danger" type="submit">取消任务并退款</button>
      </form>
      <?php } ?>
      <?php if ($isOwner) { ?><a class="btn btn-ghost" href="<?php echo h(page_url('task', array('id' => $t['id']))); ?>">用户视角</a><?php } ?>
    </div>
  </div>

  <div class="card">
    <h2>运行日志</h2>
    <?php if ($t['log'] === '') { ?>
      <div class="empty">暂无日志（任务还没被执行，或执行器没有回传日志）。</div>
    <?php } else { ?>
      <pre class="log-box"><?php echo h($t['log']); ?></pre>
    <?php } ?>
  </div>
</div>
<?php layout_footer(); ?>
