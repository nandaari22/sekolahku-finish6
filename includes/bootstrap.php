<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli' && ob_get_level() === 0) {
    ob_start();
}

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
        return true;
    }
    return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = isHttpsRequest();
    @session_set_cookie_params([
        'lifetime' => 86400,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $isHttps ? 'None' : 'Lax',
    ]);
    try {
        @session_start();
    } catch (Throwable $e) {
        // Fallback HMAC token tetap bekerja bila session.save_path hosting tidak dapat ditulis
    }
}

function getAuthSecret(): string
{
    static $secret = null;
    if (is_string($secret) && $secret !== '') {
        return $secret;
    }
    $candidates = [];
    if (class_exists('Database')) {
        $dataDir = Database::getJsonDataDir();
        if (is_string($dataDir) && $dataDir !== '') {
            $candidates[] = rtrim($dataDir, '/\\') . '/.sksd_hmac_secret.key';
        }
    }
    $tmpDir = rtrim((string)sys_get_temp_dir(), '/\\');
    if ($tmpDir !== '' && (!function_exists('isPathWithinOpenBasedir') || isPathWithinOpenBasedir($tmpDir))) {
        $candidates[] = $tmpDir . '/sksd_hmac_secret.key';
    }
    foreach ($candidates as $keyFile) {
        if (@is_file($keyFile) && @is_readable($keyFile)) {
            $existing = trim((string)@file_get_contents($keyFile));
            if (strlen($existing) >= 32) {
                $secret = $existing;
                return $secret;
            }
        }
    }
    $generated = bin2hex(random_bytes(32));
    foreach ($candidates as $keyFile) {
        $dir = dirname($keyFile);
        if (!@is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (@file_put_contents($keyFile, $generated, LOCK_EX) !== false) {
            break;
        }
    }
    $secret = $generated;
    return $secret;
}

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data)
{
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

function sanitizeSessionUser(array $user): array
{
    unset($user['password']);
    return $user;
}

function createAuthToken(array $user): string
{
    $payload = [
        'u' => sanitizeSessionUser($user),
        'exp' => time() + 86400 * 7,
    ];
    $encoded = base64UrlEncode((string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $sig = base64UrlEncode(hash_hmac('sha256', $encoded, getAuthSecret(), true));
    return $encoded . '.' . $sig;
}

function verifyAuthToken(string $token): ?array
{
    $token = trim($token);
    if ($token === '' || !str_contains($token, '.')) {
        return null;
    }
    [$encoded, $sig] = explode('.', $token, 2);
    $expected = base64UrlEncode(hash_hmac('sha256', $encoded, getAuthSecret(), true));
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $raw = base64UrlDecode($encoded);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || ($decoded['exp'] ?? 0) < time() || !is_array($decoded['u'] ?? null)) {
        return null;
    }
    return $decoded['u'];
}

function emitAuthCookies(?string $token): void
{
    if (headers_sent()) {
        return;
    }
    $isHttps = isHttpsRequest();
    $sid = session_id();
    $attrs = $isHttps
        ? '; Path=/; Max-Age=86400; HttpOnly; SameSite=None; Secure; Partitioned'
        : '; Path=/; Max-Age=86400; HttpOnly; SameSite=Lax';

    if ($sid !== '') {
        header('Set-Cookie: ' . session_name() . '=' . rawurlencode($sid) . $attrs, true);
    }
    if ($token !== null) {
        header('Set-Cookie: sksd_auth=' . rawurlencode($token) . $attrs, false);
    } else {
        $expireAttrs = $isHttps
            ? '; Path=/; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; HttpOnly; SameSite=None; Secure; Partitioned'
            : '; Path=/; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; HttpOnly; SameSite=Lax';
        header('Set-Cookie: sksd_auth=' . $expireAttrs, false);
    }
}

function hasIncomingAuthCookie(): bool
{
    return !empty($_COOKIE[session_name()]) || !empty($_COOKIE['sksd_auth']);
}

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function normalizeMediaUrl(?string $url): string
{
    $u = trim((string)($url ?? ''));
    if ($u === '') {
        return '';
    }
    if (preg_match('#^(?:\.?/)?(?:sekolahku/)?api/media-library/drive/([A-Za-z0-9_-]{10,120})$#i', $u, $m)) {
        return 'api.php?action=media_drive_file&id=' . $m[1];
    }
    if (preg_match('#^(?:\.?/)?(?:sekolahku/)?api\.php\?[^\#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})$#i', $u, $m)) {
        return 'api.php?action=media_drive_file&id=' . $m[1];
    }
    if (str_starts_with($u, '/sekolahku/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('/sekolahku/assets/images/'));
    }
    if (str_starts_with($u, 'sekolahku/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('sekolahku/assets/images/'));
    }
    if (str_starts_with($u, '/assets/images/')) {
        return substr($u, 1);
    }
    if (str_starts_with($u, '/src/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('/src/assets/images/'));
    }
    if (str_starts_with($u, 'src/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('src/assets/images/'));
    }
    if (str_starts_with($u, '/src/assets/')) {
        return substr($u, 5);
    }
    if (str_starts_with($u, 'src/assets/')) {
        return substr($u, 4);
    }
    if (str_starts_with($u, '/data gambar/') || str_starts_with($u, 'data gambar/')) {
        $base = basename($u);
        return 'assets/images/' . $base;
    }
    return $u;
}

function normalizeSafeHttpUrl(?string $url): string
{
    $u = trim((string)($url ?? ''));
    if ($u === '') {
        return '';
    }
    $parts = @parse_url($u);
    if (!is_array($parts)) {
        return '';
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = trim((string)($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return '';
    }
    return $u;
}

function mediaLibraryDir(): string
{
    $dir = BASEPATH . 'assets/images';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function mediaFilenameFromUrl(?string $url): string
{
    $norm = normalizeMediaUrl($url);
    if (str_starts_with($norm, 'assets/images/')) {
        $base = basename(substr($norm, strlen('assets/images/')));
        return preg_match('/^[A-Za-z0-9._-]+$/', $base) ? $base : '';
    }
    $base = basename($norm);
    return preg_match('/^[A-Za-z0-9._-]+$/', $base) ? $base : '';
}

function extractDriveFileIdFromUrlPhp(?string $url): string
{
    $u = trim((string)($url ?? ''));
    if ($u === '') {
        return '';
    }
    if (preg_match('#api/media-library/drive/([A-Za-z0-9_-]{10,120})#i', $u, $m)) {
        return $m[1];
    }
    if (preg_match('#api\.php\?[^\#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})#i', $u, $m)) {
        return $m[1];
    }
    if (preg_match('#(?:drive\.google\.com/(?:file/d/|open\?id=|uc\?(?:[^\#]*&)?id=|thumbnail\?(?:[^\#]*&)?id=)|lh3\.googleusercontent\.com/d/)([A-Za-z0-9_-]{10,120})#i', $u, $m)) {
        return $m[1];
    }
    return '';
}

function buildMediaUsageMap(array $loginSettings, array $stsSettings, array $materials = []): array
{
    $usage = [];
    $addKey = static function (string $key, string $label) use (&$usage): void {
        if ($key === '') {
            return;
        }
        if (!isset($usage[$key])) {
            $usage[$key] = [];
        }
        if (!in_array($label, $usage[$key], true)) {
            $usage[$key][] = $label;
        }
    };
    $addRef = static function (?string $url, string $label) use ($addKey): void {
        $driveId = extractDriveFileIdFromUrlPhp($url);
        if ($driveId !== '') {
            $addKey('drive:' . $driveId, $label);
        }
        $fname = mediaFilenameFromUrl($url);
        if ($fname !== '') {
            $addKey($fname, $label);
        }
    };
    $addRef((string)($loginSettings['logoUrl'] ?? ''), 'Logo Login');
    $addRef((string)($loginSettings['websiteLogoUrl'] ?? ''), 'Logo Website (Header & Favicon)');
    $addRef((string)($loginSettings['backgroundUrl'] ?? ''), 'Background Login');
    $addRef((string)($loginSettings['appBackgroundUrl'] ?? ''), 'Background Semua Tampilan');
    $addRef((string)($stsSettings['logoLeft'] ?? ''), 'Logo Kiri Kop STS');
    $addRef((string)($stsSettings['logoRight'] ?? ''), 'Logo Kanan Kop STS');
    foreach ($materials as $mat) {
        $cover = (string)($mat['coverImage'] ?? '');
        if ($cover !== '') {
            $matTitle = trim((string)($mat['title'] ?? ''));
            $addRef($cover, 'Akses Materi' . ($matTitle !== '' ? ': ' . $matTitle : ''));
        }
    }
    return $usage;
}

function listMediaLibraryFiles(array $loginSettings, array $stsSettings, array $materials = []): array
{
    $dir = mediaLibraryDir();
    $usageMap = buildMediaUsageMap($loginSettings, $stsSettings, $materials);
    $allowedExts = ['png', 'jpg', 'jpeg', 'webp', 'gif'];
    $items = [];
    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return [];
    }
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $name)) {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($full)) {
            continue;
        }
        $usedBy = $usageMap[$name] ?? [];
        $items[] = [
            'filename' => $name,
            'url' => 'assets/images/' . $name,
            'sizeBytes' => (int)@filesize($full),
            'updatedAt' => date('c', (int)@filemtime($full)),
            'usedBy' => $usedBy,
            'isInUse' => count($usedBy) > 0,
        ];
    }
    usort($items, static function (array $a, array $b): int {
        $cmp = strcmp((string)$b['updatedAt'], (string)$a['updatedAt']);
        return $cmp !== 0 ? $cmp : strcmp((string)$a['filename'], (string)$b['filename']);
    });
    return $items;
}

function saveMediaLibraryFile(array $body, array $loginSettings, array $stsSettings, array $materials = []): array
{
    $dir = mediaLibraryDir();
    $rawData = trim((string)($body['dataUrl'] ?? ''));
    if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=]+)$#i', $rawData, $m)) {
        return ['error' => 'Berkas harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid.', 'status' => 400];
    }
    if (strlen($rawData) > (int)(4.8 * 1024 * 1024)) {
        return ['error' => 'Ukuran file gambar maksimal 4,5 MB.', 'status' => 400];
    }
    $rawExt = strtolower($m[1]);
    $ext = $rawExt === 'jpeg' ? 'jpg' : $rawExt;
    $category = trim((string)($body['category'] ?? 'umum'));
    $prefix = $category === 'logo' ? 'logo_' : ($category === 'background' ? 'bg_' : 'gambar_');
    $baseInput = pathinfo(basename((string)($body['filename'] ?? '')), PATHINFO_FILENAME);
    $cleanSlug = preg_replace('/[^a-z0-9_-]+/', '_', strtolower($baseInput));
    $cleanSlug = substr(trim((string)$cleanSlug, '_'), 0, 40);
    $stem = $cleanSlug !== '' ? $cleanSlug : ($prefix . 'upload');
    $stamped = $stem . '_' . base_convert((string)time(), 10, 36) . bin2hex(random_bytes(2)) . '.' . $ext;
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) === 0 || strlen($bin) > (int)(4.5 * 1024 * 1024)) {
        return ['error' => 'Data gambar kosong atau melebihi batas 4,5 MB.', 'status' => 400];
    }
    $targetPath = $dir . DIRECTORY_SEPARATOR . $stamped;
    if (@file_put_contents($targetPath, $bin) === false) {
        return ['error' => 'Gagal menulis file gambar ke folder assets/images. Periksa izin folder.', 'status' => 500];
    }
    $items = listMediaLibraryFiles($loginSettings, $stsSettings, $materials);
    $created = null;
    foreach ($items as $item) {
        if ($item['filename'] === $stamped) {
            $created = $item;
            break;
        }
    }
    if ($created === null) {
        $created = [
            'filename' => $stamped,
            'url' => 'assets/images/' . $stamped,
            'sizeBytes' => strlen($bin),
            'updatedAt' => date('c'),
            'usedBy' => [],
            'isInUse' => false,
        ];
    }
    return ['ok' => true, 'item' => $created];
}

