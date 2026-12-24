<?php
declare(strict_types=1);

define('IFMUP_INTERNAL', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/extdata.php';

$action = (string)($_POST['action'] ?? $_GET['action'] ?? '');
$isJsonAction = in_array($action, ['upload_chunk', 'clear_chunks', 'delete_file'], true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    ifmup_send_security_headers($isJsonAction);
    http_response_code(405);
    if ($isJsonAction) {
        die(json_encode(['status' => 'error', 'message' => ifmup_t('err_method_not_allowed')]));
    }
    die(htmlspecialchars(ifmup_t('err_method_not_allowed'), ENT_QUOTES, 'UTF-8'));
}

$accessToken = $_POST['access_token'] ?? $_GET['access_token'] ?? null;
$tokenPayload = ifmup_require_valid_auth(is_string($accessToken) ? $accessToken : null, $isJsonAction);
$userContextFromToken = $tokenPayload['ctx'];

$csrfTokenFromField = (string)($_POST['csrf_token_field'] ?? '');
if (!ifmup_verify_csrf($csrfTokenFromField)) {
    ifmup_security_log('csrf_failed', ['action' => $action, 'ctx' => $userContextFromToken]);
    http_response_code(403);
    if ($isJsonAction) {
        die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_csrf')]));
    }
    die(htmlspecialchars(ifmup_t('err_invalid_csrf'), ENT_QUOTES, 'UTF-8'));
}

define('UPLOAD_TEMP_DIR', rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'ifmup_chunks' . DIRECTORY_SEPARATOR);
define('MAX_CHUNK_COUNT', 200);

$userBaseGalleryPhysicalPath = rtrim(USER_GALLERIES_BASE_PHYSICAL, '/\\') . DIRECTORY_SEPARATOR . $userContextFromToken;
$physicalGeneralGalleryPath = rtrim(GENERAL_GALLERY_PHYSICAL_PATH, '/\\');

if (!is_dir(UPLOAD_TEMP_DIR)) {
    if (!@mkdir(UPLOAD_TEMP_DIR, 0700, true) && !is_dir(UPLOAD_TEMP_DIR)) {
        http_response_code(500);
        if ($isJsonAction) {
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_temp_dir_create')]));
        }
        die(htmlspecialchars(ifmup_t('err_temp_dir_create'), ENT_QUOTES, 'UTF-8'));
    }
}

if (IFMUP_ENABLE_USER_GALLERY && !is_dir($userBaseGalleryPhysicalPath)) {
    if (!@mkdir($userBaseGalleryPhysicalPath, 0755, true) && !is_dir($userBaseGalleryPhysicalPath)) {
        http_response_code(500);
        if ($isJsonAction) {
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_user_dir_create')]));
        }
        die(htmlspecialchars(ifmup_t('err_user_dir_create'), ENT_QUOTES, 'UTF-8'));
    }
    if (IFMUP_MODE === 'standalone') {
        ifmup_ensure_upload_dir_htaccess($userBaseGalleryPhysicalPath);
    }
}

function get_mime_file_type_up(string $extension): string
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

function safe_delete_directory_recursive_up(string $dirPath): bool
{
    if (!is_dir($dirPath)) {
        return true;
    }
    if (is_link($dirPath)) {
        return @unlink($dirPath);
    }
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirPath, RecursiveDirectoryIterator::SKIP_DOTS | RecursiveDirectoryIterator::CURRENT_AS_PATHNAME),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $filePathname) {
            if (is_dir($filePathname) && !is_link($filePathname)) {
                if (!@rmdir($filePathname)) {
                    return false;
                }
            } else {
                if (!@unlink($filePathname)) {
                    return false;
                }
            }
        }
        return @rmdir($dirPath);
    } catch (Exception $e) {
        error_log('iFmup delete_dir error: ' . $e->getMessage());
        return false;
    }
}

