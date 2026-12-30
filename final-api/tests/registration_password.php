<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/controller/user/register.php';

$expectMissing = ($argv[1] ?? '') === '--expect-missing';
$available = defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true);
if ($available === $expectMissing) {
    throw new RuntimeException('Unexpected Argon2id capability. See docs/RUNTIME.md.');
}

foreach ([
    8 => 'Reader12',
    16 => str_repeat('ệ', 4) . 'abc1',
    72 => str_repeat('ệ', 23) . 'AB1',
    73 => str_repeat('ệ', 24) . '1',
    86 => str_repeat('ệ', 28) . 'A1',
    94 => str_repeat('ệ', 31) . '1',
] as $bytes => $password) {
    $input = [
        'email' => 'reader@example.invalid', 'name' => 'Reader',
        'password' => $password, 'password_confirmation' => $password,
    ];
    $long = $bytes > 72;
    if (strlen($password) !== $bytes) {
        throw new RuntimeException('Invalid boundary fixture');
    }
    if ($long && $expectMissing) {
        foreach ([
            fn() => registration_fields($input, null),
            fn() => RegistrationModel::hashPassword($password),
        ] as $operation) {
            try {
                $operation();
                throw new RuntimeException('Missing capability accepted');
            } catch (ApiException $error) {
                if ($error->status !== 503) {
                    throw $error;
                }
            }
        }
        continue;
    }
    [, , $validated] = registration_fields($input, null);
    $hash = RegistrationModel::hashPassword($validated);
    if (password_get_info($hash)['algoName'] !== ($long ? 'argon2id' : 'bcrypt')
        || strlen($hash) > 255 || !password_verify($password, $hash)
        || password_verify(substr($password, 0, -1) . '3', $hash)) {
        throw new RuntimeException("Password regression at $bytes bytes");
    }
}
echo "PASS registration validation and hashing at 8/16/72/73/86/94 bytes\n";
