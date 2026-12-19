<?php
/**
 * JTS Build Admin —— 激活码管理
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('激活码', 'admin_codes');

$last = isset($_SESSION['last_codes']) && is_array($_SESSION['last_codes']) ? $_SESSION['last_codes'] : null;
unset($_SESSION['last_codes']);
$batch = trim(get_val('batch', ''));
$st = get_val('status', 'all');
$smap = array('all' => '全部', 'unused' => '未使用', 'used' => '已使用', 'void' => '已作废');
if (!isset($smap[$st])) {
    $st = 'all';
}
if ($last && $batch === '') {
    $batch = (string)$last['batch'];
}
$all = array_reverse(codes_all());
$batches = array();
foreach ($all as $c) {
    if (!empty($c['batch'])) {
        $batches[$c['batch']] = isset($batches[$c['batch']]) ? $batches[$c['batch']] + 1 : 1;
    }
}
$list = array();
foreach ($all as $c) {
    if ($batch !== '' && (isset($c['batch']) ? $c['batch'] : '') !== $batch) {
        continue;
    }
    if ($st !== 'all' && $c['status'] !== $st) {
        continue;
    }
    $list[] = $c;
}
$pg = paginate($list, max(1, (int)get_val('page', '1')), 20, admin_url('admin_codes', array('batch' => $batch, 'status' => $st === 'all' ? '' : $st)));
?>
<div class="admin-page-head">
  <div>
    <h1>激活码</h1>
    <p class="muted">生成积分激活码发放给用户，用户在「积分中心」输入即可兑换积分。未使用的激活码可以作废，已使用/作废的记录可以删除留档。</p>
  </div>
</div>

<?php if ($last && count($last['codes']) > 0) { ?>
<div class="card last-codes-card" data-reveal>
  <div class="card-head">
    <h2>本次生成的激活码（<?php echo count($last['codes']); ?> 张）</h2>
    <div class="copy-wrap">
      <button type="button" class="btn btn-soft btn-sm" data-copy-target="#last-codes-text">复制全部</button>
    </div>
  </div>
  <p class="muted small">批次 <code><?php echo h($last['batch']); ?></code> · 请复制后发给用户；页面刷新后这里不再显示，可在下方列表按批次查看。</p>
  <textarea id="last-codes-text" class="codes-textarea" rows="<?php echo min(10, max(3, count($last['codes']) + 1)); ?>" readonly><?php echo h(implode("\n", $last['codes'])); ?></textarea>
</div>
<?php } ?>

<div class="admin-grid-codes">
  <div class="card" data-reveal>
    <div class="card-head"><h2>生成激活码</h2></div>
    <form method="post" action="<?php echo h(admin_url('admin_codes')); ?>" class="form" data-single-submit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_codes_gen">
      <div class="form-row">
        <label class="field">
          <span>每张面值（积分） <em class="req">*</em></span>
          <input type="number" name="points" required min="1" max="1000000" value="10">
        </label>
        <label class="field">
          <span>生成数量 <em class="req">*</em></span>
          <input type="number" name="count" required min="1" max="100" value="5">
        </label>
      </div>
      <div class="form-row">
        <label class="field">
          <span>有效期（天，0 = 永久有效）</span>
          <input type="number" name="valid_days" min="0" max="3650" value="0">
        </label>
        <label class="field">
          <span>前缀</span>
          <input type="text" name="prefix" maxlength="8" value="JTS" placeholder="JTS">
        </label>
      </div>
      <label class="field">
        <span>备注（选填）</span>
        <input type="text" name="note" maxlength="80" placeholder="例如：活动赠送 / 客户昵称">
      </label>
      <button class="btn btn-primary btn-block" type="submit">生成激活码</button>
    </form>
  </div>

  <div class="card" data-reveal>
    <div class="card-head"><h2>批次列表</h2><span class="muted small">共 <?php echo count($all); ?> 张</span></div>
    <?php if (count($batches) === 0) { ?>
      <div class="empty"><div class="empty-ico">✦</div><b>还没有激活码</b><p>在左侧生成第一批激活码。</p></div>
    <?php } else { ?>
      <div class="batch-list">
        <a class="batch-chip<?php echo $batch === '' ? ' active' : ''; ?>" href="<?php echo h(admin_url('admin_codes', array('status' => $st === 'all' ? '' : $st))); ?>">全部批次</a>
        <?php $bn = 0; foreach ($batches as $b => $cnt) { $bn++; if ($bn > 12) { break; } ?>
        <a class="batch-chip<?php echo $batch === $b ? ' active' : ''; ?>" href="<?php echo h(admin_url('admin_codes', array('batch' => $b, 'status' => $st === 'all' ? '' : $st))); ?>"><?php echo h($b); ?> <em><?php echo (int)$cnt; ?></em></a>
        <?php } ?>
      </div>
    <?php } ?>
  </div>
</div>

<div class="card" data-reveal>
  <div class="card-head">
    <h2>激活码列表<?php echo $batch !== '' ? '（批次 ' . h($batch) . '）' : ''; ?></h2>
    <div class="tabs tabs-inline">
      <?php foreach ($smap as $k => $label) { ?>
        <a class="tab<?php echo $st === $k ? ' active' : ''; ?>" href="<?php echo h(admin_url('admin_codes', array('batch' => $batch, 'status' => $k === 'all' ? '' : $k))); ?>"><?php echo h($label); ?></a>
      <?php } ?>
    </div>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty"><div class="empty-ico">✦</div><b>没有符合条件的激活码</b><p>调整筛选条件或生成新的激活码。</p></div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>激活码</th><th>积分</th><th>状态</th><th>批次</th><th>到期</th><th>使用情况</th><th>备注</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $c) {
          $expired = $c['status'] === 'unused' && !empty($c['expires_at']) && (int)$c['expires_at'] > 0 && (int)$c['expires_at'] < time();
          if ($c['status'] === 'unused') {
              $sb = $expired ? array('已过期', 'amber') : array('未使用', 'green');
          } elseif ($c['status'] === 'used') {
              $sb = array('已使用', 'blue');
          } else {
              $sb = array('已作废', 'gray');
          }
          ?>
        <tr>
          <td><?php echo (int)$c['id']; ?></td>
          <td class="nowrap"><code><?php echo h($c['code']); ?></code></td>
          <td><b><?php echo (int)$c['points']; ?></b></td>
          <td><?php echo badge($sb[0], $sb[1]); ?></td>
          <td class="small nowrap"><?php echo h(isset($c['batch']) ? $c['batch'] : '-'); ?></td>
          <td class="nowrap small"><?php echo !empty($c['expires_at']) ? fmt_time($c['expires_at'], 'Y-m-d') : '永久'; ?></td>
          <td class="small">
            <?php if ($c['status'] === 'used') { ?><?php echo h(isset($c['used_by_name']) ? $c['used_by_name'] : ''); ?> · <?php echo fmt_time($c['used_at'], 'm-d H:i'); ?><?php } else { ?><span class="muted">-</span><?php } ?>
          </td>
          <td class="small"><?php echo h(isset($c['note']) ? $c['note'] : ''); ?></td>
          <td class="nowrap">
            <form method="post" action="<?php echo h(admin_url('admin_codes')); ?>" class="inline-form" data-single-submit <?php echo $c['status'] === 'unused' ? 'data-confirm="确定作废这张激活码吗？作废后用户将无法兑换。"' : 'data-confirm="确定删除这条激活码记录吗？"'; ?>>
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_code_void">
              <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
              <input type="hidden" name="mode" value="<?php echo $c['status'] === 'unused' ? 'void' : 'delete'; ?>">
              <button class="btn btn-ghost btn-sm" type="submit"><?php echo $c['status'] === 'unused' ? '作废' : '删除'; ?></button>
            </form>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php admin_layout_footer(); ?>
