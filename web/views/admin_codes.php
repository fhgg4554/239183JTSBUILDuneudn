<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '激活码管理';
layout_header('激活码管理', 'admin');
echo admin_nav('admin_codes');

$lastCodes = isset($_SESSION['last_codes']) && is_array($_SESSION['last_codes']) ? $_SESSION['last_codes'] : array();
unset($_SESSION['last_codes']);

$codes = array_reverse(codes_all());
$f = get_val('status', 'all');
$batch = get_val('batch', '');
$filters = array('all' => '全部', 'unused' => '未使用', 'used' => '已使用', 'void' => '已作废');
$rows = array();
foreach ($codes as $c) {
    if ($f !== 'all' && $c['status'] !== $f) {
        continue;
    }
    if ($batch !== '' && $c['batch'] !== $batch) {
        continue;
    }
    $rows[] = $c;
}
$pg = paginate($rows, (int)get_val('page', '1'), 30, page_url('admin_codes', array('status' => $f === 'all' ? '' : $f, 'batch' => $batch)));
$codeMeta = array(
    'unused' => array('未使用', 'green'),
    'used' => array('已使用', 'gray'),
    'void' => array('已作废', 'red'),
);
?>
<?php if (count($lastCodes) > 0) { ?>
<div class="card">
  <h2>刚刚生成的激活码（<?php echo count($lastCodes); ?> 个，请复制保存）</h2>
  <textarea class="code-output" rows="<?php echo min(12, max(3, count($lastCodes))); ?>" readonly onclick="this.select()"><?php echo h(implode("\n", $lastCodes)); ?></textarea>
  <p class="muted small">点击文本框可全选复制。同一批次可在下方列表里按「本批次」查看。</p>
</div>
<?php } ?>

<div class="detail-grid">
  <div class="card">
    <h2>批量生成激活码</h2>
    <form method="post" action="index.php?p=admin_codes" class="form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="admin_codes_gen">
      <div class="form-row">
        <label class="field">
          <span>单张面值（积分） <em class="req">*</em></span>
          <input type="number" name="points" min="1" max="1000000" value="10" required>
        </label>
        <label class="field">
          <span>生成数量（1~100） <em class="req">*</em></span>
          <input type="number" name="count" min="1" max="100" value="10" required>
        </label>
      </div>
      <div class="form-row">
        <label class="field">
          <span>有效期（天，0 = 永久）</span>
          <input type="number" name="valid_days" min="0" max="3650" value="0">
        </label>
        <label class="field">
          <span>前缀</span>
          <input type="text" name="prefix" value="JTS" maxlength="6">
        </label>
      </div>
      <label class="field">
        <span>备注（批次说明）</span>
        <input type="text" name="note" placeholder="例如：10 积分面值 / 活动赠送">
      </label>
      <button class="btn btn-primary" type="submit">生成激活码</button>
      <p class="muted small">格式：前缀-XXXX-XXXX-XXXX（去掉了容易混淆的 0/O/1/I）。用户到「积分中心」输入即可兑换。</p>
    </form>
  </div>
  <div class="card">
    <h2>使用说明</h2>
    <ol class="steps">
      <li>按面值与数量批量生成，把激活码发给用户或自行发放。</li>
      <li>用户在「积分中心」兑换后积分立即到账，激活码标记为已使用。</li>
      <li>未使用的激活码可以作废；已使用或已作废的可以删除记录。</li>
      <li>管理员也可以直接在「用户管理」里给用户调整积分（会写入流水）。</li>
    </ol>
    <div class="flash flash-warn small">激活码等同于现金，请通过安全渠道发放；发现泄露请立刻作废。</div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>激活码列表（<?php echo count($rows); ?>）</h2>
    <?php if ($batch !== '') { ?><a class="more" href="<?php echo h(page_url('admin_codes')); ?>">取消批次筛选（<?php echo h($batch); ?>）</a><?php } ?>
  </div>
  <div class="tabs">
    <?php foreach ($filters as $k => $label) { ?>
      <a class="tab<?php echo $f === $k ? ' active' : ''; ?>" href="<?php echo h(page_url('admin_codes', array('status' => $k === 'all' ? '' : $k, 'batch' => $batch))); ?>"><?php echo h($label); ?></a>
    <?php } ?>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">没有激活码记录。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>激活码</th><th>面值</th><th>状态</th><th>批次 / 备注</th><th>使用人 / 时间</th><th>有效期</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $c) {
          $cm = isset($codeMeta[$c['status']]) ? $codeMeta[$c['status']] : array($c['status'], 'gray');
          ?>
        <tr>
          <td><code><?php echo h($c['code']); ?></code></td>
          <td><b><?php echo (int)$c['points']; ?></b> 积分</td>
          <td><?php echo badge($cm[0], $cm[1]); ?></td>
          <td class="small"><?php echo h($c['batch']); ?><br><span class="muted"><?php echo h($c['note']); ?></span></td>
          <td class="small"><?php echo $c['status'] === 'used' ? h($c['used_by_name']) . '<br>' . fmt_time($c['used_at'], 'Y-m-d H:i') : '-'; ?></td>
          <td class="small nowrap"><?php echo !empty($c['expires_at']) ? fmt_time($c['expires_at'], 'Y-m-d') : '永久'; ?></td>
          <td class="nowrap">
            <?php if ($c['status'] === 'unused') { ?>
            <form method="post" action="index.php?p=admin_codes" class="inline-form" onsubmit="return confirm('确定作废这个激活码？');">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_code_void">
              <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
              <input type="hidden" name="mode" value="void">
              <button class="btn btn-ghost btn-sm" type="submit">作废</button>
            </form>
            <?php } else { ?>
            <form method="post" action="index.php?p=admin_codes" class="inline-form" onsubmit="return confirm('确定删除这条记录？');">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="act" value="admin_code_void">
              <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
              <input type="hidden" name="mode" value="delete">
              <button class="btn btn-danger btn-sm" type="submit">删除</button>
            </form>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php echo $pg['html']; ?>
  <?php } ?>
</div>
<?php layout_footer(); ?>
