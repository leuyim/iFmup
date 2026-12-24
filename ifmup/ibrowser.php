<?php
declare(strict_types=1);

define('IFMUP_INTERNAL', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/extdata.php';

$actionParam = (string)($_GET['action'] ?? '');
$searchTerm = trim((string)($_GET['search_term'] ?? ''));
$isSearchAction = ($searchTerm !== '') || ($actionParam === 'search_gallery_content');
$isAjaxRequest = ($actionParam === 'load_general_images') || $isSearchAction;

$receivedAccessToken = $_GET['access_token'] ?? $_POST['access_token'] ?? null;
$tokenPayload = ifmup_require_valid_auth(is_string($receivedAccessToken) ? $receivedAccessToken : null, $isAjaxRequest);

$validAccessTokenForLinks = (string)$receivedAccessToken;
$userContextFromToken = $tokenPayload['ctx'];
$currentLang = IfmupI18n::getLang();

$context = (string)($_GET['context'] ?? '');
$modeParam = (string)($_GET['mode'] ?? '');
$isFeaturedImageMode = ($context === 'featured_image') || ($modeParam === 'featured_image');

$defaultGallery = (string)($_GET['default_gallery'] ?? '');
$editorOriginParam = (string)($_GET['editorOrigin'] ?? '');

$activeTab = ($defaultGallery === 'user' || (!IFMUP_ENABLE_GENERAL_GALLERY && IFMUP_ENABLE_USER_GALLERY))
    ? 'user'
    : 'general';

$protocolIb = ifmup_is_https() ? 'https' : 'http';
$hostIb = ifmup_get_safe_host();

define('USER_GALLERIES_BASE_PHYSICAL_IB', rtrim(USER_GALLERIES_BASE_PHYSICAL, '/\\'));
define('USER_GALLERIES_BASE_URL_IB', rtrim(USER_GALLERIES_BASE_URL, '/'));
define('CURRENT_USER_GALLERY_PHYSICAL_PATH_IB', USER_GALLERIES_BASE_PHYSICAL_IB . DIRECTORY_SEPARATOR . $userContextFromToken);
define('CURRENT_USER_GALLERY_URL_IB', $protocolIb . '://' . $hostIb . USER_GALLERIES_BASE_URL_IB . '/' . rawurlencode($userContextFromToken));
define('PHYSICAL_GENERAL_GALLERY_PATH_IB', rtrim(GENERAL_GALLERY_PHYSICAL_PATH, '/\\'));
define('GENERAL_GALLERY_URL_IB', $protocolIb . '://' . $hostIb . rtrim(GENERAL_GALLERY_URL, '/'));

if (IFMUP_ENABLE_USER_GALLERY && !is_dir(CURRENT_USER_GALLERY_PHYSICAL_PATH_IB)) {
    if (!@mkdir(CURRENT_USER_GALLERY_PHYSICAL_PATH_IB, 0755, true) && !is_dir(CURRENT_USER_GALLERY_PHYSICAL_PATH_IB)) {
        http_response_code(500);
        if ($isAjaxRequest) {
            die(json_encode(['error' => ifmup_t('err_user_dir_create')]));
        }
        die(htmlspecialchars(ifmup_t('err_user_dir_create'), ENT_QUOTES, 'UTF-8'));
    }
}

function get_mime_file_type_ib(string $extension): string
{
    if (in_array($extension, ALLOWED_IMAGE_EXTS, true)) {
        return 'image';
    }
    if (in_array($extension, ALLOWED_VIDEO_EXTS, true)) {
        return 'video';
    }
    if (in_array($extension, ALLOWED_AUDIO_EXTS, true)) {
        return 'audio';
    }
    if (in_array($extension, ALLOWED_DOC_EXTS, true)) {
        return 'pdf';
    }
    return 'unknown';
}

function get_doc_icon_and_color_ib(string $filename): array
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    switch ($ext) {
        case 'pdf':
            return ['icon' => 'fas fa-file-pdf', 'color' => '#ef4444'];
        case 'doc':
        case 'docx':
            return ['icon' => 'fas fa-file-word', 'color' => '#2b579a'];
        case 'xls':
        case 'xlsx':
            return ['icon' => 'fas fa-file-excel', 'color' => '#217346'];
        case 'ppt':
        case 'pptx':
            return ['icon' => 'fas fa-file-powerpoint', 'color' => '#d24726'];
        case 'xml':
            return ['icon' => 'fas fa-file-code', 'color' => '#10b981'];
        case 'zip':
        case 'rar':
            return ['icon' => 'fas fa-file-archive', 'color' => '#eab308'];
        case 'txt':
        case 'csv':
            return ['icon' => 'fas fa-file-alt', 'color' => '#64748b'];
        default:
            return ['icon' => 'fas fa-file', 'color' => '#64748b'];
    }
}

function get_current_relative_path_ib(string $userBaseDir): string
{
    if (!isset($_GET['dir']) || !is_string($_GET['dir'])) {
        return '';
    }
    $resolved = ifmup_resolve_safe_path($userBaseDir, $_GET['dir'], true, true);
    $realBase = realpath($userBaseDir);
    if ($resolved === null || $realBase === false || $resolved === $realBase) {
        return '';
    }
    return str_replace('\\', '/', ltrim(substr($resolved, strlen($realBase)), '/\\'));
}

function get_directory_contents_ib(
    string $path,
    string $baseUserPath,
    string $baseUserUrl,
    string $searchTerm = '',
    bool $imagesOnly = false,
    bool $recursiveSearch = false
): array {
    $directories = [];
    $files = [];
    $allowedExtensions = $imagesOnly ? ALLOWED_IMAGE_EXTS : ALLOWED_ALL_EXTS;
    $searchTermLower = trim(mb_strtolower($searchTerm, 'UTF-8'));
    $realBaseUserPath = realpath($baseUserPath);

    if ($realBaseUserPath === false || !is_dir($path) || !is_readable($path)) {
        return ['directories' => [], 'files' => []];
    }

    try {
        if ($recursiveSearch && $searchTermLower !== '') {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
        } else {
            $iterator = new DirectoryIterator($path);
        }

        foreach ($iterator as $fileInfo) {
            if ($fileInfo instanceof DirectoryIterator && $fileInfo->isDot()) {
                continue;
            }
            if ($fileInfo->isLink()) {
                continue;
            }
            $itemName = $fileInfo->getFilename();
            if ($itemName === '.htaccess' || $itemName === 'index.php' || $itemName === 'index.html') {
                continue;
            }
            $itemRealPath = $fileInfo->getRealPath();
            if ($itemRealPath === false || !ifmup_str_starts_with($itemRealPath, $realBaseUserPath . DIRECTORY_SEPARATOR)) {
                continue;
            }

            $itemRelPath = str_replace('\\', '/', ltrim(substr($itemRealPath, strlen($realBaseUserPath)), '/\\'));

            if ($fileInfo->isDir()) {
                if (!$recursiveSearch && ($searchTermLower === '' || strpos(mb_strtolower($itemName, 'UTF-8'), $searchTermLower) !== false)) {
                    $directories[] = [
                        'name'          => $itemName,
                        'path_for_link' => $itemRelPath,
                        'type'          => 'directory',
                    ];
                }
            } elseif ($fileInfo->isFile()) {
                $extension = strtolower($fileInfo->getExtension());
                if (!in_array($extension, $allowedExtensions, true)) {
                    continue;
                }
                if ($searchTermLower === '' || strpos(mb_strtolower($itemName, 'UTF-8'), $searchTermLower) !== false) {
                    $fileType = get_mime_file_type_ib($extension);
                    $encodedRel = implode('/', array_map('rawurlencode', explode('/', $itemRelPath)));
                    $files[] = [
                        'name'          => $itemName,
                        'url'           => rtrim($baseUserUrl, '/') . '/' . $encodedRel,
                        'path_for_js'   => $itemRelPath,
                        'type'          => $fileType,
                        'is_image'      => ($fileType === 'image'),
                        'modified_time' => $fileInfo->getMTime(),
                    ];
                }
            }
        }
    } catch (Exception $e) {
        error_log('iFmup read dir error: ' . $e->getMessage());
    }

    usort($directories, fn($a, $b) => strtolower($a['name']) <=> strtolower($b['name']));
    usort($files, fn($a, $b) => $b['modified_time'] <=> $a['modified_time']);

    return ['directories' => $directories, 'files' => $files];
}

