<?php
/**
 * JTS Build Web —— 邮件发送（PHPMailer 6.6.0，已内嵌在 vendor/phpmailer/phpmailer）
 * 参考 email-master 示例：SMTP 账号/授权码在管理后台「系统设置 → 邮件服务」配置。
 */
if (!defined('JTS_ROOT')) {
    http_response_code(403);
    exit;
}

/** SMTP 是否已配置（主机 + 发件邮箱） */
function mail_configured()
{
    return trim((string)setting('smtp_host', '')) !== ''
        && trim((string)setting('smtp_from', setting('smtp_user', ''))) !== '';
}

/** 载入 PHPMailer 类（不依赖 composer autoload） */
function jts_mail_boot()
{
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return;
    }
    $dir = JTS_ROOT . '/vendor/phpmailer/phpmailer/src/';
    require_once $dir . 'Exception.php';
    require_once $dir . 'PHPMailer.php';
    require_once $dir . 'SMTP.php';
    require_once $dir . 'OAuthTokenProvider.php';
    require_once $dir . 'OAuth.php';
}

/**
 * 通过 SMTP 发送一封 HTML 邮件
 * @return bool 成功 true；失败 false 并在 $error 写入原因
 */
function jts_send_mail($to, $toName, $subject, $html, &$error = '')
{
    $error = '';
    if (!mail_configured()) {
        $error = '尚未配置 SMTP 邮件服务';
        return false;
    }
    $from = trim((string)setting('smtp_from', ''));
    if ($from === '') {
        $from = trim((string)setting('smtp_user', ''));
    }
    $fromName = trim((string)setting('smtp_from_name', ''));
    if ($fromName === '') {
        $fromName = (string)setting('site_name', 'JTS Build');
    }
    jts_mail_boot();
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Encoding = 'base64';
        $mail->Host = trim((string)setting('smtp_host', ''));
        $port = (int)setting('smtp_port', 465);
        $mail->Port = $port > 0 ? $port : 465;
        $user = trim((string)setting('smtp_user', ''));
        $pass = (string)setting('smtp_pass', '');
        $mail->SMTPAuth = ($user !== '');
        $mail->Username = $user;
        $mail->Password = $pass;
        $sec = strtolower(trim((string)setting('smtp_secure', 'ssl')));
        if ($sec === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->SMTPAutoTLS = false;
        } elseif ($sec === 'tls') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $timeout = (int)setting('smtp_timeout', 12);
        $mail->Timeout = $timeout > 0 ? $timeout : 12;
        $mail->SMTPDebug = 0;
        $mail->setFrom($from, $fromName);
        $mail->addAddress($to, (string)$toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $html)));
        $mail->send();
        return true;
    } catch (\Exception $e) {
        $error = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        $error = preg_replace('/\s+/', ' ', trim($error));
        if (u_len($error) > 200) {
            $error = u_sub($error, 0, 200) . '…';
        }
        return false;
    }
}

/** 邮箱验证码邮件模板（白绿配色，对齐官网风格） */
function mail_code_template($code, $ttl, $siteName)
{
    $mins = max(1, (int)ceil($ttl / 60));
    $code = htmlspecialchars((string)$code, ENT_QUOTES, 'UTF-8');
    $site = htmlspecialchars((string)$siteName, ENT_QUOTES, 'UTF-8');
    $base = htmlspecialchars(site_base(), ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#f0faf4;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0faf4;padding:28px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #d9f0e1;">'
        . '<tr><td style="background:linear-gradient(135deg,#16a34a,#22c55e);padding:22px 28px;color:#ffffff;">'
        . '<div style="font-size:20px;font-weight:800;letter-spacing:.5px;">' . $site . '</div>'
        . '<div style="font-size:12px;opacity:.9;margin-top:4px;">网易我的世界 · 建筑导入云平台</div></td></tr>'
        . '<tr><td style="padding:30px 28px 10px;color:#173a26;">'
        . '<div style="font-size:16px;font-weight:700;margin-bottom:10px;">您的邮箱验证码</div>'
        . '<div style="font-size:14px;line-height:1.8;color:#42604f;">您好！您正在注册 ' . $site . ' 账号，请将下面的验证码填入注册页面的「邮箱验证码」一栏完成验证：</div>'
        . '<div style="margin:22px 0;text-align:center;"><span style="display:inline-block;padding:14px 30px;border-radius:14px;background:#ecfdf3;border:1px dashed #34c26b;color:#0e4a2e;font-size:32px;font-weight:800;letter-spacing:10px;">' . $code . '</span></div>'
        . '<div style="font-size:13px;line-height:1.9;color:#42604f;">验证码 <b>' . $mins . ' 分钟</b>内有效，仅可使用一次。<br>请勿把验证码告诉他人；如果不是您本人操作，忽略这封邮件即可。</div>'
        . '</td></tr>'
        . '<tr><td style="padding:18px 28px 26px;"><div style="border-top:1px solid #e6f4eb;padding-top:14px;font-size:12px;color:#7c9a88;line-height:1.8;">'
        . '此邮件由系统自动发送，请勿直接回复。<br><a href="' . $base . '" style="color:#16a34a;text-decoration:none;">' . $base . '</a></div></td></tr>'
        . '</table></td></tr></table></body></html>';
}