function deleteMediaLibraryFile(string $rawFilename, array $loginSettings, array $stsSettings, array $materials = []): array
{
    $dir = mediaLibraryDir();
    $raw = trim($rawFilename);
    $safeName = basename($raw);
    if ($safeName === '' || $safeName !== $raw || !preg_match('/^[A-Za-z0-9._-]+$/', $safeName)) {
        return ['error' => 'Nama berkas gambar tidak valid.', 'status' => 400];
    }
    $targetPath = $dir . DIRECTORY_SEPARATOR . $safeName;
    if (!is_file($targetPath)) {
        return ['error' => 'File gambar tidak ditemukan di folder "assets/images".', 'status' => 404];
    }
    $usageMap = buildMediaUsageMap($loginSettings, $stsSettings, $materials);
    $usedBy = $usageMap[$safeName] ?? [];
    if (count($usedBy) > 0) {
        return [
            'error' => 'Gambar ini masih sedang dipakai (' . implode(', ', $usedBy) . '). Ganti atau kosongkan penggunaannya terlebih dahulu sebelum menghapus.',
            'status' => 409,
        ];
    }
    if (!@unlink($targetPath)) {
        return ['error' => 'Gagal menghapus file gambar dari folder assets/images.', 'status' => 500];
    }
    return ['ok' => true, 'deletedFilename' => $safeName];
}

function uid(string $prefix): string
{
    return $prefix . '-' . base_convert((string)time(), 10, 36) . '-' . bin2hex(random_bytes(2));
}

function todayIso(): string
{
    return date('Y-m-d');
}

function nowIso(): string
{
    return date('Y-m-d H:i:s');
}

function safeRedirect(string $url): void
{
    if (ob_get_level() > 0) {
        @ob_clean();
    }
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }
    $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
        . '<meta http-equiv="refresh" content="0;url=' . $safeUrl . '">'
        . '<title>Mengalihkan...</title></head>'
        . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;font-family:system-ui,sans-serif;">'
        . '<div style="text-align:center;padding:24px;">'
        . '<p style="margin:0 0 12px;font-size:14px;">Mengalihkan halaman...</p>'
        . '<a href="' . $safeUrl . '" style="color:#4f46e5;font-size:13px;font-weight:600;">Klik di sini jika halaman tidak berpindah otomatis</a>'
        . '</div><script>window.location.replace(' . json_encode($url, JSON_UNESCAPED_SLASHES) . ');</script></body></html>';
    exit;
}

function renderFatalErrorPage(string $title, string $detail, string $hint = ''): void
{
    if (ob_get_level() > 0) {
        @ob_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeDetail = htmlspecialchars($detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeHint = htmlspecialchars($hint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
        . '<title>' . $safeTitle . '</title></head>'
        . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#f8fafc 0%,#eef2ff 100%);font-family:system-ui,-apple-system,sans-serif;padding:20px;box-sizing:border-box;">'
        . '<div style="max-width:560px;width:100%;background:#ffffff;border:1px solid #e2e8f0;border-radius:18px;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.1);">'
        . '<div style="height:6px;background:linear-gradient(90deg,#e11d48,#f97316);"></div>'
        . '<div style="padding:24px;">'
        . '<div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#e11d48;margin-bottom:6px;">Diagnostik Hosting · PHP ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</div>'
        . '<h1 style="margin:0 0 10px;font-size:20px;line-height:1.3;color:#0f172a;">' . $safeTitle . '</h1>'
        . '<div style="background:#fff1f2;border:1px solid #fecdd3;border-radius:12px;padding:12px 14px;font-size:13px;line-height:1.55;color:#881337;word-break:break-word;margin-bottom:14px;">' . $safeDetail . '</div>'
        . ($safeHint !== '' ? '<p style="margin:0 0 16px;font-size:13px;line-height:1.55;color:#475569;">' . $safeHint . '</p>' : '')
        . '<div style="display:flex;flex-wrap:wrap;gap:10px;">'
        . '<a href="login.php?session_expired=1" style="display:inline-block;padding:10px 16px;border-radius:10px;background:#4f46e5;color:#ffffff;text-decoration:none;font-size:13px;font-weight:600;">Kembali ke Login</a>'
        . '<a href="install.php" style="display:inline-block;padding:10px 16px;border-radius:10px;background:#f1f5f9;color:#0f172a;text-decoration:none;font-size:13px;font-weight:600;border:1px solid #cbd5e1;">Setup Database</a>'
        . '</div></div></div></body></html>';
}

function registerSksdErrorGuards(): void
{
    static $registered = false;
    if ($registered || PHP_SAPI === 'cli') {
        return;
    }
    $registered = true;
    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if (!is_array($err)) {
            return;
        }
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
        if (!in_array((int)($err['type'] ?? 0), $fatalTypes, true)) {
            return;
        }
        $loc = basename((string)($err['file'] ?? 'unknown')) . ':' . (int)($err['line'] ?? 0);
        renderFatalErrorPage(
            'Terjadi Kesalahan Server saat Memuat Halaman',
            (string)($err['message'] ?? 'Fatal error') . ' (' . $loc . ')',
            'Pastikan versi PHP hosting minimal PHP 8.0+, folder data/ memiliki izin tulis (755), atau konfigurasi MySQL di config/database.php sudah sesuai.'
        );
    });
}

function jsonResponse($data, int $status = 200): void
{
    if (ob_get_level() > 0) {
        @ob_clean();
    }
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        $post = $_POST;
        if (isset($post['payload']) && is_string($post['payload'])) {
            $cleanPost = str_starts_with($post['payload'], "\xEF\xBB\xBF")
                ? substr($post['payload'], 3)
                : $post['payload'];
            $decodedPost = json_decode($cleanPost, true);
            if (is_array($decodedPost)) {
                return $decodedPost;
            }
        }
        return $post;
    }
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    if (isset($_POST['payload']) && is_string($_POST['payload'])) {
        $cleanPost = str_starts_with($_POST['payload'], "\xEF\xBB\xBF")
            ? substr($_POST['payload'], 3)
            : $_POST['payload'];
        $decodedPost = json_decode($cleanPost, true);
        if (is_array($decodedPost)) {
            return $decodedPost;
        }
    }
    return $_POST;
}

function currentUser(): ?array
{
    $user = $_SESSION['sksd_user'] ?? null;
    if (is_array($user)) {
        return $user;
    }

    $candidates = [
        $_SERVER['HTTP_X_SKSD_TOKEN'] ?? '',
        $GLOBALS['__SKSD_EXTRA_TOKEN'] ?? '',
        $_COOKIE['sksd_auth'] ?? '',
        $_POST['sksd_token'] ?? '',
        $_GET['sksd_token'] ?? '',
    ];
    foreach ($candidates as $tok) {
        if (!is_string($tok) || trim($tok) === '') {
            continue;
        }
        $verified = verifyAuthToken($tok);
        if ($verified !== null) {
            $_SESSION['sksd_user'] = $verified;
            return $verified;
        }
    }

    return null;
}

function setCurrentUser(?array $user): void
{
    if ($user === null) {
        unset($_SESSION['sksd_user']);
        emitAuthCookies(null);
    } else {
        $clean = sanitizeSessionUser($user);
        $_SESSION['sksd_user'] = $clean;
        emitAuthCookies(createAuthToken($clean));
    }
}

