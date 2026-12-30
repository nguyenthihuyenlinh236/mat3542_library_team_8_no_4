<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/../common/upload.php';

final class UserModel
{
    public function __construct(private PDO $db) {}

    public function search(array $filters, string $keyword, array $pagination): array
    {
        $conditions = [];
        $params = [];
        foreach (['type', 'status', 'reset_requested'] as $field) {
            if (isset($filters[$field])) {
                $conditions[] = "$field = ?";
                $params[] = $filters[$field];
            }
        }
        if ($keyword !== '') {
            $pattern = '%' . strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $matches = [];
            foreach (['name', 'email', 'user_code', 'description'] as $field) {
                $matches[] = "$field LIKE ? ESCAPE '!'";
                $params[] = $pattern;
            }
            $conditions[] = '(' . implode(' OR ', $matches) . ')';
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM users' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $query = $this->db->prepare(
            'SELECT id, user_code, name, email, type, status, reset_requested FROM users'
            . $where . ' ORDER BY id DESC LIMIT ? OFFSET ?'
        );
        foreach ($params as $index => $value) {
            $query->bindValue($index + 1, $value);
        }
        $query->bindValue(count($params) + 1, $pagination['per_page'], PDO::PARAM_INT);
        $query->bindValue(count($params) + 2, $pagination['offset'], PDO::PARAM_INT);
        $query->execute();
        return [
            'items' => $query->fetchAll(),
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    private function lockReader(int $id): array
    {
        $query = $this->db->prepare(
            'SELECT id, name, email, avatar, status, reset_requested FROM users WHERE id = ? FOR UPDATE'
        );
        $query->execute([$id]);
        return $query->fetch() ?: throw new ApiException(404, 'Không tìm thấy người dùng.');
    }

    public function changeStatus(int $id, bool $lock): void
    {
        $query = $this->db->prepare('UPDATE users SET status = ? WHERE id = ? AND status = ?');
        $query->execute([$lock ? 2 : 1, $id, $lock ? 1 : 2]);
        if (!$query->rowCount()) {
            $exists = $this->db->prepare('SELECT 1 FROM users WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                throw new ApiException(404, 'Không tìm thấy người dùng.');
            }
            throw new ApiException(409, 'Trạng thái tài khoản không phù hợp. Hãy tải lại danh sách.');
        }
    }

    public function delete(int $id): void
    {
        $this->db->beginTransaction();
        try {
            // The parent lock also serializes concurrent FK checks on new loans.
            $reader = $this->lockReader($id);
            $history = $this->db->prepare(
                'SELECT COUNT(*) AS loans, SUM(return_actual_date IS NULL) AS outstanding
                 FROM book_transactions WHERE user_id = ?'
            );
            $history->execute([$id]);
            $counts = $history->fetch();
            if ($counts['outstanding']) {
                throw new ApiException(409, 'Người dùng đang mượn sách, không thể xóa. Hãy khóa tài khoản.');
            }
            if ($counts['loans']) {
                throw new ApiException(409, 'Người dùng đã có lịch sử mượn, không thể xóa. Hãy khóa tài khoản.');
            }
            $this->db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1451) {
                throw new ApiException(409, 'Không thể xóa người dùng có lịch sử mượn.');
            }
            throw $error;
        }

        if ($reader['avatar'] !== '') {
            try {
                remove_uploaded_image($reader['avatar'], 'avatar');
            } catch (UploadFailure) {
                error_log('WEB-012 avatar cleanup failed after delete');
            }
        }
    }

    private static function newPassword(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        do {
            $password = '';
            for ($i = 0; $i < 10; ++$i) {
                $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password));
        return $password;
    }

    public function reset(int $id): string
    {
        $accepted = false;
        $this->db->beginTransaction();
        try {
            $reader = $this->lockReader($id);
            if ($reader['status'] !== 1 || $reader['reset_requested'] !== 1) {
                throw new ApiException(409, 'Tài khoản không hoạt động hoặc không còn yêu cầu reset.');
            }
            $password = self::newPassword();
            $update = $this->db->prepare(
                'UPDATE users SET password = ?, reset_requested = 0, reset_requested_at = NULL
                 WHERE id = ? AND status = 1 AND reset_requested = 1'
            );
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            if ($update->rowCount() !== 1) {
                throw new ApiException(409, 'Yêu cầu đã được xử lý.');
            }
            send_mail($reader['email'], '[Quản lý thư viện] Mật khẩu mới của bạn',
                "Xin chào {$reader['name']},\nTheo yêu cầu của bạn, quản trị viên đã cấp lại mật khẩu.\n"
                . "Mật khẩu mới: $password\nHãy đăng nhập và đổi mật khẩu ngay tại màn hình Hồ sơ.\n"
                . 'Nếu bạn không yêu cầu, hãy liên hệ quản trị viên.');
            $accepted = true;
            if (!$this->db->commit()) {
                throw new RuntimeException('Reset commit failed');
            }
            return $reader['email'];
        } catch (Throwable $error) {
            // A lost connection may also prevent rollback. Never mask an accepted mail.
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } catch (PDOException) {
                error_log('WEB-012 reset rollback unconfirmed');
                if (!$accepted) {
                    throw new ApiException(500, 'Chưa xác minh được trạng thái yêu cầu. Hãy kiểm tra lại.');
                }
            }
            if ($accepted) {
                error_log('WEB-012 SMTP accepted, DB commit uncertain');
                throw new ApiException(500, 'SMTP đã nhận thư nhưng chưa xác minh được cập nhật. Hãy kiểm tra trước khi thử lại.');
            }
            if ($error instanceof MailFailure) {
                error_log('WEB-012 reset mail failed');
                throw new ApiException(503, 'Không gửi được email, vui lòng thử lại.');
            }
            throw $error;
        }
    }
}