function get_general_gallery_images_from_db_ib(
    string $generalGalleryBaseUrl,
    int $offset = 0,
    int $limit = 32,
    string $searchTerm = '',
    bool $imagesOnly = false,
    string $filterType = 'all'
): array {
    $offset = max(0, $offset);
    $limit = min(100, max(1, $limit));
    $imageData = ['images' => [], 'has_more' => false, 'new_offset' => $offset];

    if (!IFMUP_ENABLE_GENERAL_GALLERY) {
        return $imageData;
    }

    $db = get_general_gallery_db_connection();
    if (!$db) {
        return $imageData;
    }

    try {
        $searchTerm = trim(mb_strtolower($searchTerm, 'UTF-8'));
        $whereConditions = [];
        $params = [];

        if ($searchTerm !== '') {
            $whereConditions[] = ' (filename LIKE :search_term OR title LIKE :search_term OR alt_text LIKE :search_term) ';
            $params[':search_term'] = '%' . $searchTerm . '%';
        }
        if ($imagesOnly) {
            $whereConditions[] = " file_type = 'image' ";
        } elseif (in_array($filterType, ['image', 'video', 'audio', 'pdf'], true)) {
            $whereConditions[] = ' file_type = :filter_type ';
            $params[':filter_type'] = $filterType;
        }

        $whereClause = empty($whereConditions) ? '' : (' WHERE ' . implode(' AND ', $whereConditions));

        $totalStmt = $db->prepare('SELECT COUNT(id) as total FROM general_images' . $whereClause);
        foreach ($params as $pKey => $pVal) {
            $totalStmt->bindValue($pKey, $pVal, PDO::PARAM_STR);
        }
        $totalStmt->execute();
        $totalImages = (int)($totalStmt->fetchColumn() ?: 0);

        if ($totalImages === 0 || $offset >= $totalImages) {
            return $imageData;
        }

        $sql = 'SELECT filename, title, alt_text, filepath, file_type FROM general_images'
            . $whereClause
            . ' ORDER BY date_added DESC, filename COLLATE NOCASE ASC LIMIT :limit OFFSET :offset';
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $pKey => $pVal) {
            $stmt->bindValue($pKey, $pVal, PDO::PARAM_STR);
        }
        $stmt->execute();
        $results = $stmt->fetchAll();

        foreach ($results as $row) {
            $rawSubpath = trim((string)($row['filepath'] ?? ''), '/\\');
            $subSegment = '';
            if ($rawSubpath !== '') {
                $subSegment = implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $rawSubpath)))) . '/';
            }
            $fileExtension = strtolower(pathinfo((string)$row['filename'], PATHINFO_EXTENSION));
            $fileType = $row['file_type'] ?: get_mime_file_type_ib($fileExtension);

            $imageData['images'][] = [
                'name'        => (string)$row['filename'],
                'alt_text'    => (string)($row['alt_text'] ?? $row['filename']),
                'title_text'  => (string)($row['title'] ?? $row['filename']),
                'url'         => rtrim($generalGalleryBaseUrl, '/') . '/' . $subSegment . rawurlencode((string)$row['filename']),
                'path_for_js' => ($rawSubpath !== '' ? $rawSubpath . '/' : '') . (string)$row['filename'],
                'type'        => (string)$fileType,
                'is_image'    => ($fileType === 'image'),
            ];
        }
        $imageData['new_offset'] = $offset + count($results);
        $imageData['has_more'] = $imageData['new_offset'] < $totalImages;
    } catch (PDOException $e) {
        error_log('iFmup general_gallery query error: ' . $e->getMessage());
        $imageData['error'] = ifmup_t('search_error');
    }

    return $imageData;
}

