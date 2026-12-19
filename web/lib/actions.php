<?php
/**
 * JTS Build Web —— 前台表单动作处理（全部 POST + PRG 重定向）
 * v1.1.0：邮箱验证码注册、人机验证、一次性表单令牌防重复提交、积分扣费/退款。
 * 管理后台动作在独立目录 JTSBuildAdmin/lib/admin_actions.php。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/* ------------------------------------------------------------------ */
/* 入口                                                                 */
/* ------------------------------------------------------------------ */

function handle_action()
{
    if (empty($_POST['act'])) {
        return;
    }
    $act = (string)$_POST['act'];
    // 未登录时只允许公开动作；其余一律要求登录
    $public = array('login', 'register', 'send_email_code');
    if (!in_array($act, $public, true) && !current_user()) {
        flash('warn', '请先登录');
        redirect_to(page_url('login'));
    }
    $failUrl = current_user() ? page_url('home') : (($act === 'register' || $act === 'send_email_code') ? page_url('register') : page_url('login'));
    if (!csrf_ok()) {
        flash('err', '请求已过期（安全校验失败），请刷新页面后重试');
        redirect_to($failUrl);
    }

    switch ($act) {
        case 'login':             act_login(); break;
        case 'register':          act_register(); break;
        case 'send_email_code':   act_send_email_code(); break;
        case 'logout':            act_logout(); break;
        case 'task_create':       act_task_create(); break;
        case 'task_confirm':      act_task_confirm(); break;
        case 'task_cancel':       act_task_cancel(); break;
        case 'task_reparse':      act_task_reparse(); break;
        case 'task_bulk_delete':  act_task_bulk_delete(); break;
        case 'ticket_create':     act_ticket_create(); break;
        case 'ticket_reply':      act_ticket_reply(); break;
        case 'ticket_close':      act_ticket_close(); break;
        case 'ticket_bulk_delete': act_ticket_bulk_delete(); break;
        case 'redeem':            act_redeem(); break;
        case 'profile_password':  act_profile_password(); break;
        default:
            flash('err', '未知操作：' . u_sub($act, 0, 30));
            redirect_to($failUrl);
    }
}

/* ------------------------------------------------------------------ */
/* 登录 / 注册 / 邮箱验证码 / 退出                                        */
/* ------------------------------------------------------------------ */

/** 记住上次登录填写的用户名（失败回填用） */
function login_keep_old($name)
{
    $_SESSION['login_old'] = u_sub(trim((string)$name), 0, 40);
}

/** 记住注册表单已填的用户名与邮箱（失败/发送验证码后回填） */
function reg_keep_old($name, $email)
{
    $_SESSION['reg_old'] = array(
        'username' => u_sub(trim((string)$name), 0, 40),
        'email'    => u_sub(trim((string)$email), 0, 120),
    );
}

/** 密码强度：8~64 位，同时包含字母和数字（新注册 / 改密使用） */
function password_strong_enough($pass)
{
    $len = strlen($pass);
    if ($len < 8 || $len > 64) {
        return false;
    }
    return preg_match('/[A-Za-z]/', $pass) === 1 && preg_match('/\d/', $pass) === 1;
}

/** 某邮箱验证码当前状态：sent 是否已发、left 重发倒计时（秒）、exp_left 有效期剩余（秒） */
function email_code_state($email)
{
    $out = array('sent' => false, 'left' => 0, 'exp_left' => 0);
    $email = email_norm($email);
    if ($email === '') {
        return $out;
    }
    $codes = store_read('email_codes', array());
    $key = sha1($email);
    if (empty($codes[$key]) || !is_array($codes[$key])) {
        return $out;
    }
    $rec = $codes[$key];
    $now = time();
    $cooldown = max(10, (int)setting('mail_code_cooldown', 60));
    $out['sent'] = true;
    $out['left'] = max(0, $cooldown - ($now - (int)$rec['at']));
    $out['exp_left'] = max(0, (int)$rec['exp'] - $now);
    if ($out['exp_left'] <= 0) {
        $out['sent'] = false;
    }
    return $out;
}

