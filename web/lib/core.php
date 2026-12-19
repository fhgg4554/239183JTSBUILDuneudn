<?php
/**
 * JTS Build Web —— 核心函数库
 * 兼容 PHP 7.0+；关键操作全部服务端渲染 + 表单 POST，不依赖前端 JS。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/store.php';

define('JTS_WEB_VERSION', '1.0.0');

/* ------------------------------------------------------------------ */
/* 会话                                                                 */
/* ------------------------------------------------------------------ */

function jts_session_start()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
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
}

/* ------------------------------------------------------------------ */
/* 安装与设置                                                           */
/* ------------------------------------------------------------------ */

function default_settings()
{
    return array(
        'site_name' => 'JTS Build',
        'site_sub' => '网易我的世界 · 建筑导入云平台',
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
        'gh_dispatch' => 0,            // 1=上传/确认任务后自动触发 GitHub Actions 工作流
        'gh_repo' => '',               // 例如 fhgg4554/JTSBuild
        'gh_workflow' => 'worker.yml', // 工作流文件名
        'gh_ref' => 'main',            // 分支
        'gh_token' => '',              // GitHub 令牌（需 Actions 读写权限）
        'gh_api_base' => 'https://api.github.com',
        'installed_at' => 0,
    );
}

/** 读取设置（带进程内缓存） */
function settings()
{
    if (isset($GLOBALS['__jts_settings'])) {
        return $GLOBALS['__jts_settings'];
    }
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $def = default_settings();
    $s = store_read('settings', array());
    if (!is_array($s) || empty($s['installed_at'])) {
        $s = array_merge($def, is_array($s) ? $s : array());
        $s['worker_key'] = bin2hex(random_bytes(16));
        $s['installed_at'] = time();
        $p = isset($s['price']) && is_array($s['price']) ? $s['price'] : array();
        $s['price'] = array_merge($def['price'], $p);
        store_write('settings', $s);
    }
    $s['price'] = array_merge($def['price'], isset($s['price']) && is_array($s['price']) ? $s['price'] : array());
    $cache = $s;
    return $cache;
}

function setting($key, $default = null)
{
    $s = settings();
    return isset($s[$key]) ? $s[$key] : $default;
}

/** 清掉 settings 进程内缓存（保存设置后调用） */
function settings_reload()
{
    // 利用 store_read 重新读：settings() 的静态缓存在同一请求内不会刷新，
    // 所以保存设置后直接返回新数组并通过 $GLOBALS 传递
    $def = default_settings();
    $s = store_read('settings', array());
    $s = array_merge($def, is_array($s) ? $s : array());
    $s['price'] = array_merge($def['price'], isset($s['price']) && is_array($s['price']) ? $s['price'] : array());
    $GLOBALS['__jts_settings'] = $s;
    return $s;
}

/** 写设置 */
function save_settings($new)
{
    $s = array_merge(settings(), $new);
    store_write('settings', $s);
    $GLOBALS['__jts_settings'] = $s;
    return $s;
}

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
 * 失败原因写入 data/dispatch.json，管理后台「系统设置」可见。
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

