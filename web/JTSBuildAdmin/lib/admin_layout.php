<?php
/**
 * JTS Build Admin —— 管理后台布局（侧边栏 + 顶栏，白绿主题）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/** 侧边栏导航项：p => array(标题, 图标 SVG path, 徽标数) */
function admin_nav_items()
{
    $pendingTickets = 0;
    foreach (tickets_visible_on('admin') as $t) {
        if ($t['status'] !== 'closed') {
            $pendingTickets++;
        }
    }
    $pendingTasks = 0;
    foreach (tasks_visible_on('admin') as $t) {
        if (in_array($t['status'], array('pending_parse', 'parsing', 'queued', 'running'), true)) {
            $pendingTasks++;
        }
    }
    // v1.1.7：机器人账号可用性检查未通过的（需安全验证 / 待检查 / 检查中 / 检查失败）在导航上提醒管理员
    $botsNeedCheck = function_exists('bots_needing_verify_count') ? bots_needing_verify_count() : 0;
    return array(
        'admin' => array('控制台', '<rect x="3" y="3" width="7" height="7" rx="1.6"/><rect x="14" y="3" width="7" height="7" rx="1.6"/><rect x="3" y="14" width="7" height="7" rx="1.6"/><rect x="14" y="14" width="7" height="7" rx="1.6"/>', 0),
        'admin_users' => array('用户管理', '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.2 2.7-5.2 6-5.2s6 2 6 5.2"/><path d="M16 8.5a3 3 0 100-1M18 20c0-2.2-.8-4-2.2-5.1"/>', 0),
        'admin_bots' => array('机器人管理', '<rect x="4" y="8" width="16" height="11" rx="2.6"/><path d="M12 8V4M9 13h.01M15 13h.01M8.5 19v2M15.5 19v2"/>', $botsNeedCheck),
        'admin_tasks' => array('导入任务', '<path d="M4 6h16M4 12h16M4 18h10"/><circle cx="19" cy="18" r="1.6"/>', $pendingTasks),
        'admin_tickets' => array('工单处理', '<path d="M4 5h16v11H9l-5 4V5z"/><path d="M8 9h8M8 12h5"/>', $pendingTickets),
        'admin_codes' => array('激活码', '<path d="M12 3l8 4v5c0 4.6-3 8.2-8 10-5-1.8-8-5.4-8-10V7l8-4z"/><path d="M9.5 12l2 2 3.5-4"/>', 0),
        'admin_settings' => array('系统设置', '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>', 0),
    );
}

function admin_layout_header($title, $active = 'admin')
{
    send_security_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('X-JTS-Version: ' . JTS_WEB_VERSION);
    $u = current_user();
    $site = setting('site_name', 'JTS Build');
    $base = base_path();
    $nav = admin_nav_items();
    $on = worker_online();
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<?php echo theme_boot_script(); ?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo h($title); ?> · 管理后台 · <?php echo h($site); ?></title>
<meta name="theme-color" content="#f6fbf8" id="jts-theme-color">
<link rel="icon" type="image/png" href="<?php echo h($base); ?>/assets/favicon.png">
<link rel="stylesheet" href="<?php echo h(asset_url('style.css')); ?>">
<link rel="stylesheet" href="<?php echo h($base); ?>/JTSBuildAdmin/assets/admin.css?v=<?php echo h(JTS_WEB_VERSION); ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
  <aside class="admin-side" id="admin-side">
    <a class="admin-brand" href="<?php echo h(admin_url('admin')); ?>">
      <img src="<?php echo h($base); ?>/assets/logo.png" alt="<?php echo h($site); ?>" width="40" height="40">
      <span><b><?php echo h($site); ?></b><small>管理后台 · ADMIN</small></span>
    </a>
    <nav class="admin-nav" aria-label="后台导航">
      <?php foreach ($nav as $p => $item) { ?>
      <a class="admin-nav-link<?php echo $active === $p ? ' active' : ''; ?>" href="<?php echo h(admin_url($p)); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $item[1]; ?></svg>
        <span><?php echo h($item[0]); ?></span>
        <?php if ((int)$item[2] > 0) { ?><em class="admin-nav-badge"><?php echo (int)$item[2]; ?></em><?php } ?>
      </a>
      <?php } ?>
    </nav>
    <div class="admin-side-foot">
      <div class="admin-worker <?php echo $on ? 'on' : 'off'; ?>"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span>Worker 执行器：<?php echo $on ? '在线' : '离线'; ?></div>
      <a class="admin-side-link" href="<?php echo h(page_url('home')); ?>">← 返回前台首页</a>
      <form method="post" action="<?php echo h(page_url('home')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="logout">
        <button class="btn btn-ghost btn-sm btn-block" type="submit">退出登录</button>
      </form>
    </div>
  </aside>
  <div class="admin-side-mask" data-admin-close></div>

  <div class="admin-main">
    <header class="admin-top">
      <button class="admin-menu-btn" type="button" data-admin-menu aria-label="展开或收起菜单"><span></span><span></span><span></span></button>
      <div class="admin-top-title"><?php echo h($title); ?></div>
      <div class="admin-top-right">
        <?php echo theme_toggle_html(); ?>
        <a class="points-chip" href="<?php echo h(page_url('profile')); ?>" title="当前登录账号"><span class="pts-dot"></span><?php echo h($u ? $u['username'] : 'admin'); ?> · 管理员</a>
      </div>
    </header>
    <div class="admin-content">
<?php
    $flashes = take_flash();
    if (count($flashes) > 0) {
        echo '<div class="flash-stack" id="flash-stack" role="status" aria-live="polite">';
        foreach ($flashes as $f) {
            $type = $f['type'] === 'ok' ? 'ok' : ($f['type'] === 'warn' ? 'warn' : 'err');
            $ico = $type === 'ok' ? '✓' : ($type === 'warn' ? '!' : '×');
            echo '<div class="flash flash-' . $type . '"><span class="flash-ico">' . $ico . '</span><span class="flash-msg">' . h($f['msg']) . '</span>'
                . '<button type="button" class="flash-x" aria-label="关闭">×</button></div>';
        }
        echo '</div>';
    }
}

function admin_layout_footer()
{
    ?>
    </div><!-- /.admin-content -->
    <footer class="admin-foot">
      <span>&copy; <?php echo date('Y'); ?> <?php echo h(setting('site_name', 'JTS Build')); ?> · 管理后台</span>
      <span class="footer-ver">web V<?php echo h(JTS_WEB_VERSION); ?></span>
    </footer>
  </div><!-- /.admin-main -->
</div><!-- /.admin-shell -->
<script src="<?php echo h(asset_url('app.js')); ?>" defer></script>
<?php if (defined('JTS_PAGE_PREVIEW')) { ?><script src="<?php echo h(asset_url('preview.js')); ?>" defer></script><?php } ?>
<script src="<?php echo h(base_path()); ?>/JTSBuildAdmin/assets/admin.js?v=<?php echo h(JTS_WEB_VERSION); ?>" defer></script>
</body>
</html>
<?php
}
