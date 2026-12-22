<?php
declare(strict_types=1);

/**
 * PHP 8.6: WEB007_TEST_DSN=mysql:... WEB007_TEST_USER=... WEB007_TEST_PASSWORD=...
 * php final-api/tests/upload.php
 * Requires a disposable MySQL DB and proc_open; creates/drops one isolated table.
 * Real multipart requests exercise PHP's upload provenance and filesystem moves.
 * This is a helper fixture, not acceptance of any production caller/Auth endpoint.
 */
function upload_test_db(): PDO
{
    return new PDO((string) getenv('WEB007_TEST_DSN'),
        (string) getenv('WEB007_TEST_USER'), (string) getenv('WEB007_TEST_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

if (PHP_SAPI === 'cli-server') {
    header('Content-Type: application/json');
    if (!getenv('WEB007_TEST_ROOT') || !getenv('WEB007_TEST_TOKEN')
        || !hash_equals((string) getenv('WEB007_TEST_TOKEN'), $_SERVER['HTTP_X_TEST_TOKEN'] ?? '')
        || $_SERVER['REQUEST_METHOD'] !== 'POST' || parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/upload') {
        http_response_code(404);
        echo '{}';
        return;
    }
    require getenv('WEB007_TEST_ROOT') . '/app/common/upload.php';
    try {
        $file = $_FILES['image'] ?? null;
        $kind = $_POST['kind'] ?? 'avatar';
        $required = ($_POST['required'] ?? '') === '1';
        if (($_POST['action'] ?? '') === 'validate') {
            $result = ['extension' => validate_image_upload($file, $kind, $required)];
        } else {
            $db = upload_test_db();
            $table = getenv('WEB007_TEST_TABLE');
            $db->beginTransaction();
            try {
                $old = $db->query("SELECT basename FROM $table WHERE id = 1 FOR UPDATE")->fetchColumn();
                $result = save_image_upload($file, $kind, $old === false ? null : $old,
                    static function (?string $basename) use ($db, $table): array {
                        $statement = $db->prepare("UPDATE $table SET basename = ? WHERE id = 1");
                        $statement->execute([$basename]);
                        if (($_POST['fail'] ?? '') === '1') {
                            $db->rollBack();
                            throw new RuntimeException('test_db_rollback');
                        }
                        $db->commit();
                        return ['basename' => $basename, 'saved' => true];
                    }, $required);
            } catch (Throwable $failure) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $failure;
            }
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    } catch (UploadFailure $failure) {
        http_response_code(422);
        echo json_encode(['error' => $failure->getMessage()], JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        http_response_code(500);
        echo '{"error":"test_save_failed"}';
    }
    return;
}

if (PHP_SAPI !== 'cli' || !str_starts_with((string) getenv('WEB007_TEST_DSN'), 'mysql:')) {
    fwrite(STDERR, "Refusing to run: set WEB007_TEST_DSN to a disposable MySQL database.\n");
    exit(1);
}

function upload_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function upload_test_remove_tree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                upload_test_remove_tree($path . '/' . $entry);
            }
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

$root = sys_get_temp_dir() . '/web007-' . bin2hex(random_bytes(8));
$table = 'web007_upload_' . bin2hex(random_bytes(8));
$server = null;
$db = null;
$exitCode = 0;
try {
    mkdir($root . '/app/common', 0700, true);
    copy(__DIR__ . '/../app/common/upload.php', $root . '/app/common/upload.php');
    require $root . '/app/common/upload.php';
    $db = upload_test_db();
    $db->exec("CREATE TABLE $table (id INT PRIMARY KEY, basename VARCHAR(250) NULL) ENGINE=InnoDB");
    $db->exec("INSERT INTO $table VALUES (1, NULL)");
    putenv('WEB007_TEST_ROOT=' . $root);
    putenv('WEB007_TEST_TABLE=' . $table);
    $token = bin2hex(random_bytes(16));
    putenv('WEB007_TEST_TOKEN=' . $token);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    upload_test_assert($socket !== false, 'Cannot reserve test HTTP port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=3M', '-d', 'post_max_size=4M',
        '-d', 'display_errors=0', '-S', $address, __FILE__],
        [0 => ['pipe', 'r'], 1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']], $pipes);
    upload_test_assert(is_resource($server), 'Cannot start test HTTP server');
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.05);
        if ($probe !== false) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(20000);
    }
    upload_test_assert($ready, 'Test HTTP server did not start');

    $request = static function (?string $bytes, string $name = 'photo.png', array $fields = [],
        string $mime = 'application/octet-stream', string $field = 'image') use ($address, $token): array {
        $boundary = 'web007' . bin2hex(random_bytes(12));
        $body = '';
        foreach ($fields + ['kind' => 'avatar', 'action' => 'save'] as $key => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n";
        }
        if ($bytes !== null) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$name\"\r\n"
                . "Content-Type: $mime\r\n\r\n" . $bytes . "\r\n";
        }
        $body .= "--$boundary--\r\n";
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'ignore_errors' => true, 'timeout' => 3,
            'header' => "Content-Type: multipart/form-data; boundary=$boundary\r\nX-Test-Token: $token\r\n",
            'content' => $body,
        ]]);
        $stream = fopen('http://' . $address . '/upload', 'r', false, $context);
        upload_test_assert($stream !== false, 'Multipart request failed');
        $headers = stream_get_meta_data($stream)['wrapper_data'];
        $response = stream_get_contents($stream);
        fclose($stream);
        preg_match('/^HTTP\/\S+ (\d+)/', $headers[0], $matches);
        return [(int) $matches[1], json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
    };
    // Genuine 1x1 white images, generated with Pillow; no image library required.
    $jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD3+iiigD//2Q==', true);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC', true);
    $gif = base64_decode('R0lGODdhAQABAIEAAP///wAAAAAAAAAAACwAAAAAAQABAAAIBAABBAQAOw==', true);
    $files = static function () use ($root): array {
        $paths = array_merge(glob($root . '/web/avatar/*') ?: [], glob($root . '/web/cover/*') ?: []);
        sort($paths);
        return $paths;
    };
    $current = static fn () => $db->query("SELECT basename FROM $table WHERE id = 1")->fetchColumn();
    $reject = static function (?string $bytes, string $name, string $code, array $fields = [],
        string $field = 'image') use ($request, $files, $current): void {
        $beforeFiles = $files();
        $beforeRow = $current();
        [$status, $response] = $request($bytes, $name, $fields, 'image/png', $field);
        upload_test_assert($status === 422 && ($response['error'] ?? '') === $code, "Expected $code for $name");
        upload_test_assert($files() === $beforeFiles && $current() === $beforeRow, 'Rejected upload changed files/DB');
    };

    [$status, $response] = $request($png, 'photo.png', ['action' => 'validate', 'required' => '1']);
    upload_test_assert($status === 200 && $response['extension'] === 'png', 'Confirmation rejected PNG');
    upload_test_assert(!file_exists($root . '/web') && $current() === null, 'Confirmation wrote files/DB');
    // A configured symlink must not redirect writes outside the storage root.
    mkdir($root . '/outside');
    file_put_contents($root . '/outside/sentinel', 'unchanged');
    symlink($root . '/outside', $root . '/web');
    $reject($png, 'photo.png', 'upload_storage_failed');
    upload_test_assert(file_get_contents($root . '/outside/sentinel') === 'unchanged'
        && count(scandir($root . '/outside')) === 3, 'Storage symlink escaped root');
    unlink($root . '/web');

    foreach (['avatar', 'cover'] as $kind) {
        $db->exec("UPDATE $table SET basename = NULL");
        if (is_dir($root . '/web')) {
            upload_test_remove_tree($root . '/web');
        }
        $formats = ['jpg' => $jpeg, 'jpeg' => $jpeg, 'PNG' => $png];
        if ($kind === 'avatar') {
            $formats['gif'] = $gif;
        }
        $previous = null;
        foreach ($formats as $extension => $bytes) {
            [$status, $response] = $request($bytes, 'photo.' . $extension, ['kind' => $kind]);
            $basename = $response['basename'] ?? '';
            $expectedExtension = in_array($extension, ['jpg', 'jpeg'], true) ? 'jpg' : strtolower($extension);
            upload_test_assert($status === 200 && ($response['saved'] ?? false), "Valid $kind/$extension failed");
            upload_test_assert(preg_match('/^[a-f0-9]{32}\.' . $expectedExtension . '$/D', $basename) === 1,
                'Stored name is not a fresh safe basename');
            $path = $root . '/web/' . $kind . '/' . $basename;
            upload_test_assert($current() === $basename && file_get_contents($path) === $bytes, 'DB/file mismatch');
            upload_test_assert((fileperms($path) & 0777) === 0644, 'Stored file is executable or writable by others');
            if ($previous !== null) {
                upload_test_assert(!file_exists($previous), 'Committed replacement retained old image');
            }
            upload_test_assert($files() === [$path], 'Replacement leaked images');
            $previous = $path;
        }
    }
    $reject($gif, 'photo.gif', 'upload_invalid', ['kind' => 'cover']);
    $db->exec("UPDATE $table SET basename = NULL");
    upload_test_remove_tree($root . '/web');
    $reject(null, 'none', 'upload_required', ['required' => '1']);
    $reject('', 'empty.png', 'upload_invalid');
    $reject($png, 'mismatch.jpg', 'upload_invalid');
    $reject($jpeg, 'mismatch.png', 'upload_invalid');
    $reject('<?php echo \"not an image\";', 'fake.png', 'upload_invalid');
    $reject($png, 'script.php', 'upload_invalid');
    $reject(substr($png, 0, 8), 'truncated.png', 'upload_invalid');
    $reject($png, 'array.png', 'upload_invalid', [], 'image[]');
    $reject($png, 'limited.png', 'upload_too_large', ['MAX_FILE_SIZE' => '1']);
    $reject(str_pad($png, 2 * 1024 * 1024 + 1, "\0"), 'large.png', 'upload_too_large');

    // Exactly 2 MiB is allowed; browser MIME is untrusted and ignored.
    [$status, $response] = $request(str_pad($png, 2 * 1024 * 1024, "\0"), '../../client.PHP.png', [], 'text/plain');
    $old = $response['basename'] ?? '';
    upload_test_assert($status === 200 && preg_match('/^[a-f0-9]{32}\.png$/D', $old) === 1, '2 MiB or safe-name boundary failed');
    $oldPath = $root . '/web/avatar/' . $old;
    $before = $files();
    [$status, $response] = $request(null);
    upload_test_assert($status === 200 && $response['basename'] === $old
        && $current() === $old && $files() === $before, 'Omitted optional file lost old image');
    [$status, $response] = $request(null, 'none', ['fail' => '1']);
    upload_test_assert($status === 500 && $current() === $old && $files() === $before, 'No-file DB rollback changed old image');
    // UPDATE really occurs then rolls back in MySQL; new image alone is removed.
    [$status, $response] = $request($jpeg, 'replacement.jpeg', ['fail' => '1']);
    upload_test_assert($status === 500 && $current() === $old && $files() === $before && is_file($oldPath),
        'DB rollback did not preserve old and remove new');
    [$status, $response] = $request($jpeg, 'replacement.jpeg');
    $new = $response['basename'] ?? '';
    upload_test_assert($status === 200 && $current() === $new && !file_exists($oldPath)
        && is_file($root . '/web/avatar/' . $new), 'Committed replacement lifecycle failed');
    $db->exec("UPDATE $table SET basename = '../sentinel.png'");
    $reject($png, 'photo.png', 'upload_invalid_basename');
    $db->prepare("UPDATE $table SET basename = ?")->execute([$new]);
    foreach (['../outside.png', '..\\outside.png', '/absolute.png', '.hidden.png', "bad\0.png"] as $unsafe) {
        try {
            check_image_basename($unsafe, 'avatar');
            throw new RuntimeException('Unsafe DB basename accepted');
        } catch (UploadFailure $failure) {
            upload_test_assert($failure->getMessage() === 'upload_invalid_basename', 'Unexpected basename error');
        }
    }
    foreach ([UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION] as $errorCode) {
        try {
            validate_image_upload(['error' => $errorCode], 'avatar');
            throw new RuntimeException('PHP upload failure accepted');
        } catch (UploadFailure $failure) {
            upload_test_assert($failure->getMessage() === 'upload_invalid', 'Unexpected PHP upload error');
        }
    }
    $localPath = $root . '/not-uploaded.png';
    file_put_contents($localPath, $png);
    try {
        validate_image_upload(['error' => UPLOAD_ERR_OK, 'name' => 'local.png', 'tmp_name' => $localPath, 'size' => strlen($png)], 'avatar');
        throw new RuntimeException('Non-HTTP local file accepted');
    } catch (UploadFailure $failure) {
        upload_test_assert($failure->getMessage() === 'upload_invalid' && is_file($localPath), 'Upload provenance check failed');
    }
    remove_uploaded_image($new, 'avatar');
    upload_test_assert($files() === [], 'Explicit deletion left image behind');
    $db->exec("UPDATE $table SET basename = NULL");
    [$status, $response] = $request($png, 'initial.png', ['fail' => '1']);
    upload_test_assert($status === 500 && $current() === null && $files() === [], 'Failed initial save leaked an image');
    [$status, $response] = $request(null);
    upload_test_assert($status === 200 && $response['basename'] === null
        && $current() === null && $files() === [], 'Optional initial image must stay null');
    $reject('', '', 'upload_required', ['required' => '1']);
    // Cleanup failure after commit is logged, never turned into deletion of new.
    symlink($root . '/outside/sentinel', $root . '/web/avatar/old.png');
    $db->exec("UPDATE $table SET basename = 'old.png'");
    [$status, $response] = $request($png);
    $committed = $response['basename'] ?? '';
    upload_test_assert($status === 200 && $current() === $committed
        && is_file($root . '/web/avatar/' . $committed)
        && is_link($root . '/web/avatar/old.png')
        && file_get_contents($root . '/outside/sentinel') === 'unchanged', 'Post-commit cleanup lost committed data');
    upload_test_assert(str_contains(file_get_contents($root . '/server.log'), 'upload_cleanup_failed'),
        'Cleanup failure was not reported');
    unlink($root . '/web/avatar/old.png');
    remove_uploaded_image($committed, 'avatar');
    fwrite(STDOUT, "PASS: real multipart JPG/JPEG/PNG/GIF, MIME/extension, 2 MiB boundary, safe names/provenance, confirmation, MySQL commit/rollback and image cleanup.\n");
} catch (Throwable $failure) {
    fwrite(STDERR, 'FAIL: ' . ($failure instanceof PDOException ? 'Disposable MySQL operation failed' : $failure->getMessage()) . "\n");
    $exitCode = 1;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($db instanceof PDO) {
        $db->exec("DROP TABLE IF EXISTS $table");
    }
    foreach (['WEB007_TEST_ROOT', 'WEB007_TEST_TABLE', 'WEB007_TEST_TOKEN'] as $key) {
        putenv($key);
    }
    if (is_dir($root)) {
        upload_test_remove_tree($root);
    }
}
exit($exitCode);
