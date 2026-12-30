<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/categories.php';
require_once __DIR__ . '/category_validation.php';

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

    private function requireCategory(int $id): array
    {
        return $this->model->find($id) ?? throw new ApiException(404, 'Không tìm thấy thể loại.');
    }

    public function show(int $id): void
    {
        json_response(true, 'Đã tải thể loại.', $this->requireCategory($id));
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

    private function validated(array $input, ?int $id = null): array
    {
        if ($id !== null) {
            $this->requireCategory($id);
        }
        $values = validate_category_fields($input);
        $duplicates = $this->model->duplicateFields($values['code'], $values['name'], $id);
        $errors = [];
        foreach ($duplicates as $field => $taken) {
            if ($taken) {
                $errors[$field] = CATEGORY_DUPLICATE_ERRORS[$field];
            }
        }
        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
        }
        return $values;
    }

    public function validate(array $input): void
    {
        $id = array_key_exists('id', $input) ? positive_integer($input['id'], 'id') : null;
        json_response(true, 'Thông tin hợp lệ.', $this->validated($input, $id));
    }

    public function create(array $input): void
    {
        $values = $this->validated($input);
        $id = $this->save($values);
        json_response(true, 'Bạn đã đăng ký thành công thể loại.', ['id' => $id] + $values, 201);
    }

    public function update(array $input): void
    {
        $id = positive_integer($input['id'] ?? null, 'id');
        $values = $this->validated($input, $id);
        $this->save($values, $id);
        json_response(true, 'Bạn đã cập nhật thành công thể loại.', ['id' => $id] + $values);
    }

    private function save(array $values, ?int $id = null): int
    {
        try {
            if ($id === null) {
                return $this->model->create($values);
            }
            if (!$this->model->update($id, $values)) {
                throw new ApiException(404, 'Không tìm thấy thể loại.');
            }
            return $id;
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            foreach (CATEGORY_DUPLICATE_ERRORS as $field => $message) {
                if (str_contains($exception->errorInfo[2] ?? '', 'uq_categories_' . $field)) {
                    throw new ApiException(409, 'Vui lòng kiểm tra dữ liệu.', [$field => $message]);
                }
            }
            throw $exception;
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    // Install sanitized error handling before loading the required Auth dependency.
    api_init();
    require_once __DIR__ . '/../common/auth.php';
    require_admin();

    $method = require_method(['GET', 'POST']);
    if ($method === 'GET') {
        if (array_key_exists('action', $_GET)) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        $controller = new CategoryController(new CategoryModel(db()));
        if (array_key_exists('id', $_GET)) {
            $controller->show(positive_integer($_GET['id'], 'id'));
        }
        $controller->index($_GET);
    } else {
        $action = $_GET['action'] ?? '';
        if (!in_array($action, ['delete', 'validate', 'create', 'update'], true)) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        require_csrf();
        $input = read_json_body();
        $controller = new CategoryController(new CategoryModel(db()));
        switch ($action) {
            case 'validate':
                $controller->validate($input);
                break;
            case 'create':
                $controller->create($input);
                break;
            case 'update':
                $controller->update($input);
                break;
            case 'delete':
                if (array_diff(array_keys($input), ['id']) !== []) {
                    throw new ApiException(400, 'Chỉ chấp nhận ID thể loại trong nội dung yêu cầu.');
                }
                $controller->destroy(positive_integer($input['id'] ?? null, 'id'));
                break;
        }
    }
}
