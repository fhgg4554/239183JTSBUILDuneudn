<?php
/**
 * JTS Build Web —— 入口与路由
 *
 * 所有页面走 index.php?p=xxx（无需 URL 重写，虚拟主机直接能跑）。
 * 表单提交统一 POST 到当前页面，由 handle_action() 处理后 302 重定向（PRG）。
 */
define('JTS_ROOT', __DIR__);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/actions.php';

jts_session_start();
ensure_installed();

// 退出登录
if (isset($_GET['p']) && $_GET['p'] === 'logout') {
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $cp = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cp['path'], $cp['domain'], $cp['secure'], $cp['httponly']);
    }
    session_destroy();
    redirect_to(page_url('login'));
}

// 路由表：page => array(视图文件, 是否需要登录, 是否仅管理员)
$routes = array(
    'login'              => array('login', false, false),
    'register'           => array('register', false, false),
    'home'               => array('home', true, false),
    'lobby'              => array('lobby', true, false),
    'tasks'              => array('tasks', true, false),
    'task'               => array('task', true, false),
    'redeem'             => array('redeem', true, false),
    'profile'            => array('profile', true, false),
    'tickets'            => array('tickets', true, false),
    'ticket_new'         => array('ticket_new', true, false),
    'ticket'             => array('ticket', true, false),
    'admin'              => array('admin_dashboard', true, true),
    'admin_users'        => array('admin_users', true, true),
    'admin_bots'         => array('admin_bots', true, true),
    'admin_tasks'        => array('admin_tasks', true, true),
    'admin_task'         => array('admin_task', true, true),
    'admin_tickets'      => array('admin_tickets', true, true),
    'admin_ticket'       => array('admin_ticket', true, true),
    'admin_codes'        => array('admin_codes', true, true),
    'admin_settings'     => array('admin_settings', true, true),
);

$p = get_val('p', '');
if ($p === '') {
    $p = current_user() ? 'home' : 'login';
}

// 所有 POST 表单先统一处理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['act']) && !csrf_ok()) {
        // 上传过大导致 POST 被清空时给出明确提示
        $clen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        if ($clen > 0) {
            flash('err', '提交的数据过大被服务器丢弃（超过 php.ini 的 post_max_size），请调大限制或换小文件');
            redirect_to(page_url(current_user() ? 'lobby' : 'login'));
        }
    }
    handle_action();
}

if (!isset($routes[$p])) {
    http_response_code(404);
    $pageTitle = '页面不存在';
    require JTS_ROOT . '/views/error.php';
    exit;
}
list($view, $needLogin, $needAdmin) = $routes[$p];

if (($p === 'login' || $p === 'register') && current_user()) {
    redirect_to(page_url(is_admin() ? 'admin' : 'home'));
}
if ($needLogin && !current_user()) {
    flash('warn', '请先登录');
    redirect_to(page_url('login'));
}
if ($needAdmin && !is_admin()) {
    http_response_code(403);
    $pageTitle = '无权访问';
    require JTS_ROOT . '/views/error.php';
    exit;
}

require JTS_ROOT . '/views/' . $view . '.php';
