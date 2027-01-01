<?php
declare(strict_types=1);

define('IFMUP_INTERNAL', true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/extdata.php';

$receivedAccessToken = $_GET['access_token'] ?? null;
$tokenPayload = ifmup_require_valid_auth(is_string($receivedAccessToken) ? $receivedAccessToken : null, false);
$validAccessTokenForLinks = (string)$receivedAccessToken;
$currentLang = IfmupI18n::getLang();
$cspNonce = ifmup_get_csp_nonce();

$context = (string)($_GET['context'] ?? '');
$isFeaturedImageMode = ($context === 'featured_image');
$defaultGallery = (string)($_GET['default_gallery'] ?? '');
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
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Pragma" content="no-cache">
    <title><?php echo htmlspecialchars(ifmup_t('title_about'), ENT_QUOTES, 'UTF-8'); ?></title>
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
                    <li><a href="ibrowser.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-images"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_gallery'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
                    <li><a href="about.php?<?php echo htmlspecialchars($navQueryStr, ENT_QUOTES, 'UTF-8'); ?>" class="active" title="<?php echo htmlspecialchars(ifmup_t('nav_about'), ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-info-circle"></i> <span><?php echo htmlspecialchars(ifmup_t('nav_about'), ENT_QUOTES, 'UTF-8'); ?></span></a></li>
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

    <main class="ifmup-container about-page-container">
        <div class="about-content-box">
            <h2><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars(ifmup_t('about_heading'), ENT_QUOTES, 'UTF-8'); ?></h2>
            <dl class="about-details">
                <dt><?php echo htmlspecialchars(ifmup_t('about_author_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd>Dim Works</dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_origin_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd><?php echo htmlspecialchars(ifmup_t('about_origin_value'), ENT_QUOTES, 'UTF-8'); ?></dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_version_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd>v<?php echo htmlspecialchars(IFMUP_VERSION, ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars(IFMUP_RELEASE_DATE, ENT_QUOTES, 'UTF-8'); ?>)</dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_mode_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd><?php echo htmlspecialchars(IFMUP_MODE === 'dwk' ? ifmup_t('about_mode_dwk') : ifmup_t('about_mode_standalone'), ENT_QUOTES, 'UTF-8'); ?></dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_website_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd><a href="https://www.dimworks.org" target="_blank" rel="noopener noreferrer">www.dimworks.org</a> · <a href="https://github.com/leuyim/iFmup" target="_blank" rel="noopener noreferrer">GitHub</a></dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_plugin_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd>iFmup (File Manager &amp; Upload for TinyMCE 7+)</dd>

                <dt><?php echo htmlspecialchars(ifmup_t('about_description_label'), ENT_QUOTES, 'UTF-8'); ?></dt>
                <dd><?php echo htmlspecialchars(ifmup_t('about_description_value'), ENT_QUOTES, 'UTF-8'); ?></dd>
            </dl>

            <hr style="margin: 1.5rem 0; border: 0; border-top: 1px solid #eee;">
            <h3 style="font-size: 1.05rem; color: #343a40; margin-bottom: 0.65rem;"><i class="fas fa-shield-alt" style="color: #16a34a; margin-right: 0.45rem;"></i> <?php echo htmlspecialchars(ifmup_t('about_security_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
            <ul class="about-security-list">
                <li><?php echo htmlspecialchars(ifmup_t('about_sec_1'), ENT_QUOTES, 'UTF-8'); ?></li>
                <li><?php echo htmlspecialchars(ifmup_t('about_sec_2'), ENT_QUOTES, 'UTF-8'); ?></li>
                <li><?php echo htmlspecialchars(ifmup_t('about_sec_3'), ENT_QUOTES, 'UTF-8'); ?></li>
                <li><?php echo htmlspecialchars(ifmup_t('about_sec_4'), ENT_QUOTES, 'UTF-8'); ?></li>
            </ul>

            <hr style="margin: 1.5rem 0; border: 0; border-top: 1px solid #eee;">
            <h3 style="font-size: 1.05rem; color: #343a40; margin-bottom: 0.65rem;"><i class="fas fa-history" style="color: #007bff; margin-right: 0.45rem;"></i> <?php echo htmlspecialchars(ifmup_t('about_changelog_heading'), ENT_QUOTES, 'UTF-8'); ?></h3>
            <div class="about-changelog-box">
                <ul>
                    <li><strong>v4.1.0 (2027-01-01)</strong> — Added 1-command setup CLIs (<code>vendor/bin/ifmup-init</code> &amp; <code>npx tinymce-ifmup init</code>), 1-line <code>IfmupToken::forUser()</code> helper, and npm package distribution (<code>tinymce-ifmup</code>).</li>
                    <li><strong>v4.0.3 (2026-12-28)</strong> — Fixed TinyMCE 7+ custom option registration via <code>editor.options.register()</code> (<code>ifmup_*</code> / <code>ibrowser_*</code>) and documented <code>cache_suffix</code> cache-busting for immutable JS caching.</li>
                    <li><strong>v4.0.2 (2026-12-26)</strong> — Standardized Dim Works (<code>www.dimworks.org</code>) attribution, Composer/Packagist polish, and updated plugin metadata.</li>
                    <li><strong>v4.0.0 (2026-12-24)</strong> — Standalone + Smart DWK Auto-Detection, 6 languages (EN/ES/PT/FR/DE/IT), OWASP Top 10 hardening, Drag &amp; Drop, media type filters, single-file delete, dual TinyMCE 7 plugin registration (<code>ifmup</code> + <code>ibrowser</code>).</li>
                    <li><strong>v3.2.0 (2026-07-06)</strong> — Native audio support, sidebar multi-select toggle, inline SVG document/media icons, SVG upload fix.</li>
                    <li><strong>v3.1.0 (2026-07-06)</strong> — Dynamic <code>default_gallery</code> tab &amp; <code>localStorage</code> persistence.</li>
                    <li><strong>v3.0.0 (2026-07-02)</strong> — Universal documents (Office/XML/ZIP/CSV), pasted screenshot integration, configurable destination defaults.</li>
                    <li><strong>v2.5.0 (2026-06-30)</strong> — 5 MB resumable chunked uploads, HTML5 video support, multi-select gallery output.</li>
                    <li><strong>v2.2.0 (2025-11-27)</strong> — TinyMCE 7.x refactor, HMAC-SHA256 stateless auth &amp; SQLite indexing.</li>
                </ul>
            </div>
        </div>
    </main>

    <script src="iframe_context_sync.js"></script>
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
        });
    </script>
</body>
</html>
