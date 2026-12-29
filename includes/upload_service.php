<?php
declare(strict_types=1);

/**
 * Protected file upload service (SRS Section 19).
 * Validates extension, finfo MIME type, size limit, stores under safe UUID filename,
 * and records metadata in `uploaded_files`.
 */

const SAFE_MIME_MAP = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/octet-stream', 'application/CDFV2'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'odt'  => ['application/vnd.oasis.opendocument.text', 'application/zip'],
    'txt'  => ['text/plain'],
    'rtf'  => ['application/rtf', 'text/rtf', 'text/plain'],
    'csv'  => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'webp' => ['image/webp'],
    'svg'  => [], // Explicitly disallowed for XSS safety
];

/**
 * @param array<string, mixed> $file $_FILES entry
 * @param array<int, string>|null $allowedExts
 * @return array{ok:bool, file_id?:int, error?:string, stored_name?:string}
 */
function handle_secure_upload(
    array $file,
    string $storageArea,
    int $uploadedByUserId,
    ?array $allowedExts = null,
    ?int $maxBytes = null
): array {
    if (!array_key_exists($storageArea, UPLOAD_SUBDIRS)) {
        return ['ok' => false, 'error' => 'Invalid upload storage target.'];
    }

    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => upload_error_message($err)];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Uploaded file could not be verified.'];
    }

    $maxSize = $maxBytes ?? (int) setting('max_upload_size_bytes', '10485760');
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxSize) {
        $mb = round($maxSize / 1048576, 1);
        return ['ok' => false, 'error' => "File size must be between 1 byte and {$mb} MB."];
    }

    $originalName = basename((string) ($file['name'] ?? 'file'));
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if ($allowedExts === null) {
        $configured = setting('allowed_upload_extensions', 'pdf,doc,docx,txt,rtf,odt,png,jpg,jpeg');
        $allowedExts = array_values(array_filter(array_map('trim', explode(',', strtolower($configured)))));
    }

    if ($ext === '' || !in_array($ext, $allowedExts, true) || empty(SAFE_MIME_MAP[$ext])) {
        return ['ok' => false, 'error' => 'File type ".' . $ext . '" is not permitted. Allowed: ' . implode(', ', $allowedExts)];
    }

    // Disallow dangerous double extensions like shell.php.jpg
    $lowerOrig = strtolower($originalName);
    if (preg_match('/\.(php|phtml|php\d|phar|cgi|pl|py|sh|exe|js|html?|svg)\./i', $lowerOrig)) {
        return ['ok' => false, 'error' => 'Filename contains a disallowed executable extension.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string) $finfo->file($tmpPath);
    if (!in_array($detectedMime, SAFE_MIME_MAP[$ext], true)) {
        return ['ok' => false, 'error' => 'File content MIME type (' . $detectedMime . ') does not match extension ".' . $ext . '".'];
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $relDir = UPLOAD_SUBDIRS[$storageArea];
    $absDir = APP_ROOT . '/' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0750, true) && !is_dir($absDir)) {
        return ['ok' => false, 'error' => 'Upload storage directory could not be prepared.'];
    }

    $destPath = $absDir . '/' . $storedName;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded file securely.'];
    }
    @chmod($destPath, 0640);

    $hash = hash_file('sha256', $destPath) ?: '';
    $relPath = $relDir . '/' . $storedName;

    $stmt = db()->prepare(
        'INSERT INTO uploaded_files
         (storage_area, original_name, stored_name, relative_path, mime_type, extension, file_size, sha256_hash, uploaded_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $storageArea,
        mb_substr($originalName, 0, 255),
        $storedName,
        $relPath,
        $detectedMime,
        $ext,
        $size,
        $hash,
        $uploadedByUserId > 0 ? $uploadedByUserId : null,
        utc_now(),
    ]);

    return [
        'ok'          => true,
        'file_id'     => (int) db()->lastInsertId(),
        'stored_name' => $storedName,
    ];
}

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the allowed size limit.',
        UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded. Please try again.',
        UPLOAD_ERR_NO_FILE => 'No file was selected for upload.',
        default => 'File upload failed (error code ' . $code . ').',
    };
}
