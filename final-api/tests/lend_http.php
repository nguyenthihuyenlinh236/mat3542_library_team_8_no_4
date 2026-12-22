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

$pdo = new PDO(
    $dsn,
    (string) (getenv('WEB026_TEST_USER') ?: 'root'),
    (string) (getenv('WEB026_TEST_PASS') ?: ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($dbName !== 'web026_test') {
    fwrite(STDERR, "FAIL: Expected 'web026_test', got '{$dbName}'.\n");
    exit(1);
}

$hasRulesTable = (bool) $pdo->query("SHOW TABLES LIKE 'loan_rules'")->fetchColumn();
if (!$hasRulesTable) {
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
$pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag) VALUES (9401, 'http_admin_026', '{$adminHash}', 1)");
$pdo->exec("INSERT INTO categories (id, code, name, sort_order) VALUES (9401, 'HTT026', 'HTTP Cat 026', 1)");
$pdo->exec("INSERT INTO books (id, category_id, name, author, publisher, publish_year, shelf, quantity, description) VALUES
            (9401, 9401, 'HTTP Book', 'Author', 'Pub', 2025, 'H1', 2, '')");
$pdo->exec("INSERT INTO users (id, name, type, user_code, email, password, description, status) VALUES
            (9401, 'HTTP Student', 2, 'SV9401', 'sv9401@example.test', 'hash', '', 1)");

$port = 18926;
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
        'DB_NAME' => 'web026_test',
        'DB_USER' => (string) (getenv('WEB026_TEST_USER') ?: 'root'),
        'DB_PASSWORD' => (string) (getenv('WEB026_TEST_PASS') ?: ''),
    ])
);
assert_http(is_resource($proc), 'Failed to start PHP built-in server');
usleep(400000);

$cookieFile = sys_get_temp_dir() . '/web026_cookies_' . bin2hex(random_bytes(4)) . '.txt';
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
    [$stGuest] = $req('/app/controller/lend.php?action=readers');
    assert_http($stGuest === 401, "Guest must get 401, got {$stGuest}");

    // 2. Admin login
    [$stLogin, $loginRes] = $req('/app/controller/auth.php?action=login', 'POST', [
        'login' => 'http_admin_026',
        'password' => 'AdminPass123!',
    ]);
    assert_http($stLogin === 200, "Admin login must return 200, got {$stLogin}");
    $csrf = (string) ($loginRes['data']['csrf_token'] ?? '');
    assert_http($csrf !== '', 'CSRF token must be returned on login');

    // 3. Missing CSRF -> 403
    $plan = loan_add_days(loan_rule_today(), 7);
    [$stNoCsrf] = $req('/app/controller/lend.php?action=validate', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => '',
    ]);
    assert_http($stNoCsrf === 403, "Missing CSRF must return 403, got {$stNoCsrf}");

    // 4. Validate -> 200 and DB unchanged
    [$stVal] = $req('/app/controller/lend.php?action=validate', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => 'HTTP test',
    ], $csrf);
    assert_http($stVal === 200, "Validate must return 200, got {$stVal}");
    assert_http((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9401')->fetchColumn() === 0, 'Validate must not write DB');

    // 5. Create -> 201 and DB row created
    [$stCreate, $createRes] = $req('/app/controller/lend.php?action=create', 'POST', [
        'user_id' => 9401, 'book_id' => 9401, 'return_plan_date' => $plan, 'description' => 'HTTP test',
    ], $csrf);
    assert_http($stCreate === 201, "Create must return 201, got {$stCreate}");
    assert_http((int) ($createRes['data']['transaction_id'] ?? 0) > 0, 'Create must return transaction_id');
    assert_http((int) $pdo->query('SELECT COUNT(*) FROM book_transactions WHERE user_id = 9401')->fetchColumn() === 1, 'Create must insert 1 DB row');
} finally {
    proc_terminate($proc);
    proc_close($proc);
    @unlink($cookieFile);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DELETE FROM book_transactions WHERE user_id = 9401');
    $pdo->exec('DELETE FROM users WHERE id = 9401');
    $pdo->exec('DELETE FROM books WHERE id = 9401');
    $pdo->exec('DELETE FROM categories WHERE id = 9401');
    $pdo->exec('DELETE FROM admins WHERE id = 9401');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

echo "ALL WEB-026 HTTP TESTS PASSED\n";
