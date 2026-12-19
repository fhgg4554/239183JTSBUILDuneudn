<?php
/**
 * JTS Build Web —— 页面头尾与导航
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

function nav_item($p, $label, $active, $params = array(), $badge = '')
{
    $cls = 'nav-link' . ($active === $p ? ' active' : '');
    return '<a class="' . $cls . '" href="' . h(page_url($p, $params)) . '">' . h($label) . ($badge !== '' ? ' <span class="nav-badge">' . h($badge) . '</span>' : '') . '</a>';
}

function admin_nav($active)
{
    $items = array(
        'admin' => '概览',
        'admin_users' => '用户管理',
        'admin_bots' => '机器人管理',
        'admin_tasks' => '任务管理',
        'admin_tickets' => '工单管理',
        'admin_codes' => '激活码',
        'admin_settings' => '系统设置',
    );
    $html = '<div class="subnav">';
    foreach ($items as $p => $label) {
        $html .= '<a class="subnav-link' . ($active === $p ? ' active' : '') . '" href="' . h(page_url($p)) . '">' . h($label) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * 页面头部
 * @param string $title  页面标题（不含站点名）
 * @param string $active 当前导航 key
 */
function layout_header($title, $active)
{
    $u = current_user();
    $site = setting('site_name', 'JTS Build');
    $sub = setting('site_sub', '');
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($title); ?> - <?php echo h($site); ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?php echo h(JTS_WEB_VERSION); ?>">
</head>
<body>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?php echo h(page_url($u ? 'home' : 'login')); ?>">
      <span class="brand-mark">JTS</span>
      <span class="brand-text"><b><?php echo h($site); ?></b><small><?php echo h($sub); ?></small></span>
    </a>
    <?php if ($u) { ?>
    <nav class="nav">
      <?php echo nav_item('home', '首页', $active); ?>
      <?php echo nav_item('lobby', '导入大厅', $active); ?>
      <?php echo nav_item('tasks', '我的导入', $active); ?>
      <?php echo nav_item('tickets', '工单中心', $active); ?>
      <?php echo nav_item('redeem', '积分中心', $active); ?>
      <?php echo nav_item('profile', '用户中心', $active); ?>
      <?php if ($u['role'] === 'admin') { echo nav_item('admin', '管理后台', $active); } ?>
    </nav>
    <div class="userbox">
      <a class="points-chip" href="<?php echo h(page_url('redeem')); ?>" title="积分余额">积分 <b><?php echo fmt_num($u['points']); ?></b></a>
      <span class="uname"><?php echo h($u['username']); ?><?php if ($u['role'] === 'admin') { ?><em class="role-tag">管理员</em><?php } ?></span>
      <a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('logout')); ?>">退出</a>
    </div>
    <?php } else { ?>
    <nav class="nav nav-right">
      <a class="nav-link<?php echo $active === 'login' ? ' active' : ''; ?>" href="<?php echo h(page_url('login')); ?>">登录</a>
      <a class="nav-link<?php echo $active === 'register' ? ' active' : ''; ?>" href="<?php echo h(page_url('register')); ?>">注册</a>
    </nav>
    <?php } ?>
  </div>
</header>
<main class="container">
<?php
    $flashes = take_flash();
    if (count($flashes) > 0) {
        echo '<div class="flashes">';
        foreach ($flashes as $f) {
            $cls = $f['type'] === 'ok' ? 'ok' : ($f['type'] === 'warn' ? 'warn' : 'err');
            echo '<div class="flash flash-' . $cls . '">' . h($f['msg']) . '</div>';
        }
        echo '</div>';
    }
}

function layout_footer()
{
    ?>
</main>
<footer class="footer">
  <div class="footer-inner">
    <span>&copy; <?php echo date('Y'); ?> <?php echo h(setting('site_name', 'JTS Build')); ?> · 网易我的世界建筑导入平台</span>
    <span>Web v<?php echo h(JTS_WEB_VERSION); ?></span>
  </div>
</footer>
</body>
</html>
<?php
}
