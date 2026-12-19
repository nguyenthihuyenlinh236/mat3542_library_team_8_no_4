<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/controller/category_validation.php';
require_once __DIR__ . '/../app/controller/common.php';
require_once __DIR__ . '/../app/model/categories.php';

$dsn = getenv('WEB017_TEST_DSN');
if (!$dsn || !str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "Refusing to run: set WEB017_TEST_DSN to a disposable MySQL database with the library schema.\n");
    exit(1);
}
function check_category_create(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
$db = null;
$exitCode = 0;
try {
    $db = new PDO($dsn, getenv('WEB017_TEST_USER') ?: '', getenv('WEB017_TEST_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);
    $db->beginTransaction();
    $model = new CategoryModel($db);
    $prefix = strtoupper(bin2hex(random_bytes(4)));
    $values = ['code' => $prefix . 'A', 'name' => $prefix . ' Thể loại', 'sort_order' => '0'];
    $minimum = validate_category_fields($values);
    check_category_create($minimum['sort_order'] === 0, 'Minimum sort order was not normalized.');
    $maximum = validate_category_fields([
        'code' => ' ' . $prefix . 'AB ',
        'name' => ' ' . $prefix . str_repeat('ệ', 42) . ' ',
        'sort_order' => '999',
    ]);
    check_category_create(strlen($maximum['code']) === 10 && mb_strlen($maximum['name'], 'UTF-8') === 50
        && $maximum['sort_order'] === 999, 'Boundary fields or trimmed confirmation values differ.');

    $invalidCases = [
        [['code' => ''], 'code', 'Hãy nhập mã thể loại.'],
        [['code' => 'a1'], 'code', 'Mã chỉ gồm chữ in hoa và số.'],
        [['code' => 'A-1'], 'code', 'Mã chỉ gồm chữ in hoa và số.'],
        [['code' => str_repeat('A', 11)], 'code', 'Không nhập quá 10 ký tự.'],
        [['name' => '  '], 'name', 'Hãy nhập tên thể loại.'],
        [['name' => str_repeat('ệ', 51)], 'name', 'Không nhập quá 50 ký tự.'],
        [['sort_order' => ''], 'sort_order', 'Hãy nhập thứ tự.'],
    ];
    foreach ([-1, 1000, '1.5', '1e2', 0.5, true, []] as $invalidOrder) {
        $invalidCases[] = [['sort_order' => $invalidOrder], 'sort_order', 'Thứ tự phải là số nguyên từ 0 đến 999.'];
    }
    foreach ($invalidCases as [$change, $field, $message]) {
        try {
            validate_category_fields(array_replace($values, $change));
            throw new RuntimeException('Invalid category fields were accepted.');
        } catch (ApiException $error) {
            check_category_create($error->status === 422 && ($error->errors[$field] ?? '') === $message,
                'Validation did not preserve the specified field error.');
        }
    }
    try {
        validate_category_fields([]);
        throw new RuntimeException('Empty form was accepted.');
    } catch (ApiException $error) {
        check_category_create(array_keys($error->errors) === ['code', 'name', 'sort_order'], 'Required field errors are incomplete.');
    }

    $before = (int) $db->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    check_category_create($model->duplicateFields($minimum['code'], $minimum['name']) === ['code' => false, 'name' => false],
        'Available fields were marked duplicated.');
    check_category_create((int) $db->query('SELECT COUNT(*) FROM categories')->fetchColumn() === $before,
        'Field/uniqueness validation wrote a category.');
    $id = $model->create($minimum);
    $rows = $model->search($minimum['code'], pagination_params([]))['items'];
    check_category_create($rows === [[
        'id' => $id, 'code' => $minimum['code'], 'name' => $minimum['name'], 'sort_order' => 0, 'book_count' => 0,
    ]], 'Created category was not returned with the correct values.');
    $maxId = $model->create($maximum);
    check_category_create($model->search($maximum['code'], pagination_params([]))['items'][0]['sort_order'] === 999,
        'Maximum sort order was not stored.');
    check_category_create($model->duplicateFields($minimum['code'], $minimum['name']) === ['code' => true, 'name' => true],
        'Existing code/name conflicts were not returned.');
    check_category_create($model->duplicateFields($prefix . 'Z', mb_strtolower($minimum['name'], 'UTF-8')) === ['code' => false, 'name' => true],
        'Uniqueness must use the database collation, not PHP case comparison.');

    foreach ([
        [$minimum, 'uq_categories_code'],
        [['code' => $prefix . 'B', 'name' => $minimum['name'], 'sort_order' => 1], 'uq_categories_name'],
    ] as [$duplicate, $constraint]) {
        try {
            $model->create($duplicate);
            throw new RuntimeException('Duplicate insert escaped database uniqueness.');
        } catch (PDOException $error) {
            check_category_create((int) ($error->errorInfo[1] ?? 0) === 1062
                && str_contains($error->errorInfo[2] ?? '', $constraint), 'Unexpected database conflict.');
        }
    }
    check_category_create((int) $db->query('SELECT COUNT(*) FROM categories')->fetchColumn() === $before + 2,
        'Rejected duplicates changed the number of categories.');
    $db->rollBack();
    $exists = $db->prepare('SELECT COUNT(*) FROM categories WHERE id IN (?, ?)');
    $exists->execute([$id, $maxId]);
    check_category_create((int) $exists->fetchColumn() === 0, 'Test fixtures were not rolled back.');
    fwrite(STDOUT, "PASS: category field boundaries, normalized confirmation, side-effect-free validation, create and database uniqueness; fixtures rolled back.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . ($error instanceof PDOException ? 'Database operation failed; check the disposable schema/config.' : $error->getMessage()) . "\n");
    $exitCode = 1;
} finally {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
}
exit($exitCode);
