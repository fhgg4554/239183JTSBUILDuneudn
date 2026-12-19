<?php
/**
 * JTS Build Web —— 表单动作处理（全部 POST）
 * index.php 在渲染页面前调用 handle_action()，处理完 302 重定向（PRG 模式）。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/* ------------------------------------------------------------------ */
/* 任务存取小工具                                                        */
/* ------------------------------------------------------------------ */

function tasks_all()
{
    return store_read('tasks', array());
}

function find_task($id)
{
    $tasks = tasks_all();
    $i = row_index($tasks, $id);
    return $i >= 0 ? $tasks[$i] : null;
}

/** 修改一个任务：$fn 接收任务数组，返回新任务（返回 null 表示放弃修改） */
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

/** 删除上传的文件（忽略错误） */
function remove_task_file($task)
{
    if (!empty($task['file'])) {
        $p = data_dir() . '/files/' . basename($task['file']);
        if (is_file($p)) {
            @unlink($p);
        }
    }
}

/** 可打印的坐标值校验 */
function parse_coord($v, $default = 0)
{
    $v = trim((string)$v);
    if ($v === '') {
        return $default;
    }
    if (!preg_match('/^-?\d{1,7}$/', $v)) {
        return null;
    }
    return (int)$v;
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
    $public = array('login', 'register');
    if (!in_array($act, $public, true)) {
        // 所有其它动作都要求登录 + CSRF
        if (!current_user()) {
            flash('warn', '请先登录');
            redirect_to(page_url('login'));
        }
        if (!csrf_ok()) {
            flash('err', '请求已过期（CSRF 校验失败），请重试');
            redirect_to(page_url('home'));
        }
    }

    switch ($act) {
        case 'login':            act_login(); break;
        case 'register':         act_register(); break;
        case 'logout':           act_logout(); break;
        case 'task_create':      act_task_create(); break;
        case 'task_confirm':     act_task_confirm(); break;
        case 'task_cancel':      act_task_cancel(); break;
        case 'task_reparse':     act_task_reparse(); break;
        case 'ticket_create':    act_ticket_create(); break;
        case 'ticket_reply':     act_ticket_reply(); break;
        case 'ticket_close':     act_ticket_close(); break;
        case 'redeem':           act_redeem(); break;
        case 'profile_password': act_profile_password(); break;
        case 'profile_email':    act_profile_email(); break;
        case 'admin_user_save':  act_admin_user_save(); break;
        case 'admin_user_reset': act_admin_user_reset(); break;
        case 'admin_bot_save':   act_admin_bot_save(); break;
        case 'admin_bot_delete': act_admin_bot_delete(); break;
        case 'admin_bot_toggle': act_admin_bot_toggle(); break;
        case 'admin_codes_gen':  act_admin_codes_gen(); break;
        case 'admin_code_void':  act_admin_code_void(); break;
        case 'admin_task_requeue': act_admin_task_requeue(); break;
        case 'admin_task_cancel':  act_admin_task_cancel(); break;
        case 'admin_ticket_reply': act_admin_ticket_reply(); break;
        case 'admin_settings_save': act_admin_settings_save(); break;
        case 'admin_worker_key_reset': act_admin_worker_key_reset(); break;
        case 'admin_github_save': act_admin_github_save(); break;
        case 'admin_github_test': act_admin_github_test(); break;
        default:
            flash('err', '未知操作：' . $act);
            redirect_to(page_url('home'));
    }
}

/* ------------------------------------------------------------------ */
/* 登录 / 注册 / 退出                                                    */
/* ------------------------------------------------------------------ */

