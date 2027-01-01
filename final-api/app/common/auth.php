<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../model/auth.php';

function start_auth_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $secure = $https || filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN);
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_path' => '/',
        'cookie_httponly' => true,
        'cookie_secure' => $secure,
        'cookie_samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Không mở được phiên.');
    }
}

function destroy_auth_session(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    unset($cookie['lifetime']);
    setcookie(session_name(), '', ['expires' => time() - 3600] + $cookie);
    session_destroy();
}

function login_account(string $role, array $row): array
{
    $account = ['role' => $role, 'id' => (int) $row['id']];
    if ($role === 'admin') {
        return $account + ['login_id' => $row['login_id']];
    }
    return $account + ['email' => $row['email'], 'name' => $row['name'], 'avatar' => $row['avatar']];
}

function begin_login(string $role, array $row): array
{
    start_auth_session();
    $account = login_account($role, $row);
    $token = bin2hex(random_bytes(32));
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Không đổi được mã phiên.');
    }
    $_SESSION = [
        $role => $account,
        'login_at' => date('Y-m-d H:i'),
        'csrf_token' => $token,
    ];
    return $account;
}

function session_data(array $account): array
{
    return [
        'role' => $account['role'],
        'id' => $account['id'],
        'name' => $account['login_id'] ?? $account['name'],
        'avatar' => $account['avatar'] ?? null,
        'login_at' => substr($_SESSION['login_at'], 0, 16),
        'csrf_token' => $_SESSION['csrf_token'],
    ];
}

function current_account(): ?array
{
    start_auth_session();
    $admin = isset($_SESSION['admin']);
    $user = isset($_SESSION['user']);
    if (!$admin && !$user) {
        return null;
    }
    $role = $admin ? 'admin' : 'user';
    $id = $_SESSION[$role]['id'] ?? null;
    if ($admin !== $user && is_int($id) && isset($_SESSION['login_at'], $_SESSION['csrf_token'])) {
        $model = new AuthModel(db());
        $row = $admin ? $model->activeAdminById($id) : $model->activeUserById($id);
        if ($row !== null) {
            $_SESSION[$role] = login_account($role, $row);
            return $_SESSION[$role];
        }
    }
    destroy_auth_session();
    throw new ApiException(401, 'Phiên đăng nhập không còn hợp lệ.');
}

function require_account(?string $role = null): array
{
    $account = current_account();
    if ($account === null) {
        throw new ApiException(401, 'Vui lòng đăng nhập.');
    }
    if ($role !== null && $account['role'] !== $role) {
        throw new ApiException(403, 'Bạn không có quyền thực hiện thao tác này.');
    }
    return $account;
}

function require_admin(): array
{
    return require_account('admin');
}

function require_user(): array
{
    return require_account('user');
}

function require_csrf(): void
{
    start_auth_session();
    $token = $_SESSION['csrf_token'] ?? '';
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($token === '' || !hash_equals($token, $header)) {
        throw new ApiException(403, 'Mã CSRF không hợp lệ.');
    }
}
