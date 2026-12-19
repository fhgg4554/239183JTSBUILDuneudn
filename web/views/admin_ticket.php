<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$id = (int)get_val('id', '0');
$t = find_ticket($id);
$pageTitle = '处理工单';
layout_header('处理工单', 'admin');
echo admin_nav('admin_tickets');
if (!$t) {
    echo '<div class="card center-card"><h1>工单不存在</h1><p><a class="btn btn-primary" href="' . h(page_url('admin_tickets')) . '">返回工单列表</a></p></div>';
    layout_footer();
    exit;
}
$sm = ticket_status_meta($t['status']);
?>
<div class="page-head">
  <div>
    <a class="back" href="<?php echo h(page_url('admin_tickets')); ?>">← 工单管理</a>
    <h1>#<?php echo (int)$t['id']; ?> <?php echo h($t['title']); ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted">用户 <?php echo h($t['username']); ?> · <?php echo h($t['category']); ?> · <?php echo h($t['priority']); ?> · 创建于 <?php echo fmt_time($t['created_at']); ?></p>
  </div>
</div>

<div class="card">
  <h2>对话记录</h2>
  <div class="thread">
    <?php foreach ($t['messages'] as $m) { ?>
      <div class="msg <?php echo $m['from'] === 'admin' ? 'msg-admin' : 'msg-user'; ?>">
        <div class="msg-meta">
          <b><?php echo h($m['name']); ?></b>
          <span class="msg-role"><?php echo $m['from'] === 'admin' ? '客服' : '用户'; ?></span>
          <span class="muted small"><?php echo fmt_time($m['at'], 'Y-m-d H:i:s'); ?></span>
        </div>
        <div class="msg-body"><?php echo nl2br(h($m['text'])); ?></div>
      </div>
    <?php } ?>
  </div>
</div>

<div class="card">
  <h2>回复 / 处理</h2>
  <form method="post" action="index.php?p=admin_ticket&id=<?php echo (int)$t['id']; ?>" class="form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="admin_ticket_reply">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <label class="field">
      <span>回复内容（可留空，仅改状态）</span>
      <textarea name="content" rows="5" placeholder="回复用户…"></textarea>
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
  <p class="muted small">如果需要给用户调整积分，请到「用户管理」里操作（积分调整会写入流水）。</p>
</div>
<?php layout_footer(); ?>
