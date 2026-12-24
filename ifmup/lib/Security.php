<?php
declare(strict_types=1);

/**
 * iFmup OWASP Top 10 Security Helpers
 * Compatible with PHP 7.4 - 8.4
 */

if (!defined('IFMUP_INTERNAL')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

function ifmup_str_starts_with(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }
    return strncmp($haystack, $needle, strlen($needle)) === 0;
}

function ifmup_str_contains(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }
    return strpos($haystack, $needle) !== false;
}

function ifmup_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['REQUEST_SCHEME']) && strtolower((string)$_SERVER['REQUEST_SCHEME']) === 'https') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0]);
        if (strtolower($proto) === 'https') {
            return true;
        }
    }
    return false;
}

function ifmup_get_safe_host(): string
{
    $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    if ($rawHost !== '' && preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $rawHost)) {
        return $rawHost;
    }
    return 'localhost';
}

function ifmup_get_csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function ifmup_send_security_headers(bool $isJson = false): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if ($isJson) {
        header('Content-Type: application/json; charset=UTF-8');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'");
        return;
    }

    $nonce = ifmup_get_csp_nonce();
    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'nonce-{$nonce}'",
        "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com",
        "font-src 'self' https://cdnjs.cloudflare.com data:",
        "img-src 'self' https: http: data: blob:",
        "media-src 'self' https: http: blob:",
        "connect-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ]);
    header("Content-Security-Policy: {$csp}");
}

function ifmup_security_log(string $event, array $context = []): void
{
    $safe = [];
    foreach ($context as $k => $v) {
        $key = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)$k);
        if (stripos($key, 'token') !== false || stripos($key, 'secret') !== false || stripos($key, 'pass') !== false) {
            continue;
        }
        $val = is_scalar($v) ? (string)$v : json_encode($v);
        $val = str_replace(["\r", "\n"], ' ', substr((string)$val, 0, 200));
        $safe[] = "{$key}={$val}";
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    error_log('[iFmup Security] event=' . $event . ' ip=' . $ip . (empty($safe) ? '' : ' ' . implode(' ', $safe)));
}

function ifmup_sanitize_name_component(string $name, bool $isFilename = false): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = trim(mb_strtolower($name, 'UTF-8'));
    $name = str_replace(' ', '_', $name);
    $pattern = $isFilename ? '/[^a-z0-9_.-]/' : '/[^a-z0-9_-]/';
    $name = (string)preg_replace($pattern, '', $name);
    $name = (string)preg_replace('/_{2,}/', '_', $name);
    if ($isFilename) {
        $name = (string)preg_replace('/\.{2,}/', '.', $name);
    }
    $name = trim($name, '_.-');

    if ($name === '' || $name === '.' || $name === '..') {
        return 'invalid_' . bin2hex(random_bytes(3));
    }

    if ($isFilename) {
        $parts = explode('.', $name);
        if (count($parts) > 1) {
            $ext = array_pop($parts);
            $base = implode('_', $parts);
            if ($base === '') {
                $base = 'unnamed_file';
            }
            $name = substr($base, 0, 120) . '.' . $ext;
        } else {
            return 'invalid_file_' . bin2hex(random_bytes(3));
        }
    } else {
        $name = substr($name, 0, 80);
    }

    return $name;
}

