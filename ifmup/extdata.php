<?php
declare(strict_types=1);

/**
 * iFmup Bootstrapper & Intelligent Environment Adapter
 * Auto-detects Dim Works Kernel (DWK) vs Standalone PHP environments.
 */

if (!defined('IFMUP_INTERNAL')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

define('IFMUP_VERSION', '4.0.0');
define('IFMUP_RELEASE_DATE', '2026-12-24');

require_once __DIR__ . '/lib/Security.php';
require_once __DIR__ . '/lib/TokenHelper.php';
require_once __DIR__ . '/lib/I18n.php';

/**
 * Load merged configuration from config.example.php -> config.php -> environment vars.
 */
function ifmup_load_config(): array
{
    $defaults = require __DIR__ . '/config/config.example.php';
    $userConfigFile = __DIR__ . '/config/config.php';
    if (is_file($userConfigFile)) {
        $custom = require $userConfigFile;
        if (is_array($custom)) {
            $defaults = array_merge($defaults, $custom);
        }
    }

    $envMap = [
        'IFMUP_MODE'                 => 'integration_mode',
        'IFMUP_SECRET_KEY'           => 'secret_key',
        'IFMUP_DEFAULT_LANG'         => 'default_lang',
        'IFMUP_UPLOADS_PATH'         => 'uploads_base_path',
        'IFMUP_UPLOADS_URL'          => 'uploads_base_url',
        'IFMUP_USER_SUBDIR'          => 'user_galleries_subdir',
        'IFMUP_GENERAL_SUBDIR'       => 'general_gallery_subdir',
        'IFMUP_ALLOW_GENERAL_DELETE' => 'allow_general_file_delete',
    ];
    foreach ($envMap as $envKey => $cfgKey) {
        $envVal = getenv($envKey);
        if ($envVal !== false && $envVal !== '') {
            if ($cfgKey === 'allow_general_file_delete') {
                $defaults[$cfgKey] = in_array(strtolower($envVal), ['1', 'true', 'yes'], true);
            } else {
                $defaults[$cfgKey] = $envVal;
            }
        }
    }

    return $defaults;
}

/**
 * Smart integration mode detection: Dim Works Kernel vs Standalone.
 */
function ifmup_detect_integration_mode(array $config): array
{
    $requested = strtolower((string)($config['integration_mode'] ?? 'auto'));
    $dwkCandidateRoot = str_replace('\\', '/', dirname(__DIR__, 6));
    $looksLikeDwk = is_file($dwkCandidateRoot . '/index.php')
        && is_file($dwkCandidateRoot . '/config.php')
        && is_dir($dwkCandidateRoot . '/incspt')
        && is_dir($dwkCandidateRoot . '/modulos');

    if ($requested === 'dwk') {
        return ['mode' => 'dwk', 'dwk_root' => $dwkCandidateRoot];
    }
    if ($requested === 'standalone') {
        return ['mode' => 'standalone', 'dwk_root' => null];
    }

    // 'auto'
    if ($looksLikeDwk) {
        return ['mode' => 'dwk', 'dwk_root' => $dwkCandidateRoot];
    }
    return ['mode' => 'standalone', 'dwk_root' => null];
}

$IFMUP_CONFIG = ifmup_load_config();
$ifmupDetected = ifmup_detect_integration_mode($IFMUP_CONFIG);

define('IFMUP_MODE', $ifmupDetected['mode']); // 'dwk' or 'standalone'
define('IFMUP_DWK_ROOT', $ifmupDetected['dwk_root']);
define('IFMUP_DEBUG', !empty($IFMUP_CONFIG['debug']));

$activeCssPrefix = (string)($IFMUP_CONFIG['gallery_css_prefix'] ?? 'auto');
if ($activeCssPrefix === 'auto') {
    $activeCssPrefix = (IFMUP_MODE === 'dwk') ? 'cq' : 'ifmup';
}
define('IFMUP_GALLERY_CSS_PREFIX', preg_replace('/[^a-zA-Z0-9_-]/', '', $activeCssPrefix) ?: 'ifmup');

// Resolve active HMAC secret (fail-closed in standalone if missing/weak; fails closed in DWK if cookies empty)
$ifmupActiveSecret = IfmupToken::resolveActiveSecret(IFMUP_MODE, (string)($IFMUP_CONFIG['secret_key'] ?? ''));
define('IFMUP_STANDALONE_MISCONFIGURED', (IFMUP_MODE === 'standalone' && $ifmupActiveSecret === null));
define('IFMUP_ACTIVE_SECRET_KEY', $ifmupActiveSecret ?? '');

// Dynamic URL and filesystem path calculation (zero hardcoding)
$docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
if (IFMUP_MODE === 'dwk' && IFMUP_DWK_ROOT !== null) {
    $basePhysicalRoot = rtrim((string)$IFMUP_CONFIG['uploads_base_path'] ?: (IFMUP_DWK_ROOT . '/uploads'), '/\\');
    if (!empty($IFMUP_CONFIG['uploads_base_url'])) {
        $baseUrlRoot = '/' . trim(str_replace('\\', '/', (string)$IFMUP_CONFIG['uploads_base_url']), '/');
    } elseif ($docRoot !== '' && ifmup_str_starts_with(IFMUP_DWK_ROOT, $docRoot)) {
        $rel = ltrim(substr(IFMUP_DWK_ROOT, strlen($docRoot)), '/');
        $baseUrlRoot = ($rel === '' ? '' : '/' . $rel) . '/uploads';
    } else {
        $baseUrlRoot = '/uploads';
    }
    $userSubdir = (string)($IFMUP_CONFIG['user_galleries_subdir'] ?: 'members');
    if ($userSubdir === 'users' && ($IFMUP_CONFIG['integration_mode'] ?? 'auto') === 'auto') {
        $userSubdir = 'members';
    }
    $generalSubdir = (string)($IFMUP_CONFIG['general_gallery_subdir'] ?: 'mce');
    if ($generalSubdir === 'shared' && ($IFMUP_CONFIG['integration_mode'] ?? 'auto') === 'auto') {
        $generalSubdir = 'mce';
    }
} else {
    $pluginRoot = str_replace('\\', '/', __DIR__);
    $basePhysicalRoot = rtrim((string)($IFMUP_CONFIG['uploads_base_path'] ?: ($pluginRoot . '/uploads')), '/\\');
    if (!empty($IFMUP_CONFIG['uploads_base_url'])) {
        $baseUrlRoot = '/' . trim(str_replace('\\', '/', (string)$IFMUP_CONFIG['uploads_base_url']), '/');
    } elseif ($docRoot !== '' && ifmup_str_starts_with($basePhysicalRoot, $docRoot)) {
        $baseUrlRoot = '/' . ltrim(substr($basePhysicalRoot, strlen($docRoot)), '/');
    } else {
        $scriptDir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['PHP_SELF'] ?? ''))), '/');
        $baseUrlRoot = ($scriptDir === '/' ? '' : $scriptDir) . '/uploads';
    }
    $userSubdir = (string)($IFMUP_CONFIG['user_galleries_subdir'] ?: 'users');
    $generalSubdir = (string)($IFMUP_CONFIG['general_gallery_subdir'] ?: 'shared');
}

