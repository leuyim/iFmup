'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const pluginPath = path.join(__dirname, '..', 'ifmup', 'plugin.js');
const pluginSource = fs.readFileSync(pluginPath, 'utf8');

function loadPlugins() {
    const added = {};
    const sandbox = {
        console,
        URLSearchParams,
        window: { location: { origin: 'https://example.com' } },
        tinymce: {
            PluginManager: {
                add(name, factory) {
                    added[name] = factory;
                }
            }
        }
    };
    vm.createContext(sandbox);
    vm.runInContext(pluginSource, sandbox, { filename: pluginPath });
    return added;
}

function createStrictTinyMCE7Editor(rawInitOptions) {
    const registered = new Map();
    const commands = {};
    const buttons = {};
    const notifications = [];
    const openedUrls = [];

    const editor = {
        options: {
            register(key, spec) {
                if (registered.has(key)) {
                    throw new Error(`Option already registered: ${key}`);
                }
                registered.set(key, spec);
            },
            isRegistered(key) {
                return registered.has(key);
            },
            get(key) {
                // Exact TinyMCE 7.9.1 strict behavior: unregistered options always return undefined
                if (!registered.has(key)) {
                    return undefined;
                }
                if (Object.prototype.hasOwnProperty.call(rawInitOptions, key)) {
                    return rawInitOptions[key];
                }
                const spec = registered.get(key);
                return spec && 'default' in spec ? spec.default : undefined;
            }
        },
        selection: {
            getNode() {
                return { nodeName: 'P' };
            },
            isEditable() {
                return true;
            }
        },
        dom: {
            hasClass() {
                return false;
            }
        },
        notificationManager: {
            open(payload) {
                notifications.push(payload);
            }
        },
        windowManager: {
            openUrl(cfg) {
                openedUrls.push(cfg);
            }
        },
        addCommand(name, fn) {
            commands[name] = fn;
        },
        ui: {
            registry: {
                addToggleButton(name, spec) {
                    buttons[name] = spec;
                }
            }
        },
        on() {},
        off() {}
    };

    return { editor, registered, commands, buttons, notifications, openedUrls };
}

const plugins = loadPlugins();
assert.strictEqual(typeof plugins.ifmup, 'function', 'ifmup plugin must be registered');
assert.strictEqual(typeof plugins.ibrowser, 'function', 'ibrowser plugin must be registered');

const expectedRegisteredOptions = [
    'ifmup_access_token',
    'ibrowser_access_token',
    'ifmup_default_gallery',
    'ibrowser_default_gallery',
    'ifmup_lang',
    'ibrowser_context_identifier'
];

// Test 1: Both plugins initialize on same editor without duplicate registration error
// and legacy ibrowser_* options work under strict TinyMCE 7 behavior.
{
    const mock = createStrictTinyMCE7Editor({
        ibrowser_access_token: 'test.token',
        ibrowser_default_gallery: 'general',
        ifmup_lang: 'es',
        ibrowser_context_identifier: 'notas'
    });

    const infoIfmup = plugins.ifmup(mock.editor, '/plugins/ifmup');
    const infoIBrowser = plugins.ibrowser(mock.editor, '/plugins/ibrowser');

    assert.strictEqual(infoIfmup.getInfo().version, '4.1.0', 'ifmup version should be 4.1.0');
    assert.strictEqual(infoIBrowser.getInfo().version, '4.1.0', 'ibrowser version should be 4.1.0');

    for (const key of expectedRegisteredOptions) {
        assert.strictEqual(mock.editor.options.isRegistered(key), true, `Option ${key} must be registered`);
    }
    assert.strictEqual(mock.editor.options.isRegistered('language'), false, 'Built-in language option must not be re-registered');
    assert.strictEqual(mock.editor.options.get('ibrowser_context_identifier'), 'notas', 'ibrowser_context_identifier should be readable');

    mock.commands.mceIBrowser();
    assert.strictEqual(mock.notifications.length, 0, 'No error notification should fire for valid ibrowser_access_token');
    assert.strictEqual(mock.openedUrls.length, 1, 'openUrl should be called once');

    const url = new URL(mock.openedUrls[0].url, 'https://example.com');
    assert.strictEqual(url.searchParams.get('access_token'), 'test.token', 'access_token query param mismatch');
    assert.strictEqual(url.searchParams.get('default_gallery'), 'general', 'default_gallery query param mismatch');
    assert.strictEqual(url.searchParams.get('lang'), 'es', 'lang query param mismatch');
    assert.strictEqual(url.searchParams.get('editorOrigin'), 'https://example.com', 'editorOrigin query param mismatch');
}

