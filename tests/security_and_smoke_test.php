<?php
declare(strict_types=1);

/**
 * iFmup v4.1.0 Automated Security & Smoke Test Suite
 */

define('IFMUP_INTERNAL', true);

$root = dirname(__DIR__) . '/ifmup';
require_once $root . '/lib/Security.php';
require_once $root . '/lib/TokenHelper.php';
require_once $root . '/lib/I18n.php';

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $name): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}\n";
    }
}

// 1. I18n parity check across all 6 languages
$enDict = require $root . '/langs/en.php';
$enKeys = array_keys($enDict);
sort($enKeys);
foreach (['es', 'pt', 'fr', 'de', 'it'] as $lang) {
    $dict = require $root . "/langs/{$lang}.php";
    $keys = array_keys($dict);
    sort($keys);
    assert_true($keys === $enKeys, "I18n key parity for {$lang}.php (" . count($keys) . " keys)");
}

// 2. Standalone token generation & fail-closed checks
assert_true(IfmupToken::resolveActiveSecret('standalone', '') === null, 'Standalone rejects empty secret');
assert_true(IfmupToken::resolveActiveSecret('standalone', 'CHANGE_ME_123456789012345678901234567890') === null, 'Standalone rejects placeholder secret');
assert_true(IfmupToken::resolveActiveSecret('standalone', 'short') === null, 'Standalone rejects short secret (<32 chars)');

$strongSecret = bin2hex(random_bytes(32));
assert_true(IfmupToken::resolveActiveSecret('standalone', $strongSecret) === $strongSecret, 'Standalone accepts 64-char hex secret');

$tok = IfmupToken::generate('demo_user_01', $strongSecret, 3600);
$verified = IfmupToken::verify($tok, $strongSecret);
assert_true($verified !== null && $verified['ctx'] === 'demo_user_01', 'Standalone valid token verifies and restores ctx');
assert_true(IfmupToken::verify($tok . 'x', $strongSecret) === null, 'Tampered token signature is rejected');
assert_true(IfmupToken::verify($tok, 'different_strong_secret_key_at_least_32_bytes_long') === null, 'Token with wrong secret is rejected');

// Expired token test
$expiredPayload = IfmupToken::base64UrlEncode((string)json_encode(['ctx' => 'demo_user_01', 'exp' => time() - 10]));
$expiredSig = IfmupToken::base64UrlEncode(hash_hmac('sha256', $expiredPayload, $strongSecret, true));
assert_true(IfmupToken::verify($expiredPayload . '.' . $expiredSig, $strongSecret) === null, 'Expired token is rejected');

// 3. DWK fail-closed cookie vulnerability fix
unset($_COOKIE['REMCURUS'], $_COOKIE['REMCURPAS']);
assert_true(IfmupToken::resolveActiveSecret('dwk', '') === null, 'DWK mode rejects empty cookies (prevents static key forge)');
$_COOKIE['REMCURUS'] = 'admin_user';
$_COOKIE['REMCURPAS'] = 'hashed_pass_value';
$dwkSecret = IfmupToken::resolveActiveSecret('dwk', '');
assert_true($dwkSecret === 'admin_userhashed_pass_valueDIM WORKS KERNEL', 'DWK mode derives expected secret when both cookies are present');
$dwkTok = IfmupToken::generate('admin_user', (string)$dwkSecret, 3600);
assert_true(IfmupToken::verify($dwkTok, $dwkSecret) !== null, 'DWK mode verifies legitimate module token');
unset($_COOKIE['REMCURUS'], $_COOKIE['REMCURPAS']);

// 4. Path traversal & sibling-prefix isolation
$tmpBase = sys_get_temp_dir() . '/ifmup_test_' . bin2hex(random_bytes(4));
mkdir($tmpBase . '/user1/sub', 0755, true);
mkdir($tmpBase . '/user10', 0755, true);
file_put_contents($tmpBase . '/user1/sub/ok.txt', 'hello');
file_put_contents($tmpBase . '/user10/secret.txt', 'secret');
@symlink($tmpBase . '/user10', $tmpBase . '/user1/escape_link');

