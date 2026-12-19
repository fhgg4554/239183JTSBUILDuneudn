<?php
/**
 * JTS Build Admin —— 管理后台表单动作（仅管理员）
 * 所有动作：登录 + 角色校验 + CSRF + 一次性表单令牌（防重复提交）+ 限流。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/** 动作入口：由 JTSBuildAdmin/index.php 在 POST 时调用 */
function admin_handle_action()
{
    if (empty($_POST['act'])) {
        return;
    }
    $act = (string)$_POST['act'];
    if (!is_admin()) {
        flash('warn', '请先使用管理员账号登录');
        redirect_to(page_url('login'));
    }
    $map = array(
        'admin_user_save'         => 'act_admin_user_save',
        'admin_user_reset'        => 'act_admin_user_reset',
        'admin_bot_save'          => 'act_admin_bot_save',
        'admin_bot_check'         => 'act_admin_bot_check',
        'admin_bot_delete'        => 'act_admin_bot_delete',
        'admin_bot_toggle'        => 'act_admin_bot_toggle',
        'admin_codes_gen'         => 'act_admin_codes_gen',
        'admin_code_void'         => 'act_admin_code_void',
        'admin_task_requeue'      => 'act_admin_task_requeue',
        'admin_task_cancel'       => 'act_admin_task_cancel',
        'admin_task_bulk_delete'  => 'act_admin_task_bulk_delete',
        'admin_ticket_reply'      => 'act_admin_ticket_reply',
        'admin_ticket_bulk_delete' => 'act_admin_ticket_bulk_delete',
        'admin_settings_save'     => 'act_admin_settings_save',
        'admin_security_save'     => 'act_admin_security_save',
        'admin_mail_save'         => 'act_admin_mail_save',
        'admin_mail_test'         => 'act_admin_mail_test',
        'admin_worker_key_reset'  => 'act_admin_worker_key_reset',
        'admin_github_save'       => 'act_admin_github_save',
        'admin_github_test'       => 'act_admin_github_test',
    );
    if (!isset($map[$act])) {
        flash('err', '未知的后台操作');
        redirect_to(admin_url('admin'));
    }
    call_user_func($map[$act]);
}

/** 管理员动作统一守卫：角色 + CSRF + 一次性令牌 */
function admin_guard($back)
{
    if (!is_admin()) {
        http_response_code(403);
        exit;
    }
    if (!csrf_ok()) {
        flash('err', '请求已过期（安全校验失败），请刷新页面后重试');
        redirect_to($back);
    }
    $ft = isset($_POST['_ft']) ? (string)$_POST['_ft'] : '';
    if (!form_token_check($ft)) {
        flash('warn', '请勿重复提交：该操作已处理，或页面停留过久已失效');
        redirect_to($back);
    }
}

/* ------------------------------------------------------------------ */
/* 用户管理                                                             */
/* ------------------------------------------------------------------ */

function act_admin_user_save()
{
    $q = post_val('q');
    $back = admin_url('admin_users', array('q' => $q));
    admin_guard($back);
    $id = (int)post_val('id');
    $u = find_user($id);
    if (!$u) {
        flash('err', '用户不存在');
        redirect_to($back);
    }
    $delta = (int)post_val('delta', '0');
    $note = u_sub(post_val('note'), 0, 80);
    $status = post_val('status', $u['status']);
    $role = post_val('role', $u['role']);
    if (!in_array($status, array('active', 'banned'), true)) {
        $status = $u['status'];
    }
    if (!in_array($role, array('user', 'admin'), true)) {
        $role = $u['role'];
    }
    if (abs($delta) > 1000000) {
        flash('err', '单次积分调整不能超过 ±1,000,000');
        redirect_to($back);
    }
    $me = current_user();
    if ((int)$me['id'] === (int)$id) {
        $role = $u['role'];      // 不能把自己降级
        $status = 'active';       // 不能禁用自己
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
            redirect_to($back);
        }
        flash('ok', '已为用户 ' . $u['username'] . ' 调整 ' . ($delta > 0 ? '+' : '') . $delta . ' 积分，当前余额 ' . $res['balance']);
        redirect_to($back);
    }
    flash('ok', '用户信息已更新');
    redirect_to($back);
}

