<?php
declare(strict_types=1);

// CLI, read-only against a disposable seeded database. No upload or update is performed here.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/common/db.php';
require_once __DIR__ . '/../app/controller/reader_create.php';

function reader_check(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException($case);
    }
}

function reader_reject(callable $action, array $fields): void
{
    try {
        $action();
    } catch (ApiException $error) {
        reader_check($error->status === 422, 'Expected 422');
        reader_check(!array_diff($fields, array_keys($error->errors)), 'Missing field error');
        return;
    }
    throw new RuntimeException('Expected validation failure');
}

$valid = [
    'name' => str_repeat('Đ', 100),
    'type' => '1',
    'user_code' => '0123456789',
    'email' => str_repeat('a', 60) . '@' . str_repeat('b', 34) . '.test',
    'description' => str_repeat('Đ', 1000),
];
reader_reject(fn() => validate_reader_fields([], null, 'create'), [...array_keys($valid), 'password', 'avatar']);
reader_reject(fn() => validate_reader_fields($valid, null, 'create'), ['password', 'avatar']);
reader_reject(fn() => validate_reader_fields(['status' => '1'] + $valid, null, 'edit'), []);
foreach ([
    'name' => ["\xff", ' ', str_repeat('a', 101), []],
    'type' => ['0', '3', '01', 1, ['1']],
    'user_code' => ['ABC_', 'Đ123', 'A-1', '12345678901', "abc\n"],
    'email' => ['bad', 'x' . $valid['email']],
    'password' => ['12345678', 'abcdefgh', 'abc1234', 'a' . str_repeat('1', 32), "\x00"],
    'description' => [str_repeat('Đ', 1001), [], "\xff"],
] as $field => $examples) {
    foreach ($examples as $value) {
        reader_reject(fn() => validate_reader_fields([$field => $value] + $valid, null, 'edit'), [$field]);
    }
}
$available = defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true);
reader_check($available !== (($argv[1] ?? '') === '--expect-missing'), 'Unexpected Argon2id capability');
// Edit mode accepts an existing avatar, so CLI can exercise the shared validator without HTTP uploads.
foreach (['', 'a1234567', str_repeat('漢', 23) . 'AB1', str_repeat('漢', 24) . '1',
    str_repeat('漢', 31) . '2'] as $password) {
    if (!$available && strlen($password) > 72) {
        try {
            validate_reader_fields(['password' => $password] + $valid, null, 'edit');
            throw new RuntimeException('Long password accepted without Argon2id');
        } catch (ApiException $error) {
            reader_check($error->status === 503, 'Expected service error for missing Argon2id');
        }
        continue;
    }
    $dto = validate_reader_fields(['password' => $password] + $valid, ['error' => UPLOAD_ERR_NO_FILE], 'edit');
    reader_check($dto === array_replace($valid, ['type' => 1]), 'Safe DTO');
}
echo "PASS No9/10 fields, types, UTF-8, boundaries, password and avatar modes\n";

$db = db();
$reader = $db->query('SELECT id, user_code, email FROM users WHERE user_code IS NOT NULL ORDER BY id LIMIT 1')->fetch();
reader_check((bool) $reader, 'Import seed.sql first');
$model = new ReaderFormModel($db);
reader_reject(fn() => $model->checkUnique($reader), ['email', 'user_code']);
$model->checkUnique($reader, (int) $reader['id']);
reader_reject(fn() => $model->checkUnique($reader, (int) $reader['id'] + 1), ['email', 'user_code']);
echo "PASS duplicate checks and exclusion of only the authorized edit ID\n";
