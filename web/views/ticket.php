<?php
/**
 * JTS Build Web —— 工单详情与回复
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$id = (int)get_val('id', '0');
$t = find_ticket($id);
$pageTitle = '工单详情';
layout_header('工单详情', 'tickets');
if (!$t || !ticket_visible_on($t, 'user') || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
    echo '<div class="card center-card"><div class="empty"><div class="empty-ico">✕</div><h1>工单不存在</h1><p class="muted">该工单不存在、已在本端删除，或者不属于当前账号。</p><p><a class="btn btn-primary" href="' . h(page_url('tickets')) . '">返回工单中心</a></p></div></div>';
    layout_footer();
    exit;
}
$sm = ticket_status_meta($t['status']);
$isAdmin = is_admin();
$actionUrl = page_url('ticket', array('id' => (int)$t['id']));
?>
<div class="page-head anim-up">
  <div>
    <a class="back" href="<?php echo h($isAdmin ? admin_url('admin_tickets') : page_url('tickets')); ?>">← 工单列表</a>
    <h1>#<?php echo (int)$t['id']; ?> <?php echo h($t['title']); ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted">提交人 <?php echo h($t['username']); ?> · <?php echo h($t['category']); ?> · <?php echo h($t['priority']); ?> · 创建于 <?php echo fmt_time($t['created_at']); ?></p>
  </div>
</div>

<div class="card anim-up" data-reveal>
  <h2>对话记录</h2>
  <div class="thread">
    <?php foreach ($t['messages'] as $m) { ?>
      <div class="msg <?php echo $m['from'] === 'admin' ? 'msg-admin' : 'msg-user'; ?>">
        <div class="msg-avatar"><?php echo h(u_sub((string)$m['name'], 0, 1)); ?></div>
        <div class="msg-main">
          <div class="msg-meta">
            <b><?php echo h($m['name']); ?></b>
            <span class="msg-role"><?php echo $m['from'] === 'admin' ? '客服' : '用户'; ?></span>
            <span class="muted small"><?php echo fmt_time($m['at'], 'Y-m-d H:i:s'); ?></span>
          </div>
          <div class="msg-body"><?php echo nl2br(h($m['text'])); ?></div>
        </div>
      </div>
    <?php } ?>
  </div>
</div>

<?php if ($t['status'] !== 'closed' || $isAdmin) { ?>
<div class="card anim-up" data-reveal>
  <h2><?php echo $isAdmin ? '回复用户' : '追加回复'; ?></h2>
  <form method="post" action="<?php echo h($actionUrl); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="<?php echo $isAdmin ? 'admin_ticket_reply' : 'ticket_reply'; ?>">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <label class="field">
      <span>回复内容</span>
      <textarea name="content" rows="4" required maxlength="2000" placeholder="输入回复内容…"></textarea>
    </label>
    <div class="form-row">
      <?php if ($isAdmin) { ?>
      <label class="field">
        <span>工单状态</span>
        <select name="status">
          <option value="">保持当前（<?php echo h($sm[0]); ?>）</option>
          <option value="open">待处理</option>
          <option value="processing">处理中</option>
          <option value="closed">已关闭</option>
        </select>
      </label>
      <?php } ?>
      <label class="field field-btn">
        <span>&nbsp;</span>
        <button class="btn btn-primary" type="submit">发送回复</button>
      </label>
    </div>
  </form>
  <?php if ($t['status'] !== 'closed') { ?>
  <form method="post" action="<?php echo h($actionUrl); ?>" class="inline-form mt-16" data-confirm="确定关闭这个工单吗？" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="ticket_close">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <button class="btn btn-ghost" type="submit">关闭工单</button>
    <span class="muted small">关闭后如仍需咨询，请新建工单。</span>
  </form>
  <?php } ?>
</div>
<?php } else { ?>
<div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">该工单已关闭，如需继续咨询请新建工单。</span></div>
<?php } ?>
<?php layout_footer(); ?>
