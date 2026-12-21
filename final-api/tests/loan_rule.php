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

if (getenv('WEB025_TEST_DSN')) {
    $pdo = new PDO(
        (string) getenv('WEB025_TEST_DSN'),
        (string) (getenv('WEB025_TEST_USER') ?: 'root'),
        (string) (getenv('WEB025_TEST_PASS') ?: ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} elseif (extension_loaded('pdo_sqlite')) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} else {
    fwrite(STDERR, "SKIP: Neither WEB025_TEST_DSN nor pdo_sqlite is available.\n");
    exit(0);
}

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

$today = '2026-12-22';

// 1. Invalid user_type throws ApiException
$threw = false;
try {
    loan_rule_for_user_type($pdo, 3);
} catch (ApiException $e) {
    $threw = $e->status === 422;
}
assert_true($threw, 'Invalid user_type 3 must throw ApiException(422)');

// 2. Missing rule in DB throws ApiException
$pdo->exec('DELETE FROM loan_rules WHERE user_type = 1');
$threwMissing = false;
try {
    loan_rule_for_user_type($pdo, 1);
} catch (ApiException $e) {
    $threwMissing = $e->status === 422;
}
assert_true($threwMissing, 'Missing rule in DB must throw ApiException(422)');
$pdo->exec('INSERT INTO loan_rules (user_type, max_books, loan_days, renew_days, max_renew) VALUES (1, 10, 30, 7, 1)');

// 3. Student rule (5 books / 14 days) & due date
$borrowOk = loan_can_borrow($pdo, 10, 2, 101, $today);
assert_true($borrowOk['allowed'] === true, 'Student with 0 loans should be allowed');
assert_true($borrowOk['due_date'] === '2027-01-05', 'Student due_date should be +14 days');

// 4. Duplicate book check
$pdo->exec("INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count)
            VALUES (101, 10, '2026-12-20', '2027-01-03', NULL, 0)");
$dup = loan_can_borrow($pdo, 10, 2, 101, $today);
assert_true($dup['allowed'] === false && $dup['reason'] === 'duplicate_book', 'Duplicate open book must be blocked');

// 5. Quota boundary (5 open books for student)
for ($b = 102; $b <= 105; $b++) {
    $pdo->exec("INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count)
                VALUES ({$b}, 10, '2026-12-20', '2027-01-03', NULL, 0)");
}
$quota = loan_can_borrow($pdo, 10, 2, 106, $today);
assert_true($quota['allowed'] === false && $quota['reason'] === 'quota_exceeded', 'Student at 5 open books must hit quota_exceeded');

// 6. Dynamic DB rule update (changing student max_books to 6 allows borrowing)
$pdo->exec('UPDATE loan_rules SET max_books = 6 WHERE user_type = 2');
$afterUpdate = loan_can_borrow($pdo, 10, 2, 106, $today);
assert_true($afterUpdate['allowed'] === true, 'Updating loan_rules in DB must take effect immediately');
$pdo->exec('UPDATE loan_rules SET max_books = 5 WHERE user_type = 2');

// 7. Overdue blocks borrowing
$pdo->exec("INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count)
            VALUES (201, 11, '2026-12-01', '2026-12-15', NULL, 0)");
$overdueBorrow = loan_can_borrow($pdo, 11, 1, 202, $today);
assert_true($overdueBorrow['allowed'] === false && $overdueBorrow['reason'] === 'overdue_books', 'Overdue book must block new borrow');

// 8. Renew checks (+7 days once)
$renewOk = loan_can_renew($pdo, ['return_plan_date' => '2026-12-25', 'return_actual_date' => null, 'renew_count' => 0], 2, $today);
assert_true($renewOk['allowed'] === true && $renewOk['new_return_plan_date'] === '2027-01-01', 'Renew should add 7 days');

$renewMax = loan_can_renew($pdo, ['return_plan_date' => '2026-12-25', 'return_actual_date' => null, 'renew_count' => 1], 2, $today);
assert_true($renewMax['allowed'] === false && $renewMax['reason'] === 'max_renew_reached', 'Renew count 1 must be blocked');

$renewOverdue = loan_can_renew($pdo, ['return_plan_date' => '2026-12-21', 'return_actual_date' => null, 'renew_count' => 0], 2, $today);
assert_true($renewOverdue['allowed'] === false && $renewOverdue['reason'] === 'overdue', 'Overdue transaction cannot be renewed');

// 9. Status derivation
$stBorrowed = loan_transaction_status(['return_plan_date' => '2026-12-22', 'return_actual_date' => null], $today);
assert_true($stBorrowed['status'] === 'borrowed' && $stBorrowed['overdue_days'] === 0, 'Due today is still borrowed');

$stOverdue = loan_transaction_status(['return_plan_date' => '2026-12-19', 'return_actual_date' => null], $today);
assert_true($stOverdue['status'] === 'overdue' && $stOverdue['overdue_days'] === 3, 'Overdue by 3 days');

$stLate = loan_transaction_status(['return_plan_date' => '2026-12-15', 'return_actual_date' => '2026-12-20'], $today);
assert_true($stLate['status'] === 'returned_late' && $stLate['late_days'] === 5, 'Returned 5 days late');

$stOnTime = loan_transaction_status(['return_plan_date' => '2026-12-20', 'return_actual_date' => '2026-12-20'], $today);
assert_true($stOnTime['status'] === 'returned_on_time' && $stOnTime['late_days'] === 0, 'Returned on time');

echo "ALL WEB-025 LOAN RULE TESTS PASSED\n";
