<?php
declare(strict_types=1);

function public_registration_url(string $setting): string
{
    $base = rtrim((string) getenv($setting), '/');
    $parts = parse_url($base);
    $loopback = in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true);
    if (!filter_var($base, FILTER_VALIDATE_URL)
        || array_intersect(['query', 'fragment', 'user', 'pass'], array_keys($parts ?: []))
        || !in_array($parts['scheme'] ?? '', $loopback ? ['http', 'https'] : ['https'], true)) {
        throw new ApiException(503, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
    }
    return $base;
}

function activation_frontend(): string
{
    $origin = public_registration_url('PUBLIC_APP_URL');
    if (!in_array($origin, cors_allowed_origins(), true)) {
        throw new ApiException(503, 'Chưa cấu hình trang kết quả kích hoạt.');
    }
    return $origin;
}

function activation_url(): string
{
    return public_registration_url('PUBLIC_API_BASE_URL') . '/user/activate.php';
}
