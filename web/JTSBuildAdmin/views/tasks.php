<?php
/**
 * JTS Build Admin —— 导入任务列表
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('导入任务', 'admin_tasks');

$f = get_val('status', 'all');
$q = trim(get_val('q', ''));
$statusMap = array(
    'all' => '全部状态',
    'pending_parse' => '待解析',
    'parsing' => '解析中',
    'awaiting_confirm' => '待确认',
    'queued' => '排队中',
    'running' => '导入中',
    'success' => '已完成',
    'failed' => '导入失败',
    'parse_failed' => '解析失败',
    'cancelled' => '已取消',
);
if (!isset($statusMap[$f])) {
    $f = 'all';
}
$all = array_reverse(tasks_all());
$list = array();
foreach ($all as $t) {
    if ($f !== 'all' && $t['status'] !== $f) {
        continue;
    }
    if ($q !== '') {
        $hay = '#' . $t['id'] . ' ' . $t['username'] . ' ' . $t['orig_name'] . ' ' . $t['target'] . ' ' . (isset($t['bot_name']) ? $t['bot_name'] : '');
        if (stripos($hay, $q) === false) {
            continue;
        }
    }
    $list[] = $t;
}
$pg = paginate($list, max(1, (int)get_val('page', '1')), 20, admin_url('admin_tasks', array('status' => $f === 'all' ? '' : $f, 'q' => $q)));
?>
<div class="admin-page-head">
  <div>
    <h1>导入任务</h1>
    <p class="muted">共 <?php echo count($all); ?> 个任务，当前筛选 <?php echo count($list); ?> 个。可查看详情、预览、重新排队或取消并退款。</p>
  </div>
  <form method="get" action="<?php echo h(base_path()); ?>/JTSBuildAdmin/index.php" class="admin-search">
    <input type="hidden" name="p" value="admin_tasks">
    <select name="status">
      <?php foreach ($statusMap as $k => $label) { ?>
      <option value="<?php echo h($k); ?>"<?php echo $f === $k ? ' selected' : ''; ?>><?php echo h($label); ?></option>
      <?php } ?>
    </select>
    <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="任务号 / 用户 / 文件 / 目标">
    <button class="btn btn-primary btn-sm" type="submit">筛选</button>
    <?php if ($f !== 'all' || $q !== '') { ?><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_tasks')); ?>">重置</a><?php } ?>
  </form>
</div>

<div class="card" data-reveal>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty"><div class="empty-ico">◫</div><b>没有符合条件的任务</b><p>换个筛选条件或关键词试试。</p></div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>用户</th><th>文件</th><th>目标</th><th>方块数</th><th>积分</th><th>预览</th><th>机器人</th><th>状态</th><th>创建时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $t) { $sm = task_status_meta($t['status']); ?>
        <tr>
          <td>#<?php echo (int)$t['id']; ?></td>
          <td><?php echo h($t['username']); ?></td>
          <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
          <td class="nowrap"><code><?php echo h($t['target']); ?></code></td>
          <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
          <td><?php echo $t['points_cost'] > 0 ? (int)$t['points_cost'] . (!empty($t['refunded']) ? ' <span class="muted small">已退</span>' : '') : '-'; ?></td>
          <td><?php echo !empty($t['has_preview']) ? '<span class="badge badge-green">有</span>' : '<span class="muted">-</span>'; ?></td>
          <td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '-'; ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td class="nowrap"><?php echo fmt_time($t['created_at']); ?></td>
          <td class="nowrap"><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_task', array('id' => (int)$t['id']))); ?>">详情 →</a></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php admin_layout_footer(); ?>
