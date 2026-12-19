<?php
/**
 * JTS Build Web —— 错误页（404 / 403 / 通用错误）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$pageTitle = isset($pageTitle) ? $pageTitle : '出错了';
$msg = isset($message) && $message !== '' ? $message : '你访问的页面不存在，或者没有权限访问。';
layout_header($pageTitle, '');
?>
<div class="card center-card anim-up">
  <div class="empty">
    <div class="empty-ico big">!</div>
    <h1><?php echo h($pageTitle); ?></h1>
    <p class="muted"><?php echo h($msg); ?></p>
    <p class="empty-actions">
      <a class="btn btn-primary" href="<?php echo h(page_url(current_user() ? 'home' : 'landing')); ?>">返回首页</a>
      <?php if (!current_user()) { ?><a class="btn btn-ghost" href="<?php echo h(page_url('login')); ?>">去登录</a><?php } ?>
    </p>
  </div>
</div>
<?php layout_footer(); ?>
