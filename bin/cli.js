#!/usr/bin/env node
'use strict';

/**
 * iFmup 1-Command Setup CLI (npm binary: npx tinymce-ifmup init)
 * Zero external dependencies — copies ifmup/ to your web root and writes
 * config/config.php with a cryptographically random 64-char hex secret_key.
 */

const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const ALLOWED_LANGS = new Set(['auto', 'en', 'es', 'pt', 'fr', 'de', 'it']);
const DEFAULT_TARGET = './public/assets/tinymce/plugins/ifmup';

function printHelp() {
    console.log(
        [
            'iFmup Setup CLI (tinymce-ifmup)',
            '',
            'Usage:',
            '  npx tinymce-ifmup init [target_dir] [--target=<dir>] [--lang=auto|en|es|pt|fr|de|it] [--force] [--env-only]',
            '  npx tinymce-ifmup keygen',
            '',
            'Options:',
            `  --target=<dir>   Destination folder (default: ${DEFAULT_TARGET})`,
            '  --lang=<code>    Default UI language (auto, en, es, pt, fr, de, it)',
            '  --force          Overwrite existing config/config.php (rotates secret_key)',
            '  --env-only       Print IFMUP_SECRET_KEY=<64-hex> without writing files',
            '  --help, -h       Show this help message',
        ].join('\n')
    );
}

function shouldSkip(relPath) {
    const norm = relPath.replace(/\\/g, '/').replace(/^\/+/, '');
    if (norm === 'config/config.php') {
        return true;
    }
    if (/^data\/[^/]+\.sqlite/i.test(norm)) {
        return true;
    }
    if (norm.startsWith('uploads/')) {
        const base = path.posix.basename(norm);
        if (base !== '.htaccess' && base !== 'index.php') {
            return true;
        }
    }
    return false;
}

function copyRecursive(srcDir, destDir, rootSrc) {
    let copied = 0;
    fs.mkdirSync(destDir, { recursive: true });
    const entries = fs.readdirSync(srcDir, { withFileTypes: true });
    for (const entry of entries) {
        const fullSrc = path.join(srcDir, entry.name);
        const rel = path.relative(rootSrc, fullSrc);
        if (shouldSkip(rel)) {
            continue;
        }
        const fullDest = path.join(destDir, entry.name);
        if (entry.isDirectory()) {
            copied += copyRecursive(fullSrc, fullDest, rootSrc);
        } else if (entry.isFile()) {
            fs.mkdirSync(path.dirname(fullDest), { recursive: true });
            fs.copyFileSync(fullSrc, fullDest);
            copied += 1;
        }
    }
    return copied;
}

function generateSecret() {
    return crypto.randomBytes(32).toString('hex');
}

function main() {
    const args = process.argv.slice(2);
    if (args.length === 0 || args.includes('--help') || args.includes('-h')) {
        printHelp();
        process.exit(0);
    }

    const command = args[0];
    if (command === 'keygen') {
        console.log(`IFMUP_SECRET_KEY=${generateSecret()}`);
        process.exit(0);
    }

    if (command !== 'init') {
        console.error(`Unknown command: ${command}\nUse --help for usage.`);
        process.exit(1);
    }

    let target = null;
    let lang = 'auto';
    let force = false;
    let envOnly = false;

    for (const arg of args.slice(1)) {
        if (arg === '--force') {
            force = true;
        } else if (arg === '--env-only') {
            envOnly = true;
        } else if (arg === '--help' || arg === '-h') {
            printHelp();
            process.exit(0);
        } else if (arg.startsWith('--target=')) {
            target = arg.slice(9);
        } else if (arg.startsWith('--lang=')) {
            lang = arg.slice(7).toLowerCase();
        } else if (arg.startsWith('-')) {
            console.error(`Unknown option: ${arg}\nUse --help for usage.`);
            process.exit(1);
        } else if (target === null) {
            target = arg;
        }
    }

    if (!ALLOWED_LANGS.has(lang)) {
        console.error(`Invalid --lang value '${lang}'. Allowed: ${Array.from(ALLOWED_LANGS).join(', ')}`);
        process.exit(1);
    }

    const secretKey = generateSecret();
    if (envOnly) {
        console.log(`IFMUP_SECRET_KEY=${secretKey}`);
        process.exit(0);
    }

    const pkgRoot = path.resolve(__dirname, '..');
    const srcDir = path.join(pkgRoot, 'ifmup');
    const destDir = path.resolve(target || DEFAULT_TARGET);

    const copied = copyRecursive(srcDir, destDir, srcDir);
    console.log(`[OK] Copied ${copied} files to ${destDir}`);

    for (const sub of ['config', 'uploads', 'data']) {
        fs.mkdirSync(path.join(destDir, sub), { recursive: true });
    }

    const configPath = path.join(destDir, 'config', 'config.php');
    if (fs.existsSync(configPath) && !force) {
        console.log(`[SKIP] Existing config preserved at ${configPath} (pass --force to rotate secret_key).`);
    } else {
        const cfgContent = [
            '<?php',
            "if (!defined('IFMUP_INTERNAL')) {",
            '    http_response_code(403);',
            "    exit('Direct access forbidden.');",
            '}',
            '',
            'return [',
            "    'integration_mode' => 'auto',",
            `    'secret_key'       => '${secretKey}',`,
            `    'default_lang'     => '${lang}',`,
            '];',
            '',
        ].join('\n');
        fs.writeFileSync(configPath, cfgContent, { mode: 0o640 });
        try {
            fs.chmodSync(configPath, 0o640);
        } catch (_) {
            // Ignore chmod errors on filesystems that do not support POSIX modes.
        }
        console.log(`[OK] Generated ${configPath} (64-char random hex secret_key, default_lang='${lang}')`);
    }

    console.log(
        [
            '',
            'Next steps — paste into your PHP page:',
            '',
            '<?php',
            `require_once '${destDir}/lib/TokenHelper.php';`,
            "$token = IfmupToken::forUser((string)$_SESSION['user_id']);",
            '?>',
            '<script>',
            'tinymce.init({',
            "  selector: '#editor',",
            "  license_key: 'gpl',",
            "  cache_suffix: '?v=4.1.0',",
            "  plugins: 'advlist lists link image media table code ifmup',",
            "  toolbar: 'undo redo | bold italic | link image media ifmup | code',",
            "  external_plugins: { ifmup: '/assets/tinymce/plugins/ifmup/plugin.min.js' },",
            '  ifmup_access_token: <?= json_encode($token) ?>,',
            `  ifmup_lang: '${lang}'`,
            '});',
            '</script>',
        ].join('\n')
    );
}

main();