function resize_image_up(string $sourcePath, string $destinationPath, int $maxDimension): bool
{
    $imageInfo = @getimagesize($sourcePath);
    if (!$imageInfo) {
        return false;
    }
    list($origWidth, $origHeight, $imageType) = $imageInfo;
    if ($origWidth <= 0 || $origHeight <= 0) {
        return false;
    }

    if ($origWidth <= $maxDimension && $origHeight <= $maxDimension) {
        if ($sourcePath !== $destinationPath && !@copy($sourcePath, $destinationPath)) {
            return false;
        }
        return true;
    }

    $sourceImage = null;
    switch ($imageType) {
        case IMAGETYPE_JPEG:
            $sourceImage = @imagecreatefromjpeg($sourcePath);
            break;
        case IMAGETYPE_PNG:
            $sourceImage = @imagecreatefrompng($sourcePath);
            break;
        case IMAGETYPE_GIF:
            $sourceImage = @imagecreatefromgif($sourcePath);
            break;
        case IMAGETYPE_WEBP:
            if (function_exists('imagecreatefromwebp')) {
                $sourceImage = @imagecreatefromwebp($sourcePath);
            }
            break;
        case defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1:
            if (function_exists('imagecreatefromavif')) {
                $sourceImage = @imagecreatefromavif($sourcePath);
            }
            break;
        default:
            return false;
    }
    if (!$sourceImage) {
        return false;
    }

    $ratio = $origWidth / $origHeight;
    if ($origWidth > $origHeight) {
        $newWidth = $maxDimension;
        $newHeight = (int)round($newWidth / $ratio);
    } else {
        $newHeight = $maxDimension;
        $newWidth = (int)round($newHeight * $ratio);
    }
    $newWidth = max(1, $newWidth);
    $newHeight = max(1, $newHeight);

    $resizedImage = @imagecreatetruecolor($newWidth, $newHeight);
    if (!$resizedImage) {
        imagedestroy($sourceImage);
        return false;
    }

    if (
        $imageType === IMAGETYPE_PNG
        || $imageType === IMAGETYPE_GIF
        || $imageType === IMAGETYPE_WEBP
        || (defined('IMAGETYPE_AVIF') && $imageType === IMAGETYPE_AVIF)
    ) {
        @imagealphablending($resizedImage, false);
        @imagesavealpha($resizedImage, true);
        $transparent = @imagecolorallocatealpha($resizedImage, 255, 255, 255, 127);
        if ($transparent !== false) {
            @imagefilledrectangle($resizedImage, 0, 0, $newWidth, $newHeight, $transparent);
        }
    }

    if (!@imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight)) {
        imagedestroy($sourceImage);
        imagedestroy($resizedImage);
        return false;
    }

    if ((file_exists($destinationPath) && !is_writable($destinationPath)) || !is_writable(dirname($destinationPath))) {
        imagedestroy($sourceImage);
        imagedestroy($resizedImage);
        return false;
    }

    $success = false;
    switch ($imageType) {
        case IMAGETYPE_JPEG:
            $success = @imagejpeg($resizedImage, $destinationPath, 85);
            break;
        case IMAGETYPE_PNG:
            $success = @imagepng($resizedImage, $destinationPath, 7);
            break;
        case IMAGETYPE_GIF:
            $success = @imagegif($resizedImage, $destinationPath);
            break;
        case IMAGETYPE_WEBP:
            if (function_exists('imagewebp')) {
                $success = @imagewebp($resizedImage, $destinationPath, 85);
            }
            break;
        case defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : -1:
            if (function_exists('imageavif')) {
                $success = @imageavif($resizedImage, $destinationPath, 60);
            }
            break;
    }
    imagedestroy($sourceImage);
    imagedestroy($resizedImage);
    return $success;
}

