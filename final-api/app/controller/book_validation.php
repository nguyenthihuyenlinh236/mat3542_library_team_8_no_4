<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/upload.php';

const BOOK_INVALID_CATEGORY = 'Thể loại không hợp lệ.';
const BOOK_DUPLICATE_ISBN = 'ISBN đã tồn tại.';
const BOOK_INVALID_COVER = 'Ảnh bìa phải là jpg, jpeg, png và không quá 2MB.';

/** Normalize the fields shared by No6 and No7; check database state separately. */
function validate_book_fields(array $input, ?array $cover): array
{
    $fields = ['category_id', 'isbn', 'name', 'author', 'publisher', 'publish_year', 'shelf', 'quantity', 'description'];
    if (array_diff(array_keys($input), $fields)) {
        throw new ApiException(422, 'Trường sách không hợp lệ.');
    }
    $values = [];
    $errors = [];
    foreach ($fields as $field) {
        $value = $input[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            $errors[$field] = 'Dữ liệu không hợp lệ.';
        }
        $values[$field] = isset($errors[$field]) ? '' : trim($value);
    }

    $category = $values['category_id'];
    if ($category === '') {
        $errors['category_id'] ??= 'Hãy chọn thể loại.';
    } elseif (!ctype_digit($category) || (int) $category < 1 || (int) $category > 4294967295) {
        $errors['category_id'] = BOOK_INVALID_CATEGORY;
    }
    $isbn = $values['isbn'] === '' ? null : str_replace('-', '', $values['isbn']);
    if ($isbn !== null && !preg_match('/\A[0-9]{10}([0-9]{3})?\z/', $isbn)) {
        $errors['isbn'] = 'ISBN phải gồm 10 hoặc 13 chữ số.';
    }
    foreach (['name' => 250, 'author' => 250, 'publisher' => 100, 'shelf' => 20, 'description' => 2000] as $field => $limit) {
        if (mb_strlen($values[$field]) > $limit) {
            $errors[$field] = "Không nhập quá $limit ký tự.";
        }
    }
    if ($values['name'] === '') {
        $errors['name'] ??= 'Hãy nhập tên sách.';
    }
    if ($values['author'] === '') {
        $errors['author'] ??= 'Hãy nhập tác giả.';
    }
    $year = $values['publish_year'];
    if ($year !== '' && (!ctype_digit($year) || (int) $year < 1900 || (int) $year > (int) date('Y'))) {
        $errors['publish_year'] = 'Năm xuất bản không hợp lệ.';
    }
    $quantity = $values['quantity'];
    if ($quantity === '') {
        $errors['quantity'] ??= 'Hãy nhập số lượng.';
    } elseif (!ctype_digit($quantity) || (int) $quantity < 1 || (int) $quantity > 999) {
        $errors['quantity'] = 'Số lượng phải là số nguyên từ 1 đến 999.';
    }
    try {
        validate_image_upload($cover, 'cover');
    } catch (UploadFailure) {
        $errors['cover'] = BOOK_INVALID_COVER;
    }
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
    }
    return array_replace($values, [
        'category_id' => (int) $category, 'isbn' => $isbn,
        'publish_year' => $year === '' ? null : (int) $year, 'quantity' => (int) $quantity,
    ]);
}
