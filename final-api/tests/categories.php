<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/controller/common.php';
require_once __DIR__ . '/../app/model/categories.php';

$dsn = getenv('WEB016_TEST_DSN');
if ($dsn === false || trim($dsn) === '') {
    fwrite(STDERR, "Refusing to run: set WEB016_TEST_DSN to a disposable MySQL database with the existing six-table schema.\n");
    exit(1);
}
if (!str_starts_with($dsn, 'mysql:')) {
    fwrite(STDERR, "Refusing to run: WEB016_TEST_DSN must use MySQL.\n");
    exit(1);
}

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
};
$db = null;
$exitCode = 0;
try {
    $db = new PDO(
        $dsn,
        getenv('WEB016_TEST_USER') ?: '',
        getenv('WEB016_TEST_PASSWORD') === false ? '' : getenv('WEB016_TEST_PASSWORD'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]
    );
    $db->exec('SET NAMES utf8mb4');
    $db->beginTransaction();
    $model = new CategoryModel($db);
    $prefix = bin2hex(random_bytes(4));
    $fixtures = [];
    $insertCategory = $db->prepare(
        'INSERT INTO categories (code, name, sort_order) VALUES (:code, :name, :sort_order)'
    );
    $addCategory = static function (string $code, string $name, int $sortOrder) use (
        $db, $insertCategory, &$fixtures
    ): void {
        $insertCategory->execute(['code' => $code, 'name' => $name, 'sort_order' => $sortOrder]);
        $fixtures[] = [
            'id' => (int) $db->lastInsertId(),
            'code' => $code,
            'name' => $name,
            'sort_order' => $sortOrder,
            'book_count' => 0,
        ];
    };
    for ($index = 0; $index < 23; $index++) {
        $addCategory($prefix . sprintf('%02d', $index), $prefix . ' Thể loại ' . $index, $index);
    }
    $addCategory($prefix . '%', $prefix . ' phần trăm', 999);
    $addCategory($prefix . '_', $prefix . ' gạch dưới', 0);
    $addCategory($prefix . '!', $prefix . ' chấm than', 500);
    $addCategory($prefix . "'", $prefix . ' dấu nháy', 10);
    $injectionKeyword = $prefix . " ' OR 1=1 --";
    $addCategory($prefix . 'J', $injectionKeyword, 20);
    $unicodeKeyword = $prefix . ' Tiếng Việt';
    $addCategory($prefix . 'U', $unicodeKeyword . ' có dấu', 30);
    $nameWildcardKeyword = $prefix . ' tên %_!';
    $addCategory($prefix . 'N', $nameWildcardKeyword . ' đặc biệt', 40);

    $insertBook = $db->prepare(
        'INSERT INTO books (category_id, name, author, publisher, shelf, quantity, description) '
        . 'VALUES (:category_id, :name, :author, :publisher, :shelf, :quantity, :description)'
    );
    foreach ([3, 7] as $quantity) {
        $insertBook->execute([
            'category_id' => $fixtures[0]['id'],
            'name' => $prefix . ' Sách ' . $quantity,
            'author' => 'Tác giả thử nghiệm',
            'publisher' => 'Nhà xuất bản thử nghiệm',
            'shelf' => 'WEB016',
            'quantity' => $quantity,
            'description' => '',
        ]);
    }
    $fixtures[0]['book_count'] = 2;
    $descending = array_reverse($fixtures);

    // Exact DTO comparisons also enforce integer fields and stable descending IDs,
    // independently of sort_order, with overlapping code/name matches counted once.
    foreach ([10, 20] as $perPage) {
        $totalPages = (int) ceil(count($fixtures) / $perPage);
        for ($page = 1; $page <= $totalPages + 1; $page++) {
            $result = $model->search($prefix, pagination_params(['page' => $page, 'per_page' => $perPage]));
            $assertSame(
                array_slice($descending, ($page - 1) * $perPage, $perPage),
                $result['items'],
                'Paginated category DTOs or descending ID ordering differ.'
            );
            $assertSame([
                'page' => $page,
                'per_page' => $perPage,
                'total' => count($fixtures),
                'total_pages' => $totalPages,
            ], $result['pagination'], 'Pagination metadata differs.');
        }
    }
    $assertSame(
        pagination_params(['page' => 1, 'per_page' => 10]),
        pagination_params([]),
        'Default pagination must use page 1 and 10 rows.'
    );

    foreach ([
        [$prefix . '%', 23],
        [$prefix . '_', 24],
        [$prefix . '!', 25],
        [$prefix . "'", 26],
        [$injectionKeyword, 27],
        [$unicodeKeyword, 28],
        [$nameWildcardKeyword, 29],
        [$fixtures[0]['code'], 0],
    ] as [$keyword, $fixtureIndex]) {
        $result = $model->search($keyword, pagination_params([]));
        $assertSame([$fixtures[$fixtureIndex]], $result['items'], 'Literal code/name substring search differs.');
        $assertSame(1, $result['pagination']['total'], 'Literal search must match only its own fixture.');
    }
    $noMatches = $model->search($prefix . ' không tồn tại', pagination_params([]));
    $assertSame([], $noMatches['items'], 'No-match search must return no items.');
    $assertSame([
        'page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 1,
    ], $noMatches['pagination'], 'No-match pagination must still have one page.');

    $emptyId = $fixtures[22]['id'];
    $assertSame('deleted', $model->delete($emptyId), 'Empty category must be deleted.');
    $assertSame('missing', $model->delete($emptyId), 'Deleting a missing category must report missing.');
    $assertSame([], $model->search($fixtures[22]['code'], pagination_params([]))['items'], 'Deleted category remains.');

    $populatedId = $fixtures[0]['id'];
    $assertSame('has_books', $model->delete($populatedId), 'Foreign-key RESTRICT must reject a populated category.');
    $assertSame(
        [$fixtures[0]],
        $model->search($fixtures[0]['code'], pagination_params([]))['items'],
        'Rejected deletion must preserve the category and its two book titles, not sum quantities.'
    );
    $bookQuantities = $db->prepare('SELECT quantity FROM books WHERE category_id = :id ORDER BY id');
    $bookQuantities->execute(['id' => $populatedId]);
    $assertSame([3, 7], array_map('intval', $bookQuantities->fetchAll(PDO::FETCH_COLUMN)), 'Rejected deletion changed book data.');
} catch (Throwable $exception) {
    // Never print connection details, credentials, SQL, or PDO exception traces.
    $message = $exception instanceof PDOException
        ? 'Database operation failed; verify the disposable test database and its existing schema.'
        : $exception->getMessage();
    fwrite(STDERR, 'FAIL: ' . $message . "\n");
    $exitCode = 1;
} finally {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
}
if ($exitCode === 0) {
    fwrite(STDOUT, "PASS: category model integration checks; fixtures rolled back.\n");
}
exit($exitCode);
