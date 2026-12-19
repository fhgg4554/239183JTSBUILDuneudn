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
foreach (array_reverse(tickets_all()) as $t) {
    if ((int)$t['user_id'] === (int)$u['id']) {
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
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>标题</th><th>分类</th><th>状态</th><th>回复</th><th>更新时间</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($mine as $t) {
          $sm = ticket_status_meta($t['status']);
          ?>
        <tr>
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
  <?php } ?>
</div>
<?php layout_footer(); ?>
