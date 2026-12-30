<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/profile.php';

function profile_fields(#[SensitiveParameter] array $input, array $allowed): void
{
    if (array_diff(array_keys($input), $allowed)) {
        throw new ApiException(422, 'Trường không hợp lệ.');
    }
    foreach ($input as $key => $value) {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new ApiException(422, 'Dữ liệu không hợp lệ.', [$key => 'Dữ liệu không hợp lệ.']);
        }
    }
}

function profile_name(array $input, ?array $avatar): string
{
    profile_fields($input, ['name']);
    $name = preg_replace('/^\s+|\s+$/u', '', $input['name'] ?? '');
    $errors = [];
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
    return $name;
}

function profile_passwords(#[SensitiveParameter] array $input): array
{
    profile_fields($input, ['current_password', 'new_password', 'password_confirmation']);
    $current = $input['current_password'] ?? '';
    $next = $input['new_password'] ?? '';
    $repeat = $input['password_confirmation'] ?? '';
    $errors = [];
    if ($current === '') {
        $errors['current_password'] = 'Hãy nhập mật khẩu hiện tại.';
    }
    if ($next === '') {
        $errors['new_password'] = 'Hãy nhập mật khẩu mới.';
    } elseif (mb_strlen($next) < 8 || mb_strlen($next) > 32) {
        $errors['new_password'] = 'Mật khẩu từ 8 đến 32 ký tự.';
    } elseif (!preg_match('/\p{L}/u', $next) || !preg_match('/\p{Nd}/u', $next)) {
        $errors['new_password'] = 'Mật khẩu phải có cả chữ và số.';
    }
    if ($repeat === '') {
        $errors['password_confirmation'] = 'Hãy nhập lại mật khẩu mới.';
    } elseif ($repeat !== $next) {
        $errors['password_confirmation'] = 'Mật khẩu nhập lại không khớp.';
    }
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }
    return [$current, $next];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    // The shared exception logger must never include request or PDO arguments.
    ini_set('zend.exception_ignore_args', '1');
    api_init();
    $id = require_user()['id'];
    $method = require_method(['GET', 'POST']);
    $model = new ProfileModel(db());
    if ($method === 'GET' && !$_GET) {
        json_response(true, 'Đã tải hồ sơ.', $model->read($id));
    }
    if ($method !== 'POST' || array_keys($_GET) !== ['action']) {
        throw new ApiException(400, 'Tham số không hợp lệ.');
    }
    require_csrf();
    if ($_GET['action'] === 'update') {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'multipart/form-data') {
            throw new ApiException(415, 'Cần gửi biểu mẫu multipart/form-data.');
        }
        if (array_diff(array_keys($_FILES), ['avatar'])) {
            throw new ApiException(422, 'Trường tệp không hợp lệ.');
        }
        if (!$_FILES && !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2097152) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', ['avatar' => 'Avatar không vượt quá 2MB.']);
        }
        $avatar = $_FILES['avatar'] ?? null;
        $name = profile_name($_POST, $avatar);
        try {
            $data = $model->update($id, $name, $avatar);
        } catch (UploadFailure) {
            throw new ApiException(500, 'Không lưu được avatar.');
        }
        $_SESSION['user'] = login_account('user', ['id' => $id] + $data);
        json_response(true, 'Đã cập nhật hồ sơ.', $data);
    }
    if ($_GET['action'] === 'change_password') {
        [$current, $next] = profile_passwords(read_json_body());
        try {
            $model->changePassword($id, $current, $next);
        } catch (ApiException $error) {
            if ($error->status === 503) {
                throw new ApiException(503, 'Dịch vụ đổi mật khẩu tạm thời không khả dụng.');
            }
            throw $error;
        } catch (PDOException) {
            throw new ApiException(500, 'Chưa xác minh được kết quả đổi mật khẩu.');
        }
        if (!session_regenerate_id(true)) {
            destroy_auth_session();
            throw new ApiException(401, 'Đã đổi mật khẩu. Vui lòng đăng nhập lại.');
        }
        json_response(true, 'Đã đổi mật khẩu.');
    }
    throw new ApiException(400, 'Thao tác không được hỗ trợ.');
}
