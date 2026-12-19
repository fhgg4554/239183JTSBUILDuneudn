<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$u = current_user();
$pageTitle = '用户管理';
layout_header('用户管理', 'admin');
echo admin_nav('admin_users');

$q = get_val('q', '');
$users = array_reverse(users_all());
$filtered = array();
foreach ($users as $row) {
    if ($q !== '' && stripos($row['username'], $q) === false && stripos((string)$row['email'], $q) === false) {
        continue;
    }
    $filtered[] = $row;
}
$pg = paginate($filtered, (int)get_val('page', '1'), 20, page_url('admin_users', array('q' => $q)));
?>
<div class="card">
  <div class="card-head">
    <h2>用户列表（<?php echo count($filtered); ?>）</h2>
    <form method="get" action="index.php" class="search-form">
      <input type="hidden" name="p" value="admin_users">
      <input type="text" name="q" value="<?php echo h($q); ?>" placeholder="按用户名 / 邮箱搜索">
      <button class="btn btn-ghost btn-sm" type="submit">搜索</button>
    </form>
  </div>
  <?php if (count($pg['rows']) === 0) { ?>
    <div class="empty">没有匹配的用户。</div>
  <?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>ID</th><th>用户名</th><th>身份</th><th>积分</th><th>状态</th><th>注册 / 最近登录</th><th>管理</th></tr></thead>
      <tbody>
      <?php foreach ($pg['rows'] as $row) { ?>
        <tr>
          <td>#<?php echo (int)$row['id']; ?></td>
          <td><b><?php echo h($row['username']); ?></b><?php if ($row['email'] !== '') { ?><br><small class="muted"><?php echo h($row['email']); ?></small><?php } ?></td>
          <td><?php echo $row['role'] === 'admin' ? '<span class="badge badge-purple">管理员</span>' : '用户'; ?></td>
          <td><b><?php echo fmt_num($row['points']); ?></b></td>
          <td><?php echo $row['status'] === 'active' ? '<span class="badge badge-green">正常</span>' : '<span class="badge badge-red">已禁用</span>'; ?></td>
          <td class="small nowrap"><?php echo fmt_time($row['created_at'], 'Y-m-d'); ?><br><?php echo fmt_time($row['last_login'], 'm-d H:i'); ?></td>
          <td>
            <details class="row-detail">
              <summary>编辑</summary>
              <form method="post" action="index.php?p=admin_users" class="form form-compact">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="act" value="admin_user_save">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                <input type="hidden" name="q" value="<?php echo h($q); ?>">
                <label class="field"><span>积分调整（正数加 / 负数减）</span><input type="number" name="delta" value="0" step="1"></label>
                <label class="field"><span>调整备注</span><input type="text" name="note" placeholder="例如：工单补偿 / 充值"></label>
                <label class="field"><span>状态</span>
                  <select name="status"><option value="active"<?php echo $row['status'] === 'active' ? ' selected' : ''; ?>>正常</option><option value="banned"<?php echo $row['status'] === 'banned' ? ' selected' : ''; ?>>禁用</option></select>
                </label>
                <label class="field"><span>身份</span>
                  <select name="role"><option value="user"<?php echo $row['role'] === 'user' ? ' selected' : ''; ?>>普通用户</option><option value="admin"<?php echo $row['role'] === 'admin' ? ' selected' : ''; ?>>管理员</option></select>
                </label>
                <button class="btn btn-primary btn-sm" type="submit">保存</button>
              </form>
              <form method="post" action="index.php?p=admin_users" class="form form-compact" onsubmit="return confirm('确定重置该用户密码？');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="act" value="admin_user_reset">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                <label class="field"><span>重置密码为</span><input type="text" name="new_password" placeholder="至少 6 位" required></label>
                <button class="btn btn-ghost btn-sm" type="submit">重置密码</button>
              </form>
            </details>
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
