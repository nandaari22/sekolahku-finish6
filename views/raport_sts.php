<?php
declare(strict_types=1);

$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$subjects = $state['subjects'] ?? [];
$stsScores = $state['stsScores'] ?? [];
$stsAttendance = $state['stsAttendance'] ?? [];
$stsSettings = $state['stsSettings'] ?? SchoolRepository::defaultStsSettings();
$defaultStsSettings = SchoolRepository::defaultStsSettings();
$absences = $state['absences'] ?? [];
$homeroomTeachers = $state['homeroomTeachers'] ?? [];

$keySubjectsDefaultNames = SchoolRepository::defaultStsKeySubjectNames();
$allSubjectOptions = [];
$seenSubjects = [];
foreach ($keySubjectsDefaultNames as $kName) {
    $low = strtolower(trim($kName));
    if (!isset($seenSubjects[$low])) {
        $seenSubjects[$low] = true;
        $allSubjectOptions[] = $kName;
    }
}
foreach ($subjects as $sName) {
    $tr = trim((string)$sName);
    $low = strtolower($tr);
    if ($tr !== '' && !isset($seenSubjects[$low])) {
        $seenSubjects[$low] = true;
        $allSubjectOptions[] = $tr;
    }
}

$resolvedKeySubjects = SchoolRepository::normalizeStsKeySubjects(
    is_array($stsSettings['keySubjects'] ?? null) ? $stsSettings['keySubjects'] : null
);
$activeKeySubjects = array_values(array_filter(
    $resolvedKeySubjects,
    static fn (array $item): bool => !empty($item['enabled'])
));

$preferredClassId = trim((string)($user['classId'] ?? ''));
$preferredStudentId = trim((string)($user['studentId'] ?? ''));
$hasPreferredClass = false;
foreach ($classes as $c) {
    if ($preferredClassId !== '' && ($c['id'] ?? '') === $preferredClassId) {
        $hasPreferredClass = true;
        break;
    }
}
$isLockClass = !empty($isLoginSelectionLocked) && $hasPreferredClass;
$isLockStudent = !empty($isLoginSelectionLocked) && $preferredStudentId !== '';

$gradeLevels = getGradeLevelOptions($classes);
$gradeParamProvided = isset($_GET['grade']) && $_GET['grade'] !== '';
$classParamProvided = isset($_GET['classId']) && $_GET['classId'] !== '';
$selectedGrade = (string)($_GET['grade'] ?? ($gradeLevels[0] ?? ''));
if (!$gradeParamProvided && !$classParamProvided && $hasPreferredClass) {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $preferredClassId) {
            $selectedGrade = trim((string)($c['gradeLevel'] ?? '')) ?: ($gradeLevels[0] ?? '');
            break;
        }
    }
}
if (!in_array($selectedGrade, $gradeLevels, true)) {
    $selectedGrade = $gradeLevels[0] ?? '';
}
$classesByGrade = $selectedGrade === ''
    ? $classes
    : array_values(array_filter($classes, static fn (array $c): bool => ((trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $selectedGrade)));

$selectedClassId = (string)($_GET['classId'] ?? ($user['classId'] ?? ($classesByGrade[0]['id'] ?? ($classes[0]['id'] ?? ''))));
if ($isLockClass) {
    $selectedClassId = $preferredClassId;
    foreach ($classes as $c) {
        if ($c['id'] === $selectedClassId) {
            $selectedGrade = trim((string)($c['gradeLevel'] ?? '')) ?: 'ALL';
            $classesByGrade = [$c];
            break;
        }
    }
} elseif (count($classesByGrade) > 0) {
    $inFiltered = false;
    foreach ($classesByGrade as $c) {
        if ($c['id'] === $selectedClassId) {
            $inFiltered = true;
            break;
        }
    }
    if (!$inFiltered) {
        $selectedClassId = (string)$classesByGrade[0]['id'];
    }
}
$defaultActiveAy = trim((string)($state['activeAcademicYear'] ?? ''));
if ($defaultActiveAy === '') {
    $defaultActiveAy = trim((string)($classes[0]['academicYear'] ?? '')) ?: '2026/2027';
}
$selectedAy = trim((string)($_GET['ay'] ?? $defaultActiveAy)) ?: $defaultActiveAy;
$defaultActiveSem = (($state['activeSemester'] ?? 'Ganjil') === 'Genap')
    ? 'Semester 2 (Genap)'
    : 'Semester 1 (Ganjil)';
$selectedSem = trim((string)($_GET['sem'] ?? $defaultActiveSem)) ?: $defaultActiveSem;
$selectedSubject = (string)($_GET['subject'] ?? ($allSubjectOptions[0] ?? 'Matematika'));
$selectedStudentId = (string)($_GET['studentId'] ?? ($user['studentId'] ?? ''));
if ($isLockStudent) {
    $selectedStudentId = $preferredStudentId;
}
$printMode = ($role !== 'siswa' && ($_GET['printMode'] ?? 'single') === 'all') ? 'all' : 'single';
$paperSize = (($_GET['paper'] ?? 'A4') === 'F4') ? 'F4' : 'A4';

$academicYearOptions = ['2025/2026', '2026/2027', '2027/2028'];
if ($selectedAy !== '' && !in_array($selectedAy, $academicYearOptions, true)) {
    $academicYearOptions[] = $selectedAy;
}
foreach ($classes as $c) {
    $ayItem = trim((string)($c['academicYear'] ?? ''));
    if ($ayItem !== '' && !in_array($ayItem, $academicYearOptions, true)) {
        $academicYearOptions[] = $ayItem;
    }
}
rsort($academicYearOptions);

$classStudents = array_values(array_filter($students, static fn (array $s): bool => $s['classId'] === $selectedClassId && $s['status'] === 'Aktif'));
usort($classStudents, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
if ($selectedStudentId === '' && count($classStudents) > 0) {
    $selectedStudentId = $classStudents[0]['id'];
}
$currentClass = null;
foreach ($classes as $c) {
    if ($c['id'] === $selectedClassId) { $currentClass = $c; break; }
}
$resolvedHomeroom = [
    'name' => (string)($currentClass['homeroomTeacher'] ?? 'Wali Kelas'),
    'nip' => '—',
];
foreach ($homeroomTeachers as $ht) {
    if (($ht['classId'] ?? '') === $selectedClassId && ($ht['status'] ?? '') === 'Aktif') {
        $resolvedHomeroom = [
            'name' => trim((string)($ht['name'] ?? '')) ?: $resolvedHomeroom['name'],
            'nip' => trim((string)($ht['nip'] ?? '')) ?: '—',
        ];
        break;
    }
}

$kop = $stsSettings['kopLines'] ?? $defaultStsSettings['kopLines'];
$printPage = SchoolRepository::normalizePrintPageSettings(
    is_array($stsSettings['printPage'] ?? null) ? $stsSettings['printPage'] : null
);
$semRange = getSemesterDateRange($selectedAy, $selectedSem);
$dailyAbsenceSummaryMap = [];
foreach ($classStudents as $stuItem) {
    $dailyAbsenceSummaryMap[$stuItem['id']] = ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
}
foreach ($absences as $abs) {
    if (($abs['classId'] ?? '') !== $selectedClassId) continue;
    $d = (string)($abs['date'] ?? '');
    if ($d < $semRange['start'] || $d > $semRange['end']) continue;
    $sid = (string)($abs['studentId'] ?? '');
    if ($sid === '' || !isset($dailyAbsenceSummaryMap[$sid])) continue;
    $st = (string)($abs['status'] ?? '');
    if ($st === 'Sakit') $dailyAbsenceSummaryMap[$sid]['sakit']++;
    elseif ($st === 'Izin') $dailyAbsenceSummaryMap[$sid]['izin']++;
    elseif ($st === 'Alpha') $dailyAbsenceSummaryMap[$sid]['alpha']++;
}

$stsScoreIndex = [];
foreach ($stsScores as $r) {
    $stsScoreIndex[(string)($r['id'] ?? '')] = $r;
}

$findScoreRecordForKey = static function (string $studentId, array $keyItem) use ($selectedClassId, $selectedAy, $selectedSem, $allSubjectOptions, $stsScoreIndex): ?array {
    $candidates = SchoolRepository::getCandidateSubjectsForKey($keyItem, $allSubjectOptions);
    foreach ($candidates as $cand) {
        $sidKey = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$cand}__{$studentId}";
        if (isset($stsScoreIndex[$sidKey])) {
            return $stsScoreIndex[$sidKey];
        }
    }
    return null;
};

$classStsScoresLookup = [];
foreach ($classStudents as $stuItem) {
    $stuId = (string)$stuItem['id'];
    $classStsScoresLookup[$stuId] = [];
    foreach ($allSubjectOptions as $subjOpt) {
        $sidKey = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$subjOpt}__{$stuId}";
        if (isset($stsScoreIndex[$sidKey])) {
            $rec = $stsScoreIndex[$sidKey];
            $classStsScoresLookup[$stuId][$subjOpt] = [
                'kkm' => (int)($rec['kkm'] ?? 75),
                'tp1' => $rec['tp1'],
                'tp2' => $rec['tp2'],
                'tp3' => $rec['tp3'],
                'score' => $rec['score'],
                'competencyNote' => (string)($rec['competencyNote'] ?? ''),
            ];
        }
    }
}

$subjectProgressList = [];
foreach ($allSubjectOptions as $subjItem) {
    $filledCnt = 0;
    foreach ($classStudents as $stuItem) {
        $sidKey = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$subjItem}__{$stuItem['id']}";
        if (isset($stsScoreIndex[$sidKey]) && $stsScoreIndex[$sidKey]['score'] !== null) {
            $filledCnt++;
        }
    }
    $subjectProgressList[] = ['subject' => $subjItem, 'filled' => $filledCnt, 'total' => count($classStudents)];
}

$studentsToPrint = [];
if ($raportSection === 'cetak') {
    if ($printMode === 'all') {
        $studentsToPrint = $classStudents;
    } else {
        foreach ($classStudents as $s) {
            if ($s['id'] === $selectedStudentId) {
                $studentsToPrint = [$s];
                break;
            }
        }
        if (count($studentsToPrint) === 0 && count($classStudents) > 0) {
            $studentsToPrint = [$classStudents[0]];
        }
    }
}

$kopMeta = [
    'line1' => ['label' => 'Baris 1', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 0.5, 'spacingHint' => 'Jarak dari Baris 1 ke Baris 2 (mm)'],
    'line2' => ['label' => 'Baris 2', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 0.5, 'spacingHint' => 'Jarak dari Baris 2 ke Baris 3 (mm)'],
    'line3' => ['label' => 'Baris 3', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 0.5, 'spacingHint' => 'Jarak dari Baris 3 ke Baris 4 (mm)'],
    'line4' => ['label' => 'Baris 4 (Kiri & Kanan)', 'split' => true, 'dividerBefore' => false, 'defaultSpacing' => 0.5, 'spacingHint' => 'Jarak dari Baris 4 ke Baris 5 (mm)'],
    'line5' => ['label' => 'Baris 5', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 0.5, 'spacingHint' => 'Jarak dari Baris 5 ke Baris 6 (mm)'],
    'line6' => ['label' => 'Baris 6', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 1.8, 'spacingHint' => 'Jarak dari Baris 6 ke garis ganda kop (mm)'],
    'line7' => ['label' => 'Baris 7 (Bawah Kop)', 'split' => false, 'dividerBefore' => true, 'defaultSpacing' => 0.6, 'spacingHint' => 'Jarak dari Baris 7 ke Baris 8 (mm)'],
    'line8' => ['label' => 'Baris 8 (Bawah Kop)', 'split' => false, 'dividerBefore' => false, 'defaultSpacing' => 2.6, 'spacingHint' => 'Jarak dari Baris 8 ke kotak identitas siswa (mm)'],
];

