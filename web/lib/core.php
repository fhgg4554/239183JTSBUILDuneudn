<?php
/**
 * JTS Build Web —— 核心函数库（v1.1.3）
 * 兼容 PHP 7.0+；关键操作全部服务端渲染 + 表单 POST。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/store.php';

define('JTS_WEB_VERSION', '1.1.7');
/** 官网规范域名（不含末尾斜杠）；可在后台「站点信息」修改，用于 canonical / OG / sitemap 等对外地址 */
define('JTS_DEFAULT_SITE_URL', 'https://build.bilibil.eu.cc');

/* ------------------------------------------------------------------ */
/* 会话                                                                 */
/* ------------------------------------------------------------------ */

function jts_session_start()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = is_https();
    if (PHP_VERSION_ID >= 70300) {
        @session_set_cookie_params(array(
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $https,
        ));
    } else {
        @session_set_cookie_params(0, '/', '', $https, true);
    }
    @session_name('JTSBUILD');
    @session_start();

    // 会话指纹：浏览器 UA 变化（会话劫持/固定）时作废旧会话
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
    $fp = substr(sha1($ua . '|jts-build-v1'), 0, 20);
    if (empty($_SESSION['fp'])) {
        $_SESSION['fp'] = $fp;
    } elseif (!isset($_SESSION['uid']) || !hash_equals($_SESSION['fp'], $fp)) {
        if (!hash_equals($_SESSION['fp'], $fp)) {
            $_SESSION = array();
            $_SESSION['fp'] = $fp;
        }
    }
    // 登录会话 2 小时无操作自动失效
    if (!empty($_SESSION['uid'])) {
        if (!empty($_SESSION['touch']) && time() - (int)$_SESSION['touch'] > 7200) {
            unset($_SESSION['uid']);
        }
        $_SESSION['touch'] = time();
    }
}

/* ------------------------------------------------------------------ */
/* 站点路径与设置                                                        */
/* ------------------------------------------------------------------ */

/** 部署目录（web 根）相对域名根的路径，如 '' 或 '/JTS-Build' */
function base_path()
{
    if (defined('JTS_BASE_PATH')) {
        return JTS_BASE_PATH;
    }
    return '';
}

/** 当前请求是否 HTTPS */
function is_https()
{
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    return false;
}

/** 站点根地址（当前请求实际访问地址，用于表单跳转与资源引用） */
function site_base()
{
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    return (is_https() ? 'https' : 'http') . '://' . $host . base_path();
}

/** 官网对外规范地址（canonical / OG / sitemap 使用；默认 https://build.bilibil.eu.cc） */
function public_site_base()
{
    $u = trim((string)setting('site_url', JTS_DEFAULT_SITE_URL));
    if ($u === '') {
        $u = JTS_DEFAULT_SITE_URL;
    }
    return rtrim($u, '/') . base_path();
}

/** 规范页面地址（带域名；兼容部署在子目录的情况） */
function canonical_url($p = 'landing', $params = array())
{
    $root = rtrim((string)setting('site_url', JTS_DEFAULT_SITE_URL), '/');
    if ($root === '') {
        $root = JTS_DEFAULT_SITE_URL;
    }
    if ($p === '' || ($p === 'landing' && count($params) === 0)) {
        return $root . base_path() . '/';
    }
    $rel = page_url($p, $params);
    $bp = base_path();
    if ($bp !== '' && strpos($rel, $bp) === 0) {
        $rel = substr($rel, strlen($bp));
    }
    return $root . $bp . $rel;
}

/** 前台页面地址（根相对路径，任何目录下都能用） */
function page_url($p, $params = array())
{
    $q = array('p' => $p);
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '') {
            $q[$k] = $v;
        }
    }
    return base_path() . '/index.php?' . http_build_query($q);
}

/** 管理后台页面地址（独立目录 JTSBuildAdmin） */
function admin_url($p = 'admin', $params = array())
{
    $q = array('p' => $p);
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '') {
            $q[$k] = $v;
        }
    }
    return base_path() . '/JTSBuildAdmin/index.php?' . http_build_query($q);
}

/** 静态资源地址（带版本号便于刷新缓存） */
function asset_url($path)
{
    return base_path() . '/assets/' . ltrim($path, '/') . '?v=' . JTS_WEB_VERSION;
}

function redirect_to($url)
{
    header('Location: ' . $url);
    exit;
}

/** 安全响应头（页面与接口统一加上） */
function send_security_headers()
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    header('X-XSS-Protection: 0');
}

function default_settings()
{
    return array(
        'site_name' => 'JTS Build',
        'site_sub' => '网易我的世界 · 建筑导入云平台',
        'site_url' => JTS_DEFAULT_SITE_URL,
        'worker_key' => '',
        'announcement' => '',
        'register_points' => 0,
        'max_upload_mb' => 200,
        'allowed_ext' => 'bdx,schematic,schem,mcworld,mcstructure,litematic,nbt,zip',
        'price' => array(
            't1_max' => 5000,       // ≤5000 方块
            't1_points' => 1,
            't2_max' => 10000,      // 5001 ~ 10000 方块
            't2_points' => 3,
            't3_base' => 5,         // >10000 方块起步价
            'step_blocks' => 10000, // 之后每 10000 方块（不足按 1 份算）
            'step_points' => 3,
        ),
        'worker_online_seconds' => 45,
        // GitHub Actions 自动唤醒（云端 Worker：见仓库 .github/workflows/worker.yml）
        'gh_dispatch' => 0,
        'gh_repo' => '',
        'gh_workflow' => 'worker.yml',
        'gh_ref' => 'main',
        'gh_token' => '',
        'gh_api_base' => 'https://api.github.com',
        // 人机验证（Gregwar/Captcha）
        'captcha_enabled' => 1,
        // 邮箱验证注册（PHPMailer + SMTP）
        'mail_enabled' => 1,
        'smtp_host' => '',
        'smtp_port' => 465,
        'smtp_secure' => 'ssl',   // ssl / tls / none
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_from' => '',
        'smtp_from_name' => '',
        'smtp_timeout' => 12,
        'mail_code_ttl' => 600,      // 验证码有效期（秒）
        'mail_code_cooldown' => 60,  // 同一邮箱重发间隔（秒）
        'login_max_fails' => 10,     // 15 分钟内失败次数上限
        'login_captcha_after' => 3,  // 失败几次后登录需要人机验证
        'installed_at' => 0,
    );
}