function reassemble_file_up(string $chunkDir, string $safeTempFilename, int $totalChunks): ?string
{
    $finalPath = $chunkDir . DIRECTORY_SEPARATOR . $safeTempFilename;
    if (file_exists($finalPath)) {
        @unlink($finalPath);
    }

    $finalFileHandle = @fopen($finalPath, 'wb');
    if (!$finalFileHandle) {
        return null;
    }

    $accumulatedSize = 0;
    for ($i = 0; $i < $totalChunks; $i++) {
        $chunkFile = $chunkDir . DIRECTORY_SEPARATOR . 'chunk_' . $i;
        $chunkHandle = @fopen($chunkFile, 'rb');
        if (!$chunkHandle) {
            @fclose($finalFileHandle);
            @unlink($finalPath);
            return null;
        }

        while (!feof($chunkHandle)) {
            $data = fread($chunkHandle, 8192);
            if ($data === false) {
                @fclose($chunkHandle);
                @fclose($finalFileHandle);
                @unlink($finalPath);
                return null;
            }
            $accumulatedSize += strlen($data);
            if ($accumulatedSize > IFMUP_MAX_FILE_SIZE_BYTES) {
                @fclose($chunkHandle);
                @fclose($finalFileHandle);
                @unlink($finalPath);
                return null;
            }
            fwrite($finalFileHandle, $data);
        }
        @fclose($chunkHandle);
        @unlink($chunkFile);
    }

    @fclose($finalFileHandle);
    return $finalPath;
}

