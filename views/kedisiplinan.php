<?php
declare(strict_types=1);

$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$rules = $state['violationRules'] ?? [];
$records = $state['disciplineRecords'] ?? [];
$gradeLevels = getGradeLevelOptions($classes);
$autoBackupNorm = SchoolRepository::normalizeAutoBackupSettings($state['autoBackupSettings'] ?? null);
$evidenceDriveFolderId = trim((string)($autoBackupNorm['evidenceDriveFolderId'] ?? '')) ?: SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;
$hasEvidenceDriveConfig = trim((string)($autoBackupNorm['evidenceDriveUrl'] ?? $autoBackupNorm['driveUrl'] ?? '')) !== '';

$discClassMap = [];
foreach ($classes as $c) {
    $discClassMap[(string)($c['id'] ?? '')] = $c;
}
$preferredClassId = trim((string)($user['classId'] ?? ''));
$hasPreferredClass = $preferredClassId !== '' && isset($discClassMap[$preferredClassId]);
$preferredGradeLevel = $hasPreferredClass
    ? (trim((string)($discClassMap[$preferredClassId]['gradeLevel'] ?? '')) ?: 'Lainnya')
    : ($gradeLevels[0] ?? '');
$preferredStudentId = trim((string)($user['studentId'] ?? ''));
$hasPreferredStudent = false;
if ($preferredStudentId !== '') {
    foreach ($students as $s) {
        if ((string)($s['id'] ?? '') === $preferredStudentId) {
            $hasPreferredStudent = true;
            break;
        }
    }
}
$isLockClass = !empty($isLoginSelectionLocked) && $hasPreferredClass;
$isLockStudent = !empty($isLoginSelectionLocked) && $hasPreferredStudent;

$discSection = ($discSection === 'pelanggaran' || $discSection === '') ? 'catat' : $discSection;

$sectionMeta = [
    'kategori' => [
        'title' => 'Kedisiplinan — Kategori Pelanggaran',
        'description' => 'Pengelolaan kategori pelanggaran (Ringan, Sedang, Berat), jenis pelanggaran tata tertib, bobot poin, dan pedoman sanksinya.',
    ],
    'catat' => [
        'title' => 'Kedisiplinan — Catat Pelanggaran Siswa',
        'description' => 'Pencatatan pelanggaran tata tertib siswa berdasarkan kelas tingkat dan kelas, beserta akumulasi poin kedisiplinan otomatis.',
    ],
    'harian' => [
        'title' => 'Kedisiplinan — Rekap Pelanggaran Harian',
        'description' => 'Daftar dan rekapitulasi pelanggaran siswa per hari yang dapat disaring menurut tingkat, kelas, tanggal, dan kategori.',
    ],
    'bulanan' => [
        'title' => 'Kedisiplinan — Rekap Pelanggaran Bulanan',
        'description' => 'Ringkasan akumulasi kasus dan poin pelanggaran siswa dalam satu bulan berdasarkan tingkat, kelas, dan kategori.',
    ],
    'tahunan' => [
        'title' => 'Kedisiplinan — Rekap Pelanggaran Tahunan',
        'description' => 'Rekapitulasi tahunan dan per semester atas catatan pelanggaran siswa beserta status pembinaannya.',
    ],
    'tindak-lanjut' => [
        'title' => 'Kedisiplinan — Tindak Lanjut',
        'description' => 'Pemantauan proses pembinaan, konseling BK, surat peringatan, dan penyelesaian tindak lanjut pelanggaran siswa.',
    ],
    'point' => [
        'title' => 'Kedisiplinan — Data Point',
        'description' => 'Rekap akumulasi poin pelanggaran per siswa beserta kategori ambang batas pembinaan kedisiplinan.',
    ],
];
$curMeta = $sectionMeta[$discSection] ?? $sectionMeta['catat'];
$todayIso = todayIso();
$defaultRule = $rules[0] ?? null;
$showTopFilterBar = $discSection !== 'kategori' && $discSection !== 'catat';