function availableModules(): array
{
    return [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'group' => 'Menu Utama', 'isSub' => false],
        ['key' => 'tahun-pelajaran', 'label' => 'Tahun Pelajaran', 'group' => 'Menu Utama', 'isSub' => false],
        ['key' => 'walikelas', 'label' => 'Wali Kelas', 'group' => 'Menu Utama', 'isSub' => false],
        ['key' => 'kelas', 'label' => 'Data Kelas', 'group' => 'Menu Utama', 'isSub' => false],
        ['key' => 'siswa', 'label' => 'Data Siswa', 'group' => 'Menu Utama', 'isSub' => false],
        ['key' => 'absensi-ketidakhadiran', 'label' => 'Sakit / Izin / Alpha', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-masuk-semua', 'label' => 'Kelas Masuk Semua', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-status-hari-ini', 'label' => 'Status Kelas Hari Ini', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-kalender', 'label' => 'Tampilan Kalender', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-rekap', 'label' => 'Rekap Per Siswa', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-rekap-bulanan', 'label' => 'Rekap Bulanan', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-rekap-tahunan', 'label' => 'Rekap Tahunan', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-mbolos-input', 'label' => 'Input Siswa Mbolos', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-mbolos-harian', 'label' => 'Rekap Mbolos Harian', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-mbolos-bulanan', 'label' => 'Rekap Mbolos Bulanan', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'absensi-mbolos-tahunan', 'label' => 'Rekap Mbolos Tahunan', 'group' => 'Absensi', 'isSub' => true],
        ['key' => 'mapel', 'label' => 'Mata Pelajaran', 'group' => 'Akademik & Pembelajaran', 'isSub' => false],
        ['key' => 'jadwal', 'label' => 'Jadwal Pelajaran', 'group' => 'Akademik & Pembelajaran', 'isSub' => false],
        ['key' => 'jurnal', 'label' => 'Jurnal Mengajar', 'group' => 'Akademik & Pembelajaran', 'isSub' => false],
        ['key' => 'modul-ajar', 'label' => 'Modul Ajar', 'group' => 'Akademik & Pembelajaran', 'isSub' => false],
        ['key' => 'materi', 'label' => 'Materi Pembelajaran', 'group' => 'Akses Materi', 'isSub' => true],
        ['key' => 'materi-tugas', 'label' => 'Tugas / LKPD', 'group' => 'Akses Materi', 'isSub' => true],
        ['key' => 'materi-video', 'label' => 'Video Penjelasan', 'group' => 'Akses Materi', 'isSub' => true],
        ['key' => 'materi-latihan', 'label' => 'Latihan Soal', 'group' => 'Akses Materi', 'isSub' => true],
        ['key' => 'penilaian-input', 'label' => 'Input Data Nilai Guru', 'group' => 'Penilaian Guru', 'isSub' => true],
        ['key' => 'penilaian-rekap', 'label' => 'Rekap Data Nilai', 'group' => 'Penilaian Guru', 'isSub' => true],
        ['key' => 'curhat-tulis', 'label' => 'Tulis Curhat Baru', 'group' => 'Ruang Curhat', 'isSub' => true],
        ['key' => 'curhat-daftar', 'label' => 'Daftar Ruang Curhat', 'group' => 'Ruang Curhat', 'isSub' => true],
        ['key' => 'kedisiplinan-kategori', 'label' => 'Kategori Pelanggaran', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-catat', 'label' => 'Catat Pelanggaran Siswa', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-harian', 'label' => 'Rekap Pelanggaran Harian', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-bulanan', 'label' => 'Rekap Pelanggaran Bulanan', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-tahunan', 'label' => 'Rekap Pelanggaran Tahunan', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-tindak-lanjut', 'label' => 'Tindak Lanjut', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'kedisiplinan-point', 'label' => 'Data Point', 'group' => 'Kedisiplinan', 'isSub' => true],
        ['key' => 'raport-sts-nilai', 'label' => 'Input Data Nilai STS', 'group' => 'Raport-STS', 'isSub' => true],
        ['key' => 'raport-sts-ketidakhadiran', 'label' => 'Input Ketidakhadiran', 'group' => 'Raport-STS', 'isSub' => true],
        ['key' => 'raport-sts-cetak', 'label' => 'Cetak Rapor STS', 'group' => 'Raport-STS', 'isSub' => true],
        ['key' => 'raport-semester-input', 'label' => 'Input Data Nilai', 'group' => 'Raport-Semester', 'isSub' => true],
        ['key' => 'raport-semester-rekap', 'label' => 'Rekap Nilai', 'group' => 'Raport-Semester', 'isSub' => true],
        ['key' => 'raport-semester-peringkat', 'label' => 'Data Peringkat Kelas', 'group' => 'Raport-Semester', 'isSub' => true],
        ['key' => 'analisis-tka-input', 'label' => 'Input Data Nilai', 'group' => 'Analisis Nilai TKA', 'isSub' => true],
        ['key' => 'analisis-tka-tka', 'label' => 'Input Nilai TKA', 'group' => 'Analisis Nilai TKA', 'isSub' => true],
        ['key' => 'analisis-tka-rekap', 'label' => 'Rekap Nilai', 'group' => 'Analisis Nilai TKA', 'isSub' => true],
        ['key' => 'analisis-tka-peringkat', 'label' => 'Peringkat Global', 'group' => 'Analisis Nilai TKA', 'isSub' => true],
    ];
}

function moduleLabelMap(): array
{
    return [
        'dashboard' => 'Dashboard',
        'daftar-akun-aktif' => 'Daftar Akun Aktif',
        'tahun-pelajaran' => 'Tahun Pelajaran',
        'walikelas' => 'Wali Kelas',
        'kelas' => 'Data Kelas',
        'siswa' => 'Data Siswa',
        'absensi-ketidakhadiran' => 'Sakit / Izin / Alpha',
        'absensi-masuk-semua' => 'Kelas Masuk Semua',
        'absensi-status-hari-ini' => 'Status Kelas Hari Ini',
        'absensi-kalender' => 'Tampilan Kalender',
        'absensi-rekap' => 'Rekap Per Siswa',
        'absensi-rekap-bulanan' => 'Rekap Bulanan',
        'absensi-rekap-tahunan' => 'Rekap Tahunan',
        'absensi-mbolos-input' => 'Input Siswa Mbolos',
        'absensi-mbolos-harian' => 'Rekap Mbolos Harian',
        'absensi-mbolos-bulanan' => 'Rekap Mbolos Bulanan',
        'absensi-mbolos-tahunan' => 'Rekap Mbolos Tahunan',
        'mapel' => 'Mata Pelajaran',
        'jadwal' => 'Jadwal Pelajaran',
        'jurnal' => 'Jurnal Mengajar',
        'modul-ajar' => 'Modul Ajar',
        'penilaian' => 'Penilaian Guru',
        'penilaian-input' => 'Input Data Nilai Guru',
        'penilaian-rekap' => 'Rekap Data Nilai',
        'materi' => 'Materi Pembelajaran',
        'materi-tugas' => 'Tugas / LKPD',
        'materi-video' => 'Video Penjelasan',
        'materi-latihan' => 'Latihan Soal',
        'curhat' => 'Ruang Curhat',
        'curhat-tulis' => 'Tulis Curhat Baru',
        'curhat-daftar' => 'Daftar Ruang Curhat',
        'kedisiplinan-kategori' => 'Kategori Pelanggaran',
        'kedisiplinan-catat' => 'Catat Pelanggaran Siswa',
        'kedisiplinan-harian' => 'Rekap Pelanggaran Harian',
        'kedisiplinan-bulanan' => 'Rekap Pelanggaran Bulanan',
        'kedisiplinan-tahunan' => 'Rekap Pelanggaran Tahunan',
        'kedisiplinan-pelanggaran' => 'Daftar Pelanggaran',
        'kedisiplinan-tindak-lanjut' => 'Tindak Lanjut',
        'kedisiplinan-point' => 'Data Point',
        'raport-sts-nilai' => 'Input Data Nilai STS',
        'raport-sts-ketidakhadiran' => 'Input Ketidakhadiran',
        'raport-sts-cetak' => 'Cetak Rapor STS',
        'raport-semester-input' => 'Input Data Nilai',
        'raport-semester-rekap' => 'Rekap Nilai',
        'raport-semester-peringkat' => 'Data Peringkat Kelas',
        'analisis-tka-input' => 'Input Data Nilai',
        'analisis-tka-tka' => 'Input Nilai TKA',
        'analisis-tka-rekap' => 'Rekap Nilai',
        'analisis-tka-peringkat' => 'Peringkat Global',
        'backup-restore' => 'Backup & Restore',
        'users-admin' => 'Administrator Sistem',
    ];
}

function normalizeLegacyMenuKeyPhp(string $key): string
{
    if ($key === 'curhat') {
        return 'curhat-tulis';
    }
    if ($key === 'penilaian') {
        return 'penilaian-input';
    }
    if ($key === 'kedisiplinan-pelanggaran') {
        return 'kedisiplinan-catat';
    }
    return $key;
}

function getDefaultMenuForUser(?array $u): string
{
    return 'dashboard';
}

function isMenuAllowed(?array $user, string $key): bool
{
    if (!$user) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    if ($key === 'dashboard') {
        return true;
    }
    if ($key === 'users-admin' || $key === 'backup-restore' || $key === 'daftar-akun-aktif') {
        return false;
    }
    $isStudentPortal = ($user['role'] ?? '') === 'siswa';
    $allowed = $user['allowedMenus'] ?? null;
    if (!is_array($allowed) || count($allowed) === 0) {
        if ($isStudentPortal) {
            return in_array($key, ['dashboard', 'raport-sts-cetak', 'analisis-tka-tka', 'curhat', 'curhat-tulis', 'curhat-daftar'], true);
        }
        return true;
    }

    if ($key === 'penilaian') {
        return in_array('penilaian', $allowed, true)
            || in_array('penilaian-input', $allowed, true)
            || in_array('penilaian-rekap', $allowed, true);
    }
    if ($key === 'penilaian-input') {
        return in_array('penilaian', $allowed, true) || in_array('penilaian-input', $allowed, true);
    }
    if ($key === 'penilaian-rekap') {
        return in_array('penilaian', $allowed, true) || in_array('penilaian-rekap', $allowed, true);
    }
    if ($key === 'curhat') {
        return in_array('curhat', $allowed, true)
            || in_array('curhat-tulis', $allowed, true)
            || in_array('curhat-daftar', $allowed, true);
    }
    if ($key === 'curhat-tulis') {
        return in_array('curhat', $allowed, true) || in_array('curhat-tulis', $allowed, true);
    }
    if ($key === 'curhat-daftar') {
        return in_array('curhat', $allowed, true) || in_array('curhat-daftar', $allowed, true);
    }
    if (in_array($key, ['kedisiplinan-catat', 'kedisiplinan-harian', 'kedisiplinan-bulanan', 'kedisiplinan-tahunan'], true)) {
        return in_array('kedisiplinan-pelanggaran', $allowed, true) || in_array($key, $allowed, true);
    }
    if ($key === 'kedisiplinan-pelanggaran') {
        return in_array('kedisiplinan-pelanggaran', $allowed, true)
            || in_array('kedisiplinan-catat', $allowed, true)
            || in_array('kedisiplinan-harian', $allowed, true)
            || in_array('kedisiplinan-bulanan', $allowed, true)
            || in_array('kedisiplinan-tahunan', $allowed, true);
    }
    return in_array($key, $allowed, true);
}

function getGradeLevelOptions(array $classes): array
{
    $levels = [];
    foreach ($classes as $c) {
        $lvl = trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya';
        $levels[$lvl] = $lvl;
    }
    $list = array_values($levels);
    $rank = static function (string $lvl): int {
        $upper = strtoupper($lvl);
        if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $upper, $m)) {
            $map = [
                'I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6,
                'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12,
            ];
            return $map[$m[1]] ?? 99;
        }
        if (preg_match('/\d+/', $upper, $m)) {
            return (int)$m[0];
        }
        return 999;
    };
    usort($list, static fn (string $a, string $b): int => $rank($a) <=> $rank($b) ?: strcmp($a, $b));
    return $list;
}

function normalizeMaterialTargetIds($rawClassIds, $rawClassId = 'ALL'): array
{
    $list = [];
    $pushToken = static function ($val) use (&$list): void {
        if (is_array($val)) {
            foreach ($val as $item) {
                $t = trim((string)$item);
                if ($t !== '') {
                    $list[] = $t;
                }
            }
            return;
        }
        $s = trim((string)$val);
        if ($s === '') {
            return;
        }
        if (str_starts_with($s, '[')) {
            $decoded = json_decode($s, true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $t = trim((string)$item);
                    if ($t !== '') {
                        $list[] = $t;
                    }
                }
                return;
            }
        }
        foreach (explode(',', $s) as $part) {
            $t = trim($part);
            if ($t !== '') {
                $list[] = $t;
            }
        }
    };
    $pushToken($rawClassIds);
    if (count($list) === 0) {
        $pushToken($rawClassId);
    }
    $unique = array_values(array_unique($list));
    if (count($unique) === 0 || in_array('ALL', $unique, true)) {
        return ['ALL'];
    }
    return $unique;
}

function calcAverage(array $values): ?float
{
    $valid = array_values(array_filter($values, static fn ($v): bool => is_int($v) || is_float($v)));
    if (count($valid) === 0) {
        return null;
    }
    return array_sum($valid) / count($valid);
}

function getMinMax(array $values): array
{
    $valid = array_values(array_filter($values, static fn ($v): bool => is_int($v) || is_float($v)));
    if (count($valid) === 0) {
        return ['min' => null, 'max' => null];
    }
    return ['min' => min($valid), 'max' => max($valid)];
}

function calculateKatrolScore(
    ?float $rawScore,
    ?float $rawMin,
    ?float $rawMax,
    int $targetMin,
    int $targetMax,
    string $scaleBase
): ?int {
    if ($rawScore === null) {
        return null;
    }
    $low = min($targetMin, $targetMax);
    $high = max($targetMin, $targetMax);

    if ($scaleBase === 'hundred') {
        $ratio = max(0.0, min(1.0, $rawScore / 100.0));
        return (int)round($low + $ratio * ($high - $low));
    }

    if ($rawMin === null || $rawMax === null) {
        return (int)round($rawScore);
    }
    if ($rawMax == $rawMin) {
        return (int)round(max($low, min($high, $rawScore)));
    }
    $ratio = ($rawScore - $rawMin) / ($rawMax - $rawMin);
    $clamped = max(0.0, min(1.0, $ratio));
    return (int)round($low + $clamped * ($high - $low));
}

