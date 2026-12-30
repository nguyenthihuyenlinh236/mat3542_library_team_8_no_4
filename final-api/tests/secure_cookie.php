<?php
declare(strict_types=1);

// Only the disposable loopback server may expose the test probe.
if (PHP_SAPI !== 'cli') {
    exit;
}

function cookie_case(int $ini, string $https, bool $expected, bool $spoof = false): bool
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $probe = tempnam(sys_get_temp_dir(), 'auth-test-');
    file_put_contents($probe, '<?php require ' . var_export(__DIR__ . '/../app/common/auth.php', true) . ";\n"
        . ($https === 'absent' ? '' : "\$_SERVER['HTTPS'] = '$https';\n") . <<<'PROBE'
start_auth_session();
$params = session_get_cookie_params();
$strict = (bool) ini_get('session.use_strict_mode');
$only = (bool) ini_get('session.use_only_cookies');
if (isset($_GET['logout'])) {
    destroy_auth_session();
}
echo json_encode([$params, $strict, $only]);
PROBE);
    $server = proc_open([
        PHP_BINARY, '-c', dirname(__DIR__, 2) . '/runtime/php.ini',
        '-d', "session.cookie_secure=$ini", '-S', $address, $probe,
    ], [], $pipes, null, ['PATH' => getenv('PATH')]);
    try {
        for ($i = 0; $i < 100; $i++) {
            if ($ready = @stream_socket_client("tcp://$address", $errno, $error, 0.1)) {
                fclose($ready);
                break;
            }
            usleep(20000);
        }
        $headers = $spoof ? ['Forwarded: proto=https', 'X-Forwarded-Proto: https'] : [];
        foreach (['issue' => '/', 'expire' => '/?logout'] as $step => $path) {
            $context = stream_context_create(['http' => ['header' => $headers, 'timeout' => 3]]);
            $body = file_get_contents("http://$address$path", false, $context);
            [$params, $strict, $only] = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            $cookies = preg_grep('/^Set-Cookie: /i', http_get_last_response_headers());
            if (count($cookies) !== 1) {
                throw new RuntimeException("Expected one cookie at $step");
            }
            $parts = explode('; ', substr(reset($cookies), 12));
            $headers[] = 'Cookie: ' . array_shift($parts);
            $attrs = array_map('strtolower', $parts);
            $secure = in_array('secure', $attrs, true);
            printf("ini=%d HTTPS=%s spoof=%d %s params=%d HTTP=%d expected=%d\n",
                $ini, $https, $spoof, $step, $params['secure'], $secure, $expected);
            if (!$strict || !$only || !$params['httponly'] || $params['path'] !== '/'
                || $params['samesite'] !== 'Lax' || $params['secure'] !== $expected
                || $secure !== $expected || array_diff(['httponly', 'path=/', 'samesite=lax'], $attrs)
                || in_array('max-age=0', $attrs, true) !== ($step === 'expire')) {
                return false;
            }
        }
        return true;
    } finally {
        proc_terminate($server);
        proc_close($server);
        unlink($probe);
    }
}

$ok = true;
foreach ([0, 1] as $ini) {
    foreach (['absent', 'off', 'on'] as $https) {
        $ok = cookie_case($ini, $https, $ini === 1 || $https === 'on') && $ok;
    }
}
exit(cookie_case(0, 'absent', false, true) && $ok ? 0 : 1);
