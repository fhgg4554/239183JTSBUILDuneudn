<?php
/**
 * JTS Build Web —— 提交工单
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$pageTitle = '提交工单';
layout_header('提交工单', 'tickets');
$cats = array('导入问题', '积分充值', '机器人故障', '功能建议', '其他');
// 从任务详情「提交工单反馈」进入时预填任务编号
$taskId = (int)get_val('task_id', '0');
$preTask = $taskId > 0 ? find_task_on($taskId, 'user') : null;
if ($preTask && (int)$preTask['user_id'] !== (int)$u['id']) {
    $preTask = null;
}
$preTitle = $preTask ? ('导入任务 #' . (int)$preTask['id'] . ' 问题反馈') : '';
$preContent = $preTask ? ('任务编号：#' . (int)$preTask['id'] . "\n文件名：" . $preTask['orig_name'] . "\n问题描述：\n") : '';
?>
<div class="card narrow-card anim-up" data-reveal>
  <div class="card-head">
    <h2>提交工单</h2>
    <a class="more" href="<?php echo h(page_url('tickets')); ?>">← 返回工单列表</a>
  </div>
  <form method="post" action="<?php echo h(page_url('ticket_new')); ?>" class="form" data-single-submit>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="act" value="ticket_create">
    <label class="field">
      <span>标题</span>
      <input type="text" name="title" required minlength="2" maxlength="60" value="<?php echo h($preTitle); ?>" placeholder="一句话描述问题，例如：租赁服导入一直排队">
    </label>
    <div class="form-row">
      <label class="field">
        <span>分类</span>
        <select name="category">
          <?php foreach ($cats as $c) { ?><option value="<?php echo h($c); ?>"<?php echo ($preTask && $c === '导入问题') ? ' selected' : ''; ?>><?php echo h($c); ?></option><?php } ?>
        </select>
      </label>
      <label class="field">
        <span>优先级</span>
        <select name="priority">
          <option value="普通">普通</option>
          <option value="紧急">紧急</option>
        </select>
      </label>
    </div>
    <label class="field">
      <span>问题详情</span>
      <textarea name="content" rows="7" required minlength="5" maxlength="4000" placeholder="请描述：导入任务编号、目标服务器（#服号 / @房间号）、出现的报错、已尝试的操作等"><?php echo h($preContent); ?></textarea>
    </label>
    <button class="btn btn-primary btn-lg btn-glow" type="submit">提交工单 <span class="arrow">→</span></button>
  </form>
</div>
<?php layout_footer(); ?>
