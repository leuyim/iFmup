<?php
declare(strict_types=1);

/**
 * iFmup v4.1.0 — Standalone TinyMCE 7+ Integration Example
 * Author: Dim Works (https://www.dimworks.org)
 *
 * 1-command setup (generates config/config.php with a 64-char random secret_key):
 *   Composer: php vendor/bin/ifmup-init --target=public/assets/tinymce/plugins/ifmup
 *   npm:      npx tinymce-ifmup init public/assets/tinymce/plugins/ifmup
 *
 * Or set IFMUP_SECRET_KEY in your environment (minimum 32 chars).
 */

require_once __DIR__ . '/../ifmup/lib/TokenHelper.php';

// In production, always replace this with your authenticated user's ID or slug:
$authenticatedUserSlug = 'demo_user';

$accessToken = '';
$configError = '';
try {
    $accessToken = IfmupToken::forUser($authenticatedUserSlug);
} catch (Throwable $e) {
    $configError = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iFmup + TinyMCE 7 Standalone Demo</title>
    <!-- Point this script tag to your local or CDN TinyMCE 7 installation -->
    <script src="/path/to/tinymce/7.9.1/tinymce.min.js" referrerpolicy="origin"></script>
</head>
<body style="font-family: system-ui, sans-serif; max-width: 960px; margin: 2rem auto; padding: 0 1rem;">
    <h1>iFmup File Manager &amp; Upload — Standalone Demo</h1>
    <p>Built by <a href="https://www.dimworks.org" target="_blank" rel="noopener noreferrer">Dim Works (www.dimworks.org)</a>.</p>

    <?php if ($configError !== ''): ?>
        <div style="padding: 1rem; background: #fee2e2; border: 1px solid #ef4444; border-radius: 6px; color: #991b1b; margin-bottom: 1rem;">
            <strong>Setup required:</strong> <?php echo htmlspecialchars($configError, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <textarea id="editor" rows="15"><p>Click the <strong>iFmup</strong> button on the toolbar to browse or upload media.</p></textarea>

    <script>
        tinymce.init({
            selector: '#editor',
            height: 480,
            license_key: 'gpl',
            cache_suffix: '?v=4.1.0',
            plugins: 'advlist autolink lists link image media table code fullscreen wordcount ifmup',
            toolbar: 'undo redo | styles | bold italic | alignleft aligncenter alignright | bullist numlist | link image media ifmup | code fullscreen',
            external_plugins: {
                'ifmup': '../ifmup/plugin.min.js'
            },
            ifmup_access_token: <?php echo json_encode($accessToken); ?>,
            ifmup_default_gallery: 'user', // 'general' or 'user'
            ifmup_lang: 'en'               // 'en' | 'es' | 'pt' | 'fr' | 'de' | 'it'
        });
    </script>
</body>
</html>