function calculateFinalScore(array $grade, ?int $stsKatrol, ?int $sasKatrol): ?int
{
    $filled = [];
    foreach (($grade['tugas'] ?? []) as $val) {
        if (is_numeric($val)) $filled[] = (float)$val;
    }
    foreach (($grade['ph'] ?? []) as $val) {
        if (is_numeric($val)) $filled[] = (float)$val;
    }
    if ($stsKatrol !== null) {
        $filled[] = (float)$stsKatrol;
    }
    if ($sasKatrol !== null) {
        $filled[] = (float)$sasKatrol;
    }
    foreach (($grade['karakter'] ?? []) as $val) {
        if (is_numeric($val)) $filled[] = (float)$val;
    }
    if (count($filled) === 0) {
        return null;
    }
    return (int)round(array_sum($filled) / count($filled));
}

function formatIndoDate(string $dateStr): string
{
    if ($dateStr === '') {
        return '—';
    }
    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];
    $parts = explode('-', $dateStr);
    if (count($parts) !== 3) {
        return $dateStr;
    }
    $y = (int)$parts[0];
    $m = (int)$parts[1];
    $d = (int)$parts[2];
    if ($y <= 0 || $m < 1 || $m > 12 || $d <= 0) {
        return $dateStr;
    }
    return "{$d} {$months[$m]} {$y}";
}

function getAcademicYearFromDate(string $dateStr): string
{
    $parts = explode('-', $dateStr);
    $y = (int)($parts[0] ?? date('Y'));
    $m = (int)($parts[1] ?? date('n'));
    return $m >= 7 ? "{$y}/" . ($y + 1) : ($y - 1) . "/{$y}";
}

function getSemesterDateRange(string $academicYear, string $semester): array
{
    $parts = explode('/', $academicYear);
    $startYear = (int)($parts[0] ?? date('Y'));
    $endYear = (int)($parts[1] ?? ($startYear + 1));
    if ($semester === 'Semester 1 (Ganjil)') {
        return ['start' => "{$startYear}-07-01", 'end' => "{$startYear}-12-31"];
    }
    return ['start' => "{$endYear}-01-01", 'end' => "{$endYear}-06-30"];
}

function fetchHttpGet(string $url, int $timeoutSec = 7): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => $timeoutSec,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT => 'SistemKelasSekolahDigital-PHP8/1.0',
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (is_string($body) && $code >= 200 && $code < 300) {
                return $body;
            }
        }
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout' => $timeoutSec,
            'header' => "User-Agent: SistemKelasSekolahDigital-PHP8/1.0\r\n",
        ],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : null;
}

function fetchIndonesianHolidays(int $year, bool $forceRefresh = false): array
{
    $cacheKey = 'holiday_cache_' . $year;
    if (!$forceRefresh && isset($_SESSION[$cacheKey])) {
        $cached = $_SESSION[$cacheKey];
        if (is_array($cached) && ($cached['expiresAt'] ?? 0) > time()) {
            return $cached['payload'];
        }
    }

    $holidayMap = [];
    $sources = [];

    // 1. Google Calendar Official ID Holidays ICS
    $icsUrl = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';
    $icsText = fetchHttpGet($icsUrl, 7);
    if ($icsText !== null && $icsText !== '') {
        $unfolded = preg_replace('/\r?\n[ \t]/', '', $icsText) ?? $icsText;
        $lines = preg_split('/\r?\n/', $unfolded) ?: [];
        $inEvent = false;
        $dtStart = '';
        $summary = '';
        $description = '';
        $countIcs = 0;

        $flush = static function () use (&$dtStart, &$summary, &$description, $year, &$holidayMap, &$countIcs): void {
            if ($dtStart === '' || $summary === '') return;
            if (!preg_match('/^(\d{4})(\d{2})(\d{2})/', $dtStart, $m)) return;
            if ((int)$m[1] !== $year) return;
            $descLower = mb_strtolower($description);
            if (!str_contains($descLower, 'hari libur nasional') && !str_contains($descLower, 'cuti bersama')) {
                return;
            }
            $iso = "{$m[1]}-{$m[2]}-{$m[3]}";
            $cleanName = trim($summary);
            $cat = (str_contains(mb_strtolower($cleanName), 'cuti bersama') || str_contains($descLower, 'cuti bersama'))
                ? 'Cuti Bersama'
                : 'Libur Nasional';
            if (isset($holidayMap[$iso])) {
                if (!str_contains($holidayMap[$iso]['name'], $cleanName)) {
                    $holidayMap[$iso]['name'] .= ' / ' . $cleanName;
                }
                if ($cat === 'Libur Nasional') {
                    $holidayMap[$iso]['category'] = 'Libur Nasional';
                }
            } else {
                $holidayMap[$iso] = [
                    'date' => $iso,
                    'name' => $cleanName,
                    'category' => $cat,
                    'source' => 'Google Calendar Libur Nasional ID',
                ];
            }
            $countIcs++;
        };

        $unescape = static fn (string $raw): string => trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $raw));

        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $inEvent = true;
                $dtStart = '';
                $summary = '';
                $description = '';
                continue;
            }
            if ($line === 'END:VEVENT') {
                if ($inEvent) $flush();
                $inEvent = false;
                continue;
            }
            if (!$inEvent) continue;
            if (str_starts_with($line, 'DTSTART')) {
                $pos = strpos($line, ':');
                if ($pos !== false) $dtStart = trim(substr($line, $pos + 1));
            } elseif (str_starts_with($line, 'SUMMARY')) {
                $pos = strpos($line, ':');
                if ($pos !== false) $summary = $unescape(substr($line, $pos + 1));
            } elseif (str_starts_with($line, 'DESCRIPTION')) {
                $pos = strpos($line, ':');
                if ($pos !== false) $description = $unescape(substr($line, $pos + 1));
            }
        }
        if ($countIcs > 0) {
            $sources[] = 'Kalender Libur Nasional Indonesia';
        }
    }

    // 2. Fallback / Supplement: Nager.Date Public Holidays ID
    $nagerRaw = fetchHttpGet("https://date.nager.at/api/v3/PublicHolidays/{$year}/ID", 6);
    if ($nagerRaw !== null) {
        $nagerData = json_decode($nagerRaw, true);
        if (is_array($nagerData)) {
            foreach ($nagerData as $item) {
                $d = (string)($item['date'] ?? '');
                if ($d === '' || !str_starts_with($d, "{$year}-")) continue;
                if (!isset($holidayMap[$d])) {
                    $label = trim((string)($item['localName'] ?? $item['name'] ?? 'Hari Libur Nasional'));
                    $holidayMap[$d] = [
                        'date' => $d,
                        'name' => $label,
                        'category' => str_contains(mb_strtolower($label), 'cuti bersama') ? 'Cuti Bersama' : 'Libur Nasional',
                        'source' => 'Nager.Date Public Holidays ID',
                    ];
                }
            }
            if (count($sources) === 0 && count($nagerData) > 0) {
                $sources[] = 'Nager.Date ID';
            }
        }
    }

    if (count($holidayMap) === 0 && count($sources) === 0) {
        throw new RuntimeException('Tidak dapat terhubung ke layanan kalender tanggal merah online.');
    }

    ksort($holidayMap);
    $payload = [
        'year' => $year,
        'source' => implode(' + ', $sources) ?: 'Kalender Pendidikan & Libur Nasional',
        'fetchedAt' => date(DATE_ATOM),
        'holidays' => array_values($holidayMap),
    ];

    $_SESSION[$cacheKey] = [
        'expiresAt' => time() + 6 * 3600,
        'payload' => $payload,
    ];

    return $payload;
}

function mapWeatherCodeToIndo(int $code, bool $isDay): string
{
    if ($code === 0) return $isDay ? 'Cerah' : 'Cerah Malam';
    if ($code === 1 || $code === 2) return 'Cerah Berawan';
    if ($code === 3) return 'Berawan';
    if ($code === 45 || $code === 48) return 'Berkabut';
    if ($code >= 51 && $code <= 57) return 'Gerimis';
    if ($code === 61 || $code === 80) return 'Hujan Ringan';
    if ($code === 63 || $code === 81) return 'Hujan Sedang';
    if ($code === 65 || $code === 82 || $code === 66 || $code === 67) return 'Hujan Lebat';
    if ($code >= 71 && $code <= 77) return 'Hujan Es / Salju';
    if ($code >= 95 && $code <= 99) return 'Badai Petir';
    return 'Berawan';
}

function fetchWeatherData(?float $rawLat, ?float $rawLon, string $requestedCity = 'Tulungagung'): array
{
    $defaultCity = trim($requestedCity) !== '' ? trim($requestedCity) : 'Tulungagung';
    $hasCoords = $rawLat !== null && $rawLon !== null
        && is_finite($rawLat) && is_finite($rawLon)
        && abs($rawLat) <= 90 && abs($rawLon) <= 180;

    $cacheKey = $hasCoords
        ? 'weather_cache_coords_' . number_format($rawLat, 2, '.', '') . '_' . number_format($rawLon, 2, '.', '')
        : 'weather_cache_city_' . strtolower($defaultCity);

    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION[$cacheKey])) {
        $cached = $_SESSION[$cacheKey];
        if (is_array($cached) && ($cached['expiresAt'] ?? 0) > time()) {
            return $cached['payload'];
        }
    }

    $lat = $hasCoords ? (float)$rawLat : -8.0657;
    $lon = $hasCoords ? (float)$rawLon : 111.9025;
    $locationName = $defaultCity;
    $region = '';

    if (!$hasCoords) {
        $geoUrl = 'https://geocoding-api.open-meteo.com/v1/search?name=' . urlencode($defaultCity) . '&count=1&language=id';
        $geoRaw = fetchHttpGet($geoUrl, 6);
        if ($geoRaw !== null) {
            $geoData = json_decode($geoRaw, true);
            $first = is_array($geoData['results'] ?? null) ? ($geoData['results'][0] ?? null) : null;
            if (is_array($first) && isset($first['latitude'], $first['longitude'])) {
                $lat = (float)$first['latitude'];
                $lon = (float)$first['longitude'];
                $locationName = trim((string)($first['name'] ?? '')) ?: $defaultCity;
                $region = trim((string)($first['admin1'] ?? $first['country'] ?? ''));
            }
        }
    } else {
        $revUrl = 'https://nominatim.openstreetmap.org/reverse?format=json&lat=' . urlencode((string)$lat) . '&lon=' . urlencode((string)$lon) . '&zoom=10&accept-language=id';
        $revRaw = fetchHttpGet($revUrl, 5);
        if ($revRaw !== null) {
            $revData = json_decode($revRaw, true);
            $addr = is_array($revData['address'] ?? null) ? $revData['address'] : [];
            $locationName = trim((string)(
                $addr['city']
                ?? $addr['town']
                ?? $addr['municipality']
                ?? $addr['county']
                ?? $addr['regency']
                ?? $defaultCity
            )) ?: $defaultCity;
            $region = trim((string)($addr['state'] ?? ''));
        } else {
            $locationName = 'Lokasi Saat Ini';
        }
    }

    $forecastUrl = 'https://api.open-meteo.com/v1/forecast?latitude=' . urlencode((string)$lat)
        . '&longitude=' . urlencode((string)$lon)
        . '&current=temperature_2m,relative_humidity_2m,weather_code,is_day,wind_speed_10m&timezone=auto';
    $forecastRaw = fetchHttpGet($forecastUrl, 7);
    if ($forecastRaw === null) {
        throw new RuntimeException('Layanan cuaca tidak merespons saat ini.');
    }
    $forecastData = json_decode($forecastRaw, true);
    if (!is_array($forecastData) || !is_array($forecastData['current'] ?? null)) {
        throw new RuntimeException('Format data cuaca tidak valid.');
    }

    $cur = $forecastData['current'];
    $weatherCode = (int)($cur['weather_code'] ?? 0);
    $isDay = ((int)($cur['is_day'] ?? 1)) === 1;

    $payload = [
        'locationName' => $locationName,
        'region' => $region,
        'temperature' => (int)round((float)($cur['temperature_2m'] ?? 28)),
        'humidity' => (int)round((float)($cur['relative_humidity_2m'] ?? 70)),
        'windSpeed' => (int)round((float)($cur['wind_speed_10m'] ?? 5)),
        'weatherCode' => $weatherCode,
        'conditionLabel' => mapWeatherCodeToIndo($weatherCode, $isDay),
        'isDay' => $isDay,
        'timezone' => trim((string)($forecastData['timezone'] ?? '')) ?: 'Asia/Jakarta',
        'updatedAt' => date(DATE_ATOM),
        'source' => 'Open-Meteo',
    ];

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION[$cacheKey] = [
            'expiresAt' => time() + 600,
            'payload' => $payload,
        ];
    }

    return $payload;
}