/** 首次访问时确保管理员账号存在（admin / admin888，登录后请立刻改密码） */
function ensure_installed()
{
    if (!store_exists('users')) {
        store_update('users', array(), function ($users) {
            if (count($users) === 0) {
                $users[] = array(
                    'id' => 1,
                    'username' => 'admin',
                    'email' => '',
                    'pass' => password_hash('admin888', PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'points' => 0,
                    'status' => 'active',
                    'api_token' => bin2hex(random_bytes(16)),
                    'created_at' => time(),
                    'last_login' => 0,
                );
            }
            return $users;
        });
    }
    $dirs = array(data_dir(), data_dir() . '/files');
    foreach ($dirs as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
    }
    if (!is_file(data_dir() . '/.htaccess')) {
        @file_put_contents(data_dir() . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    if (!is_file(data_dir() . '/index.html')) {
        @file_put_contents(data_dir() . '/index.html', '');
    }
}

/* ------------------------------------------------------------------ */
/* 通用小工具                                                           */
/* ------------------------------------------------------------------ */

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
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

/** 站点根地址（不含末尾 /） */
function site_base()
{
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $dir = str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php'));
    $dir = rtrim($dir, '/');
    return (is_https() ? 'https' : 'http') . '://' . $host . $dir;
}

/** 页面地址 index.php?p=xxx&... */
function page_url($p, $params = array())
{
    $q = array('p' => $p);
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '') {
            $q[$k] = $v;
        }
    }
    return 'index.php?' . http_build_query($q);
}

function redirect_to($url)
{
    header('Location: ' . $url);
    exit;
}

function flash($type, $msg)
{
    if (!isset($_SESSION['flash'])) {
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

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_ok()
{
    $t = isset($_POST['csrf']) ? $_POST['csrf'] : '';
    return is_string($t) && $t !== '' && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

function post_val($k, $default = '')
{
    return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $default;
}

function get_val($k, $default = '')
{
    return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $default;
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
    if (function_exists("mb_strlen")) {
        return mb_strlen($s, "UTF-8");
    }
    return (int)preg_match_all("/./us", $s);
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

/** 数字带千分位 */
function fmt_num($n)
{
    return number_format((float)$n);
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

function is_admin()
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function require_login()
{
    if (!current_user()) {
        flash('warn', '请先登录');
        redirect_to(page_url('login'));
    }
}

function require_admin()
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        render_error('无权访问', '该页面仅管理员可见。');
    }
}

/** 当前页面是否需要管理员权限 */
function is_admin_page($p)
{
    return strpos($p, 'admin') === 0;
}

/* ------------------------------------------------------------------ */
/* 积分与流水                                                           */
/* ------------------------------------------------------------------ */

/**
 * 调整用户积分并写流水（原子操作）
 *
 * @param int    $uid
 * @param int    $delta  正数加、负数减
 * @param string $type   redeem / deduct / refund / admin / register
 * @param string $note   备注
 * @param string $ref    关联单号（任务 id / 激活码）
 * @return array  array('ok'=>bool, 'balance'=>int, 'error'=>string)
 */
function user_add_points($uid, $delta, $type, $note, $ref = '')
{
    $delta = (int)$delta;
    $res = array('ok' => false, 'balance' => 0, 'error' => '');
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
        // 流水单独一张表，拿到锁后再追加，避免 users 锁里再嵌套锁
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

/**
 * 按方块数计算积分：
 *   ≤ t1_max(5000)                → t1_points(1)
 *   ≤ t2_max(10000)               → t2_points(3)
 *   >  t2_max                     → t3_base(5) + ceil((blocks - t2_max) / step_blocks(10000)) * step_points(3)
 */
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

/** 计费规则的一句话说明（给页面展示） */
function price_rule_text($p = null)
{
    if ($p === null) {
        $p = price_config();
    }
    return '≤' . fmt_num($p['t1_max']) . ' 方块 ' . $p['t1_points'] . ' 积分；'
        . fmt_num($p['t1_max']) . '～' . fmt_num($p['t2_max']) . ' 方块 ' . $p['t2_points'] . ' 积分；'
        . '超过 ' . fmt_num($p['t2_max']) . ' 方块 ' . $p['t3_base'] . ' 积分，其后每 ' . fmt_num($p['step_blocks']) . ' 方块加 ' . $p['step_points'] . ' 积分（不足按一份计）。';
}

/** 计费明细（给任务确认页展示） */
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
 * 校验服务器标识：#8位数字（租赁服）或 @房间号/关键词（联机大厅）
 * @return array array('ok'=>bool, 'mode'=>'rental'|'lobby', 'code'=>string, 'error'=>string)
 */
function validate_target($raw)
{
    $raw = trim((string)$raw);
    $out = array('ok' => false, 'mode' => 'rental', 'code' => '', 'error' => '');
    if ($raw === '') {
        $out['error'] = '请填写服务器：租赁服写 #8位服号，联机大厅写 @房间号';
        return $out;
    }
    $c0 = substr($raw, 0, 1);
    if ($c0 === '@') {
        $code = trim(substr($raw, 1));
        if ($code === '') {
            $out['error'] = '联机大厅房间号为空（写法：@房间号）';
            return $out;
        }
        if (preg_match('/\s/', $code)) {
            $out['error'] = '联机大厅房间号不能包含空格';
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
    $out['error'] = '无法识别的服务器：租赁服写 #8位服号，联机大厅写 @房间号';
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
        if ($e !== '') {
            $arr[] = $e;
        }
    }
    return $arr;
}

/** 文件名的小写扩展名（.mcworld.zip 取 zip） */
function file_ext($name)
{
    $p = strrpos($name, '.');
    if ($p === false) {
        return '';
    }
    return strtolower(substr($name, $p + 1));
}

/** 任务状态 → 显示文字与样式 */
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
/* Worker / 机器人                                                      */
/* ------------------------------------------------------------------ */

/** Worker 心跳（poll 时调用） */
function workers_touch($name)
{
    $name = $name !== '' ? substr($name, 0, 60) : 'worker';
    store_update('workers', array(), function ($ws) use ($name) {
        $ws[$name] = time();
        return $ws;
    });
}

/** Worker 最后在线时间；没有记录返回 0 */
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

/** 执行器（Worker）是否在线 */
function worker_online()
{
    $limit = (int)setting('worker_online_seconds', 45);
    $last = workers_last_seen();
    return $last > 0 && (time() - $last) <= max(10, $limit);
}

/** 机器人当前显示状态：busy / idle / offline / disabled */
function bot_state($bot)
{
    if (isset($bot['status']) && $bot['status'] === 'disabled') {
        return 'disabled';
    }
    if ((int)$bot['current_task'] > 0) {
        return 'busy';
    }
    return worker_online() ? 'idle' : 'offline';
}

function bot_state_meta($state)
{
    $map = array(
        'idle' => array('空闲', 'green'),
        'busy' => array('任务中', 'amber'),
        'offline' => array('执行器离线', 'gray'),
        'disabled' => array('已停用', 'red'),
    );
    return isset($map[$state]) ? $map[$state] : array($state, 'gray');
}

/** 机器人凭据方式显示名 */
function bot_method_label($m)
{
    $map = array('token' => 'user-token', 'cookie' => 'Cookie(sauth_json)', 'password' => '账号密码');
    return isset($map[$m]) ? $map[$m] : $m;
}

/** 取可用于选择/派发的机器人列表 */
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

/** 给任务详情用的状态徽章 HTML */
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
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === $page) {
                $html .= '<span class="pg current">' . $i . '</span>';
            } else {
                $html .= '<a class="pg" href="' . h($urlBase . '&page=' . $i) . '">' . $i . '</a>';
            }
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
    require JTS_ROOT . '/views/error.php';
    exit;
}