/**
 * 私有 SMTP 覆盖配置（data/smtp.json，优先级高于后台保存的设置）。
 * data/ 目录由 .htaccess 与 router.php 双重禁止外网访问；该文件不进入上传包与 git，
 * 便于在不上传/不显示授权码的情况下接入邮件服务。后台保存设置时不会把它写回 settings.json。
 */
function private_smtp_overrides()
{
    static $ov = null;
    if ($ov !== null) {
        return $ov;
    }
    $ov = array();
    $f = data_dir() . '/smtp.json';
    if (is_file($f)) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j)) {
            foreach (array('mail_enabled', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_from_name', 'smtp_timeout') as $k) {
                if (isset($j[$k]) && $j[$k] !== '') {
                    $ov[$k] = $j[$k];
                }
            }
        }
    }
    return $ov;
}

/** 私有 SMTP 覆盖是否生效 */
function private_smtp_active()
{
    $ov = private_smtp_overrides();
    return !empty($ov['smtp_host']);
}

/** 读取设置（带进程内缓存） */
function settings()
{
    if (isset($GLOBALS['__jts_settings']) && is_array($GLOBALS['__jts_settings'])) {
        return $GLOBALS['__jts_settings'];
    }
    $def = default_settings();
    $s = store_read('settings', array());
    if (!is_array($s) || empty($s['installed_at'])) {
        $s = array_merge($def, is_array($s) ? $s : array());
        if (empty($s['worker_key'])) {
            $s['worker_key'] = bin2hex(random_bytes(16));
        }
        $s['installed_at'] = time();
        $p = isset($s['price']) && is_array($s['price']) ? $s['price'] : array();
        $s['price'] = array_merge($def['price'], $p);
        store_write('settings', $s);
    }
    $s += $def;
    $s['price'] = array_merge($def['price'], isset($s['price']) && is_array($s['price']) ? $s['price'] : array());
    // 私有 SMTP 文件覆盖（不落盘到 settings.json）
    $ov = private_smtp_overrides();
    if (!empty($ov)) {
        $s = array_merge($s, $ov);
    }
    $GLOBALS['__jts_settings'] = $s;
    return $s;
}

function setting($key, $default = null)
{
    $s = settings();
    return isset($s[$key]) ? $s[$key] : $default;
}

/** 写设置（合并；私有 SMTP 覆盖的键不会落入 settings.json） */
function save_settings($new)
{
    $ov = private_smtp_overrides();
    foreach ($ov as $k => $v) {
        unset($new[$k]);
    }
    $s = array_merge(settings(), $new);
    $toStore = $s;
    foreach ($ov as $k => $v) {
        unset($toStore[$k]);
    }
    store_write('settings', $toStore);
    $GLOBALS['__jts_settings'] = array_merge($toStore, $ov);
    return $GLOBALS['__jts_settings'];
}

/* ------------------------------------------------------------------ */
/* GitHub Actions 自动唤醒（云端 Worker）                                 */
/* ------------------------------------------------------------------ */

/** 最近一次 GitHub Actions 唤醒记录（data/dispatch.json） */
function gh_dispatch_last()
{
    if (!store_exists('dispatch')) {
        return array();
    }
    $d = store_read('dispatch', array());
    return is_array($d) ? $d : array();
}

/**
 * 触发 GitHub Actions 工作流（workflow_dispatch）——平台「叫醒」云端 Worker。
 * 成功返回 true；未开启/未配置/网络失败返回 false（绝不抛错、不影响上传与确认流程）。
 */
function gh_dispatch($reason = '')
{
    if ((int)setting('gh_dispatch', 0) !== 1) {
        return false;
    }
    $repo = trim((string)setting('gh_repo', ''));
    $wf = trim((string)setting('gh_workflow', 'worker.yml'));
    if ($wf === '') {
        $wf = 'worker.yml';
    }
    $ref = trim((string)setting('gh_ref', 'main'));
    if ($ref === '') {
        $ref = 'main';
    }
    $token = trim((string)setting('gh_token', ''));
    $base = rtrim((string)setting('gh_api_base', 'https://api.github.com'), '/');
    $rec = array('time' => time(), 'reason' => (string)$reason, 'ok' => false, 'http' => 0, 'error' => '');
    if ($repo === '' || strpos($repo, '/') === false || $token === '') {
        $rec['error'] = '尚未填写 GitHub 仓库或令牌';
        store_write('dispatch', $rec);
        return false;
    }
    $url = $base . '/repos/' . $repo . '/actions/workflows/' . rawurlencode($wf) . '/dispatches';
    $ctx = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => "Authorization: Bearer " . $token . "\r\n" .
                        "Accept: application/vnd.github+json\r\n" .
                        "X-GitHub-Api-Version: 2022-11-28\r\n" .
                        "User-Agent: JTS-Build-Platform\r\n" .
                        "Content-Type: application/json\r\n",
            'content' => json_encode(array('ref' => $ref)),
            'timeout' => 3,
            'ignore_errors' => true,
        ),
    ));
    $resp = @file_get_contents($url, false, $ctx);
    $http = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $http = (int)$m[1];
            }
        }
    }
    $rec['http'] = $http;
    if ($resp === false && $http === 0) {
        $rec['error'] = '无法连接 ' . $base . '（主机网络不通或被屏蔽）';
    } elseif ($http === 204 || $http === 200) {
        $rec['ok'] = true;
    } else {
        $rec['error'] = 'HTTP ' . $http . '：' . substr(trim((string)$resp), 0, 300);
    }
    store_write('dispatch', $rec);
    return $rec['ok'];
}

/* ------------------------------------------------------------------ */
/* 安装与目录保护                                                        */
/* ------------------------------------------------------------------ */

