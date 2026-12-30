<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../app/controller/profile.php';

function invalid_profile(callable $call, ?string $field = null): void
{
    try {
        $call();
    } catch (ApiException $error) {
        if ($error->status === 422 && (!$field || isset($error->errors[$field]))) {
            return;
        }
        throw $error;
    }
    throw new RuntimeException('Invalid profile accepted');
}

foreach (['', " \t\n", "\u{00A0}", [], "\xff", "a\0b", str_repeat('Đ', 101)] as $name) {
    invalid_profile(fn() => profile_name(['name' => $name], null), 'name');
}
foreach (['id', 'email', 'status', 'user_code', 'type', 'avatar', 'password'] as $key) {
    invalid_profile(fn() => profile_name(['name' => 'Reader', $key => '1'], null));
}
$name = str_repeat('Đ', 100);
if (profile_name(['name' => " $name "], null) !== $name) {
    throw new RuntimeException('Name boundary');
}
$valid = ['current_password' => 'Current1', 'new_password' => 'NewCode2', 'password_confirmation' => 'NewCode2'];
foreach (array_keys($valid) as $key) {
    foreach (['', [], "\xff", "a\0b"] as $bad) {
        invalid_profile(fn() => profile_passwords([$key => $bad] + $valid), $key);
    }
}
invalid_profile(fn() => profile_passwords(['password_confirmation' => 'other'] + $valid), 'password_confirmation');
invalid_profile(fn() => profile_passwords(['user_id' => '5'] + $valid));
foreach (['12345678', 'abcdefgh', 'a123456', str_repeat('漢', 32) . '1'] as $bad) {
    invalid_profile(fn() => profile_passwords(['new_password' => $bad] + $valid), 'new_password');
}
foreach (['a1234567', str_repeat('漢', 23) . 'AB1', str_repeat('漢', 24) . '1', str_repeat('漢', 31) . '1'] as $next) {
    profile_passwords(['new_password' => $next, 'password_confirmation' => $next] + $valid);
}
echo "PASS No16 field types, allowlists, UTF-8, lengths and password confirmation\n";
