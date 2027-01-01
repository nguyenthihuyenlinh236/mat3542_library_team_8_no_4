<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/ledger_history.php';

api_init();
require_method(['GET']);
require_admin();

[$from, $to] = history_date_range($_GET);
$bookQuery = history_search_text($_GET, 'book_q');
$userQuery = history_search_text($_GET, 'user_q');
$pdo = db();

$hasBookDetail = array_key_exists('book_id', $_GET) && $_GET['book_id'] !== '';
$hasUserDetail = array_key_exists('user_id', $_GET) && $_GET['user_id'] !== '';
if ($hasBookDetail || $hasUserDetail) {
    $items = history_detail($pdo, $_GET, $from, $to);
    json_response(true, 'Loan history detail.', [
        'items' => $items,
        'count' => count($items),
        'borrowed_from' => $from,
        'borrowed_to' => $to,
    ]);
}

$groupBy = $_GET['group_by'] ?? 'book';
if (!is_string($groupBy) || !in_array($groupBy, ['book', 'user'], true)) {
    throw new ApiException(422, 'Invalid grouping.', ['group_by' => 'Must be book or user.']);
}

$items = $groupBy === 'book'
    ? history_book_summary($pdo, $bookQuery, $userQuery, $from, $to)
    : history_user_summary($pdo, $bookQuery, $userQuery, $from, $to);

json_response(true, 'Loan history.', [
    'items' => $items,
    'count' => count($items),
    'group_by' => $groupBy,
    'borrowed_from' => $from,
    'borrowed_to' => $to,
]);