function process_final_file_up(
    string $chunkDir,
    string $finalPathTemp,
    string $sanitizedFilename,
    string $fileExtension,
    int $expectedFileSize,
    string $destinationDirRelativeClean,
    string $uploadTargetBasePhysicalDir,
    bool $isGeneralGalleryUpload,
    string $resizeMaxDimRaw,
    bool $isFeaturedImageMode,
    string $userContext
): array {
    $actualSize = @filesize($finalPathTemp);
    if ($actualSize === false || (int)$actualSize !== $expectedFileSize) {
        safe_delete_directory_recursive_up($chunkDir);
        return ['status' => 'error', 'http_code' => 400, 'message' => ifmup_t('err_integrity_size')];
    }

    // Strict server-side MIME / magic-byte / image validation BEFORE moving into webroot
    $validation = ifmup_validate_file_content($finalPathTemp, $fileExtension, $isFeaturedImageMode);
    if (!$validation['ok']) {
        ifmup_security_log('rejected_upload_content', [
            'ctx'  => $userContext,
            'ext'  => $fileExtension,
            'mime' => $validation['detected_mime'],
            'key'  => $validation['error_key'],
        ]);
        safe_delete_directory_recursive_up($chunkDir);
        return [
            'status'    => 'error',
            'http_code' => 400,
            'message'   => ifmup_t($validation['error_key'], ['mime' => $validation['detected_mime']]),
        ];
    }

    $uploadDestinationDirValidated = ifmup_resolve_safe_path($uploadTargetBasePhysicalDir, $destinationDirRelativeClean, true, true);
    if ($uploadDestinationDirValidated === null) {
        safe_delete_directory_recursive_up($chunkDir);
        return ['status' => 'error', 'http_code' => 400, 'message' => ifmup_t('err_dest_dir_invalid')];
    }

    $targetFilePath = $uploadDestinationDirValidated . DIRECTORY_SEPARATOR . $sanitizedFilename;
    $counter = 1;
    $filenameWithoutExt = pathinfo($sanitizedFilename, PATHINFO_FILENAME);
    while (file_exists($targetFilePath)) {
        $targetFilePath = $uploadDestinationDirValidated . DIRECTORY_SEPARATOR . $filenameWithoutExt . '_' . $counter++ . '.' . $fileExtension;
    }
    $finalUploadedFilenameOnDisk = basename($targetFilePath);

    if (!@rename($finalPathTemp, $targetFilePath)) {
        safe_delete_directory_recursive_up($chunkDir);
        return ['status' => 'error', 'http_code' => 500, 'message' => ifmup_t('err_move_final_file', ['name' => $finalUploadedFilenameOnDisk])];
    }
    @chmod($targetFilePath, 0644);
    if (IFMUP_MODE === 'standalone') {
        ifmup_ensure_upload_dir_htaccess($uploadDestinationDirValidated);
    }

    $protocol = ifmup_is_https() ? 'https' : 'http';
    $host = ifmup_get_safe_host();
    $baseUrl = $protocol . '://' . $host;
    $subSegment = ($destinationDirRelativeClean === '') ? '' : rawurlencode($destinationDirRelativeClean) . '/';

    if ($isGeneralGalleryUpload) {
        $fileUrl = $baseUrl . rtrim(GENERAL_GALLERY_URL, '/') . '/' . $subSegment . rawurlencode($finalUploadedFilenameOnDisk);
    } else {
        $fileUrl = $baseUrl . rtrim(USER_GALLERIES_BASE_URL, '/') . '/' . rawurlencode($userContext) . '/' . $subSegment . rawurlencode($finalUploadedFilenameOnDisk);
    }

    $isImage = in_array($fileExtension, ALLOWED_IMAGE_EXTS, true);
    if ($isImage && $resizeMaxDimRaw !== '=' && is_numeric($resizeMaxDimRaw)) {
        $maxDim = (int)$resizeMaxDimRaw;
        if ($maxDim >= 50 && $maxDim <= 8192) {
            resize_image_up($targetFilePath, $targetFilePath, $maxDim);
        }
    }

    if ($isGeneralGalleryUpload) {
        $dbGeneral = get_general_gallery_db_connection();
        if ($dbGeneral) {
            try {
                $fileType = get_mime_file_type_up($fileExtension);
                $baseTitle = pathinfo($finalUploadedFilenameOnDisk, PATHINFO_FILENAME);
                $stmt = $dbGeneral->prepare(
                    "INSERT OR REPLACE INTO general_images (filename, date_added, alt_text, title, filepath, file_type)
                     VALUES (:filename, :date_added, :alt_text, :title, :filepath, :file_type)"
                );
                $stmt->bindValue(':filename', $finalUploadedFilenameOnDisk);
                $stmt->bindValue(':date_added', time(), PDO::PARAM_INT);
                $stmt->bindValue(':alt_text', $baseTitle);
                $stmt->bindValue(':title', $baseTitle);
                $stmt->bindValue(':filepath', $destinationDirRelativeClean);
                $stmt->bindValue(':file_type', $fileType);
                $stmt->execute();
            } catch (PDOException $e) {
                error_log('iFmup general_gallery insert error: ' . $e->getMessage());
            }
        }
    }

    safe_delete_directory_recursive_up($chunkDir);
    return [
        'status'   => 'success',
        'filename' => $finalUploadedFilenameOnDisk,
        'url'      => $fileUrl,
    ];
}

$isFeaturedImageMode = (($_POST['context'] ?? $_GET['context'] ?? '') === 'featured_image');

