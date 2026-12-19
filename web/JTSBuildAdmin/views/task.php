<?php
/**
 * JTS Build Admin —— 任务详情（管理视角）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
define('JTS_PAGE_PREVIEW', true);
admin_layout_header('任务详情', 'admin_tasks');

$id = (int)get_val('id', '0');
$t = find_task($id);
if (!$t || !task_visible_on($t, 'admin')) {
    echo '<div class="card"><div class="empty"><div class="empty-ico">✕</div><b>任务不存在</b><p>该导入任务可能已被删除，或已在管理端删除（用户端仍保留时不会在管理端显示）。</p><p><a class="btn btn-primary" href="' . h(admin_url('admin_tasks')) . '">返回任务列表</a></p></div></div>';
    admin_layout_footer();
    exit;
}
$sm = task_status_meta($t['status']);
$owner = find_user($t['user_id']);
$canRequeue = in_array($t['status'], array('pending_parse', 'parsing', 'queued', 'running'), true);
$canCancel = in_array($t['status'], array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued'), true);
$hasPreview = !empty($t['has_preview']);
?>
<div class="admin-page-head">
  <div>
    <a class="back" href="<?php echo h(admin_url('admin_tasks')); ?>">← 任务列表</a>
    <h1>任务 #<?php echo (int)$t['id']; ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted"><?php echo h($t['orig_name']); ?> · 用户 <?php echo h($t['username']); ?><?php echo $owner ? '（余额 ' . fmt_num($owner['points']) . ' 积分）' : ''; ?> · 创建于 <?php echo fmt_time($t['created_at']); ?></p>
  </div>
  <div class="admin-head-actions">
    <a class="btn btn-ghost" href="<?php echo h(page_url('task', array('id' => (int)$t['id']))); ?>" target="_blank" rel="noopener">用户视角 ↗</a>
  </div>
</div>

<?php if ($canRequeue || $canCancel) { ?>
<div class="card admin-actions-card" data-reveal>
  <div class="admin-action-row">
    <?php if ($canRequeue) { ?>
    <form method="post" action="<?php echo h(admin_url('admin_task', array('id' => (int)$t['id']))); ?>" data-single-submit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_task_requeue">
      <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
      <button class="btn btn-soft" type="submit">重新排队（<?php echo $t['status'] === 'running' || $t['status'] === 'queued' ? '重新导入' : '重新解析'; ?>）</button>
    </form>
    <?php } ?>
    <?php if ($canCancel) { ?>
    <form method="post" action="<?php echo h(admin_url('admin_task', array('id' => (int)$t['id']))); ?>" data-confirm="确定由管理员取消任务 #<?php echo (int)$t['id']; ?> 吗？已扣积分将退回用户，上传文件与预览会被删除。" data-single-submit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_task_cancel">
      <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
      <button class="btn btn-danger" type="submit">取消任务并退款<?php echo (int)$t['points_paid'] > 0 && empty($t['refunded']) ? '（' . (int)$t['points_paid'] . ' 积分）' : ''; ?></button>
    </form>
    <?php } ?>
    <span class="muted small">重新排队会触发 GitHub Actions 唤醒（若已开启）；取消会同时删除上传文件与建筑预览。</span>
  </div>
</div>
<?php } ?>

<?php if ($hasPreview) { ?>
<div class="card preview-card" data-reveal>
  <div class="card-head"><h2>建筑预览</h2><span class="muted small"><?php echo (int)$t['width']; ?> × <?php echo (int)$t['height']; ?> × <?php echo (int)$t['length']; ?> · 由解析结果生成</span></div>
  <div class="preview-mount" data-preview data-src="<?php echo h(base_path() . '/preview.php?id=' . (int)$t['id']); ?>" data-height="460">
    <div class="preview-skeleton"><span class="sk-shimmer"></span><span class="sk-text">正在加载建筑预览…</span></div>
  </div>
</div>
<?php } ?>

<div class="admin-grid-2">
  <div class="card" data-reveal>
    <h2>文件与解析</h2>
    <table class="kv">
      <tr><th>文件名</th><td><?php echo h($t['orig_name']); ?> <span class="muted small">（<?php echo fmt_size($t['size']); ?>）</span></td></tr>
      <tr><th>方块数</th><td><?php echo $t['blocks'] > 0 ? '<b class="big-num">' . fmt_num($t['blocks']) . '</b> 个非空气方块' : '<span class="muted">-</span>'; ?></td></tr>
      <tr><th>建筑尺寸</th><td><?php echo $t['blocks'] > 0 ? (int)$t['width'] . ' × ' . (int)$t['height'] . ' × ' . (int)$t['length'] : '-'; ?></td></tr>
      <tr><th>格式</th><td><?php echo $t['format'] !== '' ? h($t['format']) : '-'; ?></td></tr>
      <tr><th>建筑预览</th><td><?php echo $hasPreview ? '<span class="badge badge-green">已生成</span> <span class="muted small">' . fmt_time($t['preview_at']) . '</span>' : '<span class="badge badge-gray">无</span>'; ?></td></tr>
      <?php if ($t['parse_error'] !== '') { ?><tr><th>解析错误</th><td><div class="error-box"><?php echo h($t['parse_error']); ?></div></td></tr><?php } ?>
      <tr><th>存储文件</th><td class="small"><code><?php echo h($t['file']); ?></code></td></tr>
    </table>
  </div>

  <div class="card" data-reveal>
    <h2>导入设置与计费</h2>
    <table class="kv">
      <tr><th>目标服务器</th><td><b><?php echo h(target_mode_label(isset($t['target_mode']) ? $t['target_mode'] : 'rental')); ?></b> <code><?php echo h($t['target']); ?></code></td></tr>
      <tr><th>放置坐标</th><td><?php echo (int)$t['x']; ?>, <?php echo (int)$t['y']; ?>, <?php echo (int)$t['z']; ?></td></tr>
      <tr><th>机器人</th><td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '<span class="muted">未选择</span>'; ?> <span class="muted small">#<?php echo (int)$t['bot_id']; ?></span></td></tr>
      <tr><th>密码</th><td><?php echo $t['password'] !== '' ? '已设置（' . strlen($t['password']) . ' 位）' : '<span class="muted">未设置</span>'; ?></td></tr>
      <tr><th>费用</th><td>应付 <b><?php echo (int)$t['points_cost']; ?></b> 积分 · 已扣 <b><?php echo (int)$t['points_paid']; ?></b> 积分 <?php echo !empty($t['refunded']) ? '<span class="badge badge-green">已退款</span>' : ''; ?></td></tr>
      <tr><th>时间线</th><td class="small">
        创建 <?php echo fmt_time($t['created_at'], 'm-d H:i:s'); ?><br>
        <?php if ($t['parsed_at'] > 0) { ?>解析 <?php echo fmt_time($t['parsed_at'], 'm-d H:i:s'); ?><br><?php } ?>
        <?php if ($t['started_at'] > 0) { ?>开始 <?php echo fmt_time($t['started_at'], 'm-d H:i:s'); ?><br><?php } ?>
        <?php if ($t['finished_at'] > 0) { ?>结束 <?php echo fmt_time($t['finished_at'], 'm-d H:i:s'); ?><?php } ?>
      </td></tr>
    </table>
  </div>
</div>

<?php if ($t['message'] !== '') { ?>
<div class="card" data-reveal><h2>最新消息</h2><p><?php echo h($t['message']); ?></p></div>
<?php } ?>
<?php if ($t['log'] !== '') { ?>
<div class="card" data-reveal><h2>运行日志</h2><pre class="log-box"><?php echo h($t['log']); ?></pre></div>
<?php } ?>
<?php admin_layout_footer(); ?>
