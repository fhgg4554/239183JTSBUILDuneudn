<?php
/**
 * JTS Build Web —— 内置服务器安全路由（router.php）
 *
 * 用途：用 `php -S 0.0.0.0:8080 -t web web/router.php` 在本机直接跑平台时，
 * PHP 内置服务器不会读取 .htaccess，/data/*.json（含用户、机器人凭据）会被
 * 当静态文件直接下载。本路由只做一件事：拦截 /data/ 与隐藏文件，其余交给
 * 内置服务器照常处理（PHP 文件照常执行、静态资源照常返回）。
 *
 * 虚拟主机（Apache）下有 data/.htaccess 保护；Nginx 请自行 deny /data/。
 */
$p = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
$p = rawurldecode((string)$p);
if (preg_match('#/data(/|$)#i', $p) || preg_match('#/\.(ht|git|env)#i', $p)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    return true;
}
return false;
