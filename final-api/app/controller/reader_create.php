<?php
declare(strict_types=1);

require_once __DIR__ . '/reader_validation.php';
require_once __DIR__ . '/../model/reader_create.php';

/** Dispatch only after POST, require_admin() and require_csrf(). */
function handle_reader_create(PDO $db, string $action): never
{
    if (!in_array($action, ['validate', 'create'], true)) {
        throw new ApiException(400, 'Thao tác không được hỗ trợ.');
    }
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
        throw new ApiException(415, 'Cần gửi biểu mẫu multipart/form-data.');
    }
    if (array_diff(array_keys($_FILES), ['avatar'])) {
        throw new ApiException(422, 'Trường tệp không hợp lệ.');
    }
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2097152) {
        throw new ApiException(422, 'Avatar không vượt quá 2MB.', ['avatar' => 'Avatar không vượt quá 2MB.']);
    }
    $avatar = $_FILES['avatar'] ?? null;
    $values = validate_reader_fields($_POST, $avatar, 'create');
    $model = new ReaderFormModel($db);
    $model->checkUnique($values);
    if ($action === 'validate') {
        json_response(true, 'Thông tin hợp lệ.', $values);
    }
    try {
        $id = $model->create($values, $_POST['password'], $avatar);
    } catch (UploadFailure) {
        throw new ApiException(500, 'Không lưu được avatar.');
    }
    json_response(true, 'Bạn đã đăng ký thành công người dùng.', ['id' => $id], 201);
}
