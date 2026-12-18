<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$cleanPath = '/' . ltrim($uri, '/');

// Lindungi direktori internal dan file sensitif
if (preg_match('#^/(config|data|database|includes|views)(/|$)#', $cleanPath)
    || preg_match('#\.(sql|md|json|lock|htaccess)$#i', $cleanPath)
) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

if ($cleanPath === '/') {
    chdir(__DIR__);
    require __DIR__ . '/index.php';
    return true;
}

$target = __DIR__ . $cleanPath;
if (is_file($target)) {
    return false; // Eksekusi PHP atau layani aset statis langsung oleh PHP built-in server
}

// Kompatibilitas path media dari konfigurasi TypeScript (/src/assets/... -> assets/...)
if (strpos($cleanPath, '/src/assets/') === 0) {
    $mapped = __DIR__ . '/assets/' . substr($cleanPath, strlen('/src/assets/'));
    if (is_file($mapped)) {
        $ext = strtolower(pathinfo($mapped, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
        ];
        if (isset($mimeMap[$ext])) {
            header('Content-Type: ' . $mimeMap[$ext]);
        }
        readfile($mapped);
        return true;
    }
}

http_response_code(404);
echo '404 Not Found';
return true;