function ifmup_resolve_safe_path(
    string $absoluteBaseDir,
    string $relativeUserPath,
    bool $mustExist = true,
    bool $isDirOnlyCheck = false
): ?string {
    $realBaseDir = realpath($absoluteBaseDir);
    if ($realBaseDir === false || is_link($absoluteBaseDir)) {
        return null;
    }

    $trimmedRelative = trim($relativeUserPath, "/\\ \t\n\r\0\x0B");
    if ($trimmedRelative === '') {
        if ($mustExist && $isDirOnlyCheck && !is_dir($realBaseDir)) {
            return null;
        }
        return $realBaseDir;
    }

    $parts = explode('/', str_replace('\\', '/', $trimmedRelative));
    $safeParts = [];
    foreach ($parts as $part) {
        if ($part === '' || $part === '.') {
            continue;
        }
        if ($part === '..') {
            return null;
        }
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $part)) {
            return null;
        }
        $safeParts[] = $part;
    }

    if (empty($safeParts)) {
        return $realBaseDir;
    }

    $fullCandidatePath = $realBaseDir . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $safeParts);

    if ($mustExist) {
        if (is_link($fullCandidatePath)) {
            return null;
        }
        $realFullPath = realpath($fullCandidatePath);
        if ($realFullPath === false) {
            return null;
        }
        $isInside = ($realFullPath === $realBaseDir)
            || ifmup_str_starts_with($realFullPath, $realBaseDir . DIRECTORY_SEPARATOR);
        if (!$isInside) {
            return null;
        }
        if ($isDirOnlyCheck && !is_dir($realFullPath)) {
            return null;
        }
        return $realFullPath;
    }

    $parentDirOfCandidate = dirname($fullCandidatePath);
    $realParentDir = realpath($parentDirOfCandidate);
    if ($realParentDir === false || is_link($parentDirOfCandidate)) {
        return null;
    }
    $isParentInside = ($realParentDir === $realBaseDir)
        || ifmup_str_starts_with($realParentDir, $realBaseDir . DIRECTORY_SEPARATOR);
    if (!$isParentInside) {
        return null;
    }
    $base = basename($fullCandidatePath);
    if ($base === '.' || $base === '..' || is_link($fullCandidatePath)) {
        return null;
    }
    return $realParentDir . DIRECTORY_SEPARATOR . $base;
}

function ifmup_is_valid_chunk_uuid(string $uuid): bool
{
    return (bool)preg_match('/^[a-zA-Z0-9_-]{8,80}$/', $uuid);
}

function ifmup_user_chunk_prefix(string $userContext): string
{
    return 'u_' . substr(hash('sha256', $userContext), 0, 12) . '_';
}

function ifmup_user_chunk_dir(string $tempBaseDir, string $userContext, string $uniqueFileId): ?string
{
    if (!ifmup_is_valid_chunk_uuid($uniqueFileId)) {
        return null;
    }
    $prefix = ifmup_user_chunk_prefix($userContext);
    $jobHash = substr(hash('sha256', $userContext . '|' . $uniqueFileId), 0, 24);
    return rtrim($tempBaseDir, '/\\') . DIRECTORY_SEPARATOR . $prefix . $jobHash;
}