function act_login()
{
    $name = post_val('username');
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $u = find_user_by_name($name);
    if (!$u || !password_verify($pass, $u['pass'])) {
        flash('err', '账号或密码错误');
        redirect_to(page_url('login'));
    }
    if ($u['status'] !== 'active') {
        flash('err', '该账号已被禁用，请联系管理员');
        redirect_to(page_url('login'));
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    store_update('users', array(), function ($users) use ($u) {
        $i = row_index($users, $u['id']);
        if ($i >= 0) {
            $users[$i]['last_login'] = time();
        }
        return $users;
    });
    flash('ok', '欢迎回来，' . $u['username']);
    redirect_to(page_url($u['role'] === 'admin' ? 'admin' : 'home'));
}

function act_register()
{
    $name = post_val('username');
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pass2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    $email = post_val('email');

    $bad = '';
    if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $name)) {
        $bad = '用户名需 2~20 位（中文、字母、数字、下划线）';
    } elseif (strlen($pass) < 6 || strlen($pass) > 64) {
        $bad = '密码长度需 6~64 位';
    } elseif ($pass !== $pass2) {
        $bad = '两次输入的密码不一致';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $bad = '邮箱格式不正确';
    } elseif (find_user_by_name($name)) {
        $bad = '用户名已被占用';
    }
    if ($bad !== '') {
        flash('err', $bad);
        redirect_to(page_url('register'));
    }
    $newId = 0;
    store_update('users', array(), function ($users) use ($name, $pass, $email, &$newId) {
        foreach ($users as $u) {
            if (strcasecmp($u['username'], $name) === 0) {
                return $users;
            }
        }
        $newId = next_id($users);
        $users[] = array(
            'id' => $newId,
            'username' => $name,
            'email' => $email,
            'pass' => password_hash($pass, PASSWORD_DEFAULT),
            'role' => 'user',
            'points' => 0,
            'status' => 'active',
            'api_token' => bin2hex(random_bytes(16)),
            'created_at' => time(),
            'last_login' => time(),
        );
        return $users;
    });
    if ($newId <= 0) {
        flash('err', '用户名已被占用');
        redirect_to(page_url('register'));
    }
    $bonus = (int)setting('register_points', 0);
    if ($bonus > 0) {
        user_add_points($newId, $bonus, 'register', '注册赠送', '');
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = $newId;
    flash('ok', '注册成功' . ($bonus > 0 ? '，赠送 ' . $bonus . ' 积分' : ''));
    redirect_to(page_url('home'));
}

function act_logout()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    redirect_to(page_url('login'));
}

/* ------------------------------------------------------------------ */
/* 导入大厅：上传 → 待解析                                               */
/* ------------------------------------------------------------------ */

function act_task_create()
{
    $u = current_user();
    $back = page_url('lobby');

    // 上传大小超过 post_max_size 时，PHP 会把 $_POST/$_FILES 全部清空
    $clen = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if ($clen > 0 && empty($_POST) && empty($_FILES)) {
        flash('err', '文件太大，超过了服务器允许的上传大小（php.ini 的 post_max_size）');
        redirect_to($back);
    }
    if (!csrf_ok()) {
        flash('err', '请求已过期，请重试');
        redirect_to($back);
    }
    if (empty($_FILES['file']) || !isset($_FILES['file']['error'])) {
        flash('err', '请选择一个建筑文件');
        redirect_to($back);
    }
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $map = array(
            UPLOAD_ERR_INI_SIZE => '文件超过服务器 upload_max_filesize 限制',
            UPLOAD_ERR_FORM_SIZE => '文件超过表单大小限制',
            UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试',
            UPLOAD_ERR_NO_FILE => '没有选择文件',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录（php.ini 的 upload_tmp_dir）',
            UPLOAD_ERR_CANT_WRITE => '服务器写入临时文件失败',
            UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展拦截',
        );
        flash('err', isset($map[$f['error']]) ? $map[$f['error']] : ('上传失败（错误码 ' . $f['error'] . '）'));
        redirect_to($back);
    }

    $orig = basename(str_replace('\\', '/', (string)$f['name']));
    $orig = preg_replace('/[\x00-\x1f\x7f]/', '', $orig);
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
    $serverPass = post_val('server_pass');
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
    // 先建任务拿到 id，再落盘文件（文件名里带 id，和 orig_name 分开存）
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
            'message' => '',
            'log' => '',
            'created_at' => time(),
            'parsed_at' => 0,
            'started_at' => 0,
            'finished_at' => 0,
        );
        return $tasks;
    });
    $dest = data_dir() . '/files/' . $stored;
    if ($newId <= 0 || !is_uploaded_file($f['tmp_name']) || !@move_uploaded_file($f['tmp_name'], $dest)) {
        flash('err', '保存上传文件失败，请检查 data/files 目录是否可写');
        redirect_to($back);
    }
    gh_dispatch('上传任务 #' . $newId . '，需要解析');
    flash('ok', '文件已上传，正在等待解析方块数（通常几秒内完成）');
    redirect_to(page_url('task', array('id' => $newId)));
}

/* ------------------------------------------------------------------ */
/* 用户：确认导入（扣分）/ 取消 / 重新解析                                */
/* ------------------------------------------------------------------ */

