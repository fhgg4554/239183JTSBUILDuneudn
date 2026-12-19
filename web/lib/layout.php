<?php
/**
 * JTS Build Web —— 前台页面头尾与导航（白绿主题 + 过渡动画）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

function nav_item($p, $label, $active, $params = array(), $badge = '')
{
    $cls = 'nav-link' . ($active === $p ? ' active' : '');
    return '<a class="' . $cls . '" href="' . h(page_url($p, $params)) . '">' . h($label)
        . ($badge !== '' ? ' <span class="nav-badge">' . h($badge) . '</span>' : '') . '</a>';
}

/** 前台导航项（登录后） */
function front_nav_items($u)
{
    $items = array(
        'home' => '首页',
        'lobby' => '导入大厅',
        'tasks' => '我的导入',
        'tickets' => '工单中心',
        'redeem' => '积分中心',
        'profile' => '用户中心',
    );
    $out = array();
    foreach ($items as $p => $label) {
        $out[] = array('p' => $p, 'label' => $label, 'href' => page_url($p), 'key' => 'front');
    }
    return $out;
}

/**
 * 页面头部
 * @param string $title  页面标题（不含站点名）
 * @param string $active 当前导航 key
 * @param array  $opts   landing=>bool 使用落地页导航；body_class=>string
 */
function layout_header($title, $active = '', $opts = array())
{
    $u = current_user();
    $site = setting('site_name', 'JTS Build');
    $sub = setting('site_sub', '网易我的世界 · 建筑导入云平台');
    $landing = !empty($opts['landing']);
    $bodyClass = isset($opts['body_class']) ? (string)$opts['body_class'] : '';
    send_security_headers();
    header('Content-Type: text/html; charset=utf-8');
    header('X-JTS-Version: ' . JTS_WEB_VERSION);
    $base = base_path();
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($title); ?> · <?php echo h($site); ?></title>
<meta name="description" content="<?php echo h($sub); ?>：上传建筑文件，自动解析方块数，选择机器人一键导入网易我的世界租赁服与联机大厅。">
<meta name="theme-color" content="#16a34a">
<meta name="view-transition" content="same-origin">
<link rel="icon" type="image/png" href="<?php echo h($base); ?>/assets/favicon.png">
<link rel="apple-touch-icon" href="<?php echo h($base); ?>/assets/logo.png">
<link rel="stylesheet" href="<?php echo h(asset_url('style.css')); ?>">
</head>
<body class="page-<?php echo h($active !== '' ? $active : 'default'); ?><?php echo $landing ? ' is-landing' : ' is-app'; ?><?php echo $bodyClass !== '' ? ' ' . h($bodyClass) : ''; ?>">
<div class="nav-progress" id="nav-progress" aria-hidden="true"></div>
<a class="skip-link" href="#main">跳到正文</a>

<header class="site-header" id="site-header">
  <div class="header-inner">
    <a class="brand" href="<?php echo h($u ? page_url('home') : ($landing ? '#top' : page_url('landing'))); ?>" aria-label="<?php echo h($site); ?>">
      <img class="brand-logo" src="<?php echo h($base); ?>/assets/logo.png" alt="<?php echo h($site); ?> logo" width="46" height="46">
      <span class="brand-text"><b><?php echo h($site); ?></b><small><?php echo h($sub); ?></small></span>
    </a>

    <?php if ($landing && !$u) { ?>
    <nav class="nav landing-nav" aria-label="主导航">
      <a class="nav-link" href="#features">功能特点</a>
      <a class="nav-link" href="#flow">导入流程</a>
      <a class="nav-link" href="#preview">建筑预览</a>
      <a class="nav-link" href="#pricing">计费标准</a>
      <a class="nav-link" href="#faq">常见问题</a>
    </nav>
    <div class="header-actions">
      <a class="btn btn-ghost btn-sm" href="<?php echo h(page_url('login')); ?>">登录</a>
      <a class="btn btn-primary btn-sm btn-glow" href="<?php echo h(page_url('register')); ?>">免费注册</a>
    </div>
    <?php } elseif ($u) { ?>
    <nav class="nav app-nav" aria-label="主导航">
      <a class="nav-link<?php echo $active === 'home' ? ' active' : ''; ?>" href="<?php echo h(page_url('home')); ?>">首页</a>
      <a class="nav-link<?php echo $active === 'lobby' ? ' active' : ''; ?>" href="<?php echo h(page_url('lobby')); ?>">导入大厅</a>
      <a class="nav-link<?php echo $active === 'tasks' ? ' active' : ''; ?>" href="<?php echo h(page_url('tasks')); ?>">我的导入</a>
      <a class="nav-link<?php echo $active === 'tickets' ? ' active' : ''; ?>" href="<?php echo h(page_url('tickets')); ?>">工单中心</a>
      <a class="nav-link<?php echo $active === 'redeem' ? ' active' : ''; ?>" href="<?php echo h(page_url('redeem')); ?>">积分中心</a>
      <a class="nav-link<?php echo $active === 'profile' ? ' active' : ''; ?>" href="<?php echo h(page_url('profile')); ?>">用户中心</a>
    </nav>
    <div class="header-actions user-actions">
      <?php if ($u['role'] === 'admin') { ?><a class="btn btn-admin btn-sm" href="<?php echo h(admin_url('admin')); ?>">管理后台</a><?php } ?>
      <a class="points-chip" href="<?php echo h(page_url('redeem')); ?>" title="积分余额"><span class="pts-dot"></span>积分 <b><?php echo fmt_num($u['points']); ?></b></a>
      <span class="uname" title="<?php echo h($u['username']); ?>"><?php echo h($u['username']); ?></span>
      <form method="post" action="<?php echo h(page_url('home')); ?>" class="logout-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="act" value="logout">
        <button class="btn btn-ghost btn-sm" type="submit">退出</button>
      </form>
    </div>
    <?php } else { ?>
    <div class="header-actions">
      <a class="btn btn-ghost btn-sm<?php echo $active === 'login' ? ' active' : ''; ?>" href="<?php echo h(page_url('login')); ?>">登录</a>
      <a class="btn btn-primary btn-sm btn-glow<?php echo $active === 'register' ? ' active' : ''; ?>" href="<?php echo h(page_url('register')); ?>">免费注册</a>
    </div>
    <?php } ?>

    <?php if (!$landing && ($u || $active === 'login' || $active === 'register')) { ?>
    <details class="mobile-menu">
      <summary aria-label="打开菜单"><span></span><span></span><span></span></summary>
      <div class="mobile-menu-panel">
        <?php if ($u) { ?>
          <a href="<?php echo h(page_url('home')); ?>">首页</a>
          <a href="<?php echo h(page_url('lobby')); ?>">导入大厅</a>
          <a href="<?php echo h(page_url('tasks')); ?>">我的导入</a>
          <a href="<?php echo h(page_url('tickets')); ?>">工单中心</a>
          <a href="<?php echo h(page_url('redeem')); ?>">积分中心</a>
          <a href="<?php echo h(page_url('profile')); ?>">用户中心</a>
          <?php if ($u['role'] === 'admin') { ?><a href="<?php echo h(admin_url('admin')); ?>">管理后台</a><?php } ?>
          <form method="post" action="<?php echo h(page_url('home')); ?>" class="mm-logout">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="act" value="logout">
            <button type="submit">退出登录</button>
          </form>
        <?php } else { ?>
          <a href="<?php echo h(page_url('landing')); ?>">官网首页</a>
          <a href="<?php echo h(page_url('login')); ?>">登录</a>
          <a href="<?php echo h(page_url('register')); ?>">免费注册</a>
        <?php } ?>
      </div>
    </details>
    <?php } elseif ($landing && !$u) { ?>
    <details class="mobile-menu">
      <summary aria-label="打开菜单"><span></span><span></span><span></span></summary>
      <div class="mobile-menu-panel">
        <a href="#features">功能特点</a>
        <a href="#flow">导入流程</a>
        <a href="#preview">建筑预览</a>
        <a href="#pricing">计费标准</a>
        <a href="#faq">常见问题</a>
        <a href="<?php echo h(page_url('login')); ?>">登录</a>
        <a href="<?php echo h(page_url('register')); ?>">免费注册</a>
      </div>
    </details>
    <?php } ?>
  </div>
</header>
<?php
    if (!$landing) {
        echo '<div class="page-progress" id="page-progress" hidden><div class="page-progress-bar" id="page-progress-bar"></div></div>';
    }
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
    if ($landing) {
        echo '<main id="main">';
    } else {
        echo '<main class="container" id="main">';
    }
}

