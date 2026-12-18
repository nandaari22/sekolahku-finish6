<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/repository.php';
require_once __DIR__ . '/includes/layout.php';

registerSksdErrorGuards();

$user = currentUser();
if (!$user) {
    safeRedirect('login.php?session_expired=1');
}

try {
    $dbUser = SchoolRepository::findUserById((string)($user['id'] ?? ''));
    if ($dbUser !== null) {
        $user['name'] = $dbUser['name'];
        $user['role'] = $dbUser['role'];
        if (array_key_exists('allowedMenus', $dbUser)) {
            $user['allowedMenus'] = $dbUser['allowedMenus'];
        } else {
            unset($user['allowedMenus']);
        }
        if (($dbUser['role'] ?? '') !== 'siswa') {
            if (!empty($dbUser['classId'])) {
                $user['classId'] = $dbUser['classId'];
            } else {
                unset($user['classId']);
            }
        } elseif (!empty($dbUser['classId'])) {
            $user['classId'] = $dbUser['classId'];
        }
        if (($dbUser['role'] ?? '') === 'siswa') {
            $user['lockLoginSelection'] = !empty($dbUser['lockLoginSelection']);
        } elseif (($dbUser['role'] ?? '') === 'sekretaris' && !empty($dbUser['classId'])) {
            $user['lockLoginSelection'] = !empty($dbUser['lockLoginSelection']);
        } else {
            unset($user['lockLoginSelection']);
        }
        $_SESSION['sksd_user'] = sanitizeSessionUser($user);
    }

    $requestedMenu = (string)($_GET['menu'] ?? getDefaultMenuForUser($user));
    if ($requestedMenu === 'curhat') {
        $requestedMenu = 'curhat-tulis';
    } elseif ($requestedMenu === 'penilaian') {
        $requestedMenu = 'penilaian-input';
    } elseif ($requestedMenu === 'kedisiplinan-pelanggaran') {
        $requestedMenu = 'kedisiplinan-catat';
    } elseif ($requestedMenu === 'kedisiplinan') {
        $discSub = trim((string)($_GET['sub'] ?? 'catat'));
        $allowedDiscSubs = ['kategori', 'catat', 'harian', 'bulanan', 'tahunan', 'tindak-lanjut', 'point'];
        $requestedMenu = 'kedisiplinan-' . (in_array($discSub, $allowedDiscSubs, true) ? $discSub : 'catat');
    } elseif ($requestedMenu === 'absensi') {
        $absSub = trim((string)($_GET['sub'] ?? 'ketidakhadiran'));
        $allowedAbsSubs = ['ketidakhadiran', 'masuk-semua', 'status-hari-ini', 'kalender', 'rekap', 'rekap-bulanan', 'rekap-tahunan', 'mbolos-input', 'mbolos-harian', 'mbolos-bulanan', 'mbolos-tahunan'];
        $requestedMenu = 'absensi-' . (in_array($absSub, $allowedAbsSubs, true) ? $absSub : 'ketidakhadiran');
    } elseif ($requestedMenu === 'materi' && isset($_GET['sub'])) {
        $matSub = trim((string)$_GET['sub']);
        if (in_array($matSub, ['tugas', 'video', 'latihan'], true)) {
            $requestedMenu = 'materi-' . $matSub;
        }
    }
    $effectiveMenu = isMenuAllowed($user, $requestedMenu) ? $requestedMenu : getDefaultMenuForUser($user);
    $state = SchoolRepository::getStateForMenu($effectiveMenu);
} catch (Throwable $e) {
    renderFatalErrorPage(
        'Gagal Memuat Data Aplikasi',
        $e->getMessage(),
        'Periksa koneksi database di config/database.php atau pastikan berkas data/*.json terbaca oleh server.'
    );
    exit;
}

$labels = moduleLabelMap();
$activeNavLabel = $labels[$effectiveMenu] ?? 'Dashboard';
if (str_starts_with($effectiveMenu, 'absensi-')) {
    $activeNavLabel = 'Absensi / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'penilaian-')) {
    $gradingSection = $effectiveMenu === 'penilaian-rekap' ? 'rekap' : 'input';
    $activeNavLabel = 'Penilaian Guru / ' . ($labels[$effectiveMenu] ?? '');
} elseif ($effectiveMenu === 'materi' || str_starts_with($effectiveMenu, 'materi-')) {
    $activeNavLabel = 'Akses Materi / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'curhat-')) {
    $activeNavLabel = 'Ruang Curhat / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'kedisiplinan-')) {
    $activeNavLabel = 'Kedisiplinan / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'raport-sts-')) {
    $activeNavLabel = 'Raport-STS / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'raport-semester-')) {
    $activeNavLabel = 'Raport-Semester / ' . ($labels[$effectiveMenu] ?? '');
} elseif (str_starts_with($effectiveMenu, 'analisis-tka-')) {
    $activeNavLabel = 'Analisis Nilai TKA / ' . ($labels[$effectiveMenu] ?? '');
}

