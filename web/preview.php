<?php
/**
 * JTS Build Web —— 建筑预览 JSON 接口（登录用户 / 管理员）
 * GET preview.php?id=任务ID  →  {ok:true, id, preview:{w,l,h,s,y0,y1,p,c,y,t}}
 * 预览数据由 Worker 在解析阶段通过 jtsbuild count -json -preview 96 生成并随 parse_result 回传。
 */
define('JTS_ROOT', __DIR__);
if (!defined('JTS_BASE_PATH')) {
    $envBase = getenv('JTS_BASE_PATH');
    if ($envBase !== false && $envBase !== '') {
        define('JTS_BASE_PATH', '/' . trim((string)$envBase, '/'));
    } else {
        $sn = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '/preview.php';
        $d = rtrim(dirname($sn), '/');
        define('JTS_BASE_PATH', ($d === '.' || $d === '\\') ? '' : $d);
    }
}
require __DIR__ . '/lib/core.php';

jts_session_start();

$u = current_user();
if (!$u) {
    json_out(array('ok' => false, 'error' => '请先登录'), 401);
}
$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$t = find_task($id);
$visible = is_admin() ? task_visible_on($t, 'admin') : task_visible_on($t, 'user');
if (!$t || ((int)$t['user_id'] !== (int)$u['id'] && !is_admin()) || !$visible) {
    json_out(array('ok' => false, 'error' => '任务不存在'), 404);
}
$d = preview_load($id);
if (!$d) {
    json_out(array('ok' => false, 'error' => '该任务暂无建筑预览'), 404);
}
json_out(array(
    'ok' => true,
    'id' => $id,
    'blocks' => (int)$t['blocks'],
    'status' => (string)$t['status'],
    'preview' => $d,
));
