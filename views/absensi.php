<?php
declare(strict_types=1);

$classes = $state['classes'];
$students = $state['students'];
$homeroomTeachers = $state['homeroomTeachers'] ?? [];
$absences = $state['absences'];
$fullAttendance = $state['fullAttendance'];
$truancies = $state['truancies'] ?? [];

$rawSubjects = $state['subjects'] ?? [];
$rawSubjectItems = $state['subjectItems'] ?? [];
$subjectSet = [];
foreach ($rawSubjects as $sub) {
    $name = trim((string)$sub);
    if ($name !== '') $subjectSet[$name] = true;
}
foreach ($rawSubjectItems as $si) {
    if (strcasecmp(trim((string)($si['status'] ?? 'Aktif')), 'Aktif') !== 0) continue;
    $name = trim((string)($si['name'] ?? ''));
    if ($name !== '') $subjectSet[$name] = true;
}
$subjectsList = array_keys($subjectSet);
sort($subjectsList, SORT_NATURAL | SORT_FLAG_CASE);

$mbolosSubjectOptions = [];
$seenMbolosSubj = [];
foreach ($rawSubjectItems as $si) {
    if (strcasecmp(trim((string)($si['status'] ?? 'Aktif')), 'Aktif') !== 0) continue;
    $name = trim((string)($si['name'] ?? ''));
    if ($name === '') continue;
    $lower = mb_strtolower($name);
    if (isset($seenMbolosSubj[$lower])) continue;
    $seenMbolosSubj[$lower] = true;
    $grp = trim((string)($si['group'] ?? ''));
    $mbolosSubjectOptions[] = [
        'name' => $name,
        'label' => $grp !== '' ? ($name . ' (' . $grp . ')') : $name,
    ];
}
if (count($mbolosSubjectOptions) === 0) {
    foreach ($subjectsList as $subName) {
        $mbolosSubjectOptions[] = ['name' => $subName, 'label' => $subName];
    }
}

$getAbsClassSortRank = static function (array $cls): int {
    $romanMap = [
        'I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6,
        'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12,
    ];
    foreach ([(string)($cls['gradeLevel'] ?? ''), (string)($cls['name'] ?? '')] as $src) {
        $upper = strtoupper($src);
        if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $upper, $m)) {
            if (isset($romanMap[$m[1]])) return $romanMap[$m[1]];
        }
        if (preg_match('/\d+/', $upper, $m)) return (int)$m[0];
    }
    return 999;
};
usort($classes, static function (array $a, array $b) use ($getAbsClassSortRank): int {
    $diff = $getAbsClassSortRank($a) <=> $getAbsClassSortRank($b);
    return $diff !== 0 ? $diff : strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
});

$classMap = [];
foreach ($classes as $c) {
    $classMap[$c['id']] = $c;
}
$preferredClassId = trim((string)($user['classId'] ?? ''));
$hasPreferredClass = $preferredClassId !== '' && isset($classMap[$preferredClassId]);
$isLockClass = !empty($isLoginSelectionLocked) && $hasPreferredClass;
$gradeLevels = getGradeLevelOptions($classes);
$defaultGrade = $gradeLevels[0] ?? '';
$preferredGrade = $hasPreferredClass
    ? (trim((string)($classMap[$preferredClassId]['gradeLevel'] ?? '')) ?: 'Lainnya')
    : $defaultGrade;

$canManage = !$isStudentPortal;

$today = todayIso();
$defaultMonth = substr($today, 0, 7);
$gradeParamProvided = isset($_GET['grade']) && $_GET['grade'] !== '';
$classParamProvided = isset($_GET['classId']) && $_GET['classId'] !== '';
$filterGrade = (string)($_GET['grade'] ?? $defaultGrade);
$filterClassId = (string)($_GET['classId'] ?? 'ALL');
if ($isLockClass) {
    $filterClassId = $preferredClassId;
    $filterGrade = $preferredGrade;
} elseif (!$gradeParamProvided && !$classParamProvided && $hasPreferredClass) {
    $filterClassId = $preferredClassId;
    $filterGrade = $preferredGrade;
}
if (!$isLockClass && count($gradeLevels) > 0 && !in_array($filterGrade, $gradeLevels, true)) {
    $filterGrade = $defaultGrade;
}
$filterStatus = (string)($_GET['status'] ?? 'ALL');
$filterDate = (string)($_GET['date'] ?? '');
$statusDate = (string)($_GET['statusDate'] ?? $today);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $statusDate)) {
    $statusDate = $today;
}
$selectedMonth = (string)($_GET['month'] ?? $defaultMonth);
if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = $defaultMonth;
}
$selectedAy = (string)($_GET['ay'] ?? getAcademicYearFromDate($today));
$semesterFilter = (string)($_GET['sem'] ?? 'all');
if (!in_array($semesterFilter, ['all', 'sem1', 'sem2'], true)) {
    $semesterFilter = 'all';
}
$searchQuery = trim((string)($_GET['q'] ?? ''));

$academicYearSet = [getAcademicYearFromDate($today) => true];
foreach ($absences as $a) {
    if (!empty($a['date'])) $academicYearSet[getAcademicYearFromDate((string)$a['date'])] = true;
}
foreach ($fullAttendance as $f) {
    if (!empty($f['date'])) $academicYearSet[getAcademicYearFromDate((string)$f['date'])] = true;
}
foreach ($truancies as $t) {
    if (!empty($t['date'])) $academicYearSet[getAcademicYearFromDate((string)$t['date'])] = true;
}
foreach ($classes as $c) {
    if (!empty($c['academicYear'])) $academicYearSet[(string)$c['academicYear']] = true;
}
$academicYearOptions = array_keys($academicYearSet);
rsort($academicYearOptions);
if ($selectedAy !== '' && !isset($academicYearSet[$selectedAy])) {
    array_unshift($academicYearOptions, $selectedAy);
}

$classesByGrade = $filterGrade === ''
    ? $classes
    : array_values(array_filter($classes, static fn (array $c): bool => (($c['gradeLevel'] ?: 'Lainnya') === $filterGrade)));
$allowedClassIds = array_map(static fn (array $c): string => (string)$c['id'], $classesByGrade);
if ($filterClassId !== 'ALL' && !in_array($filterClassId, $allowedClassIds, true)) {
    $filterClassId = 'ALL';
}
$matchesTiered = static function (string $cid) use ($filterGrade, $filterClassId, $allowedClassIds): bool {
    if ($filterClassId !== 'ALL') return $cid === $filterClassId;
    if ($filterGrade !== '') return in_array($cid, $allowedClassIds, true);
    return true;
};

$studentMap = [];
foreach ($students as $s) {
    $studentMap[$s['id']] = $s;
}

$indoMonths = ['01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April', '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus', '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'];
$formatMonthLabel = static function (string $ym) use ($indoMonths): string {
    $parts = explode('-', $ym);
    $y = $parts[0] ?? date('Y');
    $m = $parts[1] ?? date('m');
    return ($indoMonths[$m] ?? $m) . ' ' . $y;
};

$shiftMonth = static function (string $ym, int $delta): string {
    $ts = strtotime($ym . '-01');
    if ($ts === false) return date('Y-m');
    return date('Y-m', strtotime(($delta >= 0 ? '+' : '') . $delta . ' months', $ts));
};

$rangeSem1 = getSemesterDateRange($selectedAy, 'Semester 1 (Ganjil)');
$rangeSem2 = getSemesterDateRange($selectedAy, 'Semester 2 (Genap)');
$semParts = explode('/', $selectedAy);
$semStartYear = (int)($semParts[0] ?? date('Y'));
$semEndYear = (int)($semParts[1] ?? ($semStartYear + 1));

$filteredAbsences = array_values(array_filter($absences, static function (array $a) use ($matchesTiered, $filterDate, $filterStatus, $searchQuery, $studentMap, $classMap): bool {
    if (!$matchesTiered((string)$a['classId'])) return false;
    if ($filterDate !== '' && $a['date'] !== $filterDate) return false;
    if ($filterStatus !== 'ALL' && $a['status'] !== $filterStatus) return false;
    if ($searchQuery !== '') {
        $q = mb_strtolower($searchQuery);
        $stu = $studentMap[$a['studentId']] ?? [];
        $cls = $classMap[$a['classId']] ?? [];
        $name = mb_strtolower((string)($stu['name'] ?? ''));
        $nis = mb_strtolower((string)($stu['nis'] ?? ''));
        $clsName = mb_strtolower((string)($cls['name'] ?? ''));
        $note = mb_strtolower((string)($a['note'] ?? ''));
        if (!str_contains($name, $q) && !str_contains($nis, $q) && !str_contains($clsName, $q) && !str_contains($note, $q)) {
            return false;
        }
    }
    return true;
}));

$filteredFull = array_values(array_filter($fullAttendance, static function (array $f) use ($matchesTiered, $filterDate, $absSection, $searchQuery, $classMap): bool {
    if (!$matchesTiered((string)$f['classId'])) return false;
    if ($filterDate !== '' && $f['date'] !== $filterDate) return false;
    if ($absSection === 'masuk-semua' && $searchQuery !== '') {
        $q = mb_strtolower($searchQuery);
        $cls = $classMap[$f['classId']] ?? [];
        $clsName = mb_strtolower((string)($cls['name'] ?? ''));
        $lvl = mb_strtolower((string)($cls['gradeLevel'] ?? ''));
        $rec = mb_strtolower((string)($f['recordedBy'] ?? ''));
        $note = mb_strtolower((string)($f['note'] ?? ''));
        if (!str_contains($clsName, $q) && !str_contains($lvl, $q) && !str_contains($rec, $q) && !str_contains($note, $q)) {
            return false;
        }
    }
    return true;
}));

$indoDaysFull = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$formatFullIndoDatePhp = static function (string $isoDate) use ($indoDaysFull, $indoMonths): string {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $isoDate);
    if (!$dt) return $isoDate;
    $w = (int)$dt->format('w');
    $d = (int)$dt->format('j');
    $m = $dt->format('m');
    $y = $dt->format('Y');
    return ($indoDaysFull[$w] ?? '') . ', ' . $d . ' ' . ($indoMonths[$m] ?? $m) . ' ' . $y;
};

if ($absSection === 'status-hari-ini') {
    $summaryAbsences = array_values(array_filter($absences, static fn (array $a): bool =>
        $matchesTiered((string)$a['classId']) && (string)($a['date'] ?? '') === $statusDate
    ));
    $summaryFull = array_values(array_filter($fullAttendance, static fn (array $f): bool =>
        $matchesTiered((string)$f['classId']) && (string)($f['date'] ?? '') === $statusDate
    ));
} elseif ($absSection === 'rekap-bulanan' || $absSection === 'kalender') {
    $summaryAbsences = array_values(array_filter($absences, static fn (array $a): bool =>
        $matchesTiered((string)$a['classId']) && str_starts_with((string)$a['date'], $selectedMonth)
    ));
    $summaryFull = array_values(array_filter($fullAttendance, static fn (array $f): bool =>
        $matchesTiered((string)$f['classId']) && str_starts_with((string)$f['date'], $selectedMonth)
    ));
} elseif ($absSection === 'rekap-tahunan') {
    $summaryAbsences = array_values(array_filter($absences, static function (array $a) use ($matchesTiered, $semesterFilter, $rangeSem1, $rangeSem2): bool {
        if (!$matchesTiered((string)$a['classId'])) return false;
        $d = (string)$a['date'];
        $in1 = $d >= $rangeSem1['start'] && $d <= $rangeSem1['end'];
        $in2 = $d >= $rangeSem2['start'] && $d <= $rangeSem2['end'];
        if ($semesterFilter === 'sem1') return $in1;
        if ($semesterFilter === 'sem2') return $in2;
        return $in1 || $in2;
    }));
    $summaryFull = array_values(array_filter($fullAttendance, static function (array $f) use ($matchesTiered, $semesterFilter, $rangeSem1, $rangeSem2): bool {
        if (!$matchesTiered((string)$f['classId'])) return false;
        $d = (string)$f['date'];
        $in1 = $d >= $rangeSem1['start'] && $d <= $rangeSem1['end'];
        $in2 = $d >= $rangeSem2['start'] && $d <= $rangeSem2['end'];
        if ($semesterFilter === 'sem1') return $in1;
        if ($semesterFilter === 'sem2') return $in2;
        return $in1 || $in2;
    }));
} else {
    $summaryAbsences = $filteredAbsences;
    $summaryFull = $filteredFull;
}

$totalSakit = count(array_filter($summaryAbsences, static fn (array $a): bool => $a['status'] === 'Sakit'));
$totalIzin = count(array_filter($summaryAbsences, static fn (array $a): bool => $a['status'] === 'Izin'));
$totalAlpha = count(array_filter($summaryAbsences, static fn (array $a): bool => $a['status'] === 'Alpha'));

