<?php
/**
 * JTS Build Web —— 前台入口与路由（v1.1.0）
 *
 * 官网首页（landing）与业务页面统一走 index.php?p=xxx，无需 URL 重写。
 * 管理后台已拆分到独立目录 JTSBuildAdmin/index.php。
 */
define('JTS_ROOT', __DIR__);

// 站点部署目录相对域名根的路径（如 ByetHost 子目录 /JTS-Build）；可用环境变量覆盖
if (!defined('JTS_BASE_PATH')) {
    $envBase = getenv('JTS_BASE_PATH');
    if ($envBase !== false && $envBase !== '') {
        define('JTS_BASE_PATH', '/' . trim((string)$envBase, '/'));
    } else {
        $sn = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/index.php';
        $d = rtrim(dirname($sn), '/');
        if ($d === '.' || $d === '\\') {
            $d = '';
        }
        define('JTS_BASE_PATH', $d);
    }
}

require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/captcha_lib.php';
require __DIR__ . '/lib/mailer.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/actions.php';

jts_session_start();
ensure_installed();

// 路由表：page => array(视图, 是否需要登录, 是否落地页样式)
$routes = array(
    'landing'    => array('landing', false, true),
    'login'      => array('login', false, false),
    'register'   => array('register', false, false),
    'home'       => array('home', true, false),
    'lobby'      => array('lobby', true, false),
    'tasks'      => array('tasks', true, false),
    'task'       => array('task', true, false),
    'redeem'     => array('redeem', true, false),
    'profile'    => array('profile', true, false),
    'tickets'    => array('tickets', true, false),
    'ticket_new' => array('ticket_new', true, false),
    'ticket'     => array('ticket', true, false),
);

// 上传超过 post_max_size 时 PHP 会清空 $_POST / $_FILES，这里提前给出明确提示
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($clen > 0 && empty($_POST) && empty($_FILES)) {
        flash('err', '提交的数据过大被服务器丢弃（超过 php.ini 的 post_max_size），请换小文件或调大限制');
        redirect_to(page_url(current_user() ? 'lobby' : 'login'));
    }
    handle_action();
}

$p = get_val('p', '');
if ($p === '') {
    $p = current_user() ? 'home' : 'landing';
}
if ($p === 'logout') {
    // 兼容旧链接：退出登录改为 POST 表单，这里只做跳转
    redirect_to(current_user() ? page_url('home') : page_url('landing'));
}

if (!isset($routes[$p])) {
    http_response_code(404);
    $pageTitle = '页面不存在';
    $message = '你访问的页面不存在，可能链接已失效。';
    require JTS_ROOT . '/views/error.php';
    exit;
}
list($view, $needLogin, $isLanding) = $routes[$p];

$u = current_user();
if (($p === 'login' || $p === 'register') && $u) {
    redirect_to(page_url('home'));
}
if ($p === 'landing' && $u) {
    redirect_to(page_url('home'));
}
if ($needLogin && !$u) {
    flash('warn', '请先登录后再继续操作');
    redirect_to(page_url('login'));
}

require JTS_ROOT . '/views/' . $view . '.php';