assert_true(ifmup_resolve_safe_path($tmpBase . '/user1', 'sub', true, true) !== null, 'Safe relative dir resolves cleanly');
assert_true(ifmup_resolve_safe_path($tmpBase . '/user1', '../user10', true, false) === null, 'Parent traversal (..) blocked');
assert_true(ifmup_resolve_safe_path($tmpBase . '/user1', 'escape_link', true, false) === null, 'Symlink escape blocked');
assert_true(ifmup_resolve_safe_path($tmpBase . '/user1', $tmpBase . '/user10/secret.txt', true, false) === null, 'Sibling/prefix bypass blocked');
assert_true(!ifmup_is_valid_chunk_uuid('../etc/passwd'), 'Chunk UUID rejects path traversal');
assert_true(ifmup_is_valid_chunk_uuid('ifmup_abc123_def456'), 'Chunk UUID accepts clean JS generated ID');
$cDirA = ifmup_user_chunk_dir($tmpBase, 'userA', 'ifmup_same_id_1234');
$cDirB = ifmup_user_chunk_dir($tmpBase, 'userB', 'ifmup_same_id_1234');
assert_true($cDirA !== null && $cDirB !== null && $cDirA !== $cDirB, 'Chunk dirs are isolated per user context');

// 5. MIME / magic-bytes / PHP payload validation
$fakeJpg = $tmpBase . '/fake.jpg';
file_put_contents($fakeJpg, "<?php system(\$_GET['cmd']); ?>");
$resFake = ifmup_validate_file_content($fakeJpg, 'jpg', false);
assert_true($resFake['ok'] === false, 'PHP payload disguised as .jpg is rejected');

$badXml = $tmpBase . '/evil.xml';
file_put_contents($badXml, "<root><?php echo 1; ?></root>");
$resXml = ifmup_validate_file_content($badXml, 'xml', false);
assert_true($resXml['ok'] === false, 'XML with <?php tag is rejected');

$realPdf = $tmpBase . '/sample.pdf';
file_put_contents($realPdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
$resPdf = ifmup_validate_file_content($realPdf, 'pdf', false);
assert_true($resPdf['ok'] === true, 'Valid PDF passes content validation');
$resPdfFeatured = ifmup_validate_file_content($realPdf, 'pdf', true);
assert_true($resPdfFeatured['ok'] === false, 'PDF rejected when imagesOnly=true (featured_image mode)');

if (function_exists('imagecreatetruecolor')) {
    $realPng = $tmpBase . '/sample.png';
    $im = imagecreatetruecolor(10, 10);
    imagepng($im, $realPng);
    imagedestroy($im);
    $resPng = ifmup_validate_file_content($realPng, 'png', true);
    assert_true($resPng['ok'] === true, 'Real PNG passes image validation');
}

// 6. CSRF Double Submit verification
$_COOKIE['csrf_form_token_fu'] = 'abc123def456';
assert_true(ifmup_verify_csrf('abc123def456') === true, 'Matching CSRF cookie & field succeeds');
assert_true(ifmup_verify_csrf('wrong') === false, 'Mismatched CSRF fails');
assert_true(ifmup_verify_csrf('') === false, 'Empty CSRF fails');
unset($_COOKIE['csrf_form_token_fu']);

// 7. SQLite initialization & parameterized query check
require_once $root . '/extdata.php';
$testDbPath = $tmpBase . '/test_gallery.sqlite';
$pdo = get_general_gallery_db_connection($testDbPath);
assert_true($pdo instanceof PDO, 'SQLite general_gallery initializes cleanly');
if ($pdo instanceof PDO) {
    $stmt = $pdo->prepare("INSERT INTO general_images (filename, title, alt_text, date_added, filepath, file_type) VALUES (?, ?, ?, ?, ?, ?)");
    $ok = $stmt->execute(['test_photo.jpg', 'Test', 'Test alt', time(), '', 'image']);
    $count = (int)$pdo->query('SELECT COUNT(*) FROM general_images')->fetchColumn();
    assert_true($ok && $count === 1, 'SQLite prepared insert and count succeeded');
}

// 8. TinyMCE 7 plugin registration & version parity checks
$pluginJs = (string)file_get_contents($root . '/plugin.js');
$pluginMinJs = (string)file_get_contents($root . '/plugin.min.js');
assert_true($pluginJs !== '' && $pluginJs === $pluginMinJs, 'plugin.js and plugin.min.js are identical');
assert_true(strpos($pluginJs, 'function registerOptions(editor)') !== false, 'plugin.js defines registerOptions(editor)');
assert_true(strpos($pluginJs, 'registerOptions(editor);') !== false, 'plugin.js invokes registerOptions(editor)');
assert_true(strpos($pluginJs, 'editor.options.register(') !== false, 'plugin.js calls editor.options.register(...)');

$expectedOptions = [
    'ifmup_access_token',
    'ibrowser_access_token',
    'ifmup_default_gallery',
    'ibrowser_default_gallery',
    'ifmup_lang',
    'ibrowser_context_identifier',
];
foreach ($expectedOptions as $optName) {
    assert_true(strpos($pluginJs, "'{$optName}'") !== false, "plugin.js registers option {$optName}");
}

$extdataSrc = (string)file_get_contents($root . '/extdata.php');
preg_match("/define\('IFMUP_VERSION',\s*'([^']+)'\);/", $extdataSrc, $verMatch);
$ifmupVer = $verMatch[1] ?? '';
assert_true($ifmupVer === '4.1.0' && strpos($pluginJs, "version: '{$ifmupVer}'") !== false, "plugin.js version matches IFMUP_VERSION ({$ifmupVer})");

// 9. IfmupToken::forUser() & Composer CLI (bin/ifmup-init) tests
$prevEnvSecret = getenv('IFMUP_SECRET_KEY');
$envSecret = bin2hex(random_bytes(32));
putenv("IFMUP_SECRET_KEY={$envSecret}");
$envTok = IfmupToken::forUser('env_user');
$envVerified = IfmupToken::verify($envTok, $envSecret);
assert_true(is_array($envVerified) && $envVerified['ctx'] === 'env_user', 'IfmupToken::forUser() uses IFMUP_SECRET_KEY env var');

putenv('IFMUP_SECRET_KEY');
unset($_ENV['IFMUP_SECRET_KEY'], $_SERVER['IFMUP_SECRET_KEY']);
$cfgSecret = bin2hex(random_bytes(32));
$tmpCfgFile = $tmpBase . '/test_config.php';
file_put_contents($tmpCfgFile, "<?php\nreturn ['secret_key' => '{$cfgSecret}'];\n");
$cfgTok = IfmupToken::forUser('cfg_user', 3600, $tmpCfgFile);
$cfgVerified = IfmupToken::verify($cfgTok, $cfgSecret);
assert_true(is_array($cfgVerified) && $cfgVerified['ctx'] === 'cfg_user', 'IfmupToken::forUser() reads config.php when env var is absent');

$threwMissing = false;
try {
    IfmupToken::forUser('nobody', 3600, $tmpBase . '/nonexistent_config.php');
} catch (RuntimeException $e) {
    $threwMissing = true;
}
assert_true($threwMissing, 'IfmupToken::forUser() throws RuntimeException when unconfigured');

if ($prevEnvSecret !== false) {
    putenv("IFMUP_SECRET_KEY={$prevEnvSecret}");
}

$cliBin = dirname($root) . '/bin/ifmup-init';
$cliTarget = $tmpBase . '/web/ifmup';
$out1 = [];
$rc1 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliBin) . ' --target=' . escapeshellarg($cliTarget) . ' --lang=es', $out1, $rc1);
$cliCfgPath = $cliTarget . '/config/config.php';
assert_true($rc1 === 0 && is_file($cliCfgPath) && is_file($cliTarget . '/plugin.min.js') && is_file($cliTarget . '/ibrowser.php'), 'bin/ifmup-init copies files and generates config.php');
$cliCfg1 = is_file($cliCfgPath) ? require $cliCfgPath : [];
$sec1 = (string)($cliCfg1['secret_key'] ?? '');
assert_true(preg_match('/^[a-f0-9]{64}$/', $sec1) === 1 && ($cliCfg1['default_lang'] ?? '') === 'es', 'bin/ifmup-init writes 64-char hex secret_key and default_lang=es');