function act_task_confirm()
{
    $u = current_user();
    $id = (int)post_val('id');
    $task = find_task($id);
    if (!$task || (int)$task['user_id'] !== (int)$u['id']) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    if ($task['status'] !== 'awaiting_confirm') {
        flash('err', '该任务当前状态不能确认导入（' . task_status_meta($task['status'])[0] . '）');
        redirect_to(page_url('task', array('id' => $id)));
    }
    $tinfo = validate_target(post_val('target', $task['target']));
    if (!$tinfo['ok']) {
        flash('err', $tinfo['error']);
        redirect_to(page_url('task', array('id' => $id)));
    }
    $x = parse_coord(post_val('x', (string)$task['x']), $task['x']);
    $y = parse_coord(post_val('y', (string)$task['y']), $task['y']);
    $z = parse_coord(post_val('z', (string)$task['z']), $task['z']);
    if ($x === null || $y === null || $z === null) {
        flash('err', '坐标必须是整数');
        redirect_to(page_url('task', array('id' => $id)));
    }
    $serverPass = post_val('server_pass', $task['password']);
    $botId = (int)post_val('bot_id', (string)$task['bot_id']);
    $bot = find_bot($botId);
    if (!$bot || (isset($bot['status']) && $bot['status'] === 'disabled')) {
        flash('err', '请选择一个可用的机器人');
        redirect_to(page_url('task', array('id' => $id)));
    }
    if ((int)$bot['current_task'] > 0) {
        flash('err', '机器人「' . $bot['name'] . '」正在执行其它任务，请换一个或稍后再试');
        redirect_to(page_url('task', array('id' => $id)));
    }

    $cost = calc_points((int)$task['blocks']);
    $balance = (int)$u['points'];
    if ($cost > 0 && $balance < $cost) {
        flash('err', '积分不足：本次需要 ' . $cost . ' 积分，当前余额 ' . $balance . ' 积分。请先兑换激活码。');
        redirect_to(page_url('task', array('id' => $id)));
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
        if ((int)$bots[$i]['current_task'] > 0) {
            return $bots;
        }
        $bots[$i]['current_task'] = $id;
        $reserved = true;
        return $bots;
    });
    if (!$reserved) {
        flash('err', '机器人刚刚被其它任务占用，请重新选择');
        redirect_to(page_url('task', array('id' => $id)));
    }

    // 2) 扣积分
    $paid = user_add_points((int)$u['id'], -$cost, 'deduct', '导入任务 #' . $id . '（' . fmt_num($task['blocks']) . ' 方块）', 'task:' . $id);
    if (!$paid['ok']) {
        // 回滚机器人占用
        store_update('bots', array(), function ($bots) use ($botId, $id) {
            $i = row_index($bots, $botId);
            if ($i >= 0 && (int)$bots[$i]['current_task'] === $id) {
                $bots[$i]['current_task'] = 0;
            }
            return $bots;
        });
        flash('err', '扣费失败：' . $paid['error']);
        redirect_to(page_url('task', array('id' => $id)));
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
        // 任务状态变了：退积分、放机器人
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
        redirect_to(page_url('task', array('id' => $id)));
    }
    gh_dispatch('任务 #' . $id . ' 已确认，排队等待导入');
    flash('ok', '已扣除 ' . $cost . ' 积分，任务已提交给机器人「' . $bot['name'] . '」，等待执行');
    redirect_to(page_url('task', array('id' => $id)));
}

