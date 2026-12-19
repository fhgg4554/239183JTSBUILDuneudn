<?php
if (!defined('JTS_ROOT')) { http_response_code(403); exit; }
$pageTitle = isset($pageTitle) ? $pageTitle : '出错了';
if (!function_exists('layout_header')) {
    require JTS_ROOT . '/lib/layout.php';
}
layout_header($pageTitle, '');
?>
<div class="card center-card">
  <h1><?php echo h($pageTitle); ?></h1>
  <p class="muted"><?php echo h(isset($message) ? $message : '你访问的页面不存在，或者没有权限访问。'); ?></p>
  <p><a class="btn btn-primary" href="<?php echo h(page_url(current_user() ? 'home' : 'login')); ?>">返回首页</a></p>
</div>
<?php layout_footer(); ?>
