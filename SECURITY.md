# Security Policy — iFmup by Dim Works

## Supported Versions

| Version | Supported | Notes |
| :--- | :--- | :--- |
| **4.0.x** | Yes | OWASP Top 10 hardened, Standalone + Smart DWK Adapter |
| <= 3.2.0 | No | Legacy versions; please upgrade to 4.0.0+ |

## Hardening Highlights (v4.0.0)

1. **Fail-Closed Token Verification:** Standalone mode requires a secret key >= 32 bytes via `config/config.php` or `IFMUP_SECRET_KEY`. Dim Works Kernel mode strictly enforces non-empty active session cookies or a configured secret key.
2. **Full CSRF Enforcement:** Double Submit Cookie CSRF (`hash_equals`) is required on every mutating endpoint (`upload_chunk`, `clear_chunks`, `create_folder`, `delete_folder`, `delete_file`) and only `POST` requests are accepted by `upload.php`.
3. **Path Traversal & Symlink Isolation:** Chunk temp directories are isolated per user via SHA-256 keyed paths, `unique_file_id` is strictly validated, and gallery paths reject `..`, sibling-prefix bypasses, and symlinks.
4. **Content Validation:** Server-side `finfo` MIME inspection, `getimagesize()` verification for raster images, and PHP tag rejection inside text/XML uploads before moving files into public directories.
5. **Defensive HTTP Headers:** Strict Content-Security-Policy with per-request script nonces, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, and zero inline JS event handlers.

## Reporting a Vulnerability

Please report security issues privately via https://www.dimworks.org or by contacting the maintainer directly instead of opening a public issue with exploit details.
