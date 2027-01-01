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

$dsn = getenv('WEB026_TEST_DSN');
if (!is_string($dsn) || $dsn === '') {
    fwrite(STDERR, "FAIL: WEB026_TEST_DSN is required.\n");
    exit(1);
}

$dbUser = (string) (getenv('WEB026_TEST_USER') ?: 'root');
$dbPass = (string) (getenv('WEB026_TEST_PASS') ?: '');
$pdo = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'web026_test') {
    fwrite(STDERR, "FAIL: Expected 'web026_test', got '{$dbName}'.\n");
    exit(1);
}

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
$pdo->exec('DELETE FROM book_transactions WHERE user_id = 9401');
$pdo->exec('DELETE FROM users WHERE id = 9401');
$pdo->exec('DELETE FROM books WHERE id = 9401');
$pdo->exec('DELETE FROM categories WHERE id = 9401');
$pdo->exec('DELETE FROM admins WHERE id = 9401');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$adminHash = password_hash('AdminPass123!', PASSWORD_BCRYPT);
$userHash = password_hash('UserPass123!', PASSWORD_BCRYPT);
$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9401, 'http_admin_026', '{$adminHash}', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9401, 'HTT026', 'HTTP Cat 026', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9401, 9401, 'HTTP Book', 'UniqueAuthor026', 'Pub', 2025, 'H1', 2, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9401, 'HTTP Student', 2, 'SV9401', 'sv9401@example.test', '{$userHash}', '', 1)");

$port = 18926;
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
    [$stGuest] = $req('/app/controller/lend.php?action=readers');
    assert_http($stGuest === 401, "Guest must get 401, got {$stGuest}");

    // 2. Regular User -> 403
    [$stUserLogin] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'sv9401@example.test',
        'password' => 'UserPass123!',
    ]);
    assert_http($stUserLogin === 200, "User login must return 200, got {$stUserLogin}");
    [$stUserLend] = $req('/app/controller/lend.php?action=readers');
    assert_http($stUserLend === 403, "Regular user must get 403, got {$stUserLend}");
    $cookies = [];

    // 3. Admin login
    [$stLogin, $loginRes] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'http_admin_026',
        'password' => 'AdminPass123!',
    ]);
    assert_http($stLogin === 200, "Admin login must return 200, got {$stLogin}");
    $csrf = (string) ($loginRes['data']['csrf_token'] ?? '');
    assert_http($csrf !== '', 'CSRF token must be returned on login');

    // 4. Book search by author + shelf returned
    [$stBooks, $booksRes] = $req('/app/controller/lend.php?action=books&q=UniqueAuthor026');
    assert_http($stBooks === 200 && ($booksRes['data']['items'][0]['shelf'] ?? '') === 'H1', 'Book search by author must return shelf');

    // 5. Missing/Wrong CSRF -> 403
    $plan = loan_add_days(loan_rule_today(), 7);
    [$stNoCsrf] = $req('/app/controller/lend.php?action=validate', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => '',
    ]);
    assert_http($stNoCsrf === 403, "Missing CSRF must return 403, got {$stNoCsrf}");
    [$stBadCsrf] = $req('/app/controller/lend.php?action=validate', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => '',
    ], 'invalid-csrf-token');
    assert_http($stBadCsrf === 403, "Wrong CSRF must return 403, got {$stBadCsrf}");

    // 6. Validate -> 200, shelf in snapshot, DB unchanged
    [$stVal, $valRes] = $req('/app/controller/lend.php?action=validate', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => 'HTTP test',
    ], $csrf);
    assert_http($stVal === 200 && ($valRes['data']['book']['shelf'] ?? '') === 'H1', 'Validate must return 200 with book shelf');
    assert_http((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9401')->fetchColumn() === 0, 'Validate must not write DB');

    // 7. Create -> 201 and DB row created
    [$stCreate, $createRes] = $req('/app/controller/lend.php?action=create', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => 'HTTP test',
    ], $csrf);
    assert_http($stCreate === 201, "Create must return 201, got {$stCreate}");
    assert_http((int) ($createRes['data']['transaction_id'] ?? 0) > 0, 'Create must return transaction_id');
    assert_http((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9401')->fetchColumn() === 1, 'Create must insert 1 DB row');
} finally {
    proc_terminate($proc);
    proc_close($proc);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id = 9401');
    $pdo->exec('DELETE FROM users WHERE id = 9401');
    $pdo->exec('DELETE FROM books WHERE id = 9401');
    $pdo->exec('DELETE FROM categories WHERE id = 9401');
    $pdo->exec('DELETE FROM admins WHERE id = 9401');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

echo "ALL WEB-026 HTTP TESTS PASSED\n";
