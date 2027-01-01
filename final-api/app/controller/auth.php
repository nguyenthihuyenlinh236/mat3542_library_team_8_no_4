<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';

final class AuthController
{
    private function validateLogin(array $input): array
    {
        $login = is_string($input['login'] ?? null) ? trim($input['login']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $errors = [];
        if (mb_strlen($login) < 4) {
            $errors['login'] = $login === '' ? 'Hãy nhập login id' : 'Hãy nhập login id tối thiểu 4 ký tự';
        }
        if (mb_strlen($password) < 6) {
            $errors['password'] = $password === '' ? 'Hãy nhập password' : 'Hãy nhập mật khẩu tối thiểu 6 ký tự';
        }
        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
        }
        return [$login, $password];
    }

    public function login(array $input): void
    {
        [$login, $password] = $this->validateLogin($input);
        $model = new AuthModel(db());
        $row = $model->userByEmail($login);
        $role = 'user';
        if ($row === null) {
            $role = 'admin';
            $row = $model->activeAdmin($login);
        }
        if (!$row || !password_verify($password, $row['password'])) {
            throw new ApiException(401, 'Tài khoản hoặc mật khẩu không đúng.');
        }
        if ($role === 'user') {
            if ((int) $row['status'] === 0) {
                throw new ApiException(403, 'Tài khoản chưa được kích hoạt. Vui lòng kiểm tra email.');
            }
            if ((int) $row['status'] !== 1) {
                throw new ApiException(403, 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.');
            }
            $model->recordLogin((int) $row['id']);
        }
        $account = begin_login($role, $row);
        json_response(true, 'Đăng nhập thành công.', session_data($account));
    }

    public function session(): void
    {
        $account = current_account();
        json_response(true, 'Thông tin phiên.', $account ? session_data($account) : ['role' => 'guest']);
    }

    public function logout(): void
    {
        require_account();
        require_csrf();
        destroy_auth_session();
        json_response(true, 'Đã đăng xuất.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    api_init();
    $controller = new AuthController();
    $action = $_GET['action'] ?? '';
    if ($action === 'session') {
        require_method(['GET']);
        $controller->session();
    } elseif ($action === 'login') {
        require_method(['POST']);
        $controller->login(read_json_body());
    } elseif ($action === 'logout') {
        require_method(['POST']);
        $controller->logout();
    } else {
        throw new ApiException(400, 'Thao tác không hợp lệ.');
    }
}
