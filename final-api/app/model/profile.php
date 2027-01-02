<?php
declare(strict_types=1);

require_once __DIR__ . '/registration.php';

final class ProfileModel
{
    public function __construct(private PDO $db) {}

    public function read(int $id, bool $lock = false): array
    {
        $query = $this->db->prepare(
            'SELECT email, user_code, type, name, avatar FROM users WHERE id = ? AND status = 1'
            . ($lock ? ' FOR UPDATE' : '')
        );
        $query->execute([$id]);
        return $query->fetch(PDO::FETCH_ASSOC) ?: throw new ApiException(401, 'Phiên đăng nhập không còn hợp lệ.');
    }

    public function update(int $id, string $name, ?array $avatar): array
    {
        // Only the locked row can tell us which old file to retire. Passing null
        // prevents the upload helper from removing it on an uncertain commit.
        $old = '';
        $result = save_image_upload($avatar, 'avatar', null, function (?string $file) use ($id, $name, &$old) {
            $this->db->beginTransaction();
            try {
                $profile = $this->read($id, true);
                if ($file === null) {
                    $this->db->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, $id]);
                } else {
                    $old = $profile['avatar'];
                    $this->db->prepare('UPDATE users SET name = ?, avatar = ? WHERE id = ?')
                        ->execute([$name, $file, $id]);
                    $profile['avatar'] = $file;
                }
                $profile['name'] = $name;
            } catch (Throwable $failure) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $failure;
            }
            try {
                return $this->db->commit() ? $profile : null;
            } catch (PDOException) {
                return null;
            }
        });
        if ($result === null) {
            throw new ApiException(500, 'Chưa xác minh được kết quả lưu. Hãy tải lại hồ sơ.');
        }
        if ($old !== '') {
            // Legacy rows may share a basename. New uploads always get unique names.
            try {
                $refs = $this->db->prepare('SELECT 1 FROM users WHERE avatar = ? LIMIT 1');
                $refs->execute([$old]);
                if (!$refs->fetchColumn()) {
                    remove_uploaded_image($old, 'avatar');
                }
            } catch (PDOException | UploadFailure) {
                error_log('WEB-015 old avatar cleanup pending');
            }
        }
        return $result;
    }

    public function changePassword(int $id, #[SensitiveParameter] string $current,
        #[SensitiveParameter] string $next): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT password FROM users WHERE id = ? AND status = 1 FOR UPDATE');
            $query->execute([$id]);
            $hash = $query->fetchColumn();
            if ($hash === false) {
                throw new ApiException(401, 'Phiên đăng nhập không còn hợp lệ.');
            }
            if ((strlen($current) > 72 && password_get_info($hash)['algo'] === PASSWORD_BCRYPT)
                || !password_verify($current, $hash)) {
                throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', [
                    'current_password' => 'Mật khẩu hiện tại không đúng.',
                ]);
            }
            if ($current === $next) {
                throw new ApiException(422, 'Vui lòng kiểm tra dữ liệu.', [
                    'new_password' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
                ]);
            }
            $this->db->prepare('UPDATE users SET password = ? WHERE id = ?')
                ->execute([RegistrationModel::hashPassword($next), $id]);
            if (!$this->db->commit()) {
                throw new ApiException(500, 'Chưa xác minh được kết quả đổi mật khẩu.');
            }
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $failure;
        }
    }
}
