<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/auth.php';
require_once __DIR__ . '/../../model/forgot.php';

api_init();
require_method(['POST']);
$body = read_json_body();

// Count even invalid emails while holding the PHP session lock.
start_auth_session();
$now = time();
$attempts = array_filter(
    $_SESSION['forgot_attempts'] ?? [],
    static fn(int $time): bool => $time > $now - 600
);
if (count($attempts) >= 5) {
    throw new ApiException(429, 'Vui lòng thử lại sau.');
}
$attempts[] = $now;
$_SESSION['forgot_attempts'] = array_values($attempts);
session_write_close();

$email = array_key_exists('email', $body) ? $body['email'] : '';
if (is_string($email)) {
    $email = trim($email, " \t\r\n");
}
if ($email === '') {
    throw new ApiException(422, 'Hãy nhập email.', ['email' => 'Hãy nhập email.']);
}
if (!is_string($email) || !mb_check_encoding($email, 'UTF-8')
    || mb_strlen($email, 'UTF-8') > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $message = 'Email không đúng định dạng.';
    throw new ApiException(422, $message, ['email' => $message]);
}

ForgotModel::requestReset(db(), $email);
json_response(true, 'Đã ghi nhận yêu cầu. Nếu email đã đăng ký, mật khẩu mới sẽ được gửi tới email sau khi quản trị viên xác nhận.');