define('SKSD_PRESENCE_TTL_SEC', 45);

function resolveInitialPresenceMenuLabel(array $user): string
{
    $defMenu = getDefaultMenuForUser($user);
    $labels = moduleLabelMap();
    if (str_starts_with($defMenu, 'absensi-')) {
        return 'Absensi / ' . ($labels[$defMenu] ?? 'Absensi');
    }
    if (str_starts_with($defMenu, 'penilaian-')) {
        return 'Penilaian Guru / ' . ($labels[$defMenu] ?? 'Penilaian Guru');
    }
    if (str_starts_with($defMenu, 'curhat-')) {
        return 'Ruang Curhat / ' . ($labels[$defMenu] ?? 'Ruang Curhat');
    }
    if (str_starts_with($defMenu, 'kedisiplinan-')) {
        return 'Kedisiplinan / ' . ($labels[$defMenu] ?? 'Kedisiplinan');
    }
    if (str_starts_with($defMenu, 'raport-sts-')) {
        return 'Raport-STS / ' . ($labels[$defMenu] ?? 'Raport-STS');
    }
    if (str_starts_with($defMenu, 'raport-semester-')) {
        return 'Raport-Semester / ' . ($labels[$defMenu] ?? 'Raport-Semester');
    }
    if (str_starts_with($defMenu, 'analisis-tka-')) {
        return 'Analisis Nilai TKA / ' . ($labels[$defMenu] ?? 'Analisis Nilai TKA');
    }
    return $labels[$defMenu] ?? 'Dashboard';
}

function normalizeClientIpAddress(string $raw): string
{
    $val = trim($raw);
    if ($val === '') {
        return '';
    }
    if (str_contains($val, ',')) {
        $parts = explode(',', $val);
        $val = trim((string)($parts[0] ?? ''));
    }
    if (str_starts_with($val, '::ffff:')) {
        $val = substr($val, 7);
    }
    if ($val === '::1') {
        $val = '127.0.0.1';
    }
    if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $val, $m)) {
        $val = $m[1];
    }
    return substr($val, 0, 64);
}

function getClientIpAddress(): string
{
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'REMOTE_ADDR',
    ];
    foreach ($headers as $key) {
        $raw = (string)($_SERVER[$key] ?? '');
        if (trim($raw) === '') {
            continue;
        }
        $candidates = array_map('trim', explode(',', $raw));
        foreach ($candidates as $cand) {
            $norm = normalizeClientIpAddress($cand);
            if ($norm !== '' && filter_var($norm, FILTER_VALIDATE_IP) !== false) {
                return $norm;
            }
        }
        $fallback = normalizeClientIpAddress($raw);
        if ($fallback !== '') {
            return $fallback;
        }
    }
    return '';
}

function resolvePresenceSessionId(string $rawSid, array $user): string
{
    $sid = trim($rawSid);
    if (preg_match('/^[A-Za-z0-9._-]{8,64}$/', $sid)) {
        return $sid;
    }
    $seed = (string)($user['id'] ?? $user['username'] ?? $user['name'] ?? 'user') . '|' . session_id() . '|' . getClientIpAddress();
    return 'php-' . substr(hash('sha256', $seed), 0, 28);
}

function presenceJsonFilePath(): string
{
    $dir = Database::getJsonDataDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir) && is_writable($dir)) {
        return rtrim($dir, '/\\') . '/online_presence.json';
    }
    return rtrim((string)sys_get_temp_dir(), '/\\') . '/sksd_online_presence.json';
}

