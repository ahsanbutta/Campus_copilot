<?php
// ============================================================
// Campus Copilot — includes/upload.php
// Safe file upload validation helper (size, error code,
// extension allowlist, and finfo MIME verification).
// ============================================================

/**
 * Validate an uploaded file against strict allowlists.
 * @return array{ok:bool, error:string, ext:string, mime:string, size:int}
 */
function validate_uploaded_file($file, $allowedExts = ['txt', 'csv'], $allowedMimes = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'], $maxBytes = 2097152)
{
    if (empty($file) || !is_array($file) || !isset($file['error'])) {
        return ['ok' => false, 'error' => 'No file uploaded.', 'ext' => '', 'mime' => '', 'size' => 0];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed (error code ' . (int) $file['error'] . ').', 'ext' => '', 'mime' => '', 'size' => 0];
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Invalid upload source.', 'ext' => '', 'mime' => '', 'size' => 0];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $mb = round($maxBytes / 1048576, 1);
        return ['ok' => false, 'error' => "File size must be between 1 byte and {$mb} MB.", 'ext' => '', 'mime' => '', 'size' => $size];
    }
    $origName = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Unsupported file extension. Allowed: ' . implode(', ', $allowedExts) . '.', 'ext' => $ext, 'mime' => '', 'size' => $size];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    }
    if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => "Disallowed file content type ({$mime}).", 'ext' => $ext, 'mime' => $mime, 'size' => $size];
    }
    return ['ok' => true, 'error' => '', 'ext' => $ext, 'mime' => $mime, 'size' => $size];
}