/** 退回积分 + 释放机器人（取消 / 失败时共用，$force 用于管理员或失败的已扣费任务） */
function task_refund_and_release($task, $note)
{
    $changed = false;
    $tid = (int)$task['id'];
    store_update('tasks', array(), function ($tasks) use ($tid, $note, &$changed) {
        $i = row_index($tasks, $tid);
        if ($i < 0) {
            return $tasks;
        }
        $t = $tasks[$i];
        if (empty($t['refunded']) && (int)$t['points_paid'] > 0) {
            $t['refunded'] = true;
            $changed = true;
        }
        $tasks[$i] = $t;
        return $tasks;
    });
    $latest = find_task($task['id']);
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
    $id = (int)post_val('id');
    $task = find_task($id);
    if (!$task || ((int)$task['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    $allowed = array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued');
    if (!in_array($task['status'], $allowed, true)) {
        flash('err', '当前状态不能取消（' . task_status_meta($task['status'])[0] . '）');
        redirect_to(page_url('task', array('id' => $id)));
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
        redirect_to(page_url('task', array('id' => $id)));
    }
    task_refund_and_release($task, '取消任务 #' . $id . ' 退回积分');
    remove_task_file($task);
    flash('ok', '任务已取消' . ((int)$task['points_paid'] > 0 ? '，已退回 ' . (int)$task['points_paid'] . ' 积分' : ''));
    redirect_to(page_url('task', array('id' => $id)));
}

function act_task_reparse()
{
    $u = current_user();
    $id = (int)post_val('id');
    $task = find_task($id);
    if (!$task || ((int)$task['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '任务不存在');
        redirect_to(page_url('tasks'));
    }
    if ($task['status'] !== 'parse_failed') {
        flash('err', '只有解析失败的任务可以重新解析');
        redirect_to(page_url('task', array('id' => $id)));
    }
    if (!is_file(data_dir() . '/files/' . basename($task['file']))) {
        flash('err', '上传的文件已不在服务器上，请重新上传');
        redirect_to(page_url('task', array('id' => $id)));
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
    redirect_to(page_url('task', array('id' => $id)));
}

/* ------------------------------------------------------------------ */
/* 激活码兑换                                                           */
/* ------------------------------------------------------------------ */

function act_redeem()
{
    $u = current_user();
    $code = strtoupper(post_val('code'));
    if ($code === '') {
        flash('err', '请输入激活码');
        redirect_to(page_url('redeem'));
    }
    // 兼容用户少输/多输横线：统一去掉空格
    $code = preg_replace('/\s+/', '', $code);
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
        redirect_to(page_url('redeem'));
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
        redirect_to(page_url('redeem'));
    }
    flash('ok', '兑换成功：+' . (int)$found['points'] . ' 积分，当前余额 ' . $res['balance'] . ' 积分');
    redirect_to(page_url('redeem'));
}

/* ------------------------------------------------------------------ */
/* 用户中心                                                             */
/* ------------------------------------------------------------------ */

function act_profile_email()
{
    $u = current_user();
    $email = post_val('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('err', '邮箱格式不正确');
        redirect_to(page_url('profile'));
    }
    store_update('users', array(), function ($users) use ($u, $email) {
        $i = row_index($users, $u['id']);
        if ($i >= 0) {
            $users[$i]['email'] = $email;
        }
        return $users;
    });
    flash('ok', '邮箱已更新');
    redirect_to(page_url('profile'));
}

function act_profile_password()
{
    $u = current_user();
    $old = isset($_POST['old_password']) ? (string)$_POST['old_password'] : '';
    $new = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
    $new2 = isset($_POST['new_password2']) ? (string)$_POST['new_password2'] : '';
    if (!password_verify($old, $u['pass'])) {
        flash('err', '原密码不正确');
        redirect_to(page_url('profile'));
    }
    if (strlen($new) < 6 || strlen($new) > 64) {
        flash('err', '新密码长度需 6~64 位');
        redirect_to(page_url('profile'));
    }
    if ($new !== $new2) {
        flash('err', '两次输入的新密码不一致');
        redirect_to(page_url('profile'));
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    store_update('users', array(), function ($users) use ($u, $hash) {
        $i = row_index($users, $u['id']);
        if ($i >= 0) {
            $users[$i]['pass'] = $hash;
        }
        return $users;
    });
    flash('ok', '密码已修改');
    redirect_to(page_url('profile'));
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
    $title = post_val('title');
    $cat = post_val('category', '其他');
    $prio = post_val('priority', '普通');
    $content = post_val('content');
    if (u_len($title) < 2 || u_len($title) > 60) {
        flash('err', '工单标题需 2~60 个字');
        redirect_to(page_url('ticket_new'));
    }
    if (u_len($content) < 5) {
        flash('err', '请详细描述问题（至少 5 个字）');
        redirect_to(page_url('ticket_new'));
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
    $id = (int)post_val('id');
    $text = post_val('content');
    $t = find_ticket($id);
    if (!$t || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
        flash('err', '工单不存在');
        redirect_to(page_url('tickets'));
    }
    if ($text === '') {
        flash('err', '回复内容不能为空');
        redirect_to(page_url('ticket', array('id' => $id)));
    }
    $isAdmin = is_admin();
    if ($t['status'] === 'closed' && !$isAdmin) {
        flash('err', '工单已关闭，如需继续咨询请新建工单');
        redirect_to(page_url('ticket', array('id' => $id)));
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
    redirect_to(page_url($isAdmin ? 'admin_ticket' : 'ticket', array('id' => $id)));
}

function act_ticket_close()
{
    $u = current_user();
    $id = (int)post_val('id');
    $t = find_ticket($id);
    if (!$t || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin())) {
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
    redirect_to(page_url(is_admin() ? 'admin_ticket' : 'ticket', array('id' => $id)));
}

/* ------------------------------------------------------------------ */
/* 管理后台                                                             */
/* ------------------------------------------------------------------ */

function act_admin_user_save()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $u = find_user($id);
    if (!$u) {
        flash('err', '用户不存在');
        redirect_to(page_url('admin_users'));
    }
    $delta = (int)post_val('delta', '0');
    $note = post_val('note');
    $status = post_val('status', $u['status']);
    $role = post_val('role', $u['role']);
    if (!in_array($status, array('active', 'banned'), true)) {
        $status = $u['status'];
    }
    if (!in_array($role, array('user', 'admin'), true)) {
        $role = $u['role'];
    }
    $me = current_user();
    if ((int)$me['id'] === (int)$id) {
        $role = $u['role']; // 不能把自己降级
        $status = 'active';
    }
    store_update('users', array(), function ($users) use ($id, $status, $role) {
        $i = row_index($users, $id);
        if ($i >= 0) {
            $users[$i]['status'] = $status;
            $users[$i]['role'] = $role;
        }
        return $users;
    });
    if ($delta !== 0) {
        $res = user_add_points($id, $delta, 'admin', '管理员调整' . ($note !== '' ? '：' . $note : ''), 'admin:' . $me['id']);
        if (!$res['ok']) {
            flash('err', '积分调整失败：' . $res['error'] . ($delta < 0 ? '（扣减后不能为负）' : ''));
        } else {
            flash('ok', '已为用户 ' . $u['username'] . ' 调整 ' . ($delta > 0 ? '+' : '') . $delta . ' 积分，当前余额 ' . $res['balance']);
        }
    } else {
        flash('ok', '用户信息已更新');
    }
    redirect_to(page_url('admin_users', array('q' => post_val('q'))));
}

function act_admin_user_reset()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $new = post_val('new_password');
    $u = find_user($id);
    if (!$u) {
        flash('err', '用户不存在');
        redirect_to(page_url('admin_users'));
    }
    if (strlen($new) < 6) {
        flash('err', '新密码至少 6 位');
        redirect_to(page_url('admin_users'));
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    store_update('users', array(), function ($users) use ($id, $hash) {
        $i = row_index($users, $id);
        if ($i >= 0) {
            $users[$i]['pass'] = $hash;
        }
        return $users;
    });
    flash('ok', '已重置 ' . $u['username'] . ' 的密码为：' . $new);
    redirect_to(page_url('admin_users'));
}

/** 机器人保存：支持 user-token / cookie / 账号密码 三种凭据导入 */
function act_admin_bot_save()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id', '0');
    $name = post_val('name');
    $method = post_val('method', 'token');
    $remark = post_val('remark');
    if ($name === '') {
        flash('err', '请填写机器人名称');
        redirect_to(page_url('admin_bots'));
    }
    if (!in_array($method, array('token', 'cookie', 'password'), true)) {
        $method = 'token';
    }
    $uid = post_val('uid');
    $token = post_val('token');
    $account = post_val('account');
    $password = post_val('password');
    $cookie = isset($_POST['cookie']) ? trim((string)$_POST['cookie']) : '';

    // 把「整个 sauth_json 粘进 token 框」的常见误操作自动识别成 cookie
    $autoNote = '';
    if ($method === 'token' && $uid === '' && $token !== '' && substr(ltrim($token), 0, 1) === '{') {
        $method = 'cookie';
        $cookie = $token;
        $token = '';
        $autoNote = '（检测到 JSON，已按 Cookie 方式保存）';
    }
    if ($method === 'cookie') {
        if ($cookie === '') {
            flash('err', '请粘贴官方启动器 cookie（sauth_json）');
            redirect_to(page_url('admin_bots'));
        }
        $chk = validate_cookie_text($cookie);
        if (!$chk['ok']) {
            flash('err', 'Cookie 内容无效：' . $chk['error']);
            redirect_to(page_url('admin_bots'));
        }
        $uid = '';
        $token = '';
        $account = '';
        $password = '';
    } elseif ($method === 'password') {
        if ($account === '' || $password === '') {
            flash('err', '账号密码方式需要同时填写账号与密码');
            redirect_to(page_url('admin_bots'));
        }
        $uid = '';
        $token = '';
        $cookie = '';
    } else {
        if ($uid === '' || $token === '') {
            flash('err', 'user-token 方式需要同时填写 UID 与 user-token');
            redirect_to(page_url('admin_bots'));
        }
        $cookie = '';
        $account = '';
        $password = '';
    }

    $saved = false;
    store_update('bots', array(), function ($bots) use ($id, $name, $method, $remark, $uid, $token, $account, $password, $cookie, &$saved) {
        if ($id > 0) {
            $i = row_index($bots, $id);
            if ($i < 0) {
                return $bots;
            }
            $bots[$i]['name'] = $name;
            $bots[$i]['method'] = $method;
            $bots[$i]['remark'] = $remark;
            $bots[$i]['uid'] = $uid;
            $bots[$i]['token'] = $token;
            $bots[$i]['account'] = $account;
            $bots[$i]['password'] = $password;
            $bots[$i]['cookie'] = $cookie;
            $bots[$i]['updated_at'] = time();
            $saved = true;
            return $bots;
        }
        $bots[] = array(
            'id' => next_id($bots),
            'name' => $name,
            'method' => $method,
            'remark' => $remark,
            'uid' => $uid,
            'token' => $token,
            'account' => $account,
            'password' => $password,
            'cookie' => $cookie,
            'status' => 'enabled',
            'current_task' => 0,
            'last_used' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        );
        $saved = true;
        return $bots;
    });
    flash($saved ? 'ok' : 'err', $saved ? ('机器人「' . $name . '」已保存' . $autoNote) : '保存失败：机器人不存在');
    redirect_to(page_url('admin_bots'));
}

/** 校验 cookie 文本里是否有 sauth_json 四要素（不联网） */
function validate_cookie_text($raw)
{
    $s = trim($raw);
    if ($s === '') {
        return array('ok' => false, 'error' => '内容为空');
    }
    $kv = array();
    if (substr($s, 0, 1) === '{') {
        $m = json_decode($s, true);
        if (!is_array($m)) {
            return array('ok' => false, 'error' => '不是合法 JSON');
        }
        if (isset($m['sauth_json'])) {
            if (is_array($m['sauth_json'])) {
                $m = $m['sauth_json'];
            } elseif (is_string($m['sauth_json'])) {
                $m2 = json_decode($m['sauth_json'], true);
                if (is_array($m2)) {
                    $m = $m2;
                }
            }
        }
        foreach ($m as $k => $v) {
            if (is_scalar($v)) {
                $kv[strtolower($k)] = (string)$v;
            }
        }
    } else {
        foreach (preg_split('/[;&\r\n]+/', $s) as $part) {
            $eq = strpos($part, '=');
            if ($eq === false || $eq === 0) {
                continue;
            }
            $k = strtolower(trim(substr($part, 0, $eq)));
            $v = trim(substr($part, $eq + 1));
            $kv[$k] = urldecode($v);
        }
    }
    $pick = function ($keys) use ($kv) {
        foreach ($keys as $k) {
            if (isset($kv[$k]) && trim($kv[$k]) !== '') {
                return trim($kv[$k]);
            }
        }
        return '';
    };
    $miss = array();
    if ($pick(array('sdkuid', 'sdk_uid', 'uid')) === '') {
        $miss[] = 'sdkuid';
    }
    if ($pick(array('sessionid', 'session_id', 'mpay_token')) === '') {
        $miss[] = 'sessionid';
    }
    if ($pick(array('deviceid', 'device_id')) === '') {
        $miss[] = 'deviceid';
    }
    if ($pick(array('udid', 'device_udid')) === '') {
        $miss[] = 'udid';
    }
    if (count($miss) > 0) {
        return array('ok' => false, 'error' => '缺少字段 ' . implode('/', $miss) . '（需要官方启动器 sauth_json）');
    }
    return array('ok' => true, 'error' => '');
}

function act_admin_bot_delete()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $b = find_bot($id);
    if (!$b) {
        flash('err', '机器人不存在');
        redirect_to(page_url('admin_bots'));
    }
    if ((int)$b['current_task'] > 0) {
        flash('err', '机器人正在执行任务，不能删除');
        redirect_to(page_url('admin_bots'));
    }
    store_update('bots', array(), function ($bots) use ($id) {
        $out = array();
        foreach ($bots as $b) {
            if ((int)$b['id'] !== $id) {
                $out[] = $b;
            }
        }
        return $out;
    });
    flash('ok', '机器人「' . $b['name'] . '」已删除');
    redirect_to(page_url('admin_bots'));
}

function act_admin_bot_toggle()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $changed = false;
    store_update('bots', array(), function ($bots) use ($id, &$changed) {
        $i = row_index($bots, $id);
        if ($i < 0) {
            return $bots;
        }
        $bots[$i]['status'] = ($bots[$i]['status'] === 'disabled') ? 'enabled' : 'disabled';
        $changed = true;
        return $bots;
    });
    flash($changed ? 'ok' : 'err', $changed ? '机器人状态已切换' : '机器人不存在');
    redirect_to(page_url('admin_bots'));
}

function codes_all()
{
    return store_read('codes', array());
}

function act_admin_codes_gen()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $points = (int)post_val('points', '0');
    $count = (int)post_val('count', '1');
    $days = (int)post_val('valid_days', '0');
    $prefix = post_val('prefix', 'JTS');
    $note = post_val('note');
    if ($points <= 0 || $points > 1000000) {
        flash('err', '面值（积分）需为正整数');
        redirect_to(page_url('admin_codes'));
    }
    if ($count < 1 || $count > 100) {
        flash('err', '一次生成数量 1~100');
        redirect_to(page_url('admin_codes'));
    }
    if ($days < 0 || $days > 3650) {
        $days = 0;
    }
    $expires = $days > 0 ? time() + $days * 86400 : 0;
    $batch = date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $created = array();
    store_update('codes', array(), function ($codes) use ($points, $count, $expires, $prefix, $note, $batch, &$created) {
        $exists = array();
        foreach ($codes as $c) {
            $exists[strtoupper($c['code'])] = true;
        }
        $n = 0;
        $guard = 0;
        while ($n < $count && $guard < $count * 20) {
            $guard++;
            $code = gen_code($prefix);
            if (isset($exists[$code])) {
                continue;
            }
            $exists[$code] = true;
            $codes[] = array(
                'id' => next_id($codes),
                'code' => $code,
                'points' => $points,
                'status' => 'unused',
                'used_by' => 0,
                'used_by_name' => '',
                'used_at' => 0,
                'expires_at' => $expires,
                'batch' => $batch,
                'note' => $note,
                'created_at' => time(),
            );
            $created[] = $code;
            $n++;
        }
        return $codes;
    });
    $_SESSION['last_codes'] = $created;
    flash('ok', '已生成 ' . count($created) . ' 个激活码（每张 ' . $points . ' 积分）');
    redirect_to(page_url('admin_codes', array('batch' => $batch)));
}

function act_admin_code_void()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $mode = post_val('mode', 'void');
    $msg = '';
    store_update('codes', array(), function ($codes) use ($id, $mode, &$msg) {
        $i = row_index($codes, $id);
        if ($i < 0) {
            $msg = '激活码不存在';
            return $codes;
        }
        if ($mode === 'delete') {
            if ($codes[$i]['status'] === 'unused') {
                $msg = '未使用的激活码不能删除，请先作废';
                return $codes;
            }
            array_splice($codes, $i, 1);
            $msg = 'ok:已删除';
            return $codes;
        }
        if ($codes[$i]['status'] !== 'unused') {
            $msg = '只有未使用的激活码可以作废';
            return $codes;
        }
        $codes[$i]['status'] = 'void';
        $msg = 'ok:已作废';
        return $codes;
    });
    if (strpos($msg, 'ok:') === 0) {
        flash('ok', substr($msg, 3));
    } else {
        flash('err', $msg);
    }
    redirect_to(page_url('admin_codes'));
}

function act_admin_task_requeue()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $ok = update_task($id, function ($t) {
        if ($t['status'] === 'parsing' || $t['status'] === 'pending_parse') {
            $t['status'] = 'pending_parse';
            $t['message'] = '管理员重新排队解析';
            return $t;
        }
        if ($t['status'] === 'running' || $t['status'] === 'queued') {
            $t['status'] = 'queued';
            $t['started_at'] = 0;
            $t['progress'] = 0;
            $t['message'] = '管理员重新排队导入';
            return $t;
        }
        return null;
    });
    if ($ok) {
        gh_dispatch('管理员重新排队任务 #' . $id);
    }
    flash($ok ? 'ok' : 'err', $ok ? '任务已重新排队' : '只有解析中/导入中/排队的任务可以重新排队');
    redirect_to(page_url('admin_task', array('id' => $id)));
}

