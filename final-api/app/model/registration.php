<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/upload.php';
require_once __DIR__ . '/../common/mail.php';

final class RegistrationModel
{
    public function __construct(private PDO $db) {}

    private static function duplicate(): ApiException
    {
        return new ApiException(422, 'Email đã được đăng ký.', ['email' => 'Email đã được đăng ký.']);
    }

    public function checkEmail(string $email): void
    {
        $query = $this->db->prepare(
            'SELECT 1 FROM users WHERE email = ? AND (status <> 0 OR created >= NOW() - INTERVAL 1 DAY)'
        );
        $query->execute([$email]);
        if ($query->fetchColumn()) {
            throw self::duplicate();
        }
    }

    private function replaceExpired(string $email): string
    {
        $query = $this->db->prepare('SELECT id, avatar FROM users WHERE email = ? FOR UPDATE');
        $query->execute([$email]);
        $old = $query->fetch();
        if (!$old) {
            return '';
        }
        $delete = $this->db->prepare(
            'DELETE FROM users WHERE id = ? AND status = 0 AND created < NOW() - INTERVAL 1 DAY'
        );
        $delete->execute([$old['id']]);
        if ($delete->rowCount() !== 1) {
            throw self::duplicate();
        }
        return $old['avatar'];
    }

    public static function passwordAlgorithm(#[SensitiveParameter] string $password): string
    {
        if (strlen($password) <= 72) {
            return PASSWORD_DEFAULT;
        }
        // bcrypt cannot distinguish suffixes after byte 72.
        if (!defined('PASSWORD_ARGON2ID') || !in_array('argon2id', password_algos(), true)) {
            throw new ApiException(503, 'Dịch vụ đăng ký tạm thời không khả dụng.');
        }
        return PASSWORD_ARGON2ID;
    }

    public static function hashPassword(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, self::passwordAlgorithm($password));
    }

    public function create(string $email, string $name, #[SensitiveParameter] string $password,
        ?array $avatar, string $activationUrl): void
    {
        $hash = self::hashPassword($password);
        $token = bin2hex(random_bytes(32));
        $oldAvatar = '';
        $uncertain = false;

        // Pass no old basename: re-registration without a file must not inherit the old avatar.
        save_image_upload($avatar, 'avatar', null, function (?string $file) use (
            $email, $name, $hash, $token, $activationUrl, &$oldAvatar, &$uncertain
        ): void {
            $accepted = false;
            // Unique email arbitrates simultaneous inserts without locking an empty index gap.
            $this->db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->db->beginTransaction();
            try {
                $oldAvatar = $this->replaceExpired($email);
                $insert = $this->db->prepare(
                    'INSERT INTO users (email, name, password, avatar, description, type, user_code,
                        status, activation_token, token_expired, reset_requested, reset_requested_at)
                     VALUES (?, ?, ?, ?, ?, 1, NULL, 0, ?, NOW() + INTERVAL 24 HOUR, 0, NULL)'
                );
                $insert->execute([$email, $name, $hash, $file ?? '', '', $token]);
                send_mail($email, '[Quản lý thư viện] Kích hoạt tài khoản',
                    "Xin chào $name,\nBạn vừa đăng ký tài khoản bằng email này. Bấm vào liên kết sau để kích hoạt "
                    . "(hiệu lực 24 giờ; quá hạn tài khoản sẽ bị xóa):\n$activationUrl?token=$token\n"
                    . 'Nếu bạn không đăng ký, hãy bỏ qua email này.');
                $accepted = true;
                if (!$this->db->commit()) {
                    throw new RuntimeException('Registration commit failed');
                }
            } catch (Throwable $failure) {
                try {
                    if ($this->db->inTransaction()) {
                        $this->db->rollBack();
                    }
                } catch (PDOException) {
                    error_log('WEB-014 rollback unconfirmed');
                }
                if ($accepted) {
                    // Do not let the upload helper remove a possibly committed file.
                    $uncertain = true;
                    return;
                }
                if ($failure instanceof MailFailure) {
                    error_log('WEB-014 activation mail failed');
                    throw new ApiException(503, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
                }
                if ($failure instanceof PDOException && ($failure->errorInfo[1] ?? null) === 1062) {
                    throw self::duplicate();
                }
                throw $failure;
            }
        });
        if ($uncertain) {
            error_log('WEB-014 SMTP accepted, check registration and avatar before retry');
            throw new ApiException(500, 'Máy chủ đã nhận thư nhưng chưa xác minh được đăng ký. Vui lòng liên hệ quản trị viên.');
        }
        if ($oldAvatar !== '') {
            try {
                remove_uploaded_image($oldAvatar, 'avatar');
            } catch (UploadFailure) {
                error_log('WEB-014 old avatar cleanup failed');
            }
        }
    }

    public function activate(#[SensitiveParameter] mixed $token): string
    {
        if (!is_string($token) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $token)) {
            return 'invalid';
        }
        $token = strtolower($token);
        $lookup = $this->db->prepare('SELECT id FROM users WHERE activation_token = ? AND status = 0');
        $lookup->execute([$token]);
        $id = $lookup->fetchColumn();
        if (!$id) {
            return 'invalid';
        }

        $this->db->beginTransaction();
        try {
            // Resolve replacement and replay by ID before evaluating NOW() after any lock wait.
            $lock = $this->db->prepare(
                'SELECT token_expired FROM users WHERE id = ? AND activation_token = ? AND status = 0 FOR UPDATE'
            );
            $lock->execute([$id, $token]);
            $result = 'invalid';
            if ($lock->fetchColumn()) {
                $update = $this->db->prepare(
                    "UPDATE users SET status = 1, activation_token = '', token_expired = NULL
                     WHERE id = ? AND activation_token = ? AND status = 0 AND token_expired >= NOW()"
                );
                $update->execute([$id, $token]);
                $result = $update->rowCount() === 1 ? 'success' : 'expired';
            }
            $this->db->commit();
            return $result;
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $failure;
        }
    }
}
