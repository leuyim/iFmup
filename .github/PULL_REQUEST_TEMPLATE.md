## Summary

<!-- Describe what this Pull Request changes and why -->

## Checklist

- [ ] PHP syntax lint passes (`find ifmup examples tests -name "*.php" -print0 | xargs -0 -n1 php -l`)
- [ ] Security & smoke test suite passes (`php tests/security_and_smoke_test.php`)
- [ ] Compatible with PHP 7.4 – 8.4
- [ ] All 6 language dictionaries in `ifmup/langs/` remain in key parity
- [ ] No secrets, `.sqlite` files, or logs included in the diff
