<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '我的导入';
layout_header('我的导入', 'tasks');

$f = get_val('status', 'all');
$filters = array(
    'all' => '全部',
    'pending' => '待解析',
    'awaiting_confirm' => '待确认',
    'active' => '进行中',
    'success' => '已完成',
    'failed' => '失败 / 取消',
);
$my = array();
foreach (array_reverse(tasks_all()) as $t) {
    if ((int)$t['user_id'] !== (int)$u['id']) {
        continue;
    }
    $st = $t['status'];
    if ($f === 'pending' && !in_array($st, array('pending_parse', 'parsing', 'parse_failed'), true)) { continue; }
    if ($f === 'awaiting_confirm' && $st !== 'awaiting_confirm') { continue; }
    if ($f === 'active' && !in_array($st, array('queued', 'running'), true)) { continue; }
    if ($f === 'success' && $st !== 'success') { continue; }
    if ($f === 'failed' && !in_array($st, array('failed', 'cancelled'), true)) { continue; }
    $my[] = $t;
}
$pg = paginate($my, (int)get_val('page', '1'), 15, page_url('tasks', array('status' => $f === 'all' ? '' : $f)));
?>
<div class="card">
  <div class="card-head">
    <h2>我的导入记录（<?php echo count($my); ?>）</h2>
    <a class="btn btn-primary btn-sm" href="<?php echo h(page_url('lobby')); ?>">+ 新建导入</a>
  </div>
  <div class="tabs">
    <?php foreach ($filters as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(page_url('tasks', array('status' => $k === 'all' ? '' : $k))); ?>"><?php echo h($label); ?></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">这里还没有记录。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>文件</th><th>目标</th><th>方块数</th><th>积分</th><th>机器人</th><th>状态</th><th>创建时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $t) {
          $sm = task_status_meta($t['status']);
          ?>
        <tr>
          <td>#<?php echo (int)$t['id']; ?></td>
          <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
          <td class="nowrap"><?php echo h($t['target']); ?></td>
          <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
          <td><?php echo $t['points_cost'] > 0 ? (int)$t['points_cost'] : '-'; ?><?php echo !empty($t['refunded']) ? ' <span class="muted small">已退</span>' : ''; ?></td>
          <td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '-'; ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td class="nowrap"><?php echo fmt_time($t['created_at']); ?></td>
          <td class="nowrap"><a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('task', array('id' => $t['id']))); ?>">详情</a></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php layout_footer(); ?>
