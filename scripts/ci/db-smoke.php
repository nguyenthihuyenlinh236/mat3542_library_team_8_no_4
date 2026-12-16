<?php
declare(strict_types=1);

require_once __DIR__ . '/../../final-api/app/common/api.php';
require_once __DIR__ . '/../../final-api/app/common/db.php';
require_once __DIR__ . '/../../final-api/app/controller/common.php';

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo 'PASS: ', $message, PHP_EOL;
}

$pagination = pagination_params([]);
ensure(
    $pagination === ['page' => 1, 'per_page' => 10, 'offset' => 0],
    'pagination defaults to page 1 with 10 rows'
);

$pagination = pagination_params(['page' => '2', 'per_page' => '20']);
ensure(
    $pagination === ['page' => 2, 'per_page' => 20, 'offset' => 20],
    'pagination accepts page 2 with 20 rows'
);

try {
    pagination_params(['per_page' => '15']);
    throw new RuntimeException('pagination accepted an unsupported page size');
} catch (ApiException $exception) {
    ensure($exception->status === 422, 'pagination rejects unsupported page sizes with 422');
}

ensure(search_keyword(['q' => '  books  ']) === 'books', 'search trims surrounding whitespace');

try {
    search_keyword(['q' => str_repeat('x', 101)]);
    throw new RuntimeException('search accepted a keyword over 100 characters');
} catch (ApiException $exception) {
    ensure($exception->status === 422, 'search rejects keywords over 100 characters with 422');
}

putenv('CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173');
ensure(
    cors_allowed_origins() === ['http://localhost:5173', 'http://127.0.0.1:5173'],
    'CORS uses the exact configured origins'
);

putenv('CORS_ALLOWED_ORIGINS=*');
try {
    cors_allowed_origins();
    throw new RuntimeException('CORS accepted a wildcard origin');
} catch (ApiException $exception) {
    ensure($exception->status === 500, 'CORS rejects wildcard origins');
}

$connection = db();
ensure((int) $connection->query('SELECT 1')->fetchColumn() === 1, 'PDO connects to MySQL');
ensure(
    $connection->query('SELECT @@session.time_zone')->fetchColumn() === '+07:00',
    'PDO configures the session timezone'
);
ensure(
    $connection->getAttribute(PDO::ATTR_EMULATE_PREPARES) === false,
    'PDO uses native prepared statements'
);

$expectedTables = [
    'admins',
    'book_transactions',
    'books',
    'categories',
    'loan_rules',
    'users',
];
$tables = $connection->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_COLUMN);
ensure($tables === $expectedTables, 'database contains only the six expected tables');

$engines = $connection->query(
    "SELECT ENGINE FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
)->fetchAll(PDO::FETCH_COLUMN);
ensure(count(array_filter($engines, static fn (string $engine): bool => $engine !== 'InnoDB')) === 0,
    'all application tables use InnoDB');

$expectedConstraints = ['CHECK' => 12, 'FOREIGN KEY' => 6, 'UNIQUE' => 7];
$constraintRows = $connection->query(
    'SELECT CONSTRAINT_TYPE, COUNT(*) AS constraint_count
     FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()
     GROUP BY CONSTRAINT_TYPE'
)->fetchAll(PDO::FETCH_ASSOC);
$constraints = [];
foreach ($constraintRows as $row) {
    $constraints[$row['CONSTRAINT_TYPE']] = (int) $row['constraint_count'];
}
foreach ($expectedConstraints as $type => $count) {
    ensure(($constraints[$type] ?? 0) === $count, "database has {$count} {$type} constraints");
}

$expectedRows = [
    'admins' => 3,
    'book_transactions' => 10,
    'books' => 8,
    'categories' => 6,
    'loan_rules' => 2,
    'users' => 7,
];
foreach ($expectedRows as $table => $count) {
    $actual = (int) $connection->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    ensure($actual === $count, "{$table} contains {$count} synthetic seed rows");
}

$types = (int) $connection->query('SELECT COUNT(DISTINCT type) FROM users')->fetchColumn();
ensure($types === 2, 'seed includes student and teacher accounts');

$statuses = (int) $connection->query(
    'SELECT COUNT(DISTINCT status) FROM users WHERE status IN (0, 2)'
)->fetchColumn();
ensure($statuses === 2, 'seed includes inactive and locked users');

$overdueBands = (int) $connection->query(
    "SELECT COUNT(DISTINCT CASE
        WHEN DATEDIFF(CURDATE(), return_plan_date) BETWEEN 1 AND 3 THEN '1-3'
        WHEN DATEDIFF(CURDATE(), return_plan_date) BETWEEN 4 AND 7 THEN '4-7'
        WHEN DATEDIFF(CURDATE(), return_plan_date) BETWEEN 8 AND 14 THEN '8-14'
        WHEN DATEDIFF(CURDATE(), return_plan_date) > 14 THEN 'over-14'
     END)
     FROM book_transactions
     WHERE return_actual_date IS NULL AND return_plan_date < CURDATE()"
)->fetchColumn();
ensure($overdueBands === 4, 'seed covers all four overdue bands');

$returnedOnTime = (int) $connection->query(
    'SELECT COUNT(*) FROM book_transactions
     WHERE return_actual_date IS NOT NULL AND return_actual_date <= return_plan_date'
)->fetchColumn();
$returnedLate = (int) $connection->query(
    'SELECT COUNT(*) FROM book_transactions
     WHERE return_actual_date > return_plan_date'
)->fetchColumn();
ensure($returnedOnTime > 0 && $returnedLate > 0, 'seed includes on-time and late returns');

$renewedLoans = (int) $connection->query(
    'SELECT COUNT(*) FROM book_transactions WHERE renew_count > 0 AND return_actual_date IS NULL'
)->fetchColumn();
ensure($renewedLoans > 0, 'seed includes an open renewed loan');

$availableCopies = (int) $connection->query(
    "SELECT books.quantity - COUNT(book_transactions.id)
     FROM books
     LEFT JOIN book_transactions
       ON book_transactions.book_id = books.id
       AND book_transactions.return_actual_date IS NULL
     WHERE books.name = 'The Last Copy Demo'
     GROUP BY books.id, books.quantity"
)->fetchColumn();
ensure($availableCopies === 1, 'last-copy fixture has one copy available');

$nonSyntheticEmails = (int) $connection->query(
    "SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@example.test'"
)->fetchColumn();
ensure($nonSyntheticEmails === 0, 'seed contains no non-synthetic email addresses');

$grants = $connection->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
$hasExcessiveGrant = false;
foreach ($grants as $grant) {
    if (preg_match('/\b(ALL PRIVILEGES|INSERT|UPDATE|DELETE|CREATE|DROP|ALTER|INDEX|REFERENCES)\b/i', $grant)) {
        $hasExcessiveGrant = true;
        break;
    }
}
ensure(!$hasExcessiveGrant, 'application database account has no write or DDL privileges');
