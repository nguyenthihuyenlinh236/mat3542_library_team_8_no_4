<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/db.php';
require_once __DIR__ . '/activation_urls.php';
require_once __DIR__ . '/../../model/registration.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
api_init();
require_method(['GET']);
$browser = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html');
$origin = $browser ? activation_frontend() : null;
$result = (new RegistrationModel(db()))->activate($_GET['token'] ?? null);
if ($browser) {
    header('Location: ' . $origin . '/activate?result=' . $result, true, 303);
    exit;
}
$message = match ($result) {
    'success' => 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.',
    'expired' => 'Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.',
    default => 'Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.',
};
json_response($result === 'success', $message, compact('result'), $result === 'success' ? 200 : 422);
