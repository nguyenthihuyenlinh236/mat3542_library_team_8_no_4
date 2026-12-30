<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';

const CATEGORY_DUPLICATE_ERRORS = [
    'code' => 'Mã thể loại đã tồn tại.',
    'name' => 'Tên thể loại đã tồn tại.',
];

// Shared field rules for category forms; uniqueness is checked against MySQL
// by the controller, including again on the final create or update request.
function validate_category_fields(array $input): array
{
    $errors = [];
    $code = is_string($input['code'] ?? null) ? trim($input['code']) : '';
    $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
    $order = $input['sort_order'] ?? '';
    if (is_string($order)) {
        $order = trim($order);
    }

    if ($code === '') {
        $errors['code'] = 'Hãy nhập mã thể loại.';
    } elseif (!mb_check_encoding($code, 'UTF-8') || !preg_match('/\A[A-Z0-9]+\z/', $code)) {
        $errors['code'] = 'Mã chỉ gồm chữ in hoa và số.';
    } elseif (mb_strlen($code, 'UTF-8') > 10) {
        $errors['code'] = 'Không nhập quá 10 ký tự.';
    }
    if ($name === '') {
        $errors['name'] = 'Hãy nhập tên thể loại.';
    } elseif (!mb_check_encoding($name, 'UTF-8')) {
        $errors['name'] = 'Tên thể loại phải là chuỗi UTF-8 hợp lệ.';
    } elseif (mb_strlen($name, 'UTF-8') > 50) {
        $errors['name'] = 'Không nhập quá 50 ký tự.';
    }
    if ($order === '') {
        $errors['sort_order'] = 'Hãy nhập thứ tự.';
    } elseif ((!is_int($order) && (!is_string($order) || !preg_match('/\A[0-9]+\z/', $order)))
        || (int) $order < 0 || (int) $order > 999) {
        $errors['sort_order'] = 'Thứ tự phải là số nguyên từ 0 đến 999.';
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }
    return ['code' => $code, 'name' => $name, 'sort_order' => (int) $order];
}
