<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/auth.php';
require_once __DIR__ . '/../../model/registration.php';

function registration_fields(#[SensitiveParameter] array $input, ?array $avatar): array
{
    $fields = ['email', 'password', 'password_confirmation', 'name'];
    if (array_diff(array_keys($input), $fields)) {
        throw new ApiException(422, 'Trường đăng ký không hợp lệ.');
    }
    foreach ($fields as $field) {
        $value = $input[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new ApiException(422, 'Dữ liệu không hợp lệ.', [$field => 'Dữ liệu không hợp lệ.']);
        }
    }
    $email = trim($input['email'] ?? '');
    $name = trim($input['name'] ?? '');
    $password = $input['password'] ?? '';
    $repeat = $input['password_confirmation'] ?? '';
    $errors = [];
    if ($email === '') {
        $errors['email'] = 'Hãy nhập email.';
    } elseif (mb_strlen($email) > 100) {
        $errors['email'] = 'Không nhập quá 100 ký tự.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không đúng định dạng.';
    }
    if ($password === '') {
        $errors['password'] = 'Hãy nhập mật khẩu.';
    } elseif (mb_strlen($password) < 8 || mb_strlen($password) > 32) {
        $errors['password'] = 'Mật khẩu từ 8 đến 32 ký tự.';
    } elseif (!preg_match('/\p{L}/u', $password) || !preg_match('/\p{Nd}/u', $password)) {
        $errors['password'] = 'Mật khẩu phải có cả chữ và số.';
    }
    if ($repeat === '') {
        $errors['password_confirmation'] = 'Hãy nhập lại mật khẩu.';
    } elseif ($repeat !== $password) {
        $errors['password_confirmation'] = 'Mật khẩu nhập lại không khớp.';
    }
    if ($name === '') {
        $errors['name'] = 'Hãy nhập họ và tên.';
    } elseif (mb_strlen($name) > 100) {
        $errors['name'] = 'Không nhập quá 100 ký tự.';
    }
    try {
        validate_image_upload($avatar, 'avatar');
    } catch (UploadFailure $failure) {
        $errors['avatar'] = $failure->getMessage() === 'upload_too_large'
            ? 'Avatar không vượt quá 2MB.' : 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.';
    }
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }
    return [$email, $name, $password];
}

function activation_url(): string
{
    $base = rtrim((string) getenv('PUBLIC_API_BASE_URL'), '/');
    $parts = parse_url($base);
    $local = in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true);
    if (!filter_var($base, FILTER_VALIDATE_URL) || array_intersect(['query', 'fragment', 'user', 'pass'], array_keys($parts ?: []))
        || !in_array($parts['scheme'] ?? '', $local ? ['http', 'https'] : ['https'], true)) {
        throw new ApiException(503, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
    }
    return $base . '/user/activate.php';
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_method(['POST']);
    $account = current_account();
    if (($account['role'] ?? '') === 'user') {
        throw new ApiException(403, 'Bạn đã đăng nhập.');
    }
    if ($account) {
        require_csrf();
    }
    session_write_close();
    $action = $_GET['action'] ?? '';
    if (!in_array($action, ['validate', 'create'], true) || array_diff(array_keys($_FILES), ['avatar'])) {
        throw new ApiException(400, 'Yêu cầu không hợp lệ.');
    }
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
        throw new ApiException(415, 'Cần gửi biểu mẫu multipart/form-data.');
    }
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2097152) {
        throw new ApiException(422, 'Avatar không vượt quá 2MB.', ['avatar' => 'Avatar không vượt quá 2MB.']);
    }
    $avatar = $_FILES['avatar'] ?? null;
    [$email, $name, $password] = registration_fields($_POST, $avatar);
    $model = new RegistrationModel(db());
    $model->checkEmail($email);
    if ($action === 'validate') {
        json_response(true, 'Thông tin hợp lệ.', compact('email', 'name'));
    }
    try {
        $model->create($email, $name, $password, $avatar, activation_url());
    } catch (UploadFailure) {
        throw new ApiException(500, 'Không lưu được ảnh đại diện.');
    }
    json_response(true, 'Đăng ký thành công.', compact('email'), 201);
}
