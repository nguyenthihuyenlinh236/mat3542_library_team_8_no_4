<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/books.php';
require_once __DIR__ . '/book_validation.php';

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

    public function categories(): void
    {
        json_response(true, 'Đã tải thể loại.', $this->model->categories());
    }

    public function show(int $id): void
    {
        json_response(true, 'Đã tải thông tin sách.', $this->model->find($id));
    }

    public function saveForm(string $action, array $input, ?array $cover): void
    {
        $id = $action === 'update' || ($action === 'validate' && array_key_exists('id', $input))
            ? positive_integer($input['id'] ?? null, 'id') : null;
        if ($id !== null) {
            $this->model->find($id);
            unset($input['id']);
        }
        $values = validate_book_fields($input, $cover);
        $category = $this->model->categoryName($values['category_id']);
        $errors = [];
        if ($category === null) {
            $errors['category_id'] = BOOK_INVALID_CATEGORY;
        }
        if ($values['isbn'] !== null && $this->model->isbnExists($values['isbn'], $id)) {
            $errors['isbn'] = BOOK_DUPLICATE_ISBN;
        }
        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
        }
        if ($action === 'validate') {
            if ($id !== null) {
                $this->model->requireQuantity($id, $values['quantity']);
            }
            json_response(true, 'Thông tin hợp lệ.', $values + ['category_name' => $category]);
        }
        try {
            if ($id === null) {
                $id = $this->model->create($values, $cover);
            } else {
                $this->model->update($id, $values, $cover);
            }
        } catch (UploadFailure) {
            throw new ApiException(500, 'Không lưu được ảnh bìa.');
        } catch (PDOException $error) {
            $constraint = $error->errorInfo[2] ?? '';
            $code = (int) ($error->errorInfo[1] ?? 0);
            if ($code === 1062 && str_contains($constraint, 'uq_books_isbn')) {
                throw new ApiException(409, 'Vui lòng kiểm tra dữ liệu.', ['isbn' => BOOK_DUPLICATE_ISBN]);
            }
            if ($code === 1452 && str_contains($constraint, 'fk_books_category')) {
                throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', ['category_id' => BOOK_INVALID_CATEGORY]);
            }
            throw $error;
        }
        if ($action === 'update') {
            json_response(true, 'Bạn đã cập nhật thành công sách.', ['id' => $id]);
        }
        json_response(true, 'Bạn đã đăng ký thành công sách.', ['id' => $id], 201);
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
        $controller = new BookController(new BookModel(db()));
        if ($_GET === ['action' => 'categories']) {
            $controller->categories();
        }
        if (count($_GET) === 1 && array_key_exists('id', $_GET)) {
            $controller->show(positive_integer($_GET['id'], 'id'));
        }
        $controller->index($_GET);
    } else {
        require_csrf();
        $action = $_GET['action'] ?? '';
        if (count($_GET) !== 1 || !in_array($action, ['delete', 'validate', 'create', 'update'], true)) {
            throw new ApiException(400, 'Thao tác không được hỗ trợ.');
        }
        if ($action === 'delete') {
            (new BookController(new BookModel(db())))->destroy(read_json_body());
        }
        if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
            throw new ApiException(415, 'Cần gửi biểu mẫu multipart/form-data.');
        }
        if (array_diff(array_keys($_FILES), ['cover'])) {
            throw new ApiException(400, 'Trường ảnh bìa không hợp lệ.');
        }
        if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 2097152) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', ['cover' => BOOK_INVALID_COVER]);
        }
        session_write_close();
        (new BookController(new BookModel(db())))->saveForm($action, $_POST, $_FILES['cover'] ?? null);
    }
}