$raportMetaMap = [
    'nilai' => [
        'title' => 'Raport-STS — Input Data Nilai STS',
        'description' => 'Pengisian nilai Tujuan Pembelajaran (TP1, TP2, TP3) dan Sumatif Tengah Semester (STS) per mata pelajaran.',
    ],
    'ketidakhadiran' => [
        'title' => 'Raport-STS — Input Ketidakhadiran',
        'description' => 'Rekapitulasi jumlah hari Sakit, Izin, dan Tanpa Keterangan (Alpha) beserta catatan wali kelas yang tampil pada Rapor STS.',
    ],
    'cetak' => [
        'title' => 'Raport-STS — Cetak Rapor STS',
        'description' => $role === 'siswa'
            ? 'Pratinjau resmi Laporan Hasil Belajar Tengah Semester peserta didik siap cetak atau simpan PDF / Word.'
            : 'Pratinjau resmi Laporan Hasil Belajar Tengah Semester per siswa atau satu kelas lengkap siap cetak / simpan PDF / Word.',
    ],
];
$curRaportMeta = $raportMetaMap[$raportSection] ?? $raportMetaMap['nilai'];
?>
<style id="sts-page-style">
@media print {
  @page {
    size: <?= $paperSize === 'F4' ? '215mm 330mm' : '210mm 297mm' ?>;
    margin: <?= $printPage['marginTop'] ?>mm <?= $printPage['marginRight'] ?>mm <?= $printPage['marginBottom'] ?>mm <?= $printPage['marginLeft'] ?>mm;
  }
  .sts-sheet {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .sts-break-after {
    break-after: page;
    page-break-after: always;
  }
}
</style>

<div class="space-y-6">
  <!-- Top Header -->
  <div class="print:hidden bg-gradient-to-r from-violet-50/90 via-white to-indigo-50/80 border border-violet-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-violet-200/60 pb-4">
      <h2 class="text-xl font-bold text-slate-900"><?= e($curRaportMeta['title']) ?></h2>
      <p class="text-sm text-slate-600 mt-1"><?= e($curRaportMeta['description']) ?></p>
    </div>

    <!-- Filter Kelas Tingkat, Kelas, Tahun Ajaran, Semester -->
    <form id="sts-filter-form" method="get" class="flex flex-wrap items-end justify-between gap-3">
      <input type="hidden" name="menu" value="raport-sts-<?= e($raportSection) ?>">
      <?php if ($isLockClass): ?>
        <input type="hidden" name="grade" value="<?= e($selectedGrade) ?>">
        <input type="hidden" name="classId" value="<?= e($selectedClassId) ?>">
      <?php endif; ?>
      <?php if ($raportSection === 'nilai'): ?>
        <input type="hidden" name="subject" id="filter-subject-input" value="<?= e($selectedSubject) ?>">
      <?php elseif ($raportSection === 'cetak'): ?>
        <input type="hidden" name="printMode" id="filter-print-mode" value="<?= e($printMode) ?>">
        <input type="hidden" name="paper" id="filter-paper" value="<?= e($paperSize) ?>">
        <input type="hidden" name="studentId" id="filter-student-id" value="<?= e($selectedStudentId) ?>">
      <?php endif; ?>
      <div class="flex flex-wrap items-end gap-2.5">
        <div class="flex flex-col gap-1">
          <div class="flex items-center justify-between gap-2">
            <label for="raport-sts-grade-level" class="text-[11px] font-semibold text-slate-600">1. Pilih Kelas Tingkat</label>
            <?php if ($isLockClass): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="raport-sts-grade-level" name="grade" onchange="if (this.form.classId) this.form.classId.value=''; this.form.submit()" aria-label="Pilih Kelas Tingkat Rapor STS" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-violet-500 min-w-[155px]" <?= $isLockClass ? 'disabled' : '' ?>>
            <?php foreach ($gradeLevels as $lvl): ?>
              <option value="<?= e($lvl) ?>" <?= $selectedGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <div class="flex items-center justify-between gap-2">
            <label for="raport-sts-class-choice" class="text-[11px] font-semibold text-slate-600">2. Pilih Kelas</label>
            <?php if ($isLockClass): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="raport-sts-class-choice" name="classId" onchange="this.form.submit()" aria-label="Pilih Kelas Rapor STS" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-violet-500 min-w-[140px]" <?= $isLockClass ? 'disabled' : '' ?>>
            <?php if (count($classesByGrade) === 0): ?>
              <option value="">Belum ada kelas</option>
            <?php endif; ?>
            <?php foreach ($classesByGrade as $c): ?>
              <option value="<?= e($c['id']) ?>" <?= $selectedClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="raport-sts-academic-year" class="text-[11px] font-semibold text-slate-600">Tahun Ajaran</label>
          <select id="raport-sts-academic-year" name="ay" onchange="this.form.submit()" aria-label="Pilih Tahun Ajaran Rapor STS" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 font-mono focus:outline-none focus:ring-2 focus:ring-violet-500">
            <?php foreach ($academicYearOptions as $ay): ?>
              <option value="<?= e($ay) ?>" <?= $selectedAy === $ay ? 'selected' : '' ?>>TA <?= e($ay) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="raport-sts-semester" class="text-[11px] font-semibold text-slate-600">Semester</label>
          <select id="raport-sts-semester" name="sem" onchange="this.form.submit()" aria-label="Pilih Semester Rapor STS" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-violet-500">
            <option value="Semester 1 (Ganjil)" <?= $selectedSem === 'Semester 1 (Ganjil)' ? 'selected' : '' ?>>Semester 1 (Ganjil)</option>
            <option value="Semester 2 (Genap)" <?= $selectedSem === 'Semester 2 (Genap)' ? 'selected' : '' ?>>Semester 2 (Genap)</option>
          </select>
        </div>
      </div>
    </form>
  </div>

  <?php if ($raportSection === 'nilai' && $role === 'guru'): ?>
    <!-- ================================================================= -->
    <!-- SECTION 1: INPUT DATA NILAI STS                                   -->
    <!-- ================================================================= -->
    <div class="space-y-6">
      <!-- 4-Column KPI Strip -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-violet-50/90 via-white to-indigo-50/60 border border-violet-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-violet-500 to-indigo-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-violet-700">Siswa Aktif Kelas</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($classStudents) ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-sky-800">Nilai STS Terisi</div>
            <div id="kpi-sts-filled" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">0 / <?= count($classStudents) ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-emerald-800">Rata-rata TP1–TP3</div>
            <div id="kpi-sts-avgtp" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">—</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-amber-800">Rata-rata STS</div>
            <div id="kpi-sts-avgscore" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">—</div>
          </div>
        </div>
      </div>

      <!-- Kelengkapan per Mata Pelajaran -->
      <div class="bg-white border border-violet-100 rounded-2xl p-5 shadow-xs space-y-3">
        <div class="border-b border-slate-100 pb-3">
          <h3 class="text-sm font-bold text-slate-900">Pilih Mata Pelajaran &amp; Cek Kelengkapan Nilai STS</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Klik mata pelajaran untuk mengisi atau meninjau Nilai STS siswa kelas <?= e($currentClass['name'] ?? '—') ?>.
          </p>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
          <?php foreach ($subjectProgressList as $item):
            $isSel = $selectedSubject === $item['subject'];
            $isComp = $item['total'] > 0 && $item['filled'] === $item['total'];
          ?>
            <button type="button" data-subject="<?= e($item['subject']) ?>" onclick="switchStsSubject(this.dataset.subject)" class="text-left p-3 rounded-xl border transition-all cursor-pointer <?= $isSel ? 'bg-gradient-to-br from-violet-600 to-indigo-600 text-white border-violet-600 shadow-sm' : 'bg-slate-50/70 hover:bg-violet-50/60 text-slate-800 border-slate-200' ?>">
              <div class="text-xs font-bold truncate"><?= e($item['subject']) ?></div>
              <div data-sts-progress-subject="<?= e($item['subject']) ?>" data-total="<?= (int)$item['total'] ?>" data-selected="<?= $isSel ? '1' : '0' ?>" class="text-[11px] font-mono tabular-nums mt-1 <?= $isSel ? 'text-violet-100' : ($isComp ? 'text-emerald-700 font-semibold' : 'text-slate-500') ?>">
                <?= $item['filled'] ?>/<?= $item['total'] ?> siswa terisi
              </div>
            </button>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Tabel Input Nilai STS -->
      <div class="bg-white border border-violet-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-violet-500 via-indigo-500 to-sky-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-violet-50/70 via-white to-indigo-50/50 border-b border-violet-100 flex flex-col gap-3">
          <div>
            <div class="flex flex-wrap items-center gap-2.5">
              <h3 class="text-base font-semibold text-slate-900">
                Input Nilai STS — <?= e($selectedSubject) ?> (<?= e($currentClass['name'] ?? '—') ?>)
              </h3>
              <span id="sts-save-badge" role="status" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                <span>Data tersimpan</span>
              </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
              Isi atau ubah nilai TP1, TP2, TP3, KKM, STS, dan Deskripsi Capaian Kompetensi secara langsung di tabel atau impor nilai menggunakan file Excel (.xlsx).
            </p>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="relative w-60">
              <i data-lucide="search" class="w-3.5 h-3.5 text-violet-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
              <input type="text" id="sts-score-search" oninput="filterStsScoreRows()" placeholder="Cari nama atau NIS siswa..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-violet-500">
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <input id="sts-excel-input" type="file" accept=".xlsx" class="hidden" onchange="handleImportStsExcel(event)">
              <button type="button" onclick="document.getElementById('sts-excel-input').click()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                Impor Nilai Excel (.xlsx)
              </button>
              <button type="button" onclick="exportStsScoresXlsx()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                Unduh Excel (.xlsx)
              </button>
              <button type="button" onclick="openStsDeleteModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                Hapus Data
              </button>
              <button type="button" id="btn-save-sts-scores" onclick="saveStsScores()" class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-700 hover:to-indigo-700 disabled:opacity-50 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer">
                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                <span id="btn-save-sts-scores-label">Simpan Data Nilai STS</span>
              </button>
            </div>
          </div>
        </div>

        <div id="sts-score-msg" class="hidden mx-6 mt-4 text-xs font-medium rounded-xl px-4 py-3 border"></div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-violet-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-4 text-center w-14">No</th>
                <th class="py-3 px-4 w-28 whitespace-nowrap">NIS</th>
                <th class="py-3 px-4 w-28 whitespace-nowrap">NISN</th>
                <th class="py-3 px-4 min-w-[190px]">Nama Siswa</th>
                <th class="py-3 px-3 text-center w-14 whitespace-nowrap">L/P</th>
                <th class="py-3 px-3 text-center w-24 text-indigo-800 bg-indigo-50/40">TP1</th>
                <th class="py-3 px-3 text-center w-24 text-sky-800 bg-sky-50/40">TP2</th>
                <th class="py-3 px-3 text-center w-24 text-emerald-800 bg-emerald-50/40">TP3</th>
                <th class="py-3 px-3 text-center w-20 text-slate-700 bg-slate-100/60">KKM</th>
                <th class="py-3 px-3 text-center w-28 text-violet-900 bg-violet-50/60">STS</th>
                <th class="py-3 px-4 min-w-[240px]">Deskripsi Capaian Kompetensi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($classStudents as $idx => $stu):
                $id = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$selectedSubject}__{$stu['id']}";
                $rec = null;
                foreach ($stsScores as $r) {
                    if ($r['id'] === $id) { $rec = $r; break; }
                }
                $rec ??= ['tp1' => null, 'tp2' => null, 'tp3' => null, 'kkm' => 75, 'score' => null, 'competencyNote' => ''];
              ?>
                <tr class="sts-score-row hover:bg-violet-50/25 transition-colors"
                    data-student-id="<?= e($stu['id']) ?>"
                    data-student-nis="<?= e($stu['nis']) ?>"
                    data-student-name="<?= e($stu['name']) ?>"
                    data-student-gender="<?= e($stu['gender'] ?? 'L') ?>"
                    data-search="<?= e(strtolower($stu['name'] . ' ' . $stu['nis'])) ?>">
                  <td class="py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-xs font-medium text-slate-600 whitespace-nowrap"><?= e($stu['nis']) ?></td>
                  <td class="py-3 px-4 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($stu['nisn'] ?: '—') ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900"><?= e($stu['name']) ?></td>
                  <td class="py-3 px-3 text-center font-mono text-xs font-semibold text-slate-600"><?= e($stu['gender'] ?? 'L') ?></td>
                  <td class="py-2.5 px-2 text-center bg-indigo-50/20">
                    <input type="number" min="0" max="100" value="<?= $rec['tp1'] ?? '' ?>" data-orig="<?= $rec['tp1'] ?? '' ?>" placeholder="—" oninput="onStsScoreInput()" class="s-tp1 w-20 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-indigo-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                  </td>
                  <td class="py-2.5 px-2 text-center bg-sky-50/20">
                    <input type="number" min="0" max="100" value="<?= $rec['tp2'] ?? '' ?>" data-orig="<?= $rec['tp2'] ?? '' ?>" placeholder="—" oninput="onStsScoreInput()" class="s-tp2 w-20 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-sky-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500">
                  </td>
                  <td class="py-2.5 px-2 text-center bg-emerald-50/20">
                    <input type="number" min="0" max="100" value="<?= $rec['tp3'] ?? '' ?>" data-orig="<?= $rec['tp3'] ?? '' ?>" placeholder="—" oninput="onStsScoreInput()" class="s-tp3 w-20 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-emerald-200 rounded-lg bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                  </td>
                  <td class="py-2.5 px-2 text-center bg-slate-50/50">
                    <input type="number" min="0" max="100" value="<?= (int)$rec['kkm'] ?>" data-orig="<?= (int)$rec['kkm'] ?>" placeholder="75" oninput="onStsScoreInput()" class="s-kkm w-16 px-1.5 py-1.5 text-center font-mono tabular-nums text-xs font-semibold border border-slate-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
                  </td>
                  <td class="py-2.5 px-2 text-center bg-violet-50/35">
                    <input type="number" min="0" max="100" value="<?= $rec['score'] ?? '' ?>" data-orig="<?= $rec['score'] ?? '' ?>" placeholder="—" oninput="onStsScoreInput()" class="s-score w-20 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-bold border border-violet-300 rounded-lg bg-white text-violet-950 focus:outline-none focus:ring-2 focus:ring-violet-600">
                  </td>
                  <td class="py-2.5 px-3">
                    <input type="text" value="<?= e($rec['competencyNote']) ?>" data-orig="<?= e($rec['competencyNote']) ?>" placeholder="Deskripsi capaian kompetensi..." oninput="onStsScoreInput()" class="s-note w-full min-w-[220px] px-2.5 py-1.5 text-xs border border-slate-200 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-violet-500">
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($classStudents) === 0): ?>
                <tr>
                  <td colspan="11" class="py-12 text-center text-sm text-slate-500">Tidak ada siswa aktif yang sesuai pada kelas ini.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($raportSection === 'ketidakhadiran' && $role === 'guru'): ?>
    <!-- ================================================================= -->
    <!-- SECTION 2: INPUT KETIDAKHADIRAN                                   -->
    <!-- ================================================================= -->
    <div class="space-y-6">
      <!-- 4-Column KPI Strip -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-sky-800">Total Sakit</div>
            <div id="kpi-att-sakit" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">0 hari</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-amber-800">Total Izin</div>
            <div id="kpi-att-izin" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">0 hari</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-rose-50/90 via-white to-red-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-rose-500 to-red-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-rose-800">Tanpa Keterangan (Alpha)</div>
            <div id="kpi-att-alpha" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">0 hari</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-emerald-800">Catatan Wali Kelas</div>
            <div id="kpi-att-notes" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">0 / <?= count($classStudents) ?></div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-amber-50/70 via-white to-orange-50/50 border-b border-amber-100 flex flex-col gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">
              Input Ketidakhadiran &amp; Catatan Wali Kelas — <?= e($currentClass['name'] ?? '—') ?>
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
              Masukkan jumlah hari Sakit, Izin, Alpha dan catatan wali kelas untuk dicetak pada Rapor <?= e($selectedSem) ?> TA <?= e($selectedAy) ?>.
            </p>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="relative w-60">
              <i data-lucide="search" class="w-3.5 h-3.5 text-amber-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
              <input type="text" id="sts-att-search" oninput="filterStsAttRows()" placeholder="Cari nama atau NIS siswa..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <button type="button" onclick="syncFromDailyAbsences()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                Hitung Otomatis dari Menu Absensi
              </button>
              <button type="button" id="btn-save-sts-att" onclick="saveStsAttendance()" class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600 disabled:opacity-50 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer">
                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                <span id="btn-save-sts-att-label">Simpan Ketidakhadiran</span>
              </button>
            </div>
          </div>
        </div>

        <div id="sts-att-msg" class="hidden mx-6 mt-4 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3"></div>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-amber-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-4 text-center w-12">No</th>
                <th class="py-3 px-4 min-w-[200px]">Nama &amp; NIS Siswa</th>
                <th class="py-3 px-3 text-center whitespace-nowrap">Ref. Absensi Harian</th>
                <th class="py-3 px-3 text-center w-24 text-sky-800">Sakit</th>
                <th class="py-3 px-3 text-center w-24 text-amber-800">Izin</th>
                <th class="py-3 px-3 text-center w-24 text-rose-800">Alpha</th>
                <th class="py-3 px-3 text-center w-24">Total</th>
                <th class="py-3 px-4 min-w-[280px]">Catatan Wali Kelas</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($classStudents as $idx => $stu):
                $id = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$stu['id']}";
                $rec = null;
                foreach ($stsAttendance as $r) {
                    if ($r['id'] === $id) { $rec = $r; break; }
                }
                $daily = $dailyAbsenceSummaryMap[$stu['id']] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
                $rec ??= [
                    'sakit' => $daily['sakit'],
                    'izin' => $daily['izin'],
                    'alpha' => $daily['alpha'],
                    'homeroomNote' => '',
                ];
                $rowTotal = (int)$rec['sakit'] + (int)$rec['izin'] + (int)$rec['alpha'];
              ?>
                <tr class="sts-att-row hover:bg-amber-50/25 transition-colors"
                    data-student-id="<?= e($stu['id']) ?>"
                    data-daily-sakit="<?= (int)$daily['sakit'] ?>"
                    data-daily-izin="<?= (int)$daily['izin'] ?>"
                    data-daily-alpha="<?= (int)$daily['alpha'] ?>"
                    data-search="<?= e(strtolower($stu['name'] . ' ' . $stu['nis'])) ?>">
                  <td class="py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4">
                    <div class="font-semibold text-slate-900"><?= e($stu['name']) ?></div>
                    <div class="text-[11px] font-mono text-slate-500"><?= e($stu['nis']) ?></div>
                  </td>
                  <td class="py-3 px-3 text-center font-mono tabular-nums text-xs text-slate-500 whitespace-nowrap">
                    S:<?= (int)$daily['sakit'] ?> · I:<?= (int)$daily['izin'] ?> · A:<?= (int)$daily['alpha'] ?>
                  </td>
                  <td class="py-2.5 px-3 text-center">
                    <input type="number" min="0" value="<?= (int)$rec['sakit'] ?>" oninput="onStsAttInput(this)" class="sa-sakit w-16 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-sky-200 rounded-lg bg-sky-50/40 focus:bg-white focus:outline-none focus:ring-2 focus:ring-sky-500">
                  </td>
                  <td class="py-2.5 px-3 text-center">
                    <input type="number" min="0" value="<?= (int)$rec['izin'] ?>" oninput="onStsAttInput(this)" class="sa-izin w-16 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-amber-200 rounded-lg bg-amber-50/40 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
                  </td>
                  <td class="py-2.5 px-3 text-center">
                    <input type="number" min="0" value="<?= (int)$rec['alpha'] ?>" oninput="onStsAttInput(this)" class="sa-alpha w-16 px-2 py-1.5 text-center font-mono tabular-nums text-sm font-semibold border border-rose-200 rounded-lg bg-rose-50/40 focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500">
                  </td>
                  <td class="sa-row-total py-3 px-3 text-center font-mono tabular-nums text-sm font-bold text-slate-800"><?= $rowTotal ?></td>
                  <td class="py-2.5 px-4">
                    <input type="text" value="<?= e($rec['homeroomNote']) ?>" oninput="onStsAttInput(this)" placeholder="Tuliskan motivasi atau catatan perkembangan siswa..." class="sa-note w-full px-3 py-1.5 text-xs border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500">
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($classStudents) === 0): ?>
                <tr>
                  <td colspan="8" class="py-12 text-center text-sm text-slate-500">Belum ada siswa aktif pada kelas ini.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php else: ?>
    <!-- ================================================================= -->
    <!-- SECTION 3: CETAK RAPOR STS                                        -->
    <!-- ================================================================= -->
    <div class="space-y-6">
      <!-- Toolbar Cetak & Pengaturan Kop (Tersembunyi saat print) -->
      <div class="print:hidden bg-white border border-emerald-100 rounded-2xl p-5 shadow-xs space-y-4">
        <div class="border-b border-slate-100 pb-3">
          <h3 class="text-sm font-bold text-slate-900">Pengaturan Cetak &amp; Pilihan Siswa Rapor STS</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            <?php if ($role === 'siswa'): ?>
              Pilih nama peserta didik kelas <?= e($currentClass['name'] ?? '—') ?> untuk mencetak atau mengunduh Rapor STS.
            <?php else: ?>
              Pilih satu siswa atau cetak seluruh siswa kelas <?= e($currentClass['name'] ?? '—') ?> sekaligus dalam format lembar rapor resmi.
            <?php endif; ?>
          </p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <?php if ($role !== 'siswa'): ?>
              <div class="inline-flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
                <button type="button" onclick="switchPrintParam('printMode', 'single')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $printMode === 'single' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">Cetak Satu Siswa</button>
                <button type="button" onclick="switchPrintParam('printMode', 'all')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $printMode === 'all' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">Cetak Satu Kelas (<?= count($classStudents) ?>)</button>
              </div>
            <?php endif; ?>

            <?php if ($printMode === 'single'):
              $studentOptionsForSelect = $isLockStudent
                  ? array_values(array_filter($classStudents, static fn (array $stu): bool => $stu['id'] === $selectedStudentId))
                  : $classStudents;
              if (count($studentOptionsForSelect) === 0) {
                  $studentOptionsForSelect = $classStudents;
              }
            ?>
              <div class="inline-flex items-center gap-1.5">
                <select onchange="switchPrintParam('studentId', this.value)" aria-label="Pilih Siswa untuk Cetak Rapor STS" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600" <?= $isLockStudent ? 'disabled' : '' ?>>
                  <?php foreach ($studentOptionsForSelect as $stu): ?>
                    <option value="<?= e($stu['id']) ?>" <?= $selectedStudentId === $stu['id'] ? 'selected' : '' ?>><?= e($stu['name']) ?> (<?= e($stu['nis']) ?>)</option>
                  <?php endforeach; ?>
                </select>
                <?php if ($isLockStudent): ?>
                  <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                  </span>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="inline-flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
              <button type="button" onclick="switchPrintParam('paper', 'A4')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $paperSize === 'A4' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">A4 (210×297)</button>
              <button type="button" onclick="switchPrintParam('paper', 'F4')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $paperSize === 'F4' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">F4 (215×330)</button>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button type="button" id="btn-download-sts-pdf" onclick="downloadStsPdf()" <?= count($studentsToPrint) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="download" class="w-4 h-4"></i>
              Unduh PDF (<?= e($paperSize) ?>)
            </button>
            <button type="button" id="btn-download-sts-word" onclick="downloadStsWord()" <?= count($studentsToPrint) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="file-text" class="w-4 h-4"></i>
              Unduh Word (<?= e($paperSize) ?>)
            </button>
            <button type="button" onclick="window.print()" <?= count($studentsToPrint) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
              <i data-lucide="printer" class="w-4 h-4"></i>
              Cetak Rapor STS <?= e($paperSize) ?> (<?= count($studentsToPrint) ?> Lembar)
            </button>
          </div>
        </div>

        <!-- TABEL KOLOM MATA PELAJARAN KUNCI (RAPOR STS) -->
        <?php if ($role !== 'siswa'): ?>
          <div class="pt-4 border-t border-slate-100 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2.5">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-900">
                    <i data-lucide="key-round" class="w-3.5 h-3.5 text-emerald-600"></i>
                    Tabel Kolom Mata Pelajaran Kunci (Rapor STS)
                  </span>
                  <span id="sts-key-active-badge" class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200">
                    <?= count($activeKeySubjects) ?> / <?= count($resolvedKeySubjects) ?> Mapel Aktif
                  </span>
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                  Susunan baku mata pelajaran kunci yang tampil pada lembar cetak &amp; PDF Rapor STS.
                </p>
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="btn-reset-key-subjects" onclick="resetKeySubjectsDefaults()" class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                  <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                  Reset 11 Mapel Default
                </button>
                <button type="button" id="btn-save-key-subjects" onclick="saveKeySubjects()" class="hidden inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg shadow-xs transition-colors whitespace-nowrap cursor-pointer">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i>
                  <span id="btn-save-key-subjects-label">Simpan Mapel Kunci</span>
                </button>
                <button type="button" onclick="toggleKeySubjectsTable()" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                  <i data-lucide="chevron-down" id="toggle-key-subjects-icon" class="w-3.5 h-3.5"></i>
                  <span id="toggle-key-subjects-label">Tampilkan Tabel</span>
                </button>
                <button type="button" id="toggle-sts-page-setup-btn" onclick="toggleStsPageSetupPanel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors whitespace-nowrap cursor-pointer text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border-indigo-200">
                  <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i>
                  <span id="toggle-sts-page-setup-label">Seting Halaman Cetak</span>
                </button>
                <button type="button" id="toggle-sts-settings-btn" onclick="toggleStsSettingsPanel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors whitespace-nowrap cursor-pointer text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border-emerald-200">
                  <i data-lucide="settings-2" class="w-3.5 h-3.5"></i>
                  <span id="toggle-sts-settings-label">Pengaturan Kop &amp; Tanggal</span>
                </button>
              </div>
            </div>

            <div id="sts-key-subjects-msg" class="hidden text-xs font-medium rounded-lg px-3 py-2 border"></div>

            <div id="sts-key-subjects-wrap" class="hidden overflow-x-auto border border-slate-200 rounded-xl">
              <table class="w-full text-xs">
                <thead>
                  <tr class="bg-slate-50 border-b border-slate-200 text-left font-semibold text-slate-700">
                    <th class="py-2.5 px-3 text-center w-12">No</th>
                    <th class="py-2.5 px-3 min-w-[260px]">Mata Pelajaran Kunci (Susunan Rapor STS)</th>
                    <th class="py-2.5 px-3 min-w-[220px]">Sumber Data Nilai (Mapel)</th>
                    <th class="py-2.5 px-3 text-center whitespace-nowrap">Data Kelas (<?= e($currentClass['name'] ?? '—') ?>)</th>
                    <th class="py-2.5 px-3 text-center w-24 whitespace-nowrap">Tampil Cetak</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                  <?php foreach ($resolvedKeySubjects as $idx => $kItem):
                    $autoMatched = SchoolRepository::resolveAutoSourceSubjectLabel($kItem, $allSubjectOptions);
                    $filledCnt = 0;
                    foreach ($classStudents as $stuObj) {
                        $recFound = $findScoreRecordForKey((string)$stuObj['id'], $kItem);
                        if ($recFound && ($recFound['score'] !== null || $recFound['tp1'] !== null || $recFound['tp2'] !== null || $recFound['tp3'] !== null)) {
                            $filledCnt++;
                        }
                    }
                    $totStu = count($classStudents);
                    $isComplete = $totStu > 0 && $filledCnt === $totStu;
                    $isEnabled = !empty($kItem['enabled']);
                  ?>
                    <tr class="sts-key-row transition-colors <?= $isEnabled ? 'hover:bg-emerald-50/30' : 'bg-slate-50/70 opacity-70' ?>" data-key-index="<?= $idx ?>">
                      <td class="py-2 px-3 text-center font-mono tabular-nums font-bold text-slate-500"><?= $idx + 1 ?></td>
                      <td class="py-2 px-3">
                        <input type="text" value="<?= e($kItem['label']) ?>" oninput="refreshKeySubjectsPreview()" aria-label="Mata Pelajaran Kunci baris <?= $idx + 1 ?>" class="ks-label w-full px-2.5 py-1.5 text-xs font-semibold text-slate-900 bg-slate-50/70 focus:bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
                      </td>
                      <td class="py-2 px-3">
                        <select onchange="refreshKeySubjectsPreview()" aria-label="Sumber nilai <?= e($kItem['label']) ?>" class="ks-source w-full px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
                          <option value="" <?= empty($kItem['sourceSubject']) ? 'selected' : '' ?>>Otomatis (<?= e($autoMatched) ?>)</option>
                          <?php foreach ($allSubjectOptions as $subjOpt): ?>
                            <option value="<?= e($subjOpt) ?>" <?= ($kItem['sourceSubject'] ?? '') === $subjOpt ? 'selected' : '' ?>><?= e($subjOpt) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td class="py-2 px-3 text-center whitespace-nowrap">
                        <span class="ks-status inline-flex items-center px-2 py-0.5 text-[11px] font-mono tabular-nums font-semibold rounded-md border <?= $isComplete ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($filledCnt > 0 ? 'bg-sky-50 text-sky-700 border-sky-200' : 'bg-slate-50 text-slate-500 border-slate-200') ?>">
                          <?= $filledCnt ?> / <?= $totStu ?> siswa
                        </span>
                      </td>
                      <td class="py-2 px-3 text-center">
                        <input type="checkbox" <?= $isEnabled ? 'checked' : '' ?> onchange="refreshKeySubjectsPreview()" aria-label="Tampilkan <?= e($kItem['label']) ?> pada cetak rapor" class="ks-enabled w-4 h-4 accent-emerald-600 rounded border-slate-300 cursor-pointer">
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <!-- PANEL SETING HALAMAN CETAK RAPOR STS -->
            <div id="sts-page-setup-panel" class="hidden border border-indigo-200/80 rounded-xl p-4 bg-indigo-50/35 space-y-4">
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-indigo-200/60 pb-3">
                <div>
                  <div class="flex items-center gap-2">
                    <i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-600 shrink-0"></i>
                    <h4 class="text-xs font-bold text-slate-900">
                      Seting Halaman Cetak Rapor STS (<?= e($paperSize) ?>)
                    </h4>
                  </div>
                  <p class="text-[11px] text-slate-500 mt-0.5">
                    Atur margin halaman, jarak kop surat ke judul laporan, ukuran font identitas &amp; tabel, serta jarak tanda tangan. Perubahan langsung terlihat pada pratinjau di bawah dan berlaku pada Cetak, PDF, serta Word.
                  </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                  <button type="button" onclick="resetPrintPageDefaults()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                    Reset Default
                  </button>
                  <button type="button" id="btn-save-sts-page-setup" onclick="savePrintPageSettings()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-lg shadow-xs transition-colors whitespace-nowrap cursor-pointer">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                    <span id="btn-save-sts-page-setup-label">Simpan Seting Halaman</span>
                  </button>
                </div>
              </div>

              <div id="sts-page-setup-msg" class="hidden text-xs font-medium rounded-lg px-3 py-2 border"></div>

              <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- 1. Jarak Margin Halaman -->
                <div class="bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                  <div class="text-xs font-bold text-slate-900">1. Jarak Margin Halaman (mm)</div>
                  <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <div>
                      <label for="pp-marginTop" class="block text-[11px] font-semibold text-slate-600 mb-1">Atas (mm)</label>
                      <input id="pp-marginTop" type="number" min="2" max="40" step="0.5" value="<?= e((string)$printPage['marginTop']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                      <label for="pp-marginBottom" class="block text-[11px] font-semibold text-slate-600 mb-1">Bawah (mm)</label>
                      <input id="pp-marginBottom" type="number" min="2" max="40" step="0.5" value="<?= e((string)$printPage['marginBottom']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                      <label for="pp-marginLeft" class="block text-[11px] font-semibold text-slate-600 mb-1">Kiri (mm)</label>
                      <input id="pp-marginLeft" type="number" min="2" max="40" step="0.5" value="<?= e((string)$printPage['marginLeft']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                      <label for="pp-marginRight" class="block text-[11px] font-semibold text-slate-600 mb-1">Kanan (mm)</label>
                      <input id="pp-marginRight" type="number" min="2" max="40" step="0.5" value="<?= e((string)$printPage['marginRight']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                  </div>
                </div>

                <!-- 2. Jarak Kop Surat & Besar Font -->
                <div class="bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                  <div class="text-xs font-bold text-slate-900">2. Jarak Kop Surat &amp; Besar Font</div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div>
                      <label for="pp-kopToTitleGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Kop ke Judul Laporan (mm)</label>
                      <input id="pp-kopToTitleGap" type="number" min="0" max="30" step="0.5" value="<?= e((string)$printPage['kopToTitleGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                      <label for="pp-identityFontSize" class="block text-[11px] font-semibold text-slate-600 mb-1">Font Identitas (pt)</label>
                      <input id="pp-identityFontSize" type="number" min="6" max="16" step="0.5" value="<?= e((string)$printPage['identityFontSize']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                      <label for="pp-tableFontSize" class="block text-[11px] font-semibold text-slate-600 mb-1">Font Tabel &amp; Isi (pt)</label>
                      <input id="pp-tableFontSize" type="number" min="6" max="16" step="0.5" value="<?= e((string)$printPage['tableFontSize']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                  </div>
                </div>

                <!-- 3. Jarak Tanda Tangan -->
                <div class="lg:col-span-2 bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                  <div class="text-xs font-bold text-slate-900">3. Jarak Tanda Tangan (Orang Tua, Wali Kelas &amp; Kepala Sekolah)</div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                      <label for="pp-signatureTopGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Jarak Atas ke Tanda Tangan (mm)</label>
                      <input id="pp-signatureTopGap" type="number" min="0" max="30" step="0.5" value="<?= e((string)$printPage['signatureTopGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Jarak dari kotak catatan ke baris Orang Tua &amp; Wali Kelas</span>
                    </div>
                    <div>
                      <label for="pp-signatureSpace" class="block text-[11px] font-semibold text-slate-600 mb-1">Tinggi Ruang Tanda Tangan (mm)</label>
                      <input id="pp-signatureSpace" type="number" min="3" max="35" step="0.5" value="<?= e((string)$printPage['signatureSpace']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Ruang kosong ttd Orang Tua, Wali Kelas &amp; Kepala Sekolah</span>
                    </div>
                    <div>
                      <label for="pp-principalTopGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Jarak ke Kepala Sekolah (mm)</label>
                      <input id="pp-principalTopGap" type="number" min="0" max="30" step="0.5" value="<?= e((string)$printPage['principalTopGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Jarak dari baris Orang Tua / Wali Kelas ke Kepala Sekolah</span>
                    </div>
                  </div>
                </div>

                <!-- 4. Jarak Identitas Siswa -->
                <div class="lg:col-span-2 bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                  <div class="text-xs font-bold text-slate-900">4. Jarak Identitas Siswa</div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                      <label for="pp-identityLeftWidth" class="block text-[11px] font-semibold text-slate-600 mb-1">Posisi Kolom Kanan / Lebar Kiri (%)</label>
                      <input id="pp-identityLeftWidth" type="number" min="35" max="70" step="1" value="<?= e((string)$printPage['identityLeftWidth']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Kecilkan untuk mendekatkan Kelas ke Nama</span>
                    </div>
                    <div>
                      <label for="pp-identityRowGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Jarak Antar Baris Identitas (mm)</label>
                      <input id="pp-identityRowGap" type="number" min="0" max="10" step="0.1" value="<?= e((string)$printPage['identityRowGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Jarak vertikal Nama, NIS, dan Wali Kelas</span>
                    </div>
                    <div>
                      <label for="pp-identityToTableGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Jarak Identitas ke Tabel (mm)</label>
                      <input id="pp-identityToTableGap" type="number" min="0" max="25" step="0.5" value="<?= e((string)$printPage['identityToTableGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Jarak kotak identitas ke tabel nilai STS</span>
                    </div>
                  </div>
                </div>

                <!-- 5. Jarak Tabel Nilai dengan Tabel Ketidakhadiran & Catatan Wali Kelas -->
                <div class="lg:col-span-2 bg-white border border-slate-200 rounded-xl p-3.5 space-y-2.5">
                  <div class="text-xs font-bold text-slate-900">5. Jarak Tabel Nilai dengan Tabel Ketidakhadiran &amp; Catatan Wali Kelas</div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                      <label for="pp-tableToAbsenceGap" class="block text-[11px] font-semibold text-slate-600 mb-1">Jarak Tabel ke Ketidakhadiran &amp; Catatan (mm)</label>
                      <input id="pp-tableToAbsenceGap" type="number" min="0" max="25" step="0.5" value="<?= e((string)$printPage['tableToAbsenceGap']) ?>" oninput="onPrintPageInput()" class="w-full px-2.5 py-1.5 text-xs font-mono tabular-nums font-semibold border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                      <span class="block text-[10px] text-slate-400 mt-0.5">Jarak antara tabel nilai STS dengan bagian B. Ketidakhadiran &amp; C. Catatan Wali Kelas</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <!-- PANEL PENGATURAN KOP SURAT & TANGGAL RAPOR STS -->
        <?php if ($role !== 'siswa'): ?>
          <form id="sts-settings-panel" class="hidden pt-4 border-t border-slate-100 space-y-5">
            <div id="sts-settings-msg" class="hidden text-xs font-medium rounded-lg px-3 py-2 border"></div>

            <!-- Logo Kiri & Logo Kanan -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <?php foreach (['Left' => ['id' => 'sts-logo-left', 'title' => 'Logo Kiri Kop Surat', 'btnLabel' => 'Pilih Gambar Logo Kiri', 'val' => (string)($stsSettings['logoLeft'] ?? '')], 'Right' => ['id' => 'sts-logo-right', 'title' => 'Logo Kanan Kop Surat', 'btnLabel' => 'Pilih Gambar Logo Kanan', 'val' => (string)($stsSettings['logoRight'] ?? '')]] as $sideKey => $lConf): ?>
                <div class="border border-slate-200 rounded-xl p-3.5 bg-slate-50/60 space-y-2.5">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-slate-800"><?= e($lConf['title']) ?></span>
                    <button type="button" id="<?= e($lConf['id']) ?>-clear" onclick="clearStsLogo('<?= e($sideKey) ?>')" class="<?= $lConf['val'] === '' ? 'hidden ' : '' ?>inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
                      <i data-lucide="trash-2" class="w-3 h-3"></i>
                      Hapus Logo
                    </button>
                  </div>
                  <div class="flex items-center gap-3">
                    <div class="w-16 h-16 rounded-lg border border-slate-300 bg-white flex items-center justify-center overflow-hidden shrink-0">
                      <img id="<?= e($lConf['id']) ?>-preview" src="<?= e($lConf['val']) ?>" alt="Preview <?= e($lConf['title']) ?>" class="<?= $lConf['val'] === '' ? 'hidden ' : '' ?>w-full h-full object-contain p-1">
                      <span id="<?= e($lConf['id']) ?>-empty" class="<?= $lConf['val'] !== '' ? 'hidden ' : '' ?>text-[10px] text-slate-400 text-center px-1">Belum ada logo</span>
                    </div>
                    <div class="space-y-1.5">
                      <input id="<?= e($lConf['id']) ?>" type="hidden" value="<?= e($lConf['val']) ?>">
                      <input id="<?= e($lConf['id']) ?>-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadStsLogo(event, '<?= e($sideKey) ?>')">
                      <button type="button" onclick="document.getElementById('<?= e($lConf['id']) ?>-file').click()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-white hover:bg-emerald-50 border border-emerald-300 rounded-lg cursor-pointer">
                        <i data-lucide="image-plus" class="w-3.5 h-3.5"></i>
                        <?= e($lConf['btnLabel']) ?>
                      </button>
                      <p class="text-[11px] text-slate-500">Format PNG / JPG / WEBP (maks. 3 MB).</p>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <!-- Baris 1-8 Kop Surat -->
            <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/40 space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                <div>
                  <h4 class="text-xs font-bold text-slate-900">Susunan Teks Kop Surat (Baris 1–6) &amp; Bawah Kop (Baris 7–8)</h4>
                  <p class="text-[11px] text-slate-500">Atur isi teks, gaya font (Tebal, Miring, Normal), ukuran font (px), serta jarak bawah tiap baris (mm).</p>
                </div>
                <button type="button" onclick="resetKopDefaults()" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer whitespace-nowrap">
                  <i data-lucide="rotate-ccw" class="w-3 h-3"></i>
                  Reset Default Kop
                </button>
              </div>
              <div class="space-y-2.5">
                <?php foreach ($kopMeta as $kKey => $meta):
                  $line = $kop[$kKey] ?? $defaultStsSettings['kopLines'][$kKey];
                  $isBold = ($line['fontWeight'] ?? 'normal') === 'bold';
                  $isItalic = ($line['fontStyle'] ?? 'normal') === 'italic';
                  $isNormal = !$isBold && !$isItalic;
                  $lineSpacing = (float)($line['spacingAfter'] ?? $meta['defaultSpacing']);
                ?>
                  <div class="space-y-2">
                    <?php if ($meta['dividerBefore']): ?>
                      <div class="pt-2 border-t border-dashed border-slate-300 text-[11px] font-bold uppercase tracking-wider text-emerald-800">
                        Bawah Kop (Judul Laporan)
                      </div>
                    <?php endif; ?>
                    <div class="kop-editor-row grid grid-cols-1 lg:grid-cols-12 gap-2 items-center bg-white border border-slate-200 rounded-lg p-2.5" data-kop-key="<?= e($kKey) ?>">
                      <div class="lg:col-span-2 text-xs font-semibold text-slate-700"><?= e($meta['label']) ?></div>
                      <?php if ($meta['split']): ?>
                        <div class="lg:col-span-5 grid grid-cols-1 sm:grid-cols-2 gap-2">
                          <input type="text" class="kop-text w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-emerald-500" value="<?= e($line['text'] ?? '') ?>" oninput="refreshKopLivePreview()" placeholder="Kiri (contoh: NPSN: ...)" aria-label="Baris 4 Kiri">
                          <input type="text" class="kop-secondary w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-emerald-500" value="<?= e($line['secondaryText'] ?? '') ?>" oninput="refreshKopLivePreview()" placeholder="Kanan (contoh: NSS: ...)" aria-label="Baris 4 Kanan">
                        </div>
                      <?php else: ?>
                        <div class="lg:col-span-5">
                          <input type="text" class="kop-text w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-emerald-500" value="<?= e($line['text'] ?? '') ?>" oninput="refreshKopLivePreview()" aria-label="<?= e($meta['label']) ?>">
                        </div>
                      <?php endif; ?>
                      <div class="lg:col-span-5 flex flex-wrap items-center justify-end gap-1.5">
                        <input type="hidden" class="kop-fw" value="<?= $isBold ? 'bold' : 'normal' ?>">
                        <input type="hidden" class="kop-fs" value="<?= $isItalic ? 'italic' : 'normal' ?>">
                        <button type="button" onclick="toggleKopStyle('<?= e($kKey) ?>', 'bold')" title="Font Tebal (Bold)" class="kop-btn-bold inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold rounded-md border cursor-pointer transition-colors <?= $isBold ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50' ?>">
                          <i data-lucide="bold" class="w-3 h-3"></i>
                          Tebal
                        </button>
                        <button type="button" onclick="toggleKopStyle('<?= e($kKey) ?>', 'italic')" title="Font Miring (Italic)" class="kop-btn-italic inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold italic rounded-md border cursor-pointer transition-colors <?= $isItalic ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50' ?>">
                          <i data-lucide="italic" class="w-3 h-3"></i>
                          Miring
                        </button>
                        <button type="button" onclick="toggleKopStyle('<?= e($kKey) ?>', 'normal')" title="Font Normal" class="kop-btn-normal px-2 py-1 text-[11px] font-medium rounded-md border cursor-pointer transition-colors <?= $isNormal ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50' ?>">Normal</button>
                        <div class="inline-flex items-center gap-1 border border-slate-300 rounded-md px-1.5 py-0.5 bg-slate-50">
                          <input type="number" min="8" max="36" value="<?= (int)($line['fontSize'] ?? 12) ?>" oninput="refreshKopLivePreview()" aria-label="Ukuran font <?= e($meta['label']) ?>" class="kop-size w-10 text-center font-mono tabular-nums text-xs font-semibold bg-transparent text-slate-800 focus:outline-none">
                          <span class="text-[10px] font-mono text-slate-500">px</span>
                        </div>
                        <div title="<?= e($meta['spacingHint']) ?>" class="inline-flex items-center gap-1 border border-indigo-200 rounded-md px-1.5 py-0.5 bg-indigo-50/70">
                          <span class="text-[10px] font-semibold text-indigo-700">Jarak</span>
                          <input type="number" min="0" max="25" step="0.1" value="<?= e((string)$lineSpacing) ?>" oninput="refreshKopLivePreview()" aria-label="Jarak bawah <?= e($meta['label']) ?> (mm)" class="kop-spacing w-11 text-center font-mono tabular-nums text-xs font-semibold bg-transparent text-slate-900 focus:outline-none">
                          <span class="text-[10px] font-mono text-indigo-600">mm</span>
                        </div>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>

            <!-- Opsi Tampilkan / Sembunyikan KKM & Deskripsi -->
            <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/40 space-y-3">
              <h4 class="text-xs font-bold text-slate-900">Opsi Tampilkan / Sembunyikan Kolom KKM &amp; Deskripsi Capaian Kompetensi</h4>
              <div class="flex flex-wrap items-center gap-6">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                  <input type="checkbox" id="sts-show-kkm" <?= !empty($stsSettings['showKkm']) ? 'checked' : '' ?> onchange="refreshKopLivePreview()" class="w-4 h-4 accent-emerald-600 rounded border-slate-300 cursor-pointer">
                  Tampilkan Tabel KKM
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                  <input type="checkbox" id="sts-show-desc" <?= !empty($stsSettings['showDescription']) ? 'checked' : '' ?> onchange="refreshKopLivePreview()" class="w-4 h-4 accent-emerald-600 rounded border-slate-300 cursor-pointer">
                  Tampilkan Tabel Deskripsi
                </label>
              </div>
            </div>

            <!-- Tempat, Tanggal, Kepala Sekolah -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kota / Tempat Tanda Tangan</label>
                <input id="sts-city" type="text" value="<?= e($stsSettings['city'] ?? 'Tulungagung') ?>" oninput="refreshKopLivePreview()" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Pembagian Rapor</label>
                <input id="sts-date" type="date" value="<?= e($stsSettings['reportDate'] ?? todayIso()) ?>" oninput="refreshKopLivePreview()" class="w-full px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kepala Sekolah</label>
                <input id="sts-principal-name" type="text" value="<?= e($stsSettings['principalName'] ?? '') ?>" oninput="refreshKopLivePreview()" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">NIP Kepala Sekolah</label>
                <input id="sts-principal-nip" type="text" value="<?= e($stsSettings['principalNip'] ?? '') ?>" oninput="refreshKopLivePreview()" class="w-full px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500">
              </div>
            </div>

            <div class="flex justify-end">
              <button type="submit" id="sts-settings-save-btn" class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg cursor-pointer">
                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                <span id="sts-settings-save-label">Simpan Pengaturan Rapor</span>
              </button>
            </div>
          </form>
        <?php endif; ?>
      </div>

      <!-- LEMBAR RAPOR STS SIAP CETAK -->
      <?php if (count($studentsToPrint) === 0): ?>
        <div class="bg-white border border-slate-200 rounded-2xl p-10 text-center text-sm text-slate-500 space-y-2">
          <i data-lucide="file-text" class="w-8 h-8 text-slate-300 mx-auto"></i>
          <p>Belum ada siswa aktif pada kelas ini untuk dicetak Rapor STS-nya.</p>
        </div>
      <?php else: ?>
        <div class="space-y-8 print:space-y-0 overflow-x-auto pb-2 print:overflow-visible print:pb-0">
          <?php
          $toPdfPt = static fn (int $px): string => round(max(6, $px * 0.75), 2) . 'pt';
          $showKkmPhp = !empty($stsSettings['showKkm']);
          $showDescPhp = !empty($stsSettings['showDescription']);
          foreach ($studentsToPrint as $sheetIdx => $stuObj):
            $attRec = null;
            $attId = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$stuObj['id']}";
            foreach ($stsAttendance as $a) { if ($a['id'] === $attId) { $attRec = $a; break; } }
            $daily = $dailyAbsenceSummaryMap[$stuObj['id']] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
            $sakitCount = $attRec ? (int)$attRec['sakit'] : (int)$daily['sakit'];
            $izinCount = $attRec ? (int)$attRec['izin'] : (int)$daily['izin'];
            $alphaCount = $attRec ? (int)$attRec['alpha'] : (int)$daily['alpha'];
            $homeroomNote = ($attRec && trim((string)$attRec['homeroomNote']) !== '')
                ? (string)$attRec['homeroomNote']
                : 'Terus semangat belajar, jaga kedisiplinan, dan tingkatkan keaktifan dalam setiap pembelajaran.';
            $logoLeft = (string)($stsSettings['logoLeft'] ?? '');
            $logoRight = (string)($stsSettings['logoRight'] ?? '');
          ?>
            <article style="font-family: Arial, Helvetica, sans-serif; padding-top: <?= $printPage['marginTop'] ?>mm; padding-bottom: <?= $printPage['marginBottom'] ?>mm; padding-left: <?= $printPage['marginLeft'] ?>mm; padding-right: <?= $printPage['marginRight'] ?>mm;" class="sts-sheet shrink-0 box-border mx-auto bg-white border border-slate-300 rounded-2xl print:rounded-none print:border-0 print:!p-0 shadow-sm print:shadow-none text-black print:w-full print:max-w-none print:min-h-0 <?= $paperSize === 'F4' ? 'w-[215mm] min-w-[215mm] max-w-[215mm] min-h-[330mm]' : 'w-[210mm] min-w-[210mm] max-w-[210mm] min-h-[297mm]' ?> <?= $sheetIdx < count($studentsToPrint) - 1 ? 'sts-break-after' : '' ?>" data-student-id="<?= e($stuObj['id']) ?>">
              <header class="sheet-header" style="margin-bottom: <?= $printPage['kopToTitleGap'] ?>mm;">
                <div class="flex items-center justify-between gap-[3.5mm]">
                  <div class="w-[19mm] h-[19mm] shrink-0 flex items-center justify-center">
                    <img src="<?= e($logoLeft) ?>" alt="Logo Kiri" class="sheet-logo-left <?= $logoLeft === '' ? 'hidden ' : '' ?>max-w-[19mm] max-h-[19mm] w-auto h-auto object-contain">
                  </div>
                  <div class="flex-1 text-center text-black leading-[1.22]">
                    <?php foreach (['line1','line2','line3'] as $lk): $l = $kop[$lk] ?? $defaultStsSettings['kopLines'][$lk]; ?>
                      <div class="sheet-kop-<?= e($lk) ?> leading-[1.22]" style="font-size: <?= $toPdfPt((int)$l['fontSize']) ?>; font-weight: <?= e($l['fontWeight']) ?>; font-style: <?= e($l['fontStyle']) ?>; margin-bottom: <?= (float)($l['spacingAfter'] ?? 0.5) ?>mm;"><?= e($l['text']) ?></div>
                    <?php endforeach; ?>
                    <?php $l4 = $kop['line4'] ?? $defaultStsSettings['kopLines']['line4']; ?>
                    <div class="sheet-kop-line4 flex items-center justify-between gap-4 w-full max-w-[108mm] mx-auto leading-[1.22] <?= (empty($l4['text']) && empty($l4['secondaryText'])) ? 'hidden' : '' ?>" style="font-size: <?= $toPdfPt((int)$l4['fontSize']) ?>; font-weight: <?= e($l4['fontWeight']) ?>; font-style: <?= e($l4['fontStyle']) ?>; margin-bottom: <?= (float)($l4['spacingAfter'] ?? 0.5) ?>mm;">
                      <span class="sheet-kop-line4-left"><?= e($l4['text'] ?? '') ?></span>
                      <span class="sheet-kop-line4-right"><?= e($l4['secondaryText'] ?? '') ?></span>
                    </div>
                    <?php $l5 = $kop['line5'] ?? $defaultStsSettings['kopLines']['line5']; ?>
                    <div class="sheet-kop-line5 leading-[1.22]" style="font-size: <?= $toPdfPt((int)$l5['fontSize']) ?>; font-weight: <?= e($l5['fontWeight']) ?>; font-style: <?= e($l5['fontStyle']) ?>; margin-bottom: <?= (float)($l5['spacingAfter'] ?? 0.5) ?>mm;"><?= e($l5['text']) ?></div>
                    <?php $l6 = $kop['line6'] ?? $defaultStsSettings['kopLines']['line6']; ?>
                    <div class="sheet-kop-line6 leading-[1.22]" style="font-size: <?= $toPdfPt((int)$l6['fontSize']) ?>; font-weight: <?= e($l6['fontWeight']) ?>; font-style: <?= e($l6['fontStyle']) ?>;"><?= e($l6['text']) ?></div>
                  </div>
                  <div class="w-[19mm] h-[19mm] shrink-0 flex items-center justify-center">
                    <img src="<?= e($logoRight) ?>" alt="Logo Kanan" class="sheet-logo-right <?= $logoRight === '' ? 'hidden ' : '' ?>max-w-[19mm] max-h-[19mm] w-auto h-auto object-contain">
                  </div>
                </div>
                <div class="sheet-kop-divider" style="margin-top: <?= (float)($l6['spacingAfter'] ?? 1.8) ?>mm;">
                  <div class="border-t-[0.75mm] border-black"></div>
                  <div class="mt-[0.65mm] border-t-[0.25mm] border-black"></div>
                </div>
              </header>

              <?php
                $l7 = $kop['line7'] ?? $defaultStsSettings['kopLines']['line7'];
                $l8 = $kop['line8'] ?? $defaultStsSettings['kopLines']['line8'];
              ?>
              <div class="sheet-subkop-wrap text-center leading-[1.22] text-black" style="margin-bottom: <?= (float)($l8['spacingAfter'] ?? 2.6) ?>mm;">
                <div class="sheet-kop-line7 leading-[1.22]" style="font-size: <?= $toPdfPt((int)$l7['fontSize']) ?>; font-weight: <?= e($l7['fontWeight']) ?>; font-style: <?= e($l7['fontStyle']) ?>; margin-bottom: <?= (float)($l7['spacingAfter'] ?? 0.6) ?>mm;"><?= e($l7['text']) ?></div>
                <div class="sheet-kop-line8 leading-[1.22]" style="font-size: <?= $toPdfPt((int)$l8['fontSize']) ?>; font-weight: <?= e($l8['fontWeight']) ?>; font-style: <?= e($l8['fontStyle']) ?>;"><?= e($l8['text']) ?></div>
              </div>

              <?php $rightIdRatio = max(30, 100 - (float)$printPage['identityLeftWidth']); ?>
              <section style="font-size: <?= $printPage['identityFontSize'] ?>pt; grid-template-columns: <?= $printPage['identityLeftWidth'] ?>fr <?= $rightIdRatio ?>fr; column-gap: 2mm; row-gap: <?= $printPage['identityRowGap'] ?>mm; margin-bottom: <?= $printPage['identityToTableGap'] ?>mm;" class="sheet-identity grid border border-black rounded-[1.5mm] px-[3.2mm] py-[2.2mm] bg-white text-black leading-[1.22]">
                <div class="flex items-start min-w-0">
                  <span class="w-[31mm] shrink-0 font-normal text-black">Nama Peserta Didik</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-bold text-black text-left break-words"><?= e($stuObj['name']) ?></span>
                </div>
                <div class="flex items-start min-w-0">
                  <span class="w-[26mm] shrink-0 font-normal text-black">Kelas</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-normal text-black text-left break-words"><?= e($currentClass['name'] ?? '—') ?> (<?= e($currentClass['gradeLevel'] ?? '—') ?>)</span>
                </div>
                <div class="flex items-start min-w-0">
                  <span class="w-[31mm] shrink-0 font-normal text-black">NIS / NISN</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-normal text-black text-left"><?= e($stuObj['nis']) ?><?= !empty($stuObj['nisn']) ? ' / ' . e($stuObj['nisn']) : '' ?></span>
                </div>
                <div class="flex items-start min-w-0">
                  <span class="w-[26mm] shrink-0 font-normal text-black">Semester</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-normal text-black text-left"><?= e($selectedSem) ?></span>
                </div>
                <div class="flex items-start min-w-0">
                  <span class="w-[31mm] shrink-0 font-normal text-black">Wali Kelas</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-bold text-black text-left break-words"><?= e($resolvedHomeroom['name']) ?></span>
                </div>
                <div class="flex items-start min-w-0">
                  <span class="w-[26mm] shrink-0 font-normal text-black">Tahun Pelajaran</span>
                  <span class="w-[2.5mm] shrink-0 font-normal text-black">:</span>
                  <span class="flex-1 font-normal text-black text-left"><?= e($selectedAy) ?></span>
                </div>
              </section>

              <section class="sheet-score-section" style="margin-bottom: <?= $printPage['tableToAbsenceGap'] ?>mm;">
                <h4 style="font-size: <?= $printPage['tableFontSize'] ?>pt; font-family: Arial, Helvetica, sans-serif;" class="sheet-table-heading font-bold uppercase text-black mb-[2mm] leading-tight">
                  A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)
                </h4>
                <table style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-table w-full table-fixed border border-black border-collapse text-black leading-[1.22]">
                  <colgroup>
                    <col class="w-[8mm]">
                    <col class="sheet-col-mapel <?= $showDescPhp ? 'w-[46mm]' : '' ?>">
                    <col class="w-[11.5mm] sheet-col-kkm <?= $showKkmPhp ? '' : 'hidden' ?>">
                    <col class="w-[10mm]">
                    <col class="w-[10mm]">
                    <col class="w-[10mm]">
                    <col class="w-[10.5mm]">
                    <col class="sheet-col-desc <?= $showDescPhp ? '' : 'hidden' ?>">
                  </colgroup>
                  <thead>
                    <tr class="bg-[#f3f4f6] text-black font-bold">
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">No</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">Mata Pelajaran</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold sheet-col-kkm <?= $showKkmPhp ? '' : 'hidden' ?>">KKM</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">TP1</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">TP2</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">TP3</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold">STS</th>
                      <th class="border border-black py-[1.15mm] px-[1.3mm] text-center font-bold sheet-col-desc <?= $showDescPhp ? '' : 'hidden' ?>">Deskripsi Capaian Kompetensi</th>
                    </tr>
                  </thead>
                  <tbody class="sts-key-tbody">
                    <?php foreach ($activeKeySubjects as $idx => $kItem):
                      $sr = $findScoreRecordForKey((string)$stuObj['id'], $kItem);
                    ?>
                      <tr>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle"><?= $idx + 1 ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-left font-normal text-black align-middle break-words"><?= e($kItem['label']) ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle sheet-col-kkm <?= $showKkmPhp ? '' : 'hidden' ?>"><?= (int)($sr['kkm'] ?? 75) ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle"><?= $sr['tp1'] ?? '—' ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle"><?= $sr['tp2'] ?? '—' ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle"><?= $sr['tp3'] ?? '—' ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle"><?= $sr['score'] ?? '—' ?></td>
                        <td class="border border-black py-[1.15mm] px-[1.3mm] text-left font-normal text-black align-middle break-words sheet-col-desc <?= $showDescPhp ? '' : 'hidden' ?>"><?= e(($sr['competencyNote'] ?? '') !== '' ? $sr['competencyNote'] : '—') ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </section>

              <section class="sheet-bc-section grid grid-cols-[43%_1fr] gap-[4.5mm] items-stretch" style="margin-bottom: <?= $printPage['signatureTopGap'] ?>mm;">
                <div class="flex flex-col">
                  <h4 style="font-size: <?= $printPage['tableFontSize'] ?>pt; font-family: Arial, Helvetica, sans-serif;" class="sheet-table-heading font-bold uppercase text-black mb-[2mm] leading-tight">
                    B. KETIDAKHADIRAN
                  </h4>
                  <table style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-table w-full table-fixed border border-black border-collapse text-black leading-[1.22]">
                    <colgroup>
                      <col>
                      <col class="w-[20mm]">
                    </colgroup>
                    <tbody>
                      <tr>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-left font-normal text-black">Sakit</td>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-right font-normal text-black"><?= $sakitCount ?> hari</td>
                      </tr>
                      <tr>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-left font-normal text-black">Izin</td>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-right font-normal text-black"><?= $izinCount ?> hari</td>
                      </tr>
                      <tr>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-left font-normal text-black">Tanpa Keterangan (Alpha)</td>
                        <td class="border border-black py-[1.2mm] px-[1.6mm] text-right font-normal text-black"><?= $alphaCount ?> hari</td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <div class="flex flex-col">
                  <h4 style="font-size: <?= $printPage['tableFontSize'] ?>pt; font-family: Arial, Helvetica, sans-serif;" class="sheet-table-heading font-bold uppercase text-black mb-[2mm] leading-tight">
                    C. CATATAN WALI KELAS
                  </h4>
                  <div style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-note-box flex-1 border border-black p-[2.6mm] font-normal text-black leading-[1.28] min-h-[19.5mm] break-words">
                    <?= e($homeroomNote) ?>
                  </div>
                </div>
              </section>

              <footer style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-footer text-black leading-tight break-inside-avoid">
                <div class="grid grid-cols-2">
                  <div class="text-center flex flex-col items-center">
                    <div class="font-normal text-black">Mengetahui,</div>
                    <div class="font-normal text-black mt-[0.7mm]">Orang Tua / Wali</div>
                    <div class="sheet-sig-space font-normal text-black" style="margin-top: <?= $printPage['signatureSpace'] ?>mm;">( ........................................ )</div>
                  </div>
                  <div class="text-center flex flex-col items-center">
                    <div class="sheet-city-date font-normal text-black"><?= e($stsSettings['city'] ?? 'Tulungagung') ?>, <?= e(formatIndoDate((string)($stsSettings['reportDate'] ?? todayIso()))) ?></div>
                    <div class="font-normal text-black mt-[0.7mm]">Wali Kelas</div>
                    <div class="sheet-sig-space" style="margin-top: <?= $printPage['signatureSpace'] ?>mm;">
                      <div class="font-bold text-black underline underline-offset-2"><?= e($resolvedHomeroom['name']) ?></div>
                      <div style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-table-font font-normal text-black mt-[0.7mm]">NIP. <?= e($resolvedHomeroom['nip'] ?: '—') ?></div>
                    </div>
                  </div>
                </div>

                <div class="sheet-principal-wrap flex justify-center" style="margin-top: <?= $printPage['principalTopGap'] ?>mm;">
                  <div class="text-center flex flex-col items-center min-w-[65mm]">
                    <div class="font-normal text-black">Mengetahui,</div>
                    <div class="font-normal text-black mt-[0.7mm]">Kepala Sekolah</div>
                    <div class="sheet-sig-space" style="margin-top: <?= $printPage['signatureSpace'] ?>mm;">
                      <div class="sheet-principal-name font-bold text-black underline underline-offset-2"><?= e($stsSettings['principalName'] ?? 'Kepala Sekolah') ?></div>
                      <div style="font-size: <?= $printPage['tableFontSize'] ?>pt;" class="sheet-principal-nip sheet-table-font font-normal text-black mt-[0.7mm]">NIP. <?= e($stsSettings['principalNip'] ?: '—') ?></div>
                    </div>
                  </div>
                </div>
              </footer>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($raportSection === 'nilai' && $role === 'guru'): ?>
  <div id="sts-delete-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl border border-rose-200 shadow-2xl max-w-md w-full overflow-hidden">
      <div class="h-1.5 bg-gradient-to-r from-rose-500 to-amber-500"></div>
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
            <i data-lucide="alert-triangle" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-sm font-bold text-slate-900">Hapus Data Nilai STS</h3>
            <p class="text-[11px] text-slate-500">Data terhapus diarsipkan ke Sampah &amp; dapat dipulihkan</p>
          </div>
        </div>
        <button type="button" onclick="closeStsDeleteModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer" aria-label="Tutup modal">
          <i data-lucide="x" class="w-4 h-4"></i>
        </button>
      </div>
      <div class="p-5 space-y-3">
        <label class="flex items-start gap-2.5 p-3 rounded-xl border border-rose-300 bg-rose-50/40 cursor-pointer">
          <input type="radio" name="sts-delete-scope" value="subject" checked class="mt-0.5 accent-rose-600">
          <div class="text-xs">
            <div class="font-semibold text-slate-900">Khusus Mata Pelajaran <?= e($selectedSubject) ?> — Kelas <?= e($currentClass['name'] ?? '—') ?></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Menghapus nilai TP1, TP2, TP3, STS, KKM, dan deskripsi untuk mapel terpilih pada <?= e($selectedAy) ?> · <?= e($selectedSem) ?>.</div>
          </div>
        </label>
        <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-slate-300 cursor-pointer">
          <input type="radio" name="sts-delete-scope" value="class" class="mt-0.5 accent-rose-600">
          <div class="text-xs">
            <div class="font-semibold text-slate-900">Seluruh Mata Pelajaran — Kelas <?= e($currentClass['name'] ?? '—') ?></div>
            <div class="text-[11px] text-slate-500 mt-0.5">Menghapus semua data nilai STS seluruh mata pelajaran di kelas ini pada <?= e($selectedAy) ?> · <?= e($selectedSem) ?>.</div>
          </div>
        </label>
        <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-slate-300 cursor-pointer">
          <input type="radio" name="sts-delete-scope" value="all" class="mt-0.5 accent-rose-600">
          <div class="text-xs">
            <div class="font-semibold text-rose-700">Seluruh Data Nilai STS Semua Kelas</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Mengosongkan seluruh catatan nilai STS di semua kelas, semester, dan mata pelajaran.</div>
          </div>
        </label>
      </div>
      <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
        <button type="button" onclick="closeStsDeleteModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer">Batal</button>
        <button type="button" id="btn-confirm-sts-delete" onclick="confirmStsDelete()" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
          <span id="btn-confirm-sts-delete-label">Ya, Hapus Data</span>
        </button>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($raportSection === 'cetak'): ?>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>