function act_admin_task_cancel()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $t = find_task($id);
    if (!$t) {
        flash('err', '任务不存在');
        redirect_to(page_url('admin_tasks'));
    }
    $allowed = array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued');
    if (!in_array($t['status'], $allowed, true)) {
        flash('err', '当前状态不能由管理员取消（' . task_status_meta($t['status'])[0] . '）');
        redirect_to(page_url('admin_task', array('id' => $id)));
    }
    update_task($id, function ($tt) use ($allowed) {
        if (!in_array($tt['status'], $allowed, true)) {
            return null;
        }
        $tt['status'] = 'cancelled';
        $tt['finished_at'] = time();
        $tt['message'] = '管理员已取消';
        return $tt;
    });
    task_refund_and_release($t, '管理员取消任务 #' . $id . ' 退回积分');
    remove_task_file($t);
    flash('ok', '任务已取消并退回已扣积分');
    redirect_to(page_url('admin_task', array('id' => $id)));
}

function act_admin_ticket_reply()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $id = (int)post_val('id');
    $text = post_val('content');
    $status = post_val('status', '');
    $t = find_ticket($id);
    if (!$t) {
        flash('err', '工单不存在');
        redirect_to(page_url('admin_tickets'));
    }
    $u = current_user();
    store_update('tickets', array(), function ($ts) use ($id, $text, $status, $u) {
        $i = row_index($ts, $id);
        if ($i < 0) {
            return $ts;
        }
        if ($text !== '') {
            $ts[$i]['messages'][] = array('from' => 'admin', 'name' => $u['username'], 'text' => $text, 'at' => time());
            if ($ts[$i]['status'] === 'open') {
                $ts[$i]['status'] = 'processing';
            }
        }
        if (in_array($status, array('open', 'processing', 'closed'), true)) {
            $ts[$i]['status'] = $status;
        }
        $ts[$i]['updated_at'] = time();
        return $ts;
    });
    flash('ok', '已处理');
    redirect_to(page_url('admin_ticket', array('id' => $id)));
}