function ifmup_allowed_mime_map(): array
{
    return [
        // Images
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png'  => ['image/png', 'image/x-png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif', 'application/octet-stream'],
        // Video
        'mp4'  => ['video/mp4', 'application/mp4'],
        'webm' => ['video/webm'],
        'ogg'  => ['video/ogg', 'audio/ogg', 'application/ogg'],
        'mov'  => ['video/quicktime'],
        'avi'  => ['video/x-msvideo', 'video/avi', 'video/msvideo'],
        // Audio
        'mp3'  => ['audio/mpeg', 'audio/mp3'],
        'wav'  => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
        'wma'  => ['audio/x-ms-wma', 'video/x-ms-asf'],
        'm4a'  => ['audio/x-m4a', 'audio/mp4', 'video/mp4'],
        'aac'  => ['audio/aac', 'audio/x-aac', 'audio/adts'],
        // Documents
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/CDFV2'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'xml'  => ['application/xml', 'text/xml', 'text/plain'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
        'rar'  => ['application/x-rar-compressed', 'application/x-rar', 'application/vnd.rar'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv'],
    ];
}

function ifmup_validate_file_content(string $filePath, string $extension, bool $imagesOnly = false): array
{
    $ext = strtolower($extension);
    $imageExts = defined('ALLOWED_IMAGE_EXTS') ? ALLOWED_IMAGE_EXTS : ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];
    $allExts = defined('ALLOWED_ALL_EXTS') ? ALLOWED_ALL_EXTS : array_keys(ifmup_allowed_mime_map());

    if ($imagesOnly && !in_array($ext, $imageExts, true)) {
        return ['ok' => false, 'error_key' => 'err_only_images_allowed', 'detected_mime' => ''];
    }
    if (!in_array($ext, $allExts, true)) {
        return ['ok' => false, 'error_key' => 'err_file_type_not_allowed', 'detected_mime' => ''];
    }
    if (!is_file($filePath) || !is_readable($filePath)) {
        return ['ok' => false, 'error_key' => 'err_file_unreadable', 'detected_mime' => ''];
    }

    // Reject PHP executable tags inside text/document/header chunks
    $head = (string)file_get_contents($filePath, false, null, 0, 8192);
    $isTextLike = in_array($ext, ['txt', 'csv', 'xml'], true);
    if ($isTextLike) {
        $fullScan = (filesize($filePath) <= 2 * 1024 * 1024) ? (string)file_get_contents($filePath) : $head;
        if (preg_match('/<\?(?:php|=)/i', $fullScan)) {
            return ['ok' => false, 'error_key' => 'err_malicious_payload', 'detected_mime' => 'text/x-php'];
        }
    } elseif (preg_match('/<\?php\b/i', $head)) {
        return ['ok' => false, 'error_key' => 'err_malicious_payload', 'detected_mime' => 'text/x-php'];
    }

    $detectedMime = '';
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = @finfo_file($finfo, $filePath);
            @finfo_close($finfo);
            if (is_string($mime)) {
                $detectedMime = strtolower(trim($mime));
            }
        }
    }

    $blockedMimes = [
        'text/x-php',
        'application/x-httpd-php',
        'application/x-php',
        'text/html',
        'application/javascript',
        'application/x-executable',
        'application/x-dosexec',
        'application/x-sh',
        'image/svg+xml',
    ];
    if ($detectedMime !== '' && in_array($detectedMime, $blockedMimes, true)) {
        return ['ok' => false, 'error_key' => 'err_file_mime_mismatch', 'detected_mime' => $detectedMime];
    }

    $mimeMap = ifmup_allowed_mime_map();
    if ($detectedMime !== '' && isset($mimeMap[$ext])) {
        $allowedForExt = array_map('strtolower', $mimeMap[$ext]);
        if (!in_array($detectedMime, $allowedForExt, true)) {
            return ['ok' => false, 'error_key' => 'err_file_mime_mismatch', 'detected_mime' => $detectedMime];
        }
    }

    if (in_array($ext, $imageExts, true) && $ext !== 'avif') {
        $imgInfo = @getimagesize($filePath);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return ['ok' => false, 'error_key' => 'err_invalid_image_file', 'detected_mime' => $detectedMime];
        }
    }

    return ['ok' => true, 'error_key' => '', 'detected_mime' => $detectedMime];
}

function ifmup_ensure_upload_dir_htaccess(string $dirPath): void
{
    if (!is_dir($dirPath) || !is_writable($dirPath)) {
        return;
    }
    $htaccessPath = rtrim($dirPath, '/\\') . DIRECTORY_SEPARATOR . '.htaccess';
    if (file_exists($htaccessPath)) {
        return;
    }
    $rules = "# iFmup upload hardening\n"
        . "Options -Indexes\n"
        . "<FilesMatch \"\\.(php|phtml|php[3-8]|phar|pl|py|jsp|asp|aspx|cgi|sh|shtml)$\">\n"
        . "    <IfModule mod_authz_core.c>\n"
        . "        Require all denied\n"
        . "    </IfModule>\n"
        . "    <IfModule !mod_authz_core.c>\n"
        . "        Order deny,allow\n"
        . "        Deny from all\n"
        . "    </IfModule>\n"
        . "</FilesMatch>\n";
    @file_put_contents($htaccessPath, $rules, LOCK_EX);
}

function ifmup_issue_csrf_cookie(string $cookieName = 'csrf_form_token_fu'): string
{
    $token = bin2hex(random_bytes(32));
    if (!headers_sent() && PHP_SAPI !== 'cli') {
        $scriptDir = dirname((string)($_SERVER['PHP_SELF'] ?? '/'));
        $cookiePath = ($scriptDir === '' || $scriptDir === '.' || $scriptDir === '\\') ? '/' : str_replace('\\', '/', $scriptDir);
        setcookie($cookieName, $token, [
            'expires'  => time() + 7200,
            'path'     => $cookiePath,
            'secure'   => ifmup_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    return $token;
}

function ifmup_verify_csrf(string $tokenFromField, string $cookieName = 'csrf_form_token_fu'): bool
{
    $tokenFromCookie = (string)($_COOKIE[$cookieName] ?? '');
    if ($tokenFromField === '' || $tokenFromCookie === '') {
        return false;
    }
    return hash_equals($tokenFromCookie, $tokenFromField);
}
