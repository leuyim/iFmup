# iFmup v4.0.0 — Modern File Manager & Media Uploader for TinyMCE 7+

*English documentation · [Documentación en Español](README.es.md)*

**iFmup** (File Manager & Upload) is a fast, lightweight, security-hardened file browser and chunked media uploader built for **TinyMCE 7+** by **Oliver Leuyim Angel ([Dim Works](https://dimworks.org))**.

Originally born inside Dim Works Kernel (DWK), **v4.0.0** decouples the plugin so any PHP developer can drop it into any TinyMCE 7 project in minutes—while keeping an **intelligent environment adapter** that automatically detects DWK when installed inside it.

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

## Quick Start (Standalone Mode)

### 1. Copy the plugin folder
Place the `ifmup/` directory inside your TinyMCE `plugins/` folder (or anywhere web-accessible, e.g. `/assets/tinymce/plugins/ifmup/`).

### 2. Configure `secret_key`
Copy `ifmup/config/config.example.php` to `ifmup/config/config.php` and set a strong random key (minimum 32 characters):

```php
<?php
define('IFMUP_INTERNAL', true); // already checked inside config loader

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

### 3. Generate a token & initialize TinyMCE 7

See [`examples/standalone_demo.php`](examples/standalone_demo.php) for a complete working template:

```php
<?php
define('IFMUP_INTERNAL', true);
require_once '/path/to/ifmup/lib/Security.php';
require_once '/path/to/ifmup/lib/TokenHelper.php';

$config = require '/path/to/ifmup/config/config.php';
$token = IfmupToken::generate('user_42', $config['secret_key']);
?>
<script>
tinymce.init({
    selector: '#editor',
    license_key: 'gpl',
    plugins: 'advlist lists link image media table code ifmup',
    toolbar: 'undo redo | bold italic | link image media ifmup | code',
    external_plugins: {
        ifmup: '/assets/ifmup/plugin.min.js'
    },
    ifmup_access_token: <?= json_encode($token) ?>,
    ifmup_default_gallery: 'user', // 'user' | 'general'
    ifmup_lang: 'en'               // 'en' | 'es' | 'pt' | 'fr' | 'de' | 'it'
});
</script>
```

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

- **v4.0.0 (2026-12-24):** Decoupled Standalone architecture + Smart DWK Auto-Detection, 6 languages (EN/ES/PT/FR/DE/IT), OWASP Top 10 hardening, Drag & Drop uploads, type filter pills, individual file deletion in user gallery, dual TinyMCE plugin registration (`ifmup` + `ibrowser`), PHP 7.4–8.4 support.
- **v3.2.0 (2026-07-06):** Native audio upload/player support, sidebar multi-select toggle, inline SVG document/media icons, SVG upload fix.
- **v3.1.0 (2026-07-06):** Configurable `default_gallery` tab & `localStorage` persistence.
- **v3.0.0 (2026-07-02):** Universal document icons & cards (Office, XML, CSV, ZIP, RAR, TXT), pasted screenshot integration.
- **v2.5.0 (2026-06-30):** 5 MB resumable chunked uploads, HTML5 video support, multi-image gallery insertion.
- **v2.2.0 / v2.0 (2025-06–2025-11):** TinyMCE 7 refactor, HMAC-SHA256 auth, SQLite general gallery indexing.
- **v0.1.3 (2018-01-31):** Original legacy TinyMCE 3 release.

---

## License

MIT License — Created by **Oliver Leuyim Angel** at **[Dim Works](https://dimworks.org)**.