function ensure_installed()
{
    if (!store_exists('users')) {
        store_update('users', array(), function ($users) {
            if (count($users) === 0) {
                $users[] = array(
                    'id' => 1,
                    'username' => 'admin',
                    'email' => '',
                    'pass' => password_hash(env('JTS_ADMIN_PASS', 'admin888'), PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'points' => 0,
                    'status' => 'active',
                    'email_verified' => 0,
                    'api_token' => bin2hex(random_bytes(16)),
                    'created_at' => time(),
                    'last_login' => 0,
                );
            }
            return $users;
        });
    }
    $dirs = array(data_dir(), data_dir() . '/files', data_dir() . '/previews');
    foreach ($dirs as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
    }
    if (!is_file(data_dir() . '/.htaccess')) {
        @file_put_contents(data_dir() . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\nOptions -Indexes\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteRule ^ - [F,L]\n</IfModule>\n");
    }
    if (!is_file(data_dir() . '/index.html')) {
        @file_put_contents(data_dir() . '/index.html', '');
    }
    if (!is_file(data_dir() . '/previews/.htaccess')) {
        @file_put_contents(data_dir() . '/previews/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
}

/** 读取环境变量（本地调试/测试用，不影响线上） */
function env($key, $default = '')
{
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
}

/* ------------------------------------------------------------------ */
/* 通用小工具                                                           */
/* ------------------------------------------------------------------ */

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function flash($type, $msg)
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = array();
    }
    $_SESSION['flash'][] = array('type' => $type, 'msg' => $msg);
}

function take_flash()
{
    $f = isset($_SESSION['flash']) ? $_SESSION['flash'] : array();
    unset($_SESSION['flash']);
    return $f;
}

/* ---- CSRF + 一次性表单令牌（防重复提交） ---- */

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

/** 一次性表单令牌：每个表单渲染时生成，提交一次即作废（防重复提交/重放） */
function form_token()
{
    if (!isset($_SESSION['ft']) || !is_array($_SESSION['ft'])) {
        $_SESSION['ft'] = array();
    }
    $now = time();
    foreach ($_SESSION['ft'] as $k => $at) {
        if ($now - (int)$at > 7200) {
            unset($_SESSION['ft'][$k]);
        }
    }
    while (count($_SESSION['ft']) >= 48) {
        array_shift($_SESSION['ft']);
    }
    $t = bin2hex(random_bytes(12));
    $_SESSION['ft'][$t] = $now;
    return $t;
}

function form_token_check($t)
{
    if (!is_string($t) || $t === '' || empty($_SESSION['ft'][$t])) {
        return false;
    }
    $at = (int)$_SESSION['ft'][$t];
    unset($_SESSION['ft'][$t]);
    return (time() - $at) <= 7200;
}

/** 表单隐藏字段：CSRF + 一次性令牌 */
function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
        . '<input type="hidden" name="_ft" value="' . h(form_token()) . '">';
}

/** 只校验 CSRF（不带一次性令牌的场合，如 GET 之外的管理操作） */
function csrf_ok()
{
    $t = isset($_POST['csrf']) ? $_POST['csrf'] : '';
    return is_string($t) && $t !== '' && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/** POST 表单处理前置校验：CSRF + 一次性令牌。返回 true 可继续处理 */
function post_form_guard($failUrl)
{
    if (!csrf_ok()) {
        flash('err', '页面已过期或请求校验失败，请刷新后重试');
        redirect_to($failUrl);
    }
    $ft = isset($_POST['_ft']) ? (string)$_POST['_ft'] : '';
    if (!form_token_check($ft)) {
        flash('warn', '请勿重复提交：该操作已处理，或页面停留过久已失效');
        redirect_to($failUrl);
    }
    return true;
}

function post_val($k, $default = '')
{
    return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $default;
}

/** 取 POST 文本并限制长度（按字符数） */
function post_text($k, $maxLen)
{
    $v = isset($_POST[$k]) ? trim((string)$_POST[$k]) : '';
    $v = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '', $v);
    if (u_len($v) > $maxLen) {
        $v = u_sub($v, 0, $maxLen);
    }
    return $v;
}

function get_val($k, $default = '')
{
    return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $default;
}

function client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

/** 时间戳 → 本地时间字符串 */
function fmt_time($ts, $f = 'Y-m-d H:i')
{
    if (empty($ts)) {
        return '-';
    }
    return date($f, (int)$ts);
}

/** 字符数（兼容没有 mbstring 的环境） */
function u_len($s)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($s, 'UTF-8');
    }
    return (int)preg_match_all('/./us', $s);
}

/** 截取字符（兼容没有 mbstring 的环境） */
function u_sub($s, $start, $len)
{
    if (function_exists('mb_substr')) {
        return mb_substr($s, $start, $len, 'UTF-8');
    }
    preg_match_all('/./us', $s, $m);
    $all = $m[0];
    return implode('', array_slice($all, $start, $len));
}

function fmt_size($bytes)
{
    $bytes = (float)$bytes;
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return (int)$bytes . ' B';
}

function fmt_num($n)
{
    return number_format((float)$n);
}

/** 输出 JSON 并结束 */
function json_out($arr, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ------------------------------------------------------------------ */
/* 限流（data/throttle.json）                                            */
/* ------------------------------------------------------------------ */

/** 记录一次事件并判断是否超过上限：未超限返回 true 并记录；已达上限返回 false */
function rate_hit($key, $max, $window)
{
    $allowed = false;
    $now = time();
    store_update('throttle', array(), function ($t) use ($key, $max, $window, $now, &$allowed) {
        $list = isset($t[$key]) && is_array($t[$key]) ? $t[$key] : array();
        $keep = array();
        foreach ($list as $ts) {
            if ($now - (int)$ts < $window) {
                $keep[] = (int)$ts;
            }
        }
        if (count($keep) >= $max) {
            $allowed = false;
        } else {
            $keep[] = $now;
            $allowed = true;
        }
        $t[$key] = $keep;
        // 清理过期键，避免文件无限增长
        if (count($t) > 400) {
            foreach ($t as $k => $v) {
                if (!is_array($v) || count($v) === 0 || $now - (int)end($v) > 86400) {
                    unset($t[$k]);
                }
            }
        }
        return $t;
    });
    return $allowed;
}

/** 窗口内事件次数 */
function throttle_count($key, $window)
{
    $all = store_read('throttle', array());
    if (empty($all[$key]) || !is_array($all[$key])) {
        return 0;
    }
    $now = time();
    $n = 0;
    foreach ($all[$key] as $ts) {
        if ($now - (int)$ts < $window) {
            $n++;
        }
    }
    return $n;
}

function throttle_add_event($key, $window)
{
    $now = time();
    store_update('throttle', array(), function ($t) use ($key, $window, $now) {
        $list = isset($t[$key]) && is_array($t[$key]) ? $t[$key] : array();
        $keep = array();
        foreach ($list as $ts) {
            if ($now - (int)$ts < $window) {
                $keep[] = (int)$ts;
            }
        }
        $keep[] = $now;
        $t[$key] = $keep;
        return $t;
    });
}

function throttle_clear($key)
{
    store_update('throttle', array(), function ($t) use ($key) {
        unset($t[$key]);
        return $t;
    });
}

/* ------------------------------------------------------------------ */
/* 用户与登录                                                           */
/* ------------------------------------------------------------------ */

function users_all()
{
    return store_read('users', array());
}

function find_user($id)
{
    $users = users_all();
    $i = row_index($users, $id);
    return $i >= 0 ? $users[$i] : null;
}

function find_user_by_name($username)
{
    $users = users_all();
    foreach ($users as $u) {
        if (strcasecmp($u['username'], $username) === 0) {
            return $u;
        }
    }
    return null;
}

/** 按邮箱查找用户（大小写不敏感） */
function find_user_by_email($email)
{
    $email = strtolower(trim((string)$email));
    if ($email === '') {
        return null;
    }
    foreach (users_all() as $u) {
        if (isset($u['email']) && $u['email'] !== '' && strtolower($u['email']) === $email) {
            return $u;
        }
    }
    return null;
}

/** 当前登录用户（实时从存储读，积分等字段总是最新） */
function current_user()
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $cached = null;
    if (!empty($_SESSION['uid'])) {
        $u = find_user($_SESSION['uid']);
        if ($u && $u['status'] === 'active') {
            $cached = $u;
        }
    }
    return $cached;
}

