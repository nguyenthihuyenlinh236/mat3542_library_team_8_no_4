<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/model/lend.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$dsn = getenv('WEB026_TEST_DSN');
if (!is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "FAIL: WEB026_TEST_DSN is required.\n");
    exit(1);
}

$pdo = new PDO(
    $dsn,
    (string) (getenv('WEB026_TEST_USER') ?: 'root'),
    (string) (getenv('WEB026_TEST_PASS') ?: ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// Fail-fast guard: only run on dedicated disposable test DB 'web026_test'.
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'web026_test') {
    fwrite(STDERR, "FAIL: Refusing to run WEB-026 tests on database '{$dbName}'. Expected 'web026_test'.\n");
    exit(1);
}

$hasRulesTable = (bool) $pdo->query("SHOW TABLES LIKE 'loan_rules'")->fetchColumn();
if (!$hasRulesTable) {
    $schemaSql = file_get_contents(__DIR__ . '/../../database/schema.sql');
    assert_true($schemaSql !== false, 'Cannot read database/schema.sql');
    $pdo->exec($schemaSql);
}
$ruleCount = (int) $pdo->query('SELECT COUNT(*) FROM loan_rules')->fetchColumn();
if ($ruleCount === 0) {
    $seedSql = file_get_contents(__DIR__ . '/../../database/seed.sql');
    assert_true($seedSql !== false, 'Cannot read database/seed.sql');
    $pdo->exec($seedSql);
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM users WHERE id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM books WHERE id IN (9301, 9302)');
$pdo->exec('DELETE FROM categories WHERE id = 9201');
$pdo->exec('DELETE FROM admins WHERE id = 9201');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9201, 'admin_026', 'hash', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9201, 'TST026', 'Test Cat 026', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9301, 9201, 'Last Copy Book', 'Author', 'Pub', 2025, 'B1', 1, ''),
            (9302, 9201, 'Multi Copy Book', 'Author', 'Pub', 2025, 'B2', 3, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9201, 'Active Student', 2, 'SV9201', 'sv9201@example.test', 'hash', '', 1),
            (9202, 'Active Teacher', 1, 'GV9202', 'gv9202@example.test', 'hash', '', 1),
            (9203, 'Locked Student', 2, 'SV9203', 'sv9203@example.test', 'hash', '', 0)");

$today = loan_rule_today();
$validPlan = loan_add_days($today, 7);

// 1. Search active readers excludes locked user 9203
$readers = lend_search_readers($pdo, '920');
$readerIds = array_column($readers, 'id');
assert_true(in_array(9201, array_map('intval', $readerIds), true), 'Active student must appear in search');
assert_true(!in_array(9203, array_map('intval', $readerIds), true), 'Locked student must be excluded');

// 2. Inactive user blocked on validate
$threwInactive = false;
try {
    lend_validate($pdo, ['user_id' => 9203, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => '']);
} catch (ApiException $e) {
    $threwInactive = $e->status === 422;
}
assert_true($threwInactive, 'Inactive user must be blocked');

// 3. Description > 500 chars blocked
$threwDesc = false;
try {
    lend_validate($pdo, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => str_repeat('a', 501)]);
} catch (ApiException $e) {
    $threwDesc = $e->status === 422 && isset($e->errors['description']);
}
assert_true($threwDesc, 'Description > 500 chars must be blocked');

// 4. Create loan for last copy (9301) succeeds
$created = lend_create($pdo, 9201, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => 'Counter lend']);
assert_true($created['transaction_id'] > 0 && $created['borrowed_date'] === $today, 'lend_create must succeed for last copy');

// 5. Second user trying to borrow last copy (9301) must fail with out of stock
$threwStock = false;
try {
    lend_create($pdo, 9201, ['user_id' => 9202, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => '']);
} catch (ApiException $e) {
    $threwStock = $e->status === 422 && isset($e->errors['book_id']);
}
assert_true($threwStock, 'Second borrow of last copy must be blocked');

// 6. Same user trying to borrow same book (9301) again must fail
$threwDup = false;
try {
    lend_create($pdo, 9201, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => '']);
} catch (ApiException $e) {
    $threwDup = $e->status === 422;
}
assert_true($threwDup, 'Duplicate borrow must be blocked');

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM users WHERE id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM books WHERE id IN (9301, 9302)');
$pdo->exec('DELETE FROM categories WHERE id = 9201');
$pdo->exec('DELETE FROM admins WHERE id = 9201');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "ALL WEB-026 LEND TESTS PASSED\n";
