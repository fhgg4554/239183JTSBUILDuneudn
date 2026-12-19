<?php
/**
 * JTS Build Web —— Worker API
 *
 * 供 jtsworker（放在能运行 jtsbuild.exe 的 Windows 电脑上）轮询调用：
 *
 *	POST api.php?action=poll          领取解析任务、导入任务与机器人账号检查（带 X-Worker-Key 头，响应含 checks）
 *	POST api.php?action=parse_result  回传解析结果（方块数）
 *	POST api.php?action=progress      回传导入进度
 *	POST api.php?action=result        回传导入结果（成功 / 失败 + 日志 + need_verify）
 *	POST api.php?action=bot_check_result  回传机器人账号可用性检查结果（ok / need_verify / message）
 *	GET  api.php?action=file&id=..&key=..  下载任务文件
 *	GET  api.php?action=ping          看接口是否可达
 *
 * 所有请求都要带 Worker Key（管理后台 -> 系统设置 获取）。
 */
define('JTS_ROOT', __DIR__);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/actions.php';

function api_out($arr, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 读取请求参数（支持 JSON body 与表单） */
function api_params()
{
    $p = array_merge($_GET, $_POST);
    $ct = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
    if (strpos($ct, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $j = json_decode($raw, true);
        if (is_array($j)) {
            $p = array_merge($p, $j);
        }
    }
    return $p;
}

/** 校验 Worker Key */
function api_check_key($p)
{
    $given = '';
    if (!empty($_SERVER['HTTP_X_WORKER_KEY'])) {
        $given = (string)$_SERVER['HTTP_X_WORKER_KEY'];
    } elseif (isset($p['key'])) {
        $given = (string)$p['key'];
    }
    $expect = (string)setting('worker_key', '');
    if ($expect === '' || $given === '' || !hash_equals($expect, $given)) {
        api_out(array('ok' => false, 'error' => 'Worker Key 无效'), 401);
    }
}

/** 任务文件的下载地址 */
function task_file_url($id, $key)
{
    return site_base() . '/api.php?action=file&id=' . (int)$id . '&key=' . urlencode($key);
}

$action = isset($_GET['action']) ? (string)$_GET['action'] : (isset($_POST['action']) ? (string)$_POST['action'] : '');
$p = api_params();
if ($action === '' && isset($p['action'])) {
    $action = (string)$p['action'];
}

if ($action === 'ping') {
    api_out(array('ok' => true, 'name' => setting('site_name', 'JTS Build'), 'web' => JTS_WEB_VERSION, 'time' => date('c')));
}

if ($action === '') {
    api_out(array('ok' => false, 'error' => '缺少 action 参数'), 400);
}

api_check_key($p);
$key = (string)setting('worker_key', '');

switch ($action) {
    /* -------------------------------------------------------------- */
    case 'file':
        $id = (int)(isset($p['id']) ? $p['id'] : 0);
        $t = find_task($id);
        if (!$t) {
            api_out(array('ok' => false, 'error' => '任务不存在'), 404);
        }
        $path = data_dir() . '/files/' . basename($t['file']);
        if (!is_file($path)) {
            api_out(array('ok' => false, 'error' => '文件已不存在'), 404);
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        $name = str_replace(array('"', "\r", "\n"), '', $t['orig_name']);
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Cache-Control: no-store');
        readfile($path);
        exit;

    /* -------------------------------------------------------------- */
    case 'poll':
        $workerName = isset($p['worker']) ? (string)$p['worker'] : 'worker';
        workers_touch($workerName);

        $out = array('ok' => true, 'parse' => array(), 'import' => array(), 'checks' => array());
        $bad = array();
        $dispatched = array();

        store_update('tasks', array(), function ($tasks) use (&$out, &$bad, &$dispatched, $key) {
            $parseN = 0;
            $impN = 0;
            // 先派解析任务
            foreach ($tasks as $i => $t) {
                if ($parseN >= 4) {
                    break;
                }
                if ($t['status'] !== 'pending_parse') {
                    continue;
                }
                $tasks[$i]['status'] = 'parsing';
                $tasks[$i]['message'] = '正在解析';
                $out['parse'][] = array(
                    'id' => (int)$t['id'],
                    'filename' => $t['orig_name'],
                    'url' => task_file_url($t['id'], $key),
                );
                $parseN++;
            }
            // 再派导入任务
            foreach ($tasks as $i => $t) {
                if ($impN >= 3) {
                    break;
                }
                if ($t['status'] !== 'queued') {
                    continue;
                }
                $bot = find_bot($t['bot_id']);
                if (!$bot || (isset($bot['status']) && $bot['status'] === 'disabled') || bot_verify_blocked($bot)) {
                    // 机器人被删/停用/账号待验证：直接失败并退款，不卡住队列
                    $tasks[$i]['status'] = 'failed';
                    $tasks[$i]['finished_at'] = time();
                    $tasks[$i]['message'] = ($bot && !(isset($bot['status']) && $bot['status'] === 'disabled') && bot_verify_blocked($bot))
                        ? '机器人暂时不可用（维护中），积分自动退回'
                        : '机器人不可用（已被删除或停用），积分自动退回';
                    if (empty($tasks[$i]['refunded']) && (int)$tasks[$i]['points_paid'] > 0) {
                        $tasks[$i]['refunded'] = true;
                        $bad[] = $tasks[$i];
                    }
                    continue;
                }
                $tasks[$i]['status'] = 'running';
                $tasks[$i]['started_at'] = time();
                $tasks[$i]['progress'] = 0;
                $tasks[$i]['message'] = '机器人已接单，正在进服';
                $out['import'][] = array(
                    'id' => (int)$t['id'],
                    'user_id' => (int)$t['user_id'],
                    'filename' => $t['orig_name'],
                    'url' => task_file_url($t['id'], $key),
                    'target' => $t['target'],
                    'password' => (string)$t['password'],
                    'x' => (int)$t['x'],
                    'y' => (int)$t['y'],
                    'z' => (int)$t['z'],
                    'blocks' => (int)$t['blocks'],
                    'bot' => array(
                        'id' => (int)$bot['id'],
                        'name' => $bot['name'],
                        'method' => $bot['method'],
                        'uid' => (string)$bot['uid'],
                        'token' => (string)$bot['token'],
                        'account' => (string)$bot['account'],
                        'password' => (string)$bot['password'],
                        'cookie' => (string)$bot['cookie'],
                    ),
                );
                $dispatched[] = (int)$bot['id'];
                $impN++;
            }
            return $tasks;
        });

        // 记录机器人最近使用时间
        if (count($dispatched) > 0) {
            store_update('bots', array(), function ($bots) use ($dispatched) {
                foreach ($bots as $i => $b) {
                    if (in_array((int)$b['id'], $dispatched, true)) {
                        $bots[$i]['last_used'] = time();
                    }
                }
                return $bots;
            });
        }
        // 机器人不可用导致失败的任务：退回积分
        foreach ($bad as $bt) {
            if ((int)$bt['points_paid'] > 0) {
                user_add_points((int)$bt['user_id'], (int)$bt['points_paid'], 'refund', '任务 #' . $bt['id'] . ' 机器人不可用退回积分', 'task:' . $bt['id']);
            }
            if (!empty($bt['bot_id'])) {
                store_update('bots', array(), function ($bots) use ($bt) {
                    $i = row_index($bots, $bt['bot_id']);
                    if ($i >= 0 && (int)$bots[$i]['current_task'] === (int)$bt['id']) {
                        $bots[$i]['current_task'] = 0;
                    }
                    return $bots;
                });
            }
        }

        // v1.1.7：派发机器人账号可用性检查（新建机器人后自动检查 / 后台点「检查」按钮）
        // 条件：verify_state=pending，或 checking 超时（5 分钟没回音视为执行器掉线，允许重新领取）
        store_update('bots', array(), function ($bots) use (&$out, $workerName) {
            $checkN = 0;
            foreach ($bots as $i => $b) {
                if ($checkN >= 4) {
                    break;
                }
                $vs = bot_verify_state($b);
                $reqAt = isset($b['verify_req_at']) ? (int)$b['verify_req_at'] : 0;
                $claimable = ($vs === 'pending') || ($vs === 'checking' && $reqAt > 0 && (time() - $reqAt) > 300);
                if (!$claimable) {
                    continue;
                }
                if (isset($b['status']) && $b['status'] === 'disabled') {
                    continue;
                }
                // 正在执行导入任务的机器人先不查，等任务结束后再领取
                if ((int)$b['current_task'] > 0) {
                    continue;
                }
                $bots[$i]['verify_state'] = 'checking';
                $bots[$i]['verify_worker'] = $workerName;
                $bots[$i]['verify_req_at'] = time();
                $out['checks'][] = array(
                    'bot_id' => (int)$b['id'],
                    'name' => (string)$b['name'],
                    'method' => (string)$b['method'],
                    'uid' => (string)$b['uid'],
                    'token' => (string)$b['token'],
                    'account' => (string)$b['account'],
                    'password' => (string)$b['password'],
                    'cookie' => (string)$b['cookie'],
                );
                $checkN++;
            }
            return $bots;
        });
        api_out($out);

    /* -------------------------------------------------------------- */
    case 'parse_result':
        $id = (int)(isset($p['id']) ? $p['id'] : 0);
        $ok = !empty($p['ok']);
        $blocks = isset($p['blocks']) ? (int)$p['blocks'] : 0;
        $w = isset($p['width']) ? (int)$p['width'] : 0;
        $h = isset($p['height']) ? (int)$p['height'] : 0;
        $l = isset($p['length']) ? (int)$p['length'] : 0;
        $format = isset($p['format']) ? substr(trim((string)$p['format']), 0, 200) : '';
        $error = isset($p['error']) ? substr(trim((string)$p['error']), 0, 500) : '';
        if ($ok && $blocks <= 0) {
            $ok = false;
            $error = $error !== '' ? $error : '文件里没有非空气方块';
        }
        // v1.1.0：Worker 解析时回传建筑缩略预览（jtsbuild count -json -preview 96）
        $pv = ($ok && isset($p['preview'])) ? preview_normalize($p['preview']) : null;
        $updated = false;
        store_update('tasks', array(), function ($tasks) use ($id, $ok, $blocks, $w, $h, $l, $format, $error, $pv, &$updated) {
            $i = row_index($tasks, $id);
            if ($i < 0) {
                return $tasks;
            }
            $t = $tasks[$i];
            if (!in_array($t['status'], array('parsing', 'pending_parse'), true)) {
                return $tasks;
            }
            $t['parsed_at'] = time();
            if ($ok) {
                $t['blocks'] = $blocks;
                $t['width'] = $w;
                $t['height'] = $h;
                $t['length'] = $l;
                $t['format'] = $format;
                $t['parse_error'] = '';
                $t['points_cost'] = calc_points($blocks);
                $t['has_preview'] = ($pv !== null);
                $t['preview_at'] = $pv !== null ? time() : 0;
                $t['status'] = 'awaiting_confirm';
                $t['message'] = '解析完成：' . fmt_num($blocks) . ' 方块，需 ' . $t['points_cost'] . ' 积分，等待用户确认';
            } else {
                $t['status'] = 'parse_failed';
                $t['parse_error'] = $error !== '' ? $error : '解析失败';
                $t['has_preview'] = false;
                $t['preview_at'] = 0;
                $t['message'] = '解析失败';
            }
            $tasks[$i] = $t;
            $updated = true;
            return $tasks;
        });
        if ($updated) {
            if ($ok && $pv !== null) {
                preview_save($id, $pv);
            } else {
                preview_delete($id);
            }
        }
        $t = find_task($id);
        api_out(array(
            'ok' => $updated,
            'error' => $updated ? '' : '任务不存在或状态已变化',
            'status' => $t ? $t['status'] : '',
            'points_cost' => $t ? (int)$t['points_cost'] : 0,
            'has_preview' => $t ? !empty($t['has_preview']) : false,
        ));

    /* -------------------------------------------------------------- */
    case 'progress':
        $id = (int)(isset($p['id']) ? $p['id'] : 0);
        $progress = max(0, min(100, isset($p['progress']) ? (int)$p['progress'] : 0));
        $message = isset($p['message']) ? substr(trim((string)$p['message']), 0, 200) : '';
        $updated = false;
        store_update('tasks', array(), function ($tasks) use ($id, $progress, $message, &$updated) {
            $i = row_index($tasks, $id);
            if ($i < 0 || $tasks[$i]['status'] !== 'running') {
                return $tasks;
            }
            $tasks[$i]['progress'] = $progress;
            if ($message !== '') {
                $tasks[$i]['message'] = $message;
            }
            $updated = true;
            return $tasks;
        });
        api_out(array('ok' => $updated));

    /* -------------------------------------------------------------- */
    case 'result':
        $id = (int)(isset($p['id']) ? $p['id'] : 0);
        $ok = !empty($p['ok']);
        $needVerify = !empty($p['need_verify']);
        $message = isset($p['message']) ? substr(trim((string)$p['message']), 0, 300) : '';
        $log = isset($p['log']) ? (string)$p['log'] : '';
        if (strlen($log) > 12000) {
            $log = substr($log, -12000);
        }
        $snapshot = null;
        $refund = 0;
        store_update('tasks', array(), function ($tasks) use ($id, $ok, $message, $log, &$snapshot, &$refund) {
            $i = row_index($tasks, $id);
            if ($i < 0) {
                return $tasks;
            }
            $t = $tasks[$i];
            if (!in_array($t['status'], array('running', 'queued', 'parsing'), true)) {
                return $tasks;
            }
            $t['status'] = $ok ? 'success' : 'failed';
            $t['finished_at'] = time();
            $t['message'] = $message !== '' ? $message : ($ok ? '导入完成' : '导入失败');
            $t['log'] = $log;
            if ($ok) {
                $t['progress'] = 100;
            }
            if (!$ok && empty($t['refunded']) && (int)$t['points_paid'] > 0) {
                $t['refunded'] = true;
                $refund = (int)$t['points_paid'];
            }
            $tasks[$i] = $t;
            $snapshot = $t;
            return $tasks;
        });
        if (!$snapshot) {
            api_out(array('ok' => false, 'error' => '任务不存在或状态已变化'), 409);
        }
        // 释放机器人；v1.1.7 同步账号验证状态：
        //  - 导入成功 → 账号可用（verify_state=ok）
        //  - 导入返回 need_verify（网易要求先完成安全验证）→ verify_state=need_verify，后台可视化提醒 + 检查按钮
        if (!empty($snapshot['bot_id'])) {
            store_update('bots', array(), function ($bots) use ($snapshot, $ok, $needVerify, $message) {
                $i = row_index($bots, $snapshot['bot_id']);
                if ($i < 0) {
                    return $bots;
                }
                if ((int)$bots[$i]['current_task'] === (int)$snapshot['id']) {
                    $bots[$i]['current_task'] = 0;
                }
                if ($needVerify) {
                    $bots[$i]['verify_state'] = 'need_verify';
                    $bots[$i]['verify_msg'] = $message !== '' ? $message : '账号存在安全风险，请进行安全验证';
                    $bots[$i]['verify_at'] = time();
                    $bots[$i]['verify_worker'] = '';
                } elseif ($ok) {
                    $bots[$i]['verify_state'] = 'ok';
                    $bots[$i]['verify_msg'] = '';
                    $bots[$i]['verify_at'] = time();
                    $bots[$i]['verify_worker'] = '';
                }
                return $bots;
            });
        }
        // 失败退款
        if ($refund > 0) {
            user_add_points((int)$snapshot['user_id'], $refund, 'refund', '导入失败，任务 #' . $snapshot['id'] . ' 退回积分', 'task:' . $snapshot['id']);
        }
        api_out(array('ok' => true, 'status' => $snapshot['status'], 'refunded' => $refund));

    /* -------------------------------------------------------------- */
    case 'bot_check_result':
        // v1.1.7：Worker 执行 jtsbuild check 后回传机器人账号可用性检查结果
        $botId = (int)(isset($p['bot_id']) ? $p['bot_id'] : 0);
        $ok = !empty($p['ok']);
        $needVerify = !empty($p['need_verify']);
        $message = isset($p['message']) ? substr(trim((string)$p['message']), 0, 300) : '';
        $found = false;
        store_update('bots', array(), function ($bots) use ($botId, $ok, $needVerify, $message, &$found) {
            $i = row_index($bots, $botId);
            if ($i < 0) {
                return $bots;
            }
            $found = true;
            if ($ok) {
                $bots[$i]['verify_state'] = 'ok';
                $bots[$i]['verify_msg'] = '';
            } elseif ($needVerify) {
                $bots[$i]['verify_state'] = 'need_verify';
                $bots[$i]['verify_msg'] = $message !== '' ? $message : '账号存在安全风险，请进行安全验证';
            } else {
                $bots[$i]['verify_state'] = 'error';
                $bots[$i]['verify_msg'] = $message !== '' ? $message : '检查失败';
            }
            $bots[$i]['verify_at'] = time();
            $bots[$i]['verify_worker'] = '';
            return $bots;
        });
        api_out(array('ok' => $found, 'error' => $found ? '' : '机器人不存在'));

    /* -------------------------------------------------------------- */
    default:
        api_out(array('ok' => false, 'error' => '未知 action：' . $action), 400);
}
