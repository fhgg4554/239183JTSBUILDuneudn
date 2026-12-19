<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$id = (int)get_val('id', '0');
$t = find_task($id);
$pageTitle = '导入任务 #' . $id;
layout_header($pageTitle, 'tasks');

if (!$t || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
    echo '<div class="card center-card"><h1>任务不存在</h1><p class="muted">该导入任务不存在，或者不属于当前账号。</p><p><a class="btn btn-primary" href="' . h(page_url('tasks')) . '">返回我的导入</a></p></div>';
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
?>
<?php if ($autoRefresh) { ?>
<script>
setTimeout(function () { location.reload(); }, 5000);
</script>
<?php } ?>

<div class="page-head">
  <div>
    <a class="back" href="<?php echo h(page_url('tasks')); ?>">← 我的导入</a>
    <h1>导入任务 #<?php echo (int)$t['id']; ?> <?php echo badge($sm[0], $sm[1]); ?></h1>
    <p class="muted"><?php echo h($t['orig_name']); ?> · 创建于 <?php echo fmt_time($t['created_at']); ?><?php if (!$isOwner) { ?> · 用户：<?php echo h($t['username']); ?><?php } ?></p>
  </div>
  <?php if ($autoRefresh) { ?><div class="hint-live">页面每 5 秒自动刷新</div><?php } ?>
</div>

<?php if (in_array($t['status'], array('running', 'queued'), true)) { ?>
<div class="card">
  <div class="progress-info">
    <b><?php echo $t['status'] === 'running' ? '机器人正在导入…' : '已进入队列，等待机器人执行…'; ?></b>
    <span><?php echo $t['message'] !== '' ? h($t['message']) : ''; ?></span>
  </div>
  <div class="progress"><div class="progress-bar" style="width: <?php echo max(0, min(100, (int)$t['progress'])); ?>%"></div></div>
  <p class="muted small">目标 <?php echo h($t['target']); ?> · 坐标 (<?php echo (int)$t['x']; ?>, <?php echo (int)$t['y']; ?>, <?php echo (int)$t['z']; ?>) · 机器人 <?php echo h($t['bot_name']); ?></p>
</div>
<?php } ?>

<div class="detail-grid">
  <div class="card">
    <h2>文件与解析结果</h2>
    <table class="kv">
      <tr><th>文件名</th><td><?php echo h($t['orig_name']); ?> <span class="muted small">（<?php echo fmt_size($t['size']); ?>）</span></td></tr>
      <tr>
        <th>方块数</th>
        <td>
          <?php if ($t['blocks'] > 0) { ?>
            <b class="big-num"><?php echo fmt_num($t['blocks']); ?></b> 个非空气方块
          <?php } elseif (in_array($t['status'], array('pending_parse', 'parsing'), true)) { ?>
            <span class="muted">等待机器人执行器解析…</span>
          <?php } else { ?>
            <span class="muted">-</span>
          <?php } ?>
        </td>
      </tr>
      <?php if ($t['blocks'] > 0) { ?>
      <tr><th>建筑尺寸</th><td><?php echo (int)$t['width']; ?> × <?php echo (int)$t['height']; ?> × <?php echo (int)$t['length']; ?>（X × Y × Z）</td></tr>
      <?php if ($t['format'] !== '') { ?><tr><th>格式</th><td class="small"><?php echo h($t['format']); ?></td></tr><?php } ?>
      <?php } ?>
      <?php if ($t['parse_error'] !== '') { ?>
      <tr><th>解析错误</th><td><div class="error-box"><?php echo h($t['parse_error']); ?></div></td></tr>
      <?php } ?>
    </table>
    <?php if ($t['status'] === 'parse_failed') { ?>
      <form method="post" action="index.php?p=task&id=<?php echo (int)$t['id']; ?>" class="inline-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="task_reparse">
        <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
        <button class="btn btn-primary" type="submit">重新解析</button>
        <span class="muted small">常见原因：文件损坏 / 不是支持的格式 / .mcworld 文件名缺少区域标记。修好后重新上传，或点这里让机器人再试一次。</span>
      </form>
    <?php } ?>
  </div>

  <div class="card">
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
$enough = (int)$u['points'] >= $cost || !$isOwner;
if ($isOwner && $owner) { $balance = (int)$owner['points']; } else { $balance = (int)$u['points']; }
?>
<div class="card confirm-card">
  <h2>确认导入</h2>
  <div class="confirm-fee">
    <div>
      <div class="fee-label">本次应付积分</div>
      <div class="fee-value"><?php echo (int)$cost; ?> <small>积分</small></div>
    </div>
    <div class="fee-detail">
      <div><?php echo h(price_breakdown((int)$t['blocks'], $p)); ?></div>
      <div class="muted small">我的积分余额：<?php echo fmt_num($balance); ?><?php if ($isOwner && (int)$u['points'] < $cost) { ?> · <span class="text-red">余额不足，请先<a href="<?php echo h(page_url('redeem')); ?>">兑换激活码</a></span><?php } ?></div>
    </div>
  </div>
  <?php if ($isOwner) { ?>
  <?php if ((int)$u['points'] < $cost) { ?>
    <div class="flash flash-warn">积分不足，无法确认。本次需要 <?php echo (int)$cost; ?> 积分，当前余额 <?php echo (int)$u['points']; ?> 积分。</div>
    <a class="btn btn-primary" href="<?php echo h(page_url('redeem')); ?>">去兑换激活码</a>
  <?php } else { ?>
  <form method="post" action="index.php?p=task&id=<?php echo (int)$t['id']; ?>" class="form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="task_confirm">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <div class="form-row">
      <label class="field">
        <span>目标服务器</span>
        <input type="text" name="target" value="<?php echo h($t['target']); ?>" required>
        <small class="hint"># 8 位租赁服号 / @ 联机大厅房间号</small>
      </label>
      <label class="field">
        <span>密码（没密码留空）</span>
        <input type="text" name="server_pass" value="<?php echo h($t['password']); ?>">
      </label>
    </div>
    <div class="form-row form-row-3">
      <label class="field"><span>X</span><input type="text" name="x" value="<?php echo (int)$t['x']; ?>"></label>
      <label class="field"><span>Y</span><input type="text" name="y" value="<?php echo (int)$t['y']; ?>"></label>
      <label class="field"><span>Z</span><input type="text" name="z" value="<?php echo (int)$t['z']; ?>"></label>
    </div>
    <div class="field">
      <span>选择机器人</span>
      <div class="bot-pick">
        <?php foreach ($bots as $b) {
            $bst = bot_state($b);
            $bsm = bot_state_meta($bst);
            $dis = ($bst === 'busy' || $bst === 'disabled');
            ?>
          <label class="bot-option<?php echo $dis ? ' disabled' : ''; ?>">
            <input type="radio" name="bot_id" value="<?php echo (int)$b['id']; ?>" <?php echo ((int)$t['bot_id'] === (int)$b['id'] && !$dis) ? 'checked' : ''; ?> <?php echo $dis ? 'disabled' : ''; ?> required>
            <span class="bot-info"><b><?php echo h($b['name']); ?></b><small><?php echo h(bot_method_label($b['method'])); ?><?php echo $b['remark'] !== '' ? ' · ' . h($b['remark']) : ''; ?></small></span>
            <span class="badge badge-<?php echo h($bsm[1]); ?>"><?php echo h($bsm[0]); ?></span>
          </label>
        <?php } ?>
      </div>
    </div>
    <button class="btn btn-primary btn-lg" type="submit">确认导入并扣除 <?php echo (int)$cost; ?> 积分</button>
  </form>
  <?php } ?>
  <?php } else { ?>
    <p class="muted">这是其它用户的任务，只有任务所属用户可以确认导入。</p>
  <?php } ?>
</div>
<?php } ?>