function act_admin_worker_key_reset()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $key = bin2hex(random_bytes(16));
    save_settings(array('worker_key' => $key));
    flash('ok', 'Worker Key 已重置，请同步更新 Worker 启动参数里的 -key');
    redirect_to(page_url('admin_settings'));
}

function act_admin_settings_save()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $p = array(
        't1_max' => max(0, (int)post_val('t1_max', '5000')),
        't1_points' => max(0, (int)post_val('t1_points', '1')),
        't2_max' => max(0, (int)post_val('t2_max', '10000')),
        't2_points' => max(0, (int)post_val('t2_points', '3')),
        't3_base' => max(0, (int)post_val('t3_base', '5')),
        'step_blocks' => max(1, (int)post_val('step_blocks', '10000')),
        'step_points' => max(0, (int)post_val('step_points', '3')),
    );
    if ($p['t2_max'] < $p['t1_max']) {
        flash('err', '第二档上限不能小于第一档上限');
        redirect_to(page_url('admin_settings'));
    }
    $ext = strtolower(post_val('allowed_ext', ''));
    $ext = preg_replace('/[^a-z0-9,]/', '', $ext);
    $new = array(
        'site_name' => post_val('site_name', 'JTS Build'),
        'site_sub' => post_val('site_sub'),
        'announcement' => post_val('announcement'),
        'register_points' => max(0, (int)post_val('register_points', '0')),
        'max_upload_mb' => max(1, (int)post_val('max_upload_mb', '200')),
        'allowed_ext' => $ext,
        'worker_online_seconds' => max(10, (int)post_val('worker_online_seconds', '45')),
        'price' => $p,
    );
    save_settings($new);
    flash('ok', '设置已保存');
    redirect_to(page_url('admin_settings'));
}

