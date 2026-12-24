# Contributing to iFmup

Thank you for helping improve **iFmup**!

## Development Setup

1. Fork and clone the repository:
   ```bash
   git clone https://github.com/leuyim/iFmup.git
   cd iFmup
   ```
2. Copy `ifmup/config/config.example.php` to `ifmup/config/config.php` for local testing (never commit `config/config.php` or `.sqlite` files).
3. Run the automated security & syntax checks before opening a Pull Request:
   ```bash
   find ifmup examples tests -name "*.php" -print0 | xargs -0 -n1 php -l
   php tests/security_and_smoke_test.php
   ```

## Guidelines

- Keep PHP compatibility across **PHP 7.4 – 8.4** (avoid syntax unavailable in 7.4).
- Maintain key parity across all 6 translation files in `ifmup/langs/` (`en.php`, `es.php`, `pt.php`, `fr.php`, `de.php`, `it.php`).
- Preserve fail-closed OWASP Top 10 controls (CSRF on mutating actions, MIME/magic-byte checks, strict CSP without inline event handlers, and `realpath()` isolation).
- Document changes clearly in your Pull Request description.
