<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/repository.php';
require_once __DIR__ . '/includes/trash_backup.php';
require_once __DIR__ . '/includes/json_api.php';

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
if ($action === '' && $method === 'POST') {
    $peekBody = getJsonBody();
    $action = (string)($peekBody['action'] ?? '');
}

$publicCrossOriginActions = ['presence_list', 'presence_history', 'presence_heartbeat', 'presence_leave', 'auth_login', 'auth_logout'];
if ($method === 'OPTIONS' || in_array($action, $publicCrossOriginActions, true)) {
    if (!headers_sent()) {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-SKSD-Token, X-SKSD-Presence-Sid, X-Requested-With');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

try {
    // Endpoint Publik: State & Holidays (tidak perlu koneksi MySQL untuk holidays / mode JSON)
    if ($action === 'state' && $method === 'GET') {
        $scope = trim((string)($_GET['scope'] ?? ''));
        if ($scope === 'login') {
            jsonResponse(SchoolRepository::getLoginState());
        }
        $sectionsRaw = trim((string)($_GET['sections'] ?? ''));
        if ($sectionsRaw !== '') {
            $sections = array_values(array_filter(array_map('trim', explode(',', $sectionsRaw))));
            jsonResponse(SchoolRepository::getStateForSections($sections));
        }
        jsonResponse(SchoolRepository::getFullState());
    }

    if ($action === 'holidays' && $method === 'GET') {
        $rawYear = (int)($_GET['year'] ?? date('Y'));
        $year = min(2099, max(2000, $rawYear));
        $refresh = ($_GET['refresh'] ?? '') === '1' || ($_GET['refresh'] ?? '') === 'true';
        try {
            jsonResponse(fetchIndonesianHolidays($year, $refresh));
        } catch (Throwable $e) {
            jsonResponse(['error' => $e->getMessage()], 502);
        }
    }

    if ($action === 'weather' && $method === 'GET') {
        $loginInfo = SchoolRepository::getLoginState();
        $defaultCity = trim((string)($loginInfo['schoolCity'] ?? 'Tulungagung')) ?: 'Tulungagung';
        $rawLat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
        $rawLon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float)$_GET['lon'] : null;
        $requestedCity = trim((string)($_GET['city'] ?? '')) ?: $defaultCity;
        try {
            jsonResponse(fetchWeatherData($rawLat, $rawLon, $requestedCity));
        } catch (Throwable $e) {
            jsonResponse(['error' => $e->getMessage()], 502);
        }
    }

    if ($action === 'presence_list' && $method === 'GET') {
        jsonResponse(presenceGetSummary());
    }

    if ($action === 'media_drive_file' && $method === 'GET') {
        sksdServeDriveMediaFile((string)($_GET['id'] ?? ''));
    }

    if ($action === 'presence_history' && $method === 'GET') {
        $date = trim((string)($_GET['date'] ?? ''));
        jsonResponse(presenceGetDailyHistory($date));
    }

    if ($action === 'presence_heartbeat' && $method === 'POST') {
        $body = getJsonBody();
        $extraToken = trim((string)($body['sksd_token'] ?? ''));
        if ($extraToken !== '') {
            $GLOBALS['__SKSD_EXTRA_TOKEN'] = $extraToken;
        }
        $activeUser = currentUser();
        if (!$activeUser) {
            jsonResponse(['ok' => false, 'expired' => true], 200);
        }
        $sid = trim((string)($body['sessionId'] ?? ''));
        $menuLabel = trim((string)($body['activeMenuLabel'] ?? ''));
        $className = '';
        $cid = trim((string)($activeUser['classId'] ?? ''));
        if ($cid !== '') {
            try {
                if (Database::isJsonMode()) {
                    $master = Database::readJsonShard('master');
                    foreach (($master['classes'] ?? []) as $cls) {
                        if ((string)($cls['id'] ?? '') === $cid) {
                            $className = (string)($cls['name'] ?? '');
                            break;
                        }
                    }
                } else {
                    $pdo = Database::getConnection();
                    $st = $pdo->prepare('SELECT `name` FROM `classes` WHERE `id` = ? LIMIT 1');
                    $st->execute([$cid]);
                    $className = (string)($st->fetchColumn() ?: '');
                }
            } catch (Throwable $e) {
                $className = '';
            }
        }
        presenceHeartbeat($sid, $activeUser, $className, $menuLabel);
        jsonResponse([
            'ok' => true,
            'siteUrl' => APP_CANONICAL_URL,
            'presence' => presenceGetSummary(),
        ]);
    }

    if ($action === 'presence_leave' && $method === 'POST') {
        $body = getJsonBody();
        $sid = trim((string)($body['sessionId'] ?? $_GET['sid'] ?? ''));
        if ($sid !== '') {
            presenceRemoveSession($sid);
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'auth_logout') {
        $sid = trim((string)($_GET['sid'] ?? $_POST['sid'] ?? $_SERVER['HTTP_X_SKSD_PRESENCE_SID'] ?? ''));
        if ($sid !== '') {
            presenceRemoveSession($sid);
        }
        setCurrentUser(null);
        if ($method === 'GET') {
            safeRedirect('login.php?logged_out=1');
        }
        jsonResponse(['ok' => true]);
    }

    $isJsonMode = Database::isJsonMode();

    if ($action === 'auth_login' && $method === 'POST') {
        $body = getJsonBody();
        if ($isJsonMode) {
            handleJsonApiAuthLogin($body);
        }
        $pdo = Database::getConnection();
        $mode = trim((string)($body['mode'] ?? 'staff'));

        if ($mode === 'student_portal') {
            $portalUserId = trim((string)($body['portalUserId'] ?? ''));
            $overrideClassId = trim((string)($body['overrideClassId'] ?? ''));
            $overrideStudentId = trim((string)($body['overrideStudentId'] ?? ''));

            $studentRow = null;
            if ($overrideStudentId !== '') {
                $stStmt = $pdo->prepare('SELECT * FROM `students` WHERE `id` = ? LIMIT 1');
                $stStmt->execute([$overrideStudentId]);
                $studentRow = $stStmt->fetch() ?: null;
                if ($studentRow && $overrideClassId === '') {
                    $overrideClassId = (string)$studentRow['class_id'];
                }
            }

            $portalRow = null;
            if ($portalUserId !== '') {
                $puStmt = $pdo->prepare("SELECT * FROM `users` WHERE `id` = ? AND `role` = 'siswa' LIMIT 1");
                $puStmt->execute([$portalUserId]);
                $portalRow = $puStmt->fetch() ?: null;
            }
            if (!$portalRow && $overrideStudentId !== '') {
                $puStmt = $pdo->prepare("SELECT * FROM `users` WHERE `role` = 'siswa' AND `student_id` = ? LIMIT 1");
                $puStmt->execute([$overrideStudentId]);
                $portalRow = $puStmt->fetch() ?: null;
            }
            if (!$portalRow && $overrideClassId !== '') {
                $puStmt = $pdo->prepare("SELECT * FROM `users` WHERE `role` = 'siswa' AND (`student_id` IS NULL OR `student_id` = '') AND `class_id` = ? LIMIT 1");
                $puStmt->execute([$overrideClassId]);
                $portalRow = $puStmt->fetch() ?: null;
            }
            if (!$portalRow) {
                $puStmt = $pdo->query("SELECT * FROM `users` WHERE `role` = 'siswa' AND (`student_id` IS NULL OR `student_id` = '') AND (`class_id` IS NULL OR `class_id` = '') LIMIT 1");
                $portalRow = $puStmt ? ($puStmt->fetch() ?: null) : null;
            }

            $portalUser = $portalRow ? SchoolRepository::formatUserRow($portalRow) : null;
            if ($portalUser) {
                $storedPortalPw = trim((string)($portalUser['password'] ?? ''));
                if ($storedPortalPw !== '') {
                    $submittedPortalPw = (string)($body['password'] ?? '');
                    if (trim($submittedPortalPw) === '') {
                        jsonResponse(['error' => 'Masukkan kata sandi Portal Peserta Didik.'], 401);
                    }
                    $portalPwValid = $submittedPortalPw === $storedPortalPw
                        || (str_starts_with($storedPortalPw, '$2y$') && password_verify($submittedPortalPw, $storedPortalPw));
                    if (!$portalPwValid) {
                        jsonResponse(['error' => 'Kata sandi Portal Peserta Didik salah.'], 401);
                    }
                }
            }
            $resolvedClassId = $overrideClassId !== ''
                ? $overrideClassId
                : (string)($portalUser['classId'] ?? '');

            $className = '';
            if ($resolvedClassId !== '') {
                $clStmt = $pdo->prepare('SELECT `name` FROM `classes` WHERE `id` = ? LIMIT 1');
                $clStmt->execute([$resolvedClassId]);
                $className = (string)($clStmt->fetchColumn() ?: '');
            }

            $allowedMenus = (!empty($portalUser['allowedMenus']) && is_array($portalUser['allowedMenus']))
                ? $portalUser['allowedMenus']
                : ['dashboard', 'raport-sts-cetak', 'analisis-tka-tka', 'curhat-tulis', 'curhat-daftar'];
            if (!in_array('dashboard', $allowedMenus, true)) {
                array_unshift($allowedMenus, 'dashboard');
            }

            $user = [
                'id' => $studentRow
                    ? ('portal-siswa-' . $studentRow['id'])
                    : ($portalUser['id'] ?? 'portal-siswa-tamu'),
                'username' => $studentRow
                    ? (string)$studentRow['nis']
                    : ($portalUser['username'] ?? 'peserta-didik'),
                'name' => $studentRow
                    ? (string)$studentRow['name']
                    : ($portalUser['name'] ?? ($className !== '' ? "Peserta Didik · {$className}" : 'Peserta Didik')),
                'role' => 'siswa',
                'allowedMenus' => array_values($allowedMenus),
            ];
            if ($studentRow) {
                $user['studentId'] = (string)$studentRow['id'];
            } elseif (!empty($portalUser['studentId'])) {
                $user['studentId'] = (string)$portalUser['studentId'];
            }
            if ($resolvedClassId !== '') {
                $user['classId'] = $resolvedClassId;
            }
            $user['lockLoginSelection'] = !empty($portalUser['lockLoginSelection']);

            setCurrentUser($user);
            presenceHeartbeat(
                (string)($body['sessionId'] ?? ''),
                $user,
                $className,
                resolveInitialPresenceMenuLabel($user)
            );
            $safeUser = sanitizeSessionUser($user);
            jsonResponse(['ok' => true, 'user' => $safeUser, 'token' => createAuthToken($safeUser), 'siteUrl' => APP_CANONICAL_URL]);
        }

        $username = trim((string)($body['username'] ?? ''));
        $password = (string)($body['password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE LOWER(TRIM(`username`)) = LOWER(?) LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();

        if (!$row) {
            jsonResponse(['error' => 'Username atau kata sandi salah.'], 401);
        }

        $storedPw = (string)($row['password'] ?? '');
        $pwValid = $storedPw === ''
            || $storedPw === $password
            || (str_starts_with($storedPw, '$2y$') && password_verify($password, $storedPw));

        if (!$pwValid) {
            jsonResponse(['error' => 'Username atau kata sandi salah.'], 401);
        }

        $user = SchoolRepository::formatUserRow($row);
        if (!empty($body['overrideClassId'])) {
            $user['classId'] = (string)$body['overrideClassId'];
        }
        if (!empty($body['overrideStudentId'])) {
            $user['studentId'] = (string)$body['overrideStudentId'];
        }
        if (!empty($body['overrideName'])) {
            $user['name'] = (string)$body['overrideName'];
        }

        $staffClassName = '';
        $staffCid = trim((string)($user['classId'] ?? ''));
        if ($staffCid !== '') {
            $clStmt = $pdo->prepare('SELECT `name` FROM `classes` WHERE `id` = ? LIMIT 1');
            $clStmt->execute([$staffCid]);
            $staffClassName = (string)($clStmt->fetchColumn() ?: '');
        }

        setCurrentUser($user);
        presenceHeartbeat(
            (string)($body['sessionId'] ?? ''),
            $user,
            $staffClassName,
            resolveInitialPresenceMenuLabel($user)
        );
        $safeUser = sanitizeSessionUser($user);
        jsonResponse(['ok' => true, 'user' => $safeUser, 'token' => createAuthToken($safeUser), 'siteUrl' => APP_CANONICAL_URL]);
    }

    if ($action === 'presence_history_delete' && $method === 'POST') {
        $me = currentUser();
        if (!$me) {
            jsonResponse(['error' => 'Sesi login telah berakhir. Silakan masuk kembali.'], 401);
        }
        if ((string)($me['role'] ?? '') !== 'admin') {
            jsonResponse(['error' => 'Akses ditolak. Hanya Administrator yang dapat menghapus riwayat login.'], 403);
        }
        $body = getJsonBody();
        $date = trim((string)($body['date'] ?? ''));
        $accountKey = trim((string)($body['accountKey'] ?? ''));
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            jsonResponse(['error' => 'Format tanggal tidak valid.'], 400);
        }
        $deletedCount = presenceDeleteDailyHistory($date, $accountKey);
        jsonResponse([
            'ok' => true,
            'deletedCount' => $deletedCount,
            'history' => presenceGetDailyHistory($date),
        ]);
    }

    if ($isJsonMode) {
        $me = currentUser();
        if (!$me) {
            jsonResponse(['error' => 'Sesi login telah berakhir. Silakan masuk kembali.'], 401);
        }
        $meRole = (string)($me['role'] ?? '');
        $meIsAdmin = ($meRole === 'admin');
        $meIsStaff = in_array($meRole, ['admin', 'guru', 'sekretaris'], true);
        $requireAdmin = static function () use ($meIsAdmin): void {
            if (!$meIsAdmin) {
                jsonResponse(['error' => 'Akses ditolak. Hanya Administrator yang dapat melakukan tindakan ini.'], 403);
            }
        };
        $requireStaff = static function () use ($meIsStaff): void {
            if (!$meIsStaff) {
                jsonResponse(['error' => 'Akses ditolak. Portal Peserta Didik tidak memiliki izin mengubah data ini.'], 403);
            }
        };
        handleJsonApiMutation($action, $method, $me, getJsonBody(), $requireAdmin, $requireStaff);
    }

    $pdo = Database::getConnection();

    // Pastikan user sudah login untuk endpoint mutasi
    $me = currentUser();
    if (!$me) {
        jsonResponse(['error' => 'Sesi login telah berakhir. Silakan masuk kembali.'], 401);
    }

    $meRole = (string)($me['role'] ?? '');
    $meIsAdmin = ($meRole === 'admin');
    $meIsStaff = in_array($meRole, ['admin', 'guru', 'sekretaris'], true);
    $requireAdmin = static function () use ($meIsAdmin): void {
        if (!$meIsAdmin) {
            jsonResponse(['error' => 'Akses ditolak. Hanya Administrator yang dapat melakukan tindakan ini.'], 403);
        }
    };
    $requireStaff = static function () use ($meIsStaff): void {
        if (!$meIsStaff) {
            jsonResponse(['error' => 'Akses ditolak. Portal Peserta Didik tidak memiliki izin mengubah data ini.'], 403);
        }
    };

    $body = getJsonBody();

    require_once __DIR__ . '/includes/academic_periods_api.php';
    if (handleAcademicAndPullApi($action, $method, $me, $body, $requireAdmin, $requireStaff)) {
        exit;
    }

    // --- PENGGUNA (USERS) ---
    if ($action === 'users_create' && $method === 'POST') {
        $requireAdmin();
        $username = trim((string)($body['username'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $role = (string)($body['role'] ?? 'guru');
        if ($username === '' || $name === '') {
            jsonResponse(['error' => 'Username, nama, dan peran (role) wajib diisi.'], 400);
        }
        $dup = $pdo->prepare('SELECT id FROM `users` WHERE LOWER(TRIM(`username`)) = LOWER(?) LIMIT 1');
        $dup->execute([$username]);
        if ($dup->fetch()) {
            jsonResponse(['error' => "Username \"{$username}\" sudah digunakan."], 400);
        }
        $nextRole = in_array($role, ['admin', 'guru', 'sekretaris', 'siswa'], true) ? $role : 'guru';
        $id = uid('usr');
        $rawPw = array_key_exists('password', $body) ? trim((string)$body['password']) : null;
        $pw = $rawPw !== null
            ? ($rawPw !== '' ? $rawPw : ($nextRole === 'siswa' ? '' : '123456'))
            : '123456';
        $studentId = ($nextRole === 'siswa' && !empty($body['studentId'])) ? (string)$body['studentId'] : null;
        $classId = (in_array($nextRole, ['siswa', 'sekretaris'], true) && !empty($body['classId'])) ? (string)$body['classId'] : null;
        $lockLoginSelection = (($nextRole === 'siswa' || ($nextRole === 'sekretaris' && $classId !== null)) && !empty($body['lockLoginSelection'])) ? 1 : 0;
        $allowedMenus = null;
        if ($nextRole !== 'admin' && is_array($body['allowedMenus'] ?? null)) {
            $adminOnlyMenus = ['users-admin', 'backup-restore', 'daftar-akun-aktif'];
            $cleanedMenus = array_values(array_filter(
                array_map('strval', $body['allowedMenus']),
                static fn (string $k): bool => !in_array($k, $adminOnlyMenus, true)
            ));
            if (!in_array('dashboard', $cleanedMenus, true)) {
                array_unshift($cleanedMenus, 'dashboard');
            }
            $allowedMenus = json_encode($cleanedMenus, JSON_UNESCAPED_UNICODE);
        }

        $ins = $pdo->prepare(
            'INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$id, $username, $pw, $name, $nextRole, $studentId, $classId, $lockLoginSelection, $allowedMenus]);

        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = ?');
        $stmt->execute([$id]);
        jsonResponse(SchoolRepository::formatUserRow($stmt->fetch()), 201);
    }

    if ($action === 'users_update' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = ?');
        $stmt->execute([$id]);
        $prev = $stmt->fetch();
        if (!$prev) {
            jsonResponse(['error' => 'Pengguna tidak ditemukan.'], 404);
        }

        $username = array_key_exists('username', $body) ? trim((string)$body['username']) : $prev['username'];
        $name = array_key_exists('name', $body) ? trim((string)$body['name']) : $prev['name'];
        if ($username === '' || $name === '') {
            jsonResponse(['error' => 'Username dan nama lengkap wajib diisi.'], 400);
        }
        $dup = $pdo->prepare('SELECT id FROM `users` WHERE `id` != ? AND LOWER(TRIM(`username`)) = LOWER(?) LIMIT 1');
        $dup->execute([$id, $username]);
        if ($dup->fetch()) {
            jsonResponse(['error' => "Username \"{$username}\" sudah digunakan."], 400);
        }

        $roleRaw = (string)($body['role'] ?? $prev['role']);
        $nextRole = in_array($roleRaw, ['admin', 'guru', 'sekretaris', 'siswa'], true) ? $roleRaw : $prev['role'];

        $nextPw = (isset($body['password']) && trim((string)$body['password']) !== '')
            ? trim((string)$body['password'])
            : (string)$prev['password'];

        $nextClassId = !in_array($nextRole, ['siswa', 'sekretaris'], true)
            ? null
            : (array_key_exists('classId', $body)
                ? (($body['classId'] === null || $body['classId'] === '') ? null : (string)$body['classId'])
                : $prev['class_id']);

        $nextStudentId = $nextRole !== 'siswa'
            ? null
            : (array_key_exists('studentId', $body)
                ? (($body['studentId'] === null || $body['studentId'] === '') ? null : (string)$body['studentId'])
                : $prev['student_id']);

        $nextLockLoginSelection = $nextRole === 'siswa'
            ? (array_key_exists('lockLoginSelection', $body)
                ? (!empty($body['lockLoginSelection']) ? 1 : 0)
                : (!empty($prev['lock_login_selection']) ? 1 : 0))
            : ($nextRole === 'sekretaris' && $nextClassId !== null
                ? (array_key_exists('lockLoginSelection', $body)
                    ? (!empty($body['lockLoginSelection']) ? 1 : 0)
                    : (!empty($prev['lock_login_selection']) ? 1 : 0))
                : 0);

        if ($nextRole === 'admin') {
            $nextAllowedMenus = null;
        } elseif (array_key_exists('allowedMenus', $body)) {
            if (is_array($body['allowedMenus'])) {
                $adminOnlyMenus = ['users-admin', 'backup-restore', 'daftar-akun-aktif'];
                $cleanedMenus = array_values(array_filter(
                    array_map('strval', $body['allowedMenus']),
                    static fn (string $k): bool => !in_array($k, $adminOnlyMenus, true)
                ));
                if (!in_array('dashboard', $cleanedMenus, true)) {
                    array_unshift($cleanedMenus, 'dashboard');
                }
                $nextAllowedMenus = json_encode($cleanedMenus, JSON_UNESCAPED_UNICODE);
            } else {
                $nextAllowedMenus = null;
            }
        } else {
            $nextAllowedMenus = $prev['allowed_menus'];
        }

        $upd = $pdo->prepare(
            'UPDATE `users` SET `username` = ?, `password` = ?, `name` = ?, `role` = ?, `student_id` = ?, `class_id` = ?, `lock_login_selection` = ?, `allowed_menus` = ? WHERE `id` = ?'
        );
        $upd->execute([$username, $nextPw, $name, $nextRole, $nextStudentId, $nextClassId, $nextLockLoginSelection, $nextAllowedMenus, $id]);

        $stmt->execute([$id]);
        $updatedUser = SchoolRepository::formatUserRow($stmt->fetch());
        if ($me['id'] === $id) {
            setCurrentUser($updatedUser);
        }
        jsonResponse($updatedUser);
    }

    if ($action === 'users_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonResponse(['error' => 'Pengguna tidak ditemukan.'], 404);
        }
        if ($target['role'] === 'admin') {
            $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin'")->fetchColumn();
            if ($adminCount <= 1) {
                jsonResponse(['error' => 'Minimal harus tersisa satu akun Admin.'], 400);
            }
        }
        $formattedUser = SchoolRepository::formatUserRow($target);
        sksdArchiveDeletedItem(
            'user',
            'Akun Pengguna',
            (string)$formattedUser['name'] . ' (@' . (string)$formattedUser['username'] . ')',
            'Peran: ' . (string)$formattedUser['role'],
            1,
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            ['user' => $formattedUser]
        );
        $pdo->prepare('DELETE FROM `users` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- LOGIN PAGE APPEARANCE SETTINGS ---
    if ($action === 'login_settings_save' && $method === 'POST') {
        $requireAdmin();
        $existingState = SchoolRepository::getStateForSections(['loginSettings', 'stsSettings']);
        $current = $existingState['loginSettings'] ?? SchoolRepository::defaultLoginSettings();
        $validateImage = static function ($val, string $fallback): ?string {
            if ($val === null) return $fallback;
            if (!is_string($val)) return null;
            $trimmed = trim($val);
            if ($trimmed === '') return '';
            if (
                str_starts_with($trimmed, 'api.php?action=media_drive_file&id=') ||
                str_starts_with($trimmed, '/api/media-library/drive/') ||
                str_starts_with($trimmed, '/sekolahku/api/media-library/drive/') ||
                str_starts_with($trimmed, 'data gambar/') ||
                str_starts_with($trimmed, '/data gambar/') ||
                str_starts_with($trimmed, 'data%20gambar/') ||
                str_starts_with($trimmed, '/data%20gambar/') ||
                str_starts_with($trimmed, 'assets/') ||
                str_starts_with($trimmed, '/assets/') ||
                str_starts_with($trimmed, '/src/assets/') ||
                str_starts_with($trimmed, 'src/assets/') ||
                preg_match('#^https?://#i', $trimmed)
            ) {
                return normalizeMediaUrl($trimmed);
            }
            if (strlen($trimmed) > (int)(4.5 * 1024 * 1024)) {
                return null;
            }
            if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$#', $trimmed)) {
                return null;
            }
            return $trimmed;
        };

        $nextLogo = array_key_exists('logoUrl', $body)
            ? $validateImage($body['logoUrl'], (string)($current['logoUrl'] ?? ''))
            : (string)($current['logoUrl'] ?? '');
        $nextWebsiteLogo = array_key_exists('websiteLogoUrl', $body)
            ? $validateImage($body['websiteLogoUrl'], (string)($current['websiteLogoUrl'] ?? ''))
            : (string)($current['websiteLogoUrl'] ?? '');
        $nextBg = array_key_exists('backgroundUrl', $body)
            ? $validateImage($body['backgroundUrl'], (string)($current['backgroundUrl'] ?? ''))
            : (string)($current['backgroundUrl'] ?? '');
        $nextAppBg = array_key_exists('appBackgroundUrl', $body)
            ? $validateImage($body['appBackgroundUrl'], (string)($current['appBackgroundUrl'] ?? ''))
            : (string)($current['appBackgroundUrl'] ?? '');
        if ($nextLogo === null || $nextWebsiteLogo === null || $nextBg === null || $nextAppBg === null) {
            jsonResponse(['error' => 'Logo atau background harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid (maksimal 4,5 MB).'], 400);
        }

        $settings = SchoolRepository::normalizeLoginSettings([
            'schoolName' => array_key_exists('schoolName', $body) ? (string)$body['schoolName'] : ($current['schoolName'] ?? ''),
            'schoolTagline' => array_key_exists('schoolTagline', $body) ? (string)$body['schoolTagline'] : ($current['schoolTagline'] ?? ''),
            'appName' => array_key_exists('appName', $body) ? (string)$body['appName'] : ($current['appName'] ?? 'RuangKelas'),
            'logoUrl' => $nextLogo,
            'websiteLogoUrl' => $nextWebsiteLogo,
            'backgroundUrl' => $nextBg,
            'backgroundOpacity' => array_key_exists('backgroundOpacity', $body) ? $body['backgroundOpacity'] : ($current['backgroundOpacity'] ?? 40),
            'appBackgroundUrl' => $nextAppBg,
            'appBackgroundOpacity' => array_key_exists('appBackgroundOpacity', $body) ? $body['appBackgroundOpacity'] : ($current['appBackgroundOpacity'] ?? 80),
        ], (string)($existingState['stsSettings']['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG'));

        $stmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
        $stmt->execute(['login_settings', json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($settings);
    }

    if ($action === 'login_settings_reset' && $method === 'POST') {
        $requireAdmin();
        $defaults = SchoolRepository::defaultLoginSettings();
        $stmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
        $stmt->execute(['login_settings', json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($defaults);
    }

    // --- MEDIA LIBRARY (GOOGLE DRIVE FOLDER 1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf) ---
    if ($action === 'media_list') {
        $requireStaff();
        $st = SchoolRepository::getStateForSections(['loginSettings', 'stsSettings', 'materials']);
        jsonResponse(sksdListDriveMediaLibrary($st['loginSettings'] ?? [], $st['stsSettings'] ?? [], $st['materials'] ?? []));
    }

    if ($action === 'media_upload' && $method === 'POST') {
        $requireStaff();
        $res = sksdUploadDriveMediaFile($body);
        if (isset($res['error'])) {
            jsonResponse(['error' => $res['error']], (int)($res['status'] ?? 400));
        }
        jsonResponse($res, 201);
    }

    if ($action === 'media_delete' && $method === 'POST') {
        $requireAdmin();
        $st = SchoolRepository::getStateForSections(['loginSettings', 'stsSettings', 'materials']);
        $targetIdOrName = (string)($body['fileId'] ?? ($body['filename'] ?? ''));
        $res = sksdDeleteDriveMediaFile($targetIdOrName, $st['loginSettings'] ?? [], $st['stsSettings'] ?? [], $st['materials'] ?? []);
        if (isset($res['error'])) {
            jsonResponse(['error' => $res['error']], (int)($res['status'] ?? 400));
        }
        jsonResponse($res);
    }

    // --- WALI KELAS ---
    if ($action === 'homeroom_create' && $method === 'POST') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama wali kelas wajib diisi.'], 400);
        $id = uid('wk');
        $classId = trim((string)($body['classId'] ?? ''));
        $status = ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        $pdo->beginTransaction();
        if ($classId !== '') {
            $pdo->prepare("UPDATE `homeroom_teachers` SET `class_id` = '' WHERE `class_id` = ?")->execute([$classId]);
            $pdo->prepare('UPDATE `classes` SET `homeroom_teacher` = ? WHERE `id` = ?')->execute([$name, $classId]);
        }
        $pdo->prepare(
            'INSERT INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            trim((string)($body['nip'] ?? '-')) ?: '-',
            $name,
            trim((string)($body['subjectSpecialty'] ?? 'Umum')) ?: 'Umum',
            trim((string)($body['phone'] ?? '-')) ?: '-',
            trim((string)($body['email'] ?? '-')) ?: '-',
            $classId,
            $status,
        ]);
        $pdo->commit();
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'homeroom_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Data wali kelas tidak lengkap.'], 400);
        $prevStmt = $pdo->prepare('SELECT `class_id`, `name` FROM `homeroom_teachers` WHERE `id` = ? LIMIT 1');
        $prevStmt->execute([$id]);
        $prevWk = $prevStmt->fetch();
        $classId = trim((string)($body['classId'] ?? ''));
        $status = ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        $pdo->beginTransaction();
        if ($prevWk && !empty($prevWk['class_id']) && $prevWk['class_id'] !== $classId) {
            $pdo->prepare("UPDATE `classes` SET `homeroom_teacher` = '' WHERE `id` = ? AND `homeroom_teacher` = ?")
                ->execute([$prevWk['class_id'], $prevWk['name']]);
        }
        if ($classId !== '') {
            $pdo->prepare("UPDATE `homeroom_teachers` SET `class_id` = '' WHERE `id` != ? AND `class_id` = ?")->execute([$id, $classId]);
            $pdo->prepare('UPDATE `classes` SET `homeroom_teacher` = ? WHERE `id` = ?')->execute([$name, $classId]);
        }
        $pdo->prepare(
            'UPDATE `homeroom_teachers` SET `nip` = ?, `name` = ?, `subject_specialty` = ?, `phone` = ?, `email` = ?, `class_id` = ?, `status` = ? WHERE `id` = ?'
        )->execute([
            trim((string)($body['nip'] ?? '-')) ?: '-',
            $name,
            trim((string)($body['subjectSpecialty'] ?? 'Umum')) ?: 'Umum',
            trim((string)($body['phone'] ?? '-')) ?: '-',
            trim((string)($body['email'] ?? '-')) ?: '-',
            $classId,
            $status,
            $id,
        ]);
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'homeroom_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $prevStmt = $pdo->prepare('SELECT * FROM `homeroom_teachers` WHERE `id` = ? LIMIT 1');
        $prevStmt->execute([$id]);
        $prevWk = $prevStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prevWk) {
            jsonResponse(['error' => 'Wali kelas tidak ditemukan.'], 404);
        }
        $teacherObj = [
            'id' => $prevWk['id'],
            'nip' => $prevWk['nip'],
            'name' => $prevWk['name'],
            'subjectSpecialty' => $prevWk['subject_specialty'],
            'phone' => $prevWk['phone'],
            'email' => $prevWk['email'],
            'classId' => $prevWk['class_id'],
            'status' => $prevWk['status'],
        ];
        $linkedClass = null;
        if (!empty($prevWk['class_id'])) {
            $cStmt = $pdo->prepare('SELECT `id`, `name`, `homeroom_teacher` FROM `classes` WHERE `id` = ? LIMIT 1');
            $cStmt->execute([$prevWk['class_id']]);
            $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
            if ($cRow) {
                $linkedClass = ['id' => $cRow['id'], 'homeroomTeacher' => $cRow['homeroom_teacher']];
            }
        }
        sksdArchiveDeletedItem(
            'homeroom-teacher',
            'Wali Kelas',
            (string)$prevWk['name'],
            'NIP ' . (string)($prevWk['nip'] ?? '-') . ' · Mapel ' . (string)($prevWk['subject_specialty'] ?? 'Umum'),
            1,
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            ['teacher' => $teacherObj, 'linkedClass' => $linkedClass]
        );
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM `homeroom_teachers` WHERE `id` = ?')->execute([$id]);
        if (!empty($prevWk['class_id'])) {
            $pdo->prepare("UPDATE `classes` SET `homeroom_teacher` = '' WHERE `id` = ? AND `homeroom_teacher` = ?")
                ->execute([$prevWk['class_id'], $prevWk['name']]);
        }
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'homeroom_delete_all' && $method === 'POST') {
        $requireAdmin();
        $allTeachers = $pdo->query('SELECT * FROM `homeroom_teachers`')->fetchAll(PDO::FETCH_ASSOC);
        $count = count($allTeachers);
        if ($count > 0) {
            $teachersFormatted = array_map(static fn (array $r): array => [
                'id' => $r['id'],
                'nip' => $r['nip'],
                'name' => $r['name'],
                'subjectSpecialty' => $r['subject_specialty'],
                'phone' => $r['phone'],
                'email' => $r['email'],
                'classId' => $r['class_id'],
                'status' => $r['status'],
            ], $allTeachers);
            $prevLinks = [];
            $clsRows = $pdo->query("SELECT `id`, `homeroom_teacher` FROM `classes` WHERE `homeroom_teacher` IS NOT NULL AND `homeroom_teacher` != ''")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($clsRows as $cr) {
                $prevLinks[] = ['classId' => $cr['id'], 'homeroomTeacher' => $cr['homeroom_teacher']];
            }
            sksdArchiveDeletedItem(
                'homeroom-teacher-bulk',
                'Wali Kelas',
                "Semua Data Wali Kelas ({$count} data)",
                'Penghapusan massal seluruh daftar wali kelas',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['teachers' => $teachersFormatted, 'previousClassLinks' => $prevLinks]
            );
        }
        $pdo->exec('DELETE FROM `homeroom_teachers`');
        $pdo->exec("UPDATE `classes` SET `homeroom_teacher` = ''");
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'homeroom_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor wali kelas kosong.'], 400);
        }
        $created = 0;
        $updated = 0;
        $pdo->beginTransaction();
        foreach ($records as $inc) {
            $name = trim((string)($inc['name'] ?? ''));
            if ($name === '') continue;
            $nip = trim((string)($inc['nip'] ?? '-')) ?: '-';
            $classId = trim((string)($inc['classId'] ?? ''));
            $status = ($inc['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
            $find = $pdo->prepare('SELECT * FROM `homeroom_teachers` WHERE (? != "-" AND LOWER(TRIM(`nip`)) = LOWER(?)) OR LOWER(TRIM(`name`)) = LOWER(?) LIMIT 1');
            $find->execute([$nip, $nip, $name]);
            $existing = $find->fetch();
            $targetId = $existing ? $existing['id'] : uid('wk');
            if ($classId !== '') {
                $pdo->prepare("UPDATE `homeroom_teachers` SET `class_id` = '' WHERE `id` != ? AND `class_id` = ?")->execute([$targetId, $classId]);
                $pdo->prepare('UPDATE `classes` SET `homeroom_teacher` = ? WHERE `id` = ?')->execute([$name, $classId]);
            }
            $finalClassId = $classId !== '' ? $classId : ($existing['class_id'] ?? '');
            if ($existing) {
                $pdo->prepare('UPDATE `homeroom_teachers` SET `nip`=?, `name`=?, `subject_specialty`=?, `phone`=?, `email`=?, `class_id`=?, `status`=? WHERE `id`=?')
                    ->execute([$nip, $name, trim((string)($inc['subjectSpecialty'] ?? 'Umum')) ?: 'Umum', trim((string)($inc['phone'] ?? '-')) ?: '-', trim((string)($inc['email'] ?? '-')) ?: '-', $finalClassId, $status, $targetId]);
                $updated++;
            } else {
                $pdo->prepare('INSERT INTO `homeroom_teachers` (`id`,`nip`,`name`,`subject_specialty`,`phone`,`email`,`class_id`,`status`) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$targetId, $nip, $name, trim((string)($inc['subjectSpecialty'] ?? 'Umum')) ?: 'Umum', trim((string)($inc['phone'] ?? '-')) ?: '-', trim((string)($inc['email'] ?? '-')) ?: '-', $finalClassId, $status]);
                $created++;
            }
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    // --- DATA KELAS ---
    if ($action === 'classes_create' && $method === 'POST') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama kelas wajib diisi.'], 400);
        $id = uid('cls');
        $pdo->prepare(
            'INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $name,
            trim((string)($body['gradeLevel'] ?? 'Kelas X')) ?: 'Kelas X',
            trim((string)($body['homeroomTeacher'] ?? '')),
            trim((string)($body['academicYear'] ?? '2026/2027')) ?: '2026/2027',
            max(1, (int)($body['capacity'] ?? 32)),
        ]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'classes_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor kelas kosong atau tidak valid.'], 400);
        }
        $created = 0;
        $updated = 0;
        $pdo->beginTransaction();
        $findStmt = $pdo->prepare('SELECT * FROM `classes` WHERE LOWER(TRIM(`name`)) = LOWER(?) AND LOWER(TRIM(`academic_year`)) = LOWER(?) LIMIT 1');
        $updStmt = $pdo->prepare('UPDATE `classes` SET `name` = ?, `grade_level` = ?, `homeroom_teacher` = ?, `academic_year` = ?, `capacity` = ? WHERE `id` = ?');
        $insStmt = $pdo->prepare('INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $name = trim((string)($inc['name'] ?? ''));
            if ($name === '') continue;
            $gradeLevel = trim((string)($inc['gradeLevel'] ?? 'Kelas X')) ?: 'Kelas X';
            $academicYear = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
            $capRaw = (int)round((float)($inc['capacity'] ?? 32));
            $capacity = $capRaw > 0 ? min(60, max(1, $capRaw)) : 32;
            $incTeacher = array_key_exists('homeroomTeacher', $inc) ? trim((string)$inc['homeroomTeacher']) : null;

            $findStmt->execute([preg_replace('/\s+/', ' ', $name), preg_replace('/\s+/', ' ', $academicYear)]);
            $existing = $findStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $finalTeacher = ($incTeacher !== null && $incTeacher !== '') ? $incTeacher : (string)($existing['homeroom_teacher'] ?? '');
                $updStmt->execute([$name, $gradeLevel, $finalTeacher, $academicYear, $capacity, $existing['id']]);
                $updated++;
            } else {
                $insStmt->execute([uid('cls'), $name, $gradeLevel, $incTeacher ?? '', $academicYear, $capacity]);
                $created++;
            }
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    if ($action === 'classes_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Nama kelas wajib diisi.'], 400);
        $pdo->prepare(
            'UPDATE `classes` SET `name` = ?, `grade_level` = ?, `homeroom_teacher` = ?, `academic_year` = ?, `capacity` = ? WHERE `id` = ?'
        )->execute([
            $name,
            trim((string)($body['gradeLevel'] ?? 'Kelas X')),
            trim((string)($body['homeroomTeacher'] ?? '')),
            trim((string)($body['academicYear'] ?? '2026/2027')),
            max(1, (int)($body['capacity'] ?? 32)),
            $id,
        ]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'classes_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $cStmt = $pdo->prepare('SELECT * FROM `classes` WHERE `id` = ? LIMIT 1');
        $cStmt->execute([$id]);
        $clsRow = $cStmt->fetch(PDO::FETCH_ASSOC);
        if (!$clsRow) {
            jsonResponse(['error' => 'Kelas tidak ditemukan.'], 404);
        }
        $snapSections = SchoolRepository::getStateForSections(['students', 'absences', 'fullAttendance', 'truancies', 'grades', 'katrolConfigs', 'disciplineRecords', 'stsScores', 'stsAttendance', 'semesterScores', 'tkaScores', 'homeroomTeachers', 'users']);
        $clsStudents = array_values(array_filter($snapSections['students'], static fn (array $s): bool => ($s['classId'] ?? '') === $id));
        $clsAbsences = array_values(array_filter($snapSections['absences'], static fn (array $a): bool => ($a['classId'] ?? '') === $id));
        $clsFull = array_values(array_filter($snapSections['fullAttendance'], static fn (array $f): bool => ($f['classId'] ?? '') === $id));
        $clsTruancies = array_values(array_filter($snapSections['truancies'], static fn (array $t): bool => ($t['classId'] ?? '') === $id));
        $clsGrades = array_values(array_filter($snapSections['grades'], static fn (array $g): bool => ($g['classId'] ?? '') === $id));
        $clsKatrol = array_values(array_filter($snapSections['katrolConfigs'], static fn (array $k): bool => ($k['classId'] ?? '') === $id));
        $clsDisc = array_values(array_filter($snapSections['disciplineRecords'], static fn (array $d): bool => ($d['classId'] ?? '') === $id));
        $clsStsScores = array_values(array_filter($snapSections['stsScores'], static fn (array $r): bool => ($r['classId'] ?? '') === $id));
        $clsStsAtt = array_values(array_filter($snapSections['stsAttendance'], static fn (array $a): bool => ($a['classId'] ?? '') === $id));
        $clsSemScores = array_values(array_filter($snapSections['semesterScores'], static fn (array $r): bool => ($r['classId'] ?? '') === $id));
        $clsTkaScores = array_values(array_filter($snapSections['tkaScores'], static fn (array $t): bool => ($t['classId'] ?? '') === $id));
        $wkIds = array_values(array_map(static fn (array $t): string => (string)$t['id'], array_filter($snapSections['homeroomTeachers'], static fn (array $t): bool => ($t['classId'] ?? '') === $id)));
        $uLinks = [];
        foreach ($snapSections['users'] as $u) {
            if (($u['classId'] ?? '') === $id) {
                $uLinks[] = ['userId' => $u['id'], 'classId' => $u['classId'] ?? null, 'studentId' => $u['studentId'] ?? null];
            }
        }
        sksdArchiveDeletedItem(
            'class',
            'Data Kelas',
            'Kelas ' . (string)$clsRow['name'],
            (string)$clsRow['grade_level'] . ' · ' . count($clsStudents) . ' siswa & ' . (count($clsAbsences) + count($clsGrades) + count($clsTruancies)) . ' catatan akademik',
            1 + count($clsStudents),
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            [
                'cls' => [
                    'id' => $clsRow['id'],
                    'name' => $clsRow['name'],
                    'gradeLevel' => $clsRow['grade_level'],
                    'homeroomTeacher' => $clsRow['homeroom_teacher'],
                    'academicYear' => $clsRow['academic_year'],
                    'capacity' => (int)$clsRow['capacity'],
                ],
                'students' => $clsStudents,
                'absences' => $clsAbsences,
                'fullAttendance' => $clsFull,
                'truancies' => $clsTruancies,
                'grades' => $clsGrades,
                'katrolConfigs' => $clsKatrol,
                'disciplineRecords' => $clsDisc,
                'stsScores' => $clsStsScores,
                'stsAttendance' => $clsStsAtt,
                'semesterScores' => $clsSemScores,
                'tkaScores' => $clsTkaScores,
                'homeroomTeacherIds' => $wkIds,
                'userLinks' => $uLinks,
            ]
        );
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM `classes` WHERE `id` = ?')->execute([$id]);
        $pdo->prepare("UPDATE `homeroom_teachers` SET `class_id` = '' WHERE `class_id` = ?")->execute([$id]);
        $pdo->prepare('UPDATE `users` SET `class_id` = NULL, `student_id` = NULL WHERE `class_id` = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM `katrol_configs` WHERE `class_id` = ?')->execute([$id]);
        foreach (['students', 'absences', 'full_attendance', 'grades', 'discipline_records', 'sts_scores', 'sts_attendance'] as $tbl) {
            $pdo->prepare("DELETE FROM `{$tbl}` WHERE `class_id` = ?")->execute([$id]);
        }
        try {
            $pdo->prepare('DELETE FROM `truancies` WHERE `class_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore if truancies table not yet migrated
        }
        try {
            $pdo->prepare('DELETE FROM `semester_scores` WHERE `class_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore if semester_scores table not yet migrated
        }
        try {
            $pdo->prepare('DELETE FROM `tka_scores` WHERE `class_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore if tka_scores table not yet migrated
        }
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'classes_delete_all' && $method === 'POST') {
        $requireAdmin();
        $snapSections = SchoolRepository::getStateForSections(['classes', 'students', 'absences', 'fullAttendance', 'truancies', 'grades', 'katrolConfigs', 'disciplineRecords', 'stsScores', 'stsAttendance', 'semesterScores', 'tkaScores', 'homeroomTeachers', 'users']);
        $count = count($snapSections['classes']);
        if ($count > 0) {
            $wkLinks = [];
            foreach ($snapSections['homeroomTeachers'] as $t) {
                if (!empty($t['classId'])) {
                    $wkLinks[] = ['teacherId' => $t['id'], 'classId' => $t['classId']];
                }
            }
            $uLinks = [];
            foreach ($snapSections['users'] as $u) {
                if (!empty($u['classId']) || !empty($u['studentId'])) {
                    $uLinks[] = ['userId' => $u['id'], 'classId' => $u['classId'] ?? null, 'studentId' => $u['studentId'] ?? null];
                }
            }
            sksdArchiveDeletedItem(
                'class-bulk',
                'Data Kelas',
                "Semua Data Kelas ({$count} kelas)",
                'Beserta ' . count($snapSections['students']) . ' siswa & seluruh catatan kelas terkait',
                $count + count($snapSections['students']),
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                [
                    'classes' => $snapSections['classes'],
                    'students' => $snapSections['students'],
                    'absences' => $snapSections['absences'],
                    'fullAttendance' => $snapSections['fullAttendance'],
                    'truancies' => $snapSections['truancies'],
                    'grades' => $snapSections['grades'],
                    'katrolConfigs' => $snapSections['katrolConfigs'],
                    'disciplineRecords' => $snapSections['disciplineRecords'],
                    'stsScores' => $snapSections['stsScores'],
                    'stsAttendance' => $snapSections['stsAttendance'],
                    'semesterScores' => $snapSections['semesterScores'],
                    'tkaScores' => $snapSections['tkaScores'],
                    'homeroomTeacherLinks' => $wkLinks,
                    'userLinks' => $uLinks,
                ]
            );
        }
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM `classes`');
        $pdo->exec("UPDATE `homeroom_teachers` SET `class_id` = ''");
        $pdo->exec('UPDATE `users` SET `class_id` = NULL, `student_id` = NULL');
        $pdo->exec('DELETE FROM `katrol_configs`');
        foreach (['students', 'absences', 'full_attendance', 'grades', 'discipline_records', 'sts_scores', 'sts_attendance'] as $tbl) {
            $pdo->exec("DELETE FROM `{$tbl}`");
        }
        try {
            $pdo->exec('DELETE FROM `truancies`');
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec('DELETE FROM `semester_scores`');
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec('DELETE FROM `tka_scores`');
        } catch (Throwable $e) {
            // ignore
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- DATA SISWA ---
    if ($action === 'students_create' && $method === 'POST') {
        $requireStaff();
        $nis = trim((string)($body['nis'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($nis === '' || $name === '' || $classId === '') {
            jsonResponse(['error' => 'NIS, nama siswa, dan kelas wajib diisi.'], 400);
        }
        $id = uid('stu');
        $gender = ($body['gender'] ?? 'L') === 'P' ? 'P' : 'L';
        $status = in_array($body['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $body['status'] : 'Aktif';
        $pdo->prepare(
            'INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id, $nis, trim((string)($body['nisn'] ?? '')), $name, $classId, $gender,
            trim((string)($body['parentPhone'] ?? '-')) ?: '-', $status,
        ]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'students_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $nis = trim((string)($body['nis'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($id === '' || $nis === '' || $name === '' || $classId === '') {
            jsonResponse(['error' => 'Data siswa tidak lengkap.'], 400);
        }
        $gender = ($body['gender'] ?? 'L') === 'P' ? 'P' : 'L';
        $status = in_array($body['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $body['status'] : 'Aktif';
        $pdo->prepare(
            'UPDATE `students` SET `nis`=?, `nisn`=?, `name`=?, `class_id`=?, `gender`=?, `parent_phone`=?, `status`=? WHERE `id`=?'
        )->execute([
            $nis, trim((string)($body['nisn'] ?? '')), $name, $classId, $gender,
            trim((string)($body['parentPhone'] ?? '-')) ?: '-', $status, $id,
        ]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'students_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $sStmt = $pdo->prepare('SELECT * FROM `students` WHERE `id` = ? LIMIT 1');
        $sStmt->execute([$id]);
        $stuRow = $sStmt->fetch(PDO::FETCH_ASSOC);
        if (!$stuRow) {
            jsonResponse(['error' => 'Siswa tidak ditemukan.'], 404);
        }
        $snapSections = SchoolRepository::getStateForSections(['absences', 'truancies', 'grades', 'disciplineRecords', 'stsScores', 'stsAttendance', 'semesterScores', 'tkaScores', 'users']);
        $stuAbsences = array_values(array_filter($snapSections['absences'], static fn (array $a): bool => ($a['studentId'] ?? '') === $id));
        $stuTruancies = array_values(array_filter($snapSections['truancies'], static fn (array $t): bool => ($t['studentId'] ?? '') === $id));
        $stuGrades = array_values(array_filter($snapSections['grades'], static fn (array $g): bool => ($g['studentId'] ?? '') === $id));
        $stuDisc = array_values(array_filter($snapSections['disciplineRecords'], static fn (array $d): bool => ($d['studentId'] ?? '') === $id));
        $stuStsScores = array_values(array_filter($snapSections['stsScores'], static fn (array $r): bool => ($r['studentId'] ?? '') === $id));
        $stuStsAtt = array_values(array_filter($snapSections['stsAttendance'], static fn (array $a): bool => ($a['studentId'] ?? '') === $id));
        $stuSemScores = array_values(array_filter($snapSections['semesterScores'], static fn (array $r): bool => ($r['studentId'] ?? '') === $id));
        $stuTkaScores = array_values(array_filter($snapSections['tkaScores'], static fn (array $t): bool => ($t['studentId'] ?? '') === $id));
        $userIds = array_values(array_map(static fn (array $u): string => (string)$u['id'], array_filter($snapSections['users'], static fn (array $u): bool => ($u['studentId'] ?? '') === $id)));
        sksdArchiveDeletedItem(
            'student',
            'Data Siswa',
            (string)$stuRow['name'] . ' (' . (string)$stuRow['nis'] . ')',
            'Beserta ' . count($stuAbsences) . ' absensi, ' . count($stuTruancies) . ' catatan mbolos, ' . count($stuGrades) . ' nilai, dan catatan terkait',
            1,
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            [
                'student' => [
                    'id' => $stuRow['id'],
                    'nis' => $stuRow['nis'],
                    'nisn' => $stuRow['nisn'],
                    'name' => $stuRow['name'],
                    'classId' => $stuRow['class_id'],
                    'gender' => $stuRow['gender'],
                    'parentPhone' => $stuRow['parent_phone'],
                    'status' => $stuRow['status'],
                ],
                'absences' => $stuAbsences,
                'truancies' => $stuTruancies,
                'grades' => $stuGrades,
                'disciplineRecords' => $stuDisc,
                'stsScores' => $stuStsScores,
                'stsAttendance' => $stuStsAtt,
                'semesterScores' => $stuSemScores,
                'tkaScores' => $stuTkaScores,
                'userIds' => $userIds,
            ]
        );
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM `students` WHERE `id` = ?')->execute([$id]);
        $pdo->prepare('UPDATE `users` SET `student_id` = NULL WHERE `student_id` = ?')->execute([$id]);
        foreach (['absences', 'grades', 'discipline_records', 'sts_scores', 'sts_attendance'] as $tbl) {
            $pdo->prepare("DELETE FROM `{$tbl}` WHERE `student_id` = ?")->execute([$id]);
        }
        try {
            $pdo->prepare('DELETE FROM `truancies` WHERE `student_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->prepare('DELETE FROM `semester_scores` WHERE `student_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->prepare('DELETE FROM `tka_scores` WHERE `student_id` = ?')->execute([$id]);
        } catch (Throwable $e) {
            // ignore
        }
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'students_delete_all' && $method === 'POST') {
        $requireAdmin();
        $snapSections = SchoolRepository::getStateForSections(['students', 'absences', 'truancies', 'grades', 'disciplineRecords', 'stsScores', 'stsAttendance', 'semesterScores', 'tkaScores', 'users']);
        $count = count($snapSections['students']);
        if ($count > 0) {
            $uLinks = [];
            foreach ($snapSections['users'] as $u) {
                if (!empty($u['studentId'])) {
                    $uLinks[] = ['userId' => $u['id'], 'studentId' => $u['studentId']];
                }
            }
            sksdArchiveDeletedItem(
                'student-bulk',
                'Data Siswa',
                "Semua Data Siswa ({$count} siswa)",
                'Beserta seluruh absensi, nilai, poin kedisiplinan, dan STS siswa',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                [
                    'students' => $snapSections['students'],
                    'absences' => $snapSections['absences'],
                    'truancies' => $snapSections['truancies'],
                    'grades' => $snapSections['grades'],
                    'disciplineRecords' => $snapSections['disciplineRecords'],
                    'stsScores' => $snapSections['stsScores'],
                    'stsAttendance' => $snapSections['stsAttendance'],
                    'semesterScores' => $snapSections['semesterScores'],
                    'tkaScores' => $snapSections['tkaScores'],
                    'userLinks' => $uLinks,
                ]
            );
        }
        $pdo->beginTransaction();
        $pdo->exec('UPDATE `users` SET `student_id` = NULL');
        foreach (['students', 'absences', 'grades', 'discipline_records', 'sts_scores', 'sts_attendance'] as $tbl) {
            $pdo->exec("DELETE FROM `{$tbl}`");
        }
        try {
            $pdo->exec('DELETE FROM `truancies`');
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec('DELETE FROM `semester_scores`');
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $pdo->exec('DELETE FROM `tka_scores`');
        } catch (Throwable $e) {
            // ignore
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'students_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor siswa kosong.'], 400);
        }
        $classIds = $pdo->query('SELECT `id` FROM `classes`')->fetchAll(PDO::FETCH_COLUMN);
        $created = 0;
        $updated = 0;
        $pdo->beginTransaction();
        foreach ($records as $inc) {
            $nis = trim((string)($inc['nis'] ?? ''));
            $name = trim((string)($inc['name'] ?? ''));
            $classId = trim((string)($inc['classId'] ?? ''));
            if ($nis === '' || $name === '' || !in_array($classId, $classIds, true)) continue;
            $nisn = trim((string)($inc['nisn'] ?? ''));
            $gender = ($inc['gender'] ?? 'L') === 'P' ? 'P' : 'L';
            $status = in_array($inc['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $inc['status'] : 'Aktif';
            $phone = trim((string)($inc['parentPhone'] ?? '-')) ?: '-';

            $find = $pdo->prepare('SELECT `id` FROM `students` WHERE LOWER(TRIM(`nis`)) = LOWER(?) LIMIT 1');
            $find->execute([$nis]);
            $exId = $find->fetchColumn();
            if ($exId) {
                $pdo->prepare('UPDATE `students` SET `nis`=?, `nisn`=?, `name`=?, `class_id`=?, `gender`=?, `parent_phone`=?, `status`=? WHERE `id`=?')
                    ->execute([$nis, $nisn, $name, $classId, $gender, $phone, $status, $exId]);
                $updated++;
            } else {
                $pdo->prepare('INSERT INTO `students` (`id`,`nis`,`nisn`,`name`,`class_id`,`gender`,`parent_phone`,`status`) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([uid('stu'), $nis, $nisn, $name, $classId, $gender, $phone, $status]);
                $created++;
            }
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    // --- ABSENSI: SAKIT / IZIN / ALPHA ---
    if ($action === 'absences_create' && $method === 'POST') {
        $requireStaff();
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $studentId = trim((string)($body['studentId'] ?? ''));
        $status = (string)($body['status'] ?? '');
        $note = trim((string)($body['note'] ?? ''));
        $replaceId = trim((string)($body['replaceId'] ?? ''));
        if ($date === '' || $classId === '' || $studentId === '' || !in_array($status, ['Sakit', 'Izin', 'Alpha'], true)) {
            jsonResponse(['error' => 'Data absensi tidak valid. Status harus Sakit, Izin, atau Alpha.'], 400);
        }
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM `full_attendance` WHERE `class_id` = ? AND `date` = ?')->execute([$classId, $date]);
        $find = $pdo->prepare('SELECT `id` FROM `absences` WHERE (`id` = ? AND ? != "") OR (`student_id` = ? AND `date` = ?) LIMIT 1');
        $find->execute([$replaceId, $replaceId, $studentId, $date]);
        $preservedId = (string)($find->fetchColumn() ?: uid('abs'));
        $pdo->prepare('DELETE FROM `absences` WHERE (`id` = ? AND ? != "") OR (`student_id` = ? AND `date` = ?)')
            ->execute([$replaceId, $replaceId, $studentId, $date]);
        $pdo->prepare('INSERT INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$preservedId, $date, $classId, $studentId, $status, $note, nowIso()]);
        $pdo->commit();
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'absences_delete' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') {
            jsonResponse(['error' => 'ID catatan ketidakhadiran tidak ditemukan.'], 400);
        }
        $aStmt = $pdo->prepare('SELECT * FROM `absences` WHERE `id` = ? LIMIT 1');
        $aStmt->execute([$id]);
        $absRow = $aStmt->fetch(PDO::FETCH_ASSOC);
        if ($absRow) {
            $stStmt = $pdo->prepare('SELECT `name` FROM `students` WHERE `id` = ? LIMIT 1');
            $stStmt->execute([$absRow['student_id']]);
            $stuName = (string)($stStmt->fetchColumn() ?: 'Siswa');
            sksdArchiveDeletedItem(
                'absence',
                'Absensi Siswa',
                $stuName . ' — ' . (string)$absRow['status'] . ' (' . (string)$absRow['date'] . ')',
                (string)($absRow['note'] ?: 'Tanpa keterangan'),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['absence' => [
                    'id' => $absRow['id'],
                    'date' => $absRow['date'],
                    'classId' => $absRow['class_id'],
                    'studentId' => $absRow['student_id'],
                    'status' => $absRow['status'],
                    'note' => $absRow['note'],
                    'createdAt' => $absRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `absences` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'absences_delete_all' && $method === 'POST') {
        $requireAdmin();
        $absList = SchoolRepository::getStateForSections(['absences'])['absences'];
        $count = count($absList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'absence-bulk',
                'Absensi Siswa',
                "Semua Ketidakhadiran ({$count} catatan)",
                'Penghapusan massal seluruh log ketidakhadiran Sakit / Izin / Alpha',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['absences' => $absList]
            );
        }
        $pdo->exec('DELETE FROM `absences`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- ABSENSI: KELAS MASUK SEMUA ---
    if ($action === 'full_attendance_create' && $method === 'POST') {
        $requireStaff();
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $replaceId = trim((string)($body['replaceId'] ?? ''));
        if ($date === '' || $classId === '') {
            jsonResponse(['error' => 'Tanggal dan kelas wajib diisi.'], 400);
        }
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM `absences` WHERE `class_id` = ? AND `date` = ?')->execute([$classId, $date]);
        $totStmt = $pdo->prepare("SELECT COUNT(*) FROM `students` WHERE `class_id` = ? AND `status` = 'Aktif'");
        $totStmt->execute([$classId]);
        $totalStudents = (int)$totStmt->fetchColumn();

        $clsStmt = $pdo->prepare('SELECT `homeroom_teacher` FROM `classes` WHERE `id` = ?');
        $clsStmt->execute([$classId]);
        $homeroomTeacher = (string)($clsStmt->fetchColumn() ?: 'Guru Piket');

        $find = $pdo->prepare('SELECT `id` FROM `full_attendance` WHERE (`id` = ? AND ? != "") OR (`class_id` = ? AND `date` = ?) LIMIT 1');
        $find->execute([$replaceId, $replaceId, $classId, $date]);
        $preservedId = (string)($find->fetchColumn() ?: uid('full'));
        $pdo->prepare('DELETE FROM `full_attendance` WHERE (`id` = ? AND ? != "") OR (`class_id` = ? AND `date` = ?)')
            ->execute([$replaceId, $replaceId, $classId, $date]);

        $note = trim((string)($body['note'] ?? 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)'));
        $recordedBy = trim((string)($body['recordedBy'] ?? '')) ?: $homeroomTeacher;
        $pdo->prepare('INSERT INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$preservedId, $date, $classId, $totalStudents, $note, $recordedBy, nowIso()]);
        $pdo->commit();
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'full_attendance_delete' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') {
            jsonResponse(['error' => 'ID data kelas masuk semua tidak ditemukan.'], 400);
        }
        $fStmt = $pdo->prepare('SELECT * FROM `full_attendance` WHERE `id` = ? LIMIT 1');
        $fStmt->execute([$id]);
        $fRow = $fStmt->fetch(PDO::FETCH_ASSOC);
        if ($fRow) {
            $cStmt = $pdo->prepare('SELECT `name` FROM `classes` WHERE `id` = ? LIMIT 1');
            $cStmt->execute([$fRow['class_id']]);
            $clsName = (string)($cStmt->fetchColumn() ?: 'Kelas');
            sksdArchiveDeletedItem(
                'full-attendance',
                'Kelas Masuk Semua',
                'Nihil Absen ' . $clsName . ' (' . (string)$fRow['date'] . ')',
                (string)($fRow['note'] ?: '100% hadir'),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['record' => [
                    'id' => $fRow['id'],
                    'date' => $fRow['date'],
                    'classId' => $fRow['class_id'],
                    'totalStudents' => (int)$fRow['total_students'],
                    'note' => $fRow['note'],
                    'recordedBy' => $fRow['recorded_by'],
                    'createdAt' => $fRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `full_attendance` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'full_attendance_delete_all' && $method === 'POST') {
        $requireAdmin();
        $fullList = SchoolRepository::getStateForSections(['fullAttendance'])['fullAttendance'];
        $count = count($fullList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'full-attendance-bulk',
                'Kelas Masuk Semua',
                "Semua Data Kelas Masuk Semua ({$count} catatan)",
                'Penghapusan massal arsip kelas nihil ketidakhadiran',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['records' => $fullList]
            );
        }
        $pdo->exec('DELETE FROM `full_attendance`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- ABSENSI: SISWA MBOLOS ---
    if ($action === 'truancies_create' && $method === 'POST') {
        $requireStaff();
        ensureMysqlTruanciesTable($pdo);
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $studentId = trim((string)($body['studentId'] ?? ''));
        $hourSlot = trim((string)($body['hourSlot'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $note = trim((string)($body['note'] ?? ''));
        $recordedBy = trim((string)($body['recordedBy'] ?? '')) ?: (string)($me['name'] ?? $me['username'] ?? 'Guru Piket');
        $replaceId = trim((string)($body['replaceId'] ?? ''));
        if ($date === '' || $classId === '' || $studentId === '' || $hourSlot === '') {
            jsonResponse(['error' => 'Tanggal, kelas, siswa, dan jam pelajaran wajib diisi.'], 400);
        }
        $pdo->beginTransaction();
        $find = $pdo->prepare('SELECT `id` FROM `truancies` WHERE (`id` = ? AND ? != "") OR (`student_id` = ? AND `date` = ? AND LOWER(TRIM(`hour_slot`)) = LOWER(?)) LIMIT 1');
        $find->execute([$replaceId, $replaceId, $studentId, $date, $hourSlot]);
        $preservedId = (string)($find->fetchColumn() ?: uid('trn'));
        $pdo->prepare('DELETE FROM `truancies` WHERE (`id` = ? AND ? != "") OR (`student_id` = ? AND `date` = ? AND LOWER(TRIM(`hour_slot`)) = LOWER(?))')
            ->execute([$replaceId, $replaceId, $studentId, $date, $hourSlot]);
        $pdo->prepare('INSERT INTO `truancies` (`id`, `date`, `class_id`, `student_id`, `hour_slot`, `subject`, `note`, `recorded_by`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$preservedId, $date, $classId, $studentId, $hourSlot, $subject, $note, $recordedBy, nowIso()]);
        $pdo->commit();
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'truancies_delete' && $method === 'POST') {
        $requireStaff();
        ensureMysqlTruanciesTable($pdo);
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') {
            jsonResponse(['error' => 'ID catatan siswa mbolos tidak ditemukan.'], 400);
        }
        $tStmt = $pdo->prepare('SELECT * FROM `truancies` WHERE `id` = ? LIMIT 1');
        $tStmt->execute([$id]);
        $tRow = $tStmt->fetch(PDO::FETCH_ASSOC);
        if ($tRow) {
            $stStmt = $pdo->prepare('SELECT `name` FROM `students` WHERE `id` = ? LIMIT 1');
            $stStmt->execute([$tRow['student_id']]);
            $stuName = (string)($stStmt->fetchColumn() ?: 'Siswa');
            $detail = trim((string)(($tRow['subject'] ?? '') ?: 'Mbolos jam pelajaran')) . (!empty($tRow['note']) ? ' · ' . (string)$tRow['note'] : '');
            sksdArchiveDeletedItem(
                'truancy',
                'Siswa Mbolos',
                $stuName . ' — ' . (string)$tRow['hour_slot'] . ' (' . (string)$tRow['date'] . ')',
                $detail,
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['truancy' => [
                    'id' => $tRow['id'],
                    'date' => $tRow['date'],
                    'classId' => $tRow['class_id'],
                    'studentId' => $tRow['student_id'],
                    'hourSlot' => $tRow['hour_slot'],
                    'subject' => $tRow['subject'] ?? '',
                    'note' => $tRow['note'] ?? '',
                    'recordedBy' => $tRow['recorded_by'] ?? '',
                    'createdAt' => $tRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `truancies` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'truancies_delete_all' && $method === 'POST') {
        $requireAdmin();
        ensureMysqlTruanciesTable($pdo);
        $truancyList = SchoolRepository::getStateForSections(['truancies'])['truancies'];
        $count = count($truancyList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'truancies_bulk',
                'Siswa Mbolos',
                "Semua Catatan Siswa Mbolos ({$count} catatan)",
                'Penghapusan massal seluruh riwayat siswa membolos jam pelajaran',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['truancies' => $truancyList]
            );
        }
        $pdo->exec('DELETE FROM `truancies`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- PENILAIAN GURU & KATROL ---
    if ($action === 'grades_save_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai tidak valid.'], 400);
        $stmt = $pdo->prepare(
            'REPLACE INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $pdo->beginTransaction();
        foreach ($records as $inc) {
            $classId = (string)($inc['classId'] ?? '');
            $subject = (string)($inc['subject'] ?? '');
            $studentId = (string)($inc['studentId'] ?? '');
            if ($classId === '' || $subject === '' || $studentId === '') continue;
            $id = "{$classId}__{$subject}__{$studentId}";
            $tugas = is_array($inc['tugas'] ?? null) ? array_slice($inc['tugas'], 0, 7) : array_fill(0, 7, null);
            $ph = is_array($inc['ph'] ?? null) ? array_slice($inc['ph'], 0, 6) : array_fill(0, 6, null);
            $karakter = (is_array($inc['karakter'] ?? null) && count($inc['karakter']) === 3) ? $inc['karakter'] : [null, null, null];
            $sts = (isset($inc['sts']) && $inc['sts'] !== '' && $inc['sts'] !== null) ? (int)$inc['sts'] : null;
            $sas = (isset($inc['sas']) && $inc['sas'] !== '' && $inc['sas'] !== null) ? (int)$inc['sas'] : null;
            $stmt->execute([
                $id, $studentId, $classId, $subject,
                json_encode($tugas), json_encode($ph), $sts, $sas, json_encode($karakter), nowIso(),
            ]);
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'count' => count($records)]);
    }

    if ($action === 'katrol_save' && $method === 'POST') {
        $requireStaff();
        $classId = (string)($body['classId'] ?? '');
        $subject = (string)($body['subject'] ?? '');
        if ($classId === '' || $subject === '') jsonResponse(['error' => 'Kelas dan mata pelajaran wajib diisi.'], 400);
        $id = "{$classId}__{$subject}";
        $scaleBase = ($body['scaleBase'] ?? 'class') === 'hundred' ? 'hundred' : 'class';
        $pdo->prepare(
            'REPLACE INTO `katrol_configs` (`id`, `class_id`, `subject`, `sts_min`, `sts_max`, `sas_min`, `sas_max`, `scale_base`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id, $classId, $subject,
            (int)($body['stsMin'] ?? 75), (int)($body['stsMax'] ?? 95),
            (int)($body['sasMin'] ?? 75), (int)($body['sasMax'] ?? 96),
            $scaleBase,
        ]);
        jsonResponse(['ok' => true, 'id' => $id]);
    }

    // --- MATERI BELAJAR ---
    $allowedMaterialTypes = ['Modul', 'Ringkasan', 'Video', 'Tautan', 'Tugas / LKPD', 'Video Penjelasan', 'Latihan Soal'];
    $getMaterialColMeta = static function () use ($pdo): array {
        $hasTargetCol = false;
        $maxClassIdLen = 64;
        try {
            $cStmt = $pdo->query("SHOW COLUMNS FROM `materials`");
            if ($cStmt) {
                while ($row = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                    $field = (string)($row['Field'] ?? '');
                    if ($field === 'target_class_ids') {
                        $hasTargetCol = true;
                    } elseif ($field === 'class_id') {
                        $type = (string)($row['Type'] ?? '');
                        if (preg_match('/varchar\((\d+)\)/i', $type, $m)) {
                            $maxClassIdLen = max(32, (int)$m[1]);
                        } elseif (preg_match('/text/i', $type)) {
                            $maxClassIdLen = 65535;
                        }
                    }
                }
                $cStmt->closeCursor();
            }
        } catch (Throwable $e) {
            // Gunakan default aman bila SHOW COLUMNS gagal
        }
        return ['hasTargetCol' => $hasTargetCol, 'maxClassIdLen' => $maxClassIdLen];
    };

    if ($action === 'materials_create' && $method === 'POST') {
        $requireStaff();
        $title = trim((string)($body['title'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($title === '' || $subject === '') jsonResponse(['error' => 'Judul materi dan mata pelajaran wajib diisi.'], 400);
        $id = uid('mat');
        $rawType = (string)($body['type'] ?? 'Modul');
        $type = in_array($rawType, $allowedMaterialTypes, true) ? $rawType : 'Modul';
        $rawUrl = trim((string)($body['resourceUrl'] ?? ''));
        $resourceUrl = normalizeSafeHttpUrl($rawUrl);
        if ($rawUrl !== '' && $resourceUrl === '') {
            jsonResponse(['error' => 'URL harus diawali http:// atau https:// dan berformat valid.'], 400);
        }
        if (in_array($type, ['Video Penjelasan', 'Latihan Soal'], true) && $resourceUrl === '') {
            jsonResponse(['error' => 'URL tautan wajib diisi untuk ' . $type . '.'], 400);
        }
        $targetIds = normalizeMaterialTargetIds($body['classIds'] ?? null, $body['classId'] ?? 'ALL');
        $colMeta = $getMaterialColMeta();
        $joinedClassId = implode(',', $targetIds);
        $dbClassId = strlen($joinedClassId) <= $colMeta['maxClassIdLen'] ? $joinedClassId : $targetIds[0];
        $targetJson = json_encode($targetIds, JSON_UNESCAPED_UNICODE);
        $cover = normalizeMediaUrl((string)($body['coverImage'] ?? ''));
        if ($colMeta['hasTargetCol']) {
            $pdo->prepare(
                'INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `target_class_ids`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $id, $title, $subject, $dbClassId, $targetJson, $type,
                trim((string)($body['summary'] ?? '')),
                trim((string)($body['content'] ?? '')),
                $resourceUrl,
                $cover !== '' ? $cover : null,
                trim((string)($body['authorName'] ?? 'Guru Mata Pelajaran')) ?: 'Guru Mata Pelajaran',
                todayIso(),
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $id, $title, $subject, $dbClassId, $type,
                trim((string)($body['summary'] ?? '')),
                trim((string)($body['content'] ?? '')),
                $resourceUrl,
                $cover !== '' ? $cover : null,
                trim((string)($body['authorName'] ?? 'Guru Mata Pelajaran')) ?: 'Guru Mata Pelajaran',
                todayIso(),
            ]);
        }
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'materials_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $title = trim((string)($body['title'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($id === '' || $title === '' || $subject === '') jsonResponse(['error' => 'Data materi tidak lengkap.'], 400);
        $rawType = (string)($body['type'] ?? 'Modul');
        $type = in_array($rawType, $allowedMaterialTypes, true) ? $rawType : 'Modul';
        $rawUrl = trim((string)($body['resourceUrl'] ?? ''));
        $resourceUrl = normalizeSafeHttpUrl($rawUrl);
        if ($rawUrl !== '' && $resourceUrl === '') {
            jsonResponse(['error' => 'URL harus diawali http:// atau https:// dan berformat valid.'], 400);
        }
        if (in_array($type, ['Video Penjelasan', 'Latihan Soal'], true) && $resourceUrl === '') {
            jsonResponse(['error' => 'URL tautan wajib diisi untuk ' . $type . '.'], 400);
        }
        $targetIds = normalizeMaterialTargetIds($body['classIds'] ?? null, $body['classId'] ?? 'ALL');
        $colMeta = $getMaterialColMeta();
        $joinedClassId = implode(',', $targetIds);
        $dbClassId = strlen($joinedClassId) <= $colMeta['maxClassIdLen'] ? $joinedClassId : $targetIds[0];
        $targetJson = json_encode($targetIds, JSON_UNESCAPED_UNICODE);
        $cover = normalizeMediaUrl((string)($body['coverImage'] ?? ''));
        $authorName = trim((string)($body['authorName'] ?? ''));
        if ($colMeta['hasTargetCol']) {
            if ($authorName !== '') {
                $pdo->prepare(
                    'UPDATE `materials` SET `title`=?, `subject`=?, `class_id`=?, `target_class_ids`=?, `type`=?, `summary`=?, `content`=?, `resource_url`=?, `cover_image`=?, `author_name`=? WHERE `id`=?'
                )->execute([
                    $title, $subject, $dbClassId, $targetJson, $type,
                    trim((string)($body['summary'] ?? '')),
                    trim((string)($body['content'] ?? '')),
                    $resourceUrl,
                    $cover !== '' ? $cover : null,
                    $authorName,
                    $id,
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE `materials` SET `title`=?, `subject`=?, `class_id`=?, `target_class_ids`=?, `type`=?, `summary`=?, `content`=?, `resource_url`=?, `cover_image`=? WHERE `id`=?'
                )->execute([
                    $title, $subject, $dbClassId, $targetJson, $type,
                    trim((string)($body['summary'] ?? '')),
                    trim((string)($body['content'] ?? '')),
                    $resourceUrl,
                    $cover !== '' ? $cover : null,
                    $id,
                ]);
            }
        } else {
            if ($authorName !== '') {
                $pdo->prepare(
                    'UPDATE `materials` SET `title`=?, `subject`=?, `class_id`=?, `type`=?, `summary`=?, `content`=?, `resource_url`=?, `cover_image`=?, `author_name`=? WHERE `id`=?'
                )->execute([
                    $title, $subject, $dbClassId, $type,
                    trim((string)($body['summary'] ?? '')),
                    trim((string)($body['content'] ?? '')),
                    $resourceUrl,
                    $cover !== '' ? $cover : null,
                    $authorName,
                    $id,
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE `materials` SET `title`=?, `subject`=?, `class_id`=?, `type`=?, `summary`=?, `content`=?, `resource_url`=?, `cover_image`=? WHERE `id`=?'
                )->execute([
                    $title, $subject, $dbClassId, $type,
                    trim((string)($body['summary'] ?? '')),
                    trim((string)($body['content'] ?? '')),
                    $resourceUrl,
                    $cover !== '' ? $cover : null,
                    $id,
                ]);
            }
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'materials_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $mStmt = $pdo->prepare('SELECT * FROM `materials` WHERE `id` = ? LIMIT 1');
        $mStmt->execute([$id]);
        $mRow = $mStmt->fetch(PDO::FETCH_ASSOC);
        if ($mRow) {
            $delTargetIds = normalizeMaterialTargetIds($mRow['target_class_ids'] ?? null, $mRow['class_id'] ?? 'ALL');
            sksdArchiveDeletedItem(
                'material',
                'Materi Belajar',
                (string)$mRow['title'],
                (string)$mRow['subject'] . ' · ' . (string)$mRow['type'],
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['material' => [
                    'id' => $mRow['id'],
                    'title' => $mRow['title'],
                    'subject' => $mRow['subject'],
                    'classId' => implode(',', $delTargetIds),
                    'classIds' => $delTargetIds,
                    'type' => $mRow['type'],
                    'summary' => $mRow['summary'],
                    'content' => $mRow['content'],
                    'resourceUrl' => $mRow['resource_url'],
                    'coverImage' => normalizeMediaUrl($mRow['cover_image'] ?: ''),
                    'authorName' => $mRow['author_name'],
                    'publishedAt' => $mRow['published_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `materials` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- RUANG CURHAT ---
    if ($action === 'curhat_create' && $method === 'POST') {
        $message = trim((string)($body['message'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($message === '' || $classId === '') jsonResponse(['error' => 'Isi curhat dan kelas wajib diisi.'], 400);
        $id = uid('cur');
        $isAnon = !empty($body['isAnonymous']) ? 1 : 0;
        $studentName = $isAnon ? 'Siswa Anonim' : (trim((string)($body['studentName'] ?? 'Siswa')) ?: 'Siswa');
        $category = in_array($body['category'] ?? 'Lainnya', ['Akademik', 'Pertemanan', 'Keluarga', 'Motivasi', 'Lainnya'], true) ? $body['category'] : 'Lainnya';
        $mood = in_array($body['mood'] ?? 'Berharap', ['Cemas', 'Sedih', 'Lelah', 'Bingung', 'Berharap'], true) ? $body['mood'] : 'Berharap';
        $pdo->prepare(
            'INSERT INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, "Menunggu", "", "", ?)'
        )->execute([$id, $studentName, $isAnon, $classId, $category, $mood, $message, todayIso()]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'curhat_reply' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $reply = trim((string)($body['teacherReply'] ?? ''));
        $status = in_array($body['status'] ?? '', ['Menunggu', 'Ditanggapi', 'Selesai'], true)
            ? $body['status']
            : ($reply !== '' ? 'Ditanggapi' : 'Menunggu');
        $pdo->prepare('UPDATE `curhat_entries` SET `teacher_reply` = ?, `status` = ?, `replied_at` = ? WHERE `id` = ?')
            ->execute([$reply, $status, $reply !== '' ? todayIso() : '', $id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'curhat_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $cStmt = $pdo->prepare('SELECT * FROM `curhat_entries` WHERE `id` = ? LIMIT 1');
        $cStmt->execute([$id]);
        $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
        if ($cRow) {
            sksdArchiveDeletedItem(
                'curhat',
                'Ruang Curhat',
                (string)$cRow['student_name'] . ' (' . (string)$cRow['category'] . ')',
                mb_substr((string)$cRow['message'], 0, 120),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['entry' => [
                    'id' => $cRow['id'],
                    'studentName' => $cRow['student_name'],
                    'isAnonymous' => (bool)$cRow['is_anonymous'],
                    'classId' => $cRow['class_id'],
                    'category' => $cRow['category'],
                    'mood' => $cRow['mood'],
                    'message' => $cRow['message'],
                    'status' => $cRow['status'],
                    'teacherReply' => $cRow['teacher_reply'],
                    'repliedAt' => $cRow['replied_at'],
                    'createdAt' => $cRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `curhat_entries` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- KEDISIPLINAN: ATURAN & CATATAN ---
    if ($action === 'discipline_rule_create' && $method === 'POST') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        $points = max(0, (int)($body['points'] ?? 0));
        if ($name === '') jsonResponse(['error' => 'Nama pelanggaran dan bobot poin wajib diisi.'], 400);
        $count = (int)$pdo->query('SELECT COUNT(*) FROM `violation_rules`')->fetchColumn();
        $code = trim((string)($body['code'] ?? '')) ?: ('P-' . str_pad((string)($count + 1), 2, '0', STR_PAD_LEFT));
        $cat = in_array($body['category'] ?? 'Ringan', ['Ringan', 'Sedang', 'Berat'], true) ? $body['category'] : 'Ringan';
        $id = uid('rule');
        $pdo->prepare('INSERT INTO `violation_rules` (`id`,`code`,`name`,`category`,`points`,`sanction_guide`) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $code, $name, $cat, $points, trim((string)($body['sanctionGuide'] ?? 'Teguran dan pembinaan wali kelas'))]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'discipline_rules_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor kategori pelanggaran kosong atau tidak valid.'], 400);
        }
        $existingRules = SchoolRepository::getStateForSections(['violationRules'])['violationRules'];
        $existingCodes = [];
        foreach ($existingRules as $er) {
            $cLow = strtolower(trim((string)($er['code'] ?? '')));
            if ($cLow !== '') $existingCodes[$cLow] = true;
        }
        $createdCount = 0;
        $updatedCount = 0;
        $seq = count($existingRules) + 1;

        $insStmt = $pdo->prepare('INSERT INTO `violation_rules` (`id`,`code`,`name`,`category`,`points`,`sanction_guide`) VALUES (?,?,?,?,?,?)');
        $updStmt = $pdo->prepare('UPDATE `violation_rules` SET `code`=?, `name`=?, `category`=?, `points`=?, `sanction_guide`=? WHERE `id`=?');

        $pdo->beginTransaction();
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $cleanName = trim((string)($inc['name'] ?? ''));
            if ($cleanName === '') continue;

            $rawCode = trim((string)($inc['code'] ?? ''));
            $rawCat = strtolower(trim((string)($inc['category'] ?? '')));
            $cleanCategory = str_contains($rawCat, 'berat') ? 'Berat' : (str_contains($rawCat, 'sedang') ? 'Sedang' : 'Ringan');
            $cleanPoints = max(0, (int)round((float)($inc['points'] ?? 0)));
            $cleanSanction = trim((string)($inc['sanctionGuide'] ?? '')) ?: 'Teguran dan pembinaan wali kelas';

            $matchedIdx = -1;
            if ($rawCode !== '') {
                foreach ($existingRules as $idx => $er) {
                    if (strtolower(trim((string)($er['code'] ?? ''))) === strtolower($rawCode)) {
                        $matchedIdx = $idx;
                        break;
                    }
                }
            }
            if ($matchedIdx === -1) {
                foreach ($existingRules as $idx => $er) {
                    if (strtolower(trim((string)($er['name'] ?? ''))) === strtolower($cleanName)) {
                        $matchedIdx = $idx;
                        break;
                    }
                }
            }

            if ($matchedIdx >= 0) {
                $prev = $existingRules[$matchedIdx];
                $finalCode = $rawCode !== '' ? $rawCode : (string)$prev['code'];
                $updStmt->execute([$finalCode, $cleanName, $cleanCategory, $cleanPoints, $cleanSanction, (string)$prev['id']]);
                $existingRules[$matchedIdx] = [
                    'id' => (string)$prev['id'],
                    'code' => $finalCode,
                    'name' => $cleanName,
                    'category' => $cleanCategory,
                    'points' => $cleanPoints,
                    'sanctionGuide' => $cleanSanction,
                ];
                $existingCodes[strtolower($finalCode)] = true;
                $updatedCount++;
            } else {
                $nextCode = $rawCode;
                if ($nextCode === '') {
                    do {
                        $nextCode = 'P-' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
                        $seq++;
                    } while (isset($existingCodes[strtolower($nextCode)]));
                }
                $newId = uid('rule');
                $insStmt->execute([$newId, $nextCode, $cleanName, $cleanCategory, $cleanPoints, $cleanSanction]);
                $existingRules[] = [
                    'id' => $newId,
                    'code' => $nextCode,
                    'name' => $cleanName,
                    'category' => $cleanCategory,
                    'points' => $cleanPoints,
                    'sanctionGuide' => $cleanSanction,
                ];
                $existingCodes[strtolower($nextCode)] = true;
                $createdCount++;
            }
        }
        if ($createdCount === 0 && $updatedCount === 0) {
            $pdo->rollBack();
            jsonResponse(['error' => 'Tidak ada data kategori pelanggaran valid yang dapat diimpor.'], 400);
        }
        $pdo->commit();
        jsonResponse([
            'ok' => true,
            'createdCount' => $createdCount,
            'updatedCount' => $updatedCount,
            'total' => $createdCount + $updatedCount,
        ]);
    }

    if ($action === 'discipline_rule_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Data aturan tidak lengkap.'], 400);
        $cat = in_array($body['category'] ?? 'Ringan', ['Ringan', 'Sedang', 'Berat'], true) ? $body['category'] : 'Ringan';
        $pdo->prepare('UPDATE `violation_rules` SET `code`=?, `name`=?, `category`=?, `points`=?, `sanction_guide`=? WHERE `id`=?')
            ->execute([trim((string)($body['code'] ?? '')), $name, $cat, max(0, (int)($body['points'] ?? 0)), trim((string)($body['sanctionGuide'] ?? '')), $id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_rule_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $rStmt = $pdo->prepare('SELECT * FROM `violation_rules` WHERE `id` = ? LIMIT 1');
        $rStmt->execute([$id]);
        $rRow = $rStmt->fetch(PDO::FETCH_ASSOC);
        if ($rRow) {
            sksdArchiveDeletedItem(
                'violation-rule',
                'Aturan Pelanggaran',
                (string)$rRow['code'] . ' — ' . (string)$rRow['name'],
                'Kategori ' . (string)$rRow['category'] . ' · +' . (int)$rRow['points'] . ' poin',
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['rule' => [
                    'id' => $rRow['id'],
                    'code' => $rRow['code'],
                    'name' => $rRow['name'],
                    'category' => $rRow['category'],
                    'points' => (int)$rRow['points'],
                    'sanctionGuide' => $rRow['sanction_guide'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `violation_rules` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_rules_delete_all' && $method === 'POST') {
        $requireAdmin();
        $rulesList = SchoolRepository::getStateForSections(['violationRules'])['violationRules'];
        $count = count($rulesList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'violation-rule-bulk',
                'Kategori Pelanggaran (Massal)',
                "Hapus Semua Kategori Pelanggaran ({$count} aturan)",
                "{$count} jenis pelanggaran tata tertib dihapus sekaligus",
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['rules' => $rulesList]
            );
        }
        $pdo->exec('DELETE FROM `violation_rules`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'discipline_record_create' && $method === 'POST') {
        $requireStaff();
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $studentId = trim((string)($body['studentId'] ?? ''));
        $ruleId = trim((string)($body['ruleId'] ?? ''));
        if ($date === '' || $classId === '' || $studentId === '') {
            jsonResponse(['error' => 'Tanggal, kelas, dan siswa wajib diisi.'], 400);
        }

        $fStatus = in_array($body['followUpStatus'] ?? '', ['Dalam Pembinaan', 'Selesai'], true)
            ? $body['followUpStatus']
            : 'Belum Ditindak';

        $clsStmt = $pdo->prepare('SELECT `homeroom_teacher` FROM `classes` WHERE `id` = ?');
        $clsStmt->execute([$classId]);
        $homeroom = (string)($clsStmt->fetchColumn() ?: 'Guru Piket');
        $reporter = trim((string)($body['reportedBy'] ?? '')) ?: $homeroom;
        $actionText = trim((string)($body['followUpAction'] ?? ''));
        $descText = trim((string)($body['description'] ?? ''));
        $fDate = $fStatus !== 'Belum Ditindak' ? $date : '';
        $fBy = $fStatus !== 'Belum Ditindak' ? $reporter : '';
        $createdAt = nowIso();

        $rawRuleIds = is_array($body['ruleIds'] ?? null) ? $body['ruleIds'] : [];
        $uniqueRuleIds = [];
        foreach ($rawRuleIds as $rid) {
            $cleanId = trim((string)$rid);
            if ($cleanId !== '' && !in_array($cleanId, $uniqueRuleIds, true)) {
                $uniqueRuleIds[] = $cleanId;
            }
        }

        if (count($uniqueRuleIds) > 0) {
            $placeholders = implode(',', array_fill(0, count($uniqueRuleIds), '?'));
            $ruleStmt = $pdo->prepare("SELECT * FROM `violation_rules` WHERE `id` IN ($placeholders)");
            $ruleStmt->execute($uniqueRuleIds);
            $rulesById = [];
            foreach ($ruleStmt->fetchAll() as $rRow) {
                $rulesById[(string)$rRow['id']] = $rRow;
            }

            $matchedRules = [];
            foreach ($uniqueRuleIds as $rid) {
                if (isset($rulesById[$rid])) {
                    $matchedRules[] = $rulesById[$rid];
                }
            }
            if (count($matchedRules) === 0) {
                jsonResponse(['error' => 'Jenis pelanggaran yang dipilih tidak ditemukan.'], 400);
            }

            $insStmt = $pdo->prepare(
                'INSERT INTO `discipline_records` (`id`,`date`,`class_id`,`student_id`,`rule_id`,`violation_name`,`category`,`points`,`description`,`reported_by`,`follow_up_status`,`follow_up_action`,`follow_up_date`,`follow_up_by`,`follow_up_attachments`,`created_at`)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $createdIds = [];
            $totalPoints = 0;
            foreach ($matchedRules as $rule) {
                $id = uid('disc');
                $pts = max(0, (int)($rule['points'] ?? 0));
                $insStmt->execute([
                    $id,
                    $date,
                    $classId,
                    $studentId,
                    (string)$rule['id'],
                    (string)$rule['name'],
                    (string)$rule['category'],
                    $pts,
                    $descText,
                    $reporter,
                    $fStatus,
                    $actionText,
                    $fDate,
                    $fBy,
                    '[]',
                    $createdAt,
                ]);
                $createdIds[] = $id;
                $totalPoints += $pts;
            }
            jsonResponse([
                'ok' => true,
                'id' => $createdIds[0],
                'ids' => $createdIds,
                'count' => count($createdIds),
                'totalPoints' => $totalPoints,
            ], 201);
        }

        $ruleStmt = $pdo->prepare('SELECT * FROM `violation_rules` WHERE `id` = ?');
        $ruleStmt->execute([$ruleId]);
        $rule = $ruleStmt->fetch();

        $vName = trim((string)($body['violationName'] ?? ($rule['name'] ?? '')));
        if ($vName === '') jsonResponse(['error' => 'Jenis pelanggaran wajib dipilih atau diisi.'], 400);
        $cat = in_array($body['category'] ?? '', ['Ringan', 'Sedang', 'Berat'], true)
            ? $body['category']
            : ($rule['category'] ?? 'Ringan');
        $pts = $rule
            ? max(0, (int)($rule['points'] ?? 0))
            : (($body['points'] ?? '') !== '' ? max(0, (int)$body['points']) : 5);

        $id = uid('disc');
        $pdo->prepare(
            'INSERT INTO `discipline_records` (`id`,`date`,`class_id`,`student_id`,`rule_id`,`violation_name`,`category`,`points`,`description`,`reported_by`,`follow_up_status`,`follow_up_action`,`follow_up_date`,`follow_up_by`,`follow_up_attachments`,`created_at`)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $date, $classId, $studentId, $ruleId ?: ($rule['id'] ?? ''), $vName, $cat, $pts,
            $descText, $reporter, $fStatus, $actionText, $fDate, $fBy, '[]', $createdAt,
        ]);
        jsonResponse(['ok' => true, 'id' => $id, 'count' => 1, 'totalPoints' => $pts], 201);
    }

    if ($action === 'discipline_record_followup' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $fStatus = in_array($body['followUpStatus'] ?? '', ['Belum Ditindak', 'Dalam Pembinaan', 'Selesai'], true)
            ? $body['followUpStatus']
            : 'Belum Ditindak';
        $fAction = trim((string)($body['followUpAction'] ?? ''));
        $fDate = $fStatus === 'Belum Ditindak' ? '' : (trim((string)($body['followUpDate'] ?? '')) ?: todayIso());
        $fBy = $fStatus === 'Belum Ditindak' ? '' : (trim((string)($body['followUpBy'] ?? '')) ?: 'Wali Kelas / Guru BK');
        if (array_key_exists('followUpAttachments', $body)) {
            $atts = sksdSanitizeDisciplineAttachments($body['followUpAttachments'] ?? []);
            $attJson = json_encode($atts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
            $pdo->prepare('UPDATE `discipline_records` SET `follow_up_status`=?, `follow_up_action`=?, `follow_up_date`=?, `follow_up_by`=?, `follow_up_attachments`=? WHERE `id`=?')
                ->execute([$fStatus, $fAction, $fDate, $fBy, $attJson, $id]);
        } else {
            $pdo->prepare('UPDATE `discipline_records` SET `follow_up_status`=?, `follow_up_action`=?, `follow_up_date`=?, `follow_up_by`=? WHERE `id`=?')
                ->execute([$fStatus, $fAction, $fDate, $fBy, $id]);
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_record_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $dStmt = $pdo->prepare('SELECT * FROM `discipline_records` WHERE `id` = ? LIMIT 1');
        $dStmt->execute([$id]);
        $dRow = $dStmt->fetch(PDO::FETCH_ASSOC);
        if ($dRow) {
            $stStmt = $pdo->prepare('SELECT `name` FROM `students` WHERE `id` = ? LIMIT 1');
            $stStmt->execute([$dRow['student_id']]);
            $stuName = (string)($stStmt->fetchColumn() ?: 'Siswa');
            $decodedAtts = json_decode((string)($dRow['follow_up_attachments'] ?? '[]'), true);
            sksdArchiveDeletedItem(
                'discipline-record',
                'Catatan Kedisiplinan',
                $stuName . ' — ' . (string)$dRow['violation_name'],
                (string)$dRow['date'] . ' · +' . (int)$dRow['points'] . ' poin (' . (string)$dRow['category'] . ')',
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['record' => [
                    'id' => $dRow['id'],
                    'date' => $dRow['date'],
                    'classId' => $dRow['class_id'],
                    'studentId' => $dRow['student_id'],
                    'ruleId' => $dRow['rule_id'],
                    'violationName' => $dRow['violation_name'],
                    'category' => $dRow['category'],
                    'points' => (int)$dRow['points'],
                    'description' => $dRow['description'],
                    'reportedBy' => $dRow['reported_by'],
                    'followUpStatus' => $dRow['follow_up_status'],
                    'followUpAction' => $dRow['follow_up_action'],
                    'followUpDate' => $dRow['follow_up_date'],
                    'followUpBy' => $dRow['follow_up_by'],
                    'followUpAttachments' => is_array($decodedAtts) ? $decodedAtts : [],
                    'createdAt' => $dRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `discipline_records` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_records_delete_all' && $method === 'POST') {
        $requireAdmin();
        $recList = SchoolRepository::getStateForSections(['disciplineRecords'])['disciplineRecords'];
        $count = count($recList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'discipline-record-bulk',
                'Catatan Pelanggaran (Massal)',
                "Hapus Semua Daftar Pelanggaran ({$count} catatan)",
                "{$count} catatan pelanggaran siswa dihapus sekaligus",
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['records' => $recList]
            );
        }
        $pdo->exec('DELETE FROM `discipline_records`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- RAPORT STS ---
    if ($action === 'sts_scores_save_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai STS tidak valid.'], 400);

        Database::ensureSchemaColumns($pdo);

        $maxIdLen = 191;
        $maxSubjLen = 191;
        try {
            $colStmt = $pdo->query('SHOW COLUMNS FROM `sts_scores`');
            if ($colStmt) {
                while ($col = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                    $f = (string)($col['Field'] ?? '');
                    $t = (string)($col['Type'] ?? '');
                    if ($f === 'id' && preg_match('/varchar\((\d+)\)/i', $t, $m)) {
                        $maxIdLen = max(16, (int)$m[1]);
                    } elseif ($f === 'subject' && preg_match('/varchar\((\d+)\)/i', $t, $m)) {
                        $maxSubjLen = max(16, (int)$m[1]);
                    }
                }
                $colStmt->closeCursor();
            }
        } catch (Throwable $e) {
            // Gunakan default aman
        }

        $normScore = static function ($v): ?int {
            if ($v === null) return null;
            $str = str_replace(',', '.', trim((string)$v));
            if ($str === '' || !is_numeric($str)) return null;
            return max(0, min(100, (int)round((float)$str)));
        };

        $stmt = $pdo->prepare(
            'REPLACE INTO `sts_scores` (`id`,`student_id`,`class_id`,`academic_year`,`semester`,`subject`,`tp1`,`tp2`,`tp3`,`kkm`,`score`,`competency_note`,`updated_at`)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $delExistingStmt = $pdo->prepare(
            'DELETE FROM `sts_scores` WHERE `student_id` = ? AND `class_id` = ? AND `academic_year` = ? AND `semester` = ? AND `subject` = ?'
        );

        $savedCount = 0;
        $pdo->beginTransaction();
        try {
            foreach ($records as $inc) {
                if (!is_array($inc)) continue;
                $classId = trim((string)($inc['classId'] ?? ''));
                $studentId = trim((string)($inc['studentId'] ?? ''));
                $subject = trim((string)($inc['subject'] ?? ''));
                if ($classId === '' || $studentId === '' || $subject === '') continue;
                if (strlen($subject) > $maxSubjLen) {
                    $subject = function_exists('mb_substr') ? mb_substr($subject, 0, $maxSubjLen) : substr($subject, 0, $maxSubjLen);
                }
                $sem = ($inc['semester'] ?? '') === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
                $ay = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
                $canonicalId = "{$classId}__{$ay}__{$sem}__{$subject}__{$studentId}";
                $dbId = strlen($canonicalId) <= $maxIdLen
                    ? $canonicalId
                    : ('sts_' . substr(sha1($canonicalId), 0, min(40, max(12, $maxIdLen - 4))));
                // Pastikan tidak ada duplikat dengan ID lama maupun ID baru
                $delExistingStmt->execute([$studentId, $classId, $ay, $sem, $subject]);
                $rawKkm = $inc['kkm'] ?? 75;
                $kkmStr = str_replace(',', '.', trim((string)$rawKkm));
                $kkmVal = ($kkmStr !== '' && is_numeric($kkmStr) && (float)$kkmStr > 0)
                    ? max(0, min(100, (int)round((float)$kkmStr)))
                    : 75;
                $stmt->execute([
                    $dbId,
                    $studentId,
                    $classId,
                    $ay,
                    $sem,
                    $subject,
                    $normScore($inc['tp1'] ?? null),
                    $normScore($inc['tp2'] ?? null),
                    $normScore($inc['tp3'] ?? null),
                    $kkmVal,
                    $normScore($inc['score'] ?? null),
                    trim((string)($inc['competencyNote'] ?? '')),
                    nowIso(),
                ]);
                $savedCount++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['error' => 'Gagal menyimpan data nilai STS ke database: ' . $e->getMessage()], 500);
        }
        jsonResponse(['ok' => true, 'count' => $savedCount]);
    }

    if ($action === 'sts_scores_delete_bulk' && $method === 'POST') {
        $requireStaff();
        Database::ensureSchemaColumns($pdo);

        $scope = trim((string)($body['scope'] ?? 'subject'));
        if (!in_array($scope, ['subject', 'class', 'all'], true)) {
            $scope = 'subject';
        }
        $classId = trim((string)($body['classId'] ?? ''));
        $academicYear = trim((string)($body['academicYear'] ?? ''));
        $semester = trim((string)($body['semester'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));

        if ($scope === 'subject' && ($classId === '' || $subject === '')) {
            jsonResponse(['error' => 'Kelas dan mata pelajaran wajib dipilih untuk menghapus data nilai STS.'], 400);
        }
        if ($scope === 'class' && $classId === '') {
            jsonResponse(['error' => 'Kelas wajib dipilih untuk menghapus data nilai STS kelas.'], 400);
        }

        $snapSections = SchoolRepository::getStateForSections(['classes', 'stsScores']);
        $allSts = is_array($snapSections['stsScores'] ?? null) ? $snapSections['stsScores'] : [];
        $matchesTarget = static function (array $r) use ($scope, $classId, $academicYear, $semester, $subject): bool {
            if ($scope === 'all') return true;
            if (trim((string)($r['classId'] ?? '')) !== $classId) return false;
            if ($academicYear !== '' && trim((string)($r['academicYear'] ?? '')) !== $academicYear) return false;
            if ($semester !== '' && trim((string)($r['semester'] ?? '')) !== $semester) return false;
            if ($scope === 'subject' && trim((string)($r['subject'] ?? '')) !== $subject) return false;
            return true;
        };
        $targetRecords = array_values(array_filter($allSts, $matchesTarget));
        $count = count($targetRecords);

        if ($count > 0) {
            $className = $classId;
            if ($classId !== '') {
                foreach (($snapSections['classes'] ?? []) as $c) {
                    if ((string)($c['id'] ?? '') === $classId) {
                        $className = (string)($c['name'] ?? $classId);
                        break;
                    }
                }
            }
            $periodNote = trim(($academicYear !== '' ? $academicYear : '') . ($semester !== '' ? ($academicYear !== '' ? " · {$semester}" : $semester) : ''));
            if ($scope === 'subject') {
                $title = "Hapus Nilai STS {$subject} Kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '') . " ({$count} siswa)";
                $detail = "{$count} catatan nilai STS mata pelajaran {$subject} kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '');
            } elseif ($scope === 'class') {
                $title = "Hapus Semua Nilai STS Kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '') . " ({$count} data)";
                $detail = "{$count} catatan nilai STS seluruh mata pelajaran pada kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '');
            } else {
                $title = "Hapus Semua Data Nilai STS ({$count} data)";
                $detail = "{$count} catatan nilai STS di seluruh kelas, semester, dan mata pelajaran";
            }
            sksdArchiveDeletedItem(
                'sts-scores-bulk',
                'Nilai STS',
                $title,
                $detail,
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['stsScores' => $targetRecords]
            );
        }

        try {
            if ($scope === 'all') {
                $pdo->exec('DELETE FROM `sts_scores`');
            } else {
                $conds = ['`class_id` = ?'];
                $params = [$classId];
                if ($academicYear !== '') {
                    $conds[] = '`academic_year` = ?';
                    $params[] = $academicYear;
                }
                if ($semester !== '') {
                    $conds[] = '`semester` = ?';
                    $params[] = $semester;
                }
                if ($scope === 'subject') {
                    $conds[] = '`subject` = ?';
                    $params[] = $subject;
                }
                $pdo->prepare('DELETE FROM `sts_scores` WHERE ' . implode(' AND ', $conds))->execute($params);
            }
        } catch (Throwable $e) {
            jsonResponse(['error' => 'Gagal menghapus data nilai STS: ' . $e->getMessage()], 500);
        }
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'sts_attendance_save_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data ketidakhadiran STS tidak valid.'], 400);

        Database::ensureSchemaColumns($pdo);

        $maxIdLen = 191;
        try {
            $colStmt = $pdo->query("SHOW COLUMNS FROM `sts_attendance` LIKE 'id'");
            if ($colStmt) {
                $col = $colStmt->fetch(PDO::FETCH_ASSOC);
                if ($col && preg_match('/varchar\((\d+)\)/i', (string)($col['Type'] ?? ''), $m)) {
                    $maxIdLen = max(16, (int)$m[1]);
                }
                $colStmt->closeCursor();
            }
        } catch (Throwable $e) {
            // ignore
        }

        $stmt = $pdo->prepare(
            'REPLACE INTO `sts_attendance` (`id`,`student_id`,`class_id`,`academic_year`,`semester`,`sakit`,`izin`,`alpha`,`homeroom_note`,`updated_at`)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        );
        $delExistingStmt = $pdo->prepare(
            'DELETE FROM `sts_attendance` WHERE `student_id` = ? AND `class_id` = ? AND `academic_year` = ? AND `semester` = ?'
        );

        $savedCount = 0;
        $pdo->beginTransaction();
        try {
            foreach ($records as $inc) {
                if (!is_array($inc)) continue;
                $classId = trim((string)($inc['classId'] ?? ''));
                $studentId = trim((string)($inc['studentId'] ?? ''));
                if ($classId === '' || $studentId === '') continue;
                $sem = ($inc['semester'] ?? '') === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
                $ay = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
                $canonicalId = "{$classId}__{$ay}__{$sem}__{$studentId}";
                $dbId = strlen($canonicalId) <= $maxIdLen
                    ? $canonicalId
                    : ('sta_' . substr(sha1($canonicalId), 0, min(40, max(12, $maxIdLen - 4))));
                $delExistingStmt->execute([$studentId, $classId, $ay, $sem]);
                $stmt->execute([
                    $dbId, $studentId, $classId, $ay, $sem,
                    max(0, (int)($inc['sakit'] ?? 0)),
                    max(0, (int)($inc['izin'] ?? 0)),
                    max(0, (int)($inc['alpha'] ?? 0)),
                    trim((string)($inc['homeroomNote'] ?? '')),
                    nowIso(),
                ]);
                $savedCount++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['error' => 'Gagal menyimpan data ketidakhadiran STS: ' . $e->getMessage()], 500);
        }
        jsonResponse(['ok' => true, 'count' => $savedCount]);
    }

    if ($action === 'sts_settings_save' && $method === 'POST') {
        $requireStaff();
        $existing = SchoolRepository::getStateForSections(['stsSettings'])['stsSettings'];
        $validateStsLogo = static function ($val, string $fallback): ?string {
            if ($val === null) return $fallback;
            if (!is_string($val)) return null;
            $trimmed = trim($val);
            if ($trimmed === '') return '';
            if (
                str_starts_with($trimmed, 'api.php?action=media_drive_file&id=') ||
                str_starts_with($trimmed, '/api/media-library/drive/') ||
                str_starts_with($trimmed, '/sekolahku/api/media-library/drive/') ||
                str_starts_with($trimmed, 'data gambar/') ||
                str_starts_with($trimmed, '/data gambar/') ||
                str_starts_with($trimmed, 'data%20gambar/') ||
                str_starts_with($trimmed, '/data%20gambar/') ||
                str_starts_with($trimmed, 'assets/') ||
                str_starts_with($trimmed, '/assets/') ||
                str_starts_with($trimmed, '/src/assets/') ||
                str_starts_with($trimmed, 'src/assets/') ||
                preg_match('#^https?://#i', $trimmed)
            ) {
                return normalizeMediaUrl($trimmed);
            }
            if (strlen($trimmed) > (int)(1.8 * 1024 * 1024)) {
                return null;
            }
            if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$#', $trimmed)) {
                return null;
            }
            return $trimmed;
        };

        $nextLogoLeft = array_key_exists('logoLeft', $body)
            ? $validateStsLogo($body['logoLeft'], (string)($existing['logoLeft'] ?? ''))
            : (string)($existing['logoLeft'] ?? '');
        $nextLogoRight = array_key_exists('logoRight', $body)
            ? $validateStsLogo($body['logoRight'], (string)($existing['logoRight'] ?? ''))
            : (string)($existing['logoRight'] ?? '');
        if ($nextLogoLeft === null || $nextLogoRight === null) {
            jsonResponse(['error' => 'Logo harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid (maksimal 1,5 MB).'], 400);
        }

        $nextKop = SchoolRepository::normalizeKopLines(
            is_array($body['kopLines'] ?? null) ? $body['kopLines'] : ($existing['kopLines'] ?? null)
        );
        $updated = SchoolRepository::normalizeStsSettings([
            'schoolName' => array_key_exists('schoolName', $body)
                ? (trim((string)$body['schoolName']) ?: ($nextKop['line3']['text'] ?? $existing['schoolName']))
                : ($nextKop['line3']['text'] ?? $existing['schoolName']),
            'schoolAddress' => array_key_exists('schoolAddress', $body)
                ? trim((string)$body['schoolAddress'])
                : ($nextKop['line5']['text'] ?? $existing['schoolAddress']),
            'city' => array_key_exists('city', $body) ? $body['city'] : ($existing['city'] ?? 'Tulungagung'),
            'reportDate' => array_key_exists('reportDate', $body) ? $body['reportDate'] : ($existing['reportDate'] ?? todayIso()),
            'principalName' => array_key_exists('principalName', $body) ? $body['principalName'] : ($existing['principalName'] ?? ''),
            'principalNip' => array_key_exists('principalNip', $body) ? $body['principalNip'] : ($existing['principalNip'] ?? ''),
            'logoLeft' => $nextLogoLeft,
            'logoRight' => $nextLogoRight,
            'showKkm' => array_key_exists('showKkm', $body) ? (bool)$body['showKkm'] : (bool)($existing['showKkm'] ?? true),
            'showDescription' => array_key_exists('showDescription', $body) ? (bool)$body['showDescription'] : (bool)($existing['showDescription'] ?? true),
            'kopLines' => $nextKop,
            'keySubjects' => is_array($body['keySubjects'] ?? null)
                ? $body['keySubjects']
                : ($existing['keySubjects'] ?? SchoolRepository::defaultStsKeySubjects()),
            'semesterSubjectOrder' => is_array($body['semesterSubjectOrder'] ?? null)
                ? $body['semesterSubjectOrder']
                : ($existing['semesterSubjectOrder'] ?? SchoolRepository::defaultSemesterSubjectOrder()),
            'semesterPakClassIds' => is_array($body['semesterPakClassIds'] ?? null)
                ? $body['semesterPakClassIds']
                : ($existing['semesterPakClassIds'] ?? []),
            'printPage' => is_array($body['printPage'] ?? null)
                ? $body['printPage']
                : ($existing['printPage'] ?? SchoolRepository::defaultPrintPageSettings()),
        ]);
        $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
            ->execute(['sts_settings', json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($updated);
    }

    if ($action === 'sts_settings_reset' && $method === 'POST') {
        $requireStaff();
        $defaults = SchoolRepository::defaultStsSettings();
        $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
            ->execute(['sts_settings', json_encode($defaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($defaults);
    }

    if ($action === 'raport_semester_subject_order' && $method === 'POST') {
        $requireStaff();
        $pdo->exec('CREATE TABLE IF NOT EXISTS `app_settings` (`setting_key` varchar(128) NOT NULL, `setting_value` longtext DEFAULT NULL, PRIMARY KEY (`setting_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $existing = SchoolRepository::getStateForSections(['stsSettings'])['stsSettings'];
        $rawOrder = $body['subjectOrder'] ?? ($body['order'] ?? null);
        $existing['semesterSubjectOrder'] = SchoolRepository::normalizeSemesterSubjectOrder(
            is_array($rawOrder) ? $rawOrder : null
        );
        $updated = SchoolRepository::normalizeStsSettings($existing);
        $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
            ->execute(['sts_settings', json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($updated);
    }

    if ($action === 'raport_semester_pak_classes' && $method === 'POST') {
        $requireStaff();
        $pdo->exec('CREATE TABLE IF NOT EXISTS `app_settings` (`setting_key` varchar(128) NOT NULL, `setting_value` longtext DEFAULT NULL, PRIMARY KEY (`setting_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $existing = SchoolRepository::getStateForSections(['stsSettings'])['stsSettings'];
        $existing['semesterPakClassIds'] = SchoolRepository::normalizeSemesterPakClassIds(
            is_array($body['classIds'] ?? null) ? $body['classIds'] : []
        );
        $updated = SchoolRepository::normalizeStsSettings($existing);
        $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
            ->execute(['sts_settings', json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        jsonResponse($updated);
    }

    // --- ANALISIS NILAI TKA ---
    if ($action === 'tka_scores_save_bulk' && $method === 'POST') {
        $isStudentCaller = ($meRole === 'siswa');
        if (!$meIsStaff && !($isStudentCaller && isMenuAllowed($me, 'analisis-tka-tka'))) {
            jsonResponse(['error' => 'Akses ditolak. Anda tidak memiliki izin menyimpan nilai TKA ini.'], 403);
        }
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai TKA tidak valid.'], 400);

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `tka_scores` (
                `id` varchar(128) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `subjects_json` longtext NOT NULL,
                `tka_mat` decimal(6,2) DEFAULT NULL,
                `tka_bin` decimal(6,2) DEFAULT NULL,
                `custom_scores_json` longtext DEFAULT NULL,
                `updated_at` varchar(64) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        try {
            $pdo->exec('ALTER TABLE `tka_scores` ADD COLUMN `custom_scores_json` longtext DEFAULT NULL AFTER `tka_bin`');
        } catch (Throwable $e) {
            // column already exists
        }

        $existingLookup = $pdo->prepare('SELECT `subjects_json` FROM `tka_scores` WHERE `id` = ? LIMIT 1');
        $stmt = $pdo->prepare(
            'REPLACE INTO `tka_scores` (`id`,`student_id`,`class_id`,`subjects_json`,`tka_mat`,`tka_bin`,`custom_scores_json`,`updated_at`)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $normVal = static function ($v): ?float {
            if ($v === null || trim((string)$v) === '' || !is_numeric($v)) return null;
            return round(max(0.0, min(100.0, (float)$v)), 2);
        };
        $subKeys = ['matematika', 'bahasa_indonesia', 'bahasa_inggris', 'ipa', 'ips', 'ppkn', 'agama', 'pak'];
        $semKeys = ['s1', 's2', 's3', 's4', 's5'];

        $actorStudentId = trim((string)($me['studentId'] ?? ''));
        $actorClassId = trim((string)($me['classId'] ?? ''));
        $actorLocked = !empty($me['lockLoginSelection']);

        $pdo->beginTransaction();
        $saved = 0;
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $classId = trim((string)($inc['classId'] ?? ''));
            $studentId = trim((string)($inc['studentId'] ?? ''));
            if ($classId === '' || $studentId === '') continue;
            if ($isStudentCaller) {
                if ($actorStudentId !== '' && $studentId !== $actorStudentId) continue;
                if ($actorLocked && $actorClassId !== '' && $classId !== $actorClassId) continue;
            }
            $id = "{$classId}__{$studentId}";
            $subjects = [];
            if ($isStudentCaller) {
                $existingLookup->execute([$id]);
                $prevJson = $existingLookup->fetchColumn();
                $decodedPrev = is_string($prevJson) ? json_decode($prevJson, true) : null;
                $incSubs = is_array($decodedPrev) ? $decodedPrev : [];
            } else {
                $incSubs = is_array($inc['subjects'] ?? null) ? $inc['subjects'] : [];
            }
            foreach ($subKeys as $sk) {
                $semObj = is_array($incSubs[$sk] ?? null) ? $incSubs[$sk] : [];
                $rowSem = [];
                foreach ($semKeys as $semk) {
                    $rowSem[$semk] = $normVal($semObj[$semk] ?? null);
                }
                $subjects[$sk] = $rowSem;
            }
            $customScores = [];
            if (is_array($inc['customScores'] ?? null)) {
                foreach ($inc['customScores'] as $ck => $cv) {
                    $customScores[(string)$ck] = $normVal($cv);
                }
            }
            $tkaMat = array_key_exists('tka-mat', $customScores)
                ? $customScores['tka-mat']
                : $normVal($inc['tkaMat'] ?? null);
            $tkaBin = array_key_exists('tka-bin', $customScores)
                ? $customScores['tka-bin']
                : $normVal($inc['tkaBin'] ?? null);
            $stmt->execute([
                $id,
                $studentId,
                $classId,
                json_encode($subjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                $tkaMat,
                $tkaBin,
                json_encode($customScores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                date(DATE_ATOM),
            ]);
            $saved++;
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'count' => $saved]);
    }

    if ($action === 'tka_scores_delete_all' && $method === 'POST') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $snapSections = SchoolRepository::getStateForSections(['classes', 'tkaScores']);
        $allTka = is_array($snapSections['tkaScores'] ?? null) ? $snapSections['tkaScores'] : [];
        $targetRecords = $classId !== ''
            ? array_values(array_filter($allTka, static fn (array $r): bool => trim((string)($r['classId'] ?? '')) === $classId))
            : $allTka;
        $count = count($targetRecords);
        if ($count > 0) {
            $className = $classId;
            if ($classId !== '') {
                foreach ($snapSections['classes'] ?? [] as $c) {
                    if ((string)($c['id'] ?? '') === $classId) {
                        $className = (string)($c['name'] ?? $classId);
                        break;
                    }
                }
            }
            sksdArchiveDeletedItem(
                'tka-scores-bulk',
                'Nilai Analisis TKA',
                $classId !== ''
                    ? "Hapus Data Nilai TKA Kelas {$className} ({$count} siswa)"
                    : "Hapus Semua Data Nilai Analisis TKA ({$count} data)",
                $classId !== ''
                    ? "{$count} catatan nilai Semester 1–5 & TKA pada kelas {$className}"
                    : "{$count} catatan nilai Semester 1–5 & TKA di seluruh kelas",
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['tkaScores' => $targetRecords]
            );
        }
        try {
            if ($classId !== '') {
                $pdo->prepare('DELETE FROM `tka_scores` WHERE `class_id` = ?')->execute([$classId]);
            } else {
                $pdo->exec('DELETE FROM `tka_scores`');
            }
        } catch (Throwable $e) {
            // ignore if tka_scores table not yet created
        }
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'tka_subjects_save' && $method === 'POST') {
        $requireStaff();
        $rawSubjects = $body['subjects'] ?? null;
        if (!is_array($rawSubjects)) jsonResponse(['error' => 'Data mata pelajaran TKA tidak valid.'], 400);
        $subjects = [];
        foreach ($rawSubjects as $s) {
            if (!is_array($s)) continue;
            $sid = trim((string)($s['id'] ?? ''));
            if ($sid === '') $sid = 'tka-' . substr(bin2hex(random_bytes(4)), 0, 8);
            $code = strtoupper(trim((string)($s['code'] ?? '')));
            $name = trim((string)($s['name'] ?? ''));
            if ($code === '' || $name === '') continue;
            $subjects[] = ['id' => $sid, 'code' => $code, 'name' => $name];
        }
        if (count($subjects) === 0) {
            jsonResponse(['error' => 'Minimal harus ada 1 mata pelajaran TKA.'], 400);
        }

        $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
            ->execute(['tka_custom_subjects', json_encode($subjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        $validIds = array_flip(array_map(static fn (array $s): string => $s['id'], $subjects));
        try {
            $pdo->exec('ALTER TABLE `tka_scores` ADD COLUMN `custom_scores_json` longtext DEFAULT NULL AFTER `tka_bin`');
        } catch (Throwable $e) {
            // column already exists
        }
        try {
            $rows = $pdo->query('SELECT `id`, `tka_mat`, `tka_bin`, `custom_scores_json` FROM `tka_scores`')->fetchAll(PDO::FETCH_ASSOC);
            $upd = $pdo->prepare('UPDATE `tka_scores` SET `tka_mat` = ?, `tka_bin` = ?, `custom_scores_json` = ? WHERE `id` = ?');
            foreach ($rows as $row) {
                $decoded = json_decode((string)($row['custom_scores_json'] ?? '{}'), true);
                $cs = is_array($decoded) ? $decoded : [];
                $modified = false;
                foreach (array_keys($cs) as $k) {
                    if (!isset($validIds[$k])) {
                        unset($cs[$k]);
                        $modified = true;
                    }
                }
                $nextMat = isset($validIds['tka-mat']) ? ($row['tka_mat'] !== null ? (float)$row['tka_mat'] : null) : null;
                $nextBin = isset($validIds['tka-bin']) ? ($row['tka_bin'] !== null ? (float)$row['tka_bin'] : null) : null;
                if ($nextMat !== ($row['tka_mat'] !== null ? (float)$row['tka_mat'] : null) || $nextBin !== ($row['tka_bin'] !== null ? (float)$row['tka_bin'] : null)) {
                    $modified = true;
                }
                if ($modified) {
                    $upd->execute([
                        $nextMat,
                        $nextBin,
                        json_encode($cs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                        (string)$row['id'],
                    ]);
                }
            }
        } catch (Throwable $e) {
            // ignore if tka_scores table doesn't exist yet
        }

        jsonResponse(['ok' => true, 'subjects' => $subjects]);
    }

    // --- RAPORT SEMESTER ---
    if ($action === 'semester_scores_save_bulk' && $method === 'POST') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai raport semester tidak valid.'], 400);

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `semester_scores` (
                `id` varchar(191) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `academic_year` varchar(32) NOT NULL,
                `semester` varchar(32) NOT NULL,
                `scores_json` longtext NOT NULL,
                `updated_at` varchar(64) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $stmt = $pdo->prepare(
            'REPLACE INTO `semester_scores` (`id`,`student_id`,`class_id`,`academic_year`,`semester`,`scores_json`,`updated_at`)
             VALUES (?,?,?,?,?,?,?)'
        );
        $normVal = static function ($v): ?float {
            if ($v === null || trim((string)$v) === '' || !is_numeric($v)) return null;
            return round(max(0.0, min(100.0, (float)$v)), 2);
        };

        $pdo->beginTransaction();
        $saved = 0;
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $classId = trim((string)($inc['classId'] ?? ''));
            $studentId = trim((string)($inc['studentId'] ?? ''));
            if ($classId === '' || $studentId === '') continue;
            $academicYear = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
            $semester = (($inc['semester'] ?? '') === 'Semester 2 (Genap)') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
            $id = "{$classId}__{$academicYear}__{$semester}__{$studentId}";
            $cleanScores = [];
            $incScores = is_array($inc['scores'] ?? null) ? $inc['scores'] : [];
            foreach ($incScores as $subjName => $rawScore) {
                $sName = trim((string)$subjName);
                if ($sName === '') continue;
                $cleanScores[$sName] = $normVal($rawScore);
            }
            $stmt->execute([
                $id,
                $studentId,
                $classId,
                $academicYear,
                $semester,
                json_encode($cleanScores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                date(DATE_ATOM),
            ]);
            $saved++;
        }
        $pdo->commit();
        jsonResponse(['ok' => true, 'count' => $saved]);
    }

    if ($action === 'semester_scores_delete_all' && $method === 'POST') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $academicYear = trim((string)($body['academicYear'] ?? ''));
        $semester = trim((string)($body['semester'] ?? ''));
        $snapSections = SchoolRepository::getStateForSections(['classes', 'semesterScores']);
        $allSem = is_array($snapSections['semesterScores'] ?? null) ? $snapSections['semesterScores'] : [];
        $matchesTarget = static function (array $r) use ($classId, $academicYear, $semester): bool {
            if ($classId === '') return true;
            if (trim((string)($r['classId'] ?? '')) !== $classId) return false;
            if ($academicYear !== '' && trim((string)($r['academicYear'] ?? '')) !== $academicYear) return false;
            if ($semester !== '' && trim((string)($r['semester'] ?? '')) !== $semester) return false;
            return true;
        };
        $targetRecords = array_values(array_filter($allSem, $matchesTarget));
        $count = count($targetRecords);
        if ($count > 0) {
            $className = $classId;
            if ($classId !== '') {
                foreach ($snapSections['classes'] ?? [] as $c) {
                    if ((string)($c['id'] ?? '') === $classId) {
                        $className = (string)($c['name'] ?? $classId);
                        break;
                    }
                }
            }
            $periodNote = trim(($academicYear !== '' ? $academicYear : '') . ($semester !== '' ? ($academicYear !== '' ? " · {$semester}" : $semester) : ''));
            sksdArchiveDeletedItem(
                'semester-scores-bulk',
                'Nilai Raport-Semester',
                $classId !== ''
                    ? "Hapus Data Nilai Raport-Semester Kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '') . " ({$count} siswa)"
                    : "Hapus Semua Data Nilai Raport-Semester ({$count} data)",
                $classId !== ''
                    ? "{$count} catatan nilai Raport-Semester pada kelas {$className}" . ($periodNote !== '' ? " ({$periodNote})" : '')
                    : "{$count} catatan nilai Raport-Semester di seluruh kelas & semester",
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['semesterScores' => $targetRecords]
            );
        }
        try {
            if ($classId !== '') {
                $conds = ['`class_id` = ?'];
                $params = [$classId];
                if ($academicYear !== '') {
                    $conds[] = '`academic_year` = ?';
                    $params[] = $academicYear;
                }
                if ($semester !== '') {
                    $conds[] = '`semester` = ?';
                    $params[] = $semester;
                }
                $pdo->prepare('DELETE FROM `semester_scores` WHERE ' . implode(' AND ', $conds))->execute($params);
            } else {
                $pdo->exec('DELETE FROM `semester_scores`');
            }
        } catch (Throwable $e) {
            // ignore if semester_scores table not yet created
        }
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- MATA PELAJARAN ---
    if ($action === 'subjects_create' && $method === 'POST') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama mata pelajaran wajib diisi.'], 400);
        $dup = $pdo->prepare('SELECT id FROM `subject_items` WHERE LOWER(TRIM(`name`)) = LOWER(?) LIMIT 1');
        $dup->execute([$name]);
        if ($dup->fetch()) jsonResponse(['error' => 'Mata pelajaran dengan nama tersebut sudah terdaftar.'], 409);
        $count = (int)$pdo->query('SELECT COUNT(*) FROM `subject_items`')->fetchColumn();
        $code = trim((string)($body['code'] ?? '')) ?: ('MP-' . str_pad((string)($count + 1), 2, '0', STR_PAD_LEFT));
        $groups = ['Umum', 'MIPA & Teknologi', 'Bahasa & Sastra', 'Keterampilan & Muatan Lokal'];
        $group = in_array($body['group'] ?? 'Umum', $groups, true) ? $body['group'] : 'Umum';
        $status = ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
        $id = uid('sub');
        $pdo->prepare('INSERT INTO `subject_items` (`id`,`code`,`name`,`subject_group`,`kkm`,`hours_per_week`,`teacher_name`,`status`) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([
                $id, $code, $name, $group,
                max(0, min(100, (int)($body['kkm'] ?? 75))),
                max(1, min(20, (int)($body['hoursPerWeek'] ?? 2))),
                trim((string)($body['teacherName'] ?? 'Guru Mata Pelajaran')) ?: 'Guru Mata Pelajaran',
                $status,
            ]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'subjects_update' && $method === 'POST') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $stmt = $pdo->prepare('SELECT * FROM `subject_items` WHERE `id` = ?');
        $stmt->execute([$id]);
        $prev = $stmt->fetch();
        if (!$prev) jsonResponse(['error' => 'Mata pelajaran tidak ditemukan.'], 404);
        $name = trim((string)($body['name'] ?? $prev['name']));
        if ($name === '') jsonResponse(['error' => 'Nama mata pelajaran tidak boleh kosong.'], 400);
        $dup = $pdo->prepare('SELECT id FROM `subject_items` WHERE `id` != ? AND LOWER(TRIM(`name`)) = LOWER(?) LIMIT 1');
        $dup->execute([$id, $name]);
        if ($dup->fetch()) jsonResponse(['error' => 'Nama mata pelajaran sudah digunakan.'], 409);

        $groups = ['Umum', 'MIPA & Teknologi', 'Bahasa & Sastra', 'Keterampilan & Muatan Lokal'];
        $group = in_array($body['group'] ?? $prev['subject_group'], $groups, true) ? $body['group'] : $prev['subject_group'];
        $status = ($body['status'] ?? $prev['status']) === 'Nonaktif' ? 'Nonaktif' : 'Aktif';

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE `subject_items` SET `code`=?, `name`=?, `subject_group`=?, `kkm`=?, `hours_per_week`=?, `teacher_name`=?, `status`=? WHERE `id`=?')
            ->execute([
                trim((string)($body['code'] ?? $prev['code'])), $name, $group,
                max(0, min(100, (int)($body['kkm'] ?? $prev['kkm']))),
                max(1, min(20, (int)($body['hoursPerWeek'] ?? $prev['hours_per_week']))),
                trim((string)($body['teacherName'] ?? $prev['teacher_name'])),
                $status, $id,
            ]);
        if ($prev['name'] !== $name) {
            $pdo->prepare("UPDATE `grades` SET `subject` = ?, `id` = CONCAT(`class_id`, '__', ?, '__', `student_id`) WHERE `subject` = ?")->execute([$name, $name, $prev['name']]);
            $pdo->prepare("UPDATE `katrol_configs` SET `subject` = ?, `id` = CONCAT(`class_id`, '__', ?) WHERE `subject` = ?")->execute([$name, $name, $prev['name']]);
            $pdo->prepare('UPDATE `materials` SET `subject` = ? WHERE `subject` = ?')->execute([$name, $prev['name']]);
            $pdo->prepare("UPDATE `sts_scores` SET `subject` = ?, `id` = CONCAT(`class_id`, '__', `academic_year`, '__', `semester`, '__', ?, '__', `student_id`) WHERE `subject` = ?")->execute([$name, $name, $prev['name']]);
            $pdo->prepare('UPDATE `homeroom_teachers` SET `subject_specialty` = ? WHERE `subject_specialty` = ?')->execute([$name, $prev['name']]);
            try {
                $semRows = $pdo->query('SELECT `id`, `scores_json` FROM `semester_scores`')->fetchAll(PDO::FETCH_ASSOC);
                $semUpd = $pdo->prepare('UPDATE `semester_scores` SET `scores_json` = ? WHERE `id` = ?');
                foreach ($semRows as $sr) {
                    $scMap = json_decode((string)($sr['scores_json'] ?? '{}'), true);
                    if (is_array($scMap) && array_key_exists($prev['name'], $scMap)) {
                        if (!array_key_exists($name, $scMap)) {
                            $scMap[$name] = $scMap[$prev['name']];
                        }
                        unset($scMap[$prev['name']]);
                        $semUpd->execute([json_encode($scMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}', $sr['id']]);
                    }
                }
            } catch (Throwable $e) {
                // ignore if semester_scores table not yet created
            }
        }
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'subjects_delete' && $method === 'POST') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $sStmt = $pdo->prepare('SELECT * FROM `subject_items` WHERE `id` = ? LIMIT 1');
        $sStmt->execute([$id]);
        $sRow = $sStmt->fetch(PDO::FETCH_ASSOC);
        if ($sRow) {
            sksdArchiveDeletedItem(
                'subject',
                'Mata Pelajaran',
                (string)$sRow['name'] . ' (' . (string)$sRow['code'] . ')',
                (string)$sRow['subject_group'] . ' · KKM ' . (int)$sRow['kkm'],
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['subject' => [
                    'id' => $sRow['id'],
                    'code' => $sRow['code'],
                    'name' => $sRow['name'],
                    'group' => $sRow['subject_group'],
                    'kkm' => (int)$sRow['kkm'],
                    'hoursPerWeek' => (int)$sRow['hours_per_week'],
                    'teacherName' => $sRow['teacher_name'],
                    'status' => $sRow['status'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `subject_items` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- JADWAL PELAJARAN ---
    if ($action === 'schedules_create' && $method === 'POST') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($classId === '' || $subject === '') {
            jsonResponse(['error' => 'Kelas dan mata pelajaran wajib diisi.'], 400);
        }
        $id = uid('sch');
        $pdo->prepare(
            'INSERT INTO `schedules` (`id`, `class_id`, `day`, `time_slot`, `subject`, `teacher_name`, `room`, `note`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $classId,
            trim((string)($body['day'] ?? 'Senin')) ?: 'Senin',
            trim((string)($body['timeSlot'] ?? '07:00 - 08:30')) ?: '07:00 - 08:30',
            $subject,
            trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            trim((string)($body['room'] ?? 'Ruang Kelas')) ?: 'Ruang Kelas',
            trim((string)($body['note'] ?? '')),
        ]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'schedules_update' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($id === '' || $classId === '' || $subject === '') {
            jsonResponse(['error' => 'Data jadwal tidak lengkap.'], 400);
        }
        $upd = $pdo->prepare(
            'UPDATE `schedules` SET `class_id` = ?, `day` = ?, `time_slot` = ?, `subject` = ?, `teacher_name` = ?, `room` = ?, `note` = ? WHERE `id` = ?'
        );
        $upd->execute([
            $classId,
            trim((string)($body['day'] ?? 'Senin')) ?: 'Senin',
            trim((string)($body['timeSlot'] ?? '07:00 - 08:30')) ?: '07:00 - 08:30',
            $subject,
            trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            trim((string)($body['room'] ?? 'Ruang Kelas')) ?: 'Ruang Kelas',
            trim((string)($body['note'] ?? '')),
            $id,
        ]);
        if ($upd->rowCount() === 0) {
            $chk = $pdo->prepare('SELECT `id` FROM `schedules` WHERE `id` = ? LIMIT 1');
            $chk->execute([$id]);
            if (!$chk->fetch()) {
                jsonResponse(['error' => 'Jadwal pelajaran tidak ditemukan.'], 404);
            }
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'schedules_delete' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        $sStmt = $pdo->prepare('SELECT * FROM `schedules` WHERE `id` = ? LIMIT 1');
        $sStmt->execute([$id]);
        $sRow = $sStmt->fetch(PDO::FETCH_ASSOC);
        if ($sRow) {
            sksdArchiveDeletedItem(
                'schedule',
                'Jadwal Pelajaran',
                (string)$sRow['subject'] . ' (' . (string)$sRow['day'] . ' ' . (string)$sRow['time_slot'] . ')',
                'Kelas ID: ' . (string)$sRow['class_id'] . ' · Guru: ' . (string)$sRow['teacher_name'],
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['schedule' => [
                    'id' => $sRow['id'],
                    'classId' => $sRow['class_id'],
                    'day' => $sRow['day'],
                    'timeSlot' => $sRow['time_slot'],
                    'subject' => $sRow['subject'],
                    'teacherName' => $sRow['teacher_name'],
                    'room' => $sRow['room'],
                    'note' => $sRow['note'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `schedules` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'schedules_delete_all' && $method === 'POST') {
        $requireAdmin();
        $schList = SchoolRepository::getStateForSections(['schedules'])['schedules'];
        $count = count($schList);
        if ($count > 0) {
            sksdArchiveDeletedItem(
                'schedule-bulk',
                'Jadwal Pelajaran (Massal)',
                "Hapus Semua Jadwal Pelajaran ({$count} sesi)",
                "{$count} sesi jadwal pelajaran KBM dihapus sekaligus",
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['schedules' => $schList]
            );
        }
        $pdo->exec('DELETE FROM `schedules`');
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- JURNAL MENGAJAR ---
    if ($action === 'journals_create' && $method === 'POST') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($classId === '' || $subject === '' || $topic === '') {
            jsonResponse(['error' => 'Kelas, mata pelajaran, dan pokok bahasan wajib diisi.'], 400);
        }
        $id = uid('jrn');
        $pdo->prepare(
            'INSERT INTO `journals` (`id`, `date`, `class_id`, `subject`, `teacher_name`, `hour_number`, `topic`, `attendance_summary`, `notes`, `created_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            trim((string)($body['date'] ?? todayIso())) ?: todayIso(),
            $classId,
            $subject,
            trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            trim((string)($body['hourNumber'] ?? 'Jam Ke 1-2')) ?: 'Jam Ke 1-2',
            $topic,
            trim((string)($body['attendanceSummary'] ?? 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0')) ?: 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0',
            trim((string)($body['notes'] ?? '')),
            todayIso(),
        ]);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'journals_update' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($id === '' || $classId === '' || $subject === '' || $topic === '') {
            jsonResponse(['error' => 'Data jurnal tidak lengkap.'], 400);
        }
        $upd = $pdo->prepare(
            'UPDATE `journals` SET `date` = ?, `class_id` = ?, `subject` = ?, `teacher_name` = ?, `hour_number` = ?, `topic` = ?, `attendance_summary` = ?, `notes` = ? WHERE `id` = ?'
        );
        $upd->execute([
            trim((string)($body['date'] ?? todayIso())) ?: todayIso(),
            $classId,
            $subject,
            trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            trim((string)($body['hourNumber'] ?? 'Jam Ke 1-2')) ?: 'Jam Ke 1-2',
            $topic,
            trim((string)($body['attendanceSummary'] ?? 'Hadir: 30')) ?: 'Hadir: 30',
            trim((string)($body['notes'] ?? '')),
            $id,
        ]);
        if ($upd->rowCount() === 0) {
            $chk = $pdo->prepare('SELECT `id` FROM `journals` WHERE `id` = ? LIMIT 1');
            $chk->execute([$id]);
            if (!$chk->fetch()) {
                jsonResponse(['error' => 'Jurnal mengajar tidak ditemukan.'], 404);
            }
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'journals_delete' && $method === 'POST') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        $jStmt = $pdo->prepare('SELECT * FROM `journals` WHERE `id` = ? LIMIT 1');
        $jStmt->execute([$id]);
        $jRow = $jStmt->fetch(PDO::FETCH_ASSOC);
        if ($jRow) {
            sksdArchiveDeletedItem(
                'journal',
                'Jurnal Mengajar',
                (string)$jRow['subject'] . ' - ' . (string)$jRow['topic'],
                'Tanggal: ' . (string)$jRow['date'] . ' · ' . (string)$jRow['hour_number'],
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['journal' => [
                    'id' => $jRow['id'],
                    'date' => $jRow['date'],
                    'classId' => $jRow['class_id'],
                    'subject' => $jRow['subject'],
                    'teacherName' => $jRow['teacher_name'],
                    'hourNumber' => $jRow['hour_number'],
                    'topic' => $jRow['topic'],
                    'attendanceSummary' => $jRow['attendance_summary'],
                    'notes' => $jRow['notes'],
                    'createdAt' => $jRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `journals` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- MODUL AJAR (URL BERKAS PER MAPEL) ---
    if ($action === 'teaching_modules_save_url' && $method === 'POST') {
        $requireStaff();
        $subject = trim((string)($body['subject'] ?? ''));
        $fileUrl = trim((string)($body['fileUrl'] ?? ''));
        if ($subject === '') {
            jsonResponse(['error' => 'Mata pelajaran wajib diisi.'], 400);
        }
        $chk = $pdo->prepare('SELECT `id` FROM `teaching_modules` WHERE `subject` = ? LIMIT 1');
        $chk->execute([$subject]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $upd = $pdo->prepare('UPDATE `teaching_modules` SET `file_url` = ?, `created_at` = ? WHERE `id` = ?');
            $upd->execute([$fileUrl, todayIso(), $row['id']]);
            jsonResponse(['ok' => true, 'id' => $row['id']]);
        } else {
            $id = uid('mod');
            $ins = $pdo->prepare('INSERT INTO `teaching_modules` (`id`, `title`, `subject`, `grade_level`, `semester`, `allocated_hours`, `topic`, `learning_objectives`, `pancasila_dimensions`, `learning_model`, `activities`, `assessment`, `file_url`, `author_name`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([
                $id,
                'Modul Ajar ' . $subject,
                $subject,
                'Kelas X (Fase E)',
                'Genap',
                '2 x 45 Menit',
                $subject,
                '',
                '[]',
                'Problem Based Learning',
                '',
                '',
                $fileUrl,
                'Guru Pengampu',
                todayIso(),
            ]);
            jsonResponse(['ok' => true, 'id' => $id], 201);
        }
    }

    if ($action === 'teaching_modules_delete' && $method === 'POST') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        $tmStmt = $pdo->prepare('SELECT * FROM `teaching_modules` WHERE `id` = ? LIMIT 1');
        $tmStmt->execute([$id]);
        $tmRow = $tmStmt->fetch(PDO::FETCH_ASSOC);
        if ($tmRow) {
            $dimsDecoded = json_decode((string)($tmRow['pancasila_dimensions'] ?? '[]'), true);
            sksdArchiveDeletedItem(
                'teaching_module',
                'Modul Ajar',
                (string)$tmRow['title'],
                (string)$tmRow['subject'] . ' · ' . (string)$tmRow['grade_level'],
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['teachingModule' => [
                    'id' => $tmRow['id'],
                    'title' => $tmRow['title'],
                    'subject' => $tmRow['subject'],
                    'gradeLevel' => $tmRow['grade_level'],
                    'semester' => $tmRow['semester'],
                    'allocatedHours' => $tmRow['allocated_hours'],
                    'topic' => $tmRow['topic'],
                    'learningObjectives' => $tmRow['learning_objectives'],
                    'pancasilaDimensions' => is_array($dimsDecoded) ? $dimsDecoded : [],
                    'learningModel' => $tmRow['learning_model'],
                    'activities' => $tmRow['activities'],
                    'assessment' => $tmRow['assessment'],
                    'fileUrl' => $tmRow['file_url'],
                    'authorName' => $tmRow['author_name'],
                    'createdAt' => $tmRow['created_at'],
                ]]
            );
        }
        $pdo->prepare('DELETE FROM `teaching_modules` WHERE `id` = ?')->execute([$id]);
        jsonResponse(['ok' => true]);
    }

    // --- BACKUP, RESTORE & ARSIP DATA TERHAPUS ---
    if ($action === 'backup_export' && ($method === 'GET' || $method === 'POST')) {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        jsonResponse(sksdExportBackupPayload());
    }

    if ($action === 'backup_restore' && $method === 'POST') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $counts = sksdRestoreBackupPayload($body);
        jsonResponse([
            'ok' => true,
            'counts' => $counts,
            'message' => 'Seluruh data aplikasi berhasil dipulihkan dari berkas backup.',
        ]);
    }

    if ($action === 'auto_backup_save' && $method === 'POST') {
        $requireAdmin();
        $saved = sksdSaveAutoBackupConfig($body);
        jsonResponse(['ok' => true, 'settings' => $saved]);
    }

    if ($action === 'auto_backup_check_drive' && $method === 'POST') {
        $requireAdmin();
        $driveUrl = trim((string)($body['driveUrl'] ?? ''));
        $driveFolderId = array_key_exists('driveFolderId', $body) ? (string)$body['driveFolderId'] : null;
        jsonResponse(sksdTestDriveUrlConnection($driveUrl, $driveFolderId));
    }

    if ($action === 'discipline_evidence_drive_check' && $method === 'POST') {
        $requireAdmin();
        $evidenceDriveUrl = trim((string)($body['evidenceDriveUrl'] ?? ''));
        $evidenceDriveFolderId = array_key_exists('evidenceDriveFolderId', $body) ? (string)$body['evidenceDriveFolderId'] : null;
        jsonResponse(sksdTestEvidenceDriveConnection($evidenceDriveUrl, $evidenceDriveFolderId));
    }

    if ($action === 'discipline_evidence_upload' && $method === 'POST') {
        $requireStaff();
        try {
            jsonResponse(sksdUploadDisciplineEvidenceToDrive($body));
        } catch (Throwable $e) {
            jsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    if ($action === 'auto_backup_send_drive' && $method === 'POST') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $overrideUrl = array_key_exists('driveUrl', $body) ? (string)$body['driveUrl'] : null;
        $overrideFolderId = array_key_exists('driveFolderId', $body) ? (string)$body['driveFolderId'] : null;
        $triggerSource = ($body['triggerSource'] ?? '') === 'auto' ? 'auto' : 'manual';
        jsonResponse(sksdSendBackupToDrive($overrideUrl, $triggerSource, $overrideFolderId));
    }

    if ($action === 'database_sql' && ($method === 'GET' || $method === 'POST')) {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $sqlContent = sksdGenerateSqlDump();
        $sqlDir = __DIR__ . '/database';
        if (is_dir($sqlDir) && is_writable($sqlDir)) {
            @file_put_contents($sqlDir . '/sistem_kelas_sekolah_digital.sql', $sqlContent);
        }
        $sqlFilename = 'sistem_kelas_sekolah_digital-' . date('Y-m-d_H-i-s') . '.sql';
        if (($_GET['download'] ?? '') === '1') {
            if (ob_get_level() > 0) @ob_clean();
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $sqlFilename . '"');
            echo $sqlContent;
            exit;
        }
        jsonResponse([
            'sql' => $sqlContent,
            'filename' => $sqlFilename,
        ]);
    }

    if ($action === 'trash_list' && ($method === 'GET' || $method === 'POST')) {
        $requireAdmin();
        jsonResponse(['items' => sksdListTrash(false)]);
    }

    if ($action === 'trash_restore' && $method === 'POST') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        $restoredTitle = sksdRestoreTrashItem($id);
        jsonResponse(['ok' => true, 'restoredTitle' => $restoredTitle]);
    }

    if ($action === 'trash_delete' && $method === 'POST') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        if (!sksdDeleteTrashItem($id)) {
            jsonResponse(['error' => 'Arsip data terhapus tidak ditemukan.'], 404);
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'trash_clear' && $method === 'POST') {
        $requireAdmin();
        $deletedCount = sksdClearTrash();
        jsonResponse(['ok' => true, 'deletedCount' => $deletedCount]);
    }

    jsonResponse(['error' => 'Endpoint API tidak ditemukan.'], 404);
} catch (Throwable $e) {
    jsonResponse(['error' => $e->getMessage()], 500);
}
