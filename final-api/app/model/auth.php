<?php
declare(strict_types=1);

final class AuthModel
{
    public function __construct(private PDO $db) {}

    private function find(string $sql, string|int $value): ?array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$value]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function userByEmail(string $email): ?array
    {
        // Kể cả user bị khóa cũng chiếm định danh này trước admin.
        return $this->find(
            'SELECT id, email, password, name, avatar, status FROM users WHERE email = ?', $email
        );
    }

    public function activeAdmin(string $login): ?array
    {
        return $this->find(
            'SELECT id, login_id, password FROM admins WHERE login_id = ? AND actived_flag = 1', $login
        );
    }

    public function activeUserById(int $id): ?array
    {
        return $this->find('SELECT id, email, name, avatar FROM users WHERE id = ? AND status = 1', $id);
    }

    public function activeAdminById(int $id): ?array
    {
        return $this->find('SELECT id, login_id FROM admins WHERE id = ? AND actived_flag = 1', $id);
    }

    public function recordLogin(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$id]);
    }
}