function layout_footer()
{
    $base = base_path();
    $site = setting('site_name', 'JTS Build');
    ?>
</main>
<footer class="site-footer">
  <div class="footer-inner">
    <div class="footer-brand">
      <img src="<?php echo h($base); ?>/assets/logo.png" alt="<?php echo h($site); ?>" width="44" height="44">
      <div>
        <b><?php echo h($site); ?></b>
        <p>网易我的世界建筑导入云平台：上传建筑文件，自动解析方块数，机器人一键导入租赁服与联机大厅。</p>
      </div>
    </div>
    <div class="footer-cols">
      <div class="footer-col">
        <h4>产品</h4>
        <a href="<?php echo h(page_url('landing')); ?>">官网首页</a>
        <a href="<?php echo h(page_url('landing')); ?>#features">功能特点</a>
        <a href="<?php echo h(page_url('landing')); ?>#pricing">计费标准</a>
        <a href="<?php echo h(page_url('landing')); ?>#faq">常见问题</a>
      </div>
      <div class="footer-col">
        <h4>开始使用</h4>
        <a href="<?php echo h(page_url(current_user() ? 'lobby' : 'register')); ?>"><?php echo current_user() ? '导入大厅' : '注册账号'; ?></a>
        <a href="<?php echo h(page_url('login')); ?>">登录</a>
        <a href="<?php echo h(page_url(current_user() ? 'tasks' : 'landing')); ?>"><?php echo current_user() ? '我的导入' : '建筑预览'; ?></a>
        <a href="<?php echo h(page_url(current_user() ? 'tickets' : 'landing')); ?>">工单支持</a>
      </div>
    </div>
  </div>
  <div class="footer-bottom">
    <span>&copy; <?php echo date('Y'); ?> <?php echo h($site); ?> · 网易我的世界建筑导入云平台</span>
    <span>Web v<?php echo h(JTS_WEB_VERSION); ?> · 6 位房间号 · 云端 Worker</span>
  </div>
</footer>
<script src="<?php echo h(asset_url('app.js')); ?>" defer></script>
<?php if (defined('JTS_PAGE_PREVIEW')) { ?><script src="<?php echo h(asset_url('preview.js')); ?>" defer></script><?php } ?>
</body>
</html>
<?php
}