function presenceMutateJsonFile(callable $mutator): array
{
    $path = presenceJsonFilePath();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fp = @fopen($path, 'c+');
    if ($fp === false) {
        return [];
    }
    try {
        @flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $decoded = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        $entries = is_array($decoded) ? $decoded : [];

        $now = time();
        $fresh = [];
        foreach ($entries as $sid => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $lastSeen = (int)($entry['lastSeen'] ?? 0);
            if ($now - $lastSeen <= SKSD_PRESENCE_TTL_SEC) {
                $fresh[(string)$sid] = $entry;
            }
        }

        $result = $mutator($fresh, $now);
        if (is_array($result)) {
            $fresh = $result;
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string)json_encode($fresh, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        return $fresh;
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

function ensureMysqlPresenceTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `online_presence` (
            `session_id` varchar(64) NOT NULL,
            `portal` varchar(16) NOT NULL,
            `user_id` varchar(64) NOT NULL,
            `username` varchar(64) DEFAULT \'\',
            `name` varchar(160) NOT NULL,
            `role` varchar(32) NOT NULL,
            `class_name` varchar(120) DEFAULT \'\',
            `active_menu_label` varchar(120) DEFAULT \'\',
            `ip_address` varchar(64) DEFAULT \'\',
            `logged_in_at` int(11) DEFAULT NULL,
            `last_seen` int(11) NOT NULL,
            PRIMARY KEY (`session_id`),
            KEY `idx_last_seen` (`last_seen`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    try {
        $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `username` varchar(64) DEFAULT \'\' AFTER `user_id`');
    } catch (Throwable $e) {
        // column already exists
    }
    try {
        $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `ip_address` varchar(64) DEFAULT \'\' AFTER `active_menu_label`');
    } catch (Throwable $e) {
        // column already exists
    }
    try {
        $pdo->exec('ALTER TABLE `online_presence` ADD COLUMN `logged_in_at` int(11) DEFAULT NULL AFTER `ip_address`');
    } catch (Throwable $e) {
        // column already exists
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `presence_daily_history` (
            `id` varchar(191) NOT NULL,
            `history_date` varchar(16) NOT NULL,
            `account_key` varchar(180) NOT NULL,
            `portal` varchar(16) NOT NULL,
            `user_id` varchar(64) DEFAULT \'\',
            `username` varchar(64) DEFAULT \'\',
            `name` varchar(160) NOT NULL,
            `role` varchar(32) NOT NULL,
            `class_name` varchar(120) DEFAULT \'\',
            `last_menu_label` varchar(120) DEFAULT \'\',
            `first_login_at` int(11) NOT NULL,
            `last_seen_at` int(11) NOT NULL,
            `last_accounted_at` int(11) NOT NULL,
            `active_seconds` int(11) NOT NULL DEFAULT 0,
            `login_count` int(11) NOT NULL DEFAULT 1,
            `last_session_id` varchar(64) DEFAULT \'\',
            PRIMARY KEY (`id`),
            KEY `idx_history_date` (`history_date`),
            KEY `idx_last_seen_at` (`last_seen_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensureMysqlTruanciesTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `truancies` (
            `id` varchar(64) NOT NULL,
            `date` varchar(32) NOT NULL,
            `class_id` varchar(64) NOT NULL,
            `student_id` varchar(64) NOT NULL,
            `hour_slot` varchar(64) NOT NULL,
            `subject` varchar(128) DEFAULT NULL,
            `note` text DEFAULT NULL,
            `recorded_by` varchar(128) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function presenceJakartaDate(?int $ts = null): string
{
    $timestamp = $ts ?? time();
    try {
        $dt = new DateTimeImmutable('@' . $timestamp);
        return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m-d');
    } catch (Throwable $e) {
        return date('Y-m-d', $timestamp);
    }
}

function presenceDailyAccountKey(string $portal, string $userId, string $username, string $name, string $role, string $className): string
{
    $p = $portal === 'student' ? 'student' : 'staff';
    $acc = strtolower(trim($userId !== '' ? $userId : ($username !== '' ? $username : $name)));
    return $p . '::' . $acc . '::' . strtolower(trim($name)) . '::' . strtolower(trim($role)) . '::' . strtolower(trim($className));
}

function presenceHistoryJsonFilePath(): string
{
    $dir = Database::getJsonDataDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir) && is_writable($dir)) {
        return rtrim($dir, '/\\') . '/presence_history.json';
    }
    return rtrim((string)sys_get_temp_dir(), '/\\') . '/sksd_presence_history.json';
}

function presenceNormalizeUnixSec(array $entry, string $secKey, string $msKey, int $fallback): int
{
    if (isset($entry[$secKey]) && is_numeric($entry[$secKey]) && (int)$entry[$secKey] > 0) {
        $v = (int)$entry[$secKey];
        return $v > 100000000000 ? (int)floor($v / 1000) : $v;
    }
    if (isset($entry[$msKey]) && is_numeric($entry[$msKey]) && (int)$entry[$msKey] > 0) {
        $v = (int)$entry[$msKey];
        return $v > 100000000000 ? (int)floor($v / 1000) : $v;
    }
    return $fallback;
}

function presenceMutateHistoryFile(callable $mutator): array
{
    $path = presenceHistoryJsonFilePath();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fp = @fopen($path, 'c+');
    if ($fp === false) {
        return [];
    }
    try {
        @flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $decoded = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
        $entries = is_array($decoded) ? $decoded : [];

        $now = time();
        $cutoffDate = presenceJakartaDate($now - (60 * 86400));
        $pruned = [];
        foreach ($entries as $k => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $d = trim((string)($entry['date'] ?? ''));
            if ($d === '' || $d < $cutoffDate) {
                continue;
            }
            $portal = (string)($entry['portal'] ?? 'staff') === 'student' ? 'student' : 'staff';
            $accKey = trim((string)($entry['accountKey'] ?? ''));
            if ($accKey === '') {
                $accKey = presenceDailyAccountKey(
                    $portal,
                    (string)($entry['userId'] ?? ''),
                    (string)($entry['username'] ?? ''),
                    (string)($entry['name'] ?? ''),
                    (string)($entry['role'] ?? 'guru'),
                    (string)($entry['className'] ?? '')
                );
            }
            $recId = trim((string)($entry['id'] ?? ''));
            if ($recId === '') {
                $recId = sha1($d . '|' . $accKey);
            }
            $firstSec = presenceNormalizeUnixSec($entry, 'firstLoginAt', 'firstLoginAtMs', $now);
            $lastSec = presenceNormalizeUnixSec($entry, 'lastSeenAt', 'lastSeenAtMs', $firstSec);
            $lastAccSec = presenceNormalizeUnixSec($entry, 'lastAccountedAt', 'lastAccountedAtMs', $lastSec);
            $entry['id'] = $recId;
            $entry['date'] = $d;
            $entry['accountKey'] = $accKey;
            $entry['portal'] = $portal;
            $entry['firstLoginAt'] = $firstSec;
            $entry['firstLoginAtMs'] = isset($entry['firstLoginAtMs']) && is_numeric($entry['firstLoginAtMs']) && (int)$entry['firstLoginAtMs'] > 100000000000
                ? (int)$entry['firstLoginAtMs']
                : ($firstSec * 1000);
            $entry['lastSeenAt'] = $lastSec;
            $entry['lastSeenAtMs'] = isset($entry['lastSeenAtMs']) && is_numeric($entry['lastSeenAtMs']) && (int)$entry['lastSeenAtMs'] > 100000000000
                ? (int)$entry['lastSeenAtMs']
                : ($lastSec * 1000);
            $entry['lastAccountedAt'] = $lastAccSec;
            $entry['lastAccountedAtMs'] = isset($entry['lastAccountedAtMs']) && is_numeric($entry['lastAccountedAtMs']) && (int)$entry['lastAccountedAtMs'] > 100000000000
                ? (int)$entry['lastAccountedAtMs']
                : ($lastAccSec * 1000);
            $entry['activeSeconds'] = max(0, (int)($entry['activeSeconds'] ?? 0));
            $entry['loginCount'] = max(1, (int)($entry['loginCount'] ?? 1));
            $pruned[$recId] = $entry;
        }

        $result = $mutator($pruned, $now);
        if (is_array($result)) {
            $pruned = $result;
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string)json_encode(array_values($pruned), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        return $pruned;
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

function presenceRecordDailyActivity(
    string $sid,
    string $portal,
    string $userId,
    string $username,
    string $name,
    string $role,
    string $clsName,
    string $menuLabel,
    int $now,
    bool $isLeave = false
): void {
    $dateStr = presenceJakartaDate($now);
    $accKey = presenceDailyAccountKey($portal, $userId, $username, $name, $role, $clsName);
    $recId = sha1($dateStr . '|' . $accKey);
    $maxGapSec = 65;
    $savedMysql = false;

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            $runHistory = static function () use ($pdo, $recId, $dateStr, $accKey, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $sid, $now, $isLeave, $maxGapSec): void {
                $sel = $pdo->prepare('SELECT * FROM `presence_daily_history` WHERE `id` = ? LIMIT 1');
                $sel->execute([$recId]);
                $prev = $sel->fetch(PDO::FETCH_ASSOC);
                if ($prev) {
                    $lastAcc = (int)($prev['last_accounted_at'] ?? 0);
                    $lastSeen = (int)($prev['last_seen_at'] ?? 0);
                    $activeSec = max(0, (int)($prev['active_seconds'] ?? 0));
                    $loginCount = max(1, (int)($prev['login_count'] ?? 1));
                    $prevSid = (string)($prev['last_session_id'] ?? '');
                    $delta = ($lastAcc > 0 && $now > $lastAcc) ? ($now - $lastAcc) : 0;
                    if ($delta > 0 && $delta <= $maxGapSec) {
                        $activeSec += $delta;
                    }
                    if (!$isLeave && (($lastSeen > 0 && ($now - $lastSeen) > $maxGapSec) || ($prevSid !== '' && $prevSid !== $sid && ($now - $lastSeen) > 35))) {
                        $loginCount += 1;
                    }
                    $finalMenu = $menuLabel !== '' ? $menuLabel : (string)($prev['last_menu_label'] ?? '');
                    $finalSid = $sid !== '' ? $sid : $prevSid;
                    $upd = $pdo->prepare(
                        'UPDATE `presence_daily_history`
                         SET `username` = ?, `name` = ?, `role` = ?, `class_name` = ?, `last_menu_label` = ?, `last_seen_at` = ?, `last_accounted_at` = ?, `active_seconds` = ?, `login_count` = ?, `last_session_id` = ?
                         WHERE `id` = ?'
                    );
                    $upd->execute([$username, $name, $role, $clsName, $finalMenu, max($now, $lastSeen), max($now, $lastAcc), $activeSec, $loginCount, $finalSid, $recId]);
                } elseif (!$isLeave) {
                    $ins = $pdo->prepare(
                        'INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([$recId, $dateStr, $accKey, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $now, $now, $now, 0, 1, $sid]);
                }
            };
            try {
                $runHistory();
                $savedMysql = true;
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                $code = (string)$e->getCode();
                if (str_contains($msg, 'presence_daily_history') || str_contains($code, '42S02') || str_contains($code, '42S22')) {
                    ensureMysqlPresenceTable($pdo);
                    $runHistory();
                    $savedMysql = true;
                }
            }
        } catch (Throwable $e) {
            $savedMysql = false;
        }
    }

    if (!$savedMysql) {
        presenceMutateHistoryFile(static function (array $entries, int $ts) use ($recId, $dateStr, $accKey, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $sid, $now, $isLeave, $maxGapSec): array {
            $prev = isset($entries[$recId]) && is_array($entries[$recId]) ? $entries[$recId] : null;
            if ($prev) {
                $lastAcc = (int)($prev['lastAccountedAt'] ?? 0);
                $lastSeen = (int)($prev['lastSeenAt'] ?? 0);
                $activeSec = max(0, (int)($prev['activeSeconds'] ?? 0));
                $loginCount = max(1, (int)($prev['loginCount'] ?? 1));
                $prevSid = (string)($prev['lastSessionId'] ?? '');
                $delta = ($lastAcc > 0 && $now > $lastAcc) ? ($now - $lastAcc) : 0;
                if ($delta > 0 && $delta <= $maxGapSec) {
                    $activeSec += $delta;
                }
                if (!$isLeave && (($lastSeen > 0 && ($now - $lastSeen) > $maxGapSec) || ($prevSid !== '' && $prevSid !== $sid && ($now - $lastSeen) > 35))) {
                    $loginCount += 1;
                }
                $entries[$recId] = [
                    'id' => $recId,
                    'date' => $dateStr,
                    'accountKey' => $accKey,
                    'portal' => $portal,
                    'userId' => $userId,
                    'username' => $username,
                    'name' => $name,
                    'role' => $role,
                    'className' => $clsName,
                    'lastMenuLabel' => $menuLabel !== '' ? $menuLabel : (string)($prev['lastMenuLabel'] ?? ''),
                    'firstLoginAt' => (int)($prev['firstLoginAt'] ?? $now),
                    'firstLoginAtMs' => ((int)($prev['firstLoginAt'] ?? $now)) * 1000,
                    'lastSeenAt' => max($now, $lastSeen),
                    'lastSeenAtMs' => max($now, $lastSeen) * 1000,
                    'lastAccountedAt' => max($now, $lastAcc),
                    'lastAccountedAtMs' => max($now, $lastAcc) * 1000,
                    'activeSeconds' => $activeSec,
                    'loginCount' => $loginCount,
                    'lastSessionId' => $sid !== '' ? $sid : $prevSid,
                ];
            } elseif (!$isLeave) {
                $entries[$recId] = [
                    'id' => $recId,
                    'date' => $dateStr,
                    'accountKey' => $accKey,
                    'portal' => $portal,
                    'userId' => $userId,
                    'username' => $username,
                    'name' => $name,
                    'role' => $role,
                    'className' => $clsName,
                    'lastMenuLabel' => $menuLabel,
                    'firstLoginAt' => $now,
                    'firstLoginAtMs' => $now * 1000,
                    'lastSeenAt' => $now,
                    'lastSeenAtMs' => $now * 1000,
                    'lastAccountedAt' => $now,
                    'lastAccountedAtMs' => $now * 1000,
                    'activeSeconds' => 0,
                    'loginCount' => 1,
                    'lastSessionId' => $sid,
                ];
            }
            return $entries;
        });
    }
}

function presenceHeartbeat(string $sessionId, array $user, string $className = '', string $activeMenuLabel = ''): void
{
    $sid = resolvePresenceSessionId($sessionId, $user);
    $roleRaw = trim((string)($user['role'] ?? 'guru'));
    $role = in_array($roleRaw, ['admin', 'guru', 'sekretaris', 'siswa'], true) ? $roleRaw : 'guru';
    $portal = $role === 'siswa' ? 'student' : 'staff';
    $userId = substr(trim((string)($user['id'] ?? $user['name'] ?? 'user')), 0, 64);
    $username = substr(trim((string)($user['username'] ?? '')), 0, 64);
    $name = substr(trim((string)($user['name'] ?? ($role === 'siswa' ? 'Peserta Didik' : 'Pengajar'))), 0, 140);
    if ($name === '') {
        $name = $role === 'siswa' ? 'Peserta Didik' : 'Pengajar';
    }
    $clsName = substr(trim($className), 0, 100);
    $menuLabel = substr(trim($activeMenuLabel), 0, 100);
    $ipAddress = getClientIpAddress();
    $now = time();

    $savedToMysql = false;
    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            $runUpsert = static function () use ($pdo, $sid, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $ipAddress, $now): void {
                $cutoff = $now - SKSD_PRESENCE_TTL_SEC;
                $del = $pdo->prepare('DELETE FROM `online_presence` WHERE `last_seen` < ?');
                $del->execute([$cutoff]);

                $prevStmt = $pdo->prepare('SELECT `user_id`, `ip_address`, `logged_in_at` FROM `online_presence` WHERE `session_id` = ? LIMIT 1');
                $prevStmt->execute([$sid]);
                $prevRow = $prevStmt->fetch(PDO::FETCH_ASSOC);
                $sameIp = !$prevRow || $ipAddress === '' || (string)($prevRow['ip_address'] ?? '') === '' || (string)($prevRow['ip_address'] ?? '') === $ipAddress;
                $loggedInAt = ($prevRow && (string)($prevRow['user_id'] ?? '') === $userId && $sameIp && !empty($prevRow['logged_in_at']))
                    ? (int)$prevRow['logged_in_at']
                    : $now;

                $stmt = $pdo->prepare(
                    'REPLACE INTO `online_presence` (`session_id`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `active_menu_label`, `ip_address`, `logged_in_at`, `last_seen`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$sid, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $ipAddress, $loggedInAt, $now]);
            };
            try {
                $runUpsert();
                $savedToMysql = true;
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                $code = (string)$e->getCode();
                if (
                    str_contains($msg, 'online_presence')
                    || str_contains($msg, 'Unknown column')
                    || str_contains($code, '42S02')
                    || str_contains($code, '42S22')
                ) {
                    ensureMysqlPresenceTable($pdo);
                    $runUpsert();
                    $savedToMysql = true;
                }
            }
        } catch (Throwable $e) {
            $savedToMysql = false;
        }
    }

    if (!$savedToMysql) {
        presenceMutateJsonFile(static function (array $entries, int $ts) use ($sid, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $ipAddress): array {
            $prev = isset($entries[$sid]) && is_array($entries[$sid]) ? $entries[$sid] : null;
            $sameIp = !$prev || $ipAddress === '' || (string)($prev['ipAddress'] ?? '') === '' || (string)($prev['ipAddress'] ?? '') === $ipAddress;
            $loggedInAt = ($prev && (string)($prev['userId'] ?? '') === $userId && $sameIp && !empty($prev['loggedInAt']))
                ? (int)$prev['loggedInAt']
                : $ts;
            $entries[$sid] = [
                'sessionId' => $sid,
                'portal' => $portal,
                'userId' => $userId,
                'username' => $username,
                'name' => $name,
                'role' => $role,
                'className' => $clsName,
                'activeMenuLabel' => $menuLabel,
                'ipAddress' => $ipAddress,
                'loggedInAt' => $loggedInAt,
                'lastSeen' => $ts,
            ];
            return $entries;
        });
    }

    presenceRecordDailyActivity($sid, $portal, $userId, $username, $name, $role, $clsName, $menuLabel, $now, false);
}

function presenceRemoveSession(string $sessionId): void
{
    $sid = trim($sessionId);
    if (!preg_match('/^[A-Za-z0-9._-]{8,64}$/', $sid)) {
        return;
    }

    $now = time();
    $sessionInfo = null;

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            $sel = $pdo->prepare('SELECT `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `active_menu_label` FROM `online_presence` WHERE `session_id` = ? LIMIT 1');
            $sel->execute([$sid]);
            $row = $sel->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $sessionInfo = [
                    'portal' => (string)($row['portal'] ?? 'staff'),
                    'userId' => (string)($row['user_id'] ?? ''),
                    'username' => (string)($row['username'] ?? ''),
                    'name' => (string)($row['name'] ?? ''),
                    'role' => (string)($row['role'] ?? 'guru'),
                    'className' => (string)($row['class_name'] ?? ''),
                    'activeMenuLabel' => (string)($row['active_menu_label'] ?? ''),
                ];
            }
            $stmt = $pdo->prepare('DELETE FROM `online_presence` WHERE `session_id` = ?');
            $stmt->execute([$sid]);
        } catch (Throwable $e) {
            // ignore missing table on leave
        }
    }

    presenceMutateJsonFile(static function (array $entries) use ($sid, &$sessionInfo): array {
        if ($sessionInfo === null && isset($entries[$sid]) && is_array($entries[$sid])) {
            $entry = $entries[$sid];
            $sessionInfo = [
                'portal' => (string)($entry['portal'] ?? 'staff'),
                'userId' => (string)($entry['userId'] ?? ''),
                'username' => (string)($entry['username'] ?? ''),
                'name' => (string)($entry['name'] ?? ''),
                'role' => (string)($entry['role'] ?? 'guru'),
                'className' => (string)($entry['className'] ?? ''),
                'activeMenuLabel' => (string)($entry['activeMenuLabel'] ?? ''),
            ];
        }
        unset($entries[$sid]);
        return $entries;
    });

    if ($sessionInfo !== null && $sessionInfo['name'] !== '') {
        presenceRecordDailyActivity(
            $sid,
            $sessionInfo['portal'],
            $sessionInfo['userId'],
            $sessionInfo['username'],
            $sessionInfo['name'],
            $sessionInfo['role'],
            $sessionInfo['className'],
            $sessionInfo['activeMenuLabel'],
            $now,
            true
        );
    }
}

function presenceGetSummary(): array
{
    $now = time();
    $cutoff = $now - SKSD_PRESENCE_TTL_SEC;
    $rawRows = [];

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            $runRead = static function () use ($pdo, $cutoff): array {
                $del = $pdo->prepare('DELETE FROM `online_presence` WHERE `last_seen` < ?');
                $del->execute([$cutoff]);
                $stmt = $pdo->prepare(
                    'SELECT `session_id`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `active_menu_label`, `ip_address`, `logged_in_at`, `last_seen`
                     FROM `online_presence` WHERE `last_seen` >= ? ORDER BY `last_seen` DESC'
                );
                $stmt->execute([$cutoff]);
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            };
            $readRows = [];
            try {
                $readRows = $runRead();
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                $code = (string)$e->getCode();
                if (
                    str_contains($msg, 'online_presence')
                    || str_contains($msg, 'Unknown column')
                    || str_contains($code, '42S02')
                    || str_contains($code, '42S22')
                ) {
                    ensureMysqlPresenceTable($pdo);
                    $readRows = $runRead();
                }
            }
            foreach ($readRows as $r) {
                $lastSeenTs = (int)($r['last_seen'] ?? $now);
                $loggedInTs = (int)($r['logged_in_at'] ?? 0);
                $rawRows[] = [
                    'portal' => (string)($r['portal'] ?? 'staff'),
                    'userId' => (string)($r['user_id'] ?? ''),
                    'username' => (string)($r['username'] ?? ''),
                    'name' => (string)($r['name'] ?? ''),
                    'role' => (string)($r['role'] ?? 'guru'),
                    'className' => (string)($r['class_name'] ?? ''),
                    'activeMenuLabel' => (string)($r['active_menu_label'] ?? ''),
                    'ipAddress' => normalizeClientIpAddress((string)($r['ip_address'] ?? '')),
                    'loggedInAt' => $loggedInTs > 0 ? $loggedInTs : $lastSeenTs,
                    'lastSeen' => $lastSeenTs,
                ];
            }
        } catch (Throwable $e) {
            $rawRows = [];
        }
    }

    // Gabungkan pula berkas fallback JSON agar pengguna tetap terbaca meski salah satu permintaan memakai jalur fallback
    $jsonRows = presenceMutateJsonFile(static fn (array $entries): array => $entries);
    foreach ($jsonRows as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $lastSeenTs = (int)($entry['lastSeen'] ?? $now);
        $loggedInTs = (int)($entry['loggedInAt'] ?? 0);
        $rawRows[] = [
            'portal' => (string)($entry['portal'] ?? 'staff'),
            'userId' => (string)($entry['userId'] ?? ''),
            'username' => (string)($entry['username'] ?? ''),
            'name' => (string)($entry['name'] ?? ''),
            'role' => (string)($entry['role'] ?? 'guru'),
            'className' => (string)($entry['className'] ?? ''),
            'activeMenuLabel' => (string)($entry['activeMenuLabel'] ?? ''),
            'ipAddress' => normalizeClientIpAddress((string)($entry['ipAddress'] ?? '')),
            'loggedInAt' => $loggedInTs > 0 ? $loggedInTs : $lastSeenTs,
            'lastSeen' => $lastSeenTs,
        ];
    }

    usort($rawRows, static fn (array $a, array $b): int => $b['lastSeen'] <=> $a['lastSeen']);

    $dedupe = [];
    foreach ($rawRows as $row) {
        $accPart = strtolower(trim((string)($row['userId'] ?: ($row['username'] ?: $row['name']))));
        $ipPart = strtolower(trim((string)($row['ipAddress'] ?? '')));
        if ($ipPart === '') {
            $ipPart = 'unknown';
        }
        $key = $row['portal'] . '::' . $accPart . '::' . strtolower(trim((string)$row['name'])) . '::' . $row['role'] . '::' . strtolower(trim((string)$row['className'])) . '::' . $ipPart;
        if (!isset($dedupe[$key]) || $row['lastSeen'] > $dedupe[$key]['lastSeen']) {
            $dedupe[$key] = $row;
        }
    }

    $staff = [];
    $student = [];
    foreach ($dedupe as $row) {
        $publicEntry = [
            'portal' => $row['portal'] === 'student' ? 'student' : 'staff',
            'userId' => $row['userId'],
            'username' => $row['username'],
            'name' => $row['name'],
            'role' => $row['role'],
            'className' => $row['className'],
            'activeMenuLabel' => $row['activeMenuLabel'],
            'ipAddress' => $row['ipAddress'],
            'loggedInAt' => date(DATE_ATOM, ($row['loggedInAt'] ?? 0) > 0 ? (int)$row['loggedInAt'] : (int)$row['lastSeen']),
            'lastSeenAt' => date(DATE_ATOM, (int)$row['lastSeen']),
        ];
        if ($publicEntry['portal'] === 'student') {
            $student[] = $publicEntry;
        } else {
            $staff[] = $publicEntry;
        }
    }

    return [
        'updatedAt' => date(DATE_ATOM, $now),
        'ttlSeconds' => SKSD_PRESENCE_TTL_SEC,
        'siteUrl' => APP_CANONICAL_URL,
        'clientIp' => getClientIpAddress(),
        'staff' => $staff,
        'student' => $student,
        'totalOnline' => count($staff) + count($student),
    ];
}