$initStudentMap = [];
foreach ($students as $s) {
    $initStudentMap[(string)($s['id'] ?? '')] = $s;
}
$initGrouped = [];
foreach ($records as $rec) {
    $sid = (string)($rec['studentId'] ?? '');
    $cid = (string)($rec['classId'] ?? '');
    $stuObj = $initStudentMap[$sid] ?? null;
    $clsObj = $discClassMap[$cid] ?? null;
    $nameNorm = mb_strtolower(trim((string)($stuObj['name'] ?? $sid)));
    $clsNorm = mb_strtolower(trim((string)($clsObj['name'] ?? $cid)));
    $gKey = $nameNorm . '__' . $clsNorm . '__' . (string)($rec['date'] ?? '');
    $initGrouped[$gKey][] = $rec;
}
$initTotalViolations = 0;
$initPendingFollowUp = 0;
$initHandledFollowUp = 0;
$initTotalPoints = 0;
foreach ($initGrouped as $gItems) {
    $allSelesai = true;
    $allBelum = true;
    $activePts = 0;
    foreach ($gItems as $it) {
        $st = (string)($it['followUpStatus'] ?? 'Belum Ditindak');
        if ($st !== 'Selesai') {
            $allSelesai = false;
            $activePts += max(0, (int)($it['points'] ?? 0));
        }
        if ($st !== 'Belum Ditindak') {
            $allBelum = false;
        }
    }
    if (!$allSelesai) {
        $initTotalViolations++;
    }
    if ($allBelum && !$allSelesai) {
        $initPendingFollowUp++;
    } else {
        $initHandledFollowUp++;
    }
    $initTotalPoints += $allSelesai ? 0 : $activePts;
}
?>
<div class="space-y-6">
  <!-- Top Header -->
  <div class="bg-gradient-to-r from-red-50/90 via-white to-orange-50/80 border border-red-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="<?= $showTopFilterBar ? 'border-b border-red-200/60 pb-4' : '' ?>">
      <h2 class="text-xl font-bold text-slate-900"><?= e($curMeta['title']) ?></h2>
      <p class="text-sm text-slate-600 mt-1"><?= e($curMeta['description']) ?></p>
    </div>

    <?php if ($showTopFilterBar): ?>
      <!-- 1. Pilih Kelas Tingkat -> 2. Pilih Kelas + Pencarian + Unduh CSV Point -->
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-wrap items-end gap-2.5">
          <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2">
              <label for="disc-grade-filter" class="text-[11px] font-semibold text-slate-600">1. Pilih Kelas Tingkat</label>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="disc-grade-filter" onchange="handleTopGradeFilterChange()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[155px]">
              <?php foreach ($gradeLevels as $gl): ?>
                <option value="<?= e($gl) ?>" <?= $preferredGradeLevel === $gl ? 'selected' : '' ?>><?= e($gl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2">
              <label for="disc-class-filter" class="text-[11px] font-semibold text-slate-600">2. Pilih Kelas</label>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="disc-class-filter" onchange="handleTopClassFilterChange()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[175px]">
              <?php if ($isLockClass && $hasPreferredClass): ?>
                <option value="<?= e($preferredClassId) ?>" selected><?= e($discClassMap[$preferredClassId]['name'] ?? 'Kelas') ?></option>
              <?php else: ?>
                <option value="ALL">Semua Kelas</option>
                <?php foreach ($classes as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= ($hasPreferredClass && $preferredClassId === (string)$c['id']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>

          <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between gap-2">
              <label for="disc-student-filter" class="text-[11px] font-semibold text-slate-600">3. Pilih Nama Siswa</label>
              <?php if ($isLockStudent): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="disc-student-filter" onchange="handleTopStudentFilterChange()" <?= $isLockStudent ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[210px] max-w-[260px]">
              <?php if (!$isLockStudent): ?>
                <option value="ALL">Semua Siswa</option>
              <?php endif; ?>
            </select>
          </div>

          <?php if ($discSection === 'point'): ?>
            <button type="button" onclick="exportPointsCsv()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="download" class="w-3.5 h-3.5"></i>
              Unduh CSV Point
            </button>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- 4-Column Summary Strip -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-gradient-to-br from-rose-50/90 via-white to-red-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-red-500 to-rose-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-rose-700">Total Pelanggaran</div>
        <div id="kpi-total-violations" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $initTotalViolations ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-amber-800">Belum Ditindak</div>
        <div id="kpi-pending-followup" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $initPendingFollowUp ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-emerald-800">Ditangani / Selesai</div>
        <div id="kpi-handled-followup" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $initHandledFollowUp ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-indigo-800">Total Point Tercatat</div>
        <div id="kpi-total-points" class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $initTotalPoints ?></div>
      </div>
    </div>
  </div>

  <?php if ($discSection === 'catat'): ?>
    <?php if ($role === 'guru'): ?>
      <!-- Form Catat Pelanggaran Siswa (Pilih Kelas Tingkat dulu baru Pilih Kelas) -->
      <form id="disc-rec-form" class="bg-white border border-red-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-red-500 via-orange-500 to-amber-500"></div>
        <div class="p-6 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <div>
              <div class="flex items-center gap-2.5">
                <span class="p-2 rounded-lg bg-red-100 text-red-700 shrink-0">
                  <i data-lucide="shield-alert" class="w-4 h-4"></i>
                </span>
                <h3 class="text-base font-semibold text-slate-900">Formulir Catat Pelanggaran Siswa</h3>
              </div>
              <p class="text-xs text-slate-500 mt-1">
                Pilih kelas tingkat terlebih dahulu baru pilih kelas dan siswa; poin akan otomatis terakumulasi di Data Point dan masuk ke Rekap serta Tindak Lanjut.
              </p>
            </div>
            <a href="index.php?menu=kedisiplinan-kategori" class="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap px-2 py-1">
              Kelola Kategori →
            </a>
          </div>

          <div id="rec-form-error" class="hidden text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3"></div>
          <div id="rec-form-notice" class="hidden text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2"></div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div>
              <label for="rec-date" class="block text-xs font-semibold text-slate-700 mb-1.5">Tanggal Kejadian</label>
              <input id="rec-date" type="date" required value="<?= e($todayIso) ?>" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>
            <div>
              <label for="rec-grade" class="block text-xs font-semibold text-slate-700 mb-1.5">
                <span class="inline-flex items-center gap-1.5">
                  <span>1. Pilih Kelas Tingkat</span>
                  <?php if ($isLockClass): ?>
                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                      <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                    </span>
                  <?php endif; ?>
                </span>
              </label>
              <select id="rec-grade" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500">
                <?php if ($isLockClass): ?>
                  <option value="<?= e($preferredGradeLevel) ?>" selected><?= e($preferredGradeLevel) ?></option>
                <?php else: ?>
                  <option value="">-- Pilih Kelas Tingkat --</option>
                  <?php foreach ($gradeLevels as $gl): ?>
                    <option value="<?= e($gl) ?>"><?= e($gl) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
            </div>
            <div>
              <label for="rec-class" class="block text-xs font-semibold text-slate-700 mb-1.5">
                <span class="inline-flex items-center gap-1.5">
                  <span>2. Pilih Kelas</span>
                  <?php if ($isLockClass): ?>
                    <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                      <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                    </span>
                  <?php endif; ?>
                </span>
              </label>
              <select id="rec-class" disabled class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500">
                <?php if ($isLockClass && $hasPreferredClass): ?>
                  <option value="<?= e($preferredClassId) ?>" selected><?= e($discClassMap[$preferredClassId]['name'] ?? 'Kelas') ?></option>
                <?php else: ?>
                  <option value="">-- Pilih Kelas Tingkat Dulu --</option>
                <?php endif; ?>
              </select>
            </div>
            <div>
              <label for="rec-student" class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Siswa</label>
              <select id="rec-student" disabled class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-50 disabled:text-slate-400 disabled:opacity-75 focus:outline-none focus:ring-2 focus:ring-red-500">
                <option value="">-- Pilih Kelas Dulu --</option>
              </select>
            </div>
            <div>
              <label for="rec-points" class="flex items-center gap-1 text-xs font-semibold text-slate-700 mb-1.5">
                <span>Point Pelanggaran</span>
                <i data-lucide="lock" class="w-3 h-3 text-slate-400"></i>
              </label>
              <div class="relative">
                <input id="rec-points" type="text" readonly disabled aria-readonly="true" value="0" class="w-full px-3 py-2 pr-10 text-sm font-mono tabular-nums font-bold text-rose-700 bg-slate-100 border border-slate-300 rounded-lg cursor-not-allowed select-none">
                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-500">pt</span>
              </div>
              <p class="text-[11px] text-slate-500 mt-1">Total otomatis (tidak bisa diedit)</p>
            </div>
          </div>

          <div class="space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <label class="block text-xs font-semibold text-slate-700">
                Jenis Pelanggaran <span class="font-normal text-slate-500">(Bisa pilih lebih dari satu)</span>
              </label>
              <div class="flex flex-wrap items-center gap-2">
                <span id="rec-selected-summary" class="px-2.5 py-1 text-xs font-semibold rounded-md font-mono tabular-nums bg-slate-100 text-slate-600 border border-slate-200">
                  0 dipilih · Total +0 pt
                </span>
                <button type="button" id="rec-reset-rules-btn" onclick="resetSelectedRuleIds()" class="hidden px-2.5 py-1 text-xs font-semibold text-slate-600 hover:text-rose-700 bg-white hover:bg-rose-50 border border-slate-200 rounded-md transition-colors cursor-pointer">
                  Reset Pilihan
                </button>
              </div>
            </div>

            <div class="border border-slate-300 rounded-xl bg-slate-50/70 overflow-hidden">
              <div class="px-3 py-2.5 bg-white border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div class="inline-flex flex-wrap items-center gap-1 p-0.5 bg-slate-100 rounded-lg">
                  <?php foreach (['ALL' => 'Semua', 'Ringan' => 'Ringan', 'Sedang' => 'Sedang', 'Berat' => 'Berat'] as $pck => $pcl): ?>
                    <button type="button" data-picker-cat="<?= e($pck) ?>" onclick="setRulePickerCategory('<?= e($pck) ?>')" class="rec-picker-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer <?= $pck === 'ALL' ? 'bg-red-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-white' ?>">
                      <?= e($pcl) ?>
                    </button>
                  <?php endforeach; ?>
                </div>
                <div class="relative w-full sm:w-64">
                  <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input id="rec-rule-search" type="text" oninput="renderRulePickerList()" placeholder="Cari jenis pelanggaran..." class="w-full pl-8 pr-3 py-1 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-red-500">
                </div>
              </div>
              <div id="rec-rule-picker-list" class="max-h-64 overflow-y-auto p-2.5 grid grid-cols-1 md:grid-cols-2 gap-2"></div>
            </div>

            <div id="rec-selected-tags" class="hidden flex flex-wrap items-center gap-1.5 pt-0.5"></div>
          </div>

          <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
            <div class="lg:col-span-4">
              <label for="rec-reporter" class="block text-xs font-semibold text-slate-700 mb-1.5">Guru Pelapor</label>
              <input id="rec-reporter" type="text" placeholder="Kosongkan untuk memakai Wali Kelas" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>
            <div class="lg:col-span-5">
              <label for="rec-desc" class="block text-xs font-semibold text-slate-700 mb-1.5">Kronologi / Catatan Kejadian</label>
              <input id="rec-desc" type="text" placeholder="Jelaskan waktu, tempat, atau detail singkat kejadian..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500">
            </div>
            <div class="lg:col-span-3">
              <button type="submit" id="rec-submit-btn" disabled class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span id="rec-submit-label">Simpan Pelanggaran</span>
              </button>
            </div>
          </div>
        </div>
      </form>
    <?php else: ?>
      <div class="bg-amber-50 border border-amber-200 rounded-2xl p-5 text-sm text-amber-900">
        Fitur pencatatan pelanggaran baru hanya tersedia untuk akun Pengajar / Admin.
      </div>
    <?php endif; ?>
  <!-- SECTION 0: KATEGORI PELANGGARAN -->
  <?php elseif ($discSection === 'kategori'): ?>
    <div class="space-y-6">
      <!-- 3-Column Ringkasan Kategori -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <?php
        $catCards = [
            'Ringan' => ['card' => 'from-sky-50/90 via-white to-blue-50/60 border-sky-200/80', 'bar' => 'from-sky-500 to-blue-500', 'title' => 'text-sky-800', 'accent' => 'text-sky-700'],
            'Sedang' => ['card' => 'from-amber-50/90 via-white to-orange-50/60 border-amber-200/80', 'bar' => 'from-amber-500 to-orange-500', 'title' => 'text-amber-800', 'accent' => 'text-amber-700'],
            'Berat' => ['card' => 'from-rose-50/90 via-white to-red-50/60 border-rose-200/80', 'bar' => 'from-rose-500 to-red-600', 'title' => 'text-rose-800', 'accent' => 'text-rose-700'],
        ];
        foreach ($catCards as $catName => $st):
            $rulesInCat = array_values(array_filter($rules, static fn (array $r): bool => ($r['category'] ?? '') === $catName));
            $incInCat = count(array_filter($records, static fn (array $d): bool => ($d['category'] ?? '') === $catName && ($d['followUpStatus'] ?? '') !== 'Selesai'));
            $ptsArr = array_map(static fn (array $r): int => (int)($r['points'] ?? 0), $rulesInCat);
            $minPt = count($ptsArr) > 0 ? min($ptsArr) : 0;
            $maxPt = count($ptsArr) > 0 ? max($ptsArr) : 0;
        ?>
          <div class="bg-gradient-to-br <?= $st['card'] ?> border rounded-2xl overflow-hidden shadow-xs">
            <div class="h-1.5 bg-gradient-to-r <?= $st['bar'] ?>"></div>
            <div class="p-5 flex items-start justify-between gap-3">
              <div>
                <div class="text-xs font-bold uppercase tracking-wide <?= $st['title'] ?>">Kategori <?= e($catName) ?></div>
                <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($rulesInCat) ?> jenis</div>
                <div class="text-xs text-slate-500 mt-1 font-mono tabular-nums">Rentang Bobot: <?= $minPt ?>–<?= $maxPt ?> pt</div>
              </div>
              <div class="text-xs font-semibold font-mono tabular-nums <?= $st['accent'] ?>"><?= $incInCat ?> kasus</div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Master Daftar Kategori & Jenis Pelanggaran -->
      <div class="bg-white border border-fuchsia-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-fuchsia-500 via-rose-500 to-amber-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 border-b border-fuchsia-100 flex flex-col gap-3">
          <div>
            <h3 class="text-base font-semibold text-slate-900">Master Kategori &amp; Jenis Pelanggaran Tata Tertib</h3>
            <p id="rules-subtitle" class="text-xs text-slate-500 mt-0.5">
              Menampilkan <?= count($rules) ?> dari <?= count($rules) ?> aturan pelanggaran yang digunakan saat pencatatan.
            </p>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-fuchsia-100 rounded-lg self-start">
              <?php foreach (['ALL' => 'Semua Kategori', 'Ringan' => 'Ringan', 'Sedang' => 'Sedang', 'Berat' => 'Berat'] as $ck => $cl): ?>
                <button type="button" data-rule-cat="<?= e($ck) ?>" onclick="setRuleCategoryFilter('<?= e($ck) ?>')" class="rule-cat-tab px-3 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer <?= $ck === 'ALL' ? 'bg-gradient-to-r from-fuchsia-600 to-rose-600 text-white shadow-xs' : 'text-slate-600 hover:bg-fuchsia-50' ?>">
                  <?= e($cl) ?>
                </button>
              <?php endforeach; ?>
            </div>

            <?php if ($role === 'guru'): ?>
              <div class="flex flex-wrap items-center gap-2">
                <button type="button" onclick="downloadRuleTemplate()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
                  <i data-lucide="download" class="w-3.5 h-3.5 text-emerald-700"></i>
                  Template Excel
                </button>
                <label id="rule-excel-label" for="rule-excel-input" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
                  <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-indigo-700"></i>
                  <span id="rule-excel-label-text">Impor Excel</span>
                  <input id="rule-excel-input" type="file" accept=".xlsx,.xls,.csv" onchange="handleImportRulesExcel(this)" class="sr-only">
                </label>
                <button type="button" onclick="openInlineRuleForm()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-fuchsia-600 to-rose-600 hover:from-fuchsia-700 hover:to-rose-700 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer">
                  <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                  Tambah Jenis Pelanggaran
                </button>
                <?php if ($isAdmin): ?>
                  <button type="button" onclick="toggleDeleteAllRulesBanner(true)" <?= count($rules) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    Hapus Semua
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div id="rule-import-notice" class="hidden px-6 py-3 border-b text-xs font-medium flex items-center justify-between gap-3">
          <span id="rule-import-notice-text"></span>
          <button type="button" onclick="document.getElementById('rule-import-notice').classList.add('hidden')" class="opacity-70 hover:opacity-100 cursor-pointer shrink-0">
            <i data-lucide="x" class="w-3.5 h-3.5"></i>
          </button>
        </div>

        <?php if ($isAdmin): ?>
          <div id="confirm-delete-all-rules-banner" class="hidden px-6 py-3.5 bg-rose-50 border-b border-rose-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="text-xs text-rose-900">
              <span class="font-bold">Konfirmasi Hapus Semua Kategori Pelanggaran: </span>
              Seluruh <?= count($rules) ?> aturan kategori pelanggaran akan dipindahkan ke Arsip Data Terhapus dan dapat dipulihkan kembali.
            </div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" onclick="toggleDeleteAllRulesBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
              <button type="button" id="btn-confirm-delete-all-rules" onclick="executeDeleteAllRules()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
              </button>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($role === 'guru'): ?>
          <form id="inline-rule-form" class="hidden p-6 bg-fuchsia-50/40 border-b border-fuchsia-100 space-y-4">
            <div id="inline-rule-form-title" class="text-sm font-bold text-slate-900">Tambah Kategori &amp; Aturan Pelanggaran Baru</div>
            <input type="hidden" id="rule-id">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
              <div class="lg:col-span-2">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kode</label>
                <input id="rule-code" type="text" required class="w-full px-3 py-1.5 text-sm font-mono border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500">
              </div>
              <div class="lg:col-span-5">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Pelanggaran</label>
                <input id="rule-name" type="text" required placeholder="Misal: Tidak membawa buku pelajaran wajib" class="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500">
              </div>
              <div class="lg:col-span-3">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori</label>
                <select id="rule-cat" class="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500">
                  <option value="Ringan">Ringan</option>
                  <option value="Sedang">Sedang</option>
                  <option value="Berat">Berat</option>
                </select>
              </div>
              <div class="lg:col-span-2">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Bobot Point</label>
                <input id="rule-pts" type="number" min="0" max="100" required value="5" class="w-full px-3 py-1.5 text-sm font-mono border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500">
              </div>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
              <div class="flex-1">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Pedoman Tindak Lanjut / Sanksi</label>
                <input id="rule-guide" type="text" placeholder="Misal: Teguran lisan & catatan wali kelas" class="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500">
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <button type="button" onclick="closeInlineRuleForm()" class="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer">Batal</button>
                <button type="submit" id="rule-submit-btn" class="px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-fuchsia-600 to-rose-600 hover:from-fuchsia-700 hover:to-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">Simpan Aturan</button>
              </div>
            </div>
          </form>
        <?php endif; ?>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-fuchsia-100 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
                <th class="py-3 px-6 w-20">Kode</th>
                <th class="py-3 px-4">Kategori</th>
                <th class="py-3 px-4">Jenis Pelanggaran</th>
                <th class="py-3 px-4 text-right">Bobot Point</th>
                <th class="py-3 px-4">Pedoman Tindak Lanjut</th>
                <?php if ($role === 'guru'): ?><th class="py-3 px-6 text-right">Aksi</th><?php endif; ?>
              </tr>
            </thead>
            <tbody id="rules-tbody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>
    </div>

  <!-- SECTION 1: REKAP PELANGGARAN HARIAN -->
  <?php elseif ($discSection === 'harian'): ?>
    <div class="bg-white border border-red-100 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500"></div>
      <div class="px-6 py-4 bg-gradient-to-r from-red-50/70 via-white to-orange-50/50 border-b border-red-100 flex flex-col gap-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 id="recap-title" class="text-base font-semibold text-slate-900">Rekap Pelanggaran Harian</h3>
            <p id="recap-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($role === 'guru'): ?>
              <a href="index.php?menu=kedisiplinan-catat" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                Catat Pelanggaran
              </a>
            <?php endif; ?>
            <button type="button" onclick="exportViolationsExcel('harian')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-700"></i>
              Unduh Excel
            </button>
            <?php if ($isAdmin): ?>
              <button type="button" onclick="toggleDeleteAllRecordsBanner(true)" <?= count($records) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                Hapus Semua
              </button>
            <?php endif; ?>
            <a href="index.php?menu=kedisiplinan-kategori" class="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap px-2 py-1">
              Kelola Kategori →
            </a>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
          <div id="ctrl-harian" class="flex items-center gap-1.5">
            <input type="date" id="recap-daily-date" oninput="renderDisciplineSection()" class="px-2.5 py-1 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-red-500">
            <button type="button" onclick="setDailyDateToday()" class="px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg cursor-pointer whitespace-nowrap">Hari Ini</button>
            <button type="button" id="btn-daily-all" onclick="clearDailyDate()" class="hidden px-2.5 py-1 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer whitespace-nowrap">Semua</button>
          </div>

          <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-red-100 rounded-lg">
            <?php foreach (['ALL' => 'Semua', 'Ringan' => 'Ringan', 'Sedang' => 'Sedang', 'Berat' => 'Berat'] as $ck => $cl): ?>
              <button type="button" data-pel-cat="<?= e($ck) ?>" onclick="setPelCategoryFilter('<?= e($ck) ?>')" class="pel-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer <?= $ck === 'ALL' ? 'bg-rose-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-red-50' ?>"><?= e($cl) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <?php if ($isAdmin): ?>
        <div id="confirm-delete-all-records-banner" class="hidden px-6 py-3.5 bg-rose-50 border-b border-rose-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div class="text-xs text-rose-900">
            <span class="font-bold">Konfirmasi Hapus Semua Daftar Pelanggaran: </span>
            Seluruh <?= count($records) ?> catatan pelanggaran kedisiplinan siswa akan dipindahkan ke Arsip Data Terhapus dan poin siswa akan dihitung ulang.
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="toggleDeleteAllRecordsBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
            <button type="button" id="btn-confirm-delete-all-records" onclick="executeDeleteAllRecords()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
            </button>
          </div>
        </div>
      <?php endif; ?>

      <div id="recap-table-container" class="overflow-x-auto"></div>
    </div>

  <!-- SECTION 2: REKAP PELANGGARAN BULANAN -->
  <?php elseif ($discSection === 'bulanan'): ?>
    <div class="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-orange-500 via-amber-500 to-rose-500"></div>
      <div class="px-6 py-4 bg-gradient-to-r from-orange-50/70 via-white to-amber-50/50 border-b border-orange-100 flex flex-col gap-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 id="recap-title" class="text-base font-semibold text-slate-900">Rekap Pelanggaran Bulanan</h3>
            <p id="recap-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($role === 'guru'): ?>
              <a href="index.php?menu=kedisiplinan-catat" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                Catat Pelanggaran
              </a>
            <?php endif; ?>
            <button type="button" onclick="exportViolationsExcel('bulanan')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-700"></i>
              Unduh Excel
            </button>
            <a href="index.php?menu=kedisiplinan-kategori" class="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap px-2 py-1">
              Kelola Kategori →
            </a>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
          <div id="ctrl-bulanan" class="flex items-center gap-2">
            <label for="recap-month" class="text-xs font-semibold text-slate-600">Pilih Bulan:</label>
            <input type="month" id="recap-month" value="<?= e(substr($todayIso, 0, 7)) ?>" oninput="renderDisciplineSection()" class="px-2.5 py-1 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-orange-500">
          </div>

          <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-orange-100 rounded-lg">
            <?php foreach (['ALL' => 'Semua', 'Ringan' => 'Ringan', 'Sedang' => 'Sedang', 'Berat' => 'Berat'] as $ck => $cl): ?>
              <button type="button" data-pel-cat="<?= e($ck) ?>" onclick="setPelCategoryFilter('<?= e($ck) ?>')" class="pel-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer <?= $ck === 'ALL' ? 'bg-orange-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-orange-50' ?>"><?= e($cl) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div id="recap-table-container" class="overflow-x-auto"></div>
    </div>

  <!-- SECTION 3: REKAP PELANGGARAN TAHUNAN -->
  <?php elseif ($discSection === 'tahunan'): ?>
    <div class="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500"></div>
      <div class="px-6 py-4 bg-gradient-to-r from-amber-50/70 via-white to-rose-50/50 border-b border-amber-100 flex flex-col gap-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h3 id="recap-title" class="text-base font-semibold text-slate-900">Rekap Pelanggaran Tahunan</h3>
            <p id="recap-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <?php if ($role === 'guru'): ?>
              <a href="index.php?menu=kedisiplinan-catat" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                Catat Pelanggaran
              </a>
            <?php endif; ?>
            <button type="button" onclick="exportViolationsExcel('tahunan')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer">
              <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-700"></i>
              Unduh Excel
            </button>
            <a href="index.php?menu=kedisiplinan-kategori" class="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap px-2 py-1">
              Kelola Kategori →
            </a>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
          <div id="ctrl-tahunan" class="flex flex-wrap items-center gap-1.5">
            <select id="recap-year" onchange="renderDisciplineSection()" class="px-2.5 py-1 text-xs font-mono font-semibold border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500"></select>
            <select id="recap-year-period" onchange="renderDisciplineSection()" class="px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500">
              <option value="all">Semua (Jan–Des)</option>
              <option value="sem1">Semester 1 (Jul–Des)</option>
              <option value="sem2">Semester 2 (Jan–Jun)</option>
            </select>
          </div>

          <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-amber-100 rounded-lg">
            <?php foreach (['ALL' => 'Semua', 'Ringan' => 'Ringan', 'Sedang' => 'Sedang', 'Berat' => 'Berat'] as $ck => $cl): ?>
              <button type="button" data-pel-cat="<?= e($ck) ?>" onclick="setPelCategoryFilter('<?= e($ck) ?>')" class="pel-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer <?= $ck === 'ALL' ? 'bg-amber-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-amber-50' ?>"><?= e($cl) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div id="recap-table-container" class="overflow-x-auto"></div>
    </div>

  <!-- SECTION 2: TINDAK LANJUT -->
  <?php elseif ($discSection === 'tindak-lanjut'): ?>
    <div class="space-y-2.5">
      <div class="bg-white border border-amber-100 rounded-xl p-3 sm:px-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 shadow-xs">
        <div>
          <h3 class="text-sm sm:text-base font-semibold text-slate-900">Daftar Tindak Lanjut Pembinaan Siswa</h3>
          <p id="followup-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
        </div>
        <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-amber-50/70 rounded-lg self-start sm:self-auto">
          <?php foreach (['ALL' => 'Semua (' . count($records) . ')', 'Belum Ditindak' => 'Belum Ditindak', 'Dalam Pembinaan' => 'Dalam Pembinaan', 'Selesai' => 'Selesai'] as $fk => $fl): ?>
            <button type="button" data-fu-status="<?= e($fk) ?>" onclick="setFollowUpFilter('<?= e($fk) ?>')" class="fu-filter-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $fk === 'ALL' ? 'bg-gradient-to-r from-amber-500 to-orange-500 text-white shadow-xs' : 'text-amber-950 hover:bg-white/80' ?>"><?= e($fl) ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <div id="followup-cards-list" class="space-y-2.5"></div>
    </div>

  <!-- SECTION 3: DATA POINT -->
  <?php elseif ($discSection === 'point'): ?>
    <div class="space-y-6">
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-gradient-to-br from-emerald-50/80 via-white to-teal-50/50 border border-emerald-200 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="p-4">
            <div class="text-xs font-mono font-bold text-emerald-800">0 – 15 Poin</div>
            <div class="text-xs font-semibold text-slate-800 mt-1">Baik / Pembinaan Ringan</div>
            <div class="text-xs text-slate-500 mt-0.5">Teguran lisan &amp; pengingat</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-sky-50/80 via-white to-blue-50/50 border border-sky-200 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1 bg-gradient-to-r from-sky-500 to-blue-500"></div>
          <div class="p-4">
            <div class="text-xs font-mono font-bold text-sky-800">16 – 40 Poin</div>
            <div class="text-xs font-semibold text-slate-800 mt-1">Pembinaan Wali Kelas</div>
            <div class="text-xs text-slate-500 mt-0.5">Komitmen tertulis &amp; pantauan</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-amber-50/80 via-white to-orange-50/50 border border-amber-200 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1 bg-gradient-to-r from-amber-500 to-orange-500"></div>
          <div class="p-4">
            <div class="text-xs font-mono font-bold text-amber-800">41 – 75 Poin</div>
            <div class="text-xs font-semibold text-slate-800 mt-1">Konseling BK &amp; SP</div>
            <div class="text-xs text-slate-500 mt-0.5">Surat peringatan &amp; pemberitahuan wali</div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-rose-50/80 via-white to-red-50/50 border border-rose-200 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1 bg-gradient-to-r from-rose-500 to-red-500"></div>
          <div class="p-4">
            <div class="text-xs font-mono font-bold text-rose-800">&gt; 75 Poin</div>
            <div class="text-xs font-semibold text-slate-800 mt-1">Panggilan Orang Tua</div>
            <div class="text-xs text-slate-500 mt-0.5">Pembinaan khusus &amp; sanksi berat</div>
          </div>
        </div>
      </div>

      <div class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
        <div class="h-1.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-rose-500"></div>
        <div class="px-6 py-4 bg-gradient-to-r from-indigo-50/70 via-white to-violet-50/50 border-b border-indigo-100">
          <h3 class="text-base font-semibold text-slate-900">Rekap Akumulasi Point Kedisiplinan Siswa</h3>
          <p id="points-subtitle" class="text-xs text-slate-500 mt-0.5"></p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/80 via-white to-violet-50/50 text-left text-xs font-semibold text-indigo-950">
                <th class="py-3 px-6 w-14">No</th>
                <th class="py-3 px-4">NIS</th>
                <th class="py-3 px-4">NISN</th>
                <th class="py-3 px-4">Nama Siswa</th>
                <th class="py-3 px-4">Kelas</th>
                <th class="py-3 px-4 text-right text-sky-700">Ringan</th>
                <th class="py-3 px-4 text-right text-amber-700">Sedang</th>
                <th class="py-3 px-4 text-right text-rose-700">Berat</th>
                <th class="py-3 px-4 text-right">Jml Kasus</th>
                <th class="py-3 px-4 text-right text-indigo-900">Total Point</th>
                <th class="py-3 px-6">Status Pembinaan</th>
              </tr>
            </thead>
            <tbody id="points-tbody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- Modal Detail Baca Kelengkapan Pelanggaran (Harian) -->
<div id="disc-read-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4" onclick="closeReadViolationModal()">
  <div role="dialog" aria-modal="true" aria-labelledby="disc-read-modal-title" class="w-full max-w-xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden" onclick="event.stopPropagation()">
    <div class="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-indigo-500"></div>
    <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
      <div>
        <h3 id="disc-read-modal-title" class="text-base font-bold text-slate-900">Detail Catatan Pelanggaran</h3>
        <p id="disc-read-modal-meta" class="text-xs text-slate-500 mt-0.5"></p>
      </div>
      <button type="button" onclick="closeReadViolationModal()" aria-label="Tutup detail pelanggaran" class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>
    <div id="disc-read-modal-body" class="p-6 space-y-4 max-h-[75vh] overflow-y-auto text-sm"></div>
    <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
      <a href="index.php?menu=kedisiplinan-tindak-lanjut" class="px-3.5 py-2 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors whitespace-nowrap">Kelola Tindak Lanjut</a>
      <button type="button" onclick="closeReadViolationModal()" class="px-4 py-2 text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition-colors cursor-pointer whitespace-nowrap">Tutup</button>
    </div>
  </div>
</div>

<!-- Modal Detail Baca Rincian Pelanggaran (Bulanan) -->
<div id="disc-summary-read-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4" onclick="closeReadMonthlyModal()">
  <div role="dialog" aria-modal="true" aria-labelledby="disc-summary-read-modal-title" class="w-full max-w-2xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden" onclick="event.stopPropagation()">
    <div class="h-1.5 bg-gradient-to-r from-orange-500 via-amber-500 to-rose-500"></div>
    <div class="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
      <div>
        <h3 id="disc-summary-read-modal-title" class="text-base font-bold text-slate-900">Rincian Pelanggaran Bulanan</h3>
        <p id="disc-summary-read-modal-meta" class="text-xs text-slate-500 mt-0.5"></p>
      </div>
      <button type="button" onclick="closeReadMonthlyModal()" aria-label="Tutup rincian pelanggaran" class="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>
    <div id="disc-summary-read-modal-body" class="p-6 space-y-3 max-h-[70vh] overflow-y-auto"></div>
    <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
      <a href="index.php?menu=kedisiplinan-tindak-lanjut" class="px-3.5 py-2 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors whitespace-nowrap">Kelola Tindak Lanjut</a>
      <button type="button" onclick="closeReadMonthlyModal()" class="px-4 py-2 text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition-colors cursor-pointer whitespace-nowrap">Tutup</button>
    </div>
  </div>
</div>

<script>
const DISC_SECTION = <?= json_encode($discSection) ?>;
const DISC_ROLE = <?= json_encode($role) ?>;
const DISC_IS_ADMIN = <?= json_encode($isAdmin) ?>;
const DISC_TODAY = <?= json_encode($todayIso) ?>;
const DISC_USER_NAME = <?= json_encode($user['name'] ?? '') ?>;
const DISC_CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
const DISC_STUDENTS = <?= json_encode($students, JSON_UNESCAPED_UNICODE) ?>;
const DISC_RULES = <?= json_encode($rules, JSON_UNESCAPED_UNICODE) ?>;
const DISC_RECORDS = <?= json_encode($records, JSON_UNESCAPED_UNICODE) ?>;
const DISC_DEFAULT_GRADE = <?= json_encode($preferredGradeLevel, JSON_UNESCAPED_UNICODE) ?>;
const DISC_DEFAULT_CLASS_ID = <?= json_encode($hasPreferredClass ? $preferredClassId : 'ALL', JSON_UNESCAPED_UNICODE) ?>;
const DISC_DEFAULT_STUDENT_ID = <?= json_encode($hasPreferredStudent ? $preferredStudentId : 'ALL', JSON_UNESCAPED_UNICODE) ?>;
const DISC_LOCK_CLASS = <?= $isLockClass ? 'true' : 'false' ?>;
const DISC_LOCK_STUDENT = <?= $isLockStudent ? 'true' : 'false' ?>;
const DISC_EVIDENCE_DRIVE_FOLDER_ID = <?= json_encode($evidenceDriveFolderId, JSON_UNESCAPED_UNICODE) ?>;
const DISC_HAS_EVIDENCE_DRIVE_CONFIG = <?= $hasEvidenceDriveConfig ? 'true' : 'false' ?>;

const INDONESIAN_MONTHS = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
const QUICK_ACTIONS = [
  'Teguran lisan & komitmen tertulis',
  'Pembinaan khusus oleh Wali Kelas',
  'Konseling lanjutan dengan Guru BK',
  'Surat Peringatan (SP) & pemberitahuan orang tua',
  'Pemanggilan orang tua / wali siswa ke sekolah'
];

let ruleCategoryFilter = 'ALL';
let pelCategoryFilter = 'ALL';
let followUpFilter = 'ALL';
let confirmDeleteRuleId = null;
let confirmDeleteRecordId = null;
let activeFollowUpId = null;
let uploadingEvidenceId = null;
let currentMonthlySummaryRows = [];
const followUpDrafts = {};
const evidenceUploadErrors = {};

function escDisc(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function sanitizeDriveHref(url) {
  const s = String(url ?? '').trim();
  return /^https?:\/\//i.test(s) ? s : '#';
}

function formatAttachmentSize(bytes) {
  const n = Number(bytes) || 0;
  if (n <= 0) return '';
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

function dedupeDisciplineAttachments(items) {
  const seen = new Set();
  const out = [];
  (items || []).forEach((item) => {
    const list = Array.isArray(item?.followUpAttachments) ? item.followUpAttachments : [];
    list.forEach((att) => {
      if (!att || (!att.driveUrl && !att.name)) return;
      const key = String(att.driveFileId || att.id || att.driveUrl || att.name).trim();
      if (!key || seen.has(key)) return;
      seen.add(key);
      out.push(att);
    });
  });
  return out;
}

function readFileAsBase64(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      const result = typeof reader.result === 'string' ? reader.result : '';
      const commaIdx = result.indexOf(',');
      if (commaIdx === -1) {
        reject(new Error(`Gagal membaca isi file "${file.name}".`));
        return;
      }
      resolve(result.slice(commaIdx + 1));
    };
    reader.onerror = () => reject(new Error(`Gagal membaca file "${file.name}".`));
    reader.readAsDataURL(file);
  });
}

function truncateText(text, maxLength) {
  const trimmed = String(text ?? '').trim();
  if (trimmed.length <= maxLength) return trimmed;
  return `${trimmed.slice(0, maxLength).trimEnd()}...`;
}

function formatMonthLabel(ym) {
  const [yStr, mStr] = String(ym || '').split('-');
  const y = Number(yStr), m = Number(mStr);
  if (!y || !m || m < 1 || m > 12) return ym;
  return `${INDONESIAN_MONTHS[m - 1]} ${y}`;
}

function getPointGuidance(points) {
  if (points === 0) return { label: 'Bersih / Baik', textClass: 'text-emerald-700' };
  if (points <= 15) return { label: 'Pembinaan Ringan', textClass: 'text-sky-700' };
  if (points <= 40) return { label: 'Pembinaan Wali Kelas', textClass: 'text-amber-700' };
  if (points <= 75) return { label: 'Konseling BK & SP', textClass: 'text-orange-700' };
  return { label: 'Panggilan Orang Tua / Berat', textClass: 'text-rose-700' };
}

function findClass(cid) {
  return DISC_CLASSES.find((c) => c.id === cid);
}
function findStudent(sid) {
  return DISC_STUDENTS.find((s) => s.id === sid);
}

function getAllowedTopClassIds() {
  if (DISC_SECTION === 'kategori' || DISC_SECTION === 'catat') return null;
  const g = document.getElementById('disc-grade-filter')?.value || 'ALL';
  const c = document.getElementById('disc-class-filter')?.value || 'ALL';
  if (c !== 'ALL') return new Set([c]);
  if (g !== 'ALL') {
    return new Set(DISC_CLASSES.filter((x) => (String(x.gradeLevel || '').trim() || 'Lainnya') === g).map((x) => x.id));
  }
  return null;
}

function populateTopStudentFilter(preserveValue = false, preferredId = null) {
  const sEl = document.getElementById('disc-student-filter');
  if (!sEl) return;
  const prevVal = preferredId !== null ? preferredId : (preserveValue ? (sEl.value || 'ALL') : 'ALL');
  const allowed = getAllowedTopClassIds();
  const cVal = document.getElementById('disc-class-filter')?.value || 'ALL';
  const recordStudentIds = new Set(DISC_RECORDS.map((r) => r.studentId));
  let list = DISC_STUDENTS.filter((s) => {
    if (allowed && !allowed.has(s.classId)) return false;
    return s.status === 'Aktif' || recordStudentIds.has(s.id);
  }).sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'id'));

  if (DISC_LOCK_STUDENT && DISC_DEFAULT_STUDENT_ID !== 'ALL') {
    const lockedOnly = list.filter((s) => s.id === DISC_DEFAULT_STUDENT_ID);
    if (lockedOnly.length > 0) list = lockedOnly;
  }

  const allOpt = (DISC_LOCK_STUDENT && DISC_DEFAULT_STUDENT_ID !== 'ALL') ? '' : '<option value="ALL">Semua Siswa</option>';
  sEl.innerHTML = allOpt + list.map((s) => {
    const clsName = findClass(s.classId)?.name || '';
    const label = `${s.name}${cVal === 'ALL' && clsName ? ' — ' + clsName : ''}${s.nis ? ' (' + s.nis + ')' : ''}`;
    return `<option value="${escDisc(s.id)}">${escDisc(label)}</option>`;
  }).join('');

  if (DISC_LOCK_STUDENT && DISC_DEFAULT_STUDENT_ID !== 'ALL') {
    sEl.value = DISC_DEFAULT_STUDENT_ID;
    sEl.disabled = true;
  } else {
    sEl.disabled = list.length === 0;
    sEl.value = (prevVal !== 'ALL' && list.some((s) => s.id === prevVal)) ? prevVal : 'ALL';
  }
}