/** 当前登录用户缓存刷新（资料更新后调用） */
function current_user_refresh()
{
    // current_user 的 static 缓存只在同一请求内有效，下个请求自然重新读取
    return current_user();
}

function is_admin()
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

/** 登录错误次数 key（用户名 + IP） */
function login_fail_key($name)
{
    return 'lf:' . sha1(strtolower(trim((string)$name)) . '|' . client_ip());
}

function login_fail_count($name)
{
    return throttle_count(login_fail_key($name), 900);
}

function login_need_captcha($name)
{
    $after = max(1, (int)setting('login_captcha_after', 3));
    return login_fail_count($name) >= $after;
}

/* ------------------------------------------------------------------ */
/* 积分与流水                                                           */
/* ------------------------------------------------------------------ */

function user_add_points($uid, $delta, $type, $note, $ref = '')
{
    $delta = (int)$delta;
    $res = array('ok' => false, 'balance' => 0, 'error' => '');
    $GLOBALS['__jts_pending_ledger'] = null;
    store_update('users', array(), function ($users) use ($uid, $delta, $type, $note, $ref, &$res) {
        $i = row_index($users, $uid);
        if ($i < 0) {
            $res['error'] = '用户不存在';
            return $users;
        }
        $balance = (int)$users[$i]['points'] + $delta;
        if ($balance < 0) {
            $res['error'] = '积分不足';
            $res['balance'] = (int)$users[$i]['points'];
            return $users;
        }
        $users[$i]['points'] = $balance;
        $res['ok'] = true;
        $res['balance'] = $balance;
        $GLOBALS['__jts_pending_ledger'] = array(
            'user_id' => $uid,
            'type' => $type,
            'amount' => $delta,
            'balance' => $balance,
            'note' => $note,
            'ref' => (string)$ref,
            'at' => time(),
        );
        return $users;
    });
    if (!empty($GLOBALS['__jts_pending_ledger'])) {
        $entry = $GLOBALS['__jts_pending_ledger'];
        unset($GLOBALS['__jts_pending_ledger']);
        store_update('ledger', array(), function ($ledger) use ($entry) {
            $entry['id'] = next_id($ledger);
            $ledger[] = $entry;
            return $ledger;
        });
    }
    return $res;
}

function ledger_for_user($uid, $limit = 100)
{
    $all = store_read('ledger', array());
    $out = array();
    foreach ($all as $e) {
        if ((int)$e['user_id'] === (int)$uid) {
            $out[] = $e;
        }
    }
    $out = array_reverse($out);
    return array_slice($out, 0, $limit);
}

function ledger_type_label($t)
{
    $map = array(
        'redeem' => '激活码兑换',
        'deduct' => '导入扣费',
        'refund' => '失败退款',
        'admin' => '管理员调整',
        'register' => '注册赠送',
        'ticket' => '工单补偿',
    );
    return isset($map[$t]) ? $map[$t] : $t;
}

/* ------------------------------------------------------------------ */
/* 计费（积分）                                                          */
/* ------------------------------------------------------------------ */

function price_config()
{
    $s = settings();
    return $s['price'];
}

function calc_points($blocks, $p = null)
{
    if ($p === null) {
        $p = price_config();
    }
    $blocks = (int)$blocks;
    if ($blocks <= 0) {
        return 0;
    }
    if ($blocks <= (int)$p['t1_max']) {
        return (int)$p['t1_points'];
    }
    if ($blocks <= (int)$p['t2_max']) {
        return (int)$p['t2_points'];
    }
    $extra = $blocks - (int)$p['t2_max'];
    $step = max(1, (int)$p['step_blocks']);
    $steps = (int)ceil($extra / $step);
    return (int)$p['t3_base'] + $steps * (int)$p['step_points'];
}

function price_rule_text($p = null)
{
    if ($p === null) {
        $p = price_config();
    }
    return '≤' . fmt_num($p['t1_max']) . ' 方块 ' . $p['t1_points'] . ' 积分；'
        . fmt_num($p['t1_max']) . '～' . fmt_num($p['t2_max']) . ' 方块 ' . $p['t2_points'] . ' 积分；'
        . '超过 ' . fmt_num($p['t2_max']) . ' 方块 ' . $p['t3_base'] . ' 积分，其后每 ' . fmt_num($p['step_blocks']) . ' 方块加 ' . $p['step_points'] . ' 积分（不足按一份计）。';
}

function price_breakdown($blocks, $p = null)
{
    if ($p === null) {
        $p = price_config();
    }
    $blocks = (int)$blocks;
    $pts = calc_points($blocks, $p);
    if ($blocks <= (int)$p['t1_max']) {
        return '方块 ' . fmt_num($blocks) . '（≤' . fmt_num($p['t1_max']) . '），按首档计 ' . $pts . ' 积分';
    }
    if ($blocks <= (int)$p['t2_max']) {
        return '方块 ' . fmt_num($blocks) . '（' . fmt_num($p['t1_max']) . '～' . fmt_num($p['t2_max']) . '），按第二档计 ' . $pts . ' 积分';
    }
    $extra = $blocks - (int)$p['t2_max'];
    $step = max(1, (int)$p['step_blocks']);
    $steps = (int)ceil($extra / $step);
    return '方块 ' . fmt_num($blocks) . '：起步 ' . $p['t3_base'] . ' 积分 + 超出 ' . fmt_num($p['t2_max']) . ' 的部分 '
        . fmt_num($extra) . ' 方块按 ' . $steps . ' 份 × ' . $p['step_points'] . ' 积分 = ' . $pts . ' 积分';
}

/* ------------------------------------------------------------------ */
/* 服务器标识 / 上传格式                                                 */
/* ------------------------------------------------------------------ */