function presenceGetDailyHistory(string $requestedDate = ''): array
{
    $now = time();
    $todayStr = presenceJakartaDate($now);
    $dateStr = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($requestedDate)) ? trim($requestedDate) : $todayStr;

    $summary = presenceGetSummary();
    $onlineKeys = [];
    foreach (array_merge($summary['staff'] ?? [], $summary['student'] ?? []) as $onlineItem) {
        $ak = presenceDailyAccountKey(
            (string)($onlineItem['portal'] ?? 'staff'),
            (string)($onlineItem['userId'] ?? ''),
            (string)($onlineItem['username'] ?? ''),
            (string)($onlineItem['name'] ?? ''),
            (string)($onlineItem['role'] ?? 'guru'),
            (string)($onlineItem['className'] ?? '')
        );
        $onlineKeys[$ak] = $onlineItem;
    }

    $mergedByAcc = [];
    $dateSet = [$todayStr => true, $dateStr => true];

    $ingestRow = static function (array $item) use (&$mergedByAcc, $dateStr): void {
        if (($item['date'] ?? '') !== $dateStr) {
            return;
        }
        $ak = (string)($item['accountKey'] ?? '');
        if ($ak === '') {
            return;
        }
        $prev = $mergedByAcc[$ak] ?? null;
        if (!$prev) {
            $mergedByAcc[$ak] = $item;
            return;
        }
        $mergedByAcc[$ak] = [
            'date' => $dateStr,
            'accountKey' => $ak,
            'portal' => $item['portal'],
            'userId' => $item['userId'] ?: $prev['userId'],
            'username' => $item['username'] ?: $prev['username'],
            'name' => $item['name'] ?: $prev['name'],
            'role' => $item['role'] ?: $prev['role'],
            'className' => $item['className'] ?: $prev['className'],
            'lastMenuLabel' => ($item['lastSeenTs'] >= $prev['lastSeenTs'] && $item['lastMenuLabel'] !== '') ? $item['lastMenuLabel'] : $prev['lastMenuLabel'],
            'firstLoginTs' => min($prev['firstLoginTs'], $item['firstLoginTs']),
            'lastSeenTs' => max($prev['lastSeenTs'], $item['lastSeenTs']),
            'lastAccountedTs' => max($prev['lastAccountedTs'], $item['lastAccountedTs']),
            'activeSeconds' => max($prev['activeSeconds'], $item['activeSeconds']),
            'loginCount' => max($prev['loginCount'], $item['loginCount']),
        ];
    };

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            $readHistory = static function () use ($pdo, $dateStr): array {
                $dStmt = $pdo->query('SELECT DISTINCT `history_date` FROM `presence_daily_history` ORDER BY `history_date` DESC LIMIT 60');
                $dates = $dStmt ? $dStmt->fetchAll(PDO::FETCH_COLUMN) : [];
                $rStmt = $pdo->prepare('SELECT * FROM `presence_daily_history` WHERE `history_date` = ?');
                $rStmt->execute([$dateStr]);
                $rows = $rStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                return ['dates' => $dates ?: [], 'rows' => $rows];
            };
            $res = ['dates' => [], 'rows' => []];
            try {
                $res = $readHistory();
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                $code = (string)$e->getCode();
                if (str_contains($msg, 'presence_daily_history') || str_contains($code, '42S02') || str_contains($code, '42S22')) {
                    ensureMysqlPresenceTable($pdo);
                    $res = $readHistory();
                }
            }
            foreach ($res['dates'] as $d) {
                if (is_string($d) && $d !== '') {
                    $dateSet[$d] = true;
                }
            }
            foreach ($res['rows'] as $r) {
                $ingestRow([
                    'date' => (string)($r['history_date'] ?? ''),
                    'accountKey' => (string)($r['account_key'] ?? ''),
                    'portal' => (string)($r['portal'] ?? 'staff') === 'student' ? 'student' : 'staff',
                    'userId' => (string)($r['user_id'] ?? ''),
                    'username' => (string)($r['username'] ?? ''),
                    'name' => (string)($r['name'] ?? ''),
                    'role' => (string)($r['role'] ?? 'guru'),
                    'className' => (string)($r['class_name'] ?? ''),
                    'lastMenuLabel' => (string)($r['last_menu_label'] ?? ''),
                    'firstLoginTs' => (int)($r['first_login_at'] ?? $now),
                    'lastSeenTs' => (int)($r['last_seen_at'] ?? $now),
                    'lastAccountedTs' => (int)($r['last_accounted_at'] ?? $now),
                    'activeSeconds' => max(0, (int)($r['active_seconds'] ?? 0)),
                    'loginCount' => max(1, (int)($r['login_count'] ?? 1)),
                ]);
            }
        } catch (Throwable $e) {
            // fallback to JSON below
        }
    }

    $jsonHistory = presenceMutateHistoryFile(static fn (array $entries): array => $entries);
    foreach ($jsonHistory as $item) {
        if (!is_array($item)) {
            continue;
        }
        $d = (string)($item['date'] ?? '');
        if ($d !== '') {
            $dateSet[$d] = true;
        }
        $ingestRow([
            'date' => $d,
            'accountKey' => (string)($item['accountKey'] ?? ''),
            'portal' => (string)($item['portal'] ?? 'staff') === 'student' ? 'student' : 'staff',
            'userId' => (string)($item['userId'] ?? ''),
            'username' => (string)($item['username'] ?? ''),
            'name' => (string)($item['name'] ?? ''),
            'role' => (string)($item['role'] ?? 'guru'),
            'className' => (string)($item['className'] ?? ''),
            'lastMenuLabel' => (string)($item['lastMenuLabel'] ?? ''),
            'firstLoginTs' => presenceNormalizeUnixSec($item, 'firstLoginAt', 'firstLoginAtMs', $now),
            'lastSeenTs' => presenceNormalizeUnixSec($item, 'lastSeenAt', 'lastSeenAtMs', $now),
            'lastAccountedTs' => presenceNormalizeUnixSec($item, 'lastAccountedAt', 'lastAccountedAtMs', $now),
            'activeSeconds' => max(0, (int)($item['activeSeconds'] ?? 0)),
            'loginCount' => max(1, (int)($item['loginCount'] ?? 1)),
        ]);
    }

    $suppressedPath = rtrim((string)sys_get_temp_dir(), '/\\') . '/sksd_presence_suppressed.json';
    $suppressedMap = [];
    if (is_file($suppressedPath)) {
        $rawSup = @file_get_contents($suppressedPath);
        $decSup = is_string($rawSup) ? json_decode($rawSup, true) : null;
        if (is_array($decSup)) {
            $suppressedMap = $decSup;
        }
    }

    if ($dateStr === $todayStr) {
        foreach ($onlineKeys as $ak => $onlineItem) {
            if (!isset($mergedByAcc[$ak])) {
                $loggedTs = strtotime((string)($onlineItem['loggedInAt'] ?? '')) ?: $now;
                $lastTs = strtotime((string)($onlineItem['lastSeenAt'] ?? '')) ?: $now;
                $supTs = (int)($suppressedMap[$todayStr . '|' . $ak] ?? 0);
                if ($supTs > 0 && $lastTs <= $supTs) {
                    continue;
                }
                $mergedByAcc[$ak] = [
                    'date' => $todayStr,
                    'accountKey' => $ak,
                    'portal' => (string)($onlineItem['portal'] ?? 'staff'),
                    'userId' => (string)($onlineItem['userId'] ?? ''),
                    'username' => (string)($onlineItem['username'] ?? ''),
                    'name' => (string)($onlineItem['name'] ?? ''),
                    'role' => (string)($onlineItem['role'] ?? 'guru'),
                    'className' => (string)($onlineItem['className'] ?? ''),
                    'lastMenuLabel' => (string)($onlineItem['activeMenuLabel'] ?? ''),
                    'firstLoginTs' => $loggedTs,
                    'lastSeenTs' => $lastTs,
                    'lastAccountedTs' => $lastTs,
                    'activeSeconds' => max(0, $lastTs - $loggedTs),
                    'loginCount' => 1,
                ];
            }
        }
    }

    $entries = [];
    $currentlyOnline = 0;
    $staffCount = 0;
    $studentCount = 0;
    $totalActiveSeconds = 0;

    foreach ($mergedByAcc as $ak => $row) {
        $isOnline = ($dateStr === $todayStr) && isset($onlineKeys[$ak]);
        $activeSec = (int)$row['activeSeconds'];
        if ($isOnline) {
            $tail = max(0, min(SKSD_PRESENCE_TTL_SEC, $now - (int)$row['lastAccountedTs']));
            $activeSec += $tail;
            $currentlyOnline++;
        }
        if ($row['portal'] === 'student') {
            $studentCount++;
        } else {
            $staffCount++;
        }
        $totalActiveSeconds += $activeSec;
        $onlineMatch = $isOnline ? $onlineKeys[$ak] : null;

        $entries[] = [
            'date' => $dateStr,
            'accountKey' => $ak,
            'portal' => $row['portal'],
            'userId' => $row['userId'],
            'username' => $row['username'],
            'name' => $row['name'],
            'role' => $row['role'],
            'className' => $row['className'],
            'lastMenuLabel' => ($onlineMatch && !empty($onlineMatch['activeMenuLabel'])) ? (string)$onlineMatch['activeMenuLabel'] : $row['lastMenuLabel'],
            'firstLoginAt' => date(DATE_ATOM, (int)$row['firstLoginTs']),
            'lastSeenAt' => date(DATE_ATOM, $isOnline ? $now : (int)$row['lastSeenTs']),
            'activeSeconds' => $activeSec,
            'loginCount' => (int)$row['loginCount'],
            'isOnline' => $isOnline,
        ];
    }

    usort($entries, static function (array $a, array $b): int {
        if ($a['isOnline'] !== $b['isOnline']) {
            return $a['isOnline'] ? -1 : 1;
        }
        return strcmp((string)$b['lastSeenAt'], (string)$a['lastSeenAt']);
    });

    $availableDates = array_keys($dateSet);
    rsort($availableDates);

    return [
        'date' => $dateStr,
        'today' => $todayStr,
        'updatedAt' => date(DATE_ATOM, $now),
        'availableDates' => $availableDates,
        'summary' => [
            'totalAccounts' => count($entries),
            'currentlyOnline' => $currentlyOnline,
            'staffCount' => $staffCount,
            'studentCount' => $studentCount,
            'totalActiveSeconds' => $totalActiveSeconds,
        ],
        'entries' => $entries,
    ];
}