function populateTopClassFilter(preferredClassId = 'ALL') {
  const gEl = document.getElementById('disc-grade-filter');
  const cEl = document.getElementById('disc-class-filter');
  if (!gEl || !cEl) return;
  if (DISC_LOCK_CLASS && DISC_DEFAULT_CLASS_ID !== 'ALL') {
    const lockedCls = findClass(DISC_DEFAULT_CLASS_ID);
    cEl.innerHTML = lockedCls
      ? `<option value="${escDisc(lockedCls.id)}">${escDisc(lockedCls.name)}</option>`
      : '<option value="ALL">Semua Kelas</option>';
    cEl.value = DISC_DEFAULT_CLASS_ID;
    cEl.disabled = true;
    return;
  }
  const g = gEl.value;
  const list = g === 'ALL' ? DISC_CLASSES : DISC_CLASSES.filter((x) => (String(x.gradeLevel || '').trim() || 'Lainnya') === g);
  const allLabel = g === 'ALL' ? 'Semua Kelas' : `Semua Kelas (${g})`;
  cEl.innerHTML = `<option value="ALL">${escDisc(allLabel)}</option>` +
    list.map((x) => `<option value="${escDisc(x.id)}">${escDisc(x.name)}</option>`).join('');
  cEl.disabled = list.length === 0;
  cEl.value = (preferredClassId !== 'ALL' && list.some((x) => x.id === preferredClassId)) ? preferredClassId : 'ALL';
}

function handleTopGradeFilterChange() {
  if (DISC_LOCK_CLASS) return;
  populateTopClassFilter('ALL');
  populateTopStudentFilter(false);
  renderDisciplineSection();
}

function handleTopClassFilterChange() {
  if (DISC_LOCK_CLASS) return;
  populateTopStudentFilter(false);
  renderDisciplineSection();
}

function handleTopStudentFilterChange() {
  if (DISC_LOCK_STUDENT) return;
  renderDisciplineSection();
}

function combineViolationNames(items) {
  const counts = new Map();
  const order = [];
  for (const item of items) {
    const name = String(item.violationName || '').trim();
    if (!name) continue;
    if (!counts.has(name)) {
      counts.set(name, 1);
      order.push(name);
    } else {
      counts.set(name, (counts.get(name) || 1) + 1);
    }
  }
  return order
    .map((name) => {
      const cnt = counts.get(name) || 1;
      return cnt > 1 ? `${name} (${cnt}x)` : name;
    })
    .join(', ');
}

function getHighestCategory(categories) {
  if (categories.includes('Berat')) return 'Berat';
  if (categories.includes('Sedang')) return 'Sedang';
  return 'Ringan';
}

function getMergedDisciplineRecords() {
  const grouped = new Map();
  DISC_RECORDS.forEach((rec) => {
    const stu = findStudent(rec.studentId);
    const cls = findClass(rec.classId);
    const studentName = stu?.name || 'Siswa Dihapus';
    const className = cls?.name || '—';
    const nameNorm = String(stu?.name || rec.studentId || '').trim().toLowerCase();
    const classNorm = String(cls?.name || rec.classId || '').trim().toLowerCase();
    const key = `${nameNorm}__${classNorm}__${rec.date}`;

    const existing = grouped.get(key);
    if (existing) {
      existing.items.push(rec);
    } else {
      grouped.set(key, {
        key,
        date: rec.date,
        classId: rec.classId,
        className,
        studentId: rec.studentId,
        studentName,
        studentNis: stu?.nis || '',
        items: [rec],
      });
    }
  });

  return Array.from(grouped.values()).map((g, idx) => {
    const uniqueCategories = [];
    g.items.forEach((item) => {
      if (item.category && !uniqueCategories.includes(item.category)) {
        uniqueCategories.push(item.category);
      }
    });
    const primaryCategory = getHighestCategory(uniqueCategories);
    const rawPoints = g.items.reduce((sum, item) => sum + Math.max(0, Number(item.points) || 0), 0);
    const activePoints = g.items.reduce((sum, item) => sum + (item.followUpStatus === 'Selesai' ? 0 : Math.max(0, Number(item.points) || 0)), 0);
    const descriptions = Array.from(new Set(g.items.map((item) => String(item.description || '').trim()).filter(Boolean)));
    const reporters = Array.from(new Set(g.items.map((item) => String(item.reportedBy || '').trim()).filter(Boolean)));
    const allSelesai = g.items.every((item) => item.followUpStatus === 'Selesai');
    const allBelum = g.items.every((item) => item.followUpStatus === 'Belum Ditindak');
    const mergedStatus = allSelesai ? 'Selesai' : (allBelum ? 'Belum Ditindak' : 'Dalam Pembinaan');
    const followUpActions = Array.from(new Set(g.items.map((item) => String(item.followUpAction || '').trim()).filter(Boolean)));
    const followUpDates = g.items.map((item) => String(item.followUpDate || '').trim()).filter(Boolean).sort();
    const followUpBys = Array.from(new Set(g.items.map((item) => String(item.followUpBy || '').trim()).filter(Boolean)));

    return {
      id: String(g.items[0]?.id || `merged-${idx}`),
      groupKey: g.key,
      date: g.date,
      classId: g.classId,
      className: g.className,
      studentId: g.studentId,
      studentName: g.studentName,
      studentNis: g.studentNis,
      ruleId: g.items.map((item) => item.ruleId).filter(Boolean).join(','),
      violationName: combineViolationNames(g.items),
      category: primaryCategory,
      categories: uniqueCategories,
      categoryLabel: uniqueCategories.join(', '),
      points: allSelesai ? 0 : activePoints,
      rawPoints,
      isCompleted: allSelesai,
      description: descriptions.join(' · '),
      reportedBy: reporters.join(', ') || 'Guru Piket',
      followUpStatus: mergedStatus,
      followUpAction: followUpActions.join(' · '),
      followUpDate: followUpDates[followUpDates.length - 1] || '',
      followUpBy: followUpBys.join(', '),
      followUpAttachments: dedupeDisciplineAttachments(g.items),
      createdAt: g.items[0]?.createdAt || '',
      recordIds: g.items.map((item) => item.id),
      items: g.items,
    };
  });
}

