<?php
/**
 * JTS Build Admin —— 工单详情与回复
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('工单详情', 'admin_tickets');

$id = (int)get_val('id', '0');
$t = find_ticket($id);
if (!$t || !ticket_visible_on($t, 'admin')) {
    echo '<div class="card"><div class="empty"><div class="empty-ico">✕</div><b>工单不存在</b><p>该工单可能已被删除，或已在管理端删除（用户端仍保留时不会在管理端显示）。</p><p><a class="btn btn-primary" href="' . h(admin_url('admin_tickets')) . '">返回工单列表</a></p></div></div>';
    admin_layout_footer();
    exit;
}
$sm = ticket_status_meta($t['status']);
$owner = find_user($t['user_id']);
?>
<div class="admin-page-head">
  <div>
    <a class="back" href="<?php echo h(admin_url('admin_tickets')); ?>">← 工单列表</a>
    <h1>#<?php echo (int)$t['id']; ?> <?php echo h($t['title']); ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted">提交人 <?php echo h($t['username']); ?><?php echo $owner ? '（积分 ' . fmt_num($owner['points']) . '）' : ''; ?> · <?php echo h($t['category']); ?> · <?php echo h($t['priority']); ?> · 创建于 <?php echo fmt_time($t['created_at']); ?></p>
  </div>
</div>

<div class="card" data-reveal>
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

<div class="card" data-reveal>
  <h2>回复用户 / 变更状态</h2>
  <form method="post" action="<?php echo h(admin_url('admin_ticket', array('id' => (int)$t['id']))); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_ticket_reply">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <label class="field">
      <span>回复内容（留空则只变更状态）</span>
      <textarea name="content" rows="5" maxlength="2000" placeholder="输入回复内容，用户会在前台工单里看到…"></textarea>
    </label>
    <div class="form-row">
      <label class="field">
        <span>工单状态</span>
        <select name="status">
          <option value="">保持当前（<?php echo h($sm[0]); ?>）</option>
          <option value="open">待处理</option>
          <option value="processing">处理中</option>
          <option value="closed">已关闭</option>
        </select>
      </label>
      <label class="field field-btn">
        <span>&nbsp;</span>
        <button class="btn btn-primary" type="submit">发送回复 / 保存</button>
      </label>
    </div>
  </form>
  <p class="muted small">回复后工单若为「待处理」会自动变为「处理中」；关闭后用户仍可新建工单继续咨询。</p>
</div>
<?php admin_layout_footer(); ?>
