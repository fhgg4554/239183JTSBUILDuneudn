<?php
/**
 * JTS Build Web —— 工单中心列表
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$pageTitle = '工单中心';
layout_header('工单中心', 'tickets');
$mine = array();
// 用户端已删除的工单不在本端列表出现（管理端删除不影响用户端可见性）
foreach (array_reverse(tickets_all()) as $t) {
    if ((int)$t['user_id'] === (int)$u['id'] && ticket_visible_on($t, 'user')) {
        $mine[] = $t;
    }
}
?>
<div class="page-head anim-up">
  <div>
    <span class="eyebrow">支持</span>
    <h1>工单中心</h1>
    <p class="muted">遇到导入失败、积分或机器人异常，提交工单后管理员会在后台回复。</p>
  </div>
  <div class="page-head-side">
    <a class="btn btn-primary btn-glow" href="<?php echo h(page_url('ticket_new')); ?>">+ 提交工单</a>
  </div>
</div>

<div class="card anim-up" data-reveal>
  <div class="card-head"><h2>我的工单（<?php echo count($mine); ?>）</h2></div>
  <?php if (count($mine) === 0) { ?>
    <div class="empty"><div class="empty-ico">✉</div><b>还没有工单</b><p>提交一个工单，描述你遇到的问题，我们会尽快处理。</p></div>
  <?php } else { ?>
  <form method="post" action="<?php echo h(page_url('tickets')); ?>" data-bulk-form data-bulk-confirm="确定删除选中的 {n} 条工单记录吗？删除后仅本端「我的工单」不再显示；管理员端仍保留记录，两端都删除后才会从系统永久移除。">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="ticket_bulk_delete">
    <div class="bulk-bar">
      <button class="btn btn-danger btn-sm" type="submit" data-bulk-submit>删除选中</button>
      <span class="muted small" data-check-count>已选 0 项</span>
      <span class="muted small">删除后仅本端不再显示；管理端与用户端都删除同一记录后才会永久移除。</span>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th class="col-check"><input type="checkbox" data-check-all aria-label="全选本页工单"></th><th>#</th><th>标题</th><th>分类</th><th>状态</th><th>回复</th><th>更新时间</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($mine as $t) {
            $sm = ticket_status_meta($t['status']);
            ?>
          <tr>
            <td class="col-check"><input type="checkbox" name="ids[]" value="<?php echo (int)$t['id']; ?>" data-check-item aria-label="选择工单 #<?php echo (int)$t['id']; ?>"></td>
            <td>#<?php echo (int)$t['id']; ?></td>
            <td><a href="<?php echo h(page_url('ticket', array('id' => $t['id']))); ?>"><?php echo h($t['title']); ?></a><?php if ($t['priority'] === '紧急') { ?> <span class="badge badge-red">紧急</span><?php } ?></td>
            <td><?php echo h($t['category']); ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
            <td><?php echo count($t['messages']); ?></td>
            <td class="nowrap"><?php echo fmt_time($t['updated_at']); ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('ticket', array('id' => $t['id']))); ?>">查看 →</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  </form>
  <?php } ?>
</div>
<?php layout_footer(); ?>
