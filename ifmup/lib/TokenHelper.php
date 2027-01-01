<?php
declare(strict_types=1);

/**
 * iFmup Stateless HMAC-SHA256 Token Helper
 * Supports Standalone secret keys and Dim Works Kernel (DWK) session adapter.
 * Compatible with PHP 7.4 - 8.4
 */

if (!defined('IFMUP_INTERNAL')) {
    $ifmupScript = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string)$_SERVER['SCRIPT_FILENAME']) : false;
    if (PHP_SAPI !== 'cli' && $ifmupScript !== false && $ifmupScript === realpath(__FILE__)) {
        http_response_code(403);
        exit('Direct access forbidden.');
    }
}

class IfmupToken
{
    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    public static function isPlaceholderSecret(string $secret): bool
    {
        if ($secret === '') {
            return true;
        }
        $upper = strtoupper($secret);
        if (strpos($upper, 'CHANGE_ME') === 0 || strpos($upper, 'REPLACE_WITH') === 0) {
            return true;
        }
        return strlen($secret) < 32;
    }

    public static function generate(string $userContext, string $secretKey, int $ttlSeconds = 28800): string
    {
        $cleanCtx = preg_replace('/[^a-zA-Z0-9_-]/', '', $userContext);
        if ($cleanCtx === null || $cleanCtx === '') {
            throw new InvalidArgumentException('Invalid user context for iFmup token.');
        }
        if (self::isPlaceholderSecret($secretKey)) {
            throw new RuntimeException('iFmup secret key must be at least 32 characters and not a placeholder.');
        }
        $payload = [
            'ctx'   => substr($cleanCtx, 0, 64),
            'exp'   => time() + max(60, $ttlSeconds),
            'nonce' => bin2hex(random_bytes(8)),
        ];
        $encodedPayload = self::base64UrlEncode((string)json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signatureBinary = hash_hmac('sha256', $encodedPayload, $secretKey, true);
        return $encodedPayload . '.' . self::base64UrlEncode($signatureBinary);
    }

    public static function resolveConfiguredSecret(?string $configFile = null): string
    {
        $envCandidates = [
            getenv('IFMUP_SECRET_KEY'),
            $_ENV['IFMUP_SECRET_KEY'] ?? '',
            $_SERVER['IFMUP_SECRET_KEY'] ?? '',
        ];
        foreach ($envCandidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && !self::isPlaceholderSecret($candidate)) {
                return $candidate;
            }
        }

        $target = $configFile ?? (dirname(__DIR__) . '/config/config.php');
        if (is_file($target)) {
            if (!defined('IFMUP_INTERNAL')) {
                define('IFMUP_INTERNAL', true);
            }
            $cfg = require $target;
            if (is_array($cfg)) {
                $secret = (string)($cfg['secret_key'] ?? '');
                if (!self::isPlaceholderSecret($secret)) {
                    return $secret;
                }
            }
        }

        throw new RuntimeException(
            "iFmup is not configured yet. Run 'vendor/bin/ifmup-init' or 'npx tinymce-ifmup init', "
            . 'or set the IFMUP_SECRET_KEY environment variable (minimum 32 chars).'
        );
    }

    public static function forUser(string $userContext, int $ttlSeconds = 28800, ?string $configFile = null): string
    {
        $secret = self::resolveConfiguredSecret($configFile);
        return self::generate($userContext, $secret, $ttlSeconds);
    }

    public static function resolveActiveSecret(string $mode, string $configuredSecret): ?string
    {
        if ($mode === 'standalone') {
            return self::isPlaceholderSecret($configuredSecret) ? null : $configuredSecret;
        }

        // DWK mode: prefer explicit strong secret if configured, else require active DWK session cookies
        if (!self::isPlaceholderSecret($configuredSecret)) {
            return $configuredSecret;
        }

        $remcurus = (string)($_COOKIE['REMCURUS'] ?? '');
        $remcurpas = (string)($_COOKIE['REMCURPAS'] ?? '');
        if ($remcurus === '' || $remcurpas === '') {
            // Fail-closed: never fall back to static "DIM WORKS KERNEL" string
            return null;
        }
        return $remcurus . $remcurpas . 'DIM WORKS KERNEL';
    }

    public static function verify(?string $token, ?string $activeSecret): ?array
    {
        if ($token === null || $token === '' || $activeSecret === null || $activeSecret === '') {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $encodedPayload = $parts[0];
        $encodedSignature = $parts[1];
        if ($encodedPayload === '' || $encodedSignature === '') {
            return null;
        }

        $expectedBinary = hash_hmac('sha256', $encodedPayload, $activeSecret, true);
        $receivedBinary = self::base64UrlDecode($encodedSignature);
        if ($receivedBinary === '' || !hash_equals($expectedBinary, $receivedBinary)) {
            return null;
        }

        $payloadJson = self::base64UrlDecode($encodedPayload);
        $payload = json_decode($payloadJson, true);
        if (!is_array($payload) || !isset($payload['exp'], $payload['ctx'])) {
            return null;
        }
        if (!is_int($payload['exp']) && !ctype_digit((string)$payload['exp'])) {
            return null;
        }
        if (time() > (int)$payload['exp']) {
            return null;
        }

        $ctx = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$payload['ctx']);
        if ($ctx === null || $ctx === '' || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $ctx)) {
            return null;
        }
        $payload['ctx'] = $ctx;
        return $payload;
    }
}
