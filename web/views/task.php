<?php
/**
 * JTS Build Web —— 导入任务详情（解析结果、建筑预览、确认导入、进度）
 * v1.1.6：错误日志 / 详细错误信息仅在管理后台可见；用户端仅显示错误提示与反馈工单入口。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$id = (int)get_val('id', '0');
$t = find_task($id);
$pageTitle = '导入任务 #' . $id;
define('JTS_PAGE_PREVIEW', true);
layout_header($pageTitle, 'tasks');

if (!$t || !task_visible_on($t, 'user') || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
    echo '<div class="card center-card"><div class="empty"><div class="empty-ico">✕</div><h1>任务不存在</h1><p class="muted">该导入任务不存在、已在本端删除，或者不属于当前账号。</p><p><a class="btn btn-primary" href="' . h(page_url('tasks')) . '">返回我的导入</a></p></div></div>';
    layout_footer();
    exit;
}
$sm = task_status_meta($t['status']);
$autoRefresh = in_array($t['status'], array('pending_parse', 'parsing', 'queued', 'running'), true);
$isOwner = ((int)$t['user_id'] === (int)$u['id']);
$p = price_config();
$owner = find_user($t['user_id']);
$canCancel = in_array($t['status'], array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued'), true) && ($isOwner || is_admin());
$bots = bots_all();
$hasPreview = !empty($t['has_preview']);
$ticketUrl = page_url('ticket_new', array('task_id' => (int)$t['id']));
?>
<div class="page-head anim-up">
  <div>
    <a class="back" href="<?php echo h(page_url('tasks')); ?>">← 我的导入</a>
    <h1>导入任务 #<?php echo (int)$t['id']; ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted"><span class="ellipsis-inline"><?php echo h($t['orig_name']); ?></span> · 创建于 <?php echo fmt_time($t['created_at']); ?><?php if (!$isOwner) { ?> · 用户：<?php echo h($t['username']); ?><?php } ?></p>
  </div>
  <?php if ($autoRefresh) { ?><div class="hint-live" data-auto-refresh="5000"><span class="spin-dot"></span>页面每 5 秒自动刷新</div><?php } ?>
</div>

<?php if (in_array($t['status'], array('running', 'queued'), true)) { ?>
<div class="card anim-up" data-reveal>
  <div class="progress-info">
    <b><?php echo $t['status'] === 'running' ? '机器人正在导入…' : '已进入队列，等待机器人执行…'; ?></b>
    <span><?php echo $t['message'] !== '' ? h($t['message']) : ''; ?></span>
  </div>
  <div class="progress"><div class="progress-bar progress-anim" style="width: <?php echo max(2, min(100, (int)$t['progress'])); ?>%"></div></div>
  <p class="muted small">目标 <code><?php echo h($t['target']); ?></code> · 坐标 (<?php echo (int)$t['x']; ?>, <?php echo (int)$t['y']; ?>, <?php echo (int)$t['z']; ?>) · 机器人 <?php echo h($t['bot_name']); ?></p>
</div>
<?php } ?>

<?php if ($hasPreview) { ?>
<div class="card preview-card anim-up" data-reveal>
  <div class="card-head">
    <h2>建筑预览</h2>
    <span class="muted small">由解析结果自动生成<?php if ($t['width'] > 0) { ?> · <?php echo (int)$t['width']; ?> × <?php echo (int)$t['height']; ?> × <?php echo (int)$t['length']; ?><?php } ?></span>
  </div>
  <div class="preview-mount" data-preview data-src="<?php echo h(base_path() . '/preview.php?id=' . (int)$t['id']); ?>" data-height="480">
    <div class="preview-skeleton"><span class="sk-shimmer"></span><span class="sk-text">正在加载建筑预览…</span></div>
  </div>
</div>
<?php } elseif (in_array($t['status'], array('pending_parse', 'parsing'), true)) { ?>
<div class="card preview-card preview-waiting anim-up" data-reveal>
  <div class="card-head"><h2>建筑预览</h2><span class="muted small">解析完成后自动生成</span></div>
  <div class="preview-skeleton"><span class="sk-shimmer"></span><span class="sk-text">正在解析文件，稍后这里会出现顶视平面图与 2.5D 立体预览…</span></div>
</div>
<?php } ?>

<div class="detail-grid">
  <div class="card anim-up" data-reveal>
    <h2>文件与解析结果</h2>
    <table class="kv">
      <tr><th>文件名</th><td><?php echo h($t['orig_name']); ?> <span class="muted small">（<?php echo fmt_size($t['size']); ?>）</span></td></tr>
      <tr>
        <th>方块数</th>
        <td>
          <?php if ($t['blocks'] > 0) { ?>
            <b class="big-num"><?php echo fmt_num($t['blocks']); ?></b> 个非空气方块
          <?php } elseif (in_array($t['status'], array('pending_parse', 'parsing'), true)) { ?>
            <span class="muted">等待解析…</span>
          <?php } else { ?>
            <span class="muted">-</span>
          <?php } ?>
        </td>
      </tr>
      <?php if ($t['blocks'] > 0) { ?>
      <tr><th>建筑尺寸</th><td><?php echo (int)$t['width']; ?> × <?php echo (int)$t['height']; ?> × <?php echo (int)$t['length']; ?>（X × Y × Z）</td></tr>
      <?php if ($t['format'] !== '') { ?><tr><th>格式</th><td class="small"><?php echo h($t['format']); ?></td></tr><?php } ?>
      <?php } ?>
    </table>
    <?php if ($t['status'] === 'parse_failed') { ?>
      <div class="error-box">解析失败：文件可能已损坏、格式不受支持，或 .mcworld 文件名缺少区域标记。详细错误信息仅管理员可见，如需协助请提交工单反馈任务编号 #<?php echo (int)$t['id']; ?>。</div>
      <div class="inline-form mt-16">
        <a class="btn btn-soft" href="<?php echo h($ticketUrl); ?>">提交工单反馈 →</a>
        <?php if ($isOwner) { ?>
        <form method="post" action="<?php echo h(page_url('task', array('id' => (int)$t['id']))); ?>" class="inline-form" data-single-submit>
          <?php echo csrf_field(); ?>
          <input type="hidden" name="act" value="task_reparse">
          <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
          <button class="btn btn-primary" type="submit">重新解析</button>
        </form>
        <?php } ?>
      </div>
    <?php } ?>
  </div>

  <div class="card anim-up" style="--d:80ms" data-reveal>
    <h2>导入设置</h2>
    <table class="kv">
      <tr><th>目标服务器</th><td><b><?php echo h(target_mode_label($t['target_mode'])); ?></b> <code><?php echo h($t['target']); ?></code></td></tr>
      <tr><th>放置坐标</th><td><?php echo (int)$t['x']; ?>, <?php echo (int)$t['y']; ?>, <?php echo (int)$t['z']; ?></td></tr>
      <tr><th>机器人</th><td><?php echo $t['bot_name'] !== '' ? h($t['bot_name']) : '<span class="muted">未选择</span>'; ?></td></tr>
      <tr><th>密码</th><td><?php echo $t['password'] !== '' ? '已设置（' . strlen($t['password']) . ' 位）' : '<span class="muted">未设置</span>'; ?></td></tr>
      <?php if (!$isOwner) { ?><tr><th>下单用户</th><td><?php echo h($t['username']); ?>（余额 <?php echo $owner ? fmt_num($owner['points']) : '-'; ?>）</td></tr><?php } ?>
      <tr><th>时间线</th><td class="small">
        创建 <?php echo fmt_time($t['created_at'], 'm-d H:i:s'); ?><br>
        <?php if ($t['parsed_at'] > 0) { ?>解析 <?php echo fmt_time($t['parsed_at'], 'm-d H:i:s'); ?><br><?php } ?>
        <?php if ($t['started_at'] > 0) { ?>开始导入 <?php echo fmt_time($t['started_at'], 'm-d H:i:s'); ?><br><?php } ?>
        <?php if ($t['finished_at'] > 0) { ?>结束 <?php echo fmt_time($t['finished_at'], 'm-d H:i:s'); ?><?php } ?>
      </td></tr>
    </table>
  </div>
</div>

<?php if ($t['status'] === 'awaiting_confirm') { ?>
<?php
$cost = calc_points((int)$t['blocks']);
if ($isOwner && $owner) { $balance = (int)$owner['points']; } else { $balance = (int)$u['points']; }
?>
<div class="card confirm-card anim-up" data-reveal>
  <h2>确认导入</h2>
  <div class="confirm-fee">
    <div>
      <div class="fee-label">本次应付积分</div>
      <div class="fee-value"><?php echo (int)$cost; ?> <small>积分</small></div>
    </div>
    <div class="fee-detail">
      <div><?php echo h(price_breakdown((int)$t['blocks'], $p)); ?></div>
      <div class="muted small">当前积分余额：<?php echo fmt_num($balance); ?><?php if ($isOwner && (int)$u['points'] < $cost) { ?> · <span class="text-red">余额不足，请先<a href="<?php echo h(page_url('redeem')); ?>">兑换激活码</a></span><?php } ?></div>
    </div>
  </div>
  <?php if ($isOwner) { ?>
  <?php if ((int)$u['points'] < $cost) { ?>
    <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">积分不足，无法确认。本次需要 <?php echo (int)$cost; ?> 积分，当前余额 <?php echo (int)$u['points']; ?> 积分。</span></div>
    <a class="btn btn-primary" href="<?php echo h(page_url('redeem')); ?>">去兑换激活码 →</a>
  <?php } else { ?>
  <form method="post" action="<?php echo h(page_url('task', array('id' => (int)$t['id']))); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="task_confirm">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <div class="form-row">
      <label class="field">
        <span>目标服务器</span>
        <input type="text" name="target" value="<?php echo h($t['target']); ?>" required maxlength="24">
        <small class="hint"># 后接 8 位租赁服号；@ 后接联机大厅 3～10 位数字房间号（例如 <code>@12345</code>、<code>@123456</code>）</small>
      </label>
      <label class="field">
        <span>密码（没密码留空）</span>
        <input type="text" name="server_pass" value="<?php echo h($t['password']); ?>" maxlength="64" autocomplete="off">
      </label>
    </div>
    <div class="form-row form-row-3">
      <label class="field"><span>X 坐标</span><input type="text" name="x" value="<?php echo (int)$t['x']; ?>" inputmode="numeric" maxlength="12"></label>
      <label class="field"><span>Y 坐标</span><input type="text" name="y" value="<?php echo (int)$t['y']; ?>" inputmode="numeric" maxlength="12"></label>
      <label class="field"><span>Z 坐标</span><input type="text" name="z" value="<?php echo (int)$t['z']; ?>" inputmode="numeric" maxlength="12"></label>
    </div>
    <div class="field">
      <span>选择机器人</span>
      <?php if (count($bots) === 0) { ?>
        <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">目前没有可用机器人，请联系管理员。</span></div>
      <?php } else { ?>
      <div class="bot-pick">
        <?php foreach ($bots as $b) {
            $bst = bot_state($b);
            $bsm = bot_state_meta($bst, true);
            $dis = ($bst === 'busy' || $bst === 'disabled' || $bst === 'verify');
            ?>
          <label class="bot-option<?php echo $dis ? ' disabled' : ''; ?>">
            <input type="radio" name="bot_id" value="<?php echo (int)$b['id']; ?>" <?php echo ((int)$t['bot_id'] === (int)$b['id'] && !$dis) ? 'checked' : ''; ?> <?php echo $dis ? 'disabled' : ''; ?> required>
            <span class="bot-info"><b><?php echo h($b['name']); ?></b><small><?php echo h(bot_method_label($b['method'])); ?><?php echo $b['remark'] !== '' ? ' · ' . h($b['remark']) : ''; ?></small></span>
            <span class="badge badge-<?php echo h($bsm[1]); ?>"><?php echo h($bsm[0]); ?></span>
          </label>
        <?php } ?>
      </div>
      <?php } ?>
    </div>
    <button class="btn btn-primary btn-lg btn-glow" type="submit">确认导入并扣除 <?php echo (int)$cost; ?> 积分 <span class="arrow">→</span></button>
  </form>
  <?php } ?>
  <?php } else { ?>
    <p class="muted">这是其它用户的任务，只有任务所属用户可以确认导入。</p>
  <?php } ?>
</div>
<?php } ?>

<?php if ($t['status'] === 'success') { ?>
<div class="card result-card result-ok anim-up" data-reveal>
  <div class="result-ico">✓</div>
  <div>
    <h2>导入完成</h2>
    <p>机器人已在 <?php echo h(target_mode_label($t['target_mode'])); ?> <code><?php echo h($t['target']); ?></code> 完成导入，共 <?php echo fmt_num($t['blocks']); ?> 个方块。</p>
  </div>
</div>
<?php } elseif ($t['status'] === 'failed') { ?>
<div class="card result-card result-fail anim-up" data-reveal>
  <div class="result-ico">!</div>
  <div>
    <h2>导入失败<?php echo !empty($t['refunded']) ? '（积分已退回）' : ''; ?></h2>
    <p>本次导入未能完成<?php echo !empty($t['refunded']) ? '，已扣除的积分已自动退回' : ''; ?>。详细错误信息仅管理员可见；如需协助，请提交工单反馈任务编号 #<?php echo (int)$t['id']; ?>。</p>
    <p class="mt-16"><a class="btn btn-soft" href="<?php echo h($ticketUrl); ?>">提交工单反馈 →</a></p>
  </div>
</div>
<?php } elseif ($t['status'] === 'cancelled') { ?>
<div class="card result-card anim-up" data-reveal>
  <div class="result-ico gray">−</div>
  <div>
    <h2>任务已取消<?php echo !empty($t['refunded']) ? '（积分已退回）' : ''; ?></h2>
    <p class="muted">该任务已取消，如已扣除积分将自动退回。</p>
  </div>
</div>
<?php } ?>

<div class="action-row">
  <?php if ($canCancel) { ?>
  <form method="post" action="<?php echo h(page_url('task', array('id' => (int)$t['id']))); ?>" data-confirm="确定取消这个任务吗？已扣除的积分会退回。已上传的文件与预览将被删除。" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="task_cancel">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <button class="btn btn-danger" type="submit">取消任务<?php echo (int)$t['points_paid'] > 0 ? '并退回 ' . (int)$t['points_paid'] . ' 积分' : ''; ?></button>
  </form>
  <?php } ?>
  <a class="btn btn-ghost" href="<?php echo h($ticketUrl); ?>">反馈工单</a>
  <a class="btn btn-ghost" href="<?php echo h(page_url('lobby')); ?>">再导一个</a>
  <?php if (is_admin()) { ?><a class="btn btn-ghost" href="<?php echo h(admin_url('admin_task', array('id' => (int)$t['id']))); ?>">管理视角</a><?php } ?>
</div>
<?php layout_footer(); ?>
