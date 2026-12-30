<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/reader_create.php';

api_init();
require_admin();
require_method(['POST']);
require_csrf();
$action = $_GET['action'] ?? '';
if (!is_string($action)) {
    throw new ApiException(400, 'Thao tác không được hỗ trợ.');
}
handle_reader_create(db(), $action);
