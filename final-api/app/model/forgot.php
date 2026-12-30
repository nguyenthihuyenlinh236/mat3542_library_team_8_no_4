<?php
declare(strict_types=1);

final class ForgotModel
{
    public static function requestReset(PDO $db, string $email): void
    {
        $statement = $db->prepare(
            'UPDATE users SET reset_requested = 1, reset_requested_at = NOW()
             WHERE email = :email AND status = 1'
        );
        $statement->execute(['email' => $email]);
    }
}
