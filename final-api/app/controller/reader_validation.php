<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/upload.php';
require_once __DIR__ . '/../model/registration.php';

/** No9/10: the controller chooses the mode. Return only public, normalized values. */
function validate_reader_fields(#[SensitiveParameter] array $input, ?array $avatar, string $mode): array
{
    if (!in_array($mode, ['create', 'edit'], true)) {
        throw new InvalidArgumentException('Invalid reader mode');
    }
    $fields = ['name', 'type', 'user_code', 'email', 'password', 'description'];
    if (array_diff(array_keys($input), $fields)) {
        throw new ApiException(422, 'Trường người dùng không hợp lệ.');
    }
    $errors = [];
    foreach ($fields as $field) {
        $value = array_key_exists($field, $input) ? $input[$field] : '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            $errors[$field] = 'Dữ liệu không hợp lệ.';
        }
    }
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }

    $name = trim($input['name'] ?? '');
    $type = $input['type'] ?? '';
    $code = $input['user_code'] ?? '';
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $description = trim($input['description'] ?? '');

    if ($name === '') {
        $errors['name'] = 'Hãy nhập họ và tên.';
    } elseif (mb_strlen($name) > 100) {
        $errors['name'] = 'Không nhập quá 100 ký tự.';
    }
    if (!in_array($type, ['1', '2'], true)) {
        $errors['type'] = 'Hãy chọn phân loại.';
    }
    if ($code === '') {
        $errors['user_code'] = 'Hãy nhập ID.';
    } elseif (!preg_match('/\A[A-Za-z0-9]{1,10}\z/', $code)) {
        $errors['user_code'] = 'Chỉ nhập không quá 10 ký tự chữ hoặc số tiếng Anh.';
    }
    if ($email === '') {
        $errors['email'] = 'Hãy nhập email.';
    } elseif (mb_strlen($email) > 100) {
        $errors['email'] = 'Không nhập quá 100 ký tự.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không đúng định dạng.';
    }
    if ($password === '') {
        if ($mode === 'create') {
            $errors['password'] = 'Hãy nhập mật khẩu ban đầu.';
        }
    } elseif (mb_strlen($password) < 8 || mb_strlen($password) > 32) {
        $errors['password'] = 'Mật khẩu từ 8 đến 32 ký tự.';
    } elseif (!preg_match('/\p{L}/u', $password) || !preg_match('/\p{Nd}/u', $password)) {
        $errors['password'] = 'Mật khẩu phải có cả chữ và số.';
    }
    if ($description === '') {
        $errors['description'] = 'Hãy nhập mô tả chi tiết.';
    } elseif (mb_strlen($description) > 1000) {
        $errors['description'] = 'Không nhập quá 1000 ký tự.';
    }
    try {
        validate_image_upload($avatar, 'avatar', $mode === 'create');
    } catch (UploadFailure $failure) {
        $errors['avatar'] = match ($failure->getMessage()) {
            'upload_required' => 'Hãy chọn avatar.',
            'upload_too_large' => 'Avatar không vượt quá 2MB.',
            default => 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.',
        };
    }
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }
    if ($password !== '') {
        RegistrationModel::passwordAlgorithm($password);
    }
    return ['name' => $name, 'type' => (int) $type, 'user_code' => $code,
        'email' => $email, 'description' => $description];
}