$userSubdir = trim(preg_replace('/[^a-zA-Z0-9_-]/', '', $userSubdir) ?: 'users', '/');
$generalSubdir = trim(preg_replace('/[^a-zA-Z0-9_-]/', '', $generalSubdir) ?: 'shared', '/');

define('IFMUP_ENABLE_GENERAL_GALLERY', !empty($IFMUP_CONFIG['enable_general_gallery']));
define('IFMUP_ENABLE_USER_GALLERY', !empty($IFMUP_CONFIG['enable_user_gallery']));
define('IFMUP_ALLOW_USER_FILE_DELETE', !empty($IFMUP_CONFIG['allow_user_file_delete']));
define('IFMUP_ALLOW_GENERAL_FILE_DELETE', !empty($IFMUP_CONFIG['allow_general_file_delete']));
define('IFMUP_MAX_FILE_SIZE_BYTES', max(1, (int)($IFMUP_CONFIG['max_file_size_mb'] ?? 500)) * 1024 * 1024);
define('IFMUP_CHUNK_SIZE_BYTES', max(1, (int)($IFMUP_CONFIG['chunk_size_mb'] ?? 5)) * 1024 * 1024);
define('IFMUP_MAX_ACTIVE_CHUNK_DIRS', max(5, (int)($IFMUP_CONFIG['max_active_chunk_dirs_per_user'] ?? 20)));

