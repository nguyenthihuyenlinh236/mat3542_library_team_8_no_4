<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/categories.php';

class CategoryController
{
    private CategoryModel $model;

    public function __construct(CategoryModel $model)
    {
        $this->model = $model;
    }

    public function index(array $query): void
    {
        $keyword = search_keyword($query);
        $pagination = pagination_params($query);
        json_response(true, 'Đã tải danh sách thể loại.', $this->model->search($keyword, $pagination));
    }

    public function destroy(int $id): void
    {
        $result = $this->model->delete($id);
        if ($result === 'missing') {
            throw new ApiException(404, 'Không tìm thấy thể loại.');
        }
        if ($result === 'has_books') {
            throw new ApiException(409, 'Thể loại đang có sách, không thể xóa.');
        }
        json_response(true, 'Đã xóa thể loại.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    // Install sanitized error handling before loading the required Auth dependency.
    api_init();
    require_once __DIR__ . '/../common/auth.php';
    require_admin();

    $method = require_method(['GET', 'POST']);
    if ($method === 'GET') {
        if (array_key_exists('id', $_GET) || array_key_exists('action', $_GET)) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        $controller = new CategoryController(new CategoryModel(db()));
        $controller->index($_GET);
    } else {
        if (($_GET['action'] ?? '') !== 'delete') {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        require_csrf();
        $input = read_json_body();
        if (array_diff(array_keys($input), ['id']) !== []) {
            throw new ApiException(400, 'Chỉ chấp nhận ID thể loại trong nội dung yêu cầu.');
        }
        $id = positive_integer($input['id'] ?? null, 'id');
        $controller = new CategoryController(new CategoryModel(db()));
        $controller->destroy($id);
    }
}
