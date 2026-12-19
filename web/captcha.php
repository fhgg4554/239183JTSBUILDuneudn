<?php
/**
 * JTS Build Web —— 图形验证码输出（Gregwar/Captcha）
 * 用法：<img src="captcha.php?scope=register&r=随机数" alt="图形验证码">
 * 验证码只存服务端 Session，5 分钟有效；scope 支持 register / login。
 */
define('JTS_ROOT', __DIR__);
if (!defined('JTS_BASE_PATH')) {
    define('JTS_BASE_PATH', '');
}
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/captcha_lib.php';

jts_session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$scope = isset($_GET['scope']) ? (string)$_GET['scope'] : 'register';
if (!in_array($scope, array('register', 'login'), true)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'invalid scope';
    exit;
}

if (!jts_captcha_available()) {
    // 缺少 GD / FreeType 时返回一个占位 SVG，避免页面破图
    http_response_code(503);
    header('Content-Type: image/svg+xml; charset=utf-8');
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="150" height="48" viewBox="0 0 150 48">'
        . '<rect width="150" height="48" rx="10" fill="#f0faf4" stroke="#d9f0e1"/>'
        . '<text x="75" y="29" text-anchor="middle" font-size="12" fill="#7c9a88" font-family="sans-serif">验证码不可用(GD)</text></svg>';
    exit;
}

try {
    $builder = jts_captcha_make($scope);
    $jpeg = $builder->get(86);
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($jpeg));
    echo $jpeg;
} catch (\Exception $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'captcha unavailable';
}
