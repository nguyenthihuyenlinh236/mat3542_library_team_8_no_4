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

$dbUser = (string) (getenv('WEB027_TEST_USER') ?: 'root');
$dbPass = (string) (getenv('WEB027_TEST_PASS') ?: '');
$pdo = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'web027_test') {
    fwrite(STDERR, "FAIL: Expected 'web027_test', got '{$dbName}'.\n");
    exit(1);
}

// Parse host/port from WEB027_TEST_DSN so child server uses the exact same DB instance
$dbHost = '127.0.0.1';
$dbPort = '3306';
if (preg_match('/host=([^;]+)/', $dsn, $m)) {
    $dbHost = $m[1];
}
if (preg_match('/port=([^;]+)/', $dsn, $m)) {
    $dbPort = $m[1];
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
$userHash = password_hash('UserPass123!', PASSWORD_BCRYPT);
$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9601, 'http_admin_027', '{$adminHash}', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9601, 'HTT027', 'HTTP Cat 027', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9601, 9601, 'HTTP Ledger Book', 'Author', 'Pub', 2025, 'H2', 5, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9601, 'HTTP Student 027', 2, 'SV9601', 'sv9601@example.test', '{$userHash}', '', 1)");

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
        'DB_HOST' => $dbHost,
        'DB_PORT' => $dbPort,
        'DB_NAME' => $dbName,
        'DB_USER' => $dbUser,
        'DB_PASSWORD' => $dbPass,
    ])
);
assert_http(is_resource($proc), 'Failed to start PHP built-in server');
usleep(400000);

$cookies = [];
$req = function (string $path, string $method = 'GET', ?array $body = null, ?string $csrf = null) use ($port, &$cookies): array {
    $headers = ["Content-Type: application/json"];
    if ($csrf !== null) {
        $headers[] = "X-CSRF-Token: {$csrf}";
    }
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $body !== null ? json_encode($body) : '',
            'ignore_errors' => true,
        ],
    ]);
    $raw = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $status = (int) $m[1];
        } elseif (stripos($h, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^=]+)=([^;]+)/i', $h, $m)) {
            $cookies[trim($m[1])] = trim($m[2]);
        }
    }
    return [$status, json_decode($raw, true)];
};

try {
    // 1. Guest -> 401
    [$stGuest] = $req('/app/controller/ledger.php');
    assert_http($stGuest === 401, "Guest must get 401, got {$stGuest}");

    // 2. Regular User -> 403
    [$stUserLogin] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'sv9601@example.test',
        'password' => 'UserPass123!',
    ]);
    assert_http($stUserLogin === 200, "User login must return 200, got {$stUserLogin}");
    [$stUserLedger] = $req('/app/controller/ledger.php');
    assert_http($stUserLedger === 403, "Regular user must get 403, got {$stUserLedger}");
    $cookies = [];

    // 3. Admin login
    [$stLogin, $loginRes] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'http_admin_027',
        'password' => 'AdminPass123!',
    ]);
    assert_http($stLogin === 200, "Admin login must return 200, got {$stLogin}");
    $csrf = (string) ($loginRes['data']['csrf_token'] ?? '');
    assert_http($csrf !== '', 'CSRF token required');

    // 4. Missing CSRF -> 403; Wrong CSRF -> 403
    [$stNoCsrf] = $req('/app/controller/ledger.php?action=renew', 'POST', ['id' => $txId]);
    assert_http($stNoCsrf === 403, "Missing CSRF must return 403, got {$stNoCsrf}");
    [$stBadCsrf] = $req('/app/controller/ledger.php?action=renew', 'POST', ['id' => $txId], 'invalid-csrf-token');
    assert_http($stBadCsrf === 403, "Wrong CSRF must return 403, got {$stBadCsrf}");

    // 5. Renew -> 200; Return -> 200
    [$stRenew] = $req('/app/controller/ledger.php?action=renew', 'POST', ['id' => $txId], $csrf);
    assert_http($stRenew === 200, "Renew must return 200, got {$stRenew}");
    [$stReturn] = $req('/app/controller/ledger.php?action=return', 'POST', ['id' => $txId], $csrf);
    assert_http($stReturn === 200, "Return must return 200, got {$stReturn}");

    // 6. Filter Đã trả (returned_on_time,returned_late) + per_page=20
    [$stList, $listRes] = $req('/app/controller/ledger.php?user_q=sv9601@example.test&status=returned_on_time,returned_late&per_page=20');
    assert_http($stList === 200 && count($listRes['data']['items'] ?? []) === 1, 'Returned filter must return 1 item');
} finally {
    proc_terminate($proc);
    proc_close($proc);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id = 9601');
    $pdo->exec('DELETE FROM users WHERE id = 9601');
    $pdo->exec('DELETE FROM books WHERE id = 9601');
    $pdo->exec('DELETE FROM categories WHERE id = 9601');
    $pdo->exec('DELETE FROM admins WHERE id = 9601');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

echo "ALL WEB-027 HTTP TESTS PASSED\n";