function act_login()
{
    $back = page_url('login');
    post_form_guard($back);
    $name = post_val('username');
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if ($name === '' || $pass === '') {
        login_keep_old($name);
        flash('err', '请输入用户名和密码');
        redirect_to($back);
    }
    $key = login_fail_key($name);
    $max = max(3, (int)setting('login_max_fails', 10));
    if (throttle_count($key, 900) >= $max) {
        login_keep_old($name);
        flash('err', '登录失败次数过多，请 15 分钟后再试');
        redirect_to($back);
    }
    // 连续失败达到阈值后必须通过人机验证
    if (login_need_captcha($name)) {
        if (!jts_captcha_available()) {
            flash('err', '该账号登录需要图形验证码，但服务器缺少 GD 扩展，请联系管理员');
            login_keep_old($name);
            redirect_to($back);
        }
        $cap = post_val('captcha');
        if (!jts_captcha_check('login', $cap)) {
            throttle_add_event($key, 900);
            login_keep_old($name);
            flash('err', jts_captcha_error($cap));
            redirect_to($back);
        }
    }
    $u = find_user_by_name($name);
    if (!$u || !password_verify($pass, $u['pass'])) {
        throttle_add_event($key, 900);
        $left = max(0, $max - throttle_count($key, 900));
        login_keep_old($name);
        flash('err', '账号或密码错误' . ($left > 0 ? '（15 分钟内还可尝试 ' . $left . ' 次）' : '，请稍后再试'));
        redirect_to($back);
    }
    if ($u['status'] !== 'active') {
        login_keep_old($name);
        flash('err', '该账号已被禁用，请联系管理员');
        redirect_to($back);
    }
    throttle_clear($key);
    session_regenerate_id(true);
    unset($_SESSION['csrf'], $_SESSION['ft'], $_SESSION['login_old'], $_SESSION['lobby_old'], $_SESSION['reg_old']);
    $_SESSION['uid'] = (int)$u['id'];
    store_update('users', array(), function ($users) use ($u) {
        $i = row_index($users, $u['id']);
        if ($i >= 0) {
            $users[$i]['last_login'] = time();
        }
        return $users;
    });
    flash('ok', '欢迎回来，' . $u['username']);
    redirect_to($u['role'] === 'admin' ? admin_url('admin') : page_url('home'));
}

/** 第一步：校验图形验证码与邮箱，发送邮箱验证码 */
function act_send_email_code()
{
    $back = page_url('register');
    if (current_user()) {
        redirect_to(page_url('home'));
    }
    post_form_guard($back);
    $name = post_val('username');
    $email = email_norm(post_val('email'));
    reg_keep_old($name, $email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        flash('err', '请先填写正确的邮箱地址');
        redirect_to($back);
    }
    if (find_user_by_email($email)) {
        flash('err', '该邮箱已被注册，请直接登录或更换邮箱');
        redirect_to($back);
    }
    if (jts_captcha_required()) {
        if (!jts_captcha_available()) {
            flash('err', '人机验证组件不可用（服务器缺少 GD 扩展），请联系管理员');
            redirect_to($back);
        }
        $cap = post_val('captcha');
        if (!jts_captcha_check('register', $cap)) {
            flash('err', jts_captcha_error($cap));
            redirect_to($back);
        }
    }
    // 同一浏览器 / IP 的发送频率限制
    if (!rate_hit('mail:br:' . client_ip(), 10, 600)) {
        flash('err', '验证码发送过于频繁，请稍后再试');
        redirect_to($back);
    }
    $err = '';
    if (!email_code_send($email, $err)) {
        flash('err', $err);
        redirect_to($back);
    }
    $_SESSION['reg_email_sent'] = array('email' => $email, 'at' => time());
    $mins = max(1, (int)ceil(((int)setting('mail_code_ttl', 600)) / 60));
    flash('ok', '邮箱验证码已发送至 ' . $email . '，' . $mins . ' 分钟内有效，请查收邮件（含垃圾箱）');
    redirect_to($back);
}

