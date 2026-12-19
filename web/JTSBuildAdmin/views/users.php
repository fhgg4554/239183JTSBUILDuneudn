<?php
/**
 * JTS Build Admin —— 用户管理
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
admin_layout_header('用户管理', 'admin_users');

$q = trim(get_val('q', ''));
$page = max(1, (int)get_val('page', '1'));
$all = array_reverse(users_all());
$list = array();
foreach ($all as $x) {
    if ($q !== '') {
        $hay = $x['username'] . ' ' . (isset($x['email']) ? $x['email'] : '') . ' #' . $x['id'];
        if (stripos($hay, $q) === false) {
            continue;
        }
    }
    $list[] = $x;
}
$pg = paginate($list, $page, 15, admin_url('admin_users', array('q' => $q)));
?>
<div class="admin-page-head">
  <div>
    <h1>用户管理</h1>
    <p class="muted">共 <?php echo count($all); ?> 位用户<?php echo $q !== '' ? '，筛选到 ' . count($list) . ' 位' : ''; ?>。可调整积分、角色、状态，或重置登录密码。</p>
  </div>
  <form method="get" action="<?php echo h(base_path()); ?>/JTSBuildAdmin/index.php" class="admin-search">
    <input type="hidden" name="p" value="admin_users">
    <input type="search" name="q" value="<?php echo h($q); ?>" placeholder="搜索用户名 / 邮箱 / ID">
    <button class="btn btn-primary btn-sm" type="submit">搜索</button>
    <?php if ($q !== '') { ?><a class="btn btn-ghost btn-sm" href="<?php echo h(admin_url('admin_users')); ?>">清除</a><?php } ?>
  </form>
</div>

<?php if (count($pg['rows']) === 0) { ?>
  <div class="card"><div class="empty"><div class="empty-ico">◌</div><b>没有匹配的用户</b><p>换个关键词试试。</p></div></div>
<?php } else { ?>
<div class="admin-list">
  <?php foreach ($pg['rows'] as $x) {
      $verified = !empty($x['email_verified']);
      $isSelf = ((int)$x['id'] === (int)current_user()['id']);
      ?>
  <div class="card admin-item" data-reveal>
    <div class="ai-main">
      <div class="ai-avatar"><?php echo h(u_sub($x['username'], 0, 1)); ?></div>
      <div class="ai-info">
        <div class="ai-title">
          <b><?php echo h($x['username']); ?></b>
          <span class="muted small">#<?php echo (int)$x['id']; ?></span>
          <?php echo $x['role'] === 'admin' ? '<span class="badge badge-green">管理员</span>' : '<span class="badge badge-gray">普通用户</span>'; ?>
          <?php echo $x['status'] === 'active' ? '<span class="badge badge-blue">正常</span>' : '<span class="badge badge-red">已禁用</span>'; ?>
        </div>
        <div class="ai-meta">
          <span>邮箱：<?php echo !empty($x['email']) ? h($x['email']) . ($verified ? ' <span class="badge badge-green">已验证</span>' : ' <span class="badge badge-amber">未验证</span>') : '<span class="muted">未绑定</span>'; ?></span>
          <span>积分：<b><?php echo fmt_num($x['points']); ?></b></span>
          <span>注册：<?php echo fmt_time($x['created_at']); ?></span>
          <span>上次登录：<?php echo fmt_time($x['last_login']); ?></span>
        </div>
      </div>
    </div>
    <div class="ai-forms">
      <form method="post" action="<?php echo h(admin_url('admin_users')); ?>" class="admin-inline-form" data-single-submit>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="admin_user_save">
        <input type="hidden" name="id" value="<?php echo (int)$x['id']; ?>">
        <input type="hidden" name="q" value="<?php echo h($q); ?>">
        <label class="mini-field"><span>积分调整</span><input type="number" name="delta" value="0" step="1" class="w-100"></label>
        <label class="mini-field"><span>备注</span><input type="text" name="note" maxlength="80" placeholder="调整原因（选填）" class="w-160"></label>
        <label class="mini-field"><span>角色</span>
          <select name="role" class="w-100">
            <option value="user"<?php echo $x['role'] === 'user' ? ' selected' : ''; ?>>普通用户</option>
            <option value="admin"<?php echo $x['role'] === 'admin' ? ' selected' : ''; ?>>管理员</option>
          </select>
        </label>
        <label class="mini-field"><span>状态</span>
          <select name="status" class="w-100">
            <option value="active"<?php echo $x['status'] === 'active' ? ' selected' : ''; ?>>正常</option>
            <option value="banned"<?php echo $x['status'] === 'banned' ? ' selected' : ''; ?>>禁用</option>
          </select>
        </label>
        <button class="btn btn-primary btn-sm" type="submit">保存</button>
      </form>
      <details class="admin-more">
        <summary>重置密码</summary>
        <form method="post" action="<?php echo h(admin_url('admin_users')); ?>" class="admin-inline-form" data-single-submit>
          <?php echo csrf_field(); ?>
          <input type="hidden" name="act" value="admin_user_reset">
          <input type="hidden" name="id" value="<?php echo (int)$x['id']; ?>">
          <input type="hidden" name="q" value="<?php echo h($q); ?>">
          <label class="mini-field"><span>新密码（8~64 位，含字母和数字）</span><input type="text" name="new_password" required minlength="8" maxlength="64" autocomplete="off" class="w-220"></label>
          <button class="btn btn-soft btn-sm" type="submit">确认重置</button>
        </form>
      </details>
    </div>
  </div>
  <?php } ?>
</div>
<?php echo $pg['html']; ?>
<?php } ?>
<?php admin_layout_footer(); ?>