function getScopedRecords() {
  const allowed = getAllowedTopClassIds();
  const selectedStudentId = document.getElementById('disc-student-filter')?.value || 'ALL';
  const selectedStu = selectedStudentId !== 'ALL' ? findStudent(selectedStudentId) : null;
  const selectedStuNameNorm = selectedStu ? String(selectedStu.name || '').trim().toLowerCase() : '';
  const selectedStuClsNorm = selectedStu ? String(findClass(selectedStu.classId)?.name || '—').trim().toLowerCase() : '';
  const isRecapSec = DISC_SECTION === 'harian' || DISC_SECTION === 'bulanan' || DISC_SECTION === 'tahunan';
  const catFilter = isRecapSec ? pelCategoryFilter : 'ALL';
  return getMergedDisciplineRecords().filter((rec) => {
    if (allowed && !allowed.has(rec.classId)) return false;
    if (catFilter !== 'ALL' && !rec.categories.includes(catFilter)) return false;
    if (DISC_SECTION === 'tindak-lanjut' && followUpFilter !== 'ALL' && rec.followUpStatus !== followUpFilter) {
      return false;
    }
    if (selectedStu) {
      const matchStu =
        rec.studentId === selectedStu.id ||
        (String(rec.studentName || '').trim().toLowerCase() === selectedStuNameNorm &&
          String(rec.className || '').trim().toLowerCase() === selectedStuClsNorm);
      if (!matchStu) return false;
    }
    return true;
  });
}

function updateSummaryStrip() {
  const allowed = getAllowedTopClassIds();
  const mergedAll = getMergedDisciplineRecords();
  const scoped = mergedAll.filter((r) => !allowed || allowed.has(r.classId));
  const activeCount = scoped.filter((r) => !r.isCompleted).length;
  const pending = scoped.filter((r) => r.followUpStatus === 'Belum Ditindak').length;
  const handled = scoped.filter((r) => r.followUpStatus === 'Dalam Pembinaan' || r.followUpStatus === 'Selesai').length;
  const pts = scoped.reduce((acc, r) => acc + (Number(r.points) || 0), 0);

  const elTot = document.getElementById('kpi-total-violations');
  const elPen = document.getElementById('kpi-pending-followup');
  const elHan = document.getElementById('kpi-handled-followup');
  const elPts = document.getElementById('kpi-total-points');
  if (elTot) elTot.textContent = String(activeCount);
  if (elPen) elPen.textContent = String(pending);
  if (elHan) elHan.textContent = String(handled);
  if (elPts) elPts.textContent = String(pts);

  const fuAllTab = document.querySelector('.fu-filter-tab[data-fu-status="ALL"]');
  if (fuAllTab) fuAllTab.textContent = `Semua (${mergedAll.length})`;
}

/* === FORM CATAT PELANGGARAN (2-LANGKAH + MULTI PILIH JENIS PELANGGARAN) === */
let selectedRuleIds = [];
let rulePickerCategory = 'ALL';
let isRecSaving = false;

function getSelectedRulesList() {
  return selectedRuleIds
    .map((id) => DISC_RULES.find((r) => r.id === id))
    .filter(Boolean);
}

function getTotalSelectedPoints() {
  return getSelectedRulesList().reduce((sum, r) => sum + Math.max(0, Math.round(Number(r.points) || 0)), 0);
}

function updateRecFormSubmitAndPoints() {
  const gEl = document.getElementById('rec-grade');
  const cEl = document.getElementById('rec-class');
  const sEl = document.getElementById('rec-student');
  const ptsEl = document.getElementById('rec-points');
  const btnEl = document.getElementById('rec-submit-btn');
  const lblEl = document.getElementById('rec-submit-label');
  const sumEl = document.getElementById('rec-selected-summary');
  const resetBtn = document.getElementById('rec-reset-rules-btn');
  const tagsEl = document.getElementById('rec-selected-tags');

  const chosen = getSelectedRulesList();
  const totalPts = getTotalSelectedPoints();

  if (ptsEl) ptsEl.value = String(totalPts);

  if (sumEl) {
    sumEl.textContent = `${chosen.length} dipilih · Total +${totalPts} pt`;
    sumEl.className = 'px-2.5 py-1 text-xs font-semibold rounded-md font-mono tabular-nums ' +
      (chosen.length > 0
        ? 'bg-rose-50 text-rose-700 border border-rose-200'
        : 'bg-slate-100 text-slate-600 border border-slate-200');
  }
  if (resetBtn) resetBtn.classList.toggle('hidden', chosen.length === 0);

  if (tagsEl) {
    if (chosen.length === 0) {
      tagsEl.classList.add('hidden');
      tagsEl.innerHTML = '';
    } else {
      tagsEl.classList.remove('hidden');
      tagsEl.innerHTML = '<span class="text-[11px] font-semibold text-slate-500 mr-1">Dipilih:</span>' +
        chosen.map((rule) => `
          <button type="button" data-rule-id="${escDisc(rule.id)}" onclick="toggleRuleSelection(this.dataset.ruleId)" title="Klik untuk membatalkan pilihan ini" class="inline-flex items-center gap-1.5 px-2 py-1 text-[11px] font-medium text-rose-900 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-md transition-colors cursor-pointer">
            <span class="truncate max-w-[220px]">${escDisc(rule.name)}</span>
            <span class="font-mono tabular-nums font-bold text-rose-700">+${Math.max(0, Number(rule.points) || 0)}</span>
            <i data-lucide="x" class="w-3 h-3 text-rose-500 shrink-0"></i>
          </button>
        `).join('');
      if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
    }
  }

  if (lblEl) {
    lblEl.textContent = isRecSaving
      ? 'Menyimpan...'
      : (chosen.length > 1 ? `Simpan (${chosen.length} Pelanggaran)` : 'Simpan Pelanggaran');
  }
  if (btnEl) {
    btnEl.disabled = isRecSaving || !(gEl && gEl.value && cEl && cEl.value && sEl && sEl.value && chosen.length > 0);
  }
}

function setRulePickerCategory(cat) {
  rulePickerCategory = cat;
  document.querySelectorAll('.rec-picker-cat-tab').forEach((btn) => {
    const active = btn.dataset.pickerCat === cat;
    btn.className = 'rec-picker-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ' +
      (active ? 'bg-red-600 text-white shadow-2xs' : 'text-slate-600 hover:bg-white');
  });
  renderRulePickerList();
}

function toggleRuleSelection(ruleId) {
  if (!ruleId) return;
  if (selectedRuleIds.includes(ruleId)) {
    selectedRuleIds = selectedRuleIds.filter((id) => id !== ruleId);
  } else {
    selectedRuleIds = [...selectedRuleIds, ruleId];
  }
  renderRulePickerList();
  updateRecFormSubmitAndPoints();
}

function resetSelectedRuleIds() {
  selectedRuleIds = [];
  renderRulePickerList();
  updateRecFormSubmitAndPoints();
}

function renderRulePickerList() {
  const container = document.getElementById('rec-rule-picker-list');
  if (!container) return;
  if (DISC_RULES.length === 0) {
    container.className = 'p-6 text-center text-xs text-slate-500';
    container.innerHTML = 'Belum ada daftar jenis pelanggaran. Tambahkan terlebih dahulu di menu Kategori Pelanggaran.';
    return;
  }
  const q = String(document.getElementById('rec-rule-search')?.value || '').trim().toLowerCase();
  const list = DISC_RULES.filter((rule) => {
    const matchCat = rulePickerCategory === 'ALL' || rule.category === rulePickerCategory;
    const matchSearch = !q ||
      String(rule.name || '').toLowerCase().includes(q) ||
      String(rule.code || '').toLowerCase().includes(q) ||
      String(rule.category || '').toLowerCase().includes(q);
    return matchCat && matchSearch;
  });

  if (list.length === 0) {
    container.className = 'p-6 text-center text-xs text-slate-500';
    container.innerHTML = 'Tidak ada jenis pelanggaran yang cocok dengan pencarian/kategori ini.';
    return;
  }

  container.className = 'max-h-64 overflow-y-auto p-2.5 grid grid-cols-1 md:grid-cols-2 gap-2';
  container.innerHTML = list.map((rule) => {
    const checked = selectedRuleIds.includes(rule.id);
    const catBadge = rule.category === 'Berat'
      ? 'bg-rose-100 text-rose-800'
      : (rule.category === 'Sedang' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800');
    const idAttr = escDisc(rule.id);
    return `
      <label class="flex items-start gap-2.5 p-2.5 rounded-lg border transition-colors cursor-pointer select-none ${checked ? 'bg-rose-50/90 border-rose-400 ring-1 ring-rose-300' : 'bg-white border-slate-200 hover:border-red-300 hover:bg-red-50/20'}">
        <input type="checkbox" data-rule-id="${idAttr}" ${checked ? 'checked' : ''} onchange="toggleRuleSelection(this.dataset.ruleId)" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-red-600 accent-red-600 focus:ring-red-500 cursor-pointer shrink-0">
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-1.5 mb-0.5">
            ${rule.code ? `<span class="font-mono text-[10px] font-semibold text-slate-500">${escDisc(rule.code)}</span>` : ''}
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold ${catBadge}">${escDisc(rule.category)}</span>
          </div>
          <div class="text-xs font-medium text-slate-900 leading-snug">${escDisc(rule.name)}</div>
        </div>
        <span class="font-mono tabular-nums text-xs font-bold text-rose-700 whitespace-nowrap shrink-0">+${Math.max(0, Number(rule.points) || 0)} pt</span>
      </label>
    `;
  }).join('');
}

(function initRecSelects() {
  const gEl = document.getElementById('rec-grade');
  const cEl = document.getElementById('rec-class');
  const sEl = document.getElementById('rec-student');
  if (!gEl || !cEl || !sEl) return;

  const fillS = () => {
    const cid = cEl.value;
    if (!cid) {
      sEl.innerHTML = '<option value="">-- Pilih Kelas Dulu --</option>';
      sEl.disabled = true;
      updateRecFormSubmitAndPoints();
      return;
    }
    const list = DISC_STUDENTS.filter((s) => s.classId === cid && s.status === 'Aktif');
    if (list.length === 0) {
      sEl.innerHTML = '<option value="">Belum ada siswa aktif di kelas ini</option>';
      sEl.disabled = true;
    } else {
      sEl.innerHTML = '<option value="">-- Pilih Siswa --</option>' +
        list.map((s) => `<option value="${escDisc(s.id)}">${escDisc(s.name)} (${escDisc(s.nis)})</option>`).join('');
      sEl.disabled = false;
    }
    updateRecFormSubmitAndPoints();
  };

  const fillC = () => {
    if (DISC_LOCK_CLASS && DISC_DEFAULT_CLASS_ID !== 'ALL' && DISC_DEFAULT_GRADE) {
      gEl.innerHTML = `<option value="${escDisc(DISC_DEFAULT_GRADE)}">${escDisc(DISC_DEFAULT_GRADE)}</option>`;
      gEl.value = DISC_DEFAULT_GRADE;
      gEl.disabled = true;
      const lockedCls = DISC_CLASSES.find((c) => c.id === DISC_DEFAULT_CLASS_ID);
      cEl.innerHTML = lockedCls
        ? `<option value="${escDisc(lockedCls.id)}">${escDisc(lockedCls.name)}</option>`
        : '';
      cEl.value = DISC_DEFAULT_CLASS_ID;
      cEl.disabled = true;
      fillS();
      return;
    }
    const gl = gEl.value;
    if (!gl) {
      cEl.innerHTML = '<option value="">-- Pilih Kelas Tingkat Dulu --</option>';
      cEl.disabled = true;
      fillS();
      return;
    }
    const list = DISC_CLASSES.filter((c) => (String(c.gradeLevel || '').trim() || 'Lainnya') === gl);
    if (list.length === 0) {
      cEl.innerHTML = '<option value="">Belum ada kelas</option>';
      cEl.disabled = true;
    } else {
      cEl.innerHTML = '<option value="">-- Pilih Kelas --</option>' +
        list.map((c) => `<option value="${escDisc(c.id)}">${escDisc(c.name)}</option>`).join('');
      cEl.disabled = false;
    }
    cEl.value = '';
    fillS();
  };

  gEl.addEventListener('change', fillC);
  cEl.addEventListener('change', fillS);
  sEl.addEventListener('change', updateRecFormSubmitAndPoints);
  fillC();
  renderRulePickerList();
  updateRecFormSubmitAndPoints();
})();

document.getElementById('disc-rec-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  if (isRecSaving) return;
  const errEl = document.getElementById('rec-form-error');
  const noteEl = document.getElementById('rec-form-notice');
  const gradeLevel = document.getElementById('rec-grade').value;
  const classId = document.getElementById('rec-class').value;
  const studentId = document.getElementById('rec-student').value;
  const chosenRules = getSelectedRulesList();
  if (!gradeLevel || !classId || !studentId || chosenRules.length === 0) {
    errEl.textContent = 'Pilih kelas tingkat, kelas, siswa, dan minimal 1 jenis pelanggaran terlebih dahulu.';
    errEl.classList.remove('hidden');
    return;
  }
  const cls = findClass(classId);
  const reporter = document.getElementById('rec-reporter').value.trim() || cls?.homeroomTeacher || 'Guru Piket';
  const totalPts = getTotalSelectedPoints();

  errEl.classList.add('hidden');
  noteEl.classList.add('hidden');
  isRecSaving = true;
  updateRecFormSubmitAndPoints();

  const recDateVal = document.getElementById('rec-date').value;
  const descVal = document.getElementById('rec-desc').value;
  try {
    const res = await SKSD.post('discipline_record_create', {
      date: recDateVal,
      classId,
      studentId,
      ruleIds: chosenRules.map((r) => r.id),
      description: descVal,
      reportedBy: reporter,
    });
    const createdIds = Array.isArray(res?.ids) ? res.ids : [res?.id || ('disc-' + Date.now())];
    const newEntries = chosenRules.map((rule, idx) => ({
      id: String(createdIds[idx] || ('disc-' + Date.now() + '-' + idx)),
      date: recDateVal,
      classId,
      studentId,
      ruleId: rule.id,
      violationName: rule.name,
      category: rule.category,
      points: Math.max(0, Math.round(Number(rule.points) || 0)),
      description: descVal,
      reportedBy: reporter,
      followUpStatus: 'Belum Ditindak',
      followUpAction: '',
      followUpDate: '',
      followUpBy: '',
      followUpAttachments: [],
      createdAt: new Date().toISOString(),
    }));
    DISC_RECORDS.unshift(...newEntries);
    const sEl = document.getElementById('rec-student');
    if (sEl) sEl.value = '';
    const dEl = document.getElementById('rec-desc');
    if (dEl) dEl.value = '';
    selectedRuleIds = [];
    renderRulePickerList();
    updateSummaryStrip();

    const msg = chosenRules.length > 1
      ? `Berhasil menyimpan ${chosenRules.length} catatan pelanggaran siswa (+${totalPts} point kedisiplinan).`
      : `Catatan pelanggaran (+${totalPts} point) berhasil disimpan.`;
    noteEl.innerHTML = `<span>${escDisc(msg)}</span><a href="index.php?menu=kedisiplinan-harian" class="font-semibold text-emerald-900 underline">Lihat di Rekap Harian →</a>`;
    noteEl.classList.remove('hidden');
    SKSD.toast(msg, 'success');
  } catch (err) {
    errEl.textContent = err.message || 'Gagal menyimpan catatan pelanggaran.';
    errEl.classList.remove('hidden');
  } finally {
    isRecSaving = false;
    updateRecFormSubmitAndPoints();
  }
});

/* === KATEGORI PELANGGARAN === */
function setRuleCategoryFilter(cat) {
  ruleCategoryFilter = cat;
  document.querySelectorAll('.rule-cat-tab').forEach((btn) => {
    const active = btn.dataset.ruleCat === cat;
    btn.className = 'rule-cat-tab px-3 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ' +
      (active ? 'bg-gradient-to-r from-fuchsia-600 to-rose-600 text-white shadow-xs' : 'text-slate-600 hover:bg-fuchsia-50');
  });
  renderRulesTable();
}