<?php endif; ?>

<?php
$printPdfStudents = [];
if ($raportSection === 'cetak') {
    foreach ($studentsToPrint as $stuObj) {
        $attRec = null;
        $attId = "{$selectedClassId}__{$selectedAy}__{$selectedSem}__{$stuObj['id']}";
        foreach ($stsAttendance as $a) { if ($a['id'] === $attId) { $attRec = $a; break; } }
        $daily = $dailyAbsenceSummaryMap[$stuObj['id']] ?? ['sakit' => 0, 'izin' => 0, 'alpha' => 0];
        $printPdfStudents[] = [
            'id' => (string)$stuObj['id'],
            'name' => (string)$stuObj['name'],
            'nis' => (string)$stuObj['nis'],
            'nisn' => (string)($stuObj['nisn'] ?? ''),
            'sakitCount' => $attRec ? (int)$attRec['sakit'] : (int)$daily['sakit'],
            'izinCount' => $attRec ? (int)$attRec['izin'] : (int)$daily['izin'],
            'alphaCount' => $attRec ? (int)$attRec['alpha'] : (int)$daily['alpha'],
            'homeroomNote' => ($attRec && trim((string)$attRec['homeroomNote']) !== '')
                ? (string)$attRec['homeroomNote']
                : 'Terus semangat belajar, jaga kedisiplinan, dan tingkatkan keaktifan dalam setiap pembelajaran.',
        ];
    }
}
?>