/**
 * 校验服务器标识：租赁服 #8 位数字；联机大厅 @3～10 位数字房间号（网易房间号长度不固定）
 * @return array array('ok'=>bool, 'mode'=>'rental'|'lobby', 'code'=>string, 'error'=>string)
 */
function validate_target($raw)
{
    $raw = trim((string)$raw);
    $out = array('ok' => false, 'mode' => 'rental', 'code' => '', 'error' => '');
    if ($raw === '') {
        $out['error'] = '请填写服务器：租赁服写 #8位服号，联机大厅写 @3～10位房间号';
        return $out;
    }
    if (u_len($raw) > 24) {
        $out['error'] = '服务器标识过长，请检查输入';
        return $out;
    }
    $c0 = substr($raw, 0, 1);
    if ($c0 === '@') {
        $code = trim(substr($raw, 1));
        if ($code === '') {
            $out['error'] = '联机大厅房间号为空（写法：@123456）';
            return $out;
        }
        if (preg_match('/\s/', $code)) {
            $out['error'] = '联机大厅房间号不能包含空格';
            return $out;
        }
        if (!preg_match('/^\d{3,10}$/', $code)) {
            $out['error'] = '联机大厅房间号必须是 3～10 位数字（例如 @123456）';
            return $out;
        }
        $out['ok'] = true;
        $out['mode'] = 'lobby';
        $out['code'] = $code;
        return $out;
    }
    if ($c0 === '#') {
        $code = trim(substr($raw, 1));
        if (!preg_match('/^\d{8}$/', $code)) {
            $out['error'] = '租赁服号必须是 # 后跟 8 位数字（例如 #10000000）';
            return $out;
        }
        $out['ok'] = true;
        $out['mode'] = 'rental';
        $out['code'] = $code;
        return $out;
    }
    if (preg_match('/^\d{8}$/', $raw)) {
        $out['ok'] = true;
        $out['mode'] = 'rental';
        $out['code'] = $raw;
        return $out;
    }
    $out['error'] = '无法识别的服务器：租赁服写 #8位服号，联机大厅写 @3～10位房间号';
    return $out;
}

function target_mode_label($mode)
{
    return $mode === 'lobby' ? '联机大厅' : '租赁服';
}

/** 允许上传的扩展名（小写数组） */
function allowed_exts()
{
    $s = strtolower((string)setting('allowed_ext', 'bdx,schematic,schem,mcworld,mcstructure,litematic,nbt,zip'));
    $arr = array();
    foreach (explode(',', $s) as $e) {
        $e = trim($e);
        if ($e !== '' && preg_match('/^[a-z0-9]{1,12}$/', $e)) {
            $arr[] = $e;
        }
    }
    return $arr;
}

function file_ext($name)
{
    $p = strrpos($name, '.');
    if ($p === false) {
        return '';
    }
    return strtolower(substr($name, $p + 1));
}

/** 坐标解析：整数且在合理范围（±30000000），非法返回 null */
function parse_coord($raw, $default = 0)
{
    $raw = trim((string)$raw);
    if ($raw === '') {
        return (int)$default;
    }
    if (!preg_match('/^[+-]?\d{1,9}$/', $raw)) {
        return null;
    }
    $v = (int)$raw;
    if ($v < -30000000 || $v > 30000000) {
        return null;
    }
    return $v;
}

function task_status_meta($status)
{
    $map = array(
        'pending_parse'    => array('待解析', 'gray'),
        'parsing'          => array('解析中', 'blue'),
        'parse_failed'     => array('解析失败', 'red'),
        'awaiting_confirm' => array('待确认', 'amber'),
        'queued'           => array('排队中', 'purple'),
        'running'          => array('导入中', 'blue'),
        'success'          => array('已完成', 'green'),
        'failed'           => array('导入失败', 'red'),
        'cancelled'        => array('已取消', 'gray'),
    );
    return isset($map[$status]) ? $map[$status] : array($status, 'gray');
}

/* ------------------------------------------------------------------ */
/* 任务存储                                                             */
/* ------------------------------------------------------------------ */

function tasks_all()
{
    return store_read('tasks', array());
}

function find_task($id)
{
    $ts = tasks_all();
    $i = row_index($ts, $id);
    return $i >= 0 ? $ts[$i] : null;
}

/** 原子修改任务：$fn($t) 返回修改后的任务，返回 null 表示不改 */
function update_task($id, $fn)
{
    $ok = false;
    store_update('tasks', array(), function ($tasks) use ($id, $fn, &$ok) {
        $i = row_index($tasks, $id);
        if ($i < 0) {
            return $tasks;
        }
        $t = call_user_func($fn, $tasks[$i]);
        if ($t === null) {
            return $tasks;
        }
        $tasks[$i] = $t;
        $ok = true;
        return $tasks;
    });
    return $ok;
}

function remove_task_file($task)
{
    if (empty($task['file'])) {
        return;
    }
    $f = data_dir() . '/files/' . basename((string)$task['file']);
    if (is_file($f)) {
        @unlink($f);
    }
    preview_delete(isset($task['id']) ? $task['id'] : 0);
}

/* ------------------------------------------------------------------ */
/* 双端独立删除（用户端 / 管理后台）                                       */
/* 删除状态按端持久化：deleted_user / deleted_admin（时间戳，0/缺省=未删）   */
/* 任一端删除后仅在该端列表不可见；两端均删除后才物理移除并清理关联资源。      */
/* ------------------------------------------------------------------ */

/** 指定端是否已删除该记录（$side: 'user' | 'admin'） */
function row_deleted_on($row, $side)
{
    $key = $side === 'admin' ? 'deleted_admin' : 'deleted_user';
    return is_array($row) && !empty($row[$key]);
}

/** 任务在指定端是否可见（未在本端删除） */
function task_visible_on($task, $side)
{
    return is_array($task) && !row_deleted_on($task, $side);
}

/** 工单在指定端是否可见（未在本端删除） */
function ticket_visible_on($ticket, $side)
{
    return is_array($ticket) && !row_deleted_on($ticket, $side);
}

/** 指定端可见的任务列表（保持原存储顺序，调用方按需 array_reverse） */
function tasks_visible_on($side)
{
    $out = array();
    foreach (tasks_all() as $t) {
        if (task_visible_on($t, $side)) {
            $out[] = $t;
        }
    }
    return $out;
}

/** 指定端可见的工单列表（保持原存储顺序） */
function tickets_visible_on($side)
{
    $out = array();
    foreach (store_read('tickets', array()) as $t) {
        if (ticket_visible_on($t, $side)) {
            $out[] = $t;
        }
    }
    return $out;
}

