<?php
declare(strict_types=1);

// CLI only. Use an isolated database initialized with schema.sql and seed.sql.
// WEB012_TEST_DSN must explicitly name a disposable *_web012_test database.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/controller/users.php';
require_once __DIR__ . '/../app/model/forgot.php';

function check_reader(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

function expect_reader_error(int $expected, callable $action): void
{
    try {
        $action();
    } catch (ApiException $error) {
        check_reader($error->status === $expected, "Expected HTTP $expected");
        return;
    }
    throw new RuntimeException("Missing HTTP $expected");
}

$dsn = getenv('WEB012_TEST_DSN');
if (!$dsn || !str_starts_with($dsn, 'mysql:') || getenv('SMTP_HOST')) {
    throw new RuntimeException('Use a disposable MySQL DSN with SMTP_HOST unset.');
}
$db = new PDO($dsn, getenv('WEB012_TEST_USER'), getenv('WEB012_TEST_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
check_reader(str_ends_with($db->query('SELECT DATABASE()')->fetchColumn(), '_web012_test'),
    'Refusing non-test schema');
$model = new UserModel($db);
$tag = bin2hex(random_bytes(8));
$email = "$tag@example.invalid";
$insert = $db->prepare(
    "INSERT INTO users (name, email, description, password, status) VALUES (?, ?, ?, ?, 0)"
);
$insert->execute(['Test', $email, "literal_%!$tag", password_hash($tag, PASSWORD_DEFAULT)]);
$id = (int) $db->lastInsertId();
$state = $db->prepare('SELECT status, password, reset_requested, reset_requested_at FROM users WHERE id = ?');
$read = static function () use ($state, $id) {
    $state->execute([$id]);
    return $state->fetch();
};
try {
    $page = pagination_params([]);
    $result = $model->search(['type' => 1, 'status' => 0], "literal_%!$tag", $page);
    check_reader($result['pagination']['total'] === 1, 'Combined filters');
    check_reader(array_keys($result['items'][0]) ===
        ['id', 'user_code', 'name', 'email', 'type', 'status', 'reset_requested'], 'Public fields');
    expect_reader_error(422, fn() => pagination_params(['per_page' => 11]));
    expect_reader_error(409, fn() => $model->changeStatus($id, false));
    check_reader($read()['status'] === 0, 'Cannot activate by unlock');
    $db->prepare('UPDATE users SET status=1 WHERE id=?')->execute([$id]);
    $model->changeStatus($id, true);
    check_reader($read()['status'] === 2, 'Lock');
    expect_reader_error(409, fn() => $model->changeStatus($id, true));
    $model->changeStatus($id, false);
    check_reader($read()['status'] === 1, 'Unlock');
    expect_reader_error(409, fn() => $model->reset($id));
    $old = $read();
    ForgotModel::requestReset($db, $email);
    $pending = $read();
    check_reader($pending['password'] === $old['password'] && $pending['reset_requested'] === 1
        && $pending['reset_requested_at'] !== null, 'Forgot request');
    expect_reader_error(503, fn() => $model->reset($id));
    check_reader($read() === $pending && !$db->inTransaction(), 'Mail failure rollback');
    $model->delete($id);
    check_reader(!$read(), 'Delete');
    expect_reader_error(404, fn() => $model->delete($id));
    echo "PASS: reader filters, DTO, states, forgot, reset rollback and deletion\n";
} finally {
    $db->prepare('DELETE FROM users WHERE id = ? AND email = ?')->execute([$id, $email]);
}