<script>
const STS_META = {
  section: <?= json_encode($raportSection) ?>,
  classId: <?= json_encode($selectedClassId) ?>,
  className: <?= json_encode($currentClass['name'] ?? 'Kelas') ?>,
  gradeLevel: <?= json_encode($currentClass['gradeLevel'] ?? '—') ?>,
  academicYear: <?= json_encode($selectedAy) ?>,
  semester: <?= json_encode($selectedSem) ?>,
  subject: <?= json_encode($selectedSubject) ?>,
  paperSize: <?= json_encode($paperSize) ?>,
  homeroomName: <?= json_encode($resolvedHomeroom['name'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
  homeroomNip: <?= json_encode($resolvedHomeroom['nip'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
};
const INITIAL_STS_SETTINGS = <?= json_encode($stsSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const DEFAULT_STS_SETTINGS = <?= json_encode($defaultStsSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const STS_ALL_SUBJECT_OPTIONS = <?= json_encode($allSubjectOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const STS_CLASS_SCORES = <?= json_encode($classStsScoresLookup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const STS_KEY_ALIASES = <?= json_encode(SchoolRepository::stsKeySubjectAliases(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const STS_CLASS_STUDENT_IDS = <?= json_encode(array_values(array_map(static fn (array $s): string => (string)$s['id'], $classStudents)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const STS_PRINT_STUDENTS = <?= json_encode($printPdfStudents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function switchStsSubject(subj) {
  const el = document.getElementById('filter-subject-input');
  if (el) el.value = subj;
  document.getElementById('sts-filter-form')?.submit();
}

function switchPrintParam(key, val) {
  const idMap = { printMode: 'filter-print-mode', paper: 'filter-paper', studentId: 'filter-student-id' };
  const el = document.getElementById(idMap[key]);
  if (el) el.value = val;
  if (key === 'studentId') {
    const pm = document.getElementById('filter-print-mode');
    if (pm) pm.value = 'single';
  }
  document.getElementById('sts-filter-form')?.submit();
}

/* === INPUT NILAI STS LIVE METRICS, IMPORT EXCEL (.XLSX), EXPORT (.XLSX) & HAPUS DATA === */
function refreshStsScoreMetrics() {
  const rows = Array.from(document.querySelectorAll('.sts-score-row'));
  if (rows.length === 0) return;

  let filledSts = 0;
  let sumSts = 0;
  let tpCount = 0;
  let sumTp = 0;
  let dirty = false;

  rows.forEach((r) => {
    const tp1 = r.querySelector('.s-tp1');
    const tp2 = r.querySelector('.s-tp2');
    const tp3 = r.querySelector('.s-tp3');
    const kkm = r.querySelector('.s-kkm');
    const sc = r.querySelector('.s-score');
    const note = r.querySelector('.s-note');

    [tp1, tp2, tp3].forEach((inp) => {
      if (inp && inp.value.trim() !== '' && !Number.isNaN(Number(inp.value))) {
        tpCount++;
        sumTp += Number(inp.value);
      }
    });
    if (sc && sc.value.trim() !== '' && !Number.isNaN(Number(sc.value))) {
      filledSts++;
      sumSts += Number(sc.value);
    }
    [tp1, tp2, tp3, kkm, sc, note].forEach((inp) => {
      if (inp && inp.value !== (inp.dataset.orig || '')) dirty = true;
    });
  });

  const elFilled = document.getElementById('kpi-sts-filled');
  const elAvgTp = document.getElementById('kpi-sts-avgtp');
  const elAvgSc = document.getElementById('kpi-sts-avgscore');
  if (elFilled) elFilled.textContent = `${filledSts} / ${rows.length}`;
  if (elAvgTp) elAvgTp.textContent = tpCount > 0 ? (sumTp / tpCount).toFixed(1) : '—';
  if (elAvgSc) elAvgSc.textContent = filledSts > 0 ? (sumSts / filledSts).toFixed(1) : '—';

  const badge = document.getElementById('sts-save-badge');
  const btnLbl = document.getElementById('btn-save-sts-scores-label');
  if (badge) {
    if (dirty) {
      badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-md bg-amber-50 text-amber-800 border border-amber-300 whitespace-nowrap';
      badge.innerHTML = '<i data-lucide="alert-circle" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i><span>Data belum tersimpan</span>';
    } else {
      badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap';
      badge.innerHTML = '<i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i><span>Data tersimpan</span>';
    }
    if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
  }
  if (btnLbl) {
    btnLbl.textContent = dirty ? 'Simpan Data Nilai STS*' : 'Simpan Data Nilai STS';
  }
}

function updateSubjectProgressCardCount(subjectName, filledCount) {
  document.querySelectorAll('[data-sts-progress-subject]').forEach((el) => {
    const subj = el.dataset.stsProgressSubject || '';
    if (subjectName !== '*' && subj !== subjectName) return;
    const total = Number(el.dataset.total || STS_CLASS_STUDENT_IDS.length || 0);
    el.textContent = `${filledCount}/${total} siswa terisi`;
    if (el.dataset.selected !== '1') {
      const isComp = total > 0 && filledCount === total;
      el.className = 'text-[11px] font-mono tabular-nums mt-1 ' + (isComp ? 'text-emerald-700 font-semibold' : 'text-slate-500');
    }
  });
}

function onStsScoreInput() {
  refreshStsScoreMetrics();
}

function filterStsScoreRows() {
  const q = (document.getElementById('sts-score-search')?.value || '').trim().toLowerCase();
  document.querySelectorAll('.sts-score-row').forEach((row) => {
    const s = row.dataset.search || '';
    row.classList.toggle('hidden', q !== '' && !s.includes(q));
  });
}

function parseImportedScoreCell(raw) {
  if (raw === null || raw === undefined) return undefined;
  const text = String(raw).trim();
  if (!text || text === '-' || text === '—') return undefined;
  const num = Number(text.replace(',', '.'));
  if (Number.isNaN(num)) return undefined;
  return Math.max(0, Math.min(100, Math.round(num)));
}

async function handleImportStsExcel(ev) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;

  const msg = document.getElementById('sts-score-msg');
  const setScoreMsg = (text, isWarn = false) => {
    if (msg) {
      msg.textContent = text;
      msg.className = 'mx-6 mt-4 text-xs font-medium rounded-xl px-4 py-3 border ' +
        (isWarn ? 'text-amber-800 bg-amber-50 border-amber-200' : 'text-emerald-800 bg-emerald-50 border-emerald-200');
    }
    SKSD.toast(text, isWarn ? 'warning' : 'success');
  };

  const ext = (file.name.split('.').pop() || '').toLowerCase();
  if (ext !== 'xlsx') {
    setScoreMsg('Format file harus berupa Excel (.xlsx).', true);
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    setScoreMsg('Ukuran file maksimal 5 MB.', true);
    return;
  }

  try {
    const rows = await SKSD.readSpreadsheetRows(file);
    const norm = (v) => String(v ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    let headerIdx = -1, colNis = -1, colName = -1, colTp1 = -1, colTp2 = -1, colTp3 = -1, colSts = -1, colKkm = -1, colNote = -1;

    for (let i = 0; i < Math.min(rows.length, 15); i++) {
      const r = rows[i];
      if (!Array.isArray(r)) continue;
      const h = r.map(norm);
      const nIdx = h.findIndex((x) => ['nis', 'nis / nisn', 'nis/nisn', 'nisn'].includes(x));
      const nmIdx = h.findIndex((x) => ['nama', 'nama siswa', 'nama peserta didik', 'nama lengkap'].includes(x));
      const t1 = h.findIndex((x) => ['tp1', 'tp 1', 'nilai tp1'].includes(x));
      const t2 = h.findIndex((x) => ['tp2', 'tp 2', 'nilai tp2'].includes(x));
      const t3 = h.findIndex((x) => ['tp3', 'tp 3', 'nilai tp3'].includes(x));
      const sIdx = h.findIndex((x) => ['sts', 'nilai sts'].includes(x));
      const kIdx = h.findIndex((x) => x === 'kkm' || x === 'nilai kkm');
      const dIdx = h.findIndex((x) => x.includes('catatan') || x.includes('deskripsi') || x.includes('kompetensi'));
      if ((nIdx !== -1 || nmIdx !== -1) && (t1 !== -1 || t2 !== -1 || t3 !== -1 || kIdx !== -1 || sIdx !== -1 || dIdx !== -1)) {
        headerIdx = i; colNis = nIdx; colName = nmIdx; colTp1 = t1; colTp2 = t2; colTp3 = t3; colSts = sIdx; colKkm = kIdx; colNote = dIdx;
        break;
      }
    }

    if (headerIdx === -1) {
      setScoreMsg('Header kolom tidak dikenali. Pastikan file .xlsx memiliki kolom NIS / NISN atau Nama Siswa beserta TP1, TP2, TP3, KKM, STS, atau Deskripsi Capaian Kompetensi.', true);
      return;
    }

    const rowByNis = new Map();
    const rowByName = new Map();
    document.querySelectorAll('.sts-score-row').forEach((tr) => {
      rowByNis.set(String(tr.dataset.studentNis || '').trim().toLowerCase(), tr);
      rowByName.set(String(tr.dataset.studentName || '').trim().toLowerCase(), tr);
    });

    let matched = 0, skipped = 0;
    for (let i = headerIdx + 1; i < rows.length; i++) {
      const r = rows[i];
      if (!Array.isArray(r)) continue;
      const nisVal = colNis !== -1 ? String(r[colNis] ?? '').trim().toLowerCase() : '';
      const nameVal = colName !== -1 ? String(r[colName] ?? '').trim().toLowerCase() : '';
      if (!nisVal && !nameVal) continue;
      const tr = (nisVal ? rowByNis.get(nisVal) : null) || (nameVal ? rowByName.get(nameVal) : null);
      if (!tr) { skipped++; continue; }

      const v1 = colTp1 !== -1 ? parseImportedScoreCell(r[colTp1]) : undefined;
      const v2 = colTp2 !== -1 ? parseImportedScoreCell(r[colTp2]) : undefined;
      const v3 = colTp3 !== -1 ? parseImportedScoreCell(r[colTp3]) : undefined;
      const vs = colSts !== -1 ? parseImportedScoreCell(r[colSts]) : undefined;
      const vk = colKkm !== -1 ? parseImportedScoreCell(r[colKkm]) : undefined;
      const vnRaw = colNote !== -1 ? String(r[colNote] ?? '').trim() : '';
      const vn = vnRaw !== '' && vnRaw !== '-' && vnRaw !== '—' ? vnRaw : '';

      if (v1 !== undefined && tr.querySelector('.s-tp1')) tr.querySelector('.s-tp1').value = String(v1);
      if (v2 !== undefined && tr.querySelector('.s-tp2')) tr.querySelector('.s-tp2').value = String(v2);
      if (v3 !== undefined && tr.querySelector('.s-tp3')) tr.querySelector('.s-tp3').value = String(v3);
      if (vs !== undefined && tr.querySelector('.s-score')) tr.querySelector('.s-score').value = String(vs);
      if (vk !== undefined && tr.querySelector('.s-kkm')) tr.querySelector('.s-kkm').value = String(vk);
      if (vn !== '' && tr.querySelector('.s-note')) tr.querySelector('.s-note').value = vn;
      matched++;
    }

    if (matched === 0) {
      setScoreMsg(`Tidak ada nilai siswa kelas ${STS_META.className} yang cocok dari file "${file.name}".`, true);
      return;
    }

    refreshStsScoreMetrics();
    setScoreMsg(`Berhasil mengimpor nilai Excel (.xlsx) untuk ${matched} siswa${skipped > 0 ? ` (${skipped} baris dilewati)` : ''}. Klik "Simpan Data Nilai STS*" untuk menyimpan.`, false);
  } catch (err) {
    setScoreMsg('Gagal membaca file Excel. Pastikan file tidak rusak dan berformat .xlsx.', true);
  }
}

function exportStsScoresXlsx() {
  const headers = ['No', 'NIS / NISN', 'Nama Siswa', 'L/P', 'Mata Pelajaran', 'TP1', 'TP2', 'TP3', 'KKM', 'STS', 'Deskripsi Capaian Kompetensi'];
  const visibleRows = Array.from(document.querySelectorAll('.sts-score-row')).filter((r) => !r.classList.contains('hidden'));
  const toNumOrEmpty = (raw) => {
    const s = String(raw ?? '').trim();
    if (s === '') return '';
    const n = Number(s);
    return Number.isNaN(n) ? '' : n;
  };
  const rows = visibleRows.map((r, idx) => [
    idx + 1,
    r.dataset.studentNis || '',
    r.dataset.studentName || '',
    r.dataset.studentGender || 'L',
    STS_META.subject,
    toNumOrEmpty(r.querySelector('.s-tp1')?.value),
    toNumOrEmpty(r.querySelector('.s-tp2')?.value),
    toNumOrEmpty(r.querySelector('.s-tp3')?.value),
    toNumOrEmpty(r.querySelector('.s-kkm')?.value || 75) || 75,
    toNumOrEmpty(r.querySelector('.s-score')?.value),
    r.querySelector('.s-note')?.value || '',
  ]);
  const fname = `Nilai_STS_${STS_META.className}_${STS_META.subject}.xlsx`.replace(/\s+/g, '_');
  SKSD.exportExcelXlsx(fname, 'Nilai STS', headers, rows, [6, 16, 28, 6, 26, 8, 8, 8, 8, 8, 42]);
}

async function saveStsScores() {
  const m = document.getElementById('sts-score-msg');
  const btn = document.getElementById('btn-save-sts-scores');
  const lbl = document.getElementById('btn-save-sts-scores-label');
  const rows = Array.from(document.querySelectorAll('.sts-score-row'));
  if (!STS_META.classId || !STS_META.subject) {
    SKSD.toast('Pilih kelas dan mata pelajaran terlebih dahulu.', 'warning');
    return;
  }
  if (rows.length === 0) {
    SKSD.toast('Tidak ada siswa aktif pada kelas ini untuk disimpan.', 'warning');
    return;
  }
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const records = rows.map((r) => ({
      studentId: r.dataset.studentId || '',
      classId: STS_META.classId,
      academicYear: STS_META.academicYear,
      semester: STS_META.semester,
      subject: STS_META.subject,
      tp1: r.querySelector('.s-tp1')?.value ?? '',
      tp2: r.querySelector('.s-tp2')?.value ?? '',
      tp3: r.querySelector('.s-tp3')?.value ?? '',
      kkm: r.querySelector('.s-kkm')?.value || 75,
      score: r.querySelector('.s-score')?.value ?? '',
      competencyNote: r.querySelector('.s-note')?.value ?? '',
    }));
    await SKSD.post('sts_scores_save_bulk', { records });
    let filledCount = 0;
    rows.forEach((r) => {
      const scVal = r.querySelector('.s-score')?.value ?? '';
      if (String(scVal).trim() !== '' && !Number.isNaN(Number(scVal))) filledCount++;
      ['.s-tp1', '.s-tp2', '.s-tp3', '.s-kkm', '.s-score', '.s-note'].forEach((cls) => {
        const inp = r.querySelector(cls);
        if (inp) inp.dataset.orig = inp.value;
      });
    });
    updateSubjectProgressCardCount(STS_META.subject, filledCount);
    refreshStsScoreMetrics();
    const okMsg = `Data Nilai STS (${STS_META.subject}) berhasil disimpan.`;
    if (m) {
      m.textContent = okMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
    }
    SKSD.toast(okMsg, 'success');
  } catch (err) {
    const errMsg = (err && err.message) ? err.message : 'Gagal menyimpan nilai STS.';
    if (m) {
      m.textContent = errMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
    }
    SKSD.toast(errMsg, 'error');
  } finally {
    if (btn) btn.disabled = false;
    refreshStsScoreMetrics();
  }
}

function openStsDeleteModal() {
  const modal = document.getElementById('sts-delete-modal');
  if (!modal) return;
  const firstRadio = modal.querySelector('input[name="sts-delete-scope"][value="subject"]');
  if (firstRadio) firstRadio.checked = true;
  modal.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

function closeStsDeleteModal() {
  const modal = document.getElementById('sts-delete-modal');
  if (modal) modal.classList.add('hidden');
}

async function confirmStsDelete() {
  const modal = document.getElementById('sts-delete-modal');
  const scope = modal?.querySelector('input[name="sts-delete-scope"]:checked')?.value || 'subject';
  const btn = document.getElementById('btn-confirm-sts-delete');
  const lbl = document.getElementById('btn-confirm-sts-delete-label');
  const m = document.getElementById('sts-score-msg');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menghapus...';
  try {
    const res = await SKSD.post('sts_scores_delete_bulk', {
      scope,
      classId: STS_META.classId,
      academicYear: STS_META.academicYear,
      semester: STS_META.semester,
      subject: STS_META.subject,
    });
    document.querySelectorAll('.sts-score-row').forEach((r) => {
      ['.s-tp1', '.s-tp2', '.s-tp3', '.s-score', '.s-note'].forEach((cls) => {
        const inp = r.querySelector(cls);
        if (inp) {
          inp.value = '';
          inp.dataset.orig = '';
        }
      });
      const kkmInp = r.querySelector('.s-kkm');
      if (kkmInp) {
        kkmInp.value = '75';
        kkmInp.dataset.orig = '75';
      }
    });
    if (scope === 'subject') {
      updateSubjectProgressCardCount(STS_META.subject, 0);
    } else {
      updateSubjectProgressCardCount('*', 0);
    }
    refreshStsScoreMetrics();
    closeStsDeleteModal();
    const deletedCnt = Number(res?.deletedCount || 0);
    const scopeText = scope === 'all'
      ? 'seluruh kelas'
      : scope === 'class'
      ? `semua mata pelajaran kelas ${STS_META.className}`
      : `mata pelajaran ${STS_META.subject} (${STS_META.className})`;
    const infoMsg = deletedCnt > 0
      ? `Berhasil menghapus ${deletedCnt} data nilai STS (${scopeText}). Data dipindahkan ke Sampah & dapat dipulihkan.`
      : `Data nilai STS untuk ${scopeText} berhasil dikosongkan.`;
    if (m) {
      m.textContent = infoMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
    }
    SKSD.toast(infoMsg, 'success');
  } catch (err) {
    const errMsg = (err && err.message) ? err.message : 'Gagal menghapus data nilai STS.';
    if (m) {
      m.textContent = errMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
    }
    SKSD.toast(errMsg, 'error');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Ya, Hapus Data';
  }
}

/* === INPUT KETIDAKHADIRAN STS === */
function refreshStsAttMetrics(markDirty = false) {
  const rows = Array.from(document.querySelectorAll('.sts-att-row'));
  if (rows.length === 0) return;
  let totS = 0, totI = 0, totA = 0, totNotes = 0;
  rows.forEach((r) => {
    const s = Math.max(0, Number(r.querySelector('.sa-sakit')?.value) || 0);
    const i = Math.max(0, Number(r.querySelector('.sa-izin')?.value) || 0);
    const a = Math.max(0, Number(r.querySelector('.sa-alpha')?.value) || 0);
    const n = (r.querySelector('.sa-note')?.value || '').trim();
    totS += s; totI += i; totA += a;
    if (n.length > 0) totNotes++;
    const totCell = r.querySelector('.sa-row-total');
    if (totCell) totCell.textContent = String(s + i + a);
  });

  const elS = document.getElementById('kpi-att-sakit');
  const elI = document.getElementById('kpi-att-izin');
  const elA = document.getElementById('kpi-att-alpha');
  const elN = document.getElementById('kpi-att-notes');
  if (elS) elS.textContent = `${totS} hari`;
  if (elI) elI.textContent = `${totI} hari`;
  if (elA) elA.textContent = `${totA} hari`;
  if (elN) elN.textContent = `${totNotes} / ${rows.length}`;

  if (markDirty) {
    const lbl = document.getElementById('btn-save-sts-att-label');
    if (lbl) lbl.textContent = 'Simpan Ketidakhadiran*';
  }
}

function onStsAttInput() {
  refreshStsAttMetrics(true);
}

function filterStsAttRows() {
  const q = (document.getElementById('sts-att-search')?.value || '').trim().toLowerCase();
  document.querySelectorAll('.sts-att-row').forEach((row) => {
    const s = row.dataset.search || '';
    row.classList.toggle('hidden', q !== '' && !s.includes(q));
  });
}

function syncFromDailyAbsences() {
  document.querySelectorAll('.sts-att-row').forEach((r) => {
    r.querySelector('.sa-sakit').value = r.dataset.dailySakit || '0';
    r.querySelector('.sa-izin').value = r.dataset.dailyIzin || '0';
    r.querySelector('.sa-alpha').value = r.dataset.dailyAlpha || '0';
  });
  refreshStsAttMetrics(true);
  const m = document.getElementById('sts-att-msg');
  const msg = `Rekap ketidakhadiran berhasil disinkronkan dari menu Absensi (${STS_META.semester}). Klik "Simpan Ketidakhadiran*" untuk menyimpan.`;
  if (m) {
    m.textContent = msg;
    m.className = 'mx-6 mt-4 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
  }
  SKSD.toast('Rekap ketidakhadiran harian disinkronkan.', 'info');
}

async function saveStsAttendance() {
  const m = document.getElementById('sts-att-msg');
  const btn = document.getElementById('btn-save-sts-att');
  const lbl = document.getElementById('btn-save-sts-att-label');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const records = Array.from(document.querySelectorAll('.sts-att-row')).map((r) => ({
      studentId: r.dataset.studentId,
      classId: STS_META.classId,
      academicYear: STS_META.academicYear,
      semester: STS_META.semester,
      sakit: Number(r.querySelector('.sa-sakit').value) || 0,
      izin: Number(r.querySelector('.sa-izin').value) || 0,
      alpha: Number(r.querySelector('.sa-alpha').value) || 0,
      homeroomNote: r.querySelector('.sa-note').value,
    }));
    await SKSD.post('sts_attendance_save_bulk', { records });
    const okMsg = 'Data ketidakhadiran & catatan wali kelas untuk Rapor STS berhasil disimpan.';
    if (m) {
      m.textContent = okMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
    }
    if (lbl) lbl.textContent = 'Simpan Ketidakhadiran';
    SKSD.toast(okMsg, 'success');
  } catch (err) {
    const errMsg = err.message || 'Gagal menyimpan ketidakhadiran STS.';
    if (m) {
      m.textContent = errMsg;
      m.className = 'mx-6 mt-4 text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
    }
    if (lbl) lbl.textContent = 'Simpan Ketidakhadiran*';
    SKSD.toast(errMsg, 'error');
  } finally {
    if (btn) btn.disabled = false;
  }
}

/* === CETAK & PENGATURAN KOP + SETING HALAMAN CETAK === */
const DEFAULT_PRINT_PAGE = Object.assign({
  marginTop: 9,
  marginBottom: 9,
  marginLeft: 14,
  marginRight: 14,
  kopToTitleGap: 3.5,
  identityFontSize: 9,
  tableFontSize: 9,
  identityLeftWidth: 52,
  identityRowGap: 1.2,
  identityToTableGap: 4,
  tableToAbsenceGap: 4,
  signatureTopGap: 4.5,
  signatureSpace: 10,
  principalTopGap: 4.8,
}, DEFAULT_STS_SETTINGS.printPage || {});

function clampPrintNum(raw, fallback, min, max) {
  if (raw === null || raw === undefined || String(raw).trim() === '') return fallback;
  const num = Number(raw);
  if (!Number.isFinite(num)) return fallback;
  return Math.round(Math.max(min, Math.min(max, num)) * 10) / 10;
}

function normalizePrintPageClient(raw) {
  const src = raw && typeof raw === 'object' ? raw : {};
  return {
    marginTop: clampPrintNum(src.marginTop, DEFAULT_PRINT_PAGE.marginTop, 2, 40),
    marginBottom: clampPrintNum(src.marginBottom, DEFAULT_PRINT_PAGE.marginBottom, 2, 40),
    marginLeft: clampPrintNum(src.marginLeft, DEFAULT_PRINT_PAGE.marginLeft, 2, 40),
    marginRight: clampPrintNum(src.marginRight, DEFAULT_PRINT_PAGE.marginRight, 2, 40),
    kopToTitleGap: clampPrintNum(src.kopToTitleGap, DEFAULT_PRINT_PAGE.kopToTitleGap, 0, 30),
    identityFontSize: clampPrintNum(src.identityFontSize, DEFAULT_PRINT_PAGE.identityFontSize, 6, 16),
    tableFontSize: clampPrintNum(src.tableFontSize, DEFAULT_PRINT_PAGE.tableFontSize, 6, 16),
    identityLeftWidth: clampPrintNum(src.identityLeftWidth, DEFAULT_PRINT_PAGE.identityLeftWidth, 35, 70),
    identityRowGap: clampPrintNum(src.identityRowGap, DEFAULT_PRINT_PAGE.identityRowGap, 0, 10),
    identityToTableGap: clampPrintNum(src.identityToTableGap, DEFAULT_PRINT_PAGE.identityToTableGap, 0, 25),
    tableToAbsenceGap: clampPrintNum(src.tableToAbsenceGap, DEFAULT_PRINT_PAGE.tableToAbsenceGap, 0, 25),
    signatureTopGap: clampPrintNum(src.signatureTopGap, DEFAULT_PRINT_PAGE.signatureTopGap, 0, 30),
    signatureSpace: clampPrintNum(src.signatureSpace, DEFAULT_PRINT_PAGE.signatureSpace, 3, 35),
    principalTopGap: clampPrintNum(src.principalTopGap, DEFAULT_PRINT_PAGE.principalTopGap, 0, 30),
  };
}

function collectPrintPagePayload() {
  const keys = Object.keys(DEFAULT_PRINT_PAGE);
  const raw = Object.assign({}, INITIAL_STS_SETTINGS.printPage || {});
  keys.forEach((k) => {
    const el = document.getElementById(`pp-${k}`);
    if (el) raw[k] = el.value;
  });
  return normalizePrintPageClient(raw);
}

function applyPrintPageLiveStyles() {
  const pp = collectPrintPagePayload();
  const pageDims = STS_META.paperSize === 'F4' ? '215mm 330mm' : '210mm 297mm';
  const styleEl = document.getElementById('sts-page-style');
  if (styleEl) {
    styleEl.textContent = `@media print {\n  @page {\n    size: ${pageDims};\n    margin: ${pp.marginTop}mm ${pp.marginRight}mm ${pp.marginBottom}mm ${pp.marginLeft}mm;\n  }\n  .sts-sheet {\n    -webkit-print-color-adjust: exact;\n    print-color-adjust: exact;\n  }\n  .sts-break-after {\n    break-after: page;\n    page-break-after: always;\n  }\n}`;
  }

  const rightRatio = Math.max(30, 100 - pp.identityLeftWidth);
  document.querySelectorAll('.sts-sheet').forEach((sheet) => {
    sheet.style.paddingTop = `${pp.marginTop}mm`;
    sheet.style.paddingBottom = `${pp.marginBottom}mm`;
    sheet.style.paddingLeft = `${pp.marginLeft}mm`;
    sheet.style.paddingRight = `${pp.marginRight}mm`;

    sheet.querySelectorAll('.sheet-header').forEach((el) => {
      el.style.marginBottom = `${pp.kopToTitleGap}mm`;
    });
    sheet.querySelectorAll('.sheet-identity').forEach((el) => {
      el.style.fontSize = `${pp.identityFontSize}pt`;
      el.style.gridTemplateColumns = `${pp.identityLeftWidth}fr ${rightRatio}fr`;
      el.style.columnGap = '2mm';
      el.style.rowGap = `${pp.identityRowGap}mm`;
      el.style.marginBottom = `${pp.identityToTableGap}mm`;
    });
    sheet.querySelectorAll('.sheet-score-section').forEach((el) => {
      el.style.marginBottom = `${pp.tableToAbsenceGap}mm`;
    });
    sheet.querySelectorAll('.sheet-table-heading, .sheet-table, .sheet-note-box, .sheet-footer, .sheet-table-font').forEach((el) => {
      el.style.fontSize = `${pp.tableFontSize}pt`;
    });
    sheet.querySelectorAll('.sheet-bc-section').forEach((el) => {
      el.style.marginBottom = `${pp.signatureTopGap}mm`;
    });
    sheet.querySelectorAll('.sheet-sig-space').forEach((el) => {
      el.style.marginTop = `${pp.signatureSpace}mm`;
    });
    sheet.querySelectorAll('.sheet-principal-wrap').forEach((el) => {
      el.style.marginTop = `${pp.principalTopGap}mm`;
    });
  });
}

function onPrintPageInput() {
  applyPrintPageLiveStyles();
}

function toggleStsPageSetupPanel() {
  const panel = document.getElementById('sts-page-setup-panel');
  const btn = document.getElementById('toggle-sts-page-setup-btn');
  const lbl = document.getElementById('toggle-sts-page-setup-label');
  if (!panel) return;
  const hidden = panel.classList.toggle('hidden');
  if (lbl) lbl.textContent = hidden ? 'Seting Halaman Cetak' : 'Tutup Seting Halaman';
  if (btn) {
    btn.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors whitespace-nowrap cursor-pointer ' +
      (hidden ? 'text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border-indigo-200' : 'bg-indigo-600 text-white border-indigo-600 shadow-xs');
  }
  if (!hidden) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function resetPrintPageDefaults() {
  Object.keys(DEFAULT_PRINT_PAGE).forEach((k) => {
    const el = document.getElementById(`pp-${k}`);
    if (el) el.value = String(DEFAULT_PRINT_PAGE[k]);
  });
  applyPrintPageLiveStyles();
  const m = document.getElementById('sts-page-setup-msg');
  if (m) {
    m.textContent = 'Seting halaman cetak dikembalikan ke default. Klik "Simpan Seting Halaman" untuk menyimpan.';
    m.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-amber-800 bg-amber-50 border-amber-200';
  }
}

async function savePrintPageSettings() {
  const m = document.getElementById('sts-page-setup-msg');
  const btn = document.getElementById('btn-save-sts-page-setup');
  const lbl = document.getElementById('btn-save-sts-page-setup-label');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const kopLines = collectKopLinesPayload();
    const keySubjects = collectKeySubjectsPayload();
    const printPage = collectPrintPagePayload();
    await SKSD.post('sts_settings_save', {
      schoolName: kopLines.line3?.text || DEFAULT_STS_SETTINGS.schoolName,
      schoolAddress: kopLines.line5?.text || DEFAULT_STS_SETTINGS.schoolAddress,
      city: document.getElementById('sts-city')?.value.trim() || INITIAL_STS_SETTINGS.city || DEFAULT_STS_SETTINGS.city,
      reportDate: document.getElementById('sts-date')?.value || INITIAL_STS_SETTINGS.reportDate || DEFAULT_STS_SETTINGS.reportDate,
      principalName: document.getElementById('sts-principal-name')?.value.trim() || INITIAL_STS_SETTINGS.principalName || DEFAULT_STS_SETTINGS.principalName,
      principalNip: document.getElementById('sts-principal-nip')?.value.trim() || INITIAL_STS_SETTINGS.principalNip || DEFAULT_STS_SETTINGS.principalNip,
      logoLeft: document.getElementById('sts-logo-left')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoLeft || ''),
      logoRight: document.getElementById('sts-logo-right')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoRight || ''),
      showKkm: document.getElementById('sts-show-kkm')?.checked ?? true,
      showDescription: document.getElementById('sts-show-desc')?.checked ?? true,
      kopLines,
      keySubjects,
      printPage,
    });
    INITIAL_STS_SETTINGS.printPage = printPage;
    const okText = 'Seting halaman cetak Rapor STS berhasil disimpan.';
    if (m) {
      m.textContent = okText;
      m.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-emerald-800 bg-emerald-50 border-emerald-200';
    }
    SKSD.toast(okText, 'success');
  } catch (err) {
    const errText = err.message || 'Gagal menyimpan seting halaman cetak.';
    if (m) {
      m.textContent = errText;
      m.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-rose-800 bg-rose-50 border-rose-200';
    }
    SKSD.toast(errText, 'error');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Simpan Seting Halaman';
  }
}

function toggleStsSettingsPanel() {
  const panel = document.getElementById('sts-settings-panel');
  const btn = document.getElementById('toggle-sts-settings-btn');
  const lbl = document.getElementById('toggle-sts-settings-label');
  if (!panel) return;
  const hidden = panel.classList.toggle('hidden');
  if (lbl) lbl.textContent = hidden ? 'Pengaturan Kop & Tanggal' : 'Tutup Kop & Tanggal';
  if (btn) {
    btn.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors whitespace-nowrap cursor-pointer ' +
      (hidden ? 'text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border-emerald-200' : 'bg-emerald-600 text-white border-emerald-600 shadow-xs');
  }
  if (!hidden) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function formatIndoDateClient(iso) {
  if (!iso) return '—';
  const months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const parts = iso.split('-');
  if (parts.length !== 3) return iso;
  const y = Number(parts[0]), m = Number(parts[1]), d = Number(parts[2]);
  if (!y || m < 1 || m > 12 || !d) return iso;
  return `${d} ${months[m]} ${y}`;
}

function updateKopRowButtons(row) {
  const fw = row.querySelector('.kop-fw').value;
  const fs = row.querySelector('.kop-fs').value;
  const isB = fw === 'bold';
  const isI = fs === 'italic';
  const isN = !isB && !isI;
  row.querySelector('.kop-btn-bold').className = 'kop-btn-bold inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold rounded-md border cursor-pointer transition-colors ' + (isB ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50');
  row.querySelector('.kop-btn-italic').className = 'kop-btn-italic inline-flex items-center gap-1 px-2 py-1 text-[11px] font-semibold italic rounded-md border cursor-pointer transition-colors ' + (isI ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50');
  row.querySelector('.kop-btn-normal').className = 'kop-btn-normal px-2 py-1 text-[11px] font-medium rounded-md border cursor-pointer transition-colors ' + (isN ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50');
}

function toggleKopStyle(key, mode) {
  const row = document.querySelector(`.kop-editor-row[data-kop-key="${key}"]`);
  if (!row) return;
  const fwInput = row.querySelector('.kop-fw');
  const fsInput = row.querySelector('.kop-fs');
  if (mode === 'normal') { fwInput.value = 'normal'; fsInput.value = 'normal'; }
  else if (mode === 'bold') { fwInput.value = fwInput.value === 'bold' ? 'normal' : 'bold'; }
  else if (mode === 'italic') { fsInput.value = fsInput.value === 'italic' ? 'normal' : 'italic'; }
  updateKopRowButtons(row);
  refreshKopLivePreview();
}

function collectKopLinesPayload() {
  const kop = {};
  const defs = DEFAULT_STS_SETTINGS.kopLines || {};
  document.querySelectorAll('.kop-editor-row').forEach((row) => {
    const key = row.dataset.kopKey;
    const size = Math.max(8, Math.min(36, Math.round(Number(row.querySelector('.kop-size').value) || 12)));
    const defSp = defs[key]?.spacingAfter ?? 0.5;
    const spEl = row.querySelector('.kop-spacing');
    const rawSp = spEl ? Number(spEl.value) : defSp;
    const spacingAfter = spEl && spEl.value.trim() !== '' && Number.isFinite(rawSp)
      ? Math.round(Math.max(0, Math.min(25, rawSp)) * 10) / 10
      : defSp;
    const item = {
      text: row.querySelector('.kop-text').value,
      fontWeight: row.querySelector('.kop-fw').value === 'bold' ? 'bold' : 'normal',
      fontStyle: row.querySelector('.kop-fs').value === 'italic' ? 'italic' : 'normal',
      fontSize: size,
      spacingAfter,
    };
    const sec = row.querySelector('.kop-secondary');
    if (sec) item.secondaryText = sec.value;
    kop[key] = item;
  });
  return kop;
}

function refreshKopLivePreview() {
  const logoLeft = document.getElementById('sts-logo-left')?.value.trim() || '';
  const logoRight = document.getElementById('sts-logo-right')?.value.trim() || '';
  const city = document.getElementById('sts-city')?.value.trim() || 'Tulungagung';
  const dateIso = document.getElementById('sts-date')?.value.trim() || '';
  const pName = document.getElementById('sts-principal-name')?.value.trim() || '';
  const pNip = document.getElementById('sts-principal-nip')?.value.trim() || '';

  ['left', 'right'].forEach((s) => {
    const val = s === 'left' ? logoLeft : logoRight;
    const prev = document.getElementById(`sts-logo-${s}-preview`);
    const emp = document.getElementById(`sts-logo-${s}-empty`);
    const clr = document.getElementById(`sts-logo-${s}-clear`);
    if (prev && emp && clr) {
      if (val) { prev.src = val; prev.classList.remove('hidden'); emp.classList.add('hidden'); clr.classList.remove('hidden'); }
      else { prev.classList.add('hidden'); emp.classList.remove('hidden'); clr.classList.add('hidden'); }
    }
    document.querySelectorAll(`.sheet-logo-${s}`).forEach((img) => {
      if (val) { img.src = val; img.classList.remove('hidden'); }
      else { img.classList.add('hidden'); }
    });
  });

  const kop = collectKopLinesPayload();
  Object.keys(kop).forEach((k) => {
    const cfg = kop[k];
    const pt = Math.max(6, Math.round((Number(cfg.fontSize) || 12) * 0.75 * 100) / 100);
    document.querySelectorAll(`.sheet-kop-${k}`).forEach((el) => {
      el.style.fontSize = `${pt}pt`;
      el.style.fontWeight = cfg.fontWeight;
      el.style.fontStyle = cfg.fontStyle;
      if (['line1', 'line2', 'line3', 'line4', 'line5', 'line7'].includes(k)) {
        el.style.marginBottom = `${cfg.spacingAfter}mm`;
      }
      if (k === 'line4') {
        const lSpan = el.querySelector('.sheet-kop-line4-left');
        const rSpan = el.querySelector('.sheet-kop-line4-right');
        if (lSpan) lSpan.textContent = cfg.text;
        if (rSpan) rSpan.textContent = cfg.secondaryText || '';
        el.classList.toggle('hidden', !cfg.text && !(cfg.secondaryText || ''));
      } else {
        el.textContent = cfg.text;
      }
    });
  });

  if (kop.line6) {
    document.querySelectorAll('.sheet-kop-divider').forEach((el) => {
      el.style.marginTop = `${kop.line6.spacingAfter}mm`;
    });
  }
  if (kop.line8) {
    document.querySelectorAll('.sheet-subkop-wrap').forEach((el) => {
      el.style.marginBottom = `${kop.line8.spacingAfter}mm`;
    });
  }

  document.querySelectorAll('.sheet-principal-name').forEach((el) => { el.textContent = pName; });
  document.querySelectorAll('.sheet-principal-nip').forEach((el) => { el.textContent = `NIP. ${pNip}`; });
  document.querySelectorAll('.sheet-city-date').forEach((el) => { el.textContent = `${city}, ${formatIndoDateClient(dateIso)}`; });

  const showKkm = document.getElementById('sts-show-kkm')?.checked ?? true;
  const showDesc = document.getElementById('sts-show-desc')?.checked ?? true;
  document.querySelectorAll('.sheet-col-kkm').forEach((el) => el.classList.toggle('hidden', !showKkm));
  document.querySelectorAll('.sheet-col-desc').forEach((el) => el.classList.toggle('hidden', !showDesc));
  document.querySelectorAll('.sheet-col-mapel').forEach((el) => el.classList.toggle('w-[46mm]', showDesc));
}

async function uploadStsLogo(ev, side) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;
  try {
    const inputId = side === 'Left' ? 'sts-logo-left' : 'sts-logo-right';
    document.getElementById(inputId).value = await SKSD.readAndResizeImage(file, {
      maxWidth: 360,
      maxHeight: 360,
      preserveAlpha: true,
    });
    refreshKopLivePreview();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal membaca berkas logo.', 'error');
  }
}

function clearStsLogo(side) {
  const inputId = side === 'Left' ? 'sts-logo-left' : 'sts-logo-right';
  document.getElementById(inputId).value = '';
  refreshKopLivePreview();
}

function resetKopDefaults() {
  const defs = DEFAULT_STS_SETTINGS.kopLines;
  Object.keys(defs).forEach((k) => {
    const row = document.querySelector(`.kop-editor-row[data-kop-key="${k}"]`);
    if (!row) return;
    row.querySelector('.kop-text').value = defs[k].text;
    const sec = row.querySelector('.kop-secondary');
    if (sec) sec.value = defs[k].secondaryText || '';
    row.querySelector('.kop-fw').value = defs[k].fontWeight;
    row.querySelector('.kop-fs').value = defs[k].fontStyle;
    row.querySelector('.kop-size').value = defs[k].fontSize;
    const sp = row.querySelector('.kop-spacing');
    if (sp) sp.value = String(defs[k].spacingAfter ?? 0.5);
    updateKopRowButtons(row);
  });
  const ckkm = document.getElementById('sts-show-kkm');
  const cdesc = document.getElementById('sts-show-desc');
  if (ckkm) ckkm.checked = true;
  if (cdesc) cdesc.checked = true;
  refreshKopLivePreview();
  const m = document.getElementById('sts-settings-msg');
  if (m) {
    m.textContent = '';
    m.className = 'hidden text-xs font-medium rounded-lg px-3 py-2 border';
  }
}

document.getElementById('sts-settings-panel')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const m = document.getElementById('sts-settings-msg');
  const btn = document.getElementById('sts-settings-save-btn');
  const lbl = document.getElementById('sts-settings-save-label');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  const kopLines = collectKopLinesPayload();
  const printPage = collectPrintPagePayload();
  try {
    await SKSD.post('sts_settings_save', {
      schoolName: kopLines.line3?.text || DEFAULT_STS_SETTINGS.schoolName,
      schoolAddress: kopLines.line5?.text || DEFAULT_STS_SETTINGS.schoolAddress,
      city: document.getElementById('sts-city').value.trim(),
      reportDate: document.getElementById('sts-date').value,
      principalName: document.getElementById('sts-principal-name').value.trim(),
      principalNip: document.getElementById('sts-principal-nip').value.trim(),
      logoLeft: document.getElementById('sts-logo-left').value.trim(),
      logoRight: document.getElementById('sts-logo-right').value.trim(),
      showKkm: document.getElementById('sts-show-kkm')?.checked ?? true,
      showDescription: document.getElementById('sts-show-desc')?.checked ?? true,
      kopLines,
      keySubjects: collectKeySubjectsPayload(),
      printPage,
    });
    const okMsg = 'Pengaturan kop, logo, tanggal, dan tanda tangan rapor berhasil disimpan.';
    if (m) {
      m.textContent = okMsg;
      m.className = 'text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2';
    }
    SKSD.toast(okMsg, 'success');
  } catch (err) {
    const errMsg = err.message || 'Gagal menyimpan pengaturan kop rapor.';
    if (m) {
      m.textContent = errMsg;
      m.className = 'text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2';
    }
    SKSD.toast(errMsg, 'error');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Simpan Pengaturan Rapor';
  }
});

/* === TABEL KOLOM MATA PELAJARAN KUNCI (RAPOR STS) === */
function toggleKeySubjectsTable() {
  const wrap = document.getElementById('sts-key-subjects-wrap');
  const lbl = document.getElementById('toggle-key-subjects-label');
  const icon = document.getElementById('toggle-key-subjects-icon');
  const btnReset = document.getElementById('btn-reset-key-subjects');
  const btnSave = document.getElementById('btn-save-key-subjects');
  if (!wrap) return;
  const hidden = wrap.classList.toggle('hidden');
  if (lbl) lbl.textContent = hidden ? 'Tampilkan Tabel' : 'Tutup Tabel';
  if (icon) icon.style.transform = hidden ? '' : 'rotate(180deg)';
  if (btnReset) btnReset.classList.toggle('hidden', hidden);
  if (btnSave) btnSave.classList.toggle('hidden', hidden);
}

function getCandidateSubjectsJs(item) {
  const out = [];
  const pushU = (v) => {
    const t = String(v || '').trim();
    if (t && !out.includes(t)) out.push(t);
  };
  if (item.sourceSubject) pushU(item.sourceSubject);
  pushU(item.label);
  const low = String(item.label || '').trim().toLowerCase();
  const aliases = STS_KEY_ALIASES[low] || [low];
  STS_ALL_SUBJECT_OPTIONS.forEach((subj) => {
    const sl = String(subj).trim().toLowerCase();
    if (sl === low || aliases.includes(sl)) pushU(subj);
  });
  aliases.forEach((al) => {
    const m = STS_ALL_SUBJECT_OPTIONS.find((s) => String(s).trim().toLowerCase() === al);
    if (m) pushU(m);
  });
  return out;
}

function findScoreJs(studentId, item) {
  const stuMap = STS_CLASS_SCORES[studentId] || {};
  const cands = getCandidateSubjectsJs(item);
  for (let i = 0; i < cands.length; i++) {
    if (Object.prototype.hasOwnProperty.call(stuMap, cands[i])) {
      return stuMap[cands[i]];
    }
  }
  return null;
}

function collectKeySubjectsPayload() {
  const list = [];
  const rows = Array.from(document.querySelectorAll('.sts-key-row'));
  rows.forEach((row, idx) => {
    const label = (row.querySelector('.ks-label')?.value || '').trim();
    const sourceSubject = (row.querySelector('.ks-source')?.value || '').trim();
    const enabled = Boolean(row.querySelector('.ks-enabled')?.checked);
    list.push({
      order: idx + 1,
      label: label || (DEFAULT_STS_SETTINGS.keySubjects?.[idx]?.label || ''),
      sourceSubject,
      enabled,
    });
  });
  return list;
}

function escHtml(v) {
  return String(v ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function refreshKeySubjectsPreview() {
  const rows = Array.from(document.querySelectorAll('.sts-key-row'));
  if (rows.length === 0) return;

  const items = collectKeySubjectsPayload();
  const totalStu = STS_CLASS_STUDENT_IDS.length;
  let activeCount = 0;

  rows.forEach((row, idx) => {
    const item = items[idx];
    if (!item) return;
    if (item.enabled) {
      activeCount++;
      row.className = 'sts-key-row transition-colors hover:bg-emerald-50/30';
    } else {
      row.className = 'sts-key-row transition-colors bg-slate-50/70 opacity-70';
    }

    let filled = 0;
    STS_CLASS_STUDENT_IDS.forEach((stuId) => {
      const sr = findScoreJs(stuId, item);
      if (sr && (sr.score !== null || sr.tp1 !== null || sr.tp2 !== null || sr.tp3 !== null)) {
        filled++;
      }
    });
    const stBadge = row.querySelector('.ks-status');
    if (stBadge) {
      stBadge.textContent = `${filled} / ${totalStu} siswa`;
      const isComplete = totalStu > 0 && filled === totalStu;
      stBadge.className = 'ks-status inline-flex items-center px-2 py-0.5 text-[11px] font-mono tabular-nums font-semibold rounded-md border ' +
        (isComplete ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : (filled > 0 ? 'bg-sky-50 text-sky-700 border-sky-200' : 'bg-slate-50 text-slate-500 border-slate-200'));
    }
  });

  const badge = document.getElementById('sts-key-active-badge');
  if (badge) badge.textContent = `${activeCount} / ${items.length} Mapel Aktif`;

  const showKkm = document.getElementById('sts-show-kkm')?.checked ?? true;
  const showDesc = document.getElementById('sts-show-desc')?.checked ?? true;
  const activeItems = items.filter((it) => it.enabled);

  document.querySelectorAll('.sts-sheet').forEach((sheet) => {
    const stuId = sheet.dataset.studentId || '';
    const tbody = sheet.querySelector('.sts-key-tbody');
    if (!tbody) return;
    tbody.innerHTML = activeItems.map((it, i) => {
      const sr = findScoreJs(stuId, it);
      const kkmVal = sr && sr.kkm != null ? sr.kkm : 75;
      const tp1 = sr && sr.tp1 != null ? sr.tp1 : '—';
      const tp2 = sr && sr.tp2 != null ? sr.tp2 : '—';
      const tp3 = sr && sr.tp3 != null ? sr.tp3 : '—';
      const score = sr && sr.score != null ? sr.score : '—';
      const note = sr && sr.competencyNote ? sr.competencyNote : '—';
      return '<tr>' +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle">${i + 1}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-left font-normal text-black align-middle break-words">${escHtml(it.label)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle sheet-col-kkm ${showKkm ? '' : 'hidden'}">${escHtml(kkmVal)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle">${escHtml(tp1)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle">${escHtml(tp2)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle">${escHtml(tp3)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-center font-normal text-black align-middle">${escHtml(score)}</td>` +
        `<td class="border border-black py-[1.15mm] px-[1.3mm] text-left font-normal text-black align-middle break-words sheet-col-desc ${showDesc ? '' : 'hidden'}">${escHtml(note)}</td>` +
        '</tr>';
    }).join('');
  });
}

function resetKeySubjectsDefaults() {
  const defs = DEFAULT_STS_SETTINGS.keySubjects || [];
  document.querySelectorAll('.sts-key-row').forEach((row, idx) => {
    const d = defs[idx];
    if (!d) return;
    const lbl = row.querySelector('.ks-label');
    const src = row.querySelector('.ks-source');
    const en = row.querySelector('.ks-enabled');
    if (lbl) lbl.value = d.label;
    if (src) src.value = d.sourceSubject || '';
    if (en) en.checked = d.enabled !== false;
  });
  refreshKeySubjectsPreview();
  const msg = document.getElementById('sts-key-subjects-msg');
  if (msg) {
    msg.textContent = 'Susunan 11 Mata Pelajaran Kunci dikembalikan ke setingan default. Klik "Simpan Mapel Kunci" untuk menyimpan.';
    msg.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-amber-800 bg-amber-50 border-amber-200';
  }
}

async function saveKeySubjects() {
  const msg = document.getElementById('sts-key-subjects-msg');
  const btn = document.getElementById('btn-save-key-subjects');
  const lbl = document.getElementById('btn-save-key-subjects-label');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const kopLines = collectKopLinesPayload();
    const keySubjects = collectKeySubjectsPayload();
    const printPage = collectPrintPagePayload();
    await SKSD.post('sts_settings_save', {
      schoolName: kopLines.line3?.text || DEFAULT_STS_SETTINGS.schoolName,
      schoolAddress: kopLines.line5?.text || DEFAULT_STS_SETTINGS.schoolAddress,
      city: document.getElementById('sts-city')?.value.trim() || DEFAULT_STS_SETTINGS.city,
      reportDate: document.getElementById('sts-date')?.value || DEFAULT_STS_SETTINGS.reportDate,
      principalName: document.getElementById('sts-principal-name')?.value.trim() || DEFAULT_STS_SETTINGS.principalName,
      principalNip: document.getElementById('sts-principal-nip')?.value.trim() || DEFAULT_STS_SETTINGS.principalNip,
      logoLeft: document.getElementById('sts-logo-left')?.value.trim() || '',
      logoRight: document.getElementById('sts-logo-right')?.value.trim() || '',
      showKkm: document.getElementById('sts-show-kkm')?.checked ?? true,
      showDescription: document.getElementById('sts-show-desc')?.checked ?? true,
      kopLines,
      keySubjects,
      printPage,
    });
    const okText = 'Tabel kolom Mata Pelajaran Kunci Rapor STS berhasil disimpan.';
    if (msg) {
      msg.textContent = okText;
      msg.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-emerald-800 bg-emerald-50 border-emerald-200';
    }
    SKSD.toast(okText, 'success');
  } catch (err) {
    const errText = err.message || 'Gagal menyimpan tabel mata pelajaran kunci.';
    if (msg) {
      msg.textContent = errText;
      msg.className = 'text-xs font-medium rounded-lg px-3 py-2 border text-rose-800 bg-rose-50 border-rose-200';
    }
    SKSD.toast(errText, 'error');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Simpan Mapel Kunci';
  }
}

async function resolvePdfImageDataUrl(src) {
  const trimmed = String(src || '').trim();
  if (!trimmed) return undefined;
  if (trimmed.startsWith('data:image/')) return trimmed;
  try {
    const res = await fetch(trimmed);
    if (!res.ok) return undefined;
    const blob = await res.blob();
    return await new Promise((resolve) => {
      const reader = new FileReader();
      reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
      reader.onerror = () => resolve('');
      reader.readAsDataURL(blob);
    });
  } catch {
    return undefined;
  }
}

function drawPdfLogoFitted(doc, dataUrl, boxX, boxY, boxW, boxH) {
  if (!dataUrl) return;
  try {
    const props = doc.getImageProperties(dataUrl);
    const ratio = Math.min(boxW / (props.width || 1), boxH / (props.height || 1));
    const drawW = (props.width || boxW) * ratio;
    const drawH = (props.height || boxH) * ratio;
    const offsetX = boxX + (boxW - drawW) / 2;
    const offsetY = boxY + (boxH - drawH) / 2;
    const fmt = (dataUrl.startsWith('data:image/jpeg') || dataUrl.startsWith('data:image/jpg')) ? 'JPEG' : 'PNG';
    doc.addImage(dataUrl, fmt, offsetX, offsetY, drawW, drawH);
  } catch {
    // ignore invalid image
  }
}

async function downloadStsPdf() {
  if (!Array.isArray(STS_PRINT_STUDENTS) || STS_PRINT_STUDENTS.length === 0) return;
  const jsPDFCtor = window.jspdf && window.jspdf.jsPDF ? window.jspdf.jsPDF : null;
  if (!jsPDFCtor) {
    SKSD.toast('Pustaka PDF sedang dimuat atau belum tersedia. Silakan muat ulang halaman.', 'warning');
    return;
  }

  const kopEditorRows = document.querySelectorAll('.kop-editor-row');
  const kopLines = kopEditorRows.length > 0
    ? collectKopLinesPayload()
    : (INITIAL_STS_SETTINGS.kopLines || DEFAULT_STS_SETTINGS.kopLines);
  const keyRows = document.querySelectorAll('.sts-key-row');
  const allKeyItems = keyRows.length > 0
    ? collectKeySubjectsPayload()
    : (INITIAL_STS_SETTINGS.keySubjects || DEFAULT_STS_SETTINGS.keySubjects || []);
  const activeItems = allKeyItems.filter((it) => it.enabled !== false);

  const logoLeftRaw = document.getElementById('sts-logo-left')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoLeft || '');
  const logoRightRaw = document.getElementById('sts-logo-right')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoRight || '');
  const city = document.getElementById('sts-city')?.value.trim() || INITIAL_STS_SETTINGS.city || 'Tulungagung';
  const reportDateIso = document.getElementById('sts-date')?.value.trim() || INITIAL_STS_SETTINGS.reportDate || '';
  const principalName = document.getElementById('sts-principal-name')?.value.trim() || INITIAL_STS_SETTINGS.principalName || 'Kepala Sekolah';
  const principalNip = document.getElementById('sts-principal-nip')?.value.trim() || INITIAL_STS_SETTINGS.principalNip || '—';
  const showKkm = document.getElementById('sts-show-kkm')
    ? document.getElementById('sts-show-kkm').checked
    : (INITIAL_STS_SETTINGS.showKkm !== false);
  const showDescription = document.getElementById('sts-show-desc')
    ? document.getElementById('sts-show-desc').checked
    : (INITIAL_STS_SETTINGS.showDescription !== false);
  const formattedReportDate = formatIndoDateClient(reportDateIso);

  const [resolvedLogoLeft, resolvedLogoRight] = await Promise.all([
    resolvePdfImageDataUrl(logoLeftRaw),
    resolvePdfImageDataUrl(logoRightRaw),
  ]);

  const printPage = collectPrintPagePayload();
  const paperSize = STS_META.paperSize === 'F4' ? 'F4' : 'A4';
  const pageW = paperSize === 'F4' ? 215 : 210;
  const pageH = paperSize === 'F4' ? 330 : 297;
  const marginTop = printPage.marginTop;
  const marginBottom = printPage.marginBottom;
  const marginLeft = printPage.marginLeft;
  const marginRight = printPage.marginRight;
  const contentW = Math.max(80, pageW - marginLeft - marginRight);
  const centerX = marginLeft + contentW / 2;

  const doc = new jsPDFCtor({
    orientation: 'portrait',
    unit: 'mm',
    format: [pageW, pageH],
  });

  const getFontStyle = (cfg) => {
    if (cfg?.fontWeight === 'bold' && cfg?.fontStyle === 'italic') return 'bolditalic';
    if (cfg?.fontWeight === 'bold') return 'bold';
    if (cfg?.fontStyle === 'italic') return 'italic';
    return 'normal';
  };
  const pxToPt = (px) => Math.max(6, Math.round((Number(px) || 12) * 0.75 * 100) / 100);

  const baseBodyPt = printPage.tableFontSize;
  const baseIdPt = printPage.identityFontSize;
  const baseSigSpaceMm = 4.0 + printPage.signatureSpace;
  const baseKsGapMm = 4.2 + printPage.principalTopGap;

  const fitTiers = [
    {
      bodyPt: baseBodyPt,
      tableFontPt: baseBodyPt,
      cellPadY: 1.15,
      idFontPt: baseIdPt,
      gapAfterKop: 3.2,
      gapAfterId: printPage.identityToTableGap + 2.2,
      gapBeforeBC: printPage.tableToAbsenceGap + 2.2,
      gapBeforeSig: printPage.signatureTopGap + 2.5,
      sigSpaceMm: baseSigSpaceMm,
      ksGapMm: baseKsGapMm,
    },
    {
      bodyPt: Math.max(6, baseBodyPt - 0.5),
      tableFontPt: Math.max(6, baseBodyPt - 0.5),
      cellPadY: 0.9,
      idFontPt: Math.max(6, baseIdPt - 0.5),
      gapAfterKop: 2.6,
      gapAfterId: Math.max(2.5, printPage.identityToTableGap + 1.0),
      gapBeforeBC: Math.max(2.5, printPage.tableToAbsenceGap + 1.0),
      gapBeforeSig: Math.max(3, printPage.signatureTopGap + 1.0),
      sigSpaceMm: Math.max(8, baseSigSpaceMm - 2.0),
      ksGapMm: Math.max(5.5, baseKsGapMm - 1.5),
    },
    {
      bodyPt: Math.max(6, baseBodyPt - 1.0),
      tableFontPt: Math.max(6, baseBodyPt - 1.25),
      cellPadY: 0.7,
      idFontPt: Math.max(6, baseIdPt - 0.75),
      gapAfterKop: 2.2,
      gapAfterId: Math.max(2.2, printPage.identityToTableGap + 0.4),
      gapBeforeBC: Math.max(2.2, printPage.tableToAbsenceGap + 0.4),
      gapBeforeSig: Math.max(2.5, printPage.signatureTopGap),
      sigSpaceMm: Math.max(7, baseSigSpaceMm - 3.5),
      ksGapMm: Math.max(4.8, baseKsGapMm - 2.2),
    },
  ];

  const renderStudentToDoc = (targetDoc, stu, tier) => {
    let y = marginTop;
    const logoBoxSize = 18.5;
    const textColLeft = marginLeft + logoBoxSize + 3.5;
    const textColRight = pageW - marginRight - logoBoxSize - 3.5;
    const textColW = textColRight - textColLeft;

    const kopStartY = y;
    let kopTextY = y + 3.0;
    const drawCenteredKop = (cfg, isLast = false) => {
      const rawText = String(cfg?.text || '').trim();
      if (!rawText) return;
      const pt = pxToPt(cfg?.fontSize);
      targetDoc.setFont('helvetica', getFontStyle(cfg));
      targetDoc.setFontSize(pt);
      targetDoc.setTextColor(0, 0, 0);
      const lines = targetDoc.splitTextToSize(rawText, textColW);
      const lineHeightMm = pt * 0.3528 * 1.2;
      lines.forEach((line, lIdx) => {
        targetDoc.text(line, centerX, kopTextY, { align: 'center' });
        if (lIdx < lines.length - 1) kopTextY += lineHeightMm;
      });
      const gapMm = cfg?.spacingAfter ?? (isLast ? 1.8 : 0.5);
      kopTextY += isLast ? gapMm : lineHeightMm + gapMm;
    };

    drawCenteredKop(kopLines.line1);
    drawCenteredKop(kopLines.line2);
    drawCenteredKop(kopLines.line3);

    if (kopLines.line4 && (kopLines.line4.text || kopLines.line4.secondaryText)) {
      const pt4 = pxToPt(kopLines.line4.fontSize);
      targetDoc.setFont('helvetica', getFontStyle(kopLines.line4));
      targetDoc.setFontSize(pt4);
      targetDoc.setTextColor(0, 0, 0);
      const splitSpan = Math.min(textColW, 108);
      if (kopLines.line4.text) targetDoc.text(kopLines.line4.text, centerX - splitSpan / 2, kopTextY, { align: 'left' });
      if (kopLines.line4.secondaryText) targetDoc.text(kopLines.line4.secondaryText, centerX + splitSpan / 2, kopTextY, { align: 'right' });
      kopTextY += pt4 * 0.3528 * 1.2 + (kopLines.line4.spacingAfter ?? 0.5);
    }

    drawCenteredKop(kopLines.line5);
    drawCenteredKop(kopLines.line6, true);

    const kopBottom = Math.max(kopTextY, kopStartY + logoBoxSize + 1.2);
    const logoY = kopStartY + Math.max(0, (kopBottom - kopStartY - logoBoxSize) / 2);
    drawPdfLogoFitted(targetDoc, resolvedLogoLeft, marginLeft, logoY, logoBoxSize, logoBoxSize);
    drawPdfLogoFitted(targetDoc, resolvedLogoRight, pageW - marginRight - logoBoxSize, logoY, logoBoxSize, logoBoxSize);

    y = kopBottom + 0.4;
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.75);
    targetDoc.line(marginLeft, y, pageW - marginRight, y);
    targetDoc.setLineWidth(0.25);
    targetDoc.line(marginLeft, y + 0.85, pageW - marginRight, y + 0.85);
    y += 1.3 + printPage.kopToTitleGap;

    const drawSubKop = (cfg, isLast = false) => {
      const rawText = String(cfg?.text || '').trim();
      if (!rawText) return;
      const pt = pxToPt(cfg?.fontSize);
      targetDoc.setFont('helvetica', getFontStyle(cfg));
      targetDoc.setFontSize(pt);
      targetDoc.setTextColor(0, 0, 0);
      const lines = targetDoc.splitTextToSize(rawText, contentW);
      const lineHeightMm = pt * 0.3528 * 1.2;
      lines.forEach((line, lIdx) => {
        targetDoc.text(line, centerX, y, { align: 'center' });
        if (lIdx < lines.length - 1) y += lineHeightMm;
      });
      if (isLast) {
        const line8Gap = cfg?.spacingAfter ?? 2.6;
        const tierAdjust = tier.gapAfterKop - 3.2;
        y += Math.max(1.2, line8Gap + 0.6 + tierAdjust);
      } else {
        y += lineHeightMm + (cfg?.spacingAfter ?? 0.6);
      }
    };
    drawSubKop(kopLines.line7);
    drawSubKop(kopLines.line8, true);

    const nisValue = stu.nisn ? `${stu.nis} / ${stu.nisn}` : stu.nis;
    const identityRows = [
      { leftLabel: 'Nama Peserta Didik', leftVal: stu.name || '—', leftBold: true, rightLabel: 'Kelas', rightVal: `${STS_META.className || '—'} (${STS_META.gradeLevel || '—'})`, rightBold: false },
      { leftLabel: 'NIS / NISN', leftVal: nisValue || '—', leftBold: false, rightLabel: 'Semester', rightVal: STS_META.semester || '—', rightBold: false },
      { leftLabel: 'Wali Kelas', leftVal: STS_META.homeroomName || 'Wali Kelas', leftBold: true, rightLabel: 'Tahun Pelajaran', rightVal: STS_META.academicYear || '—', rightBold: false },
    ];

    const idColGapMm = 2;
    const usableIdW = Math.max(60, contentW - 6.4 - idColGapMm);
    const leftIdColW = usableIdW * (printPage.identityLeftWidth / 100);

    const col1LabelX = marginLeft + 3.2;
    const col1ColonX = col1LabelX + 30.3;
    const col1ValX = col1ColonX + 2.5;
    const col1ValMaxW = Math.max(15, leftIdColW - 32.8);

    const col2LabelX = col1LabelX + leftIdColW + idColGapMm;
    const col2ColonX = col2LabelX + 25.5;
    const col2ValX = col2ColonX + 2.5;
    const col2ValMaxW = Math.max(15, pageW - marginRight - 3.2 - col2ValX);

    targetDoc.setFontSize(tier.idFontPt);
    const idLineHeight = Math.max(3.4, tier.idFontPt * 0.43);
    const idRowGapMm = printPage.identityRowGap;
    const preparedIdRows = identityRows.map((row) => {
      targetDoc.setFont('helvetica', row.leftBold ? 'bold' : 'normal');
      const leftLines = targetDoc.splitTextToSize(row.leftVal, col1ValMaxW);
      targetDoc.setFont('helvetica', row.rightBold ? 'bold' : 'normal');
      const rightLines = targetDoc.splitTextToSize(row.rightVal, col2ValMaxW);
      const lineCount = Math.max(1, leftLines.length, rightLines.length);
      return { ...row, leftLines, rightLines, rowHeight: lineCount * idLineHeight + idRowGapMm };
    });

    const idTopPad = Math.max(3.8, tier.idFontPt * 0.5);
    const idBottomPad = 2.0;
    const totalIdContentH = preparedIdRows.reduce((acc, r) => acc + r.rowHeight, 0);
    const boxH = idTopPad + totalIdContentH - idRowGapMm + idBottomPad;

    targetDoc.setFillColor(255, 255, 255);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.roundedRect(marginLeft, y, contentW, boxH, 1.5, 1.5, 'FD');

    let curIdY = y + idTopPad;
    targetDoc.setTextColor(0, 0, 0);
    preparedIdRows.forEach((row) => {
      targetDoc.setFont('helvetica', 'normal');
      targetDoc.text(row.leftLabel, col1LabelX, curIdY);
      targetDoc.text(':', col1ColonX, curIdY);
      targetDoc.text(row.rightLabel, col2LabelX, curIdY);
      targetDoc.text(':', col2ColonX, curIdY);

      targetDoc.setFont('helvetica', row.leftBold ? 'bold' : 'normal');
      row.leftLines.forEach((line, lIdx) => {
        targetDoc.text(line, col1ValX, curIdY + lIdx * idLineHeight);
      });

      targetDoc.setFont('helvetica', row.rightBold ? 'bold' : 'normal');
      row.rightLines.forEach((line, lIdx) => {
        targetDoc.text(line, col2ValX, curIdY + lIdx * idLineHeight);
      });

      curIdY += row.rowHeight;
    });

    y += boxH + tier.gapAfterId;
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)', marginLeft, y);
    y += 2.2;

    const headRow = ['No', 'Mata Pelajaran'];
    if (showKkm) headRow.push('KKM');
    headRow.push('TP1', 'TP2', 'TP3', 'STS');
    if (showDescription) headRow.push('Deskripsi Capaian Kompetensi');

    const noColW = 8;
    const kkmColW = showKkm ? 11.5 : 0;
    const scoreColsW = 10 + 10 + 10 + 10.5;
    const mapelWidth = showDescription ? 46 : contentW - (noColW + kkmColW + scoreColsW);
    const descWidth = Math.max(40, contentW - (noColW + mapelWidth + kkmColW + scoreColsW));

    const columnStyles = {
      0: { halign: 'center', cellWidth: noColW, fontStyle: 'normal' },
      1: { halign: 'left', fontStyle: 'normal', cellWidth: mapelWidth },
    };
    let colIdx = 2;
    if (showKkm) {
      columnStyles[colIdx] = { halign: 'center', cellWidth: kkmColW, fontStyle: 'normal' };
      colIdx += 1;
    }
    columnStyles[colIdx] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 1] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 2] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 3] = { halign: 'center', cellWidth: 10.5, fontStyle: 'normal' };
    colIdx += 4;
    if (showDescription) {
      columnStyles[colIdx] = { halign: 'left', cellWidth: descWidth, fontStyle: 'normal' };
    }

    const bodyRows = activeItems.map((it, rIdx) => {
      const sr = findScoreJs(stu.id, it);
      const row = [String(rIdx + 1), it.label];
      if (showKkm) row.push(String(sr && sr.kkm != null ? sr.kkm : 75));
      row.push(
        sr && sr.tp1 != null ? String(sr.tp1) : '—',
        sr && sr.tp2 != null ? String(sr.tp2) : '—',
        sr && sr.tp3 != null ? String(sr.tp3) : '—',
        sr && sr.score != null ? String(sr.score) : '—'
      );
      if (showDescription) {
        row.push(sr && sr.competencyNote && sr.competencyNote.trim() ? sr.competencyNote.trim() : '—');
      }
      return row;
    });

    const startPageCount = targetDoc.getNumberOfPages();
    targetDoc.autoTable({
      startY: y,
      margin: { left: marginLeft, right: marginRight, bottom: marginBottom },
      tableWidth: contentW,
      rowPageBreak: 'avoid',
      theme: 'grid',
      styles: {
        font: 'helvetica',
        fontStyle: 'normal',
        fontSize: tier.tableFontPt,
        cellPadding: { top: tier.cellPadY, right: 1.3, bottom: tier.cellPadY, left: 1.3 },
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
        valign: 'middle',
        overflow: 'linebreak',
      },
      headStyles: {
        fillColor: [243, 244, 246],
        textColor: [0, 0, 0],
        fontStyle: 'bold',
        halign: 'center',
        valign: 'middle',
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
      },
      columnStyles,
      head: [headRow],
      body: bodyRows,
    });

    if (targetDoc.getNumberOfPages() > startPageCount) {
      return false;
    }

    y = (targetDoc.lastAutoTable?.finalY ?? y + 60) + tier.gapBeforeBC;

    const leftBlockW = Math.round(contentW * 0.43 * 10) / 10;
    const rightBlockX = marginLeft + leftBlockW + 4.5;
    const rightBlockW = contentW - leftBlockW - 4.5;
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('B. KETIDAKHADIRAN', marginLeft, y);
    targetDoc.text('C. CATATAN WALI KELAS', rightBlockX, y);
    const secHeadY = y + 2.2;

    targetDoc.autoTable({
      startY: secHeadY,
      margin: { left: marginLeft, right: pageW - marginLeft - leftBlockW, bottom: marginBottom },
      tableWidth: leftBlockW,
      rowPageBreak: 'avoid',
      theme: 'grid',
      styles: {
        font: 'helvetica',
        fontStyle: 'normal',
        fontSize: tier.bodyPt,
        cellPadding: { top: tier.cellPadY, right: 1.6, bottom: tier.cellPadY, left: 1.6 },
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
        valign: 'middle',
      },
      columnStyles: {
        0: { halign: 'left', cellWidth: leftBlockW - 20, fontStyle: 'normal' },
        1: { halign: 'right', cellWidth: 20, fontStyle: 'normal' },
      },
      body: [
        ['Sakit', `${stu.sakitCount} hari`],
        ['Izin', `${stu.izinCount} hari`],
        ['Tanpa Keterangan (Alpha)', `${stu.alphaCount} hari`],
      ],
    });

    if (targetDoc.getNumberOfPages() > startPageCount) {
      return false;
    }

    const absEndY = targetDoc.lastAutoTable?.finalY ?? secHeadY + 19.5;
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    const noteText = stu.homeroomNote || '—';
    const noteLines = targetDoc.splitTextToSize(noteText, rightBlockW - 6);
    const neededNoteH = noteLines.length * 4.0 + 4.8;
    const noteBoxH = Math.max(19.5, absEndY - secHeadY, neededNoteH);

    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.rect(rightBlockX, secHeadY, rightBlockW, noteBoxH);
    targetDoc.text(noteLines, rightBlockX + 3, secHeadY + 4.6, {
      lineHeightFactor: 1.28,
    });

    y = Math.max(absEndY, secHeadY + noteBoxH) + tier.gapBeforeSig;
    const totalSigHeight = tier.sigSpaceMm + 4.2 + tier.ksGapMm + tier.sigSpaceMm + 4.4;
    if (y + totalSigHeight > pageH - marginBottom) {
      return false;
    }

    const leftSigX = marginLeft + contentW * 0.25;
    const rightSigX = marginLeft + contentW * 0.75;
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.text('Mengetahui,', leftSigX, y, { align: 'center' });
    targetDoc.text(`${city}, ${formattedReportDate}`, rightSigX, y, { align: 'center' });

    targetDoc.text('Orang Tua / Wali', leftSigX, y + 4.0, { align: 'center' });
    targetDoc.text('Wali Kelas', rightSigX, y + 4.0, { align: 'center' });

    const sigNameY = y + tier.sigSpaceMm;
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('( ........................................ )', leftSigX, sigNameY, { align: 'center' });
    const wkName = STS_META.homeroomName || 'Wali Kelas';
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(wkName, rightSigX, sigNameY, { align: 'center' });
    const wkW = targetDoc.getTextWidth(wkName);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.line(rightSigX - wkW / 2, sigNameY + 0.9, rightSigX + wkW / 2, sigNameY + 0.9);

    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(`NIP. ${STS_META.homeroomNip || '—'}`, rightSigX, sigNameY + 4.2, { align: 'center' });

    const ksY = sigNameY + tier.ksGapMm;
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('Mengetahui,', centerX, ksY, { align: 'center' });
    targetDoc.text('Kepala Sekolah', centerX, ksY + 4.0, { align: 'center' });

    const ksNameY = ksY + tier.sigSpaceMm;
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(principalName, centerX, ksNameY, { align: 'center' });
    const ksW = targetDoc.getTextWidth(principalName);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.line(centerX - ksW / 2, ksNameY + 0.9, centerX + ksW / 2, ksNameY + 0.9);

    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(`NIP. ${principalNip}`, centerX, ksNameY + 4.2, { align: 'center' });

    return targetDoc.getNumberOfPages() === startPageCount;
  };

  STS_PRINT_STUDENTS.forEach((stu, index) => {
    if (index > 0) doc.addPage([pageW, pageH], 'portrait');

    let chosenTier = fitTiers[fitTiers.length - 1];
    for (const candidate of fitTiers) {
      const probe = new jsPDFCtor({
        orientation: 'portrait',
        unit: 'mm',
        format: [pageW, pageH],
      });
      if (renderStudentToDoc(probe, stu, candidate)) {
        chosenTier = candidate;
        break;
      }
    }

    renderStudentToDoc(doc, stu, chosenTier);
  });

  const slug = STS_PRINT_STUDENTS.length === 1
    ? `Rapor_STS_${STS_PRINT_STUDENTS[0].name}_${paperSize}.pdf`
    : `Rapor_STS_Kelas_${STS_META.className}_${paperSize}.pdf`;
  doc.save(slug.replace(/[^a-zA-Z0-9._-]+/g, '_'));
}

async function downloadStsWord() {
  if (!Array.isArray(STS_PRINT_STUDENTS) || STS_PRINT_STUDENTS.length === 0) return;
  const kopEditorRows = document.querySelectorAll('.kop-editor-row');
  const kopLines = kopEditorRows.length > 0
    ? collectKopLinesPayload()
    : (INITIAL_STS_SETTINGS.kopLines || DEFAULT_STS_SETTINGS.kopLines);
  const keyRows = document.querySelectorAll('.sts-key-row');
  const allKeyItems = keyRows.length > 0
    ? collectKeySubjectsPayload()
    : (INITIAL_STS_SETTINGS.keySubjects || DEFAULT_STS_SETTINGS.keySubjects || []);
  const activeItems = allKeyItems.filter((it) => it.enabled !== false);
  const printPage = collectPrintPagePayload();

  const logoLeftRaw = document.getElementById('sts-logo-left')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoLeft || '');
  const logoRightRaw = document.getElementById('sts-logo-right')?.value.trim() ?? (INITIAL_STS_SETTINGS.logoRight || '');
  const city = document.getElementById('sts-city')?.value.trim() || INITIAL_STS_SETTINGS.city || 'Tulungagung';
  const reportDateIso = document.getElementById('sts-date')?.value.trim() || INITIAL_STS_SETTINGS.reportDate || '';
  const principalName = document.getElementById('sts-principal-name')?.value.trim() || INITIAL_STS_SETTINGS.principalName || 'Kepala Sekolah';
  const principalNip = document.getElementById('sts-principal-nip')?.value.trim() || INITIAL_STS_SETTINGS.principalNip || '—';
  const showKkm = document.getElementById('sts-show-kkm')
    ? document.getElementById('sts-show-kkm').checked
    : (INITIAL_STS_SETTINGS.showKkm !== false);
  const showDescription = document.getElementById('sts-show-desc')
    ? document.getElementById('sts-show-desc').checked
    : (INITIAL_STS_SETTINGS.showDescription !== false);
  const formattedReportDate = formatIndoDateClient(reportDateIso);

  const [resolvedLogoLeft, resolvedLogoRight] = await Promise.all([
    resolvePdfImageDataUrl(logoLeftRaw),
    resolvePdfImageDataUrl(logoRightRaw),
  ]);

  const paperSize = STS_META.paperSize === 'F4' ? 'F4' : 'A4';
  const pageDims = paperSize === 'F4' ? '215mm 330mm' : '210mm 297mm';
  const pxToPt = (px) => `${Math.max(6, Math.round((Number(px) || 12) * 0.75 * 100) / 100)}pt`;
  const renderKopLine = (cfg, bottomMm = 0.5) => {
    const txt = String(cfg?.text || '').trim();
    if (!txt) return '';
    return `<div style="font-size:${pxToPt(cfg?.fontSize)};font-weight:${cfg?.fontWeight || 'normal'};font-style:${cfg?.fontStyle || 'normal'};line-height:1.2;color:#000000;margin-bottom:${bottomMm}mm;">${escHtml(txt)}</div>`;
  };

  const idLeftRatio = printPage.identityLeftWidth;
  const idRightRatio = Math.max(30, 100 - idLeftRatio);
  const idTopPadMm = Math.max(1.2, Math.round((printPage.identityRowGap + 0.6) * 10) / 10);
  const idMidPadMm = Math.max(0.2, Math.round((printPage.identityRowGap / 2) * 10) / 10);

  const pagesHtml = STS_PRINT_STUDENTS.map((stu, idx) => {
    const nisValue = stu.nisn ? `${stu.nis} / ${stu.nisn}` : stu.nis;
    const scoreRowsHtml = activeItems.map((it, rIdx) => {
      const sr = findScoreJs(stu.id, it);
      const kkmVal = sr && sr.kkm != null ? sr.kkm : 75;
      const tp1 = sr && sr.tp1 != null ? sr.tp1 : '—';
      const tp2 = sr && sr.tp2 != null ? sr.tp2 : '—';
      const tp3 = sr && sr.tp3 != null ? sr.tp3 : '—';
      const score = sr && sr.score != null ? sr.score : '—';
      const note = sr && sr.competencyNote && sr.competencyNote.trim() ? sr.competencyNote.trim() : '—';
      return `<tr style="page-break-inside:avoid;">
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${rIdx + 1}</td>
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:left;color:#000000;">${escHtml(it.label)}</td>
        ${showKkm ? `<td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${escHtml(kkmVal)}</td>` : ''}
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${escHtml(tp1)}</td>
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${escHtml(tp2)}</td>
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${escHtml(tp3)}</td>
        <td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;color:#000000;">${escHtml(score)}</td>
        ${showDescription ? `<td style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:left;color:#000000;">${escHtml(note)}</td>` : ''}
      </tr>`;
    }).join('');

    const l4Html = (kopLines.line4 && (kopLines.line4.text || kopLines.line4.secondaryText))
      ? `<table style="width:108mm;margin:0 auto ${kopLines.line4.spacingAfter ?? 0.5}mm auto;border-collapse:collapse;"><tr>
          <td style="text-align:left;font-size:${pxToPt(kopLines.line4.fontSize)};font-weight:${kopLines.line4.fontWeight || 'normal'};font-style:${kopLines.line4.fontStyle || 'normal'};color:#000000;">${escHtml(kopLines.line4.text || '')}</td>
          <td style="text-align:right;font-size:${pxToPt(kopLines.line4.fontSize)};font-weight:${kopLines.line4.fontWeight || 'normal'};font-style:${kopLines.line4.fontStyle || 'normal'};color:#000000;">${escHtml(kopLines.line4.secondaryText || '')}</td>
        </tr></table>`
      : '';

    const pageBreakStyle = idx < STS_PRINT_STUDENTS.length - 1 ? 'page-break-after:always;' : '';
    return `<div style="font-family:Arial,Helvetica,sans-serif;color:#000000;${pageBreakStyle}">
      <table style="width:100%;border-collapse:collapse;">
        <tr>
          <td style="width:18.5mm;text-align:center;vertical-align:middle;">${resolvedLogoLeft ? `<img src="${resolvedLogoLeft}" width="70" height="70" style="max-width:18.5mm;max-height:18.5mm;object-fit:contain;">` : ''}</td>
          <td style="text-align:center;vertical-align:middle;">
            ${renderKopLine(kopLines.line1, kopLines.line1?.spacingAfter ?? 0.5)}
            ${renderKopLine(kopLines.line2, kopLines.line2?.spacingAfter ?? 0.5)}
            ${renderKopLine(kopLines.line3, kopLines.line3?.spacingAfter ?? 0.5)}
            ${l4Html}
            ${renderKopLine(kopLines.line5, kopLines.line5?.spacingAfter ?? 0.5)}
            ${renderKopLine(kopLines.line6, 0)}
          </td>
          <td style="width:18.5mm;text-align:center;vertical-align:middle;">${resolvedLogoRight ? `<img src="${resolvedLogoRight}" width="70" height="70" style="max-width:18.5mm;max-height:18.5mm;object-fit:contain;">` : ''}</td>
        </tr>
      </table>
      <div style="border-top:2.2pt solid #000000;border-bottom:0.75pt solid #000000;height:1.5pt;margin-top:${kopLines.line6?.spacingAfter ?? 1.8}mm;margin-bottom:${printPage.kopToTitleGap}mm;"></div>
      <div style="text-align:center;margin-bottom:${kopLines.line8?.spacingAfter ?? 2.6}mm;">
        ${renderKopLine(kopLines.line7, kopLines.line7?.spacingAfter ?? 0.6)}
        ${renderKopLine(kopLines.line8, 0)}
      </div>
      <table style="width:100%;border:1px solid #000000;border-collapse:collapse;font-size:${printPage.identityFontSize}pt;margin-bottom:${printPage.identityToTableGap}mm;">
        <tr>
          <td style="width:${idLeftRatio}%;padding:${idTopPadMm}mm 2mm ${idMidPadMm}mm 3.2mm;vertical-align:top;">
            <table style="width:100%;border-collapse:collapse;font-size:${printPage.identityFontSize}pt;">
              <tr><td style="width:31mm;vertical-align:top;">Nama Peserta Didik</td><td style="width:2.5mm;vertical-align:top;">:</td><td style="font-weight:bold;vertical-align:top;">${escHtml(stu.name)}</td></tr>
              <tr><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">NIS / NISN</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">:</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">${escHtml(nisValue)}</td></tr>
              <tr><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">Wali Kelas</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">:</td><td style="padding-top:${printPage.identityRowGap}mm;font-weight:bold;vertical-align:top;">${escHtml(STS_META.homeroomName || 'Wali Kelas')}</td></tr>
            </table>
          </td>
          <td style="width:${idRightRatio}%;padding:${idTopPadMm}mm 3.2mm ${idMidPadMm}mm 2mm;vertical-align:top;">
            <table style="width:100%;border-collapse:collapse;font-size:${printPage.identityFontSize}pt;">
              <tr><td style="width:26.5mm;vertical-align:top;">Kelas</td><td style="width:2.5mm;vertical-align:top;">:</td><td style="vertical-align:top;">${escHtml(STS_META.className || '—')} (${escHtml(STS_META.gradeLevel || '—')})</td></tr>
              <tr><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">Semester</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">:</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">${escHtml(STS_META.semester)}</td></tr>
              <tr><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">Tahun Pelajaran</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">:</td><td style="padding-top:${printPage.identityRowGap}mm;vertical-align:top;">${escHtml(STS_META.academicYear)}</td></tr>
            </table>
          </td>
        </tr>
      </table>
      <div style="font-size:${printPage.tableFontSize}pt;font-weight:bold;margin-bottom:2mm;page-break-after:avoid;">A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)</div>
      <table style="width:100%;table-layout:fixed;border-collapse:collapse;font-size:${printPage.tableFontSize}pt;margin-bottom:${printPage.tableToAbsenceGap}mm;">
        <colgroup>
          <col style="width:8mm;">
          <col style="${showDescription ? 'width:46mm;' : ''}">
          ${showKkm ? '<col style="width:11.5mm;">' : ''}
          <col style="width:10mm;">
          <col style="width:10mm;">
          <col style="width:10mm;">
          <col style="width:10.5mm;">
          ${showDescription ? '<col>' : ''}
        </colgroup>
        <thead>
          <tr style="background:#f3f4f6;font-weight:bold;">
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:8mm;text-align:center;">No</th>
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;${showDescription ? 'width:46mm;' : ''}text-align:center;">Mata Pelajaran</th>
            ${showKkm ? '<th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:11.5mm;text-align:center;">KKM</th>' : ''}
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:10mm;text-align:center;">TP1</th>
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:10mm;text-align:center;">TP2</th>
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:10mm;text-align:center;">TP3</th>
            <th style="border:1px solid #000000;padding:1.15mm 1.3mm;width:10.5mm;text-align:center;">STS</th>
            ${showDescription ? '<th style="border:1px solid #000000;padding:1.15mm 1.3mm;text-align:center;">Deskripsi Capaian Kompetensi</th>' : ''}
          </tr>
        </thead>
        <tbody>${scoreRowsHtml}</tbody>
      </table>
      <table style="width:100%;border-collapse:collapse;margin-bottom:${printPage.signatureTopGap}mm;page-break-inside:avoid;">
        <tr>
          <td style="width:43%;vertical-align:top;padding-right:4.5mm;">
            <div style="font-size:${printPage.tableFontSize}pt;font-weight:bold;margin-bottom:2mm;">B. KETIDAKHADIRAN</div>
            <table style="width:100%;table-layout:fixed;border-collapse:collapse;font-size:${printPage.tableFontSize}pt;">
              <tr><td style="border:1px solid #000000;padding:1.2mm 1.6mm;">Sakit</td><td style="border:1px solid #000000;padding:1.2mm 1.6mm;text-align:right;width:20mm;">${stu.sakitCount} hari</td></tr>
              <tr><td style="border:1px solid #000000;padding:1.2mm 1.6mm;">Izin</td><td style="border:1px solid #000000;padding:1.2mm 1.6mm;text-align:right;width:20mm;">${stu.izinCount} hari</td></tr>
              <tr><td style="border:1px solid #000000;padding:1.2mm 1.6mm;">Tanpa Keterangan (Alpha)</td><td style="border:1px solid #000000;padding:1.2mm 1.6mm;text-align:right;width:20mm;">${stu.alphaCount} hari</td></tr>
            </table>
          </td>
          <td style="width:57%;vertical-align:top;">
            <div style="font-size:${printPage.tableFontSize}pt;font-weight:bold;margin-bottom:2mm;">C. CATATAN WALI KELAS</div>
            <div style="border:1px solid #000000;padding:2.6mm;font-size:${printPage.tableFontSize}pt;line-height:1.28;min-height:19.5mm;">${escHtml(stu.homeroomNote || '—')}</div>
          </td>
        </tr>
      </table>
      <div style="page-break-inside:avoid;">
        <table style="width:100%;border-collapse:collapse;font-size:${printPage.tableFontSize}pt;">
          <tr>
            <td style="width:50%;text-align:center;vertical-align:top;">
              <div>Mengetahui,</div>
              <div style="margin-top:0.7mm;">Orang Tua / Wali</div>
              <div style="margin-top:${printPage.signatureSpace}mm;">( ........................................ )</div>
            </td>
            <td style="width:50%;text-align:center;vertical-align:top;">
              <div>${escHtml(city)}, ${escHtml(formattedReportDate)}</div>
              <div style="margin-top:0.7mm;">Wali Kelas</div>
              <div style="margin-top:${printPage.signatureSpace}mm;font-weight:bold;text-decoration:underline;">${escHtml(STS_META.homeroomName || 'Wali Kelas')}</div>
              <div style="font-size:${printPage.tableFontSize}pt;margin-top:0.7mm;">NIP. ${escHtml(STS_META.homeroomNip || '—')}</div>
            </td>
          </tr>
        </table>
        <div style="text-align:center;margin-top:${printPage.principalTopGap}mm;font-size:${printPage.tableFontSize}pt;">
          <div>Mengetahui,</div>
          <div style="margin-top:0.7mm;">Kepala Sekolah</div>
          <div style="margin-top:${printPage.signatureSpace}mm;font-weight:bold;text-decoration:underline;">${escHtml(principalName)}</div>
          <div style="font-size:${printPage.tableFontSize}pt;margin-top:0.7mm;">NIP. ${escHtml(principalNip)}</div>
        </div>
      </div>
    </div>`;
  }).join('');

  const wordHtml = `<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">
    <head><meta charset="utf-8"><style>@page { size: ${pageDims}; margin: ${printPage.marginTop}mm ${printPage.marginRight}mm ${printPage.marginBottom}mm ${printPage.marginLeft}mm; } body { font-family: Arial, Helvetica, sans-serif; color: #000000; font-size: ${printPage.tableFontSize}pt; }</style></head>
    <body>${pagesHtml}</body></html>`;

  const blob = new Blob(['\ufeff', wordHtml], { type: 'application/msword' });
  const slug = STS_PRINT_STUDENTS.length === 1
    ? `Rapor_STS_${STS_PRINT_STUDENTS[0].name}_${paperSize}.doc`
    : `Rapor_STS_Kelas_${STS_META.className}_${paperSize}.doc`;
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = slug.replace(/[^a-zA-Z0-9._-]+/g, '_');
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

if (STS_META.section === 'nilai') refreshStsScoreMetrics();
if (STS_META.section === 'ketidakhadiran') refreshStsAttMetrics(false);
</script>
