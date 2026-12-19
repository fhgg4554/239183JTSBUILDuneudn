<?php
/**
 * JTS Build Web —— 导入大厅：上传建筑文件（解析后自动生成预览）
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}
$u = current_user();
$pageTitle = '导入大厅';
layout_header('导入大厅', 'lobby');
$p = price_config();
$bots = bots_all();
$on = worker_online();
$exts = allowed_exts();
$maxMb = (int)setting('max_upload_mb', 200);
$accept = array();
foreach ($exts as $e) {
    $accept[] = '.' . $e;
}
// 预填上次使用的服务器/坐标/机器人，省得重复填
$pref = array('target' => '', 'x' => '0', 'y' => '0', 'z' => '0', 'bot_id' => 0);
foreach (array_reverse(tasks_all()) as $t) {
    if ((int)$t['user_id'] === (int)$u['id']) {
        $pref = array('target' => $t['target'], 'x' => $t['x'], 'y' => $t['y'], 'z' => $t['z'], 'bot_id' => (int)$t['bot_id']);
        break;
    }
}
$post = isset($_SESSION['lobby_old']) && is_array($_SESSION['lobby_old']) ? $_SESSION['lobby_old'] : array();
unset($_SESSION['lobby_old']);
if (count($post) > 0) {
    $pref = array_merge($pref, $post);
}
?>
<div class="page-head anim-up">
  <div>
    <span class="eyebrow">导入大厅</span>
    <h1>上传建筑文件</h1>
    <p class="muted">上传后自动解析方块数、生成顶视平面图与 2.5D 预览；确认导入时才扣除积分。</p>
  </div>
  <div class="page-head-side">
    <span class="status-pill <?php echo $on ? 'on' : 'off'; ?>"><span class="live-dot<?php echo $on ? ' on' : ''; ?>"></span><?php echo $on ? '执行器在线' : '执行器离线 · 可上传排队'; ?></span>
  </div>
</div>

<div class="lobby-grid">
  <div class="card anim-up" data-reveal>
    <div class="card-head">
      <h2>建筑文件与导入设置</h2>
      <span class="muted small">支持 <?php echo h(implode(' / ', $exts)); ?>，单个文件最大 <?php echo $maxMb; ?> MB</span>
    </div>
    <?php if (!$on) { ?>
      <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">机器人执行器当前离线：仍可上传和排队，执行器上线后会自动解析并执行导入。</span></div>
    <?php } ?>
    <form method="post" action="<?php echo h(page_url('lobby')); ?>" enctype="multipart/form-data" class="form" id="upload-form" data-single-submit>
      <?php echo csrf_field(); ?>
      <input type="hidden" name="act" value="task_create">

      <div class="field">
        <span>建筑文件 <em class="req">*</em></span>
        <label class="file-drop" data-file-drop>
          <input type="file" name="file" required accept="<?php echo h(implode(',', $accept)); ?>" data-file-input>
          <span class="fd-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg></span>
          <span class="file-drop-text">
            <b data-file-name>点击选择文件，或把文件拖到这里</b>
            <small>.bdx / .schematic / .schem / .mcworld / .mcstructure / .litematic / .nbt / .zip</small>
          </span>
        </label>
        <small class="hint">.mcworld 文件名需保留区域标记，形如 <code>地图@[0,-64,0]~[133,-58,54].mcworld</code>，否则导入器无法确定裁剪范围。</small>
      </div>

      <div class="form-row">
        <label class="field">
          <span>目标服务器 <em class="req">*</em></span>
          <input type="text" name="target" required value="<?php echo h($pref['target']); ?>" placeholder="#10000000 或 @12345" autocomplete="off" maxlength="24" data-target-input>
          <small class="hint"><b>#</b> 后接 8 位数字租赁服号；<b>@</b> 后接联机大厅 <b>3～10 位数字</b>房间号（常见 5～6 位，例如 <code>@12345</code>、<code>@123456</code>；每次建房可能变化，以游戏内当前显示为准）</small>
        </label>
        <label class="field">
          <span>服务器 / 房间密码（没密码留空）</span>
          <input type="text" name="server_pass" value="" placeholder="没有密码可留空" autocomplete="off" maxlength="64">
          <small class="hint">联机大厅填房间密码，租赁服填服密码</small>
        </label>
      </div>

      <div class="form-row form-row-3">
        <label class="field">
          <span>X 坐标</span>
          <input type="text" name="x" value="<?php echo h($pref['x']); ?>" inputmode="numeric" autocomplete="off" maxlength="12">
        </label>
        <label class="field">
          <span>Y 坐标</span>
          <input type="text" name="y" value="<?php echo h($pref['y']); ?>" inputmode="numeric" autocomplete="off" maxlength="12">
        </label>
        <label class="field">
          <span>Z 坐标</span>
          <input type="text" name="z" value="<?php echo h($pref['z']); ?>" inputmode="numeric" autocomplete="off" maxlength="12">
        </label>
      </div>
      <small class="hint block">放置起点坐标（建筑的最小角），填整数，可以填负数（±30,000,000 以内）。</small>

      <div class="field">
        <span>选择机器人</span>
        <?php if (count($bots) === 0) { ?>
          <div class="flash flash-warn inline-flash"><span class="flash-ico">!</span><span class="flash-msg">还没有可用机器人。请联系管理员在「管理后台 → 机器人管理」里导入机器人凭据（Cookie / user-token / 账号密码）。</span></div>
          <input type="hidden" name="bot_id" value="0">
        <?php } else { ?>
          <div class="bot-pick">
            <?php foreach ($bots as $b) {
                $st = bot_state($b);
                $sm = bot_state_meta($st);
                $dis = ($st === 'busy' || $st === 'disabled');
                $isChecked = ((int)$pref['bot_id'] === (int)$b['id'] && !$dis) || ((int)$pref['bot_id'] === 0 && $st === 'idle');
                ?>
              <label class="bot-option<?php echo $dis ? ' disabled' : ''; ?>">
                <input type="radio" name="bot_id" value="<?php echo (int)$b['id']; ?>" <?php echo $isChecked ? 'checked' : ''; ?> <?php echo $dis ? 'disabled' : ''; ?>>
                <span class="bot-info">
                  <b><?php echo h($b['name']); ?></b>
                  <small><?php echo h(bot_method_label($b['method'])); ?><?php echo $b['remark'] !== '' ? ' · ' . h($b['remark']) : ''; ?></small>
                </span>
                <span class="badge badge-<?php echo h($sm[1]); ?>"><?php echo h($sm[0]); ?></span>
              </label>
            <?php } ?>
          </div>
          <small class="hint">显示「空闲」的机器人可以立即执行；「执行器离线」表示机器人所在电脑此刻没运行 Worker，任务会排队等待。</small>
        <?php } ?>
      </div>

      <div class="submit-row">
        <button class="btn btn-primary btn-lg btn-glow" type="submit">上传并解析方块数 <span class="arrow">→</span></button>
        <span class="muted small">解析完成后可查看建筑预览与费用明细，<b>确认导入时才扣积分</b>。</span>
      </div>
    </form>
  </div>

  <div class="side-col">
    <div class="card anim-up" style="--d:80ms" data-reveal>
      <h2>计费标准（积分）</h2>
      <ul class="price-list big">
        <li><b>≤ <?php echo fmt_num($p['t1_max']); ?> 方块</b><span><?php echo (int)$p['t1_points']; ?> 积分 / 次</span></li>
        <li><b><?php echo fmt_num($p['t1_max']); ?> ～ <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t2_points']; ?> 积分 / 次</span></li>
        <li><b>&gt; <?php echo fmt_num($p['t2_max']); ?> 方块</b><span><?php echo (int)$p['t3_base']; ?> 积分起，其后每 <?php echo fmt_num($p['step_blocks']); ?> 方块 +<?php echo (int)$p['step_points']; ?> 积分（不足按一份计）</span></li>
      </ul>
      <p class="muted small">例：8,000 方块 → <?php echo calc_points(8000); ?> 积分；12,000 方块 → <?php echo calc_points(12000); ?> 积分；25,000 方块 → <?php echo calc_points(25000); ?> 积分。</p>
      <div class="balance-line">当前积分：<b><?php echo fmt_num($u['points']); ?></b><a class="link-arrow" href="<?php echo h(page_url('redeem')); ?>">兑换激活码 →</a></div>
    </div>
    <div class="card anim-up" style="--d:140ms" data-reveal>
      <h2>服务器标识怎么写？</h2>
      <ul class="tips">
        <li><b>租赁服：</b><code>#10000000</code>（<code>#</code> 后 8 位数字）</li>
        <li><b>联机大厅：</b><code>@12345</code> 或 <code>@123456</code>（<code>@</code> 后 <b>3～10 位数字房间号</b>；房间号由网易分配，长度不固定，每次建房可能变化）</li>
        <li>房间号少于 3 位、超过 10 位或含非数字字符时，提交前会被拦截并提示。</li>
        <li>进房后机器人会自动换链、进服并开始导入，进度可在「我的导入」查看。</li>
        <li>租赁服 / 联机大厅密码没有就留空。</li>
      </ul>
    </div>
    <div class="card preview-teaser anim-up" style="--d:200ms" data-reveal>
      <h2>上传后会发生什么？</h2>
      <ol class="mini-flow">
        <li><b>解析方块数</b>：Worker 统计非空气方块、长宽高与格式</li>
        <li><b>生成建筑预览</b>：顶视平面图 + 2.5D 柱状立体图</li>
        <li><b>确认导入</b>：核对费用与目标后扣除积分并排队</li>
      </ol>
    </div>
  </div>
</div>
<?php layout_footer(); ?>
