<?php
/**
 * JTS Build Admin —— 管理后台独立入口（目录 JTSBuildAdmin）
 *
 * 访问：/JTSBuildAdmin/index.php?p=admin|admin_users|admin_bots|admin_tasks|admin_task|
 *       admin_tickets|admin_ticket|admin_codes|admin_settings
 * 仅管理员可访问；所有写操作走 POST + CSRF + 一次性表单令牌。
 */
define('JTS_ROOT', dirname(__DIR__));

if (!defined('JTS_BASE_PATH')) {
    $envBase = getenv('JTS_BASE_PATH');
    if ($envBase !== false && $envBase !== '') {
        define('JTS_BASE_PATH', '/' . trim((string)$envBase, '/'));
    } else {
        $sn = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/JTSBuildAdmin/index.php';
        $dir = rtrim(dirname($sn), '/');
        if ($dir !== '' && basename($dir) === 'JTSBuildAdmin') {
            $dir = rtrim(dirname($dir), '/');
        }
        if ($dir === '.' || $dir === '\\') {
            $dir = '';
        }
        define('JTS_BASE_PATH', $dir);
    }
}

require JTS_ROOT . '/lib/core.php';
require JTS_ROOT . '/lib/captcha_lib.php';
require JTS_ROOT . '/lib/mailer.php';
require JTS_ROOT . '/lib/layout.php';
require JTS_ROOT . '/lib/actions.php';
require __DIR__ . '/lib/admin_layout.php';
require __DIR__ . '/lib/admin_actions.php';

jts_session_start();
ensure_installed();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_handle_action();
}

$routes = array(
    'admin'          => 'dashboard',
    'admin_users'    => 'users',
    'admin_bots'     => 'bots',
    'admin_tasks'    => 'tasks',
    'admin_task'     => 'task',
    'admin_tickets'  => 'tickets',
    'admin_ticket'   => 'ticket',
    'admin_codes'    => 'codes',
    'admin_settings' => 'settings',
);

$p = get_val('p', 'admin');
if (!isset($routes[$p])) {
    $p = 'admin';
}

$u = current_user();
if (!$u) {
    flash('warn', '请先使用管理员账号登录');
    redirect_to(page_url('login'));
}
if ($u['role'] !== 'admin') {
    http_response_code(403);
    admin_layout_header('无权访问', '');
    echo '<div class="card center-card"><div class="empty"><div class="empty-ico big">!</div><h1>无权访问</h1><p class="muted">管理后台仅对管理员开放，当前账号「' . h($u['username']) . '」没有权限。</p><p><a class="btn btn-primary" href="' . h(page_url('home')) . '">返回前台首页</a></p></div></div>';
    admin_layout_footer();
    exit;
}

require __DIR__ . '/views/' . $routes[$p] . '.php';
