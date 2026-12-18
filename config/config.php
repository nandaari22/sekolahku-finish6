<?php
declare(strict_types=1);

/**
 * Konfigurasi Utama — Sistem Kelas Sekolah Digital (PHP 7.4 / 8.x)
 */

date_default_timezone_set('Asia/Jakarta');

if (PHP_VERSION_ID < 70400) {
    if (PHP_SAPI !== 'cli') {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Versi PHP Tidak Didukung</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#f8fafc 0%,#eef2ff 100%);color:#0f172a;font-family:system-ui,-apple-system,sans-serif;padding:24px;">'
            . '<div style="max-width:520px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:24px;box-shadow:0 20px 50px rgba(15,23,42,.08);">'
            . '<h1 style="margin:0 0 8px;font-size:20px;color:#b91c1c;">Versi PHP Hosting Perlu Ditingkatkan</h1>'
            . '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#334155;">Aplikasi membutuhkan <strong>PHP 7.4 atau PHP 8.x</strong>, sedangkan server Anda saat ini memakai <strong>PHP ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p style="margin:0;font-size:13px;line-height:1.5;color:#475569;">Silakan buka cPanel / hPanel &rarr; <strong>Select PHP Version / MultiPHP Manager</strong> dan pilih PHP 8.0, 8.1, atau 8.2.</p>'
            . '</div></body></html>';
    } else {
        fwrite(STDERR, "Aplikasi membutuhkan PHP 7.4+. Versi saat ini: " . PHP_VERSION . "\n");
    }
    exit(1);
}

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $len = strlen($needle);
        return strlen($haystack) >= $len && substr($haystack, -$len) === $needle;
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        return strtolower($string);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        return $length === null ? substr($string, $start) : substr($string, $start, $length);
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        return strlen($string);
    }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = null): string
    {
        return strtoupper($string);
    }
}

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
}

if (!function_exists('isPathWithinOpenBasedir')) {
    function isPathWithinOpenBasedir(string $path): bool
    {
        $raw = trim((string)ini_get('open_basedir'));
        if ($raw === '') {
            return true;
        }
        $normalizedTarget = str_replace('\\', '/', $path);
        $allowedRoots = explode(PATH_SEPARATOR, $raw);
        foreach ($allowedRoots as $root) {
            $rootNorm = rtrim(str_replace('\\', '/', trim($root)), '/');
            if ($rootNorm === '') {
                continue;
            }
            if ($normalizedTarget === $rootNorm || str_starts_with($normalizedTarget, $rootNorm . '/')) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('resolveAppParam')) {
    function resolveAppParam(string $key, string $fallback = ''): string
    {
        static $dotEnvCache = null;
        if ($dotEnvCache === null) {
            $dotEnvCache = [];
            $envFiles = [
                dirname(__DIR__) . '/.env',
                dirname(__DIR__, 2) . '/.env',
            ];
            foreach ($envFiles as $envFile) {
                if (isPathWithinOpenBasedir($envFile) && @is_file($envFile) && @is_readable($envFile)) {
                    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                    foreach ($lines as $line) {
                        $trimmed = trim($line);
                        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                            continue;
                        }
                        [$k, $v] = explode('=', $trimmed, 2);
                        $k = trim($k);
                        $v = trim($v);
                        if ($v !== '' && (($v[0] === '"' && str_ends_with($v, '"')) || ($v[0] === "'" && str_ends_with($v, "'")))) {
                            $v = substr($v, 1, -1);
                        }
                        if ($k !== '' && !array_key_exists($k, $dotEnvCache)) {
                            $dotEnvCache[$k] = $v;
                        }
                    }
                }
            }
        }

        if (isset($_ENV[$key]) && (string)$_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && (string)$_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }
        $envVal = getenv($key);
        if ($envVal !== false && (string)$envVal !== '') {
            return (string)$envVal;
        }
        if (isset($dotEnvCache[$key]) && $dotEnvCache[$key] !== '') {
            return $dotEnvCache[$key];
        }

        return $fallback;
    }
}

if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', resolveAppParam('APP_ENV', 'production'));
}

define('APP_NAME', 'Sistem Kelas Sekolah Digital');
define('APP_SHORT_NAME', 'RuangKelas');
define('APP_VERSION', '1.0.0-php8');

if (!defined('APP_CANONICAL_URL')) {
    define('APP_CANONICAL_URL', rtrim(resolveAppParam('APP_CANONICAL_URL', 'https://sekolah.ayobelajarmandiri.my.id'), '/') . '/');
}
if (!defined('APP_CANONICAL_HOST')) {
    $parsedCanonicalHost = parse_url(APP_CANONICAL_URL, PHP_URL_HOST);
    define('APP_CANONICAL_HOST', is_string($parsedCanonicalHost) && $parsedCanonicalHost !== '' ? strtolower($parsedCanonicalHost) : 'sekolah.ayobelajarmandiri.my.id');
}

define('DB_CHARSET', 'utf8mb4');

// Otomatis membuat tabel & seed awal jika database sudah ada namun masih kosong
define('AUTO_MIGRATE_ON_BOOT', true);