/** 按端查找可见任务（本端已删或不存在返回 null；其它端删除不影响本端可见） */
function find_task_on($id, $side)
{
    $t = find_task($id);
    return task_visible_on($t, $side) ? $t : null;
}

/** 按端查找可见工单（本端已删或不存在返回 null） */
function find_ticket_on($id, $side)
{
    $ts = store_read('tickets', array());
    $i = row_index($ts, $id);
    if ($i < 0 || !ticket_visible_on($ts[$i], $side)) {
        return null;
    }
    return $ts[$i];
}

/**
 * 任务物理移除前的清理：活跃任务先释放机器人并退回已扣积分（避免扣费后无记录），
 * 再删除上传文件与建筑预览。调用方须已保证两端均已删除该任务。
 */
function purge_task_record($task)
{
    $id = (int)$task['id'];
    $active = in_array($task['status'], array('pending_parse', 'parsing', 'awaiting_confirm', 'queued', 'running'), true);
    if ($active) {
        if (!empty($task['bot_id'])) {
            store_update('bots', array(), function ($bots) use ($id, $task) {
                $i = row_index($bots, $task['bot_id']);
                if ($i >= 0 && (int)$bots[$i]['current_task'] === $id) {
                    $bots[$i]['current_task'] = 0;
                }
                return $bots;
            });
        }
        if (empty($task['refunded']) && (int)$task['points_paid'] > 0) {
            user_add_points((int)$task['user_id'], (int)$task['points_paid'], 'refund', '任务 #' . $id . ' 永久删除退回积分', 'task:' . $id);
        }
    }
    remove_task_file($task);
}

/**
 * 批量删除任务（端内独立软删除；两端都已删除时物理删除）
 * @param array  $ids     任务 ID 列表
 * @param string $side    'user' | 'admin'
 * @param int    $ownerId 用户端传当前用户 ID（仅允许删除本人任务）；后台传 0
 * @return array('deleted'=>int, 'purged'=>int, 'skipped'=>int)
 */
function tasks_bulk_delete($ids, $side, $ownerId = 0)
{
    $res = array('deleted' => 0, 'purged' => 0, 'skipped' => 0);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids), function ($v) { return $v > 0; })));
    if (count($ids) === 0) {
        return $res;
    }
    $selfKey = $side === 'admin' ? 'deleted_admin' : 'deleted_user';
    $otherKey = $side === 'admin' ? 'deleted_user' : 'deleted_admin';
    $now = time();
    $purged = array();
    store_update('tasks', array(), function ($tasks) use ($ids, $side, $ownerId, $selfKey, $otherKey, $now, &$res, &$purged) {
        $keep = array();
        foreach ($tasks as $t) {
            $id = (int)$t['id'];
            if (!in_array($id, $ids, true)) {
                $keep[] = $t;
                continue;
            }
            if ($side === 'user' && $ownerId > 0 && (int)$t['user_id'] !== (int)$ownerId) {
                $res['skipped']++;
                $keep[] = $t;
                continue;
            }
            if (!empty($t[$selfKey])) {
                if (!empty($t[$otherKey])) {
                    $purged[] = $t;
                    $res['purged']++;
                } else {
                    $res['skipped']++;
                    $keep[] = $t;
                }
                continue;
            }
            if (!empty($t[$otherKey])) {
                $purged[] = $t;
                $res['purged']++;
                continue;
            }
            $t[$selfKey] = $now;
            $res['deleted']++;
            $keep[] = $t;
        }
        return array_values($keep);
    });
    foreach ($purged as $t) {
        purge_task_record($t);
    }
    return $res;
}

/**
 * 批量删除工单（端内独立软删除；两端都已删除时物理删除）
 * @return array('deleted'=>int, 'purged'=>int, 'skipped'=>int)
 */
function tickets_bulk_delete($ids, $side, $ownerId = 0)
{
    $res = array('deleted' => 0, 'purged' => 0, 'skipped' => 0);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids), function ($v) { return $v > 0; })));
    if (count($ids) === 0) {
        return $res;
    }
    $selfKey = $side === 'admin' ? 'deleted_admin' : 'deleted_user';
    $otherKey = $side === 'admin' ? 'deleted_user' : 'deleted_admin';
    $now = time();
    store_update('tickets', array(), function ($ts) use ($ids, $side, $ownerId, $selfKey, $otherKey, $now, &$res) {
        $keep = array();
        foreach ($ts as $t) {
            $id = (int)$t['id'];
            if (!in_array($id, $ids, true)) {
                $keep[] = $t;
                continue;
            }
            if ($side === 'user' && $ownerId > 0 && (int)$t['user_id'] !== (int)$ownerId) {
                $res['skipped']++;
                $keep[] = $t;
                continue;
            }
            if (!empty($t[$selfKey])) {
                if (!empty($t[$otherKey])) {
                    $res['purged']++;
                } else {
                    $res['skipped']++;
                    $keep[] = $t;
                }
                continue;
            }
            if (!empty($t[$otherKey])) {
                $res['purged']++;
                continue;
            }
            $t[$selfKey] = $now;
            $res['deleted']++;
            $keep[] = $t;
        }
        return array_values($keep);
    });
    return $res;
}

/* ------------------------------------------------------------------ */
/* 建筑预览存储（data/previews/<任务id>.json）                           */
/* ------------------------------------------------------------------ */

function preview_path($id)
{
    return data_dir() . '/previews/' . (int)$id . '.json';
}

/**
 * 校验并规范化 Worker 回传的预览数据；非法返回 null
 * 结构：{w,l,h,s,p:[{n,c}],c:[..],y:[..]}（均为紧凑字段）
 */
