<?php
/**
 * JTS Build Admin —— 工单列表
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('工单处理', 'admin_tickets');

$f = get_val('status', 'all');
$fmap = array('all' => '全部', 'open' => '待处理', 'processing' => '处理中', 'closed' => '已关闭');
if (!isset($fmap[$f])) {
    $f = 'all';
}
$all = array_reverse(tickets_all());
$list = array();
foreach ($all as $t) {
    if ($f !== 'all' && $t['status'] !== $f) {
        continue;
    }
    $list[] = $t;
}
$pg = paginate($list, max(1, (int)get_val('page', '1')), 20, admin_url('admin_tickets', array('status' => $f === 'all' ? '' : $f)));
?>
<div class="admin-page-head">
  <div>
    <h1>工单处理</h1>
    <p class="muted">共 <?php echo count($all); ?> 个工单，当前筛选 <?php echo count($list); ?> 个。点击工单查看对话并回复用户。</p>
  </div>
</div>

<div class="card" data-reveal>
  <div class="tabs">
    <?php foreach ($fmap as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(admin_url('admin_tickets', array('status' => $k === 'all' ? '' : $k))); ?>"><?php echo h($label); ?></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty"><div class="empty-ico">✉</div><b>暂无工单</b><p>当前筛选条件下没有工单。</p></div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>用户</th><th>标题</th><th>分类</th><th>优先级</th><th>状态</th><th>对话</th><th>更新时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $t) { $sm = ticket_status_meta($t['status']); ?>
        <tr>
          <td>#<?php echo (int)$t['id']; ?></td>
          <td><?php echo h($t['username']); ?></td>
          <td><a href="<?php echo h(admin_url('admin_ticket', array('id' => (int)$t['id']))); ?>"><?php echo h($t['title']); ?></a></td>
          <td><?php echo h($t['category']); ?></td>
          <td><?php echo $t['priority'] === '紧急' ? '<span class="badge badge-red">紧急</span>' : '<span class="badge badge-gray">普通</span>'; ?></td>
          <td><?php echo badge($sm[0], $sm[1]); ?></td>
          <td><?php echo count($t['messages']); ?> 条</td>
          <td class="nowrap"><?php echo fmt_time($t['updated_at']); ?></td>
          <td class="nowrap"><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_ticket', array('id' => (int)$t['id']))); ?>">处理 →</a></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php admin_layout_footer(); ?>