define('USER_GALLERIES_BASE_PHYSICAL', $basePhysicalRoot . DIRECTORY_SEPARATOR . $userSubdir);
define('USER_GALLERIES_BASE_URL', rtrim($baseUrlRoot, '/') . '/' . $userSubdir);
define('GENERAL_GALLERY_PHYSICAL_PATH', $basePhysicalRoot . DIRECTORY_SEPARATOR . $generalSubdir);
define('GENERAL_GALLERY_URL', rtrim($baseUrlRoot, '/') . '/' . $generalSubdir);

if (!defined('GENERAL_GALLERY_PATH_CREATED_CHECK')) {
    if (IFMUP_ENABLE_USER_GALLERY && !is_dir(USER_GALLERIES_BASE_PHYSICAL)) {
        @mkdir(USER_GALLERIES_BASE_PHYSICAL, 0755, true);
    }
    if (IFMUP_ENABLE_GENERAL_GALLERY && !is_dir(GENERAL_GALLERY_PHYSICAL_PATH)) {
        @mkdir(GENERAL_GALLERY_PHYSICAL_PATH, 0755, true);
    }
    if (IFMUP_MODE === 'standalone') {
        ifmup_ensure_upload_dir_htaccess(USER_GALLERIES_BASE_PHYSICAL);
        ifmup_ensure_upload_dir_htaccess(GENERAL_GALLERY_PHYSICAL_PATH);
    }
    define('GENERAL_GALLERY_PATH_CREATED_CHECK', true);
}

define('SQLITE_GENERAL_GALLERY_DB_FILE', __DIR__ . '/data/general_gallery.sqlite');

define('ALLOWED_IMAGE_EXTS', ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif']);
define('ALLOWED_IMAGE_MIMES', ['image/jpeg', 'image/pjpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif']);

define('ALLOWED_VIDEO_EXTS', ['mp4', 'webm', 'ogg', 'mov', 'avi']);
define('ALLOWED_VIDEO_MIMES', ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'video/x-msvideo']);

define('ALLOWED_AUDIO_EXTS', ['mp3', 'wav', 'ogg', 'wma', 'm4a', 'aac']);
define('ALLOWED_AUDIO_MIMES', ['audio/mpeg', 'audio/wav', 'audio/ogg', 'audio/x-ms-wma', 'audio/x-m4a', 'audio/aac', 'audio/mp4']);

define('ALLOWED_DOC_EXTS', ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'xml', 'zip', 'rar', 'txt', 'csv']);
define('ALLOWED_DOC_MIMES', [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/xml',
    'text/xml',
    'application/zip',
    'application/x-rar-compressed',
    'text/plain',
    'text/csv',
]);

define('ALLOWED_ALL_EXTS', array_merge(ALLOWED_IMAGE_EXTS, ALLOWED_VIDEO_EXTS, ALLOWED_AUDIO_EXTS, ALLOWED_DOC_EXTS));
define('ALLOWED_ALL_MIMES', array_merge(ALLOWED_IMAGE_MIMES, ALLOWED_VIDEO_MIMES, ALLOWED_AUDIO_MIMES, ALLOWED_DOC_MIMES));