function act_admin_user_reset()
{
    $q = post_val('q');
    $back = admin_url('admin_users', array('q' => $q));
    admin_guard($back);
    $id = (int)post_val('id');
    $new = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
    $u = find_user($id);
    if (!$u) {
        flash('err', '用户不存在');
        redirect_to($back);
    }
    if (!password_strong_enough($new)) {
        flash('err', '新密码需 8~64 位，且同时包含字母和数字');
        redirect_to($back);
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    store_update('users', array(), function ($users) use ($id, $hash) {
        $i = row_index($users, $id);
        if ($i >= 0) {
            $users[$i]['pass'] = $hash;
            $users[$i]['pass_changed_at'] = time();
        }
        return $users;
    });
    flash('ok', '已重置用户「' . $u['username'] . '」的密码');
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 机器人管理                                                           */
/* ------------------------------------------------------------------ */

/** 校验 cookie 文本里是否有 sauth_json 四要素（不联网）
 *  支持：{"sdkuid":...} / {"sauth_json": {...}} / {"sauth_json": "{...}"} / key=value; 文本
 *  返回 array('ok' => bool, 'error' => string)；error 为给管理员看的具体原因 */
function validate_cookie_text($raw)
{
    $s = trim((string)$raw);
    if ($s === '') {
        return array('ok' => false, 'error' => '内容为空，请粘贴官方启动器 sauth_json');
    }
    $kv = array();
    $first = substr($s, 0, 1);
    if ($first === '{' || $first === '[') {
        $m = json_decode($s, true);
        if (!is_array($m)) {
            $jm = function_exists('json_last_error_msg') ? json_last_error_msg() : 'JSON 解析失败';
            return array('ok' => false, 'error' => '不是合法 JSON（' . $jm . '），请完整复制官方启动器 sauth_json，不要截断或多加引号');
        }
        if (isset($m['sauth_json'])) {
            $inner = $m['sauth_json'];
            if (is_string($inner)) {
                $innerTrim = trim($inner);
                if ($innerTrim === '') {
                    return array('ok' => false, 'error' => 'sauth_json 字段为空');
                }
                $m2 = json_decode($innerTrim, true);
                if (!is_array($m2)) {
                    return array('ok' => false, 'error' => 'sauth_json 字段不是合法 JSON');
                }
                $m = $m2;
            } elseif (is_array($inner)) {
                $m = $inner;
            } else {
                return array('ok' => false, 'error' => 'sauth_json 字段格式不正确（应为对象或 JSON 字符串）');
            }
        }
        foreach ($m as $k => $v) {
            if (is_scalar($v)) {
                $kv[strtolower(trim((string)$k))] = trim((string)$v);
            }
        }
        if (count($kv) === 0) {
            return array('ok' => false, 'error' => 'JSON 中没有可用的字段（需要 sdkuid、sessionid、deviceid、udid）');
        }
    } else {
        foreach (preg_split('/[;&\r\n]+/', $s) as $part) {
            $eq = strpos($part, '=');
            if ($eq === false || $eq === 0) {
                continue;
            }
            $k = strtolower(trim(substr($part, 0, $eq)));
            if ($k === '') {
                continue;
            }
            $v = trim(substr($part, $eq + 1));
            $kv[$k] = urldecode($v);
        }
        if (count($kv) === 0) {
            return array('ok' => false, 'error' => '格式无法识别：需要官方启动器 sauth_json（JSON），或形如 sdkuid=...; sessionid=...; deviceid=...; udid=... 的 key=value 文本');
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
    $vals = array(
        'sdkuid' => $pick(array('sdkuid', 'sdk_uid', 'uid')),
        'sessionid' => $pick(array('sessionid', 'session_id', 'mpay_token')),
        'deviceid' => $pick(array('deviceid', 'device_id')),
        'udid' => $pick(array('udid', 'device_udid')),
    );
    foreach ($vals as $name => $val) {
        if ($val === '') {
            $miss[] = $name;
        }
    }
    if (count($miss) > 0) {
        $have = array();
        foreach ($vals as $name => $val) {
            if ($val !== '') {
                $have[] = $name;
            }
        }
        $msg = '缺少字段 ' . implode('、', $miss) . '（需要官方启动器 sauth_json 的 sdkuid / sessionid / deviceid / udid）';
        if (count($have) > 0) {
            $msg .= '；已识别到：' . implode('、', $have);
        }
        return array('ok' => false, 'error' => $msg);
    }
    foreach ($vals as $name => $val) {
        if (strlen($val) > 1024 || preg_match('/[\s"\'<>\\\\]/', $val)) {
            return array('ok' => false, 'error' => '字段 ' . $name . ' 的值格式不正确（应为不含空格与引号的令牌字符串）');
        }
    }
    return array('ok' => true, 'error' => '');
}

/** 判断一段凭据文本是否明显是 cookie / sauth_json（用于误粘贴到 user-token 框时自动识别） */
function looks_like_cookie_text($raw)
{
    $s = ltrim((string)$raw);
    if ($s === '') {
        return false;
    }
    if (substr($s, 0, 1) === '{') {
        return true;
    }
    if (stripos($s, 'sauth_json') !== false) {
        return true;
    }
    return preg_match('/(^|[;&\s"\'{])(sdkuid|sdk_uid|sessionid|session_id|deviceid|device_id|udid|device_udid)\s*[=:]/i', $s) === 1;
}

/** 机器人保存：支持 user-token / cookie / 账号密码 三种凭据导入；编辑时留空的凭据字段保持原值 */
function act_admin_bot_save()
{
    $back = admin_url('admin_bots');
    admin_guard($back);
    $id = (int)post_val('id', '0');
    $name = u_sub(post_val('name'), 0, 40);
    $method = post_val('method', 'token');
    $remark = u_sub(post_val('remark'), 0, 80);
    if ($name === '') {
        flash('err', '请填写机器人名称');
        redirect_to($back);
    }
    if (!in_array($method, array('token', 'cookie', 'password'), true)) {
        $method = 'token';
    }
    $old = $id > 0 ? find_bot($id) : null;
    if ($id > 0 && !$old) {
        flash('err', '机器人不存在');
        redirect_to($back);
    }
    $uid = post_val('uid');
    $token = post_val('token');
    $account = post_val('account');
    $password = post_val('password');
    $cookie = isset($_POST['cookie']) ? trim((string)$_POST['cookie']) : '';
    $cookieFromOld = false;
    if ($old) {
        // 留空表示保持原值
        if ($uid === '') { $uid = (string)$old['uid']; }
        if ($token === '') { $token = (string)$old['token']; }
        if ($account === '') { $account = (string)$old['account']; }
        if ($password === '') { $password = (string)$old['password']; }
        if ($cookie === '') { $cookie = (string)$old['cookie']; $cookieFromOld = true; }
    }

    // 把「整个 sauth_json / cookie 粘进 user-token 框」的常见误操作自动识别成 cookie
    $autoNote = '';
    if ($method === 'token' && $token !== '' && looks_like_cookie_text($token)) {
        $method = 'cookie';
        $cookie = $token;
        $cookieFromOld = false;
        $token = '';
        $uid = '';
        $autoNote = '（检测到 JSON / Cookie 文本，已按 Cookie 方式保存）';
    }
    if ($method === 'cookie') {
        if ($cookie === '') {
            flash('err', '请粘贴官方启动器 cookie（sauth_json），格式不正确时无法' . ($id > 0 ? '保存' : '创建机器人'));
            redirect_to($back);
        }
        $needCheck = !$old || !$cookieFromOld || $method !== (string)$old['method'];
        if ($needCheck) {
            $chk = validate_cookie_text($cookie);
            if (!$chk['ok']) {
                flash('err', 'Cookie 格式不正确，已阻止' . ($id > 0 ? '保存' : '创建机器人') . '：' . $chk['error'] . '。请粘贴官方启动器完整 sauth_json（需包含 sdkuid、sessionid、deviceid、udid）。');
                redirect_to($back);
            }
        }
        $uid = '';
        $token = '';
        $account = '';
        $password = '';
    } elseif ($method === 'password') {
        if ($account === '' || $password === '') {
            flash('err', '账号密码方式需要同时填写账号与密码');
            redirect_to($back);
        }
        $uid = '';
        $token = '';
        $cookie = '';
    } else {
        if ($uid === '' || $token === '') {
            flash('err', 'user-token 方式需要同时填写 UID 与 user-token');
            redirect_to($back);
        }
        $cookie = '';
        $account = '';
        $password = '';
    }

    $saved = false;
    $savedId = 0;
    store_update('bots', array(), function ($bots) use ($id, $name, $method, $remark, $uid, $token, $account, $password, $cookie, &$saved, &$savedId) {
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
            // v1.1.7：每次保存都重新做一次账号可用性检查（新建后自动检验能否正常用）
            $bots[$i]['verify_state'] = 'pending';
            $bots[$i]['verify_msg'] = '';
            $bots[$i]['verify_req_at'] = time();
            $bots[$i]['verify_worker'] = '';
            $bots[$i]['updated_at'] = time();
            $saved = true;
            $savedId = $id;
            return $bots;
        }
        $newId = next_id($bots);
        $bots[] = array(
            'id' => $newId,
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
            // v1.1.7：新建后立即进入待检查，由 Worker 自动实际登录一次检验账号可用性
            'verify_state' => 'pending',
            'verify_msg' => '',
            'verify_req_at' => time(),
            'verify_at' => 0,
            'verify_worker' => '',
            'created_at' => time(),
            'updated_at' => time(),
        );
        $saved = true;
        $savedId = $newId;
        return $bots;
    });
    if (!$saved) {
        flash('err', '保存失败：机器人不存在');
        redirect_to($back);
    }
    // 自动触发一次检查：开启 GitHub Actions 自动唤醒时立即叫醒云端 Worker；
    // 本地/常驻 Worker 会在下一轮 poll 自动领取 pending 检查
    $woke = $savedId > 0 ? gh_dispatch('检查机器人 #' . $savedId . '「' . $name . '」账号可用性') : false;
    $checkNote = $woke
        ? '；正在自动检查账号可用性（结果会显示在机器人卡片上）'
        : '；已提交账号可用性检查，执行器（Worker）领取后自动检查（也可在卡片右侧点「检查」）';
    flash('ok', '机器人「' . $name . '」已保存' . $autoNote . $checkNote);
    redirect_to($back);
}

/** v1.1.7：后台「检查」按钮 —— 让 Worker 用该账号实际登录一次，等同于在导入器里按回车继续 */
function act_admin_bot_check()
{
    $back = admin_url('admin_bots');
    admin_guard($back);
    $id = (int)post_val('id');
    $b = find_bot($id);
    if (!$b) {
        flash('err', '机器人不存在');
        redirect_to($back);
    }
    if (isset($b['status']) && $b['status'] === 'disabled') {
        flash('err', '机器人已停用，请先启用后再检查');
        redirect_to($back);
    }
    if ((int)$b['current_task'] > 0) {
        flash('err', '机器人正在执行任务，请等任务结束后再检查');
        redirect_to($back);
    }
    $ok = false;
    store_update('bots', array(), function ($bots) use ($id, &$ok) {
        $i = row_index($bots, $id);
        if ($i < 0) {
            return $bots;
        }
        $bots[$i]['verify_state'] = 'pending';
        $bots[$i]['verify_msg'] = '';
        $bots[$i]['verify_req_at'] = time();
        $bots[$i]['verify_worker'] = '';
        $ok = true;
        return $bots;
    });
    if (!$ok) {
        flash('err', '机器人不存在');
        redirect_to($back);
    }
    $woke = gh_dispatch('后台点击检查机器人 #' . $id . '「' . $b['name'] . '」');
    if ($woke) {
        flash('ok', '已提交检查：正在用该账号实际登录一次，结果会自动更新在本页，请稍候刷新查看。');
    } else {
        flash('warn', '已提交检查：等待执行器（Worker）领取后自动用该账号登录一次，结果会自动更新在本页。若长时间没有变化，请确认 Worker 在线后再点「检查」。');
    }
    redirect_to($back);
}

function act_admin_bot_delete()
{
    $back = admin_url('admin_bots');
    admin_guard($back);
    $id = (int)post_val('id');
    $b = find_bot($id);
    if (!$b) {
        flash('err', '机器人不存在');
        redirect_to($back);
    }
    if ((int)$b['current_task'] > 0) {
        flash('err', '机器人正在执行任务，不能删除');
        redirect_to($back);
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
    redirect_to($back);
}

function act_admin_bot_toggle()
{
    $back = admin_url('admin_bots');
    admin_guard($back);
    $id = (int)post_val('id');
    $changed = false;
    $newState = '';
    store_update('bots', array(), function ($bots) use ($id, &$changed, &$newState) {
        $i = row_index($bots, $id);
        if ($i < 0) {
            return $bots;
        }
        $bots[$i]['status'] = ($bots[$i]['status'] === 'disabled') ? 'enabled' : 'disabled';
        $newState = $bots[$i]['status'];
        $changed = true;
        return $bots;
    });
    flash($changed ? 'ok' : 'err', $changed ? ('机器人已' . ($newState === 'disabled' ? '停用' : '启用')) : '机器人不存在');
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 激活码                                                               */
/* ------------------------------------------------------------------ */

function codes_all()
{
    return store_read('codes', array());
}

function act_admin_codes_gen()
{
    $back = admin_url('admin_codes');
    admin_guard($back);
    $points = (int)post_val('points', '0');
    $count = (int)post_val('count', '1');
    $days = (int)post_val('valid_days', '0');
    $prefix = post_val('prefix', 'JTS');
    $note = u_sub(post_val('note'), 0, 80);
    if ($points <= 0 || $points > 1000000) {
        flash('err', '面值（积分）需为正整数且不超过 1,000,000');
        redirect_to($back);
    }
    if ($count < 1 || $count > 100) {
        flash('err', '一次生成数量 1~100');
        redirect_to($back);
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
    $_SESSION['last_codes'] = array('batch' => $batch, 'codes' => $created);
    flash('ok', '已生成 ' . count($created) . ' 个激活码（每张 ' . $points . ' 积分）');
    redirect_to(admin_url('admin_codes', array('batch' => $batch)));
}

function act_admin_code_void()
{
    $back = admin_url('admin_codes');
    admin_guard($back);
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
            $msg = 'ok:已删除该激活码记录';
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
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 任务管理                                                             */
/* ------------------------------------------------------------------ */

function act_admin_task_requeue()
{
    $id = (int)post_val('id');
    $back = admin_url('admin_task', array('id' => $id));
    admin_guard($back);
    $t0 = find_task($id);
    if (!$t0 || !task_visible_on($t0, 'admin')) {
        flash('err', '任务不存在或已在管理端删除');
        redirect_to(admin_url('admin_tasks'));
    }
    $ok = update_task($id, function ($t) use ($id) {
        if ($t['id'] && !task_visible_on($t, 'admin')) {
            return null;
        }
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
    flash($ok ? 'ok' : 'err', $ok ? '任务已重新排队' : '只有解析中 / 导入中 / 排队的任务可以重新排队');
    redirect_to($back);
}

function act_admin_task_cancel()
{
    $id = (int)post_val('id');
    $back = admin_url('admin_task', array('id' => $id));
    admin_guard($back);
    $t = find_task($id);
    if (!$t || !task_visible_on($t, 'admin')) {
        flash('err', '任务不存在或已在管理端删除');
        redirect_to(admin_url('admin_tasks'));
    }
    $allowed = array('pending_parse', 'parsing', 'awaiting_confirm', 'parse_failed', 'queued');
    if (!in_array($t['status'], $allowed, true)) {
        $meta = task_status_meta($t['status']);
        flash('err', '当前状态不能由管理员取消（' . $meta[0] . '）');
        redirect_to($back);
    }
    $ok = update_task($id, function ($tt) use ($allowed) {
        if (!in_array($tt['status'], $allowed, true)) {
            return null;
        }
        $tt['status'] = 'cancelled';
        $tt['finished_at'] = time();
        $tt['message'] = '管理员已取消';
        return $tt;
    });
    if (!$ok) {
        flash('err', '任务状态已变化，请刷新后重试');
        redirect_to($back);
    }
    task_refund_and_release($t, '管理员取消任务 #' . $id . ' 退回积分');
    remove_task_file($t);
    flash('ok', '任务已取消，已扣积分（如有）已退回');
    redirect_to($back);
}

/** 管理端批量删除任务（仅软删管理端；用户端已删的同一记录会物理移除并清理文件/预览） */
function act_admin_task_bulk_delete()
{
    $st = post_val('back_status');
    $statusMap = array('pending_parse', 'parsing', 'awaiting_confirm', 'queued', 'running', 'success', 'failed', 'parse_failed', 'cancelled');
    if (!in_array($st, $statusMap, true)) {
        $st = '';
    }
    $q = u_sub(post_val('back_q'), 0, 80);
    $back = admin_url('admin_tasks', array('status' => $st, 'q' => $q));
    admin_guard($back);
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
    $res = tasks_bulk_delete($ids, 'admin', 0);
    $done = (int)$res['deleted'] + (int)$res['purged'];
    if ($done <= 0) {
        flash('warn', '请先勾选要删除的任务记录');
    } else {
        $msg = '已删除 ' . $done . ' 条任务记录';
        if ((int)$res['purged'] > 0) {
            $msg .= '（其中 ' . (int)$res['purged'] . ' 条用户端也已删除，已从系统永久移除并清理上传文件/预览）';
        }
        flash('ok', $msg);
    }
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 工单管理                                                             */
/* ------------------------------------------------------------------ */

function act_admin_ticket_reply()
{
    $id = (int)post_val('id');
    $back = admin_url('admin_ticket', array('id' => $id));
    admin_guard($back);
    $text = post_text('content', 2000);
    $status = post_val('status', '');
    $t = find_ticket($id);
    if (!$t || !ticket_visible_on($t, 'admin')) {
        flash('err', '工单不存在或已在管理端删除');
        redirect_to(admin_url('admin_tickets'));
    }
    if ($text === '' && !in_array($status, array('open', 'processing', 'closed'), true)) {
        flash('err', '请填写回复内容或选择要变更的状态');
        redirect_to($back);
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
    flash('ok', '已处理并保存');
    redirect_to($back);
}

/** 管理端批量删除工单（仅软删管理端；用户端已删的同一记录会物理移除） */
function act_admin_ticket_bulk_delete()
{
    $st = post_val('back_status');
    if (!in_array($st, array('open', 'processing', 'closed'), true)) {
        $st = '';
    }
    $back = admin_url('admin_tickets', array('status' => $st));
    admin_guard($back);
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? $_POST['ids'] : array();
    $res = tickets_bulk_delete($ids, 'admin', 0);
    $done = (int)$res['deleted'] + (int)$res['purged'];
    if ($done <= 0) {
        flash('warn', '请先勾选要删除的工单记录');
    } else {
        $msg = '已删除 ' . $done . ' 条工单记录';
        if ((int)$res['purged'] > 0) {
            $msg .= '（其中 ' . (int)$res['purged'] . ' 条用户端也已删除，已从系统永久移除）';
        }
        flash('ok', $msg);
    }
    redirect_to($back);
}

/* ------------------------------------------------------------------ */
/* 设置：站点 / 计费 / 安全 / 邮件 / Worker / GitHub                        */
/* ------------------------------------------------------------------ */

function act_admin_settings_save()
{
    $back = admin_url('admin_settings') . '#site';
    admin_guard($back);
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
        redirect_to($back);
    }
    $ext = strtolower(post_val('allowed_ext', ''));
    $ext = preg_replace('/[^a-z0-9,]/', '', $ext);
    $ext = trim(preg_replace('/,+/', ',', $ext), ',');
    if ($ext === '') {
        $ext = 'bdx,schematic,schem,zip';
    }
    $siteName = u_sub(post_val('site_name', 'JTS Build'), 0, 40);
    if ($siteName === '') {
        $siteName = 'JTS Build';
    }
    $siteUrl = trim(post_val('site_url', JTS_DEFAULT_SITE_URL));
    $siteUrl = preg_replace('#/+$#', '', $siteUrl);
    if ($siteUrl !== '' && !preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?(/[A-Za-z0-9._~/\-]*)?$#', $siteUrl)) {
        flash('err', '站点域名格式不正确（示例：https://build.bilibil.eu.cc）');
        redirect_to($back);
    }
    if ($siteUrl === '') {
        $siteUrl = JTS_DEFAULT_SITE_URL;
    }
    $new = array(
        'site_name' => $siteName,
        'site_sub' => u_sub(post_val('site_sub'), 0, 80),
        'site_url' => u_sub($siteUrl, 0, 120),
        'announcement' => u_sub(post_val('announcement'), 0, 500),
        'register_points' => max(0, min(100000, (int)post_val('register_points', '0'))),
        'max_upload_mb' => max(1, min(2048, (int)post_val('max_upload_mb', '200'))),
        'allowed_ext' => $ext,
        'worker_online_seconds' => max(10, min(3600, (int)post_val('worker_online_seconds', '45'))),
        'price' => $p,
    );
    save_settings($new);
    flash('ok', '站点与计费设置已保存');
    redirect_to($back);
}

function act_admin_security_save()
{
    $back = admin_url('admin_settings') . '#security';
    admin_guard($back);
    $ttl = max(120, min(3600, (int)post_val('mail_code_ttl', '600')));
    $cooldown = max(10, min(600, (int)post_val('mail_code_cooldown', '60')));
    $maxFails = max(3, min(50, (int)post_val('login_max_fails', '10')));
    $capAfter = max(1, min(20, (int)post_val('login_captcha_after', '3')));
    if ($capAfter > $maxFails) {
        $capAfter = $maxFails;
    }
    $new = array(
        'mail_enabled' => post_val('mail_enabled') === '1' ? 1 : 0,
        'captcha_enabled' => post_val('captcha_enabled') === '1' ? 1 : 0,
        'mail_code_ttl' => $ttl,
        'mail_code_cooldown' => $cooldown,
        'login_max_fails' => $maxFails,
        'login_captcha_after' => $capAfter,
    );
    save_settings($new);
    flash('ok', '注册与安全设置已保存');
    redirect_to($back);
}

function act_admin_mail_save()
{
    $back = admin_url('admin_settings') . '#mail';
    admin_guard($back);
    $host = trim(post_val('smtp_host'));
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', $host);
    $port = (int)post_val('smtp_port', '465');
    if ($port < 1 || $port > 65535) {
        $port = 465;
    }
    $secure = strtolower(post_val('smtp_secure', 'ssl'));
    if (!in_array($secure, array('ssl', 'tls', 'none'), true)) {
        $secure = 'ssl';
    }
    $from = trim(post_val('smtp_from'));
    if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        flash('err', '发件邮箱格式不正确');
        redirect_to($back);
    }
    $user = trim(post_val('smtp_user'));
    $new = array(
        'smtp_host' => u_sub($host, 0, 120),
        'smtp_port' => $port,
        'smtp_secure' => $secure,
        'smtp_user' => u_sub($user, 0, 120),
        'smtp_from' => u_sub($from, 0, 120),
        'smtp_from_name' => u_sub(post_val('smtp_from_name'), 0, 60),
        'smtp_timeout' => max(3, min(60, (int)post_val('smtp_timeout', '12'))),
    );
    $pass = isset($_POST['smtp_pass']) ? (string)$_POST['smtp_pass'] : '';
    if ($pass !== '') {
        $new['smtp_pass'] = u_sub($pass, 0, 200);
    } elseif (post_val('smtp_pass_clear') === '1') {
        $new['smtp_pass'] = '';
    }
    save_settings($new);
    if (private_smtp_active()) {
        flash('ok', '已保存，但当前检测到私有配置文件 data/smtp.json，SMTP 实际以该文件为准（敏感值不会显示或写入 settings.json）');
    } else {
        flash('ok', '邮件服务配置已保存' . (mail_configured() ? '，现在可以发送邮箱验证码了' : '（还需填写 SMTP 主机与发件邮箱才能发信）'));
    }
    redirect_to($back);
}

function act_admin_mail_test()
{
    $back = admin_url('admin_settings') . '#mail';
    admin_guard($back);
    if (!rate_hit('mailtest:uid:' . (int)current_user()['id'], 5, 600)) {
        flash('err', '测试邮件发送过于频繁，请稍后再试');
        redirect_to($back);
    }
    $to = email_norm(post_val('test_to'));
    if ($to === '') {
        $me = current_user();
        $to = email_norm(isset($me['email']) ? $me['email'] : '');
    }
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        flash('err', '请填写用于接收测试邮件的有效邮箱');
        redirect_to($back);
    }
    if (!mail_configured()) {
        flash('err', '请先填写并保存 SMTP 主机与发件邮箱');
        redirect_to($back);
    }
    $siteName = (string)setting('site_name', 'JTS Build');
    $html = '<div style="font-family:sans-serif;font-size:14px;line-height:1.8;color:#173a26;padding:8px 0;">'
        . '<b>SMTP 测试邮件</b><br>如果你看到这封邮件，说明 ' . h($siteName) . ' 的邮件服务配置可用，注册验证码可以正常发送。<br>'
        . '<span style="color:#6b8a79;">发送时间：' . date('Y-m-d H:i:s') . '</span></div>';
    $err = '';
    if (jts_send_mail($to, '', '【' . $siteName . '】SMTP 测试邮件', $html, $err)) {
        flash('ok', '测试邮件已发送至 ' . $to . '，请查收（如未收到请检查垃圾箱或 SMTP 配置）');
    } else {
        flash('err', '测试邮件发送失败：' . $err);
    }
    redirect_to($back);
}

function act_admin_worker_key_reset()
{
    $back = admin_url('admin_settings') . '#worker';
    admin_guard($back);
    $key = bin2hex(random_bytes(16));
    save_settings(array('worker_key' => $key));
    flash('ok', 'Worker Key 已重置，请同步更新 Worker 启动参数 / GitHub Secret（JTS_WORKER_KEY）');
    redirect_to($back);
}

function act_admin_github_save()
{
    $back = admin_url('admin_settings') . '#gh';
    admin_guard($back);
    $repo = trim(post_val('gh_repo'));
    $repo = preg_replace('#^https?://(www\.)?github\.com/#i', '', $repo);
    $repo = trim($repo, "/ \t");
    if (strtolower(substr($repo, -4)) === '.git') {
        $repo = substr($repo, 0, -4);
    }
    if ($repo !== '' && !preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        flash('err', 'GitHub 仓库格式应为「用户名/仓库名」，例如 fhgg4554/JTSBuild');
        redirect_to($back);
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
    redirect_to($back);
}

function act_admin_github_test()
{
    $back = admin_url('admin_settings') . '#gh';
    admin_guard($back);
    if ((int)setting('gh_dispatch', 0) !== 1) {
        flash('err', '请先勾选「启用 GitHub Actions 自动唤醒」并保存，再测试');
        redirect_to($back);
    }
    if (!rate_hit('ghtest:uid:' . (int)current_user()['id'], 5, 300)) {
        flash('err', '测试触发过于频繁，请稍后再试');
        redirect_to($back);
    }
    $ok = gh_dispatch('管理后台手动测试');
    if ($ok) {
        flash('ok', '已触发 GitHub Actions（workflow_dispatch 返回 204）。几秒后可到 GitHub 仓库 Actions 页查看运行；若 45 秒内没有收到心跳，请检查工作流里的 JTS_API / JTS_WORKER_KEY 配置');
    } else {
        $last = gh_dispatch_last();
        flash('err', '触发失败：' . (isset($last['error']) && $last['error'] !== '' ? $last['error'] : '未知错误') . '（可继续依赖定时任务兜底，或检查网络与令牌权限）');
    }
    redirect_to($back);
}
