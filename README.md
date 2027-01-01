<p align="center">
  <a href="https://github.com/leuyim/iFmup/actions/workflows/test.yml"><img src="https://github.com/leuyim/iFmup/actions/workflows/test.yml/badge.svg" alt="CI Tests"></a>
  <a href="https://packagist.org/packages/leuyim/ifmup"><img src="https://img.shields.io/packagist/v/leuyim/ifmup?color=f28d1a&logo=packagist&logoColor=white" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/leuyim/ifmup"><img src="https://img.shields.io/packagist/dt/leuyim/ifmup?color=0ea5e9" alt="Packagist Downloads"></a>
  <a href="https://www.npmjs.com/package/tinymce-ifmup"><img src="https://img.shields.io/npm/v/tinymce-ifmup?color=cb3837&logo=npm&logoColor=white" alt="npm Version"></a>
  <a href="https://github.com/leuyim/iFmup/releases/latest"><img src="https://img.shields.io/github/v/release/leuyim/iFmup?color=0ea5e9" alt="Latest Release"></a>
  <img src="https://img.shields.io/badge/PHP-7.4%20--%208.4-777BB4?logo=php&logoColor=white" alt="PHP 7.4 - 8.4">
  <img src="https://img.shields.io/badge/TinyMCE-7%2B-2276D2" alt="TinyMCE 7+">
  <img src="https://img.shields.io/badge/OWASP%20Top%2010-Hardened-16a34a" alt="OWASP Top 10 Hardened">
  <img src="https://img.shields.io/badge/Languages-6%20(EN%2FES%2FPT%2FFR%2FDE%2FIT)-6366f1" alt="6 Languages">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-blue" alt="MIT License"></a>
</p>

# iFmup v4.1.0 — File Manager & Chunked Media Uploader for TinyMCE 7+

*English documentation · [Documentación en Español](README.es.md)*

