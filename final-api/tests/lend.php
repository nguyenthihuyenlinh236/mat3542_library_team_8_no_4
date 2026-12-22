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

// Worker mode for true overlapping 2-process concurrency testing
if (($argv[1] ?? '') === 'worker') {
    $u = (int) ($argv[2] ?? 0);
    $b = (int) ($argv[3] ?? 0);
    $plan = (string) ($argv[4] ?? '');
    $barrier = (string) ($argv[5] ?? '');
    if ($barrier !== '') {
        file_put_contents($barrier . '.ready', "1\n", FILE_APPEND | LOCK_EX);
        $deadline = microtime(true) + 5.0;
        while (!file_exists($barrier . '.go') && microtime(true) < $deadline) {
            usleep(1000);
        }
        if (!file_exists($barrier . '.go')) {
            fwrite(STDERR, "FAIL: Worker barrier .go timeout\n");
            exit(1);
        }
    }
    try {
        $res = lend_create($pdo, 9201, ['user_id' => $u, 'book_id' => $b, 'return_plan_date' => $plan, 'description' => 'worker']);
        echo 'OK:' . $res['transaction_id'] . "\n";
        exit(0);
    } catch (ApiException $e) {
        echo 'ERR:' . $e->getMessage() . "\n";
        exit(2);
    }
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM users WHERE id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM books WHERE id IN (9301, 9302, 9303, 9304, 9305, 9306, 9307)');
$pdo->exec('DELETE FROM categories WHERE id = 9201');
$pdo->exec('DELETE FROM admins WHERE id = 9201');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9201, 'admin_026', 'hash', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9201, 'TST026', 'Test Cat 026', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9301, 9201, 'Last Copy Book', 'Author', 'Pub', 2025, 'B1', 1, ''),
            (9302, 9201, 'Multi Copy Book', 'Author', 'Pub', 2025, 'B2', 3, ''),
            (9303, 9201, 'Quota Book 3', 'Author', 'Pub', 2025, 'B3', 3, ''),
            (9304, 9201, 'Quota Book 4', 'Author', 'Pub', 2025, 'B4', 3, ''),
            (9305, 9201, 'Quota Book 5', 'Author', 'Pub', 2025, 'B5', 3, ''),
            (9306, 9201, 'Quota Book 6', 'Author', 'Pub', 2025, 'B6', 3, ''),
            (9307, 9201, 'Quota Book 7', 'Author', 'Pub', 2025, 'B7', 3, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9201, 'Active Student', 2, 'SV9201', 'sv9201@example.test', 'hash', '', 1),
            (9202, 'Active Teacher', 1, 'GV9202', 'gv9202@example.test', 'hash', '', 1),
            (9203, 'Locked Student', 2, 'SV9203', 'sv9203@example.test', 'hash', '', 0)");

$today = loan_rule_today();
$minPlan = loan_add_days($today, 1);
$maxStudentPlan = loan_add_days($today, 14);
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

