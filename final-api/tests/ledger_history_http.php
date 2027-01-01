<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/db.php';

function http_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo 'PASS: ', $message, PHP_EOL;
}

function http_test_request(
    string $base,
    string $path,
    string $method = 'GET',
    ?array $payload = null,
    ?string $cookie = null
): array {
    $headers = ['Accept: application/json'];
    $content = '';
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $content = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    if ($cookie !== null) {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);
    $body = file_get_contents($base . $path, false, $context);
    $responseHeaders = $http_response_header ?? [];
    if ($body === false || $responseHeaders === []) {
        throw new RuntimeException('HTTP test request failed.');
    }

    if (!preg_match('/\s(\d{3})\s/', $responseHeaders[0], $matches)) {
        throw new RuntimeException('HTTP test response has no status code.');
    }
    $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    $sessionCookie = null;
    foreach ($responseHeaders as $header) {
        if (stripos($header, 'Set-Cookie:') === 0
            && preg_match('/PHPSESSID=([^;]+)/', $header, $cookieMatches)) {
            $sessionCookie = 'PHPSESSID=' . $cookieMatches[1];
        }
    }

    return [(int) $matches[1], $response, $sessionCookie];
}

$repositoryRoot = dirname(__DIR__, 2);
$portSocket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if ($portSocket === false) {
    throw new RuntimeException('Could not reserve a local HTTP test port.');
}
$address = stream_socket_get_name($portSocket, false);
fclose($portSocket);
if ($address === false) {
    throw new RuntimeException('Could not determine the local HTTP test port.');
}
$port = (int) substr(strrchr($address, ':'), 1);
$base = 'http://127.0.0.1:' . $port . '/app/controller/';
$serverLog = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ledger-history-http-' . bin2hex(random_bytes(6)) . '.log';
$process = proc_open(
    [
        PHP_BINARY,
        '-c',
        $repositoryRoot . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'php.ini',
        '-S',
        '127.0.0.1:' . $port,
        '-t',
        $repositoryRoot . DIRECTORY_SEPARATOR . 'final-api',
    ],
    [
        0 => ['pipe', 'r'],
        1 => ['file', $serverLog, 'a'],
        2 => ['file', $serverLog, 'a'],
    ],
    $pipes,
    $repositoryRoot
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not start the PHP HTTP test server.');
}
fclose($pipes[0]);

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        if (!proc_get_status($process)['running']) {
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException('PHP HTTP test server did not start: ' . (file_get_contents($serverLog) ?: 'no server log'));
    }

    [$status] = http_test_request($base, 'ledger_history.php');
    http_test_assert($status === 401, 'guest cannot access loan history');

    [$status, $login, $readerCookie] = http_test_request(
        $base,
        'auth.php?action=login',
        'POST',
        ['login' => 'reader6@example.test', 'password' => 'ReaderDemo123!']
    );
    http_test_assert($status === 200 && $login['success'] === true, 'active reader logs in over HTTP');
    http_test_assert($readerCookie !== null, 'reader login creates an HTTP session cookie');
    [$status] = http_test_request($base, 'ledger_history.php', 'GET', null, $readerCookie);
    http_test_assert($status === 403, 'authenticated reader cannot access admin loan history');

    [$status] = http_test_request(
        $base,
        'auth.php?action=login',
        'POST',
        ['login' => 'admin_locked', 'password' => 'LibraryDemo123!']
    );
    http_test_assert($status === 401, 'locked admin cannot log in over HTTP');

    [$status, $login, $adminCookie] = http_test_request(
        $base,
        'auth.php?action=login',
        'POST',
        ['login' => 'admin_demo', 'password' => 'LibraryDemo123!']
    );
    http_test_assert($status === 200 && $login['success'] === true, 'active admin logs in over HTTP');
    http_test_assert($adminCookie !== null, 'admin login creates an HTTP session cookie');

    $pdo = db();
    $boundaryDate = $pdo->query(
        'SELECT borrowed_date FROM book_transactions WHERE book_id = 1 AND user_id = 1 LIMIT 1'
    )->fetchColumn();
    $filters = [
        'group_by' => 'book',
        'book_q' => 'Clean Code',
        'user_q' => 'Demo Reader',
        'borrowed_from' => $boundaryDate,
        'borrowed_to' => $boundaryDate,
    ];
    [$status, $summary] = http_test_request(
        $base,
        'ledger_history.php?' . http_build_query($filters, '', '&', PHP_QUERY_RFC3986),
        'GET',
        null,
        $adminCookie
    );
    http_test_assert(
        $status === 200 && $summary['data']['count'] === 1,
        'admin gets one combined-filter summary result on inclusive date boundary'
    );

    $detailQuery = $filters + ['book_id' => $summary['data']['items'][0]['id']];
    [$status, $detail] = http_test_request(
        $base,
        'ledger_history.php?' . http_build_query($detailQuery, '', '&', PHP_QUERY_RFC3986),
        'GET',
        null,
        $adminCookie
    );
    http_test_assert(
        $status === 200
            && $detail['data']['count'] === $summary['data']['items'][0]['loan_count'],
        'detail count matches the filtered summary loan count'
    );

    $invalidRange = [
        'borrowed_from' => (new DateTimeImmutable('today'))->modify('+1 day')->format('Y-m-d'),
        'borrowed_to' => (new DateTimeImmutable('today'))->format('Y-m-d'),
    ];
    [$status] = http_test_request(
        $base,
        'ledger_history.php?' . http_build_query($invalidRange, '', '&', PHP_QUERY_RFC3986),
        'GET',
        null,
        $adminCookie
    );
    http_test_assert($status === 422, 'admin date range rejects from-date after to-date');

    [$status] = http_test_request(
        $base,
        'ledger_history.php?' . http_build_query(
            ['book_q' => "\xFF"],
            '',
            '&',
            PHP_QUERY_RFC3986
        ),
        'GET',
        null,
        $adminCookie
    );
    http_test_assert($status === 422, 'admin filter rejects invalid UTF-8 over HTTP');

    echo "ledger_history_http: PASS\n";
} finally {
    $status = proc_get_status($process);
    if ($status['running']) {
        proc_terminate($process);
    }
    proc_close($process);
    if (is_file($serverLog)) {
        unlink($serverLog);
    }
}