// Initialize localization
IfmupI18n::init((string)($IFMUP_CONFIG['default_lang'] ?? 'auto'), IFMUP_MODE, __DIR__ . '/langs');

// Backwards-compatible wrapper functions
if (!function_exists('base64_url_decode')) {
    function base64_url_decode(string $data): string
    {
        return IfmupToken::base64UrlDecode($data);
    }
}

if (!function_exists('base64_url_encode')) {
    function base64_url_encode(string $data): string
    {
        return IfmupToken::base64UrlEncode($data);
    }
}

if (!function_exists('get_general_gallery_db_connection')) {
    function get_general_gallery_db_connection(?string $overrideDbPath = null): ?PDO
    {
        static $dbConnections = [];
        $dbFile = $overrideDbPath ?? SQLITE_GENERAL_GALLERY_DB_FILE;
        if (isset($dbConnections[$dbFile])) {
            return $dbConnections[$dbFile];
        }

        try {
            $dbDir = dirname($dbFile);
            if (!is_dir($dbDir)) {
                if (!@mkdir($dbDir, 0755, true) && !is_dir($dbDir)) {
                    return null;
                }
            }

            $dbConn = new PDO('sqlite:' . $dbFile);
            $dbConn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $dbConn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $dbConn->exec('PRAGMA journal_mode = WAL;');
            $dbConn->exec('PRAGMA synchronous = NORMAL;');
            $dbConn->exec('PRAGMA foreign_keys = ON;');

            $tableExists = (bool)$dbConn->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='general_images'")->fetchColumn();
            if (!$tableExists) {
                $dbConn->exec("CREATE TABLE IF NOT EXISTS general_images (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    filename TEXT UNIQUE NOT NULL COLLATE NOCASE,
                    title TEXT,
                    alt_text TEXT,
                    date_added INTEGER,
                    filepath TEXT,
                    file_type TEXT DEFAULT 'image'
                )");
            } else {
                $cols = $dbConn->query("PRAGMA table_info(general_images)")->fetchAll();
                $hasFileType = false;
                foreach ($cols as $col) {
                    if (($col['name'] ?? '') === 'file_type') {
                        $hasFileType = true;
                        break;
                    }
                }
                if (!$hasFileType) {
                    $dbConn->exec("ALTER TABLE general_images ADD COLUMN file_type TEXT DEFAULT 'image'");
                }
            }

            $dbConn->exec("CREATE INDEX IF NOT EXISTS idx_general_images_filename ON general_images (filename)");
            $dbConn->exec("CREATE INDEX IF NOT EXISTS idx_general_images_date_added ON general_images (date_added)");

            $dbConnections[$dbFile] = $dbConn;
            return $dbConn;
        } catch (PDOException $e) {
            error_log('iFmup SQLite error: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('verify_ibrowser_access_token')) {
    function verify_ibrowser_access_token(?string $token): ?array
    {
        if (IFMUP_STANDALONE_MISCONFIGURED) {
            return null;
        }
        return IfmupToken::verify($token, IFMUP_ACTIVE_SECRET_KEY);
    }
}

function ifmup_require_valid_auth(?string $token, bool $isJson = false): array
{
    ifmup_send_security_headers($isJson);

    if (IFMUP_STANDALONE_MISCONFIGURED) {
        ifmup_security_log('standalone_misconfigured');
        http_response_code(500);
        if ($isJson) {
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_misconfigured_secret')]));
        }
        die(htmlspecialchars(ifmup_t('err_misconfigured_secret'), ENT_QUOTES, 'UTF-8'));
    }

    $payload = verify_ibrowser_access_token($token);
    if ($payload === null) {
        ifmup_security_log('invalid_or_missing_token', ['mode' => IFMUP_MODE]);
        http_response_code(403);
        if ($isJson) {
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_access_denied_token')]));
        }
        die(htmlspecialchars(ifmup_t('err_access_denied_token'), ENT_QUOTES, 'UTF-8'));
    }

    return $payload;
}
