<?php
/**
 * JTS Build Web —— PHP 内置服务器安全路由（router.php）
 *
 * 用途：本机用 `php -S 127.0.0.1:8080 -t web router.php` 运行时，内置服务器不会读取 .htaccess，
 * 这里统一拦截 data/ 数据、lib/ 与 vendor/ 库文件、views、隐藏文件及配置文档，其余交给内置服务器正常处理
 * （PHP 照常执行、静态资源照常返回）。Apache 虚拟主机由 data/.htaccess 与 JTS_ROOT 判断保护；
 * Nginx 请自行 deny /data/、/lib/、/vendor/、/views/ 与 /JTSBuildAdmin/(lib|views)/。
 */
$path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
$path = rawurldecode((string)$path);
if ($path === '') {
    $path = '/';
}
$blocked = false;
if (preg_match('#/(data|lib|vendor|views|docs|deploy)(/|$)#i', $path)) {
    $blocked = true;
} elseif (preg_match('#/JTSBuildAdmin/(lib|views)(/|$)#i', $path)) {
    $blocked = true;
} elseif (preg_match('#/\.(ht|git|env)#i', $path) || preg_match('#/\.[^/]+/#', $path)) {
    $blocked = true;
} elseif (preg_match('#\.(md|json|log|bak|ini|sh|ya?ml|lock|sql|txt)$#i', $path) && !preg_match('#^/robots\.txt$#i', $path)) {
    $blocked = true;
}
if ($blocked) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Forbidden';
    return true;
}
return false;