$out2 = [];
$rc2 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliBin) . ' --target=' . escapeshellarg($cliTarget), $out2, $rc2);
$cliCfg2 = is_file($cliCfgPath) ? require $cliCfgPath : [];
assert_true($rc2 === 0 && ($cliCfg2['secret_key'] ?? '') === $sec1, 'bin/ifmup-init preserves existing config.php without --force');

$out3 = [];
$rc3 = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliBin) . ' --target=' . escapeshellarg($cliTarget) . ' --force', $out3, $rc3);
$cliCfg3 = is_file($cliCfgPath) ? require $cliCfgPath : [];
$sec3 = (string)($cliCfg3['secret_key'] ?? '');
assert_true($rc3 === 0 && preg_match('/^[a-f0-9]{64}$/', $sec3) === 1 && $sec3 !== $sec1, 'bin/ifmup-init rotates secret_key with --force');

$outEnv = [];
$rcEnv = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cliBin) . ' --env-only', $outEnv, $rcEnv);
assert_true($rcEnv === 0 && preg_match('/^IFMUP_SECRET_KEY=[a-f0-9]{64}$/', trim(implode("\n", $outEnv))) === 1, 'bin/ifmup-init --env-only prints valid IFMUP_SECRET_KEY');

// Cleanup temp test dir
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpBase, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $item) {
    if ($item->isLink() || $item->isFile()) {
        @unlink($item->getPathname());
    } elseif ($item->isDir()) {
        @rmdir($item->getPathname());
    }
}
@rmdir($tmpBase);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
