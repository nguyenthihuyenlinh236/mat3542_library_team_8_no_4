<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/upload.php';

final class ReaderFormModel
{
    public function __construct(private PDO $db) {}

    /** Only pass an excluded ID obtained from the authorized edit target. */
    public function checkUnique(array $values, ?int $excludeId = null): void
    {
        $errors = [];
        foreach (['user_code' => 'ID đã tồn tại.', 'email' => 'Email đã được đăng ký.'] as $key => $message) {
            $sql = "SELECT 1 FROM users WHERE $key = ?";
            $params = [$values[$key]];
            if ($excludeId !== null) {
                $sql .= ' AND id <> ?';
                $params[] = $excludeId;
            }
            $query = $this->db->prepare($sql);
            $query->execute($params);
            if ($query->fetchColumn()) {
                $errors[$key] = $message;
            }
        }
        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', $errors);
        }
    }

    public function create(array $values, #[SensitiveParameter] string $password, array $avatar): int
    {
        // bcrypt only covers 72 bytes. Never truncate valid multibyte passwords.
        if (strlen($password) > 72 && !defined('PASSWORD_ARGON2ID')) {
            throw new ApiException(503, 'Máy chủ chưa hỗ trợ mật khẩu dài. Vui lòng liên hệ quản trị viên.');
        }
        $hash = password_hash($password, strlen($password) > 72 ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
        $id = save_image_upload($avatar, 'avatar', null, function (string $file) use ($values, $hash): ?int {
            $this->db->beginTransaction();
            try {
                $insert = $this->db->prepare(
                    "INSERT INTO users (name, type, user_code, email, password, description, avatar,
                        status, activation_token, token_expired, reset_requested, reset_requested_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, '', NULL, 0, NULL)"
                );
                $insert->execute([$values['name'], $values['type'], $values['user_code'],
                    $values['email'], $hash, $values['description'], $file]);
                $id = (int) $this->db->lastInsertId();
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                // Only expose fixed messages, never driver text or bound data.
                if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
                    $code = str_contains($error->errorInfo[2] ?? '', 'uq_users_user_code');
                    $errors = $code ? ['user_code' => 'ID đã tồn tại.'] : ['email' => 'Email đã được đăng ký.'];
                    throw new ApiException(409, 'Vui lòng kiểm tra dữ liệu.', $errors);
                }
                throw new ApiException(500, 'Không lưu được người dùng.');
            }

            try {
                return $this->db->commit() ? $id : null;
            } catch (PDOException) {
                // A lost commit acknowledgement does not prove rollback. Keep the image.
                return null;
            }
        }, true);
        if ($id === null) {
            error_log('WEB-013 commit unconfirmed, reconcile user and avatar');
            throw new ApiException(500, 'Chưa xác minh được kết quả lưu. Hãy kiểm tra trước khi thử lại.');
        }
        return $id;
    }
}
