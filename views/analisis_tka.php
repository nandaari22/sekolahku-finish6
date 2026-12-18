<?php
declare(strict_types=1);

$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$tkaScores = $state['tkaScores'] ?? [];
$tkaCustomSubjects = SchoolRepository::normalizeTkaCustomSubjects(
    is_array($state['tkaCustomSubjects'] ?? null) ? $state['tkaCustomSubjects'] : null
);
$stsSettings = $state['stsSettings'] ?? SchoolRepository::defaultStsSettings();
$isStudentRole = ($role === 'siswa') || !empty($isStudentPortal);
$isReadOnly = $isStudentRole && ($tkaSection !== 'tka');
$isSubjectMgmtLocked = $isStudentRole;

$baseTkaSubjects = [
    ['key' => 'matematika', 'label' => 'Matematika', 'short' => 'Matematika', 'code' => 'MAT', 'bg' => 'bg-sky-50', 'text' => 'text-sky-900', 'subBg' => 'bg-sky-50/70'],
    ['key' => 'bahasa_indonesia', 'label' => 'Bahasa Indonesia', 'short' => 'B. Indonesia', 'code' => 'BIN', 'bg' => 'bg-emerald-50', 'text' => 'text-emerald-900', 'subBg' => 'bg-emerald-50/70'],
    ['key' => 'bahasa_inggris', 'label' => 'Bahasa Inggris', 'short' => 'B. Inggris', 'code' => 'BIG', 'bg' => 'bg-violet-50', 'text' => 'text-violet-900', 'subBg' => 'bg-violet-50/70'],
    ['key' => 'ipa', 'label' => 'Ilmu Pengetahuan Alam (IPA)', 'short' => 'IPA', 'code' => 'IPA', 'bg' => 'bg-teal-50', 'text' => 'text-teal-900', 'subBg' => 'bg-teal-50/70'],
    ['key' => 'ips', 'label' => 'Ilmu Pengetahuan Sosial (IPS)', 'short' => 'IPS', 'code' => 'IPS', 'bg' => 'bg-amber-50', 'text' => 'text-amber-900', 'subBg' => 'bg-amber-50/70'],
    ['key' => 'ppkn', 'label' => 'Pendidikan Pancasila / PPKn', 'short' => 'PPKn', 'code' => 'PKN', 'bg' => 'bg-rose-50', 'text' => 'text-rose-900', 'subBg' => 'bg-rose-50/70'],
    ['key' => 'agama', 'label' => 'Pendidikan Agama dan Budi Pekerti', 'short' => 'Pend. Agama', 'code' => 'PAI', 'bg' => 'bg-indigo-50', 'text' => 'text-indigo-900', 'subBg' => 'bg-indigo-50/70'],
];
$pakTkaSubject = [
    'key' => 'pak',
    'label' => 'Pendidikan Agama Kristen (PAK)',
    'short' => 'PAK',
    'code' => 'PAK',
    'bg' => 'bg-cyan-50',
    'text' => 'text-cyan-900',
    'subBg' => 'bg-cyan-50/70',
];
$allTkaSubjects = array_merge($baseTkaSubjects, [$pakTkaSubject]);
$activePakClassIds = SchoolRepository::normalizeSemesterPakClassIds(
    is_array($stsSettings['semesterPakClassIds'] ?? null) ? $stsSettings['semesterPakClassIds'] : []
);
$tkaSubjects = $baseTkaSubjects;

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
$defaultGrade = $gradeLevels[0] ?? '';
$gradeParamProvided = isset($_GET['grade']) && $_GET['grade'] !== '';
$classParamProvided = isset($_GET['classId']) && $_GET['classId'] !== '';
$selectedGrade = (string)($_GET['grade'] ?? $defaultGrade);
if ($tkaSection !== 'peringkat' && !$gradeParamProvided && !$classParamProvided && $hasPreferredClass) {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $preferredClassId) {
            $selectedGrade = trim((string)($c['gradeLevel'] ?? '')) ?: $defaultGrade;
            break;
        }
    }
}
if ($isLockClass) {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $preferredClassId) {
            $selectedGrade = trim((string)($c['gradeLevel'] ?? '')) ?: $defaultGrade;
            break;
        }
    }
}
if (!in_array($selectedGrade, $gradeLevels, true)) {
    $selectedGrade = $defaultGrade;
}
$classesByGrade = $selectedGrade === ''
    ? $classes
    : array_values(array_filter($classes, static fn (array $c): bool => ((trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $selectedGrade)));

$classById = [];
foreach ($classes as $c) {
    $cid = (string)($c['id'] ?? '');
    if ($cid !== '') {
        $classById[$cid] = $c;
    }
}

$selectedClassId = (string)($_GET['classId'] ?? ($user['classId'] ?? ($classesByGrade[0]['id'] ?? ($classes[0]['id'] ?? ''))));
if ($isLockClass) {
    $selectedClassId = $preferredClassId;
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $selectedClassId) {
            $selectedGrade = trim((string)($c['gradeLevel'] ?? '')) ?: $defaultGrade;
            $classesByGrade = [$c];
            break;
        }
    }
} elseif (count($classesByGrade) > 0) {
    $foundCls = false;
    foreach ($classesByGrade as $c) {
        if (($c['id'] ?? '') === $selectedClassId) {
            $foundCls = true;
            break;
        }
    }
    if (!$foundCls) {
        $selectedClassId = (string)$classesByGrade[0]['id'];
    }
}

$currentClass = null;
foreach ($classes as $c) {
    if (($c['id'] ?? '') === $selectedClassId) {
        $currentClass = $c;
        break;
    }
}
$isPakActiveForSelectedClass = ($selectedClassId !== '' && in_array($selectedClassId, $activePakClassIds, true));
$tkaSubjects = $isPakActiveForSelectedClass ? $allTkaSubjects : $baseTkaSubjects;
$tkaMapelCount = count($tkaSubjects);

$classStudents = array_values(array_filter($students, static fn (array $s): bool => ($s['classId'] ?? '') === $selectedClassId && ($s['status'] ?? 'Aktif') === 'Aktif'));
if ($isLockStudent) {
    $ownFiltered = array_values(array_filter($classStudents, static fn (array $s): bool => ($s['id'] ?? '') === $preferredStudentId));
    if (count($ownFiltered) > 0) {
        $classStudents = $ownFiltered;
    }
}
usort($classStudents, static fn (array $a, array $b): int => strcmp((string)$a['name'], (string)$b['name']));

$globalStudents = [];
foreach ($students as $s) {
    if (!is_array($s) || ($s['status'] ?? 'Aktif') !== 'Aktif') {
        continue;
    }
    $cid = (string)($s['classId'] ?? '');
    $clsObj = $classById[$cid] ?? null;
    $clsGrade = trim((string)($clsObj['gradeLevel'] ?? '')) ?: 'Lainnya';
    if ($selectedGrade !== '' && $clsGrade !== $selectedGrade) {
        continue;
    }
    $globalStudents[] = [
        'id' => (string)($s['id'] ?? ''),
        'nis' => (string)($s['nis'] ?? ''),
        'nisn' => (string)($s['nisn'] ?? ''),
        'name' => (string)($s['name'] ?? ''),
        'classId' => $cid,
        'className' => (string)($clsObj['name'] ?? '-'),
        'gradeLevel' => $clsGrade,
    ];
}
usort($globalStudents, static fn (array $a, array $b): int => strcmp((string)$a['name'], (string)$b['name']));

$globalStudentFilterOptions = $globalStudents;
if ($isLockStudent) {
    $ownGlobalFiltered = array_values(array_filter($globalStudents, static fn (array $s): bool => ($s['id'] ?? '') === $preferredStudentId));
    if (count($ownGlobalFiltered) > 0) {
        $globalStudentFilterOptions = $ownGlobalFiltered;
    }
}

$initialSelectedStudentId = 'ALL';
$sourceForStudentDefault = ($tkaSection === 'peringkat') ? $globalStudentFilterOptions : $classStudents;
if ($preferredStudentId !== '') {
    foreach ($sourceForStudentDefault as $stuItem) {
        if ((string)($stuItem['id'] ?? '') === $preferredStudentId) {
            $initialSelectedStudentId = $preferredStudentId;
            break;
        }
    }
}
if ($isLockStudent && $initialSelectedStudentId === 'ALL' && count($sourceForStudentDefault) === 1) {
    $initialSelectedStudentId = (string)$sourceForStudentDefault[0]['id'];
}

$tkaScoreMap = [];
$tkaScoreByStudent = [];
foreach ($tkaScores as $rec) {
    if (!is_array($rec)) continue;
    $cid = (string)($rec['classId'] ?? '');
    $sid = (string)($rec['studentId'] ?? '');
    if ($cid !== '' && $sid !== '') {
        $tkaScoreMap["{$cid}__{$sid}"] = $rec;
    }
    if ($sid !== '' && !isset($tkaScoreByStudent[$sid])) {
        $tkaScoreByStudent[$sid] = $rec;
    }
}

$sectionTitle = $tkaSection === 'peringkat'
    ? 'Peringkat Global — Analisis Nilai TKA'
    : ($tkaSection === 'rekap'
        ? 'Analisis Nilai TKA — Rekap Nilai'
        : ($tkaSection === 'tka' ? 'Input Nilai TKA' : 'Input Data Nilai — Analisis Nilai TKA'));
$sectionDesc = $tkaSection === 'peringkat'
    ? 'Pemeringkatan global peserta didik lintas kelas berdasarkan Rekap Nilai Semester 1–5 dan Nilai TKA pada tingkat kelas terpilih.'
    : ($tkaSection === 'rekap'
        ? "Tabel rekapitulasi nilai Semester 1–5 untuk {$tkaMapelCount} mata pelajaran utama" . ($isPakActiveForSelectedClass ? ' (termasuk PAK)' : '') . ' beserta capaian nilai TKA dan rata-rata akhir.'
        : ($tkaSection === 'tka'
            ? 'Kelola daftar mata pelajaran TKA mandiri dan nilai Tes Kemampuan Akademik siswa secara langsung.'
            : "Pengisian nilai rapor Semester 1–5 untuk {$tkaMapelCount} mata pelajaran utama" . ($isPakActiveForSelectedClass ? ' (termasuk PAK)' : '') . ' sebagai dasar analisis TKA.'));
$isInputOrTka = ($tkaSection === 'input' || $tkaSection === 'tka');
$activeStudentsList = ($tkaSection === 'peringkat') ? $globalStudents : $classStudents;
$tkaMenuValue = $tkaSection === 'peringkat'
    ? 'analisis-tka-peringkat'
    : ($tkaSection === 'rekap'
        ? 'analisis-tka-rekap'
        : ($tkaSection === 'tka' ? 'analisis-tka-tka' : 'analisis-tka-input'));
$tkaTotalScoreCount = count(is_array($tkaScores) ? $tkaScores : []);
$tkaClassScoreCount = 0;
if ($selectedClassId !== '' && is_array($tkaScores)) {
    foreach ($tkaScores as $recItem) {
        if (is_array($recItem) && (string)($recItem['classId'] ?? '') === $selectedClassId) {
            $tkaClassScoreCount++;
        }
    }
}
?>
<style>
@media print {
  @page {
    size: A3 landscape;
    margin: 8mm;
  }
  .tka-print-table th,
  .tka-print-table td {
    font-size: 9px !important;
    padding: 3px 4px !important;
  }
}
</style>

