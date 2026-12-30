<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/loan_rule.php';

function assert_http(bool $cond, string $msg): void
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

if (!(bool) $pdo->query("SHOW TABLES LIKE 'loan_rules'")->fetchColumn()) {
    $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
}
if ((int) $pdo->query('SELECT COUNT(*) FROM loan_rules')->fetchColumn() === 0) {
    $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/seed.sql'));
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DELETE FROM book_transactions WHERE user_id = 9601');
$pdo->exec('DELETE FROM users WHERE id = 9601');
$pdo->exec('DELETE FROM books WHERE id = 9601');
$pdo->exec('DELETE FROM categories WHERE id = 9601');
$pdo->exec('DELETE FROM admins WHERE id = 9601');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$adminHash = password_hash('AdminPass123!', PASSWORD_BCRYPT);
$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9601, 'http_admin_027', '{$adminHash}', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9601, 'HTT027', 'HTTP Cat 027', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9601, 9601, 'HTTP Ledger Book', 'Author', 'Pub', 2025, 'H2', 5, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9601, 'HTTP Student 027', 2, 'SV9601', 'sv9601@example.test', 'hash', '', 1)");

$today = loan_rule_today();
$plan = loan_add_days($today, 3);
$pdo->prepare('INSERT INTO book_transactions (book_id, user_id, borrowed_date, return_plan_date, return_actual_date, renew_count, lend_admin_id, description)
               VALUES (9601, 9601, :bd, :rp, NULL, 0, 9601, "")')
    ->execute(['bd' => loan_add_days($today, -2), 'rp' => $plan]);
$txId = (int) $pdo->lastInsertId();

$port = 18927;
$docRoot = realpath(__DIR__ . '/..');
$nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docRoot],
    [1 => ['file', $nullDev, 'w'], 2 => ['file', $nullDev, 'w']],
    $pipes,
    $docRoot,
    array_merge(getenv(), [
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_NAME' => 'web027_test',
        'DB_USER' => (string) (getenv('WEB027_TEST_USER') ?: 'root'),
        'DB_PASSWORD' => (string) (getenv('WEB027_TEST_PASS') ?: ''),
    ])
);
assert_http(is_resource($proc), 'Failed to start PHP built-in server');
usleep(400000);

$cookieFile = sys_get_temp_dir() . '/web027_cookies_' . bin2hex(random_bytes(4)) . '.txt';
$req = function (string $path, string $method = 'GET', ?array $body = null, ?string $csrf = null) use ($port, $cookieFile): array {
    $ch = curl_init("http://127.0.0.1:{$port}{$path}");
    $headers = ['Content-Type: application/json'];
    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return [$status, json_decode($raw, true)];
};

try {
    // 1. Guest -> 401
    [$stGuest] = $req('/app/controller/ledger.php');
    assert_http($stGuest === 401, "Guest must get 401, got {$stGuest}");

    // 2. Admin login
    [$stLogin, $loginRes] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'http_admin_027',
        'password' => 'AdminPass123!',
    ]);
    assert_http($stLogin === 200, "Admin login must return 200, got {$stLogin}");
    $csrf = (string) ($loginRes['data']['csrf_token'] ?? '');
    assert_http($csrf !== '', 'CSRF token required');

    // 3. Missing CSRF -> 403
    [$stNoCsrf] = $req('/app/controller/ledger.php?action=renew', 'POST', ['id' => $txId]);
    assert_http($stNoCsrf === 403, "Missing CSRF must return 403, got {$stNoCsrf}");

    // 4. Renew -> 200
    [$stRenew] = $req('/app/controller/ledger.php?action=renew', 'POST', ['id' => $txId], $csrf);
    assert_http($stRenew === 200, "Renew must return 200, got {$stRenew}");

    // 5. Return -> 200
    [$stReturn] = $req('/app/controller/ledger.php?action=return', 'POST', ['id' => $txId], $csrf);
    assert_http($stReturn === 200, "Return must return 200, got {$stReturn}");

    // 6. Filter Đã trả (returned_on_time,returned_late) + per_page=20
    [$stList, $listRes] = $req('/app/controller/ledger.php?user_q=sv9601@example.test&status=returned_on_time,returned_late&per_page=20');
    assert_http($stList === 200 && count($listRes['data']['items'] ?? []) === 1, 'Returned filter must return 1 item');
} finally {
    proc_terminate($proc);
    proc_close($proc);
    @unlink($cookieFile);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id = 9601');
    $pdo->exec('DELETE FROM users WHERE id = 9601');
    $pdo->exec('DELETE FROM books WHERE id = 9601');
    $pdo->exec('DELETE FROM categories WHERE id = 9601');
    $pdo->exec('DELETE FROM admins WHERE id = 9601');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

echo "ALL WEB-027 HTTP TESTS PASSED\n";