function openInlineRuleForm(ruleId = '') {
  const form = document.getElementById('inline-rule-form');
  if (!form) return;
  const item = ruleId ? DISC_RULES.find((r) => r.id === ruleId) : null;
  document.getElementById('rule-id').value = item ? item.id : '';
  document.getElementById('rule-code').value = item ? item.code : `P-${String(DISC_RULES.length + 1).padStart(2, '0')}`;
  document.getElementById('rule-name').value = item ? item.name : '';
  document.getElementById('rule-cat').value = item ? item.category : 'Ringan';
  document.getElementById('rule-pts').value = item ? item.points : 5;
  document.getElementById('rule-guide').value = item ? item.sanctionGuide : '';
  document.getElementById('inline-rule-form-title').textContent = item
    ? 'Edit Kategori & Aturan Pelanggaran'
    : 'Tambah Kategori & Aturan Pelanggaran Baru';
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeInlineRuleForm() {
  document.getElementById('inline-rule-form')?.classList.add('hidden');
}

document.getElementById('inline-rule-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('rule-id').value;
  const btn = document.getElementById('rule-submit-btn');
  btn.disabled = true;
  btn.textContent = 'Menyimpan...';
  try {
    await SKSD.post(id ? 'discipline_rule_update' : 'discipline_rule_create', {
      id,
      code: document.getElementById('rule-code').value.trim(),
      name: document.getElementById('rule-name').value.trim(),
      category: document.getElementById('rule-cat').value,
      points: Number(document.getElementById('rule-pts').value) || 0,
      sanctionGuide: document.getElementById('rule-guide').value.trim(),
    });
    SKSD.toast(id ? 'Aturan pelanggaran berhasil diperbarui.' : 'Aturan pelanggaran baru ditambahkan.', 'success');
    SKSD.reloadWithMenu('kedisiplinan-kategori');
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan aturan pelanggaran.', 'error');
    btn.disabled = false;
    btn.textContent = 'Simpan Aturan';
  }
});

function setConfirmDeleteRule(id) {
  confirmDeleteRuleId = id;
  renderRulesTable();
}

async function handleDeleteRule(id, btn) {
  if (btn) { btn.disabled = true; btn.textContent = 'Menghapus...'; }
  try {
    await SKSD.post('discipline_rule_delete', { id });
    SKSD.toast('Aturan pelanggaran berhasil dihapus.', 'success');
    SKSD.reloadWithMenu('kedisiplinan-kategori');
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus aturan pelanggaran.', 'error');
    confirmDeleteRuleId = null;
    renderRulesTable();
  }
}

