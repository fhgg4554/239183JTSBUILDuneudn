<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '积分中心';
layout_header('积分中心', 'redeem');
$ledger = ledger_for_user($u['id'], 50);
$p = price_config();
?>
<div class="grid-2">
  <div class="card">
    <h2>积分余额</h2>
    <div class="balance-big"><?php echo fmt_num($u['points']); ?> <small>积分</small></div>
    <p class="muted small">积分可用于在导入大厅提交建筑导入任务：上传文件后平台按方块数自动计算所需积分，确认导入时扣除；导入失败或取消会自动退回。</p>
    <h3>兑换激活码</h3>
    <form method="post" action="index.php?p=redeem" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="redeem">
      <div class="form-row">
        <label class="field">
          <span>激活码</span>
          <input type="text" name="code" required placeholder="JTS-XXXX-XXXX-XXXX" autocomplete="off" style="text-transform: uppercase;">
        </label>
        <label class="field field-btn">
          <span>&nbsp;</span>
          <button class="btn btn-primary" type="submit">立即兑换</button>
        </label>
      </div>
    </form>
    <p class="muted small">激活码由管理员发放；每个激活码只能使用一次，兑换后积分立即到账。</p>
  </div>

  <div class="card">
    <h2>计费标准</h2>
    <ul class="price-list big">
      <li><b>≤ <?php echo fmt_num($p['t1_max']); ?> 方块</b><span><?php echo (int)$p['t1_points']; ?> 积分 / 次</span></li>
      <li><b><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t2_points']; ?> 积分 / 次</span></li>
      <li><b>&gt; <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t3_base']; ?> 积分起，其后每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分（不足按一份计）</span></li>
    </ul>
    <table class="table table-compact">
      <thead><tr><th>方块数</th><th>所需积分</th></tr></thead>
      <tbody>
        <tr><td>3,000</td><td><?php echo calc_points(3000); ?></td></tr>
        <tr><td>5,000</td><td><?php echo calc_points(5000); ?></td></tr>
        <tr><td>8,000</td><td><?php echo calc_points(8000); ?></td></tr>
        <tr><td>10,000</td><td><?php echo calc_points(10000); ?></td></tr>
        <tr><td>12,000</td><td><?php echo calc_points(12000); ?></td></tr>
        <tr><td>20,000</td><td><?php echo calc_points(20000); ?></td></tr>
        <tr><td>25,000</td><td><?php echo calc_points(25000); ?></td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <h2>积分流水（最近 50 条）</h2>
  <?php if (count($ledger) === 0) { ?>
    <div class="empty">暂无流水记录。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>时间</th><th>类型</th><th>变动</th><th>余额</th><th>说明</th></tr></thead>
      <tbody>
      <?php foreach ($ledger as $e) { $amt = (int)$e['amount']; ?>
        <tr>
          <td class="nowrap"><?php echo fmt_time($e['at'], 'Y-m-d H:i:s'); ?></td>
          <td><?php echo h(ledger_type_label($e['type'])); ?></td>
          <td class="<?php echo $amt >= 0 ? 'text-green' : 'text-red'; ?>"><b><?php echo ($amt >= 0 ? '+' : '') . $amt; ?></b></td>
          <td><?php echo (int)$e['balance']; ?></td>
          <td><?php echo h($e['note']); ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php } ?>
</div>
<?php layout_footer(); ?>
