<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class MailFailure extends RuntimeException
{
}

/**
 * Gửi một thư văn bản UTF-8. Chỉ trả về sau khi SMTP chấp nhận thư.
 * @throws MailFailure Chỉ chứa mã lỗi cố định, không chứa dữ liệu thư.
 */
function send_mail(
    #[SensitiveParameter] string $recipient,
    #[SensitiveParameter] string $subject,
    #[SensitiveParameter] string $body
): void {
    if (!extension_loaded('mbstring') || !extension_loaded('openssl')) {
        throw new MailFailure('mail_unavailable');
    }

    if (preg_match('/[\x00-\x1f\x7f]/', $recipient . $subject)
        || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || trim($subject) === '' || trim($body) === ''
        || !mb_check_encoding([$subject, $body], 'UTF-8')) {
        throw new MailFailure('mail_invalid_message');
    }

    $host = (string) getenv('SMTP_HOST');
    $port = (string) getenv('SMTP_PORT');
    $mode = getenv('SMTP_ENCRYPTION');
    $username = (string) getenv('SMTP_USERNAME');
    $password = (string) getenv('SMTP_PASSWORD');
    $from = (string) getenv('SMTP_FROM');
    $timeout = (string) getenv('SMTP_TIMEOUT');

    if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        || !preg_match('/^[1-9][0-9]{0,4}$/D', $port) || (int) $port > 65535
        || !in_array($mode, ['starttls', 'smtps'], true)
        || trim($username) === '' || trim($password) === ''
        || preg_match('/[\x00-\x1f\x7f]/', $username . $password . $from)
        || !filter_var($from, FILTER_VALIDATE_EMAIL)
        || !preg_match('/^([1-9]|[1-5][0-9]|60)$/D', $timeout)) {
        throw new MailFailure('mail_invalid_config');
    }

    $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (!is_readable($autoload)) {
        throw new MailFailure('mail_unavailable');
    }

    try {
        require_once $autoload;
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->SMTPDebug = 0;
        $mail->Host = $host;
        $mail->Port = (int) $port;
        $mail->SMTPSecure = $mode === 'starttls'
            ? PHPMailer::ENCRYPTION_STARTTLS
            : PHPMailer::ENCRYPTION_SMTPS;
        $mail->SMTPOptions = [
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false],
        ];
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = (int) $timeout;
        $mail->getSMTPInstance()->Timelimit = (int) $timeout;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->setFrom($from);
        $mail->addAddress($recipient);
        $mail->Subject = $subject;
        $mail->Body = $body;
        if ($mail->send()) {
            return;
        }
    } catch (Throwable) {
        // Không chuyển tiếp exception, ErrorInfo hay phản hồi SMTP cho caller.
    }
    throw new MailFailure('mail_transport_failed');
}
