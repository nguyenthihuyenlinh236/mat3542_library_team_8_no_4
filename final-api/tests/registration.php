<?php
declare(strict_types=1);

// CLI only. Use a separate schema ending in _web014_test with the official schema and seed.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/controller/user/register.php';

function registration_check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function registration_reject(callable $operation, int $status, string $field = ''): void
{
    try {
        $operation();
    } catch (ApiException $error) {
        registration_check($error->status === $status && (!$field || isset($error->errors[$field])),
            "Unexpected error for $field");
        return;
    }
    throw new RuntimeException("Expected rejection for $field");
}

$tag = bin2hex(random_bytes(8));
$email = "$tag@example.invalid";
$password = 'A1' . bin2hex(random_bytes(12));
$form = ['email' => $email, 'name' => 'Bạn đọc', 'password' => $password, 'password_confirmation' => $password];
foreach ([
    'email' => ['', 'invalid', str_repeat('a', 60) . '@' . str_repeat('b', 35) . '.test'],
    'name' => [' ', str_repeat('Đ', 101), "\xff", []],
    'password' => ['', 'abc1234', 'abcdefgh', '12345678', str_repeat('a', 32) . '1'],
    'password_confirmation' => ['', 'different'],
] as $field => $values) {
    foreach ($values as $value) {
        registration_reject(fn() => registration_fields([$field => $value] + $form, null), 422, $field);
    }
}
registration_reject(fn() => registration_fields(['status' => 1] + $form, null), 422);
foreach ([8, 32] as $length) {
    $valid = str_repeat('a', $length - 1) . '1';
    registration_fields([
        'password' => $valid, 'password_confirmation' => $valid, 'name' => str_repeat('Đ', 100),
        'email' => str_repeat('a', 60) . '@' . str_repeat('b', 34) . '.test',
    ], null);
}
echo "PASS registration fields and boundaries\n";

if (!str_ends_with((string) getenv('DB_NAME'), '_web014_test') || getenv('SMTP_HOST') !== false) {
    throw new RuntimeException('Use an isolated *_web014_test database and unset SMTP_HOST.');
}
$db = db();
registration_check($db->query('SELECT DATABASE()')->fetchColumn() === getenv('DB_NAME'), 'Wrong database');
$model = new RegistrationModel($db);
$token = bin2hex(random_bytes(32));
$insert = $db->prepare(
    "INSERT INTO users (email, name, password, description, activation_token, token_expired)
     VALUES (?, 'Test', ?, '', ?, NOW())"
);
$db->exec('SET timestamp = UNIX_TIMESTAMP()');
$insert->execute([$email, password_hash($password, PASSWORD_DEFAULT), $token]);
$id = (int) $db->lastInsertId();
try {
    $state = $db->prepare('SELECT * FROM users WHERE id = ?');
    $read = static function () use ($state, $id) {
        $state->execute([$id]);
        return $state->fetch();
    };
    $change = $db->prepare('UPDATE users SET status = ?, created = NOW() - INTERVAL 2 DAY WHERE id = ?');
    registration_reject(fn() => $model->checkEmail($email), 422, 'email');
    foreach ([1, 2] as $status) {
        $change->execute([$status, $id]);
        registration_reject(fn() => $model->checkEmail($email), 422, 'email');
        registration_check($model->activate($token) === 'invalid', 'Protected account');
    }
    $change->execute([0, $id]);
    $db->prepare('UPDATE users SET token_expired = NOW() - INTERVAL 1 SECOND WHERE id = ?')->execute([$id]);
    $before = $read();
    $model->checkEmail($email);
    registration_check($model->activate($token) === 'expired', 'Expired token');
    registration_reject(fn() => $model->create($email, 'Test', $password, null, 'https://example.invalid/activate.php'), 503);
    registration_check($before === $read(), 'Failed replacement must preserve the entire row');
    $long = str_repeat('ệ', 28) . 'A1';
    registration_fields(['password' => $long, 'password_confirmation' => $long] + $form, null);
    registration_reject(fn() => $model->create($email, 'Test', $long, null, 'https://example.invalid/activate.php'), 503);
    registration_check($before === $read(), 'Unicode replacement must roll back when mail fails');
    foreach ([null, [], '', str_repeat('f', 63), str_repeat('a', 65), str_repeat('z', 64), bin2hex(random_bytes(32))] as $bad) {
        registration_check($model->activate($bad) === 'invalid', 'Malformed or unknown token');
    }
    $db->prepare('UPDATE users SET token_expired = NOW() WHERE id = ?')->execute([$id]);
    registration_check($model->activate($token) === 'success', 'Exact expiry boundary');
    registration_check($model->activate($token) === 'invalid', 'Already consumed');
    $after = $read();
    registration_check($after['status'] === 1 && $after['activation_token'] === ''
        && $after['token_expired'] === null && password_verify($password, $after['password']), 'Activation invariants');
    echo "PASS duplicates, rollback, expiry boundary, activation and replay\n";
} finally {
    $db->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$id, $email]);
    $db->exec('SET timestamp = 0');
}
