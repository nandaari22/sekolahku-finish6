<?php
declare(strict_types=1);

/**
 * Handler CRUD & Auth Mandiri Berbasis 6 File JSON Terpisah (data/*.json)
 * Digunakan saat DB_DRIVER === 'json' atau mode 'auto' fallback ketika MySQL tidak tersedia.
 */

function jsonApiSyncSubjects(array $items): array
{
    $active = [];
    foreach ($items as $s) {
        if (($s['status'] ?? 'Aktif') === 'Aktif') {
            $active[] = (string)($s['name'] ?? '');
        }
    }
    if (count($active) > 0) {
        return array_values(array_filter($active, static fn (string $n): bool => $n !== ''));
    }
    return array_values(array_filter(array_map(static fn (array $s): string => (string)($s['name'] ?? ''), $items)));
}

function handleJsonApiAuthLogin(array $body): void
{
    $master = Database::readJsonShard('master');
    $users = is_array($master['users'] ?? null) ? $master['users'] : [];
    $classes = is_array($master['classes'] ?? null) ? $master['classes'] : [];
    $students = is_array($master['students'] ?? null) ? $master['students'] : [];

    $mode = trim((string)($body['mode'] ?? 'staff'));
    if ($mode === 'student_portal') {
        $portalUserId = trim((string)($body['portalUserId'] ?? ''));
        $overrideClassId = trim((string)($body['overrideClassId'] ?? ''));
        $overrideStudentId = trim((string)($body['overrideStudentId'] ?? ''));

        $studentRow = null;
        if ($overrideStudentId !== '') {
            foreach ($students as $s) {
                if (($s['id'] ?? '') === $overrideStudentId) {
                    $studentRow = $s;
                    if ($overrideClassId === '') {
                        $overrideClassId = (string)($s['classId'] ?? '');
                    }
                    break;
                }
            }
        }

        $portalUser = null;
        if ($portalUserId !== '') {
            foreach ($users as $u) {
                if (($u['id'] ?? '') === $portalUserId && ($u['role'] ?? '') === 'siswa') {
                    $portalUser = $u;
                    break;
                }
            }
        }
        if (!$portalUser && $overrideStudentId !== '') {
            foreach ($users as $u) {
                if (($u['role'] ?? '') === 'siswa' && ($u['studentId'] ?? '') === $overrideStudentId) {
                    $portalUser = $u;
                    break;
                }
            }
        }
        if (!$portalUser && $overrideClassId !== '') {
            foreach ($users as $u) {
                if (($u['role'] ?? '') === 'siswa' && empty($u['studentId']) && ($u['classId'] ?? '') === $overrideClassId) {
                    $portalUser = $u;
                    break;
                }
            }
        }
        if (!$portalUser) {
            foreach ($users as $u) {
                if (($u['role'] ?? '') === 'siswa' && empty($u['studentId']) && empty($u['classId'])) {
                    $portalUser = $u;
                    break;
                }
            }
        }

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
            foreach ($classes as $c) {
                if (($c['id'] ?? '') === $resolvedClassId) {
                    $className = (string)($c['name'] ?? '');
                    break;
                }
            }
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

    $username = strtolower(trim((string)($body['username'] ?? '')));
    $password = (string)($body['password'] ?? '');

    $found = null;
    foreach ($users as $u) {
        if (strtolower(trim((string)($u['username'] ?? ''))) === $username) {
            $found = $u;
            break;
        }
    }
    if (!$found) {
        jsonResponse(['error' => 'Username atau kata sandi salah.'], 401);
    }

    $storedPw = (string)($found['password'] ?? '');
    $pwValid = $storedPw === ''
        || $storedPw === $password
        || (str_starts_with($storedPw, '$2y$') && password_verify($password, $storedPw));

    if (!$pwValid) {
        jsonResponse(['error' => 'Username atau kata sandi salah.'], 401);
    }

    $user = $found;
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
        foreach ($classes as $c) {
            if (($c['id'] ?? '') === $staffCid) {
                $staffClassName = (string)($c['name'] ?? '');
                break;
            }
        }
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

function handleJsonApiMutation(
    string $action,
    string $method,
    array $me,
    array $body,
    callable $requireAdmin,
    callable $requireStaff
): void {
    $method = strtoupper($method);
    $isAllowedGet = ($method === 'GET' && in_array($action, [
        'backup_export',
        'trash_list',
        'media_list',
        'database_sql',
        'academic_years_list',
        'academic_years_master_preview',
        'tka_pull_sources',
        'tka_pull_preview',
    ], true));
    if ($method !== 'POST' && !$isAllowedGet) {
        jsonResponse(['error' => 'Metode HTTP tidak didukung.'], 405);
    }

    require_once __DIR__ . '/academic_periods_api.php';
    if (handleAcademicAndPullApi($action, $method, $me, $body, $requireAdmin, $requireStaff)) {
        return;
    }

    // --- PENGGUNA (USERS) ---
    if ($action === 'users_create') {
        $requireAdmin();
        $username = trim((string)($body['username'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $role = (string)($body['role'] ?? 'guru');
        if ($username === '' || $name === '') {
            jsonResponse(['error' => 'Username, nama, dan peran (role) wajib diisi.'], 400);
        }
        $master = Database::readJsonShard('master');
        $users = $master['users'] ?? [];
        foreach ($users as $u) {
            if (strtolower(trim((string)($u['username'] ?? ''))) === strtolower($username)) {
                jsonResponse(['error' => "Username \"{$username}\" sudah digunakan."], 400);
            }
        }
        $nextRole = in_array($role, ['admin', 'guru', 'sekretaris', 'siswa'], true) ? $role : 'guru';
        $rawPw = array_key_exists('password', $body) ? trim((string)$body['password']) : null;
        $pw = $rawPw !== null
            ? ($rawPw !== '' ? $rawPw : ($nextRole === 'siswa' ? '' : '123456'))
            : '123456';
        $created = [
            'id' => uid('usr'),
            'username' => $username,
            'password' => $pw,
            'name' => $name,
            'role' => $nextRole,
        ];
        if ($nextRole === 'siswa' && !empty($body['studentId'])) $created['studentId'] = (string)$body['studentId'];
        if (in_array($nextRole, ['siswa', 'sekretaris'], true) && !empty($body['classId'])) $created['classId'] = (string)$body['classId'];
        if ($nextRole === 'siswa') {
            $created['lockLoginSelection'] = !empty($body['lockLoginSelection']);
        } elseif ($nextRole === 'sekretaris') {
            $created['lockLoginSelection'] = !empty($created['classId']) && !empty($body['lockLoginSelection']);
        }
        if ($nextRole !== 'admin' && is_array($body['allowedMenus'] ?? null)) {
            $adminOnlyMenus = ['users-admin', 'backup-restore', 'daftar-akun-aktif'];
            $cleanedMenus = array_values(array_filter(
                array_map('strval', $body['allowedMenus']),
                static fn (string $k): bool => !in_array($k, $adminOnlyMenus, true)
            ));
            if (!in_array('dashboard', $cleanedMenus, true)) {
                array_unshift($cleanedMenus, 'dashboard');
            }
            $created['allowedMenus'] = $cleanedMenus;
        }
        $users[] = $created;
        $master['users'] = $users;
        Database::writeJsonShard('master', $master);
        jsonResponse($created, 201);
    }

    if ($action === 'users_update') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $users = $master['users'] ?? [];
        $idx = null;
        foreach ($users as $i => $u) {
            if (($u['id'] ?? '') === $id) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) {
            jsonResponse(['error' => 'Pengguna tidak ditemukan.'], 404);
        }
        $prev = $users[$idx];
        $username = array_key_exists('username', $body) ? trim((string)$body['username']) : (string)($prev['username'] ?? '');
        $name = array_key_exists('name', $body) ? trim((string)$body['name']) : (string)($prev['name'] ?? '');
        if ($username === '' || $name === '') {
            jsonResponse(['error' => 'Username dan nama lengkap wajib diisi.'], 400);
        }
        foreach ($users as $u) {
            if (($u['id'] ?? '') !== $id && strtolower(trim((string)($u['username'] ?? ''))) === strtolower($username)) {
                jsonResponse(['error' => "Username \"{$username}\" sudah digunakan."], 400);
            }
        }
        $roleRaw = (string)($body['role'] ?? ($prev['role'] ?? 'guru'));
        $nextRole = in_array($roleRaw, ['admin', 'guru', 'sekretaris', 'siswa'], true) ? $roleRaw : ($prev['role'] ?? 'guru');
        $nextPw = (isset($body['password']) && trim((string)$body['password']) !== '')
            ? trim((string)$body['password'])
            : (string)($prev['password'] ?? '');

        $updated = [
            'id' => $id,
            'username' => $username,
            'password' => $nextPw,
            'name' => $name,
            'role' => $nextRole,
        ];
        if ($nextRole === 'siswa' || $nextRole === 'sekretaris') {
            $nextClassId = array_key_exists('classId', $body)
                ? (($body['classId'] === null || $body['classId'] === '') ? null : (string)$body['classId'])
                : ($prev['classId'] ?? null);
            if ($nextClassId !== null) $updated['classId'] = $nextClassId;
            if ($nextRole === 'siswa') {
                $nextStudentId = array_key_exists('studentId', $body)
                    ? (($body['studentId'] === null || $body['studentId'] === '') ? null : (string)$body['studentId'])
                    : ($prev['studentId'] ?? null);
                if ($nextStudentId !== null) $updated['studentId'] = $nextStudentId;
                $updated['lockLoginSelection'] = array_key_exists('lockLoginSelection', $body)
                    ? !empty($body['lockLoginSelection'])
                    : !empty($prev['lockLoginSelection']);
            } else {
                $updated['lockLoginSelection'] = $nextClassId !== null
                    ? (array_key_exists('lockLoginSelection', $body)
                        ? !empty($body['lockLoginSelection'])
                        : !empty($prev['lockLoginSelection']))
                    : false;
            }
        }
        if ($nextRole !== 'admin') {
            $adminOnlyMenus = ['users-admin', 'backup-restore', 'daftar-akun-aktif'];
            $nextAllowed = array_key_exists('allowedMenus', $body)
                ? (is_array($body['allowedMenus']) ? array_values(array_map('strval', $body['allowedMenus'])) : null)
                : ($prev['allowedMenus'] ?? null);
            if (is_array($nextAllowed)) {
                $nextAllowed = array_values(array_filter(
                    $nextAllowed,
                    static fn (string $k): bool => !in_array($k, $adminOnlyMenus, true)
                ));
                if (!in_array('dashboard', $nextAllowed, true)) {
                    array_unshift($nextAllowed, 'dashboard');
                }
                $updated['allowedMenus'] = $nextAllowed;
            }
        }
        $users[$idx] = $updated;
        $master['users'] = $users;
        Database::writeJsonShard('master', $master);
        if (($me['id'] ?? '') === $id) {
            setCurrentUser($updated);
        }
        jsonResponse($updated);
    }

    if ($action === 'users_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $users = $master['users'] ?? [];
        $target = null;
        foreach ($users as $u) {
            if (($u['id'] ?? '') === $id) {
                $target = $u;
                break;
            }
        }
        if (!$target) {
            jsonResponse(['error' => 'Pengguna tidak ditemukan.'], 404);
        }
        if (($target['role'] ?? '') === 'admin') {
            $adminCount = count(array_filter($users, static fn (array $u): bool => ($u['role'] ?? '') === 'admin'));
            if ($adminCount <= 1) {
                jsonResponse(['error' => 'Minimal harus tersisa satu akun Admin.'], 400);
            }
        }
        sksdArchiveDeletedItem(
            'user',
            'Akun Pengguna',
            (string)($target['name'] ?? '') . ' (@' . (string)($target['username'] ?? '') . ')',
            'Peran: ' . (string)($target['role'] ?? ''),
            1,
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            ['user' => $target]
        );
        $master['users'] = array_values(array_filter($users, static fn (array $u): bool => ($u['id'] ?? '') !== $id));
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true]);
    }

    // --- LOGIN PAGE APPEARANCE SETTINGS ---
    if ($action === 'login_settings_save') {
        $requireAdmin();
        $set = Database::readJsonShard('settings');
        $stsSettings = SchoolRepository::normalizeStsSettings(is_array($set['stsSettings'] ?? null) ? $set['stsSettings'] : null);
        $current = SchoolRepository::normalizeLoginSettings(
            is_array($set['loginSettings'] ?? null) ? $set['loginSettings'] : null,
            (string)$stsSettings['schoolName']
        );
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
            if (strlen($trimmed) > (int)(4.5 * 1024 * 1024)) return null;
            if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$#', $trimmed)) return null;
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
        ], (string)$stsSettings['schoolName']);
        $set['stsSettings'] = $stsSettings;
        $set['loginSettings'] = $settings;
        Database::writeJsonShard('settings', $set);
        jsonResponse($settings);
    }

    if ($action === 'login_settings_reset') {
        $requireAdmin();
        $set = Database::readJsonShard('settings');
        $defaults = SchoolRepository::defaultLoginSettings();
        $set['loginSettings'] = $defaults;
        Database::writeJsonShard('settings', $set);
        jsonResponse($defaults);
    }

    // --- MEDIA LIBRARY (GOOGLE DRIVE FOLDER 1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf) ---
    if ($action === 'media_list') {
        $requireStaff();
        $st = SchoolRepository::getStateForSections(['loginSettings', 'stsSettings', 'materials']);
        jsonResponse(sksdListDriveMediaLibrary($st['loginSettings'] ?? [], $st['stsSettings'] ?? [], $st['materials'] ?? []));
    }

    if ($action === 'media_upload') {
        $requireStaff();
        $res = sksdUploadDriveMediaFile($body);
        if (isset($res['error'])) {
            jsonResponse(['error' => $res['error']], (int)($res['status'] ?? 400));
        }
        jsonResponse($res, 201);
    }

    if ($action === 'media_delete') {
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
    if ($action === 'homeroom_create') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama wali kelas wajib diisi.'], 400);
        $master = Database::readJsonShard('master');
        $teachers = $master['homeroomTeachers'] ?? [];
        $classes = $master['classes'] ?? [];
        $classId = trim((string)($body['classId'] ?? ''));
        if ($classId !== '') {
            $teachers = array_map(static fn (array $t): array => ($t['classId'] ?? '') === $classId ? array_merge($t, ['classId' => '']) : $t, $teachers);
            $classes = array_map(static fn (array $c): array => ($c['id'] ?? '') === $classId ? array_merge($c, ['homeroomTeacher' => $name]) : $c, $classes);
        }
        $id = uid('wk');
        $teachers[] = [
            'id' => $id,
            'nip' => trim((string)($body['nip'] ?? '-')) ?: '-',
            'name' => $name,
            'subjectSpecialty' => trim((string)($body['subjectSpecialty'] ?? 'Umum')) ?: 'Umum',
            'phone' => trim((string)($body['phone'] ?? '-')) ?: '-',
            'email' => trim((string)($body['email'] ?? '-')) ?: '-',
            'classId' => $classId,
            'status' => ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ];
        $master['homeroomTeachers'] = $teachers;
        $master['classes'] = $classes;
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'homeroom_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Data wali kelas tidak lengkap.'], 400);
        $master = Database::readJsonShard('master');
        $teachers = $master['homeroomTeachers'] ?? [];
        $classes = $master['classes'] ?? [];
        $prevWk = null;
        $idx = null;
        foreach ($teachers as $i => $t) {
            if (($t['id'] ?? '') === $id) {
                $prevWk = $t;
                $idx = $i;
                break;
            }
        }
        if ($idx === null) jsonResponse(['error' => 'Wali kelas tidak ditemukan.'], 404);
        $classId = trim((string)($body['classId'] ?? ''));
        if ($prevWk && !empty($prevWk['classId']) && $prevWk['classId'] !== $classId) {
            $classes = array_map(static fn (array $c): array => (($c['id'] ?? '') === $prevWk['classId'] && ($c['homeroomTeacher'] ?? '') === ($prevWk['name'] ?? '')) ? array_merge($c, ['homeroomTeacher' => '']) : $c, $classes);
        }
        if ($classId !== '') {
            $teachers = array_map(static fn (array $t): array => (($t['id'] ?? '') !== $id && ($t['classId'] ?? '') === $classId) ? array_merge($t, ['classId' => '']) : $t, $teachers);
            $classes = array_map(static fn (array $c): array => ($c['id'] ?? '') === $classId ? array_merge($c, ['homeroomTeacher' => $name]) : $c, $classes);
        }
        $teachers[$idx] = [
            'id' => $id,
            'nip' => trim((string)($body['nip'] ?? '-')) ?: '-',
            'name' => $name,
            'subjectSpecialty' => trim((string)($body['subjectSpecialty'] ?? 'Umum')) ?: 'Umum',
            'phone' => trim((string)($body['phone'] ?? '-')) ?: '-',
            'email' => trim((string)($body['email'] ?? '-')) ?: '-',
            'classId' => $classId,
            'status' => ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ];
        $master['homeroomTeachers'] = $teachers;
        $master['classes'] = $classes;
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'homeroom_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $teachers = $master['homeroomTeachers'] ?? [];
        $classes = $master['classes'] ?? [];
        $prevWk = null;
        foreach ($teachers as $t) {
            if (($t['id'] ?? '') === $id) {
                $prevWk = $t;
                break;
            }
        }
        if (!$prevWk) {
            jsonResponse(['error' => 'Wali kelas tidak ditemukan.'], 404);
        }
        $linkedClass = null;
        if (!empty($prevWk['classId'])) {
            foreach ($classes as $c) {
                if (($c['id'] ?? '') === $prevWk['classId']) {
                    $linkedClass = ['id' => $c['id'], 'homeroomTeacher' => $c['homeroomTeacher'] ?? ''];
                    break;
                }
            }
        }
        sksdArchiveDeletedItem(
            'homeroom-teacher',
            'Wali Kelas',
            (string)($prevWk['name'] ?? ''),
            'NIP ' . (string)($prevWk['nip'] ?? '-') . ' · Mapel ' . (string)($prevWk['subjectSpecialty'] ?? 'Umum'),
            1,
            (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
            ['teacher' => $prevWk, 'linkedClass' => $linkedClass]
        );
        $master['homeroomTeachers'] = array_values(array_filter($teachers, static fn (array $t): bool => ($t['id'] ?? '') !== $id));
        if (!empty($prevWk['classId'])) {
            $master['classes'] = array_map(static fn (array $c): array => (($c['id'] ?? '') === $prevWk['classId'] && ($c['homeroomTeacher'] ?? '') === ($prevWk['name'] ?? '')) ? array_merge($c, ['homeroomTeacher' => '']) : $c, $classes);
        }
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'homeroom_delete_all') {
        $requireAdmin();
        $master = Database::readJsonShard('master');
        $teachers = $master['homeroomTeachers'] ?? [];
        $count = count($teachers);
        if ($count > 0) {
            $prevLinks = [];
            foreach (($master['classes'] ?? []) as $c) {
                if (!empty($c['homeroomTeacher'])) {
                    $prevLinks[] = ['classId' => $c['id'], 'homeroomTeacher' => $c['homeroomTeacher']];
                }
            }
            sksdArchiveDeletedItem(
                'homeroom-teacher-bulk',
                'Wali Kelas',
                "Semua Data Wali Kelas ({$count} data)",
                'Penghapusan massal seluruh daftar wali kelas',
                $count,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['teachers' => $teachers, 'previousClassLinks' => $prevLinks]
            );
        }
        $master['homeroomTeachers'] = [];
        $master['classes'] = array_map(static fn (array $c): array => array_merge($c, ['homeroomTeacher' => '']), $master['classes'] ?? []);
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'homeroom_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) jsonResponse(['error' => 'Data impor wali kelas kosong.'], 400);
        $master = Database::readJsonShard('master');
        $teachers = $master['homeroomTeachers'] ?? [];
        $classes = $master['classes'] ?? [];
        $created = 0;
        $updated = 0;
        foreach ($records as $inc) {
            $name = trim((string)($inc['name'] ?? ''));
            if ($name === '') continue;
            $nip = trim((string)($inc['nip'] ?? '-')) ?: '-';
            $classId = trim((string)($inc['classId'] ?? ''));
            $status = ($inc['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif';
            $foundIdx = null;
            foreach ($teachers as $i => $t) {
                $tNip = strtolower(trim((string)($t['nip'] ?? '')));
                $tName = strtolower(trim((string)($t['name'] ?? '')));
                if (($nip !== '-' && $tNip === strtolower($nip)) || $tName === strtolower($name)) {
                    $foundIdx = $i;
                    break;
                }
            }
            $targetId = $foundIdx !== null ? (string)$teachers[$foundIdx]['id'] : uid('wk');
            if ($classId !== '') {
                $teachers = array_map(static fn (array $t): array => (($t['id'] ?? '') !== $targetId && ($t['classId'] ?? '') === $classId) ? array_merge($t, ['classId' => '']) : $t, $teachers);
                $classes = array_map(static fn (array $c): array => ($c['id'] ?? '') === $classId ? array_merge($c, ['homeroomTeacher' => $name]) : $c, $classes);
            }
            $finalClassId = $classId !== '' ? $classId : ($foundIdx !== null ? (string)($teachers[$foundIdx]['classId'] ?? '') : '');
            $row = [
                'id' => $targetId,
                'nip' => $nip,
                'name' => $name,
                'subjectSpecialty' => trim((string)($inc['subjectSpecialty'] ?? 'Umum')) ?: 'Umum',
                'phone' => trim((string)($inc['phone'] ?? '-')) ?: '-',
                'email' => trim((string)($inc['email'] ?? '-')) ?: '-',
                'classId' => $finalClassId,
                'status' => $status,
            ];
            if ($foundIdx !== null) {
                $teachers[$foundIdx] = $row;
                $updated++;
            } else {
                $teachers[] = $row;
                $created++;
            }
        }
        $master['homeroomTeachers'] = $teachers;
        $master['classes'] = $classes;
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    // --- DATA KELAS ---
    if ($action === 'classes_create') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama kelas wajib diisi.'], 400);
        $master = Database::readJsonShard('master');
        $id = uid('cls');
        $master['classes'][] = [
            'id' => $id,
            'name' => $name,
            'gradeLevel' => trim((string)($body['gradeLevel'] ?? 'Kelas X')) ?: 'Kelas X',
            'homeroomTeacher' => trim((string)($body['homeroomTeacher'] ?? '')),
            'academicYear' => trim((string)($body['academicYear'] ?? '2026/2027')) ?: '2026/2027',
            'capacity' => max(1, (int)($body['capacity'] ?? 32)),
        ];
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'classes_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor kelas kosong atau tidak valid.'], 400);
        }
        $normText = static fn (string $s): string => strtolower((string)preg_replace('/\s+/', ' ', trim($s)));
        $master = Database::readJsonShard('master');
        $classes = $master['classes'] ?? [];
        $created = 0;
        $updated = 0;
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $name = trim((string)($inc['name'] ?? ''));
            if ($name === '') continue;
            $gradeLevel = trim((string)($inc['gradeLevel'] ?? 'Kelas X')) ?: 'Kelas X';
            $academicYear = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
            $capRaw = (int)round((float)($inc['capacity'] ?? 32));
            $capacity = $capRaw > 0 ? min(60, max(1, $capRaw)) : 32;
            $incTeacher = array_key_exists('homeroomTeacher', $inc) ? trim((string)$inc['homeroomTeacher']) : null;

            $foundIdx = null;
            foreach ($classes as $i => $c) {
                if ($normText((string)($c['name'] ?? '')) === $normText($name) && $normText((string)($c['academicYear'] ?? '')) === $normText($academicYear)) {
                    $foundIdx = $i;
                    break;
                }
            }

            if ($foundIdx !== null) {
                $prev = $classes[$foundIdx];
                $classes[$foundIdx] = [
                    'id' => (string)$prev['id'],
                    'name' => $name,
                    'gradeLevel' => $gradeLevel,
                    'homeroomTeacher' => ($incTeacher !== null && $incTeacher !== '') ? $incTeacher : (string)($prev['homeroomTeacher'] ?? ''),
                    'academicYear' => $academicYear,
                    'capacity' => $capacity,
                ];
                $updated++;
            } else {
                $classes[] = [
                    'id' => uid('cls'),
                    'name' => $name,
                    'gradeLevel' => $gradeLevel,
                    'homeroomTeacher' => $incTeacher ?? '',
                    'academicYear' => $academicYear,
                    'capacity' => $capacity,
                ];
                $created++;
            }
        }
        $master['classes'] = $classes;
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    if ($action === 'classes_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Nama kelas wajib diisi.'], 400);
        $master = Database::readJsonShard('master');
        foreach ($master['classes'] as $i => $c) {
            if (($c['id'] ?? '') === $id) {
                $master['classes'][$i] = [
                    'id' => $id,
                    'name' => $name,
                    'gradeLevel' => trim((string)($body['gradeLevel'] ?? 'Kelas X')),
                    'homeroomTeacher' => trim((string)($body['homeroomTeacher'] ?? '')),
                    'academicYear' => trim((string)($body['academicYear'] ?? '2026/2027')),
                    'capacity' => max(1, (int)($body['capacity'] ?? 32)),
                ];
                Database::writeJsonShard('master', $master);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Kelas tidak ditemukan.'], 404);
    }

    if ($action === 'classes_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $att = Database::readJsonShard('attendance');
        $gr = Database::readJsonShard('grades');
        $lr = Database::readJsonShard('learning');
        $sts = Database::readJsonShard('sts');

        $targetCls = null;
        foreach (($master['classes'] ?? []) as $c) {
            if (($c['id'] ?? '') === $id) {
                $targetCls = $c;
                break;
            }
        }
        if ($targetCls) {
            $clsStudents = array_values(array_filter($master['students'] ?? [], static fn (array $s): bool => ($s['classId'] ?? '') === $id));
            $clsAbsences = array_values(array_filter($att['absences'] ?? [], static fn (array $a): bool => ($a['classId'] ?? '') === $id));
            $clsFull = array_values(array_filter($att['fullAttendance'] ?? [], static fn (array $f): bool => ($f['classId'] ?? '') === $id));
            $clsTruancies = array_values(array_filter($att['truancies'] ?? [], static fn (array $t): bool => ($t['classId'] ?? '') === $id));
            $clsGrades = array_values(array_filter($gr['grades'] ?? [], static fn (array $g): bool => ($g['classId'] ?? '') === $id));
            $clsKatrol = array_values(array_filter($gr['katrolConfigs'] ?? [], static fn (array $k): bool => ($k['classId'] ?? '') === $id));
            $clsDisc = array_values(array_filter($lr['disciplineRecords'] ?? [], static fn (array $d): bool => ($d['classId'] ?? '') === $id));
            $clsStsScores = array_values(array_filter($sts['stsScores'] ?? [], static fn (array $r): bool => ($r['classId'] ?? '') === $id));
            $clsStsAtt = array_values(array_filter($sts['stsAttendance'] ?? [], static fn (array $a): bool => ($a['classId'] ?? '') === $id));
            $clsSemScores = array_values(array_filter($sts['semesterScores'] ?? [], static fn (array $r): bool => ($r['classId'] ?? '') === $id));
            $clsTkaScores = array_values(array_filter($sts['tkaScores'] ?? [], static fn (array $t): bool => ($t['classId'] ?? '') === $id));
            $wkIds = array_values(array_map(static fn (array $t): string => (string)$t['id'], array_filter($master['homeroomTeachers'] ?? [], static fn (array $t): bool => ($t['classId'] ?? '') === $id)));
            $uLinks = [];
            foreach (($master['users'] ?? []) as $u) {
                if (($u['classId'] ?? '') === $id) {
                    $uLinks[] = ['userId' => $u['id'], 'classId' => $u['classId'] ?? null, 'studentId' => $u['studentId'] ?? null];
                }
            }
            sksdArchiveDeletedItem(
                'class',
                'Data Kelas',
                'Kelas ' . (string)($targetCls['name'] ?? ''),
                (string)($targetCls['gradeLevel'] ?? '') . ' · ' . count($clsStudents) . ' siswa & ' . (count($clsAbsences) + count($clsGrades) + count($clsTruancies)) . ' catatan akademik',
                1 + count($clsStudents),
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                [
                    'cls' => $targetCls,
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
        }

        $master['classes'] = array_values(array_filter($master['classes'] ?? [], static fn (array $c): bool => ($c['id'] ?? '') !== $id));
        $master['homeroomTeachers'] = array_map(static fn (array $t): array => ($t['classId'] ?? '') === $id ? array_merge($t, ['classId' => '']) : $t, $master['homeroomTeachers'] ?? []);
        $master['students'] = array_values(array_filter($master['students'] ?? [], static fn (array $s): bool => ($s['classId'] ?? '') !== $id));
        $master['users'] = array_map(static function (array $u) use ($id): array {
            if (($u['classId'] ?? '') === $id) {
                unset($u['classId'], $u['studentId']);
            }
            return $u;
        }, $master['users'] ?? []);
        Database::writeJsonShard('master', $master);

        $att['absences'] = array_values(array_filter($att['absences'] ?? [], static fn (array $a): bool => ($a['classId'] ?? '') !== $id));
        $att['fullAttendance'] = array_values(array_filter($att['fullAttendance'] ?? [], static fn (array $f): bool => ($f['classId'] ?? '') !== $id));
        $att['truancies'] = array_values(array_filter($att['truancies'] ?? [], static fn (array $t): bool => ($t['classId'] ?? '') !== $id));
        Database::writeJsonShard('attendance', $att);

        $gr['grades'] = array_values(array_filter($gr['grades'] ?? [], static fn (array $g): bool => ($g['classId'] ?? '') !== $id));
        $gr['katrolConfigs'] = array_values(array_filter($gr['katrolConfigs'] ?? [], static fn (array $k): bool => ($k['classId'] ?? '') !== $id));
        Database::writeJsonShard('grades', $gr);

        $lr['disciplineRecords'] = array_values(array_filter($lr['disciplineRecords'] ?? [], static fn (array $d): bool => ($d['classId'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);

        $sts['stsScores'] = array_values(array_filter($sts['stsScores'] ?? [], static fn (array $r): bool => ($r['classId'] ?? '') !== $id));
        $sts['stsAttendance'] = array_values(array_filter($sts['stsAttendance'] ?? [], static fn (array $a): bool => ($a['classId'] ?? '') !== $id));
        $sts['semesterScores'] = array_values(array_filter($sts['semesterScores'] ?? [], static fn (array $r): bool => ($r['classId'] ?? '') !== $id));
        $sts['tkaScores'] = array_values(array_filter($sts['tkaScores'] ?? [], static fn (array $t): bool => ($t['classId'] ?? '') !== $id));
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'classes_delete_all') {
        $requireAdmin();
        $master = Database::readJsonShard('master');
        $att = Database::readJsonShard('attendance');
        $gr = Database::readJsonShard('grades');
        $lr = Database::readJsonShard('learning');
        $sts = Database::readJsonShard('sts');

        $count = count($master['classes'] ?? []);
        if ($count > 0) {
            $wkLinks = [];
            foreach (($master['homeroomTeachers'] ?? []) as $t) {
                if (!empty($t['classId'])) {
                    $wkLinks[] = ['teacherId' => $t['id'], 'classId' => $t['classId']];
                }
            }
            $uLinks = [];
            foreach (($master['users'] ?? []) as $u) {
                if (!empty($u['classId']) || !empty($u['studentId'])) {
                    $uLinks[] = ['userId' => $u['id'], 'classId' => $u['classId'] ?? null, 'studentId' => $u['studentId'] ?? null];
                }
            }
            sksdArchiveDeletedItem(
                'class-bulk',
                'Data Kelas',
                "Semua Data Kelas ({$count} kelas)",
                'Beserta ' . count($master['students'] ?? []) . ' siswa & seluruh catatan kelas terkait',
                $count + count($master['students'] ?? []),
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                [
                    'classes' => $master['classes'] ?? [],
                    'students' => $master['students'] ?? [],
                    'absences' => $att['absences'] ?? [],
                    'fullAttendance' => $att['fullAttendance'] ?? [],
                    'truancies' => $att['truancies'] ?? [],
                    'grades' => $gr['grades'] ?? [],
                    'katrolConfigs' => $gr['katrolConfigs'] ?? [],
                    'disciplineRecords' => $lr['disciplineRecords'] ?? [],
                    'stsScores' => $sts['stsScores'] ?? [],
                    'stsAttendance' => $sts['stsAttendance'] ?? [],
                    'semesterScores' => $sts['semesterScores'] ?? [],
                    'tkaScores' => $sts['tkaScores'] ?? [],
                    'homeroomTeacherLinks' => $wkLinks,
                    'userLinks' => $uLinks,
                ]
            );
        }

        $master['classes'] = [];
        $master['homeroomTeachers'] = array_map(static fn (array $t): array => array_merge($t, ['classId' => '']), $master['homeroomTeachers'] ?? []);
        $master['students'] = [];
        $master['users'] = array_map(static function (array $u): array {
            unset($u['classId'], $u['studentId']);
            return $u;
        }, $master['users'] ?? []);
        Database::writeJsonShard('master', $master);

        $att['absences'] = [];
        $att['fullAttendance'] = [];
        $att['truancies'] = [];
        Database::writeJsonShard('attendance', $att);

        $gr['grades'] = [];
        $gr['katrolConfigs'] = [];
        Database::writeJsonShard('grades', $gr);

        $lr['disciplineRecords'] = [];
        Database::writeJsonShard('learning', $lr);

        $sts['stsScores'] = [];
        $sts['stsAttendance'] = [];
        $sts['semesterScores'] = [];
        $sts['tkaScores'] = [];
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- DATA SISWA ---
    if ($action === 'students_create') {
        $requireStaff();
        $nis = trim((string)($body['nis'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($nis === '' || $name === '' || $classId === '') {
            jsonResponse(['error' => 'NIS, nama siswa, dan kelas wajib diisi.'], 400);
        }
        $master = Database::readJsonShard('master');
        $id = uid('stu');
        $master['students'][] = [
            'id' => $id,
            'nis' => $nis,
            'nisn' => trim((string)($body['nisn'] ?? '')),
            'name' => $name,
            'classId' => $classId,
            'gender' => ($body['gender'] ?? 'L') === 'P' ? 'P' : 'L',
            'parentPhone' => trim((string)($body['parentPhone'] ?? '-')) ?: '-',
            'status' => in_array($body['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $body['status'] : 'Aktif',
        ];
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'students_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $nis = trim((string)($body['nis'] ?? ''));
        $name = trim((string)($body['name'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($id === '' || $nis === '' || $name === '' || $classId === '') {
            jsonResponse(['error' => 'Data siswa tidak lengkap.'], 400);
        }
        $master = Database::readJsonShard('master');
        foreach ($master['students'] as $i => $s) {
            if (($s['id'] ?? '') === $id) {
                $master['students'][$i] = [
                    'id' => $id,
                    'nis' => $nis,
                    'nisn' => trim((string)($body['nisn'] ?? '')),
                    'name' => $name,
                    'classId' => $classId,
                    'gender' => ($body['gender'] ?? 'L') === 'P' ? 'P' : 'L',
                    'parentPhone' => trim((string)($body['parentPhone'] ?? '-')) ?: '-',
                    'status' => in_array($body['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $body['status'] : 'Aktif',
                ];
                Database::writeJsonShard('master', $master);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Siswa tidak ditemukan.'], 404);
    }

    if ($action === 'students_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $att = Database::readJsonShard('attendance');
        $gr = Database::readJsonShard('grades');
        $lr = Database::readJsonShard('learning');
        $sts = Database::readJsonShard('sts');

        $targetStu = null;
        foreach (($master['students'] ?? []) as $s) {
            if (($s['id'] ?? '') === $id) {
                $targetStu = $s;
                break;
            }
        }
        if ($targetStu) {
            $stuAbsences = array_values(array_filter($att['absences'] ?? [], static fn (array $a): bool => ($a['studentId'] ?? '') === $id));
            $stuTruancies = array_values(array_filter($att['truancies'] ?? [], static fn (array $t): bool => ($t['studentId'] ?? '') === $id));
            $stuGrades = array_values(array_filter($gr['grades'] ?? [], static fn (array $g): bool => ($g['studentId'] ?? '') === $id));
            $stuDisc = array_values(array_filter($lr['disciplineRecords'] ?? [], static fn (array $d): bool => ($d['studentId'] ?? '') === $id));
            $stuStsScores = array_values(array_filter($sts['stsScores'] ?? [], static fn (array $r): bool => ($r['studentId'] ?? '') === $id));
            $stuStsAtt = array_values(array_filter($sts['stsAttendance'] ?? [], static fn (array $a): bool => ($a['studentId'] ?? '') === $id));
            $stuSemScores = array_values(array_filter($sts['semesterScores'] ?? [], static fn (array $r): bool => ($r['studentId'] ?? '') === $id));
            $stuTkaScores = array_values(array_filter($sts['tkaScores'] ?? [], static fn (array $t): bool => ($t['studentId'] ?? '') === $id));
            $userIds = array_values(array_map(static fn (array $u): string => (string)$u['id'], array_filter($master['users'] ?? [], static fn (array $u): bool => ($u['studentId'] ?? '') === $id)));
            sksdArchiveDeletedItem(
                'student',
                'Data Siswa',
                (string)($targetStu['name'] ?? '') . ' (' . (string)($targetStu['nis'] ?? '') . ')',
                'Beserta ' . count($stuAbsences) . ' absensi, ' . count($stuTruancies) . ' catatan mbolos, ' . count($stuGrades) . ' nilai, dan catatan terkait',
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                [
                    'student' => $targetStu,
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
        }

        $master['students'] = array_values(array_filter($master['students'] ?? [], static fn (array $s): bool => ($s['id'] ?? '') !== $id));
        $master['users'] = array_map(static function (array $u) use ($id): array {
            if (($u['studentId'] ?? '') === $id) unset($u['studentId']);
            return $u;
        }, $master['users'] ?? []);
        Database::writeJsonShard('master', $master);

        $att['absences'] = array_values(array_filter($att['absences'] ?? [], static fn (array $a): bool => ($a['studentId'] ?? '') !== $id));
        $att['truancies'] = array_values(array_filter($att['truancies'] ?? [], static fn (array $t): bool => ($t['studentId'] ?? '') !== $id));
        Database::writeJsonShard('attendance', $att);

        $gr['grades'] = array_values(array_filter($gr['grades'] ?? [], static fn (array $g): bool => ($g['studentId'] ?? '') !== $id));
        Database::writeJsonShard('grades', $gr);

        $lr['disciplineRecords'] = array_values(array_filter($lr['disciplineRecords'] ?? [], static fn (array $d): bool => ($d['studentId'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);

        $sts['stsScores'] = array_values(array_filter($sts['stsScores'] ?? [], static fn (array $r): bool => ($r['studentId'] ?? '') !== $id));
        $sts['stsAttendance'] = array_values(array_filter($sts['stsAttendance'] ?? [], static fn (array $a): bool => ($a['studentId'] ?? '') !== $id));
        $sts['semesterScores'] = array_values(array_filter($sts['semesterScores'] ?? [], static fn (array $r): bool => ($r['studentId'] ?? '') !== $id));
        $sts['tkaScores'] = array_values(array_filter($sts['tkaScores'] ?? [], static fn (array $t): bool => ($t['studentId'] ?? '') !== $id));
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'students_delete_all') {
        $requireAdmin();
        $master = Database::readJsonShard('master');
        $att = Database::readJsonShard('attendance');
        $gr = Database::readJsonShard('grades');
        $lr = Database::readJsonShard('learning');
        $sts = Database::readJsonShard('sts');

        $count = count($master['students'] ?? []);
        if ($count > 0) {
            $uLinks = [];
            foreach (($master['users'] ?? []) as $u) {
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
                    'students' => $master['students'] ?? [],
                    'absences' => $att['absences'] ?? [],
                    'truancies' => $att['truancies'] ?? [],
                    'grades' => $gr['grades'] ?? [],
                    'disciplineRecords' => $lr['disciplineRecords'] ?? [],
                    'stsScores' => $sts['stsScores'] ?? [],
                    'stsAttendance' => $sts['stsAttendance'] ?? [],
                    'semesterScores' => $sts['semesterScores'] ?? [],
                    'tkaScores' => $sts['tkaScores'] ?? [],
                    'userLinks' => $uLinks,
                ]
            );
        }

        $master['students'] = [];
        $master['users'] = array_map(static function (array $u): array {
            unset($u['studentId']);
            return $u;
        }, $master['users'] ?? []);
        Database::writeJsonShard('master', $master);

        $att['absences'] = [];
        $att['truancies'] = [];
        Database::writeJsonShard('attendance', $att);

        $gr['grades'] = [];
        Database::writeJsonShard('grades', $gr);

        $lr['disciplineRecords'] = [];
        Database::writeJsonShard('learning', $lr);

        $sts['stsScores'] = [];
        $sts['stsAttendance'] = [];
        $sts['semesterScores'] = [];
        $sts['tkaScores'] = [];
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'students_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) jsonResponse(['error' => 'Data impor siswa kosong.'], 400);
        $master = Database::readJsonShard('master');
        $classIds = array_map(static fn (array $c): string => (string)($c['id'] ?? ''), $master['classes'] ?? []);
        $students = $master['students'] ?? [];
        $created = 0;
        $updated = 0;
        foreach ($records as $inc) {
            $nis = trim((string)($inc['nis'] ?? ''));
            $name = trim((string)($inc['name'] ?? ''));
            $classId = trim((string)($inc['classId'] ?? ''));
            if ($nis === '' || $name === '' || !in_array($classId, $classIds, true)) continue;
            $nisn = trim((string)($inc['nisn'] ?? ''));
            $gender = ($inc['gender'] ?? 'L') === 'P' ? 'P' : 'L';
            $status = in_array($inc['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $inc['status'] : 'Aktif';
            $phone = trim((string)($inc['parentPhone'] ?? '-')) ?: '-';

            $exIdx = null;
            foreach ($students as $i => $s) {
                if (strtolower(trim((string)($s['nis'] ?? ''))) === strtolower($nis)) {
                    $exIdx = $i;
                    break;
                }
            }
            if ($exIdx !== null) {
                $students[$exIdx] = [
                    'id' => (string)$students[$exIdx]['id'],
                    'nis' => $nis,
                    'nisn' => $nisn,
                    'name' => $name,
                    'classId' => $classId,
                    'gender' => $gender,
                    'parentPhone' => $phone,
                    'status' => $status,
                ];
                $updated++;
            } else {
                $students[] = [
                    'id' => uid('stu'),
                    'nis' => $nis,
                    'nisn' => $nisn,
                    'name' => $name,
                    'classId' => $classId,
                    'gender' => $gender,
                    'parentPhone' => $phone,
                    'status' => $status,
                ];
                $created++;
            }
        }
        $master['students'] = $students;
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'createdCount' => $created, 'updatedCount' => $updated, 'total' => $created + $updated], 201);
    }

    // --- ABSENSI ---
    if ($action === 'absences_create') {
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
        $att = Database::readJsonShard('attendance');
        $att['fullAttendance'] = array_values(array_filter(
            $att['fullAttendance'] ?? [],
            static fn (array $f): bool => !(($f['classId'] ?? '') === $classId && ($f['date'] ?? '') === $date)
        ));
        $preservedId = $replaceId !== '' ? $replaceId : uid('abs');
        foreach (($att['absences'] ?? []) as $a) {
            if (($replaceId !== '' && ($a['id'] ?? '') === $replaceId) || (($a['studentId'] ?? '') === $studentId && ($a['date'] ?? '') === $date)) {
                $preservedId = (string)$a['id'];
                break;
            }
        }
        $absences = array_values(array_filter(
            $att['absences'] ?? [],
            static fn (array $a): bool => !(($replaceId !== '' && ($a['id'] ?? '') === $replaceId) || (($a['studentId'] ?? '') === $studentId && ($a['date'] ?? '') === $date))
        ));
        array_unshift($absences, [
            'id' => $preservedId,
            'date' => $date,
            'classId' => $classId,
            'studentId' => $studentId,
            'status' => $status,
            'note' => $note,
            'createdAt' => date(DATE_ATOM),
        ]);
        $att['absences'] = $absences;
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'absences_delete') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') jsonResponse(['error' => 'ID catatan ketidakhadiran tidak ditemukan.'], 400);
        $att = Database::readJsonShard('attendance');
        $target = null;
        foreach (($att['absences'] ?? []) as $a) {
            if (($a['id'] ?? '') === $id) {
                $target = $a;
                break;
            }
        }
        if ($target) {
            $master = Database::readJsonShard('master');
            $stuName = 'Siswa';
            foreach (($master['students'] ?? []) as $s) {
                if (($s['id'] ?? '') === ($target['studentId'] ?? '')) {
                    $stuName = (string)$s['name'];
                    break;
                }
            }
            sksdArchiveDeletedItem(
                'absence',
                'Absensi Siswa',
                $stuName . ' — ' . (string)($target['status'] ?? '') . ' (' . (string)($target['date'] ?? '') . ')',
                (string)(($target['note'] ?? '') ?: 'Tanpa keterangan'),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['absence' => $target]
            );
        }
        $att['absences'] = array_values(array_filter($att['absences'] ?? [], static fn (array $a): bool => ($a['id'] ?? '') !== $id));
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'absences_delete_all') {
        $requireAdmin();
        $att = Database::readJsonShard('attendance');
        $absList = $att['absences'] ?? [];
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
        $att['absences'] = [];
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'full_attendance_create') {
        $requireStaff();
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $replaceId = trim((string)($body['replaceId'] ?? ''));
        if ($date === '' || $classId === '') jsonResponse(['error' => 'Tanggal dan kelas wajib diisi.'], 400);
        $master = Database::readJsonShard('master');
        $totalStudents = count(array_filter($master['students'] ?? [], static fn (array $s): bool => ($s['classId'] ?? '') === $classId && ($s['status'] ?? 'Aktif') === 'Aktif'));
        $homeroomTeacher = 'Guru Piket';
        foreach (($master['classes'] ?? []) as $c) {
            if (($c['id'] ?? '') === $classId && !empty($c['homeroomTeacher'])) {
                $homeroomTeacher = (string)$c['homeroomTeacher'];
                break;
            }
        }
        $att = Database::readJsonShard('attendance');
        $att['absences'] = array_values(array_filter(
            $att['absences'] ?? [],
            static fn (array $a): bool => !(($a['classId'] ?? '') === $classId && ($a['date'] ?? '') === $date)
        ));
        $preservedId = $replaceId !== '' ? $replaceId : uid('full');
        foreach (($att['fullAttendance'] ?? []) as $f) {
            if (($replaceId !== '' && ($f['id'] ?? '') === $replaceId) || (($f['classId'] ?? '') === $classId && ($f['date'] ?? '') === $date)) {
                $preservedId = (string)$f['id'];
                break;
            }
        }
        $fullList = array_values(array_filter(
            $att['fullAttendance'] ?? [],
            static fn (array $f): bool => !(($replaceId !== '' && ($f['id'] ?? '') === $replaceId) || (($f['classId'] ?? '') === $classId && ($f['date'] ?? '') === $date))
        ));
        array_unshift($fullList, [
            'id' => $preservedId,
            'date' => $date,
            'classId' => $classId,
            'totalStudents' => $totalStudents,
            'note' => trim((string)($body['note'] ?? 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)')),
            'recordedBy' => trim((string)($body['recordedBy'] ?? '')) ?: $homeroomTeacher,
            'createdAt' => date(DATE_ATOM),
        ]);
        $att['fullAttendance'] = $fullList;
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'full_attendance_delete') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') jsonResponse(['error' => 'ID data kelas masuk semua tidak ditemukan.'], 400);
        $att = Database::readJsonShard('attendance');
        $target = null;
        foreach (($att['fullAttendance'] ?? []) as $f) {
            if (($f['id'] ?? '') === $id) {
                $target = $f;
                break;
            }
        }
        if ($target) {
            $master = Database::readJsonShard('master');
            $clsName = 'Kelas';
            foreach (($master['classes'] ?? []) as $c) {
                if (($c['id'] ?? '') === ($target['classId'] ?? '')) {
                    $clsName = (string)$c['name'];
                    break;
                }
            }
            sksdArchiveDeletedItem(
                'full-attendance',
                'Kelas Masuk Semua',
                'Nihil Absen ' . $clsName . ' (' . (string)($target['date'] ?? '') . ')',
                (string)(($target['note'] ?? '') ?: '100% hadir'),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['record' => $target]
            );
        }
        $att['fullAttendance'] = array_values(array_filter($att['fullAttendance'] ?? [], static fn (array $f): bool => ($f['id'] ?? '') !== $id));
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'full_attendance_delete_all') {
        $requireAdmin();
        $att = Database::readJsonShard('attendance');
        $fullList = $att['fullAttendance'] ?? [];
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
        $att['fullAttendance'] = [];
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- SISWA MBOLOS (MEMBOLOS JAM PELAJARAN) ---
    if ($action === 'truancies_create') {
        $requireStaff();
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
        $att = Database::readJsonShard('attendance');
        $hourNorm = strtolower($hourSlot);
        $preservedId = $replaceId !== '' ? $replaceId : uid('trn');
        foreach (($att['truancies'] ?? []) as $t) {
            $tHourNorm = strtolower(trim((string)($t['hourSlot'] ?? '')));
            if (($replaceId !== '' && ($t['id'] ?? '') === $replaceId) || (($t['studentId'] ?? '') === $studentId && ($t['date'] ?? '') === $date && $tHourNorm === $hourNorm)) {
                $preservedId = (string)$t['id'];
                break;
            }
        }
        $truancies = array_values(array_filter(
            $att['truancies'] ?? [],
            static fn (array $t): bool => !(($replaceId !== '' && ($t['id'] ?? '') === $replaceId) || (($t['studentId'] ?? '') === $studentId && ($t['date'] ?? '') === $date && strtolower(trim((string)($t['hourSlot'] ?? ''))) === $hourNorm))
        ));
        array_unshift($truancies, [
            'id' => $preservedId,
            'date' => $date,
            'classId' => $classId,
            'studentId' => $studentId,
            'hourSlot' => $hourSlot,
            'subject' => $subject,
            'note' => $note,
            'recordedBy' => $recordedBy,
            'createdAt' => date(DATE_ATOM),
        ]);
        $att['truancies'] = $truancies;
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'id' => $preservedId], 201);
    }

    if ($action === 'truancies_delete') {
        $requireStaff();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') jsonResponse(['error' => 'ID catatan siswa mbolos tidak ditemukan.'], 400);
        $att = Database::readJsonShard('attendance');
        $target = null;
        foreach (($att['truancies'] ?? []) as $t) {
            if (($t['id'] ?? '') === $id) {
                $target = $t;
                break;
            }
        }
        if ($target) {
            $master = Database::readJsonShard('master');
            $stuName = 'Siswa';
            foreach (($master['students'] ?? []) as $s) {
                if (($s['id'] ?? '') === ($target['studentId'] ?? '')) {
                    $stuName = (string)$s['name'];
                    break;
                }
            }
            $detail = trim((string)(($target['subject'] ?? '') ?: 'Mbolos jam pelajaran')) . (!empty($target['note']) ? ' · ' . (string)$target['note'] : '');
            sksdArchiveDeletedItem(
                'truancy',
                'Siswa Mbolos',
                $stuName . ' — ' . (string)($target['hourSlot'] ?? '') . ' (' . (string)($target['date'] ?? '') . ')',
                $detail,
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Staff'),
                ['truancy' => $target]
            );
        }
        $att['truancies'] = array_values(array_filter($att['truancies'] ?? [], static fn (array $t): bool => ($t['id'] ?? '') !== $id));
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'truancies_delete_all') {
        $requireAdmin();
        $att = Database::readJsonShard('attendance');
        $truancyList = $att['truancies'] ?? [];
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
        $att['truancies'] = [];
        Database::writeJsonShard('attendance', $att);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- PENILAIAN & KATROL ---
    if ($action === 'grades_save_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai tidak valid.'], 400);
        $gr = Database::readJsonShard('grades');
        $grades = $gr['grades'] ?? [];
        $indexById = [];
        foreach ($grades as $i => $g) {
            if (!empty($g['id'])) $indexById[(string)$g['id']] = $i;
        }
        foreach ($records as $inc) {
            $classId = (string)($inc['classId'] ?? '');
            $subject = (string)($inc['subject'] ?? '');
            $studentId = (string)($inc['studentId'] ?? '');
            if ($classId === '' || $subject === '' || $studentId === '') continue;
            $id = "{$classId}__{$subject}__{$studentId}";
            $normalized = [
                'id' => $id,
                'studentId' => $studentId,
                'classId' => $classId,
                'subject' => $subject,
                'tugas' => is_array($inc['tugas'] ?? null) ? array_slice($inc['tugas'], 0, 7) : array_fill(0, 7, null),
                'ph' => is_array($inc['ph'] ?? null) ? array_slice($inc['ph'], 0, 6) : array_fill(0, 6, null),
                'sts' => (isset($inc['sts']) && $inc['sts'] !== '' && $inc['sts'] !== null) ? (int)$inc['sts'] : null,
                'sas' => (isset($inc['sas']) && $inc['sas'] !== '' && $inc['sas'] !== null) ? (int)$inc['sas'] : null,
                'karakter' => (is_array($inc['karakter'] ?? null) && count($inc['karakter']) === 3) ? $inc['karakter'] : [null, null, null],
                'updatedAt' => date(DATE_ATOM),
            ];
            if (isset($indexById[$id])) {
                $grades[$indexById[$id]] = $normalized;
            } else {
                $indexById[$id] = count($grades);
                $grades[] = $normalized;
            }
        }
        $gr['grades'] = $grades;
        Database::writeJsonShard('grades', $gr);
        jsonResponse(['ok' => true, 'count' => count($records)]);
    }

    if ($action === 'katrol_save') {
        $requireStaff();
        $classId = (string)($body['classId'] ?? '');
        $subject = (string)($body['subject'] ?? '');
        if ($classId === '' || $subject === '') jsonResponse(['error' => 'Kelas dan mata pelajaran wajib diisi.'], 400);
        $id = "{$classId}__{$subject}";
        $gr = Database::readJsonShard('grades');
        $configs = $gr['katrolConfigs'] ?? [];
        $item = [
            'id' => $id,
            'classId' => $classId,
            'subject' => $subject,
            'stsMin' => (int)($body['stsMin'] ?? 75),
            'stsMax' => (int)($body['stsMax'] ?? 95),
            'sasMin' => (int)($body['sasMin'] ?? 75),
            'sasMax' => (int)($body['sasMax'] ?? 96),
            'scaleBase' => ($body['scaleBase'] ?? 'class') === 'hundred' ? 'hundred' : 'class',
        ];
        $found = false;
        foreach ($configs as $i => $c) {
            if (($c['id'] ?? '') === $id) {
                $configs[$i] = $item;
                $found = true;
                break;
            }
        }
        if (!$found) $configs[] = $item;
        $gr['katrolConfigs'] = $configs;
        Database::writeJsonShard('grades', $gr);
        jsonResponse(['ok' => true, 'id' => $id]);
    }

    // --- MATERI BELAJAR ---
    $allowedMaterialTypes = ['Modul', 'Ringkasan', 'Video', 'Tautan', 'Tugas / LKPD', 'Video Penjelasan', 'Latihan Soal'];
    if ($action === 'materials_create') {
        $requireStaff();
        $title = trim((string)($body['title'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($title === '' || $subject === '') jsonResponse(['error' => 'Judul materi dan mata pelajaran wajib diisi.'], 400);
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
        $lr = Database::readJsonShard('learning');
        $materials = $lr['materials'] ?? [];
        $id = uid('mat');
        $targetIds = normalizeMaterialTargetIds($body['classIds'] ?? null, $body['classId'] ?? 'ALL');
        array_unshift($materials, [
            'id' => $id,
            'title' => $title,
            'subject' => $subject,
            'classId' => implode(',', $targetIds),
            'classIds' => $targetIds,
            'type' => $type,
            'summary' => trim((string)($body['summary'] ?? '')),
            'content' => trim((string)($body['content'] ?? '')),
            'resourceUrl' => $resourceUrl,
            'coverImage' => normalizeMediaUrl((string)($body['coverImage'] ?? '')),
            'authorName' => trim((string)($body['authorName'] ?? 'Guru Mata Pelajaran')) ?: 'Guru Mata Pelajaran',
            'publishedAt' => todayIso(),
        ]);
        $lr['materials'] = $materials;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'materials_update') {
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
        $lr = Database::readJsonShard('learning');
        foreach ($lr['materials'] as $i => $m) {
            if (($m['id'] ?? '') === $id) {
                $authorName = trim((string)($body['authorName'] ?? ''));
                $lr['materials'][$i] = array_merge($m, [
                    'title' => $title,
                    'subject' => $subject,
                    'classId' => implode(',', $targetIds),
                    'classIds' => $targetIds,
                    'type' => $type,
                    'summary' => trim((string)($body['summary'] ?? '')),
                    'content' => trim((string)($body['content'] ?? '')),
                    'resourceUrl' => $resourceUrl,
                    'coverImage' => normalizeMediaUrl((string)($body['coverImage'] ?? '')),
                    'authorName' => $authorName !== '' ? $authorName : ($m['authorName'] ?? 'Guru Mata Pelajaran'),
                ]);
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Materi tidak ditemukan.'], 404);
    }

    if ($action === 'materials_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['materials'] ?? []) as $m) {
            if (($m['id'] ?? '') === $id) {
                $target = $m;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'material',
                'Materi Belajar',
                (string)($target['title'] ?? ''),
                (string)($target['subject'] ?? '') . ' · ' . (string)($target['type'] ?? ''),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['material' => $target]
            );
        }
        $lr['materials'] = array_values(array_filter($lr['materials'] ?? [], static fn (array $m): bool => ($m['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    // --- JADWAL PELAJARAN ---
    if ($action === 'schedules_create') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($classId === '' || $subject === '') jsonResponse(['error' => 'Kelas dan mata pelajaran wajib diisi.'], 400);
        $lr = Database::readJsonShard('learning');
        $schedules = $lr['schedules'] ?? [];
        $id = uid('sch');
        array_unshift($schedules, [
            'id' => $id,
            'classId' => $classId,
            'day' => trim((string)($body['day'] ?? 'Senin')),
            'timeSlot' => trim((string)($body['timeSlot'] ?? '07:00 - 08:30')),
            'subject' => $subject,
            'teacherName' => trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            'room' => trim((string)($body['room'] ?? 'Ruang Kelas')) ?: 'Ruang Kelas',
            'note' => trim((string)($body['note'] ?? '')),
        ]);
        $lr['schedules'] = $schedules;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'schedules_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        if ($id === '' || $classId === '' || $subject === '') jsonResponse(['error' => 'Data jadwal tidak lengkap.'], 400);
        $lr = Database::readJsonShard('learning');
        foreach ($lr['schedules'] as $i => $s) {
            if (($s['id'] ?? '') === $id) {
                $lr['schedules'][$i] = array_merge($s, [
                    'classId' => $classId,
                    'day' => trim((string)($body['day'] ?? 'Senin')),
                    'timeSlot' => trim((string)($body['timeSlot'] ?? '07:00 - 08:30')),
                    'subject' => $subject,
                    'teacherName' => trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
                    'room' => trim((string)($body['room'] ?? 'Ruang Kelas')) ?: 'Ruang Kelas',
                    'note' => trim((string)($body['note'] ?? '')),
                ]);
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Jadwal pelajaran tidak ditemukan.'], 404);
    }

    if ($action === 'schedules_delete') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['schedules'] ?? []) as $s) {
            if (($s['id'] ?? '') === $id) {
                $target = $s;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'schedule',
                'Jadwal Pelajaran',
                (string)($target['subject'] ?? '') . ' (' . (string)($target['day'] ?? '') . ' ' . (string)($target['timeSlot'] ?? '') . ')',
                'Kelas ID: ' . (string)($target['classId'] ?? '') . ' · Guru: ' . (string)($target['teacherName'] ?? ''),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['schedule' => $target]
            );
        }
        $lr['schedules'] = array_values(array_filter($lr['schedules'] ?? [], static fn (array $s): bool => ($s['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'schedules_delete_all') {
        $requireAdmin();
        $lr = Database::readJsonShard('learning');
        $schList = $lr['schedules'] ?? [];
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
        $lr['schedules'] = [];
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- JURNAL MENGAJAR ---
    if ($action === 'journals_create') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($classId === '' || $subject === '' || $topic === '') jsonResponse(['error' => 'Kelas, mata pelajaran, dan pokok bahasan wajib diisi.'], 400);
        $lr = Database::readJsonShard('learning');
        $journals = $lr['journals'] ?? [];
        $id = uid('jrn');
        array_unshift($journals, [
            'id' => $id,
            'date' => trim((string)($body['date'] ?? todayIso())) ?: todayIso(),
            'classId' => $classId,
            'subject' => $subject,
            'teacherName' => trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            'hourNumber' => trim((string)($body['hourNumber'] ?? 'Jam Ke 1-2')) ?: 'Jam Ke 1-2',
            'topic' => $topic,
            'attendanceSummary' => trim((string)($body['attendanceSummary'] ?? 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0')) ?: 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0',
            'notes' => trim((string)($body['notes'] ?? '')),
            'createdAt' => todayIso(),
        ]);
        $lr['journals'] = $journals;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'journals_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $classId = trim((string)($body['classId'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($id === '' || $classId === '' || $subject === '' || $topic === '') jsonResponse(['error' => 'Data jurnal tidak lengkap.'], 400);
        $lr = Database::readJsonShard('learning');
        foreach ($lr['journals'] as $i => $j) {
            if (($j['id'] ?? '') === $id) {
                $lr['journals'][$i] = array_merge($j, [
                    'date' => trim((string)($body['date'] ?? todayIso())) ?: todayIso(),
                    'classId' => $classId,
                    'subject' => $subject,
                    'teacherName' => trim((string)($body['teacherName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
                    'hourNumber' => trim((string)($body['hourNumber'] ?? 'Jam Ke 1-2')) ?: 'Jam Ke 1-2',
                    'topic' => $topic,
                    'attendanceSummary' => trim((string)($body['attendanceSummary'] ?? 'Hadir: 30')) ?: 'Hadir: 30',
                    'notes' => trim((string)($body['notes'] ?? '')),
                ]);
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Jurnal mengajar tidak ditemukan.'], 404);
    }

    if ($action === 'journals_delete') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['journals'] ?? []) as $j) {
            if (($j['id'] ?? '') === $id) {
                $target = $j;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'journal',
                'Jurnal Mengajar',
                (string)($target['subject'] ?? '') . ' - ' . (string)($target['topic'] ?? ''),
                'Tanggal: ' . (string)($target['date'] ?? '') . ' · ' . (string)($target['hourNumber'] ?? ''),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['journal' => $target]
            );
        }
        $lr['journals'] = array_values(array_filter($lr['journals'] ?? [], static fn (array $j): bool => ($j['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    // --- MODUL AJAR ---
    if ($action === 'teaching_modules_create') {
        $requireStaff();
        $title = trim((string)($body['title'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($title === '' || $subject === '' || $topic === '') jsonResponse(['error' => 'Judul modul, mata pelajaran, dan topik wajib diisi.'], 400);
        $lr = Database::readJsonShard('learning');
        $teachingModules = $lr['teachingModules'] ?? [];
        $id = uid('mod');
        array_unshift($teachingModules, [
            'id' => $id,
            'title' => $title,
            'subject' => $subject,
            'gradeLevel' => trim((string)($body['gradeLevel'] ?? 'Kelas X (Fase E)')) ?: 'Kelas X (Fase E)',
            'semester' => in_array($body['semester'] ?? 'Genap', ['Ganjil', 'Genap'], true) ? $body['semester'] : 'Genap',
            'allocatedHours' => trim((string)($body['allocatedHours'] ?? '2 x 45 Menit')) ?: '2 x 45 Menit',
            'topic' => $topic,
            'learningObjectives' => trim((string)($body['learningObjectives'] ?? '')),
            'pancasilaDimensions' => is_array($body['pancasilaDimensions'] ?? null) ? array_values(array_map('strval', $body['pancasilaDimensions'])) : [],
            'learningModel' => trim((string)($body['learningModel'] ?? 'Problem Based Learning (PBL)')) ?: 'Problem Based Learning (PBL)',
            'activities' => trim((string)($body['activities'] ?? '')),
            'assessment' => trim((string)($body['assessment'] ?? '')),
            'fileUrl' => trim((string)($body['fileUrl'] ?? '')),
            'authorName' => trim((string)($body['authorName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
            'createdAt' => todayIso(),
        ]);
        $lr['teachingModules'] = $teachingModules;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'teaching_modules_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $title = trim((string)($body['title'] ?? ''));
        $subject = trim((string)($body['subject'] ?? ''));
        $topic = trim((string)($body['topic'] ?? ''));
        if ($id === '' || $title === '' || $subject === '' || $topic === '') jsonResponse(['error' => 'Data modul ajar tidak lengkap.'], 400);
        $lr = Database::readJsonShard('learning');
        foreach ($lr['teachingModules'] as $i => $m) {
            if (($m['id'] ?? '') === $id) {
                $lr['teachingModules'][$i] = array_merge($m, [
                    'title' => $title,
                    'subject' => $subject,
                    'gradeLevel' => trim((string)($body['gradeLevel'] ?? 'Kelas X (Fase E)')) ?: 'Kelas X (Fase E)',
                    'semester' => in_array($body['semester'] ?? 'Genap', ['Ganjil', 'Genap'], true) ? $body['semester'] : 'Genap',
                    'allocatedHours' => trim((string)($body['allocatedHours'] ?? '2 x 45 Menit')) ?: '2 x 45 Menit',
                    'topic' => $topic,
                    'learningObjectives' => trim((string)($body['learningObjectives'] ?? '')),
                    'pancasilaDimensions' => is_array($body['pancasilaDimensions'] ?? null) ? array_values(array_map('strval', $body['pancasilaDimensions'])) : [],
                    'learningModel' => trim((string)($body['learningModel'] ?? 'Problem Based Learning (PBL)')) ?: 'Problem Based Learning (PBL)',
                    'activities' => trim((string)($body['activities'] ?? '')),
                    'assessment' => trim((string)($body['assessment'] ?? '')),
                    'fileUrl' => trim((string)($body['fileUrl'] ?? '')),
                    'authorName' => trim((string)($body['authorName'] ?? 'Guru Pengampu')) ?: 'Guru Pengampu',
                ]);
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Modul ajar tidak ditemukan.'], 404);
    }

    if ($action === 'teaching_modules_save_url') {
        $requireStaff();
        $subject = trim((string)($body['subject'] ?? ''));
        $fileUrl = trim((string)($body['fileUrl'] ?? ''));
        if ($subject === '') {
            jsonResponse(['error' => 'Mata pelajaran wajib diisi.'], 400);
        }
        $lr = Database::readJsonShard('learning');
        $mods = $lr['teachingModules'] ?? [];
        foreach ($mods as $idx => $m) {
            if (($m['subject'] ?? '') === $subject) {
                $mods[$idx]['fileUrl'] = $fileUrl;
                $mods[$idx]['createdAt'] = todayIso();
                $lr['teachingModules'] = $mods;
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true, 'id' => (string)$m['id']]);
            }
        }
        $id = uid('mod');
        $mods[] = [
            'id' => $id,
            'title' => 'Modul Ajar ' . $subject,
            'subject' => $subject,
            'gradeLevel' => 'Kelas X (Fase E)',
            'semester' => 'Genap',
            'allocatedHours' => '2 x 45 Menit',
            'topic' => $subject,
            'learningObjectives' => '',
            'pancasilaDimensions' => [],
            'learningModel' => 'Problem Based Learning',
            'activities' => '',
            'assessment' => '',
            'fileUrl' => $fileUrl,
            'authorName' => 'Guru Pengampu',
            'createdAt' => todayIso(),
        ];
        $lr['teachingModules'] = $mods;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'teaching_modules_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['teachingModules'] ?? []) as $m) {
            if (($m['id'] ?? '') === $id) {
                $target = $m;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'teaching_module',
                'Modul Ajar',
                (string)($target['title'] ?? ''),
                (string)($target['subject'] ?? '') . ' · ' . (string)($target['gradeLevel'] ?? ''),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['teachingModule' => $target]
            );
        }
        $lr['teachingModules'] = array_values(array_filter($lr['teachingModules'] ?? [], static fn (array $m): bool => ($m['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    // --- RUANG CURHAT ---
    if ($action === 'curhat_create') {
        $message = trim((string)($body['message'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        if ($message === '' || $classId === '') jsonResponse(['error' => 'Isi curhat dan kelas wajib diisi.'], 400);
        $lr = Database::readJsonShard('learning');
        $curhat = $lr['curhat'] ?? [];
        $id = uid('cur');
        $isAnon = !empty($body['isAnonymous']);
        array_unshift($curhat, [
            'id' => $id,
            'studentName' => $isAnon ? 'Siswa Anonim' : (trim((string)($body['studentName'] ?? 'Siswa')) ?: 'Siswa'),
            'isAnonymous' => $isAnon,
            'classId' => $classId,
            'category' => in_array($body['category'] ?? 'Lainnya', ['Akademik', 'Pertemanan', 'Keluarga', 'Motivasi', 'Lainnya'], true) ? $body['category'] : 'Lainnya',
            'mood' => in_array($body['mood'] ?? 'Berharap', ['Cemas', 'Sedih', 'Lelah', 'Bingung', 'Berharap'], true) ? $body['mood'] : 'Berharap',
            'message' => $message,
            'status' => 'Menunggu',
            'teacherReply' => '',
            'repliedAt' => '',
            'createdAt' => todayIso(),
        ]);
        $lr['curhat'] = $curhat;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'curhat_reply') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $reply = trim((string)($body['teacherReply'] ?? ''));
        $status = in_array($body['status'] ?? '', ['Menunggu', 'Ditanggapi', 'Selesai'], true)
            ? $body['status']
            : ($reply !== '' ? 'Ditanggapi' : 'Menunggu');
        $lr = Database::readJsonShard('learning');
        foreach ($lr['curhat'] as $i => $c) {
            if (($c['id'] ?? '') === $id) {
                $lr['curhat'][$i]['teacherReply'] = $reply;
                $lr['curhat'][$i]['status'] = $status;
                $lr['curhat'][$i]['repliedAt'] = $reply !== '' ? todayIso() : '';
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Curhat tidak ditemukan.'], 404);
    }

    if ($action === 'curhat_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['curhat'] ?? []) as $c) {
            if (($c['id'] ?? '') === $id) {
                $target = $c;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'curhat',
                'Ruang Curhat',
                (string)($target['studentName'] ?? '') . ' (' . (string)($target['category'] ?? '') . ')',
                mb_substr((string)($target['message'] ?? ''), 0, 120),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['entry' => $target]
            );
        }
        $lr['curhat'] = array_values(array_filter($lr['curhat'] ?? [], static fn (array $c): bool => ($c['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    // --- KEDISIPLINAN ---
    if ($action === 'discipline_rule_create') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama pelanggaran dan bobot poin wajib diisi.'], 400);
        $lr = Database::readJsonShard('learning');
        $rules = $lr['violationRules'] ?? [];
        $id = uid('rule');
        $rules[] = [
            'id' => $id,
            'code' => trim((string)($body['code'] ?? '')) ?: ('P-' . str_pad((string)(count($rules) + 1), 2, '0', STR_PAD_LEFT)),
            'name' => $name,
            'category' => in_array($body['category'] ?? 'Ringan', ['Ringan', 'Sedang', 'Berat'], true) ? $body['category'] : 'Ringan',
            'points' => max(0, (int)($body['points'] ?? 0)),
            'sanctionGuide' => trim((string)($body['sanctionGuide'] ?? 'Teguran dan pembinaan wali kelas')),
        ];
        $lr['violationRules'] = $rules;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'discipline_rules_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records) || count($records) === 0) {
            jsonResponse(['error' => 'Data impor kategori pelanggaran kosong atau tidak valid.'], 400);
        }
        $lr = Database::readJsonShard('learning');
        $rules = $lr['violationRules'] ?? [];
        $createdCount = 0;
        $updatedCount = 0;

        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $cleanName = trim((string)($inc['name'] ?? ''));
            if ($cleanName === '') continue;

            $rawCode = trim((string)($inc['code'] ?? ''));
            $rawCat = strtolower(trim((string)($inc['category'] ?? '')));
            $cleanCategory = str_contains($rawCat, 'berat') ? 'Berat' : (str_contains($rawCat, 'sedang') ? 'Sedang' : 'Ringan');
            $cleanPoints = max(0, (int)round((float)($inc['points'] ?? 0)));
            $cleanSanction = trim((string)($inc['sanctionGuide'] ?? '')) ?: 'Teguran dan pembinaan wali kelas';

            $existingIdx = -1;
            if ($rawCode !== '') {
                foreach ($rules as $idx => $r) {
                    if (strtolower(trim((string)($r['code'] ?? ''))) === strtolower($rawCode)) {
                        $existingIdx = $idx;
                        break;
                    }
                }
            }
            if ($existingIdx === -1) {
                foreach ($rules as $idx => $r) {
                    if (strtolower(trim((string)($r['name'] ?? ''))) === strtolower($cleanName)) {
                        $existingIdx = $idx;
                        break;
                    }
                }
            }

            if ($existingIdx >= 0) {
                $prev = $rules[$existingIdx];
                $rules[$existingIdx] = array_merge($prev, [
                    'code' => $rawCode !== '' ? $rawCode : ($prev['code'] ?? ''),
                    'name' => $cleanName,
                    'category' => $cleanCategory,
                    'points' => $cleanPoints,
                    'sanctionGuide' => $cleanSanction,
                ]);
                $updatedCount++;
            } else {
                $nextCode = $rawCode;
                if ($nextCode === '') {
                    $seq = count($rules) + 1;
                    do {
                        $nextCode = 'P-' . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
                        $seq++;
                        $dup = false;
                        foreach ($rules as $r) {
                            if (strtolower(trim((string)($r['code'] ?? ''))) === strtolower($nextCode)) {
                                $dup = true;
                                break;
                            }
                        }
                    } while ($dup);
                }
                $rules[] = [
                    'id' => uid('rule'),
                    'code' => $nextCode,
                    'name' => $cleanName,
                    'category' => $cleanCategory,
                    'points' => $cleanPoints,
                    'sanctionGuide' => $cleanSanction,
                ];
                $createdCount++;
            }
        }

        if ($createdCount === 0 && $updatedCount === 0) {
            jsonResponse(['error' => 'Tidak ada data kategori pelanggaran valid yang dapat diimpor.'], 400);
        }

        $lr['violationRules'] = $rules;
        Database::writeJsonShard('learning', $lr);
        jsonResponse([
            'ok' => true,
            'createdCount' => $createdCount,
            'updatedCount' => $updatedCount,
            'total' => $createdCount + $updatedCount,
        ]);
    }

    if ($action === 'discipline_rule_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $name = trim((string)($body['name'] ?? ''));
        if ($id === '' || $name === '') jsonResponse(['error' => 'Data aturan tidak lengkap.'], 400);
        $lr = Database::readJsonShard('learning');
        foreach ($lr['violationRules'] as $i => $r) {
            if (($r['id'] ?? '') === $id) {
                $lr['violationRules'][$i] = [
                    'id' => $id,
                    'code' => trim((string)($body['code'] ?? ($r['code'] ?? ''))),
                    'name' => $name,
                    'category' => in_array($body['category'] ?? 'Ringan', ['Ringan', 'Sedang', 'Berat'], true) ? $body['category'] : 'Ringan',
                    'points' => max(0, (int)($body['points'] ?? 0)),
                    'sanctionGuide' => trim((string)($body['sanctionGuide'] ?? '')),
                ];
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true]);
            }
        }
        jsonResponse(['error' => 'Aturan tidak ditemukan.'], 404);
    }

    if ($action === 'discipline_rule_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['violationRules'] ?? []) as $r) {
            if (($r['id'] ?? '') === $id) {
                $target = $r;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'violation-rule',
                'Aturan Pelanggaran',
                (string)($target['code'] ?? '') . ' — ' . (string)($target['name'] ?? ''),
                'Kategori ' . (string)($target['category'] ?? '') . ' · +' . (int)($target['points'] ?? 0) . ' poin',
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['rule' => $target]
            );
        }
        $lr['violationRules'] = array_values(array_filter($lr['violationRules'] ?? [], static fn (array $r): bool => ($r['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_rules_delete_all') {
        $requireAdmin();
        $lr = Database::readJsonShard('learning');
        $rulesList = $lr['violationRules'] ?? [];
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
        $lr['violationRules'] = [];
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'discipline_record_create') {
        $requireStaff();
        $date = trim((string)($body['date'] ?? ''));
        $classId = trim((string)($body['classId'] ?? ''));
        $studentId = trim((string)($body['studentId'] ?? ''));
        $ruleId = trim((string)($body['ruleId'] ?? ''));
        if ($date === '' || $classId === '' || $studentId === '') {
            jsonResponse(['error' => 'Tanggal, kelas, dan siswa wajib diisi.'], 400);
        }
        $lr = Database::readJsonShard('learning');
        $rulesById = [];
        foreach (($lr['violationRules'] ?? []) as $r) {
            $rid = (string)($r['id'] ?? '');
            if ($rid !== '') {
                $rulesById[$rid] = $r;
            }
        }

        $fStatus = in_array($body['followUpStatus'] ?? '', ['Dalam Pembinaan', 'Selesai'], true) ? $body['followUpStatus'] : 'Belum Ditindak';

        $master = Database::readJsonShard('master');
        $homeroom = 'Guru Piket';
        foreach (($master['classes'] ?? []) as $c) {
            if (($c['id'] ?? '') === $classId && !empty($c['homeroomTeacher'])) {
                $homeroom = (string)$c['homeroomTeacher'];
                break;
            }
        }
        $reporter = trim((string)($body['reportedBy'] ?? '')) ?: $homeroom;
        $descText = trim((string)($body['description'] ?? ''));
        $actionText = trim((string)($body['followUpAction'] ?? ''));
        $fDate = $fStatus !== 'Belum Ditindak' ? $date : '';
        $fBy = $fStatus !== 'Belum Ditindak' ? $reporter : '';
        $createdAt = date(DATE_ATOM);

        $rawRuleIds = is_array($body['ruleIds'] ?? null) ? $body['ruleIds'] : [];
        $uniqueRuleIds = [];
        foreach ($rawRuleIds as $rid) {
            $cleanId = trim((string)$rid);
            if ($cleanId !== '' && !in_array($cleanId, $uniqueRuleIds, true)) {
                $uniqueRuleIds[] = $cleanId;
            }
        }

        $records = $lr['disciplineRecords'] ?? [];

        if (count($uniqueRuleIds) > 0) {
            $matchedRules = [];
            foreach ($uniqueRuleIds as $rid) {
                if (isset($rulesById[$rid])) {
                    $matchedRules[] = $rulesById[$rid];
                }
            }
            if (count($matchedRules) === 0) {
                jsonResponse(['error' => 'Jenis pelanggaran yang dipilih tidak ditemukan.'], 400);
            }

            $createdIds = [];
            $totalPoints = 0;
            $newEntries = [];
            foreach ($matchedRules as $rule) {
                $id = uid('disc');
                $pts = max(0, (int)($rule['points'] ?? 0));
                $newEntries[] = [
                    'id' => $id,
                    'date' => $date,
                    'classId' => $classId,
                    'studentId' => $studentId,
                    'ruleId' => (string)($rule['id'] ?? ''),
                    'violationName' => (string)($rule['name'] ?? ''),
                    'category' => (string)($rule['category'] ?? 'Ringan'),
                    'points' => $pts,
                    'description' => $descText,
                    'reportedBy' => $reporter,
                    'followUpStatus' => $fStatus,
                    'followUpAction' => $actionText,
                    'followUpDate' => $fDate,
                    'followUpBy' => $fBy,
                    'followUpAttachments' => [],
                    'createdAt' => $createdAt,
                ];
                $createdIds[] = $id;
                $totalPoints += $pts;
            }
            $lr['disciplineRecords'] = array_merge($newEntries, $records);
            Database::writeJsonShard('learning', $lr);
            jsonResponse([
                'ok' => true,
                'id' => $createdIds[0],
                'ids' => $createdIds,
                'count' => count($createdIds),
                'totalPoints' => $totalPoints,
            ], 201);
        }

        $rule = $rulesById[$ruleId] ?? null;
        $vName = trim((string)($body['violationName'] ?? ($rule['name'] ?? '')));
        if ($vName === '') jsonResponse(['error' => 'Jenis pelanggaran wajib dipilih atau diisi.'], 400);
        $cat = in_array($body['category'] ?? '', ['Ringan', 'Sedang', 'Berat'], true) ? $body['category'] : ($rule['category'] ?? 'Ringan');
        $pts = $rule
            ? max(0, (int)($rule['points'] ?? 0))
            : (($body['points'] ?? '') !== '' ? max(0, (int)$body['points']) : 5);

        $id = uid('disc');
        array_unshift($records, [
            'id' => $id,
            'date' => $date,
            'classId' => $classId,
            'studentId' => $studentId,
            'ruleId' => $ruleId ?: ($rule['id'] ?? ''),
            'violationName' => $vName,
            'category' => $cat,
            'points' => $pts,
            'description' => $descText,
            'reportedBy' => $reporter,
            'followUpStatus' => $fStatus,
            'followUpAction' => $actionText,
            'followUpDate' => $fDate,
            'followUpBy' => $fBy,
            'followUpAttachments' => [],
            'createdAt' => $createdAt,
        ]);
        $lr['disciplineRecords'] = $records;
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'id' => $id, 'count' => 1, 'totalPoints' => $pts], 201);
    }

    if ($action === 'discipline_record_followup') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $fStatus = in_array($body['followUpStatus'] ?? '', ['Belum Ditindak', 'Dalam Pembinaan', 'Selesai'], true) ? $body['followUpStatus'] : 'Belum Ditindak';
        $fAction = trim((string)($body['followUpAction'] ?? ''));
        $fDate = $fStatus === 'Belum Ditindak' ? '' : (trim((string)($body['followUpDate'] ?? '')) ?: todayIso());
        $fBy = $fStatus === 'Belum Ditindak' ? '' : (trim((string)($body['followUpBy'] ?? '')) ?: 'Wali Kelas / Guru BK');
        $hasAttachments = array_key_exists('followUpAttachments', $body);
        $fAttachments = $hasAttachments
            ? sksdSanitizeDisciplineAttachments($body['followUpAttachments'] ?? [])
            : null;
        $lr = Database::readJsonShard('learning');
        foreach ($lr['disciplineRecords'] as $i => $d) {
            if (($d['id'] ?? '') === $id) {
                $lr['disciplineRecords'][$i]['followUpStatus'] = $fStatus;
                $lr['disciplineRecords'][$i]['followUpAction'] = $fAction;
                $lr['disciplineRecords'][$i]['followUpDate'] = $fDate;
                $lr['disciplineRecords'][$i]['followUpBy'] = $fBy;
                if ($hasAttachments) {
                    $lr['disciplineRecords'][$i]['followUpAttachments'] = $fAttachments;
                }
                Database::writeJsonShard('learning', $lr);
                jsonResponse(['ok' => true, 'followUpAttachments' => $lr['disciplineRecords'][$i]['followUpAttachments'] ?? []]);
            }
        }
        jsonResponse(['error' => 'Catatan kedisiplinan tidak ditemukan.'], 404);
    }

    if ($action === 'discipline_record_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $lr = Database::readJsonShard('learning');
        $target = null;
        foreach (($lr['disciplineRecords'] ?? []) as $d) {
            if (($d['id'] ?? '') === $id) {
                $target = $d;
                break;
            }
        }
        if ($target) {
            $master = Database::readJsonShard('master');
            $stuName = 'Siswa';
            foreach (($master['students'] ?? []) as $s) {
                if (($s['id'] ?? '') === ($target['studentId'] ?? '')) {
                    $stuName = (string)$s['name'];
                    break;
                }
            }
            sksdArchiveDeletedItem(
                'discipline-record',
                'Catatan Kedisiplinan',
                $stuName . ' — ' . (string)($target['violationName'] ?? ''),
                (string)($target['date'] ?? '') . ' · +' . (int)($target['points'] ?? 0) . ' poin (' . (string)($target['category'] ?? '') . ')',
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['record' => $target]
            );
        }
        $lr['disciplineRecords'] = array_values(array_filter($lr['disciplineRecords'] ?? [], static fn (array $d): bool => ($d['id'] ?? '') !== $id));
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'discipline_records_delete_all') {
        $requireAdmin();
        $lr = Database::readJsonShard('learning');
        $recList = $lr['disciplineRecords'] ?? [];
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
        $lr['disciplineRecords'] = [];
        Database::writeJsonShard('learning', $lr);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- RAPORT STS ---
    if ($action === 'sts_scores_save_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai STS tidak valid.'], 400);
        $sts = Database::readJsonShard('sts');
        $scores = $sts['stsScores'] ?? [];
        $indexById = [];
        foreach ($scores as $i => $s) {
            if (!empty($s['id'])) $indexById[(string)$s['id']] = $i;
        }
        $normScore = static function ($v): ?int {
            if ($v === null) return null;
            $str = str_replace(',', '.', trim((string)$v));
            if ($str === '' || !is_numeric($str)) return null;
            return max(0, min(100, (int)round((float)$str)));
        };
        $savedCount = 0;
        foreach ($records as $inc) {
            if (!is_array($inc)) continue;
            $classId = trim((string)($inc['classId'] ?? ''));
            $studentId = trim((string)($inc['studentId'] ?? ''));
            $subject = trim((string)($inc['subject'] ?? ''));
            if ($classId === '' || $studentId === '' || $subject === '') continue;
            $sem = ($inc['semester'] ?? '') === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
            $ay = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
            $id = "{$classId}__{$ay}__{$sem}__{$subject}__{$studentId}";
            $kkmStr = str_replace(',', '.', trim((string)($inc['kkm'] ?? '75')));
            $kkmVal = ($kkmStr !== '' && is_numeric($kkmStr) && (float)$kkmStr > 0)
                ? max(0, min(100, (int)round((float)$kkmStr)))
                : 75;
            $item = [
                'id' => $id,
                'studentId' => $studentId,
                'classId' => $classId,
                'academicYear' => $ay,
                'semester' => $sem,
                'subject' => $subject,
                'tp1' => $normScore($inc['tp1'] ?? null),
                'tp2' => $normScore($inc['tp2'] ?? null),
                'tp3' => $normScore($inc['tp3'] ?? null),
                'kkm' => $kkmVal,
                'score' => $normScore($inc['score'] ?? null),
                'competencyNote' => trim((string)($inc['competencyNote'] ?? '')),
                'updatedAt' => date(DATE_ATOM),
            ];
            if (isset($indexById[$id])) {
                $scores[$indexById[$id]] = $item;
            } else {
                $indexById[$id] = count($scores);
                $scores[] = $item;
            }
            $savedCount++;
        }
        $sts['stsScores'] = $scores;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'count' => $savedCount]);
    }

    if ($action === 'sts_scores_delete_bulk') {
        $requireStaff();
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

        $sts = Database::readJsonShard('sts');
        $allSts = is_array($sts['stsScores'] ?? null) ? $sts['stsScores'] : [];
        $matchesTarget = static function (array $r) use ($scope, $classId, $academicYear, $semester, $subject): bool {
            if ($scope === 'all') return true;
            if (trim((string)($r['classId'] ?? '')) !== $classId) return false;
            if ($academicYear !== '' && trim((string)($r['academicYear'] ?? '')) !== $academicYear) return false;
            if ($semester !== '' && trim((string)($r['semester'] ?? '')) !== $semester) return false;
            if ($scope === 'subject' && trim((string)($r['subject'] ?? '')) !== $subject) return false;
            return true;
        };
        $targetRecords = array_values(array_filter($allSts, $matchesTarget));
        $remainingRecords = array_values(array_filter($allSts, static fn (array $r): bool => !$matchesTarget($r)));
        $count = count($targetRecords);

        if ($count > 0) {
            $m = Database::readJsonShard('master');
            $className = $classId;
            if ($classId !== '') {
                foreach (($m['classes'] ?? []) as $c) {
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

        $sts['stsScores'] = $remainingRecords;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'sts_attendance_save_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data ketidakhadiran STS tidak valid.'], 400);
        $sts = Database::readJsonShard('sts');
        $attList = $sts['stsAttendance'] ?? [];
        $indexById = [];
        foreach ($attList as $i => $a) {
            if (!empty($a['id'])) $indexById[(string)$a['id']] = $i;
        }
        foreach ($records as $inc) {
            $classId = (string)($inc['classId'] ?? '');
            $studentId = (string)($inc['studentId'] ?? '');
            if ($classId === '' || $studentId === '') continue;
            $sem = ($inc['semester'] ?? '') === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
            $ay = trim((string)($inc['academicYear'] ?? '2026/2027')) ?: '2026/2027';
            $id = "{$classId}__{$ay}__{$sem}__{$studentId}";
            $item = [
                'id' => $id,
                'studentId' => $studentId,
                'classId' => $classId,
                'academicYear' => $ay,
                'semester' => $sem,
                'sakit' => max(0, (int)($inc['sakit'] ?? 0)),
                'izin' => max(0, (int)($inc['izin'] ?? 0)),
                'alpha' => max(0, (int)($inc['alpha'] ?? 0)),
                'homeroomNote' => trim((string)($inc['homeroomNote'] ?? '')),
                'updatedAt' => date(DATE_ATOM),
            ];
            if (isset($indexById[$id])) {
                $attList[$indexById[$id]] = $item;
            } else {
                $indexById[$id] = count($attList);
                $attList[] = $item;
            }
        }
        $sts['stsAttendance'] = $attList;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'count' => count($records)]);
    }

    if ($action === 'sts_settings_save') {
        $requireStaff();
        $set = Database::readJsonShard('settings');
        $existing = SchoolRepository::normalizeStsSettings(is_array($set['stsSettings'] ?? null) ? $set['stsSettings'] : null);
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
            if (strlen($trimmed) > (int)(1.8 * 1024 * 1024)) return null;
            if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$#', $trimmed)) return null;
            return $trimmed;
        };
        $nextLogoLeft = array_key_exists('logoLeft', $body) ? $validateStsLogo($body['logoLeft'], (string)($existing['logoLeft'] ?? '')) : (string)($existing['logoLeft'] ?? '');
        $nextLogoRight = array_key_exists('logoRight', $body) ? $validateStsLogo($body['logoRight'], (string)($existing['logoRight'] ?? '')) : (string)($existing['logoRight'] ?? '');
        if ($nextLogoLeft === null || $nextLogoRight === null) {
            jsonResponse(['error' => 'Logo harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid (maksimal 1,5 MB).'], 400);
        }
        $nextKop = SchoolRepository::normalizeKopLines(is_array($body['kopLines'] ?? null) ? $body['kopLines'] : ($existing['kopLines'] ?? null));
        $updated = SchoolRepository::normalizeStsSettings([
            'schoolName' => array_key_exists('schoolName', $body) ? (trim((string)$body['schoolName']) ?: ($nextKop['line3']['text'] ?? $existing['schoolName'])) : ($nextKop['line3']['text'] ?? $existing['schoolName']),
            'schoolAddress' => array_key_exists('schoolAddress', $body) ? trim((string)$body['schoolAddress']) : ($nextKop['line5']['text'] ?? $existing['schoolAddress']),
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
        $set['stsSettings'] = $updated;
        Database::writeJsonShard('settings', $set);
        jsonResponse($updated);
    }

    if ($action === 'sts_settings_reset') {
        $requireStaff();
        $set = Database::readJsonShard('settings');
        $defaults = SchoolRepository::defaultStsSettings();
        $set['stsSettings'] = $defaults;
        Database::writeJsonShard('settings', $set);
        jsonResponse($defaults);
    }

    if ($action === 'raport_semester_subject_order') {
        $requireStaff();
        $set = Database::readJsonShard('settings');
        $existing = SchoolRepository::normalizeStsSettings(is_array($set['stsSettings'] ?? null) ? $set['stsSettings'] : null);
        $rawOrder = $body['subjectOrder'] ?? ($body['order'] ?? null);
        $existing['semesterSubjectOrder'] = SchoolRepository::normalizeSemesterSubjectOrder(
            is_array($rawOrder) ? $rawOrder : null
        );
        $updated = SchoolRepository::normalizeStsSettings($existing);
        $set['stsSettings'] = $updated;
        Database::writeJsonShard('settings', $set);
        jsonResponse($updated);
    }

    if ($action === 'raport_semester_pak_classes') {
        $requireStaff();
        $set = Database::readJsonShard('settings');
        $existing = SchoolRepository::normalizeStsSettings(is_array($set['stsSettings'] ?? null) ? $set['stsSettings'] : null);
        $existing['semesterPakClassIds'] = SchoolRepository::normalizeSemesterPakClassIds(
            is_array($body['classIds'] ?? null) ? $body['classIds'] : []
        );
        $updated = SchoolRepository::normalizeStsSettings($existing);
        $set['stsSettings'] = $updated;
        Database::writeJsonShard('settings', $set);
        jsonResponse($updated);
    }

    // --- ANALISIS NILAI TKA ---
    if ($action === 'tka_scores_save_bulk') {
        $meRole = (string)($me['role'] ?? '');
        $isStudentCaller = ($meRole === 'siswa');
        $meIsStaff = in_array($meRole, ['admin', 'guru', 'sekretaris'], true);
        if (!$meIsStaff && !($isStudentCaller && isMenuAllowed($me, 'analisis-tka-tka'))) {
            jsonResponse(['error' => 'Akses ditolak. Anda tidak memiliki izin menyimpan nilai TKA ini.'], 403);
        }
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai TKA tidak valid.'], 400);
        $sts = Database::readJsonShard('sts');
        $tkaList = $sts['tkaScores'] ?? [];
        $indexById = [];
        foreach ($tkaList as $i => $t) {
            if (!empty($t['id'])) $indexById[(string)$t['id']] = $i;
        }
        $normVal = static function ($v): ?float {
            if ($v === null || trim((string)$v) === '' || !is_numeric($v)) return null;
            return round(max(0.0, min(100.0, (float)$v)), 2);
        };
        $subKeys = ['matematika', 'bahasa_indonesia', 'bahasa_inggris', 'ipa', 'ips', 'ppkn', 'agama', 'pak'];
        $semKeys = ['s1', 's2', 's3', 's4', 's5'];
        $actorStudentId = trim((string)($me['studentId'] ?? ''));
        $actorClassId = trim((string)($me['classId'] ?? ''));
        $actorLocked = !empty($me['lockLoginSelection']);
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
                $existingItem = isset($indexById[$id]) && is_array($tkaList[$indexById[$id]] ?? null)
                    ? $tkaList[$indexById[$id]]
                    : null;
                $incSubs = ($existingItem && is_array($existingItem['subjects'] ?? null)) ? $existingItem['subjects'] : [];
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
            $item = [
                'id' => $id,
                'studentId' => $studentId,
                'classId' => $classId,
                'subjects' => $subjects,
                'tkaMat' => $tkaMat,
                'tkaBin' => $tkaBin,
                'customScores' => $customScores,
                'updatedAt' => date(DATE_ATOM),
            ];
            if (isset($indexById[$id])) {
                $tkaList[$indexById[$id]] = $item;
            } else {
                $indexById[$id] = count($tkaList);
                $tkaList[] = $item;
            }
            $saved++;
        }
        $sts['tkaScores'] = $tkaList;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'count' => $saved]);
    }

    if ($action === 'tka_scores_delete_all') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $sts = Database::readJsonShard('sts');
        $master = Database::readJsonShard('master');
        $allTka = is_array($sts['tkaScores'] ?? null) ? $sts['tkaScores'] : [];
        $targetRecords = $classId !== ''
            ? array_values(array_filter($allTka, static fn (array $r): bool => trim((string)($r['classId'] ?? '')) === $classId))
            : $allTka;
        $count = count($targetRecords);
        if ($count > 0) {
            $className = $classId;
            if ($classId !== '') {
                foreach ($master['classes'] ?? [] as $c) {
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
        $sts['tkaScores'] = $classId !== ''
            ? array_values(array_filter($allTka, static fn (array $r): bool => trim((string)($r['classId'] ?? '')) !== $classId))
            : [];
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    if ($action === 'tka_subjects_save') {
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
        $sts = Database::readJsonShard('sts');
        $sts['tkaCustomSubjects'] = $subjects;
        $validIds = array_flip(array_map(static fn (array $s): string => $s['id'], $subjects));
        $tkaList = $sts['tkaScores'] ?? [];
        foreach ($tkaList as $idx => $rec) {
            if (!is_array($rec)) continue;
            $cs = is_array($rec['customScores'] ?? null) ? $rec['customScores'] : [];
            $modified = false;
            foreach (array_keys($cs) as $k) {
                if (!isset($validIds[$k])) {
                    unset($cs[$k]);
                    $modified = true;
                }
            }
            $nextMat = isset($validIds['tka-mat']) ? ($rec['tkaMat'] ?? null) : null;
            $nextBin = isset($validIds['tka-bin']) ? ($rec['tkaBin'] ?? null) : null;
            if ($nextMat !== ($rec['tkaMat'] ?? null) || $nextBin !== ($rec['tkaBin'] ?? null)) {
                $modified = true;
            }
            if ($modified) {
                $rec['customScores'] = $cs;
                $rec['tkaMat'] = $nextMat;
                $rec['tkaBin'] = $nextBin;
                $tkaList[$idx] = $rec;
            }
        }
        $sts['tkaScores'] = $tkaList;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'subjects' => $subjects]);
    }

    // --- RAPORT SEMESTER ---
    if ($action === 'semester_scores_save_bulk') {
        $requireStaff();
        $records = $body['records'] ?? [];
        if (!is_array($records)) jsonResponse(['error' => 'Format data nilai raport semester tidak valid.'], 400);
        $sts = Database::readJsonShard('sts');
        $semList = $sts['semesterScores'] ?? [];
        $indexById = [];
        foreach ($semList as $i => $r) {
            if (!empty($r['id'])) $indexById[(string)$r['id']] = $i;
        }
        $normVal = static function ($v): ?float {
            if ($v === null || trim((string)$v) === '' || !is_numeric($v)) return null;
            return round(max(0.0, min(100.0, (float)$v)), 2);
        };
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
            $item = [
                'id' => $id,
                'studentId' => $studentId,
                'classId' => $classId,
                'academicYear' => $academicYear,
                'semester' => $semester,
                'scores' => $cleanScores,
                'updatedAt' => date(DATE_ATOM),
            ];
            if (isset($indexById[$id])) {
                $semList[$indexById[$id]] = $item;
            } else {
                $indexById[$id] = count($semList);
                $semList[] = $item;
            }
            $saved++;
        }
        $sts['semesterScores'] = $semList;
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'count' => $saved]);
    }

    if ($action === 'semester_scores_delete_all') {
        $requireStaff();
        $classId = trim((string)($body['classId'] ?? ''));
        $academicYear = trim((string)($body['academicYear'] ?? ''));
        $semester = trim((string)($body['semester'] ?? ''));
        $sts = Database::readJsonShard('sts');
        $master = Database::readJsonShard('master');
        $allSem = is_array($sts['semesterScores'] ?? null) ? $sts['semesterScores'] : [];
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
                foreach ($master['classes'] ?? [] as $c) {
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
        $sts['semesterScores'] = array_values(array_filter($allSem, static fn (array $r): bool => !$matchesTarget($r)));
        Database::writeJsonShard('sts', $sts);
        jsonResponse(['ok' => true, 'deletedCount' => $count]);
    }

    // --- MATA PELAJARAN ---
    if ($action === 'subjects_create') {
        $requireStaff();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') jsonResponse(['error' => 'Nama mata pelajaran wajib diisi.'], 400);
        $master = Database::readJsonShard('master');
        $items = $master['subjectItems'] ?? [];
        foreach ($items as $s) {
            if (strtolower(trim((string)($s['name'] ?? ''))) === strtolower($name)) {
                jsonResponse(['error' => 'Mata pelajaran dengan nama tersebut sudah terdaftar.'], 409);
            }
        }
        $groups = ['Umum', 'MIPA & Teknologi', 'Bahasa & Sastra', 'Keterampilan & Muatan Lokal'];
        $id = uid('sub');
        $items[] = [
            'id' => $id,
            'code' => trim((string)($body['code'] ?? '')) ?: ('MP-' . str_pad((string)(count($items) + 1), 2, '0', STR_PAD_LEFT)),
            'name' => $name,
            'group' => in_array($body['group'] ?? 'Umum', $groups, true) ? $body['group'] : 'Umum',
            'kkm' => max(0, min(100, (int)($body['kkm'] ?? 75))),
            'hoursPerWeek' => max(1, min(20, (int)($body['hoursPerWeek'] ?? 2))),
            'teacherName' => trim((string)($body['teacherName'] ?? 'Guru Mata Pelajaran')) ?: 'Guru Mata Pelajaran',
            'status' => ($body['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ];
        $master['subjectItems'] = $items;
        $master['subjects'] = jsonApiSyncSubjects($items);
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true, 'id' => $id], 201);
    }

    if ($action === 'subjects_update') {
        $requireStaff();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $items = $master['subjectItems'] ?? [];
        $idx = null;
        foreach ($items as $i => $s) {
            if (($s['id'] ?? '') === $id) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) jsonResponse(['error' => 'Mata pelajaran tidak ditemukan.'], 404);
        $prev = $items[$idx];
        $name = trim((string)($body['name'] ?? ($prev['name'] ?? '')));
        if ($name === '') jsonResponse(['error' => 'Nama mata pelajaran tidak boleh kosong.'], 400);
        foreach ($items as $s) {
            if (($s['id'] ?? '') !== $id && strtolower(trim((string)($s['name'] ?? ''))) === strtolower($name)) {
                jsonResponse(['error' => 'Nama mata pelajaran sudah digunakan.'], 409);
            }
        }
        $groups = ['Umum', 'MIPA & Teknologi', 'Bahasa & Sastra', 'Keterampilan & Muatan Lokal'];
        $items[$idx] = [
            'id' => $id,
            'code' => trim((string)($body['code'] ?? ($prev['code'] ?? ''))),
            'name' => $name,
            'group' => in_array($body['group'] ?? ($prev['group'] ?? 'Umum'), $groups, true) ? ($body['group'] ?? $prev['group']) : ($prev['group'] ?? 'Umum'),
            'kkm' => max(0, min(100, (int)($body['kkm'] ?? ($prev['kkm'] ?? 75)))),
            'hoursPerWeek' => max(1, min(20, (int)($body['hoursPerWeek'] ?? ($prev['hoursPerWeek'] ?? 2)))),
            'teacherName' => trim((string)($body['teacherName'] ?? ($prev['teacherName'] ?? 'Guru Mata Pelajaran'))),
            'status' => ($body['status'] ?? ($prev['status'] ?? 'Aktif')) === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ];
        if (($prev['name'] ?? '') !== $name) {
            $oldName = (string)$prev['name'];
            $master['homeroomTeachers'] = array_map(static fn (array $t): array => ($t['subjectSpecialty'] ?? '') === $oldName ? array_merge($t, ['subjectSpecialty' => $name]) : $t, $master['homeroomTeachers'] ?? []);
            $gr = Database::readJsonShard('grades');
            $gr['grades'] = array_map(static fn (array $g): array => ($g['subject'] ?? '') === $oldName ? array_merge($g, ['subject' => $name, 'id' => ($g['classId'] ?? '') . "__{$name}__" . ($g['studentId'] ?? '')]) : $g, $gr['grades'] ?? []);
            $gr['katrolConfigs'] = array_map(static fn (array $k): array => ($k['subject'] ?? '') === $oldName ? array_merge($k, ['subject' => $name, 'id' => ($k['classId'] ?? '') . "__{$name}"]) : $k, $gr['katrolConfigs'] ?? []);
            Database::writeJsonShard('grades', $gr);
            $lr = Database::readJsonShard('learning');
            $lr['materials'] = array_map(static fn (array $m): array => ($m['subject'] ?? '') === $oldName ? array_merge($m, ['subject' => $name]) : $m, $lr['materials'] ?? []);
            Database::writeJsonShard('learning', $lr);
            $sts = Database::readJsonShard('sts');
            $sts['stsScores'] = array_map(static fn (array $r): array => ($r['subject'] ?? '') === $oldName ? array_merge($r, ['subject' => $name, 'id' => ($r['classId'] ?? '') . '__' . ($r['academicYear'] ?? '') . '__' . ($r['semester'] ?? '') . "__{$name}__" . ($r['studentId'] ?? '')]) : $r, $sts['stsScores'] ?? []);
            $sts['semesterScores'] = array_map(static function (array $rec) use ($oldName, $name): array {
                if (!is_array($rec['scores'] ?? null) || !array_key_exists($oldName, $rec['scores'])) {
                    return $rec;
                }
                $scores = $rec['scores'];
                if (!array_key_exists($name, $scores)) {
                    $scores[$name] = $scores[$oldName];
                }
                unset($scores[$oldName]);
                $rec['scores'] = $scores;
                return $rec;
            }, $sts['semesterScores'] ?? []);
            Database::writeJsonShard('sts', $sts);
        }
        $master['subjectItems'] = $items;
        $master['subjects'] = jsonApiSyncSubjects($items);
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'subjects_delete') {
        $requireAdmin();
        $id = (string)($body['id'] ?? '');
        $master = Database::readJsonShard('master');
        $target = null;
        foreach (($master['subjectItems'] ?? []) as $s) {
            if (($s['id'] ?? '') === $id) {
                $target = $s;
                break;
            }
        }
        if ($target) {
            sksdArchiveDeletedItem(
                'subject',
                'Mata Pelajaran',
                (string)($target['name'] ?? '') . ' (' . (string)($target['code'] ?? '') . ')',
                (string)($target['group'] ?? '') . ' · KKM ' . (int)($target['kkm'] ?? 75),
                1,
                (string)($me['name'] ?? $me['username'] ?? 'Administrator'),
                ['subject' => $target]
            );
        }
        $items = array_values(array_filter($master['subjectItems'] ?? [], static fn (array $s): bool => ($s['id'] ?? '') !== $id));
        $master['subjectItems'] = $items;
        $master['subjects'] = jsonApiSyncSubjects($items);
        Database::writeJsonShard('master', $master);
        jsonResponse(['ok' => true]);
    }

    // --- BACKUP, RESTORE & ARSIP DATA TERHAPUS ---
    if ($action === 'backup_export') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        jsonResponse(sksdExportBackupPayload());
    }

    if ($action === 'backup_restore') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $counts = sksdRestoreBackupPayload($body);
        jsonResponse([
            'ok' => true,
            'counts' => $counts,
            'message' => 'Seluruh data aplikasi berhasil dipulihkan dari berkas backup.',
        ]);
    }

    if ($action === 'auto_backup_save') {
        $requireAdmin();
        $saved = sksdSaveAutoBackupConfig($body);
        jsonResponse(['ok' => true, 'settings' => $saved]);
    }

    if ($action === 'auto_backup_check_drive') {
        $requireAdmin();
        $driveUrl = trim((string)($body['driveUrl'] ?? ''));
        $driveFolderId = array_key_exists('driveFolderId', $body) ? (string)$body['driveFolderId'] : null;
        jsonResponse(sksdTestDriveUrlConnection($driveUrl, $driveFolderId));
    }

    if ($action === 'discipline_evidence_drive_check') {
        $requireAdmin();
        $evidenceDriveUrl = trim((string)($body['evidenceDriveUrl'] ?? ''));
        $evidenceDriveFolderId = array_key_exists('evidenceDriveFolderId', $body) ? (string)$body['evidenceDriveFolderId'] : null;
        jsonResponse(sksdTestEvidenceDriveConnection($evidenceDriveUrl, $evidenceDriveFolderId));
    }

    if ($action === 'discipline_evidence_upload') {
        $requireStaff();
        try {
            jsonResponse(sksdUploadDisciplineEvidenceToDrive($body));
        } catch (Throwable $e) {
            jsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    if ($action === 'auto_backup_send_drive') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $overrideUrl = array_key_exists('driveUrl', $body) ? (string)$body['driveUrl'] : null;
        $overrideFolderId = array_key_exists('driveFolderId', $body) ? (string)$body['driveFolderId'] : null;
        $triggerSource = ($body['triggerSource'] ?? '') === 'auto' ? 'auto' : 'manual';
        jsonResponse(sksdSendBackupToDrive($overrideUrl, $triggerSource, $overrideFolderId));
    }

    if ($action === 'database_sql') {
        $requireAdmin();
        @ini_set('memory_limit', '256M');
        $sqlContent = sksdGenerateSqlDump();
        $sqlDir = __DIR__ . '/../database';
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

    if ($action === 'trash_list') {
        $requireAdmin();
        jsonResponse(['items' => sksdListTrash(false)]);
    }

    if ($action === 'trash_restore') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        $restoredTitle = sksdRestoreTrashItem($id);
        jsonResponse(['ok' => true, 'restoredTitle' => $restoredTitle]);
    }

    if ($action === 'trash_delete') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        if (!sksdDeleteTrashItem($id)) {
            jsonResponse(['error' => 'Arsip data terhapus tidak ditemukan.'], 404);
        }
        jsonResponse(['ok' => true]);
    }

    if ($action === 'trash_clear') {
        $requireAdmin();
        $deletedCount = sksdClearTrash();
        jsonResponse(['ok' => true, 'deletedCount' => $deletedCount]);
    }

    jsonResponse(['error' => 'Endpoint API tidak ditemukan.'], 404);
}
