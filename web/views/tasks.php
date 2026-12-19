<?php
/**
 * JTS Build Web —— 我的导入列表
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$pageTitle = '我的导入';
layout_header('我的导入', 'tasks');

$f = get_val('status', 'all');
$filters = array(
    'all' => '全部',
    'pending' => '解析中 / 失败',
    'awaiting_confirm' => '待确认',
    'active' => '进行中',
    'success' => '已完成',
    'failed' => '失败 / 取消',
);
if (!isset($filters[$f])) {
    $f = 'all';
}
$counts = array_fill_keys(array_keys($filters), 0);
$my = array();
// 用户端已删除的任务不在本端列表出现（管理端删除不影响用户端可见性）
foreach (array_reverse(tasks_all()) as $t) {
    if ((int)$t['user_id'] !== (int)$u['id'] || !task_visible_on($t, 'user')) {
        continue;
    }
    $st = $t['status'];
    $counts['all']++;
    if (in_array($st, array('pending_parse', 'parsing', 'parse_failed'), true)) { $counts['pending']++; }
    if ($st === 'awaiting_confirm') { $counts['awaiting_confirm']++; }
    if (in_array($st, array('queued', 'running'), true)) { $counts['active']++; }
    if ($st === 'success') { $counts['success']++; }
    if (in_array($st, array('failed', 'cancelled'), true)) { $counts['failed']++; }
    if ($f === 'pending' && !in_array($st, array('pending_parse', 'parsing', 'parse_failed'), true)) { continue; }
    if ($f === 'awaiting_confirm' && $st !== 'awaiting_confirm') { continue; }
    if ($f === 'active' && !in_array($st, array('queued', 'running'), true)) { continue; }
    if ($f === 'success' && $st !== 'success') { continue; }
    if ($f === 'failed' && !in_array($st, array('failed', 'cancelled'), true)) { continue; }
    $my[] = $t;
}
$pg = paginate($my, (int)get_val('page', '1'), 15, page_url('tasks', array('status' => $f === 'all' ? '' : $f)));
?>
<div class="page-head anim-up">
  <div>
    <span class="eyebrow">任务记录</span>
    <h1>我的导入</h1>
    <p class="muted">查看每一次上传的解析结果、建筑预览与导入进度。</p>
  </div>
  <div class="page-head-side">
    <a class="btn btn-primary btn-glow" href="<?php echo h(page_url('lobby')); ?>">+ 新建导入</a>
  </div>
</div>

<div class="card anim-up" data-reveal>
  <div class="tabs">
    <?php foreach ($filters as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(page_url('tasks', array('status' => $k === 'all' ? '' : $k))); ?>"><?php echo h($label); ?><span class="tab-count"><?php echo (int)$counts[$k]; ?></span></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">
      <div class="empty-ico">◫</div>
      <b>这里还没有记录</b>
      <p><?php echo $f === 'all' ? '去导入大厅上传第一个建筑文件吧。' : '当前筛选条件下没有任务，换个分类看看。'; ?></p>
    </div>
  <?php } else { ?>
  <form method="post" action="<?php echo h(page_url('tasks')); ?>" data-bulk-form data-bulk-confirm="确定删除选中的 {n} 条任务记录吗？删除后仅本端「我的导入」不再显示；管理员端仍保留记录，两端都删除后才会从系统永久移除。">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="task_bulk_delete">
    <input type="hidden" name="back_status" value="<?php echo h($f === 'all' ? '' : $f); ?>">
    <div class="bulk-bar">
      <button class="btn btn-danger btn-sm" type="submit" data-bulk-submit>删除选中</button>
      <span class="muted small" data-check-count>已选 0 项</span>
      <span class="muted small">删除后仅本端不再显示；管理端与用户端都删除同一记录后才会永久移除。</span>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th class="col-check"><input type="checkbox" data-check-all aria-label="全选本页任务"></th><th>#</th><th>文件</th><th>目标</th><th>方块数</th><th>积分</th><th>机器人</th><th>状态</th><th>创建时间</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pg['rows'] as $t) {
            $sm = task_status_meta($t['status']);
            ?>
          <tr>
            <td class="col-check"><input type="checkbox" name="ids[]" value="<?php echo (int)$t['id']; ?>" data-check-item aria-label="选择任务 #<?php echo (int)$t['id']; ?>"></td>
            <td><span class="id-link">#<?php echo (int)$t['id']; ?></span></td>
            <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
            <td class="nowrap"><code><?php echo h($t['target']); ?></code></td>
            <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?><?php if (!empty($t['has_preview'])) { ?> <span class="mini-tag">预览</span><?php } ?></td>
            <td><?php echo $t['points_cost'] > 0 ? (int)$t['points_cost'] : '-'; ?><?php echo !empty($t['refunded']) ? ' <span class="muted small">已退</span>' : ''; ?></td>
            <td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '-'; ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
            <td class="nowrap"><?php echo fmt_time($t['created_at']); ?></td>
            <td class="nowrap"><a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('task', array('id' => $t['id']))); ?>">详情 →</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  </form>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php layout_footer(); ?>