function showRuleImportNotice(message, tone = 'success') {
  const box = document.getElementById('rule-import-notice');
  const txt = document.getElementById('rule-import-notice-text');
  if (!box || !txt) return;
  box.className = 'px-6 py-3 border-b text-xs font-medium flex items-center justify-between gap-3 ' +
    (tone === 'warning'
      ? 'bg-amber-50 border-amber-200 text-amber-900'
      : 'bg-emerald-50 border-emerald-200 text-emerald-900');
  txt.textContent = message;
  box.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

function downloadRuleTemplate() {
  const nextNum = DISC_RULES.length + 1;
  const rows = [
    [`P-${String(nextNum).padStart(2, '0')}`, 'Ringan', 'Terlambat masuk kelas lebih dari 10 menit', 5, 'Teguran lisan & catatan guru piket'],
    [`P-${String(nextNum + 1).padStart(2, '0')}`, 'Sedang', 'Tidak mengikuti upacara bendera tanpa keterangan', 15, 'Pembinaan wali kelas & surat pernyataan'],
    [`P-${String(nextNum + 2).padStart(2, '0')}`, 'Berat', 'Merusak fasilitas atau inventaris sekolah dengan sengaja', 40, 'Pemanggilan orang tua & penggantian kerusakan'],
  ];
  SKSD.exportExcelXlsx(
    'template-kategori-pelanggaran.xlsx',
    'Template Kategori Pelanggaran',
    ['Kode', 'Kategori', 'Jenis Pelanggaran', 'Bobot Point', 'Pedoman Tindak Lanjut'],
    rows,
    [10, 14, 46, 14, 44]
  );
  SKSD.toast('Template Excel kategori pelanggaran berhasil diunduh.', 'success');
}

async function handleImportRulesExcel(input) {
  const file = input?.files?.[0];
  if (input) input.value = '';
  if (!file) return;

  const ext = (file.name.split('.').pop() || '').toLowerCase();
  if (!['xlsx', 'xls', 'csv'].includes(ext)) {
    showRuleImportNotice('Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).', 'warning');
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    showRuleImportNotice('Ukuran file maksimal 5 MB.', 'warning');
    return;
  }

  const label = document.getElementById('rule-excel-label');
  const labelText = document.getElementById('rule-excel-label-text');
  if (label) label.classList.add('opacity-60', 'pointer-events-none');
  if (labelText) labelText.textContent = 'Mengimpor...';

  try {
    const rows = await SKSD.readSpreadsheetRows(file);
    const norm = (v) => String(v ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    let headerIdx = -1;
    let colCode = -1, colCategory = -1, colName = -1, colPoints = -1, colSanction = -1;

    const scanLimit = Math.min(rows.length, 15);
    for (let i = 0; i < scanLimit; i++) {
      const row = rows[i];
      if (!Array.isArray(row)) continue;
      const headers = row.map(norm);
      const nameIdx = headers.findIndex((h) =>
        h === 'jenis pelanggaran' ||
        h === 'nama pelanggaran' ||
        h === 'pelanggaran' ||
        h === 'nama aturan' ||
        h === 'aturan' ||
        h === 'uraian pelanggaran' ||
        h === 'name'
      );
      if (nameIdx !== -1) {
        headerIdx = i;
        colName = nameIdx;
        colCode = headers.findIndex((h) => h === 'kode' || h === 'kode aturan' || h === 'kode pelanggaran' || h === 'code');
        colCategory = headers.findIndex((h) => h === 'kategori' || h === 'kategori pelanggaran' || h === 'tingkat' || h === 'level' || h === 'category');
        colPoints = headers.findIndex((h) => h === 'bobot point' || h === 'bobot poin' || h === 'poin' || h === 'point' || h === 'bobot' || h === 'skor' || h === 'nilai poin' || h === 'points');
        colSanction = headers.findIndex((h) => h === 'pedoman tindak lanjut' || h === 'pedoman sanksi' || h === 'tindak lanjut' || h === 'sanksi' || h === 'pedoman' || h === 'keterangan' || h === 'sanction');
        break;
      }
    }

    if (headerIdx === -1 || colName === -1) {
      showRuleImportNotice('Header kolom tidak dikenali. Pastikan file Excel memiliki kolom "Jenis Pelanggaran" (atau "Nama Pelanggaran"). Gunakan Template Excel sebagai acuan.', 'warning');
      return;
    }

    const records = [];
    let skippedCount = 0;
    for (let i = headerIdx + 1; i < rows.length; i++) {
      const row = rows[i];
      if (!Array.isArray(row)) continue;
      const rawName = String(row[colName] ?? '').trim();
      const rawCode = colCode !== -1 ? String(row[colCode] ?? '').trim() : '';
      const rawCat = colCategory !== -1 ? norm(row[colCategory]) : '';
      const rawPointsVal = colPoints !== -1 ? row[colPoints] : '';
      const rawSanction = colSanction !== -1 ? String(row[colSanction] ?? '').trim() : '';

      if (!rawName && !rawCode && !rawCat && !String(rawPointsVal ?? '').trim()) continue;
      if (!rawName) { skippedCount++; continue; }

      const parsedCategory = rawCat.includes('berat') ? 'Berat' : (rawCat.includes('sedang') ? 'Sedang' : 'Ringan');
      const numericPoints = Number(String(rawPointsVal ?? '').replace(/[^\d.-]/g, ''));
      const defaultPoints = parsedCategory === 'Berat' ? 30 : (parsedCategory === 'Sedang' ? 15 : 5);
      const parsedPoints = String(rawPointsVal ?? '').trim() !== '' && Number.isFinite(numericPoints)
        ? Math.max(0, Math.round(numericPoints))
        : defaultPoints;

      records.push({
        code: rawCode,
        name: rawName,
        category: parsedCategory,
        points: parsedPoints,
        sanctionGuide: rawSanction || 'Teguran dan pembinaan wali kelas',
      });
    }

    if (records.length === 0) {
      showRuleImportNotice(
        `Tidak ditemukan baris data kategori pelanggaran yang valid pada file "${file.name}"${skippedCount > 0 ? ` (${skippedCount} baris dilewati karena Nama/Jenis Pelanggaran kosong)` : ''}.`,
        'warning'
      );
      return;
    }

    const res = await SKSD.post('discipline_rules_bulk', { records });
    SKSD.toast(`Berhasil mengimpor ${res.total || records.length} kategori pelanggaran.`, 'success');
    setTimeout(() => SKSD.reloadWithMenu('kedisiplinan-kategori'), 350);
  } catch (err) {
    showRuleImportNotice(err.message || 'Gagal membaca file Excel. Pastikan format file .xlsx, .xls, atau .csv valid.', 'warning');
  } finally {
    if (label) label.classList.remove('opacity-60', 'pointer-events-none');
    if (labelText) labelText.textContent = 'Impor Excel';
  }
}

function toggleDeleteAllRulesBanner(show) {
  const b = document.getElementById('confirm-delete-all-rules-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllRules() {
  const btn = document.getElementById('btn-confirm-delete-all-rules');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('discipline_rules_delete_all', {});
    SKSD.toast('Semua kategori pelanggaran berhasil dihapus dan diarsipkan.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('kedisiplinan-kategori'), 350);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua kategori pelanggaran.', 'error');
    if (btn) btn.disabled = false;
  }
}

function renderRulesTable() {
  const tbody = document.getElementById('rules-tbody');
  if (!tbody) return;
  const list = DISC_RULES.filter((r) => ruleCategoryFilter === 'ALL' || r.category === ruleCategoryFilter);
  const sub = document.getElementById('rules-subtitle');
  if (sub) {
    sub.textContent = `Menampilkan ${list.length} dari ${DISC_RULES.length} aturan pelanggaran yang digunakan saat pencatatan.`;
  }
  const hasActionsCol = DISC_ROLE === 'guru';
  if (list.length === 0) {
    tbody.innerHTML = `<tr><td colspan="${hasActionsCol ? 6 : 5}" class="py-12 text-center text-sm text-slate-500">Belum ada aturan kategori pelanggaran yang sesuai dengan filter.</td></tr>`;
    return;
  }
  tbody.innerHTML = list.map((rule) => {
    const catCls = rule.category === 'Berat' ? 'text-rose-700' : (rule.category === 'Sedang' ? 'text-amber-700' : 'text-sky-700');
    const idAttr = escDisc(rule.id);
    return `
      <tr class="hover:bg-fuchsia-50/30 transition-colors">
        <td class="py-3.5 px-6 font-mono tabular-nums text-xs font-semibold text-slate-600">${escDisc(rule.code)}</td>
        <td class="py-3.5 px-4 whitespace-nowrap"><span class="text-xs font-bold ${catCls}">${escDisc(rule.category)}</span></td>
        <td class="py-3.5 px-4 font-medium text-slate-900">${escDisc(rule.name)}</td>
        <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-indigo-800 whitespace-nowrap">${Number(rule.points) || 0} pt</td>
        <td class="py-3.5 px-4 text-xs text-slate-600">${escDisc(rule.sanctionGuide)}</td>
        ${hasActionsCol ? `
          <td class="py-3.5 px-6 text-right whitespace-nowrap">
            ${DISC_IS_ADMIN && confirmDeleteRuleId === rule.id ? `
              <div class="inline-flex items-center justify-end gap-1.5">
                <button type="button" onclick="handleDeleteRule('${idAttr}', this)" class="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md cursor-pointer">Ya, Hapus</button>
                <button type="button" onclick="setConfirmDeleteRule(null)" class="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md cursor-pointer">Batal</button>
              </div>
            ` : `
              <div class="inline-flex items-center gap-1">
                <button type="button" onclick="openInlineRuleForm('${idAttr}')" title="Edit aturan" class="p-1.5 text-indigo-600 hover:bg-indigo-50 rounded-lg cursor-pointer"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
                ${DISC_IS_ADMIN ? `<button type="button" onclick="setConfirmDeleteRule('${idAttr}')" title="Hapus aturan" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>` : ''}
              </div>
            `}
          </td>
        ` : ''}
      </tr>
    `;
  }).join('');
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

/* === REKAP PELANGGARAN (HARIAN / BULANAN / TAHUNAN + EXCEL) === */
function setPelCategoryFilter(cat) {
  pelCategoryFilter = cat;
  const activeBg = DISC_SECTION === 'bulanan' ? 'bg-orange-600' : (DISC_SECTION === 'tahunan' ? 'bg-amber-600' : 'bg-rose-600');
  const idleHover = DISC_SECTION === 'bulanan' ? 'hover:bg-orange-50' : (DISC_SECTION === 'tahunan' ? 'hover:bg-amber-50' : 'hover:bg-red-50');
  document.querySelectorAll('.pel-cat-tab').forEach((btn) => {
    const active = btn.dataset.pelCat === cat;
    btn.className = 'pel-cat-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ' +
      (active ? `${activeBg} text-white shadow-2xs` : `text-slate-600 ${idleHover}`);
  });
  renderPelanggaranSection(DISC_SECTION);
}

function setDailyDateToday() {
  const el = document.getElementById('recap-daily-date');
  if (el) el.value = DISC_TODAY;
  renderPelanggaranSection('harian');
}

function clearDailyDate() {
  const el = document.getElementById('recap-daily-date');
  if (el) el.value = '';
  renderPelanggaranSection('harian');
}

function aggregateStudentViolations(records) {
  const grouped = new Map();
  records.forEach((rec) => {
    const key = `${String(rec.studentName || '').trim().toLowerCase()}__${String(rec.className || '').trim().toLowerCase()}`;
    const existing = grouped.get(key) || {
      studentId: rec.studentId,
      studentName: rec.studentName,
      className: rec.className,
      ringan: 0, sedang: 0, berat: 0, count: 0, points: 0, allCompleted: true, details: [], records: [],
    };
    if (!rec.isCompleted) {
      existing.allCompleted = false;
      if (rec.category === 'Ringan') existing.ringan++;
      else if (rec.category === 'Sedang') existing.sedang++;
      else if (rec.category === 'Berat') existing.berat++;
      existing.count++;
      existing.points += (Number(rec.points) || 0);
    }
    existing.details.push(
      rec.isCompleted
        ? `${rec.date}: ${rec.violationName} (Selesai · Terkunci - 0 pt)`
        : `${rec.date}: ${rec.violationName}${rec.description ? ' — ' + rec.description : ''} (+${rec.points} pt)`
    );
    existing.records.push(rec);
    grouped.set(key, existing);
  });
  grouped.forEach((item) => {
    item.records.sort((a, b) => String(b.date).localeCompare(String(a.date)));
  });
  return Array.from(grouped.values()).sort(
    (a, b) => b.points - a.points || b.count - a.count || a.studentName.localeCompare(b.studentName, 'id')
  );
}

function setConfirmDeleteRecord(id) {
  confirmDeleteRecordId = id;
  renderPelanggaranSection('harian');
}

async function handleDeleteRecord(id, btn) {
  if (btn) { btn.disabled = true; btn.textContent = 'Menghapus...'; }
  const rec = getMergedDisciplineRecords().find((r) => r.id === id);
  const targetIds = rec?.recordIds?.length ? rec.recordIds : [id];
  try {
    for (const targetId of targetIds) {
      await SKSD.post('discipline_record_delete', { id: targetId });
    }
    SKSD.toast(
      targetIds.length > 1
        ? `${targetIds.length} catatan pelanggaran tergabung berhasil dihapus dan diarsipkan.`
        : 'Catatan pelanggaran berhasil dihapus dan diarsipkan.',
      'success'
    );
    SKSD.reloadWithMenu('kedisiplinan-harian');
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus catatan pelanggaran.', 'error');
    confirmDeleteRecordId = null;
    renderPelanggaranSection('harian');
  }
}

function toggleDeleteAllRecordsBanner(show) {
  const b = document.getElementById('confirm-delete-all-records-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllRecords() {
  const btn = document.getElementById('btn-confirm-delete-all-records');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('discipline_records_delete_all', {});
    SKSD.toast('Semua catatan pelanggaran berhasil dihapus dan diarsipkan.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('kedisiplinan-harian'), 350);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua daftar pelanggaran.', 'error');
    if (btn) btn.disabled = false;
  }
}

function getPelanggaranDatasets() {
  const scoped = getScopedRecords();
  const dailyDate = document.getElementById('recap-daily-date')?.value || '';
  const monthVal = document.getElementById('recap-month')?.value || DISC_TODAY.slice(0, 7);
  const yearVal = document.getElementById('recap-year')?.value || DISC_TODAY.slice(0, 4);
  const yearPeriod = document.getElementById('recap-year-period')?.value || 'all';

  const dailyRecords = (dailyDate ? scoped.filter((r) => r.date === dailyDate) : scoped)
    .slice()
    .sort((a, b) => String(b.date).localeCompare(String(a.date)));

  const monthlyRecords = scoped.filter((r) => String(r.date || '').startsWith(monthVal));
  const monthlyRows = aggregateStudentViolations(monthlyRecords);

  const yearlyRecords = scoped.filter((r) => {
    if (!String(r.date || '').startsWith(`${yearVal}-`)) return false;
    if (yearPeriod === 'all') return true;
    const m = Number(String(r.date).slice(5, 7));
    return yearPeriod === 'sem1' ? (m >= 7 && m <= 12) : (m >= 1 && m <= 6);
  });
  const yearlyRows = aggregateStudentViolations(yearlyRecords);

  return { dailyDate, monthVal, yearVal, yearPeriod, dailyRecords, monthlyRecords, monthlyRows, yearlyRecords, yearlyRows };
}

function renderPelanggaranSection(mode = DISC_SECTION) {
  const ds = getPelanggaranDatasets();
  const btnAll = document.getElementById('btn-daily-all');
  if (btnAll) btnAll.classList.toggle('hidden', !ds.dailyDate);

  const titleEl = document.getElementById('recap-title');
  const subEl = document.getElementById('recap-subtitle');
  const container = document.getElementById('recap-table-container');
  if (!container) return;

  if (mode === 'harian') {
    if (titleEl) titleEl.textContent = 'Rekap Pelanggaran Harian';
    if (subEl) subEl.textContent = `Menampilkan ${ds.dailyRecords.length} catatan pelanggaran kedisiplinan${ds.dailyDate ? ' pada tanggal ' + ds.dailyDate : ' (semua tanggal)'}`;
    container.innerHTML = `
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-red-100 bg-gradient-to-r from-red-50/80 via-white to-orange-50/50 text-left text-xs font-semibold text-slate-700 whitespace-nowrap">
            <th class="py-3 px-6">Tanggal</th>
            <th class="py-3 px-4">Nama Siswa</th>
            <th class="py-3 px-4">Kelas</th>
            <th class="py-3 px-4">Jenis Pelanggaran</th>
            <th class="py-3 px-4 text-right">Point</th>
            <th class="py-3 px-4">Tindak Lanjut</th>
            <th class="py-3 px-4 text-center">Baca</th>
            <th class="py-3 px-6 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          ${ds.dailyRecords.length === 0 ? `
            <tr><td colspan="8" class="py-12 text-center text-sm text-slate-500">Belum ada catatan pelanggaran harian untuk filter ini.</td></tr>
          ` : ds.dailyRecords.map((rec) => {
            const catColor = rec.category === 'Berat' ? 'text-rose-700' : (rec.category === 'Sedang' ? 'text-amber-700' : 'text-sky-700');
            const statusColor = rec.followUpStatus === 'Selesai' ? 'text-emerald-700' : (rec.followUpStatus === 'Dalam Pembinaan' ? 'text-sky-700' : 'text-rose-700');
            const idAttr = escDisc(rec.id);
            const fullSummary = `${rec.violationName} · ${rec.categoryLabel}${rec.description ? ' · ' + rec.description : ''}`;
            return `
              <tr class="transition-colors ${rec.isCompleted ? 'bg-emerald-50/20 hover:bg-emerald-50/40' : 'hover:bg-red-50/30'}">
                <td class="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">${escDisc(rec.date)}</td>
                <td class="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">${escDisc(rec.studentName)}</td>
                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">${escDisc(rec.className)}</td>
                <td class="py-3.5 px-4 max-w-[280px] sm:max-w-[340px] whitespace-nowrap">
                  <div class="truncate text-slate-900" title="${escDisc(fullSummary)}">
                    <span class="font-medium">${escDisc(rec.violationName)}</span>
                    <span class="ml-1.5 text-xs font-semibold ${catColor}">· ${escDisc(rec.categoryLabel)}</span>
                    ${rec.description ? `<span class="text-xs text-slate-500"> · ${escDisc(truncateText(rec.description, 45))}</span>` : ''}
                  </div>
                </td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${rec.isCompleted ? 'bg-emerald-50/80 text-emerald-700' : 'text-rose-700'}" ${rec.isCompleted ? `title="Terkunci &amp; selesai (+${Number(rec.rawPoints) || 0} pt tidak dihitung lagi)"` : ''}>
                  ${rec.isCompleted ? `<span class="inline-flex items-center justify-end gap-1.5"><i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i><span class="line-through opacity-60 text-xs font-normal">+${Number(rec.rawPoints) || 0}</span><span>0 pt</span></span>` : `+${Number(rec.points) || 0} pt`}
                </td>
                <td class="py-3.5 px-4 whitespace-nowrap"><div class="text-xs font-semibold ${statusColor}">${escDisc(rec.followUpStatus)}</div></td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <button type="button" onclick="openReadViolationModal('${idAttr}')" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap">
                    <i data-lucide="eye" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Baca</span>
                  </button>
                </td>
                <td class="py-3.5 px-6 text-right whitespace-nowrap">
                  ${rec.isCompleted ? `
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg" title="Sudah ditandai selesai dan terkunci">
                      <i data-lucide="lock" class="w-3 h-3 shrink-0"></i>
                      <span>Terkunci</span>
                    </span>
                  ` : DISC_IS_ADMIN && confirmDeleteRecordId === rec.id ? `
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <button type="button" onclick="handleDeleteRecord('${idAttr}', this)" class="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md cursor-pointer">Ya, Hapus</button>
                      <button type="button" onclick="setConfirmDeleteRecord(null)" class="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md cursor-pointer">Batal</button>
                    </div>
                  ` : `
                    <div class="inline-flex items-center gap-1.5">
                      <a href="index.php?menu=kedisiplinan-tindak-lanjut" class="px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 rounded-lg transition-colors">Tindak Lanjut</a>
                      ${DISC_IS_ADMIN ? `<button type="button" onclick="setConfirmDeleteRecord('${idAttr}')" title="Hapus catatan pelanggaran" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"><i data-lucide="trash-2" class="w-4 h-4"></i></button>` : ''}
                    </div>
                  `}
                </td>
              </tr>
            `;
          }).join('')}
        </tbody>
      </table>
    `;
  } else if (mode === 'bulanan') {
    const mLabel = formatMonthLabel(ds.monthVal);
    const totalPts = ds.monthlyRecords.reduce((s, r) => s + (Number(r.points) || 0), 0);
    const activeCases = ds.monthlyRecords.filter((r) => !r.isCompleted).length;
    currentMonthlySummaryRows = ds.monthlyRows;
    if (titleEl) titleEl.textContent = `Rekap Pelanggaran Bulanan — ${mLabel}`;
    if (subEl) subEl.textContent = `Menampilkan ${ds.monthlyRows.length} siswa (${activeCases} kasus aktif, +${totalPts} pt) pada ${mLabel}`;
    container.innerHTML = `
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-orange-100 bg-gradient-to-r from-orange-50/80 via-white to-amber-50/50 text-left text-xs font-semibold text-slate-700 whitespace-nowrap">
            <th class="py-3 px-6 w-14">No</th>
            <th class="py-3 px-4">Nama Siswa</th>
            <th class="py-3 px-4">Kelas</th>
            <th class="py-3 px-4 text-right text-sky-700">Ringan</th>
            <th class="py-3 px-4 text-right text-amber-700">Sedang</th>
            <th class="py-3 px-4 text-right text-rose-700">Berat</th>
            <th class="py-3 px-4 text-right">Total Kasus</th>
            <th class="py-3 px-4 text-right text-rose-700">Total Point</th>
            <th class="py-3 px-4">Rincian Pelanggaran</th>
            <th class="py-3 px-6 text-center">Baca</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          ${ds.monthlyRows.length === 0 ? `
            <tr><td colspan="10" class="py-12 text-center text-sm text-slate-500">Belum ada pelanggaran tercatat pada bulan ${escDisc(mLabel)}.</td></tr>
          ` : ds.monthlyRows.map((row, idx) => {
            const joined = row.details.join(' · ');
            return `
              <tr class="hover:bg-orange-50/30 transition-colors">
                <td class="py-3.5 px-6 font-mono tabular-nums text-slate-500 whitespace-nowrap">${idx + 1}</td>
                <td class="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">${escDisc(row.studentName)}</td>
                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">${escDisc(row.className)}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-sky-700 font-semibold whitespace-nowrap">${row.ringan}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-amber-700 font-semibold whitespace-nowrap">${row.sedang}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-rose-700 font-semibold whitespace-nowrap">${row.berat}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-slate-900 whitespace-nowrap">${row.count}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${row.allCompleted ? 'bg-emerald-50/80 text-emerald-700' : 'text-rose-700'}">
                  ${row.allCompleted ? '<span class="inline-flex items-center justify-end gap-1"><i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i><span>0 pt</span></span>' : `+${row.points} pt`}
                </td>
                <td class="py-3.5 px-4 text-xs text-slate-600 max-w-[240px] sm:max-w-[300px] whitespace-nowrap">
                  <div class="truncate" title="${escDisc(joined)}">${escDisc(truncateText(joined, 55))}</div>
                </td>
                <td class="py-3.5 px-6 text-center whitespace-nowrap">
                  <button type="button" onclick="openReadMonthlyModal('${escDisc(row.studentId)}')" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap">
                    <i data-lucide="eye" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Baca</span>
                  </button>
                </td>
              </tr>
            `;
          }).join('')}
        </tbody>
      </table>
    `;
  } else {
    const totalPts = ds.yearlyRecords.reduce((s, r) => s + (Number(r.points) || 0), 0);
    const activeCases = ds.yearlyRecords.filter((r) => !r.isCompleted).length;
    if (titleEl) titleEl.textContent = `Rekap Pelanggaran Tahunan — ${ds.yearVal}`;
    if (subEl) subEl.textContent = `Menampilkan ${ds.yearlyRows.length} siswa (${activeCases} kasus aktif, +${totalPts} pt) pada tahun ${ds.yearVal}`;
    container.innerHTML = `
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-amber-100 bg-gradient-to-r from-amber-50/80 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
            <th class="py-3 px-6 w-14">No</th>
            <th class="py-3 px-4">Nama Siswa</th>
            <th class="py-3 px-4">Kelas</th>
            <th class="py-3 px-4 text-right text-sky-700">Ringan</th>
            <th class="py-3 px-4 text-right text-amber-700">Sedang</th>
            <th class="py-3 px-4 text-right text-rose-700">Berat</th>
            <th class="py-3 px-4 text-right">Total Kasus</th>
            <th class="py-3 px-4 text-right text-rose-700">Total Point</th>
            <th class="py-3 px-6">Status Pembinaan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          ${ds.yearlyRows.length === 0 ? `
            <tr><td colspan="9" class="py-12 text-center text-sm text-slate-500">Belum ada pelanggaran tercatat pada tahun ${escDisc(ds.yearVal)}.</td></tr>
          ` : ds.yearlyRows.map((row, idx) => {
            const g = getPointGuidance(row.points);
            return `
              <tr class="hover:bg-amber-50/30 transition-colors">
                <td class="py-3.5 px-6 font-mono tabular-nums text-slate-500">${idx + 1}</td>
                <td class="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">${escDisc(row.studentName)}</td>
                <td class="py-3.5 px-4 text-slate-600 whitespace-nowrap">${escDisc(row.className)}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-sky-700 font-semibold">${row.ringan}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-amber-700 font-semibold">${row.sedang}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums text-rose-700 font-semibold">${row.berat}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-slate-900">${row.count}</td>
                <td class="py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${row.allCompleted ? 'bg-emerald-50/80 text-emerald-700' : 'text-rose-700'}">
                  ${row.allCompleted ? '<span class="inline-flex items-center justify-end gap-1"><i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i><span>0 pt</span></span>' : `+${row.points} pt`}
                </td>
                <td class="py-3.5 px-6 whitespace-nowrap"><span class="text-xs font-bold ${g.textClass}">${escDisc(g.label)}</span></td>
              </tr>
            `;
          }).join('')}
        </tbody>
      </table>
    `;
  }
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

function openReadViolationModal(id) {
  const rec = getMergedDisciplineRecords().find((r) => r.id === id);
  const modal = document.getElementById('disc-read-modal');
  const metaEl = document.getElementById('disc-read-modal-meta');
  const bodyEl = document.getElementById('disc-read-modal-body');
  if (!rec || !modal || !metaEl || !bodyEl) return;
  const catColor = rec.category === 'Berat' ? 'text-rose-700' : (rec.category === 'Sedang' ? 'text-amber-700' : 'text-sky-700');
  const statusColor = rec.followUpStatus === 'Selesai' ? 'text-emerald-700' : (rec.followUpStatus === 'Dalam Pembinaan' ? 'text-sky-700' : 'text-rose-700');
  const itemsListHtml = rec.items && rec.items.length > 1 ? `
    <ul class="mt-2 space-y-1 bg-slate-50 border border-slate-200/80 rounded-xl p-3 text-xs">
      ${rec.items.map((item, idx) => `
        <li class="flex items-center justify-between gap-2 text-slate-700">
          <span>${idx + 1}. ${escDisc(item.violationName)} <span class="text-slate-500">(${escDisc(item.category)})</span></span>
          <span class="font-mono tabular-nums font-semibold text-rose-700 shrink-0">+${Number(item.points) || 0} pt</span>
        </li>
      `).join('')}
    </ul>
  ` : '';
  metaEl.innerHTML = `<span class="font-mono tabular-nums">${escDisc(rec.date)}</span> · <span class="font-semibold ${catColor}">Kategori ${escDisc(rec.categoryLabel)}</span> · ${rec.isCompleted ? `<span class="inline-flex items-center gap-1 font-mono tabular-nums font-bold text-emerald-700"><i data-lucide="lock" class="w-3 h-3 shrink-0"></i><span>0 pt (Terkunci · sebelumnya +${Number(rec.rawPoints) || 0} pt)</span></span>` : `<span class="font-mono tabular-nums font-bold text-rose-700">+${Number(rec.points) || 0} pt</span>`}`;
  bodyEl.innerHTML = `
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 border border-slate-200/80 rounded-xl p-3.5">
      <div>
        <div class="text-[11px] font-semibold text-slate-500">Nama Siswa</div>
        <div class="font-semibold text-slate-900 mt-0.5">${escDisc(rec.studentName)}</div>
        ${rec.studentNis ? `<div class="text-xs font-mono tabular-nums text-slate-500">NIS ${escDisc(rec.studentNis)}</div>` : ''}
      </div>
      <div>
        <div class="text-[11px] font-semibold text-slate-500">Kelas &amp; Pelapor</div>
        <div class="font-semibold text-slate-900 mt-0.5">${escDisc(rec.className)}</div>
        <div class="text-xs text-slate-500">Dicatat oleh: ${escDisc(rec.reportedBy || 'Guru / Petugas')}</div>
      </div>
    </div>
    <div>
      <div class="text-xs font-semibold text-slate-500 mb-1">Jenis Pelanggaran</div>
      <div class="font-semibold text-slate-900 leading-relaxed">${escDisc(rec.violationName)}</div>
      ${itemsListHtml}
    </div>
    <div>
      <div class="text-xs font-semibold text-slate-500 mb-1">Keterangan / Deskripsi Lengkap</div>
      <div class="p-3.5 bg-red-50/40 border border-red-100 rounded-xl text-slate-700 text-xs sm:text-sm leading-relaxed whitespace-pre-wrap">${rec.description && String(rec.description).trim() ? escDisc(rec.description) : 'Tidak ada keterangan tambahan.'}</div>
    </div>
    <div class="border-t border-slate-100 pt-3.5 space-y-1.5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-semibold text-slate-500">Status Tindak Lanjut</span>
        <span class="text-xs font-bold ${statusColor}">${escDisc(rec.followUpStatus)}</span>
      </div>
      ${(rec.followUpAction || (rec.followUpAttachments && rec.followUpAttachments.length > 0)) ? `
        <div class="text-xs text-slate-700 bg-amber-50/60 border border-amber-100 rounded-xl p-3 space-y-1.5 whitespace-pre-wrap">
          ${rec.followUpAction ? `<div><span class="font-semibold text-slate-900">Catatan Pembinaan: </span>${escDisc(rec.followUpAction)}</div>` : ''}
          ${(rec.followUpBy || rec.followUpDate) ? `<div class="text-[11px] text-slate-500">${escDisc(rec.followUpBy || 'Wali Kelas / Guru BK')}${rec.followUpDate ? ' · ' + escDisc(rec.followUpDate) : ''}</div>` : ''}
          ${rec.followUpAttachments && rec.followUpAttachments.length > 0 ? `
            <div class="pt-1 flex flex-wrap items-center gap-1.5">
              ${rec.followUpAttachments.map((att) => `
                <a href="${escDisc(sanitizeDriveHref(att.driveUrl))}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded-md">
                  <i data-lucide="paperclip" class="w-3 h-3 text-emerald-700 shrink-0"></i>
                  <span class="truncate max-w-[200px]">${escDisc(att.name)}</span>
                  <i data-lucide="external-link" class="w-3 h-3 text-emerald-700 shrink-0"></i>
                </a>
              `).join('')}
            </div>
          ` : ''}
        </div>
      ` : ''}
    </div>
  `;
  modal.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

function closeReadViolationModal() {
  const modal = document.getElementById('disc-read-modal');
  if (modal) modal.classList.add('hidden');
}

function openReadMonthlyModal(studentId) {
  const row = currentMonthlySummaryRows.find((r) => r.studentId === studentId);
  const modal = document.getElementById('disc-summary-read-modal');
  const titleEl = document.getElementById('disc-summary-read-modal-title');
  const metaEl = document.getElementById('disc-summary-read-modal-meta');
  const bodyEl = document.getElementById('disc-summary-read-modal-body');
  if (!row || !modal || !titleEl || !metaEl || !bodyEl) return;
  const monthVal = document.getElementById('recap-month')?.value || DISC_TODAY.slice(0, 7);
  titleEl.textContent = `Rincian Pelanggaran Bulanan — ${formatMonthLabel(monthVal)}`;
  metaEl.innerHTML = `<span class="font-semibold text-slate-800">${escDisc(row.studentName)}</span> · <span>${escDisc(row.className)}</span> · <span class="font-mono tabular-nums font-semibold">${row.count} kasus</span> · <span class="font-mono tabular-nums font-bold text-rose-700">+${row.points} pt</span>`;
  bodyEl.innerHTML = (row.records || []).map((rec, i) => {
    const catColor = rec.category === 'Berat' ? 'text-rose-700' : (rec.category === 'Sedang' ? 'text-amber-700' : 'text-sky-700');
    const statusColor = rec.followUpStatus === 'Selesai' ? 'text-emerald-700' : (rec.followUpStatus === 'Dalam Pembinaan' ? 'text-sky-700' : 'text-rose-700');
    const itemsListHtml = rec.items && rec.items.length > 1 ? `
      <ul class="space-y-0.5 bg-white/80 border border-slate-200/80 rounded-lg px-3 py-2 text-xs">
        ${rec.items.map((item, idx) => `
          <li class="flex items-center justify-between gap-2 text-slate-700">
            <span>${idx + 1}. ${escDisc(item.violationName)} <span class="text-slate-500">(${escDisc(item.category)})</span></span>
            <span class="font-mono tabular-nums font-semibold text-rose-700 shrink-0">+${Number(item.points) || 0} pt</span>
          </li>
        `).join('')}
      </ul>
    ` : '';
    return `
      <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="flex flex-wrap items-center gap-2 text-slate-600">
            <span class="font-mono tabular-nums font-semibold text-slate-800">#${i + 1} · ${escDisc(rec.date)}</span>
            <span aria-hidden="true">·</span>
            <span class="font-semibold ${catColor}">${escDisc(rec.categoryLabel || rec.category)}</span>
            <span aria-hidden="true">·</span>
            <span class="font-semibold ${statusColor}">${escDisc(rec.followUpStatus)}</span>
          </div>
          ${rec.isCompleted ? `<span class="inline-flex items-center gap-1 font-mono tabular-nums font-bold text-emerald-700"><i data-lucide="lock" class="w-3 h-3 shrink-0"></i><span class="line-through opacity-60 text-[11px] font-normal">+${Number(rec.rawPoints) || 0}</span><span>0 pt</span></span>` : `<span class="font-mono tabular-nums font-bold text-rose-700">+${Number(rec.points) || 0} pt</span>`}
        </div>
        <div class="text-sm font-semibold text-slate-900 leading-snug">${escDisc(rec.violationName)}</div>
        ${itemsListHtml}
        <div class="text-xs text-slate-700 bg-white border border-slate-200/80 rounded-lg p-3 leading-relaxed whitespace-pre-wrap">${rec.description && String(rec.description).trim() ? escDisc(rec.description) : 'Tidak ada keterangan tambahan.'}</div>
        <div class="text-[11px] text-slate-500 flex flex-wrap items-center justify-between gap-2">
          <span>Dicatat oleh: ${escDisc(rec.reportedBy || 'Guru / Petugas')}</span>
          ${rec.followUpAction ? `<span class="text-slate-600">Tindak lanjut: ${escDisc(rec.followUpAction)}</span>` : ''}
        </div>
        ${rec.followUpAttachments && rec.followUpAttachments.length > 0 ? `
          <div class="pt-1 flex flex-wrap items-center gap-1.5">
            ${rec.followUpAttachments.map((att) => `
              <a href="${escDisc(sanitizeDriveHref(att.driveUrl))}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded">
                <i data-lucide="paperclip" class="w-3 h-3 text-emerald-700 shrink-0"></i>
                <span class="truncate max-w-[180px]">${escDisc(att.name)}</span>
                <i data-lucide="external-link" class="w-3 h-3 text-emerald-700 shrink-0"></i>
              </a>
            `).join('')}
          </div>
        ` : ''}
      </div>
    `;
  }).join('');
  modal.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

function closeReadMonthlyModal() {
  const modal = document.getElementById('disc-summary-read-modal');
  if (modal) modal.classList.add('hidden');
}

function exportViolationsExcel(mode = DISC_SECTION) {
  if (!window.XLSX) {
    SKSD.toast('Pustaka Excel (SheetJS) belum siap. Muat ulang halaman lalu coba lagi.', 'warning');
    return;
  }
  const ds = getPelanggaranDatasets();
  const wb = window.XLSX.utils.book_new();

  if (mode === 'harian') {
    const rows = ds.dailyRecords.map((rec, idx) => ({
      No: idx + 1,
      Tanggal: rec.date,
      'Nama Siswa': rec.studentName,
      Kelas: rec.className,
      Kategori: rec.categoryLabel || rec.category,
      'Jenis Pelanggaran': rec.violationName,
      'Kronologi / Catatan': rec.description || '-',
      Pelapor: rec.reportedBy || '-',
      Point: Number(rec.points) || 0,
      'Tindak Lanjut': rec.isCompleted ? 'Selesai (Terkunci)' : rec.followUpStatus,
    }));
    const ws = window.XLSX.utils.json_to_sheet(rows.length ? rows : [{ Info: 'Tidak ada data pelanggaran untuk filter harian ini.' }]);
    ws['!cols'] = [{ wch: 5 }, { wch: 13 }, { wch: 28 }, { wch: 16 }, { wch: 16 }, { wch: 42 }, { wch: 34 }, { wch: 24 }, { wch: 8 }, { wch: 18 }];
    window.XLSX.utils.book_append_sheet(wb, ws, 'Rekap Harian');
    window.XLSX.writeFile(wb, `rekap-pelanggaran-harian-${ds.dailyDate || 'semua-tanggal'}.xlsx`);
    return;
  }

  if (mode === 'bulanan') {
    const mLabel = formatMonthLabel(ds.monthVal);
    const sumRows = ds.monthlyRows.map((row, idx) => ({
      No: idx + 1,
      Bulan: mLabel,
      'Nama Siswa': row.studentName,
      Kelas: row.className,
      Ringan: row.ringan,
      Sedang: row.sedang,
      Berat: row.berat,
      'Total Pelanggaran': row.count,
      'Total Point': row.points,
      'Rincian Kejadian': row.details.join(' | '),
    }));
    const wsSummary = window.XLSX.utils.json_to_sheet(sumRows.length ? sumRows : [{ Info: `Tidak ada pelanggaran tercatat pada ${mLabel}.` }]);
    wsSummary['!cols'] = [{ wch: 5 }, { wch: 18 }, { wch: 28 }, { wch: 16 }, { wch: 9 }, { wch: 9 }, { wch: 9 }, { wch: 17 }, { wch: 12 }, { wch: 48 }];
    window.XLSX.utils.book_append_sheet(wb, wsSummary, 'Rekap Bulanan');

    const detRows = ds.monthlyRecords.map((rec, idx) => ({
      No: idx + 1,
      Tanggal: rec.date,
      'Nama Siswa': rec.studentName,
      Kelas: rec.className,
      Kategori: rec.categoryLabel || rec.category,
      'Jenis Pelanggaran': rec.violationName,
      Point: Number(rec.points) || 0,
      'Tindak Lanjut': rec.followUpStatus,
    }));
    if (detRows.length > 0) {
      const wsDet = window.XLSX.utils.json_to_sheet(detRows);
      wsDet['!cols'] = [{ wch: 5 }, { wch: 13 }, { wch: 28 }, { wch: 16 }, { wch: 16 }, { wch: 42 }, { wch: 8 }, { wch: 18 }];
      window.XLSX.utils.book_append_sheet(wb, wsDet, 'Detail Kejadian');
    }
    window.XLSX.writeFile(wb, `rekap-pelanggaran-bulanan-${ds.monthVal}.xlsx`);
    return;
  }

  const periodLabel = ds.yearPeriod === 'sem1' ? 'Semester 1 (Jul–Des)' : (ds.yearPeriod === 'sem2' ? 'Semester 2 (Jan–Jun)' : '1 Tahun Penuh (Jan–Des)');
  const sumRows = ds.yearlyRows.map((row, idx) => ({
    No: idx + 1,
    Tahun: ds.yearVal,
    Periode: periodLabel,
    'Nama Siswa': row.studentName,
    Kelas: row.className,
    Ringan: row.ringan,
    Sedang: row.sedang,
    Berat: row.berat,
    'Total Pelanggaran': row.count,
    'Total Point': row.points,
    'Status Pembinaan': getPointGuidance(row.points).label,
  }));
  const wsSummary = window.XLSX.utils.json_to_sheet(sumRows.length ? sumRows : [{ Info: `Tidak ada pelanggaran tercatat pada tahun ${ds.yearVal}.` }]);
  wsSummary['!cols'] = [{ wch: 5 }, { wch: 8 }, { wch: 24 }, { wch: 28 }, { wch: 16 }, { wch: 9 }, { wch: 9 }, { wch: 9 }, { wch: 17 }, { wch: 12 }, { wch: 24 }];
  window.XLSX.utils.book_append_sheet(wb, wsSummary, 'Rekap Tahunan');

  const detRows = ds.yearlyRecords.map((rec, idx) => ({
    No: idx + 1,
    Tanggal: rec.date,
    'Nama Siswa': rec.studentName,
    Kelas: rec.className,
    Kategori: rec.categoryLabel || rec.category,
    'Jenis Pelanggaran': rec.violationName,
    Point: Number(rec.points) || 0,
    'Tindak Lanjut': rec.followUpStatus,
  }));
  if (detRows.length > 0) {
    const wsDet = window.XLSX.utils.json_to_sheet(detRows);
    wsDet['!cols'] = [{ wch: 5 }, { wch: 13 }, { wch: 28 }, { wch: 16 }, { wch: 16 }, { wch: 42 }, { wch: 8 }, { wch: 18 }];
    window.XLSX.utils.book_append_sheet(wb, wsDet, 'Detail Kejadian');
  }
  window.XLSX.writeFile(wb, `rekap-pelanggaran-tahunan-${ds.yearVal}.xlsx`);
}

/* === TINDAK LANJUT === */
function setFollowUpFilter(st) {
  followUpFilter = st;
  document.querySelectorAll('.fu-filter-tab').forEach((btn) => {
    const active = btn.dataset.fuStatus === st;
    btn.className = 'fu-filter-tab px-2.5 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ' +
      (active ? 'bg-gradient-to-r from-amber-500 to-orange-500 text-white shadow-xs' : 'text-amber-950 hover:bg-white/80');
  });
  renderFollowUpSection();
}

function openFollowUpEditor(id) {
  const rec = getMergedDisciplineRecords().find((r) => r.id === id);
  if (!rec) return;
  if (!followUpDrafts[id]) {
    followUpDrafts[id] = {
      status: rec.followUpStatus === 'Belum Ditindak' ? 'Dalam Pembinaan' : rec.followUpStatus,
      action: rec.followUpAction || '',
      date: rec.followUpDate || DISC_TODAY,
      by: rec.followUpBy || 'Wali Kelas / Guru BK',
      attachments: Array.isArray(rec.followUpAttachments) ? [...rec.followUpAttachments] : [],
    };
  }
  delete evidenceUploadErrors[id];
  activeFollowUpId = id;
  renderFollowUpSection();
}

function closeFollowUpEditor() {
  activeFollowUpId = null;
  renderFollowUpSection();
}

function setFollowUpDraftField(id, field, val) {
  if (!followUpDrafts[id]) return;
  followUpDrafts[id][field] = val;
  if (field === 'action') {
    const ta = document.getElementById(`fu-ta-${id}`);
    if (ta) ta.value = val;
  }
}

async function handleDisciplineEvidenceFiles(recId, input) {
  const files = input?.files ? Array.from(input.files) : [];
  if (input) input.value = '';
  if (files.length === 0) return;

  if (!DISC_HAS_EVIDENCE_DRIVE_CONFIG) {
    evidenceUploadErrors[recId] = 'Web App Google Apps Script Drive belum diatur. Buka menu Backup & Restore untuk menghubungkan Google Drive.';
    renderFollowUpSection();
    return;
  }

  const rec = getMergedDisciplineRecords().find((r) => r.id === recId);
  if (!rec) return;

  uploadingEvidenceId = recId;
  delete evidenceUploadErrors[recId];
  renderFollowUpSection();

  try {
    const uploaded = [];
    for (const file of files) {
      if (file.size > 10 * 1024 * 1024) {
        throw new Error(`Ukuran file "${file.name}" melebihi batas maksimal 10 MB untuk unggahan Drive.`);
      }
      const base64Data = await readFileAsBase64(file);
      const res = await SKSD.post('discipline_evidence_upload', {
        filename: file.name,
        mimeType: file.type || 'application/octet-stream',
        size: file.size,
        base64Data,
        studentName: rec.studentName,
        className: rec.className,
        date: rec.date,
      });
      if (res && res.attachment) {
        uploaded.push(res.attachment);
      }
    }

    if (uploaded.length > 0) {
      if (!followUpDrafts[recId]) {
        followUpDrafts[recId] = {
          status: rec.followUpStatus === 'Belum Ditindak' ? 'Dalam Pembinaan' : rec.followUpStatus,
          action: rec.followUpAction || '',
          date: rec.followUpDate || DISC_TODAY,
          by: rec.followUpBy || 'Wali Kelas / Guru BK',
          attachments: Array.isArray(rec.followUpAttachments) ? [...rec.followUpAttachments] : [],
        };
      }
      const curList = followUpDrafts[recId].attachments || [];
      uploaded.forEach((att) => {
        const key = att.driveFileId || att.id || att.driveUrl;
        if (!curList.some((x) => (x.driveFileId || x.id || x.driveUrl) === key)) {
          curList.push(att);
        }
      });
      followUpDrafts[recId].attachments = curList;
      SKSD.toast(`${uploaded.length} bukti dokumen/foto berhasil diunggah ke Google Drive.`, 'success');
    }
  } catch (err) {
    evidenceUploadErrors[recId] = err.message || 'Gagal mengunggah bukti dokumen/foto ke Google Drive.';
    SKSD.toast(evidenceUploadErrors[recId], 'error');
  } finally {
    uploadingEvidenceId = null;
    renderFollowUpSection();
  }
}

function removeDisciplineDraftAttachment(recId, idx) {
  if (!followUpDrafts[recId] || !Array.isArray(followUpDrafts[recId].attachments)) return;
  followUpDrafts[recId].attachments = followUpDrafts[recId].attachments.filter((_, i) => i !== idx);
  renderFollowUpSection();
}

async function saveFollowUp(id, overrideStatus = '', btn = null) {
  const rec = getMergedDisciplineRecords().find((r) => r.id === id);
  if (!rec) return;
  const draft = followUpDrafts[id];
  const nextStatus = overrideStatus || draft?.status || 'Dalam Pembinaan';
  const nextAction = draft?.action ?? (rec.followUpAction || 'Telah dilakukan pembinaan & pencatatan tindak lanjut oleh guru.');
  const nextAttachments = draft?.attachments ?? rec.followUpAttachments ?? [];
  const targetIds = rec.recordIds?.length ? rec.recordIds : [id];
  if (btn) { btn.disabled = true; btn.textContent = 'Menyimpan...'; }
  try {
    for (const targetId of targetIds) {
      await SKSD.post('discipline_record_followup', {
        id: targetId,
        followUpStatus: nextStatus,
        followUpAction: nextAction,
        followUpDate: draft?.date || DISC_TODAY,
        followUpBy: draft?.by || 'Wali Kelas / Guru BK',
        followUpAttachments: nextAttachments,
      });
    }
    SKSD.toast('Status tindak lanjut pembinaan berhasil diperbarui.', 'success');
    SKSD.reloadWithMenu('kedisiplinan-tindak-lanjut');
  } catch (err) {
    SKSD.toast(err.message || 'Gagal memperbarui tindak lanjut.', 'error');
    if (btn) { btn.disabled = false; btn.textContent = overrideStatus === 'Selesai' ? 'Tandai Selesai' : 'Simpan Tindak Lanjut'; }
  }
}

function renderFollowUpSection() {
  const list = getScopedRecords();
  const sub = document.getElementById('followup-subtitle');
  const container = document.getElementById('followup-cards-list');
  if (sub) sub.textContent = `Menampilkan ${list.length} catatan pelanggaran untuk ditindaklanjuti`;
  if (!container) return;

  if (list.length === 0) {
    container.innerHTML = `<div class="bg-white border border-slate-200 rounded-xl p-8 text-center text-sm text-slate-500">Tidak ada catatan pelanggaran yang sesuai dengan filter tindak lanjut.</div>`;
    return;
  }

  container.innerHTML = list.map((rec) => {
    const isEditing = activeFollowUpId === rec.id;
    const draft = followUpDrafts[rec.id];
    const idAttr = escDisc(rec.id);
    const topBar = rec.followUpStatus === 'Belum Ditindak'
      ? 'from-rose-500 to-orange-500'
      : (rec.followUpStatus === 'Dalam Pembinaan' ? 'from-amber-400 to-sky-500' : 'from-emerald-500 to-teal-500');
    const statusCls = rec.followUpStatus === 'Belum Ditindak'
      ? 'text-rose-700'
      : (rec.followUpStatus === 'Dalam Pembinaan' ? 'text-sky-700' : 'text-emerald-700');

    return `
      <article class="bg-white border border-slate-200/90 rounded-xl overflow-hidden shadow-xs">
        <div class="h-1 w-full bg-gradient-to-r ${topBar}"></div>
        <div class="p-3.5 sm:px-4 space-y-2">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <div class="text-xs text-slate-500 leading-snug">
                <span class="font-semibold text-rose-700">${escDisc(rec.categoryLabel)}</span> ·
                ${rec.isCompleted ? `<span class="inline-flex items-center gap-1 font-mono tabular-nums font-semibold text-emerald-700"><i data-lucide="lock" class="w-3 h-3 shrink-0"></i><span>0 Point (Terkunci · sebelumnya +${Number(rec.rawPoints) || 0})</span></span>` : `<span class="font-mono tabular-nums font-semibold text-indigo-700">+${Number(rec.points) || 0} Point</span>`} ·
                ${escDisc(rec.className)} · ${escDisc(rec.date)} · Pelapor: ${escDisc(rec.reportedBy)}
              </div>
              <h4 class="text-sm sm:text-base font-bold text-slate-900 mt-0.5 leading-snug">
                ${escDisc(rec.studentName)}
                <span class="text-xs font-mono font-normal text-slate-500">(${escDisc(rec.studentNis || '—')})</span>
              </h4>
            </div>
            <span class="text-xs font-bold shrink-0 ${statusCls}">${escDisc(rec.followUpStatus)}</span>
          </div>

          <div>
            <div class="text-sm font-semibold text-slate-900 leading-snug">${escDisc(rec.violationName)}</div>
            ${rec.description ? `<p class="text-xs sm:text-sm text-slate-600 mt-0.5 leading-snug">${escDisc(rec.description)}</p>` : ''}
          </div>

          ${(rec.followUpAction || (rec.followUpAttachments && rec.followUpAttachments.length > 0)) && !isEditing ? `
            <div class="bg-gradient-to-br from-indigo-50/70 to-sky-50/50 border border-indigo-100 rounded-lg px-3 py-2 space-y-1.5">
              <div class="text-xs font-semibold text-indigo-800">
                Tindak Lanjut: ${escDisc(rec.followUpBy || 'Wali Kelas / Guru BK')}${rec.followUpDate ? ' · ' + escDisc(rec.followUpDate) : ''}
              </div>
              ${rec.followUpAction ? `<p class="text-xs sm:text-sm text-slate-700 leading-snug">${escDisc(rec.followUpAction)}</p>` : ''}
              ${rec.followUpAttachments && rec.followUpAttachments.length > 0 ? `
                <div class="pt-1 flex flex-wrap items-center gap-1.5">
                  ${rec.followUpAttachments.map((att) => `
                    <a href="${escDisc(sanitizeDriveHref(att.driveUrl))}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded-md transition-colors">
                      <i data-lucide="paperclip" class="w-3 h-3 text-emerald-700 shrink-0"></i>
                      <span class="truncate max-w-[190px]">${escDisc(att.name)}</span>
                      ${att.size ? `<span class="text-[10px] font-mono text-slate-500">(${escDisc(formatAttachmentSize(att.size))})</span>` : ''}
                      <i data-lucide="external-link" class="w-3 h-3 text-emerald-700 shrink-0"></i>
                    </a>
                  `).join('')}
                </div>
              ` : ''}
            </div>
          ` : ''}

          ${DISC_ROLE === 'guru' ? `
            <div class="border-t border-slate-100 pt-2">
              ${!isEditing ? `
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                  <button type="button" onclick="openFollowUpEditor('${idAttr}')" class="px-3 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer">
                    ${rec.followUpAction ? 'Ubah Tindak Lanjut' : 'Catat Tindak Lanjut'}
                  </button>
                  ${rec.followUpStatus !== 'Selesai' ? `
                    <button type="button" onclick="saveFollowUp('${idAttr}', 'Selesai', this)" class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer">
                      <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                      Tandai Selesai
                    </button>
                  ` : ''}
                  ${DISC_IS_ADMIN && rec.followUpStatus === 'Selesai' ? `
                    <button type="button" onclick="saveFollowUp('${idAttr}', 'Dalam Pembinaan', this)" class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors cursor-pointer" title="Batalkan status selesai khusus Administrator">
                      <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                      Batalkan Selesai
                    </button>
                  ` : ''}
                </div>
              ` : `
                <div class="space-y-2.5 pt-0.5">
                  <div>
                    <div class="text-xs font-semibold text-slate-700 mb-1">Pilihan Cepat Tindakan Pembinaan</div>
                    <div class="flex flex-wrap gap-1">
                      ${QUICK_ACTIONS.map((qa) => `
                        <button type="button" onclick="setFollowUpDraftField('${idAttr}', 'action', '${escDisc(qa)}')" class="px-2 py-0.5 text-xs font-medium text-indigo-800 bg-indigo-50/80 hover:bg-indigo-100 border border-indigo-200/70 rounded-md cursor-pointer">
                          + ${escDisc(qa)}
                        </button>
                      `).join('')}
                    </div>
                  </div>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Status Tindak Lanjut</label>
                      <select onchange="setFollowUpDraftField('${idAttr}', 'status', this.value)" class="w-full px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600">
                        <option value="Belum Ditindak" ${draft.status === 'Belum Ditindak' ? 'selected' : ''}>Belum Ditindak</option>
                        <option value="Dalam Pembinaan" ${draft.status === 'Dalam Pembinaan' ? 'selected' : ''}>Dalam Pembinaan</option>
                        <option value="Selesai" ${draft.status === 'Selesai' ? 'selected' : ''}>Selesai</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Tindak Lanjut</label>
                      <input type="date" value="${escDisc(draft.date)}" oninput="setFollowUpDraftField('${idAttr}', 'date', this.value)" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600">
                    </div>
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Penanggung Jawab</label>
                      <input type="text" value="${escDisc(draft.by)}" oninput="setFollowUpDraftField('${idAttr}', 'by', this.value)" placeholder="Wali Kelas / Guru BK" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600">
                    </div>
                  </div>
                  <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tindak Lanjut &amp; Pembinaan</label>
                    <textarea id="fu-ta-${idAttr}" rows="2" oninput="setFollowUpDraftField('${idAttr}', 'action', this.value)" placeholder="Tuliskan langkah pembinaan, hasil konseling, atau kesepakatan dengan siswa/orang tua..." class="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600">${escDisc(draft.action)}</textarea>
                  </div>
                  <div class="bg-emerald-50/40 border border-emerald-200/80 rounded-lg p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <div>
                        <div class="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                          <i data-lucide="paperclip" class="w-3.5 h-3.5 text-emerald-700"></i>
                          <span>Bukti Dokumen / Foto (Google Drive)</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                          File otomatis diunggah ke Folder Drive ID: <span class="font-mono text-slate-700">${escDisc(DISC_EVIDENCE_DRIVE_FOLDER_ID)}</span> (Maks. 10 MB per file: foto, PDF, Word, Excel).
                        </p>
                      </div>
                      <label class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors ${(uploadingEvidenceId === rec.id || !DISC_HAS_EVIDENCE_DRIVE_CONFIG) ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed' : 'bg-white text-emerald-800 border-emerald-300 hover:bg-emerald-50 cursor-pointer'}">
                        <i data-lucide="${uploadingEvidenceId === rec.id ? 'loader-2' : 'upload'}" class="w-3.5 h-3.5 ${uploadingEvidenceId === rec.id ? 'animate-spin' : ''}"></i>
                        <span>${uploadingEvidenceId === rec.id ? 'Mengunggah ke Drive...' : 'Unggah Bukti Dokumen / Foto'}</span>
                        <input type="file" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" ${(uploadingEvidenceId === rec.id || !DISC_HAS_EVIDENCE_DRIVE_CONFIG) ? 'disabled' : ''} onchange="handleDisciplineEvidenceFiles('${idAttr}', this)" class="hidden">
                      </label>
                    </div>
                    ${!DISC_HAS_EVIDENCE_DRIVE_CONFIG ? `
                      <div class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-2.5 py-1.5">
                        Koneksi Web App Google Apps Script Drive belum diatur. Silakan buka menu <span class="font-semibold">Backup &amp; Restore</span> untuk mengisi URL Web App Apps Script Google Drive agar bukti dokumen/foto dapat diunggah.
                      </div>
                    ` : ''}
                    ${evidenceUploadErrors[rec.id] ? `
                      <div class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-md px-2.5 py-1.5">${escDisc(evidenceUploadErrors[rec.id])}</div>
                    ` : ''}
                    ${draft.attachments && draft.attachments.length > 0 ? `
                      <div class="space-y-1.5 pt-1">
                        ${draft.attachments.map((att, attIdx) => `
                          <div class="flex flex-wrap items-center justify-between gap-2 bg-white border border-emerald-200 rounded-md px-2.5 py-1.5 text-xs">
                            <div class="flex items-center gap-2 min-w-0">
                              <i data-lucide="file-text" class="w-3.5 h-3.5 text-emerald-700 shrink-0"></i>
                              <span class="font-medium text-slate-800 truncate">${escDisc(att.name)}</span>
                              ${att.size ? `<span class="text-[11px] font-mono text-slate-500 shrink-0">${escDisc(formatAttachmentSize(att.size))}</span>` : ''}
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                              ${att.driveUrl ? `
                                <a href="${escDisc(sanitizeDriveHref(att.driveUrl))}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded border border-indigo-200">
                                  <span>Lihat di Drive</span>
                                  <i data-lucide="external-link" class="w-3 h-3"></i>
                                </a>
                              ` : ''}
                              <button type="button" onclick="removeDisciplineDraftAttachment('${idAttr}', ${attIdx})" title="Hapus lampiran ini" class="p-1 text-rose-600 hover:bg-rose-50 rounded cursor-pointer">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                              </button>
                            </div>
                          </div>
                        `).join('')}
                      </div>
                    ` : ''}
                  </div>
                  <div class="flex flex-wrap items-center justify-end gap-1.5">
                    <button type="button" onclick="closeFollowUpEditor()" class="px-3 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                    <button type="button" ${uploadingEvidenceId === rec.id ? 'disabled' : ''} onclick="saveFollowUp('${idAttr}', '', this)" class="px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 disabled:opacity-50 rounded-lg cursor-pointer">Simpan Tindak Lanjut</button>
                  </div>
                </div>
              `}
            </div>
          ` : ''}
        </div>
      </article>
    `;
  }).join('');

  if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

/* === DATA POINT SISWA === */
function getPointRows() {
  const allowed = getAllowedTopClassIds();
  const selectedStudentId = document.getElementById('disc-student-filter')?.value || 'ALL';
  const mergedRecords = getMergedDisciplineRecords();
  const activeStudents = DISC_STUDENTS.filter((s) => {
    if (s.status !== 'Aktif') return false;
    if (allowed && !allowed.has(s.classId)) return false;
    if (selectedStudentId !== 'ALL' && s.id !== selectedStudentId) return false;
    return true;
  });
  return activeStudents.map((stu) => {
    const clsName = findClass(stu.classId)?.name || '—';
    const stuNameNorm = String(stu.name || '').trim().toLowerCase();
    const clsNameNorm = String(clsName || '').trim().toLowerCase();
    const stuRecs = mergedRecords.filter((r) =>
      !r.isCompleted &&
      (r.studentId === stu.id ||
        (String(r.studentName || '').trim().toLowerCase() === stuNameNorm &&
          String(r.className || '').trim().toLowerCase() === clsNameNorm))
    );
    const ringan = stuRecs.filter((r) => r.category === 'Ringan').length;
    const sedang = stuRecs.filter((r) => r.category === 'Sedang').length;
    const berat = stuRecs.filter((r) => r.category === 'Berat').length;
    const totalPoints = stuRecs.reduce((sum, r) => sum + (Number(r.points) || 0), 0);
    return { student: stu, className: clsName, ringan, sedang, berat, count: stuRecs.length, totalPoints };
  }).sort((a, b) => b.totalPoints - a.totalPoints || String(a.student.name).localeCompare(String(b.student.name), 'id'));
}

function renderPointSection() {
  const rows = getPointRows();
  const sub = document.getElementById('points-subtitle');
  const tbody = document.getElementById('points-tbody');
  if (sub) sub.textContent = `Menampilkan ${rows.length} siswa aktif, diurutkan dari total point tertinggi`;
  if (!tbody) return;
  if (rows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="11" class="py-12 text-center text-sm text-slate-500">Tidak ada data siswa aktif yang sesuai dengan filter.</td></tr>`;
    return;
  }
  tbody.innerHTML = rows.map((row, idx) => {
    const g = getPointGuidance(row.totalPoints);
    return `
      <tr class="hover:bg-indigo-50/35 transition-colors">
        <td class="py-3 px-6 font-mono tabular-nums text-slate-500">${idx + 1}</td>
        <td class="py-3 px-4 font-mono tabular-nums text-slate-600">${escDisc(row.student.nis)}</td>
        <td class="py-3 px-4 font-mono tabular-nums text-slate-600">${escDisc(row.student.nisn || '—')}</td>
        <td class="py-3 px-4 font-semibold text-slate-900">${escDisc(row.student.name)}</td>
        <td class="py-3 px-4 text-slate-600 whitespace-nowrap">${escDisc(row.className)}</td>
        <td class="py-3 px-4 text-right font-mono tabular-nums text-sky-700">${row.ringan}</td>
        <td class="py-3 px-4 text-right font-mono tabular-nums text-amber-700">${row.sedang}</td>
        <td class="py-3 px-4 text-right font-mono tabular-nums text-rose-700">${row.berat}</td>
        <td class="py-3 px-4 text-right font-mono tabular-nums text-slate-700">${row.count}</td>
        <td class="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950">${row.totalPoints} pt</td>
        <td class="py-3 px-6 whitespace-nowrap"><span class="text-xs font-semibold ${g.textClass}">${escDisc(g.label)}</span></td>
      </tr>
    `;
  }).join('');
}

function exportPointsCsv() {
  const rows = getPointRows();
  const headers = ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Ringan', 'Sedang', 'Berat', 'Total Pelanggaran', 'Total Point', 'Status Pembinaan'];
  const csvRows = rows.map((row, idx) => [
    idx + 1,
    row.student.nis,
    row.student.name,
    row.className,
    row.ringan,
    row.sedang,
    row.berat,
    row.count,
    row.totalPoints,
    getPointGuidance(row.totalPoints).label,
  ]);
  SKSD.exportCsv('Data_Point_Kedisiplinan.csv', headers, csvRows);
}

function initYearOptions() {
  const yrSel = document.getElementById('recap-year');
  if (!yrSel) return;
  const set = new Set([DISC_TODAY.slice(0, 4)]);
  DISC_RECORDS.forEach((r) => {
    const yr = String(r.date || '').slice(0, 4);
    if (/^\d{4}$/.test(yr)) set.add(yr);
  });
  const years = Array.from(set).sort((a, b) => b.localeCompare(a));
  yrSel.innerHTML = years.map((yr) => `<option value="${escDisc(yr)}">Tahun ${escDisc(yr)}</option>`).join('');
}

function renderDisciplineSection() {
  updateSummaryStrip();
  if (DISC_SECTION === 'kategori') renderRulesTable();
  else if (DISC_SECTION === 'catat') {}
  else if (DISC_SECTION === 'harian' || DISC_SECTION === 'bulanan' || DISC_SECTION === 'tahunan') renderPelanggaranSection(DISC_SECTION);
  else if (DISC_SECTION === 'tindak-lanjut') renderFollowUpSection();
  else renderPointSection();
}

populateTopClassFilter(DISC_DEFAULT_CLASS_ID);
populateTopStudentFilter(false, DISC_DEFAULT_STUDENT_ID);
initYearOptions();
renderDisciplineSection();
</script>