function act_register()
{
    $back = page_url('register');
    if (current_user()) {
        redirect_to(page_url('home'));
    }
    post_form_guard($back);
    $name = post_val('username');
    $email = email_norm(post_val('email'));
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pass2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    $code = post_val('email_code');
    reg_keep_old($name, $email);

    $mailOn = (int)setting('mail_enabled', 1) === 1;
    $bad = '';
    if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $name)) {
        $bad = '用户名需 2~20 位（中文、字母、数字、下划线）';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $bad = '请填写正确的邮箱地址（注册必须绑定邮箱）';
    } elseif (!password_strong_enough($pass)) {
        $bad = '密码需 8~64 位，且同时包含字母和数字';
    } elseif ($pass !== $pass2) {
        $bad = '两次输入的密码不一致';
    } elseif (find_user_by_name($name)) {
        $bad = '用户名已被占用';
    } elseif (find_user_by_email($email)) {
        $bad = '该邮箱已被注册，请直接登录或更换邮箱';
    }
    if ($bad !== '') {
        flash('err', $bad);
        redirect_to($back);
    }
    if (!rate_hit('reg:ip:' . client_ip(), 6, 3600)) {
        flash('err', '当前网络注册次数过多，请稍后再试');
        redirect_to($back);
    }
    if ($mailOn) {
        if (!mail_configured()) {
            flash('err', '邮件服务尚未配置，暂时无法完成邮箱验证注册，请联系管理员');
            redirect_to($back);
        }
        $err = '';
        if (!email_code_check($email, $code, $err)) {
            flash('err', $err);
            redirect_to($back);
        }
    } elseif (jts_captcha_required()) {
        // 未开启邮箱验证时，至少通过图形验证码
        if (!jts_captcha_available()) {
            flash('err', '人机验证组件不可用（服务器缺少 GD 扩展），请联系管理员');
            redirect_to($back);
        }
        $cap = post_val('captcha');
        if (!jts_captcha_check('register', $cap)) {
            flash('err', jts_captcha_error($cap));
            redirect_to($back);
        }
    }

    $newId = 0;
    $hash = password_hash($pass, PASSWORD_DEFAULT);
    store_update('users', array(), function ($users) use ($name, $email, $hash, &$newId) {
        foreach ($users as $u) {
            if (strcasecmp($u['username'], $name) === 0) {
                return $users;
            }
            if (isset($u['email']) && $u['email'] !== '' && strtolower($u['email']) === $email) {
                return $users;
            }
        }
        $newId = next_id($users);
        $users[] = array(
            'id' => $newId,
            'username' => $name,
            'email' => $email,
            'pass' => $hash,
            'role' => 'user',
            'points' => 0,
            'status' => 'active',
            'email_verified' => 1,
            'email_verified_at' => time(),
            'reg_ip' => client_ip(),
            'api_token' => bin2hex(random_bytes(16)),
            'created_at' => time(),
            'last_login' => time(),
        );
        return $users;
    });
    if ($newId <= 0) {
        flash('err', '用户名或邮箱已被占用，请更换后重试');
        redirect_to($back);
    }
    $bonus = (int)setting('register_points', 0);
    if ($bonus > 0) {
        user_add_points($newId, $bonus, 'register', '注册赠送', '');
    }
    session_regenerate_id(true);
    unset($_SESSION['csrf'], $_SESSION['ft'], $_SESSION['reg_old'], $_SESSION['reg_email_sent'], $_SESSION['lobby_old']);
    $_SESSION['uid'] = $newId;
    flash('ok', '注册成功，邮箱已验证' . ($bonus > 0 ? '，赠送 ' . $bonus . ' 积分' : ''));
    redirect_to(page_url('home'));
}

function act_logout()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], isset($p['domain']) ? $p['domain'] : '', !empty($p['secure']), true);
    }
    session_destroy();
    redirect_to(page_url('landing'));
}

/* ------------------------------------------------------------------ */
/* 导入大厅：上传 → 待解析                                               */
/* ------------------------------------------------------------------ */

function lobby_keep_old($u)
{
    $_SESSION['lobby_old'] = array(
        'target'  => u_sub(post_val('target'), 0, 24),
        'x'       => u_sub(post_val('x', '0'), 0, 12),
        'y'       => u_sub(post_val('y', '0'), 0, 12),
        'z'       => u_sub(post_val('z', '0'), 0, 12),
        'bot_id'  => (int)post_val('bot_id', '0'),
    );
}

