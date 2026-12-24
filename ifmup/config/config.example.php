<?php
/**
 * iFmup Configuration Template
 *
 * Copy this file to `config/config.php` for standalone installations,
 * or configure via environment variables (IFMUP_*).
 *
 * In Dim Works Kernel (DWK), `'integration_mode' => 'auto'` automatically
 * detects the DWK root directory and uses its uploads structure.
 */

if (!defined('IFMUP_INTERNAL')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

return [
    // 'auto' | 'standalone' | 'dwk'
    // 'auto' detects Dim Works Kernel automatically; otherwise runs in Standalone mode.
    'integration_mode' => 'auto',

    // REQUIRED in standalone mode (minimum 32 random bytes, e.g. bin2hex(random_bytes(32))).
    // Can also be set via environment variable IFMUP_SECRET_KEY.
    'secret_key' => 'CHANGE_ME_GENERATE_A_64_CHAR_HEX_SECRET_KEY_BEFORE_PRODUCTION',

    // Default UI language: 'auto' | 'en' | 'es' | 'pt' | 'fr' | 'de' | 'it'
    'default_lang' => 'auto',

    // Uploads base directory (physical path & public URL).
    // Leave null to auto-detect:
    //   - DWK mode: <DWK_ROOT>/uploads
    //   - Standalone mode: dirname(__DIR__) . '/uploads' (relative to web root if possible)
    'uploads_base_path' => null,
    'uploads_base_url' => null,

    // Subdirectories inside uploads_base_path/url
    'user_galleries_subdir' => 'users',     // DWK auto-uses 'members'
    'general_gallery_subdir' => 'shared',   // DWK auto-uses 'mce'

    // Feature toggles
    'enable_general_gallery' => true,
    'enable_user_gallery' => true,
    'allow_user_file_delete' => true,
    'allow_general_file_delete' => false,

    // Limits
    'max_file_size_mb' => 500,
    'chunk_size_mb' => 5,
    'max_active_chunk_dirs_per_user' => 20,

    // CSS class prefix for multi-image gallery HTML: 'auto' | 'ifmup' | 'cq'
    // ('auto' uses 'cq' in DWK mode for theme compatibility, 'ifmup' in Standalone)
    'gallery_css_prefix' => 'auto',

    // Branding
    'branding_name' => 'iFmup',
    'branding_author' => 'Oliver Leuyim Angel — Dim Works',
    'branding_url' => 'https://dimworks.org',

    // Logging
    'debug' => false,
];
