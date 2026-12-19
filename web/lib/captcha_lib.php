<?php
/**
 * JTS Build Web —— 人机验证（Gregwar/Captcha v1.2.1，已内嵌在 vendor/gregwar/captcha）
 *
 * 用法：
 *   <img src="captcha.php?scope=register&r=..." data-captcha>
 *   提交时 jts_captcha_check('register', $_POST['captcha'])
 *
 * 验证码只存服务端 Session（小写），5 分钟有效、校验一次即作废。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/** 老版本 PHP 缺少 mbstring 时的最小兜底（验证码库只用到 mb_strlen / mb_substr） */
function jts_captcha_polyfill()
{
    if (!function_exists('mb_strlen')) {
        function mb_strlen($str, $encoding = 'UTF-8')
        {
            return (int)preg_match_all('/./us', (string)$str);
        }
    }
    if (!function_exists('mb_substr')) {
        function mb_substr($str, $start, $length = null, $encoding = 'UTF-8')
        {
            preg_match_all('/./us', (string)$str, $m);
            $all = $m[0];
            if ($length === null) {
                $length = count($all);
            }
            return implode('', array_slice($all, (int)$start, (int)$length));
        }
    }
}

/** 载入 Gregwar/Captcha 类（不依赖 composer autoload） */
function jts_captcha_boot()
{
    if (class_exists('Gregwar\\Captcha\\CaptchaBuilder')) {
        return;
    }
    jts_captcha_polyfill();
    $dir = JTS_ROOT . '/vendor/gregwar/captcha/';
    require_once $dir . 'PhraseBuilderInterface.php';
    require_once $dir . 'CaptchaBuilderInterface.php';
    require_once $dir . 'PhraseBuilder.php';
    require_once $dir . 'ImageFileHandler.php';
    require_once $dir . 'CaptchaBuilder.php';
}

/** GD 是否可用（Gregwar/Captcha 依赖 GD + FreeType） */
function jts_captcha_available()
{
    return function_exists('imagecreatetruecolor') && function_exists('imagettftext');
}

/** 当前是否需要人机验证（开关打开且 GD 可用；GD 不可用时上层会拒绝提交并提示） */
function jts_captcha_required()
{
    return (int)setting('captcha_enabled', 1) === 1;
}

/** 测试某字体文件能否被 GD/FreeType 正常打开 */
function jts_captcha_font_ok($file)
{
    if (!is_string($file) || $file === '' || !is_file($file)) {
        return false;
    }
    $box = @imagettfbbox(12, 0, $file, 'AB');
    return is_array($box);
}

/**
 * 取一个可用的 TTF 字体路径。
 * Windows 下 GD/FreeType 无法打开包含中文等非 ASCII 字符的路径（如 C://Users//张三//...），
 * 此时把字体按需复制到纯 ASCII 的缓存目录（可用 JTS_CAPTCHA_FONT_DIR 预先指定）。
 */
function jts_captcha_font_file()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $name = 'captcha' . mt_rand(0, 5) . '.ttf';
    $src = JTS_ROOT . '/vendor/gregwar/captcha/Font/' . $name;
    if (jts_captcha_font_ok($src)) {
        return $cached = $src;
    }
    $dirs = array();
    if (defined('JTS_CAPTCHA_FONT_DIR') && JTS_CAPTCHA_FONT_DIR !== '') {
        $dirs[] = rtrim(str_replace('\\', '/', JTS_CAPTCHA_FONT_DIR), '/');
    }
    if (DIRECTORY_SEPARATOR === '\\') {
        $dirs[] = 'C:/Users/Public/jts-build-captcha-fonts';
        $dirs[] = 'C:/ProgramData/jts-build-captcha-fonts';
    }
    $dirs[] = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/jts-build-captcha-fonts';
    foreach ($dirs as $d) {
        if ($d === '' || preg_match('/[^\x20-\x7E]/', $d)) {
            continue; // 目录本身含非 ASCII 字符时无济于事
        }
        if (!is_dir($d) && !@mkdir($d, 0700, true)) {
            continue;
        }
        $dst = $d . '/' . $name;
        if (!is_file($dst) || @filesize($dst) !== @filesize($src)) {
            @copy($src, $dst);
        }
        if (is_file($dst) && jts_captcha_font_ok($dst)) {
            return $cached = $dst;
        }
    }
    return $cached = $src;
}

/**
 * 生成验证码并写入 Session，返回 CaptchaBuilder 实例
 * @param string $scope register / login
 * @return \Gregwar\Captcha\CaptchaBuilder
 */
function jts_captcha_make($scope)
{
    jts_captcha_boot();
    $pb = new \Gregwar\Captcha\PhraseBuilder(5, 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789');
    $builder = new \Gregwar\Captcha\CaptchaBuilder(null, $pb);
    $builder->setBackgroundColor(244, 252, 247);
    $builder->setTextColor(14, 74, 46);
    $builder->setLineColor(34, 160, 90);
    $builder->setMaxBehindLines(4);
    $builder->setMaxFrontLines(6);
    $builder->setMaxAngle(10);
    $builder->setMaxOffset(4);
    $builder->build(150, 48, jts_captcha_font_file());
    if (!isset($_SESSION['captcha']) || !is_array($_SESSION['captcha'])) {
        $_SESSION['captcha'] = array();
    }
    $_SESSION['captcha'][$scope] = array(
        'code' => strtolower($builder->getPhrase()),
        'at' => time(),
    );
    return $builder;
}

/**
 * 校验验证码（无论对错都作废，防止暴力尝试；5 分钟有效）
 */
function jts_captcha_check($scope, $input)
{
    $v = strtolower(trim((string)$input));
    if ($v === '' || empty($_SESSION['captcha'][$scope]) || !is_array($_SESSION['captcha'][$scope])) {
        return false;
    }
    $rec = $_SESSION['captcha'][$scope];
    unset($_SESSION['captcha'][$scope]);
    if (time() - (int)$rec['at'] > 300) {
        return false;
    }
    return hash_equals((string)$rec['code'], $v);
}

/** 校验失败时的统一提示文案 */
function jts_captcha_error($input)
{
    $input = trim((string)$input);
    if ($input === '') {
        return '请输入图形验证码';
    }
    return '图形验证码错误或已过期，请点击图片换一张后重新输入';
}
