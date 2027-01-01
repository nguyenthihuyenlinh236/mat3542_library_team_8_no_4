<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/reader_create.php';
require_once __DIR__ . '/../model/users.php';

final class UserController
{
    public function __construct(private UserModel $model) {}

    public function index(array $query): void
    {
        $choices = ['type' => ['1', '2'], 'status' => ['0', '1', '2'], 'reset_requested' => ['0', '1']];
        if (array_diff(array_keys($query), ['type', 'status', 'reset_requested', 'q', 'page', 'per_page'])) {
            throw new ApiException(400, 'Tham số không được hỗ trợ.');
        }
        $filters = [];
        foreach ($choices as $key => $allowed) {
            if (!isset($query[$key]) || $query[$key] === '') {
                continue;
            }
            if (!in_array($query[$key], $allowed, true)) {
                throw new ApiException(422, 'Bộ lọc không hợp lệ.', [$key => 'Giá trị không hợp lệ.']);
            }
            $filters[$key] = (int) $query[$key];
        }
        $data = $this->model->search($filters, search_keyword($query), pagination_params($query));
        json_response(true, 'Đã tải danh sách người dùng.', $data);
    }

    public function update(int $id, string $action): void
    {
        if ($action === 'delete') {
            $this->model->delete($id);
            json_response(true, 'Đã xóa tài khoản.');
        } elseif ($action === 'reset') {
            $email = $this->model->reset($id);
            json_response(true, "Đã gửi mật khẩu mới tới $email.");
        } else {
            $this->model->changeStatus($id, $action === 'lock');
            json_response(true, $action === 'lock' ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_admin();
    $method = require_method(['GET', 'POST']);
    $controller = new UserController(new UserModel(db()));
    if ($method === 'GET') {
        $controller->index($_GET);
    } else {
        require_csrf();
        $action = $_GET['action'] ?? '';
        if (in_array($action, ['validate', 'create'], true)) {
            handle_reader_create(db(), $action);
        }
        if (!in_array($action, ['lock', 'unlock', 'delete', 'reset'], true)) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        $input = read_json_body();
        if (array_keys($input) !== ['id']) {
            throw new ApiException(422, 'Chỉ gửi ID người dùng.');
        }
        $controller->update(positive_integer($input['id'], 'id'), $action);
    }
}