function act_task_create()
{
    $u = current_user();
    $back = page_url('lobby');

    // 上传大小超过 post_max_size 时，PHP 会把 $_POST / $_FILES 全部清空
    $clen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($clen > 0 && empty($_POST) && empty($_FILES)) {
        flash('err', '文件太大，超过了服务器允许的上传大小（php.ini 的 post_max_size）');
        redirect_to($back);
    }
    // CSRF + 一次性表单令牌（防重复提交 / 重放）
    post_form_guard($back);
    lobby_keep_old($u);

    if (!rate_hit('upload:uid:' . (int)$u['id'], 30, 600)) {
        flash('err', '上传过于频繁，请稍后再试');
        redirect_to($back);
    }
    if (empty($_FILES['file']) || !isset($_FILES['file']['error'])) {
        flash('err', '请选择一个建筑文件');
        redirect_to($back);
    }
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $map = array(
            UPLOAD_ERR_INI_SIZE   => '文件超过服务器 upload_max_filesize 限制',
            UPLOAD_ERR_FORM_SIZE  => '文件超过表单大小限制',
            UPLOAD_ERR_PARTIAL    => '文件只上传了一部分，请重试',
            UPLOAD_ERR_NO_FILE    => '没有选择文件',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录（php.ini 的 upload_tmp_dir）',
            UPLOAD_ERR_CANT_WRITE => '服务器写入临时文件失败',
            UPLOAD_ERR_EXTENSION  => '上传被 PHP 扩展拦截',
        );
        flash('err', isset($map[$f['error']]) ? $map[$f['error']] : ('上传失败（错误码 ' . (int)$f['error'] . '）'));
        redirect_to($back);
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        flash('err', '上传文件校验失败，请重新选择文件上传');
        redirect_to($back);
    }

    $orig = basename(str_replace('\\', '/', (string)$f['name']));
    $orig = preg_replace('/[\x00-\x1f\x7f]/', '', $orig);
    if (u_len($orig) > 120) {
        $orig = u_sub($orig, 0, 120);
    }
    $ext = file_ext($orig);
    $allowed = allowed_exts();
    $maxMb = (int)setting('max_upload_mb', 200);
    if (!in_array($ext, $allowed, true)) {
        flash('err', '不支持的文件类型 .' . $ext . '（支持：' . implode(' / ', $allowed) . '）');
        redirect_to($back);
    }
    if ((int)$f['size'] <= 0) {
        flash('err', '文件是空的');
        redirect_to($back);
    }
    if ($maxMb > 0 && (int)$f['size'] > $maxMb * 1048576) {
        flash('err', '文件超过大小限制（最大 ' . $maxMb . ' MB）');
        redirect_to($back);
    }

    // 服务器标识与坐标
    $tinfo = validate_target(post_val('target'));
    if (!$tinfo['ok']) {
        flash('err', $tinfo['error']);
        redirect_to($back);
    }
    $x = parse_coord(post_val('x', '0'), 0);
    $y = parse_coord(post_val('y', '0'), 0);
    $z = parse_coord(post_val('z', '0'), 0);
    if ($x === null || $y === null || $z === null) {
        flash('err', '坐标必须是整数（例如 100 64 -200）');
        redirect_to($back);
    }
    $serverPass = u_sub(post_val('server_pass'), 0, 64);
    $botId = (int)post_val('bot_id', '0');
    $botName = '';
    if ($botId > 0) {
        $b = find_bot($botId);
        if (!$b || (isset($b['status']) && $b['status'] === 'disabled')) {
            flash('err', '所选机器人不可用，请重新选择');
            redirect_to($back);
        }
        $botName = $b['name'];
    }

    if (!is_dir(data_dir() . '/files')) {
        @mkdir(data_dir() . '/files', 0775, true);
    }
    $newId = 0;
    $stored = '';
    store_update('tasks', array(), function ($tasks) use ($u, $orig, $ext, $f, $tinfo, $serverPass, $x, $y, $z, $botId, $botName, &$newId, &$stored) {
        $newId = next_id($tasks);
        $stored = $newId . '_' . date('Ymd') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $tasks[] = array(
            'id' => $newId,
            'user_id' => (int)$u['id'],
            'username' => $u['username'],
            'file' => $stored,
            'orig_name' => $orig,
            'size' => (int)$f['size'],
            'blocks' => 0,
            'width' => 0,
            'height' => 0,
            'length' => 0,
            'format' => '',
            'parse_error' => '',
            'points_cost' => 0,
            'points_paid' => 0,
            'refunded' => false,
            'status' => 'pending_parse',
            'target' => $tinfo['mode'] === 'lobby' ? '@' . $tinfo['code'] : '#' . $tinfo['code'],
            'target_mode' => $tinfo['mode'],
            'password' => $serverPass,
            'x' => $x,
            'y' => $y,
            'z' => $z,
            'bot_id' => $botId,
            'bot_name' => $botName,
            'progress' => 0,
            'message' => '等待解析',
            'log' => '',
            'has_preview' => false,
            'preview_at' => 0,
            'created_at' => time(),
            'parsed_at' => 0,
            'started_at' => 0,
            'finished_at' => 0,
        );
        return $tasks;
    });
    $dest = data_dir() . '/files/' . $stored;
    if ($newId <= 0 || !@move_uploaded_file($f['tmp_name'], $dest)) {
        flash('err', '保存上传文件失败，请检查 data/files 目录是否可写');
        redirect_to($back);
    }
    @chmod($dest, 0644);
    unset($_SESSION['lobby_old']);
    gh_dispatch('上传任务 #' . $newId . '，需要解析');
    flash('ok', '文件已上传，正在等待解析方块数并生成建筑预览（通常几秒内完成）');
    redirect_to(page_url('task', array('id' => $newId)));
}

/* ------------------------------------------------------------------ */
/* 用户：确认导入（扣分）/ 取消 / 重新解析                                */
/* ------------------------------------------------------------------ */

