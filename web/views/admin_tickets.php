<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '工单管理';
layout_header('工单管理', 'admin');
echo admin_nav('admin_tickets');

$f = get_val('status', 'all');
$filters = array('all' => '全部', 'open' => '待处理', 'processing' => '处理中', 'closed' => '已关闭');
$rows = array();
foreach (array_reverse(tickets_all()) as $t) {
    if ($f !== 'all' && $t['status'] !== $f) {
        continue;
    }
    $rows[] = $t;
}
$pg = paginate($rows, (int)get_val('page', '1'), 20, page_url('admin_tickets', array('status' => $f === 'all' ? '' : $f)));
?>
<div class="card">
  <div class="card-head"><h2>工单列表（<?php echo count($rows); ?>）</h2></div>
  <div class="tabs">
    <?php foreach ($filters as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(page_url('admin_tickets', array('status' => $k === 'all' ? '' : $k))); ?>"><?php echo h($label); ?></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">没有工单。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>用户</th><th>标题</th><th>分类</th><th>优先级</th><th>状态</th><th>消息</th><th>更新时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $t) { $sm = ticket_status_meta($t['status']); ?>
        <tr>
          <td>#<?php echo (int)$t['id']; ?></td>
          <td><?php echo h($t['username']); ?></td>
          <td><a href="<?php echo h(page_url('admin_ticket', array('id' => $t['id']))); ?>"><?php echo h($t['title']); ?></a></td>
          <td><?php echo h($t['category']); ?></td>
          <td><?php echo $t['priority'] === '紧急' ? '<span class="badge badge-red">紧急</span>' : '普通'; ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td><?php echo count($t['messages']); ?></td>
          <td class="nowrap"><?php echo fmt_time($t['updated_at']); ?></td>
          <td><a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('admin_ticket', array('id' => $t['id']))); ?>">处理</a></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php layout_footer(); ?>