$sectionMetaMap = [
    'ketidakhadiran' => [
        'Absensi — Sakit / Izin / Alpha',
        'Pencatatan khusus siswa yang tidak hadir beserta riwayat keterangan harian per kelas.',
    ],
    'masuk-semua' => [
        'Absensi — Kelas Masuk Semua',
        'Arsip tersendiri untuk menandai dan mencatat kelas dengan kehadiran penuh 100% setiap hari.',
    ],
    'status-hari-ini' => [
        'Absensi — Status Kelas Hari Ini',
        'Pantau ringkasan kehadiran harian seluruh kelas secara langsung berdasarkan tingkat dan kelas.',
    ],
    'kalender' => [
        'Absensi — Tampilan Kalender',
        'Visualisasi kalender bulanan untuk memantau distribusi Sakit, Izin, Alpha, dan Kelas Masuk Semua per tanggal.',
    ],
    'rekap' => [
        'Absensi — Rekap Per Siswa',
        'Akumulasi total ketidakhadiran Sakit, Izin, dan Alpha per siswa sepanjang tahun berjalan.',
    ],
    'rekap-bulanan' => [
        'Absensi — Rekap Bulanan',
        'Ringkasan ketidakhadiran siswa dan hari kelas masuk penuh pada bulan terpilih beserta ekspor CSV.',
    ],
    'rekap-tahunan' => [
        'Absensi — Rekap Tahunan',
        'Akumulasi ketidakhadiran Semester 1 (Juli–Desember) dan Semester 2 (Januari–Juni) dalam satu tahun ajaran.',
    ],
    'mbolos-input' => [
        'Absensi — Input Siswa Mbolos',
        'Pencatatan khusus siswa yang meninggalkan jam pelajaran / tidak berada di kelas saat KBM berlangsung.',
    ],
    'mbolos-harian' => [
        'Absensi — Rekap Mbolos Harian',
        'Pantau daftar kejadian siswa mbolos dan ringkasan per kelas berdasarkan tanggal pantauan.',
    ],
    'mbolos-bulanan' => [
        'Absensi — Rekap Mbolos Bulanan',
        'Akumulasi kejadian siswa mbolos per siswa dalam satu bulan beserta rincian tanggal dan jam pelajaran.',
    ],
    'mbolos-tahunan' => [
        'Absensi — Rekap Mbolos Tahunan',
        'Akumulasi siswa mbolos Semester 1 (Juli–Desember) dan Semester 2 (Januari–Juni) dalam satu tahun ajaran.',
    ],
];
$subMeta = $sectionMetaMap[$absSection] ?? ['Absensi', ''];
$isMbolosSection = str_starts_with($absSection, 'mbolos-');
$mbolosHourPresets = ['Jam ke 1-2', 'Jam ke 3-4', 'Jam ke 5-6', 'Jam ke 7-8', 'Setelah Istirahat', 'Full Jam Pelajaran'];
$usesTieredFilter = in_array($absSection, ['masuk-semua', 'status-hari-ini', 'kalender', 'rekap', 'rekap-bulanan', 'rekap-tahunan', 'mbolos-harian', 'mbolos-bulanan', 'mbolos-tahunan'], true);
$defaultEntryDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate) ? $filterDate : $today;
?>
<div class="space-y-6">
  <!-- Header Top -->
  <div class="bg-gradient-to-r from-amber-50/90 via-white to-sky-50/80 border border-amber-200/70 rounded-2xl p-5 sm:px-6 shadow-xs flex flex-col gap-4">
    <div class="<?= !in_array($absSection, ['ketidakhadiran', 'mbolos-input'], true) ? 'border-b border-amber-200/60 pb-4' : '' ?>">
      <h2 class="text-xl font-bold text-slate-900"><?= e($subMeta[0]) ?></h2>
      <p class="text-sm text-slate-600 mt-1"><?= e($subMeta[1]) ?></p>
    </div>

    <?php if (!in_array($absSection, ['ketidakhadiran', 'mbolos-input'], true)): ?>
      <form id="abs-top-filter-form" method="get" class="flex flex-wrap items-end justify-between gap-3">
        <input type="hidden" name="menu" value="absensi-<?= e($absSection) ?>">
        <?php if ($isLockClass): ?>
          <input type="hidden" name="grade" value="<?= e($filterGrade) ?>">
          <input type="hidden" name="classId" value="<?= e($filterClassId) ?>">
        <?php endif; ?>
        <div class="flex flex-wrap items-end gap-2.5">
          <?php if ($usesTieredFilter): ?>
            <div class="flex flex-col gap-1">
              <div class="flex items-center justify-between gap-2">
                <label for="rekap-grade-level" class="text-[11px] font-semibold text-slate-600">1. Pilih Kelas Tingkat</label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="rekap-grade-level" name="grade" onchange="this.form.classId.value='ALL'; this.form.submit()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500 min-w-[155px]">
                <?php foreach ($gradeLevels as $gl): ?>
                  <option value="<?= e($gl) ?>" <?= $filterGrade === $gl ? 'selected' : '' ?>><?= e($gl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <div class="flex items-center justify-between gap-2">
                <label for="rekap-class-choice" class="text-[11px] font-semibold text-slate-600">2. Pilih Kelas</label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="rekap-class-choice" name="classId" onchange="this.form.submit()" <?= ($isLockClass || count($classesByGrade) === 0) ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500 min-w-[175px]">
                <?php if (!$isLockClass): ?>
                  <option value="ALL"><?= $filterGrade === 'ALL' ? 'Semua Kelas' : e('Semua Kelas (' . $filterGrade . ')') ?></option>
                <?php endif; ?>
                <?php foreach ($classesByGrade as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= $filterClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php else: ?>
            <?php if (!$isLockClass): ?>
              <input type="hidden" name="grade" value="ALL">
            <?php endif; ?>
            <div class="inline-flex items-center gap-1.5">
              <select name="classId" onchange="this.form.submit()" aria-label="Filter Kelas" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php if ($isLockClass): ?>
                  <option value="<?= e($filterClassId) ?>" selected><?= e($classMap[$filterClassId]['name'] ?? 'Kelas') ?></option>
                <?php else: ?>
                  <option value="ALL">Semua Kelas</option>
                  <?php foreach ($classes as $c): ?>
                    <option value="<?= e($c['id']) ?>" <?= $filterClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($absSection === 'status-hari-ini' || $absSection === 'mbolos-harian'): ?>
            <div class="flex flex-col gap-1">
              <label for="status-kelas-date-filter" class="text-[11px] font-semibold text-slate-600">Tanggal Pantauan</label>
              <div class="flex items-center gap-2">
                <input id="status-kelas-date-filter" type="date" name="statusDate" value="<?= e($statusDate) ?>" onchange="this.form.submit()" class="px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php if ($statusDate !== $today): ?>
                  <a href="index.php?menu=absensi-<?= e($absSection) ?>&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>" class="px-2.5 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg whitespace-nowrap">Hari Ini</a>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($absSection === 'masuk-semua'): ?>
            <div class="flex flex-col gap-1">
              <label for="masuk-semua-date-filter" class="text-[11px] font-semibold text-slate-600">Filter Tanggal</label>
              <div class="flex items-center gap-2">
                <input id="masuk-semua-date-filter" type="date" name="date" value="<?= e($filterDate) ?>" onchange="this.form.submit()" class="px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php if ($filterDate !== ''): ?>
                  <a href="index.php?menu=absensi-masuk-semua&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>" class="text-xs font-semibold text-amber-700 hover:text-amber-800 hover:underline whitespace-nowrap">Reset Tanggal</a>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>

          <?php if (in_array($absSection, ['rekap-bulanan', 'kalender', 'mbolos-bulanan'], true)): ?>
            <div class="flex flex-col gap-1">
              <span class="text-[11px] font-semibold text-slate-600">Pilih Bulan</span>
              <div class="flex flex-wrap items-center gap-1.5">
                <?php if ($absSection === 'kalender' || $absSection === 'mbolos-bulanan'): ?>
                  <a href="index.php?menu=absensi-<?= e($absSection) ?>&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($shiftMonth($selectedMonth, -1)) ?>" aria-label="Bulan Sebelumnya" class="p-1.5 border border-slate-300 rounded-lg bg-white hover:bg-slate-50 text-slate-700">
                    <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                  </a>
                <?php endif; ?>
                <input type="month" name="month" value="<?= e($selectedMonth) ?>" onchange="this.form.submit()" aria-label="Pilih Bulan" class="px-3 py-1.5 text-xs font-mono border border-sky-200 rounded-lg bg-sky-50/40 text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500">
                <?php if ($absSection === 'kalender' || $absSection === 'mbolos-bulanan'): ?>
                  <a href="index.php?menu=absensi-<?= e($absSection) ?>&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($shiftMonth($selectedMonth, 1)) ?>" aria-label="Bulan Berikutnya" class="p-1.5 border border-slate-300 rounded-lg bg-white hover:bg-slate-50 text-slate-700">
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                  </a>
                  <a href="index.php?menu=absensi-<?= e($absSection) ?>&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($defaultMonth) ?>" class="px-2.5 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg whitespace-nowrap">
                    Bulan Ini
                  </a>
                <?php endif; ?>
                <span class="text-xs font-semibold text-sky-800 whitespace-nowrap ml-1"><?= e($formatMonthLabel($selectedMonth)) ?></span>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($absSection === 'rekap-tahunan' || $absSection === 'mbolos-tahunan'): ?>
            <div class="flex flex-col gap-1">
              <label for="rekap-academic-year" class="text-[11px] font-semibold text-slate-600">Tahun Ajaran</label>
              <select id="rekap-academic-year" name="ay" onchange="this.form.submit()" class="px-3 py-1.5 text-xs font-semibold border border-violet-200 rounded-lg bg-violet-50/40 text-violet-900 focus:outline-none focus:ring-2 focus:ring-violet-500">
                <?php foreach ($academicYearOptions as $ayOpt): ?>
                  <option value="<?= e($ayOpt) ?>" <?= $selectedAy === $ayOpt ? 'selected' : '' ?>>Tahun Ajaran <?= e($ayOpt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="flex flex-col gap-1">
              <label for="rekap-semester-filter" class="text-[11px] font-semibold text-slate-600">Semester</label>
              <select id="rekap-semester-filter" name="sem" onchange="this.form.submit()" class="px-3 py-1.5 text-xs font-medium border border-violet-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
                <option value="all" <?= $semesterFilter === 'all' ? 'selected' : '' ?>>Semua (Semester 1 &amp; 2)</option>
                <option value="sem1" <?= $semesterFilter === 'sem1' ? 'selected' : '' ?>>Semester 1 (Juli – Desember)</option>
                <option value="sem2" <?= $semesterFilter === 'sem2' ? 'selected' : '' ?>>Semester 2 (Januari – Juni)</option>
              </select>
            </div>
          <?php endif; ?>

          <?php if (in_array($absSection, ['rekap', 'rekap-bulanan', 'rekap-tahunan', 'mbolos-harian', 'mbolos-bulanan', 'mbolos-tahunan'], true)): ?>
            <div class="flex flex-col gap-1 w-full sm:w-60">
              <label for="rekap-search-input" class="text-[11px] font-semibold text-slate-600">Cari Siswa</label>
              <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 text-amber-500 absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input id="rekap-search-input" type="text" name="q" value="<?= e($searchQuery) ?>" oninput="filterRecapRowsLive()" placeholder="<?= $absSection === 'mbolos-harian' ? 'Cari nama, NIS, mapel...' : 'Cari nama atau NIS...' ?>" class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
              </div>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($absSection !== 'masuk-semua'): ?>
          <div class="text-xs text-slate-500">
            <?php if ($absSection === 'rekap-tahunan' || $absSection === 'mbolos-tahunan'): ?>
              Semester 1 (Juli–Desember) • Semester 2 (Januari–Juni)
            <?php elseif ($absSection === 'status-hari-ini'): ?>
              Status kehadiran tanggal <?= e($formatFullIndoDatePhp($statusDate)) ?>
            <?php elseif ($absSection === 'mbolos-harian'): ?>
              Rekap kejadian siswa mbolos tanggal <?= e($formatFullIndoDatePhp($statusDate)) ?>
            <?php elseif ($absSection === 'mbolos-bulanan'): ?>
              Akumulasi catatan siswa meninggalkan jam pelajaran pada bulan <?= e($formatMonthLabel($selectedMonth)) ?>
            <?php elseif ($absSection === 'kalender'): ?>
              Klik tanggal di kalender untuk melihat detail kehadiran hari tersebut.
            <?php else: ?>
              Siswa di luar daftar Sakit, Izin, atau Alpha otomatis terhitung hadir.
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </div>

  <?php if (!in_array($absSection, ['ketidakhadiran', 'mbolos-input', 'mbolos-harian', 'mbolos-bulanan', 'mbolos-tahunan'], true)): ?>
    <!-- 4-Column Summary Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500"></div>
        <div class="px-5 py-4">
          <div class="text-xs font-semibold text-sky-700">Total Sakit</div>
          <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $totalSakit ?></div>
        </div>
      </div>
      <div class="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500"></div>
        <div class="px-5 py-4">
          <div class="text-xs font-semibold text-amber-700">Total Izin</div>
          <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $totalIzin ?></div>
        </div>
      </div>
      <div class="bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500"></div>
        <div class="px-5 py-4">
          <div class="text-xs font-semibold text-rose-700">Total Alpha</div>
          <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $totalAlpha ?></div>
        </div>
      </div>
      <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
        <div class="px-5 py-4">
          <div class="text-xs font-semibold text-emerald-700">Kelas Masuk Semua</div>
          <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($summaryFull) ?></div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($absSection === 'ketidakhadiran'): ?>
    <!-- TAB 1: SAKIT / IZIN / ALPHA -->
    <div class="space-y-6">
      <form id="abs-form" class="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500"></div>
        <div class="p-6 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
              <div class="w-8 h-8 rounded-lg bg-amber-100/80 text-amber-700 flex items-center justify-center shrink-0">
                <i data-lucide="user-x" class="w-4 h-4"></i>
              </div>
              <h3 class="text-base font-semibold text-slate-900">Catat Sakit, Izin, atau Alpha</h3>
            </div>
            <span class="text-xs text-slate-500">Khusus pencatatan siswa yang tidak hadir</span>
          </div>

          <div id="abs-msg" class="hidden text-xs rounded-lg p-3"></div>
          <div id="abs-overwrite-banner" class="hidden text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
            <div id="abs-overwrite-text"></div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" id="abs-load-existing-btn" onclick="loadExistingAbsenceIntoForm()" class="hidden px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer">
                Muat Data Lama
              </button>
              <button type="button" id="abs-cancel-edit-btn" onclick="cancelEditAbsence()" class="hidden px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer">
                Batal Edit
              </button>
            </div>
          </div>

          <input type="hidden" id="abs-replace-id" value="">
          <input type="hidden" id="abs-status" value="Sakit">

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-2">
              <label for="abs-date" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal</label>
              <input id="abs-date" type="date" required value="<?= e($defaultEntryDate) ?>" onchange="checkAbsDuplicateState()" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>
            <div class="lg:col-span-2">
              <label for="abs-grade" class="block text-xs font-semibold text-slate-700 mb-1.5">Kelas Tingkat</label>
              <select id="abs-grade" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php foreach ($gradeLevels as $gl): ?>
                  <option value="<?= e($gl) ?>" <?= ($filterGrade === $gl) ? 'selected' : '' ?>><?= e($gl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="lg:col-span-2">
              <label for="abs-class" class="block text-xs font-semibold text-slate-700 mb-1.5">Kelas</label>
              <select id="abs-class" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500"></select>
            </div>
            <div class="lg:col-span-3">
              <label for="abs-student" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Siswa</label>
              <select id="abs-student" onchange="checkAbsDuplicateState()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500"></select>
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
              <label class="block text-xs font-semibold text-slate-700 mb-1.5">Status Ketidakhadiran</label>
              <div class="grid grid-cols-3 gap-1.5">
                <button type="button" data-abs-status="Sakit" onclick="setAbsStatusBtn('Sakit')" class="abs-status-btn py-2 px-2 text-xs font-semibold rounded-lg border transition-all cursor-pointer bg-sky-50 border-sky-500 text-sky-800 shadow-xs">Sakit</button>
                <button type="button" data-abs-status="Izin" onclick="setAbsStatusBtn('Izin')" class="abs-status-btn py-2 px-2 text-xs font-semibold rounded-lg border transition-all cursor-pointer bg-white border-slate-200 text-slate-600 hover:bg-slate-50">Izin</button>
                <button type="button" data-abs-status="Alpha" onclick="setAbsStatusBtn('Alpha')" class="abs-status-btn py-2 px-2 text-xs font-semibold rounded-lg border transition-all cursor-pointer bg-white border-slate-200 text-slate-600 hover:bg-slate-50">Alpha</button>
              </div>
            </div>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
            <div class="lg:col-span-9">
              <label for="abs-note" class="block text-xs font-semibold text-slate-700 mb-1.5">Keterangan / Catatan</label>
              <input id="abs-note" type="text" placeholder="Misal: Surat dokter, izin acara keluarga, atau belum ada keterangan..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>
            <div class="lg:col-span-3">
              <button id="abs-submit-btn" type="submit" class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span id="abs-submit-label">Simpan Ketidakhadiran</span>
              </button>
            </div>
          </div>
        </div>
      </form>

      <?php if ($isAdmin): ?>
        <div id="confirm-delete-all-abs-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div class="text-xs text-rose-900">
            <span class="font-bold">Konfirmasi Hapus Semua Absensi: </span>
            Seluruh <?= count($absences) ?> catatan ketidakhadiran (Sakit, Izin, Alpha) akan dipindahkan ke Arsip Data Terhapus dan dapat dipulihkan oleh Admin.
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="toggleDeleteAllAbsBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
            <button type="button" id="btn-confirm-delete-all-abs" onclick="executeDeleteAllAbsences()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
            </button>
          </div>
        </div>
      <?php endif; ?>

      <!-- Daftar Siswa Tidak Hadir -->
      <div class="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="px-6 py-4 bg-gradient-to-r from-amber-50/70 via-white to-rose-50/50 border-b border-amber-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Daftar Siswa Tidak Hadir (Sakit, Izin, Alpha)</h3>
            <p class="text-xs text-slate-500 mt-0.5">Menampilkan <?= count($filteredAbsences) ?> catatan ketidakhadiran</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($isAdmin): ?>
              <button type="button" onclick="toggleDeleteAllAbsBanner(true)" <?= count($absences) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Semua
              </button>
            <?php endif; ?>
            <a href="index.php?menu=absensi-masuk-semua" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:underline whitespace-nowrap shrink-0">
              Buka Arsip Kelas Masuk Semua →
            </a>
          </div>
        </div>

        <!-- Filter Tingkat, Kelas, Status & Tanggal -->
        <form method="GET" action="index.php" class="p-4 sm:px-6 bg-slate-50/80 border-b border-amber-100/80">
          <input type="hidden" name="menu" value="absensi-ketidakhadiran">
          <?php if ($isLockClass): ?>
            <input type="hidden" name="grade" value="<?= e($filterGrade) ?>">
            <input type="hidden" name="classId" value="<?= e($filterClassId) ?>">
          <?php endif; ?>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <!-- 1. Pilih Kelas Tingkat -->
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-grade-level" class="block text-xs font-semibold text-slate-700">
                  1. Pilih Kelas Tingkat
                </label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-grade-level" name="grade" onchange="this.form.classId.value='ALL'; this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php foreach ($gradeLevels as $lvl): ?>
                  <option value="<?= e($lvl) ?>" <?= $filterGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- 2. Pilih Kelas -->
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-class-id" class="block text-xs font-semibold text-slate-700">
                  2. Pilih Kelas
                </label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-class-id" name="classId" onchange="this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500">
                <?php if (!$isLockClass): ?>
                  <option value="ALL" <?= $filterClassId === 'ALL' ? 'selected' : '' ?>>
                    <?= $filterGrade === 'ALL' ? 'Semua Kelas' : 'Semua Kelas (' . e($filterGrade) . ')' ?>
                  </option>
                <?php endif; ?>
                <?php foreach ($classesByGrade as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= $filterClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- 3. Filter Status -->
            <div class="lg:col-span-2">
              <label for="list-status" class="block text-xs font-semibold text-slate-700 mb-1">
                Status
              </label>
              <select id="list-status" name="status" onchange="this.form.submit();" class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500">
                <option value="ALL" <?= $filterStatus === 'ALL' ? 'selected' : '' ?>>Semua Status</option>
                <option value="Sakit" <?= $filterStatus === 'Sakit' ? 'selected' : '' ?>>Sakit</option>
                <option value="Izin" <?= $filterStatus === 'Izin' ? 'selected' : '' ?>>Izin</option>
                <option value="Alpha" <?= $filterStatus === 'Alpha' ? 'selected' : '' ?>>Alpha</option>
              </select>
            </div>

            <!-- 4. Filter Tanggal -->
            <div class="lg:col-span-2">
              <label for="list-date" class="block text-xs font-semibold text-slate-700 mb-1">
                Tanggal
              </label>
              <input id="list-date" type="date" name="date" value="<?= e($filterDate) ?>" onchange="this.form.submit();" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500" />
            </div>

            <!-- 5. Cari Siswa / Reset -->
            <div class="lg:col-span-2 flex items-center gap-1.5">
              <div class="relative flex-1">
                <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari nama/NIS..." class="w-full pl-3 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500" />
              </div>
              <button type="submit" class="px-2.5 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg cursor-pointer">
                Cari
              </button>
              <?php
                $showListReset = $isLockClass
                    ? ($filterStatus !== 'ALL' || $filterDate !== '' || $searchQuery !== '')
                    : ($filterGrade !== $defaultGrade || $filterClassId !== 'ALL' || $filterStatus !== 'ALL' || $filterDate !== '' || $searchQuery !== '');
                $listResetHref = $isLockClass
                    ? ('index.php?menu=absensi-ketidakhadiran&grade=' . urlencode($filterGrade) . '&classId=' . urlencode($filterClassId))
                    : 'index.php?menu=absensi-ketidakhadiran';
              ?>
              <?php if ($showListReset): ?>
                <a href="<?= e($listResetHref) ?>" title="Reset filter" class="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors">
                  &times;
                </a>
              <?php endif; ?>
            </div>
          </div>
        </form>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-amber-100 bg-gradient-to-r from-amber-50/80 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6">Tanggal</th>
                <th class="py-3 px-4">Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4">Status</th>
                <th class="py-3 px-4">Keterangan</th>
                <?php if ($canManage): ?><th class="py-3 px-6 text-right">Aksi</th><?php endif; ?>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($filteredAbsences as $a):
                $clsObj = $classMap[$a['classId']] ?? null;
                $stuObj = $studentMap[$a['studentId']] ?? null;
                $stCls = $a['status'] === 'Sakit' ? 'text-sky-700' : ($a['status'] === 'Izin' ? 'text-amber-700' : 'text-rose-700');
              ?>
                <tr class="hover:bg-amber-50/40 transition-colors">
                  <td class="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($a['date']) ?></td>
                  <td class="py-3.5 px-4">
                    <div class="font-semibold text-slate-900"><?= e($stuObj['name'] ?? 'Siswa Dihapus') ?></div>
                    <div class="text-xs font-mono text-slate-500"><?= e($stuObj['nis'] ?? '—') ?></div>
                  </td>
                  <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap"><?= e($clsObj['name'] ?? '—') ?></td>
                  <td class="py-3.5 px-4 whitespace-nowrap"><span class="text-xs font-semibold <?= $stCls ?>"><?= e($a['status']) ?></span></td>
                  <td class="py-3.5 px-4 text-xs text-slate-600"><?= e($a['note'] ?: '—') ?></td>
                  <?php if ($canManage): ?>
                    <td class="py-3.5 px-6 text-right">
                      <div class="inline-flex items-center justify-end gap-1">
                        <button type="button" onclick='editAbsenceRecord(<?= json_encode($a, JSON_UNESCAPED_UNICODE) ?>)' title="Edit / Kirim Ulang untuk Menimpa" class="p-1.5 text-amber-700 hover:bg-amber-50 rounded-lg transition-colors cursor-pointer">
                          <i data-lucide="edit-3" class="w-4 h-4"></i>
                        </button>
                        <?php if ($isAdmin): ?>
                          <button type="button" onclick="confirmDeleteAbsence(<?= e(json_encode($a['id'])) ?>, <?= e(json_encode($stuObj['name'] ?? 'Siswa')) ?>, <?= e(json_encode($a['status'])) ?>, <?= e(json_encode($a['date'])) ?>)" title="Hapus catatan" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (count($filteredAbsences) === 0): ?>
                <tr><td colspan="<?= $canManage ? 6 : 5 ?>" class="py-12 text-center text-sm text-slate-500">Belum ada catatan Sakit, Izin, atau Alpha untuk filter ini.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'masuk-semua'): ?>
    <!-- TAB 2: KELAS MASUK SEMUA -->
    <div class="space-y-6">
      <!-- Cek Cepat Kehadiran Penuh Hari Ini -->
      <div class="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
        <div class="p-5 space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <h3 class="text-sm font-bold text-slate-900">Cek Cepat Kehadiran Penuh Hari Ini (<?= e($today) ?>)</h3>
              <p class="text-xs text-slate-500 mt-0.5">Pilih tingkat kelas terlebih dahulu lalu tentukan kelas pilihan agar tampilan tetap rapi.</p>
            </div>
            <span id="quick-full-counter" class="text-xs font-mono tabular-nums font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-2.5 py-1 rounded-lg self-start sm:self-auto whitespace-nowrap">0 / 0 kelas 100%</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-emerald-50/45 border border-emerald-100 rounded-xl p-3.5">
            <div>
              <label for="quick-grade-level" class="block text-xs font-semibold text-slate-700 mb-1.5">1. Pilih Tingkat Kelas</label>
              <select id="quick-grade-level" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600">
                <?php foreach ($gradeLevels as $gl): ?>
                  <option value="<?= e($gl) ?>"><?= e($gl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label for="quick-class-choice" class="block text-xs font-semibold text-slate-700 mb-1.5">2. Pilih Kelas</label>
              <select id="quick-class-choice" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"></select>
            </div>
          </div>

          <div id="quick-full-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3"></div>
        </div>
      </div>

      <!-- Form Catat Kelas Masuk Semua -->
      <form id="full-form" class="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-emerald-500 via-teal-500 to-sky-500"></div>
        <div class="p-6 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div class="flex items-center gap-2.5">
              <div class="w-8 h-8 rounded-lg bg-emerald-100/80 text-emerald-700 flex items-center justify-center shrink-0">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i>
              </div>
              <h3 class="text-base font-semibold text-slate-900">Catat Kelas Masuk Semua</h3>
            </div>
            <span class="text-xs text-slate-500">Arsip khusus hari dengan kehadiran kelas 100% (nihil Sakit/Izin/Alpha)</span>
          </div>

          <div id="full-msg" class="hidden text-xs rounded-lg p-3"></div>
          <div id="full-overwrite-banner" class="hidden text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
            <div id="full-overwrite-text"></div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" id="full-load-existing-btn" onclick="loadExistingFullIntoForm()" class="hidden px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer">
                Muat Data Lama
              </button>
              <button type="button" id="full-cancel-edit-btn" onclick="cancelEditFull()" class="hidden px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer">
                Batal Edit
              </button>
            </div>
          </div>

          <input type="hidden" id="full-replace-id" value="">

          <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-3">
              <label for="full-date" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal</label>
              <input id="full-date" type="date" required value="<?= e($defaultEntryDate) ?>" onchange="checkFullDuplicateState()" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600">
            </div>
            <div class="md:col-span-3">
              <label for="full-grade-level" class="block text-xs font-semibold text-slate-700 mb-1.5">1. Pilih Kelas Tingkat</label>
              <select id="full-grade-level" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600">
                <option value="">-- Pilih Kelas Tingkat --</option>
                <?php foreach ($gradeLevels as $gl): ?>
                  <option value="<?= e($gl) ?>" <?= ($gradeParamProvided && $filterGrade === $gl) ? 'selected' : '' ?>><?= e($gl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="md:col-span-3">
              <label for="full-class-select" class="block text-xs font-semibold text-slate-700 mb-1.5">2. Pilih Kelas</label>
              <select id="full-class-select" onchange="checkFullDuplicateState()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-50 disabled:text-slate-400 disabled:opacity-75 focus:outline-none focus:ring-2 focus:ring-emerald-600"></select>
            </div>
            <div class="md:col-span-3">
              <button id="full-submit-btn" type="submit" disabled class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                <span id="full-submit-label">Simpan Masuk Semua</span>
              </button>
            </div>
          </div>
        </div>
      </form>

      <?php if ($isAdmin): ?>
        <div id="confirm-delete-all-full-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div class="text-xs text-rose-900">
            <span class="font-bold">Konfirmasi Hapus Semua Kelas Masuk Semua: </span>
            Seluruh <?= count($fullAttendance) ?> catatan arsip kelas masuk semua (Nihil Ketidakhadiran) akan dipindahkan ke Arsip Data Terhapus.
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="toggleDeleteAllFullBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
            <button type="button" id="btn-confirm-delete-all-full" onclick="executeDeleteAllFull()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
            </button>
          </div>
        </div>
      <?php endif; ?>

      <!-- Arsip Data Kelas Masuk Semua -->
      <div class="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="px-6 py-4 bg-gradient-to-r from-emerald-50/70 via-white to-teal-50/50 border-b border-emerald-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Arsip Data Kelas Masuk Semua (Nihil Ketidakhadiran)</h3>
            <p class="text-xs text-slate-500 mt-0.5">Menampilkan <?= count($filteredFull) ?> hari kelas masuk penuh 100%</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($isAdmin): ?>
              <button type="button" onclick="toggleDeleteAllFullBanner(true)" <?= count($fullAttendance) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Semua
              </button>
            <?php endif; ?>
            <a href="index.php?menu=absensi-ketidakhadiran" class="text-xs font-semibold text-amber-700 hover:text-amber-800 hover:underline whitespace-nowrap shrink-0">
              Catat Sakit / Izin / Alpha →
            </a>
          </div>
        </div>

        <!-- Filter Tingkat, Kelas, Tanggal & Pencarian -->
        <form method="GET" action="index.php" class="p-4 sm:px-6 bg-slate-50/80 border-b border-emerald-100/80">
          <input type="hidden" name="menu" value="absensi-masuk-semua">
          <?php if ($isLockClass): ?>
            <input type="hidden" name="grade" value="<?= e($filterGrade) ?>">
            <input type="hidden" name="classId" value="<?= e($filterClassId) ?>">
          <?php endif; ?>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <!-- 1. Pilih Kelas Tingkat -->
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-full-grade-level" class="block text-xs font-semibold text-slate-700">
                  1. Pilih Kelas Tingkat
                </label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-full-grade-level" name="grade" onchange="this.form.classId.value='ALL'; this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600">
                <?php foreach ($gradeLevels as $lvl): ?>
                  <option value="<?= e($lvl) ?>" <?= $filterGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- 2. Pilih Kelas -->
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-full-class-id" class="block text-xs font-semibold text-slate-700">
                  2. Pilih Kelas
                </label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-full-class-id" name="classId" onchange="this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600">
                <?php if (!$isLockClass): ?>
                  <option value="ALL" <?= $filterClassId === 'ALL' ? 'selected' : '' ?>>
                    <?= $filterGrade === 'ALL' ? 'Semua Kelas' : 'Semua Kelas (' . e($filterGrade) . ')' ?>
                  </option>
                <?php endif; ?>
                <?php foreach ($classesByGrade as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= $filterClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- 3. Filter Tanggal -->
            <div class="lg:col-span-3">
              <label for="list-full-date" class="block text-xs font-semibold text-slate-700 mb-1">
                Tanggal
              </label>
              <input id="list-full-date" type="date" name="date" value="<?= e($filterDate) ?>" onchange="this.form.submit();" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600" />
            </div>

            <!-- 4. Cari Kelas / Pencatat & Reset -->
            <div class="lg:col-span-3 flex items-center gap-1.5">
              <div class="relative flex-1">
                <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari kelas / pencatat..." class="w-full pl-3 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600" />
              </div>
              <button type="submit" class="px-2.5 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg cursor-pointer">
                Cari
              </button>
              <?php
                $showFullReset = $isLockClass
                    ? ($filterDate !== '' || $searchQuery !== '')
                    : ($filterGrade !== $defaultGrade || $filterClassId !== 'ALL' || $filterDate !== '' || $searchQuery !== '');
                $fullResetHref = $isLockClass
                    ? ('index.php?menu=absensi-masuk-semua&grade=' . urlencode($filterGrade) . '&classId=' . urlencode($filterClassId))
                    : 'index.php?menu=absensi-masuk-semua';
              ?>
              <?php if ($showFullReset): ?>
                <a href="<?= e($fullResetHref) ?>" title="Reset filter" class="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors">
                  &times;
                </a>
              <?php endif; ?>
            </div>
          </div>
        </form>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-emerald-100 bg-gradient-to-r from-emerald-50/80 via-white to-teal-50/60 text-left text-xs font-semibold text-emerald-950">
                <th class="py-3 px-6">Tanggal</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4 text-right">Total Hadir</th>
                <th class="py-3 px-4">Pencatat</th>
                <?php if ($canManage): ?><th class="py-3 px-6 text-right">Aksi</th><?php endif; ?>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($filteredFull as $item):
                $clsObj = $classMap[$item['classId']] ?? null;
              ?>
                <tr class="hover:bg-emerald-50/35 transition-colors">
                  <td class="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($item['date']) ?></td>
                  <td class="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($clsObj['name'] ?? '—') ?></td>
                  <td class="py-3.5 px-4 text-right font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap"><?= (int)$item['totalStudents'] ?> / <?= (int)$item['totalStudents'] ?> (100%)</td>
                  <td class="py-3.5 px-4 text-xs text-slate-700"><?= e($item['recordedBy']) ?></td>
                  <?php if ($canManage): ?>
                    <td class="py-3.5 px-6 text-right">
                      <div class="inline-flex items-center justify-end gap-1">
                        <button type="button" onclick='editFullRecord(<?= json_encode($item, JSON_UNESCAPED_UNICODE) ?>)' title="Edit / Kirim Ulang untuk Menimpa" class="p-1.5 text-emerald-700 hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer">
                          <i data-lucide="edit-3" class="w-4 h-4"></i>
                        </button>
                        <?php if ($isAdmin): ?>
                          <button type="button" onclick="confirmDeleteFull(<?= e(json_encode($item['id'])) ?>, <?= e(json_encode($clsObj['name'] ?? 'Kelas')) ?>, <?= e(json_encode($item['date'])) ?>)" title="Hapus catatan" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (count($filteredFull) === 0): ?>
                <tr><td colspan="<?= $canManage ? 5 : 4 ?>" class="py-12 text-center text-sm text-slate-500">Belum ada catatan kelas masuk semua untuk filter ini.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'status-hari-ini'):
    $displayStatusClasses = $filterClassId !== 'ALL'
        ? array_values(array_filter($classesByGrade, static fn (array $c): bool => (string)$c['id'] === $filterClassId))
        : $classesByGrade;
    $teacherByClassMap = [];
    foreach ($homeroomTeachers as $ht) {
        if (!empty($ht['classId'])) {
            $teacherByClassMap[(string)$ht['classId']] = (string)($ht['name'] ?? '');
        }
    }
    $activeStudentsAll = array_values(array_filter($students, static fn (array $s): bool => strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0));
    $absByClassToday = [];
    foreach ($absences as $a) {
        if ((string)($a['date'] ?? '') === $statusDate) {
            $absByClassToday[(string)$a['classId']][] = $a;
        }
    }
    $fullByClassToday = [];
    foreach ($fullAttendance as $f) {
        if ((string)($f['date'] ?? '') === $statusDate) {
            $fullByClassToday[(string)$f['classId']] = true;
        }
    }
    $stuCntByClass = [];
    foreach ($activeStudentsAll as $s) {
        $cid = (string)($s['classId'] ?? '');
        $stuCntByClass[$cid] = ($stuCntByClass[$cid] ?? 0) + 1;
    }
  ?>
    <!-- TAB: STATUS KELAS HARI INI -->
    <div class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-500"></div>
      <div class="px-6 py-4 bg-gradient-to-r from-indigo-50/75 via-sky-50/40 to-white border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-start gap-3">
          <span class="p-2 rounded-lg bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
            <i data-lucide="school" class="w-4 h-4"></i>
          </span>
          <div>
            <h3 class="text-base font-semibold text-slate-900">
              Status Kelas <?= $statusDate === $today ? 'Hari Ini' : e('Tanggal ' . $statusDate) ?>
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
              <?= e($formatFullIndoDatePhp($statusDate)) ?> · Menampilkan <?= count($displayStatusClasses) ?> kelas
            </p>
          </div>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-200 bg-slate-50/80 text-left text-xs font-semibold text-slate-600">
              <th class="py-3 px-6">Kelas</th>
              <th class="py-3 px-4">Tingkat</th>
              <th class="py-3 px-4">Wali Kelas</th>
              <th class="py-3 px-4 text-right">Siswa Aktif</th>
              <th class="py-3 px-6">Kehadiran</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($displayStatusClasses as $cls):
              $cid = (string)$cls['id'];
              $stuCnt = $stuCntByClass[$cid] ?? 0;
              $absList = $absByClassToday[$cid] ?? [];
              $sCnt = count(array_filter($absList, static fn (array $a): bool => ($a['status'] ?? '') === 'Sakit'));
              $iCnt = count(array_filter($absList, static fn (array $a): bool => ($a['status'] ?? '') === 'Izin'));
              $aCnt = count(array_filter($absList, static fn (array $a): bool => ($a['status'] ?? '') === 'Alpha'));
              $isFullDay = !empty($fullByClassToday[$cid]);
              $waliName = ($teacherByClassMap[$cid] ?? '') !== '' ? $teacherByClassMap[$cid] : (trim((string)($cls['homeroomTeacher'] ?? '')) ?: '—');
            ?>
              <tr class="hover:bg-indigo-50/30 transition-colors">
                <td class="py-3.5 px-6 font-semibold text-slate-900 whitespace-nowrap"><?= e($cls['name']) ?></td>
                <td class="py-3.5 px-4 text-xs font-medium text-violet-700 whitespace-nowrap"><?= e($cls['gradeLevel']) ?></td>
                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap"><?= e($waliName) ?></td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-slate-700 whitespace-nowrap"><?= $stuCnt ?></td>
                <td class="py-3.5 px-6 whitespace-nowrap">
                  <?php if ($isFullDay): ?>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700">
                      <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                      Masuk Semua (100%)
                    </span>
                  <?php elseif (count($absList) > 0): ?>
                    <span class="text-xs font-medium text-amber-800">
                      <?= count($absList) ?> tidak hadir (S:<?= $sCnt ?> · I:<?= $iCnt ?> · A:<?= $aCnt ?>)
                    </span>
                  <?php else: ?>
                    <span class="text-xs text-slate-500">Belum dicatat hari ini</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($displayStatusClasses) === 0): ?>
              <tr>
                <td colspan="5" class="py-12 text-center text-sm text-slate-500">
                  Belum ada data kelas yang sesuai dengan filter tingkat atau kelas.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php elseif ($absSection === 'kalender'):
    $parts = explode('-', $selectedMonth);
    $yr = max(2000, min(2099, (int)($parts[0] ?? date('Y'))));
    $mo = max(1, min(12, (int)($parts[1] ?? date('n'))));
    $holidayData = ['year' => $yr, 'holidays' => [], 'source' => 'Offline'];
    try {
        $holidayData = fetchIndonesianHolidays($yr, false);
    } catch (Throwable $e) {}
    $activeCalClassName = $filterClassId !== 'ALL'
        ? ('Kelas ' . ($classMap[$filterClassId]['name'] ?? '—'))
        : ($filterGrade !== 'ALL' ? ('Semua Kelas (' . $filterGrade . ')') : 'Semua Kelas');
    $weekdayHeaderStyles = [
        'bg-indigo-100/90 text-indigo-900 border-indigo-200/80',
        'bg-sky-100/90 text-sky-900 border-sky-200/80',
        'bg-teal-100/90 text-teal-900 border-teal-200/80',
        'bg-emerald-100/90 text-emerald-900 border-emerald-200/80',
        'bg-amber-100/90 text-amber-900 border-amber-200/80',
        'bg-violet-100/90 text-violet-900 border-violet-200/80',
        'bg-rose-100 text-rose-800 border-rose-200',
    ];
  ?>
    <!-- TAB: TAMPILAN KALENDER BERWARNA -->
    <div class="space-y-4">
      <!-- RINGKASAN STATISTIK BULANAN BERWARNA -->
      <div id="cal-top-kpi-grid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3"></div>

      <!-- ERROR BANNER TANGGAL MERAH ONLINE -->
      <div id="cal-holiday-error" class="hidden px-4 py-2.5 rounded-xl border border-rose-200 bg-rose-50 text-xs text-rose-800 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 shrink-0"></i>
          <span id="cal-holiday-error-text"></span>
        </div>
        <button type="button" onclick="refreshCalendarHolidays()" class="px-2.5 py-1 rounded-lg bg-white border border-rose-200 text-rose-700 font-semibold hover:bg-rose-100 cursor-pointer shrink-0">Coba Lagi</button>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
        <!-- 1. KARTU KALENDER PRESENSI BULANAN BERWARNA -->
        <div class="xl:col-span-7 bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
          <!-- Header Kalender Gradien Cerah -->
          <div class="bg-gradient-to-r from-indigo-600 via-blue-600 to-teal-500 px-4 py-3.5 text-white flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
              <div class="w-10 h-10 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center shrink-0">
                <i data-lucide="calendar-days" class="w-5 h-5 text-white"></i>
              </div>
              <div class="min-w-0">
                <h3 class="text-base sm:text-lg font-extrabold tracking-tight text-white truncate"><?= e($formatMonthLabel($selectedMonth)) ?></h3>
                <div class="text-[11px] text-sky-100 flex items-center gap-1.5 truncate">
                  <span><?= e($activeCalClassName) ?></span>
                  <span aria-hidden="true">·</span>
                  <span id="cal-header-class-count" class="font-mono tabular-nums">0 kelas aktif</span>
                </div>
              </div>
            </div>

            <!-- Kontrol Navigasi & Mode -->
            <div class="flex flex-wrap items-center gap-1.5">
              <div class="inline-flex items-center rounded-xl bg-white/15 border border-white/20 p-0.5">
                <a href="index.php?menu=absensi-kalender&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($shiftMonth($selectedMonth, -1)) ?>" title="Bulan Sebelumnya" aria-label="Bulan Sebelumnya" class="p-1.5 hover:bg-white/20 text-white rounded-lg transition-colors">
                  <i data-lucide="chevron-left" class="w-4 h-4"></i>
                </a>
                <a href="index.php?menu=absensi-kalender&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($defaultMonth) ?>" onclick="if (ABS_SELECTED_MONTH === <?= e(json_encode($defaultMonth)) ?>) { event.preventDefault(); selectCalendarDate(ABS_TODAY); }" class="px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors whitespace-nowrap <?= $selectedMonth === $defaultMonth ? 'bg-amber-400 text-amber-950 shadow-xs' : 'text-white hover:bg-white/20' ?>">
                  Hari Ini
                </a>
                <a href="index.php?menu=absensi-kalender&grade=<?= urlencode($filterGrade) ?>&classId=<?= urlencode($filterClassId) ?>&month=<?= urlencode($shiftMonth($selectedMonth, 1)) ?>" title="Bulan Berikutnya" aria-label="Bulan Berikutnya" class="p-1.5 hover:bg-white/20 text-white rounded-lg transition-colors">
                  <i data-lucide="chevron-right" class="w-4 h-4"></i>
                </a>
              </div>

              <div class="inline-flex items-center rounded-xl bg-white/15 border border-white/20 p-0.5">
                <button type="button" id="cal-btn-online" onclick="setCalendarMode('online')" title="Mode Online (Tanggal Merah Nasional)" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap bg-emerald-400 text-emerald-950 shadow-xs">
                  <i data-lucide="wifi" class="w-3 h-3"></i>
                  <span>Online</span>
                </button>
                <button type="button" id="cal-btn-offline" onclick="setCalendarMode('offline')" title="Mode Offline" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap text-white/90 hover:bg-white/15">
                  <i data-lucide="wifi-off" class="w-3 h-3"></i>
                  <span>Offline</span>
                </button>
              </div>

              <button type="button" id="cal-refresh-holiday-btn" onclick="refreshCalendarHolidays()" title="Perbarui Tanggal Merah" aria-label="Perbarui Tanggal Merah" class="p-2 text-white bg-white/15 hover:bg-white/25 border border-white/25 rounded-xl transition-colors cursor-pointer disabled:opacity-50">
                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
              </button>
            </div>
          </div>

          <!-- Strip Filter Terisi / Kosong -->
          <div class="px-4 py-2.5 bg-gradient-to-r from-indigo-50/70 via-sky-50/60 to-emerald-50/70 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-[11px]">
            <div class="flex flex-wrap items-center gap-1.5">
              <button type="button" onclick="setCalFillFilter('ALL')" id="cal-filt-all" class="px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap bg-indigo-600 text-white border-indigo-600 shadow-xs">Semua Tanggal</button>
              <button type="button" onclick="setCalFillFilter('FILLED')" id="cal-filt-filled" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100">Sudah Terisi (0)</button>
              <button type="button" onclick="setCalFillFilter('EMPTY')" id="cal-filt-empty" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100">Belum Terisi (0)</button>
            </div>
            <div id="cal-fill-summary-readout" class="text-[11px] font-medium text-slate-600 font-mono tabular-nums"></div>
          </div>

          <!-- GRID KALENDER BERWARNA -->
          <div class="p-3 sm:p-4 bg-gradient-to-b from-white via-slate-50/35 to-indigo-50/20">
            <div class="grid grid-cols-7 gap-1.5 mb-2">
              <?php foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $idxDay => $wLabel): ?>
                <div class="text-center py-1.5 rounded-xl text-xs font-extrabold border shadow-2xs <?= $weekdayHeaderStyles[$idxDay] ?>"><?= $wLabel ?></div>
              <?php endforeach; ?>
            </div>
            <div id="calendar-grid-cells" class="grid grid-cols-7 gap-1.5"></div>
          </div>

          <!-- Footer Legenda Berwarna + Daftar Hari Libur -->
          <div class="px-4 py-3 bg-slate-50/90 border-t border-slate-200/80 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-700 font-medium">
              <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-emerald-500 inline-block"></span>100% Hadir / Lengkap</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-indigo-500 inline-block"></span>Terisi Sebagian</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-sky-500 inline-block"></span>Sakit (S)</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-amber-500 inline-block"></span>Izin (I)</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs bg-rose-500 inline-block"></span>Alpha / Tanggal Merah</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-xs border border-dashed border-slate-400 bg-white inline-block"></span>Belum Terisi</span>
              </div>
              <span class="text-[10px] text-slate-500">Klik tanggal untuk detail</span>
            </div>
            <div id="cal-month-holidays-bar" class="hidden pt-2 border-t border-slate-200/70 flex flex-wrap items-center gap-1.5"></div>
          </div>
        </div>

        <!-- 2. PANEL DETAIL TANGGAL TERPILIH (SAMPING KANAN PADA DESKTOP) -->
        <div class="xl:col-span-5 bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs">
          <!-- Header Tanggal Terpilih dengan Gradien Kontekstual -->
          <div id="cal-detail-header" class="p-4 bg-gradient-to-r from-indigo-600 via-blue-600 to-sky-600 text-white space-y-3">
            <div class="flex items-start justify-between gap-2">
              <div>
                <div class="flex items-center gap-2">
                  <div class="text-[11px] font-semibold text-white/85">Detail Tanggal Terpilih</div>
                  <!-- Live Auto-sync 10s pill -->
                  <button type="button" id="cal-sync-toggle-btn" onclick="toggleCalendarAutoSync()" title="Pembaruan data otomatis aktif setiap 10 detik. Klik untuk menjeda." class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold transition-all cursor-pointer border bg-white/20 hover:bg-white/30 border-white/30 text-white shadow-2xs">
                    <i data-lucide="refresh-cw" class="w-2.5 h-2.5 shrink-0" id="cal-sync-spinner"></i>
                    <span id="cal-sync-countdown">Auto-sync 10d</span>
                    <span id="cal-sync-dot" class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>
                  </button>
                </div>
                <h3 id="cal-detail-title" class="text-base sm:text-lg font-extrabold tracking-tight text-white mt-0.5"></h3>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" id="cal-manual-sync-btn" onclick="triggerManualCalendarSync()" title="Segarkan data sekarang" aria-label="Segarkan data sekarang" class="p-1 hover:bg-white/20 text-white rounded-lg transition-colors cursor-pointer disabled:opacity-50">
                  <i data-lucide="refresh-cw" class="w-3.5 h-3.5" id="cal-manual-spinner"></i>
                </button>
                <span id="cal-detail-iso" class="text-[11px] text-white font-mono tabular-nums bg-white/15 border border-white/25 px-2 py-0.5 rounded-lg shrink-0"></span>
              </div>
            </div>

            <!-- Metadata Hari & Status Sync -->
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-white/95 font-medium">
              <div id="cal-detail-holiday-badge" class="flex flex-wrap items-center gap-2"></div>
              <span id="cal-last-sync-time" class="text-[10px] text-white/80 font-mono tabular-nums shrink-0"></span>
            </div>

            <?php if ($canManage): ?>
              <div class="grid grid-cols-2 gap-2 pt-0.5">
                <a id="cal-link-abs" href="index.php?menu=absensi-ketidakhadiran" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-amber-950 bg-amber-300 hover:bg-amber-200 rounded-xl shadow-xs transition-colors">
                  <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                  <span class="truncate">Catat S / I / A</span>
                </a>
                <a id="cal-link-full" href="index.php?menu=absensi-masuk-semua" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-emerald-950 bg-emerald-300 hover:bg-emerald-200 rounded-xl shadow-xs transition-colors">
                  <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0"></i>
                  <span class="truncate">Masuk Semua</span>
                </a>
              </div>
            <?php endif; ?>
          </div>

          <!-- Ringkasan & Rincian Harian -->
          <div class="p-4 space-y-4">
            <!-- 4 KPI Mini Berwarna -->
            <div id="cal-detail-mini-kpi" class="grid grid-cols-4 gap-2"></div>

            <!-- Status Data Kelas -->
            <div id="cal-class-status-section" class="hidden rounded-xl border border-slate-200/90 bg-slate-50/60 p-3 space-y-2.5"></div>

            <!-- Bagian 1: Kelas Masuk Semua -->
            <div class="space-y-2">
              <div class="flex items-center justify-between">
                <h4 id="cal-detail-full-title" class="text-xs font-bold text-emerald-900 flex items-center gap-1.5">
                  <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600"></i>
                  <span>Kelas Masuk Semua (0)</span>
                </h4>
              </div>
              <div id="cal-detail-full-list"></div>
            </div>

            <!-- Bagian 2: Siswa Tidak Hadir -->
            <div class="space-y-2 pt-2 border-t border-slate-100">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <h4 id="cal-detail-abs-title" class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                  <i data-lucide="user-x" class="w-3.5 h-3.5 text-rose-600"></i>
                  <span>Tidak Hadir (0)</span>
                </h4>
                <div id="cal-detail-abs-filters"></div>
              </div>
              <div id="cal-detail-abs-search-wrap" class="hidden relative">
                <i data-lucide="search" class="w-3 h-3 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input type="text" id="cal-daily-search-input" oninput="setCalDailySearchQuery(this.value)" placeholder="Cari siswa..." class="w-full pl-7 pr-2.5 py-1.5 text-xs border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500">
              </div>
              <div id="cal-detail-abs-list"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'rekap' || $absSection === 'rekap-bulanan'):
    $activeStudents = array_values(array_filter($students, static fn (array $s): bool => $s['status'] === 'Aktif' && $matchesTiered((string)$s['classId'])));
    $scopedAbs = $absSection === 'rekap-bulanan' ? $summaryAbsences : $filteredAbsences;
    $recapRows = [];
    $totSk = 0; $totIz = 0; $totAl = 0; $totAll = 0;
    foreach ($activeStudents as $stu) {
        $clsName = $classMap[$stu['classId']]['name'] ?? '—';
        $sk = 0; $iz = 0; $al = 0;
        foreach ($scopedAbs as $a) {
            if ($a['studentId'] !== $stu['id']) continue;
            if ($a['status'] === 'Sakit') $sk++;
            elseif ($a['status'] === 'Izin') $iz++;
            elseif ($a['status'] === 'Alpha') $al++;
        }
        $tot = $sk + $iz + $al;
        $totSk += $sk; $totIz += $iz; $totAl += $al; $totAll += $tot;
        $recapRows[] = ['student' => $stu, 'className' => $clsName, 'sakit' => $sk, 'izin' => $iz, 'alpha' => $al, 'total' => $tot];
    }
    $isBulanan = ($absSection === 'rekap-bulanan');
  ?>
    <div class="space-y-4">
      <?php if (!$isBulanan && $isAdmin): ?>
        <div id="confirm-delete-all-abs-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div class="text-xs text-rose-900">
            <span class="font-bold">Konfirmasi Hapus Semua Data Absensi: </span>
            Seluruh <?= count($absences) ?> catatan ketidakhadiran siswa (Sakit, Izin, Alpha) akan dihapus sehingga rekapitulasi kembali ke 0. Data tetap tersimpan sementara di Backup, Restore &amp; Arsip Terhapus.
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="toggleDeleteAllAbsBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
            <button type="button" id="btn-confirm-delete-all-abs" onclick="executeDeleteAllAbsences()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
            </button>
          </div>
        </div>
      <?php endif; ?>

      <div class="bg-white border <?= $isBulanan ? 'border-sky-100' : 'border-indigo-100' ?> rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r <?= $isBulanan ? 'from-sky-500 via-cyan-500 to-indigo-500' : 'from-indigo-500 via-blue-500 to-sky-500' ?>"></div>
        <div class="px-6 py-4 bg-gradient-to-r <?= $isBulanan ? 'from-sky-50/70 via-white to-cyan-50/50 border-sky-100' : 'from-indigo-50/70 via-white to-blue-50/50 border-indigo-100' ?> border-b flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">
              <?= $isBulanan ? e('Rekap Absensi Bulanan — ' . $formatMonthLabel($selectedMonth)) : 'Rekapitulasi Sakit, Izin & Alpha Per Siswa' ?>
            </h3>
            <p id="recap-count-subtitle" class="text-xs text-slate-500 mt-0.5">
              <?= $isBulanan ? ('Ringkasan ketidakhadiran (Sakit, Izin, Alpha) untuk ' . count($recapRows) . ' siswa aktif') : ('Akumulasi total ketidakhadiran ' . count($recapRows) . ' siswa aktif') ?>
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($isBulanan): ?>
              <button type="button" onclick="exportMonthlyCsv()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh CSV Bulanan
              </button>
            <?php else: ?>
              <button type="button" onclick="exportRecapExcelXlsx()" <?= count($recapRows) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i> Unduh Excel
              </button>
              <?php if ($isAdmin): ?>
                <button type="button" onclick="toggleDeleteAllAbsBanner(true)" <?= count($absences) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                  <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Semua
                </button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b <?= $isBulanan ? 'border-sky-100 bg-gradient-to-r from-sky-50/80 via-white to-cyan-50/60 text-sky-950' : 'border-indigo-100 bg-gradient-to-r from-indigo-50/80 via-white to-sky-50/60 text-indigo-950' ?> text-left text-xs font-semibold">
                <th class="py-3 px-6 w-14">No</th>
                <th class="py-3 px-4">NIS</th>
                <th class="py-3 px-4">Nama Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4 text-right text-sky-700">Sakit</th>
                <th class="py-3 px-4 text-right text-amber-700">Izin</th>
                <th class="py-3 px-4 text-right text-rose-700">Alpha</th>
                <th class="py-3 px-6 text-right <?= $isBulanan ? 'text-sky-900' : 'text-indigo-900' ?>">Total Tidak Hadir</th>
              </tr>
            </thead>
            <tbody id="recap-table-body" class="divide-y divide-slate-100">
              <?php foreach ($recapRows as $idx => $row): ?>
                <tr class="recap-student-row <?= $isBulanan ? 'hover:bg-sky-50/35' : 'hover:bg-indigo-50/35' ?> transition-colors"
                    data-search="<?= e(strtolower($row['student']['name'] . ' ' . $row['student']['nis'] . ' ' . $row['className'])) ?>"
                    data-nis="<?= e($row['student']['nis']) ?>"
                    data-name="<?= e($row['student']['name']) ?>"
                    data-class="<?= e($row['className']) ?>"
                    data-s="<?= (int)$row['sakit'] ?>"
                    data-i="<?= (int)$row['izin'] ?>"
                    data-a="<?= (int)$row['alpha'] ?>"
                    data-t="<?= (int)$row['total'] ?>">
                  <td class="py-3 px-6 font-mono tabular-nums text-slate-500 recap-no"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-600"><?= e($row['student']['nis']) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900"><?= e($row['student']['name']) ?></td>
                  <td class="py-3 px-4 text-slate-600"><?= e($row['className']) ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-sky-700 font-medium"><?= (int)$row['sakit'] ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-amber-700 font-medium"><?= (int)$row['izin'] ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-rose-700 font-medium"><?= (int)$row['alpha'] ?></td>
                  <td class="py-3 px-6 text-right font-mono tabular-nums font-bold <?= $isBulanan ? 'text-sky-950' : 'text-indigo-900' ?>"><?= (int)$row['total'] ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($recapRows) === 0): ?>
                <tr id="recap-empty-row"><td colspan="8" class="py-12 text-center text-sm text-slate-500">Tidak ada data siswa yang sesuai dengan filter.</td></tr>
              <?php endif; ?>
            </tbody>
            <?php if (count($recapRows) > 0): ?>
              <tfoot>
                <tr class="border-t <?= $isBulanan ? 'border-sky-100 bg-sky-50/60' : 'border-indigo-100 bg-indigo-50/60' ?> font-semibold text-xs text-slate-800">
                  <td colspan="4" class="py-3 px-6 text-right">
                    <?= $isBulanan ? e('Total Bulan ' . $formatMonthLabel($selectedMonth)) : 'Total Keseluruhan' ?>
                  </td>
                  <td id="recap-tot-s" class="py-3 px-4 text-right font-mono tabular-nums text-sky-700"><?= $totSk ?></td>
                  <td id="recap-tot-i" class="py-3 px-4 text-right font-mono tabular-nums text-amber-700"><?= $totIz ?></td>
                  <td id="recap-tot-a" class="py-3 px-4 text-right font-mono tabular-nums text-rose-700"><?= $totAl ?></td>
                  <td id="recap-tot-all" class="py-3 px-6 text-right font-mono tabular-nums <?= $isBulanan ? 'text-sky-950' : 'text-indigo-950' ?>"><?= $totAll ?></td>
                </tr>
              </tfoot>
            <?php endif; ?>
          </table>
        </div>
      </div>

      <?php if ($isBulanan): ?>
        <div class="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="px-6 py-4 bg-gradient-to-r from-emerald-50/70 via-white to-teal-50/50 border-b border-emerald-100 flex items-center justify-between">
            <div>
              <h3 class="text-base font-semibold text-slate-900">Arsip Kelas Masuk Semua — <?= e($formatMonthLabel($selectedMonth)) ?></h3>
              <p class="text-xs text-slate-500 mt-0.5">Catatan hari dengan kehadiran 100% pada bulan terpilih</p>
            </div>
            <span class="text-xs font-mono tabular-nums font-semibold text-emerald-700"><?= count($summaryFull) ?> catatan</span>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-emerald-100 bg-gradient-to-r from-emerald-50/80 via-white to-teal-50/50 text-left text-xs font-semibold text-emerald-950">
                  <th class="py-3 px-6">Tanggal</th>
                  <th class="py-3 px-4">Kelas</th>
                  <th class="py-3 px-4 text-right">Total Hadir</th>
                  <th class="py-3 px-6">Keterangan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <?php foreach ($summaryFull as $mf): ?>
                  <tr class="hover:bg-emerald-50/35 transition-colors">
                    <td class="py-3 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($mf['date']) ?></td>
                    <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($classMap[$mf['classId']]['name'] ?? '—') ?></td>
                    <td class="py-3 px-4 text-right font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap"><?= (int)$mf['totalStudents'] ?> / <?= (int)$mf['totalStudents'] ?> (100%)</td>
                    <td class="py-3 px-6 text-xs text-slate-600"><?= e($mf['note']) ?></td>
                  </tr>
                <?php endforeach; ?>
                <?php if (count($summaryFull) === 0): ?>
                  <tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">Belum ada catatan kelas masuk semua pada <?= e($formatMonthLabel($selectedMonth)) ?>.</td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>
    </div>

  <?php elseif ($absSection === 'rekap-tahunan'):
    // TAB 5: REKAP TAHUNAN
    $activeStudents = array_values(array_filter($students, static fn (array $s): bool => $s['status'] === 'Aktif' && $matchesTiered((string)$s['classId'])));
    $absSem1 = array_values(array_filter($absences, static fn (array $a): bool => $matchesTiered((string)$a['classId']) && $a['date'] >= $rangeSem1['start'] && $a['date'] <= $rangeSem1['end']));
    $absSem2 = array_values(array_filter($absences, static fn (array $a): bool => $matchesTiered((string)$a['classId']) && $a['date'] >= $rangeSem2['start'] && $a['date'] <= $rangeSem2['end']));
    $fullSem1 = array_values(array_filter($fullAttendance, static fn (array $f): bool => $matchesTiered((string)$f['classId']) && $f['date'] >= $rangeSem1['start'] && $f['date'] <= $rangeSem1['end']));
    $fullSem2 = array_values(array_filter($fullAttendance, static fn (array $f): bool => $matchesTiered((string)$f['classId']) && $f['date'] >= $rangeSem2['start'] && $f['date'] <= $rangeSem2['end']));

    $yearlyRows = [];
    $yt = ['s1s' => 0, 's1i' => 0, 's1a' => 0, 's1t' => 0, 's2s' => 0, 's2i' => 0, 's2a' => 0, 's2t' => 0, 'ts' => 0, 'ti' => 0, 'ta' => 0, 'tt' => 0];
    foreach ($activeStudents as $stu) {
        $clsName = $classMap[$stu['classId']]['name'] ?? '—';
        $s1s = 0; $s1i = 0; $s1a = 0;
        foreach ($absSem1 as $a) {
            if ($a['studentId'] !== $stu['id']) continue;
            if ($a['status'] === 'Sakit') $s1s++; elseif ($a['status'] === 'Izin') $s1i++; elseif ($a['status'] === 'Alpha') $s1a++;
        }
        $s1t = $s1s + $s1i + $s1a;
        $s2s = 0; $s2i = 0; $s2a = 0;
        foreach ($absSem2 as $a) {
            if ($a['studentId'] !== $stu['id']) continue;
            if ($a['status'] === 'Sakit') $s2s++; elseif ($a['status'] === 'Izin') $s2i++; elseif ($a['status'] === 'Alpha') $s2a++;
        }
        $s2t = $s2s + $s2i + $s2a;
        $ts = $s1s + $s2s; $ti = $s1i + $s2i; $ta = $s1a + $s2a; $tt = $s1t + $s2t;
        $yt['s1s'] += $s1s; $yt['s1i'] += $s1i; $yt['s1a'] += $s1a; $yt['s1t'] += $s1t;
        $yt['s2s'] += $s2s; $yt['s2i'] += $s2i; $yt['s2a'] += $s2a; $yt['s2t'] += $s2t;
        $yt['ts'] += $ts; $yt['ti'] += $ti; $yt['ta'] += $ta; $yt['tt'] += $tt;
        $yearlyRows[] = ['student' => $stu, 'className' => $clsName, 's1s' => $s1s, 's1i' => $s1i, 's1a' => $s1a, 's1t' => $s1t, 's2s' => $s2s, 's2i' => $s2i, 's2a' => $s2a, 's2t' => $s2t, 'ts' => $ts, 'ti' => $ti, 'ta' => $ta, 'tt' => $tt];
    }

    $sem1S = count(array_filter($absSem1, static fn (array $a): bool => $a['status'] === 'Sakit'));
    $sem1I = count(array_filter($absSem1, static fn (array $a): bool => $a['status'] === 'Izin'));
    $sem1A = count(array_filter($absSem1, static fn (array $a): bool => $a['status'] === 'Alpha'));
    $sem2S = count(array_filter($absSem2, static fn (array $a): bool => $a['status'] === 'Sakit'));
    $sem2I = count(array_filter($absSem2, static fn (array $a): bool => $a['status'] === 'Izin'));
    $sem2A = count(array_filter($absSem2, static fn (array $a): bool => $a['status'] === 'Alpha'));
  ?>
    <div class="space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-gradient-to-br from-blue-50/90 via-white to-indigo-50/60 border border-blue-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-blue-500 to-indigo-500"></div>
          <div class="p-5">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-blue-100">
              <div>
                <h4 class="text-sm font-bold text-slate-900">Semester 1 (Juli – Desember <?= $semStartYear ?>)</h4>
                <p class="text-xs text-slate-500 mt-0.5">Periode <?= e($rangeSem1['start']) ?> s/d <?= e($rangeSem1['end']) ?></p>
              </div>
              <span class="text-xs font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap"><?= count($fullSem1) ?>x Masuk Semua</span>
            </div>
            <div class="grid grid-cols-4 gap-3 pt-3">
              <div><div class="text-xs text-sky-700 font-semibold">Sakit</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem1S ?></div></div>
              <div><div class="text-xs text-amber-700 font-semibold">Izin</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem1I ?></div></div>
              <div><div class="text-xs text-rose-700 font-semibold">Alpha</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem1A ?></div></div>
              <div><div class="text-xs text-indigo-700 font-semibold">Total</div><div class="text-lg font-bold font-mono tabular-nums text-indigo-950"><?= count($absSem1) ?></div></div>
            </div>
          </div>
        </div>

        <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="p-5">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-emerald-100">
              <div>
                <h4 class="text-sm font-bold text-slate-900">Semester 2 (Januari – Juni <?= $semEndYear ?>)</h4>
                <p class="text-xs text-slate-500 mt-0.5">Periode <?= e($rangeSem2['start']) ?> s/d <?= e($rangeSem2['end']) ?></p>
              </div>
              <span class="text-xs font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap"><?= count($fullSem2) ?>x Masuk Semua</span>
            </div>
            <div class="grid grid-cols-4 gap-3 pt-3">
              <div><div class="text-xs text-sky-700 font-semibold">Sakit</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem2S ?></div></div>
              <div><div class="text-xs text-amber-700 font-semibold">Izin</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem2I ?></div></div>
              <div><div class="text-xs text-rose-700 font-semibold">Alpha</div><div class="text-lg font-bold font-mono tabular-nums text-slate-900"><?= $sem2A ?></div></div>
              <div><div class="text-xs text-emerald-700 font-semibold">Total</div><div class="text-lg font-bold font-mono tabular-nums text-emerald-950"><?= count($absSem2) ?></div></div>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-violet-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-violet-500 via-indigo-500 to-emerald-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-violet-50/70 via-white to-indigo-50/50 border-b border-violet-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Rekap Absensi Tahunan — Tahun Ajaran <?= e($selectedAy) ?></h3>
            <p id="recap-count-subtitle" class="text-xs text-slate-500 mt-0.5">Semester 1 (Juli–Desember <?= $semStartYear ?>) &amp; Semester 2 (Januari–Juni <?= $semEndYear ?>) • <?= count($yearlyRows) ?> siswa aktif</p>
          </div>
          <button type="button" onclick="exportYearlyCsv()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-violet-800 bg-violet-50 hover:bg-violet-100 border border-violet-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh CSV Tahunan
          </button>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-violet-100 bg-slate-50/80 text-xs font-semibold text-slate-700">
                <th rowspan="2" class="py-2.5 px-4 text-left border-r border-slate-200 w-12">No</th>
                <th rowspan="2" class="py-2.5 px-4 text-left border-r border-slate-200">NIS</th>
                <th rowspan="2" class="py-2.5 px-4 text-left border-r border-slate-200">Nama Siswa</th>
                <th rowspan="2" class="py-2.5 px-4 text-left border-r border-slate-200">Kelas</th>
                <?php if ($semesterFilter !== 'sem2'): ?>
                  <th colspan="4" class="py-2 px-3 text-center border-r border-slate-200 bg-blue-100/70 text-blue-950">Semester 1 (Jul–Des <?= $semStartYear ?>)</th>
                <?php endif; ?>
                <?php if ($semesterFilter !== 'sem1'): ?>
                  <th colspan="4" class="py-2 px-3 text-center border-r border-slate-200 bg-emerald-100/70 text-emerald-950">Semester 2 (Jan–Jun <?= $semEndYear ?>)</th>
                <?php endif; ?>
                <?php if ($semesterFilter === 'all'): ?>
                  <th colspan="4" class="py-2 px-3 text-center bg-indigo-600 text-white">Total Tahunan (<?= e($selectedAy) ?>)</th>
                <?php endif; ?>
              </tr>
              <tr class="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                <?php if ($semesterFilter !== 'sem2'): ?>
                  <th class="py-2 px-2.5 text-right bg-blue-50/60 text-sky-700">S</th>
                  <th class="py-2 px-2.5 text-right bg-blue-50/60 text-amber-700">I</th>
                  <th class="py-2 px-2.5 text-right bg-blue-50/60 text-rose-700">A</th>
                  <th class="py-2 px-3 text-right border-r border-slate-200 bg-blue-50/90 text-blue-950">Jml</th>
                <?php endif; ?>
                <?php if ($semesterFilter !== 'sem1'): ?>
                  <th class="py-2 px-2.5 text-right bg-emerald-50/60 text-sky-700">S</th>
                  <th class="py-2 px-2.5 text-right bg-emerald-50/60 text-amber-700">I</th>
                  <th class="py-2 px-2.5 text-right bg-emerald-50/60 text-rose-700">A</th>
                  <th class="py-2 px-3 text-right border-r border-slate-200 bg-emerald-50/90 text-emerald-950">Jml</th>
                <?php endif; ?>
                <?php if ($semesterFilter === 'all'): ?>
                  <th class="py-2 px-2.5 text-right bg-indigo-50/80 text-sky-700">S</th>
                  <th class="py-2 px-2.5 text-right bg-indigo-50/80 text-amber-700">I</th>
                  <th class="py-2 px-2.5 text-right bg-indigo-50/80 text-rose-700">A</th>
                  <th class="py-2 px-4 text-right bg-indigo-100/80 text-indigo-950">Total</th>
                <?php endif; ?>
              </tr>
            </thead>
            <tbody id="recap-table-body" class="divide-y divide-slate-100">
              <?php foreach ($yearlyRows as $idx => $row): ?>
                <tr class="recap-student-row hover:bg-violet-50/30 transition-colors"
                    data-search="<?= e(strtolower($row['student']['name'] . ' ' . $row['student']['nis'] . ' ' . $row['className'])) ?>"
                    data-yearly='<?= e(json_encode([$row['student']['nis'], $row['student']['name'], $row['className'], $row['s1s'], $row['s1i'], $row['s1a'], $row['s1t'], $row['s2s'], $row['s2i'], $row['s2a'], $row['s2t'], $row['ts'], $row['ti'], $row['ta'], $row['tt']], JSON_UNESCAPED_UNICODE)) ?>'>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-500 border-r border-slate-100 recap-no"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-600 border-r border-slate-100"><?= e($row['student']['nis']) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900 border-r border-slate-100 whitespace-nowrap"><?= e($row['student']['name']) ?></td>
                  <td class="py-3 px-4 text-slate-600 border-r border-slate-100 whitespace-nowrap"><?= e($row['className']) ?></td>
                  <?php if ($semesterFilter !== 'sem2'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700"><?= $row['s1s'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700"><?= $row['s1i'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700"><?= $row['s1a'] ?></td>
                    <td class="py-3 px-3 text-right font-mono tabular-nums font-semibold text-blue-900 bg-blue-50/30 border-r border-slate-100"><?= $row['s1t'] ?></td>
                  <?php endif; ?>
                  <?php if ($semesterFilter !== 'sem1'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700"><?= $row['s2s'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700"><?= $row['s2i'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700"><?= $row['s2a'] ?></td>
                    <td class="py-3 px-3 text-right font-mono tabular-nums font-semibold text-emerald-900 bg-emerald-50/30 border-r border-slate-100"><?= $row['s2t'] ?></td>
                  <?php endif; ?>
                  <?php if ($semesterFilter === 'all'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700 font-medium"><?= $row['ts'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700 font-medium"><?= $row['ti'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700 font-medium"><?= $row['ta'] ?></td>
                    <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950 bg-indigo-50/40"><?= $row['tt'] ?></td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (count($yearlyRows) === 0): ?>
                <tr><td colspan="<?= $semesterFilter === 'all' ? 16 : 8 ?>" class="py-12 text-center text-sm text-slate-500">Tidak ada data siswa yang sesuai dengan filter.</td></tr>
              <?php endif; ?>
            </tbody>
            <?php if (count($yearlyRows) > 0): ?>
              <tfoot>
                <tr class="border-t border-violet-200 bg-violet-50/50 font-semibold text-xs text-slate-800">
                  <td colspan="4" class="py-3 px-4 text-right border-r border-slate-200">Total Keseluruhan</td>
                  <?php if ($semesterFilter !== 'sem2'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700"><?= $yt['s1s'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700"><?= $yt['s1i'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700"><?= $yt['s1a'] ?></td>
                    <td class="py-3 px-3 text-right font-mono tabular-nums text-blue-950 border-r border-slate-200"><?= $yt['s1t'] ?></td>
                  <?php endif; ?>
                  <?php if ($semesterFilter !== 'sem1'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700"><?= $yt['s2s'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700"><?= $yt['s2i'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700"><?= $yt['s2a'] ?></td>
                    <td class="py-3 px-3 text-right font-mono tabular-nums text-emerald-950 border-r border-slate-200"><?= $yt['s2t'] ?></td>
                  <?php endif; ?>
                  <?php if ($semesterFilter === 'all'): ?>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700"><?= $yt['ts'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700"><?= $yt['ti'] ?></td>
                    <td class="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700"><?= $yt['ta'] ?></td>
                    <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950"><?= $yt['tt'] ?></td>
                  <?php endif; ?>
                </tr>
              </tfoot>
            <?php endif; ?>
          </table>
        </div>
      </div>

      <!-- Ringkasan Kelas Masuk Semua Per Semester -->
      <div class="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1 bg-gradient-to-r from-blue-500 to-emerald-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-blue-50/60 via-white to-emerald-50/60 border-b border-emerald-100">
          <h3 class="text-base font-semibold text-slate-900">Rekap Kelas Masuk Semua Per Semester — Tahun Ajaran <?= e($selectedAy) ?></h3>
          <p class="text-xs text-slate-500 mt-0.5">Jumlah hari kelas tercatat hadir 100% pada Semester 1 dan Semester 2</p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-emerald-100 bg-gradient-to-r from-blue-50/60 via-white to-emerald-50/60 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6">Kelas</th>
                <th class="py-3 px-4 text-right text-blue-900">Semester 1 (Jul–Des <?= $semStartYear ?>)</th>
                <th class="py-3 px-4 text-right text-emerald-900">Semester 2 (Jan–Jun <?= $semEndYear ?>)</th>
                <th class="py-3 px-6 text-right text-indigo-950">Total Setahun</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($classesByGrade as $c):
                if ($filterClassId !== 'ALL' && $c['id'] !== $filterClassId) continue;
                $c1 = count(array_filter($fullSem1, static fn (array $f): bool => $f['classId'] === $c['id']));
                $c2 = count(array_filter($fullSem2, static fn (array $f): bool => $f['classId'] === $c['id']));
              ?>
                <tr class="hover:bg-emerald-50/30 transition-colors">
                  <td class="py-3 px-6 font-semibold text-slate-900"><?= e($c['name']) ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-blue-700 font-medium"><?= $c1 ?> hari</td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-emerald-700 font-medium"><?= $c2 ?> hari</td>
                  <td class="py-3 px-6 text-right font-mono tabular-nums font-bold text-indigo-950"><?= $c1 + $c2 ?> hari</td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($classesByGrade) === 0): ?>
                <tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">Belum ada data kelas.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'mbolos-input'):
    $filteredTruanciesList = array_values(array_filter($truancies, static function (array $t) use ($matchesTiered, $filterDate, $searchQuery, $studentMap, $classMap): bool {
        if (!$matchesTiered((string)$t['classId'])) return false;
        if ($filterDate !== '' && (string)$t['date'] !== $filterDate) return false;
        if ($searchQuery !== '') {
            $q = mb_strtolower($searchQuery);
            $stu = $studentMap[$t['studentId']] ?? [];
            $cls = $classMap[$t['classId']] ?? [];
            $hay = mb_strtolower(
                ($stu['name'] ?? '') . ' ' .
                ($stu['nis'] ?? '') . ' ' .
                ($cls['name'] ?? '') . ' ' .
                ($t['hourSlot'] ?? '') . ' ' .
                ($t['subject'] ?? '') . ' ' .
                ($t['note'] ?? '') . ' ' .
                ($t['recordedBy'] ?? '')
            );
            if (!str_contains($hay, $q)) return false;
        }
        return true;
    }));
    usort($filteredTruanciesList, static function (array $a, array $b): int {
        $dCmp = strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''));
        if ($dCmp !== 0) return $dCmp;
        return strcmp((string)($b['updatedAt'] ?? $b['createdAt'] ?? ''), (string)($a['updatedAt'] ?? $a['createdAt'] ?? ''));
    });
  ?>
    <!-- TAB 8: INPUT SISWA MBOLOS -->
    <div class="space-y-6">
      <?php if ($canManage): ?>
        <form id="mbolos-form" class="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500"></div>
          <div class="p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
              <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-rose-100/80 text-rose-700 flex items-center justify-center shrink-0">
                  <i data-lucide="alert-triangle" class="w-4 h-4"></i>
                </div>
                <h3 id="mbolos-form-heading" class="text-base font-semibold text-slate-900">Catat Siswa Mbolos Jam Pelajaran</h3>
              </div>
              <span class="text-xs text-slate-500">Tidak menimpa data Sakit / Izin / Alpha pagi</span>
            </div>

            <div id="mbolos-msg" class="hidden text-xs rounded-lg p-3"></div>
            <div id="mbolos-overwrite-banner" class="hidden text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
              <div id="mbolos-overwrite-text"></div>
              <div class="flex items-center gap-2 shrink-0">
                <button type="button" id="mbolos-load-existing-btn" onclick="loadExistingMbolosIntoForm()" class="hidden px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer">
                  Muat Data Lama
                </button>
                <button type="button" id="mbolos-cancel-edit-btn" onclick="cancelEditMbolos()" class="hidden px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer">
                  Batal Edit
                </button>
              </div>
            </div>

            <input type="hidden" id="mbolos-replace-id" value="">

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
              <div class="lg:col-span-2">
                <label for="mbolos-date" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal</label>
                <input id="mbolos-date" type="date" required value="<?= e($defaultEntryDate) ?>" onchange="checkMbolosDuplicateState()" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500">
              </div>
              <div class="lg:col-span-2">
                <div class="flex items-center justify-between gap-1.5 mb-1.5">
                  <label for="mbolos-grade" class="block text-xs font-semibold text-slate-700">Kelas Tingkat</label>
                  <?php if ($isLockClass): ?>
                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                      <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                    </span>
                  <?php endif; ?>
                </div>
                <select id="mbolos-grade" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 focus:outline-none focus:ring-2 focus:ring-rose-500">
                  <?php foreach ($gradeLevels as $gl): ?>
                    <option value="<?= e($gl) ?>"><?= e($gl) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="lg:col-span-3">
                <div class="flex items-center justify-between gap-1.5 mb-1.5">
                  <label for="mbolos-class" class="block text-xs font-semibold text-slate-700">Pilih Kelas</label>
                  <?php if ($isLockClass): ?>
                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                      <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                    </span>
                  <?php endif; ?>
                </div>
                <select id="mbolos-class" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 focus:outline-none focus:ring-2 focus:ring-rose-500"></select>
              </div>
              <div class="lg:col-span-5">
                <label for="mbolos-student" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Siswa</label>
                <select id="mbolos-student" onchange="checkMbolosDuplicateState()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-rose-500"></select>
              </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
              <div class="lg:col-span-5 space-y-2">
                <label for="mbolos-hour-slot" class="block text-xs font-semibold text-slate-700">Jam Pelajaran yang Ditinggalkan</label>
                <input id="mbolos-hour-slot" type="text" required value="Jam ke 1-2" oninput="updateMbolosPresetButtons(); checkMbolosDuplicateState()" placeholder="Contoh: Jam ke 3-4, Setelah Istirahat..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500">
                <div class="flex flex-wrap gap-1.5">
                  <?php foreach ($mbolosHourPresets as $preset): ?>
                    <button type="button" data-mbolos-preset="<?= e($preset) ?>" onclick="setMbolosHourPreset(<?= e(json_encode($preset)) ?>)" class="mbolos-preset-btn px-2.5 py-1 text-[11px] font-semibold rounded-lg border transition-colors cursor-pointer <?= $preset === 'Jam ke 1-2' ? 'bg-rose-600 text-white border-rose-600' : 'bg-rose-50/70 text-rose-800 border-rose-200 hover:bg-rose-100' ?>">
                      <?= e($preset) ?>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="lg:col-span-3">
                <label for="mbolos-subject" class="block text-xs font-semibold text-slate-700 mb-1.5">Mata Pelajaran</label>
                <select id="mbolos-subject" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500">
                  <option value="">-- Pilih Mata Pelajaran (Opsional) --</option>
                  <?php foreach ($mbolosSubjectOptions as $subOpt): ?>
                    <option value="<?= e($subOpt['name']) ?>"><?= e($subOpt['label']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="lg:col-span-4">
                <label for="mbolos-recorded-by" class="block text-xs font-semibold text-slate-700 mb-1.5">Pelapor / Guru Pengajar</label>
                <input id="mbolos-recorded-by" type="text" placeholder="Kosongkan untuk memakai nama akun login" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500">
              </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
              <div class="lg:col-span-9">
                <label for="mbolos-note" class="block text-xs font-semibold text-slate-700 mb-1.5">Lokasi Ditemukan / Keterangan</label>
                <input id="mbolos-note" type="text" placeholder="Misal: Ditemukan di kantin saat KBM berlangsung, keluar area sekolah..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500">
              </div>
              <div class="lg:col-span-3">
                <button id="mbolos-submit-btn" type="submit" class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
                  <i data-lucide="plus" class="w-4 h-4"></i>
                  <span id="mbolos-submit-label">Simpan Siswa Mbolos</span>
                </button>
              </div>
            </div>
          </div>
        </form>
      <?php endif; ?>

      <?php if ($isAdmin): ?>
        <div id="confirm-delete-all-mbolos-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div class="text-xs text-rose-900">
            <span class="font-bold">Konfirmasi Hapus Semua Catatan Mbolos: </span>
            Seluruh <?= count($truancies) ?> catatan siswa mbolos akan dipindahkan ke Arsip Data Terhapus dan dapat dipulihkan oleh Admin.
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="toggleDeleteAllMbolosBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
            <button type="button" id="btn-confirm-delete-all-mbolos" onclick="executeDeleteAllMbolos()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
            </button>
          </div>
        </div>
      <?php endif; ?>

      <div class="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="px-6 py-4 bg-gradient-to-r from-rose-50/70 via-white to-orange-50/50 border-b border-rose-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Riwayat Catatan Siswa Mbolos</h3>
            <p class="text-xs text-slate-500 mt-0.5">Menampilkan <?= count($filteredTruanciesList) ?> catatan kejadian mbolos jam pelajaran</p>
          </div>
          <div class="flex flex-wrap items-center gap-2.5">
            <a href="index.php?menu=absensi-mbolos-harian" class="text-xs font-semibold text-rose-700 hover:text-rose-800 hover:underline whitespace-nowrap shrink-0">
              Buka Rekap Harian →
            </a>
            <?php if ($isAdmin): ?>
              <button type="button" onclick="toggleDeleteAllMbolosBanner(true)" <?= count($truancies) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Semua
              </button>
            <?php endif; ?>
          </div>
        </div>

        <!-- Filter Riwayat Mbolos -->
        <form method="GET" action="index.php" class="p-4 sm:px-6 bg-slate-50/80 border-b border-rose-100/80">
          <input type="hidden" name="menu" value="absensi-mbolos-input">
          <?php if ($isLockClass): ?>
            <input type="hidden" name="grade" value="<?= e($filterGrade) ?>">
            <input type="hidden" name="classId" value="<?= e($filterClassId) ?>">
          <?php endif; ?>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-mbolos-grade" class="block text-xs font-semibold text-slate-700">1. Pilih Kelas Tingkat</label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-mbolos-grade" name="grade" onchange="this.form.classId.value='ALL'; this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
                <?php foreach ($gradeLevels as $lvl): ?>
                  <option value="<?= e($lvl) ?>" <?= $filterGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="lg:col-span-3">
              <div class="flex items-center justify-between gap-2 mb-1">
                <label for="list-mbolos-class" class="block text-xs font-semibold text-slate-700">2. Pilih Kelas</label>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
              <select id="list-mbolos-class" name="classId" onchange="this.form.submit();" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
                <?php if (!$isLockClass): ?>
                  <option value="ALL" <?= $filterClassId === 'ALL' ? 'selected' : '' ?>><?= $filterGrade === 'ALL' ? 'Semua Kelas' : 'Semua Kelas (' . e($filterGrade) . ')' ?></option>
                <?php endif; ?>
                <?php foreach ($classesByGrade as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= $filterClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="lg:col-span-2">
              <label for="list-mbolos-date" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal</label>
              <input id="list-mbolos-date" type="date" name="date" value="<?= e($filterDate) ?>" onchange="this.form.submit();" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500">
            </div>
            <div class="lg:col-span-4 flex items-center gap-1.5">
              <div class="relative flex-1">
                <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari nama, NIS, jam pelajaran, mapel..." class="w-full pl-3 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500">
              </div>
              <button type="submit" class="px-3 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">Cari</button>
              <?php
                $showMbolosReset = $isLockClass
                    ? ($filterDate !== '' || $searchQuery !== '')
                    : ($filterGrade !== $defaultGrade || $filterClassId !== 'ALL' || $filterDate !== '' || $searchQuery !== '');
                $mbolosResetHref = $isLockClass
                    ? ('index.php?menu=absensi-mbolos-input&grade=' . urlencode($filterGrade) . '&classId=' . urlencode($filterClassId))
                    : 'index.php?menu=absensi-mbolos-input';
              ?>
              <?php if ($showMbolosReset): ?>
                <a href="<?= e($mbolosResetHref) ?>" title="Reset filter" class="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors">&times;</a>
              <?php endif; ?>
            </div>
          </div>
        </form>

        <div class="overflow-x-auto max-h-[540px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-rose-100 bg-gradient-to-r from-rose-50 via-white to-orange-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6">Tanggal</th>
                <th class="py-3 px-4">Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4">Jam Pelajaran</th>
                <th class="py-3 px-4">Mata Pelajaran</th>
                <th class="py-3 px-4">Keterangan &amp; Pelapor</th>
                <?php if ($canManage): ?><th class="py-3 px-6 text-right">Aksi</th><?php endif; ?>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($filteredTruanciesList as $item):
                $clsObj = $classMap[$item['classId']] ?? null;
                $stuObj = $studentMap[$item['studentId']] ?? null;
              ?>
                <tr class="hover:bg-rose-50/40 transition-colors">
                  <td class="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($item['date']) ?></td>
                  <td class="py-3.5 px-4">
                    <div class="font-semibold text-slate-900"><?= e($stuObj['name'] ?? 'Siswa Dihapus') ?></div>
                    <div class="text-xs font-mono text-slate-500"><?= e($stuObj['nis'] ?? '—') ?></div>
                  </td>
                  <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap"><?= e($clsObj['name'] ?? '—') ?></td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200"><?= e($item['hourSlot']) ?></span>
                  </td>
                  <td class="py-3.5 px-4 text-xs font-medium text-slate-700 whitespace-nowrap"><?= e(($item['subject'] ?? '') !== '' ? $item['subject'] : '—') ?></td>
                  <td class="py-3.5 px-4 text-xs text-slate-600">
                    <div><?= e(($item['note'] ?? '') !== '' ? $item['note'] : '—') ?></div>
                    <?php if (!empty($item['recordedBy'])): ?>
                      <div class="text-[11px] text-slate-400 mt-0.5">Pelapor: <?= e($item['recordedBy']) ?></div>
                    <?php endif; ?>
                  </td>
                  <?php if ($canManage): ?>
                    <td class="py-3.5 px-6 text-right">
                      <div class="inline-flex items-center justify-end gap-1">
                        <button type="button" onclick='editMbolosRecord(<?= json_encode($item, JSON_UNESCAPED_UNICODE) ?>)' title="Edit catatan mbolos" class="p-1.5 text-amber-700 hover:bg-amber-50 rounded-lg transition-colors cursor-pointer">
                          <i data-lucide="edit-3" class="w-4 h-4"></i>
                        </button>
                        <button type="button" onclick="confirmDeleteMbolos(<?= e(json_encode($item['id'])) ?>, <?= e(json_encode($stuObj['name'] ?? 'Siswa')) ?>, <?= e(json_encode($item['hourSlot'])) ?>, <?= e(json_encode($item['date'])) ?>)" title="Hapus catatan" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                          <i data-lucide="trash-2" class="w-4 h-4"></i>
                        </button>
                      </div>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (count($filteredTruanciesList) === 0): ?>
                <tr><td colspan="<?= $canManage ? 7 : 6 ?>" class="py-12 text-center text-sm text-slate-500">Belum ada catatan siswa mbolos untuk filter ini.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'mbolos-harian'):
    $dailyTruancies = array_values(array_filter($truancies, static function (array $t) use ($statusDate, $matchesTiered, $searchQuery, $studentMap, $classMap): bool {
        if ((string)($t['date'] ?? '') !== $statusDate) return false;
        if (!$matchesTiered((string)$t['classId'])) return false;
        if ($searchQuery !== '') {
            $q = mb_strtolower($searchQuery);
            $stu = $studentMap[$t['studentId']] ?? [];
            $cls = $classMap[$t['classId']] ?? [];
            $hay = mb_strtolower(($stu['name'] ?? '') . ' ' . ($stu['nis'] ?? '') . ' ' . ($cls['name'] ?? '') . ' ' . ($t['hourSlot'] ?? '') . ' ' . ($t['subject'] ?? '') . ' ' . ($t['note'] ?? ''));
            if (!str_contains($hay, $q)) return false;
        }
        return true;
    }));
    usort($dailyTruancies, static function (array $a, array $b) use ($classMap): int {
        $ca = (string)($classMap[$a['classId']]['name'] ?? '');
        $cb = (string)($classMap[$b['classId']]['name'] ?? '');
        $cmp = strnatcasecmp($ca, $cb);
        return $cmp !== 0 ? $cmp : strnatcasecmp((string)($a['hourSlot'] ?? ''), (string)($b['hourSlot'] ?? ''));
    });
    $dailyUniqueStudents = count(array_unique(array_map(static fn (array $t): string => (string)$t['studentId'], $dailyTruancies)));
    $dailyUniqueClasses = count(array_unique(array_map(static fn (array $t): string => (string)$t['classId'], $dailyTruancies)));
    $subjCounts = [];
    foreach ($dailyTruancies as $dt) {
        $sName = trim((string)($dt['subject'] ?? '')) ?: 'Tidak disebut';
        $subjCounts[$sName] = ($subjCounts[$sName] ?? 0) + 1;
    }
    arsort($subjCounts);
    $topDailySubject = count($subjCounts) > 0 ? (string)array_key_first($subjCounts) : '—';
    $topDailySubjectCount = count($subjCounts) > 0 ? (int)$subjCounts[$topDailySubject] : 0;

    $scopedMbolosClasses = $filterClassId !== 'ALL'
        ? array_values(array_filter($classesByGrade, static fn (array $c): bool => (string)$c['id'] === $filterClassId))
        : $classesByGrade;
    $activeStuCountsByCls = [];
    foreach ($students as $st) {
        if (strcasecmp(trim((string)($st['status'] ?? '')), 'Aktif') !== 0) continue;
        $cid = (string)$st['classId'];
        $activeStuCountsByCls[$cid] = ($activeStuCountsByCls[$cid] ?? 0) + 1;
    }
  ?>
    <!-- TAB 9: REKAP MBOLOS HARIAN -->
    <div class="space-y-6">
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-rose-50/90 via-white to-red-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-rose-500 to-red-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-rose-700">Total Kejadian Hari Ini</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($dailyTruancies) ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-orange-50/90 via-white to-amber-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-orange-500 to-amber-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-orange-700">Siswa Terlibat</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $dailyUniqueStudents ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-sky-50/90 via-white to-indigo-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-sky-500 to-indigo-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-sky-700">Kelas Terdampak</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $dailyUniqueClasses ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-violet-50/90 via-white to-fuchsia-50/60 border border-violet-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-violet-500 to-fuchsia-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-violet-700">Mapel Terbanyak</div>
            <div class="text-sm font-bold text-slate-900 mt-1.5 truncate" title="<?= e($topDailySubject) ?>">
              <?= $topDailySubjectCount > 0 ? e($topDailySubject . ' (' . $topDailySubjectCount . 'x)') : '—' ?>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-rose-50/70 via-white to-orange-50/50 border-b border-rose-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Daftar Siswa Mbolos — <?= e($formatFullIndoDatePhp($statusDate)) ?></h3>
            <p id="mbolos-recap-subtitle" class="text-xs text-slate-500 mt-0.5"><?= count($dailyTruancies) ?> kejadian tercatat pada tanggal pantauan ini</p>
          </div>
          <div class="flex flex-wrap items-center gap-2 print:hidden">
            <button type="button" onclick="exportMbolosDailyCsv()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-800 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition-colors cursor-pointer">
              <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh CSV
            </button>
            <button type="button" onclick="exportMbolosDailyExcel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Unduh Excel
            </button>
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer">
              <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
            </button>
          </div>
        </div>
        <div class="overflow-x-auto max-h-[520px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-rose-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-4 w-12">No</th>
                <th class="py-3 px-4">NIS</th>
                <th class="py-3 px-4">Nama Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4">Jam Pelajaran</th>
                <th class="py-3 px-4">Mata Pelajaran</th>
                <th class="py-3 px-4">Keterangan</th>
                <th class="py-3 px-4">Pelapor</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($dailyTruancies as $idx => $item):
                $stuObj = $studentMap[$item['studentId']] ?? [];
                $clsObj = $classMap[$item['classId']] ?? [];
                $stuName = (string)($stuObj['name'] ?? 'Siswa Dihapus');
                $stuNis = (string)($stuObj['nis'] ?? '—');
                $clsName = (string)($clsObj['name'] ?? '—');
                $subjVal = ($item['subject'] ?? '') !== '' ? (string)$item['subject'] : '—';
                $noteVal = ($item['note'] ?? '') !== '' ? (string)$item['note'] : '—';
                $recVal = ($item['recordedBy'] ?? '') !== '' ? (string)$item['recordedBy'] : '—';
                $hay = mb_strtolower($stuName . ' ' . $stuNis . ' ' . $clsName . ' ' . ($item['hourSlot'] ?? '') . ' ' . $subjVal . ' ' . $noteVal);
              ?>
                <tr class="recap-student-row mbolos-daily-row hover:bg-rose-50/30 transition-colors"
                    data-search="<?= e($hay) ?>"
                    data-export='<?= e(json_encode([$stuNis, $stuName, $clsName, (string)$item['hourSlot'], $subjVal, $noteVal, $recVal], JSON_UNESCAPED_UNICODE)) ?>'>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-500 recap-no"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-600"><?= e($stuNis) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($stuName) ?></td>
                  <td class="py-3 px-4 text-slate-600 whitespace-nowrap"><?= e($clsName) ?></td>
                  <td class="py-3 px-4 whitespace-nowrap">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200"><?= e($item['hourSlot']) ?></span>
                  </td>
                  <td class="py-3 px-4 text-xs text-slate-700"><?= e($subjVal) ?></td>
                  <td class="py-3 px-4 text-xs text-slate-600"><?= e($noteVal) ?></td>
                  <td class="py-3 px-4 text-xs text-slate-500 whitespace-nowrap"><?= e($recVal) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($dailyTruancies) === 0): ?>
                <tr><td colspan="8" class="py-12 text-center text-sm text-slate-500">Nihil kejadian siswa mbolos pada tanggal <?= e($formatFullIndoDatePhp($statusDate)) ?>.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
        <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200">
          <h3 class="text-base font-semibold text-slate-900">Ringkasan Mbolos Per Kelas (<?= e($formatFullIndoDatePhp($statusDate)) ?>)</h3>
        </div>
        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6">Kelas</th>
                <th class="py-3 px-4 text-right">Siswa Aktif</th>
                <th class="py-3 px-4 text-right">Jumlah Kejadian</th>
                <th class="py-3 px-4 text-right">Siswa Terlibat</th>
                <th class="py-3 px-6">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($scopedMbolosClasses as $cls):
                $cRows = array_values(array_filter($dailyTruancies, static fn (array $t): bool => (string)$t['classId'] === (string)$cls['id']));
                $evCnt = count($cRows);
                $uniqStu = count(array_unique(array_map(static fn (array $t): string => (string)$t['studentId'], $cRows)));
                $actCnt = (int)($activeStuCountsByCls[$cls['id']] ?? 0);
              ?>
                <tr class="hover:bg-slate-50/70 transition-colors">
                  <td class="py-3 px-6 font-semibold text-slate-900"><?= e($cls['name']) ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-slate-600"><?= $actCnt ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700"><?= $evCnt ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold"><?= $uniqStu ?></td>
                  <td class="py-3 px-6 text-xs">
                    <?php if ($evCnt === 0): ?>
                      <span class="font-semibold text-emerald-700">Aman / Nihil Mbolos</span>
                    <?php else: ?>
                      <span class="font-semibold text-rose-700">Terdapat <?= $evCnt ?> catatan</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($scopedMbolosClasses) === 0): ?>
                <tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">Tidak ada kelas yang sesuai dengan filter.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($absSection === 'mbolos-bulanan'):
    $monthlyTruancies = array_values(array_filter($truancies, static fn (array $t): bool =>
        str_starts_with((string)($t['date'] ?? ''), $selectedMonth) && $matchesTiered((string)$t['classId'])
    ));
    $monthlyPerStuCnt = [];
    $monthlyPerClsCnt = [];
    foreach ($monthlyTruancies as $mt) {
        $sid = (string)$mt['studentId'];
        $cid = (string)$mt['classId'];
        $monthlyPerStuCnt[$sid] = ($monthlyPerStuCnt[$sid] ?? 0) + 1;
        $monthlyPerClsCnt[$cid] = ($monthlyPerClsCnt[$cid] ?? 0) + 1;
    }
    $monthlyRepeatStudents = count(array_filter($monthlyPerStuCnt, static fn (int $c): bool => $c >= 2));
    $topMbolosClassName = '—';
    $topMbolosClassCount = 0;
    foreach ($monthlyPerClsCnt as $cid => $cnt) {
        if ($cnt > $topMbolosClassCount) {
            $topMbolosClassCount = $cnt;
            $topMbolosClassName = (string)($classMap[$cid]['name'] ?? '—');
        }
    }

    $activeStudents = array_values(array_filter($students, static fn (array $s): bool => strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0 && $matchesTiered((string)$s['classId'])));
    $monthlyMbolosRows = [];
    foreach ($activeStudents as $stu) {
        $items = array_values(array_filter($monthlyTruancies, static fn (array $t): bool => (string)$t['studentId'] === (string)$stu['id']));
        usort($items, static fn (array $a, array $b): int => strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? '')));
        $uniqDates = count(array_unique(array_map(static fn (array $it): string => (string)$it['date'], $items)));
        $monthlyMbolosRows[] = [
            'student' => $stu,
            'className' => (string)($classMap[$stu['classId']]['name'] ?? '—'),
            'count' => count($items),
            'uniqueDates' => $uniqDates,
            'items' => $items,
        ];
    }
    usort($monthlyMbolosRows, static function (array $a, array $b): int {
        $cmp = $b['count'] <=> $a['count'];
        return $cmp !== 0 ? $cmp : strnatcasecmp((string)$a['student']['name'], (string)$b['student']['name']);
    });
    $monthlyInvolvedCount = count(array_filter($monthlyMbolosRows, static fn (array $r): bool => $r['count'] > 0));
  ?>
    <!-- TAB 10: REKAP MBOLOS BULANAN -->
    <div class="space-y-6">
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-orange-50/90 via-white to-rose-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-orange-500 to-rose-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-orange-700">Total Kejadian Bulan Ini</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($monthlyTruancies) ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-rose-700">Siswa Pernah Mbolos</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($monthlyPerStuCnt) ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-amber-50/90 via-white to-yellow-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-amber-500 to-yellow-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-amber-700">Mbolos Berulang (&ge; 2x)</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $monthlyRepeatStudents ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-sky-50/90 via-white to-indigo-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-sky-500 to-indigo-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-sky-700">Kelas Tertinggi</div>
            <div class="text-sm font-bold text-slate-900 mt-1.5 truncate">
              <?= $topMbolosClassCount > 0 ? e($topMbolosClassName . ' (' . $topMbolosClassCount . 'x)') : '—' ?>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-orange-500 via-rose-500 to-red-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-orange-50/70 via-white to-rose-50/50 border-b border-orange-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Rekap Mbolos Bulanan — <?= e($formatMonthLabel($selectedMonth)) ?></h3>
            <p id="mbolos-recap-subtitle" class="text-xs text-slate-500 mt-0.5">Menampilkan <?= $monthlyInvolvedCount ?> siswa • <?= count($monthlyTruancies) ?> total kejadian</p>
          </div>
          <div class="flex flex-wrap items-center gap-3 print:hidden">
            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer select-none">
              <input id="mbolos-only-incidents-cb" type="checkbox" checked onchange="filterRecapRowsLive()" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
              Hanya siswa pernah mbolos
            </label>
            <div class="flex flex-wrap items-center gap-2">
              <button type="button" onclick="exportMbolosMonthlyCsv()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-orange-800 bg-orange-50 hover:bg-orange-100 border border-orange-200 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh CSV
              </button>
              <button type="button" onclick="exportMbolosMonthlyExcel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Unduh Excel
              </button>
              <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
              </button>
            </div>
          </div>
        </div>
        <div class="overflow-x-auto max-h-[560px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-orange-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-4 w-12">No</th>
                <th class="py-3 px-4">NIS</th>
                <th class="py-3 px-4">Nama Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4 text-right">Jumlah Kejadian</th>
                <th class="py-3 px-4 text-right">Jumlah Hari</th>
                <th class="py-3 px-6">Rincian Tanggal &amp; Jam Pelajaran</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php $visibleNum = 0; foreach ($monthlyMbolosRows as $row):
                $stu = $row['student'];
                $detailParts = array_map(static fn (array $it): string =>
                    $it['date'] . ' (' . $it['hourSlot'] . ($it['subject'] ? ' - ' . $it['subject'] : '') . ')',
                    $row['items']
                );
                $detailJoined = implode('; ', $detailParts) ?: '—';
                $isHiddenInit = ($row['count'] === 0);
                if (!$isHiddenInit) $visibleNum++;
              ?>
                <tr class="recap-student-row mbolos-monthly-row hover:bg-orange-50/30 transition-colors align-top <?= $isHiddenInit ? 'hidden' : '' ?>"
                    data-incidents="<?= (int)$row['count'] ?>"
                    data-search="<?= e(mb_strtolower($stu['name'] . ' ' . $stu['nis'] . ' ' . $row['className'])) ?>"
                    data-export='<?= e(json_encode([$stu['nis'], $stu['name'], $row['className'], $row['count'], $row['uniqueDates'], $detailJoined], JSON_UNESCAPED_UNICODE)) ?>'>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-500 recap-no"><?= $visibleNum ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-600"><?= e($stu['nis']) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($stu['name']) ?></td>
                  <td class="py-3 px-4 text-slate-600 whitespace-nowrap"><?= e($row['className']) ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700"><?= (int)$row['count'] ?>x</td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold"><?= (int)$row['uniqueDates'] ?> hari</td>
                  <td class="py-3 px-6 text-xs text-slate-600">
                    <?php if (count($row['items']) === 0): ?>
                      —
                    <?php else: ?>
                      <div class="space-y-1">
                        <?php foreach ($row['items'] as $it): ?>
                          <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-mono text-slate-700 font-semibold"><?= e($it['date']) ?></span>
                            <span class="text-rose-700 font-medium">(<?= e($it['hourSlot']) ?>)</span>
                            <?php if (!empty($it['subject'])): ?><span class="text-slate-600">&middot; <?= e($it['subject']) ?></span><?php endif; ?>
                            <?php if (!empty($it['note'])): ?><span class="text-slate-400">— <?= e($it['note']) ?></span><?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr id="mbolos-recap-empty-row" class="<?= $visibleNum > 0 ? 'hidden' : '' ?>">
                <td colspan="7" class="py-12 text-center text-sm text-slate-500">Tidak ada catatan siswa mbolos pada bulan <?= e($formatMonthLabel($selectedMonth)) ?>.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php else:
    // TAB 11: REKAP MBOLOS TAHUNAN
    $activeStudents = array_values(array_filter($students, static fn (array $s): bool => strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0 && $matchesTiered((string)$s['classId'])));
    $mbolosSem1 = array_values(array_filter($truancies, static fn (array $t): bool => $matchesTiered((string)$t['classId']) && (string)$t['date'] >= $rangeSem1['start'] && (string)$t['date'] <= $rangeSem1['end']));
    $mbolosSem2 = array_values(array_filter($truancies, static fn (array $t): bool => $matchesTiered((string)$t['classId']) && (string)$t['date'] >= $rangeSem2['start'] && (string)$t['date'] <= $rangeSem2['end']));

    $mbolosSem1Stu = count(array_unique(array_map(static fn (array $t): string => (string)$t['studentId'], $mbolosSem1)));
    $mbolosSem2Stu = count(array_unique(array_map(static fn (array $t): string => (string)$t['studentId'], $mbolosSem2)));

    $yearlyMbolosRows = [];
    foreach ($activeStudents as $stu) {
        $s1Items = array_values(array_filter($mbolosSem1, static fn (array $t): bool => (string)$t['studentId'] === (string)$stu['id']));
        $s2Items = array_values(array_filter($mbolosSem2, static fn (array $t): bool => (string)$t['studentId'] === (string)$stu['id']));
        $allItems = array_merge(
            $semesterFilter !== 'sem2' ? $s1Items : [],
            $semesterFilter !== 'sem1' ? $s2Items : []
        );
        usort($allItems, static fn (array $a, array $b): int => strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? '')));
        $s1Cnt = count($s1Items);
        $s2Cnt = count($s2Items);
        $totCnt = $semesterFilter === 'sem1' ? $s1Cnt : ($semesterFilter === 'sem2' ? $s2Cnt : ($s1Cnt + $s2Cnt));
        $yearlyMbolosRows[] = [
            'student' => $stu,
            'className' => (string)($classMap[$stu['classId']]['name'] ?? '—'),
            'sem1Count' => $s1Cnt,
            'sem2Count' => $s2Cnt,
            'totalCount' => $totCnt,
            'items' => $allItems,
        ];
    }
    usort($yearlyMbolosRows, static function (array $a, array $b): int {
        $cmp = $b['totalCount'] <=> $a['totalCount'];
        return $cmp !== 0 ? $cmp : strnatcasecmp((string)$a['student']['name'], (string)$b['student']['name']);
    });
    $yearlyInvolvedCount = count(array_filter($yearlyMbolosRows, static fn (array $r): bool => $r['totalCount'] > 0));
  ?>
    <div class="space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-gradient-to-br from-fuchsia-50/90 via-white to-rose-50/60 border border-fuchsia-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-fuchsia-500 to-rose-500"></div>
          <div class="p-5 flex items-center justify-between gap-4">
            <div>
              <h4 class="text-sm font-bold text-slate-900">Semester 1 (Juli – Desember <?= $semStartYear ?>)</h4>
              <p class="text-xs text-slate-500 mt-0.5">Periode <?= e($rangeSem1['start']) ?> s/d <?= e($rangeSem1['end']) ?></p>
            </div>
            <div class="text-right">
              <div class="text-2xl font-bold font-mono tabular-nums text-fuchsia-900"><?= count($mbolosSem1) ?></div>
              <div class="text-[11px] font-semibold text-fuchsia-700"><?= $mbolosSem1Stu ?> siswa</div>
            </div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-orange-50/90 via-white to-rose-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-orange-500 to-rose-500"></div>
          <div class="p-5 flex items-center justify-between gap-4">
            <div>
              <h4 class="text-sm font-bold text-slate-900">Semester 2 (Januari – Juni <?= $semEndYear ?>)</h4>
              <p class="text-xs text-slate-500 mt-0.5">Periode <?= e($rangeSem2['start']) ?> s/d <?= e($rangeSem2['end']) ?></p>
            </div>
            <div class="text-right">
              <div class="text-2xl font-bold font-mono tabular-nums text-rose-900"><?= count($mbolosSem2) ?></div>
              <div class="text-[11px] font-semibold text-rose-700"><?= $mbolosSem2Stu ?> siswa</div>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-fuchsia-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-fuchsia-500 via-rose-500 to-orange-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 border-b border-fuchsia-100 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Rekap Mbolos Tahunan Per Siswa — Tahun Ajaran <?= e($selectedAy) ?></h3>
            <p id="mbolos-recap-subtitle" class="text-xs text-slate-500 mt-0.5">Menampilkan <?= $yearlyInvolvedCount ?> siswa sesuai filter</p>
          </div>
          <div class="flex flex-wrap items-center gap-3 print:hidden">
            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer select-none">
              <input id="mbolos-only-incidents-cb" type="checkbox" checked onchange="filterRecapRowsLive()" class="rounded border-slate-300 text-fuchsia-600 focus:ring-fuchsia-500">
              Hanya siswa pernah mbolos
            </label>
            <div class="flex flex-wrap items-center gap-2">
              <button type="button" onclick="exportMbolosYearlyCsv()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-fuchsia-800 bg-fuchsia-50 hover:bg-fuchsia-100 border border-fuchsia-200 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Unduh CSV
              </button>
              <button type="button" onclick="exportMbolosYearlyExcel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Unduh Excel
              </button>
              <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
              </button>
            </div>
          </div>
        </div>
        <div class="overflow-x-auto max-h-[540px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-fuchsia-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-4 w-12">No</th>
                <th class="py-3 px-4">NIS</th>
                <th class="py-3 px-4">Nama Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <?php if ($semesterFilter !== 'sem2'): ?>
                  <th class="py-3 px-4 text-right text-fuchsia-900">Sem 1 (Jul–Des <?= $semStartYear ?>)</th>
                <?php endif; ?>
                <?php if ($semesterFilter !== 'sem1'): ?>
                  <th class="py-3 px-4 text-right text-orange-900">Sem 2 (Jan–Jun <?= $semEndYear ?>)</th>
                <?php endif; ?>
                <th class="py-3 px-4 text-right text-rose-900">Total</th>
                <th class="py-3 px-6">Rincian Kejadian Terbaru</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php $visibleNum = 0; foreach ($yearlyMbolosRows as $row):
                $stu = $row['student'];
                $detailParts = array_map(static fn (array $it): string => $it['date'] . ' (' . $it['hourSlot'] . ')', $row['items']);
                $detailJoined = implode('; ', $detailParts) ?: '—';
                $exportVals = [$stu['nis'], $stu['name'], $row['className']];
                if ($semesterFilter !== 'sem2') $exportVals[] = $row['sem1Count'];
                if ($semesterFilter !== 'sem1') $exportVals[] = $row['sem2Count'];
                $exportVals[] = $row['totalCount'];
                $exportVals[] = $detailJoined;
                $isHiddenInit = ($row['totalCount'] === 0);
                if (!$isHiddenInit) $visibleNum++;
              ?>
                <tr class="recap-student-row mbolos-yearly-row hover:bg-fuchsia-50/30 transition-colors align-top <?= $isHiddenInit ? 'hidden' : '' ?>"
                    data-incidents="<?= (int)$row['totalCount'] ?>"
                    data-search="<?= e(mb_strtolower($stu['name'] . ' ' . $stu['nis'] . ' ' . $row['className'])) ?>"
                    data-export='<?= e(json_encode($exportVals, JSON_UNESCAPED_UNICODE)) ?>'>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-500 recap-no"><?= $visibleNum ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-slate-600"><?= e($stu['nis']) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($stu['name']) ?></td>
                  <td class="py-3 px-4 text-slate-600 whitespace-nowrap"><?= e($row['className']) ?></td>
                  <?php if ($semesterFilter !== 'sem2'): ?>
                    <td class="py-3 px-4 text-right font-mono tabular-nums text-fuchsia-700 font-semibold"><?= (int)$row['sem1Count'] ?>x</td>
                  <?php endif; ?>
                  <?php if ($semesterFilter !== 'sem1'): ?>
                    <td class="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold"><?= (int)$row['sem2Count'] ?>x</td>
                  <?php endif; ?>
                  <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700"><?= (int)$row['totalCount'] ?>x</td>
                  <td class="py-3 px-6 text-xs text-slate-600">
                    <?php if (count($row['items']) === 0): ?>
                      —
                    <?php else: ?>
                      <div class="space-y-0.5">
                        <?php foreach (array_slice($row['items'], 0, 5) as $it): ?>
                          <div>
                            <span class="font-mono font-semibold text-slate-700"><?= e($it['date']) ?></span>
                            <span class="text-rose-700">(<?= e($it['hourSlot']) ?>)</span>
                            <?= !empty($it['subject']) ? e(' · ' . $it['subject']) : '' ?>
                          </div>
                        <?php endforeach; ?>
                        <?php if (count($row['items']) > 5): ?>
                          <div class="text-[11px] text-slate-400">+<?= count($row['items']) - 5 ?> kejadian lainnya</div>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr id="mbolos-recap-empty-row" class="<?= $visibleNum > 0 ? 'hidden' : '' ?>">
                <td colspan="<?= $semesterFilter === 'all' ? 8 : 7 ?>" class="py-12 text-center text-sm text-slate-500">Tidak ada catatan siswa mbolos pada tahun ajaran <?= e($selectedAy) ?>.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
        <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200">
          <h3 class="text-base font-semibold text-slate-900">Rekap Mbolos Per Kelas — Tahun Ajaran <?= e($selectedAy) ?></h3>
        </div>
        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10">
              <tr class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6">Kelas</th>
                <th class="py-3 px-4 text-right text-fuchsia-900">Sem 1 (Jul–Des <?= $semStartYear ?>)</th>
                <th class="py-3 px-4 text-right text-orange-900">Sem 2 (Jan–Jun <?= $semEndYear ?>)</th>
                <th class="py-3 px-4 text-right text-rose-900">Total Kejadian</th>
                <th class="py-3 px-6 text-right text-slate-700">Siswa Terlibat</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php
                $scopedYearlyClasses = $filterClassId !== 'ALL'
                    ? array_values(array_filter($classesByGrade, static fn (array $c): bool => (string)$c['id'] === $filterClassId))
                    : $classesByGrade;
              ?>
              <?php foreach ($scopedYearlyClasses as $cls):
                $cS1 = array_values(array_filter($mbolosSem1, static fn (array $t): bool => (string)$t['classId'] === (string)$cls['id']));
                $cS2 = array_values(array_filter($mbolosSem2, static fn (array $t): bool => (string)$t['classId'] === (string)$cls['id']));
                $cAll = array_merge($semesterFilter !== 'sem2' ? $cS1 : [], $semesterFilter !== 'sem1' ? $cS2 : []);
                $cTot = $semesterFilter === 'sem1' ? count($cS1) : ($semesterFilter === 'sem2' ? count($cS2) : (count($cS1) + count($cS2)));
                $cUniq = count(array_unique(array_map(static fn (array $t): string => (string)$t['studentId'], $cAll)));
              ?>
                <tr class="hover:bg-slate-50/70 transition-colors">
                  <td class="py-3 px-6 font-semibold text-slate-900"><?= e($cls['name']) ?></td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-fuchsia-700 font-medium"><?= count($cS1) ?>x</td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-medium"><?= count($cS2) ?>x</td>
                  <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700"><?= $cTot ?>x</td>
                  <td class="py-3 px-6 text-right font-mono tabular-nums text-slate-700"><?= $cUniq ?> siswa</td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($scopedYearlyClasses) === 0): ?>
                <tr><td colspan="5" class="py-10 text-center text-sm text-slate-500">Belum ada data kelas.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
const ABS_SECTION = <?= json_encode($absSection) ?>;
const ABS_TODAY = <?= json_encode($today) ?>;
const ABS_CAN_MANAGE = <?= json_encode($canManage) ?>;
const ABS_IS_ADMIN = <?= json_encode($isAdmin) ?>;
let ABS_CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
let ABS_STUDENTS = <?= json_encode($students, JSON_UNESCAPED_UNICODE) ?>;
let ABS_HOMEROOM_TEACHERS = <?= json_encode($homeroomTeachers, JSON_UNESCAPED_UNICODE) ?>;
let ABS_ABSENCES = <?= json_encode($absences, JSON_UNESCAPED_UNICODE) ?>;
let ABS_FULL_ATTENDANCE = <?= json_encode($fullAttendance, JSON_UNESCAPED_UNICODE) ?>;
let ABS_TRUANCIES = <?= json_encode($truancies, JSON_UNESCAPED_UNICODE) ?>;
const ABS_SELECTED_MONTH = <?= json_encode($selectedMonth) ?>;
const ABS_FILTER_GRADE = <?= json_encode($filterGrade, JSON_UNESCAPED_UNICODE) ?>;
const ABS_FILTER_CLASS_ID = <?= json_encode($filterClassId) ?>;
const ABS_GRADE_PROVIDED = <?= $gradeParamProvided ? 'true' : 'false' ?>;
const ABS_CLASS_PROVIDED = <?= $classParamProvided ? 'true' : 'false' ?>;
const ABS_LOCK_CLASS = <?= $isLockClass ? 'true' : 'false' ?>;
const ABS_LOCKED_GRADE = <?= json_encode($isLockClass ? $preferredGrade : '', JSON_UNESCAPED_UNICODE) ?>;
const ABS_LOCKED_CLASS_ID = <?= json_encode($isLockClass ? $preferredClassId : '') ?>;
const ABS_ALLOWED_CLASS_IDS = <?= json_encode($allowedClassIds, JSON_UNESCAPED_UNICODE) ?>;
const ABS_SELECTED_AY = <?= json_encode($selectedAy) ?>;
const ABS_SEMESTER_FILTER = <?= json_encode($semesterFilter) ?>;
const ABS_SEM_START_YEAR = <?= (int)$semStartYear ?>;
const ABS_SEM_END_YEAR = <?= (int)$semEndYear ?>;
const ABS_MONTH_LABEL = <?= json_encode($formatMonthLabel($selectedMonth)) ?>;
const ABS_INIT_HOLIDAY = <?= json_encode($absSection === 'kalender' ? ($holidayData ?? ['year' => (int)date('Y'), 'holidays' => [], 'source' => 'Offline']) : null, JSON_UNESCAPED_UNICODE) ?>;

function escHtmlAbs(str) {
  const d = document.createElement('div');
  d.textContent = str == null ? '' : String(str);
  return d.innerHTML;
}

function bindTieredSelect(gradeElId, classElId, studentElId, includeAllClass, requireStepSelection = false) {
  const gEl = document.getElementById(gradeElId);
  const cEl = document.getElementById(classElId);
  const sEl = studentElId ? document.getElementById(studentElId) : null;
  if (!gEl || !cEl) return;

  if (ABS_LOCK_CLASS && ABS_LOCKED_GRADE && ABS_LOCKED_CLASS_ID) {
    gEl.value = ABS_LOCKED_GRADE;
    gEl.disabled = true;
    const lockedCls = ABS_CLASSES.find((c) => c.id === ABS_LOCKED_CLASS_ID);
    cEl.innerHTML = lockedCls
      ? `<option value="${escHtmlAbs(lockedCls.id)}">${escHtmlAbs(lockedCls.name)}</option>`
      : '';
    cEl.value = ABS_LOCKED_CLASS_ID;
    cEl.disabled = true;
  }

  let isInitialPopulate = true;
  const populateClasses = () => {
    if (ABS_LOCK_CLASS && ABS_LOCKED_CLASS_ID) {
      cEl.value = ABS_LOCKED_CLASS_ID;
      cEl.disabled = true;
      if (sEl) populateStudents();
      if (classElId === 'abs-class') checkAbsDuplicateState();
      if (classElId === 'mbolos-class') checkMbolosDuplicateState();
      if (classElId === 'full-class-select') checkFullDuplicateState();
      if (classElId === 'quick-class-choice') renderQuickFullCards();
      isInitialPopulate = false;
      return;
    }
    const gl = gEl.value;
    if (requireStepSelection && !gl) {
      cEl.innerHTML = '<option value="">-- Pilih Kelas Tingkat Dulu --</option>';
      cEl.disabled = true;
      if (sEl) populateStudents();
      if (classElId === 'full-class-select') checkFullDuplicateState();
      isInitialPopulate = false;
      return;
    }
    const list = (!gl || gl === 'ALL') ? ABS_CLASSES : ABS_CLASSES.filter((c) => (c.gradeLevel || 'Lainnya') === gl);
    let html = includeAllClass
      ? `<option value="ALL">Semua Kelas (${escHtmlAbs((!gl || gl === 'ALL') ? 'Semua' : gl)})</option>`
      : (requireStepSelection && list.length ? '<option value="">-- Pilih Kelas --</option>' : '');
    html += list.length
      ? list.map((c) => `<option value="${escHtmlAbs(c.id)}">${escHtmlAbs(c.name)}</option>`).join('')
      : (includeAllClass ? '' : '<option value="">Belum ada kelas</option>');
    cEl.innerHTML = html;
    cEl.disabled = list.length === 0 && !includeAllClass;
    if (isInitialPopulate && ABS_FILTER_CLASS_ID !== 'ALL' && (ABS_CLASS_PROVIDED || !requireStepSelection)) {
      if (Array.from(cEl.options).some((opt) => opt.value === ABS_FILTER_CLASS_ID)) {
        cEl.value = ABS_FILTER_CLASS_ID;
      }
    }
    isInitialPopulate = false;
    if (sEl) populateStudents();
    if (classElId === 'abs-class') checkAbsDuplicateState();
    if (classElId === 'mbolos-class') checkMbolosDuplicateState();
    if (classElId === 'full-class-select') checkFullDuplicateState();
    if (classElId === 'quick-class-choice') renderQuickFullCards();
  };

  const populateStudents = () => {
    if (!sEl) return;
    const cid = cEl.value;
    const list = ABS_STUDENTS.filter((s) => s.classId === cid && s.status === 'Aktif');
    sEl.innerHTML = list.length
      ? list.map((s) => `<option value="${escHtmlAbs(s.id)}">${escHtmlAbs(s.name)} (${escHtmlAbs(s.nis)})</option>`).join('')
      : '<option value="">Belum ada siswa aktif di kelas ini</option>';
    if (studentElId === 'abs-student') checkAbsDuplicateState();
    if (studentElId === 'mbolos-student') checkMbolosDuplicateState();
  };

  gEl.addEventListener('change', populateClasses);
  if (sEl) {
    cEl.addEventListener('change', populateStudents);
  } else {
    cEl.addEventListener('change', () => {
      if (classElId === 'full-class-select') checkFullDuplicateState();
      if (classElId === 'quick-class-choice') renderQuickFullCards();
    });
  }
  populateClasses();
}

// --- TAB KETIDAKHADIRAN LOGIC ---
function setAbsStatusBtn(status) {
  const input = document.getElementById('abs-status');
  if (input) input.value = status;
  document.querySelectorAll('.abs-status-btn').forEach((btn) => {
    const st = btn.getAttribute('data-abs-status');
    const active = st === status;
    btn.className = 'abs-status-btn py-2 px-2 text-xs font-semibold rounded-lg border transition-all cursor-pointer ' + (
      active
        ? (st === 'Sakit' ? 'bg-sky-50 border-sky-500 text-sky-800 shadow-xs'
           : st === 'Izin' ? 'bg-amber-50 border-amber-500 text-amber-800 shadow-xs'
           : 'bg-rose-50 border-rose-500 text-rose-800 shadow-xs')
        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
    );
  });
}

let absExistingMatch = null;
function checkAbsDuplicateState() {
  const dateEl = document.getElementById('abs-date');
  const classEl = document.getElementById('abs-class');
  const stuEl = document.getElementById('abs-student');
  const repEl = document.getElementById('abs-replace-id');
  const banner = document.getElementById('abs-overwrite-banner');
  const txt = document.getElementById('abs-overwrite-text');
  const loadBtn = document.getElementById('abs-load-existing-btn');
  const cancelBtn = document.getElementById('abs-cancel-edit-btn');
  const submitBtn = document.getElementById('abs-submit-btn');
  const submitLabel = document.getElementById('abs-submit-label');
  if (!dateEl || !classEl || !stuEl || !banner) return;

  const d = dateEl.value;
  const cid = classEl.value;
  const sid = stuEl.value;
  const editingId = repEl ? repEl.value : '';
  absExistingMatch = ABS_ABSENCES.find((a) => a.studentId === sid && a.date === d) || null;
  const fullConflict = ABS_FULL_ATTENDANCE.find((f) => f.classId === cid && f.date === d) || null;

  if (editingId || absExistingMatch || fullConflict) {
    banner.classList.remove('hidden');
    if (absExistingMatch) {
      txt.innerHTML = `<span class="font-semibold">${editingId ? 'Mode Perbaikan / Kirim Ulang: ' : 'Data sudah tersimpan: '}</span>Siswa ini sudah tercatat <span class="font-semibold">${escHtmlAbs(absExistingMatch.status)}</span> pada tanggal <span class="font-mono">${escHtmlAbs(d)}</span>${absExistingMatch.note ? ' (' + escHtmlAbs(absExistingMatch.note) + ')' : ''}. Mengirim ulang akan langsung menimpa data lama.`;
    } else if (fullConflict) {
      txt.innerHTML = `<span class="font-semibold">${editingId ? 'Mode Perbaikan / Kirim Ulang: ' : 'Data sudah tersimpan: '}</span>Kelas ini tercatat <span class="font-semibold">Masuk Semua (100%)</span> pada tanggal <span class="font-mono">${escHtmlAbs(d)}</span>. Mengirim ketidakhadiran akan langsung menimpa status Masuk Semua.`;
    } else {
      txt.innerHTML = `<span class="font-semibold">Mode Perbaikan / Kirim Ulang: </span>Mengirim ulang akan mengganti catatan lama yang dipilih dengan data terbaru.`;
    }
    if (loadBtn) loadBtn.classList.toggle('hidden', !(absExistingMatch && !editingId));
    if (cancelBtn) cancelBtn.classList.toggle('hidden', !editingId);
    if (submitBtn) submitBtn.className = 'w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-indigo-600 to-amber-600 hover:from-indigo-700 hover:to-amber-700';
    if (submitLabel) submitLabel.textContent = 'Kirim Ulang & Timpa Data';
  } else {
    banner.classList.add('hidden');
    if (submitBtn) submitBtn.className = 'w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700';
    if (submitLabel) submitLabel.textContent = 'Simpan Ketidakhadiran';
  }
}

function loadExistingAbsenceIntoForm() {
  if (absExistingMatch) editAbsenceRecord(absExistingMatch);
}

function editAbsenceRecord(rec) {
  const cls = ABS_CLASSES.find((c) => c.id === rec.classId);
  const gEl = document.getElementById('abs-grade');
  const cEl = document.getElementById('abs-class');
  const sEl = document.getElementById('abs-student');
  if (gEl && cls) {
    gEl.value = cls.gradeLevel || 'ALL';
    gEl.dispatchEvent(new Event('change'));
  }
  if (cEl) {
    cEl.value = rec.classId || '';
    cEl.dispatchEvent(new Event('change'));
  }
  if (sEl) sEl.value = rec.studentId || '';
  if (document.getElementById('abs-date')) document.getElementById('abs-date').value = rec.date || ABS_TODAY;
  if (document.getElementById('abs-note')) document.getElementById('abs-note').value = rec.note || '';
  if (document.getElementById('abs-replace-id')) document.getElementById('abs-replace-id').value = rec.id || '';
  setAbsStatusBtn(rec.status || 'Sakit');
  checkAbsDuplicateState();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelEditAbsence() {
  const repEl = document.getElementById('abs-replace-id');
  const noteEl = document.getElementById('abs-note');
  if (repEl) repEl.value = '';
  if (noteEl) noteEl.value = '';
  checkAbsDuplicateState();
}

function confirmDeleteAbsence(id, studentName, status, date) {
  SKSD.confirmModal({
    title: 'Hapus Catatan Ketidakhadiran',
    messageHtml: `Hapus catatan ketidakhadiran siswa <strong>${escHtmlAbs(studentName)}</strong> (<span class="font-semibold text-rose-700">${escHtmlAbs(status)}</span>) pada tanggal <span class="font-mono font-semibold">${escHtmlAbs(date)}</span>?`,
    confirmText: 'Ya, Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('absences_delete', { id });
      SKSD.toast('Catatan ketidakhadiran dihapus.', 'success');
      window.location.reload();
    },
  });
}

// --- TAB KELAS MASUK SEMUA LOGIC ---
function renderQuickFullCards() {
  const grid = document.getElementById('quick-full-grid');
  const counter = document.getElementById('quick-full-counter');
  const gEl = document.getElementById('quick-grade-level');
  const cEl = document.getElementById('quick-class-choice');
  if (!grid || !gEl || !cEl) return;

  const gl = gEl.value;
  const cid = cEl.value;
  const byGrade = gl === 'ALL' ? ABS_CLASSES : ABS_CLASSES.filter((c) => (c.gradeLevel || 'Lainnya') === gl);
  const display = cid === 'ALL' ? byGrade : byGrade.filter((c) => c.id === cid);
  const fullCount = display.filter((c) => ABS_FULL_ATTENDANCE.some((f) => f.classId === c.id && f.date === ABS_TODAY)).length;
  if (counter) counter.textContent = `${fullCount} / ${display.length} kelas 100%`;

  if (!display.length) {
    grid.innerHTML = '<div class="sm:col-span-2 lg:col-span-3 py-8 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-xl">Belum ada data kelas untuk pilihan tingkat ini.</div>';
    return;
  }

  grid.innerHTML = display.map((cls) => {
    const isFull = ABS_FULL_ATTENDANCE.some((f) => f.classId === cls.id && f.date === ABS_TODAY);
    const absCnt = ABS_ABSENCES.filter((a) => a.classId === cls.id && a.date === ABS_TODAY).length;
    const cardCls = isFull
      ? 'bg-emerald-50/70 border-emerald-200'
      : 'bg-gradient-to-br from-slate-50/80 to-emerald-50/30 border-slate-200';
    const subText = isFull ? 'Tercatat masuk semua' : (absCnt > 0 ? `${absCnt} siswa tidak hadir` : 'Belum dicatat hari ini');
    const actionHtml = !ABS_CAN_MANAGE ? '' : (isFull
      ? `<div class="flex items-center gap-2 shrink-0"><span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 font-mono tabular-nums"><i data-lucide="check-circle-2" class="w-4 h-4"></i> 100%</span><button type="button" onclick="quickFullToday('${escHtmlAbs(cls.id)}')" class="px-2.5 py-1 text-[11px] font-semibold text-emerald-800 bg-white hover:bg-emerald-100 border border-emerald-300 rounded-lg whitespace-nowrap cursor-pointer">Kirim Ulang</button></div>`
      : `<button type="button" onclick="quickFullToday('${escHtmlAbs(cls.id)}')" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg shadow-xs whitespace-nowrap shrink-0 cursor-pointer ${absCnt > 0 ? 'bg-gradient-to-r from-amber-600 to-emerald-600 hover:from-amber-700 hover:to-emerald-700' : 'bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700'}">${absCnt > 0 ? 'Timpa Masuk Semua' : 'Masuk Semua'}</button>`
    );
    return `<div class="border rounded-xl p-3.5 flex items-center justify-between gap-3 transition-colors ${cardCls}"><div class="min-w-0"><div class="flex items-center gap-2"><span class="text-sm font-semibold text-slate-900 truncate">${escHtmlAbs(cls.name)}</span><span class="text-[11px] font-medium text-slate-500 shrink-0">${escHtmlAbs(cls.gradeLevel || '')}</span></div><div class="text-xs text-slate-500 mt-0.5">${subText}</div></div>${actionHtml}</div>`;
  }).join('');
  if (window.lucide) lucide.createIcons();
}

async function quickFullToday(classId) {
  try {
    await SKSD.post('full_attendance_create', {
      date: ABS_TODAY,
      classId,
      note: 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)',
    });
    SKSD.toast('Status kelas masuk semua hari ini tersimpan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal mencatat kelas masuk semua.', 'error');
  }
}

let fullExistingMatch = null;
function checkFullDuplicateState() {
  const dateEl = document.getElementById('full-date');
  const gradeEl = document.getElementById('full-grade-level');
  const classEl = document.getElementById('full-class-select');
  const repEl = document.getElementById('full-replace-id');
  const banner = document.getElementById('full-overwrite-banner');
  const txt = document.getElementById('full-overwrite-text');
  const loadBtn = document.getElementById('full-load-existing-btn');
  const cancelBtn = document.getElementById('full-cancel-edit-btn');
  const submitBtn = document.getElementById('full-submit-btn');
  const submitLabel = document.getElementById('full-submit-label');
  if (!dateEl || !classEl || !banner) return;

  const d = dateEl.value;
  const gVal = gradeEl ? gradeEl.value : 'ALL';
  const cid = classEl.value;
  const editingId = repEl ? repEl.value : '';
  if (!gVal || !cid) {
    fullExistingMatch = null;
    banner.classList.add('hidden');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.className = 'w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700';
    }
    if (submitLabel) submitLabel.textContent = 'Simpan Masuk Semua';
    return;
  }
  if (submitBtn) submitBtn.disabled = false;
  fullExistingMatch = ABS_FULL_ATTENDANCE.find((f) => f.classId === cid && f.date === d) || null;
  const absConflicts = ABS_ABSENCES.filter((a) => a.classId === cid && a.date === d);

  if (editingId || fullExistingMatch || absConflicts.length > 0) {
    banner.classList.remove('hidden');
    if (fullExistingMatch) {
      txt.innerHTML = `<span class="font-semibold">${editingId ? 'Mode Perbaikan / Kirim Ulang: ' : 'Data sudah tersimpan: '}</span>Kelas ini sudah tercatat <span class="font-semibold">Masuk Semua</span> pada tanggal <span class="font-mono">${escHtmlAbs(d)}</span>. Mengirim ulang akan langsung menimpa data lama.`;
    } else if (absConflicts.length > 0) {
      txt.innerHTML = `<span class="font-semibold">${editingId ? 'Mode Perbaikan / Kirim Ulang: ' : 'Data sudah tersimpan: '}</span>Terdapat <span class="font-semibold">${absConflicts.length} catatan Sakit/Izin/Alpha</span> pada tanggal <span class="font-mono">${escHtmlAbs(d)}</span>. Mengirim Kelas Masuk Semua akan langsung menimpa data ketidakhadiran tersebut.`;
    } else {
      txt.innerHTML = `<span class="font-semibold">Mode Perbaikan / Kirim Ulang: </span>Mengirim ulang akan mengganti catatan lama yang dipilih dengan data terbaru.`;
    }
    if (loadBtn) loadBtn.classList.toggle('hidden', !(fullExistingMatch && !editingId));
    if (cancelBtn) cancelBtn.classList.toggle('hidden', !editingId);
    if (submitBtn) submitBtn.className = 'w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-indigo-600 to-emerald-600 hover:from-indigo-700 hover:to-emerald-700';
    if (submitLabel) submitLabel.textContent = 'Kirim Ulang & Timpa Data';
  } else {
    banner.classList.add('hidden');
    if (submitBtn) submitBtn.className = 'w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700';
    if (submitLabel) submitLabel.textContent = 'Simpan Masuk Semua';
  }
}

function loadExistingFullIntoForm() {
  if (fullExistingMatch) editFullRecord(fullExistingMatch);
}

function editFullRecord(rec) {
  const cls = ABS_CLASSES.find((c) => c.id === rec.classId);
  const gEl = document.getElementById('full-grade-level');
  const cEl = document.getElementById('full-class-select');
  if (gEl && cls) {
    gEl.value = cls.gradeLevel || 'ALL';
    gEl.dispatchEvent(new Event('change'));
  }
  if (cEl) cEl.value = rec.classId || '';
  if (document.getElementById('full-date')) document.getElementById('full-date').value = rec.date || ABS_TODAY;
  if (document.getElementById('full-replace-id')) document.getElementById('full-replace-id').value = rec.id || '';
  checkFullDuplicateState();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelEditFull() {
  const repEl = document.getElementById('full-replace-id');
  if (repEl) repEl.value = '';
  checkFullDuplicateState();
}

function confirmDeleteFull(id, className, date) {
  SKSD.confirmModal({
    title: 'Hapus Arsip Kelas Masuk Semua',
    messageHtml: `Hapus arsip kelas masuk semua <strong>${escHtmlAbs(className)}</strong> pada tanggal <span class="font-mono font-semibold">${escHtmlAbs(date)}</span>?`,
    confirmText: 'Ya, Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('full_attendance_delete', { id });
      SKSD.toast('Arsip kelas masuk semua dihapus.', 'success');
      window.location.reload();
    },
  });
}

function toggleDeleteAllFullBanner(show) {
  const b = document.getElementById('confirm-delete-all-full-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllFull() {
  const btn = document.getElementById('btn-confirm-delete-all-full');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('full_attendance_delete_all', {});
    SKSD.toast('Semua arsip kelas masuk semua berhasil dihapus.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('absensi-masuk-semua'), 300);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus arsip kelas masuk semua.', 'error');
    if (btn) btn.disabled = false;
  }
}

// --- TAB KALENDER LOGIC ---
let calMode = 'online';
let calFillFilter = 'ALL';
let calDailyClassTab = 'ALL';
let calDailyAbsenceFilter = 'ALL';
let calDailySearchQuery = '';
let calHolidayError = '';
let calAutoSyncEnabled = true;
let calSyncCountdown = 10;
let calIsSyncing = false;
let calLastSyncedTime = (new Date()).toTimeString().slice(0, 8);
let calSyncTimer = null;

function updateCalSyncDisplay() {
  const cdEl = document.getElementById('cal-sync-countdown');
  const dotEl = document.getElementById('cal-sync-dot');
  const toggleBtn = document.getElementById('cal-sync-toggle-btn');
  const spinEl = document.getElementById('cal-sync-spinner');
  const manualSpinEl = document.getElementById('cal-manual-spinner');
  const syncTimeEl = document.getElementById('cal-last-sync-time');

  if (cdEl) {
    cdEl.textContent = calAutoSyncEnabled ? `Auto-sync ${calSyncCountdown}d` : 'Sync Dijeda';
  }
  if (dotEl) {
    dotEl.className = `w-1.5 h-1.5 rounded-full ${calAutoSyncEnabled ? 'bg-emerald-300' : 'bg-slate-400'}`;
  }
  if (toggleBtn) {
    toggleBtn.title = calAutoSyncEnabled
      ? `Pembaruan data otomatis aktif setiap 10 detik. Terakhir diperbarui ${calLastSyncedTime}. Klik untuk menjeda.`
      : 'Pembaruan data otomatis sedang dijeda. Klik untuk mengaktifkan kembali.';
    toggleBtn.className = `inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold transition-all cursor-pointer border ${
      calAutoSyncEnabled
        ? 'bg-white/20 hover:bg-white/30 border-white/30 text-white shadow-2xs'
        : 'bg-black/25 hover:bg-black/35 border-white/20 text-white/70'
    }`;
  }
  if (spinEl) {
    spinEl.classList.toggle('animate-spin', calIsSyncing);
  }
  if (manualSpinEl) {
    manualSpinEl.classList.toggle('animate-spin', calIsSyncing);
  }
  if (syncTimeEl) {
    syncTimeEl.textContent = `Sync: ${calLastSyncedTime}`;
  }
}

async function fetchCalendarLatestData() {
  if (calIsSyncing) return;
  calIsSyncing = true;
  updateCalSyncDisplay();
  try {
    const res = await SKSD.get('state', { sections: 'absences,fullAttendance' });
    if (res && Array.isArray(res.absences) && Array.isArray(res.fullAttendance)) {
      ABS_ABSENCES = res.absences;
      ABS_FULL_ATTENDANCE = res.fullAttendance;
      calLastSyncedTime = (new Date()).toTimeString().slice(0, 8);
      renderCalendarSection();
    }
  } catch (err) {
    console.warn('Auto-sync calendar failed:', err);
  } finally {
    calIsSyncing = false;
    updateCalSyncDisplay();
  }
}

function triggerManualCalendarSync() {
  calSyncCountdown = 10;
  fetchCalendarLatestData();
}

function toggleCalendarAutoSync() {
  calAutoSyncEnabled = !calAutoSyncEnabled;
  if (calAutoSyncEnabled) {
    calSyncCountdown = 10;
    fetchCalendarLatestData();
  }
  updateCalSyncDisplay();
}

function initCalendarAutoSync() {
  if (calSyncTimer) {
    clearInterval(calSyncTimer);
    calSyncTimer = null;
  }
  if (ABS_SECTION !== 'kalender') return;

  calSyncTimer = setInterval(() => {
    if (ABS_SECTION !== 'kalender' || !calAutoSyncEnabled) return;
    if (typeof document !== 'undefined' && document.visibilityState !== 'visible') return;

    calSyncCountdown--;
    if (calSyncCountdown <= 0) {
      calSyncCountdown = 10;
      fetchCalendarLatestData();
    }
    updateCalSyncDisplay();
  }, 1000);
}

function setCalFillFilter(f) {
  calFillFilter = f === 'FILLED' || f === 'EMPTY' ? f : 'ALL';
  renderCalendarSection();
}
function setCalDailyClassTab(tab) {
  calDailyClassTab = tab === 'FILLED' || tab === 'EMPTY' ? tab : 'ALL';
  renderCalendarSection();
}
function setCalDailyAbsenceFilter(st) {
  calDailyAbsenceFilter = (st === 'Sakit' || st === 'Izin' || st === 'Alpha') ? st : 'ALL';
  renderCalendarSection();
}
function setCalDailySearchQuery(val) {
  calDailySearchQuery = String(val || '');
  renderCalendarSection();
}
try {
  const savedMode = window.localStorage.getItem('sksd_attendance_calendar_mode');
  if (savedMode === 'offline' || savedMode === 'online') calMode = savedMode;
} catch {}
let calHolidays = ABS_INIT_HOLIDAY || { year: Number(ABS_SELECTED_MONTH.slice(0, 4)), holidays: [], source: 'Offline' };
let calSelectedDate = ABS_TODAY.startsWith(ABS_SELECTED_MONTH) ? ABS_TODAY : `${ABS_SELECTED_MONTH}-01`;

function getActiveHolidayMap() {
  const map = {};
  if (calMode !== 'online' || !calHolidays || !Array.isArray(calHolidays.holidays)) return map;
  calHolidays.holidays.forEach((h) => {
    if (h && h.date) map[h.date] = h;
  });
  return map;
}

function formatFullIndoDateJs(dateStr) {
  const [y, m, d] = dateStr.split('-').map(Number);
  if (!y || !m || !d) return dateStr;
  const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const dt = new Date(y, m - 1, d);
  return `${days[dt.getDay()]}, ${d} ${months[m - 1]} ${y}`;
}

function getCalInitials(name) {
  const parts = String(name || '').trim().split(/\s+/);
  if (!parts[0]) return 'S';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function setCalendarMode(mode) {
  calMode = mode === 'offline' ? 'offline' : 'online';
  try { window.localStorage.setItem('sksd_attendance_calendar_mode', calMode); } catch {}
  renderCalendarSection();
}

async function refreshCalendarHolidays() {
  const yr = Number(ABS_SELECTED_MONTH.slice(0, 4)) || new Date().getFullYear();
  const btn = document.getElementById('cal-refresh-holiday-btn');
  if (btn) btn.disabled = true;
  calHolidayError = '';
  try {
    const res = await SKSD.get('holidays', { year: String(yr), refresh: '1' });
    calHolidays = res;
    SKSD.toast('Daftar tanggal merah berhasil diperbarui.', 'success');
    renderCalendarSection();
  } catch (err) {
    calHolidayError = err.message || 'Gagal menyinkronkan tanggal merah.';
    SKSD.toast(calHolidayError, 'error');
    renderCalendarSection();
  } finally {
    if (btn) btn.disabled = false;
  }
}

function renderCalendarSection() {
  const gridEl = document.getElementById('calendar-grid-cells');
  if (!gridEl) return;

  const btnOn = document.getElementById('cal-btn-online');
  const btnOff = document.getElementById('cal-btn-offline');
  const refBtn = document.getElementById('cal-refresh-holiday-btn');
  const topKpiGrid = document.getElementById('cal-top-kpi-grid');
  const holErrEl = document.getElementById('cal-holiday-error');
  const holErrTextEl = document.getElementById('cal-holiday-error-text');
  const headerClsCountEl = document.getElementById('cal-header-class-count');
  const fillReadoutEl = document.getElementById('cal-fill-summary-readout');
  const monthHolBar = document.getElementById('cal-month-holidays-bar');
  const filtAll = document.getElementById('cal-filt-all');
  const filtFilled = document.getElementById('cal-filt-filled');
  const filtEmpty = document.getElementById('cal-filt-empty');

  if (btnOn) btnOn.className = `inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${calMode === 'online' ? 'bg-emerald-400 text-emerald-950 shadow-xs' : 'text-white/90 hover:bg-white/15'}`;
  if (btnOff) btnOff.className = `inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${calMode === 'offline' ? 'bg-slate-900 text-white shadow-xs' : 'text-white/90 hover:bg-white/15'}`;
  if (refBtn) refBtn.classList.toggle('hidden', calMode !== 'online');

  if (holErrEl) {
    const showErr = calMode === 'online' && Boolean(calHolidayError);
    holErrEl.classList.toggle('hidden', !showErr);
    if (showErr && holErrTextEl) holErrTextEl.textContent = calHolidayError;
  }

  if (filtAll) filtAll.className = `px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${calFillFilter === 'ALL' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white text-slate-700 border-slate-200 hover:bg-indigo-50'}`;
  if (filtFilled) filtFilled.className = `inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${calFillFilter === 'FILLED' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'}`;
  if (filtEmpty) filtEmpty.className = `inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${calFillFilter === 'EMPTY' ? 'bg-amber-500 text-white border-amber-500 shadow-xs' : 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100'}`;

  const yr = Number(ABS_SELECTED_MONTH.slice(0, 4));
  const mo = Number(ABS_SELECTED_MONTH.slice(5, 7));
  const daysInMonth = new Date(yr, mo, 0).getDate();
  const firstJsDay = new Date(yr, mo - 1, 1).getDay();
  const leadingBlanks = firstJsDay === 0 ? 6 : firstJsDay - 1;
  const holidayMap = getActiveHolidayMap();

  const allowedClassSet = new Set(Array.isArray(ABS_ALLOWED_CLASS_IDS) ? ABS_ALLOWED_CLASS_IDS : []);
  const matchesCalendarClass = (cid) => {
    if (ABS_FILTER_CLASS_ID !== 'ALL') return cid === ABS_FILTER_CLASS_ID;
    if (ABS_FILTER_GRADE !== 'ALL') return allowedClassSet.has(cid);
    return true;
  };
  const scopedClasses = ABS_CLASSES.filter((c) => matchesCalendarClass(c.id));
  const scopedClassIdSet = new Set(scopedClasses.map((c) => c.id));
  const totalScoped = scopedClasses.length;
  if (headerClsCountEl) headerClsCountEl.textContent = `${totalScoped} kelas aktif`;

  const dailyMap = {};
  const ensureEntry = (d) => {
    if (!dailyMap[d]) {
      dailyMap[d] = { sakit: 0, izin: 0, alpha: 0, absences: [], fullList: [], recordedClassIds: new Set() };
    }
    return dailyMap[d];
  };

  let monthSakit = 0, monthIzin = 0, monthAlpha = 0, monthFull = 0;
  let datesWithFull = 0, filledDatesCount = 0, fullFilledDatesCount = 0, partialFilledDatesCount = 0, emptyEffectiveDatesCount = 0;

  ABS_ABSENCES.forEach((a) => {
    if (!a.date || !a.date.startsWith(ABS_SELECTED_MONTH)) return;
    if (!matchesCalendarClass(a.classId)) return;
    const entry = ensureEntry(a.date);
    if (scopedClassIdSet.has(a.classId)) entry.recordedClassIds.add(a.classId);
    if (a.status === 'Sakit') { entry.sakit++; monthSakit++; }
    else if (a.status === 'Izin') { entry.izin++; monthIzin++; }
    else if (a.status === 'Alpha') { entry.alpha++; monthAlpha++; }
    entry.absences.push(a);
  });

  ABS_FULL_ATTENDANCE.forEach((f) => {
    if (!f.date || !f.date.startsWith(ABS_SELECTED_MONTH)) return;
    if (!matchesCalendarClass(f.classId)) return;
    const entry = ensureEntry(f.date);
    if (scopedClassIdSet.has(f.classId)) entry.recordedClassIds.add(f.classId);
    entry.fullList.push(f);
    monthFull++;
  });

  for (let d = 1; d <= daysInMonth; d++) {
    const dStr = `${ABS_SELECTED_MONTH}-${String(d).padStart(2, '0')}`;
    const dtObj = new Date(yr, mo - 1, d);
    const isSun = dtObj.getDay() === 0;
    const isSat = dtObj.getDay() === 6;
    const hol = holidayMap[dStr] || null;
    const isEff = !isSun && !isSat && !hol;
    const info = dailyMap[dStr];
    if (info && info.fullList.length > 0) datesWithFull++;
    const recCnt = info ? info.recordedClassIds.size : 0;
    if (recCnt > 0) {
      filledDatesCount++;
      if (totalScoped > 0 && recCnt >= totalScoped) fullFilledDatesCount++;
      else partialFilledDatesCount++;
    } else if (isEff) {
      emptyEffectiveDatesCount++;
    }
  }

  if (filtFilled) filtFilled.innerHTML = `<i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Sudah Terisi (${filledDatesCount})`;
  if (filtEmpty) filtEmpty.innerHTML = `<i data-lucide="clock" class="w-3.5 h-3.5"></i> Belum Terisi (${emptyEffectiveDatesCount})`;
  if (fillReadoutEl) {
    fillReadoutEl.innerHTML = `Lengkap: <strong class="text-emerald-700">${fullFilledDatesCount}</strong> · Sebagian: <strong class="text-indigo-700">${partialFilledDatesCount}</strong>`;
  }

  const monthHolidays = Object.values(holidayMap).filter((h) => h.date && h.date.startsWith(ABS_SELECTED_MONTH)).sort((a, b) => a.date.localeCompare(b.date));

  if (topKpiGrid) {
    topKpiGrid.innerHTML = `
      <div class="rounded-2xl border border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-teal-50/70 overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
        <div class="p-3.5 flex items-center justify-between gap-2">
          <div>
            <div class="text-[11px] font-semibold text-emerald-800">100% Hadir</div>
            <div class="text-2xl font-extrabold text-emerald-950 font-mono tabular-nums mt-0.5">${monthFull}</div>
            <div class="text-[10px] text-emerald-700/80 mt-0.5">${datesWithFull} hari tercatat</div>
          </div>
          <div class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-700 flex items-center justify-center shrink-0">
            <i data-lucide="check-circle-2" class="w-5 h-5"></i>
          </div>
        </div>
      </div>

      <div class="rounded-2xl border border-sky-200 bg-gradient-to-br from-sky-50 via-white to-cyan-50/70 overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-sky-500 to-cyan-500"></div>
        <div class="p-3.5 flex items-center justify-between gap-2">
          <div>
            <div class="text-[11px] font-semibold text-sky-800">Total Sakit</div>
            <div class="text-2xl font-extrabold text-sky-950 font-mono tabular-nums mt-0.5">${monthSakit}</div>
            <div class="text-[10px] text-sky-700/80 mt-0.5">Siswa bulan ini</div>
          </div>
          <div class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">S</div>
        </div>
      </div>

      <div class="rounded-2xl border border-amber-200 bg-gradient-to-br from-amber-50 via-white to-orange-50/70 overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500"></div>
        <div class="p-3.5 flex items-center justify-between gap-2">
          <div>
            <div class="text-[11px] font-semibold text-amber-800">Total Izin</div>
            <div class="text-2xl font-extrabold text-amber-950 font-mono tabular-nums mt-0.5">${monthIzin}</div>
            <div class="text-[10px] text-amber-700/80 mt-0.5">Siswa bulan ini</div>
          </div>
          <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">I</div>
        </div>
      </div>

      <div class="rounded-2xl border border-rose-200 bg-gradient-to-br from-rose-50 via-white to-pink-50/70 overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500"></div>
        <div class="p-3.5 flex items-center justify-between gap-2">
          <div>
            <div class="text-[11px] font-semibold text-rose-800">Total Alpha</div>
            <div class="text-2xl font-extrabold text-rose-950 font-mono tabular-nums mt-0.5">${monthAlpha}</div>
            <div class="text-[10px] text-rose-700/80 mt-0.5">Siswa bulan ini</div>
          </div>
          <div class="w-9 h-9 rounded-xl bg-rose-500/15 text-rose-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">A</div>
        </div>
      </div>

      <div class="col-span-2 sm:col-span-1 rounded-2xl border border-violet-200 bg-gradient-to-br from-indigo-50 via-white to-fuchsia-50/70 overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-fuchsia-500"></div>
        <div class="p-3.5 flex items-center justify-between gap-2">
          <div>
            <div class="text-[11px] font-semibold text-indigo-800">Hari Terisi &amp; Libur</div>
            <div class="text-2xl font-extrabold text-indigo-950 font-mono tabular-nums mt-0.5">
              ${filledDatesCount}<span class="text-xs font-semibold text-fuchsia-700 ml-1.5">/ ${monthHolidays.length} libur</span>
            </div>
            <div class="text-[10px] text-indigo-700/80 mt-0.5">${emptyEffectiveDatesCount} hari belum terisi</div>
          </div>
          <div class="w-9 h-9 rounded-xl bg-violet-500/15 text-violet-700 flex items-center justify-center shrink-0">
            <i data-lucide="sun" class="w-5 h-5"></i>
          </div>
        </div>
      </div>
    `;
  }

  let cellsHtml = '';
  const totalSlots = Math.ceil((leadingBlanks + daysInMonth) / 7) * 7;
  for (let i = 0; i < totalSlots; i++) {
    const dayNum = i - leadingBlanks + 1;
    const isSunday = i % 7 === 6;
    if (dayNum < 1 || dayNum > daysInMonth) {
      cellsHtml += `<div class="min-h-[78px] sm:min-h-[88px] rounded-xl border border-dashed border-slate-200/60 ${isSunday ? 'bg-rose-50/20' : 'bg-slate-50/40'}"></div>`;
      continue;
    }
    const dStr = `${ABS_SELECTED_MONTH}-${String(dayNum).padStart(2, '0')}`;
    const info = dailyMap[dStr];
    const hol = holidayMap[dStr] || null;
    const isRed = isSunday || Boolean(hol);
    const isToday = dStr === ABS_TODAY;
    const isSel = dStr === calSelectedDate;
    const dtObjCell = new Date(yr, mo - 1, dayNum);
    const isSaturday = dtObjCell.getDay() === 6;
    const recordedCount = info ? info.recordedClassIds.size : 0;
    const isFilled = recordedCount > 0;
    const isFullyFilled = totalScoped > 0 && recordedCount >= totalScoped;
    const isEffDay = !isRed && !isSaturday;
    const isEmptyEff = !isFilled && isEffDay;
    const isDimmed = (calFillFilter === 'FILLED' && !isFilled) || (calFillFilter === 'EMPTY' && !isEmptyEff);

    const fullCount = info ? info.fullList.length : 0;
    const sakitCount = info ? info.sakit : 0;
    const izinCount = info ? info.izin : 0;
    const alphaCount = info ? info.alpha : 0;
    const metricSum = fullCount + sakitCount + izinCount + alphaCount;
    const wFull = metricSum > 0 ? (fullCount / metricSum) * 100 : 0;
    const wSakit = metricSum > 0 ? (sakitCount / metricSum) * 100 : 0;
    const wIzin = metricSum > 0 ? (izinCount / metricSum) * 100 : 0;
    const wAlpha = metricSum > 0 ? (alphaCount / metricSum) * 100 : 0;

    const cellSurfaceClass = isSel
      ? (hol
          ? 'border-rose-500 bg-gradient-to-br from-rose-100 via-pink-50 to-white ring-2 ring-rose-500 ring-offset-1 shadow-md z-10'
          : isToday
          ? 'border-amber-500 bg-gradient-to-br from-amber-100 via-yellow-50 to-white ring-2 ring-amber-500 ring-offset-1 shadow-md z-10'
          : 'border-indigo-600 bg-gradient-to-br from-indigo-100 via-sky-50 to-white ring-2 ring-indigo-600 ring-offset-1 shadow-md z-10')
      : hol
      ? 'border-rose-300 bg-gradient-to-br from-rose-50 via-pink-50/90 to-rose-100/60 hover:border-rose-400 hover:shadow-sm'
      : isToday
      ? 'border-amber-400 bg-gradient-to-br from-amber-50 via-yellow-50/90 to-orange-50/80 hover:border-amber-500 hover:shadow-sm'
      : isSunday
      ? 'border-rose-200/80 bg-rose-50/45 hover:border-rose-300'
      : (isFullyFilled && (!info || (sakitCount === 0 && izinCount === 0 && alphaCount === 0)))
      ? 'border-emerald-300 bg-gradient-to-br from-emerald-50 via-teal-50/70 to-white hover:border-emerald-400 hover:shadow-sm'
      : isFullyFilled
      ? 'border-teal-300 bg-gradient-to-br from-teal-50/90 via-emerald-50/40 to-sky-50/50 hover:border-teal-400 hover:shadow-sm'
      : isFilled
      ? 'border-sky-300 bg-gradient-to-br from-sky-50/90 via-indigo-50/50 to-white hover:border-indigo-400 hover:shadow-sm'
      : isEmptyEff
      ? 'border-dashed border-slate-300/90 bg-white/85 hover:border-amber-400 hover:bg-amber-50/35'
      : 'border-violet-200/60 bg-violet-50/25 hover:border-violet-300';

    const numCls = isSel
      ? (hol ? 'text-rose-900' : (isToday ? 'text-amber-950' : 'text-indigo-950'))
      : (isRed ? 'text-rose-600' : (isToday ? 'text-amber-800' : (isFullyFilled ? 'text-emerald-900' : (isFilled ? 'text-indigo-900' : 'text-slate-700'))));

    const topIndicator = isToday
      ? '<span class="px-1 py-0.5 rounded bg-amber-500 text-white text-[8px] font-extrabold uppercase leading-none">Kini</span>'
      : hol
      ? '<i data-lucide="sun" class="w-3.5 h-3.5 text-rose-500 shrink-0"></i>'
      : isFullyFilled
      ? '<i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>'
      : (isFilled && totalScoped > 0
          ? `<span class="text-[9px] font-mono font-bold text-indigo-700 leading-none">${recordedCount}/${totalScoped}</span>`
          : '');

    let bodyHtml = '';
    if (hol) {
      bodyHtml += `<div class="px-1 py-0.5 rounded-md bg-rose-500/15 border border-rose-300/70 text-rose-900 text-[9px] font-bold leading-tight truncate" title="${escHtmlAbs(hol.name)}">${escHtmlAbs(hol.name)}</div>`;
    }
    if (isFilled) {
      let inner = '';
      if (fullCount > 0) {
        inner += `<div class="px-1 py-0.5 rounded-md bg-emerald-500 text-white text-[9px] font-bold font-mono tabular-nums leading-none truncate shadow-2xs">✓ ${fullCount} kls</div>`;
      }
      if (sakitCount > 0 || izinCount > 0 || alphaCount > 0) {
        inner += '<div class="flex flex-wrap items-center gap-0.5">'
          + (sakitCount > 0 ? `<span title="Sakit: ${sakitCount}" class="px-1 py-0.5 rounded bg-sky-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none">S${sakitCount}</span>` : '')
          + (izinCount > 0 ? `<span title="Izin: ${izinCount}" class="px-1 py-0.5 rounded bg-amber-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none">I${izinCount}</span>` : '')
          + (alphaCount > 0 ? `<span title="Alpha: ${alphaCount}" class="px-1 py-0.5 rounded bg-rose-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none">A${alphaCount}</span>` : '')
          + '</div>';
      }
      bodyHtml += `<div class="space-y-1">${inner}</div>`;
    }

    const svgBar = metricSum > 0
      ? `<svg viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true" class="w-full h-1 rounded-full overflow-hidden mt-1.5 bg-slate-200/70 shrink-0"><rect x="0" y="0" width="${wFull}" height="4" fill="#10b981"/><rect x="${wFull}" y="0" width="${wSakit}" height="4" fill="#0ea5e9"/><rect x="${wFull + wSakit}" y="0" width="${wIzin}" height="4" fill="#f59e0b"/><rect x="${wFull + wSakit + wIzin}" y="0" width="${wAlpha}" height="4" fill="#f43f5e"/></svg>`
      : '';

    const titleTip = hol
      ? `${hol.name} (${hol.category || 'Libur'})`
      : (isFilled ? `Terisi ${recordedCount}/${totalScoped} kelas` : (isEmptyEff ? 'Belum ada data absensi' : ''));

    cellsHtml += `<button type="button" onclick="selectCalendarDate('${dStr}')" title="${escHtmlAbs(titleTip)}" class="min-h-[78px] sm:min-h-[88px] p-1.5 rounded-xl border text-left flex flex-col justify-between transition-transform duration-150 cursor-pointer relative overflow-hidden hover:-translate-y-0.5 ${isDimmed ? 'opacity-30' : ''} ${cellSurfaceClass}">
      <div class="flex items-center justify-between gap-1 w-full">
        <span class="font-mono font-extrabold text-xs sm:text-sm tabular-nums leading-none ${numCls}">${dayNum}</span>
        ${topIndicator}
      </div>
      <div class="space-y-1 mt-1 w-full">${bodyHtml}</div>
      ${svgBar}
    </button>`;
  }
  gridEl.innerHTML = cellsHtml;

  if (monthHolBar) {
    if (calMode === 'online' && monthHolidays.length > 0) {
      monthHolBar.classList.remove('hidden');
      monthHolBar.innerHTML = '<span class="text-[11px] font-bold text-rose-700 shrink-0">Hari Libur Bulan Ini:</span>' + monthHolidays.map((h) => `
        <button type="button" onclick="selectCalendarDate('${h.date}')" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${calSelectedDate === h.date ? 'bg-rose-600 text-white border-rose-700 shadow-xs' : 'bg-white text-rose-800 border-rose-200 hover:bg-rose-50'}">
          <span class="font-mono tabular-nums">${escHtmlAbs(h.date.slice(8))}</span><span aria-hidden="true">·</span><span class="truncate max-w-[160px]">${escHtmlAbs(h.name)}</span>
        </button>
      `).join('');
    } else {
      monthHolBar.classList.add('hidden');
    }
  }

  // Detail Panel
  const selHol = holidayMap[calSelectedDate] || null;
  const selParts = calSelectedDate.split('-').map(Number);
  const selDateObj = selParts[0] && selParts[1] && selParts[2] ? new Date(selParts[0], selParts[1] - 1, selParts[2]) : null;
  const selSun = selDateObj ? (selDateObj.getDay() === 0) : false;
  const selSat = selDateObj ? (selDateObj.getDay() === 6) : false;
  const dayData = dailyMap[calSelectedDate] || { sakit: 0, izin: 0, alpha: 0, absences: [], fullList: [], recordedClassIds: new Set() };

  const homeroomList = Array.isArray(ABS_HOMEROOM_TEACHERS) ? ABS_HOMEROOM_TEACHERS : [];
  const dayClassStatusList = scopedClasses.map((cls) => {
    const fullRec = dayData.fullList.find((f) => f.classId === cls.id) || null;
    const clsAbsences = dayData.absences.filter((a) => a.classId === cls.id);
    const sCount = clsAbsences.filter((a) => a.status === 'Sakit').length;
    const iCount = clsAbsences.filter((a) => a.status === 'Izin').length;
    const aCount = clsAbsences.filter((a) => a.status === 'Alpha').length;
    const isFilled = Boolean(fullRec) || clsAbsences.length > 0;
    const wali = homeroomList.find((t) => t.classId === cls.id);
    const waliName = (wali && wali.name) || (cls.homeroomTeacher ? String(cls.homeroomTeacher).trim() : '');
    return { cls, waliName, fullRec, clsAbsences, sCount, iCount, aCount, isFilled };
  });
  const filledDayClasses = dayClassStatusList.filter((item) => item.isFilled);
  const emptyDayClasses = dayClassStatusList.filter((item) => !item.isFilled);
  const displayedDayClasses = calDailyClassTab === 'FILLED' ? filledDayClasses : (calDailyClassTab === 'EMPTY' ? emptyDayClasses : dayClassStatusList);
  const dayFillPct = totalScoped > 0 ? Math.round((filledDayClasses.length / totalScoped) * 100) : 0;

  const detailHeader = document.getElementById('cal-detail-header');
  if (detailHeader) {
    const grad = (selHol || selSun)
      ? 'from-rose-600 via-pink-600 to-orange-500'
      : calSelectedDate === ABS_TODAY
      ? 'from-amber-500 via-orange-500 to-rose-500'
      : (totalScoped > 0 && filledDayClasses.length === totalScoped)
      ? 'from-emerald-600 via-teal-600 to-cyan-600'
      : 'from-indigo-600 via-blue-600 to-sky-600';
    detailHeader.className = `p-4 bg-gradient-to-r ${grad} text-white space-y-3`;
  }

  const titleEl = document.getElementById('cal-detail-title');
  const isoEl = document.getElementById('cal-detail-iso');
  const holBadgeEl = document.getElementById('cal-detail-holiday-badge');
  const miniKpiEl = document.getElementById('cal-detail-mini-kpi');
  const classStatusEl = document.getElementById('cal-class-status-section');
  const linkAbs = document.getElementById('cal-link-abs');
  const linkFull = document.getElementById('cal-link-full');
  if (titleEl) titleEl.textContent = formatFullIndoDateJs(calSelectedDate);
  if (isoEl) isoEl.textContent = calSelectedDate;
  if (holBadgeEl) {
    let statusPart = '';
    if (selHol) statusPart = `<span class="inline-flex items-center gap-1.5"><i data-lucide="sun" class="w-3.5 h-3.5"></i>${escHtmlAbs(selHol.name)}</span>`;
    else if (selSun) statusPart = '<span class="inline-flex items-center gap-1.5"><i data-lucide="sun" class="w-3.5 h-3.5"></i>Hari Minggu (Libur)</span>';
    else if (selSat) statusPart = '<span class="inline-flex items-center gap-1.5">Hari Sabtu</span>';
    else statusPart = '<span class="inline-flex items-center gap-1.5"><i data-lucide="school" class="w-3.5 h-3.5"></i>Hari Efektif Belajar</span>';
    const classPart = totalScoped > 0 ? `<span aria-hidden="true">·</span><span class="font-mono tabular-nums">${filledDayClasses.length}/${totalScoped} Kelas Terisi</span>` : '';
    holBadgeEl.innerHTML = statusPart + classPart;
  }
  const syncTimeEl = document.getElementById('cal-last-sync-time');
  if (syncTimeEl) syncTimeEl.textContent = `Sync: ${calLastSyncedTime}`;
  updateCalSyncDisplay();
  const scopeQs = `&grade=${encodeURIComponent(ABS_FILTER_GRADE || 'ALL')}&classId=${encodeURIComponent(ABS_FILTER_CLASS_ID || 'ALL')}`;
  if (linkAbs) linkAbs.href = `index.php?menu=absensi-ketidakhadiran&date=${encodeURIComponent(calSelectedDate)}${scopeQs}`;
  if (linkFull) linkFull.href = `index.php?menu=absensi-masuk-semua&date=${encodeURIComponent(calSelectedDate)}${scopeQs}`;

  if (miniKpiEl) {
    miniKpiEl.innerHTML = `
      <div class="p-2.5 rounded-xl bg-gradient-to-br from-emerald-50 to-teal-50/80 border border-emerald-200 text-center">
        <div class="text-[10px] font-bold text-emerald-800">100%</div>
        <div class="text-base font-extrabold text-emerald-950 font-mono tabular-nums">${dayData.fullList.length}</div>
      </div>
      <div class="p-2.5 rounded-xl bg-gradient-to-br from-sky-50 to-cyan-50/80 border border-sky-200 text-center">
        <div class="text-[10px] font-bold text-sky-800">Sakit</div>
        <div class="text-base font-extrabold text-sky-950 font-mono tabular-nums">${dayData.sakit || 0}</div>
      </div>
      <div class="p-2.5 rounded-xl bg-gradient-to-br from-amber-50 to-orange-50/80 border border-amber-200 text-center">
        <div class="text-[10px] font-bold text-amber-800">Izin</div>
        <div class="text-base font-extrabold text-amber-950 font-mono tabular-nums">${dayData.izin || 0}</div>
      </div>
      <div class="p-2.5 rounded-xl bg-gradient-to-br from-rose-50 to-pink-50/80 border border-rose-200 text-center">
        <div class="text-[10px] font-bold text-rose-800">Alpha</div>
        <div class="text-base font-extrabold text-rose-950 font-mono tabular-nums">${dayData.alpha || 0}</div>
      </div>
    `;
  }

  if (classStatusEl) {
    if (totalScoped === 0) {
      classStatusEl.classList.add('hidden');
    } else {
      classStatusEl.classList.remove('hidden');
      const barColor = dayFillPct === 100 ? '#10b981' : (dayFillPct > 0 ? '#4f46e5' : '#cbd5e1');
      const rowsHtml = displayedDayClasses.length === 0
        ? `<div class="py-3 text-center text-[11px] text-slate-500 bg-white rounded-lg border border-dashed border-slate-200">${calDailyClassTab === 'FILLED' ? 'Belum ada kelas yang terisi data absensi pada tanggal ini.' : 'Semua kelas pada tanggal ini sudah terisi data absensi.'}</div>`
        : `<div class="space-y-1.5 max-h-48 overflow-y-auto pr-0.5 portal-online-scroll">` + displayedDayClasses.map((row) => {
            const rowCls = row.isFilled
              ? (row.fullRec ? 'border-emerald-200 bg-emerald-50/70' : 'border-sky-200 bg-sky-50/60')
              : 'border-dashed border-amber-300/80 bg-white';
            const rightHtml = row.isFilled
              ? `<div class="flex items-center gap-1 shrink-0 flex-wrap justify-end">${row.fullRec ? '<span class="px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-bold">100% Hadir</span>' : ''}${row.clsAbsences.length > 0 ? `<span class="px-2 py-0.5 rounded-md bg-sky-100 text-sky-900 border border-sky-200 text-[10px] font-mono font-bold">S:${row.sCount} I:${row.iCount} A:${row.aCount}</span>` : ''}</div>`
              : `<div class="flex items-center gap-1 shrink-0">${ABS_CAN_MANAGE ? `<a href="index.php?menu=absensi-ketidakhadiran&date=${encodeURIComponent(calSelectedDate)}&grade=${encodeURIComponent(row.cls.gradeLevel || 'ALL')}&classId=${encodeURIComponent(row.cls.id)}" title="Catat S/I/A untuk ${escHtmlAbs(row.cls.name)}" class="px-2 py-0.5 rounded-md bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-bold">+S/I/A</a><a href="index.php?menu=absensi-masuk-semua&date=${encodeURIComponent(calSelectedDate)}&grade=${encodeURIComponent(row.cls.gradeLevel || 'ALL')}&classId=${encodeURIComponent(row.cls.id)}" title="Tandai Masuk Semua 100% untuk ${escHtmlAbs(row.cls.name)}" class="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-[10px] font-bold">✓100%</a>` : ''}</div>`;
            return `<div class="px-2.5 py-2 rounded-xl border flex items-center justify-between gap-2 ${rowCls}"><div class="min-w-0"><div class="flex items-center gap-1.5 text-xs"><span class="font-bold text-slate-900 truncate">${escHtmlAbs(row.cls.name)}</span><span aria-hidden="true" class="text-slate-300">·</span><span class="text-[11px] text-slate-500 shrink-0">${escHtmlAbs(row.cls.gradeLevel || '')}</span></div>${(!row.isFilled && row.waliName) ? `<div class="text-[10px] text-slate-500 truncate">Wali: ${escHtmlAbs(row.waliName)}</div>` : ''}</div>${rightHtml}</div>`;
          }).join('') + `</div>`;

      classStatusEl.innerHTML = `
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="text-xs font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="clipboard-check" class="w-3.5 h-3.5 text-indigo-600"></i>Status Data Kelas</h4>
          <span class="text-[11px] font-mono font-bold text-indigo-700 tabular-nums">${dayFillPct}% terisi</span>
        </div>
        <svg viewBox="0 0 100 6" preserveAspectRatio="none" aria-label="Persentase pengisian kelas ${dayFillPct}%" class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
          <rect x="0" y="0" width="${dayFillPct}" height="6" fill="${barColor}"/>
        </svg>
        <div class="grid grid-cols-3 gap-1">
          <button type="button" onclick="setCalDailyClassTab('ALL')" class="px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${calDailyClassTab === 'ALL' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'}">Semua (${dayClassStatusList.length})</button>
          <button type="button" onclick="setCalDailyClassTab('FILLED')" class="px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${calDailyClassTab === 'FILLED' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'}">Terisi (${filledDayClasses.length})</button>
          <button type="button" onclick="setCalDailyClassTab('EMPTY')" class="px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${calDailyClassTab === 'EMPTY' ? 'bg-amber-500 text-white border-amber-500' : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'}">Belum Terisi (${emptyDayClasses.length})</button>
        </div>
        ${rowsHtml}
      `;
    }
  }

  const fullTitle = document.getElementById('cal-detail-full-title');
  const fullListEl = document.getElementById('cal-detail-full-list');
  const absTitle = document.getElementById('cal-detail-abs-title');
  const absFiltersEl = document.getElementById('cal-detail-abs-filters');
  const absSearchWrap = document.getElementById('cal-detail-abs-search-wrap');
  const absListEl = document.getElementById('cal-detail-abs-list');
  if (fullTitle) fullTitle.innerHTML = `<i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600"></i><span>Kelas Masuk Semua (${dayData.fullList.length})</span>`;
  if (fullListEl) {
    fullListEl.innerHTML = dayData.fullList.length === 0
      ? '<div class="px-3 py-2.5 rounded-xl border border-dashed border-slate-200 bg-slate-50/50 text-[11px] text-slate-500 text-center">Belum ada catatan kelas masuk semua.</div>'
      : '<div class="space-y-1.5 max-h-40 overflow-y-auto pr-0.5 portal-online-scroll">' + dayData.fullList.map((item) => {
          const cls = ABS_CLASSES.find((c) => c.id === item.classId);
          return `<div class="p-2.5 rounded-xl border border-emerald-200 bg-gradient-to-r from-emerald-50/80 to-teal-50/40 flex items-start justify-between gap-2"><div class="min-w-0"><div class="flex items-center gap-2 text-xs"><span class="font-bold text-emerald-950">${escHtmlAbs(cls ? cls.name : '—')}</span><span aria-hidden="true" class="text-emerald-400">·</span><span class="font-mono font-bold text-emerald-700 text-[11px]">100% Hadir</span></div>${item.note ? `<div class="text-[11px] text-slate-600 mt-0.5 truncate">${escHtmlAbs(item.note)}</div>` : ''}</div>${ABS_IS_ADMIN ? `<button type="button" onclick="confirmDeleteFull('${escHtmlAbs(item.id)}', '${escHtmlAbs(cls ? cls.name : 'Kelas')}', '${escHtmlAbs(item.date)}')" title="Hapus Catatan" class="p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded cursor-pointer shrink-0"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>` : ''}</div>`;
        }).join('') + '</div>';
  }

  if (absTitle) absTitle.innerHTML = `<i data-lucide="user-x" class="w-3.5 h-3.5 text-rose-600"></i><span>Tidak Hadir (${dayData.absences.length})</span>`;
  if (absFiltersEl) {
    if (dayData.absences.length > 0) {
      absFiltersEl.innerHTML = `<div class="inline-flex rounded-lg border border-slate-200 bg-slate-100/80 p-0.5">` + ['ALL', 'Sakit', 'Izin', 'Alpha'].map((st) => {
        const cnt = st === 'ALL' ? dayData.absences.length : (st === 'Sakit' ? dayData.sakit : (st === 'Izin' ? dayData.izin : dayData.alpha));
        const activeCls = calDailyAbsenceFilter === st
          ? (st === 'Sakit' ? 'bg-sky-600 text-white' : (st === 'Izin' ? 'bg-amber-500 text-white' : (st === 'Alpha' ? 'bg-rose-600 text-white' : 'bg-indigo-600 text-white')))
          : 'text-slate-600 hover:text-slate-900';
        return `<button type="button" onclick="setCalDailyAbsenceFilter('${st}')" class="px-2 py-0.5 text-[10px] font-bold rounded-md transition-colors cursor-pointer ${activeCls}">${st === 'ALL' ? 'Semua' : st} (${cnt})</button>`;
      }).join('') + `</div>`;
    } else {
      absFiltersEl.innerHTML = '';
    }
  }
  if (absSearchWrap) absSearchWrap.classList.toggle('hidden', dayData.absences.length <= 4);

  const dayAbsFiltered = dayData.absences.filter((a) => {
    if (calDailyAbsenceFilter !== 'ALL' && a.status !== calDailyAbsenceFilter) return false;
    if (calDailySearchQuery.trim()) {
      const q = calDailySearchQuery.toLowerCase();
      const stu = ABS_STUDENTS.find((s) => s.id === a.studentId);
      const cls = ABS_CLASSES.find((c) => c.id === a.classId);
      const match = (stu && stu.name && stu.name.toLowerCase().includes(q))
        || (stu && stu.nis && stu.nis.toLowerCase().includes(q))
        || (cls && cls.name && cls.name.toLowerCase().includes(q))
        || (a.note && a.note.toLowerCase().includes(q));
      return Boolean(match);
    }
    return true;
  });

  if (absListEl) {
    if (dayData.absences.length === 0) {
      absListEl.innerHTML = '<div class="px-3 py-3 rounded-xl border border-dashed border-emerald-200 bg-emerald-50/30 text-center"><div class="text-[11px] font-bold text-emerald-800">Nihil Ketidakhadiran</div><div class="text-[10px] text-slate-500">Tidak ada siswa Sakit, Izin, atau Alpha.</div></div>';
    } else if (dayAbsFiltered.length === 0) {
      absListEl.innerHTML = `<div class="px-3 py-3 rounded-xl border border-dashed border-slate-200 text-center text-[11px] text-slate-500">Tidak ada siswa berstatus &ldquo;${escHtmlAbs(calDailyAbsenceFilter)}&rdquo;.</div>`;
    } else {
      absListEl.innerHTML = '<div class="space-y-1.5 max-h-64 overflow-y-auto pr-0.5 portal-online-scroll">' + dayAbsFiltered.map((item) => {
        const stu = ABS_STUDENTS.find((s) => s.id === item.studentId);
        const cls = ABS_CLASSES.find((c) => c.id === item.classId);
        const initials = getCalInitials(stu ? stu.name : 'Siswa');
        const rowTone = item.status === 'Sakit' ? 'border-sky-200/80 bg-sky-50/35 hover:border-sky-300' : (item.status === 'Izin' ? 'border-amber-200/80 bg-amber-50/35 hover:border-amber-300' : 'border-rose-200/80 bg-rose-50/35 hover:border-rose-300');
        const avatarGrad = item.status === 'Sakit' ? 'from-sky-500 to-cyan-600' : (item.status === 'Izin' ? 'from-amber-500 to-orange-500' : 'from-rose-500 to-pink-600');
        const statusTxt = item.status === 'Sakit' ? 'text-sky-700' : (item.status === 'Izin' ? 'text-amber-700' : 'text-rose-700');
        return `<div class="p-2.5 rounded-xl border flex items-start justify-between gap-2 ${rowTone}"><div class="flex items-start gap-2.5 min-w-0"><div class="w-8 h-8 rounded-xl flex items-center justify-center text-[11px] font-extrabold shrink-0 text-white shadow-2xs bg-gradient-to-br ${avatarGrad}">${escHtmlAbs(initials)}</div><div class="min-w-0"><div class="flex flex-wrap items-center gap-1.5 text-xs"><span class="font-extrabold ${statusTxt}">${escHtmlAbs(item.status)}</span><span aria-hidden="true" class="text-slate-300">·</span><span class="font-bold text-slate-900 truncate">${escHtmlAbs(stu ? stu.name : 'Siswa')}</span></div><div class="text-[11px] text-slate-500 mt-0.5 font-mono tabular-nums">${escHtmlAbs(cls ? cls.name : '—')} · NIS ${escHtmlAbs(stu ? stu.nis : '—')}</div>${item.note ? `<div class="text-[11px] text-slate-600 mt-1 italic">&ldquo;${escHtmlAbs(item.note)}&rdquo;</div>` : ''}</div></div>${ABS_IS_ADMIN ? `<button type="button" onclick="confirmDeleteAbsence('${escHtmlAbs(item.id)}', '${escHtmlAbs(stu ? stu.name : 'Siswa')}', '${escHtmlAbs(item.status)}', '${escHtmlAbs(item.date)}')" title="Hapus Catatan" class="p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded cursor-pointer shrink-0"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>` : ''}</div>`;
      }).join('') + '</div>';
    }
  }
  if (window.lucide) lucide.createIcons();
}

function selectCalendarDate(dateStr) {
  calSelectedDate = dateStr;
  renderCalendarSection();
}

// --- REKAP SEARCH & EXPORTS & DELETE ALL ABSENCES ---
function filterRecapRowsLive() {
  const input = document.getElementById('rekap-search-input');
  const q = input ? input.value.trim().toLowerCase() : '';
  const onlyIncEl = document.getElementById('mbolos-only-incidents-cb');
  const onlyWithIncidents = onlyIncEl ? onlyIncEl.checked : false;
  const rows = Array.from(document.querySelectorAll('.recap-student-row'));
  let shown = 0;
  let ts = 0, ti = 0, ta = 0, tall = 0;
  rows.forEach((tr) => {
    const hay = tr.getAttribute('data-search') || '';
    const incCount = tr.hasAttribute('data-incidents') ? Number(tr.getAttribute('data-incidents') || 0) : null;
    const matchSearch = !q || hay.includes(q);
    const matchInc = !onlyWithIncidents || incCount === null || incCount > 0;
    const match = matchSearch && matchInc;
    tr.classList.toggle('hidden', !match);
    if (match) {
      shown++;
      const noEl = tr.querySelector('.recap-no');
      if (noEl) noEl.textContent = String(shown);
      if (tr.hasAttribute('data-s')) {
        ts += Number(tr.getAttribute('data-s') || 0);
        ti += Number(tr.getAttribute('data-i') || 0);
        ta += Number(tr.getAttribute('data-a') || 0);
        tall += Number(tr.getAttribute('data-t') || 0);
      }
    }
  });
  const totS = document.getElementById('recap-tot-s');
  const totI = document.getElementById('recap-tot-i');
  const totA = document.getElementById('recap-tot-a');
  const totAll = document.getElementById('recap-tot-all');
  if (totS) totS.textContent = String(ts);
  if (totI) totI.textContent = String(ti);
  if (totA) totA.textContent = String(ta);
  if (totAll) totAll.textContent = String(tall);
  const emptyRow = document.getElementById('mbolos-recap-empty-row');
  if (emptyRow) emptyRow.classList.toggle('hidden', shown > 0);
  const subEl = document.getElementById('mbolos-recap-subtitle');
  if (subEl && (ABS_SECTION === 'mbolos-bulanan' || ABS_SECTION === 'mbolos-tahunan')) {
    subEl.textContent = `Menampilkan ${shown} siswa sesuai filter`;
  }
}

function getVisibleRecapRows() {
  return Array.from(document.querySelectorAll('.recap-student-row')).filter((tr) => !tr.classList.contains('hidden'));
}

function exportRecapExcelXlsx() {
  const rows = getVisibleRecapRows();
  if (!rows.length) {
    SKSD.toast('Belum ada data rekap absensi siswa untuk diunduh.', 'warning');
    return;
  }
  let ts = 0, ti = 0, ta = 0, tall = 0;
  const data = rows.map((tr, idx) => {
    const s = Number(tr.dataset.s || 0), i = Number(tr.dataset.i || 0), a = Number(tr.dataset.a || 0), t = Number(tr.dataset.t || 0);
    ts += s; ti += i; ta += a; tall += t;
    return [idx + 1, tr.dataset.nis || '', tr.dataset.name || '', tr.dataset.class || '', s, i, a, t];
  });
  data.push(['', '', 'TOTAL KESELURUHAN', '', ts, ti, ta, tall]);
  SKSD.exportExcelXlsx(
    `rekap-absensi-per-siswa-${ABS_TODAY}.xlsx`,
    'Rekap Per Siswa',
    ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Sakit', 'Izin', 'Alpha', 'Total Tidak Hadir'],
    data,
    [6, 15, 30, 14, 10, 10, 10, 18]
  );
  SKSD.toast('Rekap absensi Excel berhasil diunduh.', 'success');
}

function exportMonthlyCsv() {
  const rows = getVisibleRecapRows().map((tr, idx) => [
    idx + 1, tr.dataset.nis || '', tr.dataset.name || '', tr.dataset.class || '',
    Number(tr.dataset.s || 0), Number(tr.dataset.i || 0), Number(tr.dataset.a || 0), Number(tr.dataset.t || 0),
  ]);
  SKSD.exportCsv(`rekap-absensi-${ABS_SELECTED_MONTH}.csv`, ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Sakit', 'Izin', 'Alpha', 'Total Tidak Hadir'], rows);
}

function exportYearlyCsv() {
  const rows = getVisibleRecapRows().map((tr, idx) => {
    let arr = [];
    try { arr = JSON.parse(tr.getAttribute('data-yearly') || '[]'); } catch {}
    return [idx + 1, ...arr];
  });
  const ayClean = ABS_SELECTED_AY.replace(/\//g, '-');
  SKSD.exportCsv(
    `rekap-absensi-tahunan-${ayClean}.csv`,
    [
      'No', 'NIS', 'Nama Siswa', 'Kelas',
      `Sem 1 Sakit (Jul-Des ${ABS_SEM_START_YEAR})`, `Sem 1 Izin (Jul-Des ${ABS_SEM_START_YEAR})`, `Sem 1 Alpha (Jul-Des ${ABS_SEM_START_YEAR})`, 'Sem 1 Total',
      `Sem 2 Sakit (Jan-Jun ${ABS_SEM_END_YEAR})`, `Sem 2 Izin (Jan-Jun ${ABS_SEM_END_YEAR})`, `Sem 2 Alpha (Jan-Jun ${ABS_SEM_END_YEAR})`, 'Sem 2 Total',
      'Tahunan Sakit', 'Tahunan Izin', 'Tahunan Alpha', 'Total 1 Tahun',
    ],
    rows
  );
}

function toggleDeleteAllAbsBanner(show) {
  const b = document.getElementById('confirm-delete-all-abs-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllAbsences() {
  const btn = document.getElementById('btn-confirm-delete-all-abs');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('absences_delete_all', {});
    SKSD.toast('Semua data absensi berhasil dihapus.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('absensi-ketidakhadiran'), 300);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua data absensi.', 'error');
    if (btn) btn.disabled = false;
  }
}

// --- TAB MBOLOS LOGIC ---
function setMbolosHourPreset(val) {
  const el = document.getElementById('mbolos-hour-slot');
  if (el) el.value = val;
  updateMbolosPresetButtons();
  checkMbolosDuplicateState();
}

function updateMbolosPresetButtons() {
  const val = (document.getElementById('mbolos-hour-slot')?.value || '').trim().toLowerCase();
  document.querySelectorAll('.mbolos-preset-btn').forEach((btn) => {
    const preset = (btn.getAttribute('data-mbolos-preset') || '').trim().toLowerCase();
    const active = preset !== '' && preset === val;
    btn.className = 'mbolos-preset-btn px-2.5 py-1 text-[11px] font-semibold rounded-lg border transition-colors cursor-pointer ' + (
      active
        ? 'bg-rose-600 text-white border-rose-600'
        : 'bg-rose-50/70 text-rose-800 border-rose-200 hover:bg-rose-100'
    );
  });
}

let mbolosExistingMatch = null;
function checkMbolosDuplicateState() {
  const dateEl = document.getElementById('mbolos-date');
  const stuEl = document.getElementById('mbolos-student');
  const hourEl = document.getElementById('mbolos-hour-slot');
  const repEl = document.getElementById('mbolos-replace-id');
  const banner = document.getElementById('mbolos-overwrite-banner');
  const txt = document.getElementById('mbolos-overwrite-text');
  const loadBtn = document.getElementById('mbolos-load-existing-btn');
  const cancelBtn = document.getElementById('mbolos-cancel-edit-btn');
  const submitLabel = document.getElementById('mbolos-submit-label');
  const heading = document.getElementById('mbolos-form-heading');
  if (!dateEl || !stuEl || !hourEl || !banner) return;

  const d = dateEl.value;
  const sid = stuEl.value;
  const hourNorm = (hourEl.value || '').trim().toLowerCase();
  const editingId = repEl ? repEl.value : '';
  mbolosExistingMatch = ABS_TRUANCIES.find((t) =>
    t.studentId === sid &&
    t.date === d &&
    String(t.hourSlot || '').trim().toLowerCase() === hourNorm
  ) || null;

  if (heading) {
    heading.textContent = editingId ? 'Edit Catatan Siswa Mbolos' : 'Catat Siswa Mbolos Jam Pelajaran';
  }
  if (editingId || mbolosExistingMatch) {
    banner.classList.remove('hidden');
    if (mbolosExistingMatch) {
      txt.innerHTML = `<span class="font-semibold">${editingId ? 'Mode Perbaikan: ' : 'Catatan Jam Sama Sudah Ada: '}</span>Siswa ini sudah tercatat mbolos pada <span class="font-semibold">${escHtmlAbs(mbolosExistingMatch.hourSlot)}</span> tanggal <span class="font-mono">${escHtmlAbs(d)}</span>. Menyimpan akan memperbarui catatan lama tersebut.`;
    } else {
      txt.innerHTML = `<span class="font-semibold">Mode Perbaikan: </span>Menyimpan akan memperbarui data mbolos yang sedang diedit.`;
    }
    if (loadBtn) loadBtn.classList.toggle('hidden', !(mbolosExistingMatch && !editingId));
    if (cancelBtn) cancelBtn.classList.toggle('hidden', !editingId);
    if (submitLabel) submitLabel.textContent = 'Perbarui Catatan Mbolos';
  } else {
    banner.classList.add('hidden');
    if (submitLabel) submitLabel.textContent = 'Simpan Siswa Mbolos';
  }
}

function loadExistingMbolosIntoForm() {
  if (mbolosExistingMatch) editMbolosRecord(mbolosExistingMatch);
}

function editMbolosRecord(rec) {
  const cls = ABS_CLASSES.find((c) => c.id === rec.classId);
  const gEl = document.getElementById('mbolos-grade');
  const cEl = document.getElementById('mbolos-class');
  const sEl = document.getElementById('mbolos-student');
  if (gEl && cls && !ABS_LOCK_CLASS) {
    gEl.value = cls.gradeLevel || 'ALL';
    gEl.dispatchEvent(new Event('change'));
  }
  if (cEl && !ABS_LOCK_CLASS) {
    cEl.value = rec.classId || '';
    cEl.dispatchEvent(new Event('change'));
  }
  if (sEl) sEl.value = rec.studentId || '';
  if (document.getElementById('mbolos-date')) document.getElementById('mbolos-date').value = rec.date || ABS_TODAY;
  if (document.getElementById('mbolos-hour-slot')) document.getElementById('mbolos-hour-slot').value = rec.hourSlot || '';
  const subjEl = document.getElementById('mbolos-subject');
  if (subjEl) {
    const targetSubj = String(rec.subject || '').trim();
    if (targetSubj && !Array.from(subjEl.options).some((opt) => opt.value === targetSubj)) {
      const extraOpt = document.createElement('option');
      extraOpt.value = targetSubj;
      extraOpt.textContent = targetSubj;
      subjEl.appendChild(extraOpt);
    }
    subjEl.value = targetSubj;
  }
  if (document.getElementById('mbolos-recorded-by')) document.getElementById('mbolos-recorded-by').value = rec.recordedBy || '';
  if (document.getElementById('mbolos-note')) document.getElementById('mbolos-note').value = rec.note || '';
  if (document.getElementById('mbolos-replace-id')) document.getElementById('mbolos-replace-id').value = rec.id || '';
  updateMbolosPresetButtons();
  checkMbolosDuplicateState();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelEditMbolos() {
  const repEl = document.getElementById('mbolos-replace-id');
  const noteEl = document.getElementById('mbolos-note');
  const subjEl = document.getElementById('mbolos-subject');
  if (repEl) repEl.value = '';
  if (noteEl) noteEl.value = '';
  if (subjEl) subjEl.value = '';
  checkMbolosDuplicateState();
}

function confirmDeleteMbolos(id, studentName, hourSlot, date) {
  SKSD.confirmModal({
    title: 'Hapus Catatan Siswa Mbolos',
    messageHtml: `Hapus catatan mbolos siswa <strong>${escHtmlAbs(studentName)}</strong> (<span class="font-semibold text-rose-700">${escHtmlAbs(hourSlot)}</span>) pada tanggal <span class="font-mono font-semibold">${escHtmlAbs(date)}</span>?`,
    confirmText: 'Ya, Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('truancies_delete', { id });
      SKSD.toast('Catatan siswa mbolos dihapus.', 'success');
      window.location.reload();
    },
  });
}

function toggleDeleteAllMbolosBanner(show) {
  const b = document.getElementById('confirm-delete-all-mbolos-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllMbolos() {
  const btn = document.getElementById('btn-confirm-delete-all-mbolos');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('truancies_delete_all', {});
    SKSD.toast('Semua catatan siswa mbolos berhasil dihapus.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('absensi-mbolos-input'), 300);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus catatan mbolos.', 'error');
    if (btn) btn.disabled = false;
  }
}

function getVisibleMbolosExportRows(selector) {
  return Array.from(document.querySelectorAll(selector))
    .filter((tr) => !tr.classList.contains('hidden'))
    .map((tr, idx) => {
      let arr = [];
      try { arr = JSON.parse(tr.getAttribute('data-export') || '[]'); } catch {}
      return [idx + 1, ...arr];
    });
}

function exportMbolosDailyCsv() {
  const dateVal = document.getElementById('status-kelas-date-filter')?.value || ABS_TODAY;
  const rows = getVisibleMbolosExportRows('.mbolos-daily-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos harian untuk diunduh.', 'warning');
    return;
  }
  SKSD.exportCsv(
    `rekap-mbolos-harian-${dateVal}.csv`,
    ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jam Pelajaran', 'Mata Pelajaran', 'Keterangan', 'Pelapor'],
    rows
  );
}

function exportMbolosDailyExcel() {
  const dateVal = document.getElementById('status-kelas-date-filter')?.value || ABS_TODAY;
  const rows = getVisibleMbolosExportRows('.mbolos-daily-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos harian untuk diunduh.', 'warning');
    return;
  }
  SKSD.exportExcelXlsx(
    `rekap-mbolos-harian-${dateVal}.xlsx`,
    'Rekap Mbolos Harian',
    ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jam Pelajaran', 'Mata Pelajaran', 'Keterangan', 'Pelapor'],
    rows,
    [6, 15, 28, 14, 20, 22, 32, 20]
  );
  SKSD.toast('Rekap mbolos harian Excel berhasil diunduh.', 'success');
}

function exportMbolosMonthlyCsv() {
  const rows = getVisibleMbolosExportRows('.mbolos-monthly-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos bulanan untuk diunduh.', 'warning');
    return;
  }
  SKSD.exportCsv(
    `rekap-mbolos-bulanan-${ABS_SELECTED_MONTH}.csv`,
    ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jumlah Kejadian', 'Jumlah Hari', 'Rincian Tanggal & Jam Pelajaran'],
    rows
  );
}

function exportMbolosMonthlyExcel() {
  const rows = getVisibleMbolosExportRows('.mbolos-monthly-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos bulanan untuk diunduh.', 'warning');
    return;
  }
  SKSD.exportExcelXlsx(
    `rekap-mbolos-bulanan-${ABS_SELECTED_MONTH}.xlsx`,
    'Rekap Mbolos Bulanan',
    ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jumlah Kejadian', 'Jumlah Hari', 'Rincian Tanggal & Jam Pelajaran'],
    rows,
    [6, 15, 28, 14, 16, 14, 48]
  );
  SKSD.toast('Rekap mbolos bulanan Excel berhasil diunduh.', 'success');
}

