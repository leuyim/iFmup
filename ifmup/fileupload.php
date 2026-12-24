<?php
declare(strict_types=1);

define('IFMUP_INTERNAL', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/extdata.php';

$accessToken = $_GET['access_token'] ?? $_POST['access_token'] ?? null;
$tokenPayload = ifmup_require_valid_auth(is_string($accessToken) ? $accessToken : null, false);
$validAccessTokenForLinks = (string)$accessToken;
$userContextFromToken = $tokenPayload['ctx'];
$defaultGallery = (string)($_GET['default_gallery'] ?? '');
$context = (string)($_GET['context'] ?? '');
$isFeaturedImageMode = ($context === 'featured_image');

$currentUserGalleryPhysicalPath = rtrim(USER_GALLERIES_BASE_PHYSICAL, '/\\') . DIRECTORY_SEPARATOR . $userContextFromToken;
if (IFMUP_ENABLE_USER_GALLERY && !is_dir($currentUserGalleryPhysicalPath)) {
    if (!@mkdir($currentUserGalleryPhysicalPath, 0755, true) && !is_dir($currentUserGalleryPhysicalPath)) {
        http_response_code(500);
        die(htmlspecialchars(ifmup_t('err_user_dir_create'), ENT_QUOTES, 'UTF-8'));
    }
}

$csrfTokenValue = ifmup_issue_csrf_cookie();
$cspNonce = ifmup_get_csp_nonce();
$currentLang = IfmupI18n::getLang();

function list_direct_subdirectories_fu(string $basePath, string $userDirNameForDisplay): array
{
    $subdirs = [];
    try {
        if (!is_dir($basePath) || !is_readable($basePath)) {
            return [];
        }
        $iterator = new DirectoryIterator($basePath);
        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot() || !$fileInfo->isDir() || $fileInfo->isLink()) {
                continue;
            }
            $name = $fileInfo->getFilename();
            $subdirs[] = [
                'name'                => $name,
                'relative_path_value' => $name,
                'display_name'        => $userDirNameForDisplay . '/' . $name,
            ];
        }
    } catch (Exception $e) {
        error_log('iFmup FileUpload list dir error: ' . $e->getMessage());
    }
    usort($subdirs, fn($a, $b) => strtolower((string)$a['name']) <=> strtolower((string)$b['name']));
    return $subdirs;
}

$destinationUserSubfolders = IFMUP_ENABLE_USER_GALLERY
    ? list_direct_subdirectories_fu($currentUserGalleryPhysicalPath, $userContextFromToken)
    : [];

$memoryLimit = (string)(ini_get('memory_limit') ?: 'N/A');
$maxExecutionTime = (string)(ini_get('max_execution_time') ?: '0');

$displayableMessages = [];
if (isset($_GET['status_count']) && is_numeric($_GET['status_count'])) {
    $messageCount = min(20, max(0, (int)$_GET['status_count']));
    for ($i = 0; $i < $messageCount; $i++) {
        $typeKey = 'msg_type_' . $i;
        $textKey = 'msg_text_' . $i;
        if (isset($_GET[$typeKey], $_GET[$textKey]) && is_string($_GET[$typeKey]) && is_string($_GET[$textKey])) {
            $allowedTypes = ['success', 'error', 'info', 'warning'];
            $safeType = in_array($_GET[$typeKey], $allowedTypes, true) ? $_GET[$typeKey] : 'info';
            $displayableMessages[] = [
                'type' => $safeType,
                'text' => (string)$_GET[$textKey],
            ];
        }
    }
}

$allowedExtsForUpload = $isFeaturedImageMode ? ALLOWED_IMAGE_EXTS : ALLOWED_ALL_EXTS;
$acceptAttr = implode(',', array_map(fn($e) => '.' . $e, $allowedExtsForUpload));
$allowedTypesUpper = strtoupper(implode(', ', $allowedExtsForUpload));
$maxFileSizeMb = (int)round(IFMUP_MAX_FILE_SIZE_BYTES / (1024 * 1024));
$chunkSizeBytes = IFMUP_CHUNK_SIZE_BYTES;

$editorOriginParam = (string)($_GET['editorOrigin'] ?? '');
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

