<?php
declare(strict_types=1);

final class UploadFailure extends RuntimeException
{
}

/** Fixed field names from the multipart contract; never accept a client path. */
function image_upload_directory(string $kind): string
{
    if (!in_array($kind, ['avatar', 'cover'], true)) {
        throw new InvalidArgumentException('upload_invalid_kind');
    }
    return dirname(__DIR__, 2) . '/web/' . $kind;
}

/**
 * Validate one $_FILES entry without moving it or writing anything.
 * Returns the canonical extension (jpeg becomes jpg), or null for no selection.
 * UploadFailure contains only a fixed code, suitable for mapping to the field.
 * Missing/UPLOAD_ERR_NO_FILE is allowed only when $required is false.
 */
function validate_image_upload(?array $file, string $kind, bool $required = false): ?string
{
    image_upload_directory($kind);
    if ($file === null || ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new UploadFailure('upload_required');
        }
        return null;
    }
    if (!isset($file['error']) || !is_int($file['error'])) {
        throw new UploadFailure('upload_invalid');
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new UploadFailure('upload_too_large');
    }
    if ($file['error'] !== UPLOAD_ERR_OK
        || !isset($file['name'], $file['tmp_name'], $file['size'])
        || !is_string($file['name']) || !is_string($file['tmp_name'])
        || !is_int($file['size'])
        || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $file['name'])
        || !is_uploaded_file($file['tmp_name'])) {
        throw new UploadFailure('upload_invalid');
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    if ($kind === 'avatar') {
        $mimes['gif'] = 'image/gif';
    }
    if (!isset($mimes[$extension])) {
        throw new UploadFailure('upload_invalid');
    }
    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1 || $size !== $file['size']) {
        throw new UploadFailure('upload_invalid');
    }
    if ($size > 2 * 1024 * 1024) {
        throw new UploadFailure('upload_too_large');
    }
    // Ignore the browser's Content-Type. A MIME header alone is not an image.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $image = @getimagesize($file['tmp_name']);
    if ($mime !== $mimes[$extension] || $image === false
        || ($image['mime'] ?? null) !== $mime) {
        throw new UploadFailure('upload_invalid');
    }
    return $extension === 'jpeg' ? 'jpg' : $extension;
}

/** Reject paths even when the basename came from a DB row rather than a form. */
function check_image_basename(string $basename, string $kind): void
{
    image_upload_directory($kind);
    if ($basename === '' || $basename[0] === '.'
        || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $basename)
        || !in_array(strtolower(pathinfo($basename, PATHINFO_EXTENSION)),
            $kind === 'avatar' ? ['jpg', 'jpeg', 'png', 'gif'] : ['jpg', 'jpeg', 'png'], true)) {
        throw new UploadFailure('upload_invalid_basename');
    }
}

/** Delete only an image basename in its fixed directory, never follow symlinks. */
function remove_uploaded_image(string $basename, string $kind): void
{
    check_image_basename($basename, $kind);
    $directory = image_upload_directory($kind);
    $path = $directory . '/' . $basename;
    if (is_link(dirname($directory)) || is_link($directory) || is_link($path)
        || (file_exists($path) && (!is_file($path) || !@unlink($path)))) {
        throw new UploadFailure('upload_cleanup_failed');
    }
}

/**
 * Final-save interface for #13 and other multipart callers:
 * save_image_upload($_FILES['avatar'] ?? null, 'avatar', $oldBasename, $persist, true).
 * $persist(?string $basename) MUST save only the basename, commit its DB transaction
 * before returning, and roll back before throwing. Its result is returned unchanged.
 * Do not wrap this in an outer transaction that may subsequently roll back.
 * Read/lock the current old basename server-side; never take it from the request.
 * Call validate_image_upload() at confirmation; this function revalidates at save.
 * Auth/CSRF, non-file validation, row locking and DB transactions belong to caller.
 * No selection preserves old (null/empty means no image). Failed DB save removes
 * only the new file; committed replacement removes only old. Cleanup failure logs
 * a fixed code for operational repair, never removes a committed new image.
 * Stored names have fixed image extensions and mode 0644, never client filenames.
 * The web server must serve web/avatar and web/cover as static, non-executable data.
 */
function save_image_upload(
    ?array $file,
    string $kind,
    ?string $oldBasename,
    callable $persist,
    bool $required = false
): mixed {
    $extension = validate_image_upload($file, $kind, $required);
    $oldBasename = $oldBasename === '' ? null : $oldBasename;
    if ($oldBasename !== null) {
        check_image_basename($oldBasename, $kind);
    }
    if ($extension === null) {
        return $persist($oldBasename);
    }

    $directory = image_upload_directory($kind);
    $web = dirname($directory);
    if (is_link($web) || is_link($directory)
        || (!is_dir($web) && !@mkdir($web, 0755) && !is_dir($web))
        || (!is_dir($directory) && !@mkdir($directory, 0755) && !is_dir($directory))) {
        throw new UploadFailure('upload_storage_failed');
    }
    $basename = bin2hex(random_bytes(16)) . '.' . $extension;
    $path = $directory . '/' . $basename;
    // Reserve exclusively before move_uploaded_file (which otherwise overwrites).
    $reserved = @fopen($path, 'x+b');
    if ($reserved === false) {
        throw new UploadFailure('upload_storage_failed');
    }
    fclose($reserved);
    try {
        if (!@move_uploaded_file($file['tmp_name'], $path) || !@chmod($path, 0644)) {
            throw new UploadFailure('upload_storage_failed');
        }
        $result = $persist($basename);
    } catch (Throwable $failure) {
        try {
            remove_uploaded_image($basename, $kind);
        } catch (UploadFailure) {
            error_log('upload_cleanup_failed');
        }
        throw $failure;
    }
    // Outside the catch: a cleanup error must not unlink a committed new file.
    if ($oldBasename !== null && $oldBasename !== $basename) {
        try {
            remove_uploaded_image($oldBasename, $kind);
        } catch (UploadFailure) {
            error_log('upload_cleanup_failed');
        }
    }
    return $result;
}