function getMbolosYearlyHeaders() {
  const h = ['No', 'NIS', 'Nama Siswa', 'Kelas'];
  if (ABS_SEMESTER_FILTER !== 'sem2') h.push(`Sem 1 (Jul-Des ${ABS_SEM_START_YEAR})`);
  if (ABS_SEMESTER_FILTER !== 'sem1') h.push(`Sem 2 (Jan-Jun ${ABS_SEM_END_YEAR})`);
  h.push('Total Kejadian', 'Rincian Tanggal & Jam Pelajaran');
  return h;
}

function exportMbolosYearlyCsv() {
  const rows = getVisibleMbolosExportRows('.mbolos-yearly-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos tahunan untuk diunduh.', 'warning');
    return;
  }
  const ayClean = ABS_SELECTED_AY.replace(/\//g, '-');
  SKSD.exportCsv(
    `rekap-mbolos-tahunan-${ayClean}.csv`,
    getMbolosYearlyHeaders(),
    rows
  );
}

function exportMbolosYearlyExcel() {
  const rows = getVisibleMbolosExportRows('.mbolos-yearly-row');
  if (!rows.length) {
    SKSD.toast('Belum ada data mbolos tahunan untuk diunduh.', 'warning');
    return;
  }
  const ayClean = ABS_SELECTED_AY.replace(/\//g, '-');
  const widths = [6, 15, 28, 14];
  if (ABS_SEMESTER_FILTER !== 'sem2') widths.push(16);
  if (ABS_SEMESTER_FILTER !== 'sem1') widths.push(16);
  widths.push(16, 48);
  SKSD.exportExcelXlsx(
    `rekap-mbolos-tahunan-${ayClean}.xlsx`,
    'Rekap Mbolos Tahunan',
    getMbolosYearlyHeaders(),
    rows,
    widths
  );
  SKSD.toast('Rekap mbolos tahunan Excel berhasil diunduh.', 'success');
}

// Init bindings
bindTieredSelect('abs-grade', 'abs-class', 'abs-student', false);
bindTieredSelect('mbolos-grade', 'mbolos-class', 'mbolos-student', false);
bindTieredSelect('quick-grade-level', 'quick-class-choice', null, true);
bindTieredSelect('full-grade-level', 'full-class-select', null, false, true);
if (ABS_SECTION === 'kalender') {
  renderCalendarSection();
  initCalendarAutoSync();
}
if (document.getElementById('rekap-search-input')?.value || document.getElementById('mbolos-only-incidents-cb')) filterRecapRowsLive();

document.getElementById('abs-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const btn = document.getElementById('abs-submit-btn');
  const m = document.getElementById('abs-msg');
  if (btn) btn.disabled = true;
  if (m) m.classList.add('hidden');
  try {
    await SKSD.post('absences_create', {
      date: document.getElementById('abs-date').value,
      classId: document.getElementById('abs-class').value,
      studentId: document.getElementById('abs-student').value,
      status: document.getElementById('abs-status').value,
      note: document.getElementById('abs-note').value,
      replaceId: document.getElementById('abs-replace-id').value || undefined,
    });
    SKSD.toast('Ketidakhadiran berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    if (m) {
      m.textContent = err.message || 'Gagal menyimpan ketidakhadiran.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    if (btn) btn.disabled = false;
  }
});

document.getElementById('mbolos-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const btn = document.getElementById('mbolos-submit-btn');
  const m = document.getElementById('mbolos-msg');
  const studentId = document.getElementById('mbolos-student')?.value || '';
  const hourSlot = (document.getElementById('mbolos-hour-slot')?.value || '').trim();
  if (!studentId) {
    if (m) {
      m.textContent = 'Pilih siswa terlebih dahulu.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    return;
  }
  if (!hourSlot) {
    if (m) {
      m.textContent = 'Isi jam pelajaran yang ditinggalkan terlebih dahulu.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    return;
  }
  if (btn) btn.disabled = true;
  if (m) m.classList.add('hidden');
  try {
    await SKSD.post('truancies_create', {
      date: document.getElementById('mbolos-date').value,
      classId: document.getElementById('mbolos-class').value,
      studentId,
      hourSlot,
      subject: document.getElementById('mbolos-subject').value,
      recordedBy: document.getElementById('mbolos-recorded-by').value,
      note: document.getElementById('mbolos-note').value,
      replaceId: document.getElementById('mbolos-replace-id').value || undefined,
    });
    SKSD.toast('Catatan siswa mbolos berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    if (m) {
      m.textContent = err.message || 'Gagal menyimpan catatan siswa mbolos.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    if (btn) btn.disabled = false;
  }
});

document.getElementById('full-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const btn = document.getElementById('full-submit-btn');
  const m = document.getElementById('full-msg');
  const gradeVal = document.getElementById('full-grade-level')?.value || '';
  const classVal = document.getElementById('full-class-select')?.value || '';
  if (!gradeVal || !classVal) {
    if (m) {
      m.textContent = !gradeVal ? 'Pilih kelas tingkat terlebih dahulu.' : 'Pilih kelas terlebih dahulu.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    return;
  }
  if (btn) btn.disabled = true;
  if (m) m.classList.add('hidden');
  try {
    await SKSD.post('full_attendance_create', {
      date: document.getElementById('full-date').value,
      classId: classVal,
      note: 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)',
      replaceId: document.getElementById('full-replace-id').value || undefined,
    });
    SKSD.toast('Catatan kelas masuk semua berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    if (m) {
      m.textContent = err.message || 'Gagal menyimpan kelas masuk semua.';
      m.className = 'text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3';
    }
    if (btn) btn.disabled = false;
  }
});
</script>