function act_task_confirm()
{
    $u = current_user();
    $id = (int)post_val('id', '0');
    $back = page_url('task', array('id' => $id));
    $task = find_task($id);
    if (!$task || !task_visible_on($task, 'user') || (int)$task['user_id'] !== (int)$u['id']) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    post_form_guard($back);
    if (!rate_hit('confirm:uid:' . (int)$u['id'], 40, 600)) {
        flash('err', '操作过于频繁，请稍后再试');
        redirect_to($back);
    }
    if ($task['status'] !== 'awaiting_confirm') {
        $meta = task_status_meta($task['status']);
        flash('err', '该任务当前状态不能确认导入（' . $meta[0] . '）');
        redirect_to($back);
    }
    $tinfo = validate_target(post_val('target', $task['target']));
    if (!$tinfo['ok']) {
        flash('err', $tinfo['error']);
        redirect_to($back);
    }
    $x = parse_coord(post_val('x', (string)$task['x']), $task['x']);
    $y = parse_coord(post_val('y', (string)$task['y']), $task['y']);
    $z = parse_coord(post_val('z', (string)$task['z']), $task['z']);
    if ($x === null || $y === null || $z === null) {
        flash('err', '坐标必须是整数');
        redirect_to($back);
    }
    $serverPass = u_sub(post_val('server_pass', (string)$task['password']), 0, 64);
    $botId = (int)post_val('bot_id', (string)$task['bot_id']);
    $bot = find_bot($botId);
    if (!$bot || (isset($bot['status']) && $bot['status'] === 'disabled') || bot_verify_blocked($bot)) {
        flash('err', '请选择一个可用的机器人');
        redirect_to($back);
    }
    if ((int)$bot['current_task'] > 0) {
        flash('err', '机器人「' . $bot['name'] . '」正在执行其它任务，请换一个或稍后再试');
        redirect_to($back);
    }

    $cost = calc_points((int)$task['blocks']);
    // 余额实时读取（避免旧页面缓存导致误判）
    $fresh = current_user_refresh();
    $freshUser = find_user((int)$u['id']);
    $balance = $freshUser ? (int)$freshUser['points'] : (int)$u['points'];
    if ($cost > 0 && $balance < $cost) {
        flash('err', '积分不足：本次需要 ' . $cost . ' 积分，当前余额 ' . $balance . ' 积分。请先兑换激活码。');
        redirect_to($back);
    }

    // 1) 占住机器人（防止两人同时选同一台）
    $reserved = false;
    store_update('bots', array(), function ($bots) use ($botId, $id, &$reserved) {
        $i = row_index($bots, $botId);
        if ($i < 0) {
            return $bots;
        }
        if (isset($bots[$i]['status']) && $bots[$i]['status'] === 'disabled') {
            return $bots;
        }
        if (bot_verify_blocked($bots[$i])) {
            return $bots;
        }
        if ((int)$bots[$i]['current_task'] > 0) {
            return $bots;
        }
        $bots[$i]['current_task'] = $id;
        $reserved = true;
        return $bots;
    });
    if (!$reserved) {
        flash('err', '机器人刚刚被其它任务占用，请重新选择');
        redirect_to($back);
    }

    // 2) 扣积分
    $paid = user_add_points((int)$u['id'], -$cost, 'deduct', '导入任务 #' . $id . '（' . fmt_num($task['blocks']) . ' 方块）', 'task:' . $id);
    if (!$paid['ok']) {
        store_update('bots', array(), function ($bots) use ($botId, $id) {
            $i = row_index($bots, $botId);
            if ($i >= 0 && (int)$bots[$i]['current_task'] === $id) {
                $bots[$i]['current_task'] = 0;
            }
            return $bots;
        });
        flash('err', '扣费失败：' . $paid['error']);
        redirect_to($back);
    }

    // 3) 任务入队
    $ok = update_task($id, function ($t) use ($tinfo, $x, $y, $z, $serverPass, $bot, $cost) {
        if ($t['status'] !== 'awaiting_confirm') {
            return null;
        }
        $t['status'] = 'queued';
        $t['target'] = $tinfo['mode'] === 'lobby' ? '@' . $tinfo['code'] : '#' . $tinfo['code'];
        $t['target_mode'] = $tinfo['mode'];
        $t['x'] = $x;
        $t['y'] = $y;
        $t['z'] = $z;
        $t['password'] = $serverPass;
        $t['bot_id'] = (int)$bot['id'];
        $t['bot_name'] = $bot['name'];
        $t['points_cost'] = $cost;
        $t['points_paid'] = $cost;
        $t['message'] = '已扣除 ' . $cost . ' 积分，等待机器人执行';
        return $t;
    });
    if (!$ok) {
        // 任务状态已变化：退积分、放机器人
        if ($cost > 0) {
            user_add_points((int)$u['id'], $cost, 'refund', '任务 #' . $id . ' 入队失败退回', 'task:' . $id);
        }
        store_update('bots', array(), function ($bots) use ($botId, $id) {
            $i = row_index($bots, $botId);
            if ($i >= 0 && (int)$bots[$i]['current_task'] === $id) {
                $bots[$i]['current_task'] = 0;
            }
            return $bots;
        });
        flash('err', '任务状态已变化，请刷新后重试');
        redirect_to($back);
    }
    gh_dispatch('任务 #' . $id . ' 已确认，排队等待导入');
    flash('ok', '已扣除 ' . $cost . ' 积分，任务已提交给机器人「' . $bot['name'] . '」，等待执行');
    redirect_to($back);
}