function preview_normalize($raw)
{
    if (is_string($raw)) {
        if (strlen($raw) > 600000) {
            return null;
        }
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return null;
    }
    $w = isset($raw['w']) ? (int)$raw['w'] : 0;
    $l = isset($raw['l']) ? (int)$raw['l'] : 0;
    $h = isset($raw['h']) ? (int)$raw['h'] : 0;
    $s = isset($raw['s']) ? (int)$raw['s'] : 1;
    if ($w < 1 || $l < 1 || $w > 160 || $l > 160 || $w * $l > 20000) {
        return null;
    }
    if ($h < 1) {
        $h = 1;
    }
    if ($h > 4096) {
        $h = 4096;
    }
    if ($s < 1) {
        $s = 1;
    }
    $n = $w * $l;
    if (!isset($raw['p']) || !is_array($raw['p']) || count($raw['p']) < 1 || count($raw['p']) > 80) {
        return null;
    }
    if (!isset($raw['c']) || !is_array($raw['c']) || count($raw['c']) !== $n) {
        return null;
    }
    $pal = array();
    foreach ($raw['p'] as $p) {
        if (!is_array($p)) {
            return null;
        }
        $nm = isset($p['n']) ? (string)$p['n'] : 'unknown';
        $nm = preg_replace('/[^\x20-\x7e]/', '', $nm);
        $nm = substr($nm, 0, 60);
        if ($nm === '') {
            $nm = 'unknown';
        }
        $c = isset($p['c']) ? strtolower((string)$p['c']) : '';
        if (!preg_match('/^#[0-9a-f]{6}$/', $c)) {
            $c = '#8d9aa5';
        }
        $pal[] = array('n' => $nm, 'c' => $c);
    }
    $pn = count($pal);
    $cells = array();
    foreach ($raw['c'] as $c) {
        $c = (int)$c;
        if ($c < 0 || $c > $pn) {
            $c = 0;
        }
        $cells[] = $c;
    }
    $heights = array();
    $srcY = isset($raw['y']) && is_array($raw['y']) ? $raw['y'] : array();
    for ($i = 0; $i < $n; $i++) {
        $v = isset($srcY[$i]) ? (int)$srcY[$i] : 0;
        if ($v < 0) {
            $v = 0;
        }
        if ($v > 4096) {
            $v = 4096;
        }
        $heights[] = $v;
    }
    // 统计顶层方块排行 + 高度范围
    $counts = array_fill(0, $pn + 1, 0);
    $y0 = 0;
    $y1 = 0;
    foreach ($cells as $i => $c) {
        if ($c > 0) {
            $counts[$c]++;
            $yy = $heights[$i] - 1;
            if ($y0 === 0 || $yy < $y0) {
                $y0 = $yy;
            }
            if ($yy > $y1) {
                $y1 = $yy;
            }
        }
    }
    $top = array();
    $order = array();
    for ($i = 1; $i <= $pn; $i++) {
        if ($counts[$i] > 0) {
            $order[] = array('i' => $i, 'k' => $counts[$i]);
        }
    }
    usort($order, function ($a, $b) {
        if ($a['k'] !== $b['k']) {
            return $b['k'] - $a['k'];
        }
        return $a['i'] - $b['i'];
    });
    foreach (array_slice($order, 0, 6) as $o) {
        $top[] = array('n' => $pal[$o['i'] - 1]['n'], 'c' => $pal[$o['i'] - 1]['c'], 'k' => $o['k']);
    }
    if (count($top) === 0) {
        return null;
    }
    return array(
        'v' => 1,
        'w' => $w, 'l' => $l, 'h' => $h, 's' => $s,
        'y0' => $y0, 'y1' => $y1,
        'p' => $pal, 'c' => $cells, 'y' => $heights, 't' => $top,
    );
}