<div class="space-y-5">
  <!-- Header & Filter Bar -->
  <div class="print:hidden bg-gradient-to-r from-blue-50/90 via-white to-indigo-50/80 border border-blue-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="flex flex-col gap-3 border-b border-blue-200/60 pb-4">
      <div>
        <h2 class="text-xl font-bold text-slate-900"><?= e($sectionTitle) ?></h2>
        <p class="text-sm text-slate-600 mt-1"><?= e($sectionDesc) ?></p>
      </div>
      <?php if ($isInputOrTka || $tkaSection === 'rekap' || $tkaSection === 'peringkat'): ?>
        <div id="tka-action-bar" class="flex flex-wrap items-center gap-2">
          <?php if ($isInputOrTka && !$isReadOnly): ?>
            <?php if ($tkaSection === 'input' && count($state['academicYears'] ?? []) > 0): ?>
              <button type="button" onclick="openTkaPullModal()"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-xl shadow-xs cursor-pointer">
                <i data-lucide="database-zap" class="w-3.5 h-3.5 text-amber-700"></i>
                Tarik Data Raport-Semester
              </button>
            <?php endif; ?>
            <button type="button" onclick="tkaDownloadTemplate()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl cursor-pointer">
              <i data-lucide="download" class="w-3.5 h-3.5 text-blue-600"></i>
              Template Excel (.xlsx)
            </button>
            <label class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer">
              <i data-lucide="upload" class="w-3.5 h-3.5"></i>
              Impor Excel (.xlsx)
              <input type="file" id="tka-import-file" accept=".xlsx,.xls,.csv" class="hidden" onchange="tkaImportExcel(this)">
            </label>
            <button type="button" id="tka-save-btn" onclick="tkaSaveAll()"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 rounded-xl shadow-xs cursor-pointer">
              <i data-lucide="save" class="w-3.5 h-3.5"></i>
              <span id="tka-save-btn-label">Simpan Nilai</span>
            </button>
            <?php if ($tkaSection === 'input'): ?>
              <button type="button" id="tka-delete-all-btn" onclick="tkaOpenDeleteAllModal()"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl shadow-xs cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                Hapus Data Semua
              </button>
            <?php endif; ?>
            <span id="tka-save-status-badge" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-xs">
              <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
              Tersimpan
            </span>
          <?php elseif ($isInputOrTka && $isReadOnly): ?>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200 shadow-xs">
              <i data-lucide="lock" class="w-3.5 h-3.5 text-amber-600"></i>
              Tombol Fungsi Terkunci (Portal Siswa)
            </span>
            <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-400 bg-slate-100 border border-slate-200 rounded-xl cursor-not-allowed opacity-75">
              <i data-lucide="lock" class="w-3.5 h-3.5"></i>
              Template Excel (.xlsx)
            </button>
            <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-400 bg-slate-100 border border-slate-200 rounded-xl cursor-not-allowed opacity-75">
              <i data-lucide="lock" class="w-3.5 h-3.5"></i>
              Impor Excel (.xlsx)
            </button>
            <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-slate-500 bg-slate-200 border border-slate-300 rounded-xl cursor-not-allowed opacity-80">
              <i data-lucide="lock" class="w-3.5 h-3.5"></i>
              Simpan Nilai
            </button>
          <?php elseif ($tkaSection === 'rekap'): ?>
            <button type="button" onclick="tkaExportExcel()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
              Export Excel (.xlsx)
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 rounded-xl shadow-xs cursor-pointer">
              <i data-lucide="printer" class="w-3.5 h-3.5"></i>
              Cetak / PDF
            </button>
          <?php elseif ($tkaSection === 'peringkat'): ?>
            <button type="button" onclick="tkaExportGlobalExcel()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
              Export Excel (.xlsx)
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700 rounded-xl shadow-xs cursor-pointer">
              <i data-lucide="printer" class="w-3.5 h-3.5"></i>
              Cetak / PDF
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <form id="tka-filter-form" method="get" class="flex flex-wrap items-end gap-3">
      <input type="hidden" name="menu" value="<?= e($tkaMenuValue) ?>">
      <?php if ($isLockClass): ?>
        <input type="hidden" name="grade" value="<?= e($selectedGrade) ?>">
        <?php if ($tkaSection !== 'peringkat'): ?>
          <input type="hidden" name="classId" value="<?= e($selectedClassId) ?>">
        <?php endif; ?>
      <?php endif; ?>
      <div class="flex flex-wrap items-end gap-3">
        <div>
          <div class="flex items-center justify-between gap-2 mb-1">
            <label for="tka-grade-filter" class="block text-[11px] font-semibold text-slate-500"><?= $tkaSection === 'peringkat' ? 'Tingkat Kelas' : 'Tingkat' ?></label>
            <?php if ($isLockClass): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="tka-grade-filter" name="grade" onchange="if (this.form.classId) this.form.classId.value=''; this.form.submit()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-2 text-xs font-medium bg-white border border-slate-300 rounded-xl disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-blue-500 min-w-[155px]">
            <?php foreach ($gradeLevels as $lvl): ?>
              <option value="<?= e($lvl) ?>" <?= $selectedGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <?php if ($tkaSection !== 'peringkat'): ?>
          <div>
            <div class="flex items-center justify-between gap-2 mb-1">
              <label for="tka-class-filter" class="block text-[11px] font-semibold text-slate-500">Kelas</label>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="tka-class-filter" name="classId" onchange="this.form.submit()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-2 text-xs font-medium bg-white border border-slate-300 rounded-xl disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-blue-500 min-w-[155px]">
              <?php foreach ($classesByGrade as $c): ?>
                <option value="<?= e((string)$c['id']) ?>" <?= ($c['id'] ?? '') === $selectedClassId ? 'selected' : '' ?>>
                  <?= e((string)$c['name']) ?> (<?= e((string)($c['gradeLevel'] ?? '')) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <div>
          <div class="flex items-center justify-between gap-2 mb-1">
            <label for="tka-student-filter" class="block text-[11px] font-semibold text-slate-500"><?= $tkaSection === 'peringkat' ? 'Pilih Nama' : 'Pilih Nama Siswa' ?></label>
            <?php if ($isLockStudent): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="tka-student-filter" onchange="tkaApplySearch()" <?= $isLockStudent ? 'disabled' : '' ?>
                  class="px-3 py-2 text-xs font-medium bg-white border border-slate-300 rounded-xl w-56 sm:w-72 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed">
            <?php if ($tkaSection === 'peringkat'): ?>
              <?php if (!$isLockStudent): ?>
                <option value="ALL" <?= $initialSelectedStudentId === 'ALL' ? 'selected' : '' ?>>Semua Peserta Didik (<?= count($globalStudentFilterOptions) ?>)</option>
              <?php endif; ?>
              <?php foreach ($globalStudentFilterOptions as $idx => $stu): ?>
                <option value="<?= e((string)$stu['id']) ?>" <?= $initialSelectedStudentId === (string)$stu['id'] ? 'selected' : '' ?>><?= ($idx + 1) ?>. <?= e((string)$stu['name']) ?> — <?= e((string)($stu['className'] ?? '-')) ?><?= ($stu['nis'] ?? '') !== '' ? ' (' . e((string)$stu['nis']) . ')' : '' ?></option>
              <?php endforeach; ?>
            <?php else: ?>
              <?php if (!$isLockStudent): ?>
                <option value="ALL" <?= $initialSelectedStudentId === 'ALL' ? 'selected' : '' ?>>Semua Siswa (<?= count($classStudents) ?>)</option>
              <?php endif; ?>
              <?php foreach ($classStudents as $idx => $stu): ?>
                <option value="<?= e((string)$stu['id']) ?>" <?= $initialSelectedStudentId === (string)$stu['id'] ? 'selected' : '' ?>><?= ($idx + 1) ?>. <?= e((string)$stu['name']) ?> (<?= e((string)($stu['nis'] ?? '')) ?>)</option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>
      </div>
    </form>
  </div>

  <?php if (count($activeStudentsList) === 0): ?>
    <div class="bg-white border border-slate-200 rounded-2xl p-10 text-center text-slate-500 text-sm">
      <?= $tkaSection === 'peringkat' ? 'Belum ada data peserta didik aktif pada tingkat kelas terpilih.' : 'Belum ada data peserta didik aktif pada kelas ini.' ?>
    </div>
  <?php elseif ($tkaSection === 'input'): ?>

    <!-- Subject / TKA Selector -->
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
      <div class="w-full sm:max-w-md">
        <label for="tka-focus-select" class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1.5">
          Pilih Mata Pelajaran (Semester 1–5)
        </label>
        <select id="tka-focus-select" onchange="tkaRenderInputWorkspace()"
                class="w-full px-3.5 py-2 text-xs font-semibold bg-slate-50/80 text-slate-900 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white">
          <?php foreach ($tkaSubjects as $sub): ?>
            <option value="<?= e($sub['key']) ?>"><?= e($sub['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="text-xs text-slate-500 sm:pb-2">
        Kelas <strong class="text-slate-800"><?= e((string)($currentClass['name'] ?? '-')) ?></strong> · <span class="font-mono font-semibold text-slate-800"><?= count($classStudents) ?></span> siswa aktif
      </div>
    </div>

    <!-- Input Table Container -->
    <div id="tka-input-workspace" class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden"></div>
  <?php elseif ($tkaSection === 'tka'): ?>

    <?php if ($isStudentRole): ?>
      <div class="bg-sky-50 border border-sky-200 rounded-xl px-4 py-3 flex items-center gap-2.5 text-xs text-sky-900">
        <i data-lucide="lock" class="w-4 h-4 text-sky-600 shrink-0"></i>
        <span>
          <strong>Hak Akses Portal Peserta Didik:</strong> Tombol pengelolaan <strong>Daftar Mata Pelajaran TKA (Mandiri)</strong> dikunci, sedangkan kolom <strong>Input Nilai TKA</strong> dan tombol <strong>Simpan Nilai</strong> tetap aktif untuk diisi.
        </span>
      </div>
    <?php endif; ?>

    <!-- TKA Subjects Management Toolbar -->
    <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="text-sm font-bold text-slate-900">Daftar Mata Pelajaran TKA (Mandiri)</h3>
            <?php if ($isSubjectMgmtLocked): ?>
              <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-[10px] font-bold text-amber-800">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <p class="text-xs text-slate-500 mt-0.5">
            Mata pelajaran TKA berdiri sendiri dan tidak terhubung ke menu Data Rapor / Mata Pelajaran Sekolah.
          </p>
        </div>
        <?php if (!$isSubjectMgmtLocked): ?>
          <button type="button" onclick="tkaOpenAddSubject()"
                  class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-sky-600 text-white hover:bg-sky-700 shadow-xs transition whitespace-nowrap cursor-pointer">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            Tambah Mata Pelajaran TKA
          </button>
        <?php else: ?>
          <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                  class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-slate-100 text-slate-400 border border-slate-200 shadow-xs whitespace-nowrap cursor-not-allowed opacity-80">
            <i data-lucide="lock" class="w-3.5 h-3.5"></i>
            Tambah Mata Pelajaran TKA
          </button>
        <?php endif; ?>
      </div>
      <div id="tka-custom-subjects-bar" class="mt-3.5 flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100"></div>
    </div>

    <!-- TKA Scores Workspace -->
    <div id="tka-scores-workspace" class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden"></div>

    <!-- Modal Add / Edit TKA Subject -->
    <div id="tka-subject-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
      <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200">
        <h3 id="tka-subject-modal-title" class="text-base font-bold text-slate-900 mb-1">Tambah Mata Pelajaran TKA Baru</h3>
        <p class="text-xs text-slate-500 mb-4">Masukkan kode singkat dan nama mata pelajaran untuk tes kemampuan akademik.</p>
        <form onsubmit="tkaSaveSubjectForm(event)" class="space-y-4">
          <div>
            <label for="tka-subj-code" class="block text-xs font-semibold uppercase text-slate-600 mb-1">Kode Mata Pelajaran (mis. MAT, BIN, BIG)</label>
            <input type="text" id="tka-subj-code" required maxlength="10" oninput="this.value = this.value.toUpperCase()" placeholder="Contoh: MAT"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-bold uppercase text-slate-900 focus:border-sky-500 focus:outline-none">
          </div>
          <div>
            <label for="tka-subj-name" class="block text-xs font-semibold uppercase text-slate-600 mb-1">Nama Mata Pelajaran TKA</label>
            <input type="text" id="tka-subj-name" required placeholder="Contoh: Matematika Lanjutan"
                   class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none">
          </div>
          <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" onclick="tkaCloseSubjectModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">Batal</button>
            <button type="submit" id="tka-subj-save-btn" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold bg-sky-600 text-white hover:bg-sky-700 transition cursor-pointer">Simpan</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Confirm Delete TKA Subject -->
    <div id="tka-delete-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
      <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200">
        <h3 class="text-base font-bold text-slate-900 mb-1.5">Hapus Mata Pelajaran TKA?</h3>
        <p id="tka-delete-modal-desc" class="text-xs text-slate-600 leading-relaxed mb-5"></p>
        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
          <button type="button" onclick="tkaCloseDeleteModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">Batal</button>
          <button type="button" id="tka-delete-confirm-btn" onclick="tkaConfirmDeleteSubject()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold bg-rose-600 text-white hover:bg-rose-700 transition cursor-pointer">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
            Ya, Hapus
          </button>
        </div>
      </div>
    </div>
  <?php elseif ($tkaSection === 'rekap'): ?>
    <!-- REKAP NILAI -->
    <div id="tka-rekap-kpis" class="print:hidden grid grid-cols-2 lg:grid-cols-4 gap-3"></div>

    <div class="print:hidden bg-white border border-slate-200 rounded-2xl p-4 shadow-xs flex flex-col gap-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <i data-lucide="table-2" class="w-4 h-4 text-blue-600"></i>
          <h3 class="text-sm font-bold text-slate-900">
            Tabel Rekap Nilai — Semester 1–5 (<?= $tkaMapelCount ?> Mapel) &amp; TKA (MAT &amp; BIN)
            <?php if ($isPakActiveForSelectedClass): ?>
              <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-cyan-50 text-cyan-800 border border-cyan-200 align-middle">+ PAK Aktif</span>
            <?php endif; ?>
          </h3>
        </div>
        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
          <span>
            Kelas <strong class="text-slate-800"><?= e((string)($currentClass['name'] ?? '-')) ?></strong> · <span id="tka-rekap-count" class="font-mono font-semibold"><?= count($classStudents) ?></span> siswa aktif
          </span>
          <div class="flex items-center gap-1.5 text-[11px] text-slate-500">
            <span class="hidden sm:inline">Seret tabel atau klik panah:</span>
            <button type="button" onclick="tkaScrollRekap(-360)" title="Geser tabel ke kiri"
                    class="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 transition cursor-pointer">
              <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
              <span class="hidden md:inline">Kiri</span>
            </button>
            <button type="button" onclick="tkaScrollRekap(360)" title="Geser tabel ke kanan"
                    class="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 transition cursor-pointer">
              <span class="hidden md:inline">Kanan</span>
              <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
            </button>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" id="tka-rekap-btn-full" onclick="tkaSetRekapMode('full')"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-indigo-600 text-white border-indigo-600 cursor-pointer">
            <i data-lucide="table-2" class="w-3.5 h-3.5"></i>
            Lengkap Sem 1–5 + TKA
          </button>
          <button type="button" id="tka-rekap-btn-summary" onclick="tkaSetRekapMode('summary')"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-white text-slate-700 border-slate-200 hover:bg-slate-50 cursor-pointer">
            <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
            Ringkasan Mapel + TKA
          </button>
        </div>
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
          <span class="font-semibold text-slate-600">Bobot Nilai Akhir:</span>
          <label class="inline-flex items-center gap-1 text-slate-700">
            <span>Rapor</span>
            <input type="number" id="tka-weight-rapor" min="0" max="100" step="1" value="60" <?= $isReadOnly ? 'disabled' : '' ?>
                   oninput="tkaUpdateWeights()"
                   class="w-14 px-1.5 py-0.5 text-center font-mono font-bold text-blue-900 bg-white border border-blue-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            <span>%</span>
          </label>
          <span class="text-slate-300">+</span>
          <label class="inline-flex items-center gap-1 text-slate-700">
            <span>TKA</span>
            <input type="number" id="tka-weight-tka" min="0" max="100" step="1" value="40" <?= $isReadOnly ? 'disabled' : '' ?>
                   oninput="tkaUpdateWeights()"
                   class="w-14 px-1.5 py-0.5 text-center font-mono font-bold text-indigo-900 bg-white border border-indigo-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <span>%</span>
          </label>
          <span id="tka-weight-total-badge" class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700">= 100%</span>
          <?php if (!$isReadOnly): ?>
            <button type="button" id="tka-weight-reset-btn" onclick="tkaResetWeights()" class="hidden text-[11px] font-semibold text-blue-600 hover:text-blue-800 underline cursor-pointer">
              Reset 60/40
            </button>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
      <div class="hidden print:block p-4 border-b border-slate-300 text-center">
        <div class="text-base font-bold text-slate-900"><?= e((string)($stsSettings['schoolName'] ?? 'SEKOLAH')) ?></div>
        <div class="text-sm font-semibold text-slate-800 mt-0.5">REKAPITULASI ANALISIS NILAI SEMESTER 1–5 &amp; TKA (MAT &amp; BIN)</div>
        <div class="text-xs text-slate-600 mt-0.5">Kelas: <?= e((string)($currentClass['name'] ?? '-')) ?> · Tahun Ajaran <?= e((string)($currentClass['academicYear'] ?? '2026/2027')) ?></div>
      </div>
      <div id="tka-rekap-table-wrap" class="overflow-x-auto gradebook-scroll cursor-grab"></div>
    </div>
  <?php else: ?>
    <!-- PERINGKAT GLOBAL -->
    <div id="tka-global-kpis" class="print:hidden grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5"></div>
    <div id="tka-global-top3" class="print:hidden grid grid-cols-1 md:grid-cols-3 gap-4"></div>

    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
      <div class="print:hidden px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
        <div class="flex items-center gap-2">
          <i data-lucide="trophy" class="w-4 h-4 text-amber-600 shrink-0"></i>
          <div>
            <h3 class="text-sm font-bold text-slate-900">
              Tabel Peringkat Global (<?= $selectedGrade === '' ? 'Lintas Kelas' : 'Tingkat ' . e($selectedGrade) ?>)
            </h3>
            <p class="text-[11px] text-slate-500">
              Data diambil dari Rekap Nilai Semester 1–5 &amp; Nilai TKA lintas seluruh kelas pada tingkat terpilih.
              <span id="tka-global-scroll-hint" class="hidden ml-1 text-amber-700 font-medium"></span>
            </p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
          <span class="font-semibold text-slate-600">Bobot Nilai Akhir:</span>
          <label class="inline-flex items-center gap-1 text-slate-700">
            <span>Rapor</span>
            <input type="number" id="tka-weight-rapor" min="0" max="100" step="1" value="60" <?= $isReadOnly ? 'disabled' : '' ?>
                   oninput="tkaUpdateWeights()"
                   class="w-14 px-1.5 py-0.5 text-center font-mono font-bold text-blue-900 bg-blue-50/50 border border-blue-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            <span>%</span>
          </label>
          <span class="text-slate-300">+</span>
          <label class="inline-flex items-center gap-1 text-slate-700">
            <span>TKA</span>
            <input type="number" id="tka-weight-tka" min="0" max="100" step="1" value="40" <?= $isReadOnly ? 'disabled' : '' ?>
                   oninput="tkaUpdateWeights()"
                   class="w-14 px-1.5 py-0.5 text-center font-mono font-bold text-indigo-900 bg-indigo-50/50 border border-indigo-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <span>%</span>
          </label>
          <span id="tka-weight-total-badge" class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700">= 100%</span>
          <?php if (!$isReadOnly): ?>
            <button type="button" id="tka-weight-reset-btn" onclick="tkaResetWeights()" class="hidden text-[11px] font-semibold text-blue-600 hover:text-blue-800 underline cursor-pointer">
              Reset 60/40
            </button>
          <?php endif; ?>
        </div>
      </div>

      <div class="hidden print:block p-4 border-b border-slate-300 text-center">
        <div class="text-base font-bold text-slate-900"><?= e((string)($stsSettings['schoolName'] ?? 'SEKOLAH')) ?></div>
        <div class="text-sm font-semibold text-slate-800 mt-0.5">PERINGKAT GLOBAL — ANALISIS NILAI SEMESTER 1–5 &amp; TKA</div>
        <div class="text-xs text-slate-600 mt-0.5">Cakupan: <?= $selectedGrade === '' ? 'Lintas Kelas' : 'Tingkat ' . e($selectedGrade) ?> (Lintas Kelas)</div>
      </div>

      <div id="tka-global-table-wrap" class="overflow-x-auto overflow-y-auto overscroll-contain portal-online-scroll max-h-[965px] print:max-h-none print:overflow-visible"></div>
    </div>
  <?php endif; ?>
</div>

<?php if ($tkaSection === 'input' && !$isReadOnly): ?>
<div id="tka-delete-all-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[1px] flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
    <div class="px-5 py-4 border-b border-rose-100 bg-rose-50/70 flex items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
          <i data-lucide="alert-triangle" class="w-5 h-5"></i>
        </div>
        <div>
          <h3 class="text-sm font-bold text-slate-900">Hapus Data Nilai TKA</h3>
          <p class="text-[11px] text-rose-700">Data yang dihapus dipindahkan ke Sampah dan dapat dipulihkan Admin.</p>
        </div>
      </div>
      <button type="button" onclick="tkaCloseDeleteAllModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>

    <div class="p-5 space-y-3 text-xs text-slate-700">
      <p class="leading-relaxed">Pilih cakupan data nilai Semester 1–5 &amp; TKA yang ingin dihapus:</p>
      <label class="flex items-start gap-2.5 p-3 rounded-xl border border-rose-200 bg-rose-50/50 hover:bg-rose-50 cursor-pointer">
        <input type="radio" name="tkaDeleteAllScope" value="all" checked class="mt-0.5 accent-rose-600">
        <div>
          <div class="font-bold text-slate-900">Seluruh Data Semua Kelas</div>
          <div class="text-[11px] text-slate-600 mt-0.5">
            Menghapus seluruh catatan nilai tersimpan (<span id="tka-total-saved-count"><?= (int)$tkaTotalScoreCount ?></span> catatan) di semua kelas.
          </div>
        </div>
      </label>
      <?php if ($selectedClassId !== ''): ?>
        <label class="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
          <input type="radio" name="tkaDeleteAllScope" value="class" class="mt-0.5 accent-rose-600">
          <div>
            <div class="font-bold text-slate-900">Khusus Kelas <?= e((string)($currentClass['name'] ?? 'Terpilih')) ?> Saja</div>
            <div class="text-[11px] text-slate-600 mt-0.5">
              Hanya menghapus data nilai pada kelas yang sedang dipilih (<span id="tka-class-saved-count"><?= (int)$tkaClassScoreCount ?></span> catatan tersimpan).
            </div>
          </div>
        </label>
      <?php endif; ?>
    </div>

    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
      <button type="button" id="tka-delete-all-cancel" onclick="tkaCloseDeleteAllModal()"
              class="px-3.5 py-2 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer">
        Batal
      </button>
      <button type="button" id="tka-delete-all-confirm" onclick="tkaConfirmDeleteAll()"
              class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs cursor-pointer">
        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
        <span id="tka-delete-all-confirm-label">Ya, Hapus Data</span>
      </button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
  const TKA_SECTION = <?= json_encode($tkaSection, JSON_UNESCAPED_UNICODE) ?>;
  const IS_STUDENT_ROLE = <?= $isStudentRole ? 'true' : 'false' ?>;
  const IS_READ_ONLY = <?= $isReadOnly ? 'true' : 'false' ?>;
  const IS_SUBJECT_MGMT_LOCKED = <?= $isSubjectMgmtLocked ? 'true' : 'false' ?>;
  const CLASS_ID = <?= json_encode($selectedClassId, JSON_UNESCAPED_UNICODE) ?>;
  const CLASS_NAME = <?= json_encode((string)($currentClass['name'] ?? 'Kelas'), JSON_UNESCAPED_UNICODE) ?>;
  const SELECTED_GRADE = <?= json_encode($selectedGrade, JSON_UNESCAPED_UNICODE) ?>;
  const SCHOOL_NAME = <?= json_encode((string)($stsSettings['schoolName'] ?? 'Sekolah'), JSON_UNESCAPED_UNICODE) ?>;
  const SUBJECTS = <?= json_encode($tkaSubjects, JSON_UNESCAPED_UNICODE) ?>;
  const BASE_SUBJECTS = <?= json_encode($baseTkaSubjects, JSON_UNESCAPED_UNICODE) ?>;
  const ALL_SUBJECTS = <?= json_encode($allTkaSubjects, JSON_UNESCAPED_UNICODE) ?>;
  const PAK_CLASS_IDS = <?= json_encode($activePakClassIds, JSON_UNESCAPED_UNICODE) ?>;
  const IS_PAK_ACTIVE = <?= $isPakActiveForSelectedClass ? 'true' : 'false' ?>;
  const SEMS = [
    { key: 's1', label: 'S1', full: 'Sem 1' },
    { key: 's2', label: 'S2', full: 'Sem 2' },
    { key: 's3', label: 'S3', full: 'Sem 3' },
    { key: 's4', label: 'S4', full: 'Sem 4' },
    { key: 's5', label: 'S5', full: 'Sem 5' },
  ];
  const STUDENTS = <?= json_encode(array_map(static fn (array $s): array => [
      'id' => (string)$s['id'],
      'nis' => (string)($s['nis'] ?? ''),
      'nisn' => (string)($s['nisn'] ?? ''),
      'name' => (string)$s['name'],
      'classId' => (string)($s['classId'] ?? $selectedClassId),
      'className' => (string)($s['className'] ?? ($currentClass['name'] ?? '-')),
      'gradeLevel' => (string)($s['gradeLevel'] ?? ($currentClass['gradeLevel'] ?? '')),
  ], $activeStudentsList), JSON_UNESCAPED_UNICODE) ?>;
  let EXISTING_MAP = <?= json_encode($tkaScoreMap, JSON_UNESCAPED_UNICODE) ?>;
  let EXISTING_BY_STUDENT_MAP = <?= json_encode($tkaScoreByStudent, JSON_UNESCAPED_UNICODE) ?>;
  let tkaTotalSavedCount = <?= (int)$tkaTotalScoreCount ?>;
  let tkaClassSavedCount = <?= (int)$tkaClassScoreCount ?>;
  let CUSTOM_SUBJECTS = <?= json_encode($tkaCustomSubjects, JSON_UNESCAPED_UNICODE) ?>;
  let editingCustomSubjectId = null;
  let deletingCustomSubjectId = null;

  function emptySubjects() {
    const out = {};
    ALL_SUBJECTS.forEach(s => {
      out[s.key] = { s1: null, s2: null, s3: null, s4: null, s5: null };
    });
    return out;
  }

  function normNum(v) {
    if (v === null || v === undefined || String(v).trim() === '') return null;
    const n = Number(String(v).replace(',', '.'));
    if (!Number.isFinite(n)) return null;
    return Math.round(Math.max(0, Math.min(100, n)) * 100) / 100;
  }

  function avgArr(arr) {
    const valid = arr.filter(v => typeof v === 'number' && Number.isFinite(v));
    if (!valid.length) return null;
    return Math.round((valid.reduce((a, b) => a + b, 0) / valid.length) * 100) / 100;
  }

  function fmt(v) {
    if (v === null || v === undefined || !Number.isFinite(v)) return '—';
    return Number.isInteger(v) ? String(v) : v.toFixed(2);
  }

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function colorCls(v) {
    if (v === null || v === undefined || !Number.isFinite(v)) return 'text-slate-300';
    if (v >= 90) return 'text-emerald-700 font-semibold';
    if (v >= 75) return 'text-slate-800';
    return 'text-rose-600 font-semibold';
  }

  const draft = {};
  STUDENTS.forEach(stu => {
    const stuClassId = stu.classId || CLASS_ID;
    const key = stuClassId + '__' + stu.id;
    const raw = EXISTING_MAP[key] || EXISTING_BY_STUDENT_MAP[stu.id] || {};
    const subs = emptySubjects();
    ALL_SUBJECTS.forEach(sub => {
      const src = (raw.subjects && raw.subjects[sub.key]) || {};
      SEMS.forEach(sem => {
        subs[sub.key][sem.key] = normNum(src[sem.key]);
      });
    });
    const customScores = {};
    if (raw.customScores && typeof raw.customScores === 'object') {
      Object.keys(raw.customScores).forEach(k => {
        customScores[k] = normNum(raw.customScores[k]);
      });
    }
    const tkaMatVal = normNum(raw.tkaMat ?? (raw.customScores && raw.customScores['tka-mat']));
    const tkaBinVal = normNum(raw.tkaBin ?? (raw.customScores && raw.customScores['tka-bin']));
    if (tkaMatVal !== null && customScores['tka-mat'] === undefined) {
      customScores['tka-mat'] = tkaMatVal;
    }
    if (tkaBinVal !== null && customScores['tka-bin'] === undefined) {
      customScores['tka-bin'] = tkaBinVal;
    }
    draft[stu.id] = {
      id: key,
      classId: stuClassId,
      studentId: stu.id,
      subjects: subs,
      tkaMat: tkaMatVal,
      tkaBin: tkaBinVal,
      customScores,
    };
  });

  let rekapMode = 'full';
  let selectedStudentId = <?= json_encode($initialSelectedStudentId, JSON_UNESCAPED_UNICODE) ?> || 'ALL';

  function getFilteredStudents() {
    if (!selectedStudentId || selectedStudentId === 'ALL') return STUDENTS;
    return STUDENTS.filter(s => s.id === selectedStudentId);
  }

  window.tkaApplySearch = function () {
    const sel = document.getElementById('tka-student-filter');
    selectedStudentId = sel ? sel.value : 'ALL';
    if (TKA_SECTION === 'input') {
      window.tkaRenderInputWorkspace();
    } else if (TKA_SECTION === 'tka') {
      window.tkaRenderTkaScoresWorkspace();
    } else if (TKA_SECTION === 'rekap') {
      tkaRenderRekap();
    } else {
      tkaRenderPeringkat();
    }
  };

  window.tkaUpdateSemCell = function (stuId, subKey, semKey, el) {
    if (IS_READ_ONLY) return;
    const val = normNum(el.value);
    draft[stuId].subjects[subKey][semKey] = val;
    window.tkaMarkUnsaved();
    const rowAvg = avgArr(SEMS.map(sm => draft[stuId].subjects[subKey][sm.key]));
    const avgEl = document.getElementById('tka-avg-' + stuId + '-' + subKey);
    if (avgEl) avgEl.textContent = fmt(rowAvg);

    const list = getFilteredStudents();
    const clsSemEl = document.getElementById('tka-cls-sem-' + semKey);
    if (clsSemEl) clsSemEl.textContent = fmt(avgArr(list.map(st => draft[st.id].subjects[subKey][semKey])));
    const clsSubEl = document.getElementById('tka-cls-sub-avg');
    if (clsSubEl) clsSubEl.textContent = fmt(avgArr(list.map(st => avgArr(SEMS.map(s => draft[st.id].subjects[subKey][s.key])))));
  };

  window.tkaUpdateCustomScore = function (stuId, subjectId, el) {
    if (IS_READ_ONLY) return;
    const val = normNum(el.value);
    if (!draft[stuId].customScores) draft[stuId].customScores = {};
    draft[stuId].customScores[subjectId] = val;
    if (subjectId === 'tka-mat') draft[stuId].tkaMat = val;
    if (subjectId === 'tka-bin') draft[stuId].tkaBin = val;
    window.tkaMarkUnsaved();

    const studentScores = CUSTOM_SUBJECTS.map(sub => draft[stuId].customScores[sub.id] ?? null);
    const avgEl = document.getElementById('tka-custom-avg-' + stuId);
    if (avgEl) avgEl.textContent = fmt(avgArr(studentScores));

    const list = getFilteredStudents();
    const colEl = document.getElementById('tka-cls-custom-' + subjectId);
    if (colEl) colEl.textContent = fmt(avgArr(list.map(s => (draft[s.id].customScores || {})[subjectId] ?? null)));
    const totalAvgEl = document.getElementById('tka-cls-custom-total');
    if (totalAvgEl) {
      totalAvgEl.textContent = fmt(avgArr(list.map(s => avgArr(CUSTOM_SUBJECTS.map(sub => (draft[s.id].customScores || {})[sub.id] ?? null)))));
    }
  };

  window.tkaRenderCustomSubjectsBar = function () {
    const bar = document.getElementById('tka-custom-subjects-bar');
    if (!bar) return;
    bar.innerHTML = CUSTOM_SUBJECTS.map((sub, idx) => `
      <div class="inline-flex items-center gap-2 rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-1.5 text-xs text-sky-950 font-medium">
        <span class="font-mono font-bold bg-sky-200/80 px-1.5 py-0.5 rounded text-[10px]">${esc(sub.code || ('MAPEL ' + (idx + 1)))}</span>
        <span>${esc(sub.name)}</span>
        <div class="flex items-center gap-1 ml-1 pl-2 border-l border-sky-200">
          ${IS_SUBJECT_MGMT_LOCKED ? `
            <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                    class="p-1 rounded text-slate-400 cursor-not-allowed opacity-55">
              <i data-lucide="pencil" class="w-3 h-3"></i>
            </button>
            <button type="button" disabled title="Dikunci untuk Portal Peserta Didik"
                    class="p-1 rounded text-slate-400 cursor-not-allowed opacity-55">
              <i data-lucide="trash-2" class="w-3 h-3"></i>
            </button>
          ` : `
            <button type="button" onclick="tkaOpenEditSubject('${esc(sub.id)}')" title="Edit Mata Pelajaran"
                    class="p-1 rounded hover:bg-sky-200/60 text-sky-700 transition cursor-pointer">
              <i data-lucide="pencil" class="w-3 h-3"></i>
            </button>
            <button type="button" onclick="tkaOpenDeleteModal('${esc(sub.id)}')" title="Hapus Mata Pelajaran"
                    class="p-1 rounded hover:bg-rose-200/70 text-rose-700 transition cursor-pointer">
              <i data-lucide="trash-2" class="w-3 h-3"></i>
            </button>
          `}
        </div>
      </div>
    `).join('');
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  };

  window.tkaOpenAddSubject = function () {
    if (IS_SUBJECT_MGMT_LOCKED) return;
    editingCustomSubjectId = null;
    document.getElementById('tka-subject-modal-title').textContent = 'Tambah Mata Pelajaran TKA Baru';
    document.getElementById('tka-subj-code').value = '';
    document.getElementById('tka-subj-name').value = '';
    const m = document.getElementById('tka-subject-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  };

  window.tkaOpenEditSubject = function (subId) {
    if (IS_SUBJECT_MGMT_LOCKED) return;
    const sub = CUSTOM_SUBJECTS.find(s => s.id === subId);
    if (!sub) return;
    editingCustomSubjectId = sub.id;
    document.getElementById('tka-subject-modal-title').textContent = 'Edit Mata Pelajaran TKA';
    document.getElementById('tka-subj-code').value = sub.code;
    document.getElementById('tka-subj-name').value = sub.name;
    const m = document.getElementById('tka-subject-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  };

  window.tkaCloseSubjectModal = function () {
    const m = document.getElementById('tka-subject-modal');
    if (m) {
      m.classList.add('hidden');
      m.classList.remove('flex');
    }
  };

  window.tkaSaveSubjectForm = async function (e) {
    e.preventDefault();
    if (IS_SUBJECT_MGMT_LOCKED) return;
    const code = (document.getElementById('tka-subj-code').value || '').trim().toUpperCase();
    const name = (document.getElementById('tka-subj-name').value || '').trim();
    if (!code || !name) {
      window.SKSD.toast('Kode dan Nama Mata Pelajaran TKA wajib diisi.', 'error');
      return;
    }
    const btn = document.getElementById('tka-subj-save-btn');
    if (btn) btn.disabled = true;
    try {
      let nextList = CUSTOM_SUBJECTS.slice();
      if (editingCustomSubjectId) {
        nextList = nextList.map(s => s.id === editingCustomSubjectId ? { id: s.id, code, name } : s);
      } else {
        nextList.push({ id: 'tka-' + Date.now().toString(36), code, name });
      }
      const res = await window.SKSD.post('tka_subjects_save', { subjects: nextList });
      CUSTOM_SUBJECTS = Array.isArray(res.subjects) ? res.subjects : nextList;
      window.tkaCloseSubjectModal();
      window.tkaRenderCustomSubjectsBar();
      window.tkaRenderTkaScoresWorkspace();
      window.SKSD.toast('Mata Pelajaran TKA "' + name + '" berhasil disimpan.', 'success');
    } catch (err) {
      window.SKSD.toast((err && err.message) || 'Gagal menyimpan mata pelajaran TKA.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  };

  window.tkaOpenDeleteModal = function (subId) {
    if (IS_SUBJECT_MGMT_LOCKED) return;
    if (CUSTOM_SUBJECTS.length <= 1) {
      window.SKSD.toast('Minimal harus ada 1 mata pelajaran TKA.', 'error');
      return;
    }
    const sub = CUSTOM_SUBJECTS.find(s => s.id === subId);
    if (!sub) return;
    deletingCustomSubjectId = sub.id;
    document.getElementById('tka-delete-modal-desc').innerHTML =
      'Mata pelajaran <span class="font-semibold text-slate-900">' + esc(sub.name) + ' (' + esc(sub.code) + ')</span> akan dihapus dari daftar. Nilai siswa untuk mata pelajaran ini juga akan dihapus.';
    const m = document.getElementById('tka-delete-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  };

  window.tkaCloseDeleteModal = function () {
    deletingCustomSubjectId = null;
    const m = document.getElementById('tka-delete-modal');
    if (m) {
      m.classList.add('hidden');
      m.classList.remove('flex');
    }
  };

  window.tkaConfirmDeleteSubject = async function () {
    if (IS_SUBJECT_MGMT_LOCKED || !deletingCustomSubjectId) return;
    const targetSub = CUSTOM_SUBJECTS.find(s => s.id === deletingCustomSubjectId);
    const nextList = CUSTOM_SUBJECTS.filter(s => s.id !== deletingCustomSubjectId);
    if (nextList.length === 0) {
      window.SKSD.toast('Minimal harus ada 1 mata pelajaran TKA.', 'error');
      window.tkaCloseDeleteModal();
      return;
    }
    const btn = document.getElementById('tka-delete-confirm-btn');
    if (btn) btn.disabled = true;
    try {
      const res = await window.SKSD.post('tka_subjects_save', { subjects: nextList });
      CUSTOM_SUBJECTS = Array.isArray(res.subjects) ? res.subjects : nextList;
      Object.values(draft).forEach(rec => {
        if (rec.customScores) delete rec.customScores[deletingCustomSubjectId];
        if (deletingCustomSubjectId === 'tka-mat') rec.tkaMat = null;
        if (deletingCustomSubjectId === 'tka-bin') rec.tkaBin = null;
      });
      window.tkaCloseDeleteModal();
      window.tkaRenderCustomSubjectsBar();
      window.tkaRenderTkaScoresWorkspace();
      window.SKSD.toast('Mata pelajaran TKA "' + (targetSub ? targetSub.name : '') + '" berhasil dihapus.', 'success');
    } catch (err) {
      window.SKSD.toast((err && err.message) || 'Gagal menghapus mata pelajaran TKA.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  };

  window.tkaRenderTkaScoresWorkspace = function () {
    const wrap = document.getElementById('tka-scores-workspace');
    if (!wrap) return;
    const list = getFilteredStudents();
    const subjectHeaders = CUSTOM_SUBJECTS.map((sub, sidx) => `
      <th class="px-3 py-2.5 text-center w-36 ${sidx % 2 === 0 ? 'bg-sky-50 text-sky-900' : 'bg-emerald-50 text-emerald-900'}">
        <div>${esc(sub.name)}</div>
        <div class="text-[10px] opacity-75 font-mono">(${esc(sub.code)})</div>
      </th>
    `).join('');
    const rows = list.map((stu, idx) => {
      const rec = draft[stu.id];
      const cs = rec.customScores || {};
      const studentScores = CUSTOM_SUBJECTS.map(sub => cs[sub.id] ?? null);
      const avgTka = avgArr(studentScores);
      const scoreCells = CUSTOM_SUBJECTS.map(sub => `
        <td class="px-2 py-1.5 text-center bg-slate-50/20">
          <input type="number" step="0.01" min="0" max="100" ${IS_READ_ONLY ? 'disabled' : ''}
                 value="${cs[sub.id] ?? ''}"
                 oninput="tkaUpdateCustomScore('${esc(stu.id)}','${esc(sub.id)}',this)"
                 placeholder="0–100"
                 class="w-24 px-2 py-1 text-xs font-mono font-semibold text-center border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-sky-500 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed">
        </td>
      `).join('');
      return `
        <tr class="hover:bg-slate-50/80 border-b border-slate-100">
          <td class="px-3 py-2 text-xs text-slate-500 font-mono text-center">${idx + 1}</td>
          <td class="px-3 py-2 text-xs text-slate-600 font-mono whitespace-nowrap">${esc(stu.nis)}</td>
          <td class="px-3 py-2 text-xs text-slate-600 font-mono whitespace-nowrap">${esc(stu.nisn || '—')}</td>
          <td class="px-3 py-2 text-xs font-semibold text-slate-900">${esc(stu.name)}</td>
          ${scoreCells}
          <td id="tka-custom-avg-${esc(stu.id)}" class="px-3 py-2 text-xs font-mono font-bold text-center text-indigo-700 bg-indigo-50/40">${fmt(avgTka)}</td>
        </tr>
      `;
    }).join('');
    const footerCols = CUSTOM_SUBJECTS.map(sub => {
      const colAvg = avgArr(list.map(s => (draft[s.id].customScores || {})[sub.id] ?? null));
      return `<td id="tka-cls-custom-${esc(sub.id)}" class="px-3 py-2.5 text-center font-mono bg-sky-50/60 text-sky-900">${fmt(colAvg)}</td>`;
    }).join('');
    const totalAvg = avgArr(list.map(s => avgArr(CUSTOM_SUBJECTS.map(sub => (draft[s.id].customScores || {})[sub.id] ?? null))));
    wrap.innerHTML = `
      <div class="px-4 py-3 bg-gradient-to-r from-sky-50 to-emerald-50 border-b border-slate-200 flex items-center justify-between">
        <span class="text-xs font-bold text-slate-800">Input Nilai TKA — ${esc(CLASS_NAME)} (${list.length} siswa)</span>
        <span class="text-[11px] text-slate-500">Rentang nilai 0 – 100 (kosongkan jika belum ada nilai)</span>
      </div>
      <div class="overflow-x-auto gradebook-scroll">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-100/90 border-b border-slate-200 text-[11px] font-bold text-slate-700 uppercase tracking-wider">
              <th class="px-3 py-2.5 text-center w-10">No</th>
              <th class="px-3 py-2.5 w-24">NIS</th>
              <th class="px-3 py-2.5 w-28">NISN</th>
              <th class="px-3 py-2.5 min-w-[200px]">Nama Peserta Didik</th>
              ${subjectHeaders}
              <th class="px-3 py-2.5 text-center bg-indigo-50 text-indigo-900 w-32">Rata² TKA</th>
            </tr>
          </thead>
          <tbody>${rows || '<tr><td colspan="' + (5 + CUSTOM_SUBJECTS.length) + '" class="p-8 text-center text-xs text-slate-500">Tidak ada siswa yang cocok dengan pencarian.</td></tr>'}</tbody>
          ${list.length ? `
            <tfoot>
              <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold text-xs text-slate-800">
                <td colspan="4" class="px-3 py-2.5 text-right">Rata-rata Kelas</td>
                ${footerCols}
                <td id="tka-cls-custom-total" class="px-3 py-2.5 text-center font-mono bg-indigo-100/70 text-indigo-950">${fmt(totalAvg)}</td>
              </tr>
            </tfoot>
          ` : ''}
        </table>
      </div>
    `;
  };

  window.tkaRenderInputWorkspace = function () {
    const wrap = document.getElementById('tka-input-workspace');
    if (!wrap) return;
    const focus = document.getElementById('tka-focus-select')?.value || 'matematika';
    const list = getFilteredStudents();
    {
      const subMeta = SUBJECTS.find(s => s.key === focus) || SUBJECTS[0];
      const rows = list.map((stu, idx) => {
        const rec = draft[stu.id];
        const semObj = rec.subjects[subMeta.key];
        const avgSub = avgArr(SEMS.map(s => semObj[s.key]));
        const semCells = SEMS.map(s => `
          <td class="px-2 py-1.5 text-center">
            <input type="number" step="0.01" min="0" max="100" ${IS_READ_ONLY ? 'disabled' : ''}
                   value="${semObj[s.key] ?? ''}"
                   oninput="tkaUpdateSemCell('${esc(stu.id)}','${esc(subMeta.key)}','${s.key}',this)"
                   class="w-16 px-2 py-1 text-xs font-mono text-center border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed">
          </td>
        `).join('');
        return `
          <tr class="hover:bg-slate-50/80 border-b border-slate-100">
            <td class="px-3 py-2 text-xs text-slate-500 font-mono text-center">${idx + 1}</td>
            <td class="px-3 py-2 text-xs text-slate-600 font-mono whitespace-nowrap">${esc(stu.nis)}</td>
            <td class="px-3 py-2 text-xs text-slate-600 font-mono whitespace-nowrap">${esc(stu.nisn || '—')}</td>
            <td class="px-3 py-2 text-xs font-semibold text-slate-900">${esc(stu.name)}</td>
            ${semCells}
            <td id="tka-avg-${esc(stu.id)}-${esc(subMeta.key)}" class="px-3 py-2 text-xs font-mono font-bold text-center text-indigo-700 bg-indigo-50/40">${fmt(avgSub)}</td>
          </tr>
        `;
      }).join('');
      const clsSemCells = SEMS.map(s => `<td id="tka-cls-sem-${s.key}" class="px-2 py-2.5 text-center font-mono">${fmt(avgArr(list.map(st => draft[st.id].subjects[subMeta.key][s.key])))}</td>`).join('');
      const clsSubAvg = avgArr(list.map(st => avgArr(SEMS.map(s => draft[st.id].subjects[subMeta.key][s.key]))));
      wrap.innerHTML = `
        <div class="px-4 py-3 ${subMeta.bg} border-b border-slate-200 flex items-center justify-between">
          <span class="text-xs font-bold ${subMeta.text}">Input Nilai Semester 1–5 — ${esc(subMeta.label)} (${esc(CLASS_NAME)})</span>
          <span class="text-[11px] text-slate-600">Skala 0 – 100 · Rata-rata dihitung otomatis</span>
        </div>
        <div class="overflow-x-auto gradebook-scroll">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-100/90 border-b border-slate-200 text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                <th class="px-3 py-2.5 text-center w-10">No</th>
                <th class="px-3 py-2.5 w-24">NIS</th>
                <th class="px-3 py-2.5 w-28">NISN</th>
                <th class="px-3 py-2.5 min-w-[180px]">Nama Peserta Didik</th>
                ${SEMS.map(s => `<th class="px-2 py-2.5 text-center">${s.full}</th>`).join('')}
                <th class="px-3 py-2.5 text-center bg-indigo-50 text-indigo-900">Rata²</th>
              </tr>
            </thead>
            <tbody>${rows || '<tr><td colspan="10" class="p-8 text-center text-xs text-slate-500">Tidak ada siswa yang cocok dengan pencarian.</td></tr>'}</tbody>
            ${list.length ? `
              <tfoot>
                <tr class="border-t-2 border-slate-200 bg-slate-50 font-bold text-xs text-slate-800">
                  <td colspan="4" class="px-3 py-2.5 text-right">Rata-rata Kelas</td>
                  ${clsSemCells}
                  <td id="tka-cls-sub-avg" class="px-3 py-2.5 text-center font-mono bg-indigo-100/70 text-indigo-950">${fmt(clsSubAvg)}</td>
                </tr>
              </tfoot>
            ` : ''}
          </table>
        </div>
      `;
    }
  };

  window.tkaMarkUnsaved = function () {
    const badge = document.getElementById('tka-save-status-badge');
    if (badge) {
      badge.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300 shadow-xs';
      badge.innerHTML = '<span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span> Data Belum Tersimpan';
    }
  };

  window.tkaMarkSaved = function () {
    const badge = document.getElementById('tka-save-status-badge');
    if (badge) {
      badge.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-xs';
      badge.innerHTML = '<span class="w-2 h-2 rounded-full bg-emerald-500"></span> Tersimpan';
    }
  };

  window.tkaSaveAll = async function () {
    if (IS_READ_ONLY) return;
    const btn = document.getElementById('tka-save-btn');
    const lbl = document.getElementById('tka-save-btn-label');
    if (btn) btn.disabled = true;
    if (lbl) lbl.textContent = 'Menyimpan...';
    try {
      const records = Object.values(draft);
      await window.SKSD.post('tka_scores_save_bulk', { records });
      window.tkaMarkSaved();
      window.SKSD.toast('Nilai Semester 1–5 & TKA berhasil disimpan untuk ' + records.length + ' siswa.', 'success');
    } catch (err) {
      window.SKSD.toast((err && err.message) || 'Gagal menyimpan nilai TKA.', 'error');
    } finally {
      if (btn) btn.disabled = false;
      if (lbl) lbl.textContent = 'Simpan Nilai';
    }
  };

  window.tkaDownloadTemplate = function () {
    if (IS_READ_ONLY) return;
    if (typeof window.XLSX === 'undefined') {
      window.SKSD.toast('Pustaka Excel belum termuat. Periksa koneksi internet.', 'error');
      return;
    }
    const headers = ['NIS', 'NISN', 'Nama Siswa'];
    SUBJECTS.forEach(sub => {
      SEMS.forEach(sem => headers.push(sub.code + ' ' + sem.label));
    });
    headers.push('TKA MAT', 'TKA BIN');

    const rows = STUDENTS.map(stu => {
      const rec = draft[stu.id];
      const r = [stu.nis, stu.nisn || '', stu.name];
      SUBJECTS.forEach(sub => {
        SEMS.forEach(sem => {
          const val = rec.subjects[sub.key][sem.key];
          r.push(val === null ? '' : val);
        });
      });
      r.push(rec.tkaMat === null ? '' : rec.tkaMat);
      r.push(rec.tkaBin === null ? '' : rec.tkaBin);
      return r;
    });

    const ws = window.XLSX.utils.aoa_to_sheet([headers, ...rows]);
    const wb = window.XLSX.utils.book_new();
    window.XLSX.utils.book_append_sheet(wb, ws, 'Template Nilai TKA');
    window.XLSX.writeFile(wb, 'Template_Nilai_TKA_' + CLASS_NAME.replace(/\s+/g, '_') + '.xlsx');
  };

  window.tkaOpenDeleteAllModal = function () {
    if (IS_READ_ONLY || TKA_SECTION !== 'input') return;
    const modal = document.getElementById('tka-delete-all-modal');
    if (!modal) return;
    const allRadio = modal.querySelector('input[name="tkaDeleteAllScope"][value="all"]');
    if (allRadio) allRadio.checked = true;
    const totalEl = document.getElementById('tka-total-saved-count');
    if (totalEl) totalEl.textContent = String(tkaTotalSavedCount);
    const clsEl = document.getElementById('tka-class-saved-count');
    if (clsEl) clsEl.textContent = String(tkaClassSavedCount);
    modal.classList.remove('hidden');
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  };

  window.tkaCloseDeleteAllModal = function () {
    const modal = document.getElementById('tka-delete-all-modal');
    if (modal) modal.classList.add('hidden');
  };

  window.tkaConfirmDeleteAll = async function () {
    if (IS_READ_ONLY || TKA_SECTION !== 'input') return;
    const modal = document.getElementById('tka-delete-all-modal');
    const selectedRadio = modal ? modal.querySelector('input[name="tkaDeleteAllScope"]:checked') : null;
    const scope = selectedRadio ? selectedRadio.value : 'all';
    const targetClassId = scope === 'class' ? CLASS_ID : '';

    const btn = document.getElementById('tka-delete-all-confirm');
    const cancelBtn = document.getElementById('tka-delete-all-cancel');
    const lbl = document.getElementById('tka-delete-all-confirm-label');
    if (btn) btn.disabled = true;
    if (cancelBtn) cancelBtn.disabled = true;
    if (lbl) lbl.textContent = 'Menghapus...';

    try {
      const res = await window.SKSD.post('tka_scores_delete_all', { classId: targetClassId });
      const deletedCount = Number(res && res.deletedCount ? res.deletedCount : 0);

      if (scope === 'all') {
        EXISTING_MAP = {};
        EXISTING_BY_STUDENT_MAP = {};
        tkaTotalSavedCount = 0;
        tkaClassSavedCount = 0;
      } else {
        Object.keys(EXISTING_MAP).forEach(k => {
          if (k.indexOf(CLASS_ID + '__') === 0) {
            delete EXISTING_MAP[k];
          }
        });
        STUDENTS.forEach(stu => {
          if ((stu.classId || CLASS_ID) === CLASS_ID) {
            delete EXISTING_BY_STUDENT_MAP[stu.id];
          }
        });
        tkaTotalSavedCount = Math.max(0, tkaTotalSavedCount - deletedCount);
        tkaClassSavedCount = 0;
      }

      STUDENTS.forEach(stu => {
        const stuClassId = stu.classId || CLASS_ID;
        if (scope === 'all' || stuClassId === CLASS_ID) {
          draft[stu.id] = {
            id: stuClassId + '__' + stu.id,
            classId: stuClassId,
            studentId: stu.id,
            subjects: emptySubjects(),
            tkaMat: null,
            tkaBin: null,
            customScores: {},
          };
        }
      });

      window.tkaCloseDeleteAllModal();
      window.tkaRenderInputWorkspace();
      window.tkaMarkSaved();
      window.SKSD.toast(
        deletedCount > 0
          ? 'Berhasil menghapus ' + deletedCount + ' data nilai' + (scope === 'class' ? ' kelas ' + CLASS_NAME : ' di semua kelas') + '.'
          : 'Data nilai berhasil dibersihkan.',
        'success'
      );
    } catch (err) {
      window.SKSD.toast((err && err.message) || 'Gagal menghapus data nilai TKA.', 'error');
    } finally {
      if (btn) btn.disabled = false;
      if (cancelBtn) cancelBtn.disabled = false;
      if (lbl) lbl.textContent = 'Ya, Hapus Data';
    }
  };

  window.tkaImportExcel = async function (input) {
    const file = input.files && input.files[0];
    input.value = '';
    if (IS_READ_ONLY || !file || typeof window.XLSX === 'undefined') return;
    try {
      const buf = await file.arrayBuffer();
      const wb = window.XLSX.read(buf, { type: 'array' });
      const ws = wb.Sheets[wb.SheetNames[0]];
      const rows = window.XLSX.utils.sheet_to_json(ws, { header: 1, defval: '' });
      if (!Array.isArray(rows) || rows.length < 2) {
        window.SKSD.toast('File Excel tidak memiliki baris data yang valid.', 'error');
        return;
      }

      const normalizeHeader = s => String(s ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');
      const row0 = (rows[0] || []).map(v => String(v ?? '').trim());
      const row1 = (rows[1] || []).map(v => String(v ?? '').trim());

      const isSubHeaderToken = normStr =>
        ['s1', 's2', 's3', 's4', 's5', 'tkamat', 'tkabin', 'mat', 'bin', 'rata2'].includes(normStr);
      const isFlatHeaderToken = normStr =>
        /^(mat|bin|big|ipa|ips|pkn|ppkn|pai|pak)s[1-5]$/.test(normStr) ||
        normStr.endsWith('s1') ||
        normStr.endsWith('s2') ||
        normStr.endsWith('s3') ||
        normStr.endsWith('s4') ||
        normStr.endsWith('s5');

      const row1SubMatches = row1.filter(cell => isSubHeaderToken(normalizeHeader(cell))).length;
      const row0FlatMatches = row0.filter(cell => isFlatHeaderToken(normalizeHeader(cell))).length;
      const isTwoRowHeader = rows.length >= 3 && row1SubMatches >= 2 && row0FlatMatches === 0;
      const dataStartRow = isTwoRowHeader ? 2 : 1;

      if (rows.length <= dataStartRow) {
        window.SKSD.toast('File Excel tidak memiliki baris data siswa.', 'error');
        return;
      }

      const resolvedGroups = [];
      let lastGroup = '';
      const totalCols = Math.max(row0.length, row1.length);
      for (let c = 0; c < totalCols; c++) {
        if (isTwoRowHeader) {
          if (row0[c]) lastGroup = row0[c];
          resolvedGroups[c] = lastGroup;
        } else {
          resolvedGroups[c] = row0[c] || '';
        }
      }

      const matchSubjectKey = groupStr => {
        const g = normalizeHeader(groupStr);
        if (!g) return null;
        if (g.includes('matematika') || g === 'mat' || g.startsWith('mats')) return 'matematika';
        if (g.includes('indonesia') || g === 'bin' || g.startsWith('bins')) return 'bahasa_indonesia';
        if (g.includes('inggris') || g === 'big' || g.startsWith('bigs')) return 'bahasa_inggris';
        if (g.includes('alam') || g === 'ipa' || g.startsWith('ipas')) return 'ipa';
        if (g.includes('sosial') || g === 'ips' || g.startsWith('ipss')) return 'ips';
        if (g.includes('pancasila') || g.includes('ppkn') || g === 'pkn' || g.startsWith('pkns') || g.startsWith('ppkns')) return 'ppkn';
        if (g.includes('kristen') || g === 'pak' || g.startsWith('paks')) {
          return IS_PAK_ACTIVE ? 'pak' : null;
        }
        if (g.includes('agama') || g.includes('pekerti') || g === 'pai' || g.startsWith('pais')) return 'agama';
        return null;
      };

      const nisMap = {};
      const nisnMap = {};
      const nameMap = {};
      STUDENTS.forEach(stu => {
        if (stu.nis) nisMap[stu.nis.trim().toLowerCase()] = stu;
        if (stu.nisn) nisnMap[stu.nisn.trim().toLowerCase()] = stu;
        if (stu.name) nameMap[stu.name.trim().toLowerCase()] = stu;
      });

      const nisColIdx = row0.findIndex(h => normalizeHeader(h) === 'nis');
      const nisnColIdx = row0.findIndex(h => normalizeHeader(h) === 'nisn');
      const nameColIdx = row0.findIndex(h => normalizeHeader(h).includes('nama'));
      const resolvedNisIdx = nisColIdx >= 0 ? nisColIdx : (isTwoRowHeader ? 1 : 0);
      const resolvedNisnIdx = nisnColIdx >= 0 ? nisnColIdx : -1;
      const resolvedNameIdx = nameColIdx >= 0 ? nameColIdx : (resolvedNisnIdx >= 0 ? resolvedNisnIdx + 1 : resolvedNisIdx + 1);
      const dataStartCol = Math.max(resolvedNisIdx, resolvedNisnIdx, resolvedNameIdx) + 1;

      const colTargets = [];
      let hasAnySubjectCol = false;
      let hasTkaMatCol = false;
      let hasTkaBinCol = false;

      for (let c = dataStartCol; c < totalCols; c++) {
        const rawHdr = row0[c] || '';
        const normHdr = normalizeHeader(rawHdr);
        const subLabel = isTwoRowHeader ? normalizeHeader(row1[c] || '') : normHdr;
        const grpLabel = resolvedGroups[c] || '';
        const normGrp = normalizeHeader(grpLabel);

        if (
          subLabel === 'tkamat' ||
          normHdr === 'tkamat' ||
          (isTwoRowHeader && grpLabel.toLowerCase().includes('tka') && subLabel === 'mat')
        ) {
          colTargets[c] = { type: 'tkaMat' };
          hasTkaMatCol = true;
          continue;
        }
        if (
          subLabel === 'tkabin' ||
          normHdr === 'tkabin' ||
          (isTwoRowHeader && grpLabel.toLowerCase().includes('tka') && subLabel === 'bin')
        ) {
          colTargets[c] = { type: 'tkaBin' };
          hasTkaBinCol = true;
          continue;
        }

        const matchedCustom = CUSTOM_SUBJECTS.find(cs => {
          const codeN = normalizeHeader(cs.code || '');
          const nameN = normalizeHeader(cs.name || '');
          return (codeN && (normHdr === codeN || subLabel === codeN)) || (nameN && (normHdr === nameN || subLabel === nameN));
        });
        if (matchedCustom && (TKA_SECTION === 'tka' || normGrp.includes('tka'))) {
          colTargets[c] = { type: 'custom', subjectId: matchedCustom.id };
          continue;
        }

        if (isTwoRowHeader) {
          const subjectKey = matchSubjectKey(grpLabel);
          if (subjectKey && ['s1', 's2', 's3', 's4', 's5'].includes(subLabel)) {
            colTargets[c] = { type: 'subjectSem', subjectKey, semKey: subLabel };
            hasAnySubjectCol = true;
            continue;
          }
        } else {
          const semMatch = normHdr.match(/^(.+?)(s[1-5])$/);
          if (semMatch) {
            const subjectKey = matchSubjectKey(semMatch[1]);
            if (subjectKey) {
              colTargets[c] = { type: 'subjectSem', subjectKey, semKey: semMatch[2] };
              hasAnySubjectCol = true;
              continue;
            }
          }
        }
        colTargets[c] = null;
      }

      let matched = 0;
      const importedRecords = [];

      for (let r = dataStartRow; r < rows.length; r++) {
        const row = rows[r];
        if (!row || row.every(cell => String(cell ?? '').trim() === '')) continue;
        const nis = String(row[resolvedNisIdx] ?? '').trim().toLowerCase();
        const nisn = resolvedNisnIdx >= 0 ? String(row[resolvedNisnIdx] ?? '').trim().toLowerCase() : '';
        const name = String(row[resolvedNameIdx] ?? '').trim().toLowerCase();
        const stu = (nis && nisMap[nis]) || (nisn && nisnMap[nisn]) || (name && nameMap[name]);
        if (!stu) continue;

        const rec = draft[stu.id];
        if (!rec) continue;

        if (TKA_SECTION === 'input' && hasAnySubjectCol && !IS_STUDENT_ROLE) {
          rec.subjects = emptySubjects();
        }
        if (hasTkaMatCol) {
          rec.tkaMat = null;
          if (!rec.customScores) rec.customScores = {};
          rec.customScores['tka-mat'] = null;
        }
        if (hasTkaBinCol) {
          rec.tkaBin = null;
          if (!rec.customScores) rec.customScores = {};
          rec.customScores['tka-bin'] = null;
        }

        for (let c = dataStartCol; c < Math.min(row.length, colTargets.length); c++) {
          const target = colTargets[c];
          if (!target) continue;
          const val = normNum(row[c]);
          if (target.type === 'tkaMat') {
            rec.tkaMat = val;
            if (!rec.customScores) rec.customScores = {};
            rec.customScores['tka-mat'] = val;
          } else if (target.type === 'tkaBin') {
            rec.tkaBin = val;
            if (!rec.customScores) rec.customScores = {};
            rec.customScores['tka-bin'] = val;
          } else if (target.type === 'custom') {
            if (!rec.customScores) rec.customScores = {};
            rec.customScores[target.subjectId] = val;
            if (target.subjectId === 'tka-mat') rec.tkaMat = val;
            if (target.subjectId === 'tka-bin') rec.tkaBin = val;
          } else if (target.type === 'subjectSem' && !(IS_STUDENT_ROLE && TKA_SECTION === 'tka')) {
            if (!rec.subjects[target.subjectKey]) rec.subjects[target.subjectKey] = { s1: null, s2: null, s3: null, s4: null, s5: null };
            rec.subjects[target.subjectKey][target.semKey] = val;
          }
        }

        importedRecords.push(rec);
        matched++;
      }

      if (matched === 0) {
        window.SKSD.toast('Tidak ada siswa yang cocok dengan NIS/Nama pada file Excel. Gunakan template terbaru.', 'error');
        return;
      }

      if (TKA_SECTION === 'tka') {
        window.tkaRenderTkaScoresWorkspace();
      } else {
        window.tkaRenderInputWorkspace();
      }

      try {
        await window.SKSD.post('tka_scores_save_bulk', { records: importedRecords });
        importedRecords.forEach(r => {
          const key = (r.classId || CLASS_ID) + '__' + r.studentId;
          if (!EXISTING_MAP[key]) {
            tkaTotalSavedCount++;
            if ((r.classId || CLASS_ID) === CLASS_ID) tkaClassSavedCount++;
          }
          EXISTING_MAP[key] = r;
          EXISTING_BY_STUDENT_MAP[r.studentId] = r;
        });
        window.tkaMarkSaved();
        window.SKSD.toast('Berhasil mengimpor & menimpa data nilai ' + matched + ' siswa dari Excel ke database.', 'success');
      } catch (saveErr) {
        window.tkaMarkUnsaved();
        window.SKSD.toast(
          'Data ' + matched + ' siswa berhasil dimuat ke tabel, tetapi gagal langsung tersimpan (' +
            ((saveErr && saveErr.message) || 'kesalahan jaringan') +
            '). Klik "Simpan Nilai" untuk mencoba lagi.',
          'error'
        );
      }
    } catch (err) {
      window.SKSD.toast('Gagal membaca berkas Excel: ' + ((err && err.message) || 'Format tidak valid'), 'error');
    }
  };

  // --- WEIGHTED PERCENTAGE STATE (DEFAULT 60% RAPOR / 40% TKA) ---
  let raporWeight = 60;
  let tkaWeight = 40;
  try {
    const savedWeights = window.localStorage.getItem('sksd_tka_weights');
    if (savedWeights) {
      const p = JSON.parse(savedWeights);
      if (typeof p?.rapor === 'number' && Number.isFinite(p.rapor)) {
        raporWeight = Math.max(0, Math.min(100, p.rapor));
      }
      if (typeof p?.tka === 'number' && Number.isFinite(p.tka)) {
        tkaWeight = Math.max(0, Math.min(100, p.tka));
      }
    }
  } catch (e) {}

  function syncWeightInputsUI() {
    const inpR = document.getElementById('tka-weight-rapor');
    const inpT = document.getElementById('tka-weight-tka');
    const badge = document.getElementById('tka-weight-total-badge');
    const resetBtn = document.getElementById('tka-weight-reset-btn');
    if (inpR && document.activeElement !== inpR) inpR.value = String(raporWeight);
    if (inpT && document.activeElement !== inpT) inpT.value = String(tkaWeight);
    const total = Math.round((raporWeight + tkaWeight) * 100) / 100;
    if (badge) {
      badge.textContent = '= ' + total + '%';
      badge.className = 'font-mono text-[11px] font-bold px-2 py-0.5 rounded-md ' +
        (total === 100 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700');
    }
    if (resetBtn) {
      resetBtn.classList.toggle('hidden', raporWeight === 60 && tkaWeight === 40);
    }
  }

  window.tkaUpdateWeights = function () {
    if (IS_READ_ONLY) return;
    const inpR = document.getElementById('tka-weight-rapor');
    const inpT = document.getElementById('tka-weight-tka');
    const rVal = inpR ? normNum(inpR.value) : 60;
    const tVal = inpT ? normNum(inpT.value) : 40;
    raporWeight = rVal === null ? 0 : rVal;
    tkaWeight = tVal === null ? 0 : tVal;
    try {
      window.localStorage.setItem('sksd_tka_weights', JSON.stringify({ rapor: raporWeight, tka: tkaWeight }));
    } catch (e) {}
    syncWeightInputsUI();
    if (TKA_SECTION === 'peringkat') {
      tkaRenderPeringkat();
    } else {
      tkaRenderRekap();
    }
  };

  window.tkaResetWeights = function () {
    if (IS_READ_ONLY) return;
    raporWeight = 60;
    tkaWeight = 40;
    try {
      window.localStorage.setItem('sksd_tka_weights', JSON.stringify({ rapor: 60, tka: 40 }));
    } catch (e) {}
    syncWeightInputsUI();
    if (TKA_SECTION === 'peringkat') {
      tkaRenderPeringkat();
    } else {
      tkaRenderRekap();
    }
  };

  // --- REKAP CALCULATIONS ---
  function computeRekapData() {
    const computed = STUDENTS.map(stu => {
      const rec = draft[stu.id];
      const subAvgs = {};
      const validSubAvgs = [];
      SUBJECTS.forEach(sub => {
        const a = avgArr(SEMS.map(s => rec.subjects[sub.key][s.key]));
        subAvgs[sub.key] = a;
        if (a !== null) validSubAvgs.push(a);
      });
      const raporAvg = avgArr(validSubAvgs);
      const tkaAvg = avgArr([rec.tkaMat, rec.tkaBin]);
      const raporWeighted = raporAvg !== null ? Math.round((raporAvg * (raporWeight / 100)) * 100) / 100 : null;
      const tkaWeighted = tkaAvg !== null ? Math.round((tkaAvg * (tkaWeight / 100)) * 100) / 100 : null;
      const finalAvg = (raporWeighted !== null || tkaWeighted !== null)
        ? Math.round((((raporWeighted ?? 0) + (tkaWeighted ?? 0))) * 100) / 100
        : null;
      return { stu, rec, subAvgs, raporAvg, tkaAvg, raporWeighted, tkaWeighted, finalAvg, rank: null };
    });

    const ranked = computed
      .filter(r => r.finalAvg !== null)
      .slice()
      .sort((a, b) => (b.finalAvg || 0) - (a.finalAvg || 0));
    ranked.forEach((item, i) => {
      item.rank = i + 1;
    });
    return computed;
  }

  window.tkaSetRekapMode = function (mode) {
    rekapMode = mode === 'summary' ? 'summary' : 'full';
    const bF = document.getElementById('tka-rekap-btn-full');
    const bS = document.getElementById('tka-rekap-btn-summary');
    if (rekapMode === 'full') {
      bF.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-indigo-600 text-white border-indigo-600 cursor-pointer';
      bS.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-white text-slate-700 border-slate-200 hover:bg-slate-50 cursor-pointer';
    } else {
      bS.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-indigo-600 text-white border-indigo-600 cursor-pointer';
      bF.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl border bg-white text-slate-700 border-slate-200 hover:bg-slate-50 cursor-pointer';
    }
    tkaRenderRekap();
  };

  function tkaRenderRekap() {
    syncWeightInputsUI();
    const allComputed = computeRekapData();
    const visible = (!selectedStudentId || selectedStudentId === 'ALL')
      ? allComputed
      : allComputed.filter(r => r.stu.id === selectedStudentId);

    const cntEl = document.getElementById('tka-rekap-count');
    if (cntEl) cntEl.textContent = String(visible.length);

    const kpiWrap = document.getElementById('tka-rekap-kpis');
    if (kpiWrap) {
      const avgRaporCls = avgArr(visible.map(r => r.raporAvg));
      const avgTkaMat = avgArr(visible.map(r => r.rec.tkaMat));
      const avgTkaBin = avgArr(visible.map(r => r.rec.tkaBin));
      const avgTkaCls = avgArr(visible.map(r => r.tkaAvg));
      const avgFinalCls = avgArr(visible.map(r => r.finalAvg));
      kpiWrap.innerHTML = `
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold text-slate-500">Peserta Didik</div>
          <div class="text-2xl font-bold font-mono text-slate-900 mt-1">${visible.length}</div>
          <div class="text-[11px] text-slate-400 mt-0.5">Kelas ${esc(CLASS_NAME)}</div>
        </div>
        <div class="bg-white border border-sky-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold text-sky-700">Rata² Rapor Sem 1–5</div>
          <div class="text-2xl font-bold font-mono text-sky-900 mt-1">${fmt(avgRaporCls)}</div>
          <div class="text-[11px] text-slate-500 mt-0.5">${SUBJECTS.length} Mata Pelajaran Utama${IS_PAK_ACTIVE ? ' (PAK Aktif)' : ''}</div>
        </div>
        <div class="bg-white border border-emerald-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold text-emerald-700">Rata² TKA (MAT &amp; BIN)</div>
          <div class="text-2xl font-bold font-mono text-emerald-900 mt-1">${fmt(avgTkaCls)}</div>
          <div class="text-[11px] text-slate-500 mt-0.5 font-mono">MAT ${fmt(avgTkaMat)} · BIN ${fmt(avgTkaBin)}</div>
        </div>
        <div class="bg-white border border-indigo-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold text-indigo-700">Rata² Nilai Akhir</div>
          <div class="text-2xl font-bold font-mono text-indigo-900 mt-1">${fmt(avgFinalCls)}</div>
          <div class="text-[11px] text-slate-500 mt-0.5">Rapor ${raporWeight}% + TKA ${tkaWeight}%</div>
        </div>
      `;
    }

    const wrap = document.getElementById('tka-rekap-table-wrap');
    if (!wrap) return;

    if (rekapMode === 'full') {
      const groupHeaders = SUBJECTS.map(sub =>
        `<th colspan="6" class="px-2 py-2 text-center border-b border-r border-slate-200 ${sub.bg} ${sub.text}">${esc(sub.label)}</th>`
      ).join('') + `<th colspan="3" class="px-2 py-2 text-center border-b border-r border-slate-200 bg-blue-100/80 text-blue-950">Nilai TKA</th>`;

      const subHeaders = SUBJECTS.map(sub =>
        SEMS.map(s => `<th class="px-1.5 py-1.5 text-center border-b border-r border-slate-200 ${sub.subBg} text-slate-700">${s.label}</th>`).join('') +
        `<th class="px-1.5 py-1.5 text-center border-b border-r border-slate-300 bg-slate-100 text-slate-900 font-bold">Rata²</th>`
      ).join('') + `
        <th class="px-2 py-1.5 text-center border-b border-r border-slate-200 bg-blue-50 text-blue-900 font-bold">MAT</th>
        <th class="px-2 py-1.5 text-center border-b border-r border-slate-200 bg-emerald-50 text-emerald-900 font-bold">BIN</th>
        <th class="px-2 py-1.5 text-center border-b border-r border-slate-300 bg-indigo-50 text-indigo-900 font-bold">Rata²</th>
      `;

      const bodyRows = visible.map((row, idx) => {
        const subCells = SUBJECTS.map(sub => {
          const semObj = row.rec.subjects[sub.key];
          return SEMS.map(s => `<td class="px-1.5 py-1.5 text-center font-mono text-[11px] border-r border-slate-100 ${colorCls(semObj[s.key])}">${fmt(semObj[s.key])}</td>`).join('') +
            `<td class="px-1.5 py-1.5 text-center font-mono text-[11px] font-semibold bg-slate-50/80 border-r border-slate-200 ${colorCls(row.subAvgs[sub.key])}">${fmt(row.subAvgs[sub.key])}</td>`;
        }).join('');

        return `
          <tr class="border-b border-slate-100 hover:bg-blue-50/20">
            <td class="px-2 py-1.5 text-center font-mono text-[11px] text-slate-500 border-r border-slate-200 w-9">${idx + 1}</td>
            <td class="px-2 py-1.5 font-mono text-[11px] text-slate-600 border-r border-slate-200 w-20 whitespace-nowrap">${esc(row.stu.nis)}</td>
            <td class="px-2 py-1.5 font-mono text-[11px] text-slate-600 border-r border-slate-200 min-w-[100px] whitespace-nowrap">${esc(row.stu.nisn || '—')}</td>
            <td class="px-2.5 py-1.5 text-xs font-semibold text-slate-900 border-r border-slate-300 min-w-[170px] whitespace-nowrap">${esc(row.stu.name)}</td>
            ${subCells}
            <td class="px-2 py-1.5 text-center font-mono text-[11px] bg-blue-50/30 border-r border-slate-100 ${colorCls(row.rec.tkaMat)}">${fmt(row.rec.tkaMat)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] bg-emerald-50/30 border-r border-slate-100 ${colorCls(row.rec.tkaBin)}">${fmt(row.rec.tkaBin)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] font-semibold bg-indigo-50/40 border-r border-slate-200 ${colorCls(row.tkaAvg)}">${fmt(row.tkaAvg)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] font-semibold bg-slate-50 border-r border-slate-200 ${colorCls(row.raporAvg)}">${fmt(row.raporAvg)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] font-semibold bg-amber-50/40 border-r border-amber-100 text-amber-950">${fmt(row.raporWeighted)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] font-semibold bg-amber-50/40 border-r border-slate-200 text-amber-950">${fmt(row.tkaWeighted)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-xs font-bold bg-indigo-50/50 border-r border-slate-200 text-indigo-900">${fmt(row.finalAvg)}</td>
            <td class="px-2 py-1.5 text-center font-mono text-[11px] font-bold text-slate-700">${row.rank ?? '—'}</td>
          </tr>
        `;
      }).join('');

      const footerCells = SUBJECTS.map(sub => {
        const sAvgs = SEMS.map(s => `<td class="px-1.5 py-2 text-center font-mono text-[11px] font-semibold text-slate-700 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.rec.subjects[sub.key][s.key])))}</td>`).join('');
        return sAvgs + `<td class="px-1.5 py-2 text-center font-mono text-[11px] font-bold text-slate-900 bg-slate-200/60 border-r border-slate-300">${fmt(avgArr(visible.map(r => r.subAvgs[sub.key])))}</td>`;
      }).join('');

      wrap.innerHTML = `
        <table class="w-full border-collapse text-left tka-print-table">
          <thead>
            <tr class="text-[11px] font-bold uppercase tracking-wide">
              <th rowspan="2" class="bg-slate-100 px-2 py-2 text-center border-b border-r border-slate-200 text-slate-700 w-9">No</th>
              <th rowspan="2" class="bg-slate-100 px-2 py-2 border-b border-r border-slate-200 text-slate-700 w-20 whitespace-nowrap">NIS</th>
              <th rowspan="2" class="bg-slate-100 px-2 py-2 border-b border-r border-slate-200 text-slate-700 min-w-[100px] whitespace-nowrap">NISN</th>
              <th rowspan="2" class="bg-slate-100 px-2.5 py-2 border-b border-r border-slate-300 text-slate-800 min-w-[170px]">Nama Peserta Didik</th>
              ${groupHeaders}
              <th rowspan="2" class="px-2 py-2 text-center border-b border-r border-slate-200 bg-slate-100 text-slate-800">Rata² Rapor</th>
              <th colspan="2" class="px-2 py-2 text-center border-b border-r border-slate-300 bg-amber-100/80 text-amber-950 whitespace-nowrap">Persentase Nilai Akhir</th>
              <th rowspan="2" class="px-2 py-2 text-center border-b border-r border-slate-200 bg-indigo-100 text-indigo-950">Nilai Akhir</th>
              <th rowspan="2" class="px-2 py-2 text-center border-b border-slate-200 bg-slate-100 text-slate-800">Rank</th>
            </tr>
            <tr class="text-[10px] font-semibold">
              ${subHeaders}
              <th class="px-2 py-1.5 text-center border-b border-r border-amber-200 bg-amber-50 text-amber-950 whitespace-nowrap">Rapor (${raporWeight}%)</th>
              <th class="px-2 py-1.5 text-center border-b border-r border-slate-300 bg-amber-50 text-amber-950 whitespace-nowrap">TKA (${tkaWeight}%)</th>
            </tr>
          </thead>
          <tbody>${bodyRows}</tbody>
          <tfoot>
            <tr class="bg-slate-100/90 border-t-2 border-slate-300 font-bold">
              <td colspan="4" class="bg-slate-100 px-3 py-2 text-xs text-right text-slate-800 border-r border-slate-300">Rata-rata Kelas</td>
              ${footerCells}
              <td class="px-2 py-2 text-center font-mono text-[11px] text-blue-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.rec.tkaMat)))}</td>
              <td class="px-2 py-2 text-center font-mono text-[11px] text-emerald-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.rec.tkaBin)))}</td>
              <td class="px-2 py-2 text-center font-mono text-[11px] text-indigo-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.tkaAvg)))}</td>
              <td class="px-2 py-2 text-center font-mono text-[11px] text-slate-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.raporAvg)))}</td>
              <td class="px-2 py-2 text-center font-mono text-[11px] bg-amber-100/70 text-amber-950 border-r border-amber-200">${fmt(avgArr(visible.map(r => r.raporWeighted)))}</td>
              <td class="px-2 py-2 text-center font-mono text-[11px] bg-amber-100/70 text-amber-950 border-r border-slate-300">${fmt(avgArr(visible.map(r => r.tkaWeighted)))}</td>
              <td class="px-2 py-2 text-center font-mono text-xs text-indigo-950 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.finalAvg)))}</td>
              <td class="px-2 py-2 text-center text-[11px] text-slate-500">—</td>
            </tr>
          </tfoot>
        </table>
      `;
    } else {
      const bodyRows = visible.map((row, idx) => {
        const subCells = SUBJECTS.map(sub =>
          `<td class="px-2.5 py-2 text-center font-mono text-xs border-r border-slate-100 ${colorCls(row.subAvgs[sub.key])}">${fmt(row.subAvgs[sub.key])}</td>`
        ).join('');
        return `
          <tr class="border-b border-slate-100 hover:bg-blue-50/20">
            <td class="px-3 py-2 text-center font-mono text-xs text-slate-500 border-r border-slate-200">${idx + 1}</td>
            <td class="px-3 py-2 font-mono text-xs text-slate-600 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.nis)}</td>
            <td class="px-3 py-2 font-mono text-xs text-slate-600 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.nisn || '—')}</td>
            <td class="px-3 py-2 text-xs font-semibold text-slate-900 border-r border-slate-300 whitespace-nowrap">${esc(row.stu.name)}</td>
            ${subCells}
            <td class="px-2.5 py-2 text-center font-mono text-xs font-semibold bg-slate-50 border-r border-slate-200 ${colorCls(row.raporAvg)}">${fmt(row.raporAvg)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs bg-blue-50/40 border-r border-slate-100 ${colorCls(row.rec.tkaMat)}">${fmt(row.rec.tkaMat)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs bg-emerald-50/40 border-r border-slate-100 ${colorCls(row.rec.tkaBin)}">${fmt(row.rec.tkaBin)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs font-semibold bg-indigo-50/40 border-r border-slate-200 ${colorCls(row.tkaAvg)}">${fmt(row.tkaAvg)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs font-semibold bg-amber-50/40 border-r border-amber-100 text-amber-950">${fmt(row.raporWeighted)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs font-semibold bg-amber-50/40 border-r border-slate-200 text-amber-950">${fmt(row.tkaWeighted)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs font-bold bg-indigo-50/60 border-r border-slate-200 text-indigo-950">${fmt(row.finalAvg)}</td>
            <td class="px-2.5 py-2 text-center font-mono text-xs font-bold text-slate-700">${row.rank ?? '—'}</td>
          </tr>
        `;
      }).join('');

      const footerSubCells = SUBJECTS.map(sub =>
        `<td class="px-2.5 py-2 text-center font-mono text-xs font-bold text-slate-800 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.subAvgs[sub.key])))}</td>`
      ).join('');

      wrap.innerHTML = `
        <table class="w-full border-collapse text-left tka-print-table">
          <thead>
            <tr class="bg-slate-100 text-[11px] font-bold uppercase tracking-wide text-slate-700 border-b border-slate-200">
              <th class="px-3 py-2.5 text-center border-r border-slate-200 w-10">No</th>
              <th class="px-3 py-2.5 border-r border-slate-200 w-24 whitespace-nowrap">NIS</th>
              <th class="px-3 py-2.5 border-r border-slate-200 w-28 whitespace-nowrap">NISN</th>
              <th class="px-3 py-2.5 border-r border-slate-300 min-w-[180px]">Nama Peserta Didik</th>
              ${SUBJECTS.map(s => `<th class="px-2.5 py-2.5 text-center border-r border-slate-200 ${s.bg} ${s.text}">${esc(s.short)}</th>`).join('')}
              <th class="px-2.5 py-2.5 text-center border-r border-slate-200 bg-slate-200/70 text-slate-900">Rata² Rapor</th>
              <th class="px-2.5 py-2.5 text-center border-r border-slate-200 bg-blue-50 text-blue-900">TKA MAT</th>
              <th class="px-2.5 py-2.5 text-center border-r border-slate-200 bg-emerald-50 text-emerald-900">TKA BIN</th>
              <th class="px-2.5 py-2.5 text-center border-r border-slate-200 bg-indigo-50 text-indigo-900">Rata² TKA</th>
              <th class="px-2.5 py-2.5 text-center border-r border-amber-200 bg-amber-50 text-amber-950 whitespace-nowrap">Rapor (${raporWeight}%)</th>
              <th class="px-2.5 py-2.5 text-center border-r border-slate-300 bg-amber-50 text-amber-950 whitespace-nowrap">TKA (${tkaWeight}%)</th>
              <th class="px-2.5 py-2.5 text-center border-r border-slate-200 bg-indigo-100 text-indigo-950">Nilai Akhir</th>
              <th class="px-2.5 py-2.5 text-center">Rank</th>
            </tr>
          </thead>
          <tbody>${bodyRows}</tbody>
          <tfoot>
            <tr class="bg-slate-100 border-t-2 border-slate-300 font-bold">
              <td colspan="4" class="px-3 py-2 text-xs text-right text-slate-800 border-r border-slate-300">Rata-rata Kelas</td>
              ${footerSubCells}
              <td class="px-2.5 py-2 text-center font-mono text-xs text-slate-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.raporAvg)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs text-blue-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.rec.tkaMat)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs text-emerald-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.rec.tkaBin)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs text-indigo-900 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.tkaAvg)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs bg-amber-100/70 text-amber-950 border-r border-amber-200">${fmt(avgArr(visible.map(r => r.raporWeighted)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs bg-amber-100/70 text-amber-950 border-r border-slate-300">${fmt(avgArr(visible.map(r => r.tkaWeighted)))}</td>
              <td class="px-2.5 py-2 text-center font-mono text-xs text-indigo-950 border-r border-slate-200">${fmt(avgArr(visible.map(r => r.finalAvg)))}</td>
              <td class="px-2.5 py-2 text-center text-xs text-slate-500">—</td>
            </tr>
          </tfoot>
        </table>
      `;
    }
  }

  window.tkaScrollRekap = function (delta) {
    const el = document.getElementById('tka-rekap-table-wrap');
    if (el) el.scrollBy({ left: delta, behavior: 'smooth' });
  };

  (function initRekapDragScroll() {
    const el = document.getElementById('tka-rekap-table-wrap');
    if (!el) return;
    let active = false;
    let startX = 0;
    let startScrollLeft = 0;
    let moved = false;

    el.addEventListener('mousedown', function (e) {
      if (e.button !== 0) return;
      if (e.target && e.target.closest('input, button, select, textarea, a')) return;
      active = true;
      moved = false;
      startX = e.pageX;
      startScrollLeft = el.scrollLeft;
    });

    window.addEventListener('mousemove', function (e) {
      if (!active) return;
      const dx = e.pageX - startX;
      if (!moved && Math.abs(dx) > 4) {
        moved = true;
        el.classList.remove('cursor-grab');
        el.classList.add('cursor-grabbing', 'select-none');
      }
      if (moved) {
        e.preventDefault();
        el.scrollLeft = startScrollLeft - dx;
      }
    });

    window.addEventListener('mouseup', function () {
      if (!active) return;
      active = false;
      moved = false;
      el.classList.remove('cursor-grabbing', 'select-none');
      el.classList.add('cursor-grab');
    });
  })();

  window.tkaExportExcel = function () {
    if (typeof window.XLSX === 'undefined') {
      window.SKSD.toast('Pustaka Excel belum termuat.', 'error');
      return;
    }
    const allComputed = computeRekapData();
    const row1 = ['No', 'NIS', 'NISN', 'Nama Peserta Didik'];
    const row2 = ['', '', '', ''];
    const merges = [
      { s: { r: 0, c: 0 }, e: { r: 1, c: 0 } },
      { s: { r: 0, c: 1 }, e: { r: 1, c: 1 } },
      { s: { r: 0, c: 2 }, e: { r: 1, c: 2 } },
      { s: { r: 0, c: 3 }, e: { r: 1, c: 3 } },
    ];
    let col = 4;
    SUBJECTS.forEach(sub => {
      row1.push(sub.label, '', '', '', '', '');
      SEMS.forEach(s => row2.push(s.label));
      row2.push('Rata2');
      merges.push({ s: { r: 0, c: col }, e: { r: 0, c: col + 5 } });
      col += 6;
    });
    row1.push('Nilai TKA', '', '');
    row2.push('MAT', 'BIN', 'Rata2');
    merges.push({ s: { r: 0, c: col }, e: { r: 0, c: col + 2 } });
    col += 3;
    row1.push('Rata2 Rapor', 'Persentase Nilai Akhir', '', 'Nilai Akhir', 'Rank');
    row2.push('', `Rapor (${raporWeight}%)`, `TKA (${tkaWeight}%)`, '', '');
    merges.push({ s: { r: 0, c: col }, e: { r: 1, c: col } });
    merges.push({ s: { r: 0, c: col + 1 }, e: { r: 0, c: col + 2 } });
    merges.push({ s: { r: 0, c: col + 3 }, e: { r: 1, c: col + 3 } });
    merges.push({ s: { r: 0, c: col + 4 }, e: { r: 1, c: col + 4 } });

    const dataRows = allComputed.map((r, idx) => {
      const line = [idx + 1, r.stu.nis, r.stu.nisn || '', r.stu.name];
      SUBJECTS.forEach(sub => {
        SEMS.forEach(s => line.push(r.rec.subjects[sub.key][s.key] ?? ''));
        line.push(r.subAvgs[sub.key] ?? '');
      });
      line.push(
        r.rec.tkaMat ?? '',
        r.rec.tkaBin ?? '',
        r.tkaAvg ?? '',
        r.raporAvg ?? '',
        r.raporWeighted ?? '',
        r.tkaWeighted ?? '',
        r.finalAvg ?? '',
        r.rank ?? ''
      );
      return line;
    });

    const ws1 = window.XLSX.utils.aoa_to_sheet([row1, row2, ...dataRows]);
    ws1['!merges'] = merges;

    const sumHeader = [
      'No',
      'NIS',
      'NISN',
      'Nama Peserta Didik',
      ...SUBJECTS.map(s => s.label),
      'Rata2 Rapor',
      'TKA MAT',
      'TKA BIN',
      'Rata2 TKA',
      `Rapor (${raporWeight}%)`,
      `TKA (${tkaWeight}%)`,
      'Nilai Akhir',
      'Rank',
    ];
    const sumRows = allComputed.map((r, idx) => [
      idx + 1,
      r.stu.nis,
      r.stu.nisn || '',
      r.stu.name,
      ...SUBJECTS.map(s => r.subAvgs[s.key] ?? ''),
      r.raporAvg ?? '',
      r.rec.tkaMat ?? '',
      r.rec.tkaBin ?? '',
      r.tkaAvg ?? '',
      r.raporWeighted ?? '',
      r.tkaWeighted ?? '',
      r.finalAvg ?? '',
      r.rank ?? '',
    ]);
    const ws2 = window.XLSX.utils.aoa_to_sheet([sumHeader, ...sumRows]);

    const wb = window.XLSX.utils.book_new();
    window.XLSX.utils.book_append_sheet(wb, ws1, 'Lengkap Sem 1-5 & TKA');
    window.XLSX.utils.book_append_sheet(wb, ws2, 'Ringkasan Mapel & TKA');
    window.XLSX.writeFile(wb, 'Rekap_Analisis_TKA_' + CLASS_NAME.replace(/\s+/g, '_') + '.xlsx');
  };

  // --- PERINGKAT GLOBAL CALCULATIONS & RENDER ---
  function computeGlobalRankingData() {
    const computed = STUDENTS.map(stu => {
      const rec = draft[stu.id];
      const stuSubjects = PAK_CLASS_IDS.includes(stu.classId) ? ALL_SUBJECTS : BASE_SUBJECTS;
      const subAvgs = {};
      const validSubAvgs = [];
      stuSubjects.forEach(sub => {
        const a = avgArr(SEMS.map(s => rec.subjects[sub.key][s.key]));
        subAvgs[sub.key] = a;
        if (a !== null) validSubAvgs.push(a);
      });
      const raporAvg = avgArr(validSubAvgs);
      const tkaAvg = avgArr([rec.tkaMat, rec.tkaBin]);
      const raporWeighted = raporAvg !== null ? Math.round((raporAvg * (raporWeight / 100)) * 100) / 100 : null;
      const tkaWeighted = tkaAvg !== null ? Math.round((tkaAvg * (tkaWeight / 100)) * 100) / 100 : null;
      const finalAvg = (raporWeighted !== null || tkaWeighted !== null)
        ? Math.round((((raporWeighted ?? 0) + (tkaWeighted ?? 0))) * 100) / 100
        : null;
      return { stu, rec, subAvgs, raporAvg, tkaAvg, raporWeighted, tkaWeighted, finalAvg, rank: null };
    });

    const ranked = computed
      .filter(r => r.finalAvg !== null)
      .slice()
      .sort((a, b) => {
        const diffFinal = (b.finalAvg ?? -1) - (a.finalAvg ?? -1);
        if (diffFinal !== 0) return diffFinal;
        const diffTka = (b.tkaAvg ?? -1) - (a.tkaAvg ?? -1);
        if (diffTka !== 0) return diffTka;
        const diffRapor = (b.raporAvg ?? -1) - (a.raporAvg ?? -1);
        if (diffRapor !== 0) return diffRapor;
        return a.stu.name.localeCompare(b.stu.name);
      });
    ranked.forEach((item, idx) => {
      item.rank = idx + 1;
    });

    const unranked = computed
      .filter(r => r.finalAvg === null)
      .slice()
      .sort((a, b) => a.stu.name.localeCompare(b.stu.name));

    const allSorted = ranked.concat(unranked);
    const visibleRows = (!selectedStudentId || selectedStudentId === 'ALL')
      ? allSorted
      : allSorted.filter(r => r.stu.id === selectedStudentId);

    const anyGlobalPak = visibleRows.some(r => PAK_CLASS_IDS.includes(r.stu.classId));
    const allGlobalPak = visibleRows.length > 0 && visibleRows.every(r => PAK_CLASS_IDS.includes(r.stu.classId));
    const globalSubjects = anyGlobalPak ? ALL_SUBJECTS : BASE_SUBJECTS;

    const colSubjectAvgs = {};
    globalSubjects.forEach(sub => {
      colSubjectAvgs[sub.key] = avgArr(visibleRows.map(r => r.subAvgs[sub.key] ?? null));
    });

    return {
      rows: visibleRows,
      topThree: ranked.slice(0, 3),
      highestRow: visibleRows.find(r => r.finalAvg !== null) || null,
      colSubjectAvgs,
      globalSubjects,
      anyGlobalPak,
      allGlobalPak,
      globalRaporAvg: avgArr(visibleRows.map(r => r.raporAvg)),
      globalTkaMatAvg: avgArr(visibleRows.map(r => r.rec.tkaMat)),
      globalTkaBinAvg: avgArr(visibleRows.map(r => r.rec.tkaBin)),
      globalTkaAvg: avgArr(visibleRows.map(r => r.tkaAvg)),
      globalRaporWeightedAvg: avgArr(visibleRows.map(r => r.raporWeighted)),
      globalTkaWeightedAvg: avgArr(visibleRows.map(r => r.tkaWeighted)),
      globalFinalAvg: avgArr(visibleRows.map(r => r.finalAvg)),
    };
  }

  function tkaRenderPeringkat() {
    syncWeightInputsUI();
    const data = computeGlobalRankingData();
    const gradeLabel = (!SELECTED_GRADE || SELECTED_GRADE === 'ALL') ? 'Lintas Kelas' : ('Tingkat ' + SELECTED_GRADE);
    const globalMapelLabel = data.allGlobalPak ? 'Sem 1–5 (8 Mapel)' : (data.anyGlobalPak ? 'Sem 1–5 (7–8 Mapel)' : 'Sem 1–5 (7 Mapel)');

    const kpiWrap = document.getElementById('tka-global-kpis');
    if (kpiWrap) {
      kpiWrap.innerHTML = `
        <div class="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total Peserta Didik</div>
          <div class="mt-1.5 flex items-baseline justify-between">
            <span class="text-2xl font-bold font-mono tabular-nums text-slate-900">${data.rows.length}</span>
            <span class="text-xs text-slate-500">${esc(gradeLabel)}</span>
          </div>
        </div>
        <div class="bg-white border border-amber-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold uppercase tracking-wide text-amber-700">Nilai Akhir Tertinggi</div>
          <div class="mt-1.5 flex items-baseline justify-between gap-2">
            <span class="text-2xl font-bold font-mono tabular-nums text-amber-900">${fmt(data.highestRow ? data.highestRow.finalAvg : null)}</span>
            <span class="text-xs text-slate-600 truncate">${esc(data.highestRow ? data.highestRow.stu.name : 'Belum ada nilai')}</span>
          </div>
        </div>
        <div class="bg-white border border-blue-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold uppercase tracking-wide text-blue-700">Rata-rata Rapor Global</div>
          <div class="mt-1.5 flex items-baseline justify-between">
            <span class="text-2xl font-bold font-mono tabular-nums text-blue-900">${fmt(data.globalRaporAvg)}</span>
            <span class="text-xs text-slate-500">${esc(globalMapelLabel)}</span>
          </div>
        </div>
        <div class="bg-white border border-indigo-200/80 rounded-2xl p-4 shadow-xs">
          <div class="text-[11px] font-semibold uppercase tracking-wide text-indigo-700">Rata-rata Nilai Akhir Global</div>
          <div class="mt-1.5 flex items-baseline justify-between">
            <span class="text-2xl font-bold font-mono tabular-nums text-indigo-900">${fmt(data.globalFinalAvg)}</span>
            <span class="text-xs font-mono text-slate-500">TKA ${fmt(data.globalTkaAvg)}</span>
          </div>
        </div>
      `;
    }

    const top3Wrap = document.getElementById('tka-global-top3');
    if (top3Wrap) {
      if (data.topThree.length > 0 && (!selectedStudentId || selectedStudentId === 'ALL')) {
        top3Wrap.classList.remove('hidden');
        top3Wrap.innerHTML = data.topThree.map(item => {
          const isFirst = item.rank === 1;
          const isSecond = item.rank === 2;
          const cardTone = isFirst
            ? 'bg-gradient-to-br from-amber-50 via-white to-yellow-50 border-amber-300'
            : (isSecond
              ? 'bg-gradient-to-br from-slate-50 via-white to-indigo-50/40 border-slate-300'
              : 'bg-gradient-to-br from-orange-50/70 via-white to-amber-50/40 border-orange-200');
          const badgeTone = isFirst
            ? 'bg-amber-500 text-white'
            : (isSecond ? 'bg-slate-600 text-white' : 'bg-orange-500 text-white');
          const iconName = isFirst ? 'trophy' : (isSecond ? 'medal' : 'award');
          return `
            <div class="rounded-2xl border p-4 shadow-xs flex items-start justify-between gap-3 ${cardTone}">
              <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-bold rounded-md font-mono tabular-nums ${badgeTone}">
                    <i data-lucide="${iconName}" class="w-3.5 h-3.5"></i>
                    Peringkat #${item.rank}
                  </span>
                  <span class="px-2 py-0.5 text-[11px] font-semibold rounded-md bg-white/90 border border-slate-200 text-slate-700">
                    ${esc(item.stu.gradeLevel)} · ${esc(item.stu.className)}
                  </span>
                </div>
                <div class="text-base font-bold text-slate-900 truncate pt-1">${esc(item.stu.name)}</div>
                <div class="text-xs text-slate-500 font-mono">
                  NIS: ${esc(item.stu.nis || '—')} · Rapor ${fmt(item.raporAvg)} · TKA ${fmt(item.tkaAvg)}
                </div>
              </div>
              <div class="text-right shrink-0">
                <div class="text-[11px] text-slate-500">Nilai Akhir</div>
                <div class="text-2xl font-extrabold text-slate-900 font-mono tabular-nums">${fmt(item.finalAvg)}</div>
              </div>
            </div>
          `;
        }).join('');
      } else {
        top3Wrap.classList.add('hidden');
        top3Wrap.innerHTML = '';
      }
    }

    const scrollHintEl = document.getElementById('tka-global-scroll-hint');
    if (scrollHintEl) {
      if (data.rows.length > 20) {
        scrollHintEl.textContent = `(Tampilan dibatasi 1–20 baris, gulir ke bawah untuk melihat ${data.rows.length} peserta didik)`;
        scrollHintEl.classList.remove('hidden');
      } else {
        scrollHintEl.textContent = '';
        scrollHintEl.classList.add('hidden');
      }
    }

    const wrap = document.getElementById('tka-global-table-wrap');
    if (!wrap) return;

    if (data.rows.length === 0) {
      wrap.innerHTML = '<div class="p-10 text-center text-sm text-slate-500">Belum ada data peserta didik aktif pada tingkat kelas terpilih.</div>';
      if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
      return;
    }

    const bodyRows = data.rows.map(row => {
      const badgeCls = row.rank === 1
        ? 'bg-amber-500 text-white border-amber-600'
        : (row.rank === 2
          ? 'bg-slate-600 text-white border-slate-700'
          : (row.rank === 3
            ? 'bg-orange-500 text-white border-orange-600'
            : (row.rank !== null ? 'bg-slate-100 text-slate-700 border-slate-200' : 'bg-slate-50 text-slate-400 border-slate-200')));
      const rowTone = (row.rank && row.rank <= 3) ? 'bg-amber-50/15' : 'bg-white';
      return `
        <tr class="hover:bg-amber-50/30 transition ${rowTone}">
          <td class="px-3 py-2.5 text-center border-r border-slate-200">
            <span class="inline-flex items-center justify-center min-w-[38px] px-2.5 py-1 text-xs font-bold rounded-md border font-mono tabular-nums ${badgeCls}">
              ${row.rank !== null ? ('#' + row.rank) : '—'}
            </span>
          </td>
          <td class="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.nis || '—')}</td>
          <td class="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.nisn || '—')}</td>
          <td class="px-3 py-2.5 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.name)}</td>
          <td class="px-3 py-2.5 text-center text-slate-600 border-r border-slate-200 whitespace-nowrap">${esc(row.stu.gradeLevel)}</td>
          <td class="px-3 py-2.5 text-slate-600 border-r border-slate-300 whitespace-nowrap">${esc(row.stu.className)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-blue-50/30 text-blue-900">${fmt(row.raporAvg)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${colorCls(row.rec.tkaMat)}">${fmt(row.rec.tkaMat)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${colorCls(row.rec.tkaBin)}">${fmt(row.rec.tkaBin)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-300 bg-indigo-50/60 text-indigo-950">${fmt(row.tkaAvg)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-amber-100 bg-amber-50/40 text-amber-950">${fmt(row.raporWeighted)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-slate-300 bg-amber-50/40 text-amber-950">${fmt(row.tkaWeighted)}</td>
          <td class="px-3 py-2.5 text-center font-mono tabular-nums font-extrabold text-slate-900 bg-slate-50">${fmt(row.finalAvg)}</td>
        </tr>
      `;
    }).join('');

    wrap.innerHTML = `
      <table class="w-full text-xs border-collapse tka-print-table">
        <thead class="sticky top-0 z-10 bg-amber-50 shadow-[inset_0_-1px_0_0_#fde68a]">
          <tr class="bg-amber-50 border-b border-amber-200 text-slate-800">
            <th class="px-3 py-3 text-center font-bold border-r border-amber-200/70 w-24 whitespace-nowrap bg-amber-50">Peringkat</th>
            <th class="px-3 py-3 text-left font-bold border-r border-slate-200 w-24 whitespace-nowrap bg-amber-50">NIS</th>
            <th class="px-3 py-3 text-left font-bold border-r border-slate-200 w-28 whitespace-nowrap bg-amber-50">NISN</th>
            <th class="px-3 py-3 text-left font-bold border-r border-slate-200 min-w-[200px] whitespace-nowrap bg-amber-50">Nama Peserta Didik</th>
            <th class="px-3 py-3 text-center font-bold border-r border-slate-200 whitespace-nowrap bg-amber-50">Tingkat</th>
            <th class="px-3 py-3 text-left font-bold border-r border-slate-300 whitespace-nowrap bg-amber-50">Asal Kelas</th>
            <th class="px-3 py-3 text-center font-bold border-r border-slate-200 bg-blue-50 text-blue-950 whitespace-nowrap">Rata² Rapor</th>
            <th class="px-3 py-3 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 whitespace-nowrap">TKA MAT</th>
            <th class="px-3 py-3 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 whitespace-nowrap">TKA BIN</th>
            <th class="px-3 py-3 text-center font-bold border-r border-slate-300 bg-indigo-100 text-indigo-950 whitespace-nowrap">Rata² TKA</th>
            <th class="px-3 py-3 text-center font-bold border-r border-amber-200 bg-amber-50 text-amber-950 whitespace-nowrap">Rapor (${raporWeight}%)</th>
            <th class="px-3 py-3 text-center font-bold border-r border-slate-300 bg-amber-50 text-amber-950 whitespace-nowrap">TKA (${tkaWeight}%)</th>
            <th class="px-3 py-3 text-center font-bold bg-slate-800 text-white whitespace-nowrap">Nilai Akhir</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">${bodyRows}</tbody>
        <tfoot class="sticky bottom-0 z-10 shadow-[inset_0_1px_0_0_#cbd5e1]">
          <tr class="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
            <td colspan="6" class="px-3 py-2.5 text-right border-r border-slate-300 bg-slate-100">Rata-rata Global</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 bg-blue-100 text-blue-950">${fmt(data.globalRaporAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100">${fmt(data.globalTkaMatAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100">${fmt(data.globalTkaBinAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-indigo-100">${fmt(data.globalTkaAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-amber-200 bg-amber-100 text-amber-950">${fmt(data.globalRaporWeightedAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-amber-100 text-amber-950">${fmt(data.globalTkaWeightedAvg)}</td>
            <td class="px-3 py-2.5 text-center font-mono tabular-nums text-slate-950 bg-slate-100">${fmt(data.globalFinalAvg)}</td>
          </tr>
        </tfoot>
      </table>
    `;

    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  }

  window.tkaExportGlobalExcel = function () {
    if (typeof window.XLSX === 'undefined') {
      window.SKSD.toast('Pustaka Excel belum termuat.', 'error');
      return;
    }
    const data = computeGlobalRankingData();
    const gradeLabel = SELECTED_GRADE === 'ALL' ? 'Semua_Tingkat' : ('Tingkat_' + SELECTED_GRADE);
    const safeGrade = gradeLabel.replace(/[^a-zA-Z0-9_-]+/g, '_');
    const exportSubjects = data.globalSubjects || SUBJECTS;
    const headers = [
      'Peringkat Global',
      'NIS',
      'NISN',
      'Nama Siswa',
      'Tingkat',
      'Kelas',
      ...exportSubjects.map(s => s.label),
      'Rata2 Rapor (S1-S5)',
      'TKA MAT',
      'TKA BIN',
      'Rata2 TKA',
      `Rapor (${raporWeight}%)`,
      `TKA (${tkaWeight}%)`,
      'Nilai Akhir',
    ];
    const aoa = [headers];
    data.rows.forEach(row => {
      aoa.push([
        row.rank ?? '—',
        row.stu.nis,
        row.stu.nisn || '',
        row.stu.name,
        row.stu.gradeLevel,
        row.stu.className,
        ...exportSubjects.map(s => row.subAvgs[s.key] ?? ''),
        row.raporAvg ?? '',
        row.rec.tkaMat ?? '',
        row.rec.tkaBin ?? '',
        row.tkaAvg ?? '',
        row.raporWeighted ?? '',
        row.tkaWeighted ?? '',
        row.finalAvg ?? '',
      ]);
    });
    if (data.rows.length > 0) {
      aoa.push([
        '',
        '',
        '',
        'Rata-rata Global',
        '',
        '',
        ...exportSubjects.map(s => data.colSubjectAvgs[s.key] ?? ''),
        data.globalRaporAvg ?? '',
        data.globalTkaMatAvg ?? '',
        data.globalTkaBinAvg ?? '',
        data.globalTkaAvg ?? '',
        data.globalRaporWeightedAvg ?? '',
        data.globalTkaWeightedAvg ?? '',
        data.globalFinalAvg ?? '',
      ]);
    }
    const ws = window.XLSX.utils.aoa_to_sheet(aoa);
    const wb = window.XLSX.utils.book_new();
    window.XLSX.utils.book_append_sheet(wb, ws, 'Peringkat Global TKA');
    window.XLSX.writeFile(wb, 'Peringkat_Global_TKA_' + safeGrade + '.xlsx');
  };

  if (TKA_SECTION === 'tka') {
    window.tkaRenderCustomSubjectsBar();
  }
  if (TKA_SECTION === 'peringkat') {
    tkaRenderPeringkat();
  } else if (STUDENTS.length > 0) {
    if (TKA_SECTION === 'input') {
      window.tkaRenderInputWorkspace();
    } else if (TKA_SECTION === 'tka') {
      window.tkaRenderTkaScoresWorkspace();
    } else {
      tkaRenderRekap();
    }
  }
})();
</script>
<?php
if ($tkaSection === 'input' && !$isReadOnly && count($state['academicYears'] ?? []) > 0) {
    require __DIR__ . '/../includes/tka_pull_modal.php';
}
?>
