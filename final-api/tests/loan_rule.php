<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/loan_rule.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$dsn = getenv('WEB025_TEST_DSN');
$isMysql = is_string($dsn) && $dsn !== '';

if ($isMysql) {
    $pdo = new PDO(
        $dsn,
        (string) (getenv('WEB025_TEST_USER') ?: 'root'),
        (string) (getenv('WEB025_TEST_PASS') ?: ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    // Fail-fast guard: never run destructive schema/seed/delete operations on a working DB.
    $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName !== 'web025_test') {
        fwrite(STDERR, "FAIL: Refusing to run WEB-025 tests on database '{$dbName}'. Expected dedicated test DB 'web025_test'.\n");
        exit(1);
    }
    // Load project schema/seed into the disposable MySQL test database if empty.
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
    // Clean up only synthetic test rows created by this script.
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9001, 9002, 9003)');
    $pdo->exec('DELETE FROM users WHERE id IN (9001, 9002, 9003)');
    $pdo->exec('DELETE FROM books WHERE id BETWEEN 9101 AND 9120');
    $pdo->exec('DELETE FROM categories WHERE id = 9001');
    $pdo->exec('DELETE FROM admins WHERE id = 9001');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9001, 'test_admin_025', 'hash', 1)");
    $pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9001, 'TST025', 'Test Cat 025', 1)");
    for ($b = 9101; $b <= 9112; $b++) {
        $pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description)
                    VALUES ({$b}, 9001, 'Book {$b}', 'Author', 'Pub', 2025, 'A1', 5, '')");
    }
    $pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
                (9001, 'Student 025', 2, 'SV9001', 'sv9001@example.test', 'hash', '', 1),
                (9002, 'Teacher 025', 1, 'GV9002', 'gv9002@example.test', 'hash', '', 1),
                (9003, 'Overdue 025', 1, 'GV9003', 'gv9003@example.test', 'hash', '', 1)");
} elseif (extension_loaded('pdo_sqlite')) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('
        CREATE TABLE loan_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_type INTEGER NOT NULL UNIQUE,
            max_books INTEGER NOT NULL,
            loan_days INTEGER NOT NULL,
            renew_days INTEGER NOT NULL,
            max_renew INTEGER NOT NULL
        );
        CREATE TABLE book_transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            book_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            borrowed_date TEXT NOT NULL,
            return_plan_date TEXT NOT NULL,
            return_actual_date TEXT NULL,
            renew_count INTEGER NOT NULL DEFAULT 0
        );
    ');
    $pdo->exec('
        INSERT INTO loan_rules (user_type, max_books, loan_days, renew_days, max_renew) VALUES
        (1, 10, 30, 7, 1),
        (2, 5, 14, 7, 1);
    ');
} else {
    fwrite(STDERR, "FAIL: Neither WEB025_TEST_DSN (MySQL) nor pdo_sqlite is available.\n");
    exit(1);
}

$today = '2026-12-22';

// 1. Invalid user_type throws ApiException
$threw = false;
try {
    loan_rule_for_user_type($pdo, 3);
} catch (ApiException $e) {
    $threw = $e->status === 422;
}
assert_true($threw, 'Invalid user_type 3 must throw ApiException(422)');

// 2. Missing rule in DB throws ApiException (restored immediately)
if ($isMysql) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
}
$pdo->exec('DELETE FROM loan_rules WHERE user_type = 1');
$threwMissing = false;
try {
    loan_rule_for_user_type($pdo, 1);
} catch (ApiException $e) {
    $threwMissing = $e->status === 422;
}
assert_true($threwMissing, 'Missing rule in DB must throw ApiException(422)');
$pdo->exec('INSERT INTO loan_rules (user_type, max_books, loan_days, renew_days, max_renew) VALUES (1, 10, 30, 7, 1)');
if ($isMysql) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

// 3. Student rule (5 books / 14 days) & boundary 4/5
$borrowOk = loan_can_borrow($pdo, 9001, 2, 9101, $today);
assert_true($borrowOk['allowed'] === true && $borrowOk['due_date'] === '2027-01-05', 'Student due_date should be +14 days');

$insertTx = function (int $bookId, int $userId, string $borrowed, string $plan, ?string $actual) use ($pdo, $isMysql): void {
    $stmt = $pdo->prepare(
        $isMysql
            ? 'INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count, lend_admin_id)
               VALUES (:b, :u, :bd, :rp, :ra, 0, 9001)'
            : 'INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count)
               VALUES (:b, :u, :bd, :rp, :ra, 0)'
    );
    $stmt->execute(['b' => $bookId, 'u' => $userId, 'bd' => $borrowed, 'rp' => $plan, 'ra' => $actual]);
};

// Returned transaction must NOT count toward quota or duplicate book
$insertTx(9101, 9001, '2026-12-01', '2026-12-15', '2026-12-14');
$afterReturn = loan_can_borrow($pdo, 9001, 2, 9101, $today);
assert_true($afterReturn['allowed'] === true && $afterReturn['open_count'] === 0 && $afterReturn['has_duplicate'] === false,
    'Returned book must not count toward quota or duplicate');

// Duplicate open book check
$insertTx(9101, 9001, '2026-12-20', '2027-01-03', null);
$dup = loan_can_borrow($pdo, 9001, 2, 9101, $today);
assert_true($dup['allowed'] === false && $dup['reason'] === 'duplicate_book', 'Duplicate open book must be blocked');