// 3. Date boundaries (today+1 and today+14 valid; today and today+15 invalid) & description 500/501
$snap = lend_validate($pdo, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $minPlan, 'description' => str_repeat('a', 500)]);
assert_true($snap['return_plan_date'] === $minPlan, 'today+1 must be valid');
$snapMax = lend_validate($pdo, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $maxStudentPlan, 'description' => '']);
assert_true($snapMax['return_plan_date'] === $maxStudentPlan, 'today+14 must be valid');
assert_true((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9201')->fetchColumn() === 0, 'validate must not write DB');

foreach ([$today, loan_add_days($today, 15)] as $badDate) {
    $threwDate = false;
    try {
        lend_validate($pdo, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $badDate, 'description' => '']);
    } catch (ApiException $e) {
        $threwDate = $e->status === 422 && isset($e->errors['return_plan_date']);
    }
    assert_true($threwDate, "Out-of-range date {$badDate} must be blocked");
}

$threwDesc = false;
try {
    lend_validate($pdo, ['user_id' => 9201, 'book_id' => 9301, 'return_plan_date' => $validPlan, 'description' => str_repeat('a', 501)]);
} catch (ApiException $e) {
    $threwDesc = $e->status === 422 && isset($e->errors['description']);
}
assert_true($threwDesc, 'Description > 500 chars must be blocked');

// Helper to run 2 truly overlapping concurrent PHP workers via barrier files
$runConcurrentWorkers = function (array $w1, array $w2) use ($validPlan): array {
    $php = PHP_BINARY;
    $script = __FILE__;
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $barrier = sys_get_temp_dir() . '/web026_barrier_' . bin2hex(random_bytes(4));
    @unlink($barrier . '.ready');
    @unlink($barrier . '.go');
    $spawn = function (array $w) use ($php, $script, $validPlan, $nullDev, $barrier) {
        return proc_open(
            [$php, $script, 'worker', (string) $w['user_id'], (string) $w['book_id'], $validPlan, $barrier],
            [1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']],
            $pipes
        );
    };
    $p1 = $spawn($w1);
    $p2 = $spawn($w2);
    $deadline = microtime(true) + 5.0;
    $bothReady = false;
    while (microtime(true) < $deadline) {
        if (file_exists($barrier . '.ready') && substr_count((string) file_get_contents($barrier . '.ready'), "\n") >= 2) {
            $bothReady = true;
            break;
        }
        usleep(1000);
    }
    assert_true($bothReady, 'Both concurrent workers must reach barrier before .go');
    touch($barrier . '.go');
    $c1 = proc_close($p1);
    $c2 = proc_close($p2);
    @unlink($barrier . '.ready');
    @unlink($barrier . '.go');
    return [$c1, $c2];
};

// 4. Concurrency test A: 2 independent workers race for last copy (book 9301, quantity=1)
[$c1, $c2] = $runConcurrentWorkers(['user_id' => 9201, 'book_id' => 9301], ['user_id' => 9202, 'book_id' => 9301]);
assert_true(($c1 === 0 && $c2 === 2) || ($c1 === 2 && $c2 === 0), 'Exactly one worker must win the last copy');
assert_true((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE book_id = 9301 AND return_actual_date IS NULL')->fetchColumn() === 1,
    'DB must have exactly 1 open loan for last copy');

// 5. Concurrency test B: ensure student 9201 has exactly 4/5 open loans, then 2 workers race for 2 fresh books (9306 vs 9307)
$open9201 = (int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9201 AND return_actual_date IS NULL')->fetchColumn();
$fillBooks = [9302, 9303, 9304, 9305];
for ($i = 0; $open9201 < 4 && $i < count($fillBooks); $i++) {
    lend_create($pdo, 9201, ['user_id' => 9201, 'book_id' => $fillBooks[$i], 'return_plan_date' => $validPlan, 'description' => '']);
    $open9201++;
}
[$q1, $q2] = $runConcurrentWorkers(['user_id' => 9201, 'book_id' => 9306], ['user_id' => 9201, 'book_id' => 9307]);
assert_true(($q1 === 0 && $q2 === 2) || ($q1 === 2 && $q2 === 0), 'Exactly one worker must succeed at 4/5 quota');
assert_true((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9201 AND return_actual_date IS NULL')->fetchColumn() === 5,
    'Student 9201 must not exceed quota 5');

// 6. Change after validate: validate succeeds for 9202, then user is locked before create -> create blocked & DB unchanged
$snap9202 = lend_validate($pdo, ['user_id' => 9202, 'book_id' => 9302, 'return_plan_date' => $validPlan, 'description' => '']);
assert_true($snap9202['user']['id'] == 9202, 'Validate must succeed before lock');
$before9202 = (int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9202')->fetchColumn();
$pdo->exec('UPDATE users SET status = 0 WHERE id = 9202');
$threwAfterLock = false;
try {
    lend_create($pdo, 9201, ['user_id' => 9202, 'book_id' => 9302, 'return_plan_date' => $validPlan, 'description' => '']);
} catch (ApiException $e) {
    $threwAfterLock = $e->status === 422;
}
assert_true($threwAfterLock, 'User locked after validate must be blocked on create');
assert_true($pdo->inTransaction() === false, 'Transaction must be rolled back / ended after error');
assert_true((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9202')->fetchColumn() === $before9202,
    'Failed create must not insert any transaction');

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM users WHERE id IN (9201, 9202, 9203)');
$pdo->exec('DELETE FROM books WHERE id IN (9301, 9302, 9303, 9304, 9305, 9306, 9307)');
$pdo->exec('DELETE FROM categories WHERE id = 9201');
$pdo->exec('DELETE FROM admins WHERE id = 9201');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "ALL WEB-026 LEND TESTS PASSED\n";