$defaultIsUser = ($defaultGallery === 'user') || (!IFMUP_ENABLE_GENERAL_GALLERY && IFMUP_ENABLE_USER_GALLERY);
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Pragma" content="no-cache">
    <title><?php echo htmlspecialchars(ifmup_t('title_upload'), ENT_QUOTES, 'UTF-8'); ?></title>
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
                    <li><a href="fileupload.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" class="active" title="<?php echo htmlspecialchars(ifmup_t('nav_upload'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-upload"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_upload'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
                    <li><a id="galleryNavLink" href="ibrowser.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-images"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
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

    <main class="ifmup-container ifmup-upload-page">
        <?php if (!empty($displayableMessages)): ?>
            <div class="messages-container">
                <?php foreach ($displayableMessages as $msg): ?>
                    <div class="message message-<?php echo htmlspecialchars($msg['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($msg['text'], ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="ifmup-panel">
            <h2><i class="fas fa-cloud-upload-alt"></i> <?php echo htmlspecialchars(ifmup_t('upload_panel_title'), ENT_QUOTES, 'UTF-8'); ?></h2>
            <form id="ifmupUploadForm" action="upload.php" method="POST" enctype="multipart/form-data" class="ifmup-form">
                <input type="hidden" id="access_token_field" name="access_token" value="<?php echo htmlspecialchars($validAccessTokenForLinks, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" id="csrf_token_field" name="csrf_token_field" value="<?php echo htmlspecialchars($csrfTokenValue, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" id="context_field" name="context" value="<?php echo htmlspecialchars($context, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="user_subfolder_path" id="user_subfolder_path_hidden" value="">
                <input type="hidden" name="default_gallery" value="<?php echo htmlspecialchars($defaultGallery, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-group">
                    <label><?php echo htmlspecialchars(ifmup_t('upload_dest_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <div class="destination-list">
                        <?php if (IFMUP_ENABLE_GENERAL_GALLERY): ?>
                            <div class="destination-item">
                                <input type="radio" id="dest_general" name="destination_gallery_type" value="general"<?php echo !$defaultIsUser ? ' checked' : ''; ?>>
                                <label for="dest_general">
                                    <i class="fas fa-globe-americas" style="color:#007bff;"></i>
                                    <strong><?php echo htmlspecialchars(ifmup_t('upload_dest_general'), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <small>(<?php echo htmlspecialchars(ifmup_t('upload_dest_general_hint'), ENT_QUOTES, 'UTF-8'); ?>)</small>
                                </label>
                            </div>
                        <?php endif; ?>

                        <?php if (IFMUP_ENABLE_USER_GALLERY): ?>
                            <div class="destination-item">
                                <input type="radio" id="dest_user_root" name="destination_gallery_type" value="user_root"<?php echo $defaultIsUser ? ' checked' : ''; ?>>
                                <label for="dest_user_root">
                                    <i class="fas fa-user-circle" style="color:#28a745;"></i>
                                    <?php echo htmlspecialchars(ifmup_t('upload_dest_user_root', ['user' => $userContextFromToken]), ENT_QUOTES, 'UTF-8'); ?>
                                </label>
                            </div>
                            <?php if (!empty($destinationUserSubfolders)): ?>
                                <?php foreach ($destinationUserSubfolders as $idx => $folder): ?>
                                    <div class="destination-item">
                                        <input type="radio" id="dest_user_sub_<?php echo $idx; ?>" name="destination_gallery_type" value="user_subfolder" data-subfolder-path="<?php echo htmlspecialchars($folder['relative_path_value'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <label for="dest_user_sub_<?php echo $idx; ?>">
                                            <i class="fas fa-folder" style="color:#ffc107;"></i>
                                            <?php echo htmlspecialchars(ifmup_t('upload_dest_user_sub', ['path' => $folder['display_name']]), ENT_QUOTES, 'UTF-8'); ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <small class="form-note"><?php echo htmlspecialchars(ifmup_t('upload_no_subfolders'), ENT_QUOTES, 'UTF-8'); ?></small>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="archivos_upload"><?php echo htmlspecialchars(ifmup_t('upload_files_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <div id="ifmupDropZone" class="ifmup-dropzone" tabindex="0">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <div class="ifmup-dropzone-title"><?php echo htmlspecialchars(ifmup_t('upload_dropzone_title'), ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="ifmup-dropzone-sub"><?php echo htmlspecialchars(ifmup_t('upload_dropzone_sub'), ENT_QUOTES, 'UTF-8'); ?></div>
                        <input type="file" name="archivo[]" id="archivos_upload" multiple required accept="<?php echo htmlspecialchars($acceptAttr, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <small class="form-note"><?php echo htmlspecialchars(ifmup_t('upload_allowed_types', ['types' => $allowedTypesUpper]), ENT_QUOTES, 'UTF-8'); ?></small>
                    <small class="form-note"><?php echo htmlspecialchars(ifmup_t('upload_max_size', ['size' => $maxFileSizeMb]), ENT_QUOTES, 'UTF-8'); ?></small>
                </div>

                <div class="form-group">
                    <label for="resize_max_dimension"><?php echo htmlspecialchars(ifmup_t('upload_resize_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                    <select id="resize_max_dimension" name="resize_max_dimension">
                        <option value="="><?php echo htmlspecialchars(ifmup_t('upload_resize_original'), ENT_QUOTES, 'UTF-8'); ?></option>
                        <option value="1920">Max 1920 px</option>
                        <option value="1280">Max 1280 px</option>
                        <option value="1024">Max 1024 px</option>
                        <option value="800">Max 800 px</option>
                        <option value="600">Max 600 px</option>
                    </select>
                    <small class="form-note"><?php echo htmlspecialchars(ifmup_t('upload_resize_hint'), ENT_QUOTES, 'UTF-8'); ?></small>
                </div>

                <button type="submit" class="btn-primary" id="submitButton">
                    <i class="fas fa-upload"></i> <?php echo htmlspecialchars(ifmup_t('upload_btn_submit'), ENT_QUOTES, 'UTF-8'); ?>
                </button>
            </form>

            <div id="uploading" style="display:none; margin-top: 20px;">
                <p id="uploadProgressStatus"><?php echo htmlspecialchars(ifmup_t('upload_progress_starting'), ENT_QUOTES, 'UTF-8'); ?></p>
                <div class="progress-bar-container">
                    <div id="overallProgressBar" class="progress-bar">0%</div>
                </div>
                <ul id="fileUploadList"></ul>
            </div>
        </section>

        <?php if (IFMUP_ENABLE_USER_GALLERY): ?>
            <section class="ifmup-panel">
                <h2><i class="fas fa-folder-plus"></i> <?php echo htmlspecialchars(ifmup_t('folders_panel_title'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <form action="upload.php" method="POST" class="ifmup-form ifmup-form-inline" style="margin-bottom: 1.5rem;">
                    <input type="hidden" name="access_token" value="<?php echo htmlspecialchars($validAccessTokenForLinks, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token_field" value="<?php echo htmlspecialchars($csrfTokenValue, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" value="create_folder">
                    <input type="hidden" name="default_gallery" value="<?php echo htmlspecialchars($defaultGallery, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="editorOrigin" value="<?php echo htmlspecialchars($editorOriginParam, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="context" value="<?php echo htmlspecialchars($context, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="lang" value="<?php echo htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-group">
                        <label for="new_folder_name_user"><?php echo htmlspecialchars(ifmup_t('folders_create_label'), ENT_QUOTES, 'UTF-8'); ?></label>
                        <input type="text" id="new_folder_name_user" name="new_folder_name" required pattern="[a-zA-Z0-9_-]+" title="<?php echo htmlspecialchars(ifmup_t('folders_create_hint'), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn-primary"><i class="fas fa-plus-circle"></i> <?php echo htmlspecialchars(ifmup_t('folders_create_btn'), ENT_QUOTES, 'UTF-8'); ?></button>
                </form>

                <hr style="margin: 1.5rem 0; border: 0; border-top: 1px solid #eee;">
                <h4><?php echo htmlspecialchars(ifmup_t('folders_delete_title'), ENT_QUOTES, 'UTF-8'); ?></h4>
                <?php if (empty($destinationUserSubfolders)): ?>
                    <p class="no-files-message"><?php echo htmlspecialchars(ifmup_t('folders_delete_empty'), ENT_QUOTES, 'UTF-8'); ?></p>
                <?php else: ?>
                    <?php foreach ($destinationUserSubfolders as $folder): ?>
                        <form action="upload.php" method="POST" class="ifmup-form-inline destination-item ifmup-delete-folder-form"
                              data-confirm="<?php echo htmlspecialchars(ifmup_t('folders_delete_confirm', ['name' => $folder['name']]), ENT_QUOTES, 'UTF-8'); ?>"
                              style="margin-bottom: 0.5rem; padding: 0.5rem; background-color: #f8f9fa; border-radius: 0.25rem;">
                            <input type="hidden" name="access_token" value="<?php echo htmlspecialchars($validAccessTokenForLinks, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="csrf_token_field" value="<?php echo htmlspecialchars($csrfTokenValue, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="delete_folder">
                            <input type="hidden" name="folder_to_delete_relative" value="<?php echo htmlspecialchars($folder['relative_path_value'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="default_gallery" value="<?php echo htmlspecialchars($defaultGallery, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="editorOrigin" value="<?php echo htmlspecialchars($editorOriginParam, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="context" value="<?php echo htmlspecialchars($context, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="lang" value="<?php echo htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8'); ?>">
                            <span style="flex-grow:1;"><i class="fas fa-folder" style="color:#ffc107;"></i> /<?php echo htmlspecialchars($folder['display_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <button type="submit" class="btn-danger btn-small">
                                <i class="fas fa-trash-alt"></i> <?php echo htmlspecialchars(ifmup_t('folders_delete_btn'), ENT_QUOTES, 'UTF-8'); ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <div class="server-limits">
            <small><?php echo htmlspecialchars(ifmup_t('upload_server_limits', ['mem' => $memoryLimit, 'time' => $maxExecutionTime]), ENT_QUOTES, 'UTF-8'); ?></small>
        </div>
    </main>

    <script nonce="<?php echo htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8'); ?>">
        window.IFMUP_I18N = <?php echo IfmupI18n::exportJsonForJs(); ?>;
        window.IFMUP_CHUNK_SIZE = <?php echo $chunkSizeBytes; ?>;
        window.IFMUP_LANG = <?php echo json_encode($currentLang); ?>;
    </script>
    <script src="iframe_context_sync.js"></script>
    <script src="upload_handler.js"></script>
    <script nonce="<?php echo htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8'); ?>">
        document.addEventListener('DOMContentLoaded', function () {
            const langSelect = document.getElementById('ifmupLangSelector');
            if (langSelect) {
                langSelect.addEventListener('change', function () {
                    const url = new URL(window.location.href);
                    url.searchParams.set('lang', this.value);
                    window.location.href = url.toString();
                });
            }

            const form = document.getElementById('ifmupUploadForm');
            if (form) {
                const radios = form.querySelectorAll('input[name="destination_gallery_type"]');
                const hiddenSubfolderPathInput = document.getElementById('user_subfolder_path_hidden');
                radios.forEach(function (radio) {
                    radio.addEventListener('change', function () {
                        if (this.value === 'user_subfolder' && this.dataset.subfolderPath && hiddenSubfolderPathInput) {
                            hiddenSubfolderPathInput.value = this.dataset.subfolderPath;
                        } else if (hiddenSubfolderPathInput) {
                            hiddenSubfolderPathInput.value = '';
                        }
                    });
                });
                const checkedSub = form.querySelector('input[name="destination_gallery_type"][value="user_subfolder"]:checked');
                if (checkedSub && checkedSub.dataset.subfolderPath && hiddenSubfolderPathInput) {
                    hiddenSubfolderPathInput.value = checkedSub.dataset.subfolderPath;
                }
            }

            document.querySelectorAll('.ifmup-delete-folder-form').forEach(function (deleteForm) {
                deleteForm.addEventListener('submit', function (e) {
                    const msg = this.dataset.confirm || 'Confirm delete?';
                    if (!window.confirm(msg)) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>
