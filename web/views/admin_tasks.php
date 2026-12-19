<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '任务管理';
layout_header('任务管理', 'admin');
echo admin_nav('admin_tasks');

$f = get_val('status', 'all');
$q = get_val('q', '');
$filters = array(
    'all' => '全部',
    'pending_parse' => '待解析', 'parsing' => '解析中', 'parse_failed' => '解析失败',
    'awaiting_confirm' => '待确认', 'queued' => '排队中', 'running' => '导入中',
    'success' => '已完成', 'failed' => '导入失败', 'cancelled' => '已取消',
);
$rows = array();
foreach (array_reverse(tasks_all()) as $t) {
    if ($f !== 'all' && $t['status'] !== $f) {
        continue;
    }
    if ($q !== '' && stripos($t['orig_name'], $q) === false && stripos($t['username'], $q) === false && (string)$t['id'] !== $q) {
        continue;
    }
    $rows[] = $t;
}
$pg = paginate($rows, (int)get_val('page', '1'), 20, page_url('admin_tasks', array('status' => $f === 'all' ? '' : $f, 'q' => $q)));
?>
<div class="card">
  <div class="card-head">
    <h2>任务列表（<?php echo count($rows); ?>）</h2>
    <form method="get" action="index.php" class="search-form">
      <input type="hidden" name="p" value="admin_tasks">
      <input type="hidden" name="status" value="<?php echo h($f); ?>">
      <input type="text" name="q" value="<?php echo h($q); ?>" placeholder="按任务号 / 文件名 / 用户搜索">
      <button class="btn btn-ghost btn-sm" type="submit">搜索</button>
    </form>
  </div>
  <div class="tabs">
    <?php foreach ($filters as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(page_url('admin_tasks', array('status' => $k === 'all' ? '' : $k, 'q' => $q))); ?>"><?php echo h($label); ?></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">没有匹配的任务。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>用户</th><th>文件</th><th>目标</th><th>方块数</th><th>积分</th><th>机器人</th><th>状态</th><th>创建时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $t) { $sm = task_status_meta($t['status']); ?>
        <tr>
          <td>#<?php echo (int)$t['id']; ?></td>
          <td><?php echo h($t['username']); ?></td>
          <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
          <td class="nowrap"><?php echo h($t['target']); ?></td>
          <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
          <td><?php echo (int)$t['points_cost'] > 0 ? (int)$t['points_cost'] : '-'; ?><?php echo !empty($t['refunded']) ? ' <small class="muted">已退</small>' : ''; ?></td>
          <td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '-'; ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td class="nowrap"><?php echo fmt_time($t['created_at']); ?></td>
          <td><a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('admin_task', array('id' => $t['id']))); ?>">详情</a></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php layout_footer(); ?>
