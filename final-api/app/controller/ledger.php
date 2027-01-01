<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/ledger.php';

api_init();
$admin = require_admin();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    json_response(true, 'OK', ledger_list($pdo, $_GET));
}

if ($method === 'POST') {
    require_csrf();
    $action = $_GET['action'] ?? '';
    $input = read_json_body();
    $id = (int) ($input['id'] ?? 0);

    if ($action === 'return') {
        json_response(true, 'Book returned.', ledger_return($pdo, (int) $admin['id'], $id));
    }
    if ($action === 'renew') {
        json_response(true, 'Loan renewed.', ledger_renew($pdo, $id));
    }
    throw new ApiException(400, 'Invalid action.');
}

throw new ApiException(405, 'Method not allowed.');