function presenceDeleteDailyHistory(string $requestedDate, string $accountKey = ''): int
{
    $now = time();
    $dateStr = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($requestedDate)) ? trim($requestedDate) : presenceJakartaDate($now);
    $accKey = trim($accountKey);
    $deletedCount = 0;
    $suppressedKeys = [];

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            ensureMysqlPresenceTable($pdo);
            if ($accKey !== '') {
                $stmt = $pdo->prepare('DELETE FROM `presence_daily_history` WHERE `history_date` = ? AND `account_key` = ?');
                $stmt->execute([$dateStr, $accKey]);
                $deletedCount += $stmt->rowCount();
                $suppressedKeys[] = $dateStr . '|' . $accKey;
            } else {
                $sel = $pdo->prepare('SELECT `account_key` FROM `presence_daily_history` WHERE `history_date` = ?');
                $sel->execute([$dateStr]);
                foreach ($sel->fetchAll(PDO::FETCH_COLUMN) as $akVal) {
                    if (is_string($akVal) && $akVal !== '') {
                        $suppressedKeys[] = $dateStr . '|' . $akVal;
                    }
                }
                $stmt = $pdo->prepare('DELETE FROM `presence_daily_history` WHERE `history_date` = ?');
                $stmt->execute([$dateStr]);
                $deletedCount += $stmt->rowCount();
            }
        } catch (Throwable $e) {
            // continue with JSON cleanup
        }
    }

    presenceMutateHistoryFile(static function (array $entries) use ($dateStr, $accKey, &$deletedCount, &$suppressedKeys): array {
        $next = [];
        foreach ($entries as $id => $entry) {
            if (!is_array($entry)) continue;
            $d = trim((string)($entry['date'] ?? ''));
            $ak = trim((string)($entry['accountKey'] ?? ''));
            if ($d === $dateStr && ($accKey === '' || $ak === $accKey)) {
                $deletedCount++;
                if ($ak !== '') {
                    $suppressedKeys[] = $dateStr . '|' . $ak;
                }
                continue;
            }
            $next[$id] = $entry;
        }
        return $next;
    });

    if ($accKey !== '') {
        $suppressedKeys[] = $dateStr . '|' . $accKey;
    } elseif ($dateStr === presenceJakartaDate($now)) {
        $summary = presenceGetSummary();
        foreach (array_merge($summary['staff'] ?? [], $summary['student'] ?? []) as $onlineItem) {
            $ak = presenceDailyAccountKey(
                (string)($onlineItem['portal'] ?? 'staff'),
                (string)($onlineItem['userId'] ?? ''),
                (string)($onlineItem['username'] ?? ''),
                (string)($onlineItem['name'] ?? ''),
                (string)($onlineItem['role'] ?? 'guru'),
                (string)($onlineItem['className'] ?? '')
            );
            $suppressedKeys[] = $dateStr . '|' . $ak;
        }
    }

    if (!empty($suppressedKeys)) {
        $suppressedPath = rtrim((string)sys_get_temp_dir(), '/\\') . '/sksd_presence_suppressed.json';
        $supMap = [];
        if (is_file($suppressedPath)) {
            $dec = json_decode((string)@file_get_contents($suppressedPath), true);
            if (is_array($dec)) {
                foreach ($dec as $sk => $sv) {
                    if (is_int($sv) && ($now - $sv) < 86400) {
                        $supMap[(string)$sk] = $sv;
                    }
                }
            }
        }
        foreach (array_unique($suppressedKeys) as $sk) {
            $supMap[$sk] = $now;
        }
        @file_put_contents($suppressedPath, json_encode($supMap));
    }

    return max(1, $deletedCount);
}