// Test 2: ifmup_* options take precedence over ibrowser_* options.
{
    const mock = createStrictTinyMCE7Editor({
        ifmup_access_token: 'preferred.token',
        ibrowser_access_token: 'legacy.token',
        ifmup_default_gallery: 'user',
        ibrowser_default_gallery: 'general'
    });

    plugins.ifmup(mock.editor, '/plugins/ifmup');
    mock.commands.mceIFmup();

    assert.strictEqual(mock.notifications.length, 0, 'No error notification expected');
    assert.strictEqual(mock.openedUrls.length, 1, 'openUrl should be called once');

    const url = new URL(mock.openedUrls[0].url, 'https://example.com');
    assert.strictEqual(url.searchParams.get('access_token'), 'preferred.token', 'ifmup_access_token must take precedence');
    assert.strictEqual(url.searchParams.get('default_gallery'), 'user', 'ifmup_default_gallery must take precedence');
}

// Test 3: Missing access_token reports error notification and does not open dialog.
{
    const mock = createStrictTinyMCE7Editor({});

    plugins.ibrowser(mock.editor, '/plugins/ibrowser');
    mock.commands.mceIBrowser();

    assert.strictEqual(mock.openedUrls.length, 0, 'openUrl must not be called when token is missing');
    assert.strictEqual(mock.notifications.length, 1, 'Exactly one error notification should fire');
    assert.strictEqual(mock.notifications[0].type, 'error', 'Notification type must be error');
    assert.strictEqual(
        mock.notifications[0].text,
        'iFmup configuration error: missing access_token.',
        'Notification text mismatch'
    );
}

console.log('[PASS] All TinyMCE 7 strict option registration tests passed.');

// Test 4: CLI (bin/cli.js) init, idempotency, --force rotation, and keygen.
{
    const { execFileSync } = require('child_process');
    const os = require('os');
    const cliPath = path.join(__dirname, '..', 'bin', 'cli.js');
    const tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'ifmup-cli-test-'));
    try {
        const dest = path.join(tmpDir, 'web', 'ifmup');
        execFileSync(process.execPath, [cliPath, 'init', dest, '--lang=es'], { encoding: 'utf8' });

        const cfgPath = path.join(dest, 'config', 'config.php');
        assert.strictEqual(fs.existsSync(cfgPath), true, 'config.php must be created by CLI init');
        assert.strictEqual(fs.existsSync(path.join(dest, 'plugin.min.js')), true, 'plugin.min.js must be copied');
        assert.strictEqual(fs.existsSync(path.join(dest, 'ibrowser.php')), true, 'ibrowser.php must be copied');

        const cfg1 = fs.readFileSync(cfgPath, 'utf8');
        const m1 = cfg1.match(/'secret_key'\s*=>\s*'([a-f0-9]{64})'/);
        assert.ok(m1, 'config.php must contain a 64-char hex secret_key');
        assert.ok(cfg1.includes("'default_lang'     => 'es'"), 'config.php must set default_lang to es');

        // Re-run without --force must preserve secret_key
        execFileSync(process.execPath, [cliPath, 'init', dest], { encoding: 'utf8' });
        const cfg2 = fs.readFileSync(cfgPath, 'utf8');
        const m2 = cfg2.match(/'secret_key'\s*=>\s*'([a-f0-9]{64})'/);
        assert.strictEqual(m2 && m2[1], m1[1], 'CLI init without --force must preserve existing secret_key');

        // Re-run with --force must rotate secret_key
        execFileSync(process.execPath, [cliPath, 'init', dest, '--force'], { encoding: 'utf8' });
        const cfg3 = fs.readFileSync(cfgPath, 'utf8');
        const m3 = cfg3.match(/'secret_key'\s*=>\s*'([a-f0-9]{64})'/);
        assert.ok(m3 && m3[1] !== m1[1], 'CLI init with --force must rotate secret_key');

        // keygen command format
        const kg = execFileSync(process.execPath, [cliPath, 'keygen'], { encoding: 'utf8' }).trim();
        assert.match(kg, /^IFMUP_SECRET_KEY=[a-f0-9]{64}$/, 'keygen must print IFMUP_SECRET_KEY=<64-hex>');

        console.log('[PASS] All bin/cli.js end-to-end tests passed.');
    } finally {
        fs.rmSync(tmpDir, { recursive: true, force: true });
    }
}