<?php if ($t['status'] === 'success') { ?>
<div class="card result-card result-ok">
  <h2>导入完成</h2>
  <p>机器人已在 <?php echo h(target_mode_label($t['target_mode'])); ?> <code><?php echo h($t['target']); ?></code> 完成导入，共 <?php echo fmt_num($t['blocks']); ?> 个方块。</p>
</div>
<?php } elseif ($t['status'] === 'failed') { ?>
<div class="card result-card result-fail">
  <h2>导入失败<?php echo !empty($t['refunded']) ? '（积分已退回）' : ''; ?></h2>
  <p><?php echo h($t['message'] !== '' ? $t['message'] : '机器人报告导入失败'); ?></p>
</div>
<?php } elseif ($t['status'] === 'cancelled') { ?>
<div class="card result-card">
  <h2>任务已取消<?php echo !empty($t['refunded']) ? '（积分已退回）' : ''; ?></h2>
  <p class="muted"><?php echo h($t['message']); ?></p>
</div>
<?php } ?>

<?php if ($t['log'] !== '') { ?>
<div class="card">
  <h2>运行日志</h2>
  <pre class="log-box"><?php echo h($t['log']); ?></pre>
</div>
<?php } ?>

<div class="action-row">
  <?php if ($canCancel) { ?>
  <form method="post" action="index.php?p=task&id=<?php echo (int)$t['id']; ?>" onsubmit="return confirm('确定取消这个任务吗？已扣除的积分会退回。');">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="task_cancel">
    <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
    <button class="btn btn-danger" type="submit">取消任务<?php echo (int)$t['points_paid'] > 0 ? '并退回 ' . (int)$t['points_paid'] . ' 积分' : ''; ?></button>
  </form>
  <?php } ?>
  <a class="btn btn-ghost" href="<?php echo h(page_url('lobby')); ?>">再导一个</a>
  <?php if (is_admin()) { ?><a class="btn btn-ghost" href="<?php echo h(page_url('admin_task', array('id' => $t['id']))); ?>">管理视角</a><?php } ?>
</div>
<?php layout_footer(); ?>
