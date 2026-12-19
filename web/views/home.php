<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '首页';
layout_header('首页', 'home');

$myTasks = array();
foreach (tasks_all() as $t) {
    if ((int)$t['user_id'] === (int)$u['id']) {
        $myTasks[] = $t;
    }
}
$myTasks = array_reverse($myTasks);
$stat = array('total' => count($myTasks), 'active' => 0, 'success' => 0, 'failed' => 0);
foreach ($myTasks as $t) {
    if (in_array($t['status'], array('pending_parse', 'parsing', 'awaiting_confirm', 'queued', 'running'), true)) {
        $stat['active']++;
    } elseif ($t['status'] === 'success') {
        $stat['success']++;
    } elseif ($t['status'] === 'failed') {
        $stat['failed']++;
    }
}
$recent = array_slice($myTasks, 0, 5);
$on = worker_online();
?>
<?php if (setting('announcement', '') !== '') { ?>
<div class="card notice-card">
  <b>公告</b>
  <div class="notice-body"><?php echo nl2br(h(setting('announcement', ''))); ?></div>
</div>
<?php } ?>

<div class="grid-4">
  <div class="card stat-card">
    <div class="stat-label">积分余额</div>
    <div class="stat-value"><?php echo fmt_num($u['points']); ?></div>
    <a class="stat-link" href="<?php echo h(page_url('redeem')); ?>">兑换激活码 →</a>
  </div>
  <div class="card stat-card">
    <div class="stat-label">我的导入</div>
    <div class="stat-value"><?php echo $stat['total']; ?></div>
    <div class="stat-sub">成功 <?php echo $stat['success']; ?> · 进行中 <?php echo $stat['active']; ?> · 失败 <?php echo $stat['failed']; ?></div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">机器人执行器</div>
    <div class="stat-value"><?php echo $on ? '在线' : '离线'; ?></div>
    <div class="stat-sub"><?php echo $on ? '可以接单，解析与导入会自动进行' : '当前离线：上传的文件会排队，执行器上线后自动处理'; ?></div>
    <div class="stat-indicator <?php echo $on ? 'dot-green' : 'dot-gray'; ?>"></div>
  </div>
  <div class="card stat-card stat-cta">
    <div class="stat-label">开始新的导入</div>
    <a class="btn btn-primary btn-block" href="<?php echo h(page_url('lobby')); ?>">进入导入大厅</a>
    <a class="btn btn-ghost btn-block" href="<?php echo h(page_url('tasks')); ?>">查看我的导入</a>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head">
      <h2>最近的导入</h2>
      <a class="more" href="<?php echo h(page_url('tasks')); ?>">全部 →</a>
    </div>
    <?php if (count($recent) === 0) { ?>
      <div class="empty">还没有导入记录，去 <a href="<?php echo h(page_url('lobby')); ?>">导入大厅</a> 上传第一个建筑文件吧。</div>
    <?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th>文件</th><th>方块数</th><th>积分</th><th>状态</th><th>时间</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $t) {
            $sm = task_status_meta($t['status']);
            ?>
          <tr>
            <td><a href="<?php echo h(page_url('task', array('id' => $t['id']))); ?>">#<?php echo (int)$t['id']; ?></a></td>
            <td class="ellipsis" title="<?php echo h($t['orig_name']); ?>"><?php echo h($t['orig_name']); ?></td>
            <td><?php echo $t['blocks'] > 0 ? fmt_num($t['blocks']) : '-'; ?></td>
            <td><?php echo $t['points_cost'] > 0 ? (int)$t['points_cost'] : '-'; ?></td>
            <td><?php echo badge($sm[0], $sm[1]); ?></td>
            <td class="nowrap"><?php echo fmt_time($t['created_at']); ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>计费规则</h2><a class="more" href="<?php echo h(page_url('redeem')); ?>">获取积分 →</a></div>
    <?php $p = price_config(); ?>
    <ul class="price-list big">
      <li><b>≤ <?php echo fmt_num($p['t1_max']); ?> 方块</b><span><?php echo (int)$p['t1_points']; ?> 积分 / 次</span></li>
      <li><b><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t2_points']; ?> 积分 / 次</span></li>
      <li><b>&gt; <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t3_base']; ?> 积分起，其后每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分（不足按一份计）</span></li>
    </ul>
    <p class="muted small">计费依据：上传文件解析出的<b>非空气方块数</b>。解析完成后会先展示费用，确认导入时才扣除积分；导入失败或取消会自动退回。</p>
  </div>
</div>
<?php layout_footer(); ?>