// Student 4/5 boundary: 4 open books -> allowed; 5 open books -> quota_exceeded
for ($b = 9102; $b <= 9104; $b++) {
    $insertTx($b, 9001, '2026-12-20', '2027-01-03', null);
}
$studentFour = loan_can_borrow($pdo, 9001, 2, 9105, $today);
assert_true($studentFour['allowed'] === true && $studentFour['open_count'] === 4, 'Student at 4/5 open books must be allowed');

$insertTx(9105, 9001, '2026-12-20', '2027-01-03', null);
$studentFive = loan_can_borrow($pdo, 9001, 2, 9106, $today);
assert_true($studentFive['allowed'] === false && $studentFive['reason'] === 'quota_exceeded', 'Student at 5/5 open books must hit quota_exceeded');

// 4. Dynamic DB rule update (changing student max_books to 6 allows borrowing)
$pdo->exec('UPDATE loan_rules SET max_books = 6 WHERE user_type = 2');
$afterUpdate = loan_can_borrow($pdo, 9001, 2, 9106, $today);
assert_true($afterUpdate['allowed'] === true, 'Updating loan_rules in DB must take effect immediately');
$pdo->exec('UPDATE loan_rules SET max_books = 5 WHERE user_type = 2');

// 5. Teacher rule (10 books / 30 days) & boundary 9/10
$teacherZero = loan_can_borrow($pdo, 9002, 1, 9101, $today);
assert_true($teacherZero['allowed'] === true && $teacherZero['due_date'] === '2027-01-21', 'Teacher due_date should be +30 days');

for ($b = 9101; $b <= 9109; $b++) {
    $insertTx($b, 9002, '2026-12-20', '2027-01-19', null);
}
$teacherNine = loan_can_borrow($pdo, 9002, 1, 9110, $today);
assert_true($teacherNine['allowed'] === true && $teacherNine['open_count'] === 9, 'Teacher at 9/10 open books must be allowed');

$insertTx(9110, 9002, '2026-12-20', '2027-01-19', null);
$teacherTen = loan_can_borrow($pdo, 9002, 1, 9111, $today);
assert_true($teacherTen['allowed'] === false && $teacherTen['reason'] === 'quota_exceeded', 'Teacher at 10/10 open books must hit quota_exceeded');

// 6. Overdue blocks borrowing
$insertTx(9101, 9003, '2026-12-01', '2026-12-15', null);
$overdueBorrow = loan_can_borrow($pdo, 9003, 1, 9102, $today);
assert_true($overdueBorrow['allowed'] === false && $overdueBorrow['reason'] === 'overdue_books', 'Overdue book must block new borrow');

// 7. Renew checks (+7 days once, due today allowed, already returned blocked, overdue blocked)
$renewDueToday = loan_can_renew($pdo, ['return_plan_date' => $today, 'return_actual_date' => null, 'renew_count' => 0], 2, $today);
assert_true($renewDueToday['allowed'] === true && $renewDueToday['new_return_plan_date'] === '2026-12-29', 'Renew on due date must be allowed (+7 days)');

$renewReturned = loan_can_renew($pdo, ['return_plan_date' => '2026-12-25', 'return_actual_date' => '2026-12-21', 'renew_count' => 0], 2, $today);
assert_true($renewReturned['allowed'] === false && $renewReturned['reason'] === 'already_returned', 'Returned transaction cannot be renewed');

$renewMax = loan_can_renew($pdo, ['return_plan_date' => '2026-12-25', 'return_actual_date' => null, 'renew_count' => 1], 2, $today);
assert_true($renewMax['allowed'] === false && $renewMax['reason'] === 'max_renew_reached', 'Renew count 1 must be blocked');

$renewOverdue = loan_can_renew($pdo, ['return_plan_date' => '2026-12-21', 'return_actual_date' => null, 'renew_count' => 0], 2, $today);
assert_true($renewOverdue['allowed'] === false && $renewOverdue['reason'] === 'overdue', 'Overdue transaction cannot be renewed');

// 8. Status derivation
$stBorrowed = loan_transaction_status(['return_plan_date' => $today, 'return_actual_date' => null], $today);
assert_true($stBorrowed['status'] === 'borrowed' && $stBorrowed['overdue_days'] === 0, 'Due today is still borrowed');

$stOverdue = loan_transaction_status(['return_plan_date' => '2026-12-19', 'return_actual_date' => null], $today);
assert_true($stOverdue['status'] === 'overdue' && $stOverdue['overdue_days'] === 3, 'Overdue by 3 days');

$stLate = loan_transaction_status(['return_plan_date' => '2026-12-15', 'return_actual_date' => '2026-12-20'], $today);
assert_true($stLate['status'] === 'returned_late' && $stLate['late_days'] === 5, 'Returned 5 days late');

$stOnTime = loan_transaction_status(['return_plan_date' => '2026-12-20', 'return_actual_date' => '2026-12-20'], $today);
assert_true($stOnTime['status'] === 'returned_on_time' && $stOnTime['late_days'] === 0, 'Returned on time');

if ($isMysql) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id IN (9001, 9002, 9003)');
    $pdo->exec('DELETE FROM users WHERE id IN (9001, 9002, 9003)');
    $pdo->exec('DELETE FROM books WHERE id BETWEEN 9101 AND 9120');
    $pdo->exec('DELETE FROM categories WHERE id = 9001');
    $pdo->exec('DELETE FROM admins WHERE id = 9001');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

echo "ALL WEB-025 LOAN RULE TESTS PASSED\n";
