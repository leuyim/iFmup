<?php
declare(strict_types=1);

/**
 * iFmup Lightweight I18n Engine
 * Supports: en, es, pt, fr, de, it
 * Compatible with PHP 7.4 - 8.4
 */

if (!defined('IFMUP_INTERNAL')) {
    http_response_code(403);
    exit('Direct access forbidden.');
}

class IfmupI18n
{
    public const SUPPORTED_LANGS = [
        'en' => 'English',
        'es' => 'Español',
        'pt' => 'Português',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'it' => 'Italiano',
    ];

    private static string $currentLang = 'en';
    private static array $messages = [];
    private static array $fallbackMessages = [];

    public static function normalizeLang(?string $lang): ?string
    {
        if ($lang === null || trim($lang) === '') {
            return null;
        }
        $short = strtolower(substr(trim($lang), 0, 2));
        return array_key_exists($short, self::SUPPORTED_LANGS) ? $short : null;
    }

    public static function detectFromAcceptLanguage(): ?string
    {
        $header = (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        if ($header === '') {
            return null;
        }
        $parts = explode(',', $header);
        foreach ($parts as $part) {
            $code = trim(explode(';', $part)[0]);
            $norm = self::normalizeLang($code);
            if ($norm !== null) {
                return $norm;
            }
        }
        return null;
    }

    public static function init(string $configuredDefault = 'auto', string $integrationMode = 'standalone', ?string $langsDir = null): string
    {
        $dir = $langsDir ?: (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'langs');
        $resolved = null;

        // 1. Explicit GET/POST query parameter
        $reqLang = $_GET['lang'] ?? $_POST['lang'] ?? null;
        if (is_string($reqLang)) {
            $resolved = self::normalizeLang($reqLang);
            if ($resolved !== null && !headers_sent() && PHP_SAPI !== 'cli') {
                setcookie('ifmup_lang', $resolved, [
                    'expires'  => time() + 86400 * 180,
                    'path'     => '/',
                    'secure'   => function_exists('ifmup_is_https') ? ifmup_is_https() : false,
                    'httponly' => false,
                    'samesite' => 'Lax',
                ]);
            }
        }

        // 2. Cookie preference
        if ($resolved === null && isset($_COOKIE['ifmup_lang']) && is_string($_COOKIE['ifmup_lang'])) {
            $resolved = self::normalizeLang($_COOKIE['ifmup_lang']);
        }

        // 3. Explicit config default
        if ($resolved === null && $configuredDefault !== 'auto') {
            $resolved = self::normalizeLang($configuredDefault);
        }

        // 4. Smart auto-detection: DWK defaults to 'es', Standalone checks browser Accept-Language then 'en'
        if ($resolved === null) {
            if ($integrationMode === 'dwk') {
                $resolved = 'es';
            } else {
                $resolved = self::detectFromAcceptLanguage() ?? 'en';
            }
        }

        self::$currentLang = $resolved;

        $enFile = $dir . DIRECTORY_SEPARATOR . 'en.php';
        self::$fallbackMessages = is_file($enFile) ? (array)require $enFile : [];

        $targetFile = $dir . DIRECTORY_SEPARATOR . $resolved . '.php';
        if ($resolved !== 'en' && is_file($targetFile)) {
            self::$messages = array_merge(self::$fallbackMessages, (array)require $targetFile);
        } else {
            self::$messages = self::$fallbackMessages;
        }

        return self::$currentLang;
    }

    public static function getLang(): string
    {
        return self::$currentLang;
    }

    public static function translate(string $key, array $params = []): string
    {
        $text = self::$messages[$key] ?? self::$fallbackMessages[$key] ?? $key;
        if (!empty($params)) {
            foreach ($params as $pKey => $pVal) {
                $text = str_replace('{' . $pKey . '}', (string)$pVal, $text);
            }
        }
        return $text;
    }

    public static function all(): array
    {
        return self::$messages;
    }

    public static function exportJsonForJs(): string
    {
        $json = json_encode(
            self::$messages,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );
        return $json === false ? '{}' : $json;
    }
}

function ifmup_t(string $key, array $params = []): string
{
    return IfmupI18n::translate($key, $params);
}
