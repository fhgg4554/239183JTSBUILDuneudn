<?php
/**
 * JTS Build Web —— JSON 文件存储层
 *
 * 所有数据放在 data/*.json，不需要数据库；写入用 flock 串行化，
 * 保证「扣积分 + 写流水」「兑换激活码」这类读改写操作不会并发超扣。
 *
 * 兼容 PHP 7.0+（虚拟主机常见环境）。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/** 数据目录 */
function data_dir()
{
    return JTS_ROOT . '/data';
}

/** 某个数据表的文件路径（表名只允许小写字母数字下划线） */
function store_file($name)
{
    $name = preg_replace('/[^a-z0-9_]/', '', strtolower($name));
    return data_dir() . '/' . $name . '.json';
}

function store_exists($name)
{
    return is_file(store_file($name));
}

/** 读一张表，不存在或损坏时返回默认值 */
function store_read($name, $default = array())
{
    $f = store_file($name);
    if (!is_file($f)) {
        return $default;
    }
    $fp = @fopen($f, 'rb');
    if (!$fp) {
        return $default;
    }
    @flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

/** 整表覆盖写（临时文件 + rename，避免写一半断电留下半截 JSON） */
function store_write($name, $data)
{
    $f = store_file($name);
    if (!is_dir(dirname($f))) {
        @mkdir(dirname($f), 0775, true);
    }
    $raw = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tmp = $f . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    if (@file_put_contents($tmp, $raw, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $f)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * 原子读改写：$fn 接收当前表数据（数组），返回修改后的数组。
 * 全程持有排它锁，适合积分、激活码、任务状态这类并发敏感操作。
 */
function store_update($name, $default, $fn)
{
    $f = store_file($name);
    if (!is_dir(dirname($f))) {
        @mkdir(dirname($f), 0775, true);
    }
    $fp = @fopen($f, 'c+b');
    if (!$fp) {
        return null;
    }
    @flock($fp, LOCK_EX);
    rewind($fp);
    $raw = stream_get_contents($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = $default;
    }
    $new = call_user_func($fn, $data);
    if (!is_array($new)) {
        $new = $data;
    }
    $out = json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, $out);
    fflush($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);
    return $new;
}

/** 数组里最大的 id + 1（空数组返回 1） */
function next_id($rows)
{
    $max = 0;
    foreach ($rows as $r) {
        if (isset($r['id']) && $r['id'] > $max) {
            $max = $r['id'];
        }
    }
    return $max + 1;
}

/** 按 id 找一行，返回索引；找不到返回 -1 */
function row_index($rows, $id)
{
    foreach ($rows as $i => $r) {
        if (isset($r['id']) && (int)$r['id'] === (int)$id) {
            return $i;
        }
    }
    return -1;
}