switch ($action) {
    case 'create_folder':
    case 'delete_folder':
        if (!IFMUP_ENABLE_USER_GALLERY) {
            http_response_code(403);
            die(htmlspecialchars(ifmup_t('err_invalid_action'), ENT_QUOTES, 'UTF-8'));
        }
        $statusMessages = [];
        if ($action === 'create_folder') {
            $newFolderNameRaw = (string)($_POST['new_folder_name'] ?? '');
            $newFolderName = ifmup_sanitize_name_component($newFolderNameRaw, false);
            if ($newFolderName === '' || ifmup_str_starts_with($newFolderName, 'invalid_')) {
                $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_invalid_name')];
            } else {
                $newFolderPath = ifmup_resolve_safe_path($userBaseGalleryPhysicalPath, $newFolderName, false, false);
                if ($newFolderPath === null) {
                    $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_invalid_name')];
                } elseif (file_exists($newFolderPath)) {
                    $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_already_exists', ['name' => $newFolderName])];
                } elseif (!@mkdir($newFolderPath, 0755) && !is_dir($newFolderPath)) {
                    $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_create_error', ['name' => $newFolderName])];
                } else {
                    if (IFMUP_MODE === 'standalone') {
                        ifmup_ensure_upload_dir_htaccess($newFolderPath);
                    }
                    $statusMessages[] = ['type' => 'success', 'text' => ifmup_t('folder_created', ['name' => $newFolderName])];
                }
            }
        } else {
            $folderToDeleteRaw = (string)($_POST['folder_to_delete_relative'] ?? '');
            $folderToDeleteRelative = ifmup_sanitize_name_component($folderToDeleteRaw, false);
            if ($folderToDeleteRelative === '' || ifmup_str_starts_with($folderToDeleteRelative, 'invalid_')) {
                $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_delete_invalid')];
            } else {
                $folderPathToDelete = ifmup_resolve_safe_path($userBaseGalleryPhysicalPath, $folderToDeleteRelative, true, true);
                if ($folderPathToDelete === null || $folderPathToDelete === realpath($userBaseGalleryPhysicalPath)) {
                    $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_not_found')];
                } elseif (safe_delete_directory_recursive_up($folderPathToDelete)) {
                    $statusMessages[] = ['type' => 'success', 'text' => ifmup_t('folder_deleted', ['name' => $folderToDeleteRelative])];
                } else {
                    $statusMessages[] = ['type' => 'error', 'text' => ifmup_t('folder_delete_error', ['name' => $folderToDeleteRelative])];
                }
            }
        }

        $redirectParams = [
            'access_token' => $accessToken,
            'lang'         => IfmupI18n::getLang(),
        ];
        $defaultGallery = (string)($_POST['default_gallery'] ?? $_GET['default_gallery'] ?? '');
        if ($defaultGallery !== '') {
            $redirectParams['default_gallery'] = $defaultGallery;
        }
        $editorOrigin = (string)($_POST['editorOrigin'] ?? $_GET['editorOrigin'] ?? '');
        if ($editorOrigin !== '') {
            $redirectParams['editorOrigin'] = $editorOrigin;
        }
        if ($isFeaturedImageMode) {
            $redirectParams['context'] = 'featured_image';
        }
        if (!empty($statusMessages)) {
            $redirectParams['status_count'] = count($statusMessages);
            foreach ($statusMessages as $idx => $msg) {
                $redirectParams['msg_type_' . $idx] = $msg['type'];
                $redirectParams['msg_text_' . $idx] = $msg['text'];
            }
        }
        header('Location: fileupload.php?' . http_build_query($redirectParams));
        exit;

    case 'delete_file':
        $galleryType = (string)($_POST['gallery_type'] ?? 'user');
        $relativeFile = (string)($_POST['relative_path'] ?? '');
        if ($galleryType === 'user') {
            if (!IFMUP_ENABLE_USER_GALLERY || !IFMUP_ALLOW_USER_FILE_DELETE) {
                http_response_code(403);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));
            }
            $targetFile = ifmup_resolve_safe_path($userBaseGalleryPhysicalPath, $relativeFile, true, false);
            if ($targetFile === null || !is_file($targetFile) || is_link($targetFile)) {
                http_response_code(404);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('msg_file_delete_error')]));
            }
            if (@unlink($targetFile)) {
                ifmup_security_log('user_file_deleted', ['ctx' => $userContextFromToken, 'file' => basename($targetFile)]);
                die(json_encode(['status' => 'success', 'message' => ifmup_t('msg_file_deleted', ['name' => basename($targetFile)])]));
            }
            http_response_code(500);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('msg_file_delete_error')]));
        }

        if ($galleryType === 'general') {
            if (!IFMUP_ENABLE_GENERAL_GALLERY || !IFMUP_ALLOW_GENERAL_FILE_DELETE) {
                http_response_code(403);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));
            }
            $targetFile = ifmup_resolve_safe_path($physicalGeneralGalleryPath, $relativeFile, true, false);
            if ($targetFile === null || !is_file($targetFile) || is_link($targetFile)) {
                http_response_code(404);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('msg_file_delete_error')]));
            }
            if (@unlink($targetFile)) {
                $dbGeneral = get_general_gallery_db_connection();
                if ($dbGeneral) {
                    $stmt = $dbGeneral->prepare('DELETE FROM general_images WHERE filename = :filename');
                    $stmt->execute([':filename' => basename($targetFile)]);
                }
                ifmup_security_log('general_file_deleted', ['ctx' => $userContextFromToken, 'file' => basename($targetFile)]);
                die(json_encode(['status' => 'success', 'message' => ifmup_t('msg_file_deleted', ['name' => basename($targetFile)])]));
            }
            http_response_code(500);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('msg_file_delete_error')]));
        }

        http_response_code(400);
        die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));

    case 'upload_chunk':
        $uniqueFileId = (string)($_POST['dzuuid'] ?? '');
        $chunkIndex = isset($_POST['dzchunkindex']) ? (int)$_POST['dzchunkindex'] : -1;
        $totalChunks = isset($_POST['dztotalchunkcount']) ? (int)$_POST['dztotalchunkcount'] : 0;
        $fileSize = isset($_POST['dztotalfilesize']) ? (int)$_POST['dztotalfilesize'] : 0;
        $rawFilename = (string)($_POST['dzyx_filename'] ?? '');
        $sanitizedFilename = ifmup_sanitize_name_component($rawFilename, true);
        $fileExtension = strtolower(pathinfo($sanitizedFilename, PATHINFO_EXTENSION));

        $destinationGalleryType = (string)($_POST['destination_gallery_type'] ?? 'user_root');
        $userSubfolderPathRaw = (string)($_POST['user_subfolder_path'] ?? '');
        $resizeMaxDimRaw = (string)($_POST['resize_max_dimension'] ?? '');

        if (!ifmup_is_valid_chunk_uuid($uniqueFileId)) {
            ifmup_security_log('invalid_chunk_uuid', ['ctx' => $userContextFromToken]);
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_chunk_id')]));
        }

        if (
            $rawFilename === ''
            || $chunkIndex < 0
            || $totalChunks < 1
            || $totalChunks > MAX_CHUNK_COUNT
            || $chunkIndex >= $totalChunks
            || $fileSize <= 0
            || $fileSize > IFMUP_MAX_FILE_SIZE_BYTES
        ) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_metadata')]));
        }

        if ($isFeaturedImageMode && !in_array($fileExtension, ALLOWED_IMAGE_EXTS, true)) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_only_images_allowed')]));
        }
        if (!in_array($fileExtension, ALLOWED_ALL_EXTS, true)) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_file_type_not_allowed')]));
        }

        $isGeneralGalleryUpload = ($destinationGalleryType === 'general');
        if ($isGeneralGalleryUpload && !IFMUP_ENABLE_GENERAL_GALLERY) {
            http_response_code(403);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));
        }
        if (!$isGeneralGalleryUpload && !IFMUP_ENABLE_USER_GALLERY) {
            http_response_code(403);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));
        }

        $chunkDir = ifmup_user_chunk_dir(UPLOAD_TEMP_DIR, $userContextFromToken, $uniqueFileId);
        if ($chunkDir === null) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_chunk_id')]));
        }

        if (!is_dir($chunkDir)) {
            $userPrefix = ifmup_user_chunk_prefix($userContextFromToken);
            $activeUserDirs = glob(UPLOAD_TEMP_DIR . $userPrefix . '*', GLOB_ONLYDIR) ?: [];
            if (count($activeUserDirs) >= IFMUP_MAX_ACTIVE_CHUNK_DIRS) {
                http_response_code(429);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('err_too_many_active_uploads')]));
            }
            if (!@mkdir($chunkDir, 0700, true) && !is_dir($chunkDir)) {
                http_response_code(500);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('err_temp_dir_create')]));
            }
        }

        if (!isset($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_chunk_upload')]));
        }
        $chunkUploadSize = (int)($_FILES['file']['size'] ?? 0);
        if ($chunkUploadSize <= 0 || $chunkUploadSize > (IFMUP_CHUNK_SIZE_BYTES + 1048576)) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_metadata')]));
        }

        $chunkPath = $chunkDir . DIRECTORY_SEPARATOR . 'chunk_' . $chunkIndex;
        if (!move_uploaded_file($_FILES['file']['tmp_name'], $chunkPath)) {
            http_response_code(500);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_chunk_save')]));
        }

        if ($chunkIndex === $totalChunks - 1) {
            $uploadTargetBasePhysicalDir = $isGeneralGalleryUpload ? $physicalGeneralGalleryPath : $userBaseGalleryPhysicalPath;
            $destinationDirRelativeClean = '';
            if (!$isGeneralGalleryUpload && $destinationGalleryType === 'user_subfolder' && $userSubfolderPathRaw !== '') {
                $destinationDirRelativeClean = ifmup_sanitize_name_component($userSubfolderPathRaw, false);
            }

            $finalPathTemp = reassemble_file_up($chunkDir, $sanitizedFilename, $totalChunks);
            if ($finalPathTemp === null) {
                safe_delete_directory_recursive_up($chunkDir);
                http_response_code(500);
                die(json_encode(['status' => 'error', 'message' => ifmup_t('err_reassemble_failed')]));
            }

            $finalResult = process_final_file_up(
                $chunkDir,
                $finalPathTemp,
                $sanitizedFilename,
                $fileExtension,
                $fileSize,
                $destinationDirRelativeClean,
                $uploadTargetBasePhysicalDir,
                $isGeneralGalleryUpload,
                $resizeMaxDimRaw,
                $isFeaturedImageMode,
                $userContextFromToken
            );

            if ($finalResult['status'] === 'success') {
                die(json_encode([
                    'status'   => 'success',
                    'message'  => ifmup_t('msg_file_finalized'),
                    'filename' => $finalResult['filename'],
                    'url'      => $finalResult['url'],
                ]));
            }
            http_response_code((int)($finalResult['http_code'] ?? 500));
            die(json_encode([
                'status'  => 'error',
                'message' => $finalResult['message'],
            ]));
        }

        // Cleanup stale orphan chunk dirs (> 24h)
        if (random_int(1, 100) <= 5) {
            $orphanDirs = glob(UPLOAD_TEMP_DIR . '*', GLOB_ONLYDIR);
            if ($orphanDirs) {
                foreach ($orphanDirs as $dir) {
                    if (is_dir($dir) && (time() - (int)@filemtime($dir) > 86400)) {
                        safe_delete_directory_recursive_up($dir);
                    }
                }
            }
        }

        die(json_encode(['status' => 'success', 'message' => ifmup_t('msg_chunk_processed', ['chunk' => $chunkIndex + 1])]));

    case 'clear_chunks':
        $uniqueFileId = (string)($_POST['unique_file_id'] ?? '');
        if ($uniqueFileId === '' || !ifmup_is_valid_chunk_uuid($uniqueFileId)) {
            http_response_code(400);
            die(json_encode(['status' => 'error', 'message' => ifmup_t('err_clear_chunks_missing')]));
        }
        $chunkDir = ifmup_user_chunk_dir(UPLOAD_TEMP_DIR, $userContextFromToken, $uniqueFileId);
        if ($chunkDir !== null && safe_delete_directory_recursive_up($chunkDir)) {
            die(json_encode(['status' => 'success', 'message' => ifmup_t('msg_chunks_cleared')]));
        }
        http_response_code(500);
        die(json_encode(['status' => 'error', 'message' => ifmup_t('err_clear_chunks_failed')]));

    default:
        http_response_code(400);
        die(json_encode(['status' => 'error', 'message' => ifmup_t('err_invalid_action')]));
}
