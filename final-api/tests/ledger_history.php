<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/db.php';
require_once __DIR__ . '/../app/model/ledger_history.php';

function test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$pdo = db();
$pdo->beginTransaction();
try {
    $today = (new DateTimeImmutable('today'))->format('Y-m-d');
    $from = (new DateTimeImmutable('today'))->modify('-12 months')->format('Y-m-d');

    $books = history_book_summary($pdo, '', '', $from, $today);
    test_assert(count($books) === 8, 'seed should group eight borrowed books');
    test_assert($books[0]['loan_count'] >= $books[count($books) - 1]['loan_count'], 'book summary must sort loan count descending');

    $readers = history_user_summary($pdo, '', '', $from, $today);
    test_assert(count($readers) === 4, 'seed should group four readers with history');

    $cleanCode = history_book_summary($pdo, 'Clean Code', '', $from, $today);
    test_assert(count($cleanCode) === 1 && $cleanCode[0]['name'] === 'Clean Code Demo', 'book name filter');
    $isbn = history_book_summary($pdo, '9780132350884', '', $from, $today);
    test_assert(count($isbn) === 1, 'book ISBN filter');

    $reader = history_user_summary($pdo, '', 'S000000001', $from, $today);
    test_assert(count($reader) === 1, 'reader code filter');
    $teacher = history_user_summary($pdo, '', 'Demo Teacher', $from, $today);
    test_assert(count($teacher) >= 1, 'reader name filter');

    $details = history_detail($pdo, ['book_id' => '1'], $from, $today);
    test_assert(count($details) === 1 && $details[0]['book_name'] === 'Clean Code Demo', 'book detail');
    test_assert(str_starts_with($details[0]['status'], 'Quá hạn'), 'overdue derived status');

    $readerDetails = history_detail($pdo, ['user_id' => '1'], $from, $today);
    test_assert(count($readerDetails) === 3, 'reader detail has returned and open loans');

    $combinedBooks = history_book_summary($pdo, 'Clean Code', 'Demo Reader', $from, $today);
    test_assert(count($combinedBooks) === 1, 'book and reader filters combine');
    $combinedReaders = history_user_summary($pdo, 'Clean Code', 'Demo Reader', $from, $today);
    test_assert(count($combinedReaders) === 1, 'reader and book filters combine');
    $combinedDetails = history_detail(
        $pdo,
        ['book_id' => '1', 'book_q' => 'Clean Code', 'user_q' => 'Demo Reader'],
        $from,
        $today
    );
    test_assert(count($combinedDetails) === 1, 'detail preserves book and reader filters');
    test_assert(
        count($combinedDetails) === $combinedBooks[0]['loan_count'],
        'filtered detail count matches filtered book summary'
    );

    $boundaryDate = $pdo->query(
        'SELECT borrowed_date FROM book_transactions WHERE book_id = 1 AND user_id = 1 LIMIT 1'
    )->fetchColumn();
    $boundaryBooks = history_book_summary($pdo, 'Clean Code', '', $boundaryDate, $boundaryDate);
    test_assert(
        count($boundaryBooks) === 1 && $boundaryBooks[0]['loan_count'] === 1,
        'date range includes loans on both inclusive boundaries'
    );

    try {
        history_detail($pdo, [], $from, $today);
        test_assert(false, 'missing detail identifier should fail');
    } catch (ApiException $exception) {
        test_assert($exception->status === 422, 'missing detail identifier status');
    }

    try {
        history_detail($pdo, ['book_id' => '1', 'user_id' => '1'], $from, $today);
        test_assert(false, 'both detail identifiers should fail');
    } catch (ApiException $exception) {
        test_assert($exception->status === 422, 'both detail identifiers status');
    }

    try {
        history_detail($pdo, ['book_id' => 'invalid'], $from, $today);
        test_assert(false, 'invalid detail identifier should fail');
    } catch (ApiException $exception) {
        test_assert($exception->status === 422, 'invalid detail identifier status');
    }

    try {
        history_search_text(['book_q' => "\xFF"], 'book_q');
        test_assert(false, 'invalid UTF-8 filter should fail');
    } catch (ApiException $exception) {
        test_assert($exception->status === 422, 'invalid UTF-8 filter status');
    }

    echo "ledger_history: PASS\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