/** 退回积分 + 释放机器人（取消 / 失败时共用） */
function task_refund_and_release($task, $note)
{
    $changed = false;
    $tid = (int)$task['id'];
    store_update('tasks', array(), function ($tasks) use ($tid, &$changed) {
        $i = row_index($tasks, $tid);
        if ($i < 0) {
            return $tasks;
        }
        if (empty($tasks[$i]['refunded']) && (int)$tasks[$i]['points_paid'] > 0) {
            $tasks[$i]['refunded'] = true;
            $changed = true;
        }
        return $tasks;
    });
    $latest = find_task($tid);
    if ($changed && $latest && (int)$latest['points_paid'] > 0) {
        user_add_points((int)$latest['user_id'], (int)$latest['points_paid'], 'refund', $note, 'task:' . $latest['id']);
    }
    if (!empty($task['bot_id'])) {
        store_update('bots', array(), function ($bots) use ($task) {
            $i = row_index($bots, $task['bot_id']);
            if ($i >= 0 && (int)$bots[$i]['current_task'] === (int)$task['id']) {
                $bots[$i]['current_task'] = 0;
            }
            return $bots;
        });
    }
}

function act_task_cancel()
{
    $u = current_user();
    $id = (int)post_val('id', '0');
    $back = page_url('task', array('id' => $id));
    $task = find_task($id);
    if (!$task || !task_visible_on($task, 'user') || ((int)$task['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    post_form_guard($back);
    $allowed = array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued');
    if (!in_array($task['status'], $allowed, true)) {
        $meta = task_status_meta($task['status']);
        flash('err', '当前状态不能取消（' . $meta[0] . '）');
        redirect_to($back);
    }
    $ok = update_task($id, function ($t) use ($allowed) {
        if (!in_array($t['status'], $allowed, true)) {
            return null;
        }
        $t['status'] = 'cancelled';
        $t['finished_at'] = time();
        $t['message'] = '用户已取消';
        return $t;
    });
    if (!$ok) {
        flash('err', '任务状态已变化，请刷新后重试');
        redirect_to($back);
    }
    task_refund_and_release($task, '取消任务 #' . $id . ' 退回积分');
    remove_task_file($task);
    flash('ok', '任务已取消' . ((int)$task['points_paid'] > 0 ? '，已退回 ' . (int)$task['points_paid'] . ' 积分' : ''));
    redirect_to($back);
}

function act_task_reparse()
{
    $u = current_user();
    $id = (int)post_val('id', '0');
    $back = page_url('task', array('id' => $id));
    $task = find_task($id);
    if (!$task || !task_visible_on($task, 'user') || ((int)$task['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    post_form_guard($back);
    if ($task['status'] !== 'parse_failed') {
        flash('err', '只有解析失败的任务可以重新解析');
        redirect_to($back);
    }
    if (!is_file(data_dir() . '/files/' . basename((string)$task['file']))) {
        flash('err', '上传的文件已不在服务器上，请重新上传');
        redirect_to($back);
    }
    if (!rate_hit('reparse:uid:' . (int)$u['id'], 10, 600)) {
        flash('err', '操作过于频繁，请稍后再试');
        redirect_to($back);
    }
    update_task($id, function ($t) {
        if ($t['status'] !== 'parse_failed') {
            return null;
        }
        $t['status'] = 'pending_parse';
        $t['parse_error'] = '';
        $t['message'] = '已重新排队解析';
        return $t;
    });
    gh_dispatch('任务 #' . $id . ' 重新解析');
    flash('ok', '已重新排队解析');
    redirect_to($back);
}

/** 用户端批量删除任务（仅软删本端；管理端已删的同一记录会物理移除） */
function act_task_bulk_delete()
{
    $u = current_user();
    $f = post_val('back_status');
    $allowedFilters = array('pending', 'awaiting_confirm', 'active', 'success', 'failed');
    if (!in_array($f, $allowedFilters, true)) {
        $f = '';
    }
    $back = page_url('tasks', array('status' => $f));
    post_form_guard($back);
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
    $res = tasks_bulk_delete($ids, 'user', (int)$u['id']);
    $done = (int)$res['deleted'] + (int)$res['purged'];
    if ($done <= 0) {
        flash('warn', '请先勾选要删除的任务记录');
    } else {
        $msg = '已删除 ' . $done . ' 条任务记录';
        if ((int)$res['purged'] > 0) {
            $msg .= '（其中 ' . (int)$res['purged'] . ' 条管理端也已删除，已从系统永久移除）';
        }
        flash('ok', $msg);
    }
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 激活码兑换                                                           */
/* ------------------------------------------------------------------ */

function act_redeem()
{
    $u = current_user();
    $back = page_url('redeem');
    post_form_guard($back);
    if (!rate_hit('redeem:uid:' . (int)$u['id'], 20, 300)) {
        flash('err', '兑换尝试过于频繁，请 5 分钟后再试');
        redirect_to($back);
    }
    $code = strtoupper(preg_replace('/\s+/', '', post_val('code')));
    if ($code === '') {
        flash('err', '请输入激活码');
        redirect_to($back);
    }
    if (!preg_match('/^[A-Z0-9][A-Z0-9-]{5,39}$/', $code)) {
        flash('err', '激活码格式不正确（形如 JTS-XXXX-XXXX-XXXX）');
        redirect_to($back);
    }
    $found = null;
    store_update('codes', array(), function ($codes) use ($code, $u, &$found) {
        foreach ($codes as $i => $c) {
            if (strtoupper($c['code']) !== $code) {
                continue;
            }
            if ($c['status'] !== 'unused') {
                $found = array('err' => '该激活码已被使用或作废');
                return $codes;
            }
            if (!empty($c['expires_at']) && (int)$c['expires_at'] > 0 && (int)$c['expires_at'] < time()) {
                $found = array('err' => '该激活码已过期');
                return $codes;
            }
            $codes[$i]['status'] = 'used';
            $codes[$i]['used_by'] = (int)$u['id'];
            $codes[$i]['used_by_name'] = $u['username'];
            $codes[$i]['used_at'] = time();
            $found = array('ok' => true, 'points' => (int)$c['points'], 'id' => $c['id']);
            return $codes;
        }
        if ($found === null) {
            $found = array('err' => '激活码不存在');
        }
        return $codes;
    });
    if (empty($found['ok'])) {
        flash('err', isset($found['err']) ? $found['err'] : '兑换失败');
        redirect_to($back);
    }
    $res = user_add_points((int)$u['id'], (int)$found['points'], 'redeem', '激活码 ' . $code, 'code:' . $found['id']);
    if (!$res['ok']) {
        // 回滚激活码状态
        store_update('codes', array(), function ($codes) use ($found) {
            $i = row_index($codes, $found['id']);
            if ($i >= 0) {
                $codes[$i]['status'] = 'unused';
                $codes[$i]['used_by'] = 0;
                $codes[$i]['used_by_name'] = '';
                $codes[$i]['used_at'] = 0;
            }
            return $codes;
        });
        flash('err', '入账失败：' . $res['error']);
        redirect_to($back);
    }
    flash('ok', '兑换成功：+' . (int)$found['points'] . ' 积分，当前余额 ' . $res['balance'] . ' 积分');
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 用户中心                                                             */
/* ------------------------------------------------------------------ */

function act_profile_password()
{
    $u = current_user();
    $back = page_url('profile');
    post_form_guard($back);
    if (!rate_hit('passwd:uid:' . (int)$u['id'], 5, 600)) {
        flash('err', '密码修改过于频繁，请 10 分钟后再试');
        redirect_to($back);
    }
    $old = isset($_POST['old_password']) ? (string)$_POST['old_password'] : '';
    $new = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
    $new2 = isset($_POST['new_password2']) ? (string)$_POST['new_password2'] : '';
    if (!password_verify($old, $u['pass'])) {
        flash('err', '原密码不正确');
        redirect_to($back);
    }
    if (!password_strong_enough($new)) {
        flash('err', '新密码需 8~64 位，且同时包含字母和数字');
        redirect_to($back);
    }
    if ($new !== $new2) {
        flash('err', '两次输入的新密码不一致');
        redirect_to($back);
    }
    if ($new === $old) {
        flash('err', '新密码不能与原密码相同');
        redirect_to($back);
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    store_update('users', array(), function ($users) use ($u, $hash) {
        $i = row_index($users, $u['id']);
        if ($i >= 0) {
            $users[$i]['pass'] = $hash;
            $users[$i]['pass_changed_at'] = time();
        }
        return $users;
    });
    flash('ok', '密码已修改，请牢记新密码');
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 工单                                                                 */
/* ------------------------------------------------------------------ */

function tickets_all()
{
    return store_read('tickets', array());
}

function find_ticket($id)
{
    $ts = tickets_all();
    $i = row_index($ts, $id);
    return $i >= 0 ? $ts[$i] : null;
}

function ticket_status_meta($s)
{
    $map = array(
        'open' => array('待处理', 'amber'),
        'processing' => array('处理中', 'blue'),
        'closed' => array('已关闭', 'gray'),
    );
    return isset($map[$s]) ? $map[$s] : array($s, 'gray');
}

function act_ticket_create()
{
    $u = current_user();
    $back = page_url('ticket_new');
    post_form_guard($back);
    if (!rate_hit('ticket:uid:' . (int)$u['id'], 10, 3600)) {
        flash('err', '提交工单过于频繁，请稍后再试');
        redirect_to(page_url('tickets'));
    }
    $title = post_text('title', 60);
    $cat = post_val('category', '其他');
    $prio = post_val('priority', '普通');
    $content = post_text('content', 4000);
    if (u_len($title) < 2 || u_len($title) > 60) {
        flash('err', '工单标题需 2~60 个字');
        redirect_to($back);
    }
    if (u_len($content) < 5) {
        flash('err', '请详细描述问题（至少 5 个字）');
        redirect_to($back);
    }
    if (u_len($content) > 4000) {
        flash('err', '问题详情过长（最多 4000 字）');
        redirect_to($back);
    }
    $cats = array('导入问题', '积分充值', '机器人故障', '功能建议', '其他');
    if (!in_array($cat, $cats, true)) {
        $cat = '其他';
    }
    if (!in_array($prio, array('普通', '紧急'), true)) {
        $prio = '普通';
    }
    $newId = 0;
    store_update('tickets', array(), function ($ts) use ($u, $title, $cat, $prio, $content, &$newId) {
        $newId = next_id($ts);
        $ts[] = array(
            'id' => $newId,
            'user_id' => (int)$u['id'],
            'username' => $u['username'],
            'title' => $title,
            'category' => $cat,
            'priority' => $prio,
            'status' => 'open',
            'messages' => array(
                array('from' => 'user', 'name' => $u['username'], 'text' => $content, 'at' => time()),
            ),
            'created_at' => time(),
            'updated_at' => time(),
        );
        return $ts;
    });
    flash('ok', '工单已提交，我们会尽快处理');
    redirect_to(page_url('ticket', array('id' => $newId)));
}

function act_ticket_reply()
{
    $u = current_user();
    $id = (int)post_val('id', '0');
    $back = page_url('ticket', array('id' => $id));
    post_form_guard($back);
    if (!rate_hit('treply:uid:' . (int)$u['id'], 30, 300)) {
        flash('err', '回复过于频繁，请稍后再试');
        redirect_to($back);
    }
    $text = post_text('content', 2000);
    $t = find_ticket($id);
    if (!$t || !ticket_visible_on($t, 'user') || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '工单不存在');
        redirect_to(page_url('tickets'));
    }
    if ($text === '') {
        flash('err', '回复内容不能为空');
        redirect_to($back);
    }
    $isAdmin = is_admin();
    if ($t['status'] === 'closed' && !$isAdmin) {
        flash('err', '工单已关闭，如需继续咨询请新建工单');
        redirect_to($back);
    }
    store_update('tickets', array(), function ($ts) use ($id, $u, $text, $isAdmin) {
        $i = row_index($ts, $id);
        if ($i < 0) {
            return $ts;
        }
        $ts[$i]['messages'][] = array(
            'from' => $isAdmin ? 'admin' : 'user',
            'name' => $u['username'],
            'text' => $text,
            'at' => time(),
        );
        $ts[$i]['updated_at'] = time();
        if ($isAdmin) {
            if ($ts[$i]['status'] === 'open') {
                $ts[$i]['status'] = 'processing';
            }
        } else {
            if ($ts[$i]['status'] === 'closed') {
                $ts[$i]['status'] = 'open';
            }
        }
        return $ts;
    });
    flash('ok', '回复已发送');
    redirect_to($isAdmin ? admin_url('admin_ticket', array('id' => $id)) : page_url('ticket', array('id' => $id)));
}

function act_ticket_close()
{
    $u = current_user();
    $id = (int)post_val('id', '0');
    $back = page_url('ticket', array('id' => $id));
    post_form_guard($back);
    $t = find_ticket($id);
    if (!$t || !ticket_visible_on($t, 'user') || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '工单不存在');
        redirect_to(page_url('tickets'));
    }
    store_update('tickets', array(), function ($ts) use ($id) {
        $i = row_index($ts, $id);
        if ($i >= 0) {
            $ts[$i]['status'] = 'closed';
            $ts[$i]['updated_at'] = time();
        }
        return $ts;
    });
    flash('ok', '工单已关闭');
    redirect_to($back);
}

/** 用户端批量删除工单（仅软删本端；管理端已删的同一记录会物理移除） */
function act_ticket_bulk_delete()
{
    $u = current_user();
    $back = page_url('tickets');
    post_form_guard($back);
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
    $res = tickets_bulk_delete($ids, 'user', (int)$u['id']);
    $done = (int)$res['deleted'] + (int)$res['purged'];
    if ($done <= 0) {
        flash('warn', '请先勾选要删除的工单记录');
    } else {
        $msg = '已删除 ' . $done . ' 条工单记录';
        if ((int)$res['purged'] > 0) {
            $msg .= '（其中 ' . (int)$res['purged'] . ' 条管理端也已删除，已从系统永久移除）';
        }
        flash('ok', $msg);
    }
    redirect_to($back);
}