$isAdmin = ($user['role'] ?? '') === 'admin';
$isStudentPortal = ($user['role'] ?? '') === 'siswa';
$isLoginSelectionLocked = ($isStudentPortal && !empty($user['lockLoginSelection']))
    || (($user['role'] ?? '') === 'sekretaris' && !empty($user['lockLoginSelection']) && !empty($user['classId']));
$role = ($user['role'] === 'admin' || $user['role'] === 'sekretaris') ? 'guru' : ($user['role'] ?? 'guru');

$viewMap = [
    'dashboard' => __DIR__ . '/views/dashboard.php',
    'tahun-pelajaran' => __DIR__ . '/views/tahun_pelajaran.php',
    'walikelas' => __DIR__ . '/views/walikelas.php',
    'kelas' => __DIR__ . '/views/kelas.php',
    'siswa' => __DIR__ . '/views/siswa.php',
    'mapel' => __DIR__ . '/views/mapel.php',
    'jadwal' => __DIR__ . '/views/jadwal.php',
    'jurnal' => __DIR__ . '/views/jurnal.php',
    'modul-ajar' => __DIR__ . '/views/modul_ajar.php',
    'materi' => __DIR__ . '/views/materi.php',
];

$matSection = 'materi';
$viewFile = __DIR__ . '/views/dashboard.php';
if ($effectiveMenu === 'users-admin' && $isAdmin) {
    $viewFile = __DIR__ . '/views/users_admin.php';
} elseif ($effectiveMenu === 'backup-restore' && $isAdmin) {
    $viewFile = __DIR__ . '/views/backup_restore.php';
} elseif ($effectiveMenu === 'daftar-akun-aktif' && $isAdmin) {
    $viewFile = __DIR__ . '/views/daftar_akun_aktif.php';
} elseif (isset($viewMap[$effectiveMenu])) {
    $viewFile = $viewMap[$effectiveMenu];
} elseif (str_starts_with($effectiveMenu, 'materi-')) {
    $matSection = substr($effectiveMenu, strlen('materi-'));
    $viewFile = __DIR__ . '/views/materi.php';
} elseif (str_starts_with($effectiveMenu, 'absensi-')) {
    $absSection = substr($effectiveMenu, strlen('absensi-'));
    $viewFile = __DIR__ . '/views/absensi.php';
} elseif (str_starts_with($effectiveMenu, 'penilaian-')) {
    $gradingSection = $effectiveMenu === 'penilaian-rekap' ? 'rekap' : 'input';
    $viewFile = __DIR__ . '/views/penilaian.php';
} elseif (str_starts_with($effectiveMenu, 'curhat-')) {
    $curhatSection = $effectiveMenu === 'curhat-daftar' ? 'daftar' : 'tulis';
    $viewFile = __DIR__ . '/views/curhat.php';
} elseif (str_starts_with($effectiveMenu, 'kedisiplinan-')) {
    $discSection = substr($effectiveMenu, strlen('kedisiplinan-'));
    $viewFile = __DIR__ . '/views/kedisiplinan.php';
} elseif (str_starts_with($effectiveMenu, 'raport-sts-')) {
    $raportSection = substr($effectiveMenu, strlen('raport-sts-'));
    $viewFile = __DIR__ . '/views/raport_sts.php';
} elseif (str_starts_with($effectiveMenu, 'raport-semester-')) {
    $raportSemesterSection = substr($effectiveMenu, strlen('raport-semester-'));
    $viewFile = __DIR__ . '/views/raport_semester.php';
} elseif (str_starts_with($effectiveMenu, 'analisis-tka-')) {
    $tkaSection = $effectiveMenu === 'analisis-tka-peringkat'
        ? 'peringkat'
        : ($effectiveMenu === 'analisis-tka-rekap'
            ? 'rekap'
            : ($effectiveMenu === 'analisis-tka-tka' ? 'tka' : 'input'));
    $viewFile = __DIR__ . '/views/analisis_tka.php';
}

try {
    renderLayoutStart($user, $effectiveMenu, $activeNavLabel, $state['loginSettings'] ?? [], [
        'id' => (string)($state['activeAcademicYearId'] ?? ''),
        'year' => (string)($state['activeAcademicYear'] ?? '2026/2027'),
        'semester' => (string)($state['activeSemester'] ?? 'Ganjil'),
    ]);
    if (is_file($viewFile)) {
        require $viewFile;
    } else {
        throw new RuntimeException('Berkas tampilan modul tidak ditemukan: ' . basename($viewFile));
    }
    renderLayoutEnd();
} catch (Throwable $e) {
    renderFatalErrorPage(
        'Gagal Merender Halaman ' . $activeNavLabel,
        $e->getMessage(),
        'Silakan muat ulang halaman atau kembali ke Dashboard.'
    );
}
