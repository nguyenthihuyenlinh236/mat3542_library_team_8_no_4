<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/lend.php';

api_init();
$admin = require_admin();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    if ($action === 'readers') {
        $q = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        json_response(true, 'OK', ['items' => lend_search_readers($pdo, $q)]);
    }
    if ($action === 'books') {
        $q = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        json_response(true, 'OK', ['items' => lend_search_books($pdo, $q)]);
    }
    if ($action === 'reader_summary') {
        $id = (int) ($_GET['id'] ?? 0);
        json_response(true, 'OK', lend_reader_summary($pdo, $id));
    }
    throw new ApiException(400, 'Invalid action.');
}

if ($method === 'POST') {
    require_csrf();
    $input = read_json_body();
    if ($action === 'validate') {
        json_response(true, 'OK', lend_validate($pdo, $input));
    }
    if ($action === 'create') {
        $result = lend_create($pdo, (int) $admin['id'], $input);
        json_response(true, 'Loan created.', $result, 201);
    }
    throw new ApiException(400, 'Invalid action.');
}

throw new ApiException(405, 'Method not allowed.');