**iFmup** (File Manager & Upload) is a fast, lightweight, security-hardened file browser and resumable chunked media uploader built for **TinyMCE 7+** by **[Dim Works](https://www.dimworks.org)** ([www.dimworks.org](https://www.dimworks.org)). It serves as a **free, MIT-licensed, self-hosted alternative to Tiny Drive and MoxieManager**, and a modern **TinyMCE 7+ / HugeMCE & PHP 8.4 replacement for Responsive Filemanager**.

Originally created inside **Dim Works Kernel (DWK)**, **v4.0.0** decouples the plugin so any PHP developer can drop it into any TinyMCE 7 project in minutes—while keeping an **intelligent environment adapter** that automatically detects DWK when installed inside it.

---

## Visual Preview

<p align="center">
  <img src="docs/screenshots/demo.gif" alt="iFmup v4.0.0 Interactive Demo — Drag & Drop Upload, Multi-Select Gallery & TinyMCE 7 Output" width="900">
</p>

| Media Browser & Multi-Select Gallery | Chunked Upload & Folder Manager | TinyMCE 7 Inserted Output |
| :---: | :---: | :---: |
| ![Gallery Browser](docs/screenshots/gallery-browser.png) | ![Chunked Upload](docs/screenshots/chunked-upload.png) | ![TinyMCE Output](docs/screenshots/tinymce-modal.png) |
| Type filters (`All`, `Images`, `Video`, `Audio`, `Docs`), live search, lazy pagination & preview form | Resumable 5 MB chunks, Drag & Drop, optional image resize & user subfolder manager | Responsive gallery builder, inline SVG PDF cards & HTML5 video/audio players |

---

## Key Features

- **Smart Environment Adapter (`auto` | `standalone` | `dwk`)**
  - **Standalone Mode:** Works out-of-the-box with any PHP 7.4–8.4 application and TinyMCE 7+ using `config/config.php` or `IFMUP_*` environment variables.
  - **Dim Works Kernel Mode:** Automatically detected when placed inside a DWK installation, preserving existing upload paths (`/uploads/members`, `/uploads/mce`), SQLite general gallery indexing, and DWK module token compatibility.
- **6 Built-in Languages:** English (`en`), Español (`es`), Português (`pt`), Français (`fr`), Deutsch (`de`), Italiano (`it`) with live language switcher and `Accept-Language` auto-detection.
- **OWASP Top 10 Hardened:** Fail-closed HMAC-SHA256 tokens, Double Submit Cookie CSRF across all mutating actions, per-user chunk isolation, strict `finfo` + `getimagesize()` content validation, PHP payload scanning, CSP with per-request nonces, and full HTML escaping.
- **Resumable Chunked Uploads + Drag & Drop:** Handles large video/audio/document files (up to 500 MB by default) in 5 MB chunks, bypassing restrictive `php.ini` `upload_max_filesize` limits.
- **Rich Media & Documents:**
  - Images (`JPG`, `JPEG`, `PNG`, `GIF`, `WEBP`, `AVIF`) with optional server-side resize + multi-image gallery builder.
  - HTML5 Video (`MP4`, `WEBM`, `OGG`, `MOV`, `AVI`) & Audio (`MP3`, `WAV`, `OGG`, `WMA`, `M4A`, `AAC`).
  - Documents (`PDF`, `DOC/DOCX`, `XLS/XLSX`, `PPT/PPTX`, `XML`, `CSV`, `TXT`, `ZIP`, `RAR`) inserted as clean cards with inline SVG icons.
- **Dual Plugin Registration:** Registers both `ifmup` and `ibrowser` in TinyMCE 7+ so both new and legacy integrations work seamlessly.

---

## Installation & Quick Start (Standalone Mode)

### 1-Command Setup (Recommended)
Copies `ifmup/` into your public web root and automatically writes `config/config.php` with a random 64-char hex `secret_key` (never overwrites an existing config unless `--force` is passed):

```bash
# Via Composer
composer require leuyim/ifmup
php vendor/bin/ifmup-init --target=public/assets/tinymce/plugins/ifmup --lang=en

# Or via npm
npm install tinymce-ifmup
npx tinymce-ifmup init public/assets/tinymce/plugins/ifmup --lang=en
```

Then generate a signed token in **2 lines of PHP** (automatically reads `IFMUP_SECRET_KEY` or `config/config.php`):

```php
<?php
require_once __DIR__ . '/public/assets/tinymce/plugins/ifmup/lib/TokenHelper.php';
$token = IfmupToken::forUser((string)$_SESSION['user_id']);
?>
```

*(Prefer environment variables only? Run `php vendor/bin/ifmup-init --env-only` or `npx tinymce-ifmup keygen` to print a ready-to-paste `IFMUP_SECRET_KEY=...` line.)*

### Option C — Direct Release Download
Download the latest ZIP from [GitHub Releases](https://github.com/leuyim/iFmup/releases/latest) and extract the `ifmup/` folder into your TinyMCE `plugins/` directory.

### Manual `secret_key` Setup (Optional)
Copy `ifmup/config/config.example.php` to `ifmup/config/config.php` and set a strong random key (minimum 32 characters):

```php
<?php
if (!defined('IFMUP_INTERNAL')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

return [
    'integration_mode' => 'auto',
    'secret_key'       => 'your-64-char-random-hex-secret-key-here',
    'default_lang'     => 'auto',
];
```

Generate a strong secret key with PHP:
```bash
php -r 'echo bin2hex(random_bytes(32)) . PHP_EOL;'
```

*(Alternatively, set `IFMUP_SECRET_KEY` as an environment variable.)*

### Initialize TinyMCE 7

See [`examples/standalone_demo.php`](examples/standalone_demo.php) for a complete working template:

```php
<?php
require_once '/path/to/ifmup/lib/TokenHelper.php';
$token = IfmupToken::forUser('user_42');
?>
<script>
tinymce.init({
    selector: '#editor',
    license_key: 'gpl',
    cache_suffix: '?v=4.1.0',
    plugins: 'advlist lists link image media table code ifmup',
    toolbar: 'undo redo | bold italic | link image media ifmup | code',
    external_plugins: {
        ifmup: '/assets/tinymce/plugins/ifmup/plugin.min.js'
    },
    ifmup_access_token: <?= json_encode($token) ?>,
    ifmup_default_gallery: 'user', // 'user' | 'general'
    ifmup_lang: 'en'               // 'en' | 'es' | 'pt' | 'fr' | 'de' | 'it'
});
</script>
```

> **Cache-busting tip:** If your web server serves `.js` files with `Cache-Control: immutable`, bump `cache_suffix` (e.g. `'?v=4.1.0'`) in `tinymce.init(...)` whenever you upgrade iFmup so browsers immediately load the updated plugin.

---

## Security Architecture (OWASP Top 10)

| OWASP Category | Control Implemented in iFmup v4.0.0 |
| :--- | :--- |
| **A01 Broken Access Control** | HMAC-SHA256 tokens; strict CSRF verification on all `POST` actions (`upload_chunk`, `clear_chunks`, `create_folder`, `delete_folder`, `delete_file`); per-user hashed chunk temp directories; prefix-safe `realpath()` + anti-symlink guards; `.htaccess` rules blocking direct HTTP access to `config/`, `lib/`, `langs/`, `data/`. |
| **A02 Cryptographic Failures** | `hash_equals` constant-time signature and CSRF comparison; `random_bytes(32)` CSRF tokens; `SameSite=Lax`, `HttpOnly` cookies; `Secure` flag auto-detected even behind HTTPS reverse proxies. |
| **A03 Injection** | Prepared SQLite statements with integer clamping; full HTML/attribute escaping in DOM/template generation; URL protocol allowlist (`http://`, `https://`, `/`) blocking `javascript:`/`vbscript:`; zero inline `onclick`/`onsubmit` handlers. |
| **A04 Insecure Design** | Fail-closed auth (rejects missing/placeholder secrets and empty session cookies); `finfo` real MIME verification matched per extension; `getimagesize()` check on raster images; `<?php` / `<?=` scanning in text/XML files; chunk index/count/size limits and per-user active chunk quota. |
| **A05 Security Misconfiguration** | `display_errors=0` across all endpoints; strict CSP with per-request script nonces; `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`; defensive `.htaccess` written into Standalone upload directories. |
| **A06 Outdated Components** | Removed unused jQuery CDN dependency and legacy 2013 WYSIWYG shims (FCKeditor/HTMLarea/SPAW/TinyMCE 3). |
| **A07–A10 Auth, Integrity, Logging, SSRF** | Validated `Host` header against Host Header Injection; strict `postMessage` origin verification; sanitized security event logging via `error_log()`; zero outbound server HTTP requests. |

---

## Running Tests

```bash
php tests/security_and_smoke_test.php
# or via Composer:
composer test
```

Automated CI runs via [`.github/workflows/test.yml`](.github/workflows/test.yml) across **PHP 7.4, 8.1, 8.3, and 8.4**.

---

## Multi-Language Support (i18n)

Languages are stored as flat PHP arrays in `ifmup/langs/`:
- `en.php` (English)
- `es.php` (Español)
- `pt.php` (Português)
- `fr.php` (Français)
- `de.php` (Deutsch)
- `it.php` (Italiano)

Language resolution priority:
1. `?lang=xx` query parameter (and TinyMCE `ifmup_lang` / `language` option)
2. `ifmup_lang` preference cookie
3. `default_lang` in `config/config.php`
4. Smart auto-detection: `es` in DWK mode, browser `Accept-Language` -> `en` in Standalone mode

---

## Project Structure

```text
ifmup/
├── plugin.js / plugin.min.js   # TinyMCE 7+ plugin ('ifmup' & 'ibrowser')
├── extdata.php                 # Smart environment adapter & bootstrapper
├── ibrowser.php                # Media browser UI & JSON pagination/search API
├── fileupload.php              # Drag & Drop chunked uploader & folder manager
├── upload.php                  # Hardened POST backend (chunks, folders, delete)
├── about.php                   # Version, active mode, security & changelog
├── upload_handler.js           # Resumable 5 MB chunked uploader + Drag & Drop
├── iframe_context_sync.js      # Modal context synchronization
├── config/
│   ├── config.example.php      # Standalone/override configuration template
│   └── .htaccess / index.php   # Direct access protection
├── lib/
│   ├── Security.php            # OWASP Top 10 security helpers
│   ├── TokenHelper.php         # HMAC-SHA256 stateless token API
│   └── I18n.php                # 6-language localization engine
├── langs/                      # en, es, pt, fr, de, it dictionaries
├── css/
│   └── modern_ibrowser_style.css
├── data/
│   └── .htaccess / .gitkeep    # Protected SQLite general gallery directory
└── images/
```

---

## Changelog

- **v4.1.0 (2027-01-01):** Added 1-command CLI setup installers (`vendor/bin/ifmup-init` for Composer and `npx tinymce-ifmup init` for npm), 1-line `IfmupToken::forUser()` helper (auto-reads `IFMUP_SECRET_KEY` or `config/config.php`), and published `tinymce-ifmup` on npm with automated Node 24 publishing.
- **v4.0.3 (2026-12-28):** Fixed TinyMCE 7.9.1+ compatibility by registering custom plugin options (`ifmup_access_token`, `ibrowser_access_token`, `ifmup_default_gallery`, `ibrowser_default_gallery`, `ifmup_lang`, `ibrowser_context_identifier`) with `editor.options.register()`, added strict TinyMCE 7 Node.js regression tests in CI, and documented `cache_suffix` cache-busting for immutable JS assets.
- **v4.0.2 (2026-12-26):** Standardized **Dim Works** (`https://www.dimworks.org`) brand attribution across documentation, Composer metadata, license, About page, and TinyMCE plugin metadata.
- **v4.0.1 (2026-12-24):** Published stable Packagist package (`composer require leuyim/ifmup`), added `composer.json`, GitHub Actions CI matrix across PHP 7.4–8.4, animated `demo.gif` & UI screenshots, social preview banner, Packagist badges, and 100% GitHub Community Health templates.
- **v4.0.0 (2026-12-24):** Decoupled Standalone architecture + Smart DWK Auto-Detection, 6 languages (EN/ES/PT/FR/DE/IT), OWASP Top 10 hardening, Drag & Drop uploads, type filter pills, individual file deletion in user gallery, dual TinyMCE plugin registration (`ifmup` + `ibrowser`), and PHP 7.4–8.4 support.
- **v3.2.0 (2026-07-06):** Native audio upload/player support, sidebar multi-select toggle, inline SVG document/media icons, SVG upload fix.
- **v3.1.0 (2026-07-06):** Configurable `default_gallery` tab & `localStorage` persistence.
- **v3.0.0 (2026-07-02):** Universal document icons & cards (Office, XML, CSV, ZIP, RAR, TXT), pasted screenshot integration.
- **v2.5.0 (2026-06-30):** 5 MB resumable chunked uploads, HTML5 video support, multi-image gallery insertion.
- **v2.2.0 / v2.0 (2025-06–2025-11):** TinyMCE 7 refactor, HMAC-SHA256 auth, SQLite general gallery indexing.
- **v0.1.3 (2018-01-31):** Original legacy TinyMCE 3 release.

---

## License

MIT License — Created by **[Dim Works](https://www.dimworks.org)** ([www.dimworks.org](https://www.dimworks.org)).