if ($actionParam === 'load_general_images' || ($isSearchAction && (string)($_GET['gallery_type'] ?? '') === 'general')) {
    $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
    $limit = isset($_GET['limit']) ? min(100, max(1, (int)$_GET['limit'])) : 32;
    $filterType = (string)($_GET['file_type'] ?? 'all');
    $generalImagesData = get_general_gallery_images_from_db_ib(
        GENERAL_GALLERY_URL_IB,
        $offset,
        $limit,
        $searchTerm,
        $isFeaturedImageMode,
        $filterType
    );
    echo json_encode($generalImagesData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($isSearchAction && (string)($_GET['gallery_type'] ?? '') === 'user') {
    $userContents = IFMUP_ENABLE_USER_GALLERY
        ? get_directory_contents_ib(CURRENT_USER_GALLERY_PHYSICAL_PATH_IB, CURRENT_USER_GALLERY_PHYSICAL_PATH_IB, CURRENT_USER_GALLERY_URL_IB, $searchTerm, $isFeaturedImageMode, true)
        : ['files' => []];
    echo json_encode(['files' => $userContents['files']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$csrfTokenValue = ifmup_issue_csrf_cookie();
$cspNonce = ifmup_get_csp_nonce();

$initialBatchSize = 32;
$initialGeneralImagesData = get_general_gallery_images_from_db_ib(GENERAL_GALLERY_URL_IB, 0, $initialBatchSize, '', $isFeaturedImageMode, 'all');
$generalImages = $initialGeneralImagesData['images'];
$generalImagesHasMore = $initialGeneralImagesData['has_more'];

$currentRelativePathIb = IFMUP_ENABLE_USER_GALLERY ? get_current_relative_path_ib(CURRENT_USER_GALLERY_PHYSICAL_PATH_IB) : '';
$currentFullPathIb = CURRENT_USER_GALLERY_PHYSICAL_PATH_IB . ($currentRelativePathIb === '' ? '' : DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $currentRelativePathIb));
$currentDisplayPathIb = '/' . $currentRelativePathIb;

$userGalleryContents = IFMUP_ENABLE_USER_GALLERY
    ? get_directory_contents_ib($currentFullPathIb, CURRENT_USER_GALLERY_PHYSICAL_PATH_IB, CURRENT_USER_GALLERY_URL_IB, '', $isFeaturedImageMode, false)
    : ['directories' => [], 'files' => []];

$parentPathForLinkIb = null;
if ($currentRelativePathIb !== '') {
    $parentParts = explode('/', $currentRelativePathIb);
    array_pop($parentParts);
    $parentPathForLinkIb = implode('/', $parentParts);
}

$jsUserImageBaseUrl = rtrim(CURRENT_USER_GALLERY_URL_IB, '/') . '/';
$baseNavQuery = [
    'access_token' => $validAccessTokenForLinks,
    'lang'         => $currentLang,
];
if ($editorOriginParam !== '') {
    $baseNavQuery['editorOrigin'] = $editorOriginParam;
}
if ($defaultGallery !== '') {
    $baseNavQuery['default_gallery'] = $defaultGallery;
}
if ($isFeaturedImageMode) {
    $baseNavQuery['context'] = 'featured_image';
}
$navQueryStr = http_build_query($baseNavQuery);
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Pragma" content="no-cache">
    <title><?php echo htmlspecialchars(ifmup_t('title_browser'), ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="shortcut icon" href="images/favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="css/modern_ibrowser_style.css">
</head>
<body>
    <header class="ifmup-header">
        <div class="ifmup-header-inner">
            <div class="ifmup-brand">
                <i class="fas fa-photo-film"></i>
                <span class="ifmup-brand-name"><?php echo htmlspecialchars(ifmup_t('brand_name'), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="ifmup-brand-tag"><?php echo htmlspecialchars(ifmup_t('brand_tagline'), ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <nav>
                <ul>
                    <li><a href="fileupload.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo htmlspecialchars(ifmup_t('nav_upload'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-upload"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_upload'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
                    <li><a href="ibrowser.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" class="active" title="<?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-images"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
                    <li><a href="about.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo htmlspecialchars(ifmup_t('nav_about'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-info-circle"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_about'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
                </ul>
            </nav>
            <div class="ifmup-lang-wrap">
                <label for="ifmupLangSelector" class="sr-only"><?php echo htmlspecialchars(ifmup_t('lang_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                <select id="ifmupLangSelector" class="ifmup-lang-select" aria-label="<?php echo htmlspecialchars(ifmup_t('lang_label'), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php foreach (IfmupI18n::SUPPORTED_LANGS as $code => $label): ?>
                        <option value="<?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?>"<?php echo ($code === $currentLang) ? ' selected' : ''; ?>><?php echo htmlspecialchars(strtoupper($code) . ' · ' . $label, ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </header>

    <main class="ifmup-container">
        <aside class="ifmup-sidebar">
            <?php if (!$isFeaturedImageMode): ?>
                <div class="multiselect-toggle-container">
                    <label for="enableMultiSelect" class="multiselect-label">
                        <i class="fas fa-layer-group"></i>
                        <span><?php echo htmlspecialchars(ifmup_t('multiselect_toggle'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </label>
                    <input type="checkbox" id="enableMultiSelect">
                </div>
                <div id="multiSelectStatus">
                    <span><i class="fas fa-layer-group"></i> <strong id="selectedCount">0</strong> <?php echo htmlspecialchars(ifmup_t('multiselect_count_label'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <button type="button" id="clearSelectionBtn" class="btn-clear-selection"><?php echo htmlspecialchars(ifmup_t('btn_clear'), ENT_QUOTES, 'UTF-8'); ?></button>
                </div>
            <?php else: ?>
                <input type="checkbox" id="enableMultiSelect" style="display:none;">
                <div id="multiSelectStatus" style="display:none;"><strong id="selectedCount">0</strong></div>
            <?php endif; ?>

            <div class="ifmup-gallery-tabs">
                <ul class="tab-nav">
                    <?php if (IFMUP_ENABLE_GENERAL_GALLERY): ?>
                        <li class="tab-link<?php echo ($activeTab === 'general') ? ' active' : ''; ?>" data-tab="generalGalleryTab">
                            <i class="fas fa-globe-americas"></i> <?php echo htmlspecialchars(ifmup_t('tab_general_gallery'), ENT_QUOTES, 'UTF-8'); ?>
                        </li>
                    <?php endif; ?>
                    <?php if (IFMUP_ENABLE_USER_GALLERY): ?>
                        <li class="tab-link<?php echo ($activeTab === 'user') ? ' active' : ''; ?>" data-tab="userGalleryTab">
                            <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars(ifmup_t('tab_user_gallery'), ENT_QUOTES, 'UTF-8'); ?>
                        </li>
                    <?php endif; ?>
                </ul>

                <div class="tab-content-container">
                    <?php if (IFMUP_ENABLE_GENERAL_GALLERY): ?>
                        <div id="generalGalleryTab" class="tab-content<?php echo ($activeTab === 'general') ? ' active' : ''; ?>">
                            <h4><?php echo htmlspecialchars(ifmup_t('general_shared_heading'), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <input type="text" id="generalSearchBox" class="search-box" placeholder="<?php echo htmlspecialchars(ifmup_t('search_general_placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php if (!$isFeaturedImageMode): ?>
                                <div class="ifmup-type-filters" data-target="general">
                                    <button type="button" class="filter-pill active" data-type="all"><?php echo htmlspecialchars(ifmup_t('filter_all'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="image"><?php echo htmlspecialchars(ifmup_t('filter_images'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="video"><?php echo htmlspecialchars(ifmup_t('filter_videos'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="audio"><?php echo htmlspecialchars(ifmup_t('filter_audio'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="pdf"><?php echo htmlspecialchars(ifmup_t('filter_docs'), ENT_QUOTES, 'UTF-8'); ?></button>
                                </div>
                            <?php endif; ?>
                            <div id="generalImageThumbnailList" class="image-thumbnail-list general-image-list-scrollable">
                                <?php foreach ($generalImages as $file): ?>
                                    <div class="file-item"
                                         data-url="<?php echo htmlspecialchars($file['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-path="<?php echo htmlspecialchars($file['path_for_js'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-name="<?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-alt="<?php echo htmlspecialchars($file['alt_text'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-file-type="<?php echo htmlspecialchars($file['type'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-gallery-type="general">
                                        <?php if ($file['is_image']): ?>
                                            <img src="<?php echo htmlspecialchars($file['url'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($file['alt_text'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                        <?php elseif ($file['type'] === 'video'): ?>
                                            <div class="file-icon video"><i class="fas fa-video"></i></div>
                                        <?php elseif ($file['type'] === 'audio'): ?>
                                            <div class="file-icon audio"><i class="fas fa-music"></i></div>
                                        <?php else: $docInfo = get_doc_icon_and_color_ib($file['name']); ?>
                                            <div class="file-icon pdf" style="color: <?php echo htmlspecialchars($docInfo['color'], ENT_QUOTES, 'UTF-8'); ?>;"><i class="<?php echo htmlspecialchars($docInfo['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i></div>
                                        <?php endif; ?>
                                        <span class="file-name" title="<?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (empty($generalImages)): ?>
                                    <p class="no-files-message"><?php echo htmlspecialchars(ifmup_t('no_files_general'), ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                            </div>
                            <div id="generalGalleryLoading" class="loading-indicator" style="display: none;">
                                <i class="fas fa-spinner fa-spin"></i> <?php echo htmlspecialchars(ifmup_t('loading_more'), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <div class="load-more-container">
                                <button type="button" id="loadMoreGeneralBtn" class="load-more-btn"<?php echo !$generalImagesHasMore ? ' style="display:none;"' : ''; ?>>
                                    <?php echo htmlspecialchars(ifmup_t('btn_load_more'), ENT_QUOTES, 'UTF-8'); ?>
                                </button>
                                <p id="noMoreGeneralImagesMessage" class="no-more-files-message"<?php echo ($generalImagesHasMore || empty($generalImages)) ? ' style="display:none;"' : ''; ?>>
                                    <?php echo htmlspecialchars(ifmup_t('no_more_files'), ENT_QUOTES, 'UTF-8'); ?>
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (IFMUP_ENABLE_USER_GALLERY): ?>
                        <div id="userGalleryTab" class="tab-content<?php echo ($activeTab === 'user') ? ' active' : ''; ?>">
                            <h4><?php echo htmlspecialchars(ifmup_t('user_gallery_heading', ['user' => $userContextFromToken]), ENT_QUOTES, 'UTF-8'); ?></h4>
                            <input type="text" id="userSearchBox" class="search-box" placeholder="<?php echo htmlspecialchars(ifmup_t('search_user_placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
                            <?php if (!$isFeaturedImageMode): ?>
                                <div class="ifmup-type-filters" data-target="user">
                                    <button type="button" class="filter-pill active" data-type="all"><?php echo htmlspecialchars(ifmup_t('filter_all'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="image"><?php echo htmlspecialchars(ifmup_t('filter_images'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="video"><?php echo htmlspecialchars(ifmup_t('filter_videos'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="audio"><?php echo htmlspecialchars(ifmup_t('filter_audio'), ENT_QUOTES, 'UTF-8'); ?></button>
                                    <button type="button" class="filter-pill" data-type="pdf"><?php echo htmlspecialchars(ifmup_t('filter_docs'), ENT_QUOTES, 'UTF-8'); ?></button>
                                </div>
                            <?php endif; ?>
                            <div class="current-path">
                                <strong><?php echo htmlspecialchars(ifmup_t('current_directory'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars($currentDisplayPathIb, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                            <ul class="directory-list">
                                <?php if ($parentPathForLinkIb !== null): ?>
                                    <?php $upQuery = http_build_query(array_merge($baseNavQuery, ['dir' => $parentPathForLinkIb])); ?>
                                    <li><a href="?<?php echo htmlspecialchars($upQuery, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-arrow-up"></i> <?php echo htmlspecialchars(ifmup_t('dir_up_level'), ENT_QUOTES, 'UTF-8'); ?></a></li>
                                <?php endif; ?>
                                <?php foreach ($userGalleryContents['directories'] as $dir): ?>
                                    <?php $dirQuery = http_build_query(array_merge($baseNavQuery, ['dir' => $dir['path_for_link']])); ?>
                                    <li><a href="?<?php echo htmlspecialchars($dirQuery, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-folder"></i> <?php echo htmlspecialchars($dir['name'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                            <div id="userImageThumbnailList" class="image-thumbnail-list user-image-list">
                                <?php foreach ($userGalleryContents['files'] as $file): ?>
                                    <div class="file-item"
                                         data-url="<?php echo htmlspecialchars($file['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-path="<?php echo htmlspecialchars($file['path_for_js'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-name="<?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-file-type="<?php echo htmlspecialchars($file['type'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-gallery-type="user">
                                        <?php if (IFMUP_ALLOW_USER_FILE_DELETE): ?>
                                            <button type="button" class="file-delete-btn" title="<?php echo htmlspecialchars(ifmup_t('btn_delete_file_title'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(ifmup_t('btn_delete_file_title'), ENT_QUOTES, 'UTF-8'); ?>">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($file['is_image']): ?>
                                            <img src="<?php echo htmlspecialchars($file['url'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                        <?php elseif ($file['type'] === 'video'): ?>
                                            <div class="file-icon video"><i class="fas fa-video"></i></div>
                                        <?php elseif ($file['type'] === 'audio'): ?>
                                            <div class="file-icon audio"><i class="fas fa-music"></i></div>
                                        <?php else: $docInfo = get_doc_icon_and_color_ib($file['name']); ?>
                                            <div class="file-icon pdf" style="color: <?php echo htmlspecialchars($docInfo['color'], ENT_QUOTES, 'UTF-8'); ?>;"><i class="<?php echo htmlspecialchars($docInfo['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i></div>
                                        <?php endif; ?>
                                        <span class="file-name" title="<?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($file['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="file-date"><?php echo date('d/m/Y H:i', (int)$file['modified_time']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (empty($userGalleryContents['files']) && empty($userGalleryContents['directories']) && $parentPathForLinkIb === null): ?>
                                    <p class="no-files-message"><?php echo htmlspecialchars(ifmup_t('user_gallery_empty'), ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                            </div>
                            <p id="userNoResultsMessage" class="no-files-message" style="display:none;"><?php echo htmlspecialchars(ifmup_t('no_search_results'), ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </aside>

        <section class="ifmup-preview-pane">
            <div class="preview-container">
                <img id="thumbimg" src="images/noPop.gif" alt="<?php echo htmlspecialchars(ifmup_t('preview_no_image_alt'), ENT_QUOTES, 'UTF-8'); ?>">
                <div id="filePreviewIcon" style="display:none; text-align:center; padding-top: 30px;">
                    <i class="fas fa-file-alt" style="font-size: 4em; color: #ccc;"></i>
                    <p style="margin-top:10px; font-size:1.05em;"><?php echo htmlspecialchars(ifmup_t('preview_unavailable'), ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            </div>
            <form id="imageDetailsForm" class="image-form">
                <input type="hidden" id="fileType" value="">
                <input type="hidden" id="csrf_token_field" value="<?php echo htmlspecialchars($csrfTokenValue, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="form-group">
                    <label for="surce"><?php echo htmlspecialchars(ifmup_t('label_source'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="text" id="surce" name="surce" readonly>
                </div>
                <div class="form-group" id="altGroup">
                    <label for="alt"><?php echo htmlspecialchars(ifmup_t('label_alt'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="text" id="alt" name="alt">
                </div>
                <div class="form-group dimensions" id="dimensionsGroup">
                    <div>
                        <label for="width"><?php echo htmlspecialchars(ifmup_t('label_width'), ENT_QUOTES, 'UTF-8'); ?></label>
                        <input type="number" id="width" name="width" readonly>
                    </div>
                    <div>
                        <label for="height"><?php echo htmlspecialchars(ifmup_t('label_height'), ENT_QUOTES, 'UTF-8'); ?></label>
                        <input type="number" id="height" name="height" readonly>
                    </div>
                </div>
                <div class="form-group" id="borderGroup">
                    <label for="border"><?php echo htmlspecialchars(ifmup_t('label_border'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <input type="number" id="border" name="border" value="0" readonly>
                </div>
                <div class="form-actions">
                    <button type="button" id="insertSelectedBtn" class="btn-insert">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars(ifmup_t('btn_select_file'), ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </div>
            </form>
        </section>
    </main>

    <script nonce="<?php echo htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8'); ?>">
        window.IFMUP_I18N = <?php echo IfmupI18n::exportJsonForJs(); ?>;
        const IFMUP_CONFIG = {
            userImageBaseUrl: <?php echo json_encode($jsUserImageBaseUrl, JSON_UNESCAPED_SLASHES); ?>,
            accessToken: <?php echo json_encode($validAccessTokenForLinks); ?>,
            batchSize: <?php echo (int)$initialBatchSize; ?>,
            isFeaturedImageMode: <?php echo json_encode($isFeaturedImageMode); ?>,
            editorOrigin: <?php echo json_encode($editorOriginParam, JSON_UNESCAPED_SLASHES); ?>,
            allowUserDelete: <?php echo json_encode(IFMUP_ALLOW_USER_FILE_DELETE); ?>,
            galleryCssPrefix: <?php echo json_encode(IFMUP_GALLERY_CSS_PREFIX); ?>,
            defaultActiveTabId: <?php echo json_encode(($activeTab === 'user') ? 'userGalleryTab' : 'generalGalleryTab'); ?>,
            initialHasMore: <?php echo json_encode((bool)$generalImagesHasMore); ?>,
            initialOffset: <?php echo (int)$initialGeneralImagesData['new_offset']; ?>,
            initialUserFiles: <?php echo json_encode($userGalleryContents['files'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>
        };
    </script>
    <script src="iframe_context_sync.js"></script>
    <script nonce="<?php echo htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8'); ?>">
        (function () {
            'use strict';

            const I18N = window.IFMUP_I18N || {};
            function t(key, params) {
                let s = (I18N && I18N[key]) ? String(I18N[key]) : key;
                if (params) {
                    Object.keys(params).forEach(function (k) {
                        s = s.replace('{' + k + '}', String(params[k]));
                    });
                }
                return s;
            }

            function escapeHtml(str) {
                return String(str == null ? '' : str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function sanitizeSafeUrl(rawUrl) {
                const s = String(rawUrl || '').trim();
                if (!s) return '';
                if (/^(https?:\/\/|\/)/i.test(s)) return s;
                return '';
            }

            let isLoadingGeneralImages = false;
            let generalImagesHasMore = Boolean(IFMUP_CONFIG.initialHasMore);
            let nextGeneralImagesOffset = Number(IFMUP_CONFIG.initialOffset || 0);
            let currentGeneralFilter = 'all';
            let currentUserFilter = 'all';
            let selectedFiles = [];

            const generalListEl = document.getElementById('generalImageThumbnailList');
            const userListEl = document.getElementById('userImageThumbnailList');
            const generalLoadingEl = document.getElementById('generalGalleryLoading');
            const loadMoreBtn = document.getElementById('loadMoreGeneralBtn');
            const noMoreGeneralEl = document.getElementById('noMoreGeneralImagesMessage');
            const multiSelectStatusEl = document.getElementById('multiSelectStatus');
            const selectedCountEl = document.getElementById('selectedCount');
            const btnInsertManual = document.getElementById('insertSelectedBtn');
            const multiSelectCheckbox = document.getElementById('enableMultiSelect');
            const detailsForm = document.getElementById('imageDetailsForm');

            function getDocIconAndColorJS(fileName) {
                const parts = String(fileName || '').split('.');
                const ext = parts.length > 1 ? parts.pop().toLowerCase() : '';
                let res = { icon: 'fas fa-file', color: '#64748b', label: t('doc_download_file'), svg: '' };
                switch (ext) {
                    case 'pdf':
                        res = { icon: 'fas fa-file-pdf', color: '#ef4444', label: t('doc_view_pdf') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M8 13h4M8 17h8"></path></svg>';
                        break;
                    case 'doc':
                    case 'docx':
                        res = { icon: 'fas fa-file-word', color: '#2b579a', label: t('doc_download_doc') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M8 13h8M8 17h6M10 9H8"></path></svg>';
                        break;
                    case 'xls':
                    case 'xlsx':
                        res = { icon: 'fas fa-file-excel', color: '#217346', label: t('doc_download_excel') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M8 13h8M8 17h8M8 9h2"></path></svg>';
                        break;
                    case 'ppt':
                    case 'pptx':
                        res = { icon: 'fas fa-file-powerpoint', color: '#d24726', label: t('doc_download_ppt') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M12 13h4M12 17h2"></path><circle cx="9" cy="15" r="1"></circle></svg>';
                        break;
                    case 'xml':
                        res = { icon: 'fas fa-file-code', color: '#10b981', label: t('doc_view_xml') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><polyline points="8 13 6 15 8 17"></polyline><polyline points="12 17 14 15 12 13"></polyline></svg>';
                        break;
                    case 'zip':
                    case 'rar':
                        res = { icon: 'fas fa-file-archive', color: '#eab308', label: t('doc_download_archive') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 12.5v5a1.5 1.5 0 0 0 3 0v-5M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><path d="M10 6h4M10 9h4M10 12h4"></path></svg>';
                        break;
                    case 'txt':
                    case 'csv':
                        res = { icon: 'fas fa-file-alt', color: '#64748b', label: t('doc_view_text') };
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><line x1="10" y1="9" x2="8" y2="9"></line></svg>';
                        break;
                    default:
                        res.svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="' + res.color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>';
                        break;
                }
                return res;
            }

            function updateMultiSelectUI() {
                if (selectedFiles.length > 0) {
                    if (multiSelectStatusEl && !IFMUP_CONFIG.isFeaturedImageMode) {
                        multiSelectStatusEl.style.display = 'flex';
                    }
                    if (selectedCountEl) selectedCountEl.textContent = String(selectedFiles.length);
                    if (selectedFiles.length > 1) {
                        btnInsertManual.innerHTML = '<i class="fas fa-images"></i> ' + escapeHtml(t('btn_insert_gallery'));
                        btnInsertManual.classList.add('btn-gallery-mode');
                    } else {
                        btnInsertManual.innerHTML = '<i class="fas fa-check-circle"></i> ' + escapeHtml(t('btn_select_file'));
                        btnInsertManual.classList.remove('btn-gallery-mode');
                    }
                } else {
                    if (multiSelectStatusEl) multiSelectStatusEl.style.display = 'none';
                    btnInsertManual.innerHTML = '<i class="fas fa-check-circle"></i> ' + escapeHtml(t('btn_select_file'));
                    btnInsertManual.classList.remove('btn-gallery-mode');
                }
            }

            function clearAllSelections() {
                selectedFiles = [];
                document.querySelectorAll('.file-item.selected').forEach(function (el) {
                    el.classList.remove('selected');
                });
                updateMultiSelectUI();
            }

            function getEditorOriginFromUrl() {
                if (IFMUP_CONFIG.editorOrigin) {
                    try {
                        const currentSelfOrigin = window.location.protocol + '//' + window.location.host;
                        const parsedOrigin = new URL(IFMUP_CONFIG.editorOrigin);
                        if (parsedOrigin.protocol + '//' + parsedOrigin.host === currentSelfOrigin) {
                            return IFMUP_CONFIG.editorOrigin;
                        }
                    } catch (e) {}
                }
                if (window.location.origin && window.location.origin !== 'null') {
                    return window.location.origin;
                }
                return null;
            }

            function extractFileName(path) {
                const name = String(path || '').substring(String(path || '').lastIndexOf('/') + 1);
                const dotIdx = name.lastIndexOf('.');
                return dotIdx > 0 ? name.substring(0, dotIdx) : name;
            }

            function updatePreviewPanel(fileType, fullUrl, altText) {
                const safeUrl = sanitizeSafeUrl(fullUrl);
                const isImage = (fileType === 'image');
                const thumbImg = document.getElementById('thumbimg');
                const filePreviewIcon = document.getElementById('filePreviewIcon');
                const altGroup = document.getElementById('altGroup');
                const dimensionsGroup = document.getElementById('dimensionsGroup');
                const borderGroup = document.getElementById('borderGroup');

                const existingPlayer = document.getElementById('mediaPreviewPlayer');
                if (existingPlayer) existingPlayer.remove();

                thumbImg.style.display = isImage ? 'block' : 'none';
                filePreviewIcon.style.display = (isImage || fileType === 'video' || fileType === 'audio') ? 'none' : 'block';
                document.getElementById('fileType').value = fileType;

                if (isImage) {
                    thumbImg.src = safeUrl || 'images/noPop.gif';
                    thumbImg.style.maxHeight = '250px';
                    thumbImg.style.maxWidth = '100%';
                    thumbImg.style.width = 'auto';
                    thumbImg.style.height = 'auto';
                    altGroup.style.display = 'block';
                    dimensionsGroup.style.display = 'flex';
                    borderGroup.style.display = 'block';

                    document.getElementById('width').value = '';
                    document.getElementById('height').value = '';

                    if (safeUrl) {
                        const probe = new Image();
                        probe.onload = function () {
                            document.getElementById('width').value = String(this.width);
                            document.getElementById('height').value = String(this.height);
                        };
                        probe.src = safeUrl;
                    }
                } else if (fileType === 'video' && safeUrl) {
                    thumbImg.src = 'images/noPop.gif';
                    const videoPlayer = document.createElement('video');
                    videoPlayer.id = 'mediaPreviewPlayer';
                    videoPlayer.controls = true;
                    videoPlayer.style.maxWidth = '100%';
                    videoPlayer.style.maxHeight = '250px';
                    videoPlayer.style.borderRadius = '8px';
                    videoPlayer.style.margin = '0 auto';
                    videoPlayer.style.display = 'block';
                    const srcEl = document.createElement('source');
                    srcEl.src = safeUrl;
                    videoPlayer.appendChild(srcEl);
                    document.querySelector('.preview-container').appendChild(videoPlayer);

                    altGroup.style.display = 'none';
                    dimensionsGroup.style.display = 'none';
                    borderGroup.style.display = 'none';
                } else if (fileType === 'audio' && safeUrl) {
                    thumbImg.src = 'images/noPop.gif';
                    const audioPlayer = document.createElement('audio');
                    audioPlayer.id = 'mediaPreviewPlayer';
                    audioPlayer.controls = true;
                    audioPlayer.style.width = '100%';
                    audioPlayer.style.margin = '50px auto 0';
                    audioPlayer.style.display = 'block';
                    const srcEl = document.createElement('source');
                    srcEl.src = safeUrl;
                    audioPlayer.appendChild(srcEl);
                    document.querySelector('.preview-container').appendChild(audioPlayer);

                    altGroup.style.display = 'none';
                    dimensionsGroup.style.display = 'none';
                    borderGroup.style.display = 'none';
                } else {
                    thumbImg.src = 'images/noPop.gif';
                    const fileName = decodeURIComponent(safeUrl.substring(safeUrl.lastIndexOf('/') + 1));
                    const docInfo = getDocIconAndColorJS(fileName);
                    const iconEl = filePreviewIcon.querySelector('i');
                    iconEl.className = docInfo.icon;
                    iconEl.style.color = docInfo.color;
                    filePreviewIcon.querySelector('p').textContent = docInfo.label + ': ' + fileName;

                    altGroup.style.display = 'none';
                    dimensionsGroup.style.display = 'none';
                    borderGroup.style.display = 'none';
                }

                document.getElementById('surce').value = safeUrl;
                document.getElementById('alt').value = altText || '';
                document.getElementById('border').value = '0';
            }

            function sendSelectedImageDataToEditor() {
                if (selectedFiles.length > 1) {
                    const targetOrigin = getEditorOriginFromUrl();
                    if (!targetOrigin) {
                        alert(t('alert_security_origin'));
                        return;
                    }
                    const p = IFMUP_CONFIG.galleryCssPrefix || 'ifmup';
                    let galleryHtml = '<div class="' + escapeHtml(p) + '-modern-gallery-wrapper mceNonEditable" data-gallery-count="' + selectedFiles.length + '">';
                    galleryHtml += '<div class="' + escapeHtml(p) + '-modern-gallery-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; margin: 25px 0; padding: 10px; background: #fff; border-radius: 8px; border: 1px solid #eee;">';

                    selectedFiles.forEach(function (file) {
                        const safeFileUrl = sanitizeSafeUrl(file.src);
                        if (!safeFileUrl) return;
                        galleryHtml += '<div class="' + escapeHtml(p) + '-gallery-thumb" style="border-radius: 6px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.15); position: relative; aspect-ratio: 16/10;">';
                        galleryHtml += '<img src="' + escapeHtml(safeFileUrl) + '" alt="' + escapeHtml(file.alt || '') + '" style="width: 100%; height: 100%; object-fit: cover; display: block;">';
                        galleryHtml += '<div class="' + escapeHtml(p) + '-gallery-overlay" style="position: absolute; inset: 0; background: rgba(0,0,0,0.1); mix-blend-mode: multiply;"></div>';
                        const baseName = extractFileName(file.name);
                        if (file.alt && file.alt !== baseName && file.alt !== file.name) {
                            galleryHtml += '<div class="' + escapeHtml(p) + '-gallery-caption" style="position: absolute; bottom: 0; left: 0; right: 0; background: rgba(0,0,0,0.7); color: #fff; padding: 5px 8px; font-size: 11px; line-height: 1.2; text-align: center; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' + escapeHtml(file.alt) + '</div>';
                        }
                        galleryHtml += '</div>';
                    });

                    const badgeText = selectedFiles.length === 1
                        ? t('gallery_badge_singular')
                        : t('gallery_badge_plural', { count: selectedFiles.length });
                    galleryHtml += '</div>';
                    galleryHtml += '<div style="text-align: center; margin-top: -15px; margin-bottom: 25px;"><span style="display: inline-block; padding: 4px 15px; background: #ef413d; color: #fff; font-size: 11px; font-weight: 700; border-radius: 20px; text-transform: uppercase; letter-spacing: 0.5px;">' + escapeHtml(badgeText) + '</span></div>';
                    galleryHtml += '</div><p>&nbsp;</p>';

                    if (window.parent && typeof window.parent.postMessage === 'function') {
                        window.parent.postMessage({ mceAction: 'insertContent', content: galleryHtml }, targetOrigin);
                        setTimeout(function () {
                            window.parent.postMessage({ mceAction: 'close' }, targetOrigin);
                        }, 100);
                    }
                    return;
                }

                const finalUrl = sanitizeSafeUrl(document.getElementById('surce').value);
                if (!finalUrl) {
                    alert(t('alert_select_file'));
                    return;
                }

                const fileName = decodeURIComponent(extractFileName(finalUrl));
                const fullFileName = decodeURIComponent(finalUrl.substring(finalUrl.lastIndexOf('/') + 1));
                const fileType = document.getElementById('fileType').value;
                const altText = document.getElementById('alt').value;

                if (IFMUP_CONFIG.isFeaturedImageMode) {
                    if (window.parent && typeof window.parent.postMessage === 'function') {
                        window.parent.postMessage({
                            source: 'ibrowser',
                            context: 'featured_image',
                            payload: {
                                imageUrl: finalUrl,
                                imageName: fileName,
                                altText: altText
                            }
                        }, window.location.origin);
                    } else {
                        alert(t('alert_no_parent'));
                    }
                    if (window.self !== window.top) {
                        try { window.close(); } catch (e) {}
                    }
                    return;
                }

                const targetOrigin = getEditorOriginFromUrl();
                if (!targetOrigin) {
                    alert(t('alert_security_origin'));
                    return;
                }

                if (window.parent && typeof window.parent.postMessage === 'function') {
                    if (fileType === 'image') {
                        const returnData = {
                            src: finalUrl,
                            width: document.getElementById('width').value,
                            height: document.getElementById('height').value,
                            alt: altText,
                            border: document.getElementById('border').value,
                            fileType: fileType,
                            action: '',
                            className: '',
                            caption: 0,
                            captionText: '',
                            captionClass: ''
                        };
                        window.parent.postMessage({ mceAction: 'ibrowserReturnData', data: returnData }, targetOrigin);
                    } else {
                        let htmlContent = '';
                        const safeHref = escapeHtml(finalUrl);
                        const safeDisplayName = escapeHtml(fullFileName);
                        if (fileType === 'pdf') {
                            const docInfo = getDocIconAndColorJS(fullFileName);
                            const svgDataUrl = 'data:image/svg+xml;base64,' + btoa(docInfo.svg);
                            htmlContent = '<div style="margin: 15px 0;"><a href="' + safeHref + '" target="_blank" rel="noopener noreferrer" class="mceNonEditable" style="display: inline-flex; align-items: center; gap: 12px; padding: 10px 16px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; text-decoration: none !important; color: #1e293b !important; max-width: 320px;">'
                                + '<div style="width: 40px; height: 40px; border-radius: 6px; background-color: #ffffff; display: flex; align-items: center; justify-content: center; border: 1px solid #f1f5f9; flex-shrink: 0;"><img src="' + svgDataUrl + '" alt="" style="width: 24px; height: 24px; display: block; border: 0;" /></div>'
                                + '<div style="display: flex; flex-direction: column; overflow: hidden; text-align: left; max-width: 230px;"><span style="font-size: 13px; font-weight: 600; text-overflow: ellipsis; overflow: hidden; white-space: nowrap; color: #0f172a;" title="' + safeDisplayName + '">' + safeDisplayName + '</span><span style="font-size: 11px; color: #64748b; margin-top: 1px;">' + escapeHtml(docInfo.label) + '</span></div>'
                                + '</a></div><p>&nbsp;</p>';
                        } else if (fileType === 'video') {
                            const downloadSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#2970FF" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>';
                            const videoSvgDataUrl = 'data:image/svg+xml;base64,' + btoa(downloadSvg);
                            htmlContent = '<div style="text-align: center; margin: 15px 0;"><video controls style="max-width: 100%; height: auto; border-radius: 8px; border: 1px solid #e2e8f0;"><source src="' + safeHref + '">' + escapeHtml(t('video_not_supported')) + '</video><p><a href="' + safeHref + '" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; color: #2970FF; font-weight: bold; text-decoration: none; font-size: 13px;"><img src="' + videoSvgDataUrl + '" alt="" style="width: 16px; height: 16px; display: block; border: 0; margin-right: 4px;" /> ' + escapeHtml(t('video_download')) + '</a></p></div><p>&nbsp;</p>';
                        } else if (fileType === 'audio') {
                            const audioSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#a855f7" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13M9 9l12-2"/></svg>';
                            const audioSvgDataUrl = 'data:image/svg+xml;base64,' + btoa(audioSvg);
                            htmlContent = '<div style="text-align: center; margin: 15px 0;"><audio controls style="max-width: 100%;"><source src="' + safeHref + '">' + escapeHtml(t('audio_not_supported')) + '</audio><p><a href="' + safeHref + '" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 6px; color: #a855f7; font-weight: bold; text-decoration: none; font-size: 13px;"><img src="' + audioSvgDataUrl + '" alt="" style="width: 16px; height: 16px; display: block; border: 0; margin-right: 4px;" /> ' + escapeHtml(t('audio_download')) + '</a></p></div><p>&nbsp;</p>';
                        }
                        window.parent.postMessage({ mceAction: 'insertContent', content: htmlContent }, targetOrigin);
                        setTimeout(function () {
                            window.parent.postMessage({ mceAction: 'close' }, targetOrigin);
                        }, 100);
                    }
                } else {
                    alert(t('alert_no_parent'));
                }
            }

            function createFileElement(file, galleryType) {
                const divElem = document.createElement('div');
                divElem.className = 'file-item';
                const safeUrl = sanitizeSafeUrl(file.url);
                divElem.dataset.url = safeUrl;
                divElem.dataset.path = file.path_for_js || '';
                divElem.dataset.name = file.name || '';
                divElem.dataset.alt = file.alt_text || extractFileName(file.name || '');
                divElem.dataset.fileType = file.type || 'unknown';
                divElem.dataset.galleryType = galleryType;

                if (selectedFiles.some(function (f) { return f.src === safeUrl; })) {
                    divElem.classList.add('selected');
                }

                if (galleryType === 'user' && IFMUP_CONFIG.allowUserDelete) {
                    const delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'file-delete-btn';
                    delBtn.title = t('btn_delete_file_title');
                    delBtn.setAttribute('aria-label', t('btn_delete_file_title'));
                    const icon = document.createElement('i');
                    icon.className = 'fas fa-trash-alt';
                    delBtn.appendChild(icon);
                    divElem.appendChild(delBtn);
                }

                if (file.is_image) {
                    const img = document.createElement('img');
                    img.src = safeUrl || 'images/noPop.gif';
                    img.alt = file.alt_text || file.name || '';
                    img.loading = 'lazy';
                    divElem.appendChild(img);
                } else {
                    const iconBox = document.createElement('div');
                    const iconEl = document.createElement('i');
                    if (file.type === 'video') {
                        iconBox.className = 'file-icon video';
                        iconEl.className = 'fas fa-video';
                    } else if (file.type === 'audio') {
                        iconBox.className = 'file-icon audio';
                        iconEl.className = 'fas fa-music';
                    } else {
                        const docInfo = getDocIconAndColorJS(file.name || '');
                        iconBox.className = 'file-icon pdf';
                        iconBox.style.color = docInfo.color;
                        iconEl.className = docInfo.icon;
                    }
                    iconBox.appendChild(iconEl);
                    divElem.appendChild(iconBox);
                }

                const nameSpan = document.createElement('span');
                nameSpan.className = 'file-name';
                nameSpan.title = file.name || '';
                nameSpan.textContent = file.name || '';
                divElem.appendChild(nameSpan);

                if (galleryType === 'user' && file.modified_time) {
                    const dateSpan = document.createElement('span');
                    dateSpan.className = 'file-date';
                    dateSpan.textContent = new Date(file.modified_time * 1000).toLocaleDateString();
                    divElem.appendChild(dateSpan);
                }

                return divElem;
            }

            function handleFileItemDelete(itemEl) {
                const fileName = itemEl.dataset.name || '';
                const relPath = itemEl.dataset.path || '';
                const galleryType = itemEl.dataset.galleryType || 'user';
                if (!relPath || !window.confirm(t('confirm_delete_file', { name: fileName }))) {
                    return;
                }
                const csrfInput = document.getElementById('csrf_token_field');
                const body = new URLSearchParams({
                    action: 'delete_file',
                    gallery_type: galleryType,
                    relative_path: relPath,
                    access_token: IFMUP_CONFIG.accessToken,
                    csrf_token_field: csrfInput ? csrfInput.value : ''
                });
                fetch('upload.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body: body.toString()
                })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.status === 'success') {
                        const deletedUrl = itemEl.dataset.url;
                        selectedFiles = selectedFiles.filter(function (f) { return f.src !== deletedUrl; });
                        if (document.getElementById('surce').value === deletedUrl) {
                            document.getElementById('surce').value = '';
                            document.getElementById('thumbimg').src = 'images/noPop.gif';
                        }
                        itemEl.remove();
                        updateMultiSelectUI();
                    } else {
                        alert((data && data.message) ? data.message : t('msg_file_delete_error'));
                    }
                })
                .catch(function () {
                    alert(t('msg_file_delete_error'));
                });
            }

            function handleContainerClick(e) {
                const deleteBtn = e.target.closest('.file-delete-btn');
                if (deleteBtn) {
                    e.stopPropagation();
                    const itemToDelete = deleteBtn.closest('.file-item');
                    if (itemToDelete) handleFileItemDelete(itemToDelete);
                    return;
                }
                const item = e.target.closest('.file-item');
                if (!item) return;

                const galleryType = item.dataset.galleryType || 'general';
                const fileType = item.dataset.fileType || 'image';
                const isImage = (fileType === 'image');
                const fullUrl = sanitizeSafeUrl(item.dataset.url);
                const fileName = item.dataset.name || '';
                const defaultAlt = item.dataset.alt || extractFileName(fileName);

                if (detailsForm) {
                    detailsForm.dataset.galleryType = galleryType;
                }

                const isMulti = !IFMUP_CONFIG.isFeaturedImageMode && multiSelectCheckbox && (multiSelectCheckbox.checked || e.ctrlKey || e.metaKey);

                if (isMulti) {
                    if (isImage) {
                        const idx = selectedFiles.findIndex(function (f) { return f.src === fullUrl; });
                        if (idx > -1) {
                            selectedFiles.splice(idx, 1);
                            item.classList.remove('selected');
                        } else {
                            selectedFiles.push({ src: fullUrl, name: fileName, fileType: fileType, alt: defaultAlt });
                            item.classList.add('selected');
                        }
                        if (selectedFiles.length > 1 && !multiSelectCheckbox.checked) {
                            multiSelectCheckbox.checked = true;
                        }
                        updateMultiSelectUI();
                    }
                } else {
                    clearAllSelections();
                    if (isImage) {
                        selectedFiles.push({ src: fullUrl, name: fileName, fileType: fileType, alt: defaultAlt });
                        item.classList.add('selected');
                    }
                    updateMultiSelectUI();
                }

                const inSel = selectedFiles.find(function (f) { return f.src === fullUrl; });
                const altToShow = inSel ? inSel.alt : (isImage ? defaultAlt : '');
                updatePreviewPanel(fileType, fullUrl, altToShow);
            }

            function loadMoreGeneralImages() {
                if (isLoadingGeneralImages || !generalImagesHasMore || !generalListEl) return;
                isLoadingGeneralImages = true;
                if (generalLoadingEl) generalLoadingEl.style.display = 'block';
                if (loadMoreBtn) loadMoreBtn.disabled = true;

                const searchVal = (document.getElementById('generalSearchBox') || {}).value || '';
                const params = new URLSearchParams({
                    action: 'load_general_images',
                    access_token: IFMUP_CONFIG.accessToken,
                    offset: String(nextGeneralImagesOffset),
                    limit: String(IFMUP_CONFIG.batchSize),
                    search_term: searchVal,
                    file_type: currentGeneralFilter,
                    mode: IFMUP_CONFIG.isFeaturedImageMode ? 'featured_image' : ''
                });

                fetch('ibrowser.php?' + params.toString())
                    .then(function (r) {
                        isLoadingGeneralImages = false;
                        if (generalLoadingEl) generalLoadingEl.style.display = 'none';
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        return r.json();
                    })
                    .then(function (data) {
                        if (data.error) {
                            generalImagesHasMore = false;
                            if (loadMoreBtn) loadMoreBtn.style.display = 'none';
                            return;
                        }
                        const noMsg = generalListEl.querySelector('.no-files-message');
                        if (noMsg && data.images.length > 0) noMsg.remove();

                        data.images.forEach(function (file) {
                            generalListEl.appendChild(createFileElement(file, 'general'));
                        });

                        if (data.images.length === 0 && generalListEl.querySelectorAll('.file-item').length === 0) {
                            const p = document.createElement('p');
                            p.className = 'no-files-message';
                            p.textContent = t('no_search_results');
                            generalListEl.appendChild(p);
                        }

                        generalImagesHasMore = Boolean(data.has_more);
                        nextGeneralImagesOffset = Number(data.new_offset || 0);

                        if (loadMoreBtn) {
                            loadMoreBtn.style.display = generalImagesHasMore ? 'inline-block' : 'none';
                            loadMoreBtn.disabled = false;
                        }
                        if (noMoreGeneralEl) {
                            noMoreGeneralEl.style.display = (!generalImagesHasMore && data.images.length > 0) ? 'block' : 'none';
                        }
                    })
                    .catch(function () {
                        isLoadingGeneralImages = false;
                        generalImagesHasMore = false;
                        if (loadMoreBtn) {
                            loadMoreBtn.style.display = 'none';
                            loadMoreBtn.disabled = false;
                        }
                    });
            }

            function applyUserClientFilter() {
                if (!userListEl) return;
                userListEl.querySelectorAll('.file-item').forEach(function (el) {
                    const ft = el.dataset.fileType || '';
                    el.style.display = (currentUserFilter === 'all' || ft === currentUserFilter) ? '' : 'none';
                });
            }

            function searchGallery(searchTerm, galleryType) {
                if (galleryType === 'general') {
                    generalImagesHasMore = true;
                    nextGeneralImagesOffset = 0;
                    if (generalListEl) generalListEl.innerHTML = '';
                    if (noMoreGeneralEl) noMoreGeneralEl.style.display = 'none';
                    loadMoreGeneralImages();
                    return;
                }

                if (!userListEl) return;
                const noResultsEl = document.getElementById('userNoResultsMessage');
                const directoryList = document.querySelector('#userGalleryTab .directory-list');
                const dirItems = document.querySelectorAll('#userGalleryTab .directory-list li');

                if (searchTerm.trim() === '') {
                    userListEl.innerHTML = '';
                    (IFMUP_CONFIG.initialUserFiles || []).forEach(function (file) {
                        userListEl.appendChild(createFileElement(file, 'user'));
                    });
                    if (directoryList) directoryList.style.display = dirItems.length > 0 ? 'block' : 'none';
                    if (noResultsEl) noResultsEl.style.display = 'none';
                    applyUserClientFilter();
                    return;
                }

                if (directoryList) directoryList.style.display = 'none';
                userListEl.innerHTML = '<p style="margin:10px;"><i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(t('searching')) + '</p>';
                if (noResultsEl) noResultsEl.style.display = 'none';

                const params = new URLSearchParams({
                    action: 'search_gallery_content',
                    gallery_type: 'user',
                    access_token: IFMUP_CONFIG.accessToken,
                    search_term: searchTerm,
                    mode: IFMUP_CONFIG.isFeaturedImageMode ? 'featured_image' : ''
                });

                fetch('ibrowser.php?' + params.toString())
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        userListEl.innerHTML = '';
                        if (data.files && data.files.length > 0) {
                            data.files.forEach(function (file) {
                                userListEl.appendChild(createFileElement(file, 'user'));
                            });
                            applyUserClientFilter();
                        } else if (noResultsEl) {
                            noResultsEl.style.display = 'block';
                        }
                    })
                    .catch(function () {
                        userListEl.innerHTML = '<p style="margin:10px;color:red;"><i class="fas fa-exclamation-triangle"></i> ' + escapeHtml(t('search_error')) + '</p>';
                    });
            }

            document.addEventListener('DOMContentLoaded', function () {
                const langSelect = document.getElementById('ifmupLangSelector');
                if (langSelect) {
                    langSelect.addEventListener('change', function () {
                        const url = new URL(window.location.href);
                        url.searchParams.set('lang', this.value);
                        window.location.href = url.toString();
                    });
                }

                if (generalListEl) generalListEl.addEventListener('click', handleContainerClick);
                if (userListEl) userListEl.addEventListener('click', handleContainerClick);

                const clearBtn = document.getElementById('clearSelectionBtn');
                if (clearBtn) clearBtn.addEventListener('click', clearAllSelections);
                if (btnInsertManual) btnInsertManual.addEventListener('click', sendSelectedImageDataToEditor);
                if (loadMoreBtn) loadMoreBtn.addEventListener('click', loadMoreGeneralImages);
                if (detailsForm) detailsForm.addEventListener('submit', function (e) { e.preventDefault(); });

                const altInput = document.getElementById('alt');
                if (altInput) {
                    altInput.addEventListener('input', function () {
                        const curUrl = document.getElementById('surce').value;
                        if (!curUrl) return;
                        const file = selectedFiles.find(function (f) { return f.src === curUrl; });
                        if (file) file.alt = this.value;
                    });
                }

                if (multiSelectCheckbox) {
                    multiSelectCheckbox.addEventListener('change', function () {
                        if (!this.checked && selectedFiles.length > 1) {
                            const lastSelected = selectedFiles[selectedFiles.length - 1];
                            clearAllSelections();
                            selectedFiles = [lastSelected];
                            document.querySelectorAll('.file-item').forEach(function (el) {
                                if (el.dataset.url === lastSelected.src) el.classList.add('selected');
                            });
                            updateMultiSelectUI();
                        }
                    });
                }

                const genSearch = document.getElementById('generalSearchBox');
                if (genSearch) {
                    genSearch.addEventListener('input', function () {
                        clearTimeout(this._t);
                        const self = this;
                        this._t = setTimeout(function () { searchGallery(self.value, 'general'); }, 450);
                    });
                }

                const userSearch = document.getElementById('userSearchBox');
                if (userSearch) {
                    userSearch.addEventListener('input', function () {
                        clearTimeout(this._t);
                        const self = this;
                        this._t = setTimeout(function () { searchGallery(self.value, 'user'); }, 450);
                    });
                }

                document.querySelectorAll('.ifmup-type-filters').forEach(function (bar) {
                    bar.addEventListener('click', function (e) {
                        const pill = e.target.closest('.filter-pill');
                        if (!pill) return;
                        bar.querySelectorAll('.filter-pill').forEach(function (p) { p.classList.remove('active'); });
                        pill.classList.add('active');
                        const target = bar.dataset.target;
                        const type = pill.dataset.type || 'all';
                        if (target === 'general') {
                            currentGeneralFilter = type;
                            searchGallery((genSearch || {}).value || '', 'general');
                        } else {
                            currentUserFilter = type;
                            applyUserClientFilter();
                        }
                    });
                });

                document.querySelectorAll('.tab-nav .tab-link').forEach(function (button) {
                    button.addEventListener('click', function (e) {
                        e.preventDefault();
                        const tabId = this.dataset.tab;
                        document.querySelectorAll('.tab-nav .tab-link').forEach(function (btn) { btn.classList.remove('active'); });
                        document.querySelectorAll('.tab-content').forEach(function (content) { content.classList.remove('active'); });
                        this.classList.add('active');
                        const targetTab = document.getElementById(tabId);
                        if (targetTab) targetTab.classList.add('active');
                        try { localStorage.setItem('ibrowser_active_tab', tabId); } catch (err) {}
                    });
                });

                let savedTabId = null;
                try { savedTabId = localStorage.getItem('ibrowser_active_tab'); } catch (err) {}
                const initialTab = (savedTabId && document.getElementById(savedTabId)) ? savedTabId : IFMUP_CONFIG.defaultActiveTabId;
                const tabBtn = document.querySelector('.tab-link[data-tab="' + initialTab + '"]');
                const tabPane = document.getElementById(initialTab);
                if (tabBtn && tabPane) {
                    document.querySelectorAll('.tab-nav .tab-link').forEach(function (btn) { btn.classList.remove('active'); });
                    document.querySelectorAll('.tab-content').forEach(function (content) { content.classList.remove('active'); });
                    tabBtn.classList.add('active');
                    tabPane.classList.add('active');
                }
            });
        })();
    </script>
</body>
</html>
