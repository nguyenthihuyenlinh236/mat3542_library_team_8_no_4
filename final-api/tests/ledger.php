<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/model/ledger.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$dsn = getenv('WEB027_TEST_DSN');
if (!is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "FAIL: WEB027_TEST_DSN is required.\n");
    exit(1);
}

$pdo = new PDO(
    $dsn,
    (string) (getenv('WEB027_TEST_USER') ?: 'root'),
    (string) (getenv('WEB027_TEST_PASS') ?: ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'web027_test') {
    fwrite(STDERR, "FAIL: Expected 'web027_test', got '{$dbName}'.\n");
    exit(1);
}

// Worker mode for true overlapping 2-process concurrency testing
if (($argv[1] ?? '') === 'worker') {
    $op = (string) ($argv[2] ?? '');
    $txId = (int) ($argv[3] ?? 0);
    $barrier = (string) ($argv[4] ?? '');
    if ($barrier !== '') {
        file_put_contents($barrier . '.ready', "1\n", FILE_APPEND | LOCK_EX);
        $deadline = microtime(true) + 5.0;
        while (!file_exists($barrier . '.go') && microtime(true) < $deadline) {
            usleep(1000);
        }
        if (!file_exists($barrier . '.go')) {
            exit(1);
        }
    }
    try {
        if ($op === 'return') {
            ledger_return($pdo, 9501, $txId);
        } else {
            ledger_renew($pdo, $txId);
        }
        exit(0);
    } catch (ApiException $e) {
        exit(2);
    }
}

if (!(bool) $pdo->query("SHOW TABLES LIKE 'loan_rules'")->fetchColumn()) {
    $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
}
if ((int) $pdo->query('SELECT COUNT(*) FROM loan_rules')->fetchColumn() === 0) {
    $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/seed.sql'));
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id = 9501');
$pdo->exec('DELETE FROM users WHERE id = 9501');
$pdo->exec('DELETE FROM books WHERE id = 9501');
$pdo->exec('DELETE FROM categories WHERE id = 9501');
$pdo->exec('DELETE FROM admins WHERE id = 9501');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9501, 'admin_027', 'hash', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9501, 'TST027', 'Test Cat 027', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9501, 9501, 'Ledger Book 027', 'Author', 'Pub', 2025, 'L1', 10, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9501, 'Ledger Student 027', 2, 'SV9501', 'sv9501@example.test', 'hash', '', 1)");

$today = loan_rule_today();
$ins = function (int $daysOffset, ?string $actual = null, int $renew = 0) use ($pdo, $today): int {
    $borrowed = loan_add_days($today, -30);
    $plan = loan_add_days($today, $daysOffset);
    $stmt = $pdo->prepare(
        'INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count, lend_admin_id, description)
         VALUES (9501, 9501, :bd, :rp, :ra, :rc, 9501, "")'
    );
    $stmt->execute(['bd' => $borrowed, 'rp' => $plan, 'ra' => $actual, 'rc' => $renew]);
    return (int) $pdo->lastInsertId();
};

// Boundary overdue days: 0, 1, 3, 4, 7, 8, 14, 15 + returned_late
$tx0 = $ins(0);
$tx1 = $ins(-1);
$tx3 = $ins(-3);
$tx4 = $ins(-4);
$tx7 = $ins(-7);
$tx8 = $ins(-8);
$tx14 = $ins(-14);
$tx15 = $ins(-15);
$txLate = $ins(-5, loan_add_days($today, -1));

$b13 = ledger_list($pdo, ['user_q' => 'SV9501', 'overdue_band' => '1-3', 'per_page' => 20]);
assert_true(count($b13['items']) === 2, 'Band 1-3 must have 2 items (1, 3 days)');

$b47 = ledger_list($pdo, ['user_q' => 'SV9501', 'overdue_band' => '4-7', 'per_page' => 20]);
assert_true(count($b47['items']) === 2, 'Band 4-7 must have 2 items (4, 7 days)');

$b814 = ledger_list($pdo, ['user_q' => 'SV9501', 'overdue_band' => '8-14', 'per_page' => 20]);
assert_true(count($b814['items']) === 2, 'Band 8-14 must have 2 items (8, 14 days)');

$b15 = ledger_list($pdo, ['user_q' => 'SV9501', 'overdue_band' => '>14', 'per_page' => 20]);
assert_true(count($b15['items']) === 1, 'Band >14 must have 1 item (15 days)');

$lateList = ledger_list($pdo, ['user_q' => 'SV9501', 'status' => ['returned_late']]);
assert_true(count($lateList['items']) === 1 && $lateList['items'][0]['late_days'] === 4, 'Late return must show 4 late_days');

// Invalid date range
$threwRange = false;
try {
    ledger_list($pdo, ['borrowed_from' => '2026-12-25', 'borrowed_to' => '2026-12-20']);
} catch (ApiException $e) {
    $threwRange = $e->status === 422;
}
assert_true($threwRange, 'Invalid date range must throw 422');

// Concurrent renew on tx0 (due today, renew_count=0 -> only 1 worker succeeds)
$runConcurrent = function (string $op, int $txId): array {
    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $barrier = sys_get_temp_dir() . '/web027_barrier_' . bin2hex(random_bytes(4));
    @unlink($barrier . '.ready');
    @unlink($barrier . '.go');
    $p1 = proc_open([PHP_BINARY, __FILE__, 'worker', $op, (string) $txId, $barrier], [1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']], $pipes1);
    $p2 = proc_open([PHP_BINARY, __FILE__, 'worker', $op, (string) $txId, $barrier], [1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']], $pipes2);
    $deadline = microtime(true) + 5.0;
    $ready = false;
    while (microtime(true) < $deadline) {
        if (file_exists($barrier . '.ready') && substr_count((string) file_get_contents($barrier . '.ready'), "\n") >= 2) {
            $ready = true;
            break;
        }
        usleep(1000);
    }
    assert_true($ready, 'Both workers must reach barrier');
    touch($barrier . '.go');
    $c1 = proc_close($p1);
    $c2 = proc_close($p2);
    @unlink($barrier . '.ready');
    @unlink($barrier . '.go');
    return [$c1, $c2];
};

[$r1, $r2] = $runConcurrent('renew', $tx0);
assert_true(($r1 === 0 && $r2 === 2) || ($r1 === 2 && $r2 === 0), 'Exactly one worker must win concurrent renew');
$tx0Row = $pdo->query("SELECT return_plan_date, renew_count FROM book_transactions WHERE id = {$tx0}")->fetch(PDO::FETCH_ASSOC);
assert_true((int) $tx0Row['renew_count'] === 1 && $tx0Row['return_plan_date'] === loan_add_days($today, 7),
    'Concurrent renew must update renew_count=1 and return_plan_date=+7 days exactly once');

// Concurrent return on tx1 -> only 1 worker succeeds
[$t1, $t2] = $runConcurrent('return', $tx1);
assert_true(($t1 === 0 && $t2 === 2) || ($t1 === 2 && $t2 === 0), 'Exactly one worker must win concurrent return');
$tx1Row = $pdo->query("SELECT return_actual_date, return_admin_id FROM book_transactions WHERE id = {$tx1}")->fetch(PDO::FETCH_ASSOC);
assert_true($tx1Row['return_actual_date'] === $today && (int) $tx1Row['return_admin_id'] === 9501,
    'Concurrent return must set return_actual_date and return_admin_id');

// Filter by user email
$byEmail = ledger_list($pdo, ['user_q' => 'sv9501@example.test', 'per_page' => 20]);
assert_true(count($byEmail['items']) > 0, 'Filter by user email must return matching rows');

// Blocked renew: already returned (tx1), overdue (tx3), max_renew reached (tx0), wrong expectedUserId (403)
foreach ([[$tx1, 422, 'returned'], [$tx3, 422, 'overdue'], [$tx0, 422, 'max_renew']] as [$badId, $code, $label]) {
    $before = $pdo->query("SELECT return_plan_date, renew_count FROM book_transactions WHERE id = {$badId}")->fetch(PDO::FETCH_ASSOC);
    $threw = false;
    try {
        ledger_renew($pdo, $badId);
    } catch (ApiException $e) {
        $threw = $e->status === $code;
    }
    $after = $pdo->query("SELECT return_plan_date, renew_count FROM book_transactions WHERE id = {$badId}")->fetch(PDO::FETCH_ASSOC);
    assert_true($threw && $before === $after, "Renew must be blocked and DB unchanged for {$label}");
}
$beforeTx0 = $pdo->query("SELECT return_plan_date, renew_count FROM book_transactions WHERE id = {$tx0}")->fetch(PDO::FETCH_ASSOC);
$threwUser = false;
try {
    ledger_renew($pdo, $tx0, 9999);
} catch (ApiException $e) {
    $threwUser = $e->status === 403;
}
$afterTx0 = $pdo->query("SELECT return_plan_date, renew_count FROM book_transactions WHERE id = {$tx0}")->fetch(PDO::FETCH_ASSOC);
assert_true($threwUser && $beforeTx0 === $afterTx0, 'Wrong expectedUserId must throw 403 and leave DB unchanged');

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id = 9501');
$pdo->exec('DELETE FROM users WHERE id = 9501');
$pdo->exec('DELETE FROM books WHERE id = 9501');
$pdo->exec('DELETE FROM categories WHERE id = 9501');
$pdo->exec('DELETE FROM admins WHERE id = 9501');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "ALL WEB-027 LEDGER TESTS PASSED\n";