/* ------------------------------------------------------------------ */
/* GitHub Actions 自动唤醒（云端 Worker）                                */
/* ------------------------------------------------------------------ */

function act_admin_github_save()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    $repo = trim(post_val('gh_repo'));
    $repo = preg_replace('#^https?://(www\.)?github\.com/#i', '', $repo);
    $repo = trim($repo, "/ \t");
    if (strtolower(substr($repo, -4)) === '.git') {
        $repo = substr($repo, 0, -4);
    }
    if ($repo !== '' && !preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        flash('err', 'GitHub 仓库格式应为「用户名/仓库名」，例如 fhgg4554/JTSBuild');
        redirect_to(page_url('admin_settings') . '#gh');
    }
    $wf = trim(post_val('gh_workflow', 'worker.yml'));
    if ($wf === '') {
        $wf = 'worker.yml';
    }
    $wf = basename(str_replace('\\', '/', $wf));
    $wf = preg_replace('/[^A-Za-z0-9_.-]/', '', $wf);
    if ($wf === '') {
        $wf = 'worker.yml';
    }
    $ref = trim(post_val('gh_ref', 'main'));
    if ($ref === '') {
        $ref = 'main';
    }
    $ref = preg_replace('/[^A-Za-z0-9_.\/-]/', '', $ref);
    $new = array(
        'gh_dispatch' => post_val('gh_dispatch') === '1' ? 1 : 0,
        'gh_repo' => $repo,
        'gh_workflow' => $wf,
        'gh_ref' => $ref,
    );
    $tok = trim(post_val('gh_token'));
    if ($tok !== '') {
        $new['gh_token'] = $tok;
    } elseif (post_val('gh_token_clear') === '1') {
        $new['gh_token'] = '';
    }
    save_settings($new);
    flash('ok', 'GitHub Actions 自动唤醒设置已保存');
    redirect_to(page_url('admin_settings') . '#gh');
}

function act_admin_github_test()
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    if ((int)setting('gh_dispatch', 0) !== 1) {
        flash('err', '请先勾选「启用 GitHub Actions 自动唤醒」并保存，再测试');
        redirect_to(page_url('admin_settings') . '#gh');
    }
    $ok = gh_dispatch('管理后台手动测试');
    if ($ok) {
        flash('ok', '已触发 GitHub Actions（workflow_dispatch 返回 204）。几秒后可到 GitHub 仓库 Actions 页查看运行；若 45 秒内没有收到心跳，请检查工作流里的 JTS_API / JTS_WORKER_KEY 配置');
    } else {
        $last = gh_dispatch_last();
        flash('err', '触发失败：' . (isset($last['error']) && $last['error'] !== '' ? $last['error'] : '未知错误') . '（可继续依赖定时任务兜底，或检查网络与令牌权限）');
    }
    redirect_to(page_url('admin_settings') . '#gh');
}
