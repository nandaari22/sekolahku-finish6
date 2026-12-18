<?php
declare(strict_types=1);

function renderLayoutStart(array $user, string $effectiveMenu, string $activeNavLabel, array $loginSettings = [], array $academicInfo = []): void
{
    $GLOBALS['__SKSD_ACTIVE_NAV_LABEL'] = $activeNavLabel;
    $normalizedAppearance = SchoolRepository::normalizeLoginSettings($loginSettings);
    $appBgUrl = normalizeMediaUrl((string)($normalizedAppearance['appBackgroundUrl'] ?? ''));
    $appBgOpacityPct = max(1, min(100, (int)($normalizedAppearance['appBackgroundOpacity'] ?? 80)));
    $appBgLayerAlpha = number_format((100 - $appBgOpacityPct) / 100, 2, '.', '');
    $headerAppName = trim((string)($normalizedAppearance['appName'] ?? '')) ?: 'RuangKelas';
    $websiteLogoUrl = normalizeMediaUrl((string)($normalizedAppearance['websiteLogoUrl'] ?? ''));
    $adminSidebarLogo = $websiteLogoUrl !== ''
        ? $websiteLogoUrl
        : normalizeMediaUrl((string)($normalizedAppearance['logoUrl'] ?? ''));
    $activePeriodYear = trim((string)($academicInfo['year'] ?? '')) ?: '2026/2027';
    $activePeriodSem = (($academicInfo['semester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
    $GLOBALS['__SKSD_ACTIVE_PERIOD_INFO'] = [
        'userId' => (string)($user['id'] ?? ''),
        'id' => trim((string)($academicInfo['id'] ?? '')),
        'year' => $activePeriodYear,
        'semester' => $activePeriodSem,
        'canManage' => isMenuAllowed($user, 'tahun-pelajaran'),
        'activeMenu' => $effectiveMenu,
    ];
    $GLOBALS['__SKSD_CURRENT_USER_INFO'] = [
        'id' => (string)($user['id'] ?? ''),
        'username' => (string)($user['username'] ?? ''),
        'name' => (string)($user['name'] ?? ''),
        'role' => (string)($user['role'] ?? 'guru'),
        'classId' => (string)($user['classId'] ?? ''),
        'canViewDashboard' => isMenuAllowed($user, 'dashboard'),
        'canViewActiveAccounts' => isMenuAllowed($user, 'daftar-akun-aktif'),
        'activeMenu' => $effectiveMenu,
        'activeNavLabel' => $activeNavLabel,
    ];

    $roleRaw = (string)($user['role'] ?? 'guru');
    $isStudentPortal = $roleRaw === 'siswa';
    $isLoginSelectionLocked = ($isStudentPortal && !empty($user['lockLoginSelection']))
        || ($roleRaw === 'sekretaris' && !empty($user['lockLoginSelection']) && !empty($user['classId']));
    $mappedRole = ($roleRaw === 'admin' || $roleRaw === 'sekretaris') ? 'guru' : $roleRaw;
    switch ($roleRaw) {
        case 'admin':
            $roleLabel = 'Admin · Total Akses';
            break;
        case 'sekretaris':
            $roleLabel = 'Sekretaris Kelas';
            break;
        case 'siswa':
            $roleLabel = 'Peserta Didik';
            break;
        default:
            $roleLabel = $roleRaw;
            break;
    }
    $portalHeaderLabel = $isStudentPortal
        ? 'Portal Peserta Didik'
        : ($roleRaw === 'sekretaris' ? 'Portal Sekretaris Kelas' : $headerAppName);

    $primaryNav = [
        [
            'key' => 'dashboard',
            'label' => 'Dashboard',
            'icon' => 'layout-dashboard',
            'activeBg' => 'bg-gradient-to-r from-sky-50 to-blue-50 text-sky-900 border border-sky-200',
            'activeIcon' => 'text-sky-600',
            'idleIcon' => 'text-sky-500',
        ],
        [
            'key' => 'daftar-akun-aktif',
            'label' => 'Daftar Akun Aktif',
            'icon' => 'user-check',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
        [
            'key' => 'tahun-pelajaran',
            'label' => 'Tahun Pelajaran',
            'icon' => 'calendar-range',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-blue-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
        [
            'key' => 'walikelas',
            'label' => 'Wali Kelas',
            'icon' => 'user-check',
            'activeBg' => 'bg-gradient-to-r from-cyan-50 to-sky-50 text-cyan-900 border border-cyan-200',
            'activeIcon' => 'text-cyan-600',
            'idleIcon' => 'text-cyan-500',
        ],
        [
            'key' => 'kelas',
            'label' => 'Data Kelas',
            'icon' => 'graduation-cap',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-violet-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
        [
            'key' => 'siswa',
            'label' => 'Data Siswa',
            'icon' => 'users',
            'activeBg' => 'bg-gradient-to-r from-teal-50 to-cyan-50 text-teal-900 border border-teal-200',
            'activeIcon' => 'text-teal-600',
            'idleIcon' => 'text-teal-500',
        ],
    ];
    $attendanceSub = [
        [
            'key' => 'absensi-ketidakhadiran',
            'label' => 'Sakit / Izin / Alpha',
            'icon' => 'user-x',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-orange-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
        [
            'key' => 'absensi-masuk-semua',
            'label' => 'Kelas Masuk Semua',
            'icon' => 'check-circle-2',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
        [
            'key' => 'absensi-status-hari-ini',
            'label' => 'Status Kelas Hari Ini',
            'icon' => 'clipboard-check',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-sky-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
        [
            'key' => 'absensi-kalender',
            'label' => 'Tampilan Kalender',
            'icon' => 'calendar-days',
            'activeBg' => 'bg-gradient-to-r from-orange-50 to-amber-50 text-orange-900 border border-orange-200',
            'activeIcon' => 'text-orange-600',
            'idleIcon' => 'text-orange-500',
        ],
        [
            'key' => 'absensi-rekap',
            'label' => 'Rekap Per Siswa',
            'icon' => 'clipboard-list',
            'activeBg' => 'bg-gradient-to-r from-sky-50 to-indigo-50 text-sky-900 border border-sky-200',
            'activeIcon' => 'text-sky-600',
            'idleIcon' => 'text-sky-500',
        ],
        [
            'key' => 'absensi-rekap-bulanan',
            'label' => 'Rekap Bulanan',
            'icon' => 'calendar-range',
            'activeBg' => 'bg-gradient-to-r from-cyan-50 to-blue-50 text-cyan-900 border border-cyan-200',
            'activeIcon' => 'text-cyan-600',
            'idleIcon' => 'text-cyan-500',
        ],
        [
            'key' => 'absensi-rekap-tahunan',
            'label' => 'Rekap Tahunan',
            'icon' => 'bar-chart-3',
            'activeBg' => 'bg-gradient-to-r from-violet-50 to-indigo-50 text-violet-900 border border-violet-200',
            'activeIcon' => 'text-violet-600',
            'idleIcon' => 'text-violet-500',
        ],
        [
            'key' => 'absensi-mbolos-input',
            'label' => 'Input Siswa Mbolos',
            'icon' => 'alert-triangle',
            'activeBg' => 'bg-gradient-to-r from-rose-50 to-red-50 text-rose-900 border border-rose-200',
            'activeIcon' => 'text-rose-600',
            'idleIcon' => 'text-rose-500',
        ],
        [
            'key' => 'absensi-mbolos-harian',
            'label' => 'Rekap Mbolos Harian',
            'icon' => 'clock',
            'activeBg' => 'bg-gradient-to-r from-red-50 to-orange-50 text-red-900 border border-red-200',
            'activeIcon' => 'text-red-600',
            'idleIcon' => 'text-red-500',
        ],
        [
            'key' => 'absensi-mbolos-bulanan',
            'label' => 'Rekap Mbolos Bulanan',
            'icon' => 'calendar-range',
            'activeBg' => 'bg-gradient-to-r from-orange-50 to-rose-50 text-orange-900 border border-orange-200',
            'activeIcon' => 'text-orange-600',
            'idleIcon' => 'text-orange-500',
        ],
        [
            'key' => 'absensi-mbolos-tahunan',
            'label' => 'Rekap Mbolos Tahunan',
            'icon' => 'bar-chart-3',
            'activeBg' => 'bg-gradient-to-r from-fuchsia-50 to-rose-50 text-fuchsia-900 border border-fuchsia-200',
            'activeIcon' => 'text-fuchsia-600',
            'idleIcon' => 'text-fuchsia-500',
        ],
    ];
    $secondaryNav = [
        [
            'key' => 'mapel',
            'label' => 'Mata Pelajaran',
            'icon' => 'book-marked',
            'activeBg' => 'bg-gradient-to-r from-sky-50 to-indigo-50 text-sky-900 border border-sky-200',
            'activeIcon' => 'text-sky-600',
            'idleIcon' => 'text-sky-500',
        ],
        [
            'key' => 'jadwal',
            'label' => 'Jadwal Pelajaran',
            'icon' => 'calendar-days',
            'activeBg' => 'bg-gradient-to-r from-teal-50 to-emerald-50 text-teal-900 border border-teal-200',
            'activeIcon' => 'text-teal-600',
            'idleIcon' => 'text-teal-500',
        ],
        [
            'key' => 'jurnal',
            'label' => 'Jurnal Mengajar',
            'icon' => 'clipboard-check',
            'activeBg' => 'bg-gradient-to-r from-orange-50 to-amber-50 text-orange-900 border border-orange-200',
            'activeIcon' => 'text-orange-600',
            'idleIcon' => 'text-orange-500',
        ],
        [
            'key' => 'modul-ajar',
            'label' => 'Modul Ajar',
            'icon' => 'book-check',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-purple-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
    ];
    $materialsSub = [
        [
            'key' => 'materi',
            'label' => 'Materi Pembelajaran',
            'icon' => 'book-open',
            'activeBg' => 'bg-gradient-to-r from-violet-50 to-fuchsia-50 text-violet-900 border border-violet-200',
            'activeIcon' => 'text-violet-600',
            'idleIcon' => 'text-violet-500',
        ],
        [
            'key' => 'materi-tugas',
            'label' => 'Tugas / LKPD',
            'icon' => 'clipboard-list',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
        [
            'key' => 'materi-video',
            'label' => 'Video Penjelasan',
            'icon' => 'video',
            'activeBg' => 'bg-gradient-to-r from-rose-50 to-pink-50 text-rose-900 border border-rose-200',
            'activeIcon' => 'text-rose-600',
            'idleIcon' => 'text-rose-500',
        ],
        [
            'key' => 'materi-latihan',
            'label' => 'Latihan Soal',
            'icon' => 'list-checks',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-orange-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
    ];
    $gradingSub = [
        [
            'key' => 'penilaian-input',
            'label' => 'Input Data Nilai Guru',
            'icon' => 'file-spreadsheet',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
        [
            'key' => 'penilaian-rekap',
            'label' => 'Rekap Data Nilai',
            'icon' => 'table-2',
            'activeBg' => 'bg-gradient-to-r from-teal-50 to-sky-50 text-teal-900 border border-teal-200',
            'activeIcon' => 'text-teal-600',
            'idleIcon' => 'text-teal-500',
        ],
    ];
    $curhatSub = [
        [
            'key' => 'curhat-tulis',
            'label' => 'Tulis Curhat Baru',
            'icon' => 'send',
            'activeBg' => 'bg-gradient-to-r from-rose-50 to-pink-50 text-rose-900 border border-rose-200',
            'activeIcon' => 'text-rose-600',
            'idleIcon' => 'text-rose-500',
        ],
        [
            'key' => 'curhat-daftar',
            'label' => 'Daftar Ruang Curhat',
            'icon' => 'clipboard-list',
            'activeBg' => 'bg-gradient-to-r from-pink-50 to-indigo-50 text-pink-900 border border-pink-200',
            'activeIcon' => 'text-pink-600',
            'idleIcon' => 'text-pink-500',
        ],
    ];
    $disciplineSub = [
        [
            'key' => 'kedisiplinan-kategori',
            'label' => 'Kategori Pelanggaran',
            'icon' => 'tags',
            'activeBg' => 'bg-gradient-to-r from-fuchsia-50 to-rose-50 text-fuchsia-900 border border-fuchsia-200',
            'activeIcon' => 'text-fuchsia-600',
            'idleIcon' => 'text-fuchsia-500',
        ],
        [
            'key' => 'kedisiplinan-catat',
            'label' => 'Catat Pelanggaran Siswa',
            'icon' => 'plus-circle',
            'activeBg' => 'bg-gradient-to-r from-red-50 to-orange-50 text-red-900 border border-red-200',
            'activeIcon' => 'text-red-600',
            'idleIcon' => 'text-red-500',
        ],
        [
            'key' => 'kedisiplinan-harian',
            'label' => 'Rekap Pelanggaran Harian',
            'icon' => 'calendar-days',
            'activeBg' => 'bg-gradient-to-r from-rose-50 to-red-50 text-rose-900 border border-rose-200',
            'activeIcon' => 'text-rose-600',
            'idleIcon' => 'text-rose-500',
        ],
        [
            'key' => 'kedisiplinan-bulanan',
            'label' => 'Rekap Pelanggaran Bulanan',
            'icon' => 'calendar-range',
            'activeBg' => 'bg-gradient-to-r from-orange-50 to-amber-50 text-orange-900 border border-orange-200',
            'activeIcon' => 'text-orange-600',
            'idleIcon' => 'text-orange-500',
        ],
        [
            'key' => 'kedisiplinan-tahunan',
            'label' => 'Rekap Pelanggaran Tahunan',
            'icon' => 'bar-chart-3',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-rose-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
        [
            'key' => 'kedisiplinan-tindak-lanjut',
            'label' => 'Tindak Lanjut',
            'icon' => 'clipboard-list',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-orange-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
        [
            'key' => 'kedisiplinan-point',
            'label' => 'Data Point',
            'icon' => 'award',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-violet-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
    ];
    $raportSub = [
        [
            'key' => 'raport-sts-nilai',
            'label' => 'Input Data Nilai STS',
            'icon' => 'book-check',
            'activeBg' => 'bg-gradient-to-r from-violet-50 to-indigo-50 text-violet-900 border border-violet-200',
            'activeIcon' => 'text-violet-600',
            'idleIcon' => 'text-violet-500',
        ],
        [
            'key' => 'raport-sts-ketidakhadiran',
            'label' => 'Input Ketidakhadiran',
            'icon' => 'calendar-x-2',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-orange-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
        [
            'key' => 'raport-sts-cetak',
            'label' => 'Cetak Rapor STS',
            'icon' => 'printer',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
    ];
    $raportSemesterSub = [
        [
            'key' => 'raport-semester-input',
            'label' => 'Input Data Nilai',
            'icon' => 'book-check',
            'activeBg' => 'bg-gradient-to-r from-teal-50 to-emerald-50 text-teal-900 border border-teal-200',
            'activeIcon' => 'text-teal-600',
            'idleIcon' => 'text-teal-500',
        ],
        [
            'key' => 'raport-semester-rekap',
            'label' => 'Rekap Nilai',
            'icon' => 'table-2',
            'activeBg' => 'bg-gradient-to-r from-emerald-50 to-sky-50 text-emerald-900 border border-emerald-200',
            'activeIcon' => 'text-emerald-600',
            'idleIcon' => 'text-emerald-500',
        ],
        [
            'key' => 'raport-semester-peringkat',
            'label' => 'Data Peringkat Kelas',
            'icon' => 'trophy',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-yellow-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
    ];
    $tkaSub = [
        [
            'key' => 'analisis-tka-input',
            'label' => 'Input Data Nilai',
            'icon' => 'calculator',
            'activeBg' => 'bg-gradient-to-r from-blue-50 to-indigo-50 text-blue-900 border border-blue-200',
            'activeIcon' => 'text-blue-600',
            'idleIcon' => 'text-blue-500',
        ],
        [
            'key' => 'analisis-tka-tka',
            'label' => 'Input Nilai TKA',
            'icon' => 'award',
            'activeBg' => 'bg-gradient-to-r from-sky-50 to-emerald-50 text-sky-900 border border-sky-200',
            'activeIcon' => 'text-sky-600',
            'idleIcon' => 'text-sky-500',
        ],
        [
            'key' => 'analisis-tka-rekap',
            'label' => 'Rekap Nilai',
            'icon' => 'table-2',
            'activeBg' => 'bg-gradient-to-r from-indigo-50 to-sky-50 text-indigo-900 border border-indigo-200',
            'activeIcon' => 'text-indigo-600',
            'idleIcon' => 'text-indigo-500',
        ],
        [
            'key' => 'analisis-tka-peringkat',
            'label' => 'Peringkat Global',
            'icon' => 'trophy',
            'activeBg' => 'bg-gradient-to-r from-amber-50 to-yellow-50 text-amber-900 border border-amber-200',
            'activeIcon' => 'text-amber-600',
            'idleIcon' => 'text-amber-500',
        ],
    ];

    $isCurhatActive = str_starts_with($effectiveMenu, 'curhat-');
    $ctaTarget = 'curhat-tulis';
    $ctaLabel = 'Tulis Curhat';
    if ($isStudentPortal) {
        if ($isCurhatActive && isMenuAllowed($user, 'raport-sts-cetak')) {
            $ctaTarget = 'raport-sts-cetak';
            $ctaLabel = 'Cetak Rapor STS';
        } elseif (isMenuAllowed($user, 'curhat-tulis')) {
            $ctaTarget = 'curhat-tulis';
            $ctaLabel = 'Buka Ruang Curhat';
        } elseif (isMenuAllowed($user, 'raport-sts-cetak')) {
            $ctaTarget = 'raport-sts-cetak';
            $ctaLabel = 'Cetak Rapor STS';
        } elseif (isMenuAllowed($user, 'materi') || isMenuAllowed($user, 'materi-tugas') || isMenuAllowed($user, 'materi-video') || isMenuAllowed($user, 'materi-latihan')) {
            foreach (['materi', 'materi-tugas', 'materi-video', 'materi-latihan'] as $mk) {
                if (isMenuAllowed($user, $mk)) {
                    $ctaTarget = $mk;
                    break;
                }
            }
            $ctaLabel = 'Buka Materi';
        } else {
            $ctaTarget = getDefaultMenuForUser($user);
            $ctaLabel = 'Buka Portal';
        }
    } elseif ($roleRaw === 'sekretaris' && !isMenuAllowed($user, 'penilaian')) {
        $ctaTarget = 'absensi-ketidakhadiran';
        $ctaLabel = 'Input Absensi';
    } elseif ($mappedRole === 'guru') {
        $ctaTarget = isMenuAllowed($user, 'penilaian-input') ? 'penilaian-input' : 'penilaian-rekap';
        $ctaLabel = 'Buka Penilaian';
    }
    $homeMenu = 'dashboard';
    $footerBadgeClass = $isStudentPortal
        ? 'bg-teal-50 text-teal-800 border-teal-200'
        : ($roleRaw === 'sekretaris'
            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
            : 'bg-indigo-50 text-indigo-800 border-indigo-200');
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($activeNavLabel) ?> — <?= e(APP_NAME) ?></title>
  <?php if ($websiteLogoUrl !== ''): ?>
  <link id="sksd-favicon" rel="icon" href="<?= e($websiteLogoUrl) ?>">
  <?php endif; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..700;1,9..40,400..700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <script src="https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js"></script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    :root {
      --font-display: "Plus Jakarta Sans", system-ui, -apple-system, sans-serif;
      --font-sans: "DM Sans", system-ui, -apple-system, sans-serif;
      --font-mono: "JetBrains Mono", ui-monospace, SFMono-Regular, monospace;
    }
    body {
      margin: 0;
      font-family: var(--font-sans);
      background-color: #f5f7fc;
      background-image:
        radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.08) 0px, transparent 48%),
        radial-gradient(at 100% 0%, rgba(14, 165, 233, 0.08) 0px, transparent 45%),
        radial-gradient(at 100% 100%, rgba(244, 63, 94, 0.06) 0px, transparent 45%),
        radial-gradient(at 0% 100%, rgba(16, 185, 129, 0.06) 0px, transparent 45%);
      background-attachment: fixed;
      color: #0f172a;
      display: flex;
      min-height: 100vh;
    }
    h1, h2, h3, h4, .font-display { font-family: var(--font-display); }
    .font-mono, .tabular-nums { font-variant-numeric: tabular-nums; }
    .font-mono { font-family: var(--font-mono); }
    .gradebook-scroll::-webkit-scrollbar { height: 8px; width: 8px; }
    .gradebook-scroll::-webkit-scrollbar-track { background: #eef2ff; }
    .gradebook-scroll::-webkit-scrollbar-thumb { background: #a5b4fc; border-radius: 4px; }
    .gradebook-scroll::-webkit-scrollbar-thumb:hover { background: #818cf8; }
    .portal-online-scroll { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
    .portal-online-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
    .portal-online-scroll::-webkit-scrollbar-track { background: transparent; }
    .portal-online-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 9999px; }
    .portal-online-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    .hidden { display: none !important; }
    @media (min-width: 640px) {
      .hidden.sm\:inline { display: inline !important; }
      .hidden.sm\:inline-flex { display: inline-flex !important; }
      .hidden.sm\:flex { display: flex !important; }
      .hidden.sm\:block { display: block !important; }
      .hidden.sm\:grid { display: grid !important; }
    }
    @media (min-width: 768px) {
      .hidden.md\:inline { display: inline !important; }
      .hidden.md\:inline-flex { display: inline-flex !important; }
      .hidden.md\:flex { display: flex !important; }
      .hidden.md\:block { display: block !important; }
      .hidden.md\:grid { display: grid !important; }
      .hidden.md\:table-cell { display: table-cell !important; }
    }
    @media (min-width: 1024px) {
      .hidden.lg\:inline { display: inline !important; }
      .hidden.lg\:inline-flex { display: inline-flex !important; }
      .hidden.lg\:flex { display: flex !important; }
      .hidden.lg\:block { display: block !important; }
      .hidden.lg\:grid { display: grid !important; }
      .lg\:hidden { display: none !important; }
    }
    svg { max-width: 100%; }
    svg.w-2\.5 { width: 0.625rem; height: 0.625rem; flex-shrink: 0; }
    svg.w-3 { width: 0.75rem; height: 0.75rem; flex-shrink: 0; }
    svg.w-3\.5 { width: 0.875rem; height: 0.875rem; flex-shrink: 0; }
    svg.w-4 { width: 1rem; height: 1rem; flex-shrink: 0; }
    svg.w-5 { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    #app-sidebar { width: 16rem; background: rgba(255, 255, 255, 0.9); color: #1e293b; flex-shrink: 0; display: flex; flex-direction: column; justify-content: space-between; overflow-y: auto; }
    #app-sidebar a { color: inherit; text-decoration: none; }
    .shadow-2xs { box-shadow: 0 1px rgba(0, 0, 0, 0.05); }
    .shadow-xs { box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
    .rounded-xs { border-radius: 0.125rem; }
    .backdrop-blur-xs { -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
    .backdrop-blur-sm { -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); }
    .backdrop-blur-md { -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); }
    .backdrop-blur-xl { -webkit-backdrop-filter: blur(24px); backdrop-filter: blur(24px); }
    .hover\:bg-indigo-50\/80:hover { background-color: rgba(238, 242, 255, 0.8); }
    .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    @media (min-width: 1024px) {
      #app-sidebar { position: sticky; top: 0; height: 100vh; }
    }
    @media (max-width: 1023px) {
      #app-sidebar { position: fixed; top: 0; bottom: 0; left: 0; z-index: 50; }
      #app-sidebar.-translate-x-full { transform: translateX(-100%); }
    }
    @media print {
      .print\:hidden { display: none !important; }
      .print\:p-0 { padding: 0 !important; }
      body { background: #ffffff !important; background-image: none !important; display: block !important; }
    }
  </style>
</head>
<body class="relative min-h-screen text-slate-900 antialiased flex">
  <div id="sksd-app-bg-layer" aria-hidden="true" class="print:hidden fixed inset-0 z-0 pointer-events-none bg-[#f8fafc] overflow-hidden">
    <img id="sksd-app-bg-img" src="<?= e($appBgUrl) ?>" alt="" class="<?= $appBgUrl === '' ? 'hidden ' : '' ?>w-full h-full object-cover" style="opacity: <?= e($appBgLayerAlpha) ?>;">
    <div id="sksd-app-bg-gradient" class="<?= $appBgUrl !== '' ? 'hidden ' : '' ?>w-full h-full" style="opacity: <?= e($appBgLayerAlpha) ?>; background-image: radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.34) 0px, transparent 52%), radial-gradient(at 100% 0%, rgba(14, 165, 233, 0.32) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(244, 63, 94, 0.24) 0px, transparent 50%), radial-gradient(at 0% 100%, rgba(16, 185, 129, 0.26) 0px, transparent 50%);"></div>
  </div>
  <div id="mobile-backdrop" onclick="toggleSidebar(false)" class="hidden fixed inset-0 z-40 bg-slate-900/25 backdrop-blur-xs lg:hidden"></div>

  <aside id="app-sidebar" class="print:hidden fixed lg:sticky lg:top-0 lg:h-screen overflow-y-auto inset-y-0 left-0 z-50 w-64 bg-gradient-to-b from-white/90 via-indigo-50/75 to-sky-50/75 backdrop-blur-md text-slate-800 border-r border-indigo-100 shadow-xs flex flex-col justify-between transition-transform duration-200 -translate-x-full lg:translate-x-0 shrink-0">
    <div>
      <div class="h-16 px-6 border-b border-indigo-100 flex items-center justify-between gap-2">
        <a href="index.php?menu=<?= e($homeMenu) ?>" class="flex items-center gap-2.5 min-w-0">
          <img id="sksd-sidebar-logo-img" src="<?= e($websiteLogoUrl) ?>" alt="Logo Website" class="<?= $websiteLogoUrl === '' ? 'hidden ' : '' ?>w-8 h-8 rounded-lg object-contain bg-white border border-indigo-100 p-0.5 shadow-2xs shrink-0">
          <span id="sksd-sidebar-app-name" class="text-lg font-extrabold tracking-tight bg-gradient-to-r from-indigo-700 via-blue-600 to-teal-600 bg-clip-text text-transparent truncate">
            <?= e(!empty($loginSettings['appName']) ? $loginSettings['appName'] : 'RuangKelas') ?>
          </span>
        </a>
        <button type="button" onclick="toggleSidebar(false)" aria-label="Tutup menu" class="p-1.5 text-slate-500 hover:text-slate-900 lg:hidden cursor-pointer">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>

      <nav class="p-3.5 space-y-1.5" aria-label="Menu Utama">
        <?php foreach ($primaryNav as $item): if (!isMenuAllowed($user, $item['key'])) continue;
          $active = $effectiveMenu === $item['key']; ?>
          <a href="index.php?menu=<?= e($item['key']) ?>"
             class="w-full flex items-center gap-3 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap <?= $active ? $item['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
            <i data-lucide="<?= e($item['icon']) ?>" class="w-4 h-4 shrink-0 <?= $active ? $item['activeIcon'] : $item['idleIcon'] ?>"></i>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>

        <?php
        $visibleAbsSubs = array_values(array_filter($attendanceSub, static fn (array $s): bool => isMenuAllowed($user, $s['key'])));
        if (count($visibleAbsSubs) > 0):
          $grpActive = str_starts_with($effectiveMenu, 'absensi-');
        ?>
          <div class="pt-0.5">
            <button type="button" onclick="toggleSubMenu('absensi')"
               aria-expanded="<?= $grpActive ? 'true' : 'false' ?>"
               class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap cursor-pointer <?= $grpActive ? 'bg-gradient-to-r from-amber-50 to-orange-50 text-amber-900 border border-amber-200 font-semibold shadow-xs' : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
              <span class="flex items-center gap-3">
                <i data-lucide="clipboard-check" class="w-4 h-4 shrink-0 <?= $grpActive ? 'text-amber-600' : 'text-amber-500' ?>"></i>
                <span>Absensi</span>
              </span>
              <i data-lucide="chevron-down" id="chevron-absensi" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 <?= $grpActive ? '' : '-rotate-90' ?>"></i>
            </button>
            <div id="submenu-absensi" class="<?= $grpActive ? '' : 'hidden ' ?>ml-4 pl-3 border-l border-indigo-200/70 space-y-1 mt-1.5">
              <?php foreach ($visibleAbsSubs as $sub): $subActive = $effectiveMenu === $sub['key']; ?>
                <a href="index.php?menu=<?= e($sub['key']) ?>"
                   class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium rounded-lg transition-all duration-150 whitespace-nowrap <?= $subActive ? $sub['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-600 border border-transparent hover:bg-indigo-50/80 hover:text-slate-900' ?>">
                  <i data-lucide="<?= e($sub['icon']) ?>" class="w-3.5 h-3.5 shrink-0 <?= $subActive ? $sub['activeIcon'] : $sub['idleIcon'] ?>"></i>
                  <span><?= e($sub['label']) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php foreach ($secondaryNav as $item): if (!isMenuAllowed($user, $item['key'])) continue;
          $active = $effectiveMenu === $item['key']; ?>
          <a href="index.php?menu=<?= e($item['key']) ?>"
             class="w-full flex items-center gap-3 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap <?= $active ? $item['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
            <i data-lucide="<?= e($item['icon']) ?>" class="w-4 h-4 shrink-0 <?= $active ? $item['activeIcon'] : $item['idleIcon'] ?>"></i>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>

        <?php
        $visibleGradingSubs = array_values(array_filter($gradingSub, static fn (array $s): bool => isMenuAllowed($user, $s['key'])));
        if (count($visibleGradingSubs) > 0):
          $grpActive = str_starts_with($effectiveMenu, 'penilaian-');
        ?>
          <div class="pt-0.5">
            <button type="button" onclick="toggleSubMenu('penilaian')"
               aria-expanded="<?= $grpActive ? 'true' : 'false' ?>"
               class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap cursor-pointer <?= $grpActive ? 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200 font-semibold shadow-xs' : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
              <span class="flex items-center gap-3">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 shrink-0 <?= $grpActive ? 'text-emerald-600' : 'text-emerald-500' ?>"></i>
                <span>Penilaian Guru</span>
              </span>
              <i data-lucide="chevron-down" id="chevron-penilaian" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 <?= $grpActive ? '' : '-rotate-90' ?>"></i>
            </button>
            <div id="submenu-penilaian" class="<?= $grpActive ? '' : 'hidden ' ?>ml-4 pl-3 border-l border-indigo-200/70 space-y-1 mt-1.5">
              <?php foreach ($visibleGradingSubs as $sub): $subActive = $effectiveMenu === $sub['key']; ?>
                <a href="index.php?menu=<?= e($sub['key']) ?>"
                   class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium rounded-lg transition-all duration-150 whitespace-nowrap <?= $subActive ? $sub['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-600 border border-transparent hover:bg-indigo-50/80 hover:text-slate-900' ?>">
                  <i data-lucide="<?= e($sub['icon']) ?>" class="w-3.5 h-3.5 shrink-0 <?= $subActive ? $sub['activeIcon'] : $sub['idleIcon'] ?>"></i>
                  <span><?= e($sub['label']) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php
        $visibleMaterialsSubs = array_values(array_filter($materialsSub, static fn (array $s): bool => isMenuAllowed($user, $s['key'])));
        if (count($visibleMaterialsSubs) > 0):
          $grpActive = $effectiveMenu === 'materi' || str_starts_with($effectiveMenu, 'materi-');
        ?>
          <div class="pt-0.5">
            <button type="button" onclick="toggleSubMenu('materi')"
               aria-expanded="<?= $grpActive ? 'true' : 'false' ?>"
               class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap cursor-pointer <?= $grpActive ? 'bg-gradient-to-r from-violet-50 to-fuchsia-50 text-violet-900 border border-violet-200 font-semibold shadow-xs' : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
              <span class="flex items-center gap-3">
                <i data-lucide="book-open" class="w-4 h-4 shrink-0 <?= $grpActive ? 'text-violet-600' : 'text-violet-500' ?>"></i>
                <span>Akses Materi</span>
              </span>
              <i data-lucide="chevron-down" id="chevron-materi" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 <?= $grpActive ? '' : '-rotate-90' ?>"></i>
            </button>
            <div id="submenu-materi" class="<?= $grpActive ? '' : 'hidden ' ?>ml-4 pl-3 border-l border-indigo-200/70 space-y-1 mt-1.5">
              <?php foreach ($visibleMaterialsSubs as $sub): $subActive = $effectiveMenu === $sub['key']; ?>
                <a href="index.php?menu=<?= e($sub['key']) ?>"
                   class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium rounded-lg transition-all duration-150 whitespace-nowrap <?= $subActive ? $sub['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-600 border border-transparent hover:bg-indigo-50/80 hover:text-slate-900' ?>">
                  <i data-lucide="<?= e($sub['icon']) ?>" class="w-3.5 h-3.5 shrink-0 <?= $subActive ? $sub['activeIcon'] : $sub['idleIcon'] ?>"></i>
                  <span><?= e($sub['label']) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php
        $extraGroups = [
            [
                'id' => 'curhat',
                'title' => 'Ruang Curhat',
                'icon' => 'message-square-heart',
                'prefix' => 'curhat-',
                'items' => $curhatSub,
                'activeIcon' => 'text-rose-600',
                'idleIcon' => 'text-rose-500',
                'bgActive' => 'bg-gradient-to-r from-rose-50 to-pink-50 text-rose-900 border border-rose-200 font-semibold shadow-xs',
                'pt' => 'pt-0.5',
            ],
            [
                'id' => 'kedisiplinan',
                'title' => 'Kedisiplinan',
                'icon' => 'shield-alert',
                'prefix' => 'kedisiplinan-',
                'items' => $disciplineSub,
                'activeIcon' => 'text-red-600',
                'idleIcon' => 'text-red-500',
                'bgActive' => 'bg-gradient-to-r from-red-50 to-orange-50 text-red-900 border border-red-200 font-semibold shadow-xs',
                'pt' => 'pt-1',
            ],
            [
                'id' => 'raport',
                'title' => 'Raport-STS',
                'icon' => 'file-check-2',
                'prefix' => 'raport-sts-',
                'items' => $raportSub,
                'activeIcon' => 'text-violet-600',
                'idleIcon' => 'text-violet-500',
                'bgActive' => 'bg-gradient-to-r from-violet-50 to-indigo-50 text-violet-900 border border-violet-200 font-semibold shadow-xs',
                'pt' => 'pt-1',
            ],
            [
                'id' => 'raport-semester',
                'title' => 'Raport-Semester',
                'icon' => 'graduation-cap',
                'prefix' => 'raport-semester-',
                'items' => $raportSemesterSub,
                'activeIcon' => 'text-teal-600',
                'idleIcon' => 'text-teal-500',
                'bgActive' => 'bg-gradient-to-r from-teal-50 to-emerald-50 text-teal-900 border border-teal-200 font-semibold shadow-xs',
                'pt' => 'pt-1',
            ],
            [
                'id' => 'analisis-tka',
                'title' => 'Analisis Nilai TKA',
                'icon' => 'bar-chart-3',
                'prefix' => 'analisis-tka-',
                'items' => $tkaSub,
                'activeIcon' => 'text-blue-600',
                'idleIcon' => 'text-blue-500',
                'bgActive' => 'bg-gradient-to-r from-blue-50 to-indigo-50 text-blue-900 border border-blue-200 font-semibold shadow-xs',
                'pt' => 'pt-1',
            ],
        ];
        foreach ($extraGroups as $grp):
          $visibleSubs = array_values(array_filter($grp['items'], static fn (array $s): bool => isMenuAllowed($user, $s['key'])));
          if (count($visibleSubs) === 0) continue;
          $grpActive = str_starts_with($effectiveMenu, $grp['prefix']);
        ?>
          <div class="<?= e($grp['pt']) ?>">
            <button type="button" onclick="toggleSubMenu('<?= e($grp['id']) ?>')"
               aria-expanded="<?= $grpActive ? 'true' : 'false' ?>"
               class="w-full flex items-center justify-between gap-2 px-3.5 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 whitespace-nowrap cursor-pointer <?= $grpActive ? $grp['bgActive'] : 'text-slate-700 border border-transparent hover:bg-indigo-50/80 hover:text-indigo-950' ?>">
              <span class="flex items-center gap-3">
                <i data-lucide="<?= e($grp['icon']) ?>" class="w-4 h-4 shrink-0 <?= $grpActive ? $grp['activeIcon'] : $grp['idleIcon'] ?>"></i>
                <span><?= e($grp['title']) ?></span>
              </span>
              <i data-lucide="chevron-down" id="chevron-<?= e($grp['id']) ?>" class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 <?= $grpActive ? '' : '-rotate-90' ?>"></i>
            </button>
            <div id="submenu-<?= e($grp['id']) ?>" class="<?= $grpActive ? '' : 'hidden ' ?>ml-4 pl-3 border-l border-indigo-200/70 space-y-1 mt-1.5">
              <?php foreach ($visibleSubs as $sub): $subActive = $effectiveMenu === $sub['key']; ?>
                <a href="index.php?menu=<?= e($sub['key']) ?>"
                   class="w-full flex items-center gap-2.5 px-3 py-2 text-xs font-medium rounded-lg transition-all duration-150 whitespace-nowrap <?= $subActive ? $sub['activeBg'] . ' font-semibold shadow-xs' : 'text-slate-600 border border-transparent hover:bg-indigo-50/80 hover:text-slate-900' ?>">
                  <i data-lucide="<?= e($sub['icon']) ?>" class="w-3.5 h-3.5 shrink-0 <?= $subActive ? $sub['activeIcon'] : $sub['idleIcon'] ?>"></i>
                  <span><?= e($sub['label']) ?></span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>

        <?php if ($roleRaw === 'admin'): ?>
          <div class="pt-4 mt-2 border-t border-indigo-100 space-y-1.5">
            <a href="index.php?menu=backup-restore"
               class="w-full flex items-center gap-3 px-3.5 py-2.5 text-sm font-semibold rounded-xl transition-all duration-150 whitespace-nowrap <?= $effectiveMenu === 'backup-restore' ? 'bg-gradient-to-r from-emerald-50 to-teal-50 text-emerald-900 border border-emerald-200 shadow-xs' : 'text-emerald-800 border border-transparent hover:bg-emerald-50/70 hover:text-emerald-950' ?>">
              <i data-lucide="archive-restore" class="w-4 h-4 shrink-0 text-emerald-600"></i>
              <span>Backup &amp; Restore</span>
            </a>
            <a href="index.php?menu=users-admin"
               class="w-full flex items-center gap-3 px-3.5 py-2.5 text-sm font-semibold rounded-xl transition-all duration-150 whitespace-nowrap <?= $effectiveMenu === 'users-admin' ? 'bg-gradient-to-r from-rose-50 to-pink-50 text-rose-900 border border-rose-200 shadow-xs' : 'text-rose-800 border border-transparent hover:bg-rose-50/70 hover:text-rose-950' ?>">
              <?php if ($adminSidebarLogo !== ''): ?>
                <img id="sksd-admin-sidebar-logo-img" src="<?= e($adminSidebarLogo) ?>" alt="Logo" class="w-4 h-4 rounded-full object-cover shrink-0 border border-rose-200">
              <?php else: ?>
                <i data-lucide="shield" class="w-4 h-4 shrink-0 text-rose-600"></i>
              <?php endif; ?>
              <span>Administrator Sistem</span>
            </a>
          </div>
        <?php endif; ?>
      </nav>
    </div>

    <div class="p-4 border-t border-indigo-100 bg-slate-50/70 space-y-1.5">
      <div class="text-[11px] font-medium text-slate-500">Masuk sebagai:</div>
      <div class="text-sm font-bold text-slate-900 truncate"><?= e($user['name']) ?></div>
      <div class="flex flex-wrap items-center gap-1.5">
        <div class="inline-block text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md border <?= e($footerBadgeClass) ?>">
          <?= e($roleLabel) ?>
        </div>
        <?php if ($isLoginSelectionLocked): ?>
          <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-md border bg-amber-50 text-amber-800 border-amber-200" title="<?= $roleRaw === 'sekretaris' ? 'Pilihan tingkat &amp; kelas dikunci sesuai pengaturan akun Sekretaris Kelas' : 'Pilihan Tingkat/Kelas/Siswa dikunci sesuai menu login' ?>">
            <i data-lucide="lock" class="w-2.5 h-2.5"></i>
            Terkunci
          </span>
        <?php endif; ?>
      </div>
    </div>
  </aside>

  <div class="relative z-10 flex-1 min-w-0 flex flex-col">
    <header class="print:hidden h-16 bg-white/90 backdrop-blur-md border-b border-indigo-100/90 px-4 sm:px-8 flex items-center justify-between gap-4 sticky top-0 z-30">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="toggleSidebar(true)" aria-label="Buka navigasi" class="p-2 -ml-2 text-slate-600 hover:text-slate-900 lg:hidden cursor-pointer shrink-0">
          <i data-lucide="menu" class="w-5 h-5"></i>
        </button>
        <div class="flex items-center gap-2 text-sm truncate">
          <span class="text-indigo-500 font-medium hidden sm:inline"><?= e($portalHeaderLabel) ?></span>
          <span class="text-slate-300 hidden sm:inline">/</span>
          <h1 class="font-semibold text-slate-900 truncate"><?= e($activeNavLabel) ?></h1>
        </div>
      </div>

      <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <button type="button"
                id="sksd-header-presence-btn"
                onclick="if (typeof window.showActiveUsersNotif === 'function') window.showActiveUsersNotif(true, []);"
                aria-label="Tampilkan pemberitahuan akun yang sedang aktif"
                title="Lihat pemberitahuan akun yang sedang aktif saat ini"
                class="relative inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold transition-colors cursor-pointer shrink-0">
          <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
          <i data-lucide="user-check" class="w-3.5 h-3.5 shrink-0 text-emerald-600"></i>
          <span class="hidden md:inline">Akun Aktif</span>
          <span id="sksd-header-presence-count" class="px-1.5 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-bold font-mono tabular-nums leading-none">1</span>
        </button>
        <button type="button"
                onclick="if (typeof window.showActivePeriodNotif === 'function') window.showActivePeriodNotif(true, false);"
                aria-label="Tampilkan notifikasi tahun pelajaran aktif"
                title="Tampilkan notifikasi Tahun Pelajaran aktif"
                class="relative inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-semibold transition-colors cursor-pointer shrink-0">
          <i data-lucide="bell" class="w-3.5 h-3.5 shrink-0"></i>
          <span class="hidden sm:inline">Info Periode</span>
          <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
        </button>
        <a href="api.php?action=auth_logout"
           onclick="try { sessionStorage.removeItem('sksd_notified_period_key'); sessionStorage.removeItem('sksd_notified_active_users_v1'); if (window.SKSD && typeof window.SKSD.getPresenceSessionId === 'function') { this.href = 'api.php?action=auth_logout&sid=' + encodeURIComponent(window.SKSD.getPresenceSessionId()); } } catch (e) {}"
           class="px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition-colors">
          Keluar
        </a>
        <a href="index.php?menu=<?= e($ctaTarget) ?>"
           class="px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 via-blue-600 to-teal-600 hover:from-indigo-700 hover:via-blue-700 hover:to-teal-700 rounded-lg shadow-xs transition-all whitespace-nowrap shrink-0">
          <?= e($ctaLabel) ?>
        </a>
      </div>
    </header>

    <main class="flex-1 p-4 sm:p-6 lg:p-8 print:p-0 max-w-[1440px] w-full mx-auto">
<?php
}

function renderLayoutEnd(): void
{
    ?>
    </main>
  </div>

  <!-- Global In-Page Toast Container -->
  <div id="sksd-toast-container" class="print:hidden fixed bottom-5 right-4 sm:right-5 z-[90] flex flex-col gap-3 w-[calc(100vw-2rem)] sm:w-full max-w-sm pointer-events-none"></div>

  <!-- Global In-Page Confirm Modal -->
  <div id="sksd-confirm-modal" class="print:hidden hidden fixed inset-0 z-[100] bg-slate-900/30 backdrop-blur-xs flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="sksd-confirm-title">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">
      <div id="sksd-confirm-bar" class="h-1.5 bg-gradient-to-r from-rose-500 to-orange-500"></div>
      <div class="p-6 space-y-4">
        <div class="flex items-start gap-3">
          <div id="sksd-confirm-icon-wrap" class="w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
            <i data-lucide="alert-triangle" class="w-5 h-5"></i>
          </div>
          <div class="min-w-0 flex-1">
            <h3 id="sksd-confirm-title" class="text-base font-bold text-slate-900">Konfirmasi Tindakan</h3>
            <div id="sksd-confirm-body" class="text-xs text-slate-600 leading-relaxed mt-1.5"></div>
          </div>
        </div>
        <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
          <button type="button" id="sksd-confirm-cancel" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer">
            Batal
          </button>
          <button type="button" id="sksd-confirm-ok" class="px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs cursor-pointer">
            Ya, Lanjutkan
          </button>
        </div>
      </div>
    </div>
  </div>

  <?php $appJsVer = (string)(@filemtime(__DIR__ . '/../assets/js/app.js') ?: '1'); ?>
  <script src="assets/js/app.js?v=<?php echo $appJsVer; ?>"></script>
  <script>
    window.__SKSD_CANONICAL_URL = <?php echo json_encode(APP_CANONICAL_URL, JSON_UNESCAPED_SLASHES); ?>;
    window.__SKSD_CURRENT_USER = <?php echo json_encode($GLOBALS['__SKSD_CURRENT_USER_INFO'] ?? [
        'id' => '',
        'username' => '',
        'name' => '',
        'role' => 'guru',
        'classId' => '',
        'canViewDashboard' => true,
        'canViewActiveAccounts' => false,
        'activeMenu' => 'dashboard',
        'activeNavLabel' => 'Dashboard',
    ], JSON_UNESCAPED_UNICODE); ?>;
    if (window.SKSD && typeof window.SKSD.initAuthPersistence === 'function') {
      window.SKSD.initAuthPersistence(<?php echo hasIncomingAuthCookie() ? 'true' : 'false'; ?>);
    }
    if (window.SKSD && typeof window.SKSD.initPresenceHeartbeat === 'function') {
      window.SKSD.initPresenceHeartbeat(<?php echo json_encode((string)($GLOBALS['__SKSD_ACTIVE_NAV_LABEL'] ?? 'Dashboard'), JSON_UNESCAPED_UNICODE); ?>);
    }
    function toggleSidebar(open) {
      const sb = document.getElementById('app-sidebar');
      const bd = document.getElementById('mobile-backdrop');
      if (open) {
        sb.classList.remove('-translate-x-full');
        bd.classList.remove('hidden');
      } else {
        sb.classList.add('-translate-x-full');
        bd.classList.add('hidden');
      }
    }
    function toggleSubMenu(id) {
      const submenu = document.getElementById('submenu-' + id);
      const chevron = document.getElementById('chevron-' + id);
      if (!submenu) return;
      const shouldOpen = submenu.classList.contains('hidden');
      ['absensi', 'penilaian', 'materi', 'curhat', 'kedisiplinan', 'raport', 'raport-semester', 'analisis-tka'].forEach(function (gid) {
        const el = document.getElementById('submenu-' + gid);
        const ch = document.getElementById('chevron-' + gid);
        const btn = el ? el.previousElementSibling : null;
        if (!el) return;
        if (gid === id && shouldOpen) {
          el.classList.remove('hidden');
          if (ch) ch.classList.remove('-rotate-90');
          if (btn) btn.setAttribute('aria-expanded', 'true');
        } else {
          el.classList.add('hidden');
          if (ch) ch.classList.add('-rotate-90');
          if (btn) btn.setAttribute('aria-expanded', 'false');
        }
      });
    }
    (function () {
      var activePeriodInfo = <?= json_encode($GLOBALS['__SKSD_ACTIVE_PERIOD_INFO'] ?? [
          'userId' => '',
          'id' => '',
          'year' => '2026/2027',
          'semester' => 'Ganjil',
          'canManage' => false,
          'activeMenu' => 'dashboard',
      ], JSON_UNESCAPED_UNICODE) ?>;
      var activePeriodNotifTimer = null;

      function escText(value) {
        return String(value || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#39;');
      }

      function removeActivePeriodCard() {
        if (activePeriodNotifTimer) {
          window.clearTimeout(activePeriodNotifTimer);
          activePeriodNotifTimer = null;
        }
        var existing = document.getElementById('sksd-active-period-notif');
        if (existing && existing.parentNode) {
          existing.parentNode.removeChild(existing);
        }
      }

      function scheduleActivePeriodRemove(delayMs) {
        if (activePeriodNotifTimer) {
          window.clearTimeout(activePeriodNotifTimer);
        }
        activePeriodNotifTimer = window.setTimeout(function () {
          removeActivePeriodCard();
        }, delayMs || 8000);
      }

      window.showActivePeriodNotif = function (manualTrigger, isSwitched) {
        var container = document.getElementById('sksd-toast-container');
        if (!container || !activePeriodInfo || !activePeriodInfo.year) return;

        removeActivePeriodCard();

        var card = document.createElement('div');
        card.id = 'sksd-active-period-notif';
        card.setAttribute('role', 'status');
        card.setAttribute('aria-live', 'polite');
        card.className = 'pointer-events-auto bg-white/95 backdrop-blur-md rounded-2xl border border-indigo-200 shadow-2xl overflow-hidden';

        var titleText = isSwitched ? 'Periode Aktif Diperbarui' : 'Tahun Pelajaran Sedang Aktif';
        var manageBtn = (activePeriodInfo.canManage && activePeriodInfo.activeMenu !== 'tahun-pelajaran')
          ? '<a href="index.php?menu=tahun-pelajaran" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-indigo-600 hover:bg-indigo-700 text-white transition-colors">Kelola Periode</a>'
          : '';

        card.innerHTML =
          '<div class="h-1.5 bg-gradient-to-r from-indigo-600 via-blue-600 to-emerald-500"></div>' +
          '<div class="p-4 flex items-start gap-3">' +
            '<div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center shrink-0">' +
              '<i data-lucide="calendar-range" class="w-5 h-5"></i>' +
            '</div>' +
            '<div class="min-w-0 flex-1">' +
              '<div class="flex items-center justify-between gap-2">' +
                '<div class="flex items-center gap-1.5 min-w-0">' +
                  '<span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600 truncate">' + escText(titleText) + '</span>' +
                  '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">' +
                    '<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>' +
                    'AKTIF' +
                  '</span>' +
                '</div>' +
                '<button type="button" data-close-active-period aria-label="Tutup notifikasi tahun pelajaran aktif" class="p-1 -mr-1 -mt-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer shrink-0">' +
                  '<i data-lucide="x" class="w-4 h-4"></i>' +
                '</button>' +
              '</div>' +
              '<p class="mt-1 text-sm font-bold text-slate-900 leading-snug">Tahun Pelajaran ' + escText(activePeriodInfo.year) + ' · Semester ' + escText(activePeriodInfo.semester || 'Ganjil') + '</p>' +
              '<div class="mt-3 flex items-center gap-2">' +
                manageBtn +
                '<button type="button" data-close-active-period class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer">Tutup</button>' +
              '</div>' +
            '</div>' +
          '</div>';

        card.addEventListener('mouseenter', function () {
          if (activePeriodNotifTimer) {
            window.clearTimeout(activePeriodNotifTimer);
            activePeriodNotifTimer = null;
          }
        });
        card.addEventListener('mouseleave', function () {
          scheduleActivePeriodRemove(6000);
        });
        card.querySelectorAll('[data-close-active-period]').forEach(function (btn) {
          btn.addEventListener('click', removeActivePeriodCard);
        });

        container.appendChild(card);
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
          window.lucide.createIcons();
        }
        scheduleActivePeriodRemove(manualTrigger ? 9000 : 8000);
      };

      try {
        var storageKey = 'sksd_notified_period_key';
        var currentKey = [
          activePeriodInfo.userId || '',
          activePeriodInfo.id || '',
          activePeriodInfo.year || '',
          activePeriodInfo.semester || 'Ganjil'
        ].join('|');
        var prevKey = window.sessionStorage.getItem(storageKey) || '';
        if (prevKey !== currentKey) {
          var prevUserPrefix = (activePeriodInfo.userId || '') + '|';
          var switched = prevKey !== '' && prevKey.indexOf(prevUserPrefix) === 0;
          window.sessionStorage.setItem(storageKey, currentKey);
          window.showActivePeriodNotif(false, switched);
        }
      } catch (e) {
        window.showActivePeriodNotif(false, false);
      }
      window.__SKSD_CURRENT_USER = window.__SKSD_CURRENT_USER || <?= json_encode($GLOBALS['__SKSD_CURRENT_USER_INFO'] ?? [
          'id' => '',
          'username' => '',
          'name' => '',
          'role' => 'guru',
          'classId' => '',
          'canViewDashboard' => true,
          'canViewActiveAccounts' => false,
          'activeMenu' => 'dashboard',
          'activeNavLabel' => 'Dashboard',
      ], JSON_UNESCAPED_UNICODE) ?>;

      window.SKSD_PRESENCE_UI = {
        escText: escText,
        formatRole: function (role) {
          switch (String(role || '')) {
            case 'admin': return 'Admin';
            case 'guru': return 'Guru / Staf';
            case 'sekretaris': return 'Sekretaris';
            case 'siswa': return 'Peserta Didik';
            default: return role ? String(role) : 'Pengguna';
          }
        },
        accountKey: function (entry) {
          if (!entry) return '';
          return [
            entry.portal || 'staff',
            String(entry.userId || entry.username || entry.name || '').trim().toLowerCase(),
            String(entry.name || '').trim().toLowerCase(),
            String(entry.role || '').trim().toLowerCase(),
            String(entry.className || '').trim().toLowerCase()
          ].join('::');
        },
        entryKey: function (entry) {
          if (!entry) return '';
          var ip = String(entry.ipAddress || '').trim().toLowerCase() || 'unknown';
          return this.accountKey(entry) + '::' + ip;
        },
        isSameAccount: function (entry, me) {
          me = me || window.__SKSD_CURRENT_USER;
          if (!entry || !me) return false;
          if (entry.userId && me.id && String(entry.userId) === String(me.id)) return true;
          if (entry.username && me.username && String(entry.username).toLowerCase() === String(me.username).toLowerCase()) return true;
          var myPortal = me.role === 'siswa' ? 'student' : 'staff';
          return entry.portal === myPortal && entry.name === me.name && entry.role === me.role;
        },
        isSelf: function (entry, me, summary) {
          if (!this.isSameAccount(entry, me)) return false;
          var curSummary = summary || window.__SKSD_PRESENCE;
          var myIp = curSummary && curSummary.clientIp ? String(curSummary.clientIp).trim().toLowerCase() : '';
          var entryIp = entry && entry.ipAddress ? String(entry.ipAddress).trim().toLowerCase() : '';
          if (myIp && entryIp && myIp !== entryIp) return false;
          return true;
        },
        formatClock: function (isoStr) {
          if (!isoStr) return '';
          var ts = Date.parse(isoStr);
          if (!Number.isFinite(ts)) return '';
          try {
            return new Date(ts).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
          } catch (e) {
            return '';
          }
        },
        formatRelSeen: function (isoStr) {
          if (!isoStr) return 'Baru saja aktif';
          var ts = Date.parse(isoStr);
          if (!Number.isFinite(ts)) return 'Baru saja aktif';
          var diffSec = Math.max(0, Math.round((Date.now() - ts) / 1000));
          if (diffSec < 12) return 'Aktif sekarang';
          if (diffSec < 60) return diffSec + ' dtk lalu';
          return Math.max(1, Math.floor(diffSec / 60)) + ' mnt lalu';
        },
        formatDuration: function (totalSeconds) {
          var sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
          if (sec < 60) return sec + ' detik';
          var hours = Math.floor(sec / 3600);
          var mins = Math.floor((sec % 3600) / 60);
          var remSec = sec % 60;
          if (hours > 0) {
            return mins > 0 ? (hours + ' jam ' + mins + ' menit') : (hours + ' jam');
          }
          if (remSec > 0 && mins < 10) {
            return mins + ' menit ' + remSec + ' detik';
          }
          return mins + ' menit';
        },
        formatShortDate: function (dateStr) {
          if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return dateStr || '';
          var parts = dateStr.split('-');
          var dt = new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]), 12, 0, 0));
          try {
            return dt.toLocaleDateString('id-ID', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
              timeZone: 'Asia/Jakarta'
            });
          } catch (e) {
            return dateStr;
          }
        }
      };

      var activeUsersNotifTimer = null;
      var activeUsersHovered = false;
      var activeUsersKnownKeys = null;
      var activeUsersRecentJoined = [];
      var activeUsersJoinedMap = new Map();
      window.__SKSD_LAYOUT_PRESENCE_READY = true;

      function removeActiveUsersCard(preserveTimer) {
        if (!preserveTimer) {
          activeUsersHovered = false;
          if (activeUsersNotifTimer) {
            window.clearTimeout(activeUsersNotifTimer);
            activeUsersNotifTimer = null;
          }
        }
        var existing = document.getElementById('sksd-active-users-notif');
        if (existing && existing.parentNode) {
          existing.parentNode.removeChild(existing);
        }
      }

      function scheduleActiveUsersRemove(delayMs) {
        if (activeUsersNotifTimer) {
          window.clearTimeout(activeUsersNotifTimer);
        }
        activeUsersNotifTimer = window.setTimeout(function () {
          removeActiveUsersCard(false);
        }, delayMs || 8000);
      }

      window.showActiveUsersNotif = function (manualTrigger, newlyJoined, preserveTimer) {
        var me = window.__SKSD_CURRENT_USER || {};
        if (!me || (!me.id && !me.name)) {
          removeActiveUsersCard(false);
          return;
        }
        var container = document.getElementById('sksd-toast-container');
        if (!container) return;
        var summary = window.__SKSD_PRESENCE;
        if (!summary && window.SKSD && typeof window.SKSD.refreshPresence === 'function') {
          window.SKSD.refreshPresence().then(function (fresh) {
            if (fresh) window.showActiveUsersNotif(manualTrigger, newlyJoined, preserveTimer);
          }).catch(function () {});
        }

        var prevCard = document.getElementById('sksd-active-users-notif');
        var prevList = prevCard ? prevCard.querySelector('ul.overflow-y-auto') : null;
        var savedListScroll = prevList ? prevList.scrollTop : 0;

        removeActiveUsersCard(Boolean(preserveTimer));

        var ui = window.SKSD_PRESENCE_UI;
        var combined = [].concat((summary && summary.staff) || [], (summary && summary.student) || []);
        var totalOnline = (summary && typeof summary.totalOnline === 'number') ? summary.totalOnline : Math.max(1, combined.length);
        var isJoined = Array.isArray(newlyJoined) && newlyJoined.length > 0;
        var titleText = isJoined ? 'Akun Baru Sedang Aktif' : 'Akun Sedang Aktif Saat Ini';
        var joinedHtml = '';
        if (isJoined) {
          var joinedNames = newlyJoined.map(function (u) {
            return ui.escText(u.name) + ' (' + ui.escText(ui.formatRole(u.role)) + (u.className ? ' · ' + ui.escText(u.className) : '') + (u.activeMenuLabel ? ' · Membuka ' + ui.escText(u.activeMenuLabel) : '') + ')';
          }).join(', ');
          joinedHtml = '<p class="mt-1 text-xs font-semibold text-emerald-900 bg-emerald-50 border border-emerald-200/80 rounded-lg px-2 py-1 leading-snug">Baru masuk: ' + joinedNames + '</p>';
        }
        var badgeHtml = '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold font-mono tabular-nums bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">' + totalOnline + ' Aktif</span>';

        var listHtml = '';
        if (combined.length === 0) {
          listHtml = '<p class="mt-1.5 text-xs text-slate-600">Anda sedang login sebagai <span class="font-semibold text-slate-900">' + ui.escText(me.name || 'Pengguna') + '</span> · Status aktif terpantau.</p>';
        } else {
          var accSessionCounts = {};
          combined.forEach(function (it) {
            var ak = ui.accountKey(it);
            accSessionCounts[ak] = (accSessionCounts[ak] || 0) + 1;
          });
          listHtml = '<ul class="mt-2 space-y-1.5 max-h-44 overflow-y-auto pr-1">' +
            combined.map(function (entry) {
              var isSelf = ui.isSelf(entry, me, summary);
              var isSameAccOtherSession = !isSelf && ui.isSameAccount(entry, me);
              var isMultiSession = (accSessionCounts[ui.accountKey(entry)] || 1) > 1;
              var roleTag = ui.formatRole(entry.role);
              var dotCls = entry.portal === 'staff' ? 'bg-emerald-500' : 'bg-teal-500';
              var rowCls = isSelf
                ? 'bg-indigo-50/75 border-indigo-200 text-indigo-950'
                : ((isMultiSession || isSameAccOtherSession)
                  ? 'bg-amber-50/80 border-amber-300 text-amber-950'
                  : 'bg-slate-50/80 border-slate-200/80 text-slate-800');
              var badgeCls = entry.portal === 'staff'
                ? 'bg-white text-indigo-700 border-indigo-200'
                : 'bg-teal-50 text-teal-700 border-teal-200';
              var keterangan = isSelf
                ? 'Sesi Anda saat ini'
                : (isSameAccOtherSession ? 'Aktif di sesi lain' : 'Sedang aktif');
              var subLine = [];
              if (entry.activeMenuLabel) subLine.push('Menu: ' + ui.escText(entry.activeMenuLabel));
              subLine.push('<span class="text-slate-600">Ket: ' + ui.escText(keterangan) + '</span>');
              return '<li class="flex items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 border text-xs ' + rowCls + '">' +
                '<div class="min-w-0">' +
                  '<div class="flex items-center gap-1.5 min-w-0">' +
                    '<span class="w-1.5 h-1.5 rounded-full shrink-0 ' + dotCls + '"></span>' +
                    '<span class="font-semibold truncate">' + ui.escText(entry.name) + '</span>' +
                    (isSelf ? '<span class="px-1 py-0.5 rounded bg-indigo-600 text-white text-[9px] font-bold shrink-0">Anda</span>' : '') +
                    (!isSelf && (isMultiSession || isSameAccOtherSession) ? '<span class="px-1 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold shrink-0">Sesi Lain</span>' : '') +
                  '</div>' +
                  '<div class="text-[10px] text-slate-500 truncate pl-3">' + subLine.join(' · ') + '</div>' +
                '</div>' +
                '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold shrink-0 border ' + badgeCls + '">' +
                  ui.escText(roleTag) + (entry.className ? ' · ' + ui.escText(entry.className) : '') +
                '</span>' +
              '</li>';
            }).join('') +
          '</ul>';
        }

        var dashBtn = (me.canViewActiveAccounts && me.activeMenu !== 'daftar-akun-aktif')
          ? '<a href="index.php?menu=daftar-akun-aktif" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-emerald-600 hover:bg-emerald-700 text-white transition-colors">Buka Daftar Akun Aktif</a>'
          : '';

        var card = document.createElement('div');
        card.id = 'sksd-active-users-notif';
        card.setAttribute('role', 'status');
        card.setAttribute('aria-live', 'polite');
        card.className = 'pointer-events-auto bg-white/95 backdrop-blur-md rounded-2xl border border-emerald-200 shadow-2xl overflow-hidden';
        card.innerHTML =
          '<div class="h-1.5 bg-gradient-to-r from-emerald-500 via-teal-500 to-indigo-500"></div>' +
          '<div class="p-4 flex items-start gap-3">' +
            '<div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0 relative">' +
              '<i data-lucide="user-check" class="w-5 h-5"></i>' +
              '<span class="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5">' +
                '<span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>' +
                '<span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500 border border-white"></span>' +
              '</span>' +
            '</div>' +
            '<div class="min-w-0 flex-1">' +
              '<div class="flex items-center justify-between gap-2">' +
                '<div class="flex items-center gap-1.5 min-w-0">' +
                  '<span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 truncate">' + ui.escText(titleText) + '</span>' +
                  badgeHtml +
                '</div>' +
                '<button type="button" data-close-active-users aria-label="Tutup notifikasi akun aktif" class="p-1 -mr-1 -mt-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer shrink-0">' +
                  '<i data-lucide="x" class="w-4 h-4"></i>' +
                '</button>' +
              '</div>' +
              joinedHtml +
              listHtml +
              '<div class="mt-3 flex items-center gap-2">' +
                dashBtn +
                '<button type="button" data-close-active-users class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer">Tutup</button>' +
              '</div>' +
            '</div>' +
          '</div>';

        card.addEventListener('mouseenter', function () {
          activeUsersHovered = true;
          if (activeUsersNotifTimer) {
            window.clearTimeout(activeUsersNotifTimer);
            activeUsersNotifTimer = null;
          }
        });
        card.addEventListener('mouseleave', function () {
          activeUsersHovered = false;
          scheduleActiveUsersRemove(7000);
        });
        card.querySelectorAll('[data-close-active-users]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            removeActiveUsersCard(false);
          });
        });

        container.insertBefore(card, container.firstChild);
        var newList = card.querySelector('ul.overflow-y-auto');
        if (newList && savedListScroll > 0) {
          newList.scrollTop = savedListScroll;
        }
        try {
          if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons();
          }
        } catch (e) {}
        if (!preserveTimer && !activeUsersHovered) {
          scheduleActiveUsersRemove(manualTrigger ? 10000 : 8500);
        }
      };

      window.addEventListener('sksd:presence-updated', function (ev) {
        var summary = (ev && ev.detail) || window.__SKSD_PRESENCE;
        if (!summary) return;
        window.__SKSD_PRESENCE = summary;
        var ui = window.SKSD_PRESENCE_UI;
        var me = window.__SKSD_CURRENT_USER || {};
        var combined = [].concat(summary.staff || [], summary.student || []);
        var totalOnline = typeof summary.totalOnline === 'number' ? summary.totalOnline : combined.length;

        var cntEl = document.getElementById('sksd-header-presence-count');
        if (cntEl) cntEl.textContent = String(Math.max(1, totalOnline));

        var nextSet = new Set();
        combined.forEach(function (e) { nextSet.add(ui.entryKey(e)); });

        if (activeUsersKnownKeys === null) {
          activeUsersKnownKeys = nextSet;
          window.__SKSD_NEWLY_JOINED = [];
          if (typeof window.__SKSD_RENDER_DASH_PRESENCE === 'function') {
            try {
              window.__SKSD_RENDER_DASH_PRESENCE(summary);
            } catch (e) {}
          }
          try {
            window.dispatchEvent(new CustomEvent('sksd:presence-rendered', { detail: { summary: summary, newlyJoined: [] } }));
          } catch (e) {}
          try {
            var sessKey = 'sksd_notified_active_users_v1';
            var myIdTag = String(me.id || me.name || 'user') + '|' + String(me.role || '');
            if (window.sessionStorage.getItem(sessKey) !== myIdTag) {
              window.sessionStorage.setItem(sessKey, myIdTag);
              window.showActiveUsersNotif(false, []);
            }
          } catch (e) {
            try {
              window.showActiveUsersNotif(false, []);
            } catch (e2) {}
          }
          return;
        }

        var nowMs = Date.now();
        var newlyJoined = combined.filter(function (entry) {
          var k = ui.entryKey(entry);
          return k && !activeUsersKnownKeys.has(k) && !ui.isSelf(entry, me, summary);
        });
        activeUsersKnownKeys = nextSet;

        newlyJoined.forEach(function (entry) {
          var k = ui.entryKey(entry);
          if (k) activeUsersJoinedMap.set(k, { entry: entry, joinedAt: nowMs });
        });
        activeUsersJoinedMap.forEach(function (item, k) {
          if (!nextSet.has(k) || (nowMs - item.joinedAt > 25000)) {
            activeUsersJoinedMap.delete(k);
          }
        });
        var activeRecentList = [];
        combined.forEach(function (entry) {
          var k = ui.entryKey(entry);
          if (k && activeUsersJoinedMap.has(k)) {
            activeRecentList.push(entry);
          }
        });
        activeUsersRecentJoined = activeRecentList;
        window.__SKSD_NEWLY_JOINED = activeRecentList;

        if (typeof window.__SKSD_RENDER_DASH_PRESENCE === 'function') {
          try {
            window.__SKSD_RENDER_DASH_PRESENCE(summary);
          } catch (e) {}
        }
        try {
          window.dispatchEvent(new CustomEvent('sksd:presence-rendered', { detail: { summary: summary, newlyJoined: activeRecentList } }));
        } catch (e) {}

        try {
          if (newlyJoined.length > 0 && me.role === 'admin') {
            window.showActiveUsersNotif(false, activeRecentList, false);
          } else if (document.getElementById('sksd-active-users-notif')) {
            window.showActiveUsersNotif(false, me.role === 'admin' ? activeRecentList : [], true);
          }
        } catch (e) {}
      });

      <?php
      $initialPresenceSummary = null;
      try {
          if (function_exists('presenceGetSummary')) {
              $snap = presenceGetSummary();
              if (is_array($snap) && (int)($snap['totalOnline'] ?? 0) > 0) {
                  $initialPresenceSummary = $snap;
              }
          }
      } catch (Throwable $e) {
          $initialPresenceSummary = null;
      }
      ?>
      if (!window.__SKSD_PRESENCE) {
        window.__SKSD_PRESENCE = <?php echo $initialPresenceSummary !== null ? json_encode($initialPresenceSummary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : 'null'; ?>;
      }
      if (window.__SKSD_PRESENCE) {
        try {
          window.dispatchEvent(new CustomEvent('sksd:presence-updated', { detail: window.__SKSD_PRESENCE }));
        } catch (e) {}
      }
    })();

    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  </script>
</body>
</html>
<?php
}