function preview_save($id, $data)
{
    $id = (int)$id;
    if ($id <= 0 || !is_array($data)) {
        return false;
    }
    $dir = data_dir() . '/previews';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    $f = preview_path($id);
    $raw = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = $f . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, $raw, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $f)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function preview_load($id)
{
    $f = preview_path($id);
    if (!is_file($f)) {
        return null;
    }
    $raw = @file_get_contents($f);
    if ($raw === false) {
        return null;
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : null;
}

function preview_delete($id)
{
    $f = preview_path($id);
    if (is_file($f)) {
        @unlink($f);
    }
}

/* ------------------------------------------------------------------ */
/* 邮箱验证码（data/email_codes.json）                                    */
/* ------------------------------------------------------------------ */

function email_norm($e)
{
    return strtolower(trim((string)$e));
}

/**
 * 生成并发送邮箱验证码。成功返回 true；失败返回 false 并写入 $error。
 */
function email_code_send($email, &$error)
{
    $email = email_norm($email);
    $key = sha1($email);
    $now = time();
    $cooldown = max(10, (int)setting('mail_code_cooldown', 60));
    $ttl = max(120, (int)setting('mail_code_ttl', 600));
    $codes = store_read('email_codes', array());
    if (!empty($codes[$key]['at']) && $now - (int)$codes[$key]['at'] < $cooldown) {
        $wait = $cooldown - ($now - (int)$codes[$key]['at']);
        $error = '发送过于频繁，请 ' . $wait . ' 秒后再试';
        return false;
    }
    if (!rate_hit('mail:ip:' . client_ip(), 15, 3600)) {
        $error = '该网络发送次数过多，请稍后再试';
        return false;
    }
    if (!mail_configured()) {
        $error = '邮件服务尚未配置，请联系管理员在后台「系统设置 → 邮件服务」填写 SMTP';
        return false;
    }
    $code = (string)random_int(100000, 999999);
    $siteName = (string)setting('site_name', 'JTS Build');
    $html = mail_code_template($code, $ttl, $siteName);
    $err = '';
    if (!jts_send_mail($email, '', '【' . $siteName . '】邮箱验证码 ' . $code, $html, $err)) {
        $error = '验证码邮件发送失败：' . $err;
        return false;
    }
    store_update('email_codes', array(), function ($cs) use ($key, $code, $ttl, $now) {
        foreach ($cs as $k => $v) {
            if (!is_array($v) || (isset($v['exp']) && (int)$v['exp'] < $now - 86400)) {
                unset($cs[$k]);
            }
        }
        $cs[$key] = array('h' => hash('sha256', $code), 'at' => $now, 'exp' => $now + $ttl, 'tries' => 0);
        return $cs;
    });
    return true;
}

/**
 * 校验邮箱验证码（一次性，成功即作废；错 5 次作废）
 */
function email_code_check($email, $code, &$error)
{
    $email = email_norm($email);
    $key = sha1($email);
    $code = trim((string)$code);
    $ok = false;
    $now = time();
    if ($email === '' || !preg_match('/^\d{6}$/', $code)) {
        $error = '请输入 6 位数字邮箱验证码';
        return false;
    }
    store_update('email_codes', array(), function ($cs) use ($key, $code, $now, &$ok, &$error) {
        if (!isset($cs[$key]) || !is_array($cs[$key])) {
            $error = '请先点击「发送验证码」获取邮箱验证码';
            return $cs;
        }
        $rec = $cs[$key];
        if ((int)$rec['exp'] < $now) {
            unset($cs[$key]);
            $error = '邮箱验证码已过期，请重新发送';
            return $cs;
        }
        if ((int)$rec['tries'] >= 5) {
            unset($cs[$key]);
            $error = '验证码错误次数过多，请重新获取';
            return $cs;
        }
        if (!hash_equals((string)$rec['h'], hash('sha256', $code))) {
            $cs[$key]['tries'] = (int)$rec['tries'] + 1;
            $left = 5 - (int)$cs[$key]['tries'];
            $error = '邮箱验证码不正确' . ($left > 0 ? '（还可尝试 ' . $left . ' 次）' : '，请重新获取');
            if ($left <= 0) {
                unset($cs[$key]);
            }
            return $cs;
        }
        unset($cs[$key]);
        $ok = true;
        return $cs;
    });
    return $ok;
}

/* ------------------------------------------------------------------ */
/* Worker / 机器人                                                      */
/* ------------------------------------------------------------------ */

function workers_touch($name)
{
    $name = $name !== '' ? substr($name, 0, 60) : 'worker';
    store_update('workers', array(), function ($ws) use ($name) {
        $ws[$name] = time();
        return $ws;
    });
}

function workers_last_seen()
{
    $ws = store_read('workers', array());
    $max = 0;
    foreach ($ws as $t) {
        if ((int)$t > $max) {
            $max = (int)$t;
        }
    }
    return $max;
}

function worker_online()
{
    $limit = (int)setting('worker_online_seconds', 45);
    $last = workers_last_seen();
    return $last > 0 && (time() - $last) <= max(10, $limit);
}

function bot_state($bot)
{
    if (isset($bot['status']) && $bot['status'] === 'disabled') {
        return 'disabled';
    }
    if ((int)$bot['current_task'] > 0) {
        return 'busy';
    }
    if (bot_verify_blocked($bot)) {
        return 'verify';
    }
    return worker_online() ? 'idle' : 'offline';
}

function bot_state_meta($state, $forFront = false)
{
    $map = array(
        'idle' => array('空闲', 'green'),
        'busy' => array('任务中', 'amber'),
        'offline' => $forFront ? array('排队等待', 'gray') : array('执行器离线', 'gray'),
        'disabled' => array('已停用', 'red'),
        // 账号可用性检查未通过（需安全验证 / 检查中 / 检查失败）：前台统一显示「维护中」，不暴露细节
        'verify' => $forFront ? array('维护中', 'gray') : array('需安全验证', 'red'),
    );
    return isset($map[$state]) ? $map[$state] : array($state, 'gray');
}

/** 机器人账号可用性检查状态（v1.1.7）：'' 未检查 / pending 待检查 / checking 检查中 / ok 通过 / need_verify 需安全验证 / error 检查失败 */
function bot_verify_state($bot)
{
    $s = is_array($bot) && isset($bot['verify_state']) ? (string)$bot['verify_state'] : '';
    return in_array($s, array('pending', 'checking', 'ok', 'need_verify', 'error'), true) ? $s : '';
}

function bot_verify_meta($state)
{
    $map = array(
        '' => array('未检查', 'gray'),
        'pending' => array('等待检查', 'amber'),
        'checking' => array('检查中', 'amber'),
        'ok' => array('检查通过', 'green'),
        'need_verify' => array('需安全验证', 'red'),
        'error' => array('检查失败', 'red'),
    );
    return isset($map[$state]) ? $map[$state] : array($state, 'gray');
}

/** 机器人当前是否因账号检查未通过而不可用（需安全验证 / 待检查 / 检查中） */
function bot_verify_blocked($bot)
{
    if (!is_array($bot)) {
        return false;
    }
    $s = bot_verify_state($bot);
    return $s === 'need_verify' || $s === 'pending' || $s === 'checking';
}

/** 需要管理员处理的机器人数量（需安全验证 / 待检查 / 检查中 / 检查失败），用于导航徽标提醒 */
function bots_needing_verify_count()
{
    $n = 0;
    foreach (bots_all() as $b) {
        if (isset($b['status']) && $b['status'] === 'disabled') {
            continue;
        }
        $s = bot_verify_state($b);
        if ($s === 'need_verify' || $s === 'pending' || $s === 'checking' || $s === 'error') {
            $n++;
        }
    }
    return $n;
}

function bot_method_label($m)
{
    $map = array('token' => 'user-token', 'cookie' => 'Cookie(sauth_json)', 'password' => '账号密码');
    return isset($map[$m]) ? $map[$m] : $m;
}

function bots_all()
{
    return store_read('bots', array());
}

function find_bot($id)
{
    $bots = bots_all();
    $i = row_index($bots, $id);
    return $i >= 0 ? $bots[$i] : null;
}

/** 状态徽章 HTML */
function badge($label, $color)
{
    return '<span class="badge badge-' . h($color) . '">' . h($label) . '</span>';
}

/** 分页：返回 slice 与分页 HTML */
function paginate($rows, $page, $perPage, $urlBase)
{
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($pages, (int)$page));
    $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);
    $html = '';
    if ($pages > 1) {
        $html .= '<div class="pager">';
        if ($page > 1) {
            $html .= '<a class="pg" href="' . h($urlBase . '&page=' . ($page - 1)) . '">‹</a>';
        }
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === $page) {
                $html .= '<span class="pg current">' . $i . '</span>';
            } elseif ($i <= 2 || $i > $pages - 2 || abs($i - $page) <= 1) {
                $html .= '<a class="pg" href="' . h($urlBase . '&page=' . $i) . '">' . $i . '</a>';
            } elseif (abs($i - $page) === 2) {
                $html .= '<span class="pg gap">…</span>';
            }
        }
        if ($page < $pages) {
            $html .= '<a class="pg" href="' . h($urlBase . '&page=' . ($page + 1)) . '">›</a>';
        }
        $html .= '</div>';
    }
    return array('rows' => $slice, 'html' => $html, 'page' => $page, 'pages' => $pages, 'total' => $total);
}

/** 随机激活码：JTS-XXXX-XXXX-XXXX */
function gen_code($prefix = 'JTS')
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $parts = array();
    for ($g = 0; $g < 3; $g++) {
        $s = '';
        for ($i = 0; $i < 4; $i++) {
            $s .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $parts[] = $s;
    }
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix));
    if ($prefix === '') {
        $prefix = 'JTS';
    }
    return $prefix . '-' . implode('-', $parts);
}

/** 简易错误页（当布局不方便用时） */
function render_error($title, $message)
{
    http_response_code(200);
    $GLOBALS['pageTitle'] = $title;
    $messageOut = $message;
    require JTS_ROOT . '/views/error.php';
    exit;
}
