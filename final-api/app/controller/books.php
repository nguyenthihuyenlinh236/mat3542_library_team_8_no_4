<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/books.php';

final class BookController
{
    public function __construct(private BookModel $model) {}

    public function index(array $query): void
    {
        if (array_diff(array_keys($query), ['category_id', 'q', 'availability', 'page', 'per_page'])) {
            throw new ApiException(400, 'Tham số không được hỗ trợ.');
        }
        $category = $query['category_id'] ?? '';
        $categoryId = $category === '' ? null : positive_integer($category, 'category_id');
        $availability = $query['availability'] ?? [];
        if (!is_array($availability) || !array_is_list($availability)) {
            throw new ApiException(422, 'Tình trạng sách không hợp lệ.', ['availability' => 'Chọn còn sách hoặc hết sách.']);
        }
        foreach ($availability as $value) {
            if (!in_array($value, ['available', 'unavailable'], true)) {
                throw new ApiException(422, 'Tình trạng sách không hợp lệ.', ['availability' => 'Chọn còn sách hoặc hết sách.']);
            }
        }
        $data = $this->model->search($categoryId, search_keyword($query),
            array_values(array_unique($availability)), pagination_params($query));
        json_response(true, 'Đã tải danh sách sách.', $data);
    }

    public function destroy(array $input): void
    {
        if (array_diff(array_keys($input), ['id'])) {
            throw new ApiException(400, 'Chỉ chấp nhận ID sách trong nội dung yêu cầu.');
        }
        $this->model->delete(positive_integer($input['id'] ?? null, 'id'));
        json_response(true, 'Đã xóa sách.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_once __DIR__ . '/../common/auth.php';
    require_admin();

    $method = require_method(['GET', 'POST']);
    if ($method === 'GET') {
        (new BookController(new BookModel(db())))->index($_GET);
    } else {
        require_csrf();
        if ($_GET !== ['action' => 'delete']) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        (new BookController(new BookModel(db())))->destroy(read_json_body());
    }
}
